<?php
// Banc d'essai : fenêtre « Albums de l'artiste » (vrai plugin, catalogues factices, bibliothèque du simulateur 127.0.0.1:9529).
// Usage : php -S 127.0.0.1:8094 tests/lecteur/albums.php   puis http://127.0.0.1:8094/?affichage=studio|nuit|standard&couleur=ocean&sombre=1&l=860[&format=rect][&origine=Qobuz|Apple Music|Bibliothèque…][&sanscle=1][&sansqobuz=1][&sansreponse=1][&artiste=…]
$racine = sys_get_temp_dir() . '/evs-aa-banc';
$chemin = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#^/tests/tuile/fa/#', $chemin)) { return false; }
if (preg_match('#^/plugins/eversolo/(core/template/[a-z-]+\.svg)$#', $chemin, $f)) { header('Content-Type: image/svg+xml'); readfile(__DIR__ . '/../../' . $f[1]); return true; }
// Images relayées (pochettes, photos) : un dégradé par adresse
if (isset($_GET['action']) && $_GET['action'] !== 'commun') {
	$t = crc32(($_GET['chemin'] ?? '') . ($_GET['n'] ?? '')) % 360;
	header('Content-Type: image/svg+xml');
	echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="10" height="10" fill="hsl(' . $t . ',45%,30%)"/><circle cx="' . (3 + $t % 5) . '" cy="5" r="3" fill="hsl(' . (($t + 120) % 360) . ',70%,60%)"/></svg>';
	return true;
}
if (!is_dir($racine . '/plugins/eversolo')) {
	@mkdir($racine . '/core/php', 0777, true);
	@mkdir($racine . '/plugins/eversolo', 0777, true);
	file_put_contents($racine . '/core/php/core.inc.php', '<?php
if (!function_exists("__")) { function __($t, $f = "") { return $t; } }
class eqLogic {}
class cmd {}
class jeedom { public static function getTmpFolder($p) { return sys_get_temp_dir(); } }
class log { public static function add() {} }
class cacheValeur { public $v; public function __construct($v) { $this->v = $v; } public function getValue($d = null) { return $this->v === null ? $d : $this->v; } }
class cache { public static $v = array(); public static function byKey($k) { return new cacheValeur(self::$v[$k] ?? null); } public static function set($k, $v, $d = 0) { self::$v[$k] = $v; } }
class utils { public static function encrypt($t) { return "crypt:" . base64_encode(strrev($t)); } public static function decrypt($t) { return strpos($t, "crypt:") === 0 ? strrev(base64_decode(substr($t, 6))) : $t; } }
class config { public static $v = array(); public static function byKey($k, $p = "core", $d = "") { return self::$v[$k] ?? $d; } public static function save($k, $v, $p = "core") { self::$v[$k] = $v; } }
');
}
exec('rm -rf ' . escapeshellarg($racine . '/plugins/eversolo/core') . ' ' . escapeshellarg($racine . '/plugins/eversolo/desktop') . ' && cp -r ' . escapeshellarg(realpath(__DIR__ . '/../../core')) . ' ' . escapeshellarg(realpath(__DIR__ . '/../../desktop')) . ' ' . escapeshellarg($racine . '/plugins/eversolo/'));
require_once $racine . '/plugins/eversolo/core/class/eversolo.class.php';
require __DIR__ . '/../commun.php';
$ajax = substr($chemin, -17) === 'eversolo.ajax.php';
if ($ajax) { parse_str((string) parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_QUERY), $_GET); }
if (!isset($_GET['sanscle'])) { eversoloRecherche::garderCle('tvly-dev-essaiEssai0123456789'); }

/** Place une réponse factice dans le cache du catalogue */
function poser($adresse, $donnees) { cache::$v['eversolo::catalogue::' . sha1($adresse)] = $donnees; }
/** Artiste factice de Deezer */
function artisteFactice($id, $nom) { return array('id' => $id, 'name' => $nom, 'picture_medium' => 'https://cdn-images.dzcdn.net/images/artist/a' . $id . '/250x250.jpg', 'nb_fan' => 1000 - $id, 'nb_album' => 30); }
/** Albums factices d'un artiste : 30 albums, dont deux éditions d'un même nom, 5 EP et singles */
function albumsFactices($id, $nom) {
	$liste = array(array('id' => $id * 100, 'title' => 'Les heures claires (Remastered 2009)', 'fans' => 900, 'release_date' => '2009-05-01', 'record_type' => 'album'), array('id' => $id * 100 + 1, 'title' => 'Les heures claires (Remastered 2009)', 'fans' => 20, 'release_date' => '2010-05-01', 'record_type' => 'album'));
	for ($i = 2; $i <= 29; $i++) { $liste[] = array('id' => $id * 100 + $i, 'title' => 'Album ' . $i . ($i === 3 ? ' au titre vraiment très long pour vérifier la coupure' : ''), 'fans' => 30 * $i, 'release_date' => (1990 + $i) . '-01-01', 'record_type' => $i % 9 === 0 ? 'compile' : 'album'); }
	for ($i = 30; $i <= 34; $i++) { $liste[] = array('id' => $id * 100 + $i, 'title' => 'Single ' . $i, 'fans' => $i, 'release_date' => (1990 + $i) . '-01-01', 'record_type' => $i % 2 ? 'ep' : 'single'); }
	return array('data' => array_map(function ($a) { return $a + array('cover_medium' => 'https://cdn-images.dzcdn.net/images/cover/c' . $a['id'] . '/250x250.jpg'); }, $liste));
}
$d = eversoloRecherche::DEEZER_API;
$nom = 'Collectif Lagune';
poser($d . '/search/track?limit=25&q=' . rawurlencode($nom . ' premiere maree'), array('data' => array(array('id' => 1, 'title' => 'Première marée', 'artist' => artisteFactice(77, 'Un autre')), array('id' => 2, 'title' => 'Première marée', 'artist' => artisteFactice(90, $nom)))));
$proches = array();
for ($i = 101; $i <= 120; $i++) { $proches[] = artisteFactice($i, $i === 103 ? 'Un orchestre au nom vraiment très long' : 'Proche ' . $i); }
foreach (array_merge(array(artisteFactice(90, $nom)), $proches) as $a) {
	poser($d . '/artist/' . $a['id'], $a);
	poser($d . '/artist/' . $a['id'] . '/related?limit=24', array('data' => $proches));
	poser($d . '/artist/' . $a['id'] . '/albums?limit=300', albumsFactices($a['id'], $a['name']));
}
$fixture = function ($n) { return json_decode((string) file_get_contents(__DIR__ . '/../fixtures/' . $n . '_synthetique.json'), true); };
foreach (range(9000, 9034) as $id) {
	poser($d . '/album/' . $id, array('id' => $id, 'title' => $id === 9000 ? 'Les heures claires (Remastered 2009)' : 'Album ' . ($id - 9000)) + $fixture('deezer_album')['album']);
	poser($d . '/album/' . $id . '/tracks?limit=300', $fixture('deezer_album')['titres']);
}
// Qobuz : « Album 3, 6, 11, 17 et 25 » n'y sont pas ; &sansreponse=1 : codes-barres inconnus, donc rien de vérifié
if (!isset($_GET['sansreponse'])) {
	foreach (array_merge(range(9000, 9034), range(10100, 12034)) as $id) {
		cache::$v['eversolo::verifies::barres'][$id] = array((string) (3760000000000 + $id), time() + 600);
		cache::$v['eversolo::verifies::pochettes'][3760000000000 + $id] = array(!in_array($id % 100, array(3, 6, 11, 17, 25), true), time() + 600);
		cache::$v['eversolo::verifies::pochettes'][substr('0' . (3760000000000 + $id), 0, 13)] = array(false, time() + 600);
	}
} else {
	foreach (range(9000, 9034) as $id) { cache::$v['eversolo::verifies::barres'][$id] = array('', time() + 600); }
}
// Moteur web : « Album 25 » et « Album 11 » trouvés sur Qobuz, pas les trois autres
foreach (array(25, 17, 11, 6, 3) as $i) {
	$numero = 'web0album' . $i;
	$titre = 'Album ' . $i . ($i === 3 ? ' au titre vraiment très long pour vérifier la coupure' : '');
	cache::$v['eversolo::web::' . sha1('qobuz.com|' . mb_strtolower($nom . ' ' . eversoloRecherche::nomCourt($titre)))] = $i === 25 || $i === 11 ? array(array('url' => 'https://www.qobuz.com/fr-fr/album/album-' . $i . '-collectif-lagune/' . $numero, 'titre' => $titre . ' - ' . $nom)) : array();
	cache::$v['eversolo::verifies::pochettes'][$numero] = array(true, time() + 600);
}
// Apple : artiste 55, 6 albums et 2 singles ; « Album 29 » est le plus écouté chez Deezer
$a = eversoloCatalogue::APPLE_API;
poser($a . '/search?media=music&entity=song&country=FR&limit=25&term=' . rawurlencode($nom . ' premiere maree'), array('results' => array(array('wrapperType' => 'track', 'artistId' => 55, 'artistName' => $nom))));
$apple = array();
foreach (array('Album 5', 'Album 29', 'Les heures claires', 'Inconnu de Deezer', 'Album 12', 'Album 7', 'Single 31 - Single', 'Single 33 - EP') as $i => $t) {
	$apple[] = array('wrapperType' => 'collection', 'artistId' => 55, 'collectionId' => 1000 + $i, 'artistName' => $nom, 'collectionName' => $t, 'artworkUrl100' => 'https://is1-ssl.mzstatic.com/image/thumb/Music/a' . $i . '/100x100bb.jpg', 'trackCount' => 9, 'releaseDate' => (2000 + $i) . '-03-01T07:00:00Z');
}
poser($a . '/lookup?id=55&entity=album&country=FR&limit=200', array('results' => $apple));
$album = $fixture('apple_album');
foreach (range(1000, 1007) as $id) { poser($a . '/lookup?id=' . $id . '&entity=song&country=FR&limit=200', $album); }
// SoundCloud
$web = array_map(function ($r) { return array('url' => $r['url'], 'titre' => $r['title']); }, $fixture('tavily')['soundcloud']);
foreach (array($nom, $nom . ' playlist') as $texte) { cache::$v['eversolo::web::' . sha1('soundcloud.com|' . mb_strtolower($texte))] = $web; }
foreach ($fixture('soundcloud_oembed') as $n => $brut) {
	foreach (array('https://soundcloud.com/essai/' . $n, 'https://soundcloud.com/Essai/' . $n, 'https://soundcloud.com/essai/sets/' . $n) as $l) { poser(eversoloCatalogue::SOUNDCLOUD_OEMBED . '?format=json&url=' . rawurlencode($l), $brut); }
}

/** Commande info factice */
class cmdBanc { public $v; public function __construct($v) { $this->v = $v; } public function execCmd() { return $this->v; } }
/** Équipement factice : bibliothèque du simulateur, lancements seulement notés (l'album 9029, 1001 ou 0 est refusé) */
class eversoloAa extends eversolo {
	public function getId() { return 12; }
	public function getHumanName($a = false, $b = false) { return '[Salon][Eversolo]'; }
	public function getConfiguration($k = '', $d = '') { $c = array('formatBoutons' => ($_GET['format'] ?? '') === 'rect' ? 'rectangulaire' : 'arrondi', 'affichage' => $_GET['affichage'] ?? 'studio', 'couleur' => $_GET['couleur'] ?? 'foret', 'nuitSombre' => isset($_GET['sombre']) ? 1 : 0, 'reglagesModifiables' => isset($_GET['modif']) ? 1 : 0); return $c[$k] ?? $d; }
	public function getCache($k = '', $d = null) {
		if ($k !== 'plateformes') { return $d; }
		$s = array();
		foreach (array('qobuz' => 'Qobuz', 'amazonmusic' => 'Amazon Music', 'applemusic' => 'Apple Music', 'deezer' => 'Deezer', 'tidal' => 'TIDAL', 'highresaudio' => 'HIGHRESAUDIO', 'soundcloud' => 'SoundCloud', 'idagio' => 'IDAGIO') as $tag => $nom) { $s[] = array('tag' => $tag, 'nom' => $nom, 'icone' => '', 'configure' => $tag !== 'highresaudio'); }
		return array('streaming' => $s, 'radio' => array(), 'podcast' => array());
	}
	public function setCache($k, $v = null, $d = null) { }
	public function hasRight($x) { return true; }
	public function aCapacite($c) { return true; }
	public function getApi($delai = 3.0) { return new eversoloApi('127.0.0.1', 9529, 2); }
	public function rafraichir($a = true, $b = false, $c = null) { }
	public function checkAndUpdateCmd($l, $v, $d = null, ...$a) { }
	public function getCmd($type = null, $lid = null, $v = null, $m = false) {
		$origine = $_GET['origine'] ?? 'Qobuz';
		$local = $origine === 'Bibliothèque';
		$i = array('etat' => 1, 'origine' => $origine, 'lecture_locale' => $local ? 1 : 0, 'titre' => $local ? 'So What' : 'Première marée (Live)', 'artiste' => $_GET['artiste'] ?? ($local ? 'Artiste interne' : 'Collectif Lagune feat. Un Invité'), 'album' => $local ? 'Premier album' : 'Les heures claires');
		return $type !== 'action' && isset($i[$lid]) ? new cmdBanc($i[$lid]) : null;
	}
	/** Lancement noté dans le journal du banc ; refus pour trois numéros */
	private function noter($quoi) { if (preg_match('/ (9029|1001|0) /', $quoi . ' ')) { throw new Exception('Le lecteur n\'a pas pu lancer cet album : il manque peut-être sur ce service.'); } usleep(200000); }
	public function catalogueJouer($s, $a, $t = '') { $this->noter($s . ' ' . $a . ' ' . $t); }
	public function appleJouer($a, $t = 0) { $this->noter('apple ' . $a . ' t' . $t); }
	public function lienJouer($c) { $this->noter('soundcloud ' . $c); }
	public function biblioJouer(array $q) { $this->noter('biblio ' . $q['album'] . ' m' . $q['musique']); }
}
if (!isset($_GET['sansqobuz'])) { cache::$v['eversolo::streaming::12'] = array('qobuz' => array('service' => 'qobuz', 'adresse' => 'https://essai.exemple.invalid/qobuz/track/900'), 'deezer' => array('service' => 'deezer', 'adresse' => 'https://essai.exemple.invalid/deezer/track/900')); }
// Favoris du plugin propres à chaque essai (?essai=…)
eversoloFavoris::$dossierTest = sys_get_temp_dir() . '/evs-banc-albums-' . preg_replace('/[^a-z0-9]/', '', (string) ($_GET['essai'] ?? ''));
$eq = new eversoloAa();
if ($ajax) {
	header('Content-Type: application/json');
	try {
		$p = $_POST;
		// Cœur et « + » d'un titre (?modif=1 : modifications permises)
		$titres = array('favoriChercher' => function () use ($eq, $p) { return $eq->favoriChercher($p['service'], $p['album'], $p['titre']); }, 'favoriRetirer' => function () use ($eq, $p) { return $eq->retirerFavori($p['type'], $p['titre']); },
			'playlistsAjout' => function () use ($eq) { return $eq->playlistsAjout(); }, 'titreAjouter' => function () use ($eq, $p) { return $eq->titreAjouter($p['service'], $p['album'], $p['titre'], intval($p['playlist']), $p['nouveau'] ?? ''); });
		$r = isset($titres[$p['action']]) ? $titres[$p['action']]() : ($p['action'] === 'albumsArtisteListe' ? $eq->albumsArtisteListe($p['service'], $p['genre'], $p['tri'], $p['artiste'], intval($p['debut'])) : ($p['action'] === 'albumsArtisteAlbum' ? $eq->albumsArtisteAlbum($p['service'], $p['album']) : ($p['action'] === 'albumsArtisteChercher' ? $eq->albumsArtisteChercher($p['artiste'], explode(',', $p['albums'])) : $eq->albumsArtisteJouer($p['service'], $p['album'], $p['titre']))));
		echo json_encode(array('state' => 'ok', 'result' => $r));
	} catch (Exception $e) {
		echo json_encode(array('state' => 'error', 'result' => $e->getMessage()));
	}
	return true;
}
if ($chemin !== '/') { http_response_code(404); return true; }
$sombre = isset($_GET['sombre']);
$l = isset($_GET['l']) ? max(280, intval($_GET['l'])) : 860;
echo '<!DOCTYPE html><html><head><link rel="icon" href="data:,"><link rel="stylesheet" href="/tests/tuile/fa/css/all.min.css"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font:14px "Lato","Segoe UI",Arial,sans-serif;background:' . ($sombre ? '#0c0e12' : '#cfd3d8') . '}'
	. '.cadre{width:' . $l . 'px;max-width:100%;box-sizing:border-box;background:' . ($sombre ? '#1b1d22;color:#ddd' : '#fff;color:#333') . ';border-radius:10px;overflow:hidden}.titre{background:#3c4652;color:#fff;padding:10px 16px;font-size:15px}'
	. 'button{border-radius:0!important;box-shadow:1px 1px 3px rgba(0,0,0,.4)}</style></head><body' . ($sombre ? ' data-theme="core2019_Dark"' : '') . '><div class="cadre"><div class="titre">Albums de l\'artiste</div><div>' . $eq->htmlListe('albums') . '</div></div></body></html>';
