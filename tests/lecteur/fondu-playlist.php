<?php
// Banc d'essai : rend les fenêtres « Fondu de volume » et « Ajouter à une playlist de l'appareil » à côté du « Mode de lecture » (même présentation).
// Usage : php tests/lecteur/fondu-playlist.php <studio|standard> > /tmp/fp.html (simulateur lancé sur 127.0.0.1:9529)
$racine = sys_get_temp_dir() . '/evs-fp-' . getmypid();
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
class cmdFacticeFp { public $id; public $v; public function __construct($id, $v) { $this->id = $id; $this->v = $v; } public function getId() { return $this->id; } public function execCmd() { return $this->v; } public function getLogicalId() { return 'x'; } }

/** Équipement factice relié au simulateur */
class eversoloFp extends eversolo {
	public $cfg = array(); public $cache = array();
	public function getId() { return 12; }
	public function getHumanName() { return '[Salon][Eversolo]'; }
	public function getConfiguration($k = '', $d = '') { return $k === '' ? $this->cfg : (isset($this->cfg[$k]) ? $this->cfg[$k] : $d); }
	public function getCache($k = '', $d = null) { return isset($this->cache[$k]) ? $this->cache[$k] : $d; }
	public function setCache($k, $v = null) { $this->cache[$k] = $v; }
	public function hasRight($d) { return true; }
	public function aCapacite($c) { return true; }
	public function getApi($delai = 3.0) { return new eversoloApi('127.0.0.1', 9529, 2); }
	/** Playlists d'exemple (sans lecteur) */
	public function podcastsMoteurs() { return true; }
	public function listePlaylists($pochettes = true, $api = null) { return array(array('id' => 7, 'nom' => 'Soirée jazz', 'morceaux' => 12, 'pochette' => '', 'idTitre' => 0), array('id' => 9, 'nom' => 'Une playlist au nom très long pour vérifier la coupure du texte sur mobile', 'morceaux' => 1, 'pochette' => '', 'idTitre' => 5)); }
	public function getCmd($type = null, $lid = null, $v = null, $m = false) {
		$valeurs = array('titre' => 'Un titre de test assez long pour voir la coupure en mobile', 'mode_lecture' => 'Répéter tout', 'mode_lecture_choisir' => '', 'redemarrer' => '');
		return isset($valeurs[$lid]) ? new cmdFacticeFp(100 + array_search($lid, array_keys($valeurs)), $valeurs[$lid]) : null;
	}
}
$eq = new eversoloFp();
$eq->cfg = array('affichage' => $argv[1] === 'standard' ? 'standard' : 'studio', 'reglagesModifiables' => 1, 'fonduEtat' => 'actif', 'fonduMode' => 'fin', 'fonduFinDuree' => 8, 'fonduDebutDuree' => 4);
$eq->cache['playlistTitre'] = array('type' => 1, 'id' => 5);
$eq->cache['modeLecturePresent'] = true;
$css = file_get_contents(__DIR__ . '/../../core/template/eversolo.lecteur.css') . file_get_contents(__DIR__ . '/../../core/template/eversolo.listes.css');
$classe = $argv[1] === 'standard' ? 'evs-std' : 'evs-studio';
echo '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><link rel="stylesheet" href="/fa/css/all.min.css"><style>body{margin:0;font:14px sans-serif;background:#1d1f22;color:#eee}.cadre{padding:10px;border:1px solid #444;margin:8px;max-width:640px}' . $css . '</style></head><body>'
	. '<div class="cadre" id="modes">' . $eq->htmlListe('modes') . '</div>'
	. '<div class="cadre" id="fondu">' . $eq->htmlListe('fondu') . '</div>'
	. '<div class="cadre" id="playlists">' . $eq->htmlListe('playlists') . '</div>'
	. '<div class="cadre" id="ajout">' . $eq->htmlListe('playlistAjout') . '</div>'
	. '<div class="cadre" id="redem">' . $eq->htmlListe('redemarrer') . '</div>'
	. '<div class="cadre" id="entrees">' . $eq->htmlListe('modes') . '</div>'
	. '<div class="cadre" id="podcasts">' . $eq->htmlListe('podcasts') . '</div></body></html>';
exec('rm -rf ' . escapeshellarg($racine));
