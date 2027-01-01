# Hinweise für die Arbeit an diesem Repository

## Name: Raumstruktur (DG65-Toolkit) — seit 13.10.2026 vollständig umbenannt

Dietmar (13.10.2026, siehe TOOLKIT.md „Umbenennung auf Funktionsnamen"): Toolkit-Module sollen
sagen, was sie tun. Aus „Katasteramt" (davor „StrukturHub") wurde **„DG65-Toolkit Raumstruktur"**:
PHP-Klasse + Modulordner `Raumstruktur`, `module.json→name` = `Raumstruktur`, Präfix **`RAUM`**
(Funktionen `RAUM_GetStructure()` usw., vormals `STRUKT_`), Repo `DG65/Raumstruktur`
(GitHub-Umbenennung, alter Name `Toolkit-Katasteramt` wird NIE wiederverwendet). **GUIDs von
Bibliothek und Modul blieben**, damit Dietmars Instanz samt Eigenschaften erhalten bleibt; genau ein
Alias = „DG65-Toolkit Raumstruktur". Sub-Funktionen heißen jetzt „Struktur anlegen" (vormals
„Baumeister") und „Namensprüfung" (vormals „Standesamt"). Die Einfrier-Faustregel aus TOOLKIT.md
gilt für den Namen NACH dieser Umbenennung unverändert.

Vertrag: `RAUM_GetStructure()` mit identischem Rückgabeformat, contractVersion unverändert (nur der
Präfix wanderte). Konsumenten stellen auf „RAUM_ zuerst, STRUKT_ als Rückfall" um.

**Verbindliches Manifest für DG65 Toolkit:** `/Users/dietmar/Nextcloud/Claude/TOOLKIT.md`
(analog zu SUITE.md bei NRG-Stack) — Branding-Faustregel, Branch-Strategie, Cross-Modul-
Verträge, Koordinationsrolle, Ideenfindungs-Prozess. Für alles Symcon-Allgemeine verweist
TOOLKIT.md selbst weiter auf SUITE.md.

## Verwandte Repositories

Teil desselben Modul-Verbunds (NRG-Stack, DG65), an mehreren wird teils gleichzeitig in
getrennten Sitzungen gearbeitet:

- **Raumstruktur** (dieses Repo, vormals Katasteramt/StrukturHub): Objektbaum-Struktur maschinenlesbar machen —
  https://github.com/DG65/Toolkit-Raumstruktur
- **EMS**: koordinierende Instanz, Verbund-Manifest (lokale SUITE.md, siehe unten) — https://github.com/DG65/NRGEMS
- **MeterHub**: erster geplanter Konsument (Raumzähler-Assistent: kaskadierte virtuelle
  Raumzähler gegen `RAUM_GetStructure()`)
- **NRGDashboard**: geplanter Konsument (Gruppierung nach Räumen/Etagen)

## Rolle und Grundregeln

1. **Reine Auskunft, kein Regler.** Raumstruktur liest die bestehende Struktur und publiziert
   sie über `RAUM_GetStructure`. v0.1 legt nichts an, ändert nichts — v0.2 (die Strukturanlage)
   ist ein separater, späterer Schritt.
2. **Eigenständigkeit.** Raumstruktur setzt kein anderes Modul voraus und wird selbst von
   keinem vorausgesetzt — jeder Fremdaufruf (sollte in v0.2+ nötig werden) hinter
   `function_exists()`. Prüfwerkzeug: `.tools/check-standalone.php`.
3. **Vertrag ist öffentliche API.** Einmal veröffentlichte Feldnamen in
   `RAUM_GetStructure()` werden nie umbenannt, nur additiv erweitert (Minor hoch), Bruch
   nur mit Major + Ankündigung.
4. **Rückgabe ist ein JSON-STRING, kein Array** — genau an dieser Stelle sind Dashboard und
   ChargerHub beim MeterHub-Vertrag schon je einmal gestolpert (`is_array()` auf einem String
   schlägt still fehl). Bei jeder Erweiterung diesen Hinweis in Doku-Kommentar/README
   mitführen.
8. **`key` ist ein garantiert stabiler Ident-Bestandteil** (MeterHub-Anforderung 28.08.2026,
   siehe `resolveKey()`/`KeyRegistry`-Attribut in `module.php`) — NIEMALS zurückbauen auf
   "live aus dem aktuellen Label berechnen". Ein Konsument leitet daraus dauerhafte
   Variablen-Idents ab; ein sich änderender Key würde bei jeder Umbenennung im Objektbaum
   Archiv-Historie verwaisen lassen. Neue Kategorien bekommen ihren Key beim ersten Erfassen,
   danach ist er an der `categoryID` fixiert, bis die Kategorie in Symcon gelöscht wird.
5. **Keine automatische Etagen-Erkennung.** Auf derselben Objektbaum-Ebene wie Etagen können
   Gewerke-Kategorien liegen (Energie, Heizung, Test, …) — das ist bei Dietmars eigener Anlage
   live beobachtet. Der Nutzer bestätigt einmal im Formular, welche Kategorien Etagen sind;
   raten wäre hier Grundregel-Verstoß ("keine eigene Anlage als Norm", siehe SUITE.md).
6. **Sprachregel:** alles Nutzersichtbare auf Deutsch, keine vermeidbaren Anglizismen; Idents,
   Property-/Methodennamen und feststehende Fachbegriffe ausgenommen.
7. **Store-/Stable-Regeln von Anfang an**: Formular-Buttons nur per `UpdateFormField`/`echo`
   (nie `IPS_SetProperty`+`ApplyChanges` selbst), `vendor=""` (reines Software-Modul),
   `library.json` nur mit den erlaubten Schlüsseln, keine Emojis in `Translate()`-Strings,
   Klassenname = Modulname.

## Eigenständigkeit prüfen: `.tools/check-standalone.php`

```
php .tools/check-standalone.php    # 0 = sauber, 1 = ungesicherter Fremdaufruf
```

Herkunft und Funktionsweise wie in den übrigen Hub-Repos — Prüflogik gleich halten.

## Formular: Aufbau und Prüfstand

Seit 0.6.0 setzt `GetConfigurationForm()` die drei einklappbaren Fachpanels (`PanelEingelesen`,
`PanelAnlegen`, `PanelNamenspruefung`, Schlüssel `eingelesen`/`anlegen`/`namenspruefung`) nach der
Property `FormLayout` zusammen (SUITE.md 3a). Neue einklappbare Fachpanels: in `form.json` mit `name`
anlegen UND in `FACH_PANELS` (module.php) eintragen, sonst fehlen sie im Aufbau-Panel.
Prüfstand: `php .tools/pruefstand-formular-aufbau.php` (0 = alles bestanden; `RAUM_MODULE_DIR` für
Mutationstests).

Seit 0.7.1 steht ganz unten „🧡 Über dieses Modul“ (SUITE.md Formular-Optik Punkt 5, fest in
`form.json`). Der Forum-Hinweis fehlt, solange es keinen Forum-Thread gibt; sobald er existiert, als
`ForumHintPanel` im Wortlaut aus Punkt 4 davor wieder einbauen (`ForumHintDismissed` und
`RAUM_DismissForumHint` sind noch da).

## Angaben je Raum (seit 0.8.0, Vertrag 1.2; Heizfläche seit 0.8.2, Vertrag 1.3; Außenbereiche seit 0.8.3, Vertrag 1.4)

Eigenschaft `RoomData` (je Kategorie-ID), Liste im Panel `PanelRaeume`. Regeln: Im Vertrag steht
nur Gespeichertes (Listen ohne eigene Namensspalte im Bearbeiten-Fenster haben seit 0.9.1 ein `form`
mit nur lesbaren Feldern; jedes Spalten-`edit` muss dort gleich stehen, Prüfstand Block 7), Vorschläge gehen ausschließlich ins offene Formular, Zeilen zu Kategorien, die
gerade kein Raum sind, bleiben in der Liste (sonst Datenverlust beim „Übernehmen“). Erkennungsregeln
ohne IPS-Aufrufe in `Raumstruktur/RAUMErkennung.php`; Fühlerkandidaten sind ALLE Variablen der
Geräte eines Raums, auch wenn nur eine davon verlinkt ist. Prüfstand:
`php .tools/pruefstand-raumdaten.php`. `HeatingSurface` ersetzt seit 0.8.2 das frühere `Heated` (Umsetzung beim
Lesen in `heatingSurface()`, kein Schreiben der Eigenschaft). Außenbereiche (`Zone` 2) liefern nie
`temperatureID`/`humidityID`, sondern `outdoor…ID` – so hält auch ein alter Konsument keinen
Außenwert für Raumluft. Seit 0.9.0 (Vertrag 1.5) Panel `PanelThermostate`:
angekreuzte Fundstellen in `RoomDevices` (Zeilen werden nur beim Öffnen eingesetzt, kein
`UpdateFormField` auf diese Listen), eigene Zuordnungen in `RoomManual` (add/delete, lädt normal aus
der Einstellung). Thermostat-Erkennung: `RAUMErkennung::istThermostat()`. 

## Ordnung im Objektbaum (seit 0.10.0, Dietmar 26.12.2026)

Zielbild: Das Modul ist im Idealfall das erste auf einem neuen Symcon und ordnet von da an alles ein.
Originale liegen nach Technik, die Visualisierung nach Räumen und Gewerken entsteht aus Verknüpfungen.
Originale verschieben ist gewollt, **aber nur mit Vorschau und Rückgängig**; gelöscht wird nur
einzeln bestätigt. Dietmar: „Es geht hier nicht nur um unser SmartHome, wir programmieren ja auch für
andere“ – Regeln generisch halten (deutsch und englisch, keine Namen aus einer Anlage). Ein Gerät kann
zwei Zugänge haben (Steckdose und Cloud-Konto); beide sind gültig, die Ansichten in Stufe 2 müssen sie
als ein Gerät zusammenfassen können. Stufen: 1) Inventur mit Raum/Gewerk (0.10, `RAUMInventur.php`, Attribut
`Assignments`, liest nur) 2) Ansichten aus Verknüpfungen erzeugen (nur eigene Links pflegen)
3) Originale verschieben mit Journal 4) Aufräumliste. Gebäude und Zähler (bisher 0.10/Vertrag 1.6)
kommen danach. Prüfstand: `php .tools/pruefstand-inventur.php`.

Stufe 2 (seit 0.11.0, `RAUMAnsicht.php`, Panel `PanelAnsichten`): Attribut `ViewJournal` hält alles selbst
Angelegte; geändert/entfernt wird ausschließlich das, selbst Verschobenes bleibt. Anlegen nur nach
passender Vorschau (`ViewPlanHash`). Eigene Sammelkategorien (Journal-Schlüssel `G|…`) zählen in
`resolveRoomDevices()` zum Raum. Noch offen: je Gewerk wählen, welche Variablen erscheinen (bisher wird
die Instanz verlinkt). Prüfstand: `php .tools/pruefstand-ansichten.php`.

Zuordnungs-Kachel (seit 0.12.0, `RAUMKachel.php` + `module.html`): Ziehen/Antippen, Rückgängig für den
letzten Schritt. In Kachel-Wegen nie andere Instanzen befragen (`inventory(true)` nutzt die gemerkten
MQTT-Einzelwerte, Attribut `MqttSingle`). Das Maximieren zeigt ab 9.1 (Typ 2) die eigene Kachel, darunter nicht. Prüfstand
`php .tools/pruefstand-kachel.php`; Bedienung im Browser mit `.tools/kachel-vorschau.php`.

Eigene Räume und Gewerke (seit 0.13.0, `RAUMEigene.php`): Räume sind Kategorien wie aus „Struktur
anlegen“ (Ident `strukt_…`), eigene Gewerke nur im Attribut `CustomTrades` (Schlüssel `own<n>`, nie
wiederverwendet). Alle Gewerke-Stellen gehen über `tradeLabels()`/`isTrade()`, nie direkt über
`RAUMInventur::GEWERKE`.

Einrichtungsassistent (seit 0.14.0, `RAUMAssistent.php`, nur ab 9.1): feste Seitenfolge, Entwurf im
Attribut `AssistentEntwurf`, Seitenskripte nur mit Feldern der eigenen Seite und allen Parametern
(SUITE.md „Einrichtungsassistent“). Eigenschaften schreibt er nie, nur `UpdateFormField`. Kategorien:
nur fehlende anlegen, Vorhandene (auch am Ident erkannte, umbenannte) nie ändern. Prüfstand
`php .tools/pruefstand-assistent.php`.

Originale einsortieren (seit 0.15.0, `RAUMOriginale.php`, Regeln in `RAUMOrdnung.php`, Panel
`PanelOriginale`): verschiebt fremde Objekte – nur nach Simulation genau dieser Auswahl (Fingerabdruck
`SortSimulated`), jede Verschiebung im `SortJournal`, selbstständig erst nach einer Ausführung mit
denselben Einstellungen und nur für neue Objekte (Dietmar 31.12.2026: Schalter + Simulation vor der
Ausführung). Was zu Instanzen/Variablen gehört oder einen Ident hat, nie anfassen. Prüfstand:
`php .tools/pruefstand-originale.php`.

Gewerke im Vertrag (seit 0.15.0, Vertrag 1.6): `trades`, `rooms[].tradeDevices`, `centralDevices` –
nur aus dem Attribut `Assignments` (Bestätigtes); beim Abfragen keine anderen Instanzen befragen.
Seit 0.17.0 (Vertrag 1.8) mitgeliefertes Gewerk `system` für Verwaltungswerkzeuge, dieses Modul
eingeschlossen (Dietmar 01.01.2027: es soll sich selbst einsortieren): ohne Variablen gelistet, Raum
-1 vorgeschlagen.
Untergewerke (seit 0.18.0, Vertrag 1.9, `RAUMInventur::UNTERGEWERKE`): gespeichert als
„Gewerk.Untergewerk“ im selben Feld, der Vertrag trennt in `trade` und `subTrade`. Nur zwei Ebenen.

Ganzes Geschoss (seit 0.16.0, Vertrag 1.7, `levels[].tradeDevices`): Im Attribut `Assignments` steht
dann die Kategorie-ID der Etage unter `room`; gültige Ziele sind `inventoryPlaces()` (Räume + Etagen),
`inventoryRooms()` bleibt nur für echte Räume. Unter einer Etage legen die Ansichten nie eine Kategorie
an (sie würde als Raum gelten).

Eigenes Logo (seit 0.15.0, Panel `PanelLogo`): `SelectFile`-Inhalt aus der Eigenschaft `Logo`, Typ an
den ersten Bytes erkannt, höchstens 300 KB; geht nur beim Laden der Kachel und beim „Übernehmen“ an
die Kachel, nicht mit jeder Änderung.

## Zweisprachigkeit (seit 0.7.0)

Quelltexte im Code und in `form.json` sind Englisch, die deutsche Fassung steht in `locale.json`
(Deutsch ist die Referenz). **Das Formular übersetzt die Konsole selbst** (caption/label/confirm in
`form.json` und in `GetConfigurationForm()`, SUITE.md Store-Checkliste 25) — dort KEINE eigene
Übersetzungsschleife. Selbst übersetzt wird nur, was die Konsole nicht kann: Meldungen (Rückgabetexte),
Werte in Listen und zusammengesetzte Texte mit Zahlen/Namen, im Code über `$this->t('…', args)`
(sprintf-Platzhalter `%s`/`%d`). Neue Texte: englischer Quelltext in den Code/`form.json` UND Eintrag in
`locale.json`; Logik nie an angezeigten Text hängen (interner Status `new`/`existing`, Panel-Namen).
Prüfstand: `php .tools/pruefstand-zweisprachig.php` (prüft u. a. Vollständigkeit der Tabelle, kein
Deutsch im Code, Platzhalter); `.tools/ips-stub.php` ist der gemeinsame Simulationsbaustein beider
Prüfstände. Der Vertrag `RAUM_GetStructure()` übersetzt nichts.

## Verbund-Manifest SUITE.md — Bezugsquelle (geändert 31.08.2026)

SUITE.md liegt seit 31.08.2026 NICHT mehr in einem GitHub-Repo (die
Modul-Repos sind öffentlich, SUITE.md enthält das komplette Architektur-/
Debugging-Know-how des Verbunds — Dietmars Entscheidung). Primärquelle ist
ausschließlich die lokale Datei `/Users/dietmar/Nextcloud/Claude/SUITE.md`
auf Dietmars Maschine, versioniert in einem eigenen lokalen Git-Repo ohne
Remote. Frühere Kopien wurden zusätzlich aus der Historie aller Modul-Repos
entfernt (`git filter-repo` + Force-Push). Bei Konventionsfragen zuerst dort
nachlesen, nicht Code zwischen Modulen vergleichen.

## Roadmap

- **v0.1:** Read-only-Auskunft über bestehende Struktur. Live an Dietmars Anlage verifiziert.
- **v0.4 (aktuell):** die Namensprüfung — Namenskonventions-Berater (`RunNamingCheck`/
  `ApplyNamingFixes`/`analyzeNamingConventions` in `module.php`, Panel „🏛️ Namensprüfung"). Rein
  DESKRIPTIV (Mehrheit der eigenen Namen = Konvention, siehe "keine eigene Anlage als Norm"),
  vier Prüfungen (Zahlenposition/Case/Duplikate/Kurzlabel), Umbenennen nur für vom Nutzer
  angehakte Zeilen. Dabei nebenbei einen echten Bug gefunden+gefixt: `injectPreview()` (und
  jetzt auch der neue `injectNamensprüfungValues()`) durchsuchten/durchsuchen das Formular
  rekursiv (`findFormElementByName()`), weil `StructurePreview` in einem `ExpansionPanel`
  verschachtelt liegt — die alte, rein flache Suche fand es beim ERSTEN Formularöffnen nie,
  nur nachträglich per `UpdateFormField()` nach einem Button-Klick.
- **v0.2:** die Strukturanlage — legt Etagen-/Raum-Kategorien nach Konvention an
  (`AddLevelRows`/`AddRoomRows`/`PreviewSkeleton`/`BuildSkeleton` in `module.php`, Panel
  „🏗️ Strukturanlage" im Formular). Profitiert vom in v0.1 etablierten Vertrag (das
  Erzeugte ist per Definition vertragskonform — v0.1 liest die neuen Kategorien ohne Änderung
  korrekt ein).

  **Anforderung Dietmar (28.08.2026), vor Baubeginn festgehalten — Umsetzung s. u.:** Der
  Generator darf NICHT nur den privaten Wohnhaus-Fall abdecken (Grundregel "keine eigene
  Anlage als Norm", siehe SUITE.md) — er muss auch den **gewerblichen Bereich** bedienen
  können: ganze Bürogebäude/Etagen/Räume **in Masse** anlegen, inkl. Raumnummern, alle
  Begriffe/Strukturannahmen **konfigurierbar/abfragbar**, nicht hartkodiert.
  - **Terminologie:** frei — Etagen/Räume sind reine Freitext-Zeilen (`GenLevels`/`GenRooms`),
    keine festen Wörter wie "Etage"/"Raum" im Datenmodell, nur als Platzhalter-Beispiele im
    Formular.
  - **Masseneingabe:** `AddLevelRows`/`AddRoomRows` fügen per Präfix+Start+Ende viele Zeilen
    auf einmal ein (z. B. "Büro" 101–150) — Raumnummer ist dabei einfach Teil des generierten
    Labels, kein eigenes Feld (bewusste Scope-Entscheidung, siehe Plan
    `~/.claude/plans/gentle-inventing-puddle.md`: erst bei konkretem Konsumenten-Bedarf ein
    strukturiertes Feld einführen).
  - `inferRoomType()` (v0.1) deckt bereits privates UND gewerbliches Vokabular ab — vom
    Generator unverändert weiterverwendet (v0.1 liest die generierten Labels automatisch ein,
    keine Duplikation nötig).
  - **Nummer vor/nach dem Namen, Nummern-Vererbung Etage→Raum→Gerät (28.08.2026):**
    Dietmars Ergänzung — Geschoss-/Raumnummern können vor ODER nach dem Namen stehen, und
    Geräte-Nummern (Schalter/Steckdosen) leiten sich mitunter aus der Raumnummer ab, die
    wiederum aus der Geschossnummer abgeleitet sein kann. Umgesetzt: Generator-Massenhilfe hat
    ein Nummer-Position-Feld (vorne/hinten); `RAUM_GetStructure()` liefert seit
    `contractVersion` 1.1 ein zusätzliches, heuristisch aus dem Namen abgeleitetes `number`-Feld
    (levels UND rooms, siehe `extractNumber()`) — funktioniert für JEDE Kategorie, nicht nur
    generator-erzeugte. Geräte-Nummern selbst bleiben außerhalb des Scopes (Raumstruktur legt
    keine Geräte an); Konsumenten, die Geräte benennen, können `number` dafür nutzen.

  **Bewusst nicht in v0.2 enthalten** (siehe Plan-Datei für die Begründung): keine
  Geräte-Instanzen/Links, keine automatische Wurzelkategorie-Erzeugung, kein
  Zero-Padding/CSV-Import bei der Massen-Erzeugung.
