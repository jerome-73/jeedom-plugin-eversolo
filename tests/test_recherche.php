<?php
// Tests sans Jeedom : php tests/test_recherche.php (avec le simulateur lancé sur 127.0.0.1:9529)
// Recherche Qobuz et SoundCloud : clé chiffrée, catalogue de Deezer, choix du numéro Qobuz, adresses SoundCloud, lancement. Aucun accès à Internet.

$racine = sys_get_temp_dir() . '/evs-jeedom-recherche-' . getmypid();
@mkdir($racine . '/core/php', 0777, true);
@mkdir($racine . '/plugins/eversolo', 0777, true);
file_put_contents($racine . '/core/php/core.inc.php', '<?php
// Substituts minimaux de Jeedom pour les tests
if (!function_exists("__")) { function __($t, $f = "") { return $t; } }
class eqLogic {}
class cmd {}
class log { public static $lignes = array(); public static function add($a, $b, $c = "") { self::$lignes[] = $c; } }
class utils { public static $panne = false; public static function encrypt($t) { return self::$panne ? $t : "crypt:" . base64_encode(strrev($t)); } public static function decrypt($t) { return strpos($t, "crypt:") === 0 ? strrev(base64_decode(substr($t, 6))) : $t; } }
class config { public static $v = array(); public static function byKey($k, $p = "core", $d = "") { return isset(self::$v[$k]) ? self::$v[$k] : $d; } public static function save($k, $v, $p = "core") { self::$v[$k] = $v; } public static function remove($k, $p = "core") { unset(self::$v[$k]); } }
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
		return;
	}
	$echecs++;
	echo "ECHEC $libelle : attendu " . json_encode($attendu, JSON_UNESCAPED_UNICODE) . ", obtenu " . json_encode($obtenu, JSON_UNESCAPED_UNICODE) . "\n";
}
/** eversoloRecherche::associerTitres, clés triées */
function associes($catalogue, $lus) { $r = eversoloRecherche::associerTitres($catalogue, $lus); ksort($r); return $r; }
/** Message de l'exception levée par une fonction ; @return string '' si aucune */
function refus($fonction) {
	try {
		$fonction();
	} catch (Exception $e) {
		return $e->getMessage();
	}
	return '';
}
$fixture = function ($nom) { return json_decode((string) file_get_contents(__DIR__ . '/fixtures/' . $nom . '_synthetique.json'), true); };

// Clé du moteur de recherche : chiffrée, jamais en clair dans la configuration
$cle = 'tvly-dev-essaiEssai0123456789';
verifier('clé : absente', '', eversoloRecherche::cle());
eversoloRecherche::garderCle($cle);
verifier('clé : enregistrée chiffrée puis relue', array(false, $cle), array(strpos(json_encode(config::$v), $cle), eversoloRecherche::cle()));
verifier('clé : mal copiée refusée, l\'ancienne gardée', array(true, $cle), array(refus(function () { eversoloRecherche::garderCle('tvly dev <script>'); }) !== '', eversoloRecherche::cle()));
utils::$panne = true;
verifier('clé : jamais enregistrée en clair si Jeedom ne chiffre pas', array(true, false), array(refus(function () use ($cle) { eversoloRecherche::garderCle($cle . 'B'); }) !== '', strpos(json_encode(config::$v), $cle)));
utils::$panne = false;
eversoloRecherche::garderCle('');
verifier('clé : retirée', array('', array()), array(eversoloRecherche::cle(), config::$v));
verifier('clé vide : rien n\'est demandé', 'Clé vide ou mal copiée', refus(function () { eversoloRecherche::essayerCle(''); }));
$messages = array();
foreach (array(0, 401, 429, 432, 433, 500) as $code) { $messages[] = refus(function () use ($code, $cle) { eversoloRecherche::lireReponseWeb($code, '{"detail":"' . $cle . '"}'); }); }
verifier('erreurs : messages clairs, sans la réponse du service', array(6, false), array(count(array_unique(array_filter($messages))), strpos(implode($messages), $cle)));
verifier('réponse illisible', 'Réponse de Tavily illisible', refus(function () { eversoloRecherche::lireReponseWeb(200, '<html>'); }));

// Catalogue : identifiants en texte (au-delà de 2^31), adresses et extraits écartés
verifier('identifiants', array('4305070002', '4305070002', '', '', '', '', ''), array_map('eversoloRecherche::identifiant', array('4305070002', 4305070002.0, '0', '-5', '12a', array(1), null)));
$albums = eversoloRecherche::normaliser($fixture('deezer_albums'), 'albums');
verifier('albums : forme commune avec Apple Music', array('id' => '4305070002', 'titre' => 'Les heures claires', 'artiste' => 'Collectif Lagune', 'date' => '', 'annee' => '', 'nombre' => 2, 'pochette' => 'https://cdn-images.dzcdn.net/images/cover/00000000000000000000000000000000/250x250-000000-80-0-0.jpg'), $albums[0]);
$artistes = eversoloRecherche::normaliser($fixture('deezer_artistes'), 'artistes');
verifier('artistes : nombre d\'albums, image d\'un hôte inconnu écartée', array('3 albums', '1 album', true, ''), array($artistes[0]['genre'], $artistes[1]['genre'], $artistes[0]['pochette'] !== '', $artistes[1]['pochette']));
$titres = eversoloRecherche::normaliser($fixture('deezer_titres'), 'titres');
verifier('titres : album et durée, sans adresse d\'extrait', array('4305070002', 'Les heures claires', 301000, false), array($titres[0]['idAlbum'], $titres[0]['album'], $titres[0]['duree'], strpos(json_encode($titres), 'mp3')));
verifier('réponse vide ou inattendue', array(array(), array(), array()), array(eversoloRecherche::normaliser(array(), 'albums'), eversoloRecherche::normaliser(array('data' => 'x'), 'titres'), eversoloRecherche::normaliser(array('data' => array(1, array('id' => 5))), 'albums')));

// Catalogue déjà lu (cache) : l'adresse demandée est celle de l'API de Deezer
$catalogue = function ($chemin, $donnees) { cache::$v['eversolo::catalogue::' . sha1('https://api.deezer.com' . $chemin)] = $donnees; };
$catalogue('/search/album?limit=100&q=les%20heures%20%26%20co', $fixture('deezer_albums'));
$catalogue('/artist/90/albums?limit=300', $fixture('deezer_artiste_albums'));
$catalogue('/album/4305070002', $fixture('deezer_album')['album']);
$catalogue('/album/4305070002/tracks?limit=300', $fixture('deezer_album')['titres']);
verifier('recherche : mots échappés dans l\'adresse', 26, count(eversoloRecherche::chercher('albums', 'les heures & co')));
verifier('albums d\'un artiste : du plus récent au plus ancien, sans date à la fin', array('Les heures claires', 'Premier jour', 'Sans date'), array_column(eversoloRecherche::albumsArtiste('90'), 'titre'));
$album = eversoloRecherche::album('4305070002');
verifier('album : titres dans l\'ordre du disque, code-barres', array(array('Ouverture', 'Suite'), '884977570328', '2024'), array(array_column($album['titres'], 'titre'), $album['album']['codeBarres'], $album['album']['annee']));
verifier('mauvais identifiant, mode inconnu', array('Identifiant invalide', 'Recherche inconnue'), array(refus(function () { eversoloRecherche::album('../user/1'); }), refus(function () { eversoloRecherche::chercher('user', 'x'); })));
$catalogueRefuse = refus(function () { eversoloCatalogue::lire('https://api.deezer.com.exemple.invalid/album/1', 60); });
verifier('catalogue : autre hôte refusé', true, $catalogueRefuse !== '');

// Comparaison des noms
verifier('mots : accents, apostrophes, ponctuation', array('l ete a l ombre', 'ac dc', 'strasse', 'oeuvre'), array_map('eversoloRecherche::mots', array('L’Été, à l\'ombre !', 'AC/DC', 'Straße', 'Œuvre')));
// Titres d'un album rapprochés de ceux du lecteur, rangés autrement
$cat = function (...$l) { return array_map(function ($t) { return array('id' => (string) $t[0], 'titre' => $t[1], 'duree' => $t[2] * 1000); }, $l); };
$lus = function (...$l) { return array_map(function ($t) { return array('piste' => (string) $t[0], 'titre' => $t[1], 'duree' => $t[2]); }, $l); };
verifier('titres associés : casse, accents, édition et ordre différents', array('1' => '91', '2' => '92'), associes($cat(array(1, 'Été (Remastered 2009)', 200), array(2, 'Nuit d\'hiver', 180)), $lus(array('92', 'NUIT D’HIVER', 181), array('91', 'Ete', 201))));
verifier('titres associés : même nom, durée la plus proche, chacun une fois', array('1' => '91', '2' => '92', '3' => '93'), associes($cat(array(1, 'Suite', 300), array(2, 'Suite (Live)', 420), array(3, 'Suite', 90)), $lus(array('93', 'Suite', 92), array('92', 'Suite (Live)', 421), array('91', 'Suite', 299))));
verifier('titres associés : le dernier restant, si la durée est la même', array('1' => '91', '2' => '92'), associes($cat(array(1, 'Suite', 300), array(2, 'Concerto, Pt. 1', 420)), $lus(array('91', 'Suite', 300), array('92', 'Concerto, première partie', 421))));
verifier('titres associés : sinon laissé de côté', array('1' => '91'), associes($cat(array(1, 'Suite', 300), array(2, 'Concerto', 420)), $lus(array('91', 'Suite', 300), array('92', 'Autre chose', 300))));
verifier('titres associés : autre album, ou titre sans numéro', array(array(), array()), array(associes($cat(array(1, 'Suite', 300)), $lus(array('91', 'Autre chose', 300))), associes($cat(array(1, 'Suite', 300)), $lus(array('', 'Suite', 300)))));
verifier('nom court : précisions d\'édition retirées', array('les heures claires', 'live'), array_map('eversoloRecherche::nomCourt', array('Les heures claires (Remastered 2009) [Deluxe]', '(Live)')));
verifier('code-barres : les deux formes du numéro Qobuz (exemples réels), sinon rien', array(array('0088497757032', '0884977570328'), array('0060254755670', '0602547556707'), array('0060254755670', '0602547556707'), array('0073145489022', '0731454890229'), array('0376000000000', '3760000000001'), array(), array(), array()),
	array_map('eversoloRecherche::numerosCodeBarres', array('884977570328', '602547556707', '00602547556707', '0731454890229', '3760000000001', '', '12', '13760000000001')));

// Choix du numéro Qobuz parmi des résultats web
$web = array_map(function ($r) { return array('url' => $r['url'], 'titre' => $r['title']); }, $fixture('tavily')['qobuz']);
$voulu = $album['album'];
verifier('Qobuz : le bon album d\'abord, puis sa version en public ; karaoké et autre artiste écartés', array('xk3tk5ab12cd', 'live0live0'), eversoloRecherche::numerosAlbum('qobuz', $web, $voulu));
verifier('Qobuz : version en public voulue', 'live0live0', eversoloRecherche::numerosAlbum('qobuz', $web, array('titre' => 'Les heures claires (Live)') + $voulu)[0]);
verifier('Qobuz : le code-barres passe devant', '0884977570328', eversoloRecherche::numerosAlbum('qobuz', array_merge($web, array(array('url' => 'https://open.qobuz.com/album/0884977570328', 'titre' => ''))), $voulu)[0]);
verifier('Qobuz : autre album, faux site', array(array(), array()), array(eversoloRecherche::numerosAlbum('qobuz', $web, array('titre' => 'Marée basse', 'artiste' => 'Marée Haute', 'codeBarres' => '')),
	eversoloRecherche::numerosAlbum('qobuz', array(array('url' => 'https://faux-qobuz.com/fr-fr/album/les-heures-claires-collectif-lagune/xk3tk5ab12cd', 'titre' => 'Les heures claires - Collectif Lagune')), $voulu)));
verifier('Qobuz : album du nom de son artiste', array(array('0bad0brains0'), array()), array(
	eversoloRecherche::numerosAlbum('qobuz', array(array('url' => 'https://www.qobuz.com/fr-fr/album/bad-brains-bad-brains/0bad0brains0', 'titre' => '')), array('titre' => 'Bad Brains', 'artiste' => 'Bad Brains', 'codeBarres' => '')),
	eversoloRecherche::numerosAlbum('qobuz', array(array('url' => 'https://www.qobuz.com/fr-fr/album/rock-for-light-bad-brains/0rock0light0', 'titre' => '')), array('titre' => 'Bad Brains', 'artiste' => 'Bad Brains', 'codeBarres' => ''))));
// Mêmes règles pour les autres services de la table : adresses réelles de leurs albums (formes relevées)
verifier('TIDAL : numéro dans l\'adresse, nom dans l\'adresse ou dans le titre', array(array('1550545'), array('1550545'), array('1550545'), array()), array(
	eversoloRecherche::numerosAlbum('tidal', array(array('url' => 'https://tidal.com/album/les-heures-claires/1550545', 'titre' => 'Les heures claires / Collectif Lagune - TIDAL')), $voulu),
	eversoloRecherche::numerosAlbum('tidal', array(array('url' => 'https://tidal.com/browse/album/1550545', 'titre' => 'Les heures claires by Collectif Lagune on TIDAL')), $voulu),
	eversoloRecherche::numerosAlbum('tidal', array(array('url' => 'https://listen.tidal.com/album/1550545/u', 'titre' => 'Les heures claires by Collectif Lagune on TIDAL')), $voulu),
	eversoloRecherche::numerosAlbum('tidal', array(array('url' => 'https://tidal.com/browse/track/1550555', 'titre' => 'Les heures claires by Collectif Lagune on TIDAL'), array('url' => 'https://tidal.com/browse/album/99', 'titre' => 'Autre by Collectif Lagune on TIDAL')), $voulu)));
verifier('HIGHRESAUDIO : code court dans l\'adresse', array('fqgu7c'), eversoloRecherche::numerosAlbum('highresaudio', array(array('url' => 'https://www.highresaudio.com/en/album/view/fqgu7c/collectif-lagune-les-heures-claires', 'titre' => '')), $voulu));
verifier('services : forme des numéros', array(true, false, true, false, false), array(eversoloApi::numeroServiceValide('deezer', 'album', '4305070002'), eversoloApi::numeroServiceValide('deezer', 'album', 'xk3tk5ab12cd'),
	eversoloApi::numeroServiceValide('tidal', 'titre', '1550555'), eversoloApi::numeroServiceValide('inconnu', 'album', '1'), eversoloApi::numeroServiceValide('deezer', 'album', "12\n")));

// Adresses SoundCloud, puis description (oembed déjà lu)
$webSc = array_map(function ($r) { return array('url' => $r['url'], 'titre' => $r['title']); }, $fixture('tavily')['soundcloud']);
verifier('SoundCloud : titres et playlists, ni artiste, ni page, ni doublon', array(5, 4, array('https://soundcloud.com/essai/sets/playlist')), array(count(eversoloRecherche::adressesSoundcloud($webSc)), count(eversoloRecherche::adressesSoundcloud($webSc, 'titre')), eversoloRecherche::adressesSoundcloud($webSc, 'playlist')));
foreach ($fixture('soundcloud_oembed') as $nom => $brut) {
	cache::$v['eversolo::catalogue::' . sha1(eversoloCatalogue::SOUNDCLOUD_OEMBED . '?format=json&url=' . rawurlencode('https://soundcloud.com/essai/' . ($nom === 'playlist' ? 'sets/' : '') . $nom))] = $brut;
}
// Doublon : la dernière adresse gardée est celle de m.soundcloud.com (« Essai »)
cache::$v['eversolo::catalogue::' . sha1(eversoloCatalogue::SOUNDCLOUD_OEMBED . '?format=json&url=' . rawurlencode('https://soundcloud.com/Essai/titre'))] = $fixture('soundcloud_oembed')['titre'];
$adresses = array_values(array_filter(eversoloRecherche::adressesSoundcloud($webSc), function ($a) { return strpos($a, '/prive') === false; }));
verifier('SoundCloud : décrits dans l\'ordre', array('soundcloud-titre-293', 'soundcloud-playlist-18', 'soundcloud-titre-777'), array_slice(array_column(eversoloRecherche::decrireSoundcloud($adresses), 'cle'), 0, 3));

// Rang d'un titre dans la file du lecteur
$file = array(array('titre' => 'Intro'), array('titre' => 'Suite (Remastered)'), array('titre' => 'Final'), array('titre' => 'Intro'));
$rangs = array();
foreach (array(array('Suite', 1), array('INTRO', 3), array('Inconnu', 2), array('Inconnu', 9), array('Final', 0)) as $r) { $rangs[] = eversoloApi::rangDansFile($file, $r[0], $r[1]); }
verifier('file : titre retrouvé par son nom, sinon par son rang', array(1, 3, 2, 0, 2), $rangs);

// Lancement complet d'un album Qobuz (simulateur) : numéro trouvé, album chargé, titre voulu, numéro retenu
/** Lecteur relié au simulateur */
class eqRecherche extends eversolo {
	public function getId() { return 12; }
	public function getHumanName() { return '[Salon][Eversolo]'; }
	public function getConfiguration($k = '', $d = '') { return $d; }
	public function getCache($k = '', $d = null) { return $d; }
	public function getCmd($type = null, $lid = null, $v = null, $m = false) { return null; }
	public function getApi($delai = 3.0) { return new eversoloApi('127.0.0.1', 9529, 2); }
	protected function releverLancement($avant) {}
	public function rafraichir($a = true, $b = false, $c = null) { return true; }
}
$eq = new eqRecherche();
verifier('Qobuz : premier titre à lancer dans l\'application', 0, strpos(refus(function () use ($eq) { $eq->catalogueJouer('qobuz', '4305070002'); }), 'Lancez d\'abord un titre Qobuz'));
cache::$v['eversolo::streaming::12'] = array('qobuz' => array('service' => 'qobuz', 'id' => '900', 'titre' => 'Connu', 'artiste' => 'A', 'album' => '', 'pochette' => '', 'qualite' => 'lossless', 'format' => 'flac', 'bits' => 16, 'frequence' => 44100, 'debit' => 900, 'adresse' => 'https://essai.exemple.invalid/qobuz/track/900', 'le' => time()));
$memoireQb = sys_get_temp_dir() . '/evs-sim-qobuz.json';
$journalQb = sys_get_temp_dir() . '/evs_sim_journal.txt';
$simuler = function ($fonction) use ($memoireQb, $journalQb) {
	file_put_contents($memoireQb, json_encode(array('titre' => array('id' => 5, 'trackId' => '5', 'title' => 'Ancien'), 'file' => array(array('id' => 5, 'sourceType' => 22, 'title' => 'Ancien')))));
	@unlink($journalQb);
	$message = refus($fonction);
	$journal = trim((string) @file_get_contents($journalQb));
	@unlink($memoireQb);
	return array($message, $journal);
};
$album0 = function ($id, $titre, $upc) use ($catalogue, $fixture) {
	$catalogue('/album/' . $id, array('id' => $id, 'title' => $titre, 'upc' => $upc) + $fixture('deezer_album')['album']);
	$catalogue('/album/' . $id . '/tracks?limit=300', $fixture('deezer_album')['titres']);
};
/** Dit d'avance quels numéros existent chez Qobuz (mémoire du plugin) : aucun accès à Internet */
function pochettes(array $numeros) {
	foreach ($numeros as $n => $existe) { cache::$v['eversolo::verifies::pochettes'][$n] = array($existe, time() + 600); }
}
pochettes(array('0088497757032' => false, '0884977570328' => true, 'xk3tk5ab12cd' => true, 'live0live0' => true, 'inconnu0' => true));
verifier('Qobuz sans clé : code-barres, puis le premier titre', array('', "qobuz album/0884977570328 par track/900\nplayMusic -11"), $simuler(function () use ($eq) { $eq->catalogueJouer('qobuz', '4305070002', '0'); }));
verifier('Qobuz : numéro retenu après succès', array('4305070002' => '0884977570328'), array_map('strval', cache::$v['eversolo::numeros::qobuz']));
verifier('Qobuz : lancé à partir d\'un titre', array('', "qobuz album/0884977570328 par track/900\nplayMusic -12"), $simuler(function () use ($eq) { $eq->catalogueJouer('qobuz', '4305070002', '3000000002'); }));
// Numéro donné par le lecteur pour un album déjà joué (pochette de ses titres) ; vraie file relevée
$joues = eversoloApi::normaliserMorceaux(json_decode(file_get_contents(__DIR__ . '/fixtures/getPlayQueue_dmpa10_qobuz_reel.json'), true))['titres'];
verifier('numéro du lecteur : album déjà joué, autre édition, inconnu, autre artiste', array('0060253786647', '0884977994544', '', ''), array_map(function ($a) use ($joues) { return eversoloRecherche::numeroLecteur($joues, array('titre' => $a[0], 'artiste' => $a[1])); },
	array(array('Album inventé 2', 'Artiste inventé 2'), array('Album inventé 3 (Deluxe)', 'Artiste inventé 3'), array('Album sans rapport', 'Artiste inventé 3'), array('Album inventé 3', 'Autre'))));
$album0(700, 'Introuvable', '');
verifier('Qobuz : introuvable, rien envoyé au lecteur', array('Album introuvable sur Qobuz. Rien n\'a été changé sur le lecteur.', ''), $simuler(function () use ($eq) { $eq->catalogueJouer('qobuz', '700'); }));
eversoloRecherche::garderCle($cle);
cache::$v['eversolo::web::' . sha1('qobuz.com|collectif lagune les heures claires')] = $web;
$album0(701, 'Les heures claires (Remastered)', '');
verifier('Qobuz avec clé : numéro du moteur web', array('', "qobuz album/xk3tk5ab12cd par track/900\nplayMusic -11"), $simuler(function () use ($eq) { $eq->catalogueJouer('qobuz', '701'); }));
cache::$v['eversolo::web::' . sha1('qobuz.com|collectif lagune refuse')] = array(array('url' => 'https://www.qobuz.com/fr-fr/album/refuse-collectif-lagune/inconnu0', 'titre' => 'Refusé - Collectif Lagune'));
$album0(702, 'Refusé', '');
$refuse = $simuler(function () use ($eq) { $eq->catalogueJouer('qobuz', '702'); });
verifier('Qobuz : numéro refusé par le lecteur, non retenu', array(true, "qobuz album/inconnu0 par track/900", false), array(strpos($refuse[0], 'Le lecteur n\'a pas pu lancer cet album') === 0, $refuse[1], isset(cache::$v['eversolo::numeros::qobuz'][702])));

verifier('Qobuz : liste non chargée, numéro gardé pour un autre essai', true, eversoloRecherche::albumsQobuz(array('inconnu0'))['inconnu0']);
cache::$v['eversolo::web::' . sha1('qobuz.com|collectif lagune absent')] = array(array('url' => 'https://www.qobuz.com/fr-fr/album/absent-collectif-lagune/refuse00', 'titre' => 'Absent - Collectif Lagune'));
$album0(704, 'Absent', '');
pochettes(array('refuse00' => true));
$jouer704 = function () use ($eq) { $eq->catalogueJouer('qobuz', '704'); };
verifier('Qobuz : numéro dit inconnu par le lecteur, jamais renvoyé ensuite', array('qobuz album/refuse00 par track/900', false, array('Album introuvable sur Qobuz. Rien n\'a été changé sur le lecteur.', '')),
	array($simuler($jouer704)[1], eversoloRecherche::albumsQobuz(array('refuse00'))['refuse00'], $simuler($jouer704)));
$album0(703, 'Les heures claires (Universal)', '602547556707');
pochettes(array('0060254755670' => true, '0602547556707' => false));
verifier('Qobuz : numéro au code-barres coupé, sans demander au moteur web', array('', "qobuz album/0060254755670 par track/900\nplayMusic -11"), $simuler(function () use ($eq) { $eq->catalogueJouer('qobuz', '703'); }));
$album0(705, 'Lent', '');
cache::$v['eversolo::verifies::numeros']['705'] = array('lent0000', time() + 60);
pochettes(array('lent0000' => true));
verifier('Qobuz : suite d\'un grand album lancé juste avant, l\'album demandé est attendu', array('', "qobuz album/lent0000 par track/900\nplayMusic -11"), $simuler(function () use ($eq) { $eq->catalogueJouer('qobuz', '705'); }));

// Moteur web pour plusieurs albums : numéro que Qobuz connaît gardé, album introuvable retenu comme tel, numéro refusé depuis par le lecteur oublié
$voulus = array(array('id' => '800', 'titre' => 'Les heures claires', 'artiste' => 'Collectif Lagune'), array('id' => '801', 'titre' => 'Refusé', 'artiste' => 'Collectif Lagune'), array('id' => '802', 'titre' => 'Rien', 'artiste' => 'Collectif Lagune'));
cache::$v['eversolo::web::' . sha1('qobuz.com|collectif lagune les heures claires')] = $web;
cache::$v['eversolo::web::' . sha1('qobuz.com|collectif lagune refuse')] = array(array('url' => 'https://www.qobuz.com/fr-fr/album/refuse-collectif-lagune/absent00', 'titre' => 'Refusé - Collectif Lagune'));
cache::$v['eversolo::web::' . sha1('qobuz.com|collectif lagune rien')] = array();
pochettes(array('xk3tk5ab12cd' => false, 'live0live0' => true, 'absent00' => false));
verifier('moteur web : rien cherché sans clé', array(), eversoloRecherche::numerosWeb($voulus));
verifier('moteur web : premier numéro connu de Qobuz, sinon absent', array(800 => 'live0live0', 801 => '', 802 => ''), eversoloRecherche::numerosWeb($voulus, $cle));
cache::$v['eversolo::web::' . sha1('qobuz.com|collectif lagune les heures claires')] = array();
verifier('moteur web : déjà cherché, relu en mémoire', 'live0live0', eversoloRecherche::numerosWeb($voulus, $cle)[800]);
eversoloRecherche::oublierQobuz('live0live0');
verifier('moteur web : numéro refusé depuis par le lecteur', '', eversoloRecherche::numerosWeb($voulus)[800]);
verifier('mémoire : entrée périmée oubliée, albums connus relus sans réseau', array(array('neuf' => true), array('4' => '602547556707')), array((function () {
	cache::$v['eversolo::verifies::pochettes'] = array('perime' => array(true, time() - 1), 'neuf' => array(true, time() + 60));
	$m = new ReflectionMethod('eversoloRecherche', 'memoire'); $m->setAccessible(true);
	return array_map(function ($e) { return $e[0]; }, $m->invoke(null, 'pochettes'));
})(), (function () { cache::$v['eversolo::verifies::barres'] = array('4' => array('602547556707', time() + 60)); return eversoloRecherche::codesBarres(array('4', 'piège')); })()));

// Autres services de la table : même fenêtre, même lancement. Deezer : numéros du catalogue, ni moteur web ni clé, départ direct du bon titre
eversoloRecherche::garderCle('');
$autre = function ($service, $source, $fonction) use ($memoireQb, $journalQb) {
	file_put_contents($memoireQb, json_encode(array('service' => $service, 'source' => $source, 'titre' => array('id' => 5, 'trackId' => '5', 'title' => 'Ancien'), 'file' => array(array('id' => 5, 'sourceType' => 22, 'title' => 'Ancien')))));
	@unlink($journalQb);
	$message = refus($fonction);
	$journal = trim((string) @file_get_contents($journalQb));
	@unlink($memoireQb);
	return array($message, $journal);
};
$connuDe = function ($service) { return array('service' => $service, 'adresse' => 'https://essai.exemple.invalid/' . $service . '/track/900') + cache::$v['eversolo::streaming::12']['qobuz']; };
verifier('Deezer : premier titre à lancer dans l\'application', 0, strpos(refus(function () use ($eq) { $eq->catalogueJouer('deezer', '4305070002'); }), 'Lancez d\'abord un titre Deezer'));
cache::$v['eversolo::streaming::12'] += array('deezer' => $connuDe('deezer'), 'tidal' => $connuDe('tidal'));
verifier('Deezer sans clé : album du catalogue, dès son premier titre', array('', 'deezer album/4305070002 par track/3000000001'), $autre('deezer', 17, function () use ($eq) { $eq->catalogueJouer('deezer', '4305070002', '0'); }));
verifier('Deezer : numéro de titre au-delà de 2^31 (essai), gardé en texte', '/track/4194322852', substr(eversoloApi::commandeNumero('deezer', $connuDe('deezer'), 'album', '302127', '', '4194322852')[1]['trackUrl'], -17));
verifier('Deezer : lancé directement à partir d\'un titre', array('', 'deezer album/4305070002 par track/3000000002'), $autre('deezer', 17, function () use ($eq) { $eq->catalogueJouer('deezer', '4305070002', '3000000002'); }));
verifier('TIDAL sans clé : message clair, rien envoyé', array('Il faut une clé de recherche gratuite, à enregistrer dans la configuration du plugin. Rien n\'a été changé sur le lecteur.', ''), $autre('tidal', 9, function () use ($eq) { $eq->catalogueJouer('tidal', '4305070002'); }));
eversoloRecherche::garderCle($cle);
cache::$v['eversolo::web::' . sha1('tidal.com|collectif lagune les heures claires')] = array(array('url' => 'https://tidal.com/browse/album/1550545', 'titre' => 'Les heures claires by Collectif Lagune on TIDAL'));
verifier('TIDAL avec clé : numéro du moteur web, puis le titre voulu', array('', "tidal album/1550545 par track/900\nplayMusic -12"), $autre('tidal', 9, function () use ($eq) { $eq->catalogueJouer('tidal', '4305070002', '3000000002'); }));
verifier('TIDAL : numéro retenu, sans toucher à ceux de Qobuz', array('1550545', false), array((string) cache::$v['eversolo::numeros::tidal']['4305070002'], isset(cache::$v['eversolo::numeros::deezer'])));
verifier('service absent de la table : refusé', 'Service inconnu', refus(function () use ($eq) { $eq->catalogueJouer('amazon', '4305070002'); }));

// Playlists publiques. Pages de Qobuz et d'Apple Music trouvées par le moteur web : nom nettoyé, auteur, doublons, langue ; Deezer : sa propre recherche
$pages = array_map(function ($l) { return array_map(function ($r) { return array('url' => $r['url'], 'titre' => $r['title']); }, $l); }, $fixture('tavily_playlists'));
$court = function (array $liste) { return array_map(function ($e) { return $e['id'] . ' ' . $e['titre'] . ($e['auteur'] !== '' ? ' / ' . $e['auteur'] : ''); }, $liste); };
verifier('playlists Qobuz : françaises d\'abord, sans doublon ni album', array('2100002 Essai au piano : soirée calme', '2100404 Essai refusé', '2100001 Essai del mar'), $court(eversoloRecherche::playlistsWeb('qobuz', $pages['qobuz'], 'fr')));
verifier('playlists Apple Music : « par » du nom gardé, auteur à part, page sans titre nommée par son adresse', array('pl.u-EssaiAbc123 Essai de soirée 🎷 / Marée Haute', 'pl.1a1b2c3d4e5f60718293a4b5c6d7e8f9 Essais au bord de l’eau', 'pl.2a1b2c3d4e5f60718293a4b5c6d7e8f9 Un essai par jour',
	'pl.3a1b2c3d4e5f60718293a4b5c6d7e8f9 Essai sans titre', 'pl.0a1b2c3d4e5f60718293a4b5c6d7e8f9 Prova generale'), $court(eversoloRecherche::playlistsWeb('applemusic', $pages['applemusic'], 'fr')));
$noms = array("\u{200E}Rock Classics – Playlist – Apple Music" => 'rock-classics', "\u{200E}Dinner Party Jazz by ABC Jazz - Apple Music" => 'dinner-party-jazz', "\u{200E}De volta aos anos 80 — playlist — Apple Music" => 'de-volta-aos-anos-80', 'Playlist Classic Rock - Streaming Hi-Res - Qobuz' => 'classic-rock',
	"\u{200E}Sport : années 80 – Playlist – Apple Music" => 'sport-années-80', 'Step by Step on Apple Music' => 'step-by-step', 'Jazz by Night' => '', 'Playlist' => '', 'Playlist – Qobuz' => 'soul-jazz');
verifier('playlists : noms de pages relevés', array('Rock Classics', 'Dinner Party Jazz / ABC Jazz', 'De volta aos anos 80', 'Classic Rock', 'Sport : années 80', 'Step by Step', 'Jazz / Night', '', 'Soul jazz'),
	array_map(function ($page, $adresse) { return implode(' / ', array_filter(eversoloRecherche::nomPlaylist($page, $adresse))); }, array_keys($noms), $noms));
verifier('playlists : numéros valables', array(true, true, true, false, false, false, false), array(eversoloApi::numeroServiceValide('qobuz', 'playlist', '24776092'), eversoloApi::numeroServiceValide('applemusic', 'playlist', 'pl.u-EssaiAbc123'), eversoloApi::numeroServiceValide('deezer', 'playlist', '13525930403'),
	eversoloApi::numeroServiceValide('applemusic', 'playlist', 'pl.a/../b'), eversoloApi::numeroServiceValide('applemusic', 'playlist', 'l.abcdef'), eversoloApi::numeroServiceValide('applemusic', 'titre', '12'), eversoloApi::numeroServiceValide('qobuz', 'playlist', "12\n")));
eversoloRecherche::garderCle('');
$catalogue('/search/playlist?limit=100&q=essai', $fixture('deezer_playlists'));
$dz = $eq->catalogueListe('deezer', 'playlists', ' essai ');
verifier('playlists Deezer sans clé : par lots, sans la vide, pochette d\'un autre site retirée', array(20, true, 26, 'Une seule piste', 'Playlist · 1 titre', 19), array(substr_count($dz['html'], 'data-evs-am-playlist='), $dz['suite'], $dz['total'],
	preg_match('/4100000002".*?evs-rb-nm">([^<]*)</s', $dz['html'], $x) ? $x[1] : '', preg_match('/4100000002".*?evs-rb-dt">([^<]*)</s', $dz['html'], $x) ? $x[1] : '', substr_count($dz['html'], '<img ')));
verifier('playlists Qobuz sans clé : message clair ; TIDAL : pas proposées', array('Il faut une clé de recherche gratuite, à enregistrer dans la configuration du plugin', 'Service inconnu', array('html' => '', 'suite' => false, 'debutSuivant' => 0, 'total' => 0)),
	array(refus(function () use ($eq) { $eq->catalogueListe('qobuz', 'playlists', 'essai'); }), refus(function () use ($eq) { $eq->catalogueListe('tidal', 'playlists', 'essai'); }), $eq->catalogueListe('qobuz', 'playlists', 'e')));
eversoloRecherche::garderCle($cle);
cache::$v['eversolo::web::' . sha1('qobuz.com|playlist essai')] = $pages['qobuz'];
cache::$v['eversolo::web::' . sha1('music.apple.com|playlist essai')] = $pages['applemusic'];
cache::$v['eversolo::web::' . sha1('music.apple.com|ma playlist essai')] = array();
$qb = $eq->catalogueListe('qobuz', 'playlists', 'essai');
$ap = $eq->appleListe('playlists', 'essai');
verifier('playlists par le moteur web : lignes, sans adresse', array(3, 5, 0, false, true), array($qb['total'], substr_count($ap['html'], 'data-evs-am-playlist="pl.'), $eq->appleListe('playlists', 'ma playlist essai')['total'], strpos($qb['html'] . $ap['html'], 'https://'), strpos($ap['html'], 'Playlist · par Marée Haute') !== false));
// Lancement : la playlist entre dans la file, puis son premier titre remplace celui de la demande
verifier('playlist Qobuz : lancée, puis son premier titre', array('', "qobuz playlist/2100002 par track/900\nplayMusic -11"), $simuler(function () use ($eq) { $eq->playlistJouer('qobuz', '2100002'); }));
verifier('playlist Deezer : de même', array('', "deezer playlist/4100000001 par track/900\nplayMusic -11"), $autre('deezer', 17, function () use ($eq) { $eq->playlistJouer('deezer', '4100000001'); }));
cache::$v['eversolo::catalogue::' . sha1('https://itunes.apple.com/search?media=music&entity=song&country=FR&limit=100&term=playlist')] = $fixture('apple_titres');
$premier = eversoloCatalogue::normaliserApple($fixture('apple_titres'), 'titres')[0]['id'];
verifier('playlist Apple Music, aucun titre encore joué : titre du catalogue, puis le premier de la playlist', array('', "applemusic playlist/pl.u-EssaiAbc123 par track/$premier\nplayMusic -11"), $autre('applemusic', 31, function () use ($eq) { $eq->playlistJouer('applemusic', 'pl.u-EssaiAbc123'); }));
cache::$v['eversolo::streaming::12']['applemusic'] = array('service' => 'applemusic', 'id' => '77', 'titre' => 'Titre joué', 'artiste' => 'A', 'album' => 'B', 'pochette' => '', 'duree' => 200000, 'adresse' => '');
verifier('playlist Apple Music : avec le dernier titre joué', array('', "applemusic playlist/pl.u-EssaiAbc123 par track/77\nplayMusic -11"), $autre('applemusic', 31, function () use ($eq) { $eq->playlistJouer('applemusic', 'pl.u-EssaiAbc123'); }));
verifier('playlist Apple Music disparue : message clair, rien d\'autre lancé', array('Le lecteur n\'a pas pu lancer cette playlist : elle n\'existe peut-être plus sur Apple Music.', 'applemusic playlist/pl.inconnue par track/77'), $autre('applemusic', 31, function () use ($eq) { $eq->playlistJouer('applemusic', 'pl.inconnue'); }));
verifier('playlist : service ou numéro refusé, rien envoyé', array(array('Service inconnu', ''), array('Playlist inconnue', '')), array($simuler(function () use ($eq) { $eq->playlistJouer('amazon', '12'); }), $simuler(function () use ($eq) { $eq->playlistJouer('qobuz', '../album/1'); })));
$sansQobuz = cache::$v['eversolo::streaming::12'];
unset(cache::$v['eversolo::streaming::12']['qobuz']);
verifier('playlist Qobuz : premier titre à lancer dans l\'application', 0, strpos(refus(function () use ($eq) { $eq->playlistJouer('qobuz', '2100002'); }), 'Lancez d\'abord un titre Qobuz'));
cache::$v['eversolo::streaming::12'] = $sansQobuz;

// Fenêtres : ni clé ni adresse dans la page ou le journal
$liste = $eq->catalogueListe('qobuz', 'albums', 'les heures & co');
verifier('fenêtre Qobuz : 20 albums par lot, sans « + »', array(20, true, 26, false, true), array(substr_count($liste['html'], 'data-evs-am-album='), $liste['suite'], $liste['total'], strpos($liste['html'], 'data-evs-am-ajout'), strpos($liste['html'], 'data-evs-am-album="4305070002"') !== false));
cache::$v['eversolo::web::' . sha1('soundcloud.com|lagune')] = array_values(array_filter($webSc, function ($r) { return strpos($r['url'], '/prive') === false; }));
$sc = $eq->soundcloudChercher('Lagune');
verifier('fenêtre SoundCloud : résultats lancés par leur clé, sans adresse', array(true, false, true), array($sc['total'] >= 3, strpos($sc['html'], 'soundcloud.com/essai'), isset(cache::$v['eversolo::liens::12']['reconnus']['soundcloud-playlist-18'])));
verifier('fenêtre SoundCloud : playlists seules', array(1, 1), array_values(array_map(function ($t) use ($eq, $webSc) { cache::$v['eversolo::web::' . sha1('soundcloud.com|' . $t . (strpos($t, 'playlist') === false ? ' playlist' : ''))] = $webSc; return $eq->soundcloudChercher($t, 'playlist')['total']; }, array('lagune', 'playlist du soir'))));
eversoloRecherche::garderCle('');
verifier('SoundCloud sans clé : message clair', 0, strpos(refus(function () use ($eq) { $eq->soundcloudChercher('lagune'); }), 'La recherche SoundCloud demande une clé gratuite'));
verifier('clé jamais écrite dans le journal', false, strpos(implode("\n", log::$lignes), $cle));

exec('rm -rf ' . escapeshellarg($racine));
echo $echecs === 0 ? "Tous les tests sont passés\n" : "$echecs échec(s)\n";
exit($echecs === 0 ? 0 : 1);
