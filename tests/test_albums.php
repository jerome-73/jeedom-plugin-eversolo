<?php
// Tests sans Jeedom ni réseau : php tests/test_albums.php
// Fenêtre « Albums de l'artiste » : nom de l'artiste, artiste retrouvé, albums de Deezer et d'Apple, tri, doublons, onglets selon les services et la clé.

$racine = sys_get_temp_dir() . '/evs-jeedom-albums-' . getmypid();
@mkdir($racine . '/core/php', 0777, true);
@mkdir($racine . '/plugins/eversolo', 0777, true);
file_put_contents($racine . '/core/php/core.inc.php', '<?php
if (!function_exists("__")) { function __($t, $f = "") { return $t; } }
class eqLogic {}
class cmd {}
class log { public static function add($a, $b, $c = "") {} }
class utils { public static function encrypt($t) { return "crypt:" . base64_encode(strrev($t)); } public static function decrypt($t) { return strpos($t, "crypt:") === 0 ? strrev(base64_decode(substr($t, 6))) : $t; } }
class config { public static $v = array(); public static function byKey($k, $p = "core", $d = "") { return self::$v[$k] ?? $d; } public static function save($k, $v, $p = "core") { self::$v[$k] = $v; } }
class cacheValeur { public $v; public function __construct($v) { $this->v = $v; } public function getValue($d = null) { return $this->v === null ? $d : $this->v; } }
class cache { public static $v = array(); public static function byKey($k) { return new cacheValeur(self::$v[$k] ?? null); } public static function set($k, $v, $d = 0) { self::$v[$k] = $v; } }
');
exec('cp -r ' . escapeshellarg(realpath(__DIR__ . '/../core')) . ' ' . escapeshellarg(realpath(__DIR__ . '/../desktop')) . ' ' . escapeshellarg($racine . '/plugins/eversolo/'));
require_once $racine . '/plugins/eversolo/core/class/eversolo.class.php';

$echecs = 0;
/** Compare strictement attendu et obtenu, affiche OK/ECHEC et compte les échecs */
function verifier($libelle, $attendu, $obtenu) {
	global $echecs;
	if ($attendu === $obtenu) {
		echo "OK    $libelle\n";
		return;
	}
	$echecs++;
	echo "ECHEC $libelle : attendu " . json_encode($attendu, JSON_UNESCAPED_UNICODE) . ", obtenu " . json_encode($obtenu, JSON_UNESCAPED_UNICODE) . "\n";
}
/** Place une réponse factice dans le cache du catalogue */
function poser($adresse, $donnees) { cache::$v['eversolo::catalogue::' . sha1($adresse)] = $donnees; }

// Nom de l'artiste
foreach (array(
	'Miles Davis' => array('Miles Davis'),
	'Collectif Lagune feat. Un Invité' => array('Collectif Lagune'),
	'Collectif Lagune (ft. Un Invité)' => array('Collectif Lagune'),
	'Premier;Second' => array('Premier'),
	'Premier / Second' => array('Premier'),
	'Earth, Wind & Fire' => array('Earth, Wind & Fire', 'Earth'),
	'AC/DC' => array('AC/DC', 'AC'),
	'Simon & Garfunkel' => array('Simon & Garfunkel', 'Simon'),
	'Little Feat' => array('Little Feat'),
	'Various Artists' => array(),
	'  ' => array(),
	'坂本龍一' => array('坂本龍一'),
) as $nom => $voulu) {
	verifier('noms cherchés pour « ' . $nom . ' »', $voulu, eversoloAlbums::noms($nom));
}
verifier('« The » et accents ignorés', eversoloAlbums::cle('The Beatlés'), eversoloAlbums::cle('BEATLES'));
verifier('groupe nommé « The »', 'the', eversoloAlbums::cle('The'));

// Même album, éditions comprises
verifier('même album : remaster', true, eversoloAlbums::memeAlbum('Les heures claires', 'Les heures claires (Remastered 2009)'));
verifier('même album : non', false, eversoloAlbums::memeAlbum('Les heures claires', 'Les heures sombres'));
verifier('même album : vide', false, eversoloAlbums::memeAlbum('', ''));

// Artiste retrouvé par un de ses titres, sinon par son nom (le plus suivi d'abord)
$d = eversoloRecherche::DEEZER_API;
$image = 'https://cdn-images.dzcdn.net/images/artist/x/250x250.jpg';
$art = function ($id, $nom, $fans = 1) use ($image) { return array('id' => $id, 'name' => $nom, 'picture_medium' => $image, 'nb_fan' => $fans); };
poser($d . '/search/track?limit=25&q=' . rawurlencode('Nirvana premiere maree'), array('data' => array(array('artist' => $art(5, 'Autre')), array('artist' => $art(6, 'NIRVANA')))));
poser($d . '/search/artist?limit=25&q=Nirvana', array('data' => array($art(7, 'Nirvana', 10), $art(8, 'Nirvana', 900), $art(9, 'Nirvana Tribute', 5000))));
poser($d . '/search/track?limit=25&q=' . rawurlencode('Nirvana inconnu'), array('data' => array()));
// Albums posés d'avance : un artiste sans album à son nom laisse la place au nom suivant
foreach (array(6, 8, 31) as $id) { poser($d . '/artist/' . $id . '/albums?limit=300', array('data' => array(array('id' => 1, 'title' => 'Album', 'record_type' => 'album')))); }
poser($d . '/artist/30/albums?limit=300', array('data' => array()));
poser($d . '/search/artist?limit=25&q=' . rawurlencode('Un & Deux'), array('data' => array($art(30, 'Un & Deux'))));
poser($d . '/search/artist?limit=25&q=Un', array('data' => array($art(31, 'Un'))));
verifier('duo sans album à ce nom : premier artiste', '31', eversoloAlbums::artisteDeezer('Un & Deux')['id']);
verifier('artiste par son titre', array('id' => '6', 'nom' => 'NIRVANA', 'image' => $image), eversoloAlbums::artisteDeezer('Nirvana', 'Première marée (Live)'));
verifier('artiste par son nom : le plus suivi', '8', eversoloAlbums::artisteDeezer('Nirvana', 'Inconnu')['id']);
poser($d . '/search/artist?limit=25&q=Personne', array('data' => array($art(1, 'Personne d\'autre'))));
verifier('artiste inconnu', null, eversoloAlbums::artisteDeezer('Personne'));
poser($d . '/artist/8/related?limit=24', array('data' => array($art(20, 'Proche'), array('id' => 'x', 'name' => 'Sans numéro'), array('name' => ''), $art(21, 'Piège', 1) + array())));
poser($d . '/artist/22', array('id' => 22, 'name' => 'Image refusée', 'picture_medium' => 'https://exemple.invalid/x.jpg'));
verifier('artistes proches : lignes incomplètes écartées', array('20', '21'), array_column(eversoloAlbums::proches('8'), 'id'));
verifier('image d\'un hôte non prévu refusée', '', eversoloAlbums::artisteParId('22')['image']);
verifier('identifiant piégé refusé', null, eversoloAlbums::artisteParId('8/../9'));

// Albums de Deezer : genres, tri et doublons
$al = function ($id, $titre, $fans, $date, $type) { return array('id' => $id, 'title' => $titre, 'fans' => $fans, 'release_date' => $date, 'record_type' => $type, 'cover_medium' => 'https://cdn-images.dzcdn.net/images/cover/x/250x250.jpg'); };
poser($d . '/artist/8/albums?limit=300', array('data' => array($al(1, 'Ancien', 50, '1990-01-01', 'album'), $al(2, 'Connu', 900, '2000-01-01', 'album'), $al(3, 'CONNU', 3, '2020-01-01', 'album'), $al(4, 'Compilation', 10, '2010-01-01', 'compile'), $al(5, 'Court', 70, '2005-01-01', 'ep'), $al(6, 'Seul', 80, '2004-01-01', 'single'), $al(7, 'Connu (Deluxe)', 40, '2001-01-01', 'album'))));
$albums = eversoloAlbums::albumsDeezer('8');
verifier('albums : les plus écoutés', array('Connu', 'Ancien', 'Connu (Deluxe)', 'Compilation'), array_column(eversoloAlbums::choisir($albums, 'albums', 'ecoutes'), 'titre'));
verifier('albums : récents, version la plus écoutée gardée', array('Compilation', 'Connu (Deluxe)', 'Connu', 'Ancien'), array_column(eversoloAlbums::choisir($albums, 'albums', 'recents'), 'titre'));
verifier('EP et singles', array('Seul', 'Court'), array_column(eversoloAlbums::choisir($albums, 'singles', 'ecoutes'), 'titre'));

// Apple : popularité prise chez Deezer, EP et singles reconnus à leur nom
$a = eversoloCatalogue::APPLE_API;
poser($a . '/search?media=music&entity=song&country=FR&limit=25&term=' . rawurlencode('Nirvana premiere maree'), array('results' => array(array('artistId' => 3, 'artistName' => 'Autre'), array('artistId' => 55, 'artistName' => 'Nirvana'))));
$ap = function ($id, $titre, $date) { return array('wrapperType' => 'collection', 'artistId' => 55, 'collectionId' => $id, 'artistName' => 'Nirvana', 'collectionName' => $titre, 'artworkUrl100' => 'https://is1-ssl.mzstatic.com/image/thumb/Music/x/100x100bb.jpg', 'trackCount' => 9, 'releaseDate' => $date . 'T07:00:00Z'); };
poser($a . '/lookup?id=55&entity=album&country=FR&limit=200', array('results' => array($ap(11, 'Ancien', '1990-01-01'), $ap(12, 'Connu', '2000-01-01'), $ap(13, 'Seul - Single', '2004-01-01'), $ap(14, 'Court - EP', '2005-01-01'), $ap(15, 'Apple seulement', '2015-01-01'))));
$apple = eversoloAlbums::albumsApple('Nirvana', 'Première marée', 'FR', $albums);
verifier('Apple : ordre de Deezer', array('Connu', 'Ancien', 'Apple seulement'), array_column(eversoloAlbums::choisir($apple, 'albums', 'ecoutes'), 'titre'));
verifier('Apple : EP et singles sans suffixe', array('Seul', 'Court'), array_column(eversoloAlbums::choisir($apple, 'singles', 'ecoutes'), 'titre'));
verifier('Apple sans Deezer : du plus récent au plus ancien', array('Apple seulement', 'Connu', 'Ancien'), array_column(eversoloAlbums::choisir(eversoloAlbums::albumsApple('Nirvana', 'Première marée', 'FR', array()), 'albums', 'ecoutes'), 'titre'));
poser($a . '/search?media=music&entity=musicArtist&country=FR&limit=25&term=Personne', array('results' => array()));
verifier('Apple : artiste inconnu', null, eversoloAlbums::albumsApple('Personne', '', 'FR', array()));

// Vignettes : texte protégé, album en cours marqué
$html = eversoloAlbums::vignettes(array(array('id' => '1', 'titre' => '<b>"x"</b>', 'annee' => '1990', 'image' => ''), array('id' => '2', 'titre' => 'Connu', 'annee' => '2000', 'image' => '')), 'albums', 'Connu (Deluxe)');
verifier('vignettes : texte protégé', false, strpos($html, '<b>"x"'));
verifier('vignettes : album en cours', 1, substr_count($html, 'evs-aa-joue'));

// Onglets selon les services configurés et la clé Tavily, et service en cours
class eversoloTestAlbums extends eversolo {
	public static $infos = array();
	public function getId() { return 12; }
	public function getConfiguration($k = '', $d = '') { return $d; }
	public function getCache($k = '', $d = null) {
		if ($k !== 'plateformes') { return $d; }
		$s = array();
		foreach (array('qobuz' => 'Qobuz', 'amazonmusic' => 'Amazon Music', 'applemusicV2' => 'Apple Music', 'deezer' => 'Deezer', 'tidal' => 'TIDAL', 'highresaudio' => 'HIGHRESAUDIO', 'soundcloud' => 'SoundCloud', 'idagio' => 'IDAGIO') as $tag => $nom) { $s[] = array('tag' => $tag, 'nom' => $nom, 'icone' => '', 'configure' => $tag !== 'highresaudio'); }
		return array('streaming' => $s, 'radio' => array(), 'podcast' => array());
	}
	public function setCache($k, $v = null, $d = null) { }
	public function getCmd($t = null, $lid = null, $v = null, $m = false) { $x = self::$infos; return isset($x[$lid]) ? new class($x[$lid]) { public $v; public function __construct($v) { $this->v = $v; } public function execCmd() { return $this->v; } } : null; }
	public function essai($nom, array $p = array()) { $m = new ReflectionMethod('eversolo', $nom); $m->setAccessible(true); return $m->invokeArgs($this, $p); }
}
$eq = new eversoloTestAlbums();
verifier('onglets sans clé : ni SoundCloud, ni TIDAL', array('bibliotheque', 'qobuz', 'applemusic', 'deezer'), array_keys($eq->essai('albumsServices')));
eversoloRecherche::garderCle('tvly-dev-essaiEssai0123456789');
$services = $eq->essai('albumsServices');
verifier('onglets avec clé : services configurés, sans Amazon ni service inconnu', array('bibliotheque', 'qobuz', 'applemusic', 'deezer', 'tidal', 'soundcloud'), array_keys($services));
foreach (array('Qobuz' => 'qobuz', 'Apple Music' => 'applemusic', 'Internet Radio' => '', '' => '') as $origine => $voulu) {
	eversoloTestAlbums::$infos = array('origine' => $origine, 'lecture_locale' => 0);
	verifier('service en cours : « ' . $origine . ' »', $voulu, $eq->essai('albumsServiceCourant', array($services)));
}
eversoloTestAlbums::$infos = array('origine' => '', 'lecture_locale' => 1, 'artiste' => 'Various Artists');
verifier('service en cours : bibliothèque', 'bibliotheque', $eq->essai('albumsServiceCourant', array($services)));
verifier('artiste anonyme : message, aucune recherche', 'Le lecteur ne donne pas d\'artiste pour la lecture en cours.', $eq->albumsArtisteListe('deezer', 'albums', 'ecoutes')['message']);
try { $eq->albumsArtisteListe('highresaudio', 'albums', 'ecoutes'); $refus = ''; } catch (Exception $e) { $refus = $e->getMessage(); }
verifier('service non configuré refusé', 'Service inconnu', $refus);

exec('rm -rf ' . escapeshellarg($racine));
echo $echecs === 0 ? "\nTous les tests passent.\n" : "\n$echecs échec(s).\n";
exit($echecs === 0 ? 0 : 1);
