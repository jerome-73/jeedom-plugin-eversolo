<?php
/*
 * Jeedom factice pour tester le démon et les commandes hors Jeedom (utilisé par test_demon.php).
 * Installé comme core/php/core.inc.php d'une arborescence temporaire ; dossier donné par SIMU_JEEDOM.
 * Équipements : equipements.json (save() y réécrit la configuration) ; cache partagé : cache.json ;
 * journal : jeedom.log. Fichier « panne_bdd » présent : eqLogic::byType() lève une erreur (base arrêtée).
 */
define('SIMU_JEEDOM', getenv('SIMU_JEEDOM') ?: __DIR__ . '/../..');

/** Traduction factice : renvoie le texte tel quel */
function __($t, $f = '') { return $t; }

/** Journal : une ligne « horodatage [niveau] message » dans jeedom.log */
class log {
	static function add($plugin, $niveau, $message) {
		file_put_contents(SIMU_JEEDOM . '/jeedom.log', sprintf("%.3f [%s] %s\n", microtime(true), $niveau, $message), FILE_APPEND | LOCK_EX);
	}
	static function getPathToLog($nom) { return SIMU_JEEDOM . '/' . $nom . '.log'; }
}

class jeedom {
	/** Dossier temporaire du plugin */
	static function getTmpFolder($plugin) { @mkdir(SIMU_JEEDOM . '/tmp/' . $plugin, 0777, true); return SIMU_JEEDOM . '/tmp/' . $plugin; }
}

class config {
	static function byKey($k, $p = 'core', $d = '') { return $d; }
	static function remove($k, $p = 'core') {}
	static function save($k, $v, $p = 'core') {}
}

/** Valeur lue dans le cache factice */
class cacheValeur {
	private $v;
	function __construct($v) { $this->v = $v; }
	function getValue($d = '') { return $this->v === null ? $d : $this->v; }
}

/** Cache partagé entre processus (fichier JSON verrouillé) */
class cache {
	static function set($k, $v) {
		$h = fopen(SIMU_JEEDOM . '/cache.json', 'c+');
		flock($h, LOCK_EX);
		$t = json_decode((string) stream_get_contents($h), true) ?: array();
		$t[$k] = $v;
		rewind($h); ftruncate($h, 0); fwrite($h, json_encode($t));
		flock($h, LOCK_UN); fclose($h);
	}
	static function byKey($k) {
		$t = array();
		$h = @fopen(SIMU_JEEDOM . '/cache.json', 'r');
		if ($h) { flock($h, LOCK_SH); $t = json_decode((string) stream_get_contents($h), true) ?: array(); flock($h, LOCK_UN); fclose($h); }
		return new cacheValeur(isset($t[$k]) ? $t[$k] : null);
	}
}

/** Équipement factice : configuration lue dans equipements.json, cache et infos en mémoire du processus ; les infos survivent à la relecture des équipements, comme dans Jeedom */
class eqLogic {
	public $id, $nom = '', $conf = array(), $cacheEq = array(), $infos = array();
	private static $memoireInfos = array();

	/** Équipements du type ; $actifs : seulement ceux marqués « actif » */
	static function byType($type, $actifs = false) {
		if (file_exists(SIMU_JEEDOM . '/panne_bdd')) {
			throw new Exception('SQLSTATE[HY000] [2002] Connection refused (base factice arrêtée)');
		}
		$liste = array();
		foreach (json_decode(file_get_contents(SIMU_JEEDOM . '/equipements.json'), true) as $e) {
			if ($actifs && empty($e['actif'])) {
				continue;
			}
			$o = new eversolo();
			$o->id = $e['id'];
			$o->nom = $e['nom'];
			$o->conf = $e['conf'];
			if (!isset(self::$memoireInfos[$e['id']])) self::$memoireInfos[$e['id']] = array();
			$o->infos = &self::$memoireInfos[$e['id']];
			$liste[] = $o;
		}
		return $liste;
	}
	static function byId($id) {
		foreach (self::byType('eversolo') as $o) {
			if ($o->id == $id) return $o;
		}
		return null;
	}
	function getId() { return $this->id; }
	function getHumanName($a = false, $b = false) { return '[' . $this->nom . ']'; }
	function getConfiguration($k = '', $d = '') { return (isset($this->conf[$k]) && $this->conf[$k] !== '') ? $this->conf[$k] : $d; }
	function setConfiguration($k, $v) { $this->conf[$k] = $v; }
	function getCache($k, $d = null) { return array_key_exists($k, $this->cacheEq) ? $this->cacheEq[$k] : $d; }
	function setCache($k, $v = null) { $this->cacheEq[$k] = $v; }
	/** Commande info déjà écrite par ce processus : lecture seule ; null sinon */
	function getCmd($t = null, $l = null) { return $t === 'info' && array_key_exists((string) $l, $this->infos) ? new infoFactice($this->infos[$l]) : null; }
	function getIsEnable() { return 1; }
	/** Info mise à jour : journalisée pour etat, statut, titre, volume et l'écran */
	function checkAndUpdateCmd($l, $v, $d = null, ...$a) {
		if (!array_key_exists($l, $this->infos) || $this->infos[$l] !== $v) {
			$this->infos[$l] = $v;
			if (in_array($l, array('etat', 'statut', 'titre', 'volume', 'mode_ecran', 'ecran_zoom'), true)) {
				log::add('eversolo', 'info', 'INFO ' . $this->getHumanName() . ' ' . $l . '=' . (is_scalar($v) ? $v : json_encode($v)));
			}
		}
	}
	/** Réécrit la configuration de l'équipement dans equipements.json */
	function save($direct = false) {
		$h = fopen(SIMU_JEEDOM . '/equipements.json', 'c+');
		flock($h, LOCK_EX);
		$liste = json_decode((string) stream_get_contents($h), true);
		foreach ($liste as &$e) {
			if ($e['id'] == $this->id) $e['conf'] = $this->conf;
		}
		rewind($h); ftruncate($h, 0); fwrite($h, json_encode($liste));
		flock($h, LOCK_UN); fclose($h);
		log::add('eversolo', 'info', 'SAVE ' . $this->getHumanName() . ' ip=' . $this->getConfiguration('ip') . ' mac=' . $this->getConfiguration('mac'));
	}
	function refreshWidget() {}
}

/** Commande info factice */
class infoFactice {
	private $v;
	function __construct($v) { $this->v = $v; }
	function execCmd() { return $this->v; }
	function getId() { return 0; }
}

/** Scénarios factices : 7 seul existe ; launch() est journalisé */
class scenario {
	static function byId($id) { return intval($id) === 7 ? new scenario() : null; }
	function getHumanName() { return '[Salon]Ampli'; }
	function launch() { log::add('scenario', 'info', 'SCENARIO 7'); return true; }
}

class cmd {}
