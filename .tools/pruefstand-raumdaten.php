<?php
/**
 * pruefstand-raumdaten.php — Prüfstand für die Angaben je Raum (0.8, Vertrag 1.2): Fühler, Ausrichtung,
 * Fläche, Höhe, beheizt. OHNE laufendes Symcon.
 *
 * Block 1  Erkennungsregeln (Temperatur, Feuchte, Himmelsrichtung, Eingabe mehrerer Richtungen)
 * Block 2  Vertrag RAUM_GetStructure: neue Felder, nur Gespeichertes, ungültige Werte
 * Block 3  Formularliste und „Vorschläge eintragen“ gegen einen simulierten Objektbaum
 *
 * Aufruf:   php .tools/pruefstand-raumdaten.php
 * Rückgabe: 0 = alles bestanden, 1 = mindestens ein Fehlschlag
 *
 * Für Mutationstests zeigt RAUM_MODULE_DIR auf eine (mutierte) Kopie des Modulordners.
 */

require_once __DIR__ . '/ips-stub.php';
require_once $MODDIR . '/module.php';

$FAIL = 0; $PASS = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $FAIL, $PASS;
    if ($ok) { $PASS++; echo "  ok    $name\n"; } else { $FAIL++; echo "  FEHL  $name" . ($detail !== '' ? "  [$detail]" : '') . "\n"; }
}

echo "Block 1  Erkennungsregeln\n";
$t = fn(string $n, string $p = '', string $g = '') => RAUMErkennung::temperaturRang($n, $p, $g);
check('Raumfühler (Name oder Raumprofil) ist Rang 1', $t('Lufttemperatur') === 1 && $t('Wert', '~Temperature.Room') === 1 && $t('Room temperature') === 1);
check('allgemeine Temperatur ist Rang 2', $t('Temperatur') === 2 && $t('Isttemperatur', '', 'Heizkörperthermostat') === 2 && $t('Wert', '~Temperature') === 2);
$kein = ['Solltemperatur', 'Soll-Temperatur', 'Target temperature', 'Gerätetemperatur', 'Farbtemperatur', 'Color temperature', 'Außentemperatur', 'Vorlauftemperatur', 'Wassertemperatur', 'Taupunkt Temperatur', 'Temperatur max', 'Luftfeuchtigkeit'];
$falsch = array_values(array_filter($kein, fn($n) => $t($n, '~Temperature') !== null));
check('Sollwert, Gerät, Farbe, außen, Wasser, Statistik, Feuchte sind keine Raumtemperatur', !$falsch, implode(', ', $falsch));
$geraete = ['Kühlschrank', 'Gefriertruhe', 'Backofen', 'Wechselrichter', 'Sensor Außen', 'Pufferspeicher'];
$falsch = array_values(array_filter($geraete, fn($g) => $t('Temperatur', '~Temperature', $g) !== null));
check('Temperatur von Haushalts-/Technikgeräten und Außenfühlern wird nicht vorgeschlagen', !$falsch, implode(', ', $falsch));
check('„Kaminzimmer“ wird nicht als Minimum verstanden', $t('Temperatur Kamin') === 2);
$h = fn(string $n, string $p = '', string $g = '') => RAUMErkennung::feuchteRang($n, $p, $g);
check('Luftfeuchte: Profil/Name Rang 1, „Feuchte“ Rang 2', $h('Luftfeuchtigkeit') === 1 && $h('Wert', '~Humidity.F') === 1 && $h('Humidity') === 1 && $h('Feuchte') === 2);
check('Boden-, Außen- und Wetterfeuchte, absolute Feuchte nicht', $h('Bodenfeuchte') === null && $h('Luftfeuchtigkeit', '', 'Wetterstation Außen') === null && $h('Absolute Feuchte') === null && $h('Temperatur', '~Temperature') === null);

$r = fn(string $s) => RAUMErkennung::richtungAusText($s);
check('Richtung aus Namen/Info', $r('Fassade West') === 270.0 && $r('Südseite') === 180.0 && $r('Büro Nordost') === 45.0 && $r('Ausrichtung: Süd/166°') === 180.0 && $r('Ausrichtung: 166°') === 166.0 && $r('166°') === 166.0);
check('keine Richtung aus Zufallstreffern', $r('Kosten') === null && $r('Anzeige um 180° drehen') === null && $r('Wohnen') === null && $r('Weste') === null);
$e = fn(string $s) => RAUMErkennung::richtungen($s);
check('mehrere Richtungen: „S, W“, „SO/SW“, „Süd und West“, „east and north“', $e('S, W') === [[180, 270], []] && $e('SO/SW') === [[135, 225], []] && $e('Süd und West') === [[180, 270], []] && $e('east and north') === [[90, 0], []]);
check('deutsche und englische Kürzel', $e('O') === $e('E') && $e('NO') === $e('NE') && $e('NO')[0] === [45]);
check('Gradzahlen, Dezimalkomma, 360 = Norden', $e('166°') === [[166], []] && $e('166,4°') === [[166], []] && $e('90,270') === [[90, 270], []] && $e('360') === [[0], []] && $e('0, 90') === [[0, 90], []]);
check('doppelte Richtung nur einmal, Unverstandenes wird benannt', $e('S, Süd, 180°') === [[180], []] && $e('S, oben, 400') === [[180], ['oben', '400']] && $e('') === [[], []]);

echo "Block 2  Vertrag\n";
$tree = function () {
    $GLOBALS['OBJ'] = [];
    mkcat(100, 'Haus'); mkcat(101, 'Erdgeschoss', 100); mkcat(110, 'Küche', 101); mkcat(111, 'Büro Südseite', 101); mkcat(112, 'Flur', 101);
    // Küche: Heizkörperthermostat (Instanz), Raumfühler mit Temperatur+Feuchte (Instanz), Kühlschrank
    mkinst(200, 'Heizkörperthermostat', 110); mkvar(201, 'Solltemperatur', 200, 2, '~Temperature'); mkvar(202, 'Isttemperatur', 200, 2, '~Temperature');
    mkinst(210, 'Multisensor', 110); mkvar(211, 'Lufttemperatur', 210); mkvar(212, 'Luftfeuchtigkeit', 210, 1);
    mkinst(220, 'Kühlschrank', 110); mkvar(221, 'Temperatur', 220, 2, '~Temperature');
    // Büro: eine Variable direkt verlinkt (muss vor Gerätevariablen gewinnen), Gerät mit Raumfühler
    mkcat(300, 'Geräte'); mkinst(310, 'Wandfühler', 300); mkvar(311, 'Temperatur', 310, 2, '~Temperature');
    mklink(320, 'Raumtemperatur Büro', 111, 311);
    mkinst(330, 'Anderer Fühler', 111); mkvar(331, 'Lufttemperatur', 330); mkvar(332, 'Meldung', 330, 3); mkvar(333, 'Temperatur Text', 330, 3);
    mklink(340, 'tot', 112, 99999);
    // Wohnen: nur die Helligkeit eines Multisensors verlinkt; im Wasserbett sitzt ein weiterer Fühler
    mkcat(113, 'Wohnen', 101); mkinst(400, 'Multisensor Wohnzimmer', 300); mkvar(401, 'Beleuchtung', 400, 1); mkvar(402, 'Lufttemperatur', 400); mkvar(403, 'Luftfeuchte', 400);
    mklink(410, '', 113, 401); mkinst(420, 'Wasserbett', 113); mkvar(421, 'Lufttemperatur', 420, 2, '~Temperature');
};
$mod = function (array $data = [], array $levels = [101]) {
    $m = new Raumstruktur(1); $m->Create();
    $m->props['RootCategoryID'] = 100;
    $m->props['Levels'] = json_encode(array_map(fn($c) => ['CategoryID' => $c, 'IsLevel' => true], $levels));
    $m->props['RoomData'] = json_encode($data);
    return $m;
};
$room = function (Raumstruktur $m, int $cid): array { foreach (json_decode($m->GetStructure(), true)['rooms'] as $r) { if ($r['categoryID'] === $cid) { return $r; } } return []; };
$tree();
$s = json_decode($mod()->GetStructure(), true);
check('contractVersion 1.5', $s['contractVersion'] === '1.5');
check('ohne Angaben: 0, 0, [], null, null, null – nie ein Vorschlag im Vertrag', (function () use ($room, $mod) { $r = $room($mod(), 110); return $r['temperatureID'] === 0 && $r['humidityID'] === 0 && $r['orientationDeg'] === [] && $r['areaM2'] === null && $r['heightM'] === null && $r['heated'] === null && $r['heatingSurface'] === '' && $r['outdoor'] === null && $r['outdoorTemperatureID'] === 0 && $r['outdoorHumidityID'] === 0 && array_key_exists('areaM2', $r); })());
check('bisherige Felder bleiben', !array_diff(['key', 'label', 'level', 'categoryID', 'order', 'roomType', 'number', 'deviceInstanceIDs'], array_keys($room($mod(), 110))));
$saved = [['CategoryID' => 110, 'TemperatureID' => 211, 'HumidityID' => 212, 'Orientation' => 'S, W', 'Area' => 14.5, 'Height' => 2.5, 'HeatingSurface' => 1],
    ['CategoryID' => 112, 'TemperatureID' => 88888, 'HumidityID' => 200, 'Orientation' => 'oben', 'Area' => 0, 'Height' => -1, 'HeatingSurface' => 4]];
$r = $room($mod($saved), 110);
check('gespeicherte Angaben stehen im Vertrag', $r['temperatureID'] === 211 && $r['humidityID'] === 212 && $r['orientationDeg'] === [180, 270] && $r['areaM2'] == 14.5 && $r['heightM'] == 2.5 && $r['heatingSurface'] === 'floor' && $r['heated'] === true);
$r = $room($mod($saved), 112);
check('gelöschte Variable/keine Variable = 0, unverständliche Richtung = [], 0/negativ = null, beheizt nein = false', $r['temperatureID'] === 0 && $r['humidityID'] === 0 && $r['orientationDeg'] === [] && $r['areaM2'] === null && $r['heightM'] === null && $r['heatingSurface'] === 'none' && $r['heated'] === false);
$rowsOf = function (Raumstruktur $m): array { foreach (json_decode($m->GetConfigurationForm(), true)['elements'] as $el) { foreach ($el['items'] ?? [] as $it) { if (($it['name'] ?? '') === 'RoomData') { return array_column($it['values'], null, 'CategoryID'); } } } return []; };
$surface = function (array $row) use ($mod, $room): array { $r = $room($mod([['CategoryID' => 110] + $row]), 110); return [$r['heatingSurface'], $r['heated']]; };
$all = []; foreach ([0, 1, 2, 3, 4, 5, 9] as $n) { $all[] = $surface(['HeatingSurface' => $n]); }
check('Heizfläche: jede Auswahl hat ihren Vertragswert, unbekannte Zahl = nicht angegeben', $all === [['', null], ['floor', true], ['radiator', true], ['floor_radiator', true], ['none', false], ['other', true], ['', null]], json_encode($all));
check('Altbestand „Beheizt“: ja = other/true, nein = none/false, keine Angabe bleibt leer', $surface(['Heated' => 1]) === ['other', true] && $surface(['Heated' => 2]) === ['none', false] && $surface(['Heated' => 0]) === ['', null]);
check('neue Auswahl „keine Angabe“ schlägt einen Altwert', $surface(['HeatingSurface' => 0, 'Heated' => 1]) === ['', null]);
check('Altbestand erscheint in der Formularliste im neuen Format und ginge beim „Übernehmen“ nicht verloren', (function () use ($mod, $rowsOf) { $v = $rowsOf($mod([['CategoryID' => 110, 'Heated' => 1], ['CategoryID' => 112, 'Heated' => 2]])); return $v[110]['HeatingSurface'] === 5 && $v[112]['HeatingSurface'] === 4 && !array_key_exists('Heated', $v[110]); })());
check('kaputte Einstellung bricht nichts', (function () use ($mod, $room) { $m = $mod(); $m->props['RoomData'] = 'kein json'; return $room($m, 110)['temperatureID'] === 0; })());

echo "Block 3  Formular und Vorschläge\n";
$tree();
$rows = $rowsOf($mod($saved));
check('eine Zeile je Raum mit gespeicherten Werten und Kandidatenzahl', count($rows) === 4 && $rows[110]['TemperatureID'] === 211 && $rows[110]['Orientation'] === 'S, W' && $rows[110]['Etage'] === 'Erdgeschoss' && $rows[110]['Hinweis'] === '🌡️ 2 · 💧 1', $rows[110]['Hinweis'] ?? '');
check('Hinweise: Richtung nicht verstanden, Variable fehlt', str_contains($rows[112]['Hinweis'], 'Fensterrichtung nicht verstanden: oben') && str_contains($rows[112]['Hinweis'], 'gewählte Variable gibt es nicht mehr'), $rows[112]['Hinweis']);
$kept = $rowsOf($mod($saved, []));   // Etagen-Häkchen entfernt: „Erdgeschoss“ ist der Raum, Küche und Flur keiner
check('Angaben zu Kategorien, die gerade kein Raum sind, bleiben in der Liste (gehen beim Übernehmen nicht verloren)', isset($kept[110], $kept[112]) && str_contains($kept[110]['Raum'], 'nicht in der aktuellen Struktur') && $kept[110]['TemperatureID'] === 211);
check('gelöschte Kategorie fällt heraus', !isset($rowsOf($mod([['CategoryID' => 77777, 'Area' => 5]]))[77777]));

$suggest = function (Raumstruktur $m, $open) { $m->fieldUpdates = []; $msg = $m->SuggestRoomData($open); $v = null; foreach ($m->fieldUpdates as $u) { if ($u[0] === 'RoomData' && $u[1] === 'values') { $v = array_column(json_decode($u[2], true), null, 'CategoryID'); } } return [$msg, $v]; };
$tree(); $m = $mod();
[$msg, $v] = $suggest($m, '[]');
check('Küche: Raumfühler vor Heizkörperthermostat, nie Sollwert oder Kühlschrank', $v[110]['TemperatureID'] === 211 && $v[110]['HumidityID'] === 212, json_encode($v[110]));
check('Büro: direkt verlinkte Variable gewinnt, Textvariablen zählen nicht', $v[111]['TemperatureID'] === 311 && $v[111]['Hinweis'] === '🌡️ 2 · 💧 0', json_encode($v[111]));
check('Multisensor mit nur einer verlinkten Variable liefert Temperatur und Feuchte, der Fühler im Wasserbett nicht', $v[113]['TemperatureID'] === 402 && $v[113]['HumidityID'] === 403 && $v[113]['Hinweis'] === '🌡️ 1 · 💧 1', json_encode($v[113]));
check('Ausrichtung aus dem Raumnamen, sonst leer', $v[111]['Orientation'] === '180°' && $v[110]['Orientation'] === '' && $v[112]['Orientation'] === '');
check('Rückmeldung zählt das Eingetragene', $msg === '✅ Eingetragen: 0 Außenbereich(e), 3 Temperatur, 2 Luftfeuchte, 1 Fensterrichtung(en). Bitte prüfen und mit „Übernehmen“ speichern.', $msg);
check('Vorschlagen speichert nichts selbst', $m->props['RoomData'] === '[]' && $room($m, 110)['temperatureID'] === 0);
$open = new ArrayIterator([['CategoryID' => 110, 'TemperatureID' => 202, 'HumidityID' => 0, 'Orientation' => 'N', 'Area' => 12, 'Height' => 0, 'HeatingSurface' => 2]]);   // IPSList des Knopfs
[$msg, $v] = $suggest($mod(), $open);
check('eigene Eingaben der offenen Liste bleiben, nur Leeres wird gefüllt', $v[110]['TemperatureID'] === 202 && $v[110]['HumidityID'] === 212 && $v[110]['Orientation'] === 'N' && $v[110]['Area'] == 12 && $v[110]['HeatingSurface'] === 2, json_encode($v[110]));
[$msg, $v2] = $suggest($mod(), json_encode(array_values($v)));
check('zweiter Lauf findet nichts mehr', str_starts_with($msg, 'ℹ️ Nichts einzutragen'), $msg);
$tree(); $GLOBALS['OBJ'][101]['info'] = 'Ausrichtung: 200°';
[$msg, $v] = $suggest($mod(), '[]');
check('Richtung der Etage (Info-Feld) gilt für Räume ohne eigene Angabe', $v[110]['Orientation'] === '200°' && $v[111]['Orientation'] === '180°');
$list = null; foreach (json_decode(file_get_contents($MODDIR . '/form.json'), true)['elements'] as $el) { foreach ($el['items'] ?? [] as $it) { if (($it['name'] ?? '') === 'RoomData') { $list = $it; } } }
$cols = array_column($list['columns'], null, 'name');
check('Liste: Kategorie-ID unsichtbar mit save:true, Anzeigespalten ohne edit, Eingaben mit edit', ($cols['CategoryID']['save'] ?? false) === true && ($cols['CategoryID']['visible'] ?? true) === false && !isset($cols['Raum']['edit']) && !isset($cols['Hinweis']['edit']) && !array_filter(['Zone', 'TemperatureID', 'HumidityID', 'Orientation', 'Area', 'Height', 'HeatingSurface'], fn($n) => !isset($cols[$n]['edit'])));
check('Fläche und Höhe mit zwei Nachkommastellen', ($cols['Area']['edit']['digits'] ?? 0) === 2 && ($cols['Height']['edit']['digits'] ?? 0) === 2);
check('Property RoomData ist registriert (Standard „[]“)', (function () { $m = new Raumstruktur(1); $m->Create(); return ($m->props['RoomData'] ?? null) === '[]'; })());

echo "Block 4  Außenbereiche\n";
$a = fn(string $n) => RAUMErkennung::istAussenbereich($n);
$ja = ['Balkon', 'Südbalkon', 'Balkon West', 'Terrasse', 'Dachterrasse', 'Loggia', 'Carport', 'Garten', 'Vorgarten', '101 Balkon', 'Garden', 'Patio'];
$nein = ['Wintergarten', 'Gartenhaus', 'Zimmer mit Balkon', 'Terrassenzimmer', 'Schuppen', 'Nebenraum', 'Garage', 'Flur', 'Kindergarten Gruppe'];
$falsch = array_merge(array_filter($ja, fn($n) => !$a($n)), array_filter($nein, fn($n) => $a($n)));
check('Außenbereich am Namen, nicht Wintergarten, Gartenhaus, Zimmer mit Balkon', !$falsch, implode(', ', $falsch));
check('Außenfühler: innen ungeeignet, im Außenbereich passend', $t('Außentemperatur') === null && RAUMErkennung::temperaturRang('Außentemperatur', '', '', true) === 1 && RAUMErkennung::temperaturRang('Temperatur', '~Temperature', 'Sensor Außen', true) === 2 && RAUMErkennung::feuchteRang('Luftfeuchtigkeit', '', 'Wetterstation Außen', true) === 1);
check('Sollwert, Boden, Pool bleiben auch außen ungeeignet', RAUMErkennung::temperaturRang('Solltemperatur', '', '', true) === null && RAUMErkennung::temperaturRang('Bodentemperatur', '', '', true) === null && RAUMErkennung::temperaturRang('Temperatur', '', 'Teich', true) === null && RAUMErkennung::feuchteRang('Bodenfeuchte', '', '', true) === null);
$garden = function () use ($tree) { $tree(); mkcat(114, 'Balkon', 101); mkinst(500, 'Sensor Außen', 114); mkvar(501, 'Außentemperatur', 500, 2, '~Temperature'); mkvar(502, 'Luftfeuchtigkeit', 500, 1); };
$row = ['CategoryID' => 114, 'Zone' => 2, 'TemperatureID' => 501, 'HumidityID' => 502, 'Orientation' => 'S', 'Area' => 6, 'Height' => 2.5, 'HeatingSurface' => 2];
$garden(); $r = $room($mod([$row]), 114);
check('Außenbereich: keine Raumwerte, Fühler als Außenwerte, keine Heizfläche/Höhe, Fläche und Richtung bleiben', $r['outdoor'] === true && $r['temperatureID'] === 0 && $r['humidityID'] === 0 && $r['outdoorTemperatureID'] === 501 && $r['outdoorHumidityID'] === 502 && $r['heightM'] === null && $r['heatingSurface'] === 'none' && $r['heated'] === false && $r['areaM2'] == 6 && $r['orientationDeg'] === [180], json_encode($r));
$r = $room($mod([['Zone' => 1] + $row]), 114);
check('Innenraum: outdoor false, Fühler als Raumwerte, Außenfelder 0', $r['outdoor'] === false && $r['temperatureID'] === 501 && $r['outdoorTemperatureID'] === 0 && $r['heatingSurface'] === 'radiator' && $r['heightM'] == 2.5);
check('Hinweis, dass Heizfläche und Höhe außen nicht weitergegeben werden', str_contains($rowsOf($mod([$row]))[114]['Hinweis'], 'werden nicht weitergegeben'));
$garden(); [$msg, $v] = $suggest($mod(), '[]');
check('Vorschlag: Balkon wird Außenbereich und bekommt seinen Außenfühler, andere bleiben ohne Angabe', $v[114]['Zone'] === 2 && $v[114]['TemperatureID'] === 501 && $v[114]['HumidityID'] === 502 && $v[114]['Hinweis'] === '🌡️ 1 · 💧 1' && $v[110]['Zone'] === 0 && str_starts_with($msg, '✅ Eingetragen: 1 Außenbereich(e),'), $msg . json_encode($v[114]));
$garden(); [$msg, $v] = $suggest($mod(), [['CategoryID' => 114, 'Zone' => 1]]);
check('eigene Wahl „Innenraum“ bleibt, dann auch kein Außenfühler', $v[114]['Zone'] === 1 && $v[114]['TemperatureID'] === 0, json_encode($v[114]));

echo "Block 5  Thermostate und weitere Fühler\n";
$th = fn(string $n, string $mo = '', array $v = []) => RAUMErkennung::istThermostat($n, $mo, $v);
check('Thermostat am Namen/Modul oder an der Soll-Temperatur', $th('Thermostat WC', 'CometWiFiThermostat') && $th('TRV Windfang', 'Matter Composite Device') && $th('Heating Control Bad', 'Heating Control') && $th('Bad', 'X', [['Soll-Temperatur', '']]) && $th('Bad', 'X', [['Target', '~Temperature.Room']]) && $th('Bad', 'X', [['Heating Setpoint', '']]));
$falsch = array_filter([['Backofen', 'MieleAtHomeDevice'], ['Klimaanlage', 'MideaAir'], ['WP/main/Room_Thermostat_Temp', 'MQTT Server Device'], ['Wohnen', 'CometWiFiRoomTile'], ['Thermostate', 'Dummy Module']], fn($x) => $th($x[0], $x[1], [['Soll-Temperatur', '~Temperature']]));
check('Haushaltsgerät, Klimaanlage, Wärmepumpe, Kachel, Dummy sind kein Raumthermostat', !$falsch, json_encode(array_values($falsch)));
check('Lichtschalter mit „Sollwert Helligkeit“ ist kein Thermostat', !$th('Dimmer', 'Z-Wave Module', [['Sollwert Helligkeit', '~Intensity.100']]));
$heat = function () use ($tree) { $tree(); mkinst(600, 'Thermostat Küche', 110, 'CometWiFiThermostat'); mkvar(601, 'Solltemperatur', 600, 2, '~Temperature'); mkinst(610, 'TRV extern', 300, 'Matter'); mkcat(120, 'Balkon', 101); mkinst(620, 'Thermostat Balkon', 120); $GLOBALS['OBJ'][212]['value'] = '41 %'; };
$full = function (array $props) use ($mod): Raumstruktur { $m = $mod($props['data'] ?? []); $m->props['RoomDevices'] = json_encode($props['found'] ?? []); $m->props['RoomManual'] = json_encode($props['own'] ?? []); return $m; };
$list = function (Raumstruktur $m, string $name): array { $find = function (array $els) use (&$find, $name) { foreach ($els as $e) { if (($e['name'] ?? '') === $name) { return $e; } if (isset($e['items']) && ($x = $find($e['items'])) !== null) { return $x; } } return null; }; return $find(json_decode($m->GetConfigurationForm(), true)['elements']); };
$heat(); $r = $room($full([]), 110);
check('ohne Bestätigung alle Listen leer, auch wenn Thermostate im Raum sind', $r['thermostatInstanceIDs'] === [] && $r['temperatureIDs'] === [] && $r['humidityIDs'] === [] && $r['outdoorTemperatureIDs'] === [] && $r['outdoorHumidityIDs'] === []);
$rows = array_values(array_filter($list($full([]), 'RoomDevices')['values'], fn($x) => $x['CategoryID'] === 110));
$keys = array_map(fn($x) => $x['Kind'] . ':' . $x['ObjectID'], $rows);
check('Fundliste: Thermostate zuerst, dann Fühler; nichts angekreuzt; Wert als Hinweis', in_array('3:600', $keys, true) && in_array('3:200', $keys, true) && in_array('1:211', $keys, true) && !in_array('3:210', $keys, true) && !in_array('3:220', $keys, true) && !array_filter($rows, fn($x) => $x['Use']) && array_column($rows, 'Hinweis', 'ObjectID')[212] === '41 %', json_encode($keys));
$props = ['data' => [['CategoryID' => 110, 'TemperatureID' => 211]], 'found' => [['CategoryID' => 110, 'Kind' => 3, 'ObjectID' => 600, 'Use' => true], ['CategoryID' => 110, 'Kind' => 1, 'ObjectID' => 202, 'Use' => true], ['CategoryID' => 110, 'Kind' => 3, 'ObjectID' => 200, 'Use' => false]],
    'own' => [['CategoryID' => 110, 'ThermostatID' => 610, 'TemperatureID' => 211, 'HumidityID' => 212], ['CategoryID' => 110, 'ThermostatID' => 600, 'TemperatureID' => 0, 'HumidityID' => 0]]];
$heat(); $r = $room($full($props), 110);
check('Angekreuztes und Eigenes im Vertrag, führender Fühler zuerst, ohne Doppelte', $r['thermostatInstanceIDs'] === [600, 610] && $r['temperatureIDs'] === [211, 202] && $r['temperatureID'] === 211 && $r['humidityIDs'] === [212] && $r['humidityID'] === 212, json_encode($r));
$l = $list($full($props), 'RoomDevices'); $v = array_filter($l['values'], fn($x) => $x['CategoryID'] === 110 && $x['Use']);
check('Haken bleiben in der Liste', count($v) === 2 && !array_filter($v, fn($x) => $x['ObjectID'] === 200));
$heat(); unset($GLOBALS['OBJ'][600], $GLOBALS['OBJ'][601]);
$m = $full($props); $r = $room($m, 110); $v = array_column(array_filter($list($m, 'RoomDevices')['values'], fn($x) => $x['Use']), null, 'ObjectID'); $note = $list($m, 'RoomDeviceNote');
check('gelöschtes Gerät: nicht im Vertrag, in der Liste benannt, Warnung sichtbar', $r['thermostatInstanceIDs'] === [610] && $v[600]['Hinweis'] === '⚠️ gibt es nicht mehr' && ($note['visible'] ?? false) === true && str_starts_with($note['caption'], '⚠️ 2 zugeordnete'), json_encode([$v[600] ?? null, $note]));
$heat(); $r = $room($full(['data' => [['CategoryID' => 120, 'Zone' => 2]], 'own' => [['CategoryID' => 120, 'ThermostatID' => 620, 'TemperatureID' => 202, 'HumidityID' => 0]]]), 120);
check('Außenbereich: keine Thermostate, Fühler nur in den Außenlisten', $r['thermostatInstanceIDs'] === [] && $r['temperatureIDs'] === [] && $r['outdoorTemperatureIDs'] === [202] && $r['outdoorTemperatureID'] === 202 && $r['temperatureID'] === 0, json_encode($r));
$heat(); $m = $full(['own' => [['CategoryID' => 0, 'ThermostatID' => 610]]]);
check('Zuordnung ohne Raum wird gemeldet', str_contains($list($m, 'RoomDeviceNote')['caption'], 'ohne Raum'));
$cm = $list($full([]), 'RoomManual'); $opt = $cm['columns'][0]['edit']['options'];
check('eigene Zuordnungen: Raumauswahl mit Etage, Liste lädt aus der Einstellung', $opt[0]['value'] === 0 && in_array(['caption' => 'Erdgeschoss › Küche', 'value' => 110], $opt, true) && !isset($cm['values']) && !isset($cm['loadValuesFromConfiguration']), json_encode($opt));
$cd = array_column($list($full([]), 'RoomDevices')['columns'], null, 'name');
check('Fundliste: Kennungen unsichtbar mit save:true', !array_filter(['CategoryID', 'Kind', 'ObjectID'], fn($n) => ($cd[$n]['save'] ?? false) !== true || ($cd[$n]['visible'] ?? true) !== false) && isset($cd['Use']['edit']));
check('Eigenschaften registriert', (function () { $m = new Raumstruktur(1); $m->Create(); return ($m->props['RoomDevices'] ?? null) === '[]' && ($m->props['RoomManual'] ?? null) === '[]'; })());

echo "\n" . ($FAIL === 0 ? "ALLES BESTANDEN ($PASS Prüfungen)\n" : "$FAIL FEHLSCHLÄGE, $PASS bestanden\n");
exit($FAIL === 0 ? 0 : 1);
