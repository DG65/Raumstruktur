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
check('drei Seiten in fester Folge', array_column($pages, 'name') === ['house', 'rooms', 'done']);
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
check('jeder Aufruf hat genau die Parameter der Funktion', $bad === [] && count($scripts) === 6, json_encode($bad) . count($scripts));

echo "Block 3  Neues Haus aus Textzeilen\n";
$GLOBALS['OBJ'] = [];
$m = fresh();
check('nichts gewählt (0 oder 1) und kein Name: Weiter gesperrt', $m->AssistantCheckHouse(0, ' ') !== '' && $m->AssistantCheckHouse(1, '') !== '');
check('Name genügt', $m->AssistantCheckHouse(1, 'Zuhause') === '');
$m->AssistantKeepHouse(1, 'Zuhause');
$items = json_decode($m->AssistantRoomsPage(), true);
check('ohne Kategorien: Liste unsichtbar, aber vorhanden', field($items, 'AssFloors')['visible'] === false && field($items, 'AssText') !== null);
$m->AssistantKeepRooms([], "Erdgeschoss: Küche, Wohnzimmer , Küche\r\nObergeschoss: Bad; Schlafen\nGarten\n\n");
$summary = $m->AssistantSummaryPage();
check('Zusammenfassung nennt Neues, legt aber nichts an', str_contains($summary, 'New floor: Erdgeschoss') && str_contains($summary, 'New room: Obergeschoss \/ Bad') && categories() === 0, $summary);
$msg = $m->AssistantApply();
$root = update($m, 'RootCategoryID', 'value');
check('OK legt Haus, 2 Etagen und 5 Räume an', categories() === 8 && str_contains($msg, '8'), categories() . ' ' . $msg);
$rows = json_decode(update($m, 'Levels', 'values'), true);
$flags = array_column($rows, 'IsLevel', 'Name');
check('Formular bekommt die Wurzel und die angekreuzten Etagen', IPS_GetName($root) === 'Zuhause' && $flags === ['Erdgeschoss' => true, 'Obergeschoss' => true, 'Garten' => false], json_encode($flags));
check('Zeilen der Etagenliste sind vollständig', array_keys($rows[0]) === ['IsLevel', 'CategoryID', 'Name', 'Kinder']);
check('keine Eigenschaft selbst geschrieben', ($m->props['RootCategoryID'] ?? 0) === 0);
$m->AssistantApply();
check('zweiter Durchlauf legt nichts doppelt an', categories() === 8);

echo "Block 4  Vorhandene Struktur\n";
$GLOBALS['OBJ'] = [];
mkcat(100, 'Haus'); mkcat(110, 'Keller', 100); mkcat(111, 'Werkstatt', 110); mkcat(120, 'EG', 100); mkcat(130, 'Garten', 100);
$m = fresh(); $m->AssistantKeepHouse(100, '');
$items = json_decode($m->AssistantRoomsPage(), true);
$list = field($items, 'AssFloors');
check('vorhandene Kategorien mit Etagen-Vorschlag', $list['visible'] === true && array_column($list['values'], 'IsLevel', 'Name') === ['Keller' => true, 'EG' => true, 'Garten' => false]);
$values = $list['values']; $values[0]['IsLevel'] = false;
$m->AssistantKeepRooms($values, 'EG: Küche');
check('eigene Haken bleiben beim Zurückgehen', field(json_decode($m->AssistantRoomsPage(), true), 'AssFloors')['values'][0]['IsLevel'] === false);
$before = categories();
$m->AssistantApply();
$flags = array_column(json_decode(update($m, 'Levels', 'values'), true), 'IsLevel', 'Name');
check('nur der neue Raum kommt dazu', categories() === $before + 1);
check('Haken landen im Formular', $flags === ['Keller' => false, 'EG' => true, 'Garten' => false], json_encode($flags));
check('vorhandene Kategorien bleiben unverändert', IPS_GetName(120) === 'EG' && ($GLOBALS['OBJ'][120]['ident'] ?? '') === '');

echo "Block 5  Umbenanntes bleibt\n";
$GLOBALS['OBJ'] = [];
mkcat(100, 'Haus');
$m = fresh(); $m->AssistantKeepHouse(100, ''); $m->AssistantKeepRooms([], 'Küche'); $m->AssistantApply();
$room = IPS_GetChildrenIDs(100)[0];
IPS_SetName($room, '101 Küche');
$m->AssistantKeepRooms([], 'Küche'); $m->AssistantApply();
check('am Ident wiedererkannt, Name unangetastet, nichts doppelt', IPS_GetName($room) === '101 Küche' && count(IPS_GetChildrenIDs(100)) === 1);
$m->props['RootCategoryID'] = 100;
$m->BuildSkeleton(true, [], [['Label' => 'Küche', 'LevelLabel' => '']]);
check('auch „Struktur anlegen“ benennt nicht zurück', IPS_GetName($room) === '101 Küche');

echo "Block 6  Kachel\n";
define('INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN', 2);
check('ab 9.1 auch im Vollbild', fresh()->visuType === 2);

echo "\n" . ($FAIL === 0 ? "ALLES BESTANDEN ($PASS Prüfungen)\n" : "$FAIL FEHLSCHLÄGE, $PASS bestanden\n");
exit($FAIL === 0 ? 0 : 1);
