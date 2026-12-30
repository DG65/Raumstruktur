<?php

declare(strict_types=1);

// ===========================================================================
// Reine Erkennungsregeln der Raumstruktur (ohne IPS-Aufrufe, ohne Zustand):
// welche Variable taugt als Raumtemperatur bzw. Raumfeuchte, und welche
// Himmelsrichtung steckt in einem Text. Alles liefert nur VORSCHLÄGE; im
// Vertrag landet ausschließlich, was der Nutzer im Formular gespeichert hat.
//
// Herkunft: Temperatur/Feuchte nach HeishaMon (libs/HeatingAutomation.php,
// roomTemperatureRank), ergänzt um Haushaltsgeräte und Farbtemperatur;
// Ausrichtung nach Verschattung (VSCHErkennung::richtungAusText, SUITE.md
// "Ausrichtung (Himmelsrichtung) aus dem Objektbaum").
// ===========================================================================

class RAUMErkennung
{
    // Keine Ist-Werte der Luft: Sollwerte, Gerätetemperaturen, Wasser, Statistik, Farbe
    private const KEIN_RAUMWERT = '/(soll|ziel|target|set\s?point|offset|ger(ä|ae)te|modul|taupunkt|dew|gef(ü|ue)hlt|feels|vorlauf|r(ü|ue)cklauf|warmwasser|wasser|water|boden|soil|vpd|limit|schutz|farb|colou?r|kelvin|minimal|maximal|\bmin\b|\bmax\b|durchschnitt|average|mittelwert|prognose|forecast)/iu';

    // Geräte, deren Temperatur nichts über den Raum sagt (geprüft gegen Variablen- UND Gerätename)
    private const KEIN_RAUMGERAET = '/(k(ü|ue)hlschrank|gefrier|fridge|freezer|backofen|\boven\b|herd|trockner|dryer|waschmaschine|washer|geschirr|dishwasher|puffer|speicher|kollektor|batterie|battery|wechselrichter|inverter|wallbox|wasserbett|waterbed|aquarium|teich|pond|\bcpu\b|\bchip\b)/iu';

    // Außenwerte: für Innenräume ungeeignet, für Außenbereiche gerade richtig
    private const AUSSENGERAET = '/(au(ß|ss)en|outdoor|outside)/iu';
    private const AUSSENWERT = '/(au(ß|ss)en|outdoor|outside|wetter|weather)/iu';

    private const FEUCHTE = '/(luftfeucht|feuchte|humidity)/iu';

    // Keine Raumthermostate trotz Sollwert: Haushaltsgeräte, Klimaanlage,
    // Wärmepumpe/Warmwasser, Technik und reine Anzeige-Instanzen
    private const KEIN_THERMOSTAT = '/(k(ü|ue)hlschrank|gefrier|fridge|freezer|backofen|\boven\b|herd|trockner|dryer|waschmaschine|washer|geschirr|dishwasher|wasserbett|waterbed|aquarium|teich|pond|sauna|klimaanlage|air ?cond|aircon|midea|w(ä|ae)rmepumpe|heat ?pump|heishamon|\bwp\b|warmwasser|boiler|pufferspeicher|wallbox|inverter|wechselrichter|batterie|battery|tile\b|kachel|konfigurator|configurator|dummy)/iu';

    private const THERMOSTAT = '/(thermostat|\btrv\b|heating ?control|heizungsregler|heizk(ö|oe)rperregler)/iu';

    /** Klingt der Name (als Slug) nach einer Etage? Nur ein Vorschlag, der Nutzer kreuzt an. */
    public static function siehtNachEtageAus(string $slug): bool
    {
        return preg_match('/_(eg|og|ug|dg|kg|\d+_og|og_\d+|erdgeschoss|obergeschoss|untergeschoss|dachgeschoss|kellergeschoss|etage|etage_\d+|geschoss|floor|floor_\d+|ground_floor|first_floor|upper_floor|basement_floor)_/', '_' . $slug . '_') === 1;
    }

    /**
     * Raumthermostat bzw. Raumregler: am Namen (Instanz oder Modul) erkennbar
     * oder an einer Soll-Temperatur.
     *
     * @param array<int, array{0:string, 1:string}> $variablen [Name, Profil] der Instanz
     */
    public static function istThermostat(string $name, string $modul, array $variablen): bool
    {
        $beides = $name . ' ' . $modul;
        if (preg_match(self::KEIN_THERMOSTAT, $beides)) {
            return false;
        }
        if (preg_match(self::THERMOSTAT, $beides)) {
            return true;
        }
        foreach ($variablen as [$variable, $profil]) {
            if (preg_match('/(soll|ziel|set ?point|target)/iu', $variable)
                && (preg_match('/(temp|heiz|heat)/iu', $variable) || stripos($profil, 'temperature') !== false)) {
                return true;
            }
        }
        return false;
    }

    private static function aussenwert(string $name, string $geraet): bool
    {
        return preg_match(self::AUSSENWERT, $name) || preg_match(self::AUSSENGERAET, $name . ' ' . $geraet);
    }

    /**
     * Außenbereich nach dem Namen: Balkon, Terrasse, Loggia, Carport, Garten –
     * nicht Wintergarten, Gartenhaus oder „Zimmer mit Balkon“.
     */
    public static function istAussenbereich(string $name): bool
    {
        $n = self::norm($name);
        if (preg_match('/(zimmer|raum|room)/', $n)) {
            return false;
        }
        return preg_match('/(balkon|balcony|terrasse|terrace|patio|loggia|carport)(\s|$)/', $n) === 1
            || preg_match('/(^|\s)(vor|hinter|dach)?(garten|garden)(\s|$)/', $n) === 1;
    }

    /** 1 = passender Fühler (Raumprofil oder Name), 2 = allgemeiner Ist-Wert, null = ungeeignet */
    public static function temperaturRang(string $name, string $profil, string $geraet, bool $aussen = false): ?int
    {
        if (preg_match(self::KEIN_RAUMWERT, $name) || preg_match(self::KEIN_RAUMGERAET, $name . ' ' . $geraet)
            || (!$aussen && self::aussenwert($name, $geraet))) {
            return null;
        }
        if (preg_match(self::FEUCHTE, $name)) {
            return null;
        }
        $passend = $aussen ? '/(lufttemperatur|air\s?temp|au(ß|ss)entemperatur|outdoor\s?temp|outside\s?temp)/iu' : '/(lufttemperatur|raumtemperatur|room\s?temp|air\s?temp|innentemperatur)/iu';
        if ((!$aussen && stripos($profil, '~Temperature.Room') === 0) || preg_match($passend, $name)) {
            return 1;
        }
        if (preg_match('/(temperatur|temperature)/iu', $name) || stripos($profil, '~Temperature') === 0) {
            return 2;
        }
        return null;
    }

    /** 1 = Luftfeuchte (Profil oder eindeutiger Name), 2 = "Feuchte", null = ungeeignet */
    public static function feuchteRang(string $name, string $profil, string $geraet, bool $aussen = false): ?int
    {
        if (preg_match('/(soll|ziel|target|set\s?point|offset|boden|soil|erde|absolut|minimal|maximal|\bmin\b|\bmax\b|durchschnitt|average|prognose|forecast)/iu', $name)
            || preg_match(self::KEIN_RAUMGERAET, $name . ' ' . $geraet)
            || (!$aussen && self::aussenwert($name, $geraet))) {
            return null;
        }
        if (stripos($profil, '~Humidity') === 0 || preg_match('/(luftfeucht|humidity)/iu', $name)) {
            return 1;
        }
        return preg_match(self::FEUCHTE, $name) ? 2 : null;
    }

    private static function norm(string $s): string
    {
        $s = strtr(mb_strtolower($s), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $s));
    }

    private const WORTE = ['nordost' => 45, 'nordwest' => 315, 'suedost' => 135, 'suedwest' => 225, 'northeast' => 45, 'northwest' => 315,
        'southeast' => 135, 'southwest' => 225, 'nord' => 0, 'north' => 0, 'ost' => 90, 'east' => 90, 'sued' => 180, 'south' => 180, 'west' => 270];

    private const WORTENDEN = '(en|seite|fassade|fluegel|front|wand|lich|lage)?';

    /** Himmelsrichtung aus einem Namen oder Info-Text (0 = Norden, 90 = Osten), null wenn keine erkennbar */
    public static function richtungAusText(string $text): ?float
    {
        // Gradzahl nur mit „Ausrichtung“ davor oder allein („166°“), nicht „Anzeige um 180° drehen“
        if (preg_match('/(?:ausrichtung|orientation)\D{0,3}(\d{1,3}(?:[.,]\d)?)\s*°?|^\s*(\d{1,3}(?:[.,]\d)?)\s*°\s*$/iu', $text, $m)) {
            $g = (float) str_replace(',', '.', $m[1] !== '' ? $m[1] : $m[2]);
            if ($g >= 0 && $g < 360) {
                return $g;
            }
        }
        $n = self::norm($text);
        foreach (self::WORTE as $wort => $az) {
            // Wortanfang: „Südseite“, „Fassade West“, „Ostflügel“ – aber nicht „Kost“
            if (preg_match('/(^|\s)' . $wort . self::WORTENDEN . '(\s|$)/', $n)) {
                return (float) $az;
            }
        }
        return null;
    }

    /**
     * Eingabe des Nutzers, auch mehrere Richtungen: „S, W“, „SO/SW“, „166°“, „Süd und West“.
     *
     * @return array{0: int[], 1: string[]} [Grad (0..359, ohne Doppelte, Reihenfolge wie eingegeben), nicht verstandene Teile]
     */
    public static function richtungen(string $eingabe): array
    {
        $kurz = ['n' => 0, 'no' => 45, 'ne' => 45, 'o' => 90, 'e' => 90, 'so' => 135, 'se' => 135, 's' => 180, 'sw' => 225, 'w' => 270, 'nw' => 315];
        // Dezimalkomma („166,5“) vor dem Trennen zum Punkt machen
        $eingabe = (string) preg_replace('/(\d),(\d)(?!\d)/', '$1.$2', $eingabe);
        $grad = [];
        $unklar = [];
        foreach (preg_split('/[,;\/+&|]+|\s+(?:und|and)\s+/iu', $eingabe) ?: [] as $teil) {
            $teil = trim($teil);
            if ($teil === '') {
                continue;
            }
            $g = null;
            if (preg_match('/^(\d{1,3}(?:\.\d+)?)\s*°?$/u', $teil, $m)) {
                $zahl = (float) $m[1];
                $g = $zahl <= 360 ? (int) round($zahl) % 360 : null;
            } else {
                $n = str_replace(' ', '', self::norm($teil));
                if (isset($kurz[$n])) {
                    $g = $kurz[$n];
                } else {
                    foreach (self::WORTE as $wort => $az) {
                        if (preg_match('/^' . $wort . self::WORTENDEN . '$/', $n)) {
                            $g = $az;
                            break;
                        }
                    }
                }
            }
            if ($g === null) {
                $unklar[] = $teil;
            } elseif (!in_array($g, $grad, true)) {
                $grad[] = $g;
            }
        }
        return [$grad, $unklar];
    }
}
