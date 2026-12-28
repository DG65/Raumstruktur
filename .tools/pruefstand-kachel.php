<?php
/**
 * pruefstand-kachel.php — Prüfstand der Zuordnungs-Kachel (0.12), PHP-Seite.
 * Lauf: php .tools/pruefstand-kachel.php   (0 = alles bestanden)
 */
require_once __DIR__ . '/ips-stub.php';
require_once $MODDIR . '/module.php';

$FAIL = 0; $PASS = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $FAIL, $PASS;
    if ($ok) { $PASS++; echo "  ok    $name\n"; } else { $FAIL++; echo "  FEHL  $name" . ($detail !== '' ? "  [$detail]" : '') . "\n"; }
}

mkcat(100, 'Haus'); mkcat(110, 'Erdgeschoss', 100); mkcat(111, 'Wohnen', 110); mkcat(112, 'Küche', 110);
mkcat(200, 'Geräte');
mkinst(501, 'Stehlampe', 200, 'ShellyDevice'); mkvar(601, 'Status', 501, 0);
mklink(701, 'Stehlampe', 111, 501);
mkinst(502, 'Kasten</script>', 200, 'Unbekannt'); mkvar(602, 'Status', 502, 0);
mkinst(503, 'Pumpe', 200, 'MQTT Server Device'); mkvar(603, 'Value', 503); $GLOBALS['OBJ'][503]['topic'] = 'WP/main/Pump';
mkinst(504, 'Ziel', 200, 'MQTT Server Device'); mkvar(604, 'Value', 504); $GLOBALS['OBJ'][504]['topic'] = 'WP/main/Target';
$objects = $GLOBALS['OBJ'];

$m = new Raumstruktur(1); $m->Create();
$m->props['RootCategoryID'] = 100;
$m->props['Levels'] = json_encode([['CategoryID' => 110, 'Name' => 'Erdgeschoss', 'IsLevel' => true]]);
function payload(Raumstruktur $m): array { return json_decode(end($m->visuValues), true); }
function device(array $p, int $id): ?array { foreach ($p['devices'] as $d) { if ($d['i'] === $id) { return $d; } } return null; }
function send(Raumstruktur $m, array $a): array { $m->RequestAction('tile', json_encode($a)); return payload($m); }
function saved(Raumstruktur $m): array { return json_decode($m->attrs['Assignments'], true); }

echo "Block 1  Kachel laden\n";
check('die Instanz meldet eine eigene Kachel an', $m->visuType === 1);
$html = $m->GetVisualizationTile();
check('HTML mit Startdaten', str_contains($html, 'function handleMessage') && str_contains($html, '<script>handleMessage({'));
check('Gerätenamen brechen nicht aus dem Skript aus', substr_count($html, '</script>') === 2);
check('beim Laden werden MQTT-Topics nicht abgefragt', $m->attrs['MqttSingle'] === '');

echo "Block 2  Zuordnen\n";
$p = send($m, ['a' => 'refresh']);
check('nach dem Aktualisieren sind Einzelwerte draußen', device($p, 503) === null && $p['refresh'] === false);
check('Räume, Gewerke und Vorschlag', count($p['rooms']) === 2 && count($p['trades']) === count(RAUMInventur::GEWERKE) && device($p, 501)['r'] === 111 && device($p, 501)['s'] === 's');
$p = send($m, ['a' => 'room', 'ids' => [501], 'v' => 112]);
check('Ziehen in einen Raum bestätigt und behält das Gewerk', saved($m)[501] === ['room' => 112, 'trade' => 'light'] && device($p, 501)['s'] === 'c' && $p['undo'] === true);
$p = send($m, ['a' => 'trade', 'ids' => [501, 502], 'v' => 'sockets']);
check('mehrere Karten in ein Gewerk', saved($m)[501] === ['room' => 112, 'trade' => 'sockets'] && saved($m)[502] === ['room' => 0, 'trade' => 'sockets']);
$p = send($m, ['a' => 'undo']);
check('Rückgängig stellt den Stand davor her', saved($m) === [501 => ['room' => 112, 'trade' => 'light']] && $p['undo'] === false);
send($m, ['a' => 'reset', 'ids' => [501]]);
check('Bestätigung aufheben', saved($m) === []);
send($m, ['a' => 'confirm', 'ids' => [501, 502]]);
check('Bestätigen nimmt nur echte Vorschläge', array_keys(saved($m)) === [501]);

echo "Block 3  Ungültiges\n";
$before = saved($m);
send($m, ['a' => 'room', 'ids' => [501], 'v' => 200]);
send($m, ['a' => 'trade', 'ids' => [501], 'v' => 'unsinn']);
send($m, ['a' => 'room', 'ids' => [100, 701, 99999], 'v' => 111]);
send($m, ['a' => 'delete', 'ids' => [501]]);
check('fremde Räume, Gewerke, Objekte und Aktionen werden verworfen', saved($m) === $before);
$thrown = false;
try { $m->RequestAction('x', 1); } catch (Exception $e) { $thrown = true; }
check('unbekannter Ident wird abgelehnt', $thrown);
check('an den Objekten ändert die Kachel nichts', $GLOBALS['OBJ'] === $objects);

echo "\n" . ($FAIL === 0 ? "ALLES BESTANDEN ($PASS Prüfungen)" : "$FAIL FEHLGESCHLAGEN, $PASS bestanden") . "\n";
exit($FAIL === 0 ? 0 : 1);
