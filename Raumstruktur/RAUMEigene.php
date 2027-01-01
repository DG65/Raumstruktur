<?php

declare(strict_types=1);

/**
 * Eigene Räume und Gewerke (0.13). Ein Raum ist wie bei „Struktur anlegen“ eine Kategorie unter
 * der Etage (bzw. der Wurzelkategorie). Ein eigenes Gewerk lebt nur in dieser Instanz (Attribut
 * „CustomTrades“); sein Schlüssel wird nie wiederverwendet.
 */
trait RAUMEigene
{
    /** @return array<string, string> eigene Gewerke: Schlüssel => Name */
    private function customTrades(): array
    {
        $data = json_decode((string) $this->ReadAttributeString('CustomTrades'), true);
        return array_map('strval', (array) ($data['list'] ?? []));
    }

    /** @return array<string, string> alle Gewerke mit angezeigtem Namen, mitgelieferte zuerst */
    private function tradeLabels(): array
    {
        $labels = [];
        foreach (RAUMInventur::GEWERKE as $key => $label) {
            $labels[$key] = $this->t($label);
        }
        return $labels + $this->customTrades();
    }

    /** @return array<string, string> wie tradeLabels(), dazu „Gewerk.Untergewerk“ => „Gewerk › Untergewerk“ */
    private function allTradeLabels(): array
    {
        $labels = [];
        foreach ($this->tradeLabels() as $key => $label) {
            $labels[$key] = $label;
            foreach (RAUMInventur::UNTERGEWERKE[$key] ?? [] as $sub => $name) {
                $labels[$key . '.' . $sub] = $label . ' › ' . $this->t($name);
            }
        }
        return $labels;
    }

    private function isTrade(string $key): bool
    {
        [$trade, $sub] = RAUMInventur::teile($key);
        if ($sub !== '') {
            return isset(RAUMInventur::UNTERGEWERKE[$trade][$sub]);
        }
        return isset(RAUMInventur::GEWERKE[$key]) || isset($this->customTrades()[$key]);
    }

    private function cleanName(string $name): string
    {
        $name = trim((string) preg_replace('/[\s\p{C}]+/u', ' ', $name));
        return mb_substr($name, 0, 40);
    }

    /** Ein eigenes Gewerk ist gemeint, wenn die Ablage so heißt oder der Gerätename es nennt */
    private function customTradeOf(string $name, array $parents): string
    {
        $own = $this->customTrades();
        foreach ($parents as $parent) {
            foreach ($own as $key => $label) {
                if (mb_strtolower($parent) === mb_strtolower($label)) {
                    return $key;
                }
            }
        }
        $text = ' ' . RAUMInventur::normal($name) . ' ';
        foreach ($own as $key => $label) {
            $word = RAUMInventur::normal($label);
            if ($word !== '' && str_contains($text, ' ' . $word . ' ')) {
                return $key;
            }
        }
        return '';
    }

    /** RAUM_AddTrade($id, $Name): string */
    public function AddTrade(string $Name): string
    {
        $result = $this->createTrade($Name);
        $this->refreshTradeFields();
        return $result['message'];
    }

    /** @return array{key: string, message: string} key leer = nichts angelegt */
    private function createTrade(string $name): array
    {
        $name = $this->cleanName($name);
        if ($name === '') {
            return ['key' => '', 'message' => $this->t('⛔ Please enter a name.')];
        }
        $taken = array_merge(array_values(RAUMInventur::GEWERKE), array_values($this->tradeLabels()));
        if (in_array(mb_strtolower($name), array_map('mb_strtolower', $taken), true)) {
            return ['key' => '', 'message' => $this->t('⛔ “%s” already exists.', $name)];
        }
        $data = json_decode((string) $this->ReadAttributeString('CustomTrades'), true);
        $next = (int) ($data['next'] ?? 1);
        $list = $this->customTrades();
        $list['own' . $next] = $name;
        $this->WriteAttributeString('CustomTrades', (string) json_encode(['next' => $next + 1, 'list' => $list], JSON_UNESCAPED_UNICODE));
        return ['key' => 'own' . $next, 'message' => $this->t('✅ Trade “%s” added.', $name)];
    }

    /** RAUM_RemoveTrade($id, $Key): string — nur eigene; betroffene Geräte haben dann kein Gewerk mehr */
    public function RemoveTrade(string $Key): string
    {
        $list = $this->customTrades();
        if (!isset($list[$Key])) {
            return $this->t('⛔ Only your own trades can be removed.');
        }
        $name = $list[$Key];
        unset($list[$Key]);
        $data = json_decode((string) $this->ReadAttributeString('CustomTrades'), true);
        $this->WriteAttributeString('CustomTrades', (string) json_encode(['next' => (int) ($data['next'] ?? 1), 'list' => $list], JSON_UNESCAPED_UNICODE));

        $all   = $this->assignments();
        $freed = 0;
        foreach ($all as $id => $a) {
            if (($a['trade'] ?? '') !== $Key) {
                continue;
            }
            $freed++;
            if ((int) ($a['room'] ?? 0) === 0) {
                unset($all[$id]);
            } else {
                $all[$id]['trade'] = '';
            }
        }
        $this->WriteAttributeString('Assignments', (string) json_encode($all));
        $this->refreshTradeFields();
        return $this->t('✅ Trade “%s” removed; %d device(s) have no trade now.', $name, $freed);
    }

    /** RAUM_AddRoom($id, $Name, $LevelCategoryID): string — 0 = ohne Etage */
    public function AddRoom(string $Name, int $LevelCategoryID): string
    {
        return $this->createRoom($Name, $LevelCategoryID)['message'];
    }

    /** @return array{id: int, message: string} id 0 = nichts angelegt */
    private function createRoom(string $name, int $level): array
    {
        $root = $this->ReadPropertyInteger('RootCategoryID');
        if ($root <= 0 || !$this->isCategory($root)) {
            return ['id' => 0, 'message' => $this->t('No root category configured — set it first at the top of the form.')];
        }
        $name = $this->cleanName($name);
        if ($name === '') {
            return ['id' => 0, 'message' => $this->t('⛔ Please enter a name.')];
        }
        $levels = array_column($this->buildStructure()['levels'], 'categoryID');
        if ($level !== 0 && !in_array($level, $levels, true)) {
            return ['id' => 0, 'message' => $this->t('⛔ This floor does not exist.')];
        }
        $parent   = $level !== 0 ? $level : $root;
        $position = 0;
        foreach (IPS_GetChildrenIDs($parent) as $cid) {
            if (!$this->isCategory($cid)) {
                continue;
            }
            if (mb_strtolower(IPS_GetName($cid)) === mb_strtolower($name)) {
                return ['id' => 0, 'message' => $this->t('⛔ “%s” already exists.', $name)];
            }
            $position = max($position, $this->objectOrder($cid) + 1);
        }
        $base  = 'strukt_' . $this->slugify($name, 'raum');
        $ident = $base;
        for ($i = 2; $this->findChildByIdent($parent, $ident) !== null; $i++) {
            $ident = $base . $i;
        }
        $id = IPS_CreateCategory();
        IPS_SetParent($id, $parent);
        IPS_SetIdent($id, $ident);
        IPS_SetName($id, $name);
        IPS_SetPosition($id, $position);
        return ['id' => $id, 'message' => $this->t('✅ Room “%s” added.', $name)];
    }

    /** Nimmt einen gerade angelegten Raum zurück, solange er leer und unbenutzt ist */
    private function removeNewRoom(int $id): string
    {
        if (!$this->isCategory($id)) {
            return '';
        }
        $used = in_array($id, array_map(static fn($a) => (int) ($a['room'] ?? 0), $this->assignments()), true);
        if ($used || IPS_GetChildrenIDs($id)) {
            return $this->t('⛔ The room is in use and stays.');
        }
        IPS_DeleteCategory($id);
        return '';
    }

    private function refreshTradeFields(): void
    {
        $this->UpdateFormField('CustomTrade', 'options', json_encode($this->customTradeOptions(), JSON_UNESCAPED_UNICODE));
    }

    private function customTradeOptions(): array
    {
        $options = [['caption' => '– choose –', 'value' => '']];
        foreach ($this->customTrades() as $key => $label) {
            $options[] = ['caption' => $label, 'value' => $key];
        }
        return $options;
    }
}
