<?php
/**
 * pruefstand-formular-aufbau.php — Prüfstand für „🪟 Formular: Aufbau“ (SUITE.md 3a) der Raumstruktur,
 * OHNE laufendes Symcon.
 *
 * Geprüft werden: Standardreihenfolge, Position, Aufklapp-Zustand, Ausblenden (visible:false, nichts geht
 * verloren), Vorrang bei Widersprüchen, Rückfall bei unbekannten/fehlenden Schlüsseln und kaputtem JSON,
 * feste Panels oben/unten, Zurücksetzen-Knopf, Listenspalten (Schlüssel mit save:true, drei Kontrollkästchen).
 *
 * Aufruf:   php .tools/pruefstand-formular-aufbau.php
 * Rückgabe: 0 = alles bestanden, 1 = mindestens ein Fehlschlag
 *
 * Für Mutationstests zeigt RAUM_MODULE_DIR auf eine (mutierte) Kopie des Modulordners.
 * Läuft mit der Sprache Deutsch (Locale de); die Zweisprachigkeit prüft pruefstand-zweisprachig.php.
 */

require_once __DIR__ . '/ips-stub.php';

require_once $MODDIR . '/module.php';

// ---------------------------------------------------------------------------
// Prüfhilfen
// ---------------------------------------------------------------------------
$FAIL = 0; $PASS = 0;
function check(string $name, bool $ok): void
{
    global $FAIL, $PASS;
    if ($ok) { $PASS++; echo "  ok    $name\n"; } else { $FAIL++; echo "  FEHL  $name\n"; }
}

$new = function (string $layout = '[]') {
    $m = new Raumstruktur(12345);
    $m->Create();
    $m->props['FormLayout'] = $layout;
    return $m;
};
$form = function ($m): array { return consoleForm($m); };   // was der Nutzer sieht: Konsole übersetzt die Beschriftungen
$elements = function ($m) use ($form): array { return $form($m)['elements']; };
$caps = function ($m) use ($elements): array { return array_map(fn($e) => (string) ($e['caption'] ?? ($e['name'] ?? $e['type'])), $elements($m)); };
$panelByName = function ($m, string $name) use ($elements): ?array { foreach ($elements($m) as $e) { if (($e['name'] ?? '') === $name) { return $e; } } return null; };
$listRows = function ($m) use ($elements): array {
    foreach ($elements($m) as $e) { foreach ($e['items'] ?? [] as $it) { if (($it['name'] ?? '') === 'FormLayout') { return $it['values']; } } }
    return [];
};
$row = function (string $key, bool $o, bool $c, bool $h, int $pos) { return ['Key' => $key, 'Opened' => $o, 'Closed' => $c, 'Hidden' => $h, 'Pos' => $pos]; };

// ---------------------------------------------------------------------------
echo "Block 1  Standard (leere Einstellung)\n";
$m = $new();
$std = $caps($m);
$idx = fn(string $needle) => (function () use ($std, $needle) { foreach ($std as $i => $c) { if (strpos($c, $needle) !== false) { return $i; } } return -1; })();
check('Fachpanels stehen in Standardreihenfolge: Eingelesene Struktur, Räume, Struktur anlegen, Namensprüfung',
    $idx('Eingelesene Struktur') < $idx('Räume: Fühler') && $idx('Räume: Fühler') < $idx('Struktur anlegen') && $idx('Struktur anlegen') < $idx('Namensprüfung'));
check('Aufbau-Panel steht direkt nach den Fachpanels', $idx('Formular: Aufbau') === $idx('Namensprüfung') + 1);
check('Aufbau-Panel steht vor „Über dieses Modul“ (letztes Element)', $idx('Formular: Aufbau') === count($std) - 2 && $idx('Über dieses Modul') === count($std) - 1);
check('Neu und Dokumentation bleiben ganz oben', ($elements($m)[0]['name'] ?? '') === 'NewsPanel' && strpos($std[1], 'Dokumentation') !== false);
check('frei stehende Felder (Wurzelkategorie, Etagen, Einlesen) bleiben vor den Fachpanels',
    $idx('Wurzelkategorie') > 1 && $idx('Wurzelkategorie') < $idx('Eingelesene Struktur') && $idx('Etagen') < $idx('Eingelesene Struktur'));
$aufbau = $panelByName($m, 'PanelAufbau');
check('Aufbau-Panel ist standardmäßig eingeklappt', $aufbau !== null && $aufbau['expanded'] === false);
check('alle Fachpanels im Standard zugeklappt und sichtbar', array_reduce(['PanelEingelesen', 'PanelRaeume', 'PanelThermostate', 'PanelInventur', 'PanelAnsichten', 'PanelOriginale', 'PanelLogo', 'PanelAnlegen', 'PanelNamenspruefung'], function ($c, $n) use ($panelByName, $m) { $p = $panelByName($m, $n); return $c && $p && $p['expanded'] === false && !isset($p['visible']); }, true));
check('Standardliste hat neun Zeilen mit Positionen 1 bis 9 und ohne Haken', (function () use ($listRows, $m) { $r = $listRows($m); return count($r) === 9 && array_column($r, 'Pos') === [1, 2, 3, 4, 5, 6, 7, 8, 9] && !array_filter(array_merge(array_column($r, 'Opened'), array_column($r, 'Closed'), array_column($r, 'Hidden'))); })());
check('Kopfzeile ohne Zahl, wenn nichts ausgeblendet ist', $aufbau['caption'] === '🪟 Formular: Aufbau');

// ---------------------------------------------------------------------------
echo "Block 2  Position und Aufklapp-Zustand\n";
$m = $new(json_encode([$row('namenspruefung', false, false, false, 1), $row('eingelesen', false, false, false, 2), $row('anlegen', false, false, false, 3)]));
$c = $caps($m);
$pos = function (array $c, string $needle) { foreach ($c as $i => $x) { if (strpos($x, $needle) !== false) { return $i; } } return -1; };
check('Position bringt „Namensprüfung“ an die erste Stelle der Fachpanels', $pos($c, 'Namensprüfung') < $pos($c, 'Eingelesene Struktur') && $pos($c, 'Eingelesene Struktur') < $pos($c, 'Struktur anlegen'));
check('feste Panels bleiben oben und unten', array_slice($c, 0, 2) === array_slice($std, 0, 2) && end($c) === end($std));
check('kein Panel geht verloren oder doppelt', count($c) === count($std) && count(array_unique($c)) === count($c) && !array_diff($std, $c));
check('Aufbau-Panel bleibt nach den Fachpanels', $pos($c, 'Formular: Aufbau') > max($pos($c, 'Struktur anlegen'), $pos($c, 'Namensprüfung'), $pos($c, 'Geräte zuordnen')));
$m = $new(json_encode([$row('anlegen', true, false, false, 2), $row('eingelesen', false, true, false, 1)]));
check('„Aufgeklappt“ klappt auf', $panelByName($m, 'PanelAnlegen')['expanded'] === true);
check('„Zugeklappt“ klappt zu', $panelByName($m, 'PanelEingelesen')['expanded'] === false);
check('ohne Eintrag bleibt der Standard (zugeklappt)', $panelByName($m, 'PanelNamenspruefung')['expanded'] === false);
$m = $new(json_encode([$row('eingelesen', false, false, false, 5), $row('anlegen', false, false, false, 5), $row('namenspruefung', false, false, false, 5)]));
$c = $caps($m);
check('gleiche Position: Standardreihenfolge bleibt (stabile Sortierung)', $pos($c, 'Eingelesene Struktur') < $pos($c, 'Struktur anlegen') && $pos($c, 'Struktur anlegen') < $pos($c, 'Namensprüfung'));
$m = $new(json_encode([$row('eingelesen', false, false, false, 0), $row('anlegen', false, false, false, 200)]));
$r = $listRows($m);
check('Position wird auf 1 bis 99 begrenzt', $r[0]['Pos'] === 1 && $r[count($r) - 1]['Pos'] === 99);

// ---------------------------------------------------------------------------
echo "Block 3  Ausblenden\n";
$m = $new(json_encode([$row('anlegen', false, false, true, 2), $row('namenspruefung', false, false, true, 3)]));
$hp = $panelByName($m, 'PanelAnlegen');
check('„Ausgeblendet“ setzt visible=false, das Panel bleibt im Formular', $hp !== null && ($hp['visible'] ?? true) === false && count($caps($m)) === count($std));
check('beide ausgeblendeten Panels unsichtbar, das dritte sichtbar', ($panelByName($m, 'PanelNamenspruefung')['visible'] ?? true) === false && !isset($panelByName($m, 'PanelEingelesen')['visible']));
check('Felder des ausgeblendeten Panels bleiben erhalten (Struktur anlegen: Listen noch da)', strpos(json_encode($hp), '"name":"GenLevels"') !== false && strpos(json_encode($hp), '"name":"GenRooms"') !== false);
$aufbau = $panelByName($m, 'PanelAufbau');
check('Kopfzeile nennt die Zahl ausgeblendeter Bereiche', $aufbau['caption'] === '🪟 Formular: Aufbau (2 ausgeblendet)');
check('eine Zeile nennt die Namen und erklärt das Zurückholen', strpos(json_encode($aufbau, JSON_UNESCAPED_UNICODE), 'Ausgeblendet: Struktur anlegen, Namensprüfung') !== false);
check('Aufbau-Panel selbst bleibt sichtbar', !isset($aufbau['visible']) || $aufbau['visible'] === true);
check('Neu, Dokumentation und „Über dieses Modul“ lassen sich nicht ausblenden',
    (function () use ($new, $elements, $row) {
        $m = $new(json_encode([$row('NewsPanel', false, false, true, 1), $row('about', false, false, true, 1), $row('docs', false, false, true, 1)]));
        foreach ($elements($m) as $e) { if (isset($e['visible']) && $e['visible'] === false) { return false; } }
        return true;
    })());

// ---------------------------------------------------------------------------
echo "Block 4  Vorrang bei Widerspruch und Rückfall\n";
$m = $new(json_encode([$row('anlegen', true, true, true, 1)]));
check('Widerspruch: ausgeblendet vor zugeklappt vor aufgeklappt (alle drei)', ($panelByName($m, 'PanelAnlegen')['visible'] ?? true) === false);
$m = $new(json_encode([$row('anlegen', true, true, false, 1)]));
check('Widerspruch: zugeklappt vor aufgeklappt', $panelByName($m, 'PanelAnlegen')['expanded'] === false);
$m = $new(json_encode([$row('gibt_es_nicht', true, false, true, 1), $row('namenspruefung', true, false, false, 4)]));
check('unbekannter Schlüssel wird ignoriert, bekannter wirkt', $panelByName($m, 'PanelNamenspruefung')['expanded'] === true && count($caps($m)) === count($std));
$m = $new(json_encode([$row('namenspruefung', true, false, false, 1)]));
check('fehlende Schlüssel fallen auf Standard und Standardposition zurück', !isset($panelByName($m, 'PanelAnlegen')['visible']) && $panelByName($m, 'PanelAnlegen')['expanded'] === false);
foreach (['kein json', '{"a":1}', 'null', '[1,2,3]', '[{"Panel":"ohne Schlüssel"}]', ''] as $bad) {
    $m = $new($bad);
    check('kaputte Einstellung „' . $bad . '“ ergibt den Standard', $caps($m) === $std);
}

// ---------------------------------------------------------------------------
echo "Block 5  Zurücksetzen und Listenaufbau\n";
$m = $new(json_encode([$row('anlegen', true, false, true, 9)]));
$m->fieldUpdates = [];
$msg = $m->ResetFormLayout();
$vals = null; foreach ($m->fieldUpdates as $u) { if ($u[0] === 'FormLayout' && $u[1] === 'values') { $vals = json_decode($u[2], true); } }
check('Zurücksetzen schreibt neun Standardzeilen ins offene Formular', is_array($vals) && count($vals) === 9 && array_column($vals, 'Pos') === [1, 2, 3, 4, 5, 6, 7, 8, 9] && array_column($vals, 'Key') === ['eingelesen', 'raeume', 'thermostate', 'inventur', 'ansichten', 'originale', 'logo', 'anlegen', 'namenspruefung']);
check('Zurücksetzen entfernt alle Haken', !array_filter(array_merge(array_column($vals, 'Opened'), array_column($vals, 'Closed'), array_column($vals, 'Hidden'))));
check('Zurücksetzen nennt „Übernehmen“ und speichert nichts selbst', strpos($msg, 'Übernehmen') !== false && $m->props['FormLayout'] === json_encode([$row('anlegen', true, false, true, 9)]));
check('Zeilenbeschriftungen ohne Klammerzusatz', $vals[0]['Panel'] === '🔍 Eingelesene Struktur');
$aufbau = $panelByName($new(), 'PanelAufbau');
$list = null; foreach ($aufbau['items'] as $it) { if (($it['name'] ?? '') === 'FormLayout') { $list = $it; } }
$colByName = fn($n) => (function () use ($list, $n) { foreach ($list['columns'] as $c) { if ($c['name'] === $n) { return $c; } } return null; })();
check('Schlüsselspalte ist unsichtbar und mit save:true', ($colByName('Key')['save'] ?? false) === true && ($colByName('Key')['visible'] ?? true) === false);
check('drei Kontrollkästchen und eine Positionsspalte', ($colByName('Opened')['edit']['type'] ?? '') === 'CheckBox' && ($colByName('Closed')['edit']['type'] ?? '') === 'CheckBox' && ($colByName('Hidden')['edit']['type'] ?? '') === 'CheckBox' && ($colByName('Pos')['edit']['type'] ?? '') === 'NumberSpinner');
check('Liste ist nicht aus der Konfiguration geladen und nicht hinzufüg-/löschbar', $list['loadValuesFromConfiguration'] === false && $list['add'] === false && $list['delete'] === false);
check('Zurücksetzen-Knopf ruft RAUM_ResetFormLayout', strpos(json_encode($aufbau), 'RAUM_ResetFormLayout') !== false);
check('Property FormLayout ist registriert (Standard „[]“)', (function () { $m = new Raumstruktur(1); $m->Create(); return ($m->props['FormLayout'] ?? null) === '[]'; })());

// ---------------------------------------------------------------------------
echo "Block 6  Dateihygiene\n";
$raw = file_get_contents($MODDIR . '/form.json');
$fj = json_decode($raw, true);
$names = []; foreach ($fj['elements'] as $e) { if (isset($e['name'])) { $names[] = $e['name']; } }
check('form.json ist gültiges JSON mit den sieben Panel-Namen', $fj !== null && !array_diff(['PanelEingelesen', 'PanelRaeume', 'PanelThermostate', 'PanelInventur', 'PanelAnsichten', 'PanelOriginale', 'PanelLogo', 'PanelAnlegen', 'PanelNamenspruefung'], $names));
$m = $new(json_encode([$row('eingelesen', false, false, false, 1), $row('anlegen', false, false, false, 2), $row('namenspruefung', false, false, false, 3)]));
$c = $caps($m);
check('gespeicherte Standardliste von 0.7: das neue Panel „Räume“ steht an seiner Standardstelle', $pos($c, 'Eingelesene Struktur') < $pos($c, 'Räume: Fühler') && $pos($c, 'Räume: Fühler') < $pos($c, 'Struktur anlegen'));
check('Element-Namen auf oberster Ebene sind eindeutig', count($names) === count(array_unique($names)));
check('Neu-Panel nennt den Formular-Aufbau (deutsch gerendert)', strpos(json_encode($form($new()), JSON_UNESCAPED_UNICODE), 'Formular-Aufbau selbst wählen') !== false);
$src = file_get_contents($MODDIR . '/module.php');
check('keine Mojibake-Reste in module.php und form.json', !preg_match('/Ã|â€/u', $src . $raw));
check('Aufbau-Texte mit echten Umlauten (kein ae/oe/ue-Ersatz in sichtbaren Texten)', strpos(json_encode($aufbau, JSON_UNESCAPED_UNICODE), 'Übernehmen') !== false && strpos(json_encode($aufbau, JSON_UNESCAPED_UNICODE), 'Uebernehmen') === false);

// ---------------------------------------------------------------------------
echo "Block 7  Fenster „Listenelement bearbeiten“\n";
$lists = [];
$walk = function ($x) use (&$walk, &$lists): void {
    if (!is_array($x)) { return; }
    if (($x['type'] ?? '') === 'List') { $lists[$x['name']] = $x; }
    foreach ($x as $v) { $walk($v); }
};
$walk($fj);
$walk($panelByName($new(), 'PanelAufbau'));
foreach (['FormLayout' => ['Panel'], 'NamingFindings' => ['Objekt', 'Aktuell', 'Vorschlag', 'Grund'], 'Inventory' => ['Name', 'Art', 'Ort', 'Last'], 'Levels' => ['Name'], 'RoomData' => ['Raum', 'Etage'], 'RoomDevices' => ['Raum', 'Art', 'Geraet']] as $name => $titel) {
    $dialog = array_column($lists[$name]['form'] ?? [], null, 'name');
    foreach ($titel as $feld) {
        check("$name: Fenster zeigt „{$feld}“ nur lesend", ($dialog[$feld]['enabled'] ?? true) === false);
    }
    $abweichend = [];
    foreach ($lists[$name]['columns'] as $col) {
        if (!isset($col['edit'])) { continue; }
        $el = $dialog[$col['name']] ?? [];
        unset($el['name'], $el['caption']);
        if ($el != $col['edit']) { $abweichend[] = $col['name']; }
    }
    check("$name: jedes Eingabefeld der Spalten steht gleich im Fenster", $abweichend === []);
}

echo "\n" . ($FAIL === 0 ? "ALLES BESTANDEN ($PASS Prüfungen)\n" : "$FAIL FEHLSCHLÄGE, $PASS bestanden\n");
exit($FAIL === 0 ? 0 : 1);
