<?php
/**
 * pruefstand-originale.php — Prüfstand „Originale einsortieren“ (0.15): Regeln (RAUMOrdnung),
 * Vorschlag, Simulation, Ausführen, Rückgängig und selbstständiges Einsortieren.
 * Lauf: php .tools/pruefstand-originale.php   (0 = alles bestanden)
 */
require_once __DIR__ . '/ips-stub.php';
require_once $MODDIR . '/module.php';

$FAIL = 0; $PASS = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $FAIL, $PASS;
    if ($ok) { $PASS++; echo "  ok    $name\n"; } else { $FAIL++; echo "  FEHL  $name" . ($detail !== '' ? "  [$detail]" : '') . "\n"; }
}

echo "Block 1  Regeln\n";
$i = fn(string $m, bool $v = false, int $t = 3) => RAUMOrdnung::instanz($t, $m, $v);
check('Gerät nach Technik', $i('Z-Wave Module', true) === ['ordner' => 'devices', 'technik' => 'Z-Wave'] && $i('ShellyDevice') === ['ordner' => 'devices', 'technik' => 'Shelly'] && $i('ModBus Address', true)['technik'] === 'Modbus');
check('unbekannte Technik an einer Anbindung: Modulname', $i('FooBar Device', true) === ['ordner' => 'devices', 'technik' => 'FooBar Device']);
check('Modul ohne Anbindung: Module und Dienste', $i('Zeitmaschine') === ['ordner' => 'services', 'technik' => '']);
check('Kacheln', $i('TileVisu Wallbox Kachel')['ordner'] === 'tiles' && $i('CometWiFiRoomTile')['ordner'] === 'tiles' && $i('StromGedacht Widget')['ordner'] === 'tiles');
check('Anbindungen, Kern und Dummy bleiben', $i('Client Socket', false, 1) === null && $i('Z-Wave Gateway', false, 2) === null && $i('Archive Control', false, 0) === null && $i('IPSView', false, 6) === null && $i('Dummy Module') === null);
check('Skriptarten', RAUMOrdnung::skript(0)['ordner'] === 'php' && RAUMOrdnung::skript(1)['ordner'] === 'flow' && RAUMOrdnung::skript(2)['ordner'] === 'logic' && RAUMOrdnung::skript(9) === null);
check('nur Diagramme und IPSView', RAUMOrdnung::medium(4, 'media/1.chart')['ordner'] === 'charts' && RAUMOrdnung::medium(0, 'media/2.ipsView')['ordner'] === 'views' && RAUMOrdnung::medium(0, 'media/3.ipsTemplate')['ordner'] === 'templates' && RAUMOrdnung::medium(0, 'media/4.ipsViewMeta') === null && RAUMOrdnung::medium(1, 'a.jpg') === null && RAUMOrdnung::medium(5, 'a.pdf') === null);
check('Pfad der Ordner', RAUMOrdnung::pfad('views') === ['visu', 'ipsview', 'views']);
check('Suche nach Namen erkannt', RAUMOrdnung::suchtNachNamen('$x = IPS_GetObjectIDByName("Lampe", 0);', 'Lampe') && RAUMOrdnung::suchtNachNamen("IPS_GetScriptIDByName('Lampe', 0);", 'Lampe') && !RAUMOrdnung::suchtNachNamen('IPS_GetObjectIDByName("Lampen", 0);', 'Lampe') && !RAUMOrdnung::suchtNachNamen('echo "Lampe";', 'Lampe'));
check('eigener Platz erkannt', RAUMOrdnung::nutztEigenenPlatz('$p = IPS_GetParent($_IPS[\'SELF\']);') && !RAUMOrdnung::nutztEigenenPlatz('echo $_IPS["SELF"];'));

echo "Block 2  Vorschlag und Simulation\n";
mkcat(100, 'Haus'); mkcat(110, 'Wohnen', 100); mkcat(300, 'Altes'); mkcat(400, 'Geräte'); mkcat(410, 'Z-Wave', 400);
mkinst(411, 'Schon da', 410, 'Z-Wave Module');
mkinst(501, 'Stehlampe', 0, 'Z-Wave Module'); mkvar(601, 'Status', 501, 0); mkscript(602, 'Aktion', 501, 0);
mkinst(502, 'Zeitmaschine', 0, 'Zeitmaschine');
mkinst(503, 'Socket', 0, 'Client Socket'); $GLOBALS['OBJ'][503]['moduletype'] = 1;
mkinst(504, 'Gemerkt', 0, 'ShellyDevice'); $GLOBALS['OBJ'][504]['ident'] = 'x';
mkscript(505, 'Kaffee', 0, 1);
mkscript(506, 'Gesucht', 0, 0);
mkscript(507, 'Sucher', 0, 0, '$a = IPS_GetScriptIDByName("Gesucht", 0);');
mkscript(508, 'Nachbar', 0, 0, '$p = IPS_GetParent($_IPS["SELF"]);');
mkmedia(509, 'Verbrauch', 0, 4, 'media/509.chart');
mkmedia(510, 'Foto', 0, 1, 'media/510.jpg');
mkinst(511, 'Pumpe', 300, 'ShellyDevice');
mkinst(512, 'Fühler', 110, 'ShellyDevice');

$m = new Raumstruktur(1); $m->Create(); $m->props['RootCategoryID'] = 100;
$field = function (Raumstruktur $m, string $name): array {
    foreach (array_reverse($m->fieldUpdates) as [$f, $p, $v]) { if ($f === $name && $p === 'values') { return json_decode($v, true); } }
    return [];
};
$byName = fn(array $rows) => array_column($rows, null, 'Name');
$msg  = $m->SortSuggest(0, true, '[]');
$list = $byName($field($m, 'SortList'));
check('lose Objekte erkannt, Anbindung, Ident und Foto nicht', array_keys($list) === array_keys($list) && isset($list['Stehlampe'], $list['Zeitmaschine'], $list['Kaffee'], $list['Verbrauch']) && !isset($list['Socket']) && !isset($list['Gemerkt']) && !isset($list['Foto']), implode(',', array_keys($list)));
check('was zu einer Instanz gehört oder in Ordnern liegt, bleibt außen vor', !isset($list['Aktion']) && !isset($list['Status']) && !isset($list['Pumpe']) && !isset($list['Fühler']));
check('Ziel steht dabei', $list['Stehlampe']['Nach'] === 'Geräte › Z-Wave' && $list['Kaffee']['Nach'] === 'Steuerungen › Ablaufpläne' && $list['Verbrauch']['Nach'] === 'Visualisierung › Diagramme' && $list['Zeitmaschine']['Nach'] === 'Module und Dienste');
check('Riskantes ist nicht angehakt', $list['Gesucht']['Anwenden'] === false && $list['Nachbar']['Anwenden'] === false && $list['Stehlampe']['Anwenden'] === true && str_contains($list['Gesucht']['Hinweis'], 'Namen') && str_contains($msg, 'nichts'));
$tree = $field($m, 'SortTree');
$names = array_column($tree, 'Name');
$ids = array_column($tree, null, 'id');
check('Baum: Eltern stehen vor den Kindern, IDs ab 1', $tree !== [] && !array_filter($tree, fn($r) => $r['parent'] !== 0 && ($r['parent'] >= $r['id'] || !isset($ids[$r['parent']]))) && $tree[0]['id'] === 1);
check('Simulation zeigt Vorhandenes und Neues mit Anzahl', in_array('Geräte (2)', $names, true) && in_array('Z-Wave (2)', $names, true) && in_array('Schon da', $names, true) && str_contains($byName($tree)['Stehlampe']['Info'], 'oberste Ebene'));
check('Liegenbleibendes wird gezeigt', in_array('Bleibt liegen', $names, true) && in_array('Socket', $names, true) && in_array('Foto', $names, true));
$before = $GLOBALS['OBJ'];
check('Vorschlag und Simulation ändern nichts', $GLOBALS['OBJ'] === $before && IPS_GetParent(501) === 0);

echo "Block 3  Ausführen nur nach Simulation\n";
$tick = function (array $names) use (&$list): array {
    $out = [];
    foreach ($list as $row) { $row['Anwenden'] = in_array($row['Name'], $names, true); $out[] = $row; }
    return $out;
};
check('ohne Haken passiert nichts', str_contains($m->SortExecute(0, true, '[]', $tick([])), 'Nichts'));
check('andere Auswahl als simuliert wird abgelehnt', str_contains($m->SortExecute(0, true, '[]', $tick(['Stehlampe'])), '⛔') && IPS_GetParent(501) === 0);
$m->SortSimulate(0, true, '[]', $tick(['Stehlampe', 'Kaffee', 'Verbrauch']));
$msg = $m->SortExecute(0, true, '[]', $tick(['Stehlampe', 'Kaffee', 'Verbrauch']));
$find = function (string $name, int $parent = 0): int { foreach (IPS_GetChildrenIDs($parent) as $c) { if (IPS_GetName($c) === $name) { return $c; } } return 0; };
check('in vorhandene Ordner und neue', IPS_GetParent(501) === 410 && IPS_GetParent(505) === $find('Ablaufpläne', $find('Steuerungen')) && IPS_GetParent(509) === $find('Diagramme', $find('Visualisierung')) && str_contains($msg, '3'), $msg);
check('nur das Angehakte', IPS_GetParent(502) === 0 && IPS_GetParent(506) === 0 && IPS_GetParent(601) === 501 && IPS_GetParent(602) === 501);
$m->SortSuggest(0, true, '[]');
$list = $byName($field($m, 'SortList'));
check('Abgewähltes wird nicht wieder angehakt', $list['Zeitmaschine']['Anwenden'] === false && !isset($list['Stehlampe']));

echo "Block 4  Rückgängig\n";
$msg = $m->SortUndo();
check('alles zurück, neue leere Ordner weg, vorhandene bleiben', IPS_GetParent(501) === 0 && IPS_GetParent(505) === 0 && IPS_GetParent(509) === 0 && $find('Steuerungen') === 0 && $find('Visualisierung') === 0 && IPS_ObjectExists(410) && str_contains($msg, '3'), $msg);
check('ein zweites Mal gibt es nichts', str_contains($m->SortUndo(), 'nichts'));
$m->SortSuggest(0, true, '[]');
$list = $byName($field($m, 'SortList'));
check('Zurückgenommenes ist nicht angehakt', $list['Stehlampe']['Anwenden'] === false);

echo "Block 5  Gewählte Ordner und Räume\n";
$sources = json_encode([['CategoryID' => 300], ['CategoryID' => 110]]);
$m->SortSuggest(0, true, $sources);
$list = $byName($field($m, 'SortList'));
check('gewählte Ordner werden mit geprüft', isset($list['Pumpe'], $list['Fühler']) && str_contains($list['Fühler']['Hinweis'], 'Raum'));
$m->SortSimulate(0, true, $sources, $tick(['Fühler', 'Pumpe']));
$m->SortExecute(0, true, $sources, $tick(['Fühler', 'Pumpe']));
$links = array_values(array_filter(IPS_GetChildrenIDs(110), fn($c) => IPS_GetObject($c)['ObjectType'] === OBJECTTYPE_LINK));
check('im Raum bleibt eine Verknüpfung, sonst nicht', count($links) === 1 && IPS_GetLink($links[0])['TargetID'] === 512 && IPS_GetName($links[0]) === 'Fühler' && IPS_GetChildrenIDs(300) === []);
check('der Raum kennt das Gerät weiter', json_decode($m->GetStructure(), true)['rooms'][0]['deviceInstanceIDs'] === [512]);
IPS_SetParent(511, 300);
$msg = $m->SortUndo();
check('von Hand Verschobenes bleibt, der Rest kommt samt Verknüpfung zurück', IPS_GetParent(511) === 300 && IPS_GetParent(512) === 110 && !IPS_ObjectExists($links[0]), $msg);

$m->SortSuggest(0, false, $sources);
$list = $byName($field($m, 'SortList'));
check('ohne oberste Ebene nur die gewählten Ordner', array_keys($list) !== [] && !isset($list['Zeitmaschine'], $list['Stehlampe']) && !array_diff(array_keys($list), ['Pumpe', 'Fühler']), implode(',', array_keys($list)));

echo "Block 6  Selbstständig\n";
$m = new Raumstruktur(1); $m->Create(); $m->props['RootCategoryID'] = 100;
check('ab Werk aus', $m->AutoSort() === '' && $m->timers['AutoSort'] === 0);
$m->props['AutoSort'] = true; $m->ApplyChanges();
check('eingeschaltet läuft der Zeitgeber, wartet aber auf eine Ausführung', $m->timers['AutoSort'] === 3600000 && str_contains($m->AutoSort(), 'wartet') && IPS_GetParent(501) === 0);
$m->SortSuggest(0, true, '[]');
$list = $byName($field($m, 'SortList'));
$m->SortSimulate(0, true, '[]', $tick(['Kaffee']));
$m->SortExecute(0, true, '[]', $tick(['Kaffee']));
mkinst(520, 'Neue Lampe', 0, 'Z-Wave Module');
mkscript(521, 'Neu und gesucht', 0, 0);
mkscript(522, 'Sucher 2', 0, 0, 'IPS_GetScriptIDByName("Neu und gesucht", 0);');
$m->AutoSort();
check('beim ersten Lauf bleibt Neues noch liegen', IPS_GetParent(520) === 0 && $m->logs === []);
$m->AutoSort();
check('beim zweiten Lauf einsortiert und protokolliert', IPS_GetParent(520) === 410 && count($m->logs) === 1);
check('früher Abgewähltes und Riskantes bleibt liegen', IPS_GetParent(501) === 0 && IPS_GetParent(502) === 0 && IPS_GetParent(521) === 0);
$m->SortUndo();
$m->AutoSort(); $m->AutoSort();
check('Zurückgenommenes wird nicht erneut verschoben', IPS_GetParent(520) === 0);
check('Ordnung innerhalb der Räume wird abgelehnt', str_contains($m->SortSuggest(110, true, '[]'), '⛔'));
mkscript(530, 'Plan', 0, 1, json_encode(['code' => 'IPS_GetObjectIDByName("Verbrauch", 0);']));
$m->SortSuggest(0, true, '[]');
check('Namenssuche auch in Ablaufplänen erkannt', $byName($field($m, 'SortList'))['Verbrauch']['Anwenden'] === false);
$m->props['SortRootID'] = 300;
check('andere Einstellungen: wartet wieder', str_contains($m->AutoSort(), 'wartet'));
check('das Formular öffnet mit Zustand', str_contains($m->GetConfigurationForm(), 'PanelOriginale'));

echo "Block 7  die eigene Instanz\n";
mkinst(1, 'DG65-Toolkit Raumstruktur', 0, 'Raumstruktur');
$m = new Raumstruktur(1); $m->Create(); $m->props['RootCategoryID'] = 100;
$m->SortSuggest(0, true, '[]');
$own = $byName($field($m, 'SortList'))['DG65-Toolkit Raumstruktur'] ?? null;
check('das Modul sortiert sich selbst ein wie jedes andere', $own !== null && $own['Nach'] === 'Module und Dienste', json_encode($own, JSON_UNESCAPED_UNICODE));

echo "\n" . ($FAIL === 0 ? "ALLES BESTANDEN ($PASS Prüfungen)\n" : "$FAIL FEHLSCHLÄGE, $PASS bestanden\n");
exit($FAIL === 0 ? 0 : 1);
