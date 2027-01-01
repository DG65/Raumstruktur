<?php
/**
 * kachel-vorschau.php — zeigt die Zuordnungs-Kachel im Browser, mit dem echten Modul und einem
 * erfundenen Haus (keine Verbindung zu einem Symcon). Nur zum Entwickeln.
 * Start: php -S 127.0.0.1:8765 .tools/kachel-vorschau.php   (Zurücksetzen: http://127.0.0.1:8765/?reset)
 */
if (PHP_SAPI !== 'cli-server') {
    exit("Start: php -S 127.0.0.1:8765 .tools/kachel-vorschau.php\n");
}
putenv('RAUM_LANG=de');
require_once __DIR__ . '/ips-stub.php';
require_once $MODDIR . '/module.php';
$GLOBALS['RAUM_LANG'] = 'de';

mkcat(100, 'Haus'); mkcat(110, 'Erdgeschoss', 100); mkcat(120, 'Obergeschoss', 100);
foreach ([111 => 'Wohnen', 112 => 'Küche', 113 => 'Flur', 114 => 'HWR'] as $id => $name) { mkcat($id, $name, 110); }
foreach ([121 => 'Schlafen', 122 => 'Bad', 123 => 'Büro', 124 => 'Kind'] as $id => $name) { mkcat($id, $name, 120); }
mkcat(200, 'Geräte');
$i = 500;
foreach (['Stehlampe', 'Stehlampe Büro', 'Deckenlicht Küche', 'Waschmaschine', 'Geschirrspüler', 'Geschirrspüler', 'Fernseher', 'Thermostat Bad', 'Thermostat Wohnen', 'Rollladen Schlafen', 'Fensterkontakt Kind', 'Toaster Küche', 'Kasten A', 'Kasten B', 'Sensor Flur', 'Drucker Büro', 'Batteriespeicher', 'Kamera Hof'] as $name) {
    $module = $name === 'Geschirrspüler' ? ($i % 2 ? 'Zigbee2MQTT Device' : 'MieleAtHomeDevice') : 'Z-Wave Module';
    mkinst(++$i, $name, 200, $module); mkvar($i + 100, 'Status', $i, 0);
}

$m = new Raumstruktur(1); $m->Create();
$m->props['RootCategoryID'] = 100;
$m->props['Levels'] = json_encode([['CategoryID' => 110, 'Name' => 'Erdgeschoss', 'IsLevel' => true], ['CategoryID' => 120, 'Name' => 'Obergeschoss', 'IsLevel' => true]]);
$GLOBALS['NEXT_ID'] = 2000;
// erfundenes Beispiel-Logo
$m->props['Logo'] = base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="150" height="40"><path d="M4 22 20 6l16 16v14H4z" fill="#0277bd"/><text x="44" y="27" font-family="sans-serif" font-size="18" fill="#222">Haus Muster</text></svg>');

$state = sys_get_temp_dir() . '/raum-kachel-vorschau.json';
if (isset($_GET['reset'])) { @unlink($state); }
if (is_file($state)) {
    $saved      = json_decode(file_get_contents($state), true);
    $m->attrs   = array_merge($m->attrs, $saved['attrs']);
    $GLOBALS['OBJ'] = $saved['objects'];
    $GLOBALS['NEXT_ID'] = $saved['next'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $m->RequestAction('tile', (string) file_get_contents('php://input'));
    file_put_contents($state, json_encode(['attrs' => $m->attrs, 'objects' => $GLOBALS['OBJ'], 'next' => $GLOBALS['NEXT_ID']]));
    header('Content-Type: application/json');
    echo end($m->visuValues);
    return;
}
header('Content-Type: text/html; charset=utf-8');
echo '<!DOCTYPE html><meta charset="utf-8"><title>Kachel-Vorschau</title>'
    . '<script>function requestAction(ident, value) { fetch("/", { method: "POST", body: value }).then(function (r) { return r.text(); }).then(function (t) { if (t) { handleMessage(t); } }); }</script>'
    . $m->GetVisualizationTile();
