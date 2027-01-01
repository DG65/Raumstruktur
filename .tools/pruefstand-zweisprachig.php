<?php
/**
 * pruefstand-zweisprachig.php — Prüfstand für die Zweisprachigkeit (Deutsch/Englisch) der Raumstruktur
 * (SUITE.md Konventionen Punkt 9), OHNE laufendes Symcon.
 *
 * Block 1  statisch: jeder Text im Code und in form.json steht in locale.json, kein Deutsch mehr im Code,
 *          Platzhalter gleich, keine verwaisten Einträge
 * Block 2  Formular in beiden Sprachen erzeugt (englisch ohne Deutsch, deutsch mit den bekannten Texten)
 * Block 3  alle Meldungen und Listenwerte gegen einen simulierten Objektbaum, je Sprache mit festem Soll
 * Block 4  Sprache ändert nie die Logik: Vertrag, angelegte Kategorien und Namen sind in beiden Sprachen gleich
 * Block 5  Laufzeit: Zahl der Translate()-Aufrufe je Formular (SUITE.md Stolperstein 24)
 *
 * Aufruf:   php .tools/pruefstand-zweisprachig.php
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

$src = (string) file_get_contents($MODDIR . '/module.php') . "\n" . preg_replace('/^<\\?php/', '', (string) file_get_contents($MODDIR . '/RAUMAnsicht.php')) . "\n" . preg_replace('/^<\\?php/', '', (string) file_get_contents($MODDIR . '/RAUMKachel.php')) . "\n" . preg_replace('/^<\\?php/', '', (string) file_get_contents($MODDIR . '/RAUMEigene.php')) . "\n" . preg_replace('/^<\\?php/', '', (string) file_get_contents($MODDIR . '/RAUMAssistent.php')) . "\n" . preg_replace('/^<\\?php/', '', (string) file_get_contents($MODDIR . '/RAUMOriginale.php'));
$formRaw = (string) file_get_contents($MODDIR . '/form.json');
$form = json_decode($formRaw, true);
$localeFile = json_decode((string) file_get_contents($MODDIR . '/locale.json'), true);
$de = $localeFile['translations']['de'] ?? [];

// Wörter, die im Englischen nichts zu suchen haben (ohne Kennungen mit Unterstrich)
const GERMAN_WORDS = ['und', 'oder', 'nicht', 'bitte', 'der', 'die', 'das', 'mit', 'für', 'wird', 'werden', 'etage', 'etagen', 'raum', 'räume', 'zeilen', 'eingefügt', 'ausgeblendet', 'kategorie', 'noch', 'keine', 'eintragen', 'prüfen', 'zuerst', 'sein', 'einen', 'einer', 'ist', 'sind'];
function hasGerman(string $text): bool
{
    if (preg_match('/[äöüÄÖÜß]/u', $text)) { return true; }
    $clean = preg_replace('/[A-Z_]+_[A-Za-z]+/', ' ', $text);
    foreach (GERMAN_WORDS as $w) { if (preg_match('/(?<![\w])' . preg_quote($w, '/') . '(?![\w])/iu', (string) $clean)) { return true; } }
    return false;
}
function specs(string $t): array { preg_match_all('/%(?:%|[sd])/', $t, $m); return $m[0]; }
function formTexts($n, array &$out): void
{
    if (!is_array($n)) { return; }
    foreach ($n as $k => $v) {
        if (is_string($k) && in_array($k, ['caption', 'confirm', 'label'], true) && is_string($v)) { if (!str_starts_with($v, 'http') && $v !== '') { $out[] = $v; } }
        elseif (is_array($v)) { formTexts($v, $out); }
    }
}

// ---------------------------------------------------------------------------
echo "Block 1  Statische Prüfung\n";
preg_match_all('/\$this->(?:t|Translate)\(\s*(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*")/u', $src, $mm);
$codeTexts = [];
foreach ($mm[1] as $lit) {
    $q = $lit[0];
    $inner = substr($lit, 1, -1);
    $codeTexts[] = $q === "'" ? str_replace(["\\'", '\\\\'], ["'", '\\'], $inner) : stripcslashes($inner);
}
$formTextsList = []; formTexts($form, $formTextsList);
// Beschriftungen, die das Modul selbst als englischen Quelltext in Formularteile schreibt (ohne t())
preg_match_all("/'caption'\\s*=>\\s*'((?:[^'\\\\]|\\\\.)*)'/u", $src, $capMatches);
foreach ($capMatches[1] as $c) { $formTextsList[] = str_replace(["\\'", '\\\\'], ["'", '\\'], $c); }
foreach (RAUMInventur::GEWERKE as $gewerk) { $formTextsList[] = $gewerk; }
foreach (RAUMInventur::UNTERGEWERKE as $teile) { foreach ($teile as $name) { $formTextsList[] = $name; } }   // Auswahl „Trade“, wird ins Formular eingesetzt
foreach (RAUMOrdnung::ORDNER as [$ordner]) { $formTextsList[] = $ordner; }   // Ordnernamen, übersetzt beim Anlegen
$IDENTICAL = ['Status', 'Position', 'Thermostat', 'Multimedia', '✅ %s: %s.'];   // in beiden Sprachen gleich, brauchen keinen Eintrag
$allSources = array_values(array_unique(array_merge($codeTexts, $formTextsList)));
$missing = array_values(array_filter($allSources, fn($t) => !isset($de[$t]) && !in_array($t, $IDENTICAL, true)));
check('jeder Text im Code (' . count($codeTexts) . ' Aufrufe) steht in locale.json', !array_filter($codeTexts, fn($t) => !isset($de[$t]) && !in_array($t, $IDENTICAL, true)), implode(' | ', array_slice($missing, 0, 3)));
check('jeder Text in form.json (' . count($formTextsList) . ' Stellen) steht in locale.json', !array_filter($formTextsList, fn($t) => !isset($de[$t]) && !in_array($t, $IDENTICAL, true)), implode(' | ', array_slice($missing, 0, 3)));
// Modulnamen aus module.json übersetzt die Konsole für die Spalte „Typ“ (SUITE.md „Typ-Spalte“)
$moduleName = (string) (json_decode((string) file_get_contents($MODDIR . '/module.json'), true)['name'] ?? '');
check('Typ-Spalte: locale.json übersetzt den Modulnamen lesbar, module.json behält den Bezeichner', $moduleName === 'Raumstruktur' && ($de[$moduleName] ?? '') === 'DG65-Toolkit Raumstruktur');
$stale = array_values(array_filter(array_keys($de), fn($k) => $k !== $moduleName && !in_array($k, $allSources, true)));
check('keine verwaisten Einträge in locale.json', !$stale, implode(' | ', array_slice($stale, 0, 3)));
check('englische Quelltexte (Code, Formular) ohne deutsche Wörter/Umlaute', !array_filter($allSources, 'hasGerman'), implode(' | ', array_slice(array_filter($allSources, 'hasGerman'), 0, 3)));
$badSpec = array_filter(array_keys($de), fn($k) => specs($k) !== specs($de[$k]));
check('Platzhalter (%s/%d) in Quelltext und deutscher Fassung gleich', !$badSpec, implode(' | ', array_slice($badSpec, 0, 2)));
check('deutsche Fassungen sind nicht leer und nicht der Quelltext', !array_filter($de, fn($v, $k) => trim($v) === '' || ($v === $k && !in_array($k, ['Garage', 'Carport', 'IPSView'], true)), ARRAY_FILTER_USE_BOTH));
check('deutsche Fassungen ohne ASCII-Ersatz für Umlaute (ae/oe/ue/ss) in bekannten Wörtern', !array_filter($de, fn($v) => preg_match('/\b(Aenderung|Raeume|Geraete|fuer|ueber|Groesse|Praefix)\b/u', $v)));
// kein deutscher Text mehr als Zeichenkette im Code (Kommentare zählen nicht)
$germanLiterals = [];
foreach (token_get_all($src) as $t) {
    if (is_array($t) && in_array($t[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
        $s = trim($t[1], "'\"");
        if (in_array($s, ['ä', 'ö', 'ü', 'ß', 'etage', 'raum', 'Raum', 'Etage'], true) || $s === '') { continue; }   // Umschreibungstabelle und Kennungen/Listenfeldnamen
        if (hasGerman($s)) { $germanLiterals[] = $t[2] . ': ' . substr($s, 0, 60); }
    }
}
check('kein deutscher Text als Zeichenkette im Code', !$germanLiterals, implode(' | ', array_slice($germanLiterals, 0, 3)));
check('Code fragt Übersetzungen nicht über $this->Translate direkt ab (nur über t())', substr_count($src, '$this->Translate(') === 1);
check('Modul übersetzt sein Formular nicht selbst (keine Schleife über caption/label, SUITE.md Store-Checkliste 25)', strpos($src, 'translateForm') === false && !preg_match('/in_array\\(\\$key,\\s*\\[\\s*.caption./', $src));
check('keine Logik am angezeigten Text: Doku-Panel wird über seinen Namen gefunden', strpos($src, "str_contains(\$el['caption']") === false && strpos($src, "'DocPanel'") !== false);

// ---------------------------------------------------------------------------
echo "Block 2  Formular in beiden Sprachen\n";
$render = function (string $lang): array {
    $GLOBALS['RAUM_LANG'] = $lang;
    $m = new Raumstruktur(1);
    $m->Create();
    return consoleForm($m);   // Konsole übersetzt caption/label/confirm selbst
};
$caps = function (array $f): array { $o = []; formTexts($f, $o); return $o; };
$fEn = $render('en'); $fDe = $render('de');
$capsEn = $caps($fEn); $capsDe = $caps($fDe);
check('englisches Formular ohne deutsche Wörter/Umlaute', !array_filter($capsEn, 'hasGerman'), implode(' | ', array_slice(array_filter($capsEn, 'hasGerman'), 0, 3)));
check('deutsches Formular enthält die bekannten Referenztexte', in_array('🏗️ Struktur anlegen', $capsDe, true) && in_array('🏛️ Namensprüfung', $capsDe, true) && in_array('Wurzelkategorie der Räume', $capsDe, true) && in_array('🪟 Formular: Aufbau', $capsDe, true));
check('englisches Formular enthält die englischen Entsprechungen', in_array('🏗️ Create structure', $capsEn, true) && in_array('🏛️ Name check', $capsEn, true) && in_array('Root category of the rooms', $capsEn, true) && in_array('🪟 Form: layout', $capsEn, true));
$rawDe = (function () { $GLOBALS['RAUM_LANG'] = 'de'; $m = new Raumstruktur(1); $m->Create(); return json_decode($m->GetConfigurationForm(), true); })();
$rawCaps = $caps($rawDe);
check('Modul liefert Beschriftungen unübersetzt (auch bei Locale de), die Konsole übersetzt', in_array('🏗️ Create structure', $rawCaps, true) && in_array('Root category of the rooms', $rawCaps, true) && in_array('Sections', $rawCaps, true) && in_array('↩️ Reset to default', $rawCaps, true) && !in_array('🏗️ Struktur anlegen', $rawCaps, true));
check('beide Sprachen erzeugen gleich viele Elemente (nur Texte unterscheiden sich)', count($capsEn) === count($capsDe) && count($fEn['elements']) === count($fDe['elements']));
$strip = function ($n) use (&$strip) {
    if (!is_array($n)) { return $n; }
    foreach ($n as $k => $v) {
        if (is_string($k) && in_array($k, ['caption', 'confirm', 'label', 'Panel'], true)) { $n[$k] = 'T'; }
        elseif ($k === 'value') { /* Vorgabewerte bleiben */ }
        elseif ($k === 'values') { $n[$k] = $strip($v); }
        else { $n[$k] = $strip($v); }
    }
    return $n;
};
check('Struktur, Namen, Kommandos und Werte sind in beiden Sprachen identisch', json_encode($strip($fEn)) === json_encode($strip($fDe)));
check('Kommandos (onClick) bleiben unübersetzt und rufen RAUM_ auf', strpos(json_encode($fEn), 'RAUM_AddLevelRows') !== false && strpos(json_encode($fDe), 'RAUM_AddLevelRows') !== false && strpos(json_encode($fEn), 'STRUKT_') === false || strpos(json_encode($fEn), 'STRUKT_GetStructure') !== false);
$docEn = null; foreach ($fEn['elements'] as $e) { if (($e['name'] ?? '') === 'DocPanel') { $docEn = $e; } }
$docDe = null; foreach ($fDe['elements'] as $e) { if (($e['name'] ?? '') === 'DocPanel') { $docDe = $e; } }
$lib = IPS_GetLibrary('');
check('Versionszeile steht im Doku-Panel (englisch)', $docEn !== null && $docEn['items'][0]['caption'] === "ℹ️ Raumstruktur version {$lib['Version']} (build {$lib['Build']})");
check('Versionszeile steht im Doku-Panel (deutsch)', $docDe !== null && $docDe['items'][0]['caption'] === "ℹ️ Raumstruktur Version {$lib['Version']} (Build {$lib['Build']})");
check('Neu-Panel nennt die laufende Version', ($rawVersionCaption = $form['elements'][0]['caption'] ?? '') === "🆕 New in version {$lib['Version']}", $rawVersionCaption);
$about = fn(array $f) => end($f['elements']);
check('„Über dieses Modul“ steht ganz unten, eingeklappt, ohne Name (nicht ausblendbar), in beiden Sprachen', $about($fDe)['caption'] === '🧡  Über dieses Modul' && $about($fEn)['caption'] === '🧡  About this module' && $about($fDe)['expanded'] === false && !isset($about($fDe)['name']));
$aboutDe = json_encode($about($fDe), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
check('„Über dieses Modul“: Lizenz, Lizenztext-Link (beta), Spenden-Link', str_contains($aboutDe, 'PolyForm Noncommercial 1.0.0') && str_contains($aboutDe, 'https://github.com/DG65/Raumstruktur/blob/beta/LICENSE') && str_contains($aboutDe, 'https://paypal.me/DietmarGureth') && substr_count($aboutDe, '"link":true') === 2);
check('LICENSE nennt das DG65-Toolkit, nicht den NRG-Stack', (function () { $l = (string) file_get_contents(dirname(__DIR__) . '/LICENSE'); return str_contains($l, 'DG65-Toolkit') && !str_contains($l, 'NRG-Stack') && str_contains($l, 'PolyForm Noncommercial'); })());
check('kein Forum-Hinweis ohne veröffentlichten Thread', !str_contains($formRaw, 'ForumHint') && !str_contains($formRaw, 'forum'));
// Statuszeile nennt den Stand ihrer Zahlen: deutsch TT.MM.JJJJ, englisch JJJJ-MM-TT, jeweils HH:MM
foreach (['de' => ['d.m.Y', '(Stand %s, %s Uhr).'], 'en' => ['Y-m-d', '(as of %s, %s).']] as $lang => [$fmt, $tpl]) {
    $GLOBALS['RAUM_LANG'] = $lang; $GLOBALS['OBJ'] = []; mkcat(100, 'Root'); mkcat(101, 'Office 1', 100);
    $m = new Raumstruktur(1); $m->Create(); $m->props['RootCategoryID'] = 100;
    $m->attrs['LastRefreshTs'] = mktime(15, 7, 42, 9, 8, 2026);   // alter Klick darf die Zeile nicht bestimmen
    $before = time();
    $got = ''; foreach (json_decode($m->GetConfigurationForm(), true)['elements'] as $e) { if (($e['name'] ?? '') === 'StatusLine') { $got = $e['caption']; } }
    $ok = false; foreach ([$before, time()] as $ts) { $ok = $ok || str_ends_with($got, sprintf($tpl, date($fmt, $ts), date('H:i', $ts))); }
    check("Statuszeile mit aktuellem Datum und Uhrzeit ($lang)", $ok, $got);
}
check('Aufbau-Panel: Listenzeilen tragen die übersetzten Bereichsnamen', (function () use ($fEn, $fDe) {
    $names = function ($f) { foreach ($f['elements'] as $e) { foreach ($e['items'] ?? [] as $it) { if (($it['name'] ?? '') === 'FormLayout') { return array_column($it['values'], 'Panel'); } } } return []; };
    return $names($fEn) === ['🔍 Structure read in', '🌡️ Rooms: sensors, window direction, room data', '🔥 Rooms: thermostats and further sensors', '🗂️ Assign devices: room and trade', '🧭 Views: rooms and trades', '🗄️ Sort the originals', '🖼️ Logo in the tile', '🏗️ Create structure', '🏛️ Name check'] && $names($fDe) === ['🔍 Eingelesene Struktur', '🌡️ Räume: Fühler, Fensterrichtung, Raumdaten', '🔥 Räume: Thermostate und weitere Fühler', '🗂️ Geräte zuordnen: Raum und Gewerk', '🧭 Ansichten: Räume und Gewerke', '🗄️ Originale einsortieren', '🖼️ Logo in der Kachel', '🏗️ Struktur anlegen', '🏛️ Namensprüfung'];
})());

// ---------------------------------------------------------------------------
echo "Block 3  Meldungen und Listenwerte gegen einen simulierten Objektbaum\n";
$tree = function () {
    $GLOBALS['OBJ'] = []; $GLOBALS['NEXT_ID'] = 90000;
    mkcat(100, 'Root');
    mkcat(101, 'Office 1', 100); mkcat(102, 'Office 2', 100); mkcat(103, '3 Kitchen', 100);
    mkcat(104, 'Hall', 100); mkcat(105, 'Hall', 100); mkcat(106, 'R1', 100);
};
$mod = function (string $lang, int $root = 100): Raumstruktur {
    $GLOBALS['RAUM_LANG'] = $lang;
    $m = new Raumstruktur(1);
    $m->Create();
    $m->props['RootCategoryID'] = $root;
    return $m;
};
$field = function (Raumstruktur $m, string $name) { $v = null; foreach ($m->fieldUpdates as $u) { if ($u[0] === $name && $u[1] === 'values') { $v = json_decode($u[2], true); } } return $v; };
$cases = [
    ['Zeilen: Präfix fehlt', fn($m) => $m->AddLevelRows('[]', ' ', 1, 3), '⛔ Bitte zuerst ein Präfix eintragen (z. B. "Etage").', '⛔ Please enter a prefix first (e.g. "Floor").'],
    ['Zeilen: von größer als bis', fn($m) => $m->AddLevelRows('[]', 'Etage', 5, 3), '⛔ „von" muss kleiner oder gleich „bis" sein.', '⛔ “from” must be less than or equal to “to”.'],
    ['Zeilen: mehr als 500', fn($m) => $m->AddRoomRows('[]', 'Büro', 1, 600, ''), '⛔ Maximal 500 Zeilen auf einmal — Bereich eingrenzen.', '⛔ At most 500 rows at once — narrow the range.'],
    ['Etagen-Zeilen eingefügt', fn($m) => $m->AddLevelRows('[]', 'Etage', 1, 3), '✅ 3 Etagen-Zeile(n) eingefügt.', '✅ 3 floor row(s) inserted.'],
    ['Raum-Zeilen: Präfix fehlt', fn($m) => $m->AddRoomRows('[]', '', 1, 3, ''), '⛔ Bitte zuerst ein Präfix eintragen (z. B. "Büro").', '⛔ Please enter a prefix first (e.g. "Office").'],
    ['Raum-Zeilen eingefügt', fn($m) => $m->AddRoomRows('[]', 'Büro', 1, 2, 'Etage 1'), '✅ 2 Raum-Zeile(n) eingefügt.', '✅ 2 room row(s) inserted.'],
    ['Geschoss.Raum ohne Etage', fn($m) => $m->AddRoomRows('[]', '', 1, 5, '', 'etage_raum'), '⛔ Für „Geschoss.Raum“ muss oben eine Etage angegeben werden.', '⛔ “Floor.Room” needs a floor entered above.'],
    ['Geschoss.Raum ohne Nummer in der Etage', fn($m) => $m->AddRoomRows('[]', '', 1, 5, 'Hallo', 'etage_raum'), '⛔ Aus der Etage „Hallo“ konnte keine Nummer abgeleitet werden (z. B. „Etage 1“ oder „1. Obergeschoss“).', '⛔ No number could be derived from the floor “Hallo” (e.g. “Floor 1” or “1. Upper floor”).'],
    ['Geschoss.Raum eingefügt', fn($m) => $m->AddRoomRows('[]', '', 1, 20, 'Etage 1', 'etage_raum'), '✅ 20 Raum-Zeile(n) eingefügt.', '✅ 20 room row(s) inserted.'],
    ['Vorschau ohne Wurzelkategorie', fn($m) => $m->PreviewSkeleton('[]', '[]'), '⛔ Keine Wurzelkategorie konfiguriert — zuerst oben im Formular festlegen.', '⛔ No root category configured — set it first at the top of the form.', 0],
    ['Vorschau ohne Zeilen', fn($m) => $m->PreviewSkeleton('[]', '[]'), 'ℹ️ Nichts einzufügen — zuerst Etagen/Räume eintragen oder die Massen-Hilfe nutzen.', 'ℹ️ Nothing to insert — first enter floors/rooms or use the bulk helper.'],
    ['Vorschau mit Zeilen', fn($m) => $m->PreviewSkeleton('[{"Label":"Etage X"}]', '[{"Label":"Raum Y","LevelLabel":"Etage X"}]'), '✅ Würde anlegen: 1 Etage(n) (1 neu), 1 Raum/Räume (1 neu).', '✅ Would create: 1 floor(s) (1 new), 1 room(s) (1 new).'],
    ['Anlegen ohne Bestätigung', fn($m) => $m->BuildSkeleton(false, '[]', '[]'), '⛔ Bitte zuerst das Kästchen „Ich habe die Vorschau geprüft" bestätigen.', '⛔ Please tick the box “I have checked the preview” first.'],
    ['Anlegen ohne Zeilen', fn($m) => $m->BuildSkeleton(true, '[]', '[]'), 'ℹ️ Nichts angelegt — keine Etagen/Räume eingetragen.', 'ℹ️ Nothing created — no floors/rooms entered.'],
    ['Anlegen mit Zeilen', fn($m) => $m->BuildSkeleton(true, '[{"Label":"Etage X"}]', '[{"Label":"Raum Y","LevelLabel":"Etage X"}]'), '✅ Angelegt: 1 Etage(n) (1 neu), 1 Raum/Räume (1 neu).', '✅ Created: 1 floor(s) (1 new), 1 room(s) (1 new).'],
    ['Einlesen ohne Wurzelkategorie', fn($m) => $m->RefreshStructure(), 'ℹ️ Noch keine Wurzelkategorie ausgewählt.', 'ℹ️ No root category selected yet.', 0],
    ['Einlesen', fn($m) => $m->RefreshStructure(), '✅ 6 Raum/Räume, 0 Geräte-Instanz(en) eingelesen.', '✅ 6 room(s), 0 device instance(s) read.'],
    ['Namensprüfung', fn($m) => $m->RunNamingCheck(), 'ℹ️ 4 Auffälligkeiten gefunden, davon 1 mit Korrekturvorschlag.', 'ℹ️ 4 findings, 1 with a suggested correction.'],
    ['Übernehmen ohne Daten', fn($m) => $m->ApplyNamingFixes('[]'), '⛔ Keine gültigen Daten übergeben.', '⛔ No valid data was passed.'],
    ['Übernehmen ohne Auswahl', fn($m) => $m->ApplyNamingFixes('[{"Anwenden":false,"Vorschlag":"Kitchen 3","ObjectID":103}]'), 'ℹ️ Keine Zeile ausgewählt (oder keine hatte einen Korrekturvorschlag).', 'ℹ️ No row selected (or none had a suggested correction).'],
    ['Übernehmen mit Auswahl', fn($m) => $m->ApplyNamingFixes('[{"Anwenden":true,"Vorschlag":"Kitchen 3","ObjectID":103}]'), '✅ 1 Umbenennung(en) übernommen.', '✅ 1 renaming(s) applied.'],
    ['Aufbau zurücksetzen', fn($m) => $m->ResetFormLayout(), 'ℹ️ Auf Standard gesetzt. Zum Speichern unten „Übernehmen“ klicken.', 'ℹ️ Reset to default. Click "Apply" below to save.'],
];
foreach ($cases as $c) {
    [$name, $fn, $wantDe, $wantEn] = $c;
    $root = $c[4] ?? 100;
    foreach (['de' => $wantDe, 'en' => $wantEn] as $lang => $want) {
        $tree();
        $m = $mod($lang, $root);
        $got = $fn($m);
        check("$name ($lang)", $got === $want, $got);
    }
}
// Listenwerte: Namensprüfung (Gründe) und Vorschau (Status)
$tree(); $mDe = $mod('de'); $mDe->RunNamingCheck(); $rowsDe = $field($mDe, 'NamingFindings');
$tree(); $mEn = $mod('en'); $mEn->RunNamingCheck(); $rowsEn = $field($mEn, 'NamingFindings');
$reasonsDe = array_column($rowsDe, 'Grund'); $reasonsEn = array_column($rowsEn, 'Grund');
check('Befunde: Gründe deutsch', in_array('Zahlenposition weicht von der Mehrheit ab (die meisten haben die Zahl hinten).', $reasonsDe, true) && in_array('Name kommt mehrfach vor (2x) — bitte manuell prüfen, welches umbenannt werden soll.', $reasonsDe, true) && in_array('Sehr kurzer/kryptischer Name — evtl. schwer wiederzuerkennen, keine automatische Empfehlung möglich.', $reasonsDe, true));
check('Befunde: Gründe englisch', in_array('Number position differs from the majority (most have the number at the end).', $reasonsEn, true) && in_array('Name occurs several times (2x) — please check manually which one should be renamed.', $reasonsEn, true) && in_array('Very short/cryptic name — may be hard to recognize, no automatic suggestion possible.', $reasonsEn, true));
check('Befunde: Vorschlag und Objekt-IDs sind in beiden Sprachen gleich', array_column($rowsDe, 'Vorschlag') === array_column($rowsEn, 'Vorschlag') && array_column($rowsDe, 'ObjectID') === array_column($rowsEn, 'ObjectID') && in_array('Kitchen 3', array_column($rowsEn, 'Vorschlag'), true));
$tree(); $m = $mod('en'); $m->BuildSkeleton(true, '[{"Label":"Etage X"}]', '[{"Label":"Raum Y","LevelLabel":"Etage X"}]');
$stat1 = array_column($field($m, 'GenPreview'), 'Status'); $m->fieldUpdates = [];
$m->BuildSkeleton(true, '[{"Label":"Etage X"}]', '[{"Label":"Raum Y","LevelLabel":"Etage X"}]');
$stat2 = array_column($field($m, 'GenPreview'), 'Status');
check('Anzeige „Status“ englisch: new, danach already exists', $stat1 === ['new', 'new'] && $stat2 === ['already exists', 'already exists'], json_encode([$stat1, $stat2]));
$tree(); $m = $mod('de'); $m->BuildSkeleton(true, '[{"Label":"Etage X"}]', '[{"Label":"Raum Y","LevelLabel":"Etage X"}]');
$s1 = array_column($field($m, 'GenPreview'), 'Status'); $m->fieldUpdates = [];
$r2 = $m->BuildSkeleton(true, '[{"Label":"Etage X"}]', '[{"Label":"Raum Y","LevelLabel":"Etage X"}]');
$s2 = array_column($field($m, 'GenPreview'), 'Status');
check('Anzeige „Status“ deutsch: neu, danach vorhanden', $s1 === ['neu', 'neu'] && $s2 === ['vorhanden', 'vorhanden'], json_encode([$s1, $s2]));
check('zweiter Lauf legt nichts doppelt an (Zusammenfassung zählt 0 neu), deutsch', $r2 === '✅ Angelegt: 1 Etage(n) (0 neu), 1 Raum/Räume (0 neu).', $r2);
$tree(); $m = $mod('en'); $m->AddRoomRows('[]', '', 1, 20, 'Etage 1', 'etage_raum'); $gr = $field($m, 'GenRooms');
check('Geschoss.Raum: 20 Zeilen „1.01“ bis „1.20“ unabhängig von der Sprache', count($gr) === 20 && $gr[0]['Label'] === '1.01' && $gr[19]['Label'] === '1.20' && $gr[0]['LevelLabel'] === 'Etage 1');

// ---------------------------------------------------------------------------
echo "Block 4  Sprache ändert nie die Logik\n";
$structure = function (string $lang) use ($tree, $mod) { $tree(); $m = $mod($lang); $j = json_decode($m->GetStructure(), true); unset($j['structureChangedAt'], $j['instanceID']); return json_encode($j); };
check('Vertrag RAUM_GetStructure liefert in beiden Sprachen dasselbe', $structure('de') === $structure('en'));
$created = function (string $lang) use ($tree, $mod) {
    $tree(); $m = $mod($lang);
    $m->BuildSkeleton(true, '[{"Label":"Etage X"}]', '[{"Label":"Raum Y","LevelLabel":"Etage X"},{"Label":"1.01","LevelLabel":"Etage X"}]');
    $o = []; foreach ($GLOBALS['OBJ'] as $id => $x) { if ($id > 90000) { $o[] = [$x['name'], $x['ident'], $x['parent'], $x['pos']]; } }
    return json_encode($o);
};
check('Anlegen erzeugt in beiden Sprachen dieselben Kategorien (Namen, Kennungen, Eltern, Positionen)', $created('de') === $created('en'));
$rename = function (string $lang) use ($tree, $mod) { $tree(); $m = $mod($lang); $m->ApplyNamingFixes('[{"Anwenden":true,"Vorschlag":"Kitchen 3","ObjectID":103}]'); return IPS_GetName(103); };
check('Umbenennen wirkt in beiden Sprachen gleich', $rename('de') === 'Kitchen 3' && $rename('en') === 'Kitchen 3');
$rt = function (string $lang) use ($tree, $mod) {
    $tree(); mkcat(110, 'Kitchen', 100); mkcat(111, 'Küche', 100); mkcat(112, 'Büro', 100); mkcat(113, 'Basement', 100); mkcat(114, 'Wohnzimmer', 100);
    $m = $mod($lang); $j = json_decode($m->GetStructure(), true); $o = []; foreach ($j['rooms'] as $r) { $o[$r['label']] = $r['roomType']; } return $o;
};
$rtEn = $rt('en');
check('Raumtyp wird für deutsche UND englische Namen erkannt, unabhängig von der Sprache', $rtEn === $rt('de') && $rtEn['Kitchen'] === 'kueche' && $rtEn['Küche'] === 'kueche' && $rtEn['Büro'] === 'buero' && $rtEn['Basement'] === 'keller' && $rtEn['Wohnzimmer'] === 'wohnzimmer');

// ---------------------------------------------------------------------------
echo "Block 5  Laufzeit (Stolperstein 24)\n";
foreach (['de', 'en'] as $lang) {
    $tree(); $GLOBALS['TRANSLATE_CALLS'] = 0; $m = $mod($lang);
    $t0 = microtime(true);
    $m->GetConfigurationForm();
    $calls = $GLOBALS['TRANSLATE_CALLS'];
    check("Formular ($lang): höchstens 200 Translate()-Aufrufe (hier $calls)", $calls <= 200);
}
$t0 = microtime(true);
for ($i = 0; $i < 150; $i++) { json_decode((string) file_get_contents($MODDIR . '/locale.json'), true); }
$ms = (microtime(true) - $t0) * 1000;
check(sprintf('150 Aufrufe, die je locale.json lesen und zerlegen, dauern %.0f ms (unter 500 ms)', $ms), $ms < 500);
$tree(); $GLOBALS['TRANSLATE_CALLS'] = 0; $m = $mod('de'); $m->RefreshStructure();
check('Einlesen im Formular braucht höchstens 10 Übersetzungen (hier ' . $GLOBALS['TRANSLATE_CALLS'] . ')', $GLOBALS['TRANSLATE_CALLS'] <= 10);
$tree(); $GLOBALS['TRANSLATE_CALLS'] = 0; $m = $mod('de'); $m->GetStructure();
check('Vertrag RAUM_GetStructure() übersetzt nichts (Aufrufe durch andere Module, ggf. zyklisch)', $GLOBALS['TRANSLATE_CALLS'] === 0);

// ---------------------------------------------------------------------------
echo "Block 6  Dateihygiene\n";
check('locale.json ist gültig und hat nur den Abschnitt „de“', json_last_error() === JSON_ERROR_NONE && array_keys($localeFile['translations']) === ['de']);
check('keine Mojibake-Reste', !preg_match('/Ã|â€/u', $src . $formRaw . json_encode($de)));
check('README.en.md ist vorhanden', is_file(dirname($MODDIR) . '/README.en.md'));
check('Kennungen unverändert: Eigenschaften und Funktionen', strpos($src, "RegisterPropertyInteger('RootCategoryID'") !== false && strpos($src, "RegisterPropertyString('Levels'") !== false && strpos($src, "RegisterPropertyString('FormLayout'") !== false && preg_match('/"prefix":\s*"RAUM"/', (string) file_get_contents($MODDIR . '/module.json')) === 1);

echo "\n" . ($FAIL === 0 ? "ALLES BESTANDEN ($PASS Prüfungen)\n" : "$FAIL FEHLSCHLÄGE, $PASS bestanden\n");
exit($FAIL === 0 ? 0 : 1);
