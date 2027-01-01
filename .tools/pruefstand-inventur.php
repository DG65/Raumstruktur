<?php
/**
 * pruefstand-inventur.php — Prüfstand der Inventur (0.10): Regeln (RAUMInventur) und Zusammenspiel im Modul.
 * Lauf: php .tools/pruefstand-inventur.php   (0 = alles bestanden)
 */
require_once __DIR__ . '/ips-stub.php';
require_once $MODDIR . '/module.php';

$FAIL = 0; $PASS = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $FAIL, $PASS;
    if ($ok) { $PASS++; echo "  ok    $name\n"; } else { $FAIL++; echo "  FEHL  $name" . ($detail !== '' ? "  [$detail]" : '') . "\n"; }
}

echo "Block 1  Raum aus dem Namen\n";
$rooms = [];
foreach ([1 => ['Wohnen', 'Erdgeschoss'], 2 => ['Kind I', 'Obergeschoss'], 3 => ['Kind II', 'Obergeschoss'], 4 => ['Küche', 'Erdgeschoss'], 5 => ['Treppe', 'Erdgeschoss'], 6 => ['Treppe', 'Obergeschoss'], 7 => ['Balkon', 'Obergeschoss'], 8 => ['Essen', 'Erdgeschoss'], 9 => ['Heizen', 'Erdgeschoss']] as $id => [$l, $e]) {
    $rooms[$id] = ['label' => $l, 'level' => $e];
}
$r = fn(string $t) => RAUMInventur::raeumeImText($t, $rooms);
check('„Thermostat Wohnzimmer“ → Wohnen', $r('Thermostat Wohnzimmer') === [1]);
check('„Kind 2 Balkontüre“ → Kind II, nicht Balkon und nicht Kind I', $r('Kind 2 Balkontüre') === [3]);
check('„Jalousie-Kind-2“ → Kind II', $r('Jalousie-Kind-2') === [3]);
check('„HomePod Kind I“ → Kind I', $r('HomePod Kind I') === [2]);
check('„HomePod Kueche“ → Küche', $r('HomePod Kueche') === [4]);
check('„Anwesenheitssensor Esszimmer“ → Essen', $r('Anwesenheitssensor Esszimmer') === [8]);
check('„Toaster“, „Messen“, „Heizung“ treffen keinen Raum', $r('Toaster') === [] && $r('Messen') === [] && $r('Licht Heizung') === []);
check('gleicher Raumname auf zwei Etagen bleibt mehrdeutig', $r('Sensor Treppe') === [5, 6]);
check('Etagenkürzel entscheidet', $r('Licht Treppe OG') === [6]);
check('zwei verschiedene Räume bleiben mehrdeutig', count($r('Flur Küche Wohnen')) === 2);

echo "Block 2  Art und Gewerk\n";
$einzel = RAUMInventur::mqttEinzelwerte([1 => 'WP/main/Temp', 2 => 'WP/main/Flow', 3 => 'WP/online', 4 => 'cmnd/plug1/POWER', 5 => 'cmnd/plug2/POWER', 6 => 'klingel', 7 => 'WB1/energie', 8 => 'WB1/status', 9 => '']);
check('MQTT: viele Werte eines Zweigs sind Einzelwerte, auch ein Status darüber', isset($einzel[1], $einzel[2], $einzel[3], $einzel[7], $einzel[8], $einzel[9]));
check('MQTT: allein in seinem Zweig = eigenes Gerät', !isset($einzel[4]) && !isset($einzel[5]) && !isset($einzel[6]));
check('MQTT: Einzelwert ist Datenpunkt, sonst Gerät', RAUMInventur::art('MQTT Server Device', true) === 'datapoint' && RAUMInventur::art('MQTT Client Device') === 'device');
check('Teilfunktionen einer Kamera sind keine eigenen Geräte', RAUMInventur::art('ONVIF Events') === 'helper' && RAUMInventur::art('ONVIF Media Stream') === 'device');
check('Datenpunkte, Anzeigen, Hilfsinstanzen werden erkannt', RAUMInventur::art('ModBus Address') === 'datapoint' && RAUMInventur::art('TileVisu Wallbox Kachel') === 'view' && RAUMInventur::art('Dummy Module') === 'helper' && RAUMInventur::art('Z-Wave Module') === 'device');
$g = fn(string $m, string $n, array $k = []) => RAUMInventur::gewerk($m, $n, $k);
check('Modul geht vor: CometWiFi → Heizung', $g('CometWiFiThermostat', 'Wohnen links', ['Lichter']) === 'heating');
check('was an der Steckdose hängt, zählt: Waschmaschine, Fernseher, Stehlampe', $g('Z-Wave Module', 'Waschmaschine', ['Steckdosen']) === 'appliance' && $g('Z-Wave Module', 'Fernseher', ['Steckdosen']) === 'media' && $g('ShellyDevice', 'Stehlampe', ['Steckdosen']) === 'light');
check('Steckdose ohne erkennbares Gerät bleibt Steckdose', $g('Z-Wave Module', 'IT Nebenraum', ['Steckdosen']) === 'sockets' && $g('ShellyDevice', '3D-Drucker', ['Steckdosen']) === 'sockets');
check('andere Ablage geht vor dem Namen', $g('Z-Wave Module', 'Waschmaschine', ['Zähler']) === 'energy');
check('englische Namen und Kategorien', $g('X', 'Dishwasher', ['Sockets']) === 'appliance' && $g('X', 'Kitchen', ['Lights']) === 'light' && $g('X', 'Outdoor temperature', []) === 'climate' && $g('X', 'Front door', []) === 'security');
check('„Hauswirtschaft“ meint den Raum HWR', RAUMInventur::raeumeImText('TRV Hauswirtschaft', [1 => ['label' => 'HWR', 'level' => '']]) === [1]);
check('nächste Kategorie zuerst', $g('Z-Wave Module', 'x', ['Licht', 'Sensoren']) === 'light');
check('Name, wenn die Ablage nichts sagt', $g('Matter Composite Device', 'WC Fenster', ['Sonstiges']) === 'security' && $g('ShellyDevice', 'Temperatur Esszimmer', ['Sensoren']) === 'climate');
check('Werkzeugmodule: System und Verwaltung, Brücken und Versand: nicht anzeigen', $g('Zeitmaschine', 'Zeitmaschine', []) === 'system' && $g('Raumstruktur', 'x', []) === 'system' && $g('SMTP', 'Mail', []) === 'none');
check('nichts erkennbar: kein Vorschlag', $g('Unbekannt', 'Kasten', []) === '');
check('jeder vorgeschlagene Schlüssel hat eine Beschriftung', array_reduce(['Licht', 'Steckdosen', 'Jalousie', 'Kontakte', 'Heizung', 'Zähler', 'Haushalt', 'Garten', 'Stereo', 'Wallbox', 'Klima'], fn($c, $k) => $c && isset(RAUMInventur::GEWERKE[RAUMInventur::gewerk('Unbekannt', 'x', [$k])]), true));

echo "Block 3  Liste im Modul\n";
mkcat(100, 'Haus'); mkcat(110, 'Erdgeschoss', 100); mkcat(111, 'Wohnen', 110); mkcat(112, 'Küche', 110);
mkcat(200, 'Geräte'); mkcat(210, 'Steckdosen', 200); mkcat(300, 'Test Kacheln', 200);
mkinst(501, 'Toaster', 210, 'Zigbee2MQTT Device'); mkvar(601, 'Status', 501, 0); $GLOBALS['OBJ'][601]['updated'] = mktime(12, 0, 0, 12, 1, 2026);
mkinst(508, 'Toaster', 200, 'MieleAtHomeDevice'); mkvar(608, 'Status', 508, 0);
mkinst(502, 'Stehlampe', 210, 'ShellyDevice'); mkvar(602, 'Status', 502, 0);
mklink(701, 'Stehlampe', 111, 502);
mkinst(503, 'Pumpenstatus', 200, 'MQTT Server Device'); mkvar(603, 'Value', 503); $GLOBALS['OBJ'][503]['topic'] = 'WP/main/Pump';
mkinst(509, 'Zieltemperatur', 200, 'MQTT Server Device'); mkvar(609, 'Value', 509); $GLOBALS['OBJ'][509]['topic'] = 'WP/main/Target';
mkinst(504, 'Hilfe', 200, 'Dummy Module'); mkvar(604, 'x', 504);
mkinst(505, 'Leer', 200, 'ShellyDevice');
mkinst(506, 'Wohnzimmer Kachel', 200, 'TileVisu Button Tile'); mkvar(606, 'x', 506);
mkinst(507, 'Thermostat Küche', 300, 'CometWiFiThermostat'); mkvar(607, 'x', 507);

$new = function (): Raumstruktur {
    $m = new Raumstruktur(1); $m->Create();
    $m->props['RootCategoryID'] = 100;
    $m->props['Levels'] = json_encode([['CategoryID' => 110, 'Name' => 'Erdgeschoss', 'IsLevel' => true]]);
    return $m;
};
$list = function (Raumstruktur $m): array {
    $find = function ($n) use (&$find) {
        if (!is_array($n)) { return null; }
        if (($n['name'] ?? '') === 'Inventory') { return $n; }
        foreach ($n as $v) { if ($x = $find($v)) { return $x; } }
        return null;
    };
    return $find(json_decode($m->GetConfigurationForm(), true));
};
$byId = fn(array $rows) => array_column($rows, null, 'ObjectID');

$m = $new();
$l = $list($m); $rows = $byId($l['values']);
check('nur Geräte in der Liste (Datenpunkt, Hilfsinstanz, Kachel, leer fehlen)', !array_diff([501, 502, 507, 508], array_keys($rows)) && count($rows) === 4, implode(',', array_keys($rows)));
check('Verknüpfung im Raum ergibt den Raum', $rows[502]['Room'] === 111 && $rows[502]['Trade'] === 'light');
check('ohne Raumhinweis bleibt der Raum offen', $rows[501]['Room'] === 0 && $rows[501]['Trade'] === 'appliance');
check('letzter Wert: Datum, sonst Strich', $rows[501]['Last'] === date('d.m.Y H:i', mktime(12, 0, 0, 12, 1, 2026)) && $rows[502]['Last'] === '–', $rows[501]['Last']);
check('gleicher Name wird genannt', str_contains($rows[502]['Grund'], 'gleicher Name auch als: MieleAtHomeDevice') === false && str_contains($rows[501]['Grund'], 'gleicher Name auch als: MieleAtHomeDevice'), $rows[501]['Grund']);
check('Testobjekt bekommt keinen Vorschlag', $rows[507]['Room'] === 0 && $rows[507]['Trade'] === '' && $rows[507]['Status'] === '❔ offen');
$roomCol = null; foreach ($l['columns'] as $c) { if ($c['name'] === 'Room') { $roomCol = $c; } }
$roomForm = null; foreach ($l['form'] as $c) { if ($c['name'] === 'Room') { $roomForm = $c; } }
check('Raumauswahl in Spalte und Fenster gleich, mit Etage', $roomCol['edit']['options'] == $roomForm['options'] && in_array('Erdgeschoss › Küche', array_column($roomForm['options'], 'caption'), true));

$m->SetInventoryAssignment(501, 112, 'appliance');
$rows = $byId($list($m)['values']);
check('Ändern speichert sofort und gilt als bestätigt', $rows[501]['Room'] === 112 && $rows[501]['Trade'] === 'appliance' && $rows[501]['Status'] === '✅ bestätigt');
$m->SetInventoryAssignment(501, 112, 'gibtsnicht');
check('unbekanntes Gewerk wird nicht gespeichert', json_decode($m->attrs['Assignments'], true)[501]['trade'] === '');
$m->SetInventoryAssignment(501, 0, '');
check('beides offen nimmt die Bestätigung zurück', !isset(json_decode($m->attrs['Assignments'], true)[501]));
$msg = $m->ConfirmInventorySuggestions();
$a = json_decode($m->attrs['Assignments'], true);
check('Sammelbestätigung nimmt nur Vorschläge mit Raum und Gewerk', array_keys($a) === [502] && str_contains($msg, '2 ohne Raum oder Gewerk bleiben Vorschläge'), $msg);
$rows = $byId($list($m)['values']);
check('unvollständiger Vorschlag ist als solcher erkennbar', $rows[501]['Status'] === '💡 Vorschlag ohne Raum', $rows[501]['Status']);
$m->SetInventoryAssignment(501, 0, 'appliance');
$rows = $byId($list($m)['values']);
check('bestätigt ohne Raum wird markiert und gemeldet', $rows[501]['Status'] === '⚠️ Raum fehlt' && str_contains(json_encode($m->fieldUpdates, JSON_UNESCAPED_UNICODE), 'fehlt ein Raum oder ein Gewerk'), $rows[501]['Status']);
$m->SetInventoryAssignment(501, -1, '');
check('bestätigt ohne Gewerk wird markiert', $byId($list($m)['values'])[501]['Status'] === '⚠️ Gewerk fehlt');
$m->SetInventoryAssignment(501, 0, RAUMInventur::KEIN_GEWERK);
check('„nicht anzeigen“ braucht keinen Raum', $byId($list($m)['values'])[501]['Status'] === '✅ bestätigt');
$m->ResetInventoryAssignments();
check('Zurücksetzen leert die Bestätigungen', $m->attrs['Assignments'] === '{}');
check('der Objektbaum bleibt unverändert', IPS_GetParent(501) === 210 && IPS_GetName(501) === 'Toaster');

echo "Block 3b Gewerke im Vertrag (1.6)\n";
$contract = fn() => json_decode($m->GetStructure(), true);
$roomOf = fn(array $s, int $cid) => array_values(array_filter($s['rooms'], fn($r) => $r['categoryID'] === $cid))[0];
$s = $contract();
check('ohne Bestätigung keine Gewerke-Geräte, aber alle Gewerke', $roomOf($s, 111)['tradeDevices'] === [] && $s['centralDevices'] === [] && count($s['trades']) === count(RAUMInventur::GEWERKE) && $s['trades'][0]['key'] === 'light' && $s['trades'][0]['own'] === false);
$m->SetInventoryAssignment(501, 112, 'appliance');
$m->SetInventoryAssignment(508, -1, 'appliance');
$m->SetInventoryAssignment(502, 111, 'light');
$m->SetInventoryAssignment(507, 112, RAUMInventur::KEIN_GEWERK);
$s = $contract();
check('Geräte je Raum mit Gewerk, „nicht anzeigen“ fehlt', $roomOf($s, 112)['tradeDevices'] === [['instanceID' => 501, 'trade' => 'appliance', 'subTrade' => '']] && $roomOf($s, 111)['tradeDevices'] === [['instanceID' => 502, 'trade' => 'light', 'subTrade' => '']]);
check('zentrale Geräte stehen eigens', $s['centralDevices'] === [['instanceID' => 508, 'trade' => 'appliance', 'subTrade' => '']]);
check('deviceInstanceIDs bleibt wie bisher (nur Verknüpftes)', $roomOf($s, 112)['deviceInstanceIDs'] === [] && $roomOf($s, 111)['deviceInstanceIDs'] === [502]);
$m->attrs['LastStructureHash'] = ''; $contract(); $hash = $m->attrs['LastStructureHash'];
$m->SetInventoryAssignment(501, 112, 'sockets'); $contract();
check('geändertes Gewerk zählt als Änderung', $m->attrs['LastStructureHash'] !== $hash);
$m->attrs['Assignments'] = json_encode([99999 => ['room' => 111, 'trade' => 'light'], 501 => ['room' => 111, 'trade' => 'own7']]);
check('gelöschte Geräte und unbekannte Gewerke fehlen', $roomOf($contract(), 111)['tradeDevices'] === []);
$m->ResetInventoryAssignments();

echo "Block 3b ganzes Geschoss\n";
$floors = [110 => 'Erdgeschoss', 120 => '1. Obergeschoss'];
$f = fn(string $t) => RAUMInventur::etagenImText($t, $floors);
check('Etage aus Name und Kurzform', $f('Jalousien EG') === [110] && $f('Rauchmelder 1. OG') === [120] && $f('Zentraltaster Erdgeschoss') === [110] && $f('Toaster') === [] && count($f('EG / 1 OG')) === 2);
$keep = $GLOBALS['OBJ'];
mkinst(590, 'Zentraltaster EG', 200, 'ShellyDevice'); mkvar(690, 'Status', 590, 0);
mkinst(591, 'Hauptschalter', 200, 'ShellyDevice'); mkvar(691, 'Status', 591, 0);
mklink(790, 'Hauptschalter', 110, 591);
$rows = $byId($list($m)['values']);
check('Vorschlag „ganzes Geschoss“ aus dem Namen und aus der Ablage in der Etage', $rows[590]['Room'] === 110 && $rows[591]['Room'] === 110, json_encode([$rows[590], $rows[591]]));
$m->SetInventoryAssignment(590, 110, 'light');
$rows = $byId($list($m)['values']);
check('Zuordnung zum Geschoss ist vollständig', $rows[590]['Status'] === $byId($list($m)['values'])[590]['Status'] && !str_contains($rows[590]['Status'], '⚠️'), $rows[590]['Status']);
$s = $contract();
$level = array_values(array_filter($s['levels'], fn($l) => $l['categoryID'] === 110))[0];
check('Vertrag: Gerät steht bei der Etage, nicht bei Räumen oder zentral', $level['tradeDevices'] === [['instanceID' => 590, 'trade' => 'light', 'subTrade' => '']] && $s['centralDevices'] === [] && array_sum(array_map(fn($r) => count($r['tradeDevices']), $s['rooms'])) === 0, json_encode($level));
$m->ResetInventoryAssignments();
$GLOBALS['OBJ'] = $keep;

echo "Block 3c Gewerk System und Verwaltung\n";
$keep = $GLOBALS['OBJ'];
mkinst(1, 'DG65-Toolkit Raumstruktur', 200, 'Raumstruktur');
mkinst(592, 'Zeitmaschine', 200, 'Zeitmaschine');
$rows = $byId($list($m)['values']);
check('Werkzeuge und das Modul selbst: System und Verwaltung, ohne Raum, auch ohne Variablen', ($rows[1]['Trade'] ?? '') === 'system' && $rows[1]['Room'] === -1 && ($rows[592]['Trade'] ?? '') === 'system' && $rows[592]['Room'] === -1 && $rows[1]['Status'] === '💡 Vorschlag', json_encode([$rows[1] ?? null, $rows[592] ?? null], JSON_UNESCAPED_UNICODE));
mklink(792, 'Kachel', 110, 1);
check('eine Ablage in der Etage geht vor', $byId($list($m)['values'])[1]['Room'] === 110);
$GLOBALS['OBJ'] = $keep;

echo "Block 3d Untergewerke\n";
$u = fn(string $g, string $m, string $n) => RAUMInventur::untergewerk($g, $m, $n);
check('Vorschlag aus dem Namen vor dem Gerätetyp', $u('energy', 'MeterHubVirtual', 'Speicher Keller') === 'storage' && $u('energy', 'MeterHubVirtual', 'Netzzähler') === 'grid' && $u('energy', 'ShellyDevice', 'PV Dach') === 'generation' && $u('energy', 'MeterHubVirtual', 'EG') === 'metering' && $u('energy', 'Tibber', 'Preise') === 'grid');
check('Heizung und Sicherheit', $u('heating', 'CometWiFiThermostat', 'Bad') === 'room' && $u('heating', 'HeishaMon', 'Panasonic') === 'source' && $u('security', 'ONVIF Digital', 'Hof') === 'cameras' && $u('security', 'ShellyDevice', 'Rauchmelder Flur') === 'alarm' && $u('security', 'ShellyDevice', 'Fensterkontakt') === '');
$g2 = fn(string $n) => RAUMInventur::gewerk('ShellyDevice', $n, []);
check('Energiegeräte auch am Namen, Sensorbatterie und Solarleuchte nicht', $g2('Batteriespeicher') === 'energy' && $g2('Wechselrichter Dach') === 'energy' && $g2('Batterie Fensterkontakt') === 'security' && $g2('Solarleuchte') === 'light');
check('ohne zweite Ebene kein Untergewerk', $u('light', 'ShellyDevice', 'Netz Lampe') === '' && $u('energy', 'Szenario', 'Netzteil') === '');
$keep = $GLOBALS['OBJ'];
mkinst(593, 'Batterie', 200, 'ShellyDevice'); mkvar(693, 'x', 593);
mkinst(594, 'Energiezähler Speicher', 200, 'MeterHubVirtual'); mkvar(694, 'x', 594);
$l = $list($m); $rows = $byId($l['values']);
check('Liste schlägt das Untergewerk vor, die Auswahl nennt beide Ebenen', $rows[594]['Trade'] === 'energy.storage' && in_array(['caption' => 'Energie › Speicher', 'value' => 'energy.storage'], array_values(array_filter($l['columns'], fn($c) => $c['name'] === 'Trade'))[0]['edit']['options'], false), json_encode($rows[594], JSON_UNESCAPED_UNICODE));
$m->SetInventoryAssignment(593, -1, 'energy.storage');
$m->SetInventoryAssignment(594, 112, 'energy.gibtsnicht');
$s = $contract();
check('Vertrag trennt Gewerk und Untergewerk', $s['centralDevices'] === [['instanceID' => 593, 'trade' => 'energy', 'subTrade' => 'storage']] && json_decode($m->attrs['Assignments'], true)[594]['trade'] === '');
$energy = array_values(array_filter($s['trades'], fn($t) => $t['key'] === 'energy'))[0];
check('Vertrag nennt die Untergewerke je Gewerk', array_column($energy['subTrades'], 'key') === ['grid', 'generation', 'storage', 'metering'] && $s['trades'][0]['subTrades'] === []);
$m->ResetInventoryAssignments();
$GLOBALS['OBJ'] = $keep;

echo "Block 4  leeres System (Modul als erstes installiert)\n";
$m = new Raumstruktur(1); $m->Create();
$rows = $byId($list($m)['values']);
check('ohne Wurzelkategorie: Geräte stehen mit Gewerk da, Raum offen', isset($rows[501]) && $rows[501]['Room'] === 0 && $rows[501]['Trade'] === 'appliance');
$saved = $GLOBALS['OBJ']; $GLOBALS['OBJ'] = [];
check('ganz ohne Objekte öffnet das Formular', $list($m)['values'] === []);
$GLOBALS['OBJ'] = $saved;

echo "\n" . ($FAIL === 0 ? "ALLES BESTANDEN ($PASS Prüfungen)\n" : "$FAIL FEHLSCHLÄGE, $PASS bestanden\n");
exit($FAIL === 0 ? 0 : 1);
