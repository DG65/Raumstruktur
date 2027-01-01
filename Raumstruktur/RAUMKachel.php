<?php

declare(strict_types=1);

/**
 * Zuordnungs-Kachel (0.12): Geräte per Ziehen oder Antippen einem Raum oder Gewerk zuordnen.
 * Die Kachel schreibt nur die Zuordnungen dieser Instanz (Attribut „Assignments“) – an den
 * Objekten selbst ändert sie nichts.
 */
trait RAUMKachel
{
    private const LOGO_MAX_BYTES = 307200; // 300 KB: steckt in jeder geladenen Kachel

    public function RequestAction($Ident, $Value)
    {
        if ((string) $Ident !== 'tile') {
            throw new Exception('Unknown ident: ' . $Ident);
        }
        $this->tileAction((string) $Value);
    }

    public function GetVisualizationTile()
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS;
        return file_get_contents(__DIR__ . '/module.html')
            . '<script>handleMessage(' . json_encode($this->logoPayload() + $this->tilePayload(), $flags) . ');</script>';
    }

    /** @return array{logo: string, logoPlate: bool} */
    private function logoPayload(): array
    {
        return ['logo' => $this->logoDataUri(), 'logoPlate' => $this->ReadPropertyBoolean('LogoPlate')];
    }

    /** Das gewählte Bild als data-URI; leer, wenn keines gewählt oder es unbrauchbar ist */
    private function logoDataUri(): string
    {
        $data = base64_decode((string) $this->ReadPropertyString('Logo'), true);
        if ($data === false || $data === '' || strlen($data) > self::LOGO_MAX_BYTES) {
            return '';
        }
        $head = ltrim(substr($data, 0, 1000), "\xEF\xBB\xBF \t\r\n");
        $type = match (true) {
            str_starts_with($data, "\x89PNG\r\n\x1a\n")                        => 'image/png',
            str_starts_with($data, "\xFF\xD8\xFF")                              => 'image/jpeg',
            str_starts_with($data, 'GIF87a'), str_starts_with($data, 'GIF89a')   => 'image/gif',
            str_starts_with($head, '<') && str_contains($data, '<svg')           => 'image/svg+xml',
            default                                                             => '',
        };
        return $type === '' ? '' : 'data:' . $type . ';base64,' . base64_encode($data);
    }

    /** Ein geändertes Logo an bereits offene Kacheln schicken */
    private function pushLogo(): void
    {
        if (method_exists($this, 'UpdateVisualizationValue')) {
            $this->UpdateVisualizationValue((string) json_encode($this->logoPayload()));
        }
    }

    private function injectLogoWarning(array &$form): void
    {
        if ($this->ReadPropertyString('Logo') === '' || $this->logoDataUri() !== '') {
            return;
        }
        foreach ($form['elements'] as &$panel) {
            if (($panel['name'] ?? '') !== 'PanelLogo') {
                continue;
            }
            $panel['expanded'] = true;
            foreach ($panel['items'] as &$item) {
                if (($item['name'] ?? '') === 'LogoWarning') {
                    $item['visible'] = true;
                }
            }
        }
    }

    private function tileAction(string $json): void
    {
        $d = json_decode($json, true);
        if (!is_array($d)) {
            return;
        }
        $action  = (string) ($d['a'] ?? '');
        $message = '';
        $done    = false; // Eingabezeile für Neues schließen
        if ($action === 'refresh') {
            $this->mqttSingleValues(); // neu ermitteln: nur hier, nie beim Laden der Kachel
        } elseif ($action === 'undo') {
            $message = $this->tileUndo();
        } elseif ($action === 'addRoom' || $action === 'addTrade') {
            $new = $action === 'addRoom'
                ? $this->createRoom((string) ($d['name'] ?? ''), (int) ($d['level'] ?? 0))
                : $this->createTrade((string) ($d['name'] ?? ''));
            $message = $new['message'];
            $made    = $action === 'addRoom' ? $new['id'] : $new['key'];
            if ($made) {
                $done = true;
                $this->WriteAttributeString('TileUndo', (string) json_encode([$action === 'addRoom' ? 'room' : 'trade' => $made]));
            }
        } elseif ($action === 'removeTrade') {
            $message = $this->RemoveTrade((string) ($d['key'] ?? ''));
            $this->WriteAttributeString('TileUndo', '{}'); // sonst nähme „zurück“ etwas Älteres zurück
        } else {
            $message = $this->tileChange($action, (array) ($d['ids'] ?? []), $d['v'] ?? null);
        }
        $payload = ['message' => $message, 'done' => $done] + $this->tilePayload();
        $this->UpdateVisualizationValue((string) json_encode($payload, JSON_UNESCAPED_UNICODE));
        $this->refreshInventoryFields(); // falls das Formular gerade offen ist
    }

    /** @param array<int, mixed> $ids */
    private function tileChange(string $action, array $ids, mixed $value): string
    {
        $inventory = $this->inventory(true);
        $devices   = array_column($inventory['devices'], null, 'id');
        if ($action === 'room') {
            $value = (int) $value;
            if ($value !== -1 && !isset($inventory['rooms'][$value]) && !isset($inventory['floors'][$value])) {
                return '';
            }
        } elseif ($action === 'trade') {
            $value = (string) $value;
            if ($value !== RAUMInventur::KEIN_GEWERK && !$this->isTrade($value)) {
                return '';
            }
        } elseif ($action !== 'confirm' && $action !== 'reset') {
            return '';
        }

        $all  = $this->assignments();
        $undo = [];
        $left = 0; // Vorschläge, denen noch etwas fehlt
        $gaps = 0; // gespeichert, aber unvollständig
        foreach ($ids as $id) {
            $id = (int) $id;
            if (!isset($devices[$id])) {
                continue; // nur Geräte aus der Liste, keine beliebigen Objekte
            }
            $device = $devices[$id];
            $before = $all[$id] ?? null;
            if ($action === 'reset') {
                unset($all[$id]);
            } elseif ($action === 'confirm') {
                if ($device['state'] !== 'suggestion') {
                    continue;
                }
                if ($device['missing'] !== '') {
                    $left++;
                    continue;
                }
                $all[$id] = ['room' => $device['room'], 'trade' => $device['trade']];
            } else {
                $entry           = ['room' => $device['room'], 'trade' => $device['trade']];
                $entry[$action]  = $value;
                $all[$id]        = $entry;
                $gaps += $this->missingPart((int) $entry['room'], (string) $entry['trade'], $inventory['rooms'] + $inventory['floors']) !== '' ? 1 : 0;
            }
            if (($all[$id] ?? null) !== $before) {
                $undo[$id] = $before;
            }
        }
        if ($undo) {
            $this->WriteAttributeString('Assignments', (string) json_encode($all));
            $this->WriteAttributeString('TileUndo', (string) json_encode(['assign' => $undo]));
        }
        if ($left > 0) {
            return $this->t('⚠️ %d without room or trade stay suggestions.', $left);
        }
        return $gaps > 0 ? $this->t('⚠️ %d device(s) lack a room or a trade. Other modules do not get them yet.', $gaps) : '';
    }

    /** Stellt den Stand vor der letzten Änderung aus der Kachel wieder her */
    private function tileUndo(): string
    {
        $undo = json_decode((string) $this->ReadAttributeString('TileUndo'), true);
        if (!is_array($undo) || !$undo) {
            return '';
        }
        $this->WriteAttributeString('TileUndo', '{}');
        if (isset($undo['room'])) {
            return $this->removeNewRoom((int) $undo['room']);
        }
        if (isset($undo['trade'])) {
            $this->RemoveTrade((string) $undo['trade']);
            return '';
        }
        $all = $this->assignments();
        foreach ($undo['assign'] ?? [] as $id => $before) {
            if ($before === null) {
                unset($all[(int) $id]);
            } else {
                $all[(int) $id] = $before;
            }
        }
        $this->WriteAttributeString('Assignments', (string) json_encode($all));
        return '';
    }

    /**
     * Gleichnamige Geräte: je ID der Ordner, an dem man sie unterscheidet. Gemeinsame Oberordner fallen weg,
     * liegen sie im selben Ordner, hilft nur noch die Objekt-ID.
     */
    private function tileFolders(array $devices): array
    {
        $groups = [];
        foreach ($devices as $d) {
            $groups[RAUMInventur::normal($d['name'])][$d['id']] = $d['path'] === '' ? [] : explode(' \\ ', $d['path']);
        }
        $out = [];
        foreach ($groups as $paths) {
            if (count($paths) < 2) {
                continue;
            }
            while (min(array_map('count', $paths)) > 1 && count(array_unique(array_column($paths, 0))) === 1) {
                $paths = array_map(static fn($p) => array_slice($p, 1), $paths);
            }
            $labels = array_map(fn($p) => $p === [] ? $this->t('top level') : implode(' \\ ', $p), $paths);
            $twice  = array_count_values($labels);
            foreach ($labels as $id => $label) {
                $out[$id] = $twice[$label] > 1 ? $label . ' · #' . $id : $label;
            }
        }
        return $out;
    }

    private function tilePayload(): array
    {
        $inventory = $this->inventory(true);
        $names     = array_count_values(array_map(fn($d) => RAUMInventur::normal($d['name']), $inventory['devices']));
        $states    = ['suggestion' => 's', 'open' => 'o', 'confirmed' => 'c'];
        $devices   = [];
        foreach ($inventory['devices'] as $d) {
            $device = ['i' => $d['id'], 'n' => $d['name'], 'r' => $d['room'], 't' => $d['trade'], 's' => $states[$d['state']]];
            if ($d['missing'] !== '') {
                $device['x'] = $d['missing'];
            }
            if (($names[RAUMInventur::normal($d['name'])] ?? 0) > 1) {
                $device['m'] = $d['module'];
            }
            $devices[] = $device;
        }
        $folders = $this->tileFolders($inventory['devices']);
        foreach ($devices as &$device) {
            if (isset($folders[$device['i']])) {
                $device['f'] = $folders[$device['i']];
            }
        }
        unset($device);
        usort($devices, static fn($a, $b) => [mb_strtolower($a['n']), $a['i']] <=> [mb_strtolower($b['n']), $b['i']]);

        $rooms = [];
        foreach ($inventory['rooms'] as $id => $room) {
            $rooms[] = ['id' => $id, 'label' => $room['label'], 'level' => $room['level']];
        }
        $trades = [];
        $own    = $this->customTrades();
        foreach ($this->tradeLabels() as $key => $label) {
            $trade = ['key' => $key, 'label' => $label] + (isset($own[$key]) ? ['own' => true] : []);
            foreach (RAUMInventur::UNTERGEWERKE[$key] ?? [] as $second => $name) {
                $trade['subs'][] = ['key' => $key . '.' . $second, 'label' => $this->t($name)];
            }
            $trades[] = $trade;
        }
        $levels = [];
        foreach ($this->buildStructure()['levels'] as $level) {
            $levels[] = ['id' => $level['categoryID'], 'label' => $level['label'], 'title' => $this->t('%s (whole floor)', $level['label'])];
        }
        $root = $this->ReadPropertyInteger('RootCategoryID');
        $undo = json_decode((string) $this->ReadAttributeString('TileUndo'), true);

        return [
            'devices' => $devices,
            'rooms'   => $rooms,
            'trades'  => $trades,
            'levels'  => $levels,
            'canAddRoom' => $root > 0 && $this->isCategory($root),
            'undo'    => is_array($undo) && $undo !== [],
            'refresh' => $this->ReadAttributeString('MqttSingle') === '', // noch nie ermittelt
            'text'    => [
                'rooms'     => $this->t('Rooms'),
                'trades'    => $this->t('Trades'),
                'search'    => $this->t('Search device'),
                'confirmed' => $this->t('%d confirmed'),
                'suggested' => $this->t('%d suggestions'),
                'open'      => $this->t('%d open'),
                'unplaced'  => $this->t('Not assigned yet'),
                'central'   => $this->t('no room (central or whole building)'),
                'hidden'    => $this->t('do not show'),
                'noRoom'    => $this->t('no room yet'),
                'noTrade'   => $this->t('no trade yet'),
                'confirm'   => $this->t('✓ Confirm'),
                'reset'     => $this->t('↩ Remove confirmation'),
                'undo'      => $this->t('↩️ Undo last change'),
                'refresh'   => $this->t('🔄 Refresh'),
                'selected'  => $this->t('%d selected'),
                'confirmAll' => $this->t('Confirm all suggestions in this field'),
                'missRoom'  => $this->t('⚠️ room missing'),
                'missTrade' => $this->t('⚠️ trade missing'),
                'hint'      => $this->t('Drag a card onto a field, or tap cards and then the field. That confirms room and trade as shown on the card. Dashed: suggestion, ✓: confirmed, ⚠️: room or trade missing – other modules do not get such a device.'),
                'addRoom'   => $this->t('+ Room'),
                'addTrade'  => $this->t('+ Trade'),
                'roomName'  => $this->t('Name of the new room'),
                'tradeName' => $this->t('Name of the new trade'),
                'noLevel'   => $this->t('without floor'),
                'wholeFloor' => $this->t('whole floor'),
                'general'   => $this->t('general'),
                'create'    => $this->t('Add'),
                'remove'    => $this->t('Remove trade'),
                'really'    => $this->t('Remove?'),
                'noRooms'   => $this->t('No rooms found yet. Choose the root category in the instance settings first.'),
            ],
        ];
    }
}
