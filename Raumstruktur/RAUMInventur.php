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
        'system'      => 'System and administration',
    ];
    public const KEIN_GEWERK = 'none';

    // Zweite Ebene nur dort, wo sie etwas ordnet; ein Gerät darf auch direkt im Gewerk bleiben.
    // Gespeichert wird „Gewerk.Untergewerk“, der Vertrag trennt beides.
    public const UNTERGEWERKE = [
        'heating'  => ['source' => 'Heat generator', 'room' => 'Room control'],
        'energy'   => ['grid' => 'Grid and tariff', 'generation' => 'Generation', 'storage' => 'Storage', 'metering' => 'Meters and measurement'],
        'security' => ['alarm' => 'Alarm and smoke detectors', 'cameras' => 'Cameras', 'access' => 'Access'],
    ];

    // Gewerk => Untergewerk => [Muster auf den Gerätenamen (normalisiert), Muster auf den Modulnamen]
    private const UNTER_REGELN = [
        'heating'  => [
            'room'   => ['/thermostat|heizkoerper|radiator|stellantrieb|raumregler/', '/thermostat|cometwifi|heating control/'],
            'source' => ['/waermepumpe|heat pump|kessel|therme|brenner|boiler|brauchwasser|warmwasser/', '/heishamon|wphub|wpbsb|wpmodbus|arbeitszahl|brauchwasser/'],
        ],
        'energy'   => [
            'storage'    => ['/batterie|\bakku\b|speicher|battery/', '/batter/'],
            'grid'       => ['/\bnetz(bezug|einspeisung|zaehler|anschluss)?\b|hausanschluss|\bgrid\b|tarif|strompreis/', '/tibber|powerprice|awattar|boersenpreis|stromgedacht|steuerbox/'],
            'generation' => ['/\bpv\b|photovoltaik|solar|wechselrichter|\binverter\b/', '/inverter|goodwe|pvprognose/'],
            'metering'   => ['/zaehler|\bmeter\b|verbrauch|messung/', '/meterhub|discovergy/'],
        ],
        'security' => [
            'alarm'   => ['/rauch|smoke|alarm|sirene|wassermelder|leckage|\bleak/', '/homealarm/'],
            'cameras' => ['/kamera|camera|\bcam\b/', '/onvif|frigate/'],
            'access'  => ['/schloss|haustuer|klingel|doorbell|\block\b|garagentor|zutritt/', ''],
        ],
    ];

    /** @return array{0: string, 1: string} Gewerk und Untergewerk ('' = keines) eines Schlüssels */
    public static function teile(string $key): array
    {
        $teile = explode('.', $key, 2);
        return [$teile[0], $teile[1] ?? ''];
    }

    /** Vorschlag für die zweite Ebene: der Gerätename zählt mehr als der Gerätetyp, '' = keiner */
    public static function untergewerk(string $gewerk, string $modul, string $name): string
    {
        $regeln = self::UNTER_REGELN[$gewerk] ?? [];
        foreach ([self::normal($name), mb_strtolower($modul)] as $i => $text) {
            foreach ($regeln as $unter => $muster) {
                if ($muster[$i] !== '' && preg_match($muster[$i], $text)) {
                    return $unter;
                }
            }
        }
        return '';
    }

    // Modulname => Gewerk; erste passende Regel gewinnt
    private const MODUL_REGELN = [
        '/airplayklima/'                                                                   => 'climate',
        // Werkzeuge, die das System selbst betreffen (auch dieses Modul)
        '/batteriewaechter|^automat$|anlagendoku|archivdoktor|zeitmaschine|secretsmanager|integrity|diagnose|^raumstruktur$/' => 'system',
        '/bridge|^smtp$/'                                                                  => 'none',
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

    // Name einer übergeordneten Kategorie (normalisiert) => Gewerk; deutsch und englisch,
    // denn die Regeln gelten für jede Anlage, nicht nur für eine
    private const KATEGORIE_REGELN = [
        '/licht|leuchte|lampe|\blights?\b|lighting/'                             => 'light',
        '/steckdose|\bsockets?\b|outlet|\bplugs?\b/'                             => 'sockets',
        '/jalousie|rollo|rolllad|rollladen|beschattung|markise|\bblinds?\b|shutter|shading/' => 'shading',
        '/oeffnung|kontakt|leckage|rauch|alarm|sicherheit|security|onvif|kamera|camera|anwesenheit/' => 'security',
        '/thermostat|heizung|waermepumpe|heating|heat pump/'                     => 'heating',
        '/zaehler|messung|energie|energy|\bmeters?\b/'                           => 'energy',
        '/haushalt|saugroboter|appliance/'                                       => 'appliance',
        '/bewaesserung|garten|garden|irrigation/'                                => 'water',
        '/stereo|multimedia|\bmedia\b/'                                          => 'media',
        '/wallbox|fahrzeug|vehicle|charging/'                                    => 'vehicle',
        '/raumklima|temperatur|temperature|wetter|weather/'                      => 'climate',
        '/lueftung|klima|ventilation/'                                           => 'ventilation',
    ];

    // Gerätename (normalisiert) => Gewerk
    private const NAMEN_REGELN = [
        '/thermostat|heizkoerper|radiator/'                                      => 'heating',
        '/jalousie|rollo|rolllad|markise|\bblinds?\b|awning/'                    => 'shading',
        '/rauch|leckage|wassermelder|fenster|tuer|kontakt|bewegung|anwesenheit|alarm|kamera|\bcam\b|smoke|\bleak|window|\bdoor|motion|camera/' => 'security',
        '/licht|lampe|leuchte|\bspots?\b|\blights?\b|\blamp\b/'                  => 'light',
        '/batteriespeicher|stromspeicher|hausspeicher|hausbatterie|photovoltaik|solaranlage|wechselrichter|\binverter\b|stromzaehler|netzzaehler/' => 'energy',
        '/luefter|lueftung|klimaanlage|ventilator|\bfan\b|air condition/'        => 'ventilation',
        '/bewaesserung|beregnung|gartenschlauch|rasen|wasserpumpe|brunnen|irrigation|sprinkler/' => 'water',
        '/fernseher|\btv\b|lautsprecher|stereo|receiver|speaker|television/'     => 'media',
        '/saugroboter|wischroboter|staubsauger|va[ck]uumierer|toaster|geschirr|spuelmaschine|mi[ck]rowelle|kuechenmaschine|kaffee|waschmaschine|trockner|backofen|kuehlschrank|gefrier|buegeleisen|dishwasher|washing machine|\bwasher\b|\bdryer\b|\boven\b|fridge|freezer|microwave|coffee|vacuum|\biron\b/' => 'appliance',
        '/temperatur|temperature|feuchte|humidity|\bco2\b|luftqualitaet|air quality|wetter|weather/' => 'climate',
        '/steckdose|\bplugs?\b|\bsockets?\b|outlet/'                             => 'sockets',
    ];

    // Was an einer Steckdose hängt, zählt mehr als die Steckdose
    private const ANGESCHLOSSEN = ['appliance', 'media', 'light', 'water', 'ventilation'];

    // Raumname (normalisiert) => weitere Schreibweisen
    private const RAUM_SYNONYME = [
        'wohnen'   => ['wohnzimmer', 'wohnbereich'],
        'essen'    => ['esszimmer', 'essbereich'],
        'schlafen' => ['schlafzimmer'],
        'bad'      => ['badezimmer'],
        'wc'       => ['toilette'],
        'flur'     => ['diele'],
        'hwr'      => ['hauswirtschaftsraum', 'hauswirtschaft'],
        'hauswirtschaft'      => ['hwr', 'hauswirtschaftsraum'],
        'hauswirtschaftsraum' => ['hwr', 'hauswirtschaft'],
        'treppe'   => ['treppenhaus'],
        'vorrat'   => ['speisekammer'],
        'heizen'   => ['heizraum', 'heizungsraum'],
    ];

    public static function art(string $modul, bool $einzelwert = false): string
    {
        $m = mb_strtolower($modul);
        if ($m === 'modbus address' || ($einzelwert && self::istMqtt($modul))) {
            return self::DATENPUNKT;
        }
        // Teilfunktionen einer Kamera; die Kamera selbst steht über ihren Bildstrom in der Liste
        if (preg_match('/^onvif (events|image grabber|digital input|digital output|ptz)$/', $m)) {
            return self::HILFE;
        }
        if (preg_match('/tile|kachel|nrgdashboard|popup module|hide control|user map|symconjslive/', $m)) {
            return self::ANZEIGE;
        }
        if (preg_match('/^(dummy module|group control|converter|csvzipexport)$|rollingaverage|countdown|almanac|consumption within/', $m)) {
            return self::HILFE;
        }
        return self::GERAET;
    }

    public static function istMqtt(string $modul): bool
    {
        return (bool) preg_match('/^mqtt (server|client) device$/i', $modul);
    }

    /**
     * Welche MQTT-Instanzen nur einzelne Werte eines Geräts sind. Am Namen ist das nicht zu erkennen
     * (Werte werden oft umbenannt), am Topic schon: Liegen weitere Instanzen im selben Zweig, ist es
     * ein Wert unter vielen. Eine Instanz, die allein in ihrem Zweig liegt, gilt als eigenes Gerät.
     *
     * @param array<int, string> $topics Instanz-ID => Topic
     * @return array<int, bool> Instanz-IDs der Einzelwerte
     */
    public static function mqttEinzelwerte(array $topics): array
    {
        $zweig = static function (string $t): string {
            $p = strrpos($t, '/');
            return $p === false ? '' : substr($t, 0, $p);
        };
        $anzahl = []; // Zweig => Instanzen direkt darin
        $belegt = []; // Zweig => Instanzen darin oder darunter
        foreach ($topics as $topic) {
            $p = $zweig($topic);
            $anzahl[$p] = ($anzahl[$p] ?? 0) + 1;
            while ($p !== '') {
                $belegt[$p] = ($belegt[$p] ?? 0) + 1;
                $p = $zweig($p);
            }
        }
        $einzel = [];
        foreach ($topics as $id => $topic) {
            $p = $zweig($topic);
            $wert = $topic === ''
                || isset($belegt[$topic])                                  // darunter liegen weitere
                || ($p !== '' && ($anzahl[$p] > 1 || $belegt[$p] > 1));    // Geschwister im Zweig
            if ($wert) {
                $einzel[$id] = true;
            }
        }
        return $einzel;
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

    private const ETAGEN_KURZ = ['erdgeschoss' => 'eg', 'obergeschoss' => 'og', 'dachgeschoss' => 'dg', 'untergeschoss' => 'ug', 'kellergeschoss' => 'kg'];

    /**
     * Etagen, deren Name oder Kurzform (EG, OG, DG, UG, KG) im Text vorkommt.
     *
     * @param array<int, string> $etagen Kategorie-ID => Name
     * @return int[] leer = keine, mehr als eine = mehrdeutig
     */
    public static function etagenImText(string $text, array $etagen): array
    {
        $t       = ' ' . self::normal($text) . ' ';
        $treffer = [];
        foreach ($etagen as $id => $name) {
            $label = self::normal($name);
            if ($label === '') {
                continue;
            }
            $formen = [$label];
            foreach (self::ETAGEN_KURZ as $lang => $kurz) {
                // „1. Obergeschoss“ auch als „1 OG“, und umgekehrt
                $formen[] = (string) preg_replace('/\b' . $lang . '\b/', $kurz, $label);
                $formen[] = (string) preg_replace('/\b' . $kurz . '\b/', $lang, $label);
            }
            foreach ($formen as $form) {
                if (str_contains($t, ' ' . $form . ' ') && strlen($form) > strlen($treffer[$id] ?? '')) {
                    $treffer[$id] = $form;
                }
            }
        }
        foreach ($treffer as $id => $form) {
            foreach ($treffer as $andere) {
                if ($andere !== $form && str_contains(' ' . $andere . ' ', ' ' . $form . ' ')) {
                    unset($treffer[$id]);
                    break;
                }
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
        foreach (self::ETAGEN_KURZ as $lang => $kurz) {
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
        $ablage = '';
        foreach ($kategorien as $kategorie) {
            $ablage = self::erster(self::KATEGORIE_REGELN, self::normal($kategorie));
            if ($ablage !== '') {
                break;
            }
        }
        if ($ablage !== '' && $ablage !== 'sockets') {
            return $ablage;
        }
        $nachName = self::erster(self::NAMEN_REGELN, self::normal($name));
        if ($ablage === 'sockets') {
            return in_array($nachName, self::ANGESCHLOSSEN, true) ? $nachName : 'sockets';
        }
        return $nachName;
    }

    private static function erster(array $regeln, string $text): string
    {
        foreach ($regeln as $muster => $gewerk) {
            if (preg_match($muster, $text)) {
                return $gewerk;
            }
        }
        return '';
    }
}
