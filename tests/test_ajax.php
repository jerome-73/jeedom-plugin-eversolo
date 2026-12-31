<?php
/* Vrai fichier core/ajax/eversolo.ajax.php, avec un Jeedom factice qui charge les classes comme le vrai : la classe « eversolo » seulement, quand on l'utilise ;
 * les autres classes du plugin doivent être chargées par le plugin (sinon la fenêtre des sauvegardes ne répondait pas).
 * Usage : php tests/test_ajax.php */
$ok = 0; $ko = 0;
$verifier = function ($nom, $voulu, $obtenu) use (&$ok, &$ko) {
	if ($voulu === $obtenu) { $ok++; return; }
	$ko++; echo 'ÉCHEC : ' . $nom . "\n  voulu  : " . json_encode($voulu, JSON_UNESCAPED_UNICODE) . "\n  obtenu : " . json_encode($obtenu, JSON_UNESCAPED_UNICODE) . "\n";
};
$racine = sys_get_temp_dir() . '/evs-ajax-' . getmypid();
mkdir($racine . '/core/php', 0777, true); mkdir($racine . '/plugins/eversolo', 0777, true); mkdir($racine . '/data', 0777, true);
exec('cp -r ' . escapeshellarg(realpath(__DIR__ . '/../core')) . ' ' . escapeshellarg($racine . '/plugins/eversolo/core'));
file_put_contents($racine . '/core/php/core.inc.php', '<?php
if (!function_exists("__")) {
	function __($t, $f = "") { return $t; }
	function init($k, $d = "") { return $_REQUEST[$k] ?? $d; }
	function isConnect($r = "") { return $r === "" || getenv("EVS_ADMIN") === "1"; }
	function include_file() {}
	function unautorizedInDemo() {}
	// Comme Jeedom : la classe qui porte le nom du plugin, et sa commande
	spl_autoload_register(function ($c) { if (in_array($c, array("eversolo", "eversoloCmd"), true)) { require_once __DIR__ . "/../../plugins/eversolo/core/class/eversolo.class.php"; } });
	class ajax { public static function init($g = array()) {} public static function success($d = "") { echo json_encode(array("state" => "ok", "result" => $d)); exit; } public static function error($m = "", $c = 0) { echo json_encode(array("state" => "error", "result" => $m, "code" => $c)); exit; } }
	// Équipement 5, présent si le fichier equipement.json existe ; ses réglages y sont gardés d\'un appel à l\'autre
	class eqLogic {
		public $c;
		private static function un() { $f = __DIR__ . "/equipement.json"; if (!is_file($f)) { return null; } $e = new eversolo(); $e->c = json_decode(file_get_contents($f), true); return $e; }
		public static function byType($t, $a = false) { $e = self::un(); return $e === null ? array() : array($e); } public static function byId($i) { return intval($i) === 5 ? self::un() : false; }
		public function getId() { return 5; } public function getName() { return "Salon"; } public function getHumanName() { return "[Salon]"; } public function getEqType_name() { return "eversolo"; } public function getIsEnable() { return 1; } public function hasRight($d) { return true; }
		public function getConfiguration($k = "", $d = "") { return $k === "" ? $this->c : ($this->c[$k] ?? $d); } public function setConfiguration($k, $v) { $this->c[$k] = $v; return $this; }
		public function save($direct = false) { file_put_contents(__DIR__ . "/equipement.json", json_encode($this->c)); }
		public function getCmd($t = null, $l = null, $v = null, $m = false) { return $m ? array() : null; } public function getCache($k = "", $d = null) { return $d; } public function setCache($k, $v = null) {} public function refreshWidget() {} public function getDisplay($k = "", $d = "") { return $d; } public function setDisplay($k, $v) { return $this; }
	}
	class cmd {}
	class system { public static function kill($p) {} }
	class jeedom { public static function getTmpFolder($p) { return sys_get_temp_dir(); } }
	class log { public static function getPathToLog($l) { return __DIR__ . "/" . $l; } public static function add($p, $n, $t) { file_put_contents(__DIR__ . "/journal.txt", $n . " " . $t . "\n", FILE_APPEND); } }
	class cacheValeur { public function getValue($d = null) { return $d; } public function remove() {} }
	class cache { public static function byKey($k) { return new cacheValeur(); } public static function set() {} }
	class config { public static function byKey($k, $p = "core", $d = "") { return $d; } public static function save() {} public static function remove() {} }
	class plugin { public static function byId($i) { return new plugin(); } public function getInfo() { return array(); } }
	class utils { public static function encrypt($t) { return $t; } public static function decrypt($t) { return $t; } }
}
');
/** Un appel, dans son propre processus comme sur le serveur web ; @return array|string réponse décodée, sinon le texte brut */
$appel = function (array $donnees, $admin = true) use ($racine) {
	$code = '$_REQUEST = $_POST = $_GET = json_decode(' . var_export(json_encode($donnees), true) . ', true); $_SERVER["REQUEST_METHOD"] = "POST"; require ' . var_export($racine . '/plugins/eversolo/core/ajax/eversolo.ajax.php', true) . ';';
	exec('EVS_ADMIN=' . ($admin ? '1' : '0') . ' php -d display_errors=0 -d log_errors=0 -r ' . escapeshellarg($code) . ' 2>&1', $sortie);
	$texte = implode("\n", $sortie); $r = json_decode($texte, true);
	return is_array($r) ? $r : 'réponse illisible : ' . $texte;
};

// Sauvegardes : liste vide, création, liste, contenu refusé sans équipement, téléchargement, suppression
$verifier('Sauvegardes : liste vide', array('state' => 'ok', 'result' => array('nom' => '', 'liste' => array())), $appel(array('action' => 'sauvegardeListe')));
$r = $appel(array('action' => 'sauvegardeCreer')); $nom = is_array($r) ? ($r['result']['nom'] ?? '') : '';
$verifier('Sauvegardes : création', array('ok', 1, $nom), is_array($r) ? array($r['state'], count($r['result']['liste'] ?? array()), $r['result']['liste'][0]['nom'] ?? '') : $r);
$verifier('Sauvegardes : fichier caché du web', array(true, true), array(is_file($racine . '/data/eversolo/sauvegardes-plugin/' . $nom), is_file($racine . '/data/eversolo/sauvegardes-plugin/.htaccess')));
$r = $appel(array('action' => 'sauvegardeTelecharger', 'nom' => $nom)); $verifier('Sauvegardes : téléchargement', 'eversolo-sauvegarde', is_array($r) ? ($r['format'] ?? '') : $r);
$verifier('Sauvegardes : contenu, sans équipement', 'Enregistrez d\'abord l\'équipement', $appel(array('action' => 'sauvegardeContenu', 'nom' => $nom, 'id' => 5))['result'] ?? '');
$verifier('Sauvegardes : suppression', array('state' => 'ok', 'result' => array('nom' => $nom, 'liste' => array())), $appel(array('action' => 'sauvegardeSupprimer', 'nom' => $nom)));
// Équipement présent : sauvegarde, réglage changé, contenu, restauration
$garder = function (array $c) use ($racine) { file_put_contents($racine . '/core/php/equipement.json', json_encode($c)); }; $lire = function () use ($racine) { return json_decode(file_get_contents($racine . '/core/php/equipement.json'), true); };
$garder(array('ip' => '192.0.2.10', 'port' => 9529, 'mac' => '00:00:5E:00:53:01', 'template' => 'saphir', 'tailleListe' => '30'));
$r = $appel(array('action' => 'sauvegardeCreer')); $nom = $r['result']['nom'] ?? ''; $garder(array('template' => 'laiton', 'tailleListe' => '10') + $lire());
$r = $appel(array('action' => 'sauvegardeContenu', 'nom' => $nom, 'id' => 5, 'rang' => ''));
$verifier('Sauvegardes : contenu', array('ok', array('options', 'reveil', 'favoris', 'templates', 'caches'), true), is_array($r) ? array($r['state'], array_column($r['result']['parties'] ?? array(), 'cle'), $r['result']['parties'][0]['possible'] ?? false) : $r);
$r = $appel(array('action' => 'sauvegardeRestaurer', 'nom' => $nom, 'id' => 5, 'rang' => 0, 'parties' => 'options'));
$verifier('Sauvegardes : restauration', array('ok', 'saphir', '30'), array($r['state'] ?? $r, $lire()['template'], $lire()['tailleListe']));
$verifier('Sauvegardes : l\'état d\'avant est sauvegardé', 'avant une restauration : Salon', $appel(array('action' => 'sauvegardeListe'))['result']['liste'][0]['motif'] ?? '');
unlink($racine . '/core/php/equipement.json');
$r = $appel(array('action' => 'nettoyageListe')); $verifier('Nettoyage : quatre lignes', array(null, array('anciennes', 'favoris', 'restes', 'supprimes')), is_array($r) ? array($r['result']['bilan'], array_column($r['result']['liste'], 'cle')) : $r);
$r = $appel(array('action' => 'nettoyageEffacer', 'parties' => 'favoris')); $verifier('Nettoyage : effacement', array('effaces' => 0, 'refuses' => 0), $r['result']['bilan'] ?? $r);
$verifier('Nettoyage : réservé aux administrateurs', '401 - Accès non autorisé', $appel(array('action' => 'nettoyageEffacer', 'parties' => 'favoris'), false)['result'] ?? '');
$verifier('Sauvegardes : réservées aux administrateurs', '401 - Accès non autorisé', $appel(array('action' => 'sauvegardeListe'), false)['result'] ?? '');

// Toutes les actions du fichier, sans données : une réponse lisible à chaque fois, jamais une classe absente
$source = file_get_contents(__DIR__ . '/../core/ajax/eversolo.ajax.php'); preg_match_all("/init\('action'\) ={2,3} '([A-Za-z]+)'/", $source, $m); preg_match_all("/in_array\(init\('action'\), array\(([^)]*)\)/", $source, $n);
$actions = array_unique(array_merge($m[1], preg_split("/[\s',]+/", implode(',', $n[1]), -1, PREG_SPLIT_NO_EMPTY)));
// Jeedom refuse une action demandée par une adresse (GET : téléchargement, image) si elle n'est pas dans la liste donnée à ajax::init
preg_match("/ajax::init\(array\(([^)]*)\)\)/", $source, $permises); preg_match_all("/'([A-Za-z]+)'/", $permises[1], $permises); $demandees = array();
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(realpath(__DIR__ . '/..'), FilesystemIterator::SKIP_DOTS)) as $f) {
	if (preg_match('~/(desktop|core|plugin_info|mobile)/.*\.(php|js|html)$~', substr($f, strlen(realpath(__DIR__ . '/..')))) === 1) { preg_match_all('/eversolo\.ajax\.php\?action=([A-Za-z]+)|AJAX \+ \'\?action=([A-Za-z]+)/', file_get_contents($f), $x); $demandees = array_merge($demandees, array_filter(array_merge($x[1], $x[2]))); }
}
$verifier('Actions demandées par une adresse : toutes permises en GET', array(), array_values(array_diff(array_unique($demandees), $permises[1]))); $verifier('... dont les téléchargements', array(true, true), array(in_array('nettoyageZip', $demandees, true), in_array('sauvegardeTelecharger', $demandees, true)));
$verifier('Actions trouvées', true, count($actions) > 40);
@unlink($racine . '/core/php/journal.txt');
foreach ($actions as $a) {
	$r = $appel(array('action' => $a));
	$verifier('Action ' . $a . ' : réponse lisible', true, is_array($r) || $a === 'diagnostic' || ($a === 'nettoyageZip' && strpos($r, 'PK') !== false) ? true : $r);
}
$verifier('Aucune erreur de PHP dans le journal du plugin', array(), array_values(preg_grep('/^error/', @file($racine . '/core/php/journal.txt') ?: array())));
exec('rm -rf ' . escapeshellarg($racine));
echo $ok . ' réussis, ' . $ko . " échec(s)\n"; exit($ko > 0 ? 1 : 0);
