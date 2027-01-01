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
send($m, ['a' => 'reset', 'ids' => [501]]);
mkinst(505, 'Deckenlampe', 200, 'ShellyDevice'); mkvar(605, 'Status', 505, 0);
$p = send($m, ['a' => 'confirm', 'ids' => [501, 505]]);
check('Vorschlag ohne Raum bleibt stehen und wird gemeldet', array_keys(saved($m)) === [501] && device($p, 505)['s'] === 's' && device($p, 505)['x'] === 'r' && str_contains($p['message'], '1 ohne Raum oder Gewerk'), $p['message']);
$p = send($m, ['a' => 'trade', 'ids' => [505], 'v' => 'light']);
check('Ziehen ohne Raum speichert, markiert und warnt', saved($m)[505]['room'] === 0 && device($p, 505)['x'] === 'r' && str_contains($p['message'], 'fehlt ein Raum'), $p['message']);
$p = send($m, ['a' => 'room', 'ids' => [505], 'v' => -1]);
check('„kein Raum (zentral)“ ist vollständig', !isset(device($p, 505)['x']) && $p['message'] === '');
unset($GLOBALS['OBJ'][505], $GLOBALS['OBJ'][605]);
send($m, ['a' => 'reset', 'ids' => [505]]);
$m->attrs['Assignments'] = json_encode([501 => ['room' => 112, 'trade' => 'light']]);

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

echo "Block 4  Eigene Räume und Gewerke\n";
send($m, ['a' => 'reset', 'ids' => [501]]);
$p = send($m, ['a' => 'addRoom', 'name' => '  Werkstatt ', 'level' => 110]);
$room = array_values(array_filter($p['rooms'], fn($r) => $r['label'] === 'Werkstatt'))[0] ?? null;
check('Raum unter der Etage angelegt', $room !== null && IPS_GetParent($room['id']) === 110 && $p['done'] === true && $p['undo'] === true);
$p = send($m, ['a' => 'addRoom', 'name' => 'werkstatt', 'level' => 110]);
check('gleicher Name wird nicht doppelt angelegt', $p['done'] === false && count($p['rooms']) === 3 && $p['message'] !== '');
check('fremde Etage und leerer Name werden abgelehnt', send($m, ['a' => 'addRoom', 'name' => 'X', 'level' => 200])['done'] === false && send($m, ['a' => 'addRoom', 'name' => ' ', 'level' => 110])['done'] === false);
send($m, ['a' => 'addRoom', 'name' => 'Schuppen', 'level' => 0]);
$p = send($m, ['a' => 'undo']);
check('Rückgängig entfernt den leeren neuen Raum', count($p['rooms']) === 3);
send($m, ['a' => 'addRoom', 'name' => 'Lager', 'level' => 110]);
$lager = array_values(array_filter(payload($m)['rooms'], fn($r) => $r['label'] === 'Lager'))[0]['id'];
$m->attrs['Assignments'] = json_encode([501 => ['room' => $lager, 'trade' => '']]);
$p = send($m, ['a' => 'undo']);
check('ein benutzter Raum bleibt', IPS_ObjectExists($lager) && $p['message'] !== '');
$m->attrs['Assignments'] = '{}';

$p = send($m, ['a' => 'addTrade', 'name' => 'Aquarium']);
$own = array_values(array_filter($p['trades'], fn($t) => !empty($t['own'])));
check('eigenes Gewerk ergänzt', count($own) === 1 && $own[0]['label'] === 'Aquarium');
check('doppelt (auch gegen mitgelieferte) abgelehnt', send($m, ['a' => 'addTrade', 'name' => 'aquarium'])['done'] === false && send($m, ['a' => 'addTrade', 'name' => 'Licht'])['done'] === false && send($m, ['a' => 'addTrade', 'name' => 'Lighting'])['done'] === false);
mkinst(505, 'Pumpe Aquarium', 200, 'ShellyDevice'); mkvar(605, 'Status', 505, 0);
$p = send($m, ['a' => 'trade', 'ids' => [501], 'v' => $own[0]['key']]);
check('Zuordnen zum eigenen Gewerk und Vorschlag aus dem Namen', saved($m)[501]['trade'] === $own[0]['key'] && device($p, 505)['t'] === $own[0]['key']);
$m->PreviewViews(false, true, 0); $m->BuildViews(false, true, 0);
$names = array_column(array_filter($GLOBALS['OBJ'], fn($o) => $o['type'] === OBJECTTYPE_CATEGORY), 'name');
check('die Gewerkeansicht kennt das eigene Gewerk', in_array('Aquarium', $names, true));
$m->RemoveViews();
$p = send($m, ['a' => 'removeTrade', 'key' => $own[0]['key']]);
check('Entfernen gibt die Geräte frei', array_filter($p['trades'], fn($t) => !empty($t['own'])) === [] && saved($m)[501] === ['room' => 111, 'trade' => '']);
check('Schlüssel wird nicht wiederverwendet', send($m, ['a' => 'addTrade', 'name' => 'Pool']) && array_column(payload($m)['trades'], 'key', 'label')['Pool'] !== $own[0]['key']);
check('mitgelieferte Gewerke lassen sich nicht entfernen', str_contains($m->RemoveTrade('light'), '⛔'));

echo "Block 4b Gleichnamige Karten\n";
mkcat(210, 'Test Kacheln', 200);
mkinst(520, 'Alarm', 0, 'OpenHomeAlarm'); mkvar(620, 'Status', 520, 0);
mkinst(521, 'Alarm', 210, 'OpenHomeAlarm'); mkvar(621, 'Status', 521, 0);
mkinst(522, 'Bewegung', 210, 'ShellyDevice'); mkvar(622, 'Status', 522, 0);
mkinst(523, 'Bewegung', 210, 'ShellyDevice'); mkvar(623, 'Status', 523, 0);
mkinst(524, 'Einzeln', 210, 'ShellyDevice'); mkvar(624, 'Status', 524, 0);
$p = send($m, ['a' => 'refresh']);
check('gleicher Name: der Ordner steht dabei', device($p, 520)['f'] === 'oberste Ebene' && device($p, 521)['f'] === 'Geräte \\ Test Kacheln', json_encode([device($p, 520), device($p, 521)]));
check('gleicher Ordner: die Objekt-ID trennt, gemeinsame Oberordner fallen weg', device($p, 522)['f'] === 'Test Kacheln · #522' && device($p, 523)['f'] === 'Test Kacheln · #523', json_encode([device($p, 522), device($p, 523)]));
check('eindeutiger Name bekommt keinen Ordner', !isset(device($p, 524)['f']));

echo "Block 4c ganzes Geschoss\n";
$m->attrs['Assignments'] = '{}';
$p = send($m, ['a' => 'room', 'ids' => [501], 'v' => 110]);
check('Karte auf das Geschoss: bestätigt und vollständig', saved($m)[501]['room'] === 110 && device($p, 501)['s'] === 'c' && !isset(device($p, 501)['x']) && $p['message'] === '');
check('die Kachel kennt den Namen des Geschossfelds', $p['levels'][0]['title'] === 'Erdgeschoss (ganzes Geschoss)' && $p['text']['wholeFloor'] === 'ganzes Geschoss', json_encode($p['levels']));
$m->attrs['Assignments'] = '{}';

echo "Block 5  Eigenes Logo\n";
function tileLogo(Raumstruktur $m): array
{
    preg_match('#<script>handleMessage\((.*)\);</script>$#s', $m->GetVisualizationTile(), $hit);
    return json_decode($hit[1], true);
}
function warning(Raumstruktur $m): bool
{
    foreach (json_decode($m->GetConfigurationForm(), true)['elements'] as $panel) {
        foreach ($panel['items'] ?? [] as $item) {
            if (($item['name'] ?? '') === 'LogoWarning') { return $item['visible']; }
        }
    }
    return false;
}
check('ohne Auswahl kein Logo und keine Warnung', tileLogo($m)['logo'] === '' && !warning($m));
foreach (['image/png' => "\x89PNG\r\n\x1a\nxx", 'image/jpeg' => "\xFF\xD8\xFFxx", 'image/gif' => 'GIF89axx', 'image/svg+xml' => "\xEF\xBB\xBF<?xml version=\"1.0\"?>\n<svg></svg>"] as $type => $bytes) {
    $m->props['Logo'] = base64_encode($bytes);
    check("Logo $type in der Kachel", tileLogo($m)['logo'] === "data:$type;base64," . base64_encode($bytes) && !warning($m), tileLogo($m)['logo']);
}
$m->props['Logo'] = base64_encode('%PDF-1.7 <svg>');
check('andere Datei: kein Logo, Warnung im Formular', tileLogo($m)['logo'] === '' && warning($m));
$m->props['Logo'] = base64_encode("\x89PNG\r\n\x1a\n" . str_repeat('x', 307200));
check('zu große Datei: kein Logo, Warnung im Formular', tileLogo($m)['logo'] === '' && warning($m));
$m->props['Logo'] = base64_encode('<svg></svg>'); $m->props['LogoPlate'] = false;
$m->ApplyChanges();
check('Übernehmen schickt das Logo an offene Kacheln', payload($m) === ['logo' => 'data:image/svg+xml;base64,' . base64_encode('<svg></svg>'), 'logoPlate' => false]);

echo "Block Untergewerke\n";
$p = send($m, ['a' => 'refresh']);
$energy = array_values(array_filter($p['trades'], fn($t) => $t['key'] === 'energy'))[0];
check('Kachel kennt die Untergewerke', array_column($energy['subs'], 'key') === ['energy.grid', 'energy.generation', 'energy.storage', 'energy.metering'] && !isset($p['trades'][0]['subs']));
$p = send($m, ['a' => 'trade', 'ids' => [501], 'v' => 'energy.storage']);
$unknown = send($m, ['a' => 'trade', 'ids' => [501], 'v' => 'light.storage']);
check('Ziehen auf ein Untergewerk speichert beides, Unbekanntes nicht', device($p, 501)['t'] === 'energy.storage' && device($unknown, 501)['t'] === 'energy.storage', device($p, 501)['t'] . ' / ' . device($unknown, 501)['t']);

echo "\n" . ($FAIL === 0 ? "ALLES BESTANDEN ($PASS Prüfungen)" : "$FAIL FEHLGESCHLAGEN, $PASS bestanden") . "\n";
exit($FAIL === 0 ? 0 : 1);
