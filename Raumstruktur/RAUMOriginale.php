<?php

declare(strict_types=1);

/**
 * Originale einsortieren (0.15): Geräte, Module, Skripte, Diagramme und IPSView-Ansichten in eine
 * feste Ordnung verschieben.
 *
 * Grundsätze: Verschoben wird nur, was sicher erkannt ist, und erst, nachdem genau diese Auswahl
 * als Ergebnisbaum gezeigt wurde. Was zu einer Instanz oder Variable gehört, wird nie angefasst.
 * Jede Verschiebung steht im Journal („SortJournal“) und lässt sich zurücknehmen. Selbstständig
 * sortiert das Modul erst nach einer ausgeführten Simulation mit denselben Einstellungen und nur
 * Objekte, die neu hinzugekommen sind.
 */
trait RAUMOriginale
{
    private const SORT_INTERVAL_MS = 3600000;

    private function registerSort(): void
    {
        $this->RegisterPropertyInteger('SortRootID', 0);
        $this->RegisterPropertyBoolean('SortTopLevel', true); // Loses der obersten Ebene mit einsortieren
        $this->RegisterPropertyString('SortSources', '[]'); // [{CategoryID}]
        $this->RegisterPropertyBoolean('AutoSort', false);
        $this->RegisterAttributeString('SortJournal', '{}');
        $this->RegisterAttributeString('SortSimulated', ''); // Fingerabdruck der gezeigten Simulation
        $this->RegisterAttributeString('SortApproved', '');  // Einstellungen der letzten Ausführung
        $this->RegisterAttributeString('SortSkip', '[]');    // abgewählt oder zurückgenommen
        $this->RegisterAttributeString('SortSeen', '[]');    // erst beim zweiten Lauf selbst einsortieren
        $this->RegisterTimer('AutoSort', 0, 'RAUM_AutoSort($_IPS[\'TARGET\']);');
    }

    private function applySortTimer(): void
    {
        $this->SetTimerInterval('AutoSort', $this->ReadPropertyBoolean('AutoSort') ? self::SORT_INTERVAL_MS : 0);
    }

    // ----- Bedienung --------------------------------------------------------

    /** RAUM_SortSuggest($id, $Root, $TopLevel, $Sources): Vorschlag samt Simulation, ändert nichts */
    public function SortSuggest(int $Root, bool $TopLevel, mixed $Sources): string
    {
        if (($error = $this->sortRootError($Root)) !== '') {
            return $error;
        }
        $sources = $this->sortSources($Sources, $TopLevel);
        $plan    = $this->sortPlan($Root, $sources);
        $ticked = [];
        $rows   = [];
        foreach ($plan['items'] as $id => $item) {
            if ($item['tick']) {
                $ticked[$id] = true;
            }
            $rows[] = [
                'Anwenden' => $item['tick'],
                'ObjectID' => $id,
                'Name'     => $item['name'],
                'Von'      => $item['from'],
                'Nach'     => implode(' › ', $item['path']),
                'Hinweis'  => implode(' · ', $item['notes']),
            ];
        }
        $this->UpdateFormField('SortList', 'values', json_encode($rows, JSON_UNESCAPED_UNICODE));
        $this->showSimulation($plan, $ticked, $Root, $sources);
        return $this->t('%d objects recognized, %d of them ticked. The tree below shows the result. Nothing has been moved yet.', count($rows), count($ticked));
    }

    /** RAUM_SortSimulate($id, $Root, $TopLevel, $Sources, $List): Ergebnisbaum für die eigene Auswahl */
    public function SortSimulate(int $Root, bool $TopLevel, mixed $Sources, mixed $List): string
    {
        if (($error = $this->sortRootError($Root)) !== '') {
            return $error;
        }
        $sources = $this->sortSources($Sources, $TopLevel);
        $plan    = $this->sortPlan($Root, $sources);
        $ticked  = array_intersect_key($this->tickedIds($List), $plan['items']);
        $this->showSimulation($plan, $ticked, $Root, $sources);
        return $this->t('The tree shows the result with %d moved object(s). Nothing has been moved yet.', count($ticked));
    }

    /** RAUM_SortExecute($id, $Root, $TopLevel, $Sources, $List): verschiebt genau die simulierte Auswahl */
    public function SortExecute(int $Root, bool $TopLevel, mixed $Sources, mixed $List): string
    {
        if (($error = $this->sortRootError($Root)) !== '') {
            return $error;
        }
        $sources = $this->sortSources($Sources, $TopLevel);
        $plan    = $this->sortPlan($Root, $sources);
        $listed  = $this->tickedIds($List);
        $ticked  = array_intersect_key($listed, $plan['items']);
        if (!$ticked) {
            return $this->t('ℹ️ Nothing is ticked, nothing was moved.');
        }
        if ($this->ReadAttributeString('SortSimulated') !== $this->sortHash($ticked, $Root, $sources)) {
            return $this->t('⛔ The selection has changed since the last simulation. Please simulate again first.');
        }

        // Was jetzt abgewählt bleibt, wird auch nicht selbstständig einsortiert
        $skip = $this->idSet('SortSkip');
        $skip = array_diff_key($skip + array_diff_key($plan['items'], $ticked), $ticked);
        $this->WriteAttributeString('SortSkip', (string) json_encode(array_keys($skip)));

        $result = $this->moveObjects(array_intersect_key($plan['items'], $ticked), $Root);
        $this->WriteAttributeString('SortApproved', $this->sortSettings($Root, $sources));
        $this->WriteAttributeString('SortSimulated', '');
        $this->WriteAttributeString('SortSeen', (string) json_encode(array_keys($plan['items'])));
        $this->UpdateFormField('SortList', 'values', '[]');
        $this->UpdateFormField('SortTree', 'values', '[]');
        $this->UpdateFormField('AutoSortState', 'caption', $this->autoSortState($Root, $sources));

        $message = $this->t('✅ %d object(s) moved, %d link(s) left in rooms.', $result['moved'], $result['links']);
        return $result['failed'] ? $message . ' ' . $this->t('⚠️ %d could not be moved.', $result['failed']) : $message;
    }

    /** RAUM_SortUndo($id): den letzten Lauf zurücknehmen */
    public function SortUndo(): string
    {
        $journal = $this->sortJournal();
        $run     = array_pop($journal['runs']);
        if ($run === null) {
            return $this->t('ℹ️ There is nothing to undo.');
        }
        $skip = $this->idSet('SortSkip');
        $back = 0;
        $kept = 0;
        foreach (array_reverse($run) as $move) {
            [$id, $from, $to, $link] = $move;
            // von Hand weiterverschoben oder alter Platz gelöscht: bleibt, wo es ist
            if (!IPS_ObjectExists($id) || IPS_GetParent($id) !== $to || ($from > 0 && !IPS_ObjectExists($from))) {
                $kept++;
                continue;
            }
            IPS_SetParent($id, $from);
            if ($link > 0 && IPS_ObjectExists($link) && IPS_GetObject($link)['ObjectType'] === OBJECTTYPE_LINK
                && IPS_GetLink($link)['TargetID'] === $id) {
                IPS_DeleteLink($link);
            }
            $skip[$id] = true;
            $back++;
        }
        do {
            $again = false;
            foreach ($journal['cats'] as $i => $cat) {
                if (!IPS_ObjectExists($cat)) {
                    unset($journal['cats'][$i]);
                } elseif (!IPS_GetChildrenIDs($cat) && IPS_DeleteCategory($cat)) {
                    unset($journal['cats'][$i]);
                    $again = true;
                }
            }
        } while ($again);
        $this->writeSortJournal($journal);
        $this->WriteAttributeString('SortSkip', (string) json_encode(array_keys($skip)));
        $message = $this->t('↩️ %d object(s) moved back.', $back);
        return $kept ? $message . ' ' . $this->t('%d stay where you have put them since.', $kept) : $message;
    }

    /** RAUM_AutoSort($id): Lauf des Zeitgebers für neu hinzugekommene Objekte */
    public function AutoSort(): string
    {
        if (!$this->ReadPropertyBoolean('AutoSort')) {
            return '';
        }
        $root    = $this->ReadPropertyInteger('SortRootID');
        if (($error = $this->sortRootError($root)) !== '') {
            return $error;
        }
        $sources = $this->sortSources($this->ReadPropertyString('SortSources'), $this->ReadPropertyBoolean('SortTopLevel'));
        if ($this->ReadAttributeString('SortApproved') !== $this->sortSettings($root, $sources)) {
            return $this->autoSortState($root, $sources);
        }
        $plan = $this->sortPlan($root, $sources);
        $seen = $this->idSet('SortSeen');
        $due  = array_filter($plan['items'], static fn($item, $id) => $item['tick'] && isset($seen[$id]), ARRAY_FILTER_USE_BOTH);
        $this->WriteAttributeString('SortSeen', (string) json_encode(array_keys($plan['items'])));
        if (!$due) {
            return '';
        }
        $result  = $this->moveObjects($due, $root);
        $message = $this->t('✅ %d object(s) moved, %d link(s) left in rooms.', $result['moved'], $result['links']);
        $this->LogMessage($message, KL_NOTIFY);
        return $message;
    }

    // ----- Plan -------------------------------------------------------------

    private function sortRootError(int $root): string
    {
        if ($root <= 0) {
            return '';
        }
        if (!$this->isCategory($root)) {
            return $this->t('⛔ The category for the structure does not exist.');
        }
        $rooms = $this->ReadPropertyInteger('RootCategoryID');
        return $rooms > 0 && $this->isWithin($root, $rooms) ? $this->t('⛔ The category for the structure must not lie inside the room structure.') : '';
    }

    /** @return int[] zu prüfende Orte; 0 steht für die losen Objekte der obersten Ebene */
    private function sortSources(mixed $rows, bool $topLevel): array
    {
        $out = $topLevel ? [0 => 0] : [];
        foreach ($this->normalizeFormList($rows) as $row) {
            $id = (int) ($row['CategoryID'] ?? 0);
            if ($id > 0 && $this->isCategory($id)) {
                $out[$id] = $id;
            }
        }
        return array_values($out);
    }

    private function sortSettings(int $root, array $sources): string
    {
        sort($sources);
        return md5((string) json_encode([$root, $sources]));
    }

    private function sortHash(array $ticked, int $root, array $sources): string
    {
        $ids = array_keys($ticked);
        sort($ids);
        return md5($this->sortSettings($root, $sources) . json_encode($ids));
    }

    /** @return array<int, true> angehakte Zeilen der Formularliste */
    private function tickedIds(mixed $list): array
    {
        $out = [];
        foreach ($this->normalizeFormList($list) as $row) {
            if (!empty($row['Anwenden']) && !empty($row['ObjectID'])) {
                $out[(int) $row['ObjectID']] = true;
            }
        }
        return $out;
    }

    /** @return array<int, true> */
    private function idSet(string $attribute): array
    {
        return array_fill_keys(array_map('intval', (array) json_decode((string) $this->ReadAttributeString($attribute), true)), true);
    }

    private function folderName(string $key): string
    {
        return $this->t(RAUMOrdnung::ORDNER[$key][0]);
    }

    private function childCategory(int $parent, string $name): int
    {
        foreach (IPS_GetChildrenIDs($parent) as $id) {
            if ($this->isCategory($id) && IPS_GetName($id) === $name) {
                return $id;
            }
        }
        return 0;
    }

    /** @return array<int, string> vorhandene oberste Zielordner: Kategorie-ID => Ordnerschlüssel */
    private function sortTargets(int $root): array
    {
        $out = [];
        foreach (RAUMOrdnung::ORDNER as $key => [, $parent]) {
            if ($parent === '' && ($id = $this->childCategory($root, $this->folderName($key))) > 0) {
                $out[$id] = $key;
            }
        }
        return $out;
    }

    /**
     * Lose Objekte der obersten Ebene (abschaltbar) und alles in den gewählten Ordnern (nicht unterhalb von
     * Instanzen und Variablen, nicht in den Zielordnern).
     *
     * @return int[]
     */
    private function sortCandidates(int $root, array $sources): array
    {
        $types   = [OBJECTTYPE_INSTANCE, OBJECTTYPE_SCRIPT, OBJECTTYPE_MEDIA];
        $targets = $this->sortTargets($root);
        $found   = [];
        $walk    = function (int $parent, bool $deep) use (&$walk, &$found, $types, $targets): void {
            foreach (IPS_GetChildrenIDs($parent) as $id) {
                $type = IPS_GetObject($id)['ObjectType'];
                if (in_array($type, $types, true)) {
                    $found[$id] = $id;
                } elseif ($deep && $type === OBJECTTYPE_CATEGORY && !isset($targets[$id])) {
                    $walk($id, true);
                }
            }
        };
        foreach ($sources as $source) {
            if ($source === 0) {
                $walk(0, false); // nur das Lose, ohne in Kategorien zu gehen
            } elseif (!isset($targets[$source])) {
                $walk($source, true);
            }
        }
        return array_values($found);
    }

    /** @return array{ordner: string, technik: string}|string Ziel oder der Grund, warum es liegen bleibt */
    private function sortTarget(int $id): array|string
    {
        $object = IPS_GetObject($id);
        if ($id === $this->InstanceID) {
            return $this->t('This instance itself');
        }
        if ($object['ObjectIdent'] !== '') {
            return $this->t('Belongs to a module (has an identifier)');
        }
        switch ($object['ObjectType']) {
            case OBJECTTYPE_INSTANCE:
                $instance = IPS_GetInstance($id);
                return RAUMOrdnung::instanz(
                    (int) ($instance['ModuleInfo']['ModuleType'] ?? 0),
                    (string) ($instance['ModuleInfo']['ModuleName'] ?? ''),
                    (int) ($instance['ConnectionID'] ?? 0) > 0
                ) ?? $this->t('Connection, system function or container');
            case OBJECTTYPE_SCRIPT:
                return RAUMOrdnung::skript((int) IPS_GetScript($id)['ScriptType']) ?? $this->t('Unknown kind of script');
            default:
                $media = IPS_GetMedia($id);
                return RAUMOrdnung::medium((int) $media['MediaType'], (string) $media['MediaFile']) ?? $this->t('Neither chart nor IPSView');
        }
    }

    private function objectPath(int $id): string
    {
        $names = [];
        for ($i = 0; $id > 0 && $i < 20; $id = IPS_GetParent($id), $i++) {
            array_unshift($names, IPS_GetName($id));
        }
        return $names ? implode(' › ', $names) : $this->t('top level');
    }

    /**
     * Was wohin käme. Liest nur.
     *
     * @return array{items: array<int, array>, stays: array<int, array{name: string, reason: string}>}
     */
    private function sortPlan(int $root, array $sources): array
    {
        $rooms   = $this->ReadPropertyInteger('RootCategoryID');
        $skip    = $this->idSet('SortSkip');
        $moved   = [];
        foreach ($this->sortJournal()['runs'] as $run) {
            foreach ($run as $move) {
                $moved[$move[0]] = true;
            }
        }
        $scripts = [];
        foreach (IPS_GetScriptList() as $sid) {
            $content = (string) IPS_GetScriptContent($sid);
            // Ablauf- und Logikpläne sind JSON: Anführungszeichen stehen dort maskiert
            $scripts[$sid] = (int) IPS_GetScript($sid)['ScriptType'] === 0 ? $content : stripslashes($content);
        }

        $items = [];
        $stays = [];
        foreach ($this->sortCandidates($root, $sources) as $id) {
            $name   = IPS_GetName($id);
            $target = $this->sortTarget($id);
            if (is_string($target)) {
                $stays[$id] = ['name' => $name, 'reason' => $target];
                continue;
            }
            $path = array_map(fn($key) => $this->folderName($key), RAUMOrdnung::pfad($target['ordner']));
            if ($target['technik'] !== '') {
                $path[] = $target['technik'];
            }
            $notes = [];
            $tick  = true;
            foreach ($scripts as $content) {
                if (RAUMOrdnung::suchtNachNamen($content, $name)) {
                    $notes[] = $this->t('⚠️ a script looks it up by name');
                    $tick    = false;
                    break;
                }
            }
            if (isset($scripts[$id]) && RAUMOrdnung::nutztEigenenPlatz($scripts[$id])) {
                $notes[] = $this->t('⚠️ the script uses its own place in the tree');
                $tick    = false;
            }
            if (isset($moved[$id])) {
                $notes[] = $this->t('was moved before and is back');
                $tick    = false;
            } elseif (isset($skip[$id])) {
                $notes[] = $this->t('deselected before');
                $tick    = false;
            }
            $parent = IPS_GetParent($id);
            $inRoom = $rooms > 0 && $parent > 0 && $this->isWithin($parent, $rooms);
            if ($inRoom) {
                $notes[] = $this->t('a link stays in the room');
            }
            $items[$id] = [
                'name'   => $name,
                'from'   => $this->objectPath($parent),
                'path'   => $path,
                'notes'  => $notes,
                'tick'   => $tick,
                'inRoom' => $inRoom,
            ];
        }
        uasort($items, static fn($a, $b) => [$a['path'], mb_strtolower($a['name'])] <=> [$b['path'], mb_strtolower($b['name'])]);
        return ['items' => $items, 'stays' => $stays];
    }

    // ----- Simulation -------------------------------------------------------

    private function showSimulation(array $plan, array $ticked, int $root, array $sources): void
    {
        $this->WriteAttributeString('SortSimulated', $this->sortHash($ticked, $root, $sources));
        $this->UpdateFormField('SortTree', 'values', json_encode($this->simulationRows($plan, $ticked, $root), JSON_UNESCAPED_UNICODE));
    }

    /** @return array<int, array{id: int, parent: int, Name: string, Info: string, expanded: bool}> */
    private function simulationRows(array $plan, array $ticked, int $root): array
    {
        $folder = static fn(int $id): array => ['id' => $id, 'items' => [], 'sub' => []];

        // vorhandener Inhalt der Zielordner …
        $read = function (int $id, int $depth) use (&$read, $folder, $ticked): array {
            $node = $folder($id);
            foreach (IPS_GetChildrenIDs($id) as $child) {
                if (IPS_GetObject($child)['ObjectType'] !== OBJECTTYPE_CATEGORY) {
                    if (!isset($ticked[$child])) {
                        $node['items'][] = [IPS_GetName($child), $this->t('already there')];
                    }
                } elseif ($depth < 3) {
                    $node['sub'][IPS_GetName($child)] = $read($child, $depth + 1);
                }
            }
            return $node;
        };
        $tree = $folder($root);
        foreach ($this->sortTargets($root) as $id => $key) {
            $tree['sub'][$this->folderName($key)] = $read($id, 0);
        }

        // … und was dazukäme
        foreach (array_intersect_key($plan['items'], $ticked) as $item) {
            $node = &$tree;
            foreach ($item['path'] as $name) {
                $node['sub'][$name] ??= $folder(0);
                $node = &$node['sub'][$name];
            }
            $info            = $this->t('⬅ from %s', $item['from']);
            $node['items'][] = [$item['name'], $item['inRoom'] ? $info . ' · ' . $this->t('a link stays in the room') : $info];
            unset($node);
        }

        $rows = [];
        $add  = function (int $parent, string $name, string $info, bool $open = true) use (&$rows): int {
            $rows[] = ['id' => count($rows) + 1, 'parent' => $parent, 'Name' => $name, 'Info' => $info, 'expanded' => $open];
            return count($rows);
        };
        $count = function (array $node) use (&$count): int {
            return count($node['items']) + array_sum(array_map($count, $node['sub']));
        };
        $emit = function (array $node, int $parent) use (&$emit, $add, $count): void {
            foreach ($node['sub'] as $name => $sub) {
                $emit($sub, $add($parent, $name . ' (' . $count($sub) . ')', $sub['id'] > 0 ? '' : $this->t('🆕 new folder')));
            }
            foreach ($node['items'] as [$name, $info]) {
                $add($parent, $name, $info);
            }
        };
        $emit($tree, $root > 0 ? $add(0, IPS_GetName($root), '') : 0);

        $stays = [];
        foreach ($plan['items'] as $id => $item) {
            if (!isset($ticked[$id])) {
                $stays[$this->t('Not ticked')][] = [$item['name'], implode(' · ', $item['notes'])];
            }
        }
        foreach ($plan['stays'] as $entry) {
            $stays[$entry['reason']][] = [$entry['name'], ''];
        }
        if ($stays) {
            $all = $add(0, $this->t('Stays where it is'), '', false);
            foreach ($stays as $reason => $entries) {
                $node = $add($all, $reason . ' (' . count($entries) . ')', '', false);
                foreach ($entries as [$name, $info]) {
                    $add($node, $name, $info);
                }
            }
        }
        return $rows;
    }

    // ----- Ausführen --------------------------------------------------------

    private function sortJournal(): array
    {
        $journal = json_decode((string) $this->ReadAttributeString('SortJournal'), true);
        return ['runs' => (array) ($journal['runs'] ?? []), 'cats' => array_map('intval', (array) ($journal['cats'] ?? []))];
    }

    private function writeSortJournal(array $journal): void
    {
        $this->WriteAttributeString('SortJournal', (string) json_encode(['runs' => array_values($journal['runs']), 'cats' => array_values($journal['cats'])]));
    }

    /** @return array{moved: int, links: int, failed: int} */
    private function moveObjects(array $items, int $root): array
    {
        $journal = $this->sortJournal();
        $result  = ['moved' => 0, 'links' => 0, 'failed' => 0];
        $run     = [];
        try {
            foreach ($items as $id => $item) {
                $to = $root;
                foreach ($item['path'] as $name) {
                    $next = $this->childCategory($to, $name);
                    if ($next === 0) {
                        $next = IPS_CreateCategory();
                        IPS_SetParent($next, $to);
                        IPS_SetName($next, $name);
                        $journal['cats'][] = $next;
                    }
                    $to = $next;
                }
                $from = IPS_GetParent($id);
                if ($from === $to) {
                    continue;
                }
                if (!IPS_SetParent($id, $to)) {
                    $result['failed']++;
                    continue;
                }
                $link = 0;
                if ($item['inRoom']) {
                    $link = IPS_CreateLink();
                    IPS_SetParent($link, $from);
                    IPS_SetName($link, $item['name']);
                    IPS_SetLinkTargetID($link, $id);
                    $result['links']++;
                }
                $run[] = [$id, $from, $to, $link];
                $result['moved']++;
            }
        } finally {
            if ($run) {
                $journal['runs'][] = $run;
            }
            $this->writeSortJournal($journal);
        }
        return $result;
    }

    // ----- Formular ---------------------------------------------------------

    private function autoSortState(int $root, array $sources): string
    {
        if (!$this->ReadPropertyBoolean('AutoSort')) {
            return $this->t('Automatic sorting is off.');
        }
        return $this->ReadAttributeString('SortApproved') === $this->sortSettings($root, $sources)
            ? $this->t('✅ New objects are sorted automatically, at the earliest one hour after you created them.')
            : $this->t('⏸️ Automatic sorting is waiting: simulate and execute once with these settings.');
    }

    private function injectSort(array &$form): void
    {
        $label = &$this->findFormElementByName($form['elements'], 'AutoSortState');
        if ($label !== null) {
            $label['caption'] = $this->autoSortState($this->ReadPropertyInteger('SortRootID'), $this->sortSources($this->ReadPropertyString('SortSources'), $this->ReadPropertyBoolean('SortTopLevel')));
        }
    }
}
