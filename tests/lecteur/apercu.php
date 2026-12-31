<?php
// Banc d'essai : rend les fenêtres Paroles, Favoris et l'historique du lecteur (fenêtre Services) avec le simulateur.
// Usage : php tests/lecteur/apercu.php <studio|standard> <titre-avec-paroles 0|1> > /tmp/apercu.html (simulateur lancé sur 127.0.0.1:9529)
$racine = sys_get_temp_dir() . '/evs-apercu-' . getmypid();
@mkdir($racine . '/core/php', 0777, true);
@mkdir($racine . '/plugins/eversolo', 0777, true);
file_put_contents($racine . '/core/php/core.inc.php', '<?php
if (!function_exists("__")) { function __($t, $f = "") { return $t; } }
class eqLogic {}
class cmd {}
class log { public static function add() {} }
class cache { public static function byKey($k) { return new cache(); } public function getValue($d = null) { return $d; } public static function set() {} }
class config { public static function byKey($k, $p = "core", $d = "") { return $d; } }
');
exec('cp -r ' . escapeshellarg(realpath(__DIR__ . '/../../core')) . ' ' . escapeshellarg(realpath(__DIR__ . '/../../desktop')) . ' ' . escapeshellarg($racine . '/plugins/eversolo/'));
require_once $racine . '/plugins/eversolo/core/class/eversolo.class.php';
require __DIR__ . '/../commun.php';

/** Commande factice : identifiant et valeur fixes */
class cmdFactice { public $id; public $v; public function __construct($id, $v) { $this->id = $id; $this->v = $v; } public function getId() { return $this->id; } public function execCmd() { return $this->v; } }

/** Équipement factice relié au simulateur */
class eversoloApercu extends eversolo {
	public $cfg = array(); public $cache = array();
	public function getId() { return 12; }
	public function getHumanName() { return '[Salon][Eversolo]'; }
	public function getConfiguration($k = '', $d = '') { return $k === '' ? $this->cfg : (isset($this->cfg[$k]) ? $this->cfg[$k] : $d); }
	public function getCache($k = '', $d = null) { return isset($this->cache[$k]) ? $this->cache[$k] : $d; }
	public function setCache($k, $v = null) { $this->cache[$k] = $v; }
	public function hasRight($d) { return true; }
	public function aCapacite($c) { return true; }
	public function getApi($delai = 3.0) { return new eversoloApi('127.0.0.1', 9529, 2); }
	public function getCmd($type = null, $lid = null, $v = null, $m = false) {
		$valeurs = array('titre' => 'Un titre de test assez long pour voir la coupure en mobile', 'artiste' => 'Groupe factice', 'position' => 4, 'statut' => 'Lecture');
		return isset($valeurs[$lid]) ? new cmdFactice(100 + array_search($lid, array_keys($valeurs)), $valeurs[$lid]) : null;
	}
}
$eq = new eversoloApercu();
$eq->cfg = array('affichage' => $argv[1] === 'standard' ? 'standard' : 'studio', 'reglagesModifiables' => 1, 'veilleEmpecher' => '1');
$eq->cache['parolesTitre'] = array('id' => intval($argv[2]) === 1 ? 1 : 2, 'type' => 3, 'recherche' => true, 'dureeMs' => 0);
$h = function ($t) { return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8'); };
$section = function ($titre, $aide = '') use ($h) { return '<div class="evs-section">' . $h($titre) . '</div>'; };
$m = new ReflectionMethod('eversolo', 'htmlHistoriqueLecteur'); $m->setAccessible(true);
$histo = $m->invoke($eq, $section, $h, 'streaming', array('Tidal', 'Amazon Music', 'Qobuz', 'Apple Music'));
$css = file_get_contents(__DIR__ . '/../../core/template/eversolo.lecteur.css') . file_get_contents(__DIR__ . '/../../core/template/eversolo.listes.css');
echo '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><style>body{margin:0;font:14px sans-serif;background:#1d1f22;color:#eee}.cadre{padding:10px;border-bottom:4px solid #555}</style></head><body>'
	. '<div class="cadre" id="paroles">' . $eq->htmlListe('paroles') . '</div>'
	. '<div class="cadre" id="veille">' . $eq->htmlListe('veille') . '</div>'
	. '<div class="cadre" id="favoris">' . $eq->htmlListe('favoris') . '</div>'
	. '<div class="cadre evs-modale evs-studio" id="histo"><style>' . $css . '</style>' . $histo . '</div>'
	. '<script>(function () { var m = document.getElementById(\'histo\'); ' . eversolo::scriptHistorique(12) . '})()</script></body></html>';
exec('rm -rf ' . escapeshellarg($racine));
