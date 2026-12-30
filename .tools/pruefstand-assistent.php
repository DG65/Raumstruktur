<?php
/**
 * pruefstand-assistent.php — Prüfstand des Einrichtungsassistenten (0.14), PHP-Seite.
 * Lauf: php .tools/pruefstand-assistent.php   (0 = alles bestanden)
 * Nicht prüfbar ohne Gerät: wie die Console die Seiten darstellt und die Felder übergibt.
 */
require_once __DIR__ . '/ips-stub.php';
require_once $MODDIR . '/module.php';

$FAIL = 0; $PASS = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $FAIL, $PASS;
    if ($ok) { $PASS++; echo "  ok    $name\n"; } else { $FAIL++; echo "  FEHL  $name" . ($detail !== '' ? "  [$detail]" : '') . "\n"; }
}
function fresh(): Raumstruktur { $m = new Raumstruktur(1); $m->Create(); return $m; }
function form(Raumstruktur $m): array { return json_decode($m->GetConfigurationForm(), true); }
function popup(array $f): ?array { return $f['actions'][0] ?? null; }
function names(array $f): array { return array_column($f['elements'], 'name'); }
function field(array $items, string $name): ?array { foreach ($items as $i) { if (($i['name'] ?? '') === $name) { return $i; } } return null; }
function update(Raumstruktur $m, string $name, string $param) { $v = null; foreach ($m->fieldUpdates as $u) { if ($u[0] === $name && $u[1] === $param) { $v = $u[2]; } } return $v; }
function categories(): int { return count(array_filter($GLOBALS['OBJ'], static fn($o) => $o['type'] === 0)); }

$GLOBALS['RAUM_LANG'] = 'en';
mkcat(100, 'Sonstiges');

echo "Block 1  Verfügbarkeit\n";
$GLOBALS['KERNEL'] = '9.0';
$m = fresh(); $f = form($m);
check('vor 9.1 weder Knopf noch Popup', popup($f) === null && !in_array('AssistantButton', names($f), true));
$GLOBALS['KERNEL'] = '10.0';
$m = fresh(); $f = form($m);
check('ab 9.1: Knopf da, frische Instanz öffnet den Assistenten selbst', in_array('AssistantButton', names($f), true) && popup($f)['visible'] === true);
$m->props['RootCategoryID'] = 100;
check('eingerichtete Instanz: Popup bleibt zu', popup(form($m))['visible'] === false);
$pages = popup($f)['popup']['pages'];
check('vier Seiten in fester Folge', array_column($pages, 'name') === ['house', 'floors', 'rooms', 'done']);
$m->AssistantOpen();
check('Knopf öffnet ab Seite 1', update($m, 'AssistantPopup', 'popup.initialPage') === 'house' && update($m, 'AssistantPopup', 'visible') === true);

echo "Block 2  Skripte passen zu Funktionen und Feldern\n";
$scripts = [];
foreach ($pages as $p) {
    foreach (['validate', 'onConfirm', 'items'] as $k) {
        if (isset($p[$k]) && is_string($p[$k])) { $scripts[] = $p[$k]; }
    }
}
$bad = [];
foreach ($scripts as $s) {
    preg_match('/RAUM_(\w+)\((.*)\)/', $s, $x);
    if (!method_exists('Raumstruktur', $x[1])) { $bad[] = $x[1]; continue; }
    $given = count(preg_split('/,(?![^(]*\))/', preg_replace('/,\s*true$/', '', $x[2])));
    $r = new ReflectionMethod('Raumstruktur', $x[1]);
    if ($given !== $r->getNumberOfParameters() + 1 || $r->getNumberOfRequiredParameters() !== $r->getNumberOfParameters()) { $bad[] = $s; }
}
check('jeder Aufruf hat genau die Parameter der Funktion', $bad === [] && count($scripts) === 8, json_encode($bad) . count($scripts));

function floorList(Raumstruktur $m): array { return field(json_decode($m->AssistantFloorsPage(), true), 'AssFloors'); }
function roomList(Raumstruktur $m): array { return field(json_decode($m->AssistantRoomsPage(), true), 'AssRooms'); }
/** Haken in der Raumtabelle setzen: [Raumname => Spalte] */
function tick(array $rows, array $set): array { foreach ($rows as &$r) { foreach ((array) ($set[$r['Name']] ?? []) as $col) { $r[$col] = true; } } return $rows; }
function captions(array $list): array { return array_column($list['columns'], 'caption', 'name'); }
function rows(Raumstruktur $m): array { return json_decode(update($m, 'Levels', 'values'), true); }

echo "Block 3  Neues Haus: nur ankreuzen\n";
$GLOBALS['OBJ'] = [];
$m = fresh();
check('nichts gewählt (0 oder 1) und kein Name: Weiter gesperrt', $m->AssistantCheckHouse(0, ' ') !== '' && $m->AssistantCheckHouse(1, '') !== '');
check('Name genügt', $m->AssistantCheckHouse(1, 'Zuhause') === '');
$m->AssistantKeepHouse(1, 'Zuhause');
$floors = floorList($m)['values'];
check('vier gängige Etagen, Erdgeschoss vorangekreuzt', array_column($floors, 'IsLevel', 'Name') === ['Basement' => false, 'Ground floor' => true, 'Upper floor' => false, 'Attic' => false]);
$floors[2]['IsLevel'] = true;
$m->AssistantKeepFloors($floors);
$list = roomList($m);
check('je angekreuzte Etage eine Spalte, dazu „ohne Etage“', captions($list) === ['Name' => 'Room', 'F0' => 'Ground floor', 'F1' => 'Upper floor', 'X' => 'Without floor'], json_encode(captions($list)));
check('nichts vorangekreuzt', array_sum(array_map(fn($r) => (int) $r['F0'] + (int) $r['F1'] + (int) $r['X'], $list['values'])) === 0);
$values = tick($list['values'], ['Kitchen' => 'F0', 'Bathroom' => ['F0', 'F1'], 'Garden' => 'X']);
$values[] = ['Name' => ' Children 2 ', 'F0' => false, 'F1' => true, 'X' => false];
$m->AssistantKeepRooms($values);
check('Auswahl und eigene Zeile bleiben beim Zurückgehen', array_column(roomList($m)['values'], 'F1', 'Name')['Children 2'] === true);
$summary = $m->AssistantSummaryPage();
check('Zusammenfassung nennt Neues, legt aber nichts an', str_contains($summary, 'Floors: Ground floor, Upper floor') && str_contains($summary, 'New room: Upper floor \/ Bathroom') && categories() === 0, $summary);
$msg = $m->AssistantApply();
$root = update($m, 'RootCategoryID', 'value');
check('OK legt Haus, 2 Etagen und 5 Räume an', categories() === 8 && str_contains($msg, '8'), categories() . ' ' . $msg);
$flags = array_column(rows($m), 'IsLevel', 'Name');
check('Formular bekommt die Wurzel und die angekreuzten Etagen', IPS_GetName($root) === 'Zuhause' && $flags === ['Ground floor' => true, 'Upper floor' => true, 'Garden' => false], json_encode($flags));
check('Zeilen der Etagenliste sind vollständig', array_keys(rows($m)[0]) === ['IsLevel', 'CategoryID', 'Name', 'Kinder']);
check('keine Eigenschaft selbst geschrieben', ($m->props['RootCategoryID'] ?? 0) === 0);
$m->AssistantApply();
check('zweiter Durchlauf legt nichts doppelt an', categories() === 8);

echo "Block 4  Vorhandene Struktur\n";
$GLOBALS['OBJ'] = [];
mkcat(100, 'Haus'); mkcat(110, 'Keller', 100); mkcat(111, 'Werkstatt', 110); mkcat(120, 'EG', 100); mkcat(121, '101 Kitchen', 120); mkcat(130, 'Garten', 100);
$m = fresh(); $m->AssistantKeepHouse(100, '');
$floors = floorList($m)['values'];
check('Vorhandenes mit Etagen-Vorschlag, fehlende Etagen ohne Haken, keine zweite Keller/EG-Zeile', array_column($floors, 'IsLevel', 'Name') === ['Keller' => true, 'EG' => true, 'Garten' => false, 'Upper floor' => false, 'Attic' => false], json_encode($floors));
$m->AssistantKeepFloors($floors);
$list = roomList($m);
$byName = array_column($list['values'], null, 'Name');
check('vorhandener Raum mit Nummer ist angekreuzt', $byName['Kitchen']['F1'] === true && $byName['Kitchen']['F0'] === false);
check('übriges Vorhandenes wird genannt', str_contains($m->AssistantRoomsPage(), 'Keller \/ Werkstatt') && str_contains($m->AssistantRoomsPage(), 'Garten'));
$m->AssistantKeepRooms(tick($list['values'], ['Bathroom' => 'F1']));
$before = categories();
$m->AssistantApply();
$flags = array_column(rows($m), 'IsLevel', 'Name');
check('nur der neue Raum kommt dazu', categories() === $before + 1, (string) (categories() - $before));
check('Haken landen im Formular', $flags === ['Keller' => true, 'EG' => true, 'Garten' => false], json_encode($flags));
check('vorhandene Kategorien bleiben unverändert', IPS_GetName(121) === '101 Kitchen' && ($GLOBALS['OBJ'][120]['ident'] ?? '') === '');
$floors[0]['IsLevel'] = false;
$m->AssistantKeepFloors($floors);
check('abgewählte Etage: keine Spalte, ihr Haken geht als „nein“ ins Formular', captions(roomList($m))['F0'] === 'EG' && ($m->AssistantApply() !== '') && array_column(rows($m), 'IsLevel', 'Name')['Keller'] === false);

echo "Block 5  Umbenanntes bleibt\n";
$GLOBALS['OBJ'] = [];
mkcat(100, 'Haus');
$m = fresh(); $m->AssistantKeepHouse(100, ''); $m->AssistantKeepFloors([]); $m->AssistantKeepRooms([['Name' => 'Küche', 'X' => true]]); $m->AssistantApply();
$room = IPS_GetChildrenIDs(100)[0];
IPS_SetName($room, 'Kochen');
$m->AssistantKeepRooms([['Name' => 'Küche', 'X' => true]]); $m->AssistantApply();
check('am Ident wiedererkannt, Name unangetastet, nichts doppelt', IPS_GetName($room) === 'Kochen' && count(IPS_GetChildrenIDs(100)) === 1);
$m->props['RootCategoryID'] = 100;
$m->BuildSkeleton(true, [], [['Label' => 'Küche', 'LevelLabel' => '']]);
check('auch „Struktur anlegen“ benennt nicht zurück', IPS_GetName($room) === 'Kochen');

echo "Block 6  Kachel\n";
define('INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN', 2);
check('ab 9.1 auch im Vollbild', fresh()->visuType === 2);

echo "\n" . ($FAIL === 0 ? "ALLES BESTANDEN ($PASS Prüfungen)\n" : "$FAIL FEHLSCHLÄGE, $PASS bestanden\n");
exit($FAIL === 0 ? 0 : 1);
