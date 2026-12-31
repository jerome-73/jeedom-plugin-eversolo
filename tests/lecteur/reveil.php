<?php
// Banc d'essai : onglet « Réveil » des réglages avancés, vrai plugin (htmlListe) et faux ajax ; réglages gardés dans un fichier par essai (cookie « essai »).
// Usage : php -S 127.0.0.1:8093 tests/lecteur/reveil.php   puis http://127.0.0.1:8093/?affichage=studio|nuit|standard&couleur=foret&sombre=1&l=760[&db=1][&eteint=1][&wifi=1][&demon=0][&profane=1][&vide=1][&option=0][&jeedom=1 : fenêtre de choix de Jeedom imitée] (simulateur sur 127.0.0.1:9529)
$racine = sys_get_temp_dir() . '/evs-rv-banc';
if (!is_dir($racine . '/plugins/eversolo')) {
	@mkdir($racine . '/core/php', 0777, true);
	@mkdir($racine . '/plugins/eversolo', 0777, true);
	file_put_contents($racine . '/core/php/core.inc.php', '<?php
if (!function_exists("__")) { function __($t, $f = "") { return $t; } }
class eqLogic {}
class cmd {}
class log { public static function add() {} }
class jeedom { public static function getTmpFolder($p) { return "/tmp/evs-rv-banc/tmp"; } }
class cacheValeur { public $v; public function __construct($v) { $this->v = $v; } public function getValue($d = null) { return $this->v === null ? $d : $this->v; } }
class cache { public static function byKey($k) { return new cacheValeur(banc()["cache"][$k] ?? null); } public static function set($k, $v, $d = 0) { $b = banc(); $b["cache"][$k] = $v; banc($b); } }
class config { public static function byKey($k, $p = "core", $d = "") { return $d; } }
');
}
exec('rm -rf ' . escapeshellarg($racine . '/plugins/eversolo/core') . ' ' . escapeshellarg($racine . '/plugins/eversolo/desktop') . ' && cp -r ' . escapeshellarg(realpath(__DIR__ . '/../../core')) . ' ' . escapeshellarg(realpath(__DIR__ . '/../../desktop')) . ' ' . escapeshellarg($racine . '/plugins/eversolo/'));
/** État du banc (configuration et cache) ; écrit $b s'il est donné ; @return array */
function banc($b = null) {
	$f = sys_get_temp_dir() . '/evs-rv-' . preg_replace('/[^a-z0-9]/', '', (string) ($_COOKIE['essai'] ?? '')) . '.json';
	if ($b !== null) { file_put_contents($f, json_encode($b), LOCK_EX); }
	return ($b ?? json_decode((string) @file_get_contents($f), true) ?: array()) + array('cache' => array(), 'conf' => array());
}
if (isset($_GET['vide'])) { banc(array('cache' => array(), 'conf' => array())); }
/** Administrateur, sauf ?profane=1 */
function isConnect($r = '') { return !isset($_GET['profane']); }
/** Scénarios factices de Jeedom */
class scenario {
	public $id; public $nom;
	public function __construct($id, $nom) { $this->id = $id; $this->nom = $nom; }
	public static function all() { return array(new self(3, '[Salon][Lumières]Éclairage doux du matin'), new self(7, '[Salon]Allumer l\'ampli'), new self(12, '[Aucun]Test')); }
	public static function byId($id) { foreach (self::all() as $s) { if ($s->id == $id) return $s; } return null; }
	public function getId() { return $this->id; }
	public function getHumanName() { return $this->nom; }
}
require_once $racine . '/plugins/eversolo/core/class/eversolo.class.php';
require __DIR__ . '/../commun.php';
@mkdir($racine . '/tmp', 0777, true);

/** Commande info factice : renvoie toujours la valeur donnée */
class cmdBanc { public $v; public $id; public function __construct($v, $id = 1) { $this->v = $v; $this->id = $id; } public function execCmd() { return $this->v; } public function getId() { return $this->id; } }

/** Équipement factice relié au simulateur */
class eversoloRv extends eversolo {
	private $conf;
	public function __construct() {
		$this->conf = banc()['conf'] + array('reveilProgressif' => isset($_GET['option']) ? 'non' : 'oui', 'formatBoutons' => ($_GET['format'] ?? '') === 'rect' ? 'rectangulaire' : 'arrondi', 'affichage' => $_GET['affichage'] ?? 'studio', 'couleur' => $_GET['couleur'] ?? 'foret', 'nuitSombre' => isset($_GET['sombre']) ? 1 : 0, 'uniteVolume' => isset($_GET['db']) ? 'db' : 'pourcent', 'liaisonManuelle' => isset($_GET['wifi']) ? 'wifi' : 'lan', 'mac' => '02:00:00:00:00:01');
	}
	public function getId() { return 12; }
	public function getHumanName($a = false, $b = false) { return '[Salon][Eversolo]'; }
	public function getConfiguration($k = '', $d = '') { return isset($this->conf[$k]) ? $this->conf[$k] : $d; }
	public function setConfiguration($k, $v) { $this->conf[$k] = $v; }
	public function save($direct = false) { $b = banc(); $b['conf']['reveil'] = $this->conf['reveil']; banc($b); }
	public function getCache($k = '', $d = null) { $c = array('pasDb' => 0.5, 'volumeMax' => 200); return $c[$k] ?? $d; }
	public function setCache($k, $v = null, $d = null) { }
	public function hasRight($x) { return true; }
	public function reglagesNiveau() { return 1; }
	public function aCapacite($c) { return true; }
	public function rafraichir($avecEntreesSorties = true, $depuisDemon = false, $etatBrut = null) { }
	public function getApi($delai = 3.0) { return new eversoloApi('127.0.0.1', 9529, 2); }
	public function nombrePlateformes($type) { return 3; }
	public function internetRadioDisponible() { return true; }
	public function getCmd($type = null, $lid = null, $v = null, $m = false) {
		$valeurs = array('etat' => isset($_GET['eteint']) ? '0' : '1', 'origine' => 'Qobuz', 'source' => 'Lecteur interne', 'sortie' => 'XLR/RCA', 'dsp' => 1, 'style_sonore' => 0, 'egaliseur' => 0, 'caisson' => 0);
		return $type !== 'action' && isset($valeurs[$lid]) ? new cmdBanc($valeurs[$lid], 500 + array_search($lid, array_keys($valeurs))) : null;
	}
	public function checkAndUpdateCmd($l, $v, $d = null, ...$a) { $b = banc(); $b['cache']['info::' . $l] = $v; banc($b); }
}
if (!isset($_GET['demon'])) { file_put_contents(eversoloRv::fichierPid(), getmypid()); } else { @unlink(eversoloRv::fichierPid()); }
$eq = new eversoloRv();
$chemin = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (substr($chemin, -17) === 'eversolo.ajax.php') {
	header('Content-Type: application/json');
	parse_str((string) parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_QUERY), $page);
	$_GET = array_diff_key($page, array('vide' => 1));
	$eq = new eversoloRv();
	try {
		switch ($_POST['action']) {
			case 'reveilEtat': $r = $eq->reveilEtat(); break;
			case 'reveilEcrire': $r = $eq->reveilEcrire($_POST['cle'], $_POST['valeur'], $_POST['unite']); break;
			case 'reveilChoix': $r = $eq->reveilChoix($_POST['liste']); break;
			case 'reveilAgir': $r = $eq->reveilAgir($_POST['act']); break;
			case 'listeHtml': $r = $eq->htmlListe('reglages', true); break;
			default: throw new Exception('action inconnue');
		}
		echo json_encode(array('state' => 'ok', 'result' => $r));
	} catch (Exception $e) {
		echo json_encode(array('state' => 'error', 'result' => $e->getMessage()));
	}
	return true;
}
if ($chemin !== '/') { return false; }
// Boutons comme les thèmes Jeedom (angles droits, ombre) : les fenêtres doivent garder leur propre graphisme
$sombre = isset($_GET['sombre']);
$l = isset($_GET['l']) ? max(280, intval($_GET['l'])) : 760;
echo '<!DOCTYPE html><html><head><link rel="icon" href="data:,"><link rel="stylesheet" href="/tests/tuile/fa/css/all.min.css"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font:14px "Lato","Segoe UI",Arial,sans-serif;background:' . ($sombre ? '#0c0e12' : '#cfd3d8') . '}'
	. '.cadre{width:' . $l . 'px;max-width:100%;box-sizing:border-box;background:' . ($sombre ? '#1b1d22;color:#ddd' : '#fff;color:#333') . ';margin:0 0 14px;border-radius:10px;overflow:hidden;display:block}.titre{background:#3c4652;color:#fff;padding:10px 16px;font-size:15px}'
	. 'button{border-radius:0!important;box-shadow:1px 1px 3px rgba(0,0,0,.4)}</style></head><body' . ($sombre ? ' data-theme="core2019_Dark"' : '') . '>'
	// Imitation de la fenêtre de choix d'un scénario de Jeedom : s'ouvre après 200 ms, rend human et id
	. (isset($_GET['jeedom']) ? '<script>window.jeedom = { scenario: { getSelectModal: function (o, fin) { setTimeout(function () { var d = document.createElement("div"); d.id = "mod_insertScenarioValue"; d.className = "jeeDialog"; d.style.cssText = "position:fixed;top:80px;left:80px;width:400px;height:120px;background:#fff;color:#000;z-index:5"; d.innerHTML = "<button id=valider>Valider</button>"; document.body.appendChild(d); d.firstChild.onclick = function () { d.remove(); fin({ human: "#[Salon]Allumer l\\\'ampli#", id: "7" }) } }, 200) } } }</script>' : '')
	. '<script>window.jQuery = function (z) { return { html: function (h) { z.innerHTML = h; z.querySelectorAll("script").forEach(function (v) { var n = document.createElement("script"); n.textContent = v.textContent; v.replaceWith(n) }) } } }</script>'
	. '<div class="cadre' . (isset($_GET['jeedom']) ? ' jeeDialog" style="position:relative;z-index:1110' : '') . '"><div class="titre">Réglages avancés</div><div>' . $eq->htmlListe('reglages') . '</div></div></body></html>';
