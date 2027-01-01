<?php

declare(strict_types=1);

/**
 * Ansichten aus Verknüpfungen (0.11): Aus den bestätigten Zuordnungen entstehen
 * eine Raumansicht (fehlende Verknüpfungen in den vorhandenen Raum-Kategorien)
 * und eine Gewerkeansicht (eigener Baum: Gewerk › Raum).
 *
 * Grundsätze: Originale bleiben unberührt. Angelegt wird nur nach Vorschau und
 * Bestätigung. Das Modul merkt sich, was es selbst angelegt hat (Attribut
 * „ViewJournal“), und ändert oder löscht ausschließlich das. Was der Nutzer
 * davon verschoben hat, bleibt stehen.
 */
trait RAUMAnsicht
{
    /** @return array{links: array<int, array{key:string, target:int, parent:int}>, cats: array<string, int>, root: int} */
    private function viewJournal(): array
    {
        $j     = json_decode((string) $this->ReadAttributeString('ViewJournal'), true);
        $links = [];
        $cats  = [];
        foreach ((array) ($j['links'] ?? []) as $id => $l) {
            // nur, was es noch gibt und noch dasselbe Ziel hat
            if (IPS_ObjectExists((int) $id) && IPS_GetObject((int) $id)['ObjectType'] === OBJECTTYPE_LINK
                && IPS_GetLink((int) $id)['TargetID'] === (int) $l['target']) {
                $links[(int) $id] = ['key' => (string) $l['key'], 'target' => (int) $l['target'], 'parent' => (int) $l['parent']];
            }
        }
        foreach ((array) ($j['cats'] ?? []) as $key => $id) {
            if ($this->isCategory((int) $id)) {
                $cats[(string) $key] = (int) $id;
            }
        }
        return ['links' => $links, 'cats' => $cats, 'root' => (int) ($j['root'] ?? 0)];
    }

    private function writeViewJournal(array $journal): void
    {
        $this->WriteAttributeString('ViewJournal', (string) json_encode($journal));
    }

    /** @return array<int, true> vom Modul angelegte Sammelkategorien (mehrere Zugänge eines Geräts) */
    private function ownGroupCategories(): array
    {
        $groups = [];
        foreach ($this->viewJournal()['cats'] as $key => $id) {
            if (str_starts_with($key, 'G|')) {
                $groups[$id] = true;
            }
        }
        return $groups;
    }

    private function isWithin(int $id, int $ancestor): bool
    {
        for ($i = 0; $id > 0 && $i < 50; $id = IPS_GetParent($id), $i++) {
            if ($id === $ancestor) {
                return true;
            }
        }
        return false;
    }

    /**
     * Geräte, die ohne Zutun des Moduls schon in einem Raum liegen oder verlinkt sind.
     *
     * @param array<int, mixed> $ownLinks
     * @return int[]
     */
    private function presentWithoutViews(int $roomID, array $ownLinks, array $ownGroups): array
    {
        $ids = [];
        foreach (IPS_GetChildrenIDs($roomID) as $cid) {
            if (isset($ownLinks[$cid]) || isset($ownGroups[$cid])) {
                continue;
            }
            $type = IPS_GetObject($cid)['ObjectType'];
            if ($type === OBJECTTYPE_INSTANCE) {
                $ids[] = $cid;
            } elseif ($type === OBJECTTYPE_VARIABLE) {
                $this->addInstanceOfVariable($cid, $ids);
            } elseif ($type === OBJECTTYPE_LINK) {
                $target = IPS_GetLink($cid)['TargetID'];
                if ($target > 0 && IPS_ObjectExists($target)) {
                    if (IPS_GetObject($target)['ObjectType'] === OBJECTTYPE_INSTANCE) {
                        $ids[] = $target;
                    } elseif (IPS_GetObject($target)['ObjectType'] === OBJECTTYPE_VARIABLE) {
                        $this->addInstanceOfVariable($target, $ids);
                    }
                }
            }
        }
        return $ids;
    }

    /**
     * Was anzulegen und was zu entfernen wäre. Liest nur.
     *
     * @return array{error: string, add: array, remove: array, moved: int, confirmed: int}
     */
    private function planViews(bool $rooms, bool $trades, int $tradeRoot): array
    {
        $plan      = ['error' => '', 'add' => [], 'remove' => [], 'moved' => 0, 'confirmed' => 0];
        $structure = $this->buildStructure();
        $roomRoot  = $this->ReadPropertyInteger('RootCategoryID');
        $journal   = $this->viewJournal();
        $ownGroups = $this->ownGroupCategories();

        if ($trades && $tradeRoot > 0) {
            if (!$this->isCategory($tradeRoot)) {
                $plan['error'] = $this->t('⛔ The category for the trade view does not exist.');
                return $plan;
            }
            if ($roomRoot > 0 && $this->isWithin($tradeRoot, $roomRoot)) {
                $plan['error'] = $this->t('⛔ The category for the trade view must not lie inside the room structure.');
                return $plan;
            }
        }

        if ($trades && $tradeRoot !== $journal['root']
            && array_filter($journal['links'], static fn($l) => $l['key'][0] === 'T')) {
            $plan['error'] = $this->t('⛔ The category for the trade view has changed. Please remove the views first.');
            return $plan;
        }

        // Bestätigte Geräte, die gezeigt werden sollen
        $roomInfo = $this->inventoryRooms($structure);
        $floors   = $this->inventoryFloors($structure);
        $labels   = array_count_values(array_column($roomInfo, 'label'));
        $devices  = [];
        foreach ($this->assignments() as $iid => $a) {
            $iid   = (int) $iid;
            $room  = (int) ($a['room'] ?? 0);
            $trade = (string) ($a['trade'] ?? '');
            if ($trade === RAUMInventur::KEIN_GEWERK || !IPS_ObjectExists($iid) || IPS_GetObject($iid)['ObjectType'] !== OBJECTTYPE_INSTANCE) {
                continue;
            }
            $plan['confirmed']++;
            $name = IPS_GetName($iid);
            $devices[$iid] = [
                'name'   => $name,
                'norm'   => RAUMInventur::normal($name),
                'module' => (string) (IPS_GetInstance($iid)['ModuleInfo']['ModuleName'] ?? ''),
                'room'   => isset($roomInfo[$room]) || isset($floors[$room]) ? $room : 0,
                'trade'  => $this->isTrade($trade) ? $trade : '',
            ];
        }
        $sameName = array_count_values(array_filter(array_column($devices, 'norm')));
        $title    = fn(int $room): string => isset($floors[$room]) ? $floors[$room] : (($labels[$roomInfo[$room]['label']] ?? 0) > 1 && $roomInfo[$room]['level'] !== ''
            ? $roomInfo[$room]['label'] . ' (' . $roomInfo[$room]['level'] . ')'
            : $roomInfo[$room]['label']);

        $tradeNames = $this->tradeLabels();

        // Soll: Schlüssel => [Ansicht, Gerät, Kategorienkette ab Wurzel, Ortstext]
        $wanted  = [];
        $present = [];
        foreach ($devices as $iid => $d) {
            if ($rooms && $d['room'] > 0) {
                $wanted['R|' . $d['room'] . '|' . $iid] = ['view' => 'room', 'iid' => $iid, 'root' => $d['room'], 'path' => [], 'place' => $title($d['room'])];
                $present[$d['room']] ??= array_flip($this->presentWithoutViews($d['room'], $journal['links'], $ownGroups));
            }
            if ($trades && $d['trade'] !== '') {
                [$main, $second] = RAUMInventur::teile($d['trade']);
                $path  = [['key' => 'T|' . $main, 'name' => $tradeNames[$main], 'pos' => (int) array_search($main, array_keys($tradeNames), true)]];
                $place = $tradeNames[$main];
                if ($second !== '') {
                    // Untergewerke stehen im Ordner des Gewerks vor den Räumen
                    $name   = $this->t(RAUMInventur::UNTERGEWERKE[$main][$second]);
                    $path[] = ['key' => 'T|' . $d['trade'], 'name' => $name, 'pos' => -10 + (int) array_search($second, array_keys(RAUMInventur::UNTERGEWERKE[$main]), true)];
                    $place .= ' › ' . $name;
                }
                if ($d['room'] > 0) {
                    $path[] = ['key' => 'T|' . $d['trade'] . '|' . $d['room'], 'name' => $title($d['room']), 'pos' => isset($floors[$d['room']]) ? -1 : (int) array_search($d['room'], array_keys($roomInfo), true)];
                    $place .= ' › ' . $title($d['room']);
                }
                $wanted['T|' . $d['trade'] . '|' . $d['room'] . '|' . $iid] = ['view' => 'trade', 'iid' => $iid, 'root' => 0, 'path' => $path, 'place' => $place];
            }
        }

        $have = [];
        foreach ($journal['links'] as $lid => $l) {
            $view = $l['key'][0] === 'R' ? $rooms : $trades;
            if (!$view) {
                continue; // abgewählte Ansicht bleibt, wie sie ist
            }
            $have[$l['key']] = true;
            // auch überflüssig: das Gerät liegt inzwischen ohne das Modul im Raum
            $w = $wanted[$l['key']] ?? null;
            if ($w === null || ($w['view'] === 'room' && isset($present[$w['root']][$w['iid']]))) {
                if (IPS_GetParent($lid) === $l['parent']) {
                    $plan['remove'][] = ['id' => $lid, 'name' => IPS_GetName($lid), 'view' => $l['key'][0] === 'R' ? 'room' : 'trade', 'place' => IPS_GetName($l['parent'])];
                } else {
                    $plan['moved']++;
                }
            }
        }

        // Mehrere Zugänge eines Geräts am selben Ort kommen in eine gemeinsame Kategorie
        $new = [];
        foreach ($wanted as $key => $w) {
            if (isset($have[$key]) || ($w['view'] === 'room' && isset($present[$w['root']][$w['iid']]))) {
                continue;
            }
            $w['key'] = $key;
            $place    = $w['view'] === 'room' ? 'R|' . $w['root'] : 'T|' . $devices[$w['iid']]['trade'] . '|' . $devices[$w['iid']]['room'];
            $new[$place . '|' . $devices[$w['iid']]['norm']][] = $w;
        }
        // Wie viele Zugänge gleichen Namens gehören an diesen Ort?
        $atPlace = [];
        foreach ($wanted as $w) {
            $d = $devices[$w['iid']];
            $p = ($w['view'] === 'room' ? 'R|' . $w['root'] : 'T|' . $d['trade'] . '|' . $d['room']) . '|' . $d['norm'];
            $atPlace[$p] = ($atPlace[$p] ?? 0) + 1;
        }
        foreach ($new as $groupKey => $entries) {
            $d       = $devices[$entries[0]['iid']];
            $groupID = 'G|' . $groupKey;
            // Sammelkategorie nur, wenn dort noch keiner der Zugänge vorhanden ist (sonst stünde er doppelt)
            // Unter einer Etage wäre eine Sammelkategorie ein neuer „Raum“: dort keine
            $onFloor = $entries[0]['view'] === 'room' && isset($floors[$entries[0]['root']]);
            $group = !$onFloor && $d['norm'] !== '' && $atPlace[$groupKey] > 1 && (count($entries) === $atPlace[$groupKey] || isset($journal['cats'][$groupID]));
            foreach ($entries as $w) {
                $dev = $devices[$w['iid']];
                if ($group) {
                    $w['path'][] = ['key' => $groupID, 'name' => $d['name'], 'pos' => 0];
                    $w['name']   = $dev['module'];
                    $w['place'] .= ' › ' . $d['name'];
                } else {
                    $w['name'] = ($sameName[$dev['norm']] ?? 0) > 1 ? $dev['name'] . ' (' . $dev['module'] . ')' : $dev['name'];
                }
                $plan['add'][] = $w;
            }
        }
        usort($plan['add'], static fn($a, $b) => [$a['view'], $a['place'], $a['name'], $a['iid']] <=> [$b['view'], $b['place'], $b['name'], $b['iid']]);
        return $plan;
    }

    private function viewPlanHash(array $plan, int $tradeRoot): string
    {
        return md5((string) json_encode([
            array_map(static fn($a) => [$a['key'], $a['name'], array_column($a['path'], 'key')], $plan['add']),
            array_column($plan['remove'], 'id'),
            $tradeRoot,
        ]));
    }

    private function viewPreviewRows(array $plan): array
    {
        $views = ['room' => $this->t('Rooms'), 'trade' => $this->t('Trades')];
        $rows  = [];
        foreach ($plan['remove'] as $r) {
            $rows[] = ['Aktion' => $this->t('➖ remove'), 'Ansicht' => $views[$r['view']], 'Ort' => $r['place'], 'Verknuepfung' => $r['name']];
        }
        foreach ($plan['add'] as $a) {
            $rows[] = ['Aktion' => $this->t('➕ create'), 'Ansicht' => $views[$a['view']], 'Ort' => $a['place'], 'Verknuepfung' => $a['name']];
        }
        return $rows;
    }

    /** Legt an und entfernt laut Plan; alles Angelegte steht danach im Journal. */
    private function applyViews(array $plan, int $tradeRoot): array
    {
        $journal = $this->viewJournal();
        $done    = ['links' => 0, 'cats' => 0, 'removed' => 0];
        $newCat  = function (string $key, string $name, int $parent, int $pos) use (&$journal, &$done): int {
            if (isset($journal['cats'][$key])) {
                return $journal['cats'][$key];
            }
            $id = IPS_CreateCategory();
            IPS_SetParent($id, $parent);
            IPS_SetName($id, $name);
            IPS_SetPosition($id, $pos);
            $journal['cats'][$key] = $id;
            $done['cats']++;
            return $id;
        };
        try {
            foreach ($plan['remove'] as $r) {
                if (IPS_ObjectExists($r['id']) && IPS_DeleteLink($r['id'])) {
                    unset($journal['links'][$r['id']]);
                    $done['removed']++;
                }
            }
            foreach ($plan['add'] as $a) {
                if ($a['view'] === 'room') {
                    $parent = $a['root'];
                } else {
                    $parent = $tradeRoot > 0 ? $tradeRoot : $newCat('T', $this->t('Trades'), 0, 0);
                }
                foreach ($a['path'] as $part) {
                    $parent = $newCat($part['key'], $part['name'], $parent, $part['pos']);
                }
                $id = IPS_CreateLink();
                IPS_SetParent($id, $parent);
                IPS_SetName($id, $a['name']);
                IPS_SetLinkTargetID($id, $a['iid']);
                $journal['links'][$id] = ['key' => $a['key'], 'target' => $a['iid'], 'parent' => $parent];
                $done['links']++;
            }
            $this->removeEmptyViewCategories($journal);
            if (array_filter($journal['links'], static fn($l) => $l['key'][0] === 'T')) {
                $journal['root'] = $tradeRoot;
            }
        } finally {
            $this->writeViewJournal($journal);
        }
        return $done;
    }

    /** Eigene Kategorien ohne Inhalt entfernen, tiefste zuerst */
    private function removeEmptyViewCategories(array &$journal): int
    {
        $removed = 0;
        do {
            $again = false;
            foreach ($journal['cats'] as $key => $id) {
                if (IPS_ObjectExists($id) && !IPS_GetChildrenIDs($id) && IPS_DeleteCategory($id)) {
                    unset($journal['cats'][$key]);
                    $removed++;
                    $again = true;
                }
            }
        } while ($again);
        return $removed;
    }

    /** @return array{removed:int, kept:int, cats:int} */
    private function deleteViews(): array
    {
        $journal = $this->viewJournal();
        $result  = ['removed' => 0, 'kept' => 0, 'cats' => 0];
        try {
            foreach ($journal['links'] as $id => $l) {
                if (IPS_GetParent($id) !== $l['parent']) {
                    $result['kept']++; // vom Nutzer verschoben: bleibt
                } elseif (IPS_DeleteLink($id)) {
                    $result['removed']++;
                }
                unset($journal['links'][$id]);
            }
            $result['cats'] = $this->removeEmptyViewCategories($journal);
        } finally {
            $this->writeViewJournal($journal);
        }
        return $result;
    }
}
