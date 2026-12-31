<?php
/* Tests hors Jeedom, sans simulateur : php tests/test_amazon.php : relance d'un titre Amazon Music (historique, dernier titre, favori) et longues files de « À suivre », sur un faux lecteur bâti d'après les captures */
error_reporting(E_ALL);
function __($t, $f = '') { return $t; }
$racine = sys_get_temp_dir() . '/evs-jeedom-amazon-' . getmypid();
@mkdir($racine . '/core/php', 0777, true);
@mkdir($racine . '/plugins/eversolo', 0777, true);
file_put_contents($racine . '/core/php/core.inc.php', '<?php
class eqLogic {}
class cmd {}
class utils { public static function encrypt($t) { return "crypt:" . base64_encode(strrev($t)); } public static function decrypt($t) { return strrev(base64_decode(substr($t, 6))); } }
class log { public static $lignes = array(); public static function add($a, $b, $c = "") { self::$lignes[] = $c; } }
class config { public static function byKey($k, $p = "core", $d = "") { return $d; } }
class cacheValeur { public $v; public function __construct($v) { $this->v = $v; } public function getValue($d = null) { return $this->v === null ? $d : $this->v; } }
class cache { public static $v = array(); public static function byKey($k) { return new cacheValeur(self::$v[$k] ?? null); } public static function set($k, $v, $d = 0) { self::$v[$k] = $v; } }
');
exec('cp -r ' . escapeshellarg(realpath(__DIR__ . '/../core')) . ' ' . escapeshellarg(realpath(__DIR__ . '/../desktop')) . ' ' . escapeshellarg($racine . '/plugins/eversolo/'));
require $racine . '/plugins/eversolo/core/class/eversolo.class.php';
exec('rm -rf ' . escapeshellarg($racine));
eversoloAmazon::$pause = 0;

/** Faux lecteur : files et favoris inventés ; un titre au flux périmé est annoncé mais sa position reste à 0 */
class lecteurAmazon extends eversoloApi {
	public $courante = array(); public $chargee = 0; public $files = array(); public $favoris = array(); public $perimees = array(); public $enCours = null; public $journal = array(); public $pages = array(); public $sansAvance = false; public $panne = ''; public $tourne = false; public $refuse = false; public $horloge = 1797800000;
	public function __construct() {}
	/** Titre d'une file, tel que le lecteur le donne */
	public static function morceau($asin, $titre, $liste, $source = 11) { return array('id' => crc32($asin) - 2147483648, 'type' => 3, 'title' => $titre, 'artist' => 'Artiste ' . $titre, 'album' => $liste, 'duration' => 200000, 'sourceType' => $source, 'trackId' => $asin, 'url' => 'https://exemple.invalid/DashDrm.mpd?jeton-secret'); }
	/** File de $n titres d'une playlist : B000000001, B000000002… */
	public static function serie($n, $liste, $lettre = 'B') { return array_map(function ($i) use ($liste, $lettre) { return self::morceau(sprintf('B%s%08d', $lettre, $i), 'Titre ' . $lettre . $i, $liste); }, range(1, $n)); }
	/** Playlist favorite de l'appareil : 20 premiers titres avec leur adresse */
	public function favori($nom, array $titres) {
		$this->favoris[$nom] = $titres;
	}
	private function jouer(array $m, $joue) { $this->enCours = array('m' => $m, 'joue' => $joue, 'lus' => 0); }
	public function requete($chemin, $p = array()) {
		$c = basename($chemin);
		if ($c === $this->panne) { throw new Exception('refus'); }
		if ($c === 'getDeviceFavorites') {
			$l = array();
			foreach ($p['favoriteType'] === 'playlist' ? $this->favoris : array() as $nom => $titres) {
				$l[] = array('platformTag' => 'amazon', 'title' => $nom, 'itemId' => 'pl' . crc32($nom), 'navigation' => array('detailUrl' => 'https://jeton-secret.exemple.invalid/amazon/playlist/' . rawurlencode($nom)),
					'rawJson' => json_encode(array('content' => array('collection' => array('size' => count($titres)), 'entries' => array_map(function ($m) { return array('title' => $m['title'], 'id' => array('amazon', 'track', $m['trackId']),
						'artist' => array('title' => $m['artist']), 'url' => 'https://jeton-secret.exemple.invalid/amazon/track/' . $m['trackId'] . '/frais', 'streams' => array(array('quality' => 'hd', 'codec' => array('name' => 'flac')))); }, array_slice($titres, 0, 20))))));
			}
			return array('status' => 200, 'total' => count($l), 'array' => $l);
		}
		if ($c === 'getPlayQueue' || $c === 'getPlayQueueHistory') {
			$f = $c === 'getPlayQueue' ? array_slice($this->courante, 0, $this->chargee) : ($this->files[$p['fileName']] ?? array());
			$this->pages[] = $c . ' ' . $p['start'] . '+' . $p['count'];
			if ($c === 'getPlayQueue') { $this->chargee = min(count($this->courante), $this->chargee + 60); }
			return array('status' => 200, 'total' => count($f), 'array' => array_slice($f, $p['start'], $p['count']));
		}
		if ($c === 'getPlayQueueTab') { return array('data' => array_map(function ($f) { return array('title' => $f, 'fileName' => $f); }, array_keys($this->files))); }
		if ($c === 'playAirAbleServerMusicList') {
			$j = json_decode($p['musicJson'], true); $nom = rawurldecode(basename($p['playlistUrl']));
			$this->journal[] = 'liste ' . $nom . ' par ' . $j['id'] . ' ' . basename($p['trackUrl']);
			$this->courante = $this->favoris[$nom]; $this->chargee = 40;
			$this->jouer(self::morceau($j['id'], $j['name'], $nom), basename($p['trackUrl']) !== 'vieux');
			return array('status' => 200);
		}
		if ($c === 'playMusic') {
			if ($this->refuse || (isset($p['fileName']) && !isset($this->files[$p['fileName']]))) { throw new Exception('Le lecteur a refusé /ZidooMusicControl/v2/playMusic (statut 405 : request error)', 405); }
			$file = isset($p['fileName']) ? $this->files[$p['fileName']] : $this->courante;
			$m = array_values(array_filter($file, function ($m) use ($p) { return $m['id'] === $p['musicId']; }))[0];
			$this->journal[] = (isset($p['fileName']) ? $p['fileName'] : 'file en cours') . ' par ' . $m['trackId'] . (isset($p['queueId']) ? ' ' . $p['queueId'] : '');
			$this->jouer($m, !in_array(isset($p['fileName']) ? $p['fileName'] : 'courante', $this->perimees, true));
			// Comme le vrai lecteur (captures) : la file relancée quitte l'historique, celle qui jouait y entre en tête sous un nouveau nom
			if (isset($p['fileName']) && $this->tourne) {
				$avant = $this->courante; $this->courante = $file; $this->chargee = count($file); unset($this->files[$p['fileName']]);
				$this->files = array_slice(array('queue' . (++$this->horloge) . '000' => $avant) + $this->files, 0, 4, true);
			}
			return array('status' => 200);
		}
		if ($c === 'getState') {
			if ($this->enCours === null) { return array('state' => 0); }
			$e = &$this->enCours; $e['lus']++;
			// Vu dans les captures : état 4 avec l'ancienne position, puis lecture à 0, puis la position avance
			return array('state' => $e['lus'] === 1 ? 4 : 3, 'position' => $e['lus'] === 1 ? 38304 : ($e['joue'] ? max(0, ($e['lus'] - 3) * 400) : 0), 'duration' => 200000,
				'playingMusic' => array('id' => 1, 'type' => 3, 'sourceType' => $e['m']['sourceType'], 'streamId' => 'amazon', 'title' => $e['m']['title'], 'artist' => $e['m']['artist'], 'trackUrl' => 'https://jeton-secret.exemple.invalid/amazon/track/' . $e['m']['trackId'] . '/x'));
		}
		return array('status' => 200);
	}
}
$ok = 0; $ko = 0;
/** Compare deux valeurs et compte le résultat */
function verifier($nom, $voulu, $obtenu) {
	global $ok, $ko;
	if ($voulu === $obtenu) { $ok++; return; }
	$ko++; echo "ÉCHEC : $nom\n  voulu  : " . json_encode($voulu, JSON_UNESCAPED_UNICODE) . "\n  obtenu : " . json_encode($obtenu, JSON_UNESCAPED_UNICODE) . "\n";
}
/** Titre à relancer, comme normaliserMorceaux le rend avec son numéro Amazon en id */
$titre = function (array $m) { return array('id' => $m['trackId'], 'titre' => $m['title'], 'artiste' => $m['artist'], 'album' => $m['album'], 'pochette' => ''); };
/** Lecteur neuf : file du jour de 74 titres, file précédente de 265 titres au flux périmé */
$neuf = function ($favori = true) {
	$l = new lecteurAmazon();
	$l->courante = lecteurAmazon::serie(74, 'Du jour', 'J'); $l->chargee = 74;
	$l->files = array('queue1797700000000' => lecteurAmazon::serie(30, 'Autre', 'A'), 'queue1797600000000' => lecteurAmazon::serie(265, 'Longue', 'L')); $l->perimees = array('queue1797700000000', 'queue1797600000000');
	if ($favori) { $l->favori('Longue', $l->files['queue1797600000000']); }
	return $l;
};
/** Relance le titre n° $n de la file périmée ; @return array résultat, commandes envoyées, titre qui joue */
$essai = function ($l, $n, $fichier = 'queue1797600000000', $adresse = '') use ($titre) {
	$m = $l->files[$fichier][$n - 1]; $voies = array();
	$r = eversoloAmazon::relancer($l, $titre($m), $adresse, $fichier, $m['id'], function ($v) use (&$voies) { $voies[] = $v; });
	return array($r, $l->journal, $l->enCours['m']['trackId'] ?? '', $voies);
};

verifier('Titre parmi les 20 premiers d\'une liste favorite : lancé directement, adresse à jour', array('joue', array('liste Longue par BL00000003 frais'), 'BL00000003', array('favori : joue')), $essai($neuf(), 3));
verifier('Titre au-delà des 20 premiers : liste lancée, puis titre choisi dans la file', array('joue', array('liste Longue par BL00000001 frais', 'file en cours par BL00000150 BL00000150'), 'BL00000150', array('liste : joue')), $essai($neuf(), 150));
$l = $neuf(); $l->courante = $l->files['queue1797600000000']; $l->chargee = 265;
verifier('Titre encore dans la file en cours : lu sur place', array('joue', array('file en cours par BL00000250 BL00000250'), 'BL00000250', array('en cours : joue')), $essai($l, 250));
$l = $neuf(); $l->courante = $l->files['queue1797600000000']; $l->chargee = 265; $l->perimees[] = 'courante';
verifier('File en cours périmée : liste favorite', array('joue', array('file en cours par BL00000002 BL00000002', 'liste Longue par BL00000002 frais'), 'BL00000002', array('en cours : ne joue pas', 'favori : joue')), $essai($l, 2));
verifier('Liste absente des favoris, file périmée : échec, sans faux succès', array('', array('queue1797700000000 par BA00000007'), 'BA00000007', array('précédente : ne joue pas')), $essai($neuf(), 7, 'queue1797700000000'));
$l = $neuf(); $l->perimees = array();
verifier('Liste absente des favoris, file encore bonne : relancée', array('joue', array('queue1797700000000 par BA00000007'), 'BA00000007', array('précédente : joue')), $essai($l, 7, 'queue1797700000000'));
verifier('Adresse connue et autre liste favorite', array('joue', array('liste Longue par BA00000007 x'), 'BA00000007', array('favori : joue')), $essai($neuf(), 7, 'queue1797700000000', 'https://jeton-secret.exemple.invalid/amazon/track/BA00000007/x'));
verifier('Adresse périmée : la voie suivante est essayée', array('', array('liste Longue par BA00000007 vieux', 'queue1797700000000 par BA00000007')), array_slice($essai($neuf(), 7, 'queue1797700000000', 'https://jeton-secret.exemple.invalid/amazon/track/BA00000007/vieux'), 0, 2));
$recente = 'queue' . (time() - 60) . '000'; $l = $neuf(); $l->files[$recente] = $l->files['queue1797600000000'];
verifier('File remplacée il y a une minute : essayée avant de recharger la liste', array('joue', array($recente . ' par BL00000150'), 'BL00000150', array('précédente : joue')), $essai($l, 150, $recente));
$l = $neuf(); $l->favoris['Longue'] = array_slice($l->favoris['Longue'], 0, 90);
verifier('Titre retiré de la playlist depuis : la liste joue, c\'est dit', array('liste', array('liste Longue par BL00000001 frais'), 'BL00000001', array('liste : titre absent de la liste')), $essai($l, 150));
$l = $neuf(); $l->panne = 'getDeviceFavorites'; $l->perimees = array();
verifier('Favoris de l\'appareil illisibles : file précédente', array('joue', array('queue1797600000000 par BL00000003')), array_slice($essai($l, 3), 0, 2));
$l = $neuf(false); $l->panne = 'playMusic';
verifier('Lecteur qui refuse', array('', array('précédente : refusée par le lecteur')), array($essai($l, 3)[0], $essai($l, 3)[3]));

/** Commande info factice */
class infoAmazon { private $v; public function __construct($v) { $this->v = $v; } public function execCmd() { return $this->v; } }
/** Équipement relié au faux lecteur */
class eversoloAmazonEssai extends eversolo {
	public $lecteur; public $valeurs = array('titre' => '', 'artiste' => '', 'file_attente' => 1); public $memo = array(); public $conf = array();
	public function __construct($l) { $this->lecteur = $l; }
	public function getApi($d = 3.0) { return $this->lecteur; }
	public function getId() { return 6; }
	public function getHumanName() { return '[Salon][Eversolo]'; }
	public function getConfiguration($k = '', $d = '') { return $this->conf[$k] ?? $d; }
	public function getCache($k = '', $d = null) { return $this->memo[$k] ?? $d; }
	public function setCache($k, $v = null) { $this->memo[$k] = $v; }
	/** Commandes info seulement, d'après $valeurs */
	public function getCmd($type = null, $lid = null, $v = null, $m = false) { return $type === 'info' && isset($this->valeurs[$lid]) ? new infoAmazon($this->valeurs[$lid]) : null; }
	protected function releverLancement($avant) {}
}
/** Message de l'exception levée, ou '' */
$refus = function ($f) { try { $f(); } catch (Exception $e) { return $e->getMessage(); } return ''; };
$l = $neuf(); $eq = new eversoloAmazonEssai($l); $m = $l->files['queue1797600000000'][149];
verifier('Historique : titre Amazon relancé par sa liste favorite', array('', 'BL00000150'), array($refus(function () use ($eq, $m) { $eq->relancerHistorique('file', $m['id'], $m['trackId'], 'queue1797600000000'); }), $l->enCours['m']['trackId']));
verifier('Journal : aucune adresse ni jeton', false, strpos(json_encode(log::$lignes), 'jeton-secret') !== false || strpos(json_encode(log::$lignes), 'https') !== false);
$l = $neuf(false); $eq = new eversoloAmazonEssai($l);
verifier('Historique : échec annoncé, avec la marche à suivre', true, strpos($refus(function () use ($eq, $m) { $eq->relancerHistorique('file', $m['id'], $m['trackId'], 'queue1797600000000'); }), 'Mettez la playlist ou l\'album d\'où il vient dans les favoris de l\'appareil') !== false);
$l = $neuf(); $l->favoris['Longue'] = array_slice($l->favoris['Longue'], 0, 90); $eq = new eversoloAmazonEssai($l);
verifier('Historique : titre retiré de sa playlist', '« Longue » est lancé, mais ce titre n\'y est plus.', $refus(function () use ($eq, $m) { $eq->relancerHistorique('file', $m['id'], $m['trackId'], 'queue1797600000000'); }));
$l = $neuf(); $q = lecteurAmazon::morceau('123456', 'Qobuz', 'Album', 10); $l->files['queue1797600000000'][] = $q; $eq = new eversoloAmazonEssai($l); $eq->relancerHistorique('file', $q['id'], '123456', 'queue1797600000000');
verifier('Historique : les autres services gardent leur relance', array('queue1797600000000 par 123456'), $l->journal);
// Enchaîner des titres d'une liste restée ouverte : la file relancée a quitté l'historique (refus 405 vu)
$l = $neuf(false); $l->tourne = true; $l->perimees = array(); $eq = new eversoloAmazonEssai($l); $f = 'queue1797700000000'; $a = $l->files[$f];
$suite = array(); foreach (array(3, 9, 28) as $n) { $m = $a[$n - 1]; $suite[] = $refus(function () use ($eq, $m, $f) { $eq->relancerHistorique('file', $m['id'], $m['trackId'], $f, array('titre' => $m['title'], 'artiste' => $m['artist'], 'album' => $m['album'])); }) . $l->enCours['m']['trackId']; }
verifier('Historique : trois titres de suite de la même liste, sans refus', array('BA00000003', 'BA00000009', 'BA00000028'), $suite);
verifier('Historique : les suivants viennent de la file en cours', array('queue1797700000000 par BA00000003', 'file en cours par BA00000009 BA00000009', 'file en cours par BA00000028 BA00000028'), $l->journal);
$noms = array_column($eq->filesDeLecture(), 'nom'); $s = $eq->servicesDesFiles();
verifier('Historique : la file relancée est « En cours », les autres suivent', array('En cours', 'File 1', 'File 2'), $noms);
verifier('Historique : la liste garde les mêmes titres (200 au plus par file), la file en cours en tête', array(30 + 74 + 200, array('Autre', 'Du jour', 'Longue')), array($s[0]['total'], preg_match_all('#evs-lh-origine">([^<]+)<#', $s[0]['html'], $r) ? $r[1] : array()));
$m = $l->files[array_keys($l->files)[0]][4]; $eq->relancerHistorique('file', 1, $m['trackId'], 'queue1111111111111', array('titre' => $m['title'], 'artiste' => $m['artist']));
verifier('Historique : titre retrouvé dans une autre file précédente', array('BJ00000005', 'En cours'), array($l->enCours['m']['trackId'], $eq->filesDeLecture()[0]['nom']));
// Autre service (Qobuz) : même suite, par la file en cours ; plus dans aucune file, ou refusé : message en clair, sans adresse ni statut
$l = $neuf(false); $l->tourne = true; $l->files[$f] = array_map(function ($i) { return lecteurAmazon::morceau((string) (1000 + $i), 'Titre Q' . $i, 'Album Q', 10); }, range(1, 5)); $eq = new eversoloAmazonEssai($l); $q = $l->files[$f];
$eq->relancerHistorique('file', $q[1]['id'], '1002', $f); $eq->relancerHistorique('file', $q[3]['id'], '1004', $f);
verifier('Historique : Qobuz, deuxième titre par la file en cours', array('queue1797700000000 par 1002', 'file en cours par 1004'), $l->journal);
verifier('Historique : titre sorti des files, message en clair', true, strpos($refus(function () use ($eq, $f) { $eq->relancerHistorique('file', 5, '99', $f, array('titre' => 'Parti', 'artiste' => 'X')); }), 'il ne garde que ses quatre dernières files') !== false);
$l->refuse = true; $msg = $refus(function () use ($eq, $q, $f) { $eq->relancerHistorique('file', $q[2]['id'], '1003', $f); });
verifier('Historique : refus du lecteur, message en clair', array(false, true), array(strpos($msg, 'ZidooMusicControl') !== false || strpos($msg, '405') !== false, strpos($msg, 'Le lecteur n\'a pas pu relancer ce titre') !== false));
$l = $neuf(); $eq = new eversoloAmazonEssai($l); cache::set('eversolo::streaming::6', array('amazon' => array('service' => 'amazon', 'id' => 'BZ00000001', 'titre' => 'Hors files', 'artiste' => 'Z', 'album' => 'Mix', 'pochette' => '', 'adresse' => 'https://jeton-secret.exemple.invalid/amazon/track/BZ00000001/x')));
$eq->streamingRejouer('amazon');
verifier('Dernier titre Amazon : son adresse, avec une liste favorite', array('liste Longue par BZ00000001 x'), $l->journal);

// ---------- « À suivre » : longue file, rang du morceau en cours, pages ----------
/** Page de « À suivre » en court : numéros des titres, reste, rang suivant */
$court = function ($p) { return array(count($p['titres']) ? $p['titres'][0]['titre'] . ' à ' . end($p['titres'])['titre'] : '', $p['reste'], $p['suite']); };
$l = $neuf(); $l->courante = lecteurAmazon::serie(265, 'Longue', 'L'); $l->chargee = 265; $eq = new eversoloAmazonEssai($l);
$eq->valeurs['titre'] = 'Titre L1'; $eq->valeurs['artiste'] = 'Artiste Titre L1';
verifier('Premier titre en cours : les 20 suivants, 244 après', array('Titre L2 à Titre L21', 244, 21), $court($eq->pageFileAttente()));
verifier('Page suivante', array('Titre L22 à Titre L41', 224, 41), $court($eq->pageFileAttente(21)));
$eq->valeurs['titre'] = 'Titre L120'; $eq->valeurs['artiste'] = 'Artiste Titre L120';
verifier('120e titre en cours (au-delà des 50 premiers)', array('Titre L121 à Titre L140', 125, 140), $court($eq->pageFileAttente()));
$l->pages = array(); $eq->valeurs['titre'] = 'Titre L121'; $eq->valeurs['artiste'] = 'Artiste Titre L121';
verifier('Titre d\'après : trouvé sans relire toute la file', array('Titre L122 à Titre L141', array('getPlayQueue 119+2', 'getPlayQueue 121+20')), array($court($eq->pageFileAttente())[0], $l->pages));
$eq->valeurs['titre'] = 'Titre L250'; $eq->valeurs['artiste'] = 'Artiste Titre L250';
verifier('2e page du lecteur ; moins de 20 titres restants : rien après', array('Titre L251 à Titre L265', 0, 265), $court($eq->pageFileAttente()));
$eq->valeurs['titre'] = 'Titre L265'; $eq->valeurs['artiste'] = 'Artiste Titre L265';
verifier('Dernier titre : liste vide', array('', 0, 265), $court($eq->pageFileAttente()));
$eq->conf['tailleListe'] = '50'; $eq->valeurs['titre'] = 'Titre L1'; $eq->valeurs['artiste'] = 'Artiste Titre L1';
verifier('Réglage à 50', array('Titre L2 à Titre L51', 214, 51), $court($eq->pageFileAttente()));
$eq->conf['tailleListe'] = '7'; verifier('Valeur inconnue : 20', 20, $eq->tailleListe());
$l->courante[3]['title'] = 'Titre L200'; $eq->conf = array(); $eq->memo = array(); $eq->valeurs['titre'] = 'titre l200 '; $eq->valeurs['artiste'] = 'Artiste Titre L200';
verifier('Deux titres du même nom : l\'artiste départage', 'Titre L201 à Titre L220', $court($eq->pageFileAttente())[0]);
$eq->memo = array(); $eq->valeurs['artiste'] = 'Autre orthographe';
verifier('Artiste écrit autrement : le premier du même nom', 'Titre L5 à Titre L24', $court($eq->pageFileAttente())[0]);
$l->pages = array(); $m = $l->courante[199]; $l->lirePisteFile(199);
verifier('Lecture du 200e titre : lui seul est relu', array(array('getPlayQueue 199+1'), $m['trackId']), array($l->pages, $l->enCours['m']['trackId']));
$eq->memo = array(); $eq->valeurs['titre'] = 'Titre L1'; $eq->valeurs['artiste'] = 'Artiste Titre L1'; $s = $eq->fileSuite(21, 21);
verifier('Lignes de la page suivante : numérotées à la suite', array(20, 41, 224, 1, true), array($s['nombre'], $s['suite'], $s['reste'], substr_count($s['html'], '<td>21</td>'), strpos($s['html'], 'jeton') === false));

echo ($ko === 0 ? 'OK' : 'KO') . " : $ok réussis, $ko échoués\n";
exit($ko === 0 ? 0 : 1);
