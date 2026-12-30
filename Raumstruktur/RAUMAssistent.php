<?php

declare(strict_types=1);

/**
 * Einrichtungsassistent (0.14, ab Symcon 9.1: PopupAlert mit mehreren Seiten).
 *
 * Feste Seitenfolge: Haus-Kategorie, Etagen (ankreuzen), Räume (Tabelle: je Raum
 * die Etage ankreuzen), Zusammenfassung. Die Werte einer Seite wandern beim „Weiter“ in das Attribut „AssistentEntwurf“;
 * die Folgeseiten bauen sich daraus auf. Angelegt wird erst mit „OK“ auf der
 * letzten Seite, und zwar nur Kategorien. Eigenschaften schreibt der Assistent
 * nie selbst: er füllt das Formular, der Nutzer bestätigt mit „Änderungen
 * übernehmen“. Die öffentlichen Assistent-Funktionen sind nur fürs Formular da.
 */
trait RAUMAssistent
{
    private function assistantAvailable(): bool
    {
        return function_exists('IPS_GetKernelVersion') && version_compare((string) @IPS_GetKernelVersion(), '9.1', '>=');
    }

    /** Eine unberührte Objektauswahl kommt als 0 oder 1 an: beides heißt „nichts gewählt“. */
    private function assistantIsCategory(int $id): bool
    {
        return $id > 1 && IPS_ObjectExists($id) && $this->isCategory($id);
    }

    private function assistantDraft(): array
    {
        $d = json_decode($this->ReadAttributeString('AssistentEntwurf'), true);
        return is_array($d) ? $d : [];
    }

    private function writeAssistantDraft(array $d): void
    {
        $this->WriteAttributeString('AssistentEntwurf', json_encode($d));
    }

    private function injectAssistant(array &$form): void
    {
        if (!$this->assistantAvailable()) {
            $form['elements'] = array_values(array_filter($form['elements'], fn($e) => ($e['name'] ?? '') !== 'AssistantButton'));
            return;
        }
        $open = !$this->assistantIsCategory($this->ReadPropertyInteger('RootCategoryID'));
        if ($open) {
            $this->writeAssistantDraft([]); // öffnet sich von selbst: neuer Durchgang
        }
        $form['actions'][] = $this->assistantPopup($open);
    }

    private function assistantPopup(bool $open): array
    {
        $root = $this->ReadPropertyInteger('RootCategoryID');
        $pages = [
            [
                'name' => 'house', 'caption' => $this->t('Step 1 of 4 · Your house'),
                'items' => [
                    ['type' => 'Label', 'caption' => $this->t('This assistant prepares Raumstruktur in four steps: choose the category your rooms belong to, tick your floors, tick your rooms, done. Nothing is created before “OK” on the last page.')],
                    ['type' => 'SelectCategory', 'name' => 'AssRoot', 'caption' => $this->t('Category that contains (or shall contain) your floors and rooms'), 'value' => $this->assistantIsCategory($root) ? $root : 0],
                    ['type' => 'Label', 'caption' => $this->t('There is no such category yet? Leave the field empty and enter a name here; the category is then created at the top of the object tree.')],
                    ['type' => 'ValidationTextBox', 'name' => 'AssNewName', 'caption' => $this->t('Name of the new category (only if none is selected above)'), 'value' => ''],
                ],
                'validate'  => 'return RAUM_AssistantCheckHouse($id, (int) $AssRoot, (string) $AssNewName);',
                'onConfirm' => 'RAUM_AssistantKeepHouse($id, (int) $AssRoot, (string) $AssNewName);',
                'onUndo'    => '// Nothing to undo: only the draft was noted',
            ],
            [
                'name' => 'floors', 'caption' => $this->t('Step 2 of 4 · Floors'),
                'items'     => 'return json_decode(RAUM_AssistantFloorsPage($id), true);',
                'onConfirm' => 'RAUM_AssistantKeepFloors($id, $AssFloors);',
                'onUndo'    => '// Nothing to undo: only the draft was noted',
            ],
            [
                'name' => 'rooms', 'caption' => $this->t('Step 3 of 4 · Rooms'),
                'items'     => 'return json_decode(RAUM_AssistantRoomsPage($id), true);',
                'onConfirm' => 'RAUM_AssistantKeepRooms($id, $AssRooms);',
                'onUndo'    => '// Nothing to undo: only the draft was noted',
            ],
            [
                'name' => 'done', 'caption' => $this->t('Step 4 of 4 · Check and create'),
                'items'     => 'return json_decode(RAUM_AssistantSummaryPage($id), true);',
                'nextPage'  => -1,
                'onConfirm' => 'echo RAUM_AssistantApply($id);',
            ],
        ];
        return [
            'type' => 'PopupAlert', 'name' => 'AssistantPopup', 'visible' => $open,
            'popup' => ['caption' => $this->t('Setup assistant'), 'width' => '800px', 'closeCaption' => $this->t('Cancel'), 'initialPage' => 'house', 'pages' => $pages],
        ];
    }

    /** Knopf „Einrichtungsassistent“: immer ab Seite 1, alter Entwurf verworfen. */
    public function AssistantOpen(): void
    {
        $this->writeAssistantDraft([]);
        $this->UpdateFormField('AssistantPopup', 'popup.initialPage', 'house');
        $this->UpdateFormField('AssistantPopup', 'visible', true);
    }

    public function AssistantCheckHouse(int $Root, string $NewName): string
    {
        if ($this->assistantIsCategory($Root) || $this->cleanName($NewName) !== '') {
            return '';
        }
        return $this->t('Please select a category or enter a name for a new one.');
    }

    public function AssistantKeepHouse(int $Root, string $NewName): void
    {
        $d = $this->assistantDraft();
        $root = $this->assistantIsCategory($Root) ? $Root : 0;
        if (($d['root'] ?? null) !== $root) {
            unset($d['floorRows'], $d['roomNames'], $d['rooms']); // andere Kategorie: alte Auswahl passt nicht mehr
        }
        $d['root'] = $root;
        $d['newName'] = $root === 0 ? $this->cleanName($NewName) : '';
        $this->writeAssistantDraft($d);
    }

    /** Gängige Etagen mit den Kurzformen, an denen eine vorhandene erkannt wird. */
    private function assistantStandardFloors(): array
    {
        return [
            [$this->t('Basement'), ['keller', 'kg', 'ug', 'kellergeschoss', 'untergeschoss', 'basement']],
            [$this->t('Ground floor'), ['eg', 'erdgeschoss', 'ground_floor']],
            [$this->t('Upper floor'), ['og', '1_og', 'og_1', 'obergeschoss', 'upper_floor', 'first_floor']],
            [$this->t('Attic'), ['dg', 'dachgeschoss', 'attic']],
        ];
    }

    private function assistantStandardRooms(): array
    {
        return [
            $this->t('Kitchen'), $this->t('Living room'), $this->t('Dining room'), $this->t('Bedroom'), $this->t('Children\'s room'),
            $this->t('Bathroom'), $this->t('Toilet'), $this->t('Hallway'), $this->t('Office'), $this->t('Utility room'),
            $this->t('Storage room'), $this->t('Pantry'), $this->t('Technical room'), $this->t('Workshop'), $this->t('Stairs'),
            $this->t('Garage'), $this->t('Carport'), $this->t('Terrace'), $this->t('Balcony'), $this->t('Garden'),
            $this->t('Meeting room'), $this->t('Reception'),
        ];
    }

    private function assistantSubCategories(int $parent): array
    {
        return $parent > 0 ? array_values(array_filter(IPS_GetChildrenIDs($parent), fn($c) => $this->isCategory($c))) : [];
    }

    /** Zeilen der Etagenliste: vorhandene Kategorien und gängige Etagen, die noch fehlen. */
    private function assistantFloorRows(array $d): array
    {
        if (isset($d['floorRows'])) {
            return $d['floorRows'];
        }
        $root = (int) ($d['root'] ?? 0);
        $flags = $this->levelFlags();
        $rows = [];
        $names = [];
        foreach ($this->assistantSubCategories($this->assistantIsCategory($root) ? $root : 0) as $cid) {
            $name = IPS_GetName($cid);
            $slug = $this->slugify($name, '');
            $names[] = $slug;
            $rows[] = [
                'IsLevel'    => $flags[$cid] ?? ($this->assistantSubCategories($cid) !== [] || RAUMErkennung::siehtNachEtageAus($slug)),
                'Name'       => $name,
                'State'      => $this->t('already there'),
                'CategoryID' => $cid,
            ];
        }
        $empty = $rows === [];
        foreach ($this->assistantStandardFloors() as $i => [$label, $short]) {
            if (array_intersect($names, $short) === [] && !in_array($this->slugify($label, ''), $names, true)) {
                $rows[] = ['IsLevel' => $empty && $i === 1, 'Name' => $label, 'State' => $this->t('new'), 'CategoryID' => 0];
            }
        }
        return $rows;
    }

    public function AssistantFloorsPage(): string
    {
        $rows = $this->assistantFloorRows($this->assistantDraft());
        return json_encode([
            ['type' => 'Label', 'caption' => $this->t('Tick your floors. Another floor is added with “+”. If there are no floors, tick nothing. Unticking deletes nothing.')],
            [
                'type' => 'List', 'name' => 'AssFloors', 'add' => true, 'delete' => false, 'rowCount' => max(5, min(12, count($rows) + 1)),
                'columns' => [
                    ['caption' => $this->t('Floor'), 'name' => 'IsLevel', 'width' => '80px', 'add' => true, 'edit' => ['type' => 'CheckBox']],
                    ['caption' => $this->t('Name'), 'name' => 'Name', 'width' => 'auto', 'add' => '', 'edit' => ['type' => 'ValidationTextBox']],
                    ['caption' => $this->t('State'), 'name' => 'State', 'width' => '160px', 'add' => $this->t('new')],
                    ['caption' => $this->t('Object ID'), 'name' => 'CategoryID', 'width' => '90px', 'add' => 0],
                ],
                'values' => $rows,
            ],
        ]);
    }

    public function AssistantKeepFloors(mixed $Floors): void
    {
        $d = $this->assistantDraft();
        $rows = [];
        foreach ($this->normalizeFormList($Floors) as $row) {
            $id = (int) ($row['CategoryID'] ?? 0);
            $id = $this->assistantIsCategory($id) ? $id : 0;
            $name = $id > 0 ? IPS_GetName($id) : $this->cleanName((string) ($row['Name'] ?? ''));
            if ($name !== '') {
                $rows[] = ['IsLevel' => !empty($row['IsLevel']), 'Name' => $name, 'State' => $id > 0 ? $this->t('already there') : $this->t('new'), 'CategoryID' => $id];
            }
        }
        $d['floorRows'] = $rows;
        $this->writeAssistantDraft($d);
    }

    /** Die angekreuzten Etagen in Listenreihenfolge: je eine Spalte der Raumtabelle. */
    private function assistantFloors(array $d): array
    {
        $floors = [];
        foreach ($this->assistantFloorRows($d) as $row) {
            if (!empty($row['IsLevel'])) {
                $id = (int) $row['CategoryID'];
                if ($id === 0 && $this->assistantIsCategory((int) ($d['root'] ?? 0))) {
                    $id = $this->assistantChild((int) $d['root'], $row['Name'], 'etage');
                }
                $floors[mb_strtolower($row['Name'])] = ['label' => $row['Name'], 'id' => $id];
            }
        }
        return array_values($floors);
    }

    public function AssistantRoomsPage(): string
    {
        $d = $this->assistantDraft();
        $root = (int) ($d['root'] ?? 0);
        $root = $this->assistantIsCategory($root) ? $root : 0;
        $floors = $this->assistantFloors($d);

        // Spalte => Etage ('' = ohne Etage) und ihre Kategorie, falls schon da
        $columns = [];
        foreach ($floors as $i => $f) {
            $columns['F' . $i] = [$f['label'], $f['id']];
        }
        $columns['X'] = ['', $root];

        $chosen = null;
        if (isset($d['rooms'])) {
            $chosen = [];
            foreach ($d['rooms'] as $r) {
                $chosen[mb_strtolower($r['level'] . "\n" . $r['label'])] = true;
            }
        }
        $names = $d['roomNames'] ?? $this->assistantStandardRooms();
        $rows = [];
        $found = [];
        foreach ($names as $name) {
            $row = ['Name' => $name];
            foreach ($columns as $key => [$level, $parent]) {
                $id = $parent > 0 ? $this->assistantChild($parent, $name, 'raum') : 0;
                $found[$id] = true;
                $row[$key] = $chosen === null ? $id > 0 : isset($chosen[mb_strtolower($level . "\n" . $name)]);
            }
            $rows[] = $row;
        }

        $others = [];
        $floorIDs = array_column($floors, 'id');
        foreach ($columns as [$level, $parent]) {
            foreach ($this->assistantSubCategories($parent) as $cid) {
                if (!isset($found[$cid]) && !in_array($cid, $floorIDs, true)) {
                    $others[] = $level === '' ? IPS_GetName($cid) : $level . ' / ' . IPS_GetName($cid);
                }
            }
        }

        $listColumns = [['caption' => $this->t('Room'), 'name' => 'Name', 'width' => 'auto', 'add' => '', 'edit' => ['type' => 'ValidationTextBox']]];
        foreach ($columns as $key => [$level, $parent]) {
            $caption = $level !== '' ? $level : ($floors === [] ? $this->t('Use') : $this->t('Without floor'));
            $listColumns[] = ['caption' => $caption, 'name' => $key, 'width' => '130px', 'add' => false, 'edit' => ['type' => 'CheckBox']];
        }
        $items = [
            ['type' => 'Label', 'caption' => $this->t('Tick for each room where it is. A further room (for example a second children\'s room) is added with “+”. Unticking deletes nothing.')],
            ['type' => 'List', 'name' => 'AssRooms', 'add' => true, 'delete' => false, 'rowCount' => 14, 'columns' => $listColumns, 'values' => $rows],
        ];
        if ($others !== []) {
            $items[] = ['type' => 'Label', 'caption' => $this->t('Also there already: %s', implode(', ', $others))];
        }
        return json_encode($items);
    }

    public function AssistantKeepRooms(mixed $Rooms): void
    {
        $d = $this->assistantDraft();
        $floors = $this->assistantFloors($d);
        $names = [];
        $rooms = [];
        foreach ($this->normalizeFormList($Rooms) as $row) {
            $name = $this->cleanName((string) ($row['Name'] ?? ''));
            if ($name === '' || isset($names[mb_strtolower($name)])) {
                continue;
            }
            $names[mb_strtolower($name)] = $name;
            foreach ($floors as $i => $f) {
                if (!empty($row['F' . $i])) {
                    $rooms[] = ['label' => $name, 'level' => $f['label']];
                }
            }
            if (!empty($row['X'])) {
                $rooms[] = ['label' => $name, 'level' => ''];
            }
        }
        $d['roomNames'] = array_values($names);
        $d['rooms'] = $rooms;
        $this->writeAssistantDraft($d);
    }

    /** Was „OK“ tun würde; Vorhandenes hat eine ID, Neues 0. */
    private function assistantPlan(array $d): array
    {
        $root = (int) ($d['root'] ?? 0);
        $root = $this->assistantIsCategory($root) ? $root : 0;
        $plan = ['root' => $root, 'newName' => $root === 0 ? (string) ($d['newName'] ?? '') : '', 'levels' => $this->assistantFloors($d), 'rooms' => []];
        $levelByName = [];
        foreach ($plan['levels'] as $l) {
            $levelByName[mb_strtolower($l['label'])] = $l['id'];
        }
        foreach ($d['rooms'] ?? [] as $r) {
            $parent = $r['level'] === '' ? $root : ($levelByName[mb_strtolower($r['level'])] ?? null);
            if ($parent === null) {
                continue; // Etage inzwischen abgewählt
            }
            $id = $parent > 0 ? $this->assistantChild($parent, $r['label'], 'raum') : 0;
            $plan['rooms'][] = ['label' => $r['label'], 'level' => $r['level'], 'id' => $id];
        }
        return $plan;
    }

    private function assistantChild(int $parent, string $name, string $fallback): int
    {
        foreach (IPS_GetChildrenIDs($parent) as $cid) {
            if ($this->isCategory($cid) && mb_strtolower(trim(IPS_GetName($cid))) === mb_strtolower($name)) {
                return $cid;
            }
        }
        // mit Raumnummer („101 Küche“): gilt als vorhanden, sofern der gesuchte Name keine Nummer hat
        if (!preg_match('/\d/', $name)) {
            foreach (IPS_GetChildrenIDs($parent) as $cid) {
                $plain = trim((string) preg_replace('/^[\d.]+\s+|\s+[\d.]+$/', '', trim(IPS_GetName($cid))));
                if ($this->isCategory($cid) && mb_strtolower($plain) === mb_strtolower($name)) {
                    return $cid;
                }
            }
        }
        // umbenannt: am Ident wiedererkennen, der Name bleibt wie er ist
        return $this->findChildByIdent($parent, 'strukt_' . $this->slugify($name, $fallback)) ?? 0;
    }

    public function AssistantSummaryPage(): string
    {
        $d = $this->assistantDraft();
        $plan = $this->assistantPlan($d);
        $lines = [];
        if ($plan['root'] === 0) {
            $lines[] = $this->t('New category: %s', $plan['newName']);
        } else {
            $lines[] = $this->t('Your house: %s', IPS_GetName($plan['root']));
        }
        if ($plan['levels'] !== []) {
            $lines[] = $this->t('Floors: %s', implode(', ', array_column($plan['levels'], 'label')));
        }
        foreach ($plan['levels'] as $l) {
            if ($l['id'] === 0) {
                $lines[] = $this->t('New floor: %s', $l['label']);
            }
        }
        $new = 0;
        foreach ($plan['rooms'] as $r) {
            if ($r['id'] === 0) {
                $new++;
                $lines[] = $this->t('New room: %s', $r['level'] === '' ? $r['label'] : $r['level'] . ' / ' . $r['label']);
            }
        }
        if (count($lines) > 40) {
            $lines = array_merge(array_slice($lines, 0, 40), [$this->t('… and %d more', count($lines) - 40)]);
        }
        return json_encode([
            ['type' => 'Label', 'caption' => implode("\n", $lines)],
            ['type' => 'Label', 'caption' => $this->t('“OK” creates the new categories and fills in the form. Then click “Apply changes”.')],
            ['type' => 'Label', 'caption' => $this->t('Afterwards you assign your devices to rooms: in the panel “Assign devices” or, more comfortably, in the tile of this instance.')],
        ]);
    }

    public function AssistantApply(): string
    {
        $d = $this->assistantDraft();
        $plan = $this->assistantPlan($d);
        $root = $plan['root'];
        $created = 0;

        if ($root === 0) {
            if ($plan['newName'] === '') {
                return $this->t('Please select a category or enter a name for a new one.');
            }
            $root = $this->ensureCategory(0, 'strukt_' . $this->slugify($plan['newName'], 'haus'), $plan['newName'], 0);
            $created++;
        }

        // Vorhandene behalten Name, Ident und Position; nur Fehlendes wird angelegt
        $levelIDs = [];
        $levelByName = [];
        $pos = count(IPS_GetChildrenIDs($root));
        foreach ($plan['levels'] as $l) {
            $id = $l['id'] > 0 ? $l['id'] : $this->assistantChild($root, $l['label'], 'etage');
            if ($id === 0) {
                $id = $this->ensureCategory($root, 'strukt_' . $this->slugify($l['label'], 'etage'), $l['label'], $pos++);
                $created++;
            }
            $levelByName[mb_strtolower($l['label'])] = $id;
            $levelIDs[] = $id;
        }
        foreach ($plan['rooms'] as $r) {
            $parent = $r['level'] === '' ? $root : $levelByName[mb_strtolower($r['level'])];
            if ($this->assistantChild($parent, $r['label'], 'raum') === 0) {
                $this->ensureCategory($parent, 'strukt_' . $this->slugify($r['label'], 'raum'), $r['label'], count(IPS_GetChildrenIDs($parent)));
                $created++;
            }
        }

        // Haken der vorhandenen Kategorien fürs Formular (abgewählt = Raum)
        $flags = [];
        foreach ($this->assistantFloorRows($d) as $row) {
            if ((int) $row['CategoryID'] > 0) {
                $flags[(int) $row['CategoryID']] = !empty($row['IsLevel']);
            }
        }
        // Ein zweiter Durchlauf derselben Kategorie findet sie wieder
        $d['root'] = $root;
        $this->writeAssistantDraft($d);

        $this->UpdateFormField('RootCategoryID', 'value', $root);
        $this->UpdateFormField('Levels', 'values', json_encode($this->buildLevelsRows($levelIDs, $root, $flags)));

        return $this->t('✅ %d categories created. Check that “%s” is selected as root category and the floors are ticked, then click “Apply changes”.', $created, IPS_GetName($root));
    }
}
