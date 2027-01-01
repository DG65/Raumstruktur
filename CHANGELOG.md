# Changelog

Alle nennenswerten Änderungen an diesem Modul werden hier dokumentiert.
Format angelehnt an [Keep a Changelog](https://keepachangelog.com/de/1.0.0/).

## [0.18.0] - 2027-01-01

### Added
- **Untergewerke** für Heizung (Wärmeerzeuger, Raumregelung), Energie (Netz und Tarif, Erzeugung,
  Speicher, Zähler und Messung) und Sicherheit (Alarm und Rauchmelder, Kameras, Zutritt), freiwillig,
  mit Vorschlag aus Gerätename und -typ. Batteriespeicher, Wechselrichter und Stromzähler werden auch am
  Gerätenamen als Energie erkannt. Kachel: Überschrift je Gewerk mit den Feldern „allgemein“ und den
  Untergewerken. Gewerkeansicht: Gewerk › Untergewerk › Raum. Bereits Bestätigtes bleibt.
- **Vertrag 1.9:** `trades[].subTrades` und `subTrade` in `tradeDevices`/`centralDevices`; `trade` bleibt
  das Hauptgewerk.

## [0.17.0] - 2027-01-01

### Added
- **Gewerk „System und Verwaltung“** (`system`) für Werkzeuge, die das System selbst betreffen, darunter
  dieses Modul, ArchivDoktor, Zeitmaschine und AnlagenDoku (bisher Vorschlag „nicht anzeigen“). Sie
  stehen auch ohne Variablen in der Liste und werden ohne Raum vorgeschlagen. Bereits Bestätigtes
  bleibt.
- **Vertrag 1.8:** neues mitgeliefertes Gewerk `system`.

## [0.16.1] - 2027-01-01

### Changed
- Beim Einsortieren der Originale wird die eigene Instanz wie jedes andere Modul behandelt (Ziel
  „Module und Dienste“); bisher blieb sie ausdrücklich liegen.

## [0.16.0] - 2027-01-01

### Added
- **Ganzes Geschoss als Ziel.** Geräte lassen sich statt einem Raum der Etage zuordnen (Kachel: Feld
  „ganzes Geschoss“, Liste: „… (ganzes Geschoss)“), mit Vorschlag aus „EG“, „OG“, dem Etagennamen oder
  der Ablage direkt in der Etage. Ansichten legen die Verknüpfung direkt in die Etage.
- **Vertrag 1.7:** jede Etage in `levels` hat `tradeDevices`. `rooms` und `centralDevices` sind
  unverändert.

## [0.15.2] - 2027-01-01

### Added
- **Gleichnamige Geräte in der Kachel unterscheiden.** Karten mit demselben Namen zeigen jetzt ihren
  Ordner („📁 …“); gemeinsame Oberordner werden weggelassen, liegen beide im selben Ordner, steht die
  Objekt-ID dabei. Der Vertrag ist unverändert.

## [0.15.1] - 2027-01-01

### Fixed
- **Bestätigen ohne Raum ging ins Leere.** Ein Gerät, das ohne Raum oder ohne Gewerk bestätigt wurde,
  sah erledigt aus, stand aber nicht in `RAUM_GetStructure`. „Alle Vorschläge bestätigen“ und das „✓“
  am Feld der Kachel lassen solche Vorschläge jetzt stehen und sagen, wie viele es sind. Bereits so
  gespeicherte Geräte sind in Kachel und Formular mit ⚠️ markiert; beim Ziehen oder Ändern kommt ein
  Hinweis. „Nicht anzeigen“ braucht weiterhin keinen Raum. Der Vertrag ist unverändert.

## [0.15.0] - 2026-12-31

### Added
- **Originale einsortieren** (Abschnitt „🗄️ Originale einsortieren“): Geräte, Module, Skripte,
  Diagramme und IPSView-Ansichten in eine feste Ordnung verschieben. Immer erst als Ergebnisbaum
  simuliert, je Zeile abwählbar, der letzte Lauf lässt sich zurücknehmen. Auf Wunsch (ab Werk aus)
  werden neu hinzugekommene Objekte selbstständig einsortiert. Neue Funktionen `RAUM_SortSuggest`,
  `RAUM_SortSimulate`, `RAUM_SortExecute`, `RAUM_SortUndo`, `RAUM_AutoSort`.
- **Gewerke im Vertrag** (`RAUM_GetStructure`, `contractVersion` 1.6, nur ergänzt): `trades`, je
  Raum `tradeDevices` und `centralDevices` – ausschließlich bestätigte Zuordnungen.
- **Eigenes Logo in der Zuordnungs-Kachel:** im Abschnitt „🖼️ Logo in der Kachel“ ein Bild wählen
  (PNG, JPEG, GIF oder SVG, bis 300 KB), wahlweise mit hellem Hintergrund für dunkle Logos.

## [0.14.1] - 2026-12-30

### Changed
- **Einrichtungsassistent: ankreuzen statt schreiben.** Eine Seite für die Etagen (vorhandene und
  gängige zum Ankreuzen), eine Tabelle für die Räume: je Raum die Etage ankreuzen. Eigenes kommt mit
  „+“ dazu. Vorhandene Räume sind schon angekreuzt, auch mit Raumnummer („101 Küche“).

## [0.14.0] - 2026-12-30

### Added
- **Einrichtungsassistent** (ab Symcon 9.1): drei Seiten für Haus-Kategorie, Etagen und Räume, mit
  Zusammenfassung vor dem Anlegen. Öffnet sich bei einer frischen Instanz selbst, sonst über den
  Knopf oben im Formular. Er legt nur fehlende Kategorien an und füllt das Formular; gespeichert wird
  mit „Änderungen übernehmen“.
- **Kachel im Vollbild** (ab Symcon 9.1).

### Fixed
- „Struktur anlegen“ benennt vorhandene Kategorien nicht mehr zurück, wenn du sie inzwischen
  umbenannt hast.

## [0.13.0] - 2026-12-28

### Added
- **Eigene Räume und Gewerke:** In der Zuordnungs-Kachel legen „+ Raum“ (unter der gewählten Etage)
  und „+ Gewerk“ Fehlendes an. Eigene Gewerke gibt es auch im Formular; sie gelten in Liste, Kachel,
  Vorschlägen und Ansichten und lassen sich wieder entfernen.
- Neue Funktionen `RAUM_AddRoom`, `RAUM_AddTrade`, `RAUM_RemoveTrade`.

## [0.12.0] - 2026-12-28

### Added
- **Zuordnungs-Kachel** in der Kachel-Visualisierung: Geräte mit der Maus auf Räume oder Gewerke
  ziehen, oder (Tablet, Handy) antippen und dann das Zielfeld. Vorschläge lassen sich je Feld
  bestätigen, die letzte Änderung lässt sich zurücknehmen. Die Kachel ändert nur die Zuordnungen der
  Instanz, keine Objekte. Zum Arbeiten unter „Layout bearbeiten“ groß ziehen.

## [0.11.0] - 2026-12-27

### Added
- Panel **„🧭 Ansichten: Räume und Gewerke“**: aus den bestätigten Zuordnungen entstehen
  Verknüpfungen. Die Raumansicht ergänzt nur fehlende in den vorhandenen Raum-Kategorien, die
  Gewerkeansicht ist ein eigener Baum (Gewerk › Raum). Vorschau vor dem Anlegen; „Ansichten
  entfernen“ nimmt alles zurück, was das Modul angelegt hat. Originale bleiben unberührt, selbst
  verschobene Verknüpfungen bleiben stehen.
- Mehrere Zugänge eines Geräts (gleicher Name) stehen in einer gemeinsamen Kategorie, wenn dort noch
  keiner davon vorhanden ist; `RAUM_GetStructure` zählt diese zum Raum.
- Neue Funktionen `RAUM_PreviewViews`, `RAUM_BuildViews`, `RAUM_RemoveViews`.

## [0.10.2] - 2026-12-27

### Fixed
- Umbenannte MQTT-Einzelwerte (etwa einer Wallbox oder Wärmepumpe) standen als eigene Geräte in der
  Liste. Entscheidend ist jetzt das Topic: Liegen weitere Instanzen im selben Zweig, ist es ein
  Einzelwert; allein in seinem Zweig ist es ein eigenes Gerät.

## [0.10.1] - 2026-12-26

### Changed
- Der Bereich heißt jetzt **„🗂️ Geräte zuordnen: Raum und Gewerk“** (vorher „Inventur“).
- Was an einer Steckdose hängt, zählt mehr als die Steckdose (Waschmaschine → Haushaltsgeräte,
  Fernseher → Multimedia, Stehlampe → Licht).
- Regeln für andere Anlagen verbreitert: englische Namen und Kategorien, einzelne MQTT-Geräte.

### Added
- Spalte **„Letzter Wert“**, um alte Anbindungen zu erkennen.
- Gleiche Namen werden genannt, etwa ein Gerät über Steckdose und Cloud-Konto.
- „Hauswirtschaft“ wird als Raum HWR erkannt.

### Fixed
- Teilfunktionen einer Kamera (ONVIF Ereignisse, Standbild, Digitaleingang) stehen nicht mehr einzeln
  in der Liste.

## [0.10.0] - 2026-12-26

### Added
- Panel **„🗂️ Inventur: Raum und Gewerk je Gerät“**: listet jedes Gerät mit vorgeschlagenem Raum und
  Gewerk, mit Grund des Vorschlags und bisherigem Ort. Du bestätigst einzeln oder alle Vorschläge auf
  einmal; Änderungen werden sofort gespeichert. Datenpunkte (MQTT, Modbus-Adressen), Kacheln und
  Hilfsinstanzen stehen nicht in der Liste, werden aber gezählt. Funktioniert auch auf einem System
  ohne angelegte Räume. Im Objektbaum wird nichts geändert.
- Neue Funktionen `RAUM_SetInventoryAssignment`, `RAUM_ConfirmInventorySuggestions`,
  `RAUM_ResetInventoryAssignments`.

### Fixed
- Auch die Fenster „Listenelement bearbeiten“ der Namensprüfung und von „Formular: Aufbau“ nennen
  jetzt den Eintrag.

## [0.9.1] - 2026-12-26

### Fixed
- Das Fenster „Listenelement bearbeiten“ nennt jetzt den Eintrag: Raum und Etage (Raumangaben),
  Raum, Art, Gerät und Hinweis (gefundene Thermostate und Fühler), Name der Kategorie (Etagen).
  Vorher standen dort nur die Eingabefelder.

## [0.9.0] - 2026-12-05

### Added
- Panel **„🔥 Räume: Thermostate und weitere Fühler“**: gefundene Thermostate und zusätzliche
  Temperatur-/Feuchtefühler je Raum zum Ankreuzen, dazu eigene Zuordnungen für Geräte, die nicht
  im Raum verlinkt sind. Fehlende Geräte werden gemeldet. Anregung aus dem HeishaMon-Modul.
- Vertrag `RAUM_GetStructure` **`contractVersion` 1.5**, rein additiv je Raum:
  `thermostatInstanceIDs`, `temperatureIDs`, `humidityIDs`, `outdoorTemperatureIDs`,
  `outdoorHumidityIDs`. `temperatureID`/`humidityID` nennen weiter den führenden Fühler (ohne
  eigenen führenden Fühler den ersten weiteren).

### Changed
- Die Spalte „Ausrichtung“ heißt **„Fensterrichtung(en)“**, mit Erklärung zu mehreren Richtungen,
  Räumen ohne Fenster und Außenbereichen.

## [0.8.3] - 2026-12-05

### Added
- Spalte **„Bereich“** je Raum: keine Angabe, Innenraum, **Außenbereich** (Balkon, Terrasse,
  Carport, Garten …). Außenbereiche bleiben in der Raumliste; ihre Fühler gehen als Außenwerte
  weiter, Heizfläche und Höhe entfallen.
- „💡 Vorschläge eintragen“ erkennt Außenbereiche am Namen und schlägt dort Außenfühler vor.
- Vertrag `RAUM_GetStructure` **`contractVersion` 1.4**, rein additiv je Raum: `outdoor`,
  `outdoorTemperatureID`, `outdoorHumidityID`.

## [0.8.2] - 2026-12-05

### Changed
- Statt **„Beheizt ja/nein“** wählt man je Raum die **Heizfläche**: Fußbodenheizung, Heizkörper,
  beides, andere/Art offen, keine eigene (auch: nur über Nachbarräume mitbeheizt). Ein früheres
  „ja“ erscheint als „andere / Art offen“, ein früheres „nein“ als „keine eigene“.
- Vertrag `RAUM_GetStructure` **`contractVersion` 1.3**, rein additiv: je Raum `heatingSurface`
  (`floor`, `radiator`, `floor_radiator`, `other`, `none`, `""`). `heated` bleibt und folgt daraus.

## [0.8.1] - 2026-12-05

### Fixed
- Die **Raumfläche** nimmt im Formular **zwei Nachkommastellen** an (vorher eine).

## [0.8.0] - 2026-12-04

### Added
- **Angaben je Raum** (Panel „🌡️ Räume: Fühler, Ausrichtung, Raumdaten“): Temperaturfühler,
  Feuchtefühler, Ausrichtung (auch mehrere), Fläche, Raumhöhe, beheizt ja/nein. Gespeichert in der
  neuen Eigenschaft `RoomData`.
- **„💡 Vorschläge eintragen“** (`RAUM_SuggestRoomData`): füllt nur leere Felder im offenen
  Formular. Fühlerregeln nach HeishaMon, Ausrichtung nach Verschattung (`RAUMErkennung.php`).
- Vertrag `RAUM_GetStructure` **`contractVersion` 1.2**, rein additiv je Raum: `temperatureID`,
  `humidityID`, `orientationDeg`, `areaM2`, `heightM`, `heated`. Nur Gespeichertes.
- Prüfstand `php .tools/pruefstand-raumdaten.php`.

### Changed
- Die Statuszeile nennt den **Stand ihrer Zahlen** (jetzt) statt des letzten Klicks auf
  „Struktur jetzt einlesen“.

## [0.7.1] - 2026-12-04

### Added
- Panel **„🧡 Über dieses Modul“** ganz unten im Formular (SUITE.md Formular-Optik Punkt 5): Lizenz,
  Lizenztext, Kontakt, Spendenmöglichkeit; zweisprachig, nicht ausblendbar.
- **Spalte „Typ“** im Objektbaum zeigt in der deutschen Konsole „DG65-Toolkit Raumstruktur“ (Eintrag
  in `locale.json`; `module.json` unverändert).

### Changed
- Die Statuszeile nennt **Datum und Uhrzeit** des letzten Einlesens (deutsch TT.MM.JJJJ und HH:MM)
  statt nur der Uhrzeit mit Sekunden.
- `LICENSE`: Kopf nennt das DG65-Toolkit statt des NRG-Stack; Lizenzbedingungen unverändert.

### Removed
- Forum-Hinweis im Formular: Es gibt noch keinen Forum-Thread, und er verwies nur auf GitHub (SUITE.md
  Formular-Optik Punkt 4). Er kommt mit dem Thread zurück. `RAUM_DismissForumHint` bleibt bestehen.

## [0.7.0] - 2026-11-05

### Added
- **Zweisprachig (Deutsch/Englisch)** nach SUITE.md Punkt 9 (Dietmar 05.11.2026): Alle sichtbaren Texte
  (Formular, Meldungen, Listenwerte, Befund-Gründe, Statuszeilen) folgen der in Symcon eingestellten
  Sprache. Quelltexte im Code und in `form.json` sind Englisch, die deutsche Fassung steht unverändert
  in `locale.json` (129 Einträge; Deutsch bleibt die Referenz). Das Formular übersetzt die Konsole selbst
  (Store-Checkliste 25); das Modul übersetzt nur Meldungen, Listenwerte und zusammengesetzte Statuszeilen
  (11 Übersetzungsaufrufe je Formular). Neu: `README.en.md`.
  **Kennungen bleiben unverändert**: Eigenschaften (`RootCategoryID`, `Levels`, `GenLevels`, `GenRooms`,
  `FormLayout`), Attribute, Funktionen (`RAUM_*`), Listenfeldnamen, Element-Namen und alle Schlüssel
  des Vertrags `RAUM_GetStructure()`; bestehende Instanzen verlieren nichts. Der Vertrag selbst
  übersetzt nichts.
- Raumtyp-Erkennung (`roomType`) kennt zusätzlich **englische Raumnamen** (kitchen, bathroom, bedroom,
  office, basement, …); die Werte von `roomType` bleiben dieselben Kennungen (`kueche`, `bad`, …).
  Rein additiv: bisher als `null` gelieferte englische Namen bekommen jetzt einen Typ.
- Prüfstand `php .tools/pruefstand-zweisprachig.php` (83 Prüfungen: jeder Text in `locale.json`, kein
  Deutsch im Code, Platzhalter gleich, beide Sprachen rendern ohne Mischtext, alle Meldungen je Sprache
  gegen einen simulierten Objektbaum, Sprache ändert nie die Logik, Laufzeit); gemeinsamer Baustein
  `.tools/ips-stub.php`. Beide Prüfstände per Mutation gegengeprüft.

### Changed
- Die Anzeige des Status in „Struktur anlegen“ („neu“/„vorhanden“) hängt nicht mehr am angezeigten Text;
  intern gilt `new`/`existing`, übersetzt wird nur die Anzeige. Das Doku-Panel wird über seinen Namen
  (`DocPanel`) gefunden statt über das Wort „Dokumentation“ in der Überschrift.
- Texte der Namensprüfung sprachlich geglättet: „die meisten beginnen mit einem Großbuchstaben/
  Kleinbuchstaben“ statt „beginnen gross/klein geschrieben“; Einzahl „1 Auffälligkeit“.
- README: „IP-Symcon“ durch „Symcon“ ersetzt, Geschwistermodule und Funktionsübersicht aktualisiert.

## [0.6.0] - 2026-10-29

### Added
- **„🪟 Formular: Aufbau“** (Verbund-Konvention SUITE.md 3a): Je einklappbarem Fachpanel
  („Eingelesene Struktur“, „Struktur anlegen“, „Namensprüfung“) wählt der Nutzer, ob es beim Öffnen
  aufgeklappt, zugeklappt oder ausgeblendet ist, und an welcher Position (1–99) es steht. Kein
  Haken = Standard (zugeklappt); bei Widerspruch gilt ausgeblendet vor zugeklappt vor aufgeklappt.
  „Ausgeblendet“ heißt `visible:false` — Felder und gespeicherte Werte bleiben erhalten. Neue
  Property `FormLayout`, Knopf „↩️ Auf Standard zurücksetzen“ ruft `RAUM_ResetFormLayout()`
  (speichert nichts selbst, Klartext-Rückmeldung). Das Panel steht eingeklappt nach den
  Fachpanels und vor dem Forum-Hinweis; Neu, Dokumentation, die Felder Wurzelkategorie/Etagen/
  Einlesen und der Forum-Hinweis bleiben fest. `GetConfigurationForm()` setzt dafür die drei
  Fachpanels (jetzt mit Namen `PanelEingelesen`/`PanelAnlegen`/`PanelNamenspruefung` in
  `form.json`) nach dem gespeicherten Aufbau zusammen. Prüfstand:
  `php .tools/pruefstand-formular-aufbau.php` (49 Prüfungen, per Mutation gegengeprüft).
- Keine Änderung am Vertrag `RAUM_GetStructure()`.

## [0.5.0] - 2026-10-13

### Changed
- **Vollständige Umbenennung auf den Funktionsnamen „Raumstruktur"** (TOOLKIT.md, Abschnitt
  „Umbenennung auf Funktionsnamen", Dietmar 13.10.2026): PHP-Klasse und Modulordner
  `Raumstruktur` (vormals `Katasteramt`), Funktions-Präfix **`RAUM_`** (vormals `STRUKT_`),
  Repo `DG65/Raumstruktur` (vormals `DG65/Toolkit-Katasteramt`), Anzeigename „DG65-Toolkit
  Raumstruktur". **Die GUIDs von Bibliothek und Modul bleiben**, bestehende Instanzen hängen sich
  beim Neuregistrieren wieder an. Genau ein Alias.
- **Vertrag:** `RAUM_GetStructure()` (und alle weiteren Funktionen) mit unverändertem
  Rückgabeformat, `contractVersion` bleibt 1.1 — nur der Präfix wandert. Aufrufer: neuen Präfix
  zuerst prüfen (`function_exists('RAUM_GetStructure')`), `STRUKT_` nur als Rückfall.
- Bereiche im Formular umbenannt: „Baumeister" → „Struktur anlegen", „Standesamt" →
  „Namensprüfung" (Behörden-/Personenbilder entfallen). Interne Element-Name
  `StandesamtStatus` → `NamenspruefungStatus`.
- Hinweis zum Umstieg: Beim Neuregistrieren (Modul entfernen, neue Repo-URL hinzufügen) gehen
  **Attribute** verloren — hier betrifft das die ausgeblendeten Hinweise (News/Forum), den
  Zeitstempel/Hash der Änderungserkennung (`structureChangedAt` beginnt neu) und die
  Key-Zuordnung je Kategorie (`key` wird beim nächsten Einlesen aus den dann aktuellen Namen
  neu vergeben — bei seit dem ersten Erfassen umbenannten Kategorien kann sich ein `key`
  ändern). Eigenschaften (Wurzelkategorie, Etagen-Häkchen) bleiben erhalten.

## [0.4.2] - 2026-09-09

### Added
- Baumeister-Massen-Hilfe für Räume: vierte Nummer-Option **„Geschoss.Raum"** — erzeugt
  zusammengesetzte Nummern automatisch aus der zugeordneten Etage (z. B. Etage „Etage 1" +
  Raumbereich 1–20 → „1.01" bis „1.20"). Die Etagen-Nummer wird per `extractNumber()` aus dem
  Etagen-Label abgeleitet (funktioniert mit "Etage 1", "1. Obergeschoss" usw.), die
  Raumnummer automatisch auf die Ziffernbreite von „bis" gepolstert (bei 1–150 also 3-stellig:
  „2.007"…„2.150", nicht fest auf 2 Stellen verdrahtet). Präfix ist bei diesem Modus bewusst
  optional — die Nummer allein ("1.01") ist bei dieser Konvention oft schon die vollständige
  Raumbezeichnung. Ergänzt die im selben Release neu hinzugekommene Erkennung
  zusammengesetzter Nummern (siehe unten) um die passende Erzeugungs-Seite.
- `extractNumber()`/`numberPosition()` erkennen jetzt **zusammengesetzte
  Geschoss.Raum-Nummern** ("1.11 Büro" = Geschoss 1, Raum 11) als EINE Einheit statt nur die
  Ziffern vor dem Punkt zu erfassen — verbreitete Raumnummerierungs-Konvention bei
  öffentlichen Gebäuden/Institutionen (Hochschulen, Verwaltungsgebäude), von Dietmar
  eingebracht, per Internetrecherche bestätigt (u. a. PH Ludwigsburg: Raumnummer "1.016" =
  Gebäude 1, Stockwerk 0, Raum 16). Bisher hätte `extractNumber("1.11 Büro")` fälschlich nur
  `"1"` geliefert (die "11" ging verloren), `numberPosition()` behandelte ein reines "1.11"
  ohne Namenszusatz zusätzlich fälschlich als "hinten" statt als reinen Nummern-Fall ohne
  Position (analog zu "101" pur). Wirkt sich auf den `number`-Wert im
  `STRUKT_GetStructure()`-Vertrag UND auf die Standesamt-Zahlenposition-Konsistenzprüfung aus.
  Die passende Erzeugungs-Seite (Baumeister-Option „Geschoss.Raum") liefert dieses Release
  gleich mit, siehe oben.
- Baumeister-Massen-Hilfe: dritte Option bei „Nummer" — **„vorne mit Punkt"** (z. B. "1.
  Obergeschoss", "100. Obergeschoss") zusätzlich zu den bisherigen "hinten"/"vorne"
  (Live-Rückmeldung Dietmar: die bisherigen zwei Optionen deckten die übliche deutsche
  Ordinalschreibweise bei vorangestellten Etagen-Nummern nicht ab, "1 Etage" statt "1. Etage").
  Bewusst als dritte, eigene Auswahl statt fest an "vorne" gekoppelt — Raumnummern ("101 Büro")
  und Etagen-Ordinalzahlen ("1. Etage") folgen in der Praxis unterschiedlichen Konventionen,
  keine davon wird vorausgesetzt. Gilt identisch für Etagen UND Räume (dieselbe interne
  Formatierungsfunktion).

### Fixed
- **Fatal Error beim Baumeister-Button „➕ Einfügen" und beim Standesamt-Button „✅ Ausgewählte
  übernehmen"** (Live-Fund von Dietmar über die echte Konsole, nicht durch `php_eval`-Tests
  reproduzierbar): `Uncaught TypeError: Katasteramt::AddLevelRows(): Argument #1 ($rows) must
  be of type string, IPSList given`. Ursache: Wird ein List-Formularfeld im `onClick` direkt
  per Feldname referenziert (z. B. `$GenLevels` in
  `STRUKT_AddLevelRows($id, $GenLevels, ...)`), übergibt der IPS-Kernel zur Laufzeit ein
  `IPSList`-Objekt, keinen JSON-String — die bisherige `string`-Typisierung (Fix vom
  28.08.2026 gegen "hat keinen Datentyp"-Warnungen) war dafür zu eng. Betroffene Parameter
  (`AddLevelRows`/`AddRoomRows`/`PreviewSkeleton`/`BuildSkeleton`/`ApplyNamingFixes`) jetzt als
  `mixed` typisiert — analog zu Symcons eigenem EnergyManager-Modul
  (`UIUpdateNameAndStatus(mixed $Values, ...)`, dort mit demselben Grund kommentiert).
  `normalizeFormList()` verarbeitet jetzt JSON-String, PHP-Array UND `IPSList`/`Traversable`
  gleichermaßen. Betraf nur den Formular-Button-Aufruf — `STRUKT_GetStructure()` und alle
  bisherigen `php_eval`-Live-Tests (die immer einen fertigen JSON-String übergaben) waren nie
  betroffen, weshalb der Fehler bei der Verifikation nach der Symcon-Neuinstallation zunächst
  unentdeckt blieb.

## [0.4.1] - 2026-09-09

### Changed
- PHP-Klasse von `StrukturHub` auf `Katasteramt` umbenannt (`module.json→name` entsprechend
  angepasst) — Modulverwaltung zeigte nach der reinen Anzeigenamen-Umstellung (0.4.0) noch
  den technischen Namen `StrukturHub` in der Instanzzeile an. Sicher, weil Dietmars komplette
  Symcon-Neuinstallation keine laufende Instanz mehr übrig ließ, die dadurch hätte brechen
  können (siehe TOOLKIT.md-Faustregel). **Der Funktions-Präfix `STRUKT_` bleibt unverändert**
  (eigenständiges `module.json`-Feld) — `STRUKT_GetStructure()` funktioniert für
  MeterHub/Dashboard/EMS ohne jede Codeänderung weiter. `module.json→aliases` enthält
  `StrukturHub` als Legacy-Alias.

## [0.4.0] - 2026-09-09

### Added
- Standesamt (Panel „🏛️ Standesamt"): Namenskonventions-Berater. Prüft Etagen-/Raumnamen auf
  vier Arten von Auffälligkeiten (Zahlenposition-Konsistenz, Groß-/Kleinschreibung-Konsistenz,
  doppelte Labels, sehr kurze/kryptische Labels) — rein deskriptiv, die Mehrheit der eigenen
  Namen bestimmt die Konvention, nichts wird hartkodiert vorgegeben. Neue Methoden
  `STRUKT_RunNamingCheck`/`STRUKT_ApplyNamingFixes`. Umbenennen (`IPS_SetName()`) nur für vom
  Nutzer angehakte Zeilen mit Korrekturvorschlag, nie automatisch.
- Aus der DG65-Toolkit-Ideenrecherche als Kandidat "Namenskonventions-/Struktur-Berater"
  identifiziert, von Dietmar als Katasteramt-Feature (nicht eigenes Modul) entschieden, da es
  auf demselben Baum arbeitet, den `buildStructure()` bereits vollständig kennt.

### Fixed
- `injectPreview()` durchsuchte das Formular nur auf oberster Ebene — `StructurePreview` liegt
  aber in einem `ExpansionPanel` verschachtelt und wurde deshalb beim ERSTEN Öffnen des
  Formulars nie live befüllt (nur nachträglich per `UpdateFormField()` nach einem Klick auf
  „Struktur jetzt einlesen"). Neue rekursive Hilfsfunktion `findFormElementByName()` behebt
  das und wird auch vom neuen Standesamt-Panel genutzt.

## [0.2.2] - 2026-08-30

### Removed
- **Formular-Tresor (kurzzeitig als 0.3.0 veröffentlicht) wieder entfernt.** Dietmars
  Entscheidung nach Rückfrage: StrukturHub soll sich auf Objektbaum-Struktur konzentrieren,
  Zugriffsschutz für Konfigurationsformulare bekommt ein eigenständiges, neues Modul statt hier
  mitzulaufen — sauberer Schnitt statt zweier fachfremder Aufgaben in einem Modul. Reiner
  Revert (Commit ae8b88f), keine Restspuren im Code. Der `STRUKT_GetStructure()`-Vertrag war
  ohnehin nie betroffen (bewusst getrennt gebaut) — für MeterHub/Dashboard/EMS ändert sich
  nichts.

## [0.2.1] - 2026-08-28

### Added
- `contractVersion` → **1.1**: neues additives Feld `number` (levels UND rooms) — heuristische
  Best-Effort-Ableitung einer Geschoss-/Raumnummer aus dem Namen (vor oder nach dem Namen,
  mit/ohne Trenner), String statt Zahl (führende Nullen bleiben erhalten). Funktioniert für
  jede Kategorie, nicht nur über den Generator erzeugte. Gedacht für Konsumenten, die
  Geräte-Idents aus der Raumnummer ableiten wollen (Dietmar-Anforderung 28.08.2026).
- Gerüst-Generator: Nummer-Position (vorne/hinten) bei der Massen-Erzeugung wählbar
  (`GenLevelNumberPos`/`GenRoomNumberPos`) — z. B. "101 Büro" statt "Büro 101".

### Fixed
- `buildStructure()`: Räume, die der v0.2-Generator bewusst OHNE Etagen-Zuordnung anlegt,
  während in derselben Struktur auch Etagen existieren (gemischte Struktur), wurden bisher
  komplett übersehen — der "Etagen existieren"-Zweig durchsuchte nur die Kinder je Etage,
  nicht die sonstigen Kinder der Wurzelkategorie. Jetzt werden generator-eigene Räume (erkennbar
  am Ident-Präfix) zusätzlich erfasst, ohne die Gewerke-Ausschluss-Logik für organisch
  gewachsene, nicht geflaggte Kategorien zu verändern.
- Generator-Methoden-Parameter (`rows`/`levelRows`/`roomRows`) explizit als `string` typisiert
  (IPS-Kernel unterstützt nur bool/int/float/string für PREFIX_-Funktionsparameter).
- `order` lieferte seit Einführung immer `0` (`IPS_GetObject()['Position']` statt
  `'ObjectPosition'` gelesen) — live beim v0.2-Testlauf gefunden.

## [0.2.0] - 2026-08-28

### Added
- Gerüst-Generator (Panel „🏗️ Struktur-Gerüst anlegen"): legt Etagen-/Raum-Kategorien nach
  der Verbund-Konvention an (`STRUKT_AddLevelRows`/`AddRoomRows`/`PreviewSkeleton`/
  `BuildSkeleton`). Alle Begriffe frei wählbar (Etage/Stockwerk/Geschoss, Raum/Büro/Zimmer),
  per Präfix+Nummernbereich auch in Masse — deckt sowohl privaten als auch gewerblichen
  Gebrauch ab (Dietmars ausdrückliche Anforderung vor Baubeginn, siehe `CLAUDE.md`).
- Vorschau vor jeder echten Anlage (kein Schreibzugriff), Bestätigungs-Checkbox + nativer
  Bestätigungsdialog vor „Jetzt anlegen“. Idempotent über einen stabilen Ident je Kategorie
  (`strukt_<slug>`) — mehrfaches Anlegen mit denselben Zeilen erzeugt keine Duplikate,
  Umbenennung im Formular relabelt statt neu anzulegen.
- Legt ausschließlich Kategorien an, keine Geräte-Instanzen/Links (bewusste Abgrenzung).
- Frisch angelegte Etagen-Kategorien werden im v0.1-Formular direkt vorgehäkelt (nur in der
  offenen Maske, keine Selbstpersistenz) — spart das manuelle Wiederfinden nach dem Anlegen.

## [0.1.0] - 2026-08-28

### Added
- Erste lauffähige Version: `STRUKT_GetStructure($id): string` liest die bestehende
  Objektbaum-Struktur (Wurzelkategorie → optionale Etagen-Ebene → Räume → Geräte-Instanzen)
  ein und liefert sie als JSON-String-Vertrag (`contractVersion` 1.0).
- Formular: Wurzelkategorie wählen, Etagen-Kategorien per Häkchen bestätigen (automatische
  Erkennung wäre Raterei, da Gewerke-Kategorien auf derselben Ebene liegen können),
  Button „Struktur jetzt einlesen“ mit sichtbarer Rückmeldung + Vorschau-Tabelle.
- `deviceInstanceIDs` je Raum bereits dedupliziert (doppelte Links auf dieselbe Instanz)
  und um tote/namenlose Links bereinigt (Ziel existiert nicht mehr).
- `order` (Objektbaum-Position) und optionales `roomType` (heuristische Best-Effort-Ableitung
  aus dem Raumnamen) je Level/Raum — auf Wunsch von Dashboard vor dem Einfrieren ergänzt.
- Auf Wunsch von MeterHub vor dem Einfrieren ergänzt: `key` wird jetzt persistent je
  `categoryID` vergeben (ein gemeinsamer Namensraum über levels+rooms) und bleibt bei
  Umbenennung stabil, statt bei jedem Aufruf neu aus dem Label berechnet zu werden; Links auf
  Variablen (statt Instanzen) werden auf ihre Elterninstanz aufgelöst statt verworfen; neue
  Top-Level-Felder `structureChangedAt` (Hash-basierte Änderungserkennung ohne JSON-Diff) und
  `instanceID`; Mehrinstanz-Semantik (kein Singleton) dokumentiert.
- Repo-Gerüst nach Verbund-Konvention: `library.json`, `LICENSE` (PolyForm Noncommercial
  1.0.0), README mit Vertrags-Dokumentation, `.github/workflows/check-style.yml`,
  `.tools/check-standalone.php`.
- Kein Gerüst-Generator (v0.2) enthalten — reines Auskunfts-Modul.
