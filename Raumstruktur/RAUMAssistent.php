<?php

declare(strict_types=1);

/**
 * Einrichtungsassistent (0.14, ab Symcon 9.1: PopupAlert mit mehreren Seiten).
 *
 * Feste Seitenfolge: Haus-Kategorie, Etagen und Räume, Zusammenfassung. Die
 * Werte einer Seite wandern beim „Weiter“ in das Attribut „AssistentEntwurf“;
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
                'name' => 'house', 'caption' => $this->t('Step 1 of 3 · Your house'),
                'items' => [
                    ['type' => 'Label', 'caption' => $this->t('This assistant prepares Raumstruktur in three steps: choose the category your rooms belong to, check floors and rooms, done. Nothing is created before “OK” on the last page.')],
                    ['type' => 'SelectCategory', 'name' => 'AssRoot', 'caption' => $this->t('Category that contains (or shall contain) your floors and rooms'), 'value' => $this->assistantIsCategory($root) ? $root : 0],
                    ['type' => 'Label', 'caption' => $this->t('There is no such category yet? Leave the field empty and enter a name here; the category is then created at the top of the object tree.')],
                    ['type' => 'ValidationTextBox', 'name' => 'AssNewName', 'caption' => $this->t('Name of the new category (only if none is selected above)'), 'value' => ''],
                ],
                'validate'  => 'return RAUM_AssistantCheckHouse($id, (int) $AssRoot, (string) $AssNewName);',
                'onConfirm' => 'RAUM_AssistantKeepHouse($id, (int) $AssRoot, (string) $AssNewName);',
                'onUndo'    => '// Nothing to undo: only the draft was noted',
            ],
            [
                'name' => 'rooms', 'caption' => $this->t('Step 2 of 3 · Floors and rooms'),
                'items'     => 'return json_decode(RAUM_AssistantRoomsPage($id), true);',
                'onConfirm' => 'RAUM_AssistantKeepRooms($id, $AssFloors, (string) $AssText);',
                'onUndo'    => '// Nothing to undo: only the draft was noted',
            ],
            [
                'name' => 'done', 'caption' => $this->t('Step 3 of 3 · Check and create'),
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
            unset($d['floors'], $d['text']); // andere Kategorie: alte Eingaben passen nicht mehr
        }
        $d['root'] = $root;
        $d['newName'] = $root === 0 ? $this->cleanName($NewName) : '';
        $this->writeAssistantDraft($d);
    }

    /** Unterkategorien der gewählten Kategorie, mit Vorschlag „ist eine Etage“. */
    private function assistantChildRows(int $root, array $kept): array
    {
        if (!$this->assistantIsCategory($root)) {
            return [];
        }
        $flags = $this->levelFlags();
        $rows = [];
        foreach (IPS_GetChildrenIDs($root) as $cid) {
            if (!$this->isCategory($cid)) {
                continue;
            }
            $sub = count(array_filter(IPS_GetChildrenIDs($cid), fn($g) => $this->isCategory($g)));
            $name = IPS_GetName($cid);
            $rows[] = [
                'IsLevel'    => $kept[$cid] ?? $flags[$cid] ?? ($sub > 0 || RAUMErkennung::siehtNachEtageAus($this->slugify($name, ''))),
                'CategoryID' => $cid,
                'Name'       => $name,
                'Sub'        => $sub,
            ];
        }
        return $rows;
    }

    public function AssistantRoomsPage(): string
    {
        $d = $this->assistantDraft();
        $rows = $this->assistantChildRows((int) ($d['root'] ?? 0), $d['floors'] ?? []);
        $existing = $rows !== [];
        $items = [];
        $items[] = ['type' => 'Label', 'caption' => $existing
            ? $this->t('These categories are already there. Tick the ones that are floors; all others count as rooms.')
            : $this->t('No categories here yet. Enter your floors and rooms, one floor per line; they are created on the last page.')];
        $items[] = [
            'type' => 'List', 'name' => 'AssFloors', 'visible' => $existing, 'add' => false, 'delete' => false,
            'rowCount' => max(3, min(10, count($rows))), 'caption' => $this->t('Categories found'),
            'columns' => [
                ['caption' => $this->t('Floor'), 'name' => 'IsLevel', 'width' => '80px', 'edit' => ['type' => 'CheckBox']],
                ['caption' => $this->t('Name'), 'name' => 'Name', 'width' => 'auto'],
                ['caption' => $this->t('Categories inside'), 'name' => 'Sub', 'width' => '160px'],
                ['caption' => $this->t('Object ID'), 'name' => 'CategoryID', 'width' => '80px'],
            ],
            'values' => $rows,
        ];
        $items[] = ['type' => 'Label', 'caption' => $existing
            ? $this->t('Rooms still missing? Enter them here (optional), e.g. “Ground floor: Pantry, Office”.')
            : $this->t('Example: “Ground floor: Kitchen, Living room, Bathroom”. A line without a colon creates rooms directly in the house, e.g. “Garden, Garage”. May stay empty.')];
        $items[] = ['type' => 'ValidationTextBox', 'name' => 'AssText', 'multiline' => true, 'width' => '600px', 'caption' => $this->t('Floors and rooms'), 'value' => (string) ($d['text'] ?? '')];
        return json_encode($items);
    }

    public function AssistantKeepRooms(mixed $Floors, string $Text): void
    {
        $d = $this->assistantDraft();
        $d['floors'] = [];
        foreach ($this->normalizeFormList($Floors) as $row) {
            $id = (int) ($row['CategoryID'] ?? 0);
            if ($id > 1) {
                $d['floors'][$id] = !empty($row['IsLevel']);
            }
        }
        $d['text'] = $Text;
        $this->writeAssistantDraft($d);
    }

    /** Textzeilen „Etage: Raum, Raum“ in die Zeilen der Strukturanlage übersetzen. */
    private function assistantParseText(string $text): array
    {
        $levels = [];
        $rooms = [];
        $seen = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
            $level = '';
            $colon = strpos($line, ':');
            if ($colon !== false) {
                $level = $this->cleanName(substr($line, 0, $colon));
                $line = substr($line, $colon + 1);
                if ($level !== '' && !isset($seen[mb_strtolower($level)])) {
                    $seen[mb_strtolower($level)] = true;
                    $levels[] = ['Label' => $level];
                }
            }
            foreach (preg_split('/[,;]/', $line) as $room) {
                $room = $this->cleanName($room);
                $key = mb_strtolower($level . "\n" . $room);
                if ($room !== '' && !isset($seen[$key])) {
                    $seen[$key] = true;
                    $rooms[] = ['Label' => $room, 'LevelLabel' => $level];
                }
            }
        }
        return [$levels, $rooms];
    }

    /**
     * Was „OK“ tun würde. Eine schon vorhandene Etage wird über ihren Namen wiedererkannt
     * (auch wenn sie von Hand angelegt wurde), ein vorhandener Raum ebenso.
     */
    private function assistantPlan(array $d): array
    {
        $root = (int) ($d['root'] ?? 0);
        $root = $this->assistantIsCategory($root) ? $root : 0;
        [$levels, $rooms] = $this->assistantParseText((string) ($d['text'] ?? ''));

        $plan = ['root' => $root, 'newName' => $root === 0 ? (string) ($d['newName'] ?? '') : '', 'levels' => [], 'rooms' => []];
        $levelByName = [];
        foreach ($levels as $l) {
            $id = $root > 0 ? $this->assistantChild($root, $l['Label'], 'etage') : 0;
            $levelByName[mb_strtolower($l['Label'])] = $id;
            $plan['levels'][] = ['label' => $l['Label'], 'id' => $id];
        }
        foreach ($rooms as $r) {
            $parent = $r['LevelLabel'] === '' ? $root : ($levelByName[mb_strtolower($r['LevelLabel'])] ?? 0);
            $id = $parent > 0 ? $this->assistantChild($parent, $r['Label'], 'raum') : 0;
            $plan['rooms'][] = ['label' => $r['Label'], 'level' => $r['LevelLabel'], 'id' => $id];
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
        $floors = count(array_filter($d['floors'] ?? []));
        if ($floors > 0) {
            $lines[] = $this->t('Ticked as floors: %d', $floors);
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

        foreach (($d['floors'] ?? []) as $id => $isFloor) {
            if ($isFloor) {
                $levelIDs[] = (int) $id;
            }
        }
        // Ein zweiter Durchlauf derselben Kategorie findet sie wieder
        $d['root'] = $root;
        $this->writeAssistantDraft($d);

        $this->UpdateFormField('RootCategoryID', 'value', $root);
        $this->UpdateFormField('Levels', 'values', json_encode($this->buildLevelsRows($levelIDs, $root, $d['floors'] ?? [])));

        return $this->t('✅ %d categories created. Check that “%s” is selected as root category and the floors are ticked, then click “Apply changes”.', $created, IPS_GetName($root));
    }
}
