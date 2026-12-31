<?php
// Tests sans Jeedom : php tests/test_bibliotheque.php (avec le simulateur lancé sur 127.0.0.1:9529)
// Bibliothèque (recherche, dossiers, ajoutés récemment, lancement), Laut.fm, niveaux audio, priorité aux commandes.

$racine = sys_get_temp_dir() . '/evs-jeedom-025-' . getmypid();
@mkdir($racine . '/core/php', 0777, true);
@mkdir($racine . '/plugins/eversolo', 0777, true);
file_put_contents($racine . '/core/php/core.inc.php', '<?php
// Substituts minimaux de Jeedom pour les tests
if (!function_exists("__")) { function __($t, $f = "") { return $t; } }
class eqLogic { public static $liste = array(); public static function byType($t) { return self::$liste; } }
class cmd {}
class log { public static $lignes = array(); public static function add($a, $b, $c = "") { self::$lignes[] = $c; } }
class config { public static $v = array(); public static function byKey($k, $p = "core", $d = "") { return isset(self::$v[$k]) ? self::$v[$k] : $d; } public static function save($k, $v, $p = "core") { self::$v[$k] = $v; } }
class cacheValeur { public $v; public function __construct($v) { $this->v = $v; } public function getValue($d = null) { return $this->v === null ? $d : $this->v; } }
class cache { public static $v = array(); public static function byKey($k) { return new cacheValeur(isset(self::$v[$k]) ? self::$v[$k] : null); } public static function set($k, $v, $d = 0) { self::$v[$k] = $v; } }
');
exec('cp -r ' . escapeshellarg(realpath(__DIR__ . '/../core')) . ' ' . escapeshellarg(realpath(__DIR__ . '/../desktop')) . ' ' . escapeshellarg($racine . '/plugins/eversolo/'));
require_once $racine . '/plugins/eversolo/core/class/eversolo.class.php';

$echecs = 0;
/** Compare strictement attendu et obtenu, affiche OK/ECHEC et compte les échecs */
function verifier($libelle, $attendu, $obtenu) {
	global $echecs;
	if ($attendu === $obtenu) {
		echo "OK    $libelle\n";
	} else {
		$echecs++;
		echo "ECHEC $libelle : attendu " . var_export($attendu, true) . ', obtenu ' . var_export($obtenu, true) . "\n";
	}
}
/** Écritures reçues par le simulateur depuis le dernier appel */
function ecritures() {
	$f = sys_get_temp_dir() . '/evs_sim_journal_025.txt';
	$l = is_file($f) ? array_values(array_filter(explode("\n", file_get_contents($f)))) : array();
	@unlink($f);
	return $l;
}

// ---------- Contrôles des paramètres reçus du navigateur ----------
// Historique du lecteur : fichier de la bibliothèque sans sourceType rangé sous « Bibliothèque », chemin NAS jamais repris
$h = eversoloApi::normaliserMorceaux(array('total' => 1, 'array' => array(array('id' => 7, 'title' => 'Titre local', 'databaseId' => 7, 'folderId' => 1, 'path' => '/mnt/smb/nas#Media/x.mp3'))));
verifier('Historique : fichier local = Bibliothèque', 'Bibliothèque', $h['titres'][0]['service']);
verifier('Historique : chemin NAS absent', false, strpos(json_encode($h), 'smb') !== false);
// Services lus dans les files précédentes (le lecteur ne met pas Amazon ni SoundCloud dans ses récents) : doublons retirés, file gardée pour la relance
class eversoloApiFiles025 extends eversoloApi {
	public static $relances = array();
	public function __construct() {}
	public function relancerFile($fichier, $id) { self::$relances[] = $fichier . ':' . $id; return array('status' => 200); }
	/** Le titre B joue (état lu après une relance) ; aucune file en cours ni favori de l'appareil */
	public function getEtat() { return array('state' => 3, 'position' => 900, 'playingMusic' => array('streamId' => 'amazon', 'sourceType' => 11, 'title' => 'Titre B', 'artist' => 'Z')); }
	public function requete($chemin, $parametres = array()) { return array('array' => array()); }
	public function filesPrecedentes() { return array(array('nom' => 'History queue 1', 'fichier' => 'queue111'), array('nom' => 'History queue 2', 'fichier' => 'queue222')); }
	public function titresFilePrecedente($fichier, $debut = 0, $nombre = 200) {
		$a = array(array('id' => -1243439783, 'title' => 'Titre A', 'artist' => 'X', 'sourceType' => 11, 'trackId' => 'B0AAAAAAA1'),
			array('id' => 5, 'title' => 'Titre Q', 'artist' => 'Y', 'sourceType' => 10, 'trackId' => '123'));
		// Un titre SoundCloud (type 22) dans la 2e file, comme sur le lecteur de test
		if ($fichier === 'queue222') { $a[] = array('id' => 12, 'title' => 'Titre S', 'artist' => 'W', 'sourceType' => 22, 'trackId' => '293'); $a[] = array('id' => 13, 'title' => 'Titre N', 'artist' => 'V', 'sourceType' => 77, 'trackId' => '7'); $a[] = array('id' => 14, 'title' => 'Titre P', 'artist' => 'V', 'sourceType' => 30, 'trackId' => '8'); }
		if ($fichier === 'queue222') { $a[] = array('id' => 9, 'title' => 'Titre B', 'artist' => 'Z', 'sourceType' => 11, 'trackId' => 'B0BBBBBBB2'); }
		return eversoloApi::normaliserMorceaux(array('total' => count($a), 'array' => $a));
	}
}
class eversoloFiles025 extends eversolo {
	public function getApi($delaiTotal = 3.0) { return new eversoloApiFiles025(); }
	public function getId() { return 25; }
	public function getHumanName($a = false, $b = false) { return '[test]'; }
	public function getCmd($type = null, $lid = null, $v = null, $m = false) { return null; }
	protected function releverLancement($avant) {}
	public function getCache($cle = '', $defaut = '') { return $cle === 'recentsLecteur' ? array('le' => time(), 'titres' => array(array('service' => 'Qobuz', 'id' => 1, 'titre' => 'R', 'artiste' => '', 'duree' => 1, 'pochette' => '', 'piste' => ''))) : $defaut; }
}
// Services absents des récents trouvés dans les files, sans nom fixé d'avance, dans l'ordre des icônes
$rf = (new eversoloFiles025())->servicesDesFiles(array('SoundCloud', 'Qobuz', 'Amazon Music'));
verifier('Files : services trouvés, dans l\'ordre des icônes, podcasts exclus', array('SoundCloud', 'Amazon Music', 'Service 77'), array_column($rf, 'nom'));
verifier('Files : 2 titres Amazon sans doublon', 2, $rf[1]['total']);
verifier('Files : Qobuz, déjà dans les récents, non repris', false, strpos(json_encode($rf), 'Titre Q') !== false);
verifier('Files : id négatif gardé', true, strpos($rf[1]['html'], 'data-evs-relancer="-1243439783"') !== false);
verifier('Files : relance par la file', true, strpos($rf[0]['html'], 'data-evs-mode="file"') !== false && strpos($rf[0]['html'], 'data-evs-file="queue222"') !== false);
$hs = (new eversoloFiles025())->historiqueHtml('streaming', array('Qobuz', 'SoundCloud', 'Amazon Music'));
verifier('Historique : filtres = services des récents seulement', array('tous', 'Qobuz'), preg_match_all('/data-evs-lh-filtre="([^"]+)"/', $hs, $rm) ? $rm[1] : array());

// Icône Amazon : relance du dernier titre gardé depuis la file précédente qui le contient ; sinon la marche à suivre, jamais un autre titre
eversoloAmazon::$pause = 0;
cache::set('eversolo::streaming::25', array('amazon' => array('service' => 'amazon', 'id' => 'B0BBBBBBB2', 'titre' => 'Titre B', 'artiste' => 'Z', 'album' => '', 'le' => 1)));
(new eversoloFiles025())->streamingRejouer('amazon');
verifier('Amazon : titre gardé retrouvé dans sa file', 'queue222:9', end(eversoloApiFiles025::$relances));
cache::set('eversolo::streaming::25', array('amazon' => array('service' => 'amazon', 'id' => '', 'titre' => 'Absent', 'artiste' => '', 'album' => '', 'le' => 1)));
$erreur = '';
try { (new eversoloFiles025())->streamingRejouer('amazon'); } catch (Exception $e) { $erreur = $e->getMessage(); }
verifier('Amazon : titre introuvable annoncé, rien d\'autre lancé', array(true, 'queue222:9'), array(strpos($erreur, 'favoris de l\'appareil') !== false, end(eversoloApiFiles025::$relances)));

// Périmètres de l'historique : fichiers locaux (Ma musique) / streaming (Services)
$mix = array(array('service' => 'Bibliothèque', 'titre' => 'L'), array('service' => 'Qobuz', 'titre' => 'Q'), array('service' => 'Service 77', 'titre' => 'N'),
	array('service' => 'Spreaker', 'titre' => 'S'), array('service' => 'Podcast', 'titre' => 'P'));
verifier('Périmètre local', array('L'), array_column(eversolo::titresDuPerimetre($mix, 'local'), 'titre'));
verifier('Périmètre streaming (nouveau service compris, podcasts et Spreaker exclus)', array('Q', 'N'), array_column(eversolo::titresDuPerimetre($mix, 'streaming'), 'titre'));

// À suivre : pochettes Amazon acceptées, fichier du NAS lu par getImage (databaseId), jamais de chemin
$fa = eversoloApi::normaliserFileAttente(array('array' => array(
	array('title' => 'A', 'albumArt' => 'https://m.media-amazon.com/images/I/x._SL500_.jpg', 'sourceType' => 11, 'databaseId' => 0),
	array('title' => 'L', 'albumArt' => '', 'databaseId' => 42222, 'path' => '/mnt/smb/nas#x.mp3'))));
verifier('À suivre : pochette Amazon', 'https://m.media-amazon.com/images/I/x._SL500_.jpg', $fa[0]['pochette']);
verifier('À suivre : fichier local = image du lecteur', 42222, $fa[1]['idBiblio']);
verifier('Image Apple autorisée', true, eversoloApi::imageExterneAutorisee('https://is3-ssl.mzstatic.com/image/thumb/a/600x600bb.jpg'));
verifier('Image : faux hôte Apple refusé', false, eversoloApi::imageExterneAutorisee('https://is1-ssl.mzstatic.com.exemple.org/x.jpg'));
$ft = eversoloApi::ficheTechnique(array('playingMusic' => array('title' => 'T', 'sourceType' => 31)));
verifier('Fiche : source Apple Music (type 31)', array('Source', 'Apple Music'), $ft[1]);
verifier('À suivre : Amazon sans image du lecteur', 0, $fa[0]['idBiblio']);

// Préchargement des récents par le démon : une lecture par titre, DELAI_RECENTS s après le changement
class eversoloApiRecents025 extends eversoloApi {
	public static $lectures = 0;
	public function __construct() {}
	public function recemmentEcoutes($debut = 0, $nombre = 40) { self::$lectures++; return array('total' => 1, 'titres' => array(array('service' => 'Qobuz', 'titre' => 'Q'))); }
}
class eversoloRecents025 extends eversolo {
	public $cache = array();
	public function getApi($delaiTotal = 3.0) { return new eversoloApiRecents025(); }
	public function getCache($k = '', $d = null) { return array_key_exists($k, $this->cache) ? $this->cache[$k] : $d; }
	public function setCache($k, $v = null) { $this->cache[$k] = $v; }
}
$er = new eversoloRecents025();
$privee = function ($nom) { $m = new ReflectionMethod('eversolo', $nom); $m->setAccessible(true); return $m; };
$suivre = function ($idMorceau) use ($er, $privee) { if ($privee('recentsARelire')->invoke($er, $idMorceau)) { $privee('lireRecents')->invoke($er); } };
$suivre(5); $suivre(5);
verifier('Récents : rien avant le délai', 0, eversoloApiRecents025::$lectures);
$er->cache['recentsSuivi']['depuis'] = time() - 31;
$suivre(5); $suivre(5);
verifier('Récents : une seule lecture par titre', 1, eversoloApiRecents025::$lectures);
verifier('Récents : cache marqué démon', true, !empty($er->cache['recentsLecteur']['demon']));
$suivre(6);
verifier('Récents : nouveau titre = nouvelle attente', 1, eversoloApiRecents025::$lectures);

verifier('Chemin : racine', true, eversoloBiblio::cheminValide(''));
verifier('Chemin : dossier', true, eversoloBiblio::cheminValide('/A-E/Groupe (live), 1975'));
verifier('Chemin : remontée refusée', false, eversoloBiblio::cheminValide('/A-E/../../etc'));
verifier('Chemin : relatif refusé', false, eversoloBiblio::cheminValide('A-E'));
verifier('Chemin : contrôle refusé', false, eversoloBiblio::cheminValide("/A\nB"));
verifier('Laut.fm : flux valide', true, eversoloBiblio::fluxLautValide('https://jazzworld.stream.laut.fm/jazz_world'));
verifier('Laut.fm : flux sans sous-domaine', true, eversoloBiblio::fluxLautValide('https://stream.laut.fm/jazz_world'));
verifier('Laut.fm : http refusé', false, eversoloBiblio::fluxLautValide('http://jazzworld.stream.laut.fm/jazz_world'));
verifier('Laut.fm : autre hôte refusé', false, eversoloBiblio::fluxLautValide('https://stream.laut.fm.evil.example/x'));
verifier('Laut.fm : chemin à 2 niveaux refusé', false, eversoloBiblio::fluxLautValide('https://stream.laut.fm/a/b'));
verifier('Laut.fm : nom avec / refusé', false, eversoloBiblio::nomLautValide('a/b'));

// ---------- Bibliothèque via le simulateur ----------
$api = new eversoloApi('127.0.0.1', 9529, 2);
ecritures();
$src = eversoloBiblio::sources($api);
verifier('Sources : une source', 1, count($src));
verifier('Sources : champs limités (pas d\'url)', array('id', 'nom', 'titres'), array_keys($src[0]));
verifier('Sources : mot de passe du NAS jamais repris', false, strpos(json_encode($src), 'MOT-DE-PASSE'));
$d = eversoloBiblio::dossier($api, 1, '');
verifier('Dossier racine : 2 dossiers + 1 titre', array('dossier', 'dossier', 'titre'), array_column($d['lignes'], 'type'));
verifier('Dossier racine : chemin gardé pour naviguer', '/A-E', $d['lignes'][0]['chemin']);
verifier('Dossier racine : titre sans tag = nom de fichier', 'Enregistrement', $d['lignes'][2]['nom']);
verifier('Dossier : uri de fichier jamais reprise', false, strpos(json_encode($d), 'MASQUE'));
$e = null;
try { eversoloBiblio::dossier($api, 1, '/../x'); } catch (Exception $x) { $e = $x->getMessage(); }
verifier('Dossier : chemin piégé refusé avant tout appel', 'Chemin refusé', $e);
$r = eversoloBiblio::rechercher($api, 'titres', 'test');
verifier('Recherche titres : 2', 2, count($r['lignes']));
verifier('Recherche titres : album gardé pour lancer', 4100, $r['lignes'][0]['album']);
verifier('Recherche titres : qualité', '44.1 kHz · FLAC', $r['lignes'][0]['qualite']);
verifier('Recherche : texte vide = rien', 0, count(eversoloBiblio::rechercher($api, 'titres', '  ')['lignes']));
$a = eversoloBiblio::rechercher($api, 'artistes', 'test');
verifier('Recherche artistes', 'artiste', $a['lignes'][0]['type']);
$al = eversoloBiblio::albumsDe($api, 'artiste', 10002251);
verifier('Albums d\'un artiste : directoryUri non repris', false, strpos(json_encode($al), 'MASQUE'));
verifier('Albums d\'un artiste : détail', 'Groupe factice · 2005', $al['lignes'][0]['detail']);
verifier('Ajoutés récemment : total', 4178, eversoloBiblio::recents($api, 'albums')['total']);

eversoloBiblio::lancerAlbum($api, 4140);
$w = ecritures();
verifier('Lancer un album : premier titre lu puis playMusic type=4', 1, count($w));
verifier('Lancer un album : paramètres', true, strpos($w[0], 'type=4') !== false && strpos($w[0], 'id=4140') !== false && strpos($w[0], 'musicId=42762') !== false && strpos($w[0], 'playMode=3') !== false);
eversoloBiblio::lancerDossier($api, 1, '/A-E/Groupe', 42763);
$w = ecritures();
verifier('Lancer depuis un dossier : type=9 et uri', true, strpos($w[0], 'type=9') !== false && strpos($w[0], 'uri=%2FA-E%2FGroupe') !== false && strpos($w[0], 'musicId=42763') !== false);
eversoloBiblio::ajouterFile($api, 43125);
verifier('Ajouter à la file : playType=2', true, strpos(ecritures()[0], 'addLocalSongsToPlayQueue?id=43125&type=0&playType=2') !== false);

// ---------- Lignes HTML ----------
$html = eversoloBiblio::htmlLignes($d['lignes'], array('eq' => 3, 'source' => 1, 'uri' => ''));
verifier('HTML : dossier ouvrable', true, strpos($html, 'data-evs-bi-ouvrir') !== false && strpos($html, '&quot;uri&quot;:&quot;/A-E&quot;') !== false);
verifier('HTML : titre d\'un dossier lancé avec son dossier', true, strpos($html, '&quot;quoi&quot;:&quot;dossier&quot;') !== false);
verifier('HTML : aucun « # » dans le script (tags Jeedom)', false, strpos(eversoloBiblio::script(), '#'));
$xss = eversoloBiblio::htmlLignes(array(array('type' => 'album', 'id' => 5, 'nom' => '<img src=x onerror=alert(1)>', 'detail' => '"\'')), array('eq' => 1));
verifier('HTML : noms échappés', false, strpos($xss, '<img src=x'));

// ---------- Laut.fm ----------
$f = eversoloBiblio::listeLautLecteur($api, 'recents');
verifier('Laut.fm récents : station piégée écartée', 2, count($f['lignes']));
verifier('Laut.fm : nom affiché', 'Jazz Test', $f['lignes'][0]['nom']);
verifier('Laut.fm : image laut.fm autorisée', 'https://assets.laut.fm/0123456789abcdef', $f['lignes'][0]['image']);
verifier('Laut.fm : favoris du lecteur', array('https://jazztest.stream.laut.fm/jazz_test' => true), eversoloBiblio::fluxFavorisLaut($api));
eversoloBiblio::lancerLaut($api, 'https://jazztest.stream.laut.fm/jazz_test', 'jazz_test');
verifier('Laut.fm : lancement', true, strpos(ecritures()[0], 'playLAutFmStation?stream_url=https%3A%2F%2Fjazztest.stream.laut.fm%2Fjazz_test&name=jazz_test') !== false);
$e = null;
try { eversoloBiblio::lancerLaut($api, 'https://evil.example/x', 'x'); } catch (Exception $x) { $e = $x->getMessage(); }
verifier('Laut.fm : flux étranger refusé', 'Station refusée', $e);
verifier('Laut.fm : rien envoyé au lecteur', array(), ecritures());
verifier('Laut.fm : favori basculé puis relu', true, eversoloBiblio::basculerFavoriLaut($api, 'https://jazztest.stream.laut.fm/jazz_test', 'jazz_test'));
$rech = eversoloBiblio::stationsDepuis(array('total' => 2, 'results' => array(array('items' => array(array('station' => array('name' => 'a1', 'display_name' => 'A1')), array('station' => array('name' => 'a1')))), array('items' => array(array('station' => array('name' => 'b2', 'stream_url' => 'https://stream.laut.fm/b2', 'images' => array('station_80x80' => 'https://assets.laut.fm/img'))))))));
verifier('Laut.fm recherche : doublons retirés', array('a1', 'b2'), array_column($rech, 'court'));
verifier('Laut.fm recherche : flux par défaut', 'https://stream.laut.fm/a1', $rech[0]['flux']);
verifier('Laut.fm genres : tableau simple', 2, count(eversoloBiblio::stationsDepuis(array(array('name' => 'x1'), array('name' => 'x2')))));

// ---------- Niveaux audio ----------
$n = $api->niveaux();
verifier('Niveaux : vumètre étalé (70 et 115)', array(0.21, 0.83), $n['vu']);
verifier('Niveaux : spectre borné', array(0.0, 1.0, 0.44, 1.0), $n['sp']);
verifier('Niveaux : aiguilles seules, sans le spectre', array(array(0.21, 0.83), array()), array_values($api->niveaux('vu')));
verifier('Niveaux : spectre seul, sans les aiguilles', array(array(0, 0), array(0.0, 1.0, 0.44, 1.0)), array_values($api->niveaux('sp')));
verifier('Niveaux : format réel (data) lu', array(0.34, 0.25), eversoloApi::normaliserNiveaux(array('status' => 200, 'data' => array('available' => true, 'leftVoltage' => 81, 'rightVoltage' => 74)), array())['vu']);
verifier('Niveaux : indisponible = zéro', array(0, 0), eversoloApi::normaliserNiveaux(array('available' => false, 'leftVoltage' => 90), array())['vu']);
verifier('Niveaux : crête 100 vers le milieu', 0.59, eversoloApi::normaliserNiveaux(array('available' => true, 'leftVoltage' => 100, 'rightVoltage' => 100), array())['vu'][0]);
verifier('Niveaux : repos (25) = 0', 0.0, eversoloApi::normaliserNiveaux(array('available' => true, 'leftVoltage' => 25, 'rightVoltage' => 25), array())['vu'][0]);

// ---------- Priorité aux commandes ----------
$verrou = sys_get_temp_dir() . '/evs-test-verrou-' . getmypid();
verifier('Attente : aucune au départ', false, eversoloApi::commandeEnAttente($verrou));
eversoloApi::signalerAttente($verrou, true);
verifier('Attente : signalée', true, eversoloApi::commandeEnAttente($verrou));
eversoloApi::signalerAttente($verrou, false);
verifier('Attente : retirée', false, eversoloApi::commandeEnAttente($verrou));
if (function_exists('pcntl_fork')) {
	// Un autre processus (le démon) tient le verrou 120 ms : la commande doit l'avoir moins de 60 ms après
	$pid = pcntl_fork();
	if ($pid === 0) {
		$tenu = eversoloApi::verrouiller($verrou, 0);
		usleep(120000);
		$fin = microtime(true);
		eversoloApi::deverrouiller($tenu);
		file_put_contents($verrou . '.fin', $fin);
		exit(0);
	}
	usleep(30000);
	$p2 = eversoloApi::verrouiller($verrou, 1000);
	$pris = microtime(true);
	pcntl_waitpid($pid, $st);
	$fin = floatval(@file_get_contents($verrou . '.fin'));
	verifier('Verrou : repris moins de 60 ms après sa libération', true, $p2 !== null && $pris - $fin < 0.06);
	eversoloApi::deverrouiller($p2);
	@unlink($verrou . '.fin');
}
@unlink($verrou);

exec('rm -rf ' . escapeshellarg($racine));
echo $echecs === 0 ? "Tous les tests sont passés\n" : "$echecs échec(s)\n";
exit($echecs === 0 ? 0 : 1);
