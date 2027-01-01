# Raumstruktur

![Symcon](https://img.shields.io/badge/Symcon-PHPModul-blue)
![Modul Version](https://img.shields.io/badge/Modul_Version-0.8.0-blue)
![Symcon Version](https://img.shields.io/badge/Symcon_Version-9.0%2B-blue)
![License](https://img.shields.io/badge/License-PolyForm_Noncommercial_1.0.0-lightgrey)
![Check Style](https://github.com/DG65/Raumstruktur/actions/workflows/check-style.yml/badge.svg)
[![PayPal](https://img.shields.io/badge/PayPal-Me-blue?logo=paypal)](https://paypal.me/DietmarGureth)

**DG65-Toolkit Raumstruktur** — Etagen und Räume des Objektbaums maschinenlesbar machen und
bei Bedarf als Kategorie-Gerüst anlegen. Das Modul hieß bis 13.10.2026 „Katasteramt“
(davor „StrukturHub“) und wurde auf seinen Funktionsnamen umbenannt: PHP-Klasse und
Modulordner `Raumstruktur`, Funktions-Präfix **`RAUM_`** (vormals `STRUKT_`), Repo
`DG65/Raumstruktur`. Die GUIDs von Bibliothek und Modul blieben gleich, bestehende Instanzen
samt Eigenschaften bleiben beim Umstieg erhalten. Der Vertrag `RAUM_GetStructure()` hat
dasselbe Rückgabeformat wie früher `STRUKT_GetStructure()`.

Symcon bietet keinen Konfigurationsrahmen für den Objektbaum — jede Installation
strukturiert Räume/Etagen/Geräte anders, und andere Module können Geräte deshalb nicht
zuverlässig eingruppieren. **Raumstruktur** macht eine bestehende Objektbaum-Struktur
maschinenlesbar, damit Partnermodule (Raumzähler-Zuordnung, Dashboard-Gruppierung,
Lastmanagement-Eingruppierung, …) sie automatisch abfragen können, statt jeweils eigene
Heuristiken zu bauen.

## Funktionen

- **v0.1 — Auskunft über Bestehendes, read-only.** Der Nutzer zeigt einmal im Formular, wo
  seine Struktur liegt (Wurzelkategorie der Räume, welche Unterkategorien Etagen sind).
  Raumstruktur liefert das als Vertrag. Legt nichts an, baut nichts um — gefahrlos
  installierbar. Erkennt auch zusammengesetzte Geschoss.Raum-Nummern („1.11 Büro“ =
  Geschoss 1, Raum 11), wie sie bei öffentlichen Gebäuden üblich sind.
- **v0.2 — Struktur anlegen.** Legt Etagen-/Raum-Kategorien nach der
  Verbund-Konvention an — Panel „🏗️ Struktur anlegen" im Formular. Alle Begriffe frei
  wählbar (Etage/Stockwerk/Geschoss, Raum/Büro/Zimmer), per Präfix+Nummernbereich auch in
  Masse (privat wie gewerblich), Nummer wahlweise vor oder nach dem Namen ("101 Büro" /
  "Büro 101"), vor dem Namen auch mit Punkt ("1. Obergeschoss") oder als zusammengesetzte
  Geschoss.Raum-Nummer aus der zugeordneten Etage ("1.01" bis "1.20"). Legt ausschließlich Kategorien an — **keine** Geräte-Instanzen/Links (die
  verknüpft man wie gewohnt selbst). Idempotent: mehrfaches Anlegen mit denselben Zeilen
  erzeugt keine Duplikate. Baut auf dem v0.1-Vertrag auf (das Erzeugte liest v0.1 automatisch
  korrekt ein, inklusive der daraus ableitbaren Raumnummer, siehe `number`-Feld unten).
- **v0.4 — die Namensprüfung.** Prüft Etagen-/Raumnamen auf Konsistenz — Panel
  „🏛️ Namensprüfung" im Formular. Rein **beschreibend**: die Mehrheit deiner eigenen Namen
  bestimmt, was „die Konvention" gerade ist, nichts wird fest vorgegeben (keine eigene Anlage
  als Norm). Prüft Zahlenposition, Groß-/Kleinschreibung, doppelte und sehr kurze/kryptische
  Namen. Zeigt Korrekturvorschläge, benennt aber **nur** die vom Nutzer angehakten Zeilen
  tatsächlich um (`IPS_SetName()`) — nichts geschieht automatisch.

## Einrichtungsassistent (seit 0.14.0, ab Symcon 9.1)

Bei einer frischen Instanz öffnet sich der Assistent von selbst, sonst über „🧭 Einrichtungsassistent“
oben im Formular. 1. Die Kategorie wählen, in der deine Räume liegen, oder einen Namen für eine neue
eingeben. 2. Die Etagen ankreuzen. 3. In der Tabelle je Raum die Etage ankreuzen. Eine weitere Etage
oder einen weiteren Raum legst du mit „+“ an; Vorhandenes ist schon angekreuzt. 4. Zusammenfassung
prüfen. Erst „OK“ legt die fehlenden Kategorien an und füllt das Formular; gespeichert wird mit
„Änderungen übernehmen“. Vorhandene Kategorien werden nicht geändert, Abwählen löscht nichts.

## Angaben je Raum (seit 0.8.0)

Panel „🌡️ Räume: Fühler, Fensterrichtung, Raumdaten“: je Raum Temperaturfühler, Feuchtefühler,
Fensterrichtung (auch mehrere, z. B. „S, W“ oder „166°“), Fläche, Raumhöhe und
Heizfläche (Fußbodenheizung, Heizkörper, beides, andere, keine eigene – auch für nur mitbeheizte
Räume). Balkon, Terrasse, Carport oder Garten werden in der Spalte „Bereich“ als **Außenbereich**
gekennzeichnet: Ihre Fühler gehen als Außenwerte weiter, Heizfläche und Höhe entfallen.

Alles freiwillig. „💡 Vorschläge eintragen“ füllt nur leere Felder im offenen Formular:
Fühler aus den Variablen der Geräte im Raum (direkt verlinkte zuerst, Raumfühler vor allgemeinem
Wert; keine Sollwerte oder Gerätetemperaturen; Außenfühler nur in Außenbereichen), Ausrichtung aus Raum- bzw. Ordnernamen
und Info-Feld. Gespeichert wird erst mit „Übernehmen“, nur in dieser Instanz; am Objektbaum wird
nichts geändert. Vorschläge sind Schätzungen und gehören geprüft.

## Thermostate und weitere Fühler (seit 0.9.0)

Panel „🔥 Räume: Thermostate und weitere Fühler“: In den Räumen gefundene Thermostate bzw.
Raumregler und zusätzliche Temperatur-/Feuchtefühler kreuzt man an; was nicht im Raum verlinkt ist,
fügt man als eigene Zuordnung hinzu. Es wird nur zugeordnet – kein Gerät wird geschaltet oder
verstellt. Vertrag seit 1.5 je Raum: `thermostatInstanceIDs` (außen immer leer), `temperatureIDs`
und `humidityIDs` (führender Fühler zuerst; `temperatureID`/`humidityID` = erster Eintrag oder `0`),
`outdoorTemperatureIDs`/`outdoorHumidityIDs` für Außenbereiche.

## Geräte zuordnen: Raum und Gewerk (seit 0.10.0)

Der Bereich „🗂️ Geräte zuordnen“ listet jedes Gerät mit vorgeschlagenem **Raum** und **Gewerk** (Licht,
Heizung, Beschattung, Steckdosen, Energie, Sicherheit, Raumklima, Lüftung und Kühlung, Wasser und
Garten, Haushaltsgeräte, Multimedia, Fahrzeuge und Laden, seit 0.17.0 System und Verwaltung). Der Raum kommt aus einer vorhandenen
Verknüpfung, aus dem Namen oder aus der Kategorie, das Gewerk aus dem Gerätetyp, der Kategorie oder
dem Namen. Vorschläge gelten erst, wenn du sie bestätigst. Die Zuordnung wird sofort gespeichert; im
Objektbaum wird nichts verschoben, umbenannt oder angelegt.

Zu jedem Gerät steht, wann es zuletzt einen Wert geliefert hat. Gleiche Namen werden genannt: Ein
Gerät kann über zwei Zugänge vorhanden sein, etwa Steckdose und Cloud-Konto. Was an einer Steckdose
hängt, zählt mehr als die Steckdose.

Nicht in der Liste stehen einzelne Datenpunkte (MQTT-Werte, die sich mit anderen einen Topic-Zweig teilen, und Modbus-Adressen), Kacheln, Hilfsinstanzen und
Instanzen ohne Variablen. Demo- und Testobjekte bekommen keinen Vorschlag.

**System und Verwaltung** ist für Werkzeuge, die das System selbst betreffen, etwa dieses Modul, eine
Archivpflege oder eine Anlagendokumentation. Sie stehen auch ohne Variablen in der Liste und werden
ohne Raum vorgeschlagen.

**Untergewerke** (seit 0.18.0) gibt es dort, wo sie etwas ordnen:

| Gewerk | Untergewerke |
|---|---|
| Heizung | Wärmeerzeuger, Raumregelung |
| Energie | Netz und Tarif, Erzeugung, Speicher, Zähler und Messung |
| Sicherheit | Alarm und Rauchmelder, Kameras, Zutritt |

Sie sind freiwillig: Ein Gerät darf direkt im Gewerk bleiben (in der Kachel das Feld „allgemein“). In der
Gewerkeansicht wird daraus Gewerk › Untergewerk › Raum. Ein Gerät, das zwei Aufgaben hat, etwa ein
Hybridwechselrichter, bekommt eine davon.

Andere Module bekommen ein Gerät erst, wenn es **Gewerk und Raum** hat – für Geräte des ganzen
Hauses ist das „kein Raum (zentral oder ganzes Gebäude)“; „nicht anzeigen“ braucht keinen Raum.
Deshalb übernehmen „Alle Vorschläge bestätigen“ und das „✓“ in der Kachel nur vollständige
Vorschläge (seit 0.15.1). Unvollständig Gespeichertes ist mit ⚠️ markiert.

Gehört ein Gerät zum ganzen Geschoss (Zentraltaster, Heizkreisverteiler), ordnest du es statt eines
Raums der **Etage** zu (seit 0.16.0): in der Kachel auf das Feld „ganzes Geschoss“ unter der Etage, in
der Liste „Erdgeschoss (ganzes Geschoss)“. Steht „EG“, „OG“ oder der Etagenname im Gerätenamen und kein
Raum, schlägt das Modul die Etage vor. Ein Geschoss wird dadurch nicht zum Raum.

## Zuordnen per Ziehen (seit 0.12.0)

Die Instanz hat eine eigene Kachel in der Kachel-Visualisierung (ab Symcon 7.1). Jeder Raum – oder
jedes Gewerk – ist ein Feld, die Geräte sind Karten darin. Mit der Maus ziehst du eine Karte in ein
anderes Feld; am Tablet oder Handy tippst du Karten an und dann das Feld. Damit sind Raum und Gewerk
so bestätigt, wie sie auf der Karte stehen. Gleichnamige Karten zeigen zusätzlich ihren Ordner
(seit 0.15.2). „✓“ am Feld bestätigt alle vollständigen Vorschläge darin, „Letzte
Änderung zurück“ nimmt den letzten Schritt zurück. An den Objekten selbst ändert die Kachel nichts.
Ab Symcon 9.1 lässt sie sich auch im Vollbild öffnen (seit 0.14.0); darunter ziehst du sie unter
„Layout bearbeiten“ groß.

Seit 0.15.0 kann die Kachel oben links dein eigenes Logo zeigen: im Abschnitt „🖼️ Logo in der Kachel“
ein Bild wählen (PNG, JPEG, GIF oder SVG, bis 300 KB) und „Änderungen übernehmen“. Für dunkle Logos
liegt ein heller Hintergrund dahinter, den du abschalten kannst.

## Eigene Räume und Gewerke (seit 0.13.0)

Fehlt etwas, ergänzt du es in der Kachel: „+ Raum“ legt unter der gewählten Etage eine Raum-Kategorie
an, „+ Gewerk“ ein eigenes Gewerk (zum Beispiel Aquarium oder Pool). Eigene Gewerke gehen auch im
Formular. Sie werden vorgeschlagen, wenn eine Ablage so heißt oder der Gerätename sie nennt, und sie
erscheinen in der Gewerkeansicht. Entfernst du eines, haben seine Geräte wieder kein Gewerk. Ein eben
angelegter, noch leerer Raum lässt sich mit „Letzte Änderung zurück“ wieder entfernen.

## Ansichten nach Räumen und Gewerken (seit 0.11.0)

Aus den bestätigten Zuordnungen legt der Bereich „🧭 Ansichten“ Verknüpfungen an: in deinen
Raum-Kategorien nur, was dort noch fehlt, und eine Gewerkeansicht als eigenen Baum (Gewerk › Raum).
Zuerst zeigt „Vorschau“, was entstehen würde; erst danach legt „Ansichten anlegen“ es an. Das Modul
ändert und entfernt ausschließlich selbst angelegte Verknüpfungen und Kategorien. Geänderte
Zuordnungen ziehen beim nächsten Lauf mit, „Ansichten entfernen“ nimmt alles zurück. Deine Geräte
werden nicht verschoben.

## Originale einsortieren (seit 0.15.0)

Der Abschnitt „🗄️ Originale einsortieren“ verschiebt die Objekte selbst in eine feste Ordnung:

```
Geräte              nach Technik: Z-Wave, Shelly, Zigbee, Matter, Modbus …
Module und Dienste  Berechnungen, Prognosen, Werkzeuge
Steuerungen         Ablaufpläne · Logikpläne · PHP-Skripte
Visualisierung      Kacheln · IPSView (Ansichten, Vorlagen) · Diagramme
```

1. „🔍 Vorschlagen und simulieren“ listet, was sicher erkannt ist, und zeigt das Ergebnis als Baum.
2. Haken ändern und „🌳 Meine Auswahl simulieren“.
3. „✅ Ausführen“ verschiebt genau die simulierte Auswahl. Vorher eine Symcon-Sicherung anlegen.
4. „↩️ Letzte Einsortierung zurücknehmen“ legt alles aus dem letzten Lauf zurück.

Geprüft werden die losen Objekte der obersten Ebene (abschaltbar) und die Ordner, die du wählst.
Zum Ausprobieren: oberste Ebene ausschalten und nur einen Testordner wählen. Liegen bleiben
alles, was zu einer Instanz oder Variable gehört, Anbindungen, Kern- und Dummy-Instanzen, Objekte mit
Ident sowie Bilder, Töne und Dokumente. Kommt ein Objekt aus einem Raum, bleibt dort eine
Verknüpfung.

Die Objekt-IDs ändern sich nicht. **Skripte, die nach Namen oder Ort suchen, können aber ins Leere
greifen.** Sucht ein Skript einen Namen wörtlich oder nutzt es seinen eigenen Platz im Baum, ist das
Objekt nicht angehakt. Skripte, die alle Kinder eines Ordners durchgehen oder den Namen erst
zusammensetzen, erkennt das Modul nicht.

„Neue Objekte selbstständig einsortieren“ (ab Werk aus) arbeitet stündlich, erst nachdem du einmal
mit denselben Einstellungen simuliert und ausgeführt hast, und nur mit Objekten, die neu sind.
Abgewähltes und Zurückgenommenes fasst es nicht an.

## Vertrag `RAUM_GetStructure($id): string`

Rückgabe ist ein **JSON-STRING** (kein PHP-Array) — beim Aufrufer
`json_decode(RAUM_GetStructure($id), true)` verwenden.

```json
{
  "contractVersion": "1.9",
  "instanceID": 12345,
  "structureChangedAt": 1787900000,
  "levels": [ { "key": "eg", "label": "Erdgeschoss", "categoryID": 23050, "order": 0, "number": null,
                "tradeDevices": [ { "instanceID": 30200, "trade": "shading" } ] } ],
  "rooms": [
    {
      "key": "kueche",
      "label": "101 Küche",
      "level": "eg",
      "categoryID": 51304,
      "order": 0,
      "roomType": "kueche",
      "number": "101",
      "deviceInstanceIDs": [30131, 27898, 48294],
      "temperatureID": 41234,
      "humidityID": 0,
      "orientationDeg": [180, 270],
      "areaM2": 14.5,
      "heightM": null,
      "heatingSurface": "floor",
      "heated": true,
      "outdoor": false,
      "outdoorTemperatureID": 0,
      "outdoorHumidityID": 0,
      "thermostatInstanceIDs": [55157],
      "temperatureIDs": [41234],
      "humidityIDs": [],
      "outdoorTemperatureIDs": [],
      "outdoorHumidityIDs": [],
      "tradeDevices": [ { "instanceID": 30131, "trade": "light" } ]
    }
  ],
  "trades": [ { "key": "light", "label": "Lighting", "own": false } ],
  "centralDevices": [ { "instanceID": 20001, "trade": "heating" } ]
}
```

- **`key`** (levels UND rooms) ist garantiert: nur Zeichen aus `[a-z0-9_]` (Umlaute
  transliteriert), **eindeutig über levels UND rooms hinweg** (ein gemeinsamer Namensraum) und
  **stabil über eine Umbenennung hinweg** — der Key wird beim ersten Erfassen einer Kategorie
  aus ihrem damaligen Namen abgeleitet und danach dauerhaft an der `categoryID` festgemacht,
  nie bei jedem Aufruf neu aus dem aktuellen Label berechnet. Konsumenten dürfen daraus
  abgeleitete Idents/Variablen dauerhaft anlegen (z. B. `kueche_sum_power`), ohne dass eine
  spätere Umbenennung im Objektbaum sie verwaist.
- `deviceInstanceIDs` ist bereits **dedupliziert und um tote/namenlose Links bereinigt** —
  Konsumenten müssen das nicht selbst nochmal lösen. Ein Link, dessen Ziel eine **Variable**
  (statt einer Instanz) ist, wird auf deren **Elterninstanz** aufgelöst (z. B. ein "Licht"-Link
  direkt auf eine Schalter-Variable eines Aktors) — nur ein Link/eine Variable ganz ohne
  Instanz-Elternteil wird ignoriert. Wird bei jedem Aufruf live aus dem aktuellen Objektbaum
  berechnet (keine Zwischenspeicherung) — bei unverändertem Objektbaum und unveränderter
  Etagen-Auswahl liefert die Methode deterministisch dasselbe Ergebnis.
- `levels` ist leer, wenn keine Etagen-Ebene bestätigt wurde; `rooms[].level` ist dann `""`
  (Räume liegen direkt unter der Wurzelkategorie).
- `order` ist die vom Nutzer im Symcon-Objektbaum gesetzte Reihenfolge (Konsolen-Drag&Drop) —
  robuster als Array-Reihenfolge oder alphabetisches Sortieren nach `key`/`label`.
- `roomType` ist eine **heuristische Best-Effort-Ableitung** aus dem Raumnamen (z. B. für eine
  Icon-Auswahl), `null` wenn nicht erkannt — kein Fachwert, nur eine Anzeige-Hilfe.
- `number` (levels UND rooms, seit `contractVersion` 1.1) ist eine **heuristische
  Best-Effort-Ableitung** einer Geschoss-/Raumnummer aus dem Namen — die Zahl darf vor oder
  nach dem Namen stehen ("101 Küche"/"Küche 101"), mit oder ohne Trenner. **String, nicht
  Zahl** (führende Nullen bleiben erhalten), `null` wenn keine Nummer erkennbar. Funktioniert
  für jede Kategorie, nicht nur über „Struktur anlegen“ erzeugte — gedacht z. B. für
  Konsumenten, die Geräte-Idents aus der Raumnummer ableiten wollen.
- Seit `contractVersion` 1.2 je Raum, **nur vom Nutzer gespeicherte Angaben** (nie Vorschläge):
  `temperatureID`/`humidityID` = Variablen-ID, `0` = nicht angegeben oder Variable gibt es nicht
  mehr; `orientationDeg` = Liste der Richtungen, in die die Fenster zeigen, ganze Grad,
  0 = Norden, 90 = Osten, `[]` = nicht angegeben; `areaM2`/`heightM` = Zahl oder `null`;
  `heated` = `true`, `false` oder `null`; seit 1.3 `heatingSurface` = eigene Heizfläche: `floor`,
  `radiator`, `floor_radiator`, `other` (andere oder Art offen), `none` (keine eigene), `""` (nicht
  angegeben) – `heated` folgt daraus; seit 1.4 `outdoor` = `true` (Außenbereich), `false`
  (Innenraum) oder `null`. Bei `true` sind `temperatureID`/`humidityID` `0`, `heightM` `null`,
  `heatingSurface` `"none"`, die Fühler stehen in `outdoorTemperatureID`/`outdoorHumidityID`
  (sonst `0`). Die Variablen werden nicht auf Aktualität geprüft.
- Seit `contractVersion` 1.6 die **Gewerke**, nur bestätigte Zuordnungen (nie Vorschläge): `trades`
  nennt alle Gewerke der Instanz (`key` stabil, eigene heißen `own<n>`; `label` ist bei
  mitgelieferten englisch, bei eigenen dein Name), je Raum `tradeDevices` und für Geräte ohne Raum `centralDevices`, jeweils
  `{instanceID, trade}`. `tradeDevices` kann Geräte enthalten, die (noch) nicht in
  `deviceInstanceIDs` stehen, weil dort nur Verknüpftes zählt.
- Seit `contractVersion` 1.7 hat jede Etage in `levels` ebenfalls `tradeDevices`: Geräte, die zum
  ganzen Geschoss gehören. Sie stehen weder bei Räumen noch in `centralDevices`.
- Seit `contractVersion` 1.8 gibt es das mitgelieferte Gewerk `system` (System und Verwaltung). Wer
  Geräte nach Gewerk bedient oder schaltet, sollte es wie `none` übergehen können.
- Seit `contractVersion` 1.9 **Untergewerke**: Jedes Gewerk in `trades` hat `subTrades` (`{key, label}`,
  meist leer; `heating`: `source`, `room`; `energy`: `grid`, `generation`, `storage`, `metering`;
  `security`: `alarm`, `cameras`, `access`), und jeder Eintrag in `tradeDevices` und `centralDevices` hat
  `subTrade` (leer = direkt im Gewerk). `trade` bleibt das Hauptgewerk.
- `structureChangedAt` ändert sich **nur**, wenn sich `levels`/`rooms`/`trades`/`centralDevices`
  inhaltlich seit dem
  letzten Aufruf tatsächlich geändert haben (interner Hash-Vergleich) — Konsumenten können
  diesen einen Wert pollen/vergleichen, statt das komplette JSON zu diffen. Es gibt **keinen**
  Push-Mechanismus (kein Event/keine Nachricht bei Änderung).
- `instanceID` ist die ID dieser Raumstruktur-Instanz (Debugging/Logging).
- Immer hinter `function_exists('RAUM_GetStructure')` aufrufen — jedes Partnermodul ist
  optional, ohne Raumstruktur installiert bleibt jedes andere Modul unverändert funktionsfähig.

## Mehrere Instanzen

Mehrere Raumstruktur-Instanzen sind ausdrücklich zulässig (z. B. Haupthaus + Nebengebäude mit
getrennter Wurzelkategorie) — **keine Singleton-Annahme**. Konsumenten iterieren über ALLE
Instanzen von `IPS_GetInstanceListByModuleID('{CA700334-0982-F356-0617-6952868137E9}')`, nicht
nur die erste gefundene.

## Was Raumstruktur NICHT tut (v0.1)

Keine automatische Etagen-Erkennung — auf derselben Ebene wie Etagen können auch
Gewerke-Kategorien liegen (Energie, Heizung, Test, …), das lässt sich nicht zuverlässig
raten. Der Nutzer bestätigt einmal im Formular, welche Kategorien Etagen sind.

## Formular und Sprache

Die Bereiche „Eingelesene Struktur“, „Räume“, „Struktur anlegen“ und „Namensprüfung“ lassen sich im
eingeklappten Bereich „🪟 Formular: Aufbau“ aufklappen, zuklappen, ausblenden und umsortieren.
Das Modul ist zweisprachig (Deutsch/Englisch) und folgt der in Symcon eingestellten Sprache;
die Kennungen und der Vertrag sind davon unberührt. Englische Beschreibung: [README.en.md](README.en.md).

## Lizenz

PolyForm Noncommercial 1.0.0, siehe [LICENSE](LICENSE). Spenden willkommen:
[paypal.me/DietmarGureth](https://paypal.me/DietmarGureth).

---

Teil des **DG65-Toolkit** — eigenständige, domänenfreie Symcon-Bausteine von DG65, ohne
Energiebezug. Geschwister-Module: Formularschutz, Messwertrechner, Gerätetausch,
Anwesenheitssimulation, Automat, Batteriewächter. Kein NRG-Stack-Modul; der Vertrag
`RAUM_GetStructure()` ist für beliebige Module gedacht (erster Konsument: Automat).
