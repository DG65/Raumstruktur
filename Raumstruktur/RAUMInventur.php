<?php

declare(strict_types=1);

/**
 * Regeln der Inventur (0.10): Was ist ein Gerät, in welchen Raum und zu
 * welchem Gewerk gehört es vermutlich? Reine Funktionen ohne IPS-Aufrufe.
 * Alle Ergebnisse sind Vorschläge; gültig wird erst, was der Nutzer bestätigt.
 */
class RAUMInventur
{
    // Art einer Instanz; nur GERAET steht immer in der Liste
    public const GERAET     = 'device';
    public const DATENPUNKT = 'datapoint';
    public const ANZEIGE    = 'view';
    public const HILFE      = 'helper';

    // Gewerke: interner Schlüssel => englische Beschriftung (locale.json)
    public const GEWERKE = [
        'light'       => 'Lighting',
        'heating'     => 'Heating',
        'shading'     => 'Shading',
        'sockets'     => 'Sockets',
        'energy'      => 'Energy',
        'security'    => 'Security',
        'climate'     => 'Room climate',
        'ventilation' => 'Ventilation and cooling',
        'water'       => 'Water and garden',
        'appliance'   => 'Household appliances',
        'media'       => 'Multimedia',
        'vehicle'     => 'Vehicles and charging',
    ];
    public const KEIN_GEWERK = 'none';

    // Modulname => Gewerk; erste passende Regel gewinnt
    private const MODUL_REGELN = [
        '/airplayklima/'                                                                   => 'climate',
        '/batteriewaechter|^automat$|anlagendoku|archivdoktor|zeitmaschine|secretsmanager|integrity|diagnose|bridge|^smtp$/' => 'none',
        '/tessie|goecharger|chargerhub|ocpp|fahrtenbuch|ladestrom/'                         => 'vehicle',
        '/thermostat|cometwifi|heating control|heishamon|wphub|wpbsb|wpmodbus|arbeitszahl|brauchwasser/' => 'heating',
        '/verschattung|rollo|shutter/'                                                     => 'shading',
        '/robohub|botvac|miele/'                                                           => 'appliance',
        '/airplay|denon|marantz|sonos|webos/'                                              => 'media',
        '/onvif|frigate|homealarm|anwesenheitssimulation/'                                 => 'security',
        '/midea|rlthub/'                                                                   => 'ventilation',
        '/froggit|openweather/'                                                            => 'climate',
        '/meterhub|discovergy|inverter|goodwe|prognose|tibber|powerprice|awattar|boersenpreis|energy|^ems$|steuerbox|szenario|stromgedacht/' => 'energy',
    ];

    // Name einer übergeordneten Kategorie (normalisiert) => Gewerk
    private const KATEGORIE_REGELN = [
        '/licht|leuchte|lampe/'                                        => 'light',
        '/steckdose/'                                                  => 'sockets',
        '/jalousie|rollo|rolllad|rollladen|beschattung|markise/'       => 'shading',
        '/oeffnung|kontakt|leckage|rauch|alarm|sicherheit|onvif|kamera|anwesenheit/' => 'security',
        '/thermostat|heizung|waermepumpe/'                             => 'heating',
        '/zaehler|messung|energie/'                                    => 'energy',
        '/haushalt|saugroboter/'                                       => 'appliance',
        '/bewaesserung|garten/'                                        => 'water',
        '/stereo|multimedia/'                                          => 'media',
        '/wallbox|fahrzeug/'                                           => 'vehicle',
        '/lueftung|klima/'                                             => 'ventilation',
    ];

    // Gerätename (normalisiert) => Gewerk
    private const NAMEN_REGELN = [
        '/thermostat|heizkoerper/'                                                          => 'heating',
        '/jalousie|rollo|rolllad|markise/'                                                  => 'shading',
        '/rauch|leckage|wassermelder|fenster|tuer|kontakt|bewegung|anwesenheit|alarm|kamera|\bcam\b/' => 'security',
        '/licht|lampe|leuchte|\bspots?\b/'                                                  => 'light',
        '/luefter|lueftung|klimaanlage/'                                                    => 'ventilation',
        '/bewaesserung|gartenschlauch|rasen/'                                               => 'water',
        '/saugroboter|wischroboter|toaster|geschirr|mi[ck]rowelle|kuechenmaschine|waschmaschine|trockner|backofen|kuehlschrank/' => 'appliance',
        '/temperatur|feuchte|\bco2\b|luftqualitaet|wetter/'                                 => 'climate',
        '/steckdose|\bplug\b/'                                                              => 'sockets',
    ];

    // Raumname (normalisiert) => weitere Schreibweisen
    private const RAUM_SYNONYME = [
        'wohnen'   => ['wohnzimmer', 'wohnbereich'],
        'essen'    => ['esszimmer', 'essbereich'],
        'schlafen' => ['schlafzimmer'],
        'bad'      => ['badezimmer'],
        'wc'       => ['toilette'],
        'flur'     => ['diele'],
        'hwr'      => ['hauswirtschaftsraum'],
        'treppe'   => ['treppenhaus'],
        'vorrat'   => ['speisekammer'],
        'heizen'   => ['heizraum', 'heizungsraum'],
    ];

    public static function art(string $modul): string
    {
        $m = mb_strtolower($modul);
        if (preg_match('/^(mqtt (server|client) device|modbus address)$/', $m)) {
            return self::DATENPUNKT;
        }
        if (preg_match('/tile|kachel|nrgdashboard|popup module|hide control|user map|symconjslive/', $m)) {
            return self::ANZEIGE;
        }
        if (preg_match('/^(dummy module|group control|converter|csvzipexport|raumstruktur)$|rollingaverage|countdown|almanac|consumption within/', $m)) {
            return self::HILFE;
        }
        return self::GERAET;
    }

    public static function istTest(string $pfad): bool
    {
        return (bool) preg_match('/\b(demo|test)\b/', self::normal($pfad));
    }

    /** Kleinschreibung, Umlaute umschrieben, Trennzeichen als Leerzeichen, römische Ziffern als Zahl */
    public static function normal(string $text): string
    {
        $t = mb_strtolower($text);
        $t = str_replace(['ä', 'ö', 'ü', 'ß'], ['ae', 'oe', 'ue', 'ss'], $t);
        $t = trim((string) preg_replace('/[^a-z0-9]+/', ' ', $t));
        return (string) preg_replace_callback('/\b(iii|ii|iv|i|v)\b/', static fn($m) => (string) ['i' => 1, 'ii' => 2, 'iii' => 3, 'iv' => 4, 'v' => 5][$m[1]], $t);
    }

    /**
     * Räume, deren Name (oder eine gängige Schreibweise) im Text vorkommt.
     *
     * @param array<int, array{label:string, level:string}> $raeume Kategorie-ID => Raum
     * @return int[] leer = keiner, mehr als einer = mehrdeutig
     */
    public static function raeumeImText(string $text, array $raeume): array
    {
        $t = ' ' . self::normal($text) . ' ';
        $treffer = []; // ID => gefundene Schreibweise
        foreach ($raeume as $id => $raum) {
            $label = self::normal($raum['label']);
            if ($label === '') {
                continue;
            }
            $formen = array_merge([$label, $label . 'zimmer', $label . 'raum'], self::RAUM_SYNONYME[$label] ?? []);
            if (preg_match('/^kind (\d+)$/', $label, $m)) {
                $formen[] = 'kinderzimmer ' . $m[1];
            }
            foreach ($formen as $form) {
                if (str_contains($t, ' ' . $form . ' ') && strlen($form) > strlen($treffer[$id] ?? '')) {
                    $treffer[$id] = $form;
                }
            }
        }
        // „Kind“ in „Kind 2“ zählt nicht: kürzere Treffer, die in längeren stecken, fallen weg
        foreach ($treffer as $id => $form) {
            foreach ($treffer as $andere) {
                if ($andere !== $form && str_contains(' ' . $andere . ' ', ' ' . $form . ' ')) {
                    unset($treffer[$id]);
                    break;
                }
            }
        }
        if (count($treffer) > 1) {
            // gleicher Name auf mehreren Etagen: Etagenhinweis im Text entscheidet
            $passend = array_filter(array_keys($treffer), static fn($id) => self::etagePasst($t, $raeume[$id]['level']));
            if (count($passend) === 1) {
                return array_values($passend);
            }
        }
        return array_keys($treffer);
    }

    private static function etagePasst(string $text, string $etage): bool
    {
        $e = self::normal($etage);
        if ($e === '') {
            return false;
        }
        $formen = [$e];
        foreach (['erdgeschoss' => 'eg', 'obergeschoss' => 'og', 'dachgeschoss' => 'dg', 'untergeschoss' => 'ug', 'kellergeschoss' => 'kg'] as $lang => $kurz) {
            if ($e === $lang) {
                $formen[] = $kurz;
            }
        }
        foreach ($formen as $f) {
            if (str_contains($text, ' ' . $f . ' ')) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param string[] $kategorien Namen der übergeordneten Kategorien, nächste zuerst
     * @return string Gewerk-Schlüssel, KEIN_GEWERK oder '' (kein Vorschlag)
     */
    public static function gewerk(string $modul, string $name, array $kategorien): string
    {
        $m = mb_strtolower($modul);
        foreach (self::MODUL_REGELN as $muster => $gewerk) {
            if (preg_match($muster, $m)) {
                return $gewerk;
            }
        }
        // Die eigene Ablage des Nutzers geht vor dem Gerätenamen
        foreach ($kategorien as $kategorie) {
            $k = self::normal($kategorie);
            foreach (self::KATEGORIE_REGELN as $muster => $gewerk) {
                if (preg_match($muster, $k)) {
                    return $gewerk;
                }
            }
        }
        $n = self::normal($name);
        foreach (self::NAMEN_REGELN as $muster => $gewerk) {
            if (preg_match($muster, $n)) {
                return $gewerk;
            }
        }
        return '';
    }
}
