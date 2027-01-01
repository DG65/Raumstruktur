<?php
/**
 * pruefstand-ansichten.php — Prüfstand der Ansichten aus Verknüpfungen (0.11).
 * Lauf: php .tools/pruefstand-ansichten.php   (0 = alles bestanden)
 */
require_once __DIR__ . '/ips-stub.php';
require_once $MODDIR . '/module.php';

$FAIL = 0; $PASS = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $FAIL, $PASS;
    if ($ok) { $PASS++; echo "  ok    $name\n"; } else { $FAIL++; echo "  FEHL  $name" . ($detail !== '' ? "  [$detail]" : '') . "\n"; }
}
function ofType(int $type): array { return array_filter($GLOBALS['OBJ'], fn($o) => $o['type'] === $type); }
function childNames(int $p): array { $n = array_map('IPS_GetName', IPS_GetChildrenIDs($p)); sort($n); return $n; }
function childByName(int $p, string $name): int
{
    foreach (IPS_GetChildrenIDs($p) as $id) { if (IPS_GetName($id) === $name) { return $id; } }
    return 0;
}

mkcat(100, 'Haus'); mkcat(110, 'Erdgeschoss', 100); mkcat(111, 'Wohnen', 110); mkcat(112, 'Küche', 110);
mkcat(200, 'Geräte');
mkinst(501, 'Stehlampe', 200, 'ShellyDevice'); mkvar(601, 'Status', 501, 0);
mkinst(502, 'Geschirrspüler', 200, 'Zigbee2MQTT Device'); mkvar(602, 'Status', 502, 0);
mkinst(503, 'Geschirrspüler', 200, 'MieleAtHomeDevice'); mkvar(603, 'Status', 503, 0);
mkinst(504, 'Fernseher', 200, 'Z-Wave Module'); mkvar(604, 'Status', 504, 0);
mklink(701, 'Glotze', 111, 504);
$originals = array_intersect_key($GLOBALS['OBJ'], array_flip([100, 110, 111, 112, 200, 501, 502, 503, 504, 701]));

$m = new Raumstruktur(1); $m->Create();
$m->props['RootCategoryID'] = 100;
$m->props['Levels'] = json_encode([['CategoryID' => 110, 'Name' => 'Erdgeschoss', 'IsLevel' => true]]);
function preview(Raumstruktur $m): array
{
    $rows = [];
    foreach ($m->fieldUpdates as [$field, $param, $value]) { if ($field === 'ViewPreview' && $param === 'values') { $rows = json_decode($value, true); } }
    return $rows;
}

echo "Block 1  Vorschau\n";
$msg = $m->PreviewViews(true, true, 0);
check('ohne bestätigte Zuordnung nichts zu tun', str_contains($msg, 'No confirmed') || str_contains($msg, 'Noch keine'), $msg);
$m->SetInventoryAssignment(501, 111, 'light');
$m->SetInventoryAssignment(502, 112, 'appliance');
$m->SetInventoryAssignment(503, 112, 'appliance');
$m->SetInventoryAssignment(504, 111, 'media');
$count = count($GLOBALS['OBJ']);
check('Anlegen ohne passende Vorschau wird verweigert', str_contains($m->BuildViews(true, true, 0), '⛔') && count($GLOBALS['OBJ']) === $count);
$msg = $m->PreviewViews(true, true, 0);
check('Vorschau ändert nichts', count($GLOBALS['OBJ']) === $count);
$rows = preview($m);
check('Vorschau: 3 Raum- und 4 Gewerke-Verknüpfungen (Fernseher liegt schon im Raum)', count($rows) === 7, (string) count($rows));
$m->SetInventoryAssignment(501, 112, 'light');
check('nach einer Änderung gilt die alte Vorschau nicht mehr', str_contains($m->BuildViews(true, true, 0), '⛔') && count($GLOBALS['OBJ']) === $count);
$m->SetInventoryAssignment(501, 111, 'light');

echo "Block 2  Anlegen\n";
$m->PreviewViews(true, true, 0);
$msg = $m->BuildViews(true, true, 0);
$trades = childByName(0, $m->Translate('Trades'));
check('Gewerkebaum oben angelegt', $trades > 0, $msg);
check('Wohnen: nur die Stehlampe kommt dazu', childNames(111) === ['Glotze', 'Stehlampe'], implode(',', childNames(111)));
$group = childByName(112, 'Geschirrspüler');
check('zwei Zugänge eines Geräts in einer Kategorie', $group > 0 && childNames($group) === ['MieleAtHomeDevice', 'Zigbee2MQTT Device'] && count(IPS_GetChildrenIDs(112)) === 1);
check('Gewerk › Raum › Gerät', count(IPS_GetChildrenIDs($trades)) === 3 && count(ofType(OBJECTTYPE_LINK)) === 1 + 7);
check('Originale unverändert', array_intersect_key($GLOBALS['OBJ'], $originals) === $originals);
$s = json_decode($m->GetStructure(), true);
$kueche = array_values(array_filter($s['rooms'], fn($r) => $r['categoryID'] === 112))[0];
$ids = $kueche['deviceInstanceIDs'] ?? [];
check('Vertrag: Sammelkategorie zählt zum Raum', count($ids) === 2 && !array_diff([502, 503], $ids), json_encode($ids));
$m->PreviewViews(true, true, 0);
check('zweiter Lauf: auf dem Stand', preview($m) === []);

echo "Block 3  Änderungen nachziehen\n";
$m->SetInventoryAssignment(501, 112, 'light');
$m->PreviewViews(true, true, 0);
$m->BuildViews(true, true, 0);
check('Stehlampe wandert in die Küche', childNames(111) === ['Glotze'] && childByName(112, 'Stehlampe') > 0);
$original = childByName(112, 'Stehlampe');
IPS_SetParent(501, 112);
$m->PreviewViews(true, true, 0);
$m->BuildViews(true, true, 0);
check('liegt das Original selbst im Raum, verschwindet die eigene Verknüpfung', !IPS_ObjectExists($original) && IPS_GetParent(501) === 112);
IPS_SetParent(501, 200);

echo "Block 4  Eigenes und Fremdes\n";
$other = 900; mkcat($other, 'Ablage');
check('anderer Zielordner erst nach Entfernen', str_contains($m->PreviewViews(true, true, $other), '⛔'));
check('Ziel innerhalb der Raumstruktur wird abgelehnt', str_contains($m->PreviewViews(true, true, 111), '⛔'));
$moved = childByName($group, 'MieleAtHomeDevice');
IPS_SetParent($moved, $other);
$msg = $m->RemoveViews();
check('selbst verschobene Verknüpfung bleibt', IPS_ObjectExists($moved) && IPS_GetParent($moved) === $other, $msg);
check('alles Übrige ist entfernt, die eigene Verknüpfung des Nutzers nicht', count(ofType(OBJECTTYPE_LINK)) === 2 && IPS_ObjectExists(701) && childNames(112) === [] && childByName(0, $m->Translate('Trades')) === 0);
check('Kategorien des Nutzers bleiben', IPS_ObjectExists(111) && IPS_ObjectExists(112) && IPS_ObjectExists(200));

$m->PreviewViews(false, true, $other);
$m->BuildViews(false, true, $other);
check('nur Gewerke, im gewählten Ordner; Räume unberührt', childNames(111) === ['Glotze'] && childNames(112) === [] && count(IPS_GetChildrenIDs($other)) === 4);
$m->ResetInventoryAssignments();
$m->PreviewViews(false, true, $other);
$m->BuildViews(false, true, $other);
check('ohne Bestätigungen wird wieder alles Eigene entfernt', childNames($other) === ['MieleAtHomeDevice']);

echo "Block 9  ganzes Geschoss\n";
$m->RemoveViews();
mkinst(590, 'Taster', 200, 'ShellyDevice'); mkvar(690, 'Status', 590, 0);
mkinst(591, 'Taster', 200, 'Z-Wave Module'); mkvar(691, 'Status', 591, 0);
$m->ResetInventoryAssignments();
$m->SetInventoryAssignment(590, 110, 'light');
$m->SetInventoryAssignment(591, 110, 'light');
$roomsBefore = array_column(json_decode($m->GetStructure(), true)['rooms'], 'categoryID');
$m->PreviewViews(true, true, 0);
$m->BuildViews(true, true, 0);
$onFloor = array_filter(ofType(OBJECTTYPE_LINK), fn($o) => $o['parent'] === 110);
check('Verknüpfungen liegen direkt in der Etage, ohne Sammelkategorie', count($onFloor) === 2, json_encode(array_column($onFloor, 'name')));
check('dadurch entsteht kein neuer Raum', array_column(json_decode($m->GetStructure(), true)['rooms'], 'categoryID') === $roomsBefore);
$light = childByName(childByName(0, $m->Translate('Trades')), $m->Translate('Lighting'));
check('Gewerkeansicht: Gewerk › Erdgeschoss', $light > 0 && childByName($light, 'Erdgeschoss') > 0, implode(',', childNames($light)));

echo "Block 10  Untergewerke\n";
$m->RemoveViews();
$m->ResetInventoryAssignments();
$m->SetInventoryAssignment(590, 111, 'energy.storage');
$m->SetInventoryAssignment(591, 111, 'energy');
$m->PreviewViews(false, true, 0);
$m->BuildViews(false, true, 0);
$energy = childByName(childByName(0, $m->Translate('Trades')), $m->Translate('Energy'));
$storage = childByName($energy, $m->Translate('Storage'));
check('Gewerk › Untergewerk › Raum, ohne Untergewerk direkt Gewerk › Raum', $storage > 0 && count(IPS_GetChildrenIDs(childByName($storage, 'Wohnen'))) === 1 && count(IPS_GetChildrenIDs(childByName($energy, 'Wohnen'))) === 1, implode(',', childNames($energy)) . ' / ' . implode(',', childNames($storage)));
$m->SetInventoryAssignment(590, 111, 'energy');
$m->PreviewViews(false, true, 0);
$m->BuildViews(false, true, 0);
check('zurück ins Gewerk: der leere Unterordner verschwindet', childByName($energy, $m->Translate('Storage')) === 0);

echo "\n" . ($FAIL === 0 ? "ALLES BESTANDEN ($PASS Prüfungen)" : "$FAIL FEHLGESCHLAGEN, $PASS bestanden") . "\n";
exit($FAIL === 0 ? 0 : 1);
