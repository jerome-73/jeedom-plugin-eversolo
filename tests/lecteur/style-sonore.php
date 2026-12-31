<?php
// Banc d'essai : réglages avancés du vrai plugin (htmlListe) avec les onglets « Style sonore » et « Qualité », faux ajax relié au simulateur.
// Usage : php -S 127.0.0.1:8092 tests/lecteur/style-sonore.php   puis http://127.0.0.1:8092/?affichage=studio|nuit|standard&couleur=foret&sombre=1&l=760[&lecture=1][&charge=1] (simulateur sur 127.0.0.1:9529 ; 9530 et 8 profils avec charge)
$racine = sys_get_temp_dir() . '/evs-st-banc';
if (!is_dir($racine . '/plugins/eversolo')) {
	@mkdir($racine . '/core/php', 0777, true);
	@mkdir($racine . '/plugins/eversolo', 0777, true);
	file_put_contents($racine . '/core/php/core.inc.php', '<?php
if (!function_exists("__")) { function __($t, $f = "") { return $t; } }
class eqLogic {}
class cmd {}
class log { public static function add() {} }
class jeedom { public static function getTmpFolder($p) { return sys_get_temp_dir() . "/evs-st-banc/tmp"; } }
class cache { public static function byKey($k) { return new cache(); } public function getValue($d = null) { return $d; } public static function set() {} }
class config { public static function byKey($k, $p = "core", $d = "") { return $d; } }
');
}
exec('rm -rf ' . escapeshellarg($racine . '/plugins/eversolo/core') . ' ' . escapeshellarg($racine . '/plugins/eversolo/desktop') . ' && cp -r ' . escapeshellarg(realpath(__DIR__ . '/../../core')) . ' ' . escapeshellarg(realpath(__DIR__ . '/../../desktop')) . ' ' . escapeshellarg($racine . '/plugins/eversolo/'));
require_once $racine . '/plugins/eversolo/core/class/eversolo.class.php';
require __DIR__ . '/../commun.php';

/** Commande info factice : renvoie toujours la valeur donnée */
class cmdBanc { public $v; public $id; public function __construct($v, $id = 1) { $this->v = $v; $this->id = $id; } public function execCmd() { return $this->v; } public function getId() { return $this->id; } }

/** Équipement factice relié au simulateur (tous les droits, modification autorisée) */
class eversoloSt extends eversolo {
	public function getId() { return 12; }
	public function getConfiguration($k = '', $d = '') { $c = array('formatBoutons' => isset($_GET['format']) && $_GET['format'] === 'rect' ? 'rectangulaire' : 'arrondi', 'affichage' => (isset($_GET['affichage']) && in_array($_GET['affichage'], array('standard', 'nuit'), true)) ? $_GET['affichage'] : 'studio', 'couleur' => isset($_GET['couleur']) ? $_GET['couleur'] : 'ocean'); return isset($c[$k]) ? $c[$k] : $d; }
	public function getCache($k = '', $d = null) { return $d; }
	public function hasRight($x) { return true; }
	public function reglagesNiveau() { return isset($_GET['lecture']) ? 0 : 1; }
	public function aCapacite($c) { return true; }
	public function rafraichir($avecEntreesSorties = true, $depuisDemon = false, $etatBrut = null) { }
	public function setCache($k, $v = null, $d = null) { }
	public function getApi($delai = 3.0) { return new eversoloApi('127.0.0.1', isset($_GET['charge']) ? 9530 : 9529, 2); }
	public function nombrePlateformes($type) { return 3; }
	public function getCmd($type = null, $lid = null, $v = null, $m = false) {
		$valeurs = array('origine' => 'Amazon Music', 'source' => 'Lecteur interne', 'sortie' => 'XLR/RCA', 'dsp' => 1, 'style_sonore' => 0, 'egaliseur' => 0, 'caisson' => 0);
		return isset($valeurs[$lid]) ? new cmdBanc($valeurs[$lid], 500 + array_search($lid, array_keys($valeurs))) : null;
	}
	public function checkAndUpdateCmd($l, $v, $d = null, ...$a) { }
}
$eq = new eversoloSt();
$chemin = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (substr($chemin, -17) === 'eversolo.ajax.php') {
	header('Content-Type: application/json');
	try {
		switch ($_POST['action']) {
			case 'styleSonoreEtat': $r = $eq->styleSonoreEtat((string) $_POST['sortie']); break;
			case 'styleSonoreEcrire': $r = $eq->styleSonoreEcrire($_POST['sortie'], $_POST['nom'], $_POST['valeur'], intval($_POST['index'])); break;
			case 'styleSonoreReinit': $r = $eq->styleSonoreReinit($_POST['sortie']); break;
			case 'listeHtml': $r = $eq->htmlListe('reglages', true); break;
			case 'qualiteEtat': $r = $eq->qualiteEtat($_POST['service']); break;
			case 'qualiteChoix': $eq->qualiteChoix($_POST['service'], $_POST['qualite']); $r = true; break;
			default: throw new Exception('action inconnue');
		}
		echo json_encode(array('state' => 'ok', 'result' => $r));
	} catch (Exception $e) {
		echo json_encode(array('state' => 'error', 'result' => $e->getMessage()));
	}
	return true;
}
// Boutons comme les thèmes Jeedom (angles droits, ombre) : les fenêtres doivent garder leur propre graphisme
$sombre = isset($_GET['sombre']);
$l = isset($_GET['l']) ? max(280, intval($_GET['l'])) : 760;
echo '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font:14px "Lato","Segoe UI",Arial,sans-serif;background:' . ($sombre ? '#0c0e12' : '#cfd3d8') . '}'
	. '.cadre{width:' . $l . 'px;max-width:100%;box-sizing:border-box;background:' . ($sombre ? '#1b1d22;color:#ddd' : '#fff;color:#333') . ';margin:0 0 14px;border-radius:10px;overflow:hidden;display:block}.titre{background:#3c4652;color:#fff;padding:10px 16px;font-size:15px}'
	. 'button{border-radius:0!important;box-shadow:1px 1px 3px rgba(0,0,0,.4)}</style></head><body' . ($sombre ? ' data-theme="core2019_Dark"' : '') . '>'
	. '<script>window.jQuery = function (z) { return { html: function (h) { z.innerHTML = h; z.querySelectorAll("script").forEach(function (v) { var n = document.createElement("script"); n.textContent = v.textContent; v.replaceWith(n) }) } } }</script>'
	. '<div class="cadre"><div class="titre">Réglages avancés</div><div>' . $eq->htmlListe('reglages') . '</div></div></body></html>';
