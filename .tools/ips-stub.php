<?php
/**
 * ips-stub.php — gemeinsamer Simulations-Baustein der Prüfstände (OHNE laufendes Symcon).
 *
 * Simuliert IPSModule (Properties, Attribute, UpdateFormField, Translate) und die wenigen IPS-Funktionen,
 * die die Raumstruktur braucht, samt einem kleinen Objektbaum aus Kategorien.
 *
 * Sprache: $GLOBALS['RAUM_LANG'] = 'de' (Locale de: locale.json liefert die deutschen Texte) oder 'en'
 * (Quelltext bleibt stehen, wie in Symcon bei Locale en).
 * Modulordner: Umgebungsvariable RAUM_MODULE_DIR (für Mutationstests), sonst ../Raumstruktur.
 */

date_default_timezone_set('Europe/Berlin');

$MODDIR = getenv('RAUM_MODULE_DIR') ?: dirname(__DIR__) . '/Raumstruktur';
$GLOBALS['RAUM_LANG'] = 'de';
$GLOBALS['TRANSLATE_CALLS'] = 0;
$GLOBALS['LOCALE_DE'] = json_decode((string) file_get_contents($MODDIR . '/locale.json'), true)['translations']['de'] ?? [];

const OBJECTTYPE_CATEGORY = 0;
const OBJECTTYPE_INSTANCE = 1;
const OBJECTTYPE_VARIABLE = 2;
const OBJECTTYPE_SCRIPT = 3;
const OBJECTTYPE_MEDIA = 5;
const OBJECTTYPE_LINK = 6;
const KL_NOTIFY = 10203;

$GLOBALS['OBJ'] = [];          // id => ['type','name','parent','ident','pos']
$GLOBALS['NEXT_ID'] = 90000;

function mkcat(int $id, string $name, int $parent = 0, string $ident = '', int $pos = 0): void
{
    $GLOBALS['OBJ'][$id] = ['type' => OBJECTTYPE_CATEGORY, 'name' => $name, 'parent' => $parent, 'ident' => $ident, 'pos' => $pos];
}

function mkinst(int $id, string $name, int $parent, string $module = ''): void
{
    $GLOBALS['OBJ'][$id] = ['type' => OBJECTTYPE_INSTANCE, 'name' => $name, 'parent' => $parent, 'ident' => '', 'pos' => 0, 'module' => $module];
}
function mkvar(int $id, string $name, int $parent, int $vartype = 2, string $profile = ''): void
{
    $GLOBALS['OBJ'][$id] = ['type' => OBJECTTYPE_VARIABLE, 'name' => $name, 'parent' => $parent, 'ident' => '', 'pos' => 0, 'vartype' => $vartype, 'profile' => $profile];
}
function mklink(int $id, string $name, int $parent, int $target): void
{
    $GLOBALS['OBJ'][$id] = ['type' => OBJECTTYPE_LINK, 'name' => $name, 'parent' => $parent, 'ident' => '', 'pos' => 0, 'target' => $target];
}

function mkscript(int $id, string $name, int $parent, int $art = 0, string $inhalt = ''): void
{
    $GLOBALS['OBJ'][$id] = ['type' => OBJECTTYPE_SCRIPT, 'name' => $name, 'parent' => $parent, 'ident' => '', 'pos' => 0, 'art' => $art, 'content' => $inhalt];
}
function mkmedia(int $id, string $name, int $parent, int $art, string $datei): void
{
    $GLOBALS['OBJ'][$id] = ['type' => OBJECTTYPE_MEDIA, 'name' => $name, 'parent' => $parent, 'ident' => '', 'pos' => 0, 'art' => $art, 'file' => $datei];
}

class IPSModule
{
    public $timers = [];
    public $logs = [];
    public function RegisterTimer($n, $ms, $script) { $this->timers[$n] = $this->timers[$n] ?? $ms; }
    public function SetTimerInterval($n, $ms) { $this->timers[$n] = $ms; }
    public function LogMessage($text, $type) { $this->logs[] = $text; }
    public $props = [];
    public $attrs = [];
    public $fieldUpdates = [];
    public $InstanceID = 12345;

    public function __construct(int $id = 12345) { $this->InstanceID = $id; }
    public function Create() {}
    public function ApplyChanges() {}
    public function RegisterPropertyString($n, $v) { $this->props[$n] = $this->props[$n] ?? $v; }
    public function RegisterPropertyInteger($n, $v) { $this->props[$n] = $this->props[$n] ?? $v; }
    public function RegisterPropertyBoolean($n, $v) { $this->props[$n] = $this->props[$n] ?? $v; }
    public function ReadPropertyString($n) { return $this->props[$n] ?? ''; }
    public function ReadPropertyInteger($n) { return $this->props[$n] ?? 0; }
    public function ReadPropertyBoolean($n) { return $this->props[$n] ?? false; }
    public function RegisterAttributeString($n, $v) { $this->attrs[$n] = $this->attrs[$n] ?? $v; }
    public function RegisterAttributeInteger($n, $v) { $this->attrs[$n] = $this->attrs[$n] ?? $v; }
    public function RegisterAttributeBoolean($n, $v) { $this->attrs[$n] = $this->attrs[$n] ?? $v; }
    public function ReadAttributeString($n) { return $this->attrs[$n] ?? ''; }
    public function ReadAttributeInteger($n) { return $this->attrs[$n] ?? 0; }
    public function ReadAttributeBoolean($n) { return $this->attrs[$n] ?? false; }
    public function WriteAttributeString($n, $v) { $this->attrs[$n] = $v; }
    public function WriteAttributeInteger($n, $v) { $this->attrs[$n] = $v; }
    public function WriteAttributeBoolean($n, $v) { $this->attrs[$n] = $v; }
    public function SetStatus($s) {}
    public $visuType = 0;
    public $visuValues = [];
    public function SetVisualizationType($t) { $this->visuType = $t; }
    public function UpdateVisualizationValue($v) { $this->visuValues[] = $v; }
    public function UpdateFormField($name, $param, $value) { $this->fieldUpdates[] = [$name, $param, $value]; }
    public function Translate($text)
    {
        $GLOBALS['TRANSLATE_CALLS']++;
        return $GLOBALS['RAUM_LANG'] === 'de' ? ($GLOBALS['LOCALE_DE'][$text] ?? $text) : $text;
    }
}

function IPS_GetLibrary($g)
{
    $lib = json_decode((string) file_get_contents(dirname(__DIR__) . '/library.json'), true);
    return ['Version' => $lib['version'], 'Build' => $lib['build']];
}
function IPS_GetKernelVersion() { return $GLOBALS['KERNEL'] ?? '9.0'; }
function IPS_ObjectExists($id) { return isset($GLOBALS['OBJ'][(int) $id]); }
function IPS_InstanceExists($id) { return isset($GLOBALS['OBJ'][$id]) && $GLOBALS['OBJ'][$id]['type'] === OBJECTTYPE_INSTANCE; }
function IPS_GetObject($id)
{
    $o = $GLOBALS['OBJ'][(int) $id] ?? ['type' => -1, 'ident' => '', 'pos' => 0, 'name' => '', 'parent' => 0];
    return ['ObjectType' => $o['type'], 'ObjectIdent' => $o['ident'], 'ObjectPosition' => $o['pos'], 'ObjectName' => $o['name'], 'ParentID' => $o['parent'], 'ObjectInfo' => $o['info'] ?? ''];
}
function IPS_GetName($id) { return $GLOBALS['OBJ'][(int) $id]['name'] ?? ''; }
function IPS_SetName($id, $n) { $GLOBALS['OBJ'][(int) $id]['name'] = $n; return true; }
function IPS_GetParent($id) { return $GLOBALS['OBJ'][(int) $id]['parent'] ?? 0; }
function IPS_GetChildrenIDs($p)
{
    $o = [];
    foreach ($GLOBALS['OBJ'] as $id => $x) { if ($x['parent'] === (int) $p) { $o[] = $id; } }
    return $o;
}
function IPS_CreateCategory() { $id = ++$GLOBALS['NEXT_ID']; mkcat($id, ''); return $id; }
function IPS_SetParent($id, $p) { $GLOBALS['OBJ'][(int) $id]['parent'] = (int) $p; return true; }
function IPS_SetIdent($id, $i) { $GLOBALS['OBJ'][(int) $id]['ident'] = $i; return true; }
function IPS_SetPosition($id, $p) { $GLOBALS['OBJ'][(int) $id]['pos'] = (int) $p; return true; }
function IPS_GetLink($id) { return ['TargetID' => $GLOBALS['OBJ'][(int) $id]['target'] ?? 0]; }
function IPS_VariableExists($id) { return ($GLOBALS['OBJ'][(int) $id]['type'] ?? -1) === OBJECTTYPE_VARIABLE; }
function IPS_GetVariable($id)
{
    $o = $GLOBALS['OBJ'][(int) $id];
    return ['VariableUpdated' => $o['updated'] ?? 0, 'VariableType' => $o['vartype'], 'VariableProfile' => $o['profile'], 'VariableCustomProfile' => ''];
}
function IPS_GetInstanceListByModuleID($g) { return []; }
function IPS_GetInstance($id) { return ['ConnectionID' => $GLOBALS['OBJ'][(int) $id]['connection'] ?? 0, 'ModuleInfo' => ['ModuleName' => $GLOBALS['OBJ'][(int) $id]['module'] ?? '', 'ModuleType' => $GLOBALS['OBJ'][(int) $id]['moduletype'] ?? 3]]; }
function IPS_GetInstanceList() { return array_keys(array_filter($GLOBALS['OBJ'], static fn($o) => $o['type'] === OBJECTTYPE_INSTANCE)); }
function IPS_GetConfiguration($id) { return json_encode(['Topic' => $GLOBALS['OBJ'][(int) $id]['topic'] ?? '']); }
function IPS_CreateLink() { $id = ++$GLOBALS['NEXT_ID']; mklink($id, '', 0, 0); return $id; }
function IPS_SetLinkTargetID($id, $t) { $GLOBALS['OBJ'][(int) $id]['target'] = (int) $t; return true; }
function IPS_DeleteLink($id) { unset($GLOBALS['OBJ'][(int) $id]); return true; }
function IPS_DeleteCategory($id) { unset($GLOBALS['OBJ'][(int) $id]); return true; }
function IPS_GetScriptList() { return array_keys(array_filter($GLOBALS['OBJ'], static fn($o) => $o['type'] === OBJECTTYPE_SCRIPT)); }
function IPS_GetScript($id) { return ['ScriptType' => $GLOBALS['OBJ'][(int) $id]['art'] ?? 0]; }
function IPS_GetScriptContent($id) { return $GLOBALS['OBJ'][(int) $id]['content'] ?? ''; }
function IPS_GetMedia($id) { return ['MediaType' => $GLOBALS['OBJ'][(int) $id]['art'] ?? 0, 'MediaFile' => $GLOBALS['OBJ'][(int) $id]['file'] ?? '']; }
function IPS_GetEventList() { return []; }
function GetValueFormatted($id) { return $GLOBALS['OBJ'][(int) $id]['value'] ?? ''; }
function IPS_GetObjectIDByIdent($i, $p) { return false; }

/**
 * Simuliert die Symcon-Konsole: sie übersetzt caption/confirm/label eines Formulars (aus form.json UND aus
 * GetConfigurationForm) selbst, wenn der Text in locale.json steht (SUITE.md Store-Checkliste 25). Das Modul
 * übersetzt sein Formular nicht selbst, deshalb prüfen die Prüfstände das, was der Nutzer sieht, hiermit.
 */
function consoleTranslate($node)
{
    if (!is_array($node)) { return $node; }
    foreach ($node as $k => $v) {
        if (is_string($k) && in_array($k, ['caption', 'confirm', 'label'], true) && is_string($v)) {
            $node[$k] = $GLOBALS['RAUM_LANG'] === 'de' ? ($GLOBALS['LOCALE_DE'][$v] ?? $v) : $v;
        } elseif (is_array($v)) {
            $node[$k] = consoleTranslate($v);
        }
    }
    return $node;
}
function consoleForm(IPSModule $m): array { return consoleTranslate(json_decode($m->GetConfigurationForm(), true)); }
