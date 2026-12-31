<?php

declare(strict_types=1);

/**
 * Regeln zum Einsortieren der Originale (0.15), ohne IPS-Aufrufe: In welchen Ordner gehört eine
 * Instanz, ein Skript oder ein Medium? Was nicht sicher erkannt wird, bleibt liegen (null).
 */
class RAUMOrdnung
{
    /** Ordner => [englischer Name, übergeordneter Ordner] */
    public const ORDNER = [
        'devices'   => ['Devices', ''],
        'services'  => ['Modules and services', ''],
        'controls'  => ['Controls', ''],
        'flow'      => ['Flow plans', 'controls'],
        'logic'     => ['Logic plans', 'controls'],
        'php'       => ['PHP scripts', 'controls'],
        'visu'      => ['Visualization', ''],
        'tiles'     => ['Tiles', 'visu'],
        'ipsview'   => ['IPSView', 'visu'],
        'views'     => ['Views', 'ipsview'],
        'templates' => ['Templates', 'ipsview'],
        'charts'    => ['Charts', 'visu'],
    ];

    // Modulname => Unterordner unter „Geräte“; erste passende Regel gewinnt
    private const TECHNIK = [
        '/z-?wave/'      => 'Z-Wave',
        '/shelly/'       => 'Shelly',
        '/zigbee/'       => 'Zigbee',
        '/matter/'       => 'Matter',
        '/mod-?bus/'     => 'Modbus',
        '/mqtt/'         => 'MQTT',
        '/\bknx\b|\beib\b/' => 'KNX',
        '/homematic/'    => 'Homematic',
        '/enocean/'      => 'EnOcean',
        '/1-?wire/'      => '1-Wire',
        '/\blcn\b/'      => 'LCN',
        '/onvif/'        => 'ONVIF',
    ];

    /**
     * @param int  $typ        ModuleType laut Symcon (nur 3 = Gerät/Modul wird sortiert)
     * @param bool $verbunden  hängt an einer Anbindung (Splitter, Gateway …)
     * @return array{ordner: string, technik: string}|null
     */
    public static function instanz(int $typ, string $modul, bool $verbunden): ?array
    {
        $m = mb_strtolower($modul);
        // Anbindungen und Kernfunktionen verwaltet Symcon; Dummy-Instanzen sind selbst Ordner
        if ($typ !== 3 || $m === '' || $m === 'dummy module') {
            return null;
        }
        if (preg_match('/tile|kachel|widget|nrgdashboard/', $m)) {
            return ['ordner' => 'tiles', 'technik' => ''];
        }
        foreach (self::TECHNIK as $regel => $technik) {
            if (preg_match($regel, $m)) {
                return ['ordner' => 'devices', 'technik' => $technik];
            }
        }
        return $verbunden ? ['ordner' => 'devices', 'technik' => $modul] : ['ordner' => 'services', 'technik' => ''];
    }

    /** @return array{ordner: string, technik: string}|null */
    public static function skript(int $art): ?array
    {
        $ordner = [0 => 'php', 1 => 'flow', 2 => 'logic'][$art] ?? '';
        return $ordner === '' ? null : ['ordner' => $ordner, 'technik' => ''];
    }

    /**
     * Nur Diagramme und IPSView: Bilder, Töne und Dokumente sind meist Daten eines Moduls.
     *
     * @return array{ordner: string, technik: string}|null
     */
    public static function medium(int $art, string $datei): ?array
    {
        $endung = mb_strtolower(pathinfo($datei, PATHINFO_EXTENSION));
        $ordner = match (true) {
            $art === 4                              => 'charts',
            $art === 0 && $endung === 'ipsview'     => 'views',
            $art === 0 && $endung === 'ipstemplate' => 'templates',
            default                                 => '',
        };
        return $ordner === '' ? null : ['ordner' => $ordner, 'technik' => ''];
    }

    /** @return string[] Ordnerschlüssel von der obersten Ebene bis zum Ziel */
    public static function pfad(string $ordner): array
    {
        $pfad = [];
        for (; $ordner !== ''; $ordner = self::ORDNER[$ordner][1]) {
            array_unshift($pfad, $ordner);
        }
        return $pfad;
    }

    /** Sucht ein Skript dieses Objekt über seinen Namen? */
    public static function suchtNachNamen(string $skript, string $name): bool
    {
        return $name !== '' && str_contains($skript, 'IDByName')
            && preg_match('/([\'"])' . preg_quote($name, '/') . '\1/u', $skript) === 1;
    }

    /** Findet ein Skript seine Umgebung über den eigenen Platz im Baum? */
    public static function nutztEigenenPlatz(string $skript): bool
    {
        return str_contains($skript, 'IPS_GetParent') && preg_match('/\$_IPS\[\s*[\'"]SELF[\'"]\s*\]/', $skript) === 1;
    }
}
