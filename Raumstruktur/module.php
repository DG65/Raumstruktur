<?php

// ===========================================================================
// Raumstruktur (PHP-Klasse seit 13.10.2026 "Raumstruktur", zuvor "Katasteramt",
// davor "StrukturHub"; Präfix seit 13.10.2026 RAUM_, zuvor STRUKT_) — macht die
// BESTEHENDE Objektbaum-Struktur einer IP-Symcon-Installation (Etagen →
// Räume → Geräte-Instanzen) maschinenlesbar, damit andere Module Geräte
// zuverlässig eingruppieren können, ohne jedes Mal selbst zu raten
// ("jedesmal anders Chaos", Auftraggeber-Zitat).
//
// STATUS v0.1: reines Auskunfts-Modul (read-only). Legt nichts an, baut
// nichts um — der Nutzer zeigt einmal im Formular, wo seine Struktur liegt,
// Raumstruktur liefert das als Vertrag (RAUM_GetStructure). Der Gerüst-
// Generator (v0.2, Kategorien+Links anlegen) baut später darauf auf.
//
// Kein Modul im Verbund wird vorausgesetzt — Raumstruktur hat keine
// Partnermodul-Abhängigkeit und funktioniert komplett eigenständig.
// ===========================================================================

require_once __DIR__ . '/RAUMErkennung.php';
require_once __DIR__ . '/RAUMInventur.php';
require_once __DIR__ . '/RAUMAnsicht.php';
require_once __DIR__ . '/RAUMKachel.php';
require_once __DIR__ . '/RAUMEigene.php';
require_once __DIR__ . '/RAUMAssistent.php';
require_once __DIR__ . '/RAUMOrdnung.php';
require_once __DIR__ . '/RAUMOriginale.php';

class Raumstruktur extends IPSModule
{
    use RAUMAnsicht;
    use RAUMKachel;
    use RAUMEigene;
    use RAUMAssistent;
    use RAUMOriginale;

    private const CONTRACT_VERSION = '1.9';

    // Art eines Eintrags in der Liste „Gefundene Thermostate und weitere Fühler“
    private const KIND_TEMPERATURE = 1;
    private const KIND_HUMIDITY    = 2;
    private const KIND_THERMOSTAT  = 3;

    private const ZONE_OUTDOOR = 2; // Spalte „Bereich“: 0 keine Angabe, 1 Innenraum, 2 Außenbereich

    // Auswahl „Heizfläche“ je Raum (gespeicherte Zahl => Vertragswert "heatingSurface")
    private const HEATING_SURFACES = [0 => '', 1 => 'floor', 2 => 'radiator', 3 => 'floor_radiator', 4 => 'none', 5 => 'other'];

    public function Create()
    {
        parent::Create();

        // Wurzelkategorie, unter der die Struktur beginnt (z. B. "Neues
        // Zuhause (Räume)"). Beispielwert, keine Vorgabe — jede Installation
        // hat eine andere Kategorie/Namen.
        $this->RegisterPropertyInteger('RootCategoryID', 0);

        // Welche direkten Kinder der Wurzelkategorie Etagen sind (statt z. B.
        // Gewerke-Kategorien wie "Energie"/"Heizung", die auf derselben Ebene
        // liegen können). Muss der Nutzer einmal bestätigen — automatische
        // Erkennung wäre Raterei, siehe CLAUDE.md. Reihen: CategoryID/Name
        // (Anzeige, wird bei jedem Formularaufbau frisch befüllt, siehe
        // SUITE.md Store-Review Punkt 3) + IsLevel (die eigentliche Eingabe).
        $this->RegisterPropertyString('Levels', '[]');

        // v0.2 Strukturanlage: Eingabe-/Planungszustand für Etagen/Räume,
        // die noch angelegt werden sollen (kein Lesevertrag, keine
        // Stabilitätsgarantie wie beim key in buildStructure() nötig).
        $this->RegisterPropertyString('GenLevels', '[]'); // [{Label:string}]
        $this->RegisterPropertyString('GenRooms', '[]');  // [{Label:string, LevelLabel:string}]

        // Angaben je Raum (0.8, Vertrag 1.2), vom Nutzer bestätigt:
        // [{CategoryID, Zone, TemperatureID, HumidityID, Orientation, Area, Height, HeatingSurface}]
        // (bis 0.8.1 statt HeatingSurface: Heated 0/1/2, siehe heatingSurface())
        // Property statt Attribut, damit sie beim Entfernen/Neuhinzufügen des
        // Moduls nicht verloren geht.
        $this->RegisterPropertyString('RoomData', '[]');
        // Thermostate und weitere Fühler je Raum (0.9, Vertrag 1.5):
        // angekreuzte Fundstellen [{CategoryID, Kind, ObjectID, Use}] und
        // selbst hinzugefügte [{CategoryID, ThermostatID, TemperatureID, HumidityID}]
        $this->RegisterPropertyString('RoomDevices', '[]');
        $this->RegisterPropertyString('RoomManual', '[]');

        // Formular: Aufbau (SUITE.md 3a) — je einklappbarem Fachpanel
        // Aufklapp-Zustand und Position, siehe formLayout()/LayoutPanel().
        $this->RegisterPropertyString('FormLayout', '[]');

        // Bestätigte Zuordnungen der Inventur (0.10): {ObjektID: {room, trade}}.
        // Attribut, weil die Liste sofort je Eintrag speichert; „Übernehmen“
        // ist dafür nicht nötig.
        $this->RegisterAttributeString('Assignments', '{}');

        // Ansichten aus Verknüpfungen (0.11): Auswahl, Journal des Angelegten
        // und Fingerabdruck der zuletzt gezeigten Vorschau
        $this->RegisterPropertyBoolean('ViewRooms', true);
        $this->RegisterPropertyBoolean('ViewTrades', true);
        $this->RegisterPropertyInteger('TradeRootID', 0);
        $this->RegisterAttributeString('ViewJournal', '{}');
        $this->RegisterAttributeString('ViewPlanHash', '');

        // Zuordnungs-Kachel (0.12): letzte Änderung zum Zurücknehmen und die
        // gemerkten MQTT-Einzelwerte (beim Laden der Kachel nie neu ermitteln)
        $this->RegisterAttributeString('TileUndo', '{}');
        $this->RegisterAttributeString('CustomTrades', '{}'); // eigene Gewerke (0.13)
        $this->RegisterAttributeString('MqttSingle', '');
        $this->RegisterAttributeString('AssistentEntwurf', '{}'); // Einrichtungsassistent (0.14)

        // Eigenes Logo in der Kachel (0.15): SelectFile liefert den Inhalt base64-kodiert
        $this->RegisterPropertyString('Logo', '');
        $this->RegisterPropertyBoolean('LogoPlate', true);
        $this->registerSort();
        $this->enableTile();

        $this->RegisterAttributeInteger('LastRefreshTs', 0);

        // Persistente Key-Zuordnung categoryID -> key (EIN gemeinsamer
        // Namensraum über levels UND rooms hinweg, MeterHub-Anforderung
        // 28.08.2026). Ein Key wird beim ersten Erfassen einer Kategorie aus
        // ihrem damaligen Namen abgeleitet und danach NIE mehr neu berechnet
        // — Konsumenten leiten daraus stabile Idents/Variablen ab (Archiv-
        // Historie), eine spätere Umbenennung im Objektbaum darf den Key
        // nicht ändern. Siehe resolveKey().
        $this->RegisterAttributeString('KeyRegistry', '{}');

        // Änderungserkennung ohne volles JSON-Diffing beim Konsumenten
        // (MeterHub/EMS-Wunsch 28.08.2026): Hash der zuletzt gelieferten
        // levels/rooms-Struktur + Zeitpunkt der letzten tatsächlichen
        // Änderung. Siehe touchChangeTimestamp().
        $this->RegisterAttributeString('LastStructureHash', '');
        $this->RegisterAttributeInteger('StructureChangedAt', 0);

        // Dismiss-Zustände der Formular-Hinweise (Verbund-Konvention, siehe
        // SUITE.md "Einheitliche Formular-Optik").
        $this->RegisterAttributeString('NewsAckVersion', '');
        $this->RegisterAttributeBoolean('ForumHintDismissed', false);
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        $this->enableTile();
        $this->pushLogo();
        $this->applySortTimer();

        if ($this->ReadPropertyInteger('RootCategoryID') <= 0) {
            $this->SetStatus(104);
            return;
        }
        $this->SetStatus(102);
    }

    // -----------------------------------------------------------------
    // Öffentlicher Vertrag
    // -----------------------------------------------------------------

    /**
     * RAUM_GetStructure($id): string
     *
     * WICHTIG: Die Rückgabe ist ein JSON-STRING, kein PHP-Array (Verbund-
     * Konvention) — beim Konsumenten json_decode(RAUM_GetStructure($id), true)
     * aufrufen, niemals is_array() direkt auf das Ergebnis prüfen.
     *
     * {
     *   "contractVersion": "1.9",
     *   "instanceID": 12345,
     *   "structureChangedAt": 1787900000,
     *   "levels": [ {"key":"eg","label":"Erdgeschoss","categoryID":23050,"order":0,"number":null}, ... ],
     *   "rooms":  [ {"key":"kueche","label":"101 Küche","level":"eg","categoryID":51304,
     *                "order":0,"roomType":"kueche","number":"101",
     *                "deviceInstanceIDs":[30131,27898,48294],
     *                "temperatureID":41234,"humidityID":0,"orientationDeg":[180,270],
     *                "areaM2":14.5,"heightM":null,"heatingSurface":"floor","heated":true,
     *                "outdoor":false,"outdoorTemperatureID":0,"outdoorHumidityID":0,
     *                "thermostatInstanceIDs":[55157],"temperatureIDs":[41234,41240],
     *                "humidityIDs":[],"outdoorTemperatureIDs":[],"outdoorHumidityIDs":[],
     *                "tradeDevices":[{"instanceID":30131,"trade":"light"}]}, ... ],
     *   "trades": [ {"key":"light","label":"Lighting","own":false}, {"key":"own1","label":"Aquarium","own":true}, ... ],
     *   "centralDevices": [ {"instanceID":20001,"trade":"heating"} ]
     *   (seit 1.7 hat jeder Eintrag in "levels" außerdem "tradeDevices")
     * }
     *
     * - "levels" ist leer, wenn keine Etagen-Ebene bestätigt wurde — "rooms[].level"
     *   ist dann ebenfalls "" (Räume liegen direkt unter der Wurzelkategorie).
     *   Existieren Etagen, kann "rooms[].level" TROTZDEM "" sein für Räume, die
     *   die v0.2-Strukturanlage bewusst ohne Etagen-Zuordnung direkt unter
     *   der Wurzel angelegt hat (gemischte Struktur) — erkennbar am
     *   generator-eigenen Ident-Präfix, nicht jede unflagged Kategorie wird
     *   automatisch zum Raum (sonst kämen Gewerke-Kategorien wieder rein).
     * - "key" (levels UND rooms) ist GARANTIERT: nur Zeichen aus [a-z0-9_]
     *   (Umlaute transliteriert), eindeutig über levels UND rooms HINWEG (ein
     *   gemeinsamer Namensraum, nicht zwei getrennte), und STABIL über eine
     *   Umbenennung im Objektbaum hinweg — der Key wird beim ersten Erfassen
     *   einer categoryID aus deren damaligem Namen abgeleitet und danach
     *   dauerhaft an dieser categoryID festgemacht (siehe resolveKey()), nie
     *   bei jedem Aufruf neu aus dem aktuellen Label berechnet. Konsumenten
     *   dürfen daraus abgeleitete Idents/Variablen dauerhaft anlegen, ohne
     *   dass eine spätere Umbenennung sie verwaist.
     * - "deviceInstanceIDs" ist bereits dedupliziert und um tote/namenlose Links
     *   bereinigt (siehe resolveRoomDevices()) — Konsumenten müssen das nicht
     *   selbst nochmal lösen. Ein Link, dessen Ziel eine VARIABLE (statt einer
     *   Instanz) ist, wird auf deren Elterninstanz aufgelöst (z. B. ein
     *   "Licht"-Link direkt auf eine Schalter-Variable eines Aktors) — nur ein
     *   direkter Link/Variable ohne Instanz-Elternteil wird ignoriert.
     * - "order" ist die vom Nutzer im Symcon-Objektbaum gesetzte Reihenfolge
     *   (Konsolen-Drag&Drop, IPS-Objekt-Position) — verlässlicher als
     *   Array-Reihenfolge oder alphabetisches Sortieren nach "key"/"label"
     *   (sonst würde z. B. "Dachgeschoss" vor "Erdgeschoss" einsortieren).
     *   Aufsteigend sortieren, bei Gleichstand ist die Reihenfolge beliebig.
     * - "roomType" ist eine HEURISTISCHE Best-Effort-Ableitung aus dem
     *   Raumnamen (z. B. für eine Icon-Auswahl) aus einem festen Vokabular
     *   (siehe inferRoomType()) — "null", wenn nicht erkannt. Kein
     *   verlässlicher Fachwert, nur eine Anzeige-Hilfe.
     * - "number" (levels UND rooms, seit contractVersion 1.1) ist eine
     *   HEURISTISCHE Best-Effort-Ableitung einer Geschoss-/Raumnummer aus dem
     *   Namen (siehe extractNumber()) — Zahl kann vor ODER nach dem Namen
     *   stehen ("101 Küche"/"Küche 101"), mit/ohne Trenner. String, nicht
     *   int (führende Nullen bleiben erhalten), "null" wenn keine Nummer
     *   erkennbar. Funktioniert für JEDE Kategorie, nicht nur über die
     *   Strukturanlage erzeugte. Kein Fachwert — z. B. für Konsumenten
     *   gedacht, die Geräte-Idents aus der Raumnummer ableiten wollen.
     * - Seit contractVersion 1.2 je Raum, NUR vom Nutzer im Formular
     *   gespeicherte Angaben (nie Vorschläge):
     *     "temperatureID"/"humidityID": Variablen-ID, 0 = nicht angegeben
     *       oder Variable gibt es nicht mehr
     *     "orientationDeg": Liste der Richtungen, in die die Fenster zeigen,
     *       ganze Grad, 0 = Norden, 90 = Osten; [] = nicht angegeben
     *     "areaM2"/"heightM": Zahl oder null
     *     "heated": true, false oder null (nicht angegeben)
     * - Seit contractVersion 1.3 je Raum "heatingSurface" (eigene Heizfläche):
     *     "floor" Fußbodenheizung, "radiator" Heizkörper, "floor_radiator"
     *     beides, "other" andere oder Art nicht angegeben, "none" keine eigene
     *     (unbeheizt oder nur über Nachbarräume mitbeheizt), "" nicht angegeben.
     *     "heated" folgt daraus: true = eigene Heizfläche, false = "none",
     *     null = "".
     * - Seit contractVersion 1.4 je Raum "outdoor": true = Außenbereich
     *     (Balkon, Terrasse, Garten …), false = Innenraum, null = nicht
     *     angegeben. Bei true gilt immer: "temperatureID"/"humidityID" = 0,
     *     "heightM" = null, "heatingSurface" = "none", "heated" = false; die
     *     gewählten Fühler stehen in "outdoorTemperatureID"/"outdoorHumidityID"
     *     (sonst 0). Ein Außenfühler kann in der Sonne hängen – ob er als
     *     Außentemperatur taugt, entscheidet der Konsument.
     * - Seit contractVersion 1.5 je Raum Listen (alle nur vom Nutzer
     *     bestätigt, nur vorhandene Objekte, ohne Doppelte):
     *     "thermostatInstanceIDs": Thermostate bzw. Raumregler (außen immer [])
     *     "temperatureIDs"/"humidityIDs": alle Raumfühler, der führende zuerst;
     *       "temperatureID"/"humidityID" ist immer der erste Eintrag bzw. 0
     *     "outdoorTemperatureIDs"/"outdoorHumidityIDs": dasselbe für
     *       Außenbereiche ("outdoorTemperatureID" = erster Eintrag bzw. 0)
     *     Wie mehrere Fühler verrechnet werden, entscheidet der Konsument.
     *     Sollwert, Batterie und Erreichbarkeit liefert das Gerätemodul.
     * - Seit contractVersion 1.6 Gewerke, NUR vom Nutzer bestätigte
     *   Zuordnungen (nie Vorschläge):
     *     "trades": alle Gewerke der Instanz. "key" ist stabil (mitgelieferte:
     *       light, heating, shading, sockets, energy, security, climate,
     *       ventilation, water, appliance, media, vehicle, seit 1.8 system
     *       = Verwaltungswerkzeuge; eigene: own<n>, nie wiederverwendet). "label" ist bei mitgelieferten der englische
     *       Name (der Vertrag übersetzt nichts), bei eigenen der eingegebene -
     *       Konsumenten benennen nach "key" und hängen keine Logik an "label".
     *     je Raum "tradeDevices": [{"instanceID","trade"}]. Kann Instanzen
     *       enthalten, die (noch) nicht in "deviceInstanceIDs" stehen, weil
     *       dort nur Verknüpftes gezählt wird.
     *     "centralDevices": dasselbe für Geräte ohne Raum (zentral oder ganzes
     *       Gebäude).
     * - Seit contractVersion 1.7 je Etage "tradeDevices": [{"instanceID",
     *   "trade"}] - Geräte, die zum ganzen Geschoss gehören (z. B. ein
     *   Zentraltaster). Sie stehen weder in "rooms[]" noch in
     *   "centralDevices"; ein Geschoss ist kein Raum.
     * - Seit contractVersion 1.9 Untergewerke: jedes Gewerk in "trades" hat
     *   "subTrades": [{"key","label"}] (meist leer; heating: source, room;
     *   energy: grid, generation, storage, metering; security: alarm,
     *   cameras, access), und jeder Eintrag in "tradeDevices" und
     *   "centralDevices" hat "subTrade" ('' = direkt im Gewerk). "trade" bleibt
     *   das Hauptgewerk - wer Untergewerke nicht kennt, sieht dasselbe wie bisher.
     * - "structureChangedAt" (Unix-Zeitstempel) ändert sich NUR, wenn sich
     *   levels/rooms/trades/centralDevices inhaltlich seit dem letzten Aufruf tatsächlich geändert
     *   haben (Hash-Vergleich intern) — Konsumenten können das als billigen
     *   Änderungs-Check pollen, statt das komplette JSON zu diffen. Es gibt
     *   KEINEN Push-Mechanismus (kein Event/keine Nachricht bei Änderung).
     * - "instanceID" ist die ID dieser Raumstruktur-Instanz (Debugging/Logging).
     * - Ohne konfigurierte Wurzelkategorie liefert dies leere levels/rooms-Arrays
     *   und "structureChangedAt": 0, kein Fehler.
     * - MEHRERE Raumstruktur-Instanzen sind ausdrücklich zulässig (z. B. Haupthaus
     *   + Nebengebäude mit getrennter Wurzelkategorie) — KEINE Singleton-Annahme.
     *   Konsumenten iterieren über ALLE Instanzen von
     *   IPS_GetInstanceListByModuleID('{CA700334-0982-F356-0617-6952868137E9}'),
     *   nicht nur die erste gefundene.
     */
    public function GetStructure(): string
    {
        return json_encode($this->buildStructure(), JSON_UNESCAPED_UNICODE);
    }

    // -----------------------------------------------------------------
    // Formular-Aktion (Muster 1 aus SUITE.md: echo-Rückgabe + zusätzlich
    // Muster 2: persistente Statuszeile per UpdateFormField)
    // -----------------------------------------------------------------

    public function RefreshStructure(): string
    {
        $structure = $this->buildStructure();
        $this->WriteAttributeInteger('LastRefreshTs', time());

        $this->UpdateFormField('StatusLine', 'caption', $this->statusLineText($structure));
        // 'values' erwartet einen JSON-STRING, kein PHP-Array (RPC-Layer
        // konvertiert verschachtelte Arrays nicht automatisch) — Live-Fund
        // Dietmar 28.08.2026: "Cannot auto-convert value for parameter Value".
        $this->UpdateFormField('StructurePreview', 'values', json_encode($this->previewRows($structure)));

        $roomCount = count($structure['rooms']);
        if ($this->ReadPropertyInteger('RootCategoryID') <= 0) {
            return $this->t('ℹ️ No root category selected yet.');
        }
        if ($roomCount === 0) {
            return $this->t('ℹ️ No rooms found — check the root category and the floor selection.');
        }

        $deviceCount = array_sum(array_map(fn($r) => count($r['deviceInstanceIDs']), $structure['rooms']));
        $levelCount  = count($structure['levels']);

        return $levelCount > 0
            ? $this->t('✅ %d floor(s), %d room(s), %d device instance(s) read.', $levelCount, $roomCount, $deviceCount)
            : $this->t('✅ %d room(s), %d device instance(s) read.', $roomCount, $deviceCount);
    }

    // Formular-Hinweise ausblenden (Muster: EMS' AckNews()/DismissForumHint(),
    // siehe SUITE.md "Einheitliche Formular-Optik").
    public function AckNews(): void
    {
        $lib = @IPS_GetLibrary('{5E0A988D-0222-B254-88BE-61112640BBD5}');
        $this->WriteAttributeString('NewsAckVersion', is_array($lib) ? ($lib['Version'] ?? '') : '');
        $this->UpdateFormField('NewsPanel', 'visible', false);
    }

    // Der Forum-Hinweis ist seit 0.7.1 nicht mehr im Formular (SUITE.md Formular-
    // Optik Punkt 4: ohne veröffentlichten Thread kein Panel). Funktion und
    // Attribut bleiben, damit nichts Veröffentlichtes verschwindet und der
    // gemerkte Zustand beim Wiedereinbau weiter gilt.
    public function DismissForumHint(): void
    {
        $this->WriteAttributeBoolean('ForumHintDismissed', true);
    }

    // -----------------------------------------------------------------
    // v0.2 Strukturanlage — legt NUR Kategorien an (Etagen/Räume), keine
    // Geräte-Instanzen/Links. Massen-Hilfe-Felder (Präfix/Start/Ende) haben
    // bewusst keine eigene Property, sondern werden als Formularfeld-Namen
    // direkt an den Button übergeben (Muster MeterHub VirtualPartners/
    // VirtualRole) — Vorschau/Anlegen arbeiten auf der GERADE OFFENEN Maske,
    // ein "Übernehmen" dazwischen ist nicht nötig.
    // WICHTIG: Listen-Parameter (rows/levelRows/roomRows/findings) sind
    // bewusst als "mixed" typisiert, NICHT als "string" (Live-Fund
    // 09.09.2026, siehe CHANGELOG 0.4.2): Wird ein List-Feld im onClick
    // direkt per Feldname referenziert (z. B. "$GenLevels" in
    // AddLevelRows($id, $GenLevels, ...)), übergibt der IPS-Kernel zur
    // Laufzeit ein "IPSList"-Objekt, KEINEN JSON-String — ein "string"-
    // Parameter löst dabei einen Fatal Error (TypeError) aus. Genau dasselbe
    // Muster nutzt Symcons eigenes EnergyManager-Modul
    // (UIUpdateNameAndStatus(mixed $Values, ...) mit dem Kommentar "$Values
    // is IPSList, which is not known by php validation methods, so we just
    // set type to mixed"). normalizeFormList() akzeptiert deshalb sowohl
    // einen JSON-String (Aufruf per php_eval/Skript) als auch ein iterierbares
    // IPSList-Objekt (Aufruf per Formular-Button) — ein IPSList-Objekt selbst
    // verhält sich beim Durchlaufen wie eine Liste assoziativer Arrays
    // (`foreach ($rows as $row) { $row['Label'] ... }` funktioniert direkt).
    // (Frühere Begründung, 28.08.2026, war unvollständig: "hat keinen
    // Datentyp"-Warnungen bei UNGETYPTEN Parametern gab es tatsächlich, aber
    // die Lösung "string" war zu eng — "mixed" vermeidet die Warnung
    // genauso und akzeptiert zusätzlich den echten Laufzeit-Typ.)
    // -----------------------------------------------------------------

    public function AddLevelRows(mixed $rows, string $prefix, int $start, int $end, string $numberPos = 'hinten'): string
    {
        $prefix = trim($prefix);
        if ($prefix === '') {
            return $this->t('⛔ Please enter a prefix first (e.g. "Floor").');
        }
        if ($start > $end) {
            return $this->t('⛔ “from” must be less than or equal to “to”.');
        }
        if ($end - $start > 500) {
            return $this->t('⛔ At most 500 rows at once — narrow the range.');
        }

        $list = $this->normalizeFormList($rows);
        for ($n = $start; $n <= $end; $n++) {
            $list[] = ['Label' => $this->composeGeneratedLabel($prefix, $n, $numberPos)];
        }
        $this->UpdateFormField('GenLevels', 'values', json_encode($list));

        return $this->t('✅ %d floor row(s) inserted.', $end - $start + 1);
    }

    public function AddRoomRows(mixed $rows, string $prefix, int $start, int $end, string $levelLabel, string $numberPos = 'hinten'): string
    {
        $prefix    = trim($prefix);
        $levelLabel = trim($levelLabel);

        // "etage_raum" braucht KEIN Präfix (die zusammengesetzte Nummer trägt
        // die Bedeutung bereits selbst, z. B. "1.01" ohne weiteren Namen,
        // siehe composeEtageRaumLabel()) — bei allen anderen Modi bleibt das
        // Präfix wie bisher Pflicht.
        if ($prefix === '' && $numberPos !== 'etage_raum') {
            return $this->t('⛔ Please enter a prefix first (e.g. "Office").');
        }
        if ($start > $end) {
            return $this->t('⛔ “from” must be less than or equal to “to”.');
        }
        if ($end - $start > 500) {
            return $this->t('⛔ At most 500 rows at once — narrow the range.');
        }

        $floorNumber = null;
        if ($numberPos === 'etage_raum') {
            if ($levelLabel === '') {
                return $this->t('⛔ “Floor.Room” needs a floor entered above.');
            }
            $floorNumber = $this->extractNumber($levelLabel);
            if ($floorNumber === null) {
                return $this->t('⛔ No number could be derived from the floor “%s” (e.g. “Floor 1” or “1. Upper floor”).', $levelLabel);
            }
        }

        $list  = $this->normalizeFormList($rows);
        $width = strlen((string) $end);
        for ($n = $start; $n <= $end; $n++) {
            $label = $numberPos === 'etage_raum'
                ? $this->composeEtageRaumLabel($floorNumber, $n, $width, $prefix)
                : $this->composeGeneratedLabel($prefix, $n, $numberPos);
            $list[] = ['Label' => $label, 'LevelLabel' => $levelLabel];
        }
        $this->UpdateFormField('GenRooms', 'values', json_encode($list));

        return $this->t('✅ %d room row(s) inserted.', $end - $start + 1);
    }

    // "vorne": "101 Büro" (Nummer zuerst, ohne Punkt) — "vorne_punkt": "1.
    // Etage" (Nummer zuerst, MIT Punkt — übliche deutsche Ordinalschreibweise
    // bei Etagen/Kapiteln, z. B. "1. Obergeschoss") — "hinten" (Default,
    // bisheriges Verhalten): "Büro 101". Dietmar-Wunsch 28.08.2026:
    // Gebäude-Konventionen setzen die Nummer mal vor, mal nach dem Namen;
    // Ergänzung 09.09.2026: vorangestellte Nummern brauchen je nach
    // Konvention zusätzlich einen Punkt (Etagen) oder eben keinen
    // (Raumnummern) — deshalb als dritte, eigene Option statt fest verdrahtet.
    private function composeGeneratedLabel(string $prefix, int $n, string $numberPos): string
    {
        return match ($numberPos) {
            'vorne_punkt' => $n . '. ' . $prefix,
            'vorne'       => $n . ' ' . $prefix,
            default       => $prefix . ' ' . $n,
        };
    }

    // Zusammengesetzte Geschoss.Raum-Nummer ("1.01" … "1.20"), siehe
    // extractNumber()-Erweiterung vom 09.09.2026 — verbreitete Konvention bei
    // öffentlichen Gebäuden/Institutionen (Dietmar-Wunsch 09.09.2026). Nur für
    // Räume sinnvoll (braucht eine zugehörige Etage), NICHT Teil von
    // composeGeneratedLabel(), das auch für Etagen selbst genutzt wird, die
    // keine "eigene" übergeordnete Geschossnummer haben. Raumnummer-Teil wird
    // auf die Ziffernbreite von "bis" gepolstert (z. B. bei 1–20: "01".."20"),
    // damit die Nummern innerhalb einer Etage gleich lang bleiben — bei
    // größeren Bereichen (z. B. 1–150) entsprechend breiter, nie fest auf 2
    // Stellen verdrahtet. Präfix ist hier bewusst optional: die Nummer allein
    // ("1.01") ist bei dieser Konvention oft schon die vollständige, offizielle
    // Raumbezeichnung, ein Name ist nur ein optionaler Zusatz ("1.01 Büro").
    private function composeEtageRaumLabel(string $floorNumber, int $n, int $width, string $prefix): string
    {
        $composite = $floorNumber . '.' . str_pad((string) $n, $width, '0', STR_PAD_LEFT);
        return $prefix === '' ? $composite : $composite . ' ' . $prefix;
    }

    public function PreviewSkeleton(mixed $levelRows, mixed $roomRows): string
    {
        $result = $this->planSkeleton($this->normalizeFormList($levelRows), $this->normalizeFormList($roomRows), true);
        if ($result['error'] !== null) {
            $this->UpdateFormField('GenPreview', 'values', json_encode([]));
            return '⛔ ' . $result['error'];
        }

        $entries = array_merge($result['levelEntries'], $result['roomEntries']);
        $this->UpdateFormField('GenPreview', 'values', json_encode($this->previewEntries($entries)));

        if (!$entries) {
            return $this->t('ℹ️ Nothing to insert — first enter floors/rooms or use the bulk helper.');
        }

        return $this->skeletonSummary($result, $this->t('Would create'));
    }

    public function BuildSkeleton(bool $confirmed, mixed $levelRows, mixed $roomRows): string
    {
        if (!$confirmed) {
            return $this->t('⛔ Please tick the box “I have checked the preview” first.');
        }

        $result = $this->planSkeleton($this->normalizeFormList($levelRows), $this->normalizeFormList($roomRows), false);
        if ($result['error'] !== null) {
            return '⛔ ' . $result['error'];
        }

        $entries = array_merge($result['levelEntries'], $result['roomEntries']);
        $this->UpdateFormField('GenPreview', 'values', json_encode($this->previewEntries($entries)));

        // Komfort-Verzahnung mit v0.1: neu angelegte Etagen-Kategorien direkt
        // in der bestehenden Levels-Tabelle vorhäkeln — NUR in der offenen
        // Maske (UpdateFormField), keine Property-Selbstpersistenz (Store-
        // Review Punkt 1). Der Nutzer bestätigt weiterhin selbst über das
        // normale Formular-"Übernehmen".
        if ($result['levelIDs']) {
            $this->UpdateFormField('Levels', 'values', json_encode($this->buildLevelsRows($result['levelIDs'])));
        }

        $summary = $entries
            ? $this->skeletonSummary($result, $this->t('Created'))
            : $this->t('ℹ️ Nothing created — no floors/rooms entered.');
        $this->UpdateFormField('GenStatusLine', 'caption', $summary);

        return $summary;
    }

    private function skeletonSummary(array $result, string $verb): string
    {
        $lc = count($result['levelEntries']);
        $ln = count(array_filter($result['levelEntries'], fn($e) => $e['Status'] === 'new'));
        $rc = count($result['roomEntries']);
        $rn = count(array_filter($result['roomEntries'], fn($e) => $e['Status'] === 'new'));

        $parts = [];
        if ($lc > 0) {
            $parts[] = $this->t('%d floor(s) (%d new)', $lc, $ln);
        }
        if ($rc > 0) {
            $parts[] = $this->t('%d room(s) (%d new)', $rc, $rn);
        }

        return $this->t('✅ %s: %s.', $verb, implode(', ', $parts));
    }

    // Interner Status ('new'/'existing') wird nur für die Anzeige übersetzt;
    // die Logik hängt nie am angezeigten Text.
    private function previewEntries(array $entries): array
    {
        foreach ($entries as &$e) {
            $e['Status'] = ($e['Status'] ?? '') === 'new' ? $this->t('new') : $this->t('already exists');
        }
        return $entries;
    }

    private function planSkeleton(array $levelRows, array $roomRows, bool $dryRun): array
    {
        $root = $this->ReadPropertyInteger('RootCategoryID');
        if ($root <= 0 || !IPS_ObjectExists($root)) {
            return [
                'error'        => $this->t('No root category configured — set it first at the top of the form.'),
                'levelEntries' => [],
                'roomEntries'  => [],
                'levelIDs'     => [],
            ];
        }

        $levelEntries   = [];
        $levelIDByLabel = [];
        $levelIDs       = [];
        $pos            = 0;
        foreach ($levelRows as $row) {
            $label = trim((string) ($row['Label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $ident      = 'strukt_' . $this->slugify($label, 'etage');
            $existingID = $this->findChildByIdent($root, $ident);
            $catID      = $dryRun ? $existingID : $this->ensureCategory($root, $ident, $label, $pos);
            $status     = $existingID !== null ? 'existing' : 'new';

            $levelEntries[] = ['Pfad' => $label, 'Status' => $status, 'CategoryID' => $catID];
            $levelIDByLabel[mb_strtolower($label)] = $catID;
            if ($catID !== null) {
                $levelIDs[] = $catID;
            }
            $pos++;
        }

        $roomEntries = [];
        $posByParent = [];
        foreach ($roomRows as $row) {
            $label = trim((string) ($row['Label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $levelLabel = trim((string) ($row['LevelLabel'] ?? ''));
            $parentID   = $levelLabel !== '' ? ($levelIDByLabel[mb_strtolower($levelLabel)] ?? null) : $root;
            $pathPrefix = $levelLabel !== '' ? $levelLabel . ' / ' : '';

            if ($parentID === null) {
                // Zugehörige Etage existiert (noch) nicht (z. B. Vorschau vor
                // der ersten echten Anlage) — Raum kann noch nicht real
                // geprüft werden, gilt als "neu".
                $roomEntries[] = ['Pfad' => $pathPrefix . $label, 'Status' => 'new', 'CategoryID' => null];
                continue;
            }

            $ident      = 'strukt_' . $this->slugify($label, 'raum');
            $existingID = $this->findChildByIdent($parentID, $ident);
            if ($dryRun) {
                $catID = $existingID;
            } else {
                $roomPos = $posByParent[$parentID] ?? 0;
                $catID   = $this->ensureCategory($parentID, $ident, $label, $roomPos);
                $posByParent[$parentID] = $roomPos + 1;
            }
            $status = $existingID !== null ? 'existing' : 'new';

            $roomEntries[] = ['Pfad' => $pathPrefix . $label, 'Status' => $status, 'CategoryID' => $catID];
        }

        return ['error' => null, 'levelEntries' => $levelEntries, 'roomEntries' => $roomEntries, 'levelIDs' => $levelIDs];
    }

    // Sucht ein direktes Kind mit gegebenem Ident (NICHT rekursiv — genau
    // die Suchtiefe, die für "hat DIESER Parent dieses Kind schon" richtig
    // ist). Bewusst manuell über IPS_GetChildrenIDs() statt
    // IPS_GetObjectIDByIdent() (dessen Verhalten bei Nichtfund uneindeutig
    // dokumentiert ist) — kein @-Unterdrücker vor einer IPS-API-Funktion,
    // deren Erfolg wir auswerten (SUITE.md Stolperstein 13).
    private function findChildByIdent(int $parentID, string $ident): ?int
    {
        if (!IPS_ObjectExists($parentID)) {
            return null;
        }
        foreach (IPS_GetChildrenIDs($parentID) as $cid) {
            if (IPS_GetObject($cid)['ObjectIdent'] === $ident) {
                return $cid;
            }
        }
        return null;
    }

    // Idempotent: legt nur an, wenn unter $parentID noch kein Kind mit
    // diesem Ident existiert; Name wird bei jedem Aufruf neu gesetzt
    // (Relabeling ohne Neuanlage), Position nur bei echter Neuanlage
    // (Vorbild InverterHub/MeterHub EnsureCategory()).
    private function ensureCategory(int $parentID, string $ident, string $name, int $position): int
    {
        $catID = $this->findChildByIdent($parentID, $ident);
        if ($catID === null) {
            $catID = IPS_CreateCategory();
            IPS_SetParent($catID, $parentID);
            IPS_SetIdent($catID, $ident);
            IPS_SetPosition($catID, $position);
            IPS_SetName($catID, $name); // Vorhandene behalten den Namen, den der Nutzer ihnen gegeben hat
        }
        return $catID;
    }

    // Formularfeld-Listen können als Array ODER als JSON-String hereinkommen
    // (abhängig vom Aufrufkontext) — analog MigrationsHubs NormalizeFormList().
    private function normalizeFormList(mixed $rows): array
    {
        if (is_string($rows)) {
            $decoded = json_decode($rows, true);
            return is_array($decoded) ? $decoded : [];
        }
        if (is_array($rows)) {
            return $rows;
        }
        if ($rows instanceof \Traversable) {
            // List-Feld direkt per Formularfeld-Namen referenziert
            // (z. B. "$GenLevels" im onClick) — der IPS-Kernel übergibt dann
            // ein IPSList-Objekt statt eines JSON-Strings, siehe Kommentar
            // oberhalb der Strukturanlage-Methoden.
            $out = [];
            foreach ($rows as $row) {
                $out[] = is_array($row) ? $row : (array) $row;
            }
            return $out;
        }
        return [];
    }

    // -----------------------------------------------------------------
    // GetConfigurationForm — live berechnete Felder (Levels-Auswahl,
    // Statuszeile, Vorschau-Liste), Basisgerüst aus form.json.
    // -----------------------------------------------------------------

    // Übersetzung: Quelltexte stehen englisch im Code und in form.json, die
    // deutsche Fassung in locale.json (SUITE.md 9). Das Formular selbst
    // (caption/label/Optionen in form.json und in GetConfigurationForm) übersetzt
    // die Konsole selbst, dafür nichts übersetzen (SUITE.md Store-Checkliste 25).
    // Selbst übersetzt wird nur, was die Konsole nicht kann: Meldungen, Werte in
    // Listen und zusammengesetzte Texte mit Zahlen/Namen (sprintf: %s/%d, ein
    // Prozentzeichen als %%).
    private function t(string $text, ...$args): string
    {
        try {
            $text = (string) $this->Translate($text);
        } catch (\Throwable $e) {
            // Instanz gerade nicht erreichbar: Quelltext zeigen
        }
        if ($args === []) {
            return $text;
        }
        $out = @vsprintf($text, array_map(fn($a) => is_scalar($a) || $a === null ? (string) $a : (string) json_encode($a), $args));
        return $out === false ? $text : $out;
    }

    private function enableTile(): void
    {
        if (method_exists($this, 'SetVisualizationType')) {
            // eigene Kachel ab 7.1, ab 9.1 dieselbe auch im Vollbild
            $this->SetVisualizationType(defined('INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN') ? INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN : 1);
        }
    }

    public function GetConfigurationForm()
    {
        $form = json_decode(file_get_contents(__DIR__ . '/form.json'), true);

        $this->injectVersionIntoDocPanel($form);
        $this->injectNewsVisibility($form);
        $this->injectLevelsValues($form);
        $this->injectStatusLine($form);
        $this->injectPreview($form);
        $this->injectRoomData($form);
        $this->injectRoomDevices($form);
        $this->injectInventory($form);
        $this->injectNamenspruefungValues($form);
        $this->injectAssistant($form);
        $this->injectLogoWarning($form);
        $this->injectSort($form);
        $this->applyFormLayout($form);

        return json_encode($form);
    }

    // -----------------------------------------------------------------
    // Formular: Aufbau (SUITE.md 3a) — Reihenfolge und Aufklapp-Zustand der
    // einklappbaren Fachpanels wählbar. Die frei stehenden Felder
    // (Wurzelkategorie, Etagen, Einlesen, Statuszeile) sind keine
    // einklappbaren Panels und bleiben fest oben; Neu/Doku bleiben oben,
    // „Über dieses Modul“ unten. Schlüssel sind stabil (nicht die Caption),
    // der Name verweist auf das Element in form.json.
    // -----------------------------------------------------------------

    private const FACH_PANELS = [
        'eingelesen'     => 'PanelEingelesen',
        'raeume'         => 'PanelRaeume',
        'thermostate'    => 'PanelThermostate',
        'inventur'       => 'PanelInventur',
        'ansichten'      => 'PanelAnsichten',
        'originale'      => 'PanelOriginale',
        'logo'           => 'PanelLogo',
        'anlegen'        => 'PanelAnlegen',
        'namenspruefung' => 'PanelNamenspruefung',
    ];

    private function applyFormLayout(array &$form): void
    {
        $free = [];
        $rest = [];
        $slot = null;
        foreach ($form['elements'] as $el) {
            $key = array_search($el['name'] ?? '', self::FACH_PANELS, true);
            if ($key === false) {
                $rest[] = $el;
                continue;
            }
            $free[$key] = $el;
            $slot ??= count($rest);
        }
        if (!$free) {
            return;
        }
        $ordered = [];
        foreach (array_keys(self::FACH_PANELS) as $key) {
            if (isset($free[$key])) {
                $ordered[$key] = $free[$key];
            }
        }
        $layout = $this->formLayout(array_keys($ordered));
        $middle = [];
        foreach ($layout as $key => $l) {
            $panel = $ordered[$key];
            if ($l['open'] === 'open') {
                $panel['expanded'] = true;
            } elseif ($l['open'] === 'closed') {
                $panel['expanded'] = false;
            } elseif ($l['open'] === 'hidden') {
                // Nicht weglassen: Felder und gespeicherte Werte bleiben beim „Übernehmen“ erhalten.
                $panel['visible'] = false;
            }
            $middle[] = $panel;
        }
        $middle[] = $this->LayoutPanel($layout, $ordered);
        array_splice($rest, $slot, 0, $middle);
        $form['elements'] = $rest;
    }

    /**
     * @param string[] $keys Schlüssel der Fachpanels in Standardreihenfolge
     * @return array key => ['open' => 'std'|'open'|'closed'|'hidden', 'pos' => int, 'idx' => int], in anzuwendender Reihenfolge
     */
    private function formLayout(array $keys): array
    {
        $saved = json_decode((string) $this->ReadPropertyString('FormLayout'), true);
        $by = [];
        foreach (is_array($saved) ? $saved : [] as $row) {
            if (is_array($row) && isset($row['Key'])) {
                $by[(string) $row['Key']] = $row;
            }
        }
        $out = [];
        foreach ($keys as $i => $k) {
            $r = $by[$k] ?? [];
            // Widerspruch: ausgeblendet vor zugeklappt vor aufgeklappt, kein Haken = Standard
            $open = !empty($r['Hidden']) ? 'hidden' : (!empty($r['Closed']) ? 'closed' : (!empty($r['Opened']) ? 'open' : 'std'));
            $out[$k] = [
                'open' => $open,
                'pos'  => isset($r['Pos']) ? max(1, min(99, (int) $r['Pos'])) : $i + 1,
                'idx'  => $i,
            ];
        }
        uasort($out, fn($a, $b) => [$a['pos'], $a['idx']] <=> [$b['pos'], $b['idx']]);
        return $out;
    }

    private function LayoutPanel(array $layout, array $free): array
    {
        $rows   = [];
        $hidden = [];
        foreach ($layout as $key => $l) {
            // Zeilenwerte der Liste sind Daten, die die Konsole nicht übersetzt: erst die ganze
            // Beschriftung übersetzen, dann den Klammerzusatz abschneiden.
            $name = trim((string) preg_replace('/\s*\(.*$/u', '', $this->t((string) ($free[$key]['caption'] ?? $key))));
            $rows[] = ['Key' => $key, 'Panel' => $name, 'Opened' => $l['open'] === 'open', 'Closed' => $l['open'] === 'closed',
                'Hidden' => $l['open'] === 'hidden', 'Pos' => $l['pos']];
            if ($l['open'] === 'hidden') {
                $hidden[] = trim((string) preg_replace('/^[^\p{L}\p{N}]+/u', '', $name));
            }
        }
        $hiddenLine = $hidden
            ? [['type' => 'Label', 'caption' => $this->t('🙈 Hidden: %s — to show again, remove the tick under “Hidden”. Hidden sections keep working, only the display is missing.', implode(', ', $hidden))]]
            : [];
        return [
            'type' => 'ExpansionPanel', 'name' => 'PanelAufbau', 'expanded' => false,
            'caption' => $this->t('🪟 Form: layout%s', $hidden ? $this->t(' (%d hidden)', count($hidden)) : ''),
            'items' => array_merge($hiddenLine, [
                ['type' => 'Label', 'caption' => 'Here you decide which sections are expanded when the form opens and in which order they appear. Symcon does not remember expanding and collapsing by itself, so this setting applies every time the form opens. It takes effect after “Apply” the next time the form is opened.'],
                ['type' => 'Label', 'caption' => 'No tick means “Default”: as the module intends it (here: collapsed). The position is a number; with equal numbers the default order is kept. “Hidden” removes a section from the display without losing anything: its settings are kept and keep working. To show it again, remove the tick under “Hidden” or click “Reset to default”. If several ticks are set, “Hidden” beats “Collapsed” beats “Expanded”. The sections at the top (news, documentation, root category, floors and reading) and “About this module” at the bottom stay where they are and cannot be hidden.'],
                [
                    'type' => 'List', 'name' => 'FormLayout', 'caption' => 'Sections', 'rowCount' => count($rows), 'add' => false, 'delete' => false,
                    'loadValuesFromConfiguration' => false,
                    'values' => $rows,
                    'form' => [
                        ['type' => 'ValidationTextBox', 'name' => 'Panel', 'caption' => 'Section', 'enabled' => false],
                        ['type' => 'CheckBox', 'name' => 'Opened', 'caption' => 'Expanded'],
                        ['type' => 'CheckBox', 'name' => 'Closed', 'caption' => 'Collapsed'],
                        ['type' => 'CheckBox', 'name' => 'Hidden', 'caption' => '🙈 Hidden'],
                        ['type' => 'NumberSpinner', 'name' => 'Pos', 'caption' => 'Position', 'minimum' => 1, 'maximum' => 99],
                    ],
                    'columns' => [
                        ['caption' => 'Section', 'name' => 'Panel', 'width' => 'auto', 'add' => ''],
                        ['caption' => 'Key', 'name' => 'Key', 'width' => '0px', 'visible' => false, 'add' => '', 'save' => true],
                        ['caption' => 'Expanded', 'name' => 'Opened', 'width' => '110px', 'add' => false, 'edit' => ['type' => 'CheckBox']],
                        ['caption' => 'Collapsed', 'name' => 'Closed', 'width' => '110px', 'add' => false, 'edit' => ['type' => 'CheckBox']],
                        ['caption' => '🙈 Hidden', 'name' => 'Hidden', 'width' => '130px', 'add' => false, 'edit' => ['type' => 'CheckBox']],
                        ['caption' => 'Position', 'name' => 'Pos', 'width' => '100px', 'add' => 1, 'edit' => ['type' => 'NumberSpinner', 'minimum' => 1, 'maximum' => 99]],
                    ],
                ],
                ['type' => 'Button', 'caption' => '↩️ Reset to default', 'onClick' => 'echo RAUM_ResetFormLayout($id);'],
            ]),
        ];
    }

    /** Setzt Aufklapp-Zustand und Reihenfolge im offenen Formular auf den Standard (gilt nach „Übernehmen“). */
    public function ResetFormLayout(): string
    {
        $base = json_decode(file_get_contents(__DIR__ . '/form.json'), true);
        $caps = [];
        foreach ($base['elements'] as $el) {
            $key = array_search($el['name'] ?? '', self::FACH_PANELS, true);
            if ($key !== false) {
                $caps[$key] = trim((string) preg_replace('/\s*\(.*$/u', '', $this->t((string) ($el['caption'] ?? $key))));
            }
        }
        $rows = [];
        $i = 0;
        foreach (array_keys(self::FACH_PANELS) as $key) {
            $i++;
            $rows[] = ['Key' => $key, 'Panel' => $caps[$key] ?? $key, 'Opened' => false, 'Closed' => false, 'Hidden' => false, 'Pos' => $i];
        }
        $this->UpdateFormField('FormLayout', 'values', json_encode($rows, JSON_UNESCAPED_UNICODE));
        return $this->t('ℹ️ Reset to default. Click "Apply" below to save.');
    }

    private function injectNewsVisibility(array &$form): void
    {
        $lib = @IPS_GetLibrary('{5E0A988D-0222-B254-88BE-61112640BBD5}');
        $cur = is_array($lib) ? ($lib['Version'] ?? '') : '';
        $ack = $this->ReadAttributeString('NewsAckVersion');
        foreach ($form['elements'] as &$el) {
            if (($el['name'] ?? '') === 'NewsPanel') {
                $el['visible'] = ($cur === '' || $ack !== $cur);
                break;
            }
        }
    }

    private function injectVersionIntoDocPanel(array &$form): void
    {
        $lib    = @IPS_GetLibrary('{5E0A988D-0222-B254-88BE-61112640BBD5}');
        $verTxt = (is_array($lib) && isset($lib['Version']))
            ? $this->t('ℹ️ Raumstruktur version %s (build %s)', $lib['Version'], $lib['Build'] ?? '?')
            : 'ℹ️ Raumstruktur';
        foreach ($form['elements'] as &$el) {
            if (($el['name'] ?? '') === 'DocPanel') {
                array_unshift($el['items'], ['type' => 'Label', 'caption' => $verTxt]);
                break;
            }
        }
    }

    // Direkte Kinder der Wurzelkategorie live einsammeln, bisherige IsLevel-
    // Auswahl (per CategoryID) aus der gespeicherten Property übernehmen,
    // Name/Anzahl-Spalten aber immer frisch anzeigen (Store-Review Punkt 3 —
    // berechnete Anzeigespalten nie aus der Konfiguration nachladen).
    // $forceLevelIDs erzwingt IsLevel=true für bestimmte categoryIDs, unabhängig
    // von der gespeicherten Auswahl — genutzt von der v0.2-Strukturanlage, um
    // frisch angelegte Etagen-Kategorien direkt vorzuhäkeln.
    // $root/$flags: der Einrichtungsassistent füllt das Formular, bevor die Werte gespeichert sind
    private function buildLevelsRows(array $forceLevelIDs = [], int $root = 0, array $flags = []): array
    {
        $root  = $root > 0 ? $root : $this->ReadPropertyInteger('RootCategoryID');
        $prev  = $flags + $this->levelFlags();
        $force = array_flip($forceLevelIDs);

        $rows = [];
        if ($root > 0 && IPS_ObjectExists($root)) {
            foreach (IPS_GetChildrenIDs($root) as $cid) {
                if (!$this->isCategory($cid)) {
                    continue;
                }
                $rows[] = [
                    'IsLevel'    => isset($force[$cid]) ? true : ($prev[$cid] ?? false),
                    'CategoryID' => $cid,
                    'Name'       => IPS_GetName($cid),
                    'Kinder'     => count(IPS_GetChildrenIDs($cid)),
                ];
            }
        }
        return $rows;
    }

    private function injectLevelsValues(array &$form): void
    {
        $el = &$this->findFormElementByName($form['elements'], 'Levels');
        if ($el !== null) {
            $el['values'] = $this->buildLevelsRows();
        }
    }

    private function injectStatusLine(array &$form): void
    {
        $el = &$this->findFormElementByName($form['elements'], 'StatusLine');
        if ($el !== null) {
            $el['caption'] = $this->statusLineText($this->buildStructure());
        }
    }

    private function injectPreview(array &$form): void
    {
        $structure = $this->buildStructure();
        $el = &$this->findFormElementByName($form['elements'], 'StructurePreview');
        if ($el !== null) {
            $el['values'] = $this->previewRows($structure);
        }
    }

    private function injectNamenspruefungValues(array &$form): void
    {
        $findings = $this->analyzeNamingConventions();

        $status = &$this->findFormElementByName($form['elements'], 'NamenspruefungStatus');
        if ($status !== null) {
            $status['caption'] = $this->namenspruefungStatusText($findings);
        }

        $list = &$this->findFormElementByName($form['elements'], 'NamingFindings');
        if ($list !== null) {
            $list['values'] = $this->namingFindingRows($findings);
        }
    }

    // Sucht ein Formularelement anhand seines 'name' rekursiv, auch wenn es
    // in einem ExpansionPanel/RowLayout verschachtelt ist. Live-Fund
    // 09.09.2026: 'StructurePreview' liegt im Panel "🔍 Eingelesene Struktur"
    // und wurde deshalb beim ERSTEN Formular-Öffnen nie befüllt (nur
    // nachträglich über UpdateFormField() bei einem Button-Klick, der die
    // Verschachtelung ignoriert). Seit 28.09.2026 nutzen alle Injektoren
    // (injectLevelsValues/injectStatusLine/injectPreview/
    // injectNamenspruefungValues) diese Funktion, damit eine spätere
    // Formular-Umstrukturierung nicht wieder eine nur oberste Ebene
    // durchsuchende Injektion stillschweigend kaputt macht. Gibt eine
    // Referenz zurück, damit der Aufrufer das Element direkt verändern kann;
    // null, wenn nichts gefunden wurde.
    private function &findFormElementByName(array &$elements, string $name): ?array
    {
        foreach ($elements as &$el) {
            if (($el['name'] ?? '') === $name) {
                return $el;
            }
            if (isset($el['items']) && is_array($el['items'])) {
                $found = &$this->findFormElementByName($el['items'], $name);
                if ($found !== null) {
                    return $found;
                }
            }
        }
        $notFound = null;
        return $notFound;
    }

    // Die Zahlen werden bei jedem Aufruf frisch gezählt, deshalb nennt die
    // Zeile ihren Stand (jetzt) und nicht den letzten Klick auf den Knopf.
    private function statusLineText(array $structure): string
    {
        if ($this->ReadPropertyInteger('RootCategoryID') <= 0) {
            return $this->t('ℹ️ No root category selected yet.');
        }

        $roomCount   = count($structure['rooms']);
        $levelCount  = count($structure['levels']);
        $deviceCount = array_sum(array_map(fn($r) => count($r['deviceInstanceIDs']), $structure['rooms']));
        $icon        = $roomCount > 0 ? '✅' : '⚠️';
        $now         = time();
        // Datumsformat je Sprache aus locale.json (deutsch TT.MM.JJJJ, SUITE.md 9b)
        $day         = date($this->t('Y-m-d'), $now);
        $time        = date('H:i', $now);

        return $levelCount > 0
            ? $this->t('%s %d floor(s), %d room(s), %d device(s) found (as of %s, %s).', $icon, $levelCount, $roomCount, $deviceCount, $day, $time)
            : $this->t('%s %d room(s), %d device(s) found (as of %s, %s).', $icon, $roomCount, $deviceCount, $day, $time);
    }

    private function previewRows(array $structure): array
    {
        $rows = [];
        foreach ($structure['rooms'] as $room) {
            $rows[] = [
                'Raum'     => $room['label'],
                'Etage'    => $room['level'] !== '' ? $this->levelLabel($structure, $room['level']) : '—',
                'Typ'      => $room['roomType'] ?? '—',
                'Nummer'   => $room['number'] ?? '—',
                'Reihe'    => $room['order'],
                'Geraete'  => count($room['deviceInstanceIDs']),
            ];
        }
        return $rows;
    }

    private function levelLabel(array $structure, string $key): string
    {
        foreach ($structure['levels'] as $level) {
            if ($level['key'] === $key) {
                return $level['label'];
            }
        }
        return $key;
    }

    // -----------------------------------------------------------------
    // Struktur-Aufbau
    // -----------------------------------------------------------------

    private function buildStructure(): array
    {
        $root = $this->ReadPropertyInteger('RootCategoryID');
        if ($root <= 0 || !IPS_ObjectExists($root)) {
            return [
                'contractVersion'    => self::CONTRACT_VERSION,
                'instanceID'         => $this->InstanceID,
                'structureChangedAt' => 0,
                'levels'             => [],
                'rooms'              => [],
                'trades'             => $this->tradeList(),
                'centralDevices'     => [],
            ];
        }

        $levelFlags = $this->levelFlags();
        $levelCatIDs = array_filter(
            IPS_GetChildrenIDs($root),
            fn($cid) => $this->isCategory($cid) && !empty($levelFlags[$cid])
        );

        // EIN gemeinsamer Key-Namensraum über levels UND rooms hinweg,
        // persistiert je categoryID (MeterHub-Anforderung 28.08.2026) —
        // siehe resolveKey().
        $registry = $this->loadKeyRegistry();
        $data     = $this->roomDataMap();
        $extras   = $this->roomExtras();

        $levels = [];
        $rooms  = [];

        if (empty($levelCatIDs)) {
            // Keine Etagen-Ebene bestätigt: Kinder der Wurzelkategorie sind
            // direkt Räume.
            foreach (IPS_GetChildrenIDs($root) as $cid) {
                if (!$this->isCategory($cid)) {
                    continue;
                }
                $rooms[] = $this->buildRoom($cid, '', $registry, $data, $extras);
            }
        } else {
            foreach ($levelCatIDs as $lcid) {
                $key = $this->resolveKey($registry, $lcid, IPS_GetName($lcid));
                $levelLabel = IPS_GetName($lcid);
                $levels[] = [
                    'key'        => $key,
                    'label'      => $levelLabel,
                    'categoryID' => $lcid,
                    'order'      => $this->objectOrder($lcid),
                    'number'     => $this->extractNumber($levelLabel),
                ];
                foreach (IPS_GetChildrenIDs($lcid) as $rcid) {
                    if (!$this->isCategory($rcid)) {
                        continue;
                    }
                    $rooms[] = $this->buildRoom($rcid, $key, $registry, $data, $extras);
                }
            }

            // Räume, die die v0.2-Strukturanlage BEWUSST ohne Etagen-
            // Zuordnung direkt unter der Wurzel angelegt hat (auch wenn
            // andere Räume derselben Struktur Etagen haben) — Live-Fund
            // 29.08.2026: wurden bislang komplett übersehen, weil dieser
            // Zweig nur die Kinder JE Etage durchsucht. Erkennbar am
            // strukt_-Ident-Präfix des Generators, NICHT einfach jede
            // unflagged Kategorie — sonst kämen hier wieder Gewerke-
            // Kategorien (Energie/Heizung/Test) als Räume rein, genau das
            // Problem, das die Etagen-Häkchen lösen sollen.
            $levelCatIDSet = array_flip($levelCatIDs);
            foreach (IPS_GetChildrenIDs($root) as $cid) {
                if (isset($levelCatIDSet[$cid]) || !$this->isCategory($cid)) {
                    continue;
                }
                if (strpos(IPS_GetObject($cid)['ObjectIdent'], 'strukt_') === 0) {
                    $rooms[] = $this->buildRoom($cid, '', $registry, $data, $extras);
                }
            }
        }

        $this->pruneAndSaveKeyRegistry($registry);

        $placed = $this->tradeDevices();
        foreach ($levels as $i => $level) {
            $levels[$i]['tradeDevices'] = $placed[$level['categoryID']] ?? [];
        }
        foreach ($rooms as $i => $room) {
            $rooms[$i]['tradeDevices'] = $placed[$room['categoryID']] ?? [];
        }
        $trades  = $this->tradeList();
        $central = $placed[-1] ?? [];

        return [
            'contractVersion'    => self::CONTRACT_VERSION,
            'instanceID'         => $this->InstanceID,
            'structureChangedAt' => $this->touchChangeTimestamp($levels, $rooms, $trades, $central),
            'levels'             => $levels,
            'rooms'              => $rooms,
            'trades'             => $trades,
            'centralDevices'     => $central,
        ];
    }

    /** @return array<int, array{key: string, label: string, own: bool, subTrades: array}> */
    private function tradeList(): array
    {
        $own  = $this->customTrades();
        $list = [];
        // ohne tradeLabels(): der Vertrag übersetzt nichts
        foreach (RAUMInventur::GEWERKE + $own as $key => $label) {
            $subs = [];
            foreach (RAUMInventur::UNTERGEWERKE[$key] ?? [] as $sub => $name) {
                $subs[] = ['key' => $sub, 'label' => $name];
            }
            $list[] = ['key' => $key, 'label' => $label, 'own' => isset($own[$key]), 'subTrades' => $subs];
        }
        return $list;
    }

    /**
     * Bestätigte Zuordnungen mit Gewerk, nach Raum oder Etage (-1 = ohne Raum, zentral). Nur eigene Attribute
     * und das Vorhandensein der Instanz: Konsumenten dürfen den Vertrag jederzeit abfragen.
     *
     * @return array<int, array<int, array{instanceID: int, trade: string, subTrade: string}>>
     */
    private function tradeDevices(): array
    {
        $out = [];
        $all = $this->assignments();
        ksort($all);
        foreach ($all as $id => $entry) {
            $trade = (string) ($entry['trade'] ?? '');
            if (!$this->isTrade($trade) || !IPS_InstanceExists((int) $id)) {
                continue;
            }
            [$main, $sub] = RAUMInventur::teile($trade);
            $out[(int) ($entry['room'] ?? 0)][] = ['instanceID' => (int) $id, 'trade' => $main, 'subTrade' => $sub];
        }
        return $out;
    }

    private function buildRoom(int $categoryID, string $levelKey, array &$registry, array $data, array $extras): array
    {
        $label = IPS_GetName($categoryID);
        return [
            'key'               => $this->resolveKey($registry, $categoryID, $label),
            'label'             => $label,
            'level'             => $levelKey,
            'categoryID'        => $categoryID,
            'order'             => $this->objectOrder($categoryID),
            'roomType'          => $this->inferRoomType($label),
            'number'            => $this->extractNumber($label),
            'deviceInstanceIDs' => $this->resolveRoomDevices($categoryID),
        ] + $this->roomDetails($data[$categoryID] ?? [], $extras[$categoryID] ?? []);
    }

    // -----------------------------------------------------------------
    // Angaben je Raum (0.8, Vertrag 1.2 bis 1.4): Fühler, Ausrichtung, Raumdaten.
    // Gespeichert wird nur in der eigenen Property RoomData; Vorschläge
    // landen ausschließlich im offenen Formular.
    // -----------------------------------------------------------------

    /** @return array<int, array> categoryID => gespeicherte Zeile */
    private function roomDataMap(): array
    {
        $map = [];
        foreach (json_decode((string) $this->ReadPropertyString('RoomData'), true) ?: [] as $row) {
            if (is_array($row) && !empty($row['CategoryID'])) {
                $map[(int) $row['CategoryID']] = $row;
            }
        }
        return $map;
    }

    /** @return array<int, array<int, int[]>> categoryID => Art => Objekt-IDs (nur Bestätigtes) */
    private function roomExtras(): array
    {
        $out = [];
        $add = function (int $cid, int $kind, int $oid) use (&$out): void {
            if ($cid > 0 && $oid > 0) {
                $out[$cid][$kind][] = $oid;
            }
        };
        foreach ($this->propertyRows('RoomDevices') as $row) {
            if (!empty($row['Use'])) {
                $add((int) ($row['CategoryID'] ?? 0), (int) ($row['Kind'] ?? 0), (int) ($row['ObjectID'] ?? 0));
            }
        }
        foreach ($this->propertyRows('RoomManual') as $row) {
            $cid = (int) ($row['CategoryID'] ?? 0);
            $add($cid, self::KIND_THERMOSTAT, (int) ($row['ThermostatID'] ?? 0));
            $add($cid, self::KIND_TEMPERATURE, (int) ($row['TemperatureID'] ?? 0));
            $add($cid, self::KIND_HUMIDITY, (int) ($row['HumidityID'] ?? 0));
        }
        return $out;
    }

    private function propertyRows(string $property): array
    {
        $rows = json_decode((string) $this->ReadPropertyString($property), true);
        return array_values(array_filter(is_array($rows) ? $rows : [], 'is_array'));
    }

    private function objectExistsAs(int $id, int $kind): bool
    {
        if ($id <= 0) {
            return false;
        }
        return $kind === self::KIND_THERMOSTAT
            ? IPS_ObjectExists($id) && IPS_GetObject($id)['ObjectType'] === OBJECTTYPE_INSTANCE
            : IPS_VariableExists($id);
    }

    private function roomDetails(array $row, array $extras = []): array
    {
        // Führender Fühler zuerst, dann die weiteren; nur vorhandene, ohne Doppelte
        $list = function (int $leading, int $kind) use ($extras): array {
            $ids = array_merge([$leading], $extras[$kind] ?? []);
            return array_values(array_unique(array_filter($ids, fn($id) => $this->objectExistsAs($id, $kind))));
        };
        $measure = function (string $field) use ($row): ?float {
            $v = (float) ($row[$field] ?? 0);
            return $v > 0 ? round($v, 2) : null;
        };
        $surface     = $this->heatingSurface($row);
        $zone        = $this->zone($row);
        $outdoor     = $zone === self::ZONE_OUTDOOR;
        $temperatures = $list((int) ($row['TemperatureID'] ?? 0), self::KIND_TEMPERATURE);
        $humidities   = $list((int) ($row['HumidityID'] ?? 0), self::KIND_HUMIDITY);
        $thermostats  = $outdoor ? [] : $list(0, self::KIND_THERMOSTAT);
        $temperature  = $temperatures[0] ?? 0;
        $humidity     = $humidities[0] ?? 0;
        $heating     = $outdoor ? 'none' : self::HEATING_SURFACES[$surface];

        // Außenwerte nie als Raumwerte ausgeben – auch ein Konsument, der
        // "outdoor" noch nicht kennt, darf sie nicht für die Raumluft halten.
        return [
            'temperatureID'        => $outdoor ? 0 : $temperature,
            'humidityID'           => $outdoor ? 0 : $humidity,
            'orientationDeg'       => RAUMErkennung::richtungen((string) ($row['Orientation'] ?? ''))[0],
            'areaM2'               => $measure('Area'),
            'heightM'              => $outdoor ? null : $measure('Height'),
            'heatingSurface'       => $heating,
            'heated'               => $heating === '' ? null : $heating !== 'none',
            'outdoor'              => $zone === 0 ? null : $outdoor,
            'outdoorTemperatureID' => $outdoor ? $temperature : 0,
            'outdoorHumidityID'    => $outdoor ? $humidity : 0,
            'thermostatInstanceIDs'=> $thermostats,
            'temperatureIDs'       => $outdoor ? [] : $temperatures,
            'humidityIDs'          => $outdoor ? [] : $humidities,
            'outdoorTemperatureIDs'=> $outdoor ? $temperatures : [],
            'outdoorHumidityIDs'   => $outdoor ? $humidities : [],
        ];
    }

    // Zeilen bis 0.8.1 kannten nur „Beheizt“: ja (1) = Art nicht angegeben,
    // nein (2) = keine eigene Heizfläche. Mit dem nächsten „Übernehmen“ steht
    // die Zeile im neuen Format in der Eigenschaft.
    private function heatingSurface(array $row): int
    {
        if (!array_key_exists('HeatingSurface', $row)) {
            return [1 => 5, 2 => 4][(int) ($row['Heated'] ?? 0)] ?? 0;
        }
        $surface = (int) $row['HeatingSurface'];
        return isset(self::HEATING_SURFACES[$surface]) ? $surface : 0;
    }

    private function zone(array $row): int
    {
        $zone = (int) ($row['Zone'] ?? 0);
        return $zone === 1 || $zone === self::ZONE_OUTDOOR ? $zone : 0;
    }

    private function roomDataFields(array $row): array
    {
        return [
            'Zone'           => $this->zone($row),
            'TemperatureID'  => (int) ($row['TemperatureID'] ?? 0),
            'HumidityID'     => (int) ($row['HumidityID'] ?? 0),
            'Orientation'    => trim((string) ($row['Orientation'] ?? '')),
            'Area'           => (float) ($row['Area'] ?? 0),
            'Height'         => (float) ($row['Height'] ?? 0),
            'HeatingSurface' => $this->heatingSurface($row),
        ];
    }

    private function hasRoomData(array $fields): bool
    {
        return $fields['Zone'] > 0 || $fields['TemperatureID'] > 0 || $fields['HumidityID'] > 0 || $fields['Orientation'] !== ''
            || $fields['Area'] > 0 || $fields['Height'] > 0 || $fields['HeatingSurface'] > 0;
    }

    // Zeilen der Formularliste: alle Räume der Struktur, danach gespeicherte
    // Angaben zu Kategorien, die gerade kein Raum sind (z. B. Etagen-Häkchen
    // entfernt) – sonst gingen sie beim nächsten „Übernehmen“ verloren.
    private function roomDataRows(array $structure, array $open = []): array
    {
        $saved = $this->roomDataMap();
        foreach ($open as $row) {
            if (!empty($row['CategoryID'])) {
                $saved[(int) $row['CategoryID']] = $row;
            }
        }

        $rows = [];
        foreach ($structure['rooms'] as $room) {
            $cid = $room['categoryID'];
            $fields     = $this->roomDataFields($saved[$cid] ?? []);
            $candidates = $this->sensorCandidates($cid, $fields['Zone'] === self::ZONE_OUTDOOR);
            $rows[] = $this->roomDataRow(
                $cid,
                $room['label'],
                $room['level'] !== '' ? $this->levelLabel($structure, $room['level']) : '—',
                $fields,
                '🌡️ ' . count($candidates['temperature']) . ' · 💧 ' . count($candidates['humidity'])
            );
            unset($saved[$cid]);
        }
        foreach ($saved as $cid => $row) {
            $fields = $this->roomDataFields($row);
            if (!IPS_ObjectExists($cid) || !$this->hasRoomData($fields)) {
                continue;
            }
            $rows[] = $this->roomDataRow($cid, IPS_GetName($cid) . $this->t(' (not in the current structure)'), '—', $fields, '');
        }
        return $rows;
    }

    private function roomDataRow(int $cid, string $room, string $level, array $fields, string $hint): array
    {
        $notes = $hint === '' ? [] : [$hint];
        $unclear = RAUMErkennung::richtungen($fields['Orientation'])[1];
        if ($unclear) {
            $notes[] = $this->t('⚠️ window direction not understood: %s', implode(', ', $unclear));
        }
        foreach (['TemperatureID', 'HumidityID'] as $f) {
            if ($fields[$f] > 0 && !IPS_VariableExists($fields[$f])) {
                $notes[] = $this->t('⚠️ selected variable no longer exists');
                break;
            }
        }
        if ($fields['Zone'] === self::ZONE_OUTDOOR && ($fields['Height'] > 0 || !in_array(self::HEATING_SURFACES[$fields['HeatingSurface']], ['', 'none'], true))) {
            $notes[] = $this->t('ℹ️ outdoor area: heating surface and height are not passed on');
        }
        return ['CategoryID' => $cid, 'Raum' => $room, 'Etage' => $level] + $fields + ['Hinweis' => implode(' · ', $notes)];
    }

    /**
     * Zahlen-Variablen eines Raums, die als Temperatur- bzw. Feuchtefühler in
     * Frage kommen, beste zuerst: direkt im Raum verlinkte vor Geräte-
     * Variablen, Raumfühler vor allgemeinem Wert, Gerät mit Temperatur UND
     * Feuchte (typischer Raumfühler) vor einzelnem Wert.
     *
     * @return array{temperature: int[], humidity: int[]}
     */
    private function sensorCandidates(int $categoryID, bool $outdoor = false): array
    {
        $variables = []; // variableID => [direkt, Name, Gerätename, instanceID]
        $add = function (int $vid, bool $direct, string $extraName) use (&$variables): void {
            if (!IPS_VariableExists($vid) || (isset($variables[$vid]) && !$direct)) {
                return;
            }
            $parent = IPS_GetParent($vid);
            $isDevice = $parent > 0 && IPS_ObjectExists($parent) && IPS_GetObject($parent)['ObjectType'] === OBJECTTYPE_INSTANCE;
            $variables[$vid] = [$direct, trim(IPS_GetName($vid) . ' ' . $extraName), $isDevice ? IPS_GetName($parent) : '', $isDevice ? $parent : 0];
        };
        $addDevice = function (int $iid) use ($add): void {
            foreach (IPS_GetChildrenIDs($iid) as $vid) {
                if (IPS_GetObject($vid)['ObjectType'] === OBJECTTYPE_VARIABLE) {
                    $add($vid, false, '');
                }
            }
        };

        // Alle Variablen der Geräte des Raums (auch wenn nur EINE davon verlinkt
        // ist, z. B. die Helligkeit eines Multisensors) …
        foreach ($this->resolveRoomDevices($categoryID) as $iid) {
            $addDevice($iid);
        }
        // … und die direkt im Raum liegenden bzw. verlinkten Variablen bevorzugt.
        foreach (IPS_GetChildrenIDs($categoryID) as $cid) {
            $object = IPS_GetObject($cid);
            if ($object['ObjectType'] === OBJECTTYPE_VARIABLE) {
                $add($cid, true, '');
            } elseif ($object['ObjectType'] === OBJECTTYPE_LINK) {
                $target = IPS_GetLink($cid)['TargetID'];
                if ($target > 0 && IPS_ObjectExists($target) && IPS_GetObject($target)['ObjectType'] === OBJECTTYPE_VARIABLE) {
                    $add($target, true, (string) $object['ObjectName']);
                }
            }
        }

        $found = ['temperature' => [], 'humidity' => []];
        foreach ($variables as $vid => [$direct, $name, $device, $instance]) {
            $v = IPS_GetVariable($vid);
            if (!in_array($v['VariableType'], [1, 2], true)) {
                continue;
            }
            $profile = (string) ($v['VariableCustomProfile'] ?: $v['VariableProfile']);
            $t = RAUMErkennung::temperaturRang($name, $profile, $device, $outdoor);
            if ($t !== null) {
                $found['temperature'][$vid] = [$direct ? 0 : 1, $t, $instance];
            }
            $h = RAUMErkennung::feuchteRang($name, $profile, $device, $outdoor);
            if ($h !== null) {
                $found['humidity'][$vid] = [$direct ? 0 : 1, $h, $instance];
            }
        }

        $both = array_intersect(
            array_filter(array_column($found['temperature'], 2)),
            array_filter(array_column($found['humidity'], 2))
        );
        $out = [];
        foreach ($found as $kind => $list) {
            $ids = array_keys($list);
            usort($ids, fn($a, $b) => [$list[$a][0], $list[$a][1], in_array($list[$a][2], $both, true) ? 0 : 1, $a]
                <=> [$list[$b][0], $list[$b][1], in_array($list[$b][2], $both, true) ? 0 : 1, $b]);
            $out[$kind] = $ids;
        }
        return $out;
    }

    // Reihenfolge nach SUITE.md: Name, Info-Feld, dann übergeordnete Ordner (bis 3 Ebenen)
    private function suggestOrientation(int $categoryID): ?int
    {
        $id = $categoryID;
        for ($level = 0; $level <= 3 && $id > 0 && IPS_ObjectExists($id); $level++) {
            $object = IPS_GetObject($id);
            foreach ([IPS_GetName($id), (string) ($object['ObjectInfo'] ?? '')] as $text) {
                $degrees = RAUMErkennung::richtungAusText($text);
                if ($degrees !== null) {
                    return (int) round($degrees) % 360;
                }
            }
            $id = IPS_GetParent($id);
        }
        return null;
    }

    /** Formular-Knopf: füllt NUR leere Felder der offenen Liste, gespeichert wird erst mit „Übernehmen“. */
    public function SuggestRoomData(mixed $rows): string
    {
        $structure = $this->buildStructure();
        $list      = $this->roomDataRows($structure, $this->normalizeFormList($rows));
        $inRooms   = array_flip(array_column($structure['rooms'], 'categoryID'));
        $filled    = ['Zone' => 0, 'TemperatureID' => 0, 'HumidityID' => 0, 'Orientation' => 0];

        // Erst die Außenbereiche, denn für sie gelten andere Fühlerregeln
        $labels = array_column($structure['rooms'], 'label', 'categoryID');
        foreach ($list as &$row) {
            if (isset($inRooms[$row['CategoryID']]) && $row['Zone'] === 0 && RAUMErkennung::istAussenbereich($labels[$row['CategoryID']])) {
                $row['Zone'] = self::ZONE_OUTDOOR;
                $filled['Zone']++;
            }
        }
        unset($row);
        $list = $this->roomDataRows($structure, $list);

        foreach ($list as &$row) {
            if (!isset($inRooms[$row['CategoryID']])) {
                continue;
            }
            $candidates = $this->sensorCandidates($row['CategoryID'], $row['Zone'] === self::ZONE_OUTDOOR);
            foreach (['TemperatureID' => 'temperature', 'HumidityID' => 'humidity'] as $field => $kind) {
                if ($row[$field] <= 0 && $candidates[$kind]) {
                    $row[$field] = $candidates[$kind][0];
                    $filled[$field]++;
                }
            }
            if ($row['Orientation'] === '') {
                $degrees = $this->suggestOrientation($row['CategoryID']);
                if ($degrees !== null) {
                    $row['Orientation'] = $degrees . '°';
                    $filled['Orientation']++;
                }
            }
        }
        unset($row);

        $this->UpdateFormField('RoomData', 'values', json_encode($list, JSON_UNESCAPED_UNICODE));
        if (array_sum($filled) === 0) {
            return $this->t('ℹ️ Nothing to fill in – all fields with a candidate are already set, or no candidate was found.');
        }
        return $this->t('✅ Filled in: %d outdoor area(s), %d temperature, %d humidity, %d window direction(s). Please check and save with “Apply”.', $filled['Zone'], $filled['TemperatureID'], $filled['HumidityID'], $filled['Orientation']);
    }

    private function injectRoomData(array &$form): void
    {
        $el = &$this->findFormElementByName($form['elements'], 'RoomData');
        if ($el !== null) {
            $el['values'] = $this->roomDataRows($this->buildStructure());
        }
    }

    // -----------------------------------------------------------------
    // Ansichten aus Verknüpfungen (0.11), Arbeit in RAUMAnsicht.php
    // -----------------------------------------------------------------

    /** RAUM_PreviewViews($id, $Rooms, $Trades, $TradeRootID): string — zeigt, was angelegt würde */
    public function PreviewViews(bool $Rooms, bool $Trades, int $TradeRootID): string
    {
        $plan = $this->planViews($Rooms, $Trades, $TradeRootID);
        if ($plan['error'] !== '') {
            $this->WriteAttributeString('ViewPlanHash', '');
            return $this->showViewResult($plan['error']);
        }
        $this->UpdateFormField('ViewPreview', 'values', json_encode($this->viewPreviewRows($plan), JSON_UNESCAPED_UNICODE));
        $this->WriteAttributeString('ViewPlanHash', $this->viewPlanHash($plan, $TradeRootID));
        if ($plan['confirmed'] === 0) {
            return $this->showViewResult($this->t('ℹ️ No confirmed assignments yet. Confirm rooms and trades first.'));
        }
        $text = $plan['add'] || $plan['remove']
            ? $this->t('🔍 %d link(s) would be created, %d removed. Nothing has been changed yet.', count($plan['add']), count($plan['remove']))
            : $this->t('✅ The views are up to date.');
        if ($plan['moved'] > 0) {
            $text .= ' ' . $this->t('%d link(s) you moved yourself stay where they are.', $plan['moved']);
        }
        return $this->showViewResult($text);
    }

    /** RAUM_BuildViews($id, $Rooms, $Trades, $TradeRootID): string — legt an, was die Vorschau gezeigt hat */
    public function BuildViews(bool $Rooms, bool $Trades, int $TradeRootID): string
    {
        $plan = $this->planViews($Rooms, $Trades, $TradeRootID);
        if ($plan['error'] !== '') {
            return $this->showViewResult($plan['error']);
        }
        if ($this->ReadAttributeString('ViewPlanHash') !== $this->viewPlanHash($plan, $TradeRootID)) {
            return $this->showViewResult($this->t('⛔ Please click “Preview” first: something has changed since the last preview, or there was none.'));
        }
        $done = $this->applyViews($plan, $TradeRootID);
        $this->WriteAttributeString('ViewPlanHash', '');
        $this->UpdateFormField('ViewPreview', 'values', '[]');
        return $this->showViewResult($this->t('✅ %d link(s) and %d category(ies) created, %d link(s) removed.', $done['links'], $done['cats'], $done['removed']));
    }

    /** RAUM_RemoveViews($id): string — entfernt nur, was das Modul selbst angelegt hat */
    public function RemoveViews(): string
    {
        $r = $this->deleteViews();
        $this->WriteAttributeString('ViewPlanHash', '');
        $this->UpdateFormField('ViewPreview', 'values', '[]');
        $text = $this->t('✅ %d link(s) and %d category(ies) removed.', $r['removed'], $r['cats']);
        if ($r['kept'] > 0) {
            $text .= ' ' . $this->t('%d link(s) you moved yourself stay where they are.', $r['kept']);
        }
        return $this->showViewResult($text);
    }

    private function showViewResult(string $text): string
    {
        $this->UpdateFormField('ViewResult', 'caption', $text);
        return $text;
    }

    // -----------------------------------------------------------------
    // Inventur (0.10): jedes Gerät mit Raum und Gewerk. Liest nur; geändert
    // wird ausschließlich das eigene Attribut „Assignments“.
    // Regeln: RAUMInventur.php.
    // -----------------------------------------------------------------

    /**
     * RAUM_SetInventoryAssignment($id, $ObjectID, $Room, $Trade): void
     * Speichert die Zuordnung eines Geräts. $Room: Kategorie-ID eines Raums oder
     * einer Etage (ganzes Geschoss), -1 = keinem Raum zugeordnet (z. B. zentral), 0 = offen. $Trade: Schlüssel
     * aus RAUMInventur::GEWERKE, 'none' oder ''. Beides offen entfernt die
     * Bestätigung wieder.
     */
    public function SetInventoryAssignment(int $ObjectID, int $Room, string $Trade): void
    {
        if (!IPS_ObjectExists($ObjectID)) {
            $this->UpdateFormField('InventoryResult', 'caption', $this->t('⛔ This device no longer exists.'));
            return;
        }
        if ($Trade !== '' && $Trade !== RAUMInventur::KEIN_GEWERK && !$this->isTrade($Trade)) {
            $Trade = '';
        }
        $all = $this->assignments();
        if ($Room === 0 && $Trade === '') {
            unset($all[$ObjectID]);
        } else {
            $all[$ObjectID] = ['room' => $Room, 'trade' => $Trade];
        }
        $this->WriteAttributeString('Assignments', (string) json_encode($all));
        $text = $this->t('✅ Saved: %s', IPS_GetName($ObjectID));
        if (isset($all[$ObjectID]) && $this->missingPart($Room, $Trade, $this->inventoryPlaces($this->buildStructure())) !== '') {
            $text = $this->t('⚠️ Saved, but “%s” lacks a room or a trade: other modules do not get it.', IPS_GetName($ObjectID));
        }
        $this->UpdateFormField('InventoryResult', 'caption', $text);
    }

    /**
     * Was einer Zuordnung fehlt, damit andere Module das Gerät bekommen: 'r' Raum (oder „zentral“),
     * 't' Gewerk, '' nichts. „Nicht anzeigen“ braucht keinen Raum.
     *
     * @param array<int, mixed> $places Räume und Etagen je Kategorie-ID
     */
    private function missingPart(int $room, string $trade, array $places): string
    {
        if ($trade === RAUMInventur::KEIN_GEWERK) {
            return '';
        }
        if ($room !== -1 && !isset($places[$room])) {
            return 'r';
        }
        return $this->isTrade($trade) ? '' : 't';
    }

    /** RAUM_ConfirmInventorySuggestions($id): string — alle offenen Vorschläge bestätigen */
    public function ConfirmInventorySuggestions(): string
    {
        $all  = $this->assignments();
        $n    = 0;
        $left = 0;
        foreach ($this->inventory()['devices'] as $d) {
            if ($d['state'] !== 'suggestion') {
                continue;
            }
            if ($d['missing'] !== '') {
                $left++; // sonst sähe es erledigt aus, käme aber bei keinem anderen Modul an
                continue;
            }
            $all[$d['id']] = ['room' => $d['room'], 'trade' => $d['trade']];
            $n++;
        }
        $this->WriteAttributeString('Assignments', (string) json_encode($all));
        $this->refreshInventoryFields();
        $text = $this->t('✅ %d suggestion(s) confirmed.', $n);
        return $left === 0 ? $text : $text . "\n" . $this->t('⚠️ %d without room or trade stay suggestions.', $left);
    }

    /** RAUM_ResetInventoryAssignments($id): string — alle Bestätigungen verwerfen */
    public function ResetInventoryAssignments(): string
    {
        $n = count($this->assignments());
        $this->WriteAttributeString('Assignments', '{}');
        $this->refreshInventoryFields();
        return $this->t('✅ %d confirmation(s) removed.', $n);
    }

    private function refreshInventoryFields(): void
    {
        $inventory = $this->inventory(true);
        $this->UpdateFormField('Inventory', 'values', json_encode($this->inventoryRows($inventory), JSON_UNESCAPED_UNICODE));
        $this->UpdateFormField('InventorySummary', 'caption', $this->inventorySummary($inventory));
    }

    /** @return array<int, array{room:int, trade:string}> */
    private function assignments(): array
    {
        $saved = json_decode((string) $this->ReadAttributeString('Assignments'), true);
        return is_array($saved) ? $saved : [];
    }

    /** @return array<int, array{label:string, level:string}> Räume der Struktur, Kategorie-ID => Name und Etage */
    private function inventoryRooms(array $structure): array
    {
        $levels = array_column($structure['levels'], 'label', 'key');
        $rooms  = [];
        foreach ($structure['rooms'] as $r) {
            $rooms[$r['categoryID']] = ['label' => $r['label'], 'level' => (string) ($levels[$r['level']] ?? '')];
        }
        return $rooms;
    }

    /** @return array<int, string> Etagen der Struktur, Kategorie-ID => Name */
    private function inventoryFloors(array $structure): array
    {
        return array_column($structure['levels'], 'label', 'categoryID');
    }

    /** @return array<int, mixed> alles, wohin ein Gerät gehören kann: Räume und ganze Etagen */
    private function inventoryPlaces(array $structure): array
    {
        return $this->inventoryRooms($structure) + $this->inventoryFloors($structure);
    }

    /** @return array<int, bool> MQTT-Instanzen, die nur einzelne Werte sind (RAUMInventur::mqttEinzelwerte) */
    private function mqttSingleValues(): array
    {
        $topics = [];
        foreach (IPS_GetInstanceList() as $iid) {
            if (RAUMInventur::istMqtt((string) (IPS_GetInstance($iid)['ModuleInfo']['ModuleName'] ?? ''))) {
                $config       = json_decode((string) IPS_GetConfiguration($iid), true);
                $topics[$iid] = (string) ($config['Topic'] ?? '');
            }
        }
        $single = RAUMInventur::mqttEinzelwerte($topics);
        $this->WriteAttributeString('MqttSingle', (string) json_encode(array_keys($single)));
        return $single;
    }

    private function inventoryRoomTitle(array $room): string
    {
        return $room['level'] !== '' ? $room['level'] . ' › ' . $room['label'] : $room['label'];
    }

    /** @return string[] Namen der übergeordneten Objekte, nächstes zuerst */
    private function parentNames(int $id): array
    {
        $names = [];
        for ($p = IPS_GetParent($id), $i = 0; $p > 0 && $i < 20; $p = IPS_GetParent($p), $i++) {
            $names[] = IPS_GetName($p);
        }
        return $names;
    }

    private function hasVariables(int $instanceID): bool
    {
        foreach (IPS_GetChildrenIDs($instanceID) as $cid) {
            if (IPS_GetObject($cid)['ObjectType'] === OBJECTTYPE_VARIABLE) {
                return true;
            }
        }
        return false;
    }

    /**
     * Wo ein Gerät heute schon einem Raum zugewiesen ist.
     *
     * @return array{placed: array<int, int[]>, confirmed: array<int, int[]>, floors: array<int, int[]>} Instanz-ID => Raum- bzw. Etagen-IDs
     */
    private function knownRooms(array $structure): array
    {
        $placed    = [];
        $confirmed = [];
        $add = function (array &$map, int $iid, int $room): void {
            if ($iid > 0 && !in_array($room, $map[$iid] ?? [], true)) {
                $map[$iid][] = $room;
            }
        };
        foreach ($structure['rooms'] as $r) {
            $cid = $r['categoryID'];
            foreach ($r['deviceInstanceIDs'] as $iid) {
                $add($placed, $iid, $cid);
            }
            foreach ($r['thermostatInstanceIDs'] as $iid) {
                $add($confirmed, $iid, $cid);
            }
            // Fühler, die der Nutzer diesem Raum zugewiesen hat
            foreach (array_merge($r['temperatureIDs'], $r['humidityIDs'], $r['outdoorTemperatureIDs'], $r['outdoorHumidityIDs']) as $vid) {
                if (IPS_ObjectExists($vid)) {
                    $parent = IPS_GetParent($vid);
                    if ($parent > 0 && IPS_GetObject($parent)['ObjectType'] === OBJECTTYPE_INSTANCE) {
                        $add($confirmed, $parent, $cid);
                    }
                }
            }
        }
        // direkt in der Etage abgelegt oder verlinkt: ganzes Geschoss
        $floors = [];
        foreach ($structure['levels'] as $level) {
            foreach ($this->resolveRoomDevices($level['categoryID']) as $iid) {
                $add($floors, $iid, $level['categoryID']);
            }
        }
        return ['placed' => $placed, 'confirmed' => $confirmed, 'floors' => $floors];
    }

    /**
     * @return array{rooms: array, devices: array<int, array>, skipped: array<string, int>, other: array<string, int>}
     */
    private function inventory(bool $cached = false): array
    {
        // $cached: in Kachel-Wegen keine anderen Instanzen befragen, sie könnten dabei belegt sein
        // (SUITE.md, Instanzen blockieren sich)
        $structure = $this->buildStructure();
        $rooms     = $this->inventoryRooms($structure);
        $floors    = $this->inventoryFloors($structure);
        $known     = $this->knownRooms($structure);
        $saved     = $this->assignments();
        $skipped   = [RAUMInventur::DATENPUNKT => 0, RAUMInventur::ANZEIGE => 0, RAUMInventur::HILFE => 0, 'empty' => 0];
        $connections = 0;
        $devices   = [];
        $singleValues = $cached
            ? array_fill_keys((array) json_decode($this->ReadAttributeString('MqttSingle'), true), true)
            : $this->mqttSingleValues();
        foreach (IPS_GetInstanceList() as $iid) {
            $info = IPS_GetInstance($iid)['ModuleInfo'];
            $type = (int) ($info['ModuleType'] ?? 3);
            if ($type !== 3) {
                // 1 = I/O, 2 = Splitter, 4 = Konfigurator, 5 = Suche
                $connections += in_array($type, [1, 2, 4, 5], true) ? 1 : 0;
                continue;
            }
            $module  = (string) ($info['ModuleName'] ?? '');
            $kind    = RAUMInventur::art($module, isset($singleValues[$iid]));
            $isKnown = isset($known['placed'][$iid]) || isset($known['confirmed'][$iid]) || isset($known['floors'][$iid]) || isset($saved[$iid]);
            if ($kind === RAUMInventur::ANZEIGE || ($kind !== RAUMInventur::GERAET && !$isKnown)) {
                $skipped[$kind]++;
                continue;
            }
            // Verwaltungswerkzeuge zeigen auch ohne Variablen etwas (ihr Formular), dieses Modul eingeschlossen
            if (!$isKnown && !$this->hasVariables($iid) && RAUMInventur::gewerk($module, '', []) !== 'system') {
                $skipped['empty']++;
                continue;
            }
            $devices[] = $this->inventoryDevice($iid, $module, $rooms, $floors, $known, $saved[$iid] ?? null);
        }
        $this->noteSameNames($devices);
        $order = ['suggestion' => 0, 'open' => 1, 'confirmed' => 2];
        usort($devices, fn($a, $b) => [$order[$a['state']], mb_strtolower($a['name']), $a['id']] <=> [$order[$b['state']], mb_strtolower($b['name']), $b['id']]);
        return [
            'rooms'   => $rooms,
            'floors'  => $floors,
            'devices' => $devices,
            'skipped' => $skipped,
            'other'   => ['connections' => $connections, 'scripts' => count(IPS_GetScriptList()), 'events' => count(IPS_GetEventList())],
        ];
    }

    /**
     * Ein Gerät kann mehrmals vorhanden sein: über zwei Zugänge (Steckdose und Cloud-Konto) oder als
     * alte und neue Anbindung. Gleiche Namen werden genannt, entscheiden muss der Nutzer.
     */
    private function noteSameNames(array &$devices): void
    {
        $byName = [];
        foreach ($devices as $i => $d) {
            $byName[RAUMInventur::normal($d['name'])][] = $i;
        }
        foreach ($byName as $key => $group) {
            if ($key === '' || count($group) < 2) {
                continue;
            }
            foreach ($group as $i) {
                $others = [];
                foreach ($group as $j) {
                    if ($j !== $i) {
                        $others[$devices[$j]['module']] = true;
                    }
                }
                $note = $this->t('same name also as: %s', implode(', ', array_keys($others)));
                $devices[$i]['reason'] = $devices[$i]['reason'] === '' ? $note : $devices[$i]['reason'] . ' · ' . $note;
            }
        }
    }

    /** Zeitpunkt des neuesten Werts eines Geräts, 0 = noch nie */
    private function lastValueAt(int $instanceID): int
    {
        $last = 0;
        foreach (IPS_GetChildrenIDs($instanceID) as $cid) {
            if (IPS_GetObject($cid)['ObjectType'] === OBJECTTYPE_VARIABLE) {
                $last = max($last, (int) IPS_GetVariable($cid)['VariableUpdated']);
            }
        }
        return $last;
    }

    private function inventoryDevice(int $iid, string $module, array $rooms, array $floors, array $known, ?array $saved): array
    {
        $name    = IPS_GetName($iid);
        $parents = $this->parentNames($iid);
        $path    = implode(' \\ ', array_reverse($parents));
        $device  = ['id' => $iid, 'name' => $name, 'module' => $module, 'path' => $path, 'room' => 0, 'trade' => '', 'state' => 'open', 'reason' => '', 'missing' => ''];

        if ($saved !== null) {
            $room = (int) ($saved['room'] ?? 0);
            $places = $rooms + $floors;
            if ($room > 0 && !isset($places[$room])) {
                $device['reason'] = $this->t('⚠️ the confirmed room no longer exists');
                $room = 0;
            }
            $trade = (string) ($saved['trade'] ?? '');
            return ['room' => $room, 'trade' => $trade, 'state' => 'confirmed', 'missing' => $this->missingPart($room, $trade, $places)] + $device;
        }

        // Demo- und Testobjekte bekommen keinen Vorschlag
        if (RAUMInventur::istTest($path . ' ' . $name)) {
            $device['reason'] = $this->t('demo or test object: no suggestion');
            return $device;
        }

        // Raum: Verknüpfung/Ablage vor eigener Fühlerzuordnung vor Name vor Kategorie
        $sources = [
            [$known['placed'][$iid] ?? [], $this->t('linked or placed in this room')],
            [$known['confirmed'][$iid] ?? [], $this->t('sensor or thermostat of this room')],
            [RAUMInventur::raeumeImText($name, $rooms), $this->t('from the name')],
        ];
        foreach ($parents as $parent) {
            $sources[] = [RAUMInventur::raeumeImText($parent, $rooms), $this->t('from the category')];
        }
        foreach ($sources as [$hits, $why]) {
            if (count($hits) === 1) {
                $device['room']   = $hits[0];
                $device['reason'] = $why;
                break;
            }
            if (count($hits) > 1) {
                $labels = array_map(fn($c) => $this->inventoryRoomTitle($rooms[$c]), $hits);
                $device['reason'] = $this->t('several rooms possible: %s', implode(', ', $labels));
                break;
            }
        }
        // Kein Raum erkannt: gehört es zum ganzen Geschoss?
        if ($device['room'] === 0 && $device['reason'] === '') {
            $sources = [
                [$known['floors'][$iid] ?? [], $this->t('linked or placed on this floor')],
                [RAUMInventur::etagenImText($name, $floors), $this->t('floor from the name')],
            ];
            foreach ($parents as $parent) {
                $sources[] = [RAUMInventur::etagenImText($parent, $floors), $this->t('floor from the category')];
            }
            foreach ($sources as [$hits, $why]) {
                if (count($hits) === 1) {
                    $device['room']   = $hits[0];
                    $device['reason'] = $why;
                    break;
                }
                if (count($hits) > 1) {
                    break;
                }
            }
        }
        $device['trade'] = $this->customTradeOf($name, $parents) ?: RAUMInventur::gewerk($module, $name, $parents);
        $second = RAUMInventur::untergewerk($device['trade'], $module, $name);
        if ($second !== '') {
            $device['trade'] .= '.' . $second;
        }
        // ein Verwaltungswerkzeug gehört zu keinem Raum, solange nichts anderes darauf hinweist
        if ($device['trade'] === 'system' && $device['room'] === 0 && $device['reason'] === '') {
            $device['room']   = -1;
            $device['reason'] = $this->t('administration tool: belongs to no room');
        }
        if ($device['room'] !== 0 || $device['trade'] !== '') {
            $device['state']   = 'suggestion';
            $device['missing'] = $this->missingPart($device['room'], $device['trade'], $rooms + $floors);
        }
        return $device;
    }

    private function inventoryRows(array $inventory): array
    {
        $states = ['suggestion' => $this->t('💡 suggestion'), 'open' => $this->t('❔ open'), 'confirmed' => $this->t('✅ confirmed')];
        $gaps   = [
            'suggestion' => ['r' => $this->t('💡 without room'), 't' => $this->t('💡 without trade')],
            'confirmed'  => ['r' => $this->t('⚠️ room missing'), 't' => $this->t('⚠️ trade missing')],
        ];
        $rows   = [];
        foreach ($inventory['devices'] as $d) {
            $rows[] = [
                'Status'   => $gaps[$d['state']][$d['missing']] ?? $states[$d['state']],
                'Name'     => $d['name'],
                'Art'      => $d['module'],
                'Ort'      => $d['path'],
                'Last'     => ($at = $this->lastValueAt($d['id'])) > 0 ? date($this->t('Y-m-d') . ' H:i', $at) : '–',
                'Room'     => $d['room'],
                'Trade'    => $d['trade'],
                'Grund'    => $d['reason'],
                'ObjectID' => $d['id'],
            ];
        }
        return $rows;
    }

    private function inventorySummary(array $inventory): string
    {
        $n    = ['suggestion' => 0, 'open' => 0, 'confirmed' => 0];
        $gaps = 0;
        foreach ($inventory['devices'] as $d) {
            $n[$d['state']]++;
            $gaps += $d['state'] === 'confirmed' && $d['missing'] !== '' ? 1 : 0;
        }
        $s = $inventory['skipped'];
        return $this->t('%d device(s): %d confirmed, %d with a suggestion, %d open.', count($inventory['devices']), $n['confirmed'], $n['suggestion'], $n['open'])
            . ($gaps === 0 ? '' : "\n" . $this->t('⚠️ %d confirmed device(s) lack a room or a trade. Other modules do not get them. Choose a room, “no room (central or whole building)” or “do not show”.', $gaps))
            . "\n" . $this->t('Not in the list: %d data point(s), %d tile(s) and view(s), %d helper instance(s), %d instance(s) without variables.', $s[RAUMInventur::DATENPUNKT], $s[RAUMInventur::ANZEIGE], $s[RAUMInventur::HILFE], $s['empty'])
            . "\n" . $this->t('Also in your object tree: %d connection instance(s) (I/O, gateway, configurator, discovery), %d script(s), %d event(s).', $inventory['other']['connections'], $inventory['other']['scripts'], $inventory['other']['events']);
    }

    private function injectInventory(array &$form): void
    {
        $inventory = $this->inventory();
        $summary = &$this->findFormElementByName($form['elements'], 'InventorySummary');
        if ($summary !== null) {
            $summary['caption'] = $this->inventorySummary($inventory);
        }
        unset($summary);
        $list = &$this->findFormElementByName($form['elements'], 'Inventory');
        if ($list === null) {
            return;
        }
        // Auswahlen: Spalte (Anzeige) und Bearbeiten-Fenster bekommen dieselben Einträge
        $roomOptions = [['caption' => '– open –', 'value' => 0], ['caption' => 'no room (central or whole building)', 'value' => -1]];
        foreach ($inventory['floors'] as $cid => $label) {
            $roomOptions[] = ['caption' => $this->t('%s (whole floor)', $label), 'value' => $cid];
        }
        foreach ($inventory['rooms'] as $cid => $room) {
            $roomOptions[] = ['caption' => $this->inventoryRoomTitle($room), 'value' => $cid];
        }
        $tradeOptions = [['caption' => '– open –', 'value' => ''], ['caption' => 'do not show', 'value' => RAUMInventur::KEIN_GEWERK]];
        foreach (RAUMInventur::GEWERKE as $key => $label) {
            $tradeOptions[] = ['caption' => $label, 'value' => $key];
            foreach (RAUMInventur::UNTERGEWERKE[$key] ?? [] as $second => $name) {
                // zusammengesetzt, darum hier selbst übersetzt
                $tradeOptions[] = ['caption' => $this->t($label) . ' › ' . $this->t($name), 'value' => $key . '.' . $second];
            }
        }
        foreach ($this->customTrades() as $key => $label) {
            $tradeOptions[] = ['caption' => $label, 'value' => $key];
        }
        $remove = &$this->findFormElementByName($form['elements'], 'CustomTrade');
        if ($remove !== null) {
            $remove['options'] = $this->customTradeOptions();
        }
        unset($remove);
        $options = ['Room' => $roomOptions, 'Trade' => $tradeOptions];
        foreach (['columns', 'form'] as $part) {
            foreach ($list[$part] as &$el) {
                if (isset($options[$el['name']])) {
                    if ($part === 'columns') {
                        $el['edit']['options'] = $options[$el['name']];
                    } else {
                        $el['options'] = $options[$el['name']];
                    }
                }
            }
            unset($el);
        }
        $list['values'] = $this->inventoryRows($inventory);
    }

    // -----------------------------------------------------------------
    // Thermostate und weitere Fühler je Raum (0.9). Fundstellen werden beim
    // Öffnen als Zeilen eingesetzt und gelten erst mit Haken und „Übernehmen“.
    // Bewusst ohne UpdateFormField auf diese Listen (SUITE.md, Wizard-Regel 3).
    // -----------------------------------------------------------------

    private function isThermostat(int $instanceID): bool
    {
        $variables = [];
        foreach (IPS_GetChildrenIDs($instanceID) as $vid) {
            if (IPS_GetObject($vid)['ObjectType'] === OBJECTTYPE_VARIABLE) {
                $v = IPS_GetVariable($vid);
                $variables[] = [IPS_GetName($vid), (string) ($v['VariableCustomProfile'] ?: $v['VariableProfile'])];
            }
        }
        return RAUMErkennung::istThermostat(IPS_GetName($instanceID), $this->moduleName($instanceID), $variables);
    }

    private function moduleName(int $instanceID): string
    {
        return (string) (IPS_GetInstance($instanceID)['ModuleInfo']['ModuleName'] ?? '');
    }

    /** @return array<int, array{0:int, 1:int}> [Art, Objekt-ID], die im Raum gefunden werden */
    private function detectedDevices(int $categoryID, array $fields): array
    {
        $outdoor = $fields['Zone'] === self::ZONE_OUTDOOR;
        $found   = [];
        if (!$outdoor) {
            foreach ($this->resolveRoomDevices($categoryID) as $iid) {
                if ($this->isThermostat($iid)) {
                    $found[] = [self::KIND_THERMOSTAT, $iid];
                }
            }
        }
        $candidates = $this->sensorCandidates($categoryID, $outdoor);
        foreach ([self::KIND_TEMPERATURE => ['temperature', 'TemperatureID'], self::KIND_HUMIDITY => ['humidity', 'HumidityID']] as $kind => [$list, $leading]) {
            foreach ($candidates[$list] as $vid) {
                if ($vid !== $fields[$leading]) {
                    $found[] = [$kind, $vid];
                }
            }
        }
        return $found;
    }

    private function roomTitle(array $structure, array $room): string
    {
        return $room['level'] !== '' ? $this->levelLabel($structure, $room['level']) . ' › ' . $room['label'] : $room['label'];
    }

    private function roomDeviceRows(array $structure): array
    {
        $ticked = [];
        foreach ($this->propertyRows('RoomDevices') as $row) {
            if (!empty($row['Use'])) {
                [$cid, $kind, $oid] = [(int) ($row['CategoryID'] ?? 0), (int) ($row['Kind'] ?? 0), (int) ($row['ObjectID'] ?? 0)];
                $ticked[$cid]["$kind:$oid"] = [$kind, $oid];
            }
        }
        $data = $this->roomDataMap();
        $rows = [];
        foreach ($structure['rooms'] as $room) {
            $cid    = $room['categoryID'];
            $fields = $this->roomDataFields($data[$cid] ?? []);
            $title  = $this->roomTitle($structure, $room);
            $own    = $ticked[$cid] ?? [];
            unset($ticked[$cid]);
            foreach ($this->detectedDevices($cid, $fields) as [$kind, $oid]) {
                $rows[] = $this->roomDeviceRow($cid, $title, $kind, $oid, isset($own["$kind:$oid"]), '');
                unset($own["$kind:$oid"]);
            }
            // Angekreuztes, das nicht (mehr) gefunden wird: stehen lassen und benennen
            foreach ($own as [$kind, $oid]) {
                $leading = $kind === self::KIND_TEMPERATURE ? $fields['TemperatureID'] : ($kind === self::KIND_HUMIDITY ? $fields['HumidityID'] : 0);
                if ($oid === $leading) {
                    continue; // ist inzwischen der führende Fühler
                }
                $note = $kind === self::KIND_THERMOSTAT && $fields['Zone'] === self::ZONE_OUTDOOR
                    ? $this->t('ℹ️ outdoor area: thermostats are not passed on')
                    : $this->t('ℹ️ no longer found in this room');
                $rows[] = $this->roomDeviceRow($cid, $title, $kind, $oid, true, $note);
            }
        }
        foreach ($ticked as $cid => $own) {
            if (!IPS_ObjectExists($cid)) {
                continue;
            }
            foreach ($own as [$kind, $oid]) {
                $rows[] = $this->roomDeviceRow($cid, IPS_GetName($cid) . $this->t(' (not in the current structure)'), $kind, $oid, true, '');
            }
        }
        return $rows;
    }

    private function roomDeviceRow(int $cid, string $room, int $kind, int $oid, bool $use, string $note): array
    {
        $kinds = [self::KIND_TEMPERATURE => 'Temperature sensor', self::KIND_HUMIDITY => 'Humidity sensor', self::KIND_THERMOSTAT => 'Thermostat'];
        if (!$this->objectExistsAs($oid, $kind)) {
            $device = '#' . $oid;
            $note   = $this->t('⚠️ no longer exists');
        } elseif ($kind === self::KIND_THERMOSTAT) {
            $device = IPS_GetName($oid) . ' (' . $this->moduleName($oid) . ')';
        } else {
            $parent = IPS_GetParent($oid);
            $device = ($parent > 0 && IPS_ObjectExists($parent) ? IPS_GetName($parent) . ' › ' : '') . IPS_GetName($oid);
            $note   = $note !== '' ? $note : (string) GetValueFormatted($oid);
        }
        return ['CategoryID' => $cid, 'Kind' => $kind, 'ObjectID' => $oid, 'Raum' => $room, 'Art' => $this->t($kinds[$kind] ?? ''), 'Geraet' => $device, 'Use' => $use, 'Hinweis' => $note];
    }

    /** Auswahlwerte der Spalte „Raum“ in der Liste der selbst hinzugefügten Zuordnungen */
    private function roomOptions(array $structure): array
    {
        $options = [['caption' => '– choose a room –', 'value' => 0]];
        $known   = [];
        foreach ($structure['rooms'] as $room) {
            $options[] = ['caption' => $this->roomTitle($structure, $room), 'value' => $room['categoryID']];
            $known[$room['categoryID']] = true;
        }
        foreach ($this->propertyRows('RoomManual') as $row) {
            $cid = (int) ($row['CategoryID'] ?? 0);
            if ($cid > 0 && !isset($known[$cid])) {
                $name      = IPS_ObjectExists($cid) ? IPS_GetName($cid) : '#' . $cid;
                $options[] = ['caption' => $name . $this->t(' (not in the current structure)'), 'value' => $cid];
                $known[$cid] = true;
            }
        }
        return $options;
    }

    /** Probleme der selbst hinzugefügten und angekreuzten Zuordnungen, leer wenn alles passt */
    private function roomDeviceProblems(array $structure, array $deviceRows): array
    {
        $missing = 0;
        foreach ($deviceRows as $row) {
            $missing += $row['Use'] && !$this->objectExistsAs($row['ObjectID'], $row['Kind']) ? 1 : 0;
        }
        $noRoom  = 0;
        $outdoor = 0;
        $data    = $this->roomDataMap();
        foreach ($this->propertyRows('RoomManual') as $row) {
            $cid     = (int) ($row['CategoryID'] ?? 0);
            $entries = 0;
            foreach (['ThermostatID' => self::KIND_THERMOSTAT, 'TemperatureID' => self::KIND_TEMPERATURE, 'HumidityID' => self::KIND_HUMIDITY] as $field => $kind) {
                $oid = (int) ($row[$field] ?? 0);
                if ($oid > 1) {
                    $entries++;
                    $missing += $this->objectExistsAs($oid, $kind) ? 0 : 1;
                }
            }
            $noRoom  += $cid <= 0 && $entries > 0 ? 1 : 0;
            $outdoor += (int) ($row['ThermostatID'] ?? 0) > 1 && $this->zone($data[$cid] ?? []) === self::ZONE_OUTDOOR ? 1 : 0;
        }
        $problems = [];
        if ($missing > 0) {
            $problems[] = $this->t('⚠️ %d assigned object(s) no longer exist. Untick or delete these entries.', $missing);
        }
        if ($noRoom > 0) {
            $problems[] = $this->t('⚠️ %d own assignment(s) without a room are ignored.', $noRoom);
        }
        if ($outdoor > 0) {
            $problems[] = $this->t('ℹ️ %d thermostat(s) in outdoor areas are not passed on.', $outdoor);
        }
        return $problems;
    }

    private function injectRoomDevices(array &$form): void
    {
        $structure = $this->buildStructure();
        $rows      = $this->roomDeviceRows($structure);
        $list      = &$this->findFormElementByName($form['elements'], 'RoomDevices');
        if ($list !== null) {
            $list['values']   = $rows;
            $list['rowCount'] = max(5, min(20, count($rows)));
        }
        $manual = &$this->findFormElementByName($form['elements'], 'RoomManual');
        if ($manual !== null) {
            foreach ($manual['columns'] as &$column) {
                if ($column['name'] === 'CategoryID') {
                    $column['edit']['options'] = $this->roomOptions($structure);
                }
            }
            unset($column);
        }
        $note     = &$this->findFormElementByName($form['elements'], 'RoomDeviceNote');
        $problems = $this->roomDeviceProblems($structure, $rows);
        if ($note !== null && $problems) {
            $note['caption'] = implode("\n", $problems);
            $note['visible'] = true;
        }
    }

    // -----------------------------------------------------------------
    // Persistente Keys (categoryID -> key), Änderungserkennung
    // -----------------------------------------------------------------

    private function loadKeyRegistry(): array
    {
        $data = json_decode($this->ReadAttributeString('KeyRegistry'), true);
        return is_array($data) ? $data : [];
    }

    // Liefert den persistierten Key einer categoryID; erzeugt und persistiert
    // beim ERSTEN Erfassen einen neuen (aus dem damaligen Label abgeleitet,
    // eindeutig gegen ALLE bereits vergebenen Keys — levels UND rooms teilen
    // sich einen Namensraum). Eine spätere Umbenennung der Kategorie ändert
    // den bereits vergebenen Key NICHT mehr.
    private function resolveKey(array &$registry, int $categoryID, string $label): string
    {
        if (isset($registry[$categoryID])) {
            return $registry[$categoryID];
        }
        $used = array_values($registry);
        $key  = $this->uniqueKey($label, $used);
        $registry[$categoryID] = $key;
        return $key;
    }

    // Entfernt nur Einträge, deren Kategorie in Symcon tatsächlich gelöscht
    // wurde — NICHT, wenn eine Kategorie nur gerade nicht Teil der aktuell
    // gewählten Struktur ist (z. B. Etagen-Häkchen kurzzeitig entfernt), damit
    // der Key bei Rückkehr stabil bleibt.
    private function pruneAndSaveKeyRegistry(array $registry): void
    {
        foreach (array_keys($registry) as $cid) {
            if (!IPS_ObjectExists((int) $cid)) {
                unset($registry[$cid]);
            }
        }
        $this->WriteAttributeString('KeyRegistry', json_encode($registry));
    }

    // Aktualisiert structureChangedAt nur, wenn sich levels/rooms inhaltlich
    // seit dem letzten Aufruf wirklich geändert haben (Hash-Vergleich) —
    // spart Konsumenten das Diffen des kompletten JSON (MeterHub/EMS-Wunsch
    // 28.08.2026).
    private function touchChangeTimestamp(array $levels, array $rooms, array $trades, array $central): int
    {
        $hash = md5(json_encode([$levels, $rooms, $trades, $central], JSON_UNESCAPED_UNICODE));
        if ($hash !== $this->ReadAttributeString('LastStructureHash')) {
            $this->WriteAttributeString('LastStructureHash', $hash);
            $this->WriteAttributeInteger('StructureChangedAt', time());
        }
        return $this->ReadAttributeInteger('StructureChangedAt');
    }

    // Vom Nutzer im Objektbaum gesetzte Sortierposition (Konsolen-Drag&Drop) —
    // robuster für Konsumenten als Array-Reihenfolge oder alphabetisches
    // Sortieren nach key/label (Dashboard-Wunsch, 28.08.2026: sonst würde
    // z. B. "Dachgeschoss" alphabetisch vor "Erdgeschoss" einsortieren).
    private function objectOrder(int $id): int
    {
        // IPS_GetObject() liefert den Schlüssel "ObjectPosition", NICHT
        // "Position" — Live-Fund 28.08.2026 beim v0.2-Testlauf: order war
        // seit Einführung immer 0, weil der falsche Array-Schlüssel gelesen
        // wurde ("Position" existiert im Rückgabe-Array schlicht nicht, "??"
        // fing das lautlos ab, ohne Fehler oder Warnung).
        return (int) (IPS_GetObject($id)['ObjectPosition'] ?? 0);
    }

    // Heuristische Best-Effort-Ableitung einer Geschoss-/Raumnummer aus dem
    // Namen — NUR eine Anzeige-/Ableitungs-Hilfe (z. B. für Konsumenten, die
    // Geräte-Idents aus der Raumnummer bilden wollen, Dietmar-Wunsch
    // 28.08.2026), kein garantierter Fachwert. Nummer kann vor ODER nach dem
    // Namen stehen ("101 Büro" / "Büro 101"), mit oder ohne Trenner
    // (Leerzeichen/Punkt/Bindestrich) — funktioniert unabhängig davon, ob die
    // Kategorie über den v0.2-Generator oder manuell entstanden ist. Rein
    // numerische Namen ("101") zuerst behandeln, sonst würde die
    // Nachgestellt-Regel sie fälschlich in z. B. "10"+"1" zerlegen.
    //
    // Zusammengesetzte Geschoss.Raum-Nummer ("1.11 Büro" = Geschoss 1, Raum
    // 11) — verbreitete Konvention bei öffentlichen Gebäuden/Institutionen
    // (z. B. Hochschulen, Verwaltungsgebäude, siehe CLAUDE.md-Recherche
    // 09.09.2026), MUSS vor den einfachen Ziffernfolgen-Regeln geprüft
    // werden: sonst würde die "vorne"-Regel bei "1.11 Büro" nur die "1" vor
    // dem Punkt greifen und die eigentliche Raumnummer "11" verlieren.
    private function extractNumber(string $label): ?string
    {
        $label = trim($label);
        if ($label === '') {
            return null;
        }
        if (preg_match('/^\d+$/', $label)) {
            return $label;
        }
        if (preg_match('/^\d+\.\d+$/', $label)) {
            return $label;
        }
        // Vorangestellte zusammengesetzte Nummer ("1.11 Büro").
        if (preg_match('/^(\d+\.\d+)(?=\D)/', $label, $m)) {
            return $m[1];
        }
        // Nachgestellte zusammengesetzte Nummer ("Büro 1.11").
        if (preg_match('/(?<=\D)(\d+\.\d+)$/', $label, $m)) {
            return $m[1];
        }
        // Nachgestellte Nummer zuerst prüfen (Standard-Konvention "Name 101").
        if (preg_match('/(\d+)$/', $label, $m)) {
            return $m[1];
        }
        // Vorangestellte Nummer ("101 Name").
        if (preg_match('/^(\d+)/', $label, $m)) {
            return $m[1];
        }
        return null;
    }

    // Heuristische Best-Effort-Ableitung des Raumtyps aus dem Kategorienamen,
    // NUR für Anzeige-Zwecke (z. B. Icon-Auswahl, Dashboard-Wunsch
    // 28.08.2026) — kein Fachwert, keine Garantie. Token-Abgleich (nicht
    // Substring) gegen ein festes deutsches Vokabular, damit z. B. "wc" nicht
    // versehentlich mitten in einem anderen Wort matcht. Unbekannt -> null,
    // niemals raten/erfinden.
    private function inferRoomType(string $label): ?string
    {
        // Deckt bewusst sowohl privaten als auch gewerblichen Sprachgebrauch ab
        // und seit 0.7.0 deutsche UND englische Raumnamen (zweisprachiges Modul)
        // (Grundregel "keine eigene Anlage als Norm" — nicht nur Wohnhaus-
        // Vokabular). Weiterhin rein heuristisch/optional, siehe Docblock.
        static $synonyms = [
            'kueche'           => ['kueche', 'kitchen'],
            'bad'              => ['bad', 'badezimmer', 'dusche', 'bath', 'bathroom', 'shower'],
            'wc'               => ['wc', 'toilette', 'sanitaer', 'toilet', 'restroom', 'washroom', 'lavatory'],
            'wohnzimmer'       => ['wohnzimmer', 'wohnen', 'living', 'livingroom'],
            'schlafzimmer'     => ['schlafzimmer', 'schlafen', 'bedroom'],
            'kinderzimmer'     => ['kinderzimmer', 'nursery', 'kidsroom'],
            'buero'            => ['buero', 'office', 'arbeitszimmer', 'study'],
            'besprechungsraum' => ['besprechungsraum', 'konferenzraum', 'meetingraum', 'seminarraum', 'schulungsraum', 'meeting', 'conference', 'boardroom'],
            'empfang'          => ['empfang', 'rezeption', 'lobby', 'eingang', 'reception', 'entrance'],
            'esszimmer'        => ['esszimmer', 'essen', 'kantine', 'pausenraum', 'personalraum', 'dining', 'diningroom', 'canteen', 'breakroom'],
            'flur'             => ['flur', 'diele', 'windfang', 'gang', 'korridor', 'hallway', 'corridor', 'passage'],
            'keller'           => ['keller', 'basement', 'cellar'],
            'dachboden'        => ['dachboden', 'spitzboden', 'attic', 'loft'],
            'hwr'              => ['hwr', 'hauswirtschaftsraum', 'hauswirtschaft', 'laundry', 'utility'],
            'vorrat'           => ['vorrat', 'vorratsraum', 'speisekammer', 'pantry', 'storeroom'],
            'lager'            => ['lager', 'lagerraum', 'lagerhalle', 'archiv', 'warehouse', 'storage', 'stockroom'],
            'garage'           => ['garage', 'tiefgarage', 'parkhaus', 'parking'],
            'carport'          => ['carport'],
            'schuppen'         => ['schuppen', 'geraeteschuppen', 'shed'],
            'terrasse'         => ['terrasse', 'terrace', 'patio'],
            'balkon'           => ['balkon', 'balcony'],
            'garten'           => ['garten', 'garden'],
            'treppe'           => ['treppe', 'treppenhaus', 'stairs', 'staircase', 'stairwell'],
            'technik'          => ['technik', 'technikraum', 'hausanschlussraum', 'serverraum', 'edv', 'technical', 'plantroom', 'mechanical'],
            'sauna'            => ['sauna'],
            'pool'             => ['pool', 'schwimmbad', 'swimmingpool'],
            'gaestezimmer'     => ['gaestezimmer', 'gaeste', 'guestroom', 'guest'],
            'abstellraum'      => ['abstellraum', 'abstellkammer', 'nebenraum', 'closet', 'boxroom'],
            'umkleide'         => ['umkleide', 'umkleideraum', 'changing', 'cloakroom'],
            'werkstatt'        => ['werkstatt', 'produktionshalle', 'fertigung', 'workshop', 'production'],
            'versand'          => ['versand', 'wareneingang', 'warenausgang', 'shipping', 'receiving', 'dispatch'],
            'labor'            => ['labor', 'lab', 'laboratory'],
        ];

        $slug   = strtr(mb_strtolower($label), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $tokens = preg_split('/[^a-z0-9]+/', $slug, -1, PREG_SPLIT_NO_EMPTY);

        foreach ($synonyms as $type => $words) {
            if (array_intersect($tokens, $words)) {
                return $type;
            }
        }
        return null;
    }

    // -----------------------------------------------------------------
    // v0.4 Namensprüfung — Namenskonventions-Berater. Rein DESKRIPTIV: die
    // MEHRHEIT der bestehenden Namen bestimmt "die Konvention", nichts wird
    // fest codiert vorgegeben (SUITE.md-Grundregel "keine eigene Anlage als
    // Norm" — jede Installation hat andere Vorlieben). Arbeitet direkt auf
    // buildStructure(), keine eigene Konfiguration nötig. Umbenennen ist
    // eine echte Schreiboperation (IPS_SetName()), deshalb nur für vom
    // Nutzer angehakte Zeilen mit Korrekturvorschlag, nie automatisch.
    // -----------------------------------------------------------------

    public function RunNamingCheck(): string
    {
        $findings = $this->analyzeNamingConventions();
        $status   = $this->namenspruefungStatusText($findings);
        $this->UpdateFormField('NamenspruefungStatus', 'caption', $status);
        $this->UpdateFormField('NamingFindings', 'values', json_encode($this->namingFindingRows($findings), JSON_UNESCAPED_UNICODE));
        return $status;
    }

    public function ApplyNamingFixes(mixed $findings): string
    {
        $rows = $this->normalizeFormList($findings);
        if (!$rows) {
            return $this->t('⛔ No valid data was passed.');
        }

        $applied = 0;
        foreach ($rows as $row) {
            if (empty($row['Anwenden']) || empty($row['Vorschlag']) || empty($row['ObjectID'])) {
                continue;
            }
            $objectID = (int) $row['ObjectID'];
            if (!IPS_ObjectExists($objectID)) {
                continue;
            }
            IPS_SetName($objectID, $row['Vorschlag']);
            $applied++;
        }

        // Nach Änderungen frisch neu analysieren — behobene Funde
        // verschwinden, sonst zeigt die Liste den jetzt falschen Altstand.
        $fresh = $this->analyzeNamingConventions();
        $this->UpdateFormField('NamenspruefungStatus', 'caption', $this->namenspruefungStatusText($fresh));
        $this->UpdateFormField('NamingFindings', 'values', json_encode($this->namingFindingRows($fresh), JSON_UNESCAPED_UNICODE));

        if ($applied === 0) {
            return $this->t('ℹ️ No row selected (or none had a suggested correction).');
        }
        return $this->t('✅ %d renaming(s) applied.', $applied);
    }

    private function analyzeNamingConventions(): array
    {
        $structure = $this->buildStructure();
        $entries   = [];
        foreach (array_merge($structure['levels'], $structure['rooms']) as $item) {
            $entries[] = [
                'categoryID' => $item['categoryID'],
                'label'      => $item['label'],
                'number'     => $item['number'],
            ];
        }

        return array_merge(
            $this->checkNumberPositionConsistency($entries),
            $this->checkCapitalizationConsistency($entries),
            $this->checkDuplicateLabels($entries),
            $this->checkCrypticLabels($entries)
        );
    }

    private function checkNumberPositionConsistency(array $entries): array
    {
        $withPos = [];
        foreach ($entries as $e) {
            $pos = $this->numberPosition($e['label']);
            if ($pos !== null) {
                $withPos[] = $e + ['position' => $pos];
            }
        }
        if (count($withPos) < 2) {
            return []; // zu wenig Datenbasis für eine Mehrheit
        }

        $counts = ['vorne' => 0, 'hinten' => 0];
        foreach ($withPos as $e) {
            $counts[$e['position']]++;
        }
        if ($counts['vorne'] === $counts['hinten']) {
            return []; // Patt, keine klare Mehrheit — nichts melden
        }
        $majority = $counts['vorne'] > $counts['hinten'] ? 'vorne' : 'hinten';

        $findings = [];
        foreach ($withPos as $e) {
            if ($e['position'] === $majority) {
                continue;
            }
            $findings[] = [
                'categoryID' => $e['categoryID'],
                'label'      => $e['label'],
                'suggestion' => $this->reformatNumberPosition($e['label'], $e['number'], $e['position'], $majority),
                'reason'     => $majority === 'vorne'
                    ? $this->t('Number position differs from the majority (most have the number at the front).')
                    : $this->t('Number position differs from the majority (most have the number at the end).'),
            ];
        }
        return $findings;
    }

    // Liefert 'vorne'/'hinten', wenn das Label eine Zahl am Anfang/Ende trägt,
    // sonst null (auch bei rein numerischen Labels — da ist "Position" nicht
    // sinnvoll definierbar, es gibt keinen Textrest).
    private function numberPosition(string $label): ?string
    {
        $label = trim($label);
        if ($label === '' || preg_match('/^\d+$/', $label) || preg_match('/^\d+\.\d+$/', $label)) {
            return null;
        }
        if (preg_match('/\d+$/', $label)) {
            return 'hinten';
        }
        if (preg_match('/^\d+/', $label)) {
            return 'vorne';
        }
        return null;
    }

    private function reformatNumberPosition(string $label, ?string $number, string $currentPosition, string $targetPosition): ?string
    {
        if ($number === null || $currentPosition === $targetPosition) {
            return null;
        }
        $rest = $currentPosition === 'vorne'
            ? preg_replace('/^' . preg_quote($number, '/') . '/', '', $label, 1)
            : preg_replace('/' . preg_quote($number, '/') . '$/', '', $label, 1);
        $rest = trim($rest, " .-_");
        if ($rest === '') {
            return null;
        }
        return $targetPosition === 'vorne' ? "$number $rest" : "$rest $number";
    }

    private function checkCapitalizationConsistency(array $entries): array
    {
        $withStyle = [];
        foreach ($entries as $e) {
            $style = $this->capitalizationStyle($e['label']);
            if ($style !== null) {
                $withStyle[] = $e + ['style' => $style];
            }
        }
        if (count($withStyle) < 2) {
            return [];
        }

        $counts = ['gross' => 0, 'klein' => 0];
        foreach ($withStyle as $e) {
            $counts[$e['style']]++;
        }
        if ($counts['gross'] === $counts['klein']) {
            return [];
        }
        $majority = $counts['gross'] > $counts['klein'] ? 'gross' : 'klein';

        $findings = [];
        foreach ($withStyle as $e) {
            if ($e['style'] === $majority) {
                continue;
            }
            $firstChar  = mb_substr($e['label'], 0, 1);
            $rest       = mb_substr($e['label'], 1);
            $suggestion = ($majority === 'gross' ? mb_strtoupper($firstChar) : mb_strtolower($firstChar)) . $rest;
            $findings[] = [
                'categoryID' => $e['categoryID'],
                'label'      => $e['label'],
                'suggestion' => $suggestion,
                'reason'     => $majority === 'gross'
                    ? $this->t('Capitalization differs from the majority (most start with an uppercase letter).')
                    : $this->t('Capitalization differs from the majority (most start with a lowercase letter).'),
            ];
        }
        return $findings;
    }

    // 'gross'/'klein' je nach erstem Buchstaben, null wenn das Label gar
    // nicht mit einem Buchstaben beginnt (Ziffer/Sonderzeichen) — dort ist
    // keine Aussage über Groß-/Kleinschreibung möglich.
    private function capitalizationStyle(string $label): ?string
    {
        $first = mb_substr(trim($label), 0, 1);
        if ($first === '' || mb_strtoupper($first) === mb_strtolower($first)) {
            return null;
        }
        return $first === mb_strtoupper($first) ? 'gross' : 'klein';
    }

    private function checkDuplicateLabels(array $entries): array
    {
        $byLabel = [];
        foreach ($entries as $e) {
            $byLabel[$e['label']][] = $e;
        }

        $findings = [];
        foreach ($byLabel as $group) {
            if (count($group) < 2) {
                continue;
            }
            foreach ($group as $e) {
                $findings[] = [
                    'categoryID' => $e['categoryID'],
                    'label'      => $e['label'],
                    'suggestion' => null,
                    'reason'     => $this->t('Name occurs several times (%dx) — please check manually which one should be renamed.', count($group)),
                ];
            }
        }
        return $findings;
    }

    private function checkCrypticLabels(array $entries): array
    {
        $findings = [];
        foreach ($entries as $e) {
            $label     = trim($e['label']);
            $isShort   = mb_strlen($label) <= 2;
            $isCryptic = (bool) preg_match('/^[A-Za-z]?\d+$/', $label);
            if (!$isShort && !$isCryptic) {
                continue;
            }
            $findings[] = [
                'categoryID' => $e['categoryID'],
                'label'      => $label,
                'suggestion' => null,
                'reason'     => $this->t('Very short/cryptic name — may be hard to recognize, no automatic suggestion possible.'),
            ];
        }
        return $findings;
    }

    private function namingFindingRows(array $findings): array
    {
        $rows = [];
        foreach ($findings as $f) {
            $rows[] = [
                'Anwenden'  => false,
                'ObjectID'  => $f['categoryID'],
                'Objekt'    => IPS_ObjectExists($f['categoryID']) ? IPS_GetName($f['categoryID']) : $f['label'],
                'Aktuell'   => $f['label'],
                'Vorschlag' => $f['suggestion'] ?? '',
                'Grund'     => $f['reason'],
            ];
        }
        return $rows;
    }

    private function namenspruefungStatusText(array $findings): string
    {
        if (empty($findings)) {
            return $this->t('✅ No findings.');
        }
        $n       = count($findings);
        $fixable = count(array_filter($findings, fn($f) => $f['suggestion'] !== null));
        return $n === 1
            ? $this->t('ℹ️ %d finding, %d with a suggested correction.', $n, $fixable)
            : $this->t('ℹ️ %d findings, %d with a suggested correction.', $n, $fixable);
    }

    // Sammelt die Geräte-Instanzen eines Raums: direkte Instanz-Kinder, Links
    // auf Instanzen, sowie Variablen (direkt oder per Link) — dort wird die
    // ELTERNINSTANZ der Variable aufgenommen (MeterHub-Fund 28.08.2026: ein
    // "Licht"-Link zeigt bei Dietmar direkt auf eine Schalter-Variable eines
    // Aktors, nicht auf dessen Instanz; ohne Auflösung ginge der Messpunkt
    // still verloren). Dedupliziert (doppelte Links auf dieselbe Instanz,
    // live an Dietmars Anlage beobachtet: Geschirrspüler 2x in der Küche
    // verlinkt) und filtert tote/namenlose Links (Ziel existiert nicht mehr
    // — IPS zeigt die dann als "Unnamed Object") sowie Variablen ohne
    // Instanz-Elternteil (kein sinnvolles Ziel, wird ignoriert).
    private function resolveRoomDevices(int $categoryID): array
    {
        $ids    = [];
        $groups = $this->ownGroupCategories();
        foreach (IPS_GetChildrenIDs($categoryID) as $cid) {
            $obj = IPS_GetObject($cid);
            switch ($obj['ObjectType']) {
                case OBJECTTYPE_CATEGORY:
                    // eigene Sammelkategorie (mehrere Zugänge eines Geräts) zählt zum Raum
                    if (isset($groups[$cid])) {
                        $ids = array_merge($ids, $this->resolveRoomDevices($cid));
                    }
                    break;
                case OBJECTTYPE_INSTANCE:
                    $ids[] = $cid;
                    break;
                case OBJECTTYPE_VARIABLE:
                    $this->addInstanceOfVariable($cid, $ids);
                    break;
                case OBJECTTYPE_LINK:
                    $target = IPS_GetLink($cid)['TargetID'];
                    if ($target <= 0 || !IPS_ObjectExists($target)) {
                        break; // toter/namenloser Link, bewusst übersprungen.
                    }
                    $targetObj = IPS_GetObject($target);
                    if ($targetObj['ObjectType'] === OBJECTTYPE_INSTANCE) {
                        $ids[] = $target;
                    } elseif ($targetObj['ObjectType'] === OBJECTTYPE_VARIABLE) {
                        $this->addInstanceOfVariable($target, $ids);
                    }
                    break;
            }
        }
        return array_values(array_unique($ids));
    }

    private function addInstanceOfVariable(int $variableID, array &$ids): void
    {
        $parent = IPS_GetParent($variableID);
        if ($parent > 0 && IPS_ObjectExists($parent) && IPS_GetObject($parent)['ObjectType'] === OBJECTTYPE_INSTANCE) {
            $ids[] = $parent;
        }
    }

    private function isCategory(int $id): bool
    {
        return IPS_ObjectExists($id) && IPS_GetObject($id)['ObjectType'] === OBJECTTYPE_CATEGORY;
    }

    // Liest die zuletzt gespeicherte Levels-Property als [CategoryID => IsLevel]-Map.
    private function levelFlags(): array
    {
        $rows = json_decode($this->ReadPropertyString('Levels'), true);
        if (!is_array($rows)) {
            return [];
        }
        $map = [];
        foreach ($rows as $row) {
            if (isset($row['CategoryID'])) {
                $map[(int) $row['CategoryID']] = !empty($row['IsLevel']);
            }
        }
        return $map;
    }

    // Deutscher Slug aus einem Kategorienamen (Umlaute umschreiben, Rest auf
    // [a-z0-9] reduzieren), innerhalb von $used eindeutig gemacht.
    private function uniqueKey(string $label, array &$used): string
    {
        $slug = $this->slugify($label, 'raum');

        $key = $slug;
        $n   = 2;
        while (in_array($key, $used, true)) {
            $key = $slug . '_' . $n;
            $n++;
        }
        $used[] = $key;

        return $key;
    }

    // Deutscher Slug (Umlaute umschreiben, Rest auf [a-z0-9] reduzieren) —
    // genutzt für den v0.1-Lesevertrag-Key (uniqueKey()) UND für die v0.2-
    // Strukturanlage-Idents (planSkeleton()).
    private function slugify(string $label, string $fallback): string
    {
        $slug = strtr(mb_strtolower($label), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $slug = preg_replace('/[^a-z0-9]+/', '_', $slug);
        $slug = trim($slug, '_');
        return $slug === '' ? $fallback : $slug;
    }
}
