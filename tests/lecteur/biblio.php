<?php
// Banc d'essai : fenêtres Bibliothèque, Favoris et Radios (Laut.fm compris) avec le simulateur (127.0.0.1:9529), servies par php -S.
// Usage : php -S 127.0.0.1:8082 tests/lecteur/biblio.php puis http://127.0.0.1:8082/?type=bibliotheque|favoris|services|radios|applis|connect|cloud[&affichage=studio|nuit|standard&couleur=foret&sombre=1]
// Les listes de laut.fm (Internet) sont remplacées par des données factices placées dans le cache.
$racine = sys_get_temp_dir() . '/evs-biblio-banc';
$recent = max(array_map('filemtime', array_merge(glob(__DIR__ . '/../../core/class/*.php'), glob(__DIR__ . '/../../core/template/*.*'), glob(__DIR__ . '/../../desktop/js/*.js'))));
if (!is_file($racine . '/plugins/eversolo/desktop/js/eversolo.question.js') || filemtime($racine . '/plugins/eversolo/core/class/eversolo.class.php') < $recent) {
	@mkdir($racine . '/core/php', 0777, true);
	@mkdir($racine . '/plugins/eversolo', 0777, true);
	exec('rm -rf ' . escapeshellarg($racine . '/plugins/eversolo/core') . ' ' . escapeshellarg($racine . '/plugins/eversolo/desktop') . ' && cp -r ' . escapeshellarg(realpath(__DIR__ . '/../../core')) . ' ' . escapeshellarg(realpath(__DIR__ . '/../../desktop')) . ' ' . escapeshellarg($racine . '/plugins/eversolo/'));
}
// Écrit à côté puis renommé : deux requêtes en même temps ne lisent jamais un fichier à moitié écrit
file_put_contents($racine . '/core/php/core.' . getmypid() . '.tmp', '<?php
if (!function_exists("__")) { function __($t, $f = "") { return $t; } }
class eqLogic {}
class cmd {}
class jeedom { public static function getTmpFolder($p) { return sys_get_temp_dir(); } }
class log { public static function add() {} }
class cacheValeur { public $v; public function __construct($v) { $this->v = $v; } public function getValue($d = null) { return $this->v === null ? $d : $this->v; } }
class cache { public static $v = array(); public static function byKey($k) { return new cacheValeur(isset(self::$v[$k]) ? self::$v[$k] : null); } public static function set($k, $v, $d = 0) { self::$v[$k] = $v; } }
class utils { public static function encrypt($t) { return "crypt:" . base64_encode(strrev($t)); } public static function decrypt($t) { return strpos($t, "crypt:") === 0 ? strrev(base64_decode(substr($t, 6))) : $t; } }
class config { public static $v = array(); public static function byKey($k, $p = "core", $d = "") { return isset(self::$v[$k]) ? self::$v[$k] : $d; } public static function save($k, $v, $p = "core") { self::$v[$k] = $v; } }
');
rename($racine . '/core/php/core.' . getmypid() . '.tmp', $racine . '/core/php/core.inc.php');
require_once $racine . '/plugins/eversolo/core/class/eversolo.class.php';
require __DIR__ . '/../commun.php';

// Laut.fm factice : 40 genres (noms longs compris) et une page de stations
$genres = array();
foreach (array('Jazz', 'Pop', 'Rock', 'Électro', 'Musique classique contemporaine et expérimentale', 'Hip-Hop', 'Schlager', 'Ambient') as $g) {
	$genres[] = array('name' => $g);
}
cache::$v['eversolo::lautfm::' . sha1('/genres')] = $genres;
$stations = array();
for ($i = 1; $i <= 12; $i++) {
	$stations[] = array('name' => 'station_' . $i, 'display_name' => 'Station de test numéro ' . $i . ($i == 3 ? ' avec un nom vraiment très long pour la coupure' : ''), 'format' => 'Format', 'location' => 'Ville', 'stream_url' => 'https://station' . $i . '.stream.laut.fm/station_' . $i);
}
cache::$v['eversolo::lautfm::' . sha1('/stations/genre/Jazz?limit=30&offset=0')] = $stations;
// Deux pages pour le genre Rock (30 puis 5 stations) et une recherche (« jazz » : 2 trouvées)
$page = function ($debut, $nombre) { $r = array(); for ($i = $debut; $i < $debut + $nombre; $i++) { $r[] = array('name' => 'rock_' . $i, 'display_name' => 'Rock ' . $i, 'format' => '', 'stream_url' => 'https://rock' . $i . '.stream.laut.fm/rock_' . $i); } return $r; };
cache::$v['eversolo::lautfm::' . sha1('/stations/genre/Rock?limit=30&offset=0')] = $page(1, 30);
cache::$v['eversolo::lautfm::' . sha1('/stations/genre/Rock?limit=30&offset=30')] = $page(31, 5);
cache::$v['eversolo::lautfm::' . sha1('/search/stations?query=jazz&limit=30&offset=0')] = array('total' => 2, 'results' => array(array('items' => array(array('station' => array('name' => 'jazz_test', 'display_name' => 'Jazz Test', 'stream_url' => 'https://jazztest.stream.laut.fm/jazz_test')), array('station' => array('name' => 'jazz_2', 'display_name' => 'Jazz 2'))))));
// Flux des stations listées : gardés d'un appel à l'autre (le cache du banc est vidé à chaque requête)
$memoireLaut = sys_get_temp_dir() . '/evs-banc-lautflux.json';
cache::$v['eversolo::lautflux::12'] = json_decode((string) @file_get_contents($memoireLaut), true);

// Catalogues factices de Spreaker et d'Apple (?texte=essai), et flux RSS des émissions déjà lu
$fixture = function ($nom) { return json_decode((string) file_get_contents(__DIR__ . '/../fixtures/' . $nom . '_synthetique.json'), true); };
foreach (array('https://api.spreaker.com/v2/show-categories' => 'spreaker_categories', 'https://api.spreaker.com/v2/explore/categories/1/items?limit=20' => 'spreaker_categorie', 'https://api.spreaker.com/v2/explore/categories/1/items?limit=20&last_id=302' => 'spreaker_recherche',
	'https://api.spreaker.com/v2/search?type=shows&q=essai&limit=20' => 'spreaker_recherche', 'https://api.spreaker.com/v2/search?type=shows&q=essai&limit=20&offset=20' => 'spreaker_categorie',
	'https://itunes.apple.com/search?media=music&entity=album&country=FR&limit=100&term=essai' => 'apple_albums', 'https://itunes.apple.com/search?media=music&entity=musicArtist&country=FR&limit=100&term=essai' => 'apple_artistes',
	'https://itunes.apple.com/search?media=music&entity=song&country=FR&limit=100&term=essai' => 'apple_titres', 'https://itunes.apple.com/lookup?id=77&entity=album&country=FR&limit=200' => 'apple_albums',
	'https://itunes.apple.com/lookup?id=1000&entity=song&country=FR&limit=200' => 'apple_album') as $adresse => $nom) {
	cache::$v['eversolo::catalogue::' . sha1($adresse)] = $fixture($nom);
}
// Liens SoundCloud factices (https://soundcloud.com/essai/titre, /playlist, /artiste, /long, /refuse, et on.soundcloud.com/court) ; liens gardés d'un appel à l'autre, ?vide=1 les efface
foreach ($fixture('soundcloud_oembed') as $nom => $brut) {
	cache::$v['eversolo::catalogue::' . sha1(eversoloCatalogue::SOUNDCLOUD_OEMBED . '?format=json&url=' . rawurlencode($nom === 'playlist' ? 'https://soundcloud.com/essai/sets/playlist' : 'https://soundcloud.com/essai/' . $nom))] = $brut;
	if ($nom === 'titre') { cache::$v['eversolo::catalogue::' . sha1(eversoloCatalogue::SOUNDCLOUD_OEMBED . '?format=json&url=' . rawurlencode('https://on.soundcloud.com/court'))] = $brut; }
}
// Recherche Qobuz et SoundCloud (?texte=essai) : catalogue de Deezer et résultats web factices ; cookie cle : clé de recherche enregistrée. L'album 500 n'est pas sur Qobuz
if (isset($_COOKIE['cle'])) { eversoloRecherche::garderCle('tvly-dev-essaiEssai0123456789'); }
foreach (array('/search/album?limit=100&q=essai' => $fixture('deezer_albums'), '/search/artist?limit=100&q=essai' => $fixture('deezer_artistes'), '/search/track?limit=100&q=essai' => $fixture('deezer_titres'), '/artist/90/albums?limit=300' => $fixture('deezer_artiste_albums'),
	'/album/4305070002' => $fixture('deezer_album')['album'], '/album/4305070002/tracks?limit=300' => $fixture('deezer_album')['titres'],
	'/album/500' => array('id' => 500, 'title' => 'Marée basse', 'upc' => '', 'artist' => array('id' => 91, 'name' => 'Marée Haute')) + $fixture('deezer_album')['album'], '/album/500/tracks?limit=300' => $fixture('deezer_album')['titres']) as $adresse => $donnees) {
	cache::$v['eversolo::catalogue::' . sha1(eversoloRecherche::DEEZER_API . $adresse)] = $donnees;
}
$web = function ($site) use ($fixture) { return array_map(function ($r) { return array('url' => $r['url'], 'titre' => $r['title']); }, $fixture('tavily')[$site]); };
foreach (array('qobuz.com|collectif lagune les heures claires' => $web('qobuz'), 'qobuz.com|marée haute maree basse' => array(), 'soundcloud.com|essai' => $web('soundcloud'), 'soundcloud.com|essai playlist' => $web('soundcloud'), 'soundcloud.com|rien playlist' => array()) as $recherche => $trouves) {
	cache::$v['eversolo::web::' . sha1($recherche)] = $trouves;
}
// Playlists publiques (?texte=essai) de Deezer, Qobuz et Apple Music ; Apple Music : un titre à envoyer avec la demande, trouvé dans son catalogue
cache::$v['eversolo::catalogue::' . sha1(eversoloRecherche::DEEZER_API . '/search/playlist?limit=100&q=essai')] = $fixture('deezer_playlists');
cache::$v['eversolo::catalogue::' . sha1('https://itunes.apple.com/search?media=music&entity=song&country=FR&limit=100&term=playlist')] = $fixture('apple_titres');
foreach (array('qobuz.com' => 'qobuz', 'music.apple.com' => 'applemusic') as $site => $nom) {
	cache::$v['eversolo::web::' . sha1($site . '|playlist essai')] = array_map(function ($r) { return array('url' => $r['url'], 'titre' => $r['title']); }, $fixture('tavily_playlists')[$nom]);
	cache::$v['eversolo::web::' . sha1($site . '|playlist rien')] = array();
}
// Numéros connus de Qobuz, dits d'avance (aucun accès à Internet)
foreach (array('0088497757032' => false, '0884977570328' => true, 'xk3tk5ab12cd' => true, 'live0live0' => true) as $numero => $existe) { cache::$v['eversolo::verifies::pochettes'][$numero] = array($existe, time() + 600); }
cache::$v['eversolo::catalogue::' . sha1(eversoloCatalogue::SOUNDCLOUD_OEMBED . '?format=json&url=' . rawurlencode('https://soundcloud.com/Essai/titre'))] = $fixture('soundcloud_oembed')['titre'];
// Un fichier par affichage essayé (cookie), pour des essais en parallèle
$memoireLiens = sys_get_temp_dir() . '/evs-banc-liens-' . preg_replace('/[^a-z0-9]/', '', (string) ($_COOKIE['essai'] ?? '')) . '.json';
if (isset($_GET['vide'])) { @unlink($memoireLiens); }
cache::$v['eversolo::liens::12'] = json_decode((string) @file_get_contents($memoireLiens), true);
// Cookie qobuz : un titre Qobuz a déjà joué sur ce lecteur (adresse factice)
if (isset($_COOKIE['qobuz'])) {
	cache::$v['eversolo::streaming::12'] = array('qobuz' => array('service' => 'qobuz', 'id' => '900', 'titre' => 'Titre joué', 'artiste' => 'Essai', 'album' => '', 'pochette' => '', 'qualite' => '', 'format' => 'flac', 'bits' => 16, 'frequence' => 44100, 'debit' => 900, 'adresse' => 'https://essai.exemple.invalid/qobuz/track/900', 'le' => time()));
	// Cookie autres : un titre Deezer aussi
	if (isset($_COOKIE['autres'])) { cache::$v['eversolo::streaming::12']['deezer'] = array('service' => 'deezer', 'adresse' => 'https://essai.exemple.invalid/deezer/track/900') + cache::$v['eversolo::streaming::12']['qobuz']; }
}
$connus = array();
$fluxLus = array();
foreach (array_merge(eversoloCatalogue::normaliserEmissions($fixture('spreaker_recherche'))['podcasts'], eversoloCatalogue::normaliserEmissions($fixture('spreaker_categorie'))['podcasts']) as $p) {
	$connus[$p['cle']] = $p;
	$episodesFactices = array();
	for ($i = 1; $i <= 30; $i++) {
		$episodesFactices[] = array('titre' => 'Épisode ' . $i . ($i == 2 ? ' avec un titre vraiment très long pour vérifier le retour à la ligne sur un téléphone' : ''), 'date' => 1797000000 - $i * 604800, 'duree' => 1500 + $i * 60, 'audio' => 'https://exemple.invalid/' . $i . '.mp3', 'id' => sha1((string) $i));
	}
	$fluxLus[$p['cle']] = array('date' => time(), 'flux' => array('langue' => 'fr', 'titre' => $p['titre'], 'description' => 'Description factice de cette émission.', 'episodes' => $episodesFactices));
}
cache::$v['eversolo::podcasts::12::podcastsCles'] = $connus;
cache::$v['eversolo::podcasts::12::podcastsFlux'] = $fluxLus;

/** Commande factice */
class cmdFactice { public $id; public $v; public function __construct($id, $v) { $this->id = $id; $this->v = $v; } public function getId() { return $this->id; } public function execCmd() { return $this->v; } }
/** Cookie « longue » (rang du titre en cours) : file de 265 titres, 37 playlists dont la première de 75 titres ; les autres demandes vont au simulateur */
class eversoloApiLongue extends eversoloApi {
	/** Titres inventés n° $de à $a, sans ceux retirés pendant l'essai */
	private static function titres($nom, $total, array $p, $retires = array()) {
		$t = array();
		for ($i = 1; $i <= $total; $i++) { if (!in_array($i, $retires, true)) { $t[] = array('id' => $i, 'type' => 3, 'title' => $nom . ' ' . $i, 'artist' => 'Artiste ' . $i, 'duration' => 200000 + $i * 1000, 'sourceType' => 11, 'trackId' => 'B' . $i); } }
		return array('total' => count($t), 'array' => array_slice($t, intval($p['start'] ?? 0), intval($p['count'] ?? 50)));
	}
	/** Cookie « melee » (avec longue=1) : file de 40 titres de plusieurs sources, favoris de la bibliothèque gardés dans $f ; cookie bouge : titres retirés au début ; @return array|null null : au simulateur */
	private static function melee($c, array $p, $f) {
		$favoris = is_file($f) ? (array) json_decode((string) file_get_contents($f), true) : array(70);
		if ($c === 'favor') { file_put_contents($f, json_encode(array_values(array_merge(array_diff($favoris, array(intval($p['id']))), $p['favor'] ? array(intval($p['id'])) : array())))); return array('status' => 200); }
		if ($c === 'getFavorites') { return array('total' => count($favoris), 'array' => array_map(function ($id) { return array('id' => $id, 'databaseId' => $id, 'title' => 'Fichier ' . $id); }, $favoris)); }
		if ($c !== 'getPlayQueue') { return null; }
		$t = function ($titre, $source, array $plus) { return $plus + array('id' => -abs(crc32($titre)), 'type' => 3, 'title' => $titre, 'artist' => 'Collectif Lagune', 'album' => 'Les heures claires', 'duration' => 201000, 'url' => 'https://secret.exemple.invalid/jeton') + ($source > 0 ? array('sourceType' => $source, 'databaseId' => 0) : array()); };
		$l = array($t('Titre 1', 10, array('trackId' => '5000', 'artist' => 'Artiste 1')), $t('Fichier 70', 0, array('id' => 70, 'databaseId' => 70, 'favor' => false)), $t('Fichier 71', 0, array('id' => 71, 'databaseId' => 71, 'favor' => false)),
			$t('Ouverture', 10, array('trackId' => '5001')), $t('Suite', 10, array('trackId' => '5002', 'duration' => 301000)), $t('Un titre Apple Music avec un nom vraiment très long qui ne tient pas', 31, array('trackId' => '2001')),
			$t('Titre Amazon', 11, array('trackId' => 'B0ESSAI001')), $t('Titre SoundCloud', 22, array('id' => 2347182728 - 4294967296)), $t('Épisode', 30, array()));
		for ($i = count($l); $i < 40; $i++) { $l[] = $t($i === 12 ? 'Ouverture' : 'Piste ' . $i, 10, array('trackId' => $i === 12 ? '5001' : (string) (6000 + $i))); }
		$l = array_slice($l, intval($_COOKIE['bouge'] ?? 0));
		return array('total' => count($l), 'array' => array_slice($l, intval($p['start'] ?? 0), intval($p['count'] ?? 50)));
	}
	public function requete($chemin, $p = array()) {
		$c = basename($chemin); $f = sys_get_temp_dir() . '/evs-banc-longue-' . preg_replace('/[^a-z0-9]/', '', (string) ($_COOKIE['essai'] ?? '')) . '.json';
		if (isset($_COOKIE['melee'])) { return self::melee($c, $p, $f) ?? parent::requete($chemin, $p); }
		if ($c === 'getPlayQueue') { return self::titres('Titre', intval($_COOKIE['file'] ?? 265), $p); }
		if ($c === 'getSongLists') { $l = array(); for ($i = 1; $i <= intval($_COOKIE['listes'] ?? 37); $i++) { $l[] = array('count' => 75, 'obj' => array('id' => $i, 'name' => sprintf('Playlist %02d', $i))); } return $l; }
		if ($c === 'getSongListMusics') { return self::titres('Morceau', 75, $p, (array) json_decode((string) @file_get_contents($f), true)); }
		if ($c === 'removeSongFromSongList') { file_put_contents($f, json_encode(array_merge((array) json_decode((string) @file_get_contents($f), true), array(intval($p['audioId']))))); return array('status' => 200); }
		return parent::requete($chemin, $p);
	}
}
/** Équipement factice relié au simulateur */
class eversoloBanc extends eversolo {
	public $cfg = array(); public $cache = array();
	public function getId() { return 12; }
	public function getHumanName() { return '[Salon][Eversolo]'; }
	public function getConfiguration($k = '', $d = '') { return $k === '' ? $this->cfg : (isset($this->cfg[$k]) ? $this->cfg[$k] : $d); }
	public function getCache($k = '', $d = null) { return $k === 'themesMolette' && isset($_GET['themes']) ? self::themesBanc() : (isset($this->cache[$k]) ? $this->cache[$k] : $d); }
	/** Treize thèmes de molette (?type=ecran&themes=1, le 7 actif) ; ?themes=noms : un nom sans numéro */
	public static function themesBanc() {
		$t = array();
		for ($i = 0; $i < 13; $i++) { $t[] = array('tag' => (string) $i, 'nom' => $i === 0 ? 'Off' : ($i === 3 && $_GET['themes'] === 'noms' ? 'Horloge' : 'Thème ' . $i), 'icone' => $i === 0 ? '' : 'theme' . $i . '.png', 'actif' => $i === 7); }
		return $t;
	}
	/** ?type=ecran&pochettes=1 : les trois styles de la pochette, réponse réelle du DMP-A10 */
	public function lireStylesPochette($api = null) { return isset($_GET['pochettes']) ? eversoloApi::normaliserStyles(json_decode(file_get_contents(__DIR__ . '/../fixtures/getPlayModeList_dmpa10_reel.json'), true)) : parent::lireStylesPochette($api); }
	public function setCache($k, $v = null) { $this->cache[$k] = $v; }
	public function hasRight($d) { return true; }
	public function aCapacite($c) { return true; }
	public function getApi($delai = 3.0) { return isset($_COOKIE['longue']) ? new eversoloApiLongue('127.0.0.1', 9529, 2) : new eversoloApi('127.0.0.1', 9529, 2); }
	public function rafraichir($a = true, $b = false, $c = null) { return true; }
	public function refreshWidget() {}
	/** Pas de commandes sur ce banc : rien à relever après un lancement */
	protected function releverLancement($avant) {}
	/** ?soundcloud=1|0 : services choisis plus bas, sans relire le simulateur */
	public function lirePlateformes($api = null, $relireCoches = false) { return isset($_GET['soundcloud']) ? $this->cache['plateformes'] : parent::lirePlateformes($api, $relireCoches); }
	/** File du simulateur avec des pochettes : fichiers de la bibliothèque (1 et 2), image d'un service (3), aucune (4) */
	public function pageFileAttente($debut = -1) {
		$l = parent::pageFileAttente($debut);
		if (isset($_COOKIE['melee'])) { return $l; }
		foreach ($l['titres'] as $n => &$m) { $m['idBiblio'] = $n < 2 ? 70 + $n : 0; $m['pochette'] = $n === 2 ? 'https://static.qobuz.com/images/covers/ab/cd/essai_230.jpg' : ''; }
		return $l;
	}
	public $listeServices = '';
	/** ?rec=AirPlay : récepteur en cours (fenêtres Connect et Cloud), en attente, ou en lecture avec &joue=1 */
	public function getCmd($type = null, $lid = null, $v = null, $m = false) {
		$infos = isset($_GET['rec']) ? array('recepteur' => $_GET['rec'], 'origine' => isset($_GET['joue']) ? 'Flux externe' : 'Qobuz', 'statut' => isset($_GET['joue']) ? 'Lecture' : 'Pause') : array();
		// ?type=paroles&bt=0|215 : titre envoyé par un téléphone en Bluetooth, et sa durée (0 : inconnue)
		$bt = isset($_GET['bt']) ? array('origine' => array(21, 'Bluetooth'), 'titre' => array(22, 'Titre du téléphone'), 'artiste' => array(23, 'Artiste Essai'), 'statut' => array(24, 'Lecture'), 'position' => array(25, 30), 'duree' => array(26, intval($_GET['bt'])), 'lecture_locale' => array(33, 0)) : array();
		if ($type === 'info' && isset($bt[$lid])) { return new cmdFactice($bt[$lid][0], $bt[$lid][1]); }
		// ?type=paroles&karaoke=pourcent|db : volume du mode karaoké
		$karaoke = array('volume' => array(31, 40), 'volume_db' => array(32, -60), 'volume_monter' => array(41, ''), 'volume_baisser' => array(42, ''),
			'file_lire' => array(43, ''), 'playlist_lancer' => array(44, ''), 'lecture_locale' => array(33, 1)); // Listes du mode karaoké
		if ((isset($_GET['karaoke']) || in_array($_POST['action'] ?? '', array('fileKaraoke', 'playlistsKaraoke'), true)) && isset($karaoke[$lid])) { return $lid === 'playlist_lancer' ? new cmdListe($this, 44) : new cmdFactice($karaoke[$lid][0], $karaoke[$lid][1]); }
		// Cookie longue : titre en cours et commandes des fenêtres « À suivre » et « Playlists »
		$longue = isset($_COOKIE['longue']) ? array('lecture_locale' => array(33, 0), 'file_attente' => array(34, 1), 'titre' => array(35, 'Titre ' . $_COOKIE['longue']), 'artiste' => array(36, 'Artiste ' . $_COOKIE['longue']), 'file_lire' => array(43, ''), 'playlist_lancer' => array(44, '')) : array();
		if (isset($longue[$lid])) { return $lid === 'playlist_lancer' ? new cmdListe($this, 44) : new cmdFactice($longue[$lid][0], $longue[$lid][1]); }
		// ?origine=Qobuz : service en cours (commande 5), suivi en direct par la fenêtre Streaming
		if ($type === 'info' && $lid === 'origine' && isset($_GET['origine'])) { return new cmdFactice(5, $_GET['origine']); }
		// Fenêtre Écran (?type=ecran) : commandes de luminosité et d'affichage factices
		$ecran = array('luminosite_ecran_regler' => 61, 'luminosite_molette_regler' => 62, 'ecran_on' => 63, 'ecran_off' => 64, 'ecran_seul_off' => 65, 'afficher_pochette' => 66, 'afficher_vu' => 67);
		$niveaux = array('luminosite_ecran' => 61, 'luminosite_molette' => 77, 'ecran' => 1, 'mode_ecran' => 'Pochette');
		if (isset($_GET['themes']) && $lid === 'theme_molette_choisir') { return new cmdListe($this, 68); }
		if (isset($_GET['type']) && $_GET['type'] === 'ecran' && (isset($ecran[$lid]) || isset($niveaux[$lid]))) { return new cmdFactice($ecran[$lid] ?? 1, $niveaux[$lid] ?? ''); }
		// ?type=entrees|sorties : prises du DMP-A10, la première en cours
		$prises = array('source_choisir' => 'Lecteur interne;Entrée Bluetooth;Entrée USB-B;Entrée Optique 1;Entrée Optique 2;Entrée Coaxiale 1;Entrée Coaxiale 2;Entrée ARC;RCA 1 In;RCA 2 In;Entrée XLR', 'sortie_choisir' => 'XLR;RCA;XLR/RCA;OPT/COAX;USB DAC');
		if (isset($_GET['type']) && in_array($_GET['type'], array('entrees', 'sorties'), true)) {
			if (isset($prises[$lid])) { $l = new cmdListe($this, 79); $l->liste = preg_replace('/[^;]+/', '$0|$0', $prises[$lid]); return $l; }
			if ($type === 'info' && ($lid === 'source' || $lid === 'sortie')) { return new cmdFactice(80, $lid === 'source' ? 'Lecteur interne' : 'XLR'); }
		}
		return $lid === 'service_choisir' ? new cmdListe($this) : ($lid === 'recepteur_choisir' ? new cmdListe($this, 78) : ($type === 'info' && isset($infos[$lid]) ? new cmdFactice(1, $infos[$lid]) : null));
	}
	public function checkAndUpdateCmd($l, $v, $d = null, ...$a) {}
	public function setConfiguration($k, $v) { $this->cfg[$k] = $v; return $this; }
	public function save($d = false) {}
	/** Fenêtre « Services affichés sur la tuile » : choix, relevé et liste de la commande gardés entre deux appels (fichier temporaire) */
	const MEMOIRE = '/evs-banc-services.json';
	public function charger() {
		$m = json_decode((string) @file_get_contents(sys_get_temp_dir() . self::MEMOIRE), true);
		$this->cfg['servicesAffichage'] = $m['choix'] ?? array(); $this->cache = $m['cache'] ?? array(); $this->listeServices = $m['liste'] ?? '';
	}
	public function garder() { file_put_contents(sys_get_temp_dir() . self::MEMOIRE, json_encode(array('choix' => $this->cfg['servicesAffichage'], 'cache' => $this->cache, 'liste' => $this->listeServices))); }
}
/** Commande « Ouvrir un service » factice : sa liste est gardée par l'équipement du banc */
class cmdListe {
	public $eq; public $id; public $liste; public function __construct($eq, $id = 77) { $this->eq = $eq; $this->id = $id; } public function getId() { return $this->id; } public function execCmd() { return ''; } public function save() {}
	public function getConfiguration($k, $d = '') { return $this->liste !== null ? $this->liste : $this->eq->listeServices; } public function setConfiguration($k, $v) { $this->eq->listeServices = $v; }
}
$eq = new eversoloBanc();
$eq->cfg = array('formatBoutons' => isset($_GET['format']) && $_GET['format'] === 'rect' ? 'rectangulaire' : 'arrondi', 'affichage' => isset($_GET['affichage']) && in_array($_GET['affichage'], array('standard', 'nuit'), true) ? $_GET['affichage'] : 'studio', 'couleur' => isset($_GET['couleur']) ? preg_replace('/[^a-z]/', '', $_GET['couleur']) : '');

// ?acces=0|playlists|1 (gardé en cookie) : « Accès aux réglages » ; sans lui, l'écran, les radios et les podcasts se modifient sur ce banc
$acces = $_GET['acces'] ?? $_COOKIE['acces'] ?? (in_array($_GET['type'] ?? '', array('ecran', 'radios', 'podcasts', 'spreaker', 'veille'), true)
	|| in_array($_POST['action'] ?? '', array('radiosFavori', 'radiosLautFavori', 'podcastsAbonner'), true) ? 'playlists' : null);
if ($acces !== null) { $eq->cfg['reglagesModifiables'] = $acces; }
if (isset($_GET['acces'])) { setcookie('acces', $_GET['acces']); }
// Cookie taille : « Titres affichés par liste »
if (isset($_COOKIE['taille'])) { $eq->cfg['tailleListe'] = $_COOKIE['taille']; }
// Fenêtre « Favoris » : liste du plugin propre à chaque essai (cookie essai), service en cours d'écoute (cookie encours : clé de eversoloFavoris::SERVICES)
if (isset($_COOKIE['essai'])) { eversoloFavoris::$dossierTest = $racine . '/favoris-' . preg_replace('/[^a-z0-9]/', '', (string) $_COOKIE['essai']); }
if (isset($_COOKIE['encours'])) { $eq->cache['favoriTitre'] = array('id' => 0, 'titre' => array('service' => (string) $_COOKIE['encours'])); }

$chemin = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($chemin === '/plugins/eversolo/core/ajax/eversolo.ajax.php') {
	header('Content-Type: application/json');
	try {
		if ($_POST['action'] === 'biblio') {
			if (!empty($_COOKIE['modif'])) { $eq->cfg['reglagesModifiables'] = 1; }
			$r = $eq->biblioVue($_POST);
		} elseif ($_POST['action'] === 'favoriAjouter') {
			if (!empty($_COOKIE['modif'])) { $eq->cfg['reglagesModifiables'] = 1; }
			$r = $eq->ajouterFavoriPlaylist($_POST['genre'], $_POST['ref'], intval($_POST['playlist']), intval($_POST['debut']));
		} elseif ($_POST['action'] === 'biblioJouer') {
			$r = $eq->biblioJouer(json_decode($_POST['quoi'], true));
		} elseif ($_POST['action'] === 'radiosListe') {
			$page = $eq->radiosStations($_POST['mode'], $_POST['pays'] ?? '', $_POST['style'] ?? '', $_POST['texte'] ?? '', intval($_POST['debut'] ?? 0), intval($_POST['nombre'] ?? 60));
			$r = array('html' => eversolo::htmlStationsRadio($page['stations']), 'suite' => $page['suite'], 'debutSuivant' => intval($page['debutSuivant'] ?? 0), 'contexte' => $page['contexte'], 'risques' => intval($page['risques'] ?? 0), 'masques' => intval($page['masques'] ?? 0));
		} elseif ($_POST['action'] === 'radiosServiceListe' || $_POST['action'] === 'radiosServiceJouer') {
			// Un appel ajax ne passe pas par la fenêtre : les services sont relus (cache en mémoire du banc)
			$eq->lirePlateformes();
			$r = $_POST['action'] === 'radiosServiceListe' ? array('html' => eversolo::htmlStationsRadio($eq->radiosService($_POST['service']))) : $eq->radiosServiceJouer($_POST['service'], $_POST['station']);
		} elseif ($_POST['action'] === 'historiqueHtml') {
			$r = $eq->historiqueHtml($_POST['perimetre'] ?? 'local', json_decode($_POST['ordre'] ?? '[]', true) ?: array());
		} elseif ($_POST['action'] === 'lecteurHistorique') {
			$r = $_POST['mode'] === 'files' ? array('files' => $eq->filesDeLecture($_POST['perimetre'] ?? 'streaming')) : ($_POST['mode'] === 'services' ? array('services' => $eq->servicesDesFiles(json_decode($_POST['ordre'] ?? '[]', true) ?: array()))
				: $eq->historiqueLecteur($_POST['fichier'], $_POST['perimetre'] ?? 'streaming'));
		} elseif ($_POST['action'] === 'lecteurRelancer') {
			$r = $eq->relancerHistorique($_POST['mode'], intval($_POST['titre']), $_POST['piste'], $_POST['fichier'], array('titre' => $_POST['nom'] ?? '', 'artiste' => $_POST['artiste'] ?? '', 'album' => $_POST['album'] ?? ''));
		} elseif ($_POST['action'] === 'servicesListes' || $_POST['action'] === 'servicesAfficher') {
			// Fenêtre « Services affichés sur la tuile » ; ?lent (cookie) retarde la relecture, « refus » fait échouer l'enregistrement
			$eq->charger();
			if ($_POST['action'] === 'servicesListes') {
				$r = $eq->listesServices(($_POST['relire'] ?? '') === '1');
				usleep(($_POST['relire'] ?? '') === '1' ? 1000 * intval($_COOKIE['lent'] ?? 0) : 0);
			} else {
				usleep(1000 * intval($_COOKIE['lentEnvoi'] ?? 0));
				if (isset($_COOKIE['refus'])) { throw new Exception('Refus d\'essai'); }
				$r = $eq->enregistrerServicesAffiches(json_decode($_POST['choix'], true));
			}
			if ($_POST['action'] === 'servicesAfficher' || ($_POST['relire'] ?? '') === '1') { $m = $eq->cfg['servicesAffichage']; if ($_POST['action'] === 'servicesListes') { $eq2 = new eversoloBanc(); $eq2->charger(); $eq->cfg['servicesAffichage'] = $eq2->cfg['servicesAffichage']; } $eq->garder(); }
		} elseif (in_array($_POST['action'], array('podcastsListe', 'podcastsFiche', 'podcastsJouer', 'podcastsAbonner'), true)) {
			// Fenêtre Podcasts, avec Spreaker
			if ($_POST['action'] === 'podcastsListe') {
				$r = ($_POST['service'] ?? '') === 'spreaker' ? $eq->spreakerListe($_POST['mode'], $_POST['texte'], intval($_POST['categorie']), intval($_POST['debut']))
					: $eq->podcastsListe($_POST['mode'], $_POST['texte'], intval($_POST['debut']), intval($_POST['nombre']), $_POST['moteur']);
				$r['html'] = eversolo::htmlPodcasts($r['podcasts'], 12); unset($r['podcasts']);
			} elseif ($_POST['action'] === 'podcastsFiche') {
				$r = $eq->podcastFiche($_POST['cle'], intval($_POST['debut']), intval($_POST['nombre'])); $r['html'] = eversolo::htmlEpisodes($r['episodes']); unset($r['episodes']);
			} else {
				$r = $_POST['action'] === 'podcastsJouer' ? $eq->podcastJouer($_POST['cle'], intval($_POST['index'])) : null;
			}
		} elseif (in_array($_POST['action'], array('appleListe', 'appleAlbum', 'appleJouer', 'playlistsAjout'), true)) {
			// Fenêtre Apple Music
			if (!empty($_COOKIE['modif'])) { $eq->cfg['reglagesModifiables'] = 1; }
			$a = $_POST['action'];
			$r = $a === 'appleListe' ? $eq->appleListe($_POST['mode'], $_POST['texte'], intval($_POST['artiste']), intval($_POST['debut'])) : ($a === 'appleAlbum' ? $eq->appleAlbum(intval($_POST['album']))
				: ($a === 'appleJouer' ? $eq->appleJouer(intval($_POST['album']), intval($_POST['titre'])) : $eq->playlistsAjout()));
		} elseif ($_POST['action'] === 'playlistJouer') {
			// Playlist publique d'un service
			$r = $eq->playlistJouer($_POST['service'], $_POST['playlist']);
		} elseif (in_array($_POST['action'], array('catalogueListe', 'catalogueAlbum', 'catalogueJouer', 'soundcloudChercher'), true)) {
			// Fenêtres de recherche des services et de SoundCloud
			if (!empty($_COOKIE['modif'])) { $eq->cfg['reglagesModifiables'] = 1; }
			$a = $_POST['action'];
			$r = $a === 'catalogueListe' ? $eq->catalogueListe($_POST['service'], $_POST['mode'], $_POST['texte'], $_POST['artiste'], intval($_POST['debut'])) : ($a === 'catalogueAlbum' ? $eq->catalogueAlbum($_POST['service'], $_POST['album'])
				: ($a === 'catalogueJouer' ? $eq->catalogueJouer($_POST['service'], $_POST['album'], $_POST['titre']) : $eq->soundcloudChercher($_POST['texte'], $_POST['genre'])));
			if ($a === 'soundcloudChercher') { file_put_contents($memoireLiens, json_encode(cache::$v['eversolo::liens::12'])); }
		} elseif ($_POST['action'] === 'favoriChercher' || $_POST['action'] === 'titreAjouter') {
			// Cœur et « + » d'un titre trouvé ; cookies lent (ms) et refus
			if (!empty($_COOKIE['modif'])) { $eq->cfg['reglagesModifiables'] = 1; }
			usleep(1000 * intval($_COOKIE['lent'] ?? 0));
			if (isset($_COOKIE['refus'])) { throw new Exception('Refus d\'essai'); }
			$r = $_POST['action'] === 'favoriChercher' ? $eq->favoriChercher($_POST['service'], $_POST['album'], $_POST['titre']) : $eq->titreAjouter($_POST['service'], $_POST['album'], $_POST['titre'], intval($_POST['playlist']), $_POST['nouveau'] ?? '');
		} elseif ($_POST['action'] === 'fileKaraoke' || $_POST['action'] === 'playlistsKaraoke') {
			$r = $_POST['action'] === 'fileKaraoke' ? $eq->fileKaraoke() : $eq->playlistsKaraoke();
		} elseif ($_POST['action'] === 'ajouterPlaylist') {
			// Fenêtre « Ajouter à une playlist » : fichier 1 de la bibliothèque en lecture ; cookies affichage, lent (ms) et refus
			$eq->cfg['reglagesModifiables'] = 1; $eq->cfg['affichage'] = $_COOKIE['affichage'] ?? 'studio'; $eq->cache['playlistTitre'] = array('type' => 1, 'id' => 1);
			usleep(1000 * intval($_COOKIE['lent'] ?? 0));
			if (isset($_COOKIE['refus'])) { throw new Exception('Refus d\'essai'); }
			$r = $eq->ajouterPlaylistFenetre(intval($_POST['playlist']), $_POST['nouveau']);
		} elseif ($_POST['action'] === 'fileSuite') {
			$eq->cfg['affichage'] = $_COOKIE['affichage'] ?? 'studio';
			if (!empty($_COOKIE['modif'])) { $eq->cfg['reglagesModifiables'] = 1; }
			if (isset($_COOKIE['refus'])) { throw new Exception('Refus d\'essai'); }
			$r = $eq->fileSuite(intval($_POST['debut']), intval($_POST['premier']));
		} elseif ($_POST['action'] === 'playlistTitres') {
			if (!empty($_COOKIE['modif'])) { $eq->cfg['reglagesModifiables'] = 1; }
			$r = $eq->titresPlaylist(intval($_POST['playlist']));
		} elseif ($_POST['action'] === 'favoriRetirer') {
			// Fenêtre Favoris : retrait d'un titre
			if (!empty($_COOKIE['modif'])) { $eq->cfg['reglagesModifiables'] = 1; }
			$r = $eq->retirerFavori($_POST['type'], (string) $_POST['titre']);
		} elseif ($_POST['action'] === 'playlistRetirer') {
			if (!empty($_COOKIE['modif'])) { $eq->cfg['reglagesModifiables'] = 1; }
			$r = $eq->retirerPlaylist(intval($_POST['playlist']), intval($_POST['titre']));
		} elseif ($_POST['action'] === 'lienJouer') {
			$r = $eq->lienJouer($_POST['cle']);
			file_put_contents($memoireLiens, json_encode(cache::$v['eversolo::liens::12']));
		} elseif ($_POST['action'] === 'radiosLautGenres') {
			$r = eversoloBiblio::genresLaut();
		} elseif ($_POST['action'] === 'radiosLautListe') {
			$r = $eq->lautStations($_POST['mode'], $_POST['texte'], intval($_POST['debut'])); $r['html'] = eversolo::htmlStationsRadio($r['stations']); unset($r['stations']);
			file_put_contents($memoireLaut, json_encode(cache::$v['eversolo::lautflux::12']));
		} elseif ($_POST['action'] === 'radiosLautJouer' || $_POST['action'] === 'radiosLautFavori') {
			$r = $_POST['action'] === 'radiosLautJouer' ? $eq->lautJouer($_POST['station']) : $eq->lautFavori($_POST['station']);
		} else {
			throw new Exception('action inconnue');
		}
		echo json_encode(array('state' => 'ok', 'result' => $r));
	} catch (Exception $e) {
		echo json_encode(array('state' => 'error', 'result' => $e->getMessage()));
	}
	return true;
}
// Fichiers du plugin (miniature Radio), images SVG seulement
if (preg_match('#^/plugins/eversolo/core/template/[a-z-]+\.svg$#', $chemin) === 1 && is_file(__DIR__ . '/../../core/template/' . basename($chemin))) {
	header('Content-Type: image/svg+xml');
	readfile(__DIR__ . '/../../core/template/' . basename($chemin));
	return true;
}
// Page de l'équipement réduite au bouton « Choisir les services… » (vrais eversolo.editeur.js et eversolo.services.js)
if (preg_match('#^/(jquery|editeur|services|options|menus|echap|question|sauvegarde)\.js$#', $chemin, $m) === 1) {
	header('Content-Type: application/javascript');
	readfile($m[1] === 'jquery' ? '/usr/share/javascript/jquery/jquery.min.js' : __DIR__ . '/../../desktop/js/eversolo.' . $m[1] . '.js');
	return true;
}
if (strpos($chemin, '/fa/') === 0 && strpos($chemin, '..') === false && is_file(__DIR__ . '/../tuile' . $chemin)) {
	header('Content-Type: ' . (substr($chemin, -4) === '.css' ? 'text/css' : 'font/woff2'));
	readfile(__DIR__ . '/../tuile' . $chemin);
	return true;
}
// Paramètres avancés et expérimentaux de la vraie page de l'équipement, avec les vrais scripts (tests/lecteur/options-templates.js) ; ?sombre=1 : thème sombre
if ($chemin === '/equipement') {
	$page = file_get_contents(__DIR__ . '/../../desktop/php/eversolo.php');
	$debut = strpos($page, '<div class="col-lg-6 evsCol evsColAvances">');
	$bloc = substr($page, $debut, strpos($page, '</fieldset>', $debut) - $debut);
	// Liste des templates : ceux du dossier core/templates, à la place du code PHP de la page
	$templates = '';
	foreach (glob(__DIR__ . '/../../core/templates/*.json') as $f) {
		$t = json_decode(file_get_contents($f), true);
		$templates .= '<option value="' . $t['id'] . '" data-livre="1" data-actif="1">' . htmlspecialchars($t['nom'] . ' (' . $t['famille'] . ')') . '</option>';
	}
	$bloc = preg_replace_callback('/<\?php.*?\?>/s', function () use ($templates) { return $templates; }, $bloc);
	$sombre = isset($_GET['sombre']);
	echo '<!DOCTYPE html><html' . ($sombre ? ' data-theme="core2019_Dark"' : '') . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><link rel="stylesheet" href="/fa/css/all.min.css"><style>'
		. 'body{margin:0;padding:20px;font:14px sans-serif;' . ($sombre ? 'background:#1d1f22;color:#d7dbe0' : 'background:#fff;color:#333') . '}button{border-radius:0!important;box-shadow:0 0 2px #000!important}select{background-color:' . ($sombre ? '#333' : '#dfe1e0') . '!important;border-radius:0!important}'
		. '.form-group{margin:0 0 12px}.form-group select{max-width:100%}.btn{border:1px solid #888;padding:6px 12px}</style><style>' . file_get_contents(__DIR__ . '/../../core/template/eversolo.boutons.css') . '</style><script src="/jquery.js"></script></head><body><input type="hidden" class="eqLogicAttr" data-l1key="id" value="12"><div class="eqLogic">' . str_replace(array('{{', '}}'), '', $bloc) . '</div>'
		. '<script>$.fn.value = function (v) { return v === undefined ? this.val() : this.val(v) }; $.fn.sortable = $.fn.showAlert = function () {}; var jeeFrontEnd = {}</script><script src="/echap.js"></script><script>'
		. str_replace(array('{{', '}}'), '', file_get_contents(__DIR__ . '/../../desktop/js/eversolo.js')) . '</script><script src="/editeur.js"></script><script src="/menus.js"></script><script src="/options.js"></script><script src="/question.js"></script><script src="/sauvegarde.js"></script></body></html>';
	return true;
}
if ($chemin === '/parametres') {
	$sombre = isset($_GET['sombre']);
	echo '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><link rel="stylesheet" href="/fa/css/all.min.css"><script src="/jquery.js"></script><style>body{margin:0;padding:20px;font:14px sans-serif;background:' . ($sombre ? '#1d1f22;color:#d7dbe0' : '#fff;color:#333') . '}'
		. ($sombre ? 'button,summary,h2,h4{color:#eee}' : '') . '</style></head><body><input type="hidden" class="eqLogicAttr" data-l1key="id" value="12"><b>Services affichés sur la tuile</b> <a class="btn btn-default" id="bt_eversoloServices"><i class="fas fa-list-ul"></i> Choisir les services…</a> <span id="span_eversoloServices"></span>'
		. '<script>$.fn.value = function () { return this.val() }; $.fn.showAlert = function (o) { window.alertes = (window.alertes || []).concat([o.message]) }</script><script src="/editeur.js"></script><script src="/services.js"></script><script>evsServicesResume(12)</script></body></html>';
	return true;
}
if ($chemin !== '/') {
	http_response_code(404);
	return true;
}
if (isset($_GET['choix'])) { $eq->charger(); } // choix de la fenêtre « Services affichés sur la tuile »
// ?modif=1 : « Autoriser la modification » (fenêtre Playlists : retrait d'un titre)
if (isset($_GET['type']) && $_GET['type'] === 'applis') { $eq->lireServicesClasses(); }
if (isset($_GET['appli'])) { $eq->cache['recepteurMode'] = array('cle' => 'appli:' . $_GET['appli'], 'nom' => $_GET['rec'] ?? '', 'depuis' => time()); } // ?rec=Qobuz&appli=com.qobuz.music : application ouverte sur le lecteur
if (isset($_GET['modif']) || isset($_COOKIE['modif'])) { $eq->cfg['reglagesModifiables'] = 1; setcookie('modif', isset($_GET['modif']) ? '1' : (string) ($_COOKIE['modif'] ?? '')); }
// ?coche=connect:airplay,cloud:upnp : éléments choisis dans la fenêtre des services, pour les fenêtres Applications, Connect et Cloud
// Fenêtres « Recopie de l'écran » et « Ajouter à une playlist » utilisables sur ce banc
if (isset($_GET['type']) && $_GET['type'] === 'recopie') { $eq->cfg['recopieEcran'] = 'oui'; $eq->cfg['recopieTouches'] = 'oui'; $eq->cfg['ip'] = '127.0.0.1'; }
if (isset($_GET['type']) && $_GET['type'] === 'playlistAjout') { $eq->cache['playlistTitre'] = array('type' => 1, 'id' => 1); }
if (isset($_GET['coche'])) {
	$eq->listesServices(true);
	$eq->cfg['servicesAffichage'] = eversoloServices::fusionner(array(), array_fill_keys(array_filter(explode(',', $_GET['coche'])), 1));
	$eq->cfg['modele'] = 'DMP-A10';
	// Le simulateur n'a que deux récepteurs cochés dans l'appli : ceux demandés ici le sont tous
	$eq->cache['etiquettesServices']['familles']['musicconnect'] = array_keys(eversoloServices::CONNECT);
	$eq->cache['etiquettesServices']['familles']['musiccloud'] = array_keys(eversoloServices::CLOUD);
}
// ?spreaker=1 (configuré) ou 0 (grisé) : onglet Spreaker de la fenêtre Podcasts ; &dernier=1 : dernier titre Apple Music gardé
if (isset($_GET['spreaker'])) {
	$eq->cache['plateformes'] = array('streaming' => array(), 'radio' => array(), 'podcast' => array(array('tag' => 'podcastsdk', 'nom' => 'Podcast', 'icone' => '', 'configure' => true), array('tag' => 'spreakersdk', 'nom' => 'Spreaker', 'icone' => '', 'configure' => $_GET['spreaker'] === '1')));
}
// ?soundcloud=1 (configuré) ou 0 (grisé) : SoundCloud dans la fenêtre Streaming
if (isset($_GET['soundcloud'])) {
	$eq->cache['plateformes'] = array('streaming' => array(array('tag' => 'qobuz', 'nom' => 'Qobuz', 'icone' => '', 'configure' => true), array('tag' => 'soundcloud', 'nom' => 'SoundCloud', 'icone' => '', 'configure' => $_GET['soundcloud'] === '1')), 'radio' => array(), 'podcast' => array());
	// ?autres=1 : Deezer configuré, TIDAL grisé, et un service sans recherche
	if (isset($_GET['autres'])) {
		foreach (array('deezer' => 'Deezer', 'tidal' => 'TIDAL', 'idagio' => 'IDAGIO') as $tag => $nom) { $eq->cache['plateformes']['streaming'][] = array('tag' => $tag, 'nom' => $nom, 'icone' => '', 'configure' => $tag !== 'tidal'); }
	}
}
if (isset($_GET['dernier'])) {
	cache::$v['eversolo::streaming::12'] = array('applemusic' => array('service' => 'applemusic', 'id' => '2001', 'titre' => 'Premier titre', 'artiste' => 'Artiste Essai', 'album' => 'Album Un', 'pochette' => '', 'duree' => 254800, 'adresse' => '', 'le' => time()));
}
$type = isset($_GET['type']) && in_array($_GET['type'], array('bibliotheque', 'favoris', 'services', 'radios', 'podcasts', 'applis', 'connect', 'cloud', 'playlists', 'applemusic', 'qobuz', 'deezer', 'tidal', 'highresaudio', 'soundcloud', 'ecran', 'veille', 'fondu', 'entrees', 'sorties', 'modes', 'file', 'paroles', 'recopie', 'playlistAjout', 'redemarrer', 'appareil'), true) ? $_GET['type'] : 'bibliotheque';
if (isset($_GET['doigt'])) { $eq->cfg['infobullesDoigt'] = $_GET['doigt']; }
// ?script=1 : script d'ouverture des fenêtres, celui de la tuile
if (isset($_GET['script'])) { echo '<!DOCTYPE html><html><body><script>' . eversolo::chargeurCommun('listes') . '</script></body></html>'; return; }
if (isset($_GET['karaoke'])) {
	$eq->cfg = array('modeKaraoke' => 'oui', 'uniteVolume' => $_GET['karaoke'], 'pasVolumeDb' => '1', 'pasVolumePourcent' => '2') + $eq->cfg;
	$eq->cache = array('volumeMax' => 200, 'pasDb' => 0.5, 'parolesTitre' => array('id' => 1, 'type' => 3, 'recherche' => true, 'dureeMs' => 0)) + $eq->cache;
}
if (isset($_GET['bt'])) { $eq->cfg = array('parolesLrclib' => $_GET['lrclib'] ?? 'oui', 'pochetteBluetooth' => 'oui') + $eq->cfg; $eq->cache['parolesTitre'] = array('id' => 0, 'type' => 3, 'recherche' => false, 'dureeMs' => 0); }
echo '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><style>body{margin:0;font:14px sans-serif;background:#1d1f22;color:#eee}</style></head><body' . (isset($_GET['sombre']) ? ' data-theme="core2019_Dark"' : '') . '>'
	// ?doigt=1 : info-bulles au doigt (0 : option désactivée)
	. (isset($_GET['doigt']) ? '<script>' . eversolo::chargeurCommun('listes') . '</script>' : '')
	. (isset($_GET['karaoke']) || isset($_GET['bt']) ? '<script>window.eversoloTuiles = { parCmd: {} };' . eversolo::chargeurCommun('listes') . '</script>' : '')
	. $eq->htmlListe($type) . '</body></html>';
