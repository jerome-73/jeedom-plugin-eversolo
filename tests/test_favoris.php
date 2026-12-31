<?php
/* Tests hors Jeedom : php tests/test_favoris.php (avec le simulateur lancé sur 127.0.0.1:9529) : favoris de streaming gardés par le plugin (cœur de la tuile), favoris de l'appareil et fenêtre « Favoris » */
error_reporting(E_ALL);
function __($t, $f = '') { return $t; }
$racine = sys_get_temp_dir() . '/evs-jeedom-favoris-' . getmypid();
@mkdir($racine . '/core/php', 0777, true);
@mkdir($racine . '/plugins/eversolo', 0777, true);
file_put_contents($racine . '/core/php/core.inc.php', '<?php
class eqLogic {}
class cmd {}
class jeedom { public static function getTmpFolder($p) { return sys_get_temp_dir(); } }
class utils { public static $marche = true; public static function encrypt($t) { return self::$marche ? "crypt:" . base64_encode(strrev($t)) : ""; } public static function decrypt($t) { return strrev(base64_decode(substr($t, 6))); } }
class log { public static $lignes = array(); public static function add($a, $b, $c = "") { self::$lignes[] = $c; } }
class config { public static function byKey($k, $p = "core", $d = "") { return $d; } public static function save() {} }
class cacheValeur { public $v; public function __construct($v) { $this->v = $v; } public function getValue($d = null) { return $this->v === null ? $d : $this->v; } }
class cache { public static $v = array(); public static function byKey($k) { return new cacheValeur(self::$v[$k] ?? null); } public static function set($k, $v, $d = 0) { self::$v[$k] = $v; } }
');
exec('cp -r ' . escapeshellarg(realpath(__DIR__ . '/../core')) . ' ' . escapeshellarg(realpath(__DIR__ . '/../desktop')) . ' ' . escapeshellarg($racine . '/plugins/eversolo/'));
require $racine . '/plugins/eversolo/core/class/eversolo.class.php';
exec('rm -rf ' . escapeshellarg($racine));

/** Équipement relié au simulateur : modification autorisée ou non, commandes et cache gardés en mémoire */
class eversoloEssai extends eversolo {
	public $modif = true; /* « Accès aux réglages » : suit $modif, sauf pour les essais du choix « sauf playlists » */ public $acces = 1; public $memo = array(); public $infos = array(); public $redessins = 0; public $port = 9529;
	public function __construct() {}
	public function getId() { return 5; }
	public function getHumanName() { return '[Salon][Eversolo]'; }
	public function getConfiguration($k = '', $d = '') { return $k === 'reglagesModifiables' ? $this->acces : $d; }
	public function getCache($k = '', $d = null) { return $this->memo[$k] ?? $d; }
	public function setCache($k, $v = null) { $this->memo[$k] = $v; }
	public function getApi($delai = 3.0) { return new eversoloApi('127.0.0.1', $this->port, 2); }
	public function hasRight($d) { return true; }
	public function reglagesModifiables() { return $this->modif; }
	public function checkAndUpdateCmd($l, $v, $d = null, ...$a) { $this->infos[$l] = $v; }
	public function refreshWidget() { $this->redessins++; }
	public function getCmd($type = null, $lid = null, $v = null, $m = false) { return null; }
	protected function releverLancement($avant) {}
	/** Relevé d'un titre en cours, comme le démon ; @param array $brut réponse de getState, bool|null $biblio état favori d'un fichier de la bibliothèque ; @return int favori_local */
	public function relever(array $brut, $biblio = null) {
		$this->appeler('memoriserStreaming', $brut);
		$id = intval($brut['playingMusic']['id'] ?? 0);
		$this->appeler('majPlaylistAjout', $brut, $biblio === null ? 0 : $id);
		$this->appeler('majFavoriTitre', $biblio, $id, $biblio === null ? $this->appeler('favoriEnCours', $brut) : null);
		return $this->infos['favori_local'];
	}
	/** Appelle une méthode privée du plugin */
	public function appeler($methode, ...$args) { $r = new ReflectionMethod('eversolo', $methode); $r->setAccessible(true); return $r->invoke($this, ...$args); }
	/** Onglets de la fenêtre : « cle:total(liste:nombre,…) » */
	public function onglets() {
		$r = $this->biblioVue(array('vue' => 'favorisResume'));
		return array(implode(' ', array_map(function ($o) { return $o['cle'] . ':' . $o['total'] . '(' . implode(',', array_map(function ($l) { return $l['cle'] . ':' . $l['total']; }, $o['listes'])) . ')'; }, $r['onglets'])), $r['ouvrir'], $r['avis'] !== '');
	}
}
$ok = 0; $ko = 0;
/** Compare deux valeurs et compte le résultat */
function verifier($nom, $voulu, $obtenu) {
	global $ok, $ko;
	if ($voulu === $obtenu) { $ok++; return; }
	$ko++; echo "ÉCHEC : $nom\n  voulu  : " . json_encode($voulu, JSON_UNESCAPED_UNICODE) . "\n  obtenu : " . json_encode($obtenu, JSON_UNESCAPED_UNICODE) . "\n";
}
/** Message de l'exception levée, ou '' */
function refus($f) { try { $f(); } catch (Exception $e) { return $e->getMessage(); } return ''; }
$tmp = sys_get_temp_dir();
$anciens = $tmp . '/evs_sim_favoris.json'; $journal = $tmp . '/evs_sim_journal.txt'; $appareil = $tmp . '/evs_sim_appareil.json'; $qobuz = $tmp . '/evs-sim-qobuz.json'; $sc = $tmp . '/evs-sim-soundcloud.json';
$nettoyer = function () use ($anciens, $journal, $appareil, $qobuz, $sc) { foreach (array($anciens, $journal, $appareil, $qobuz, $sc) as $f) { @unlink($f); } };
$nettoyer(); file_put_contents($journal, '');
$dossier = eversoloFavoris::$dossierTest = $tmp . '/evs-favoris-' . getmypid();
$fichier = $dossier . '/5.json';
$garde = function () use ($fichier) { return array_map(function ($t) { return $t['service'] . ':' . $t['id']; }, json_decode((string) @file_get_contents($fichier), true)['titres'] ?? array()); };
eversoloAmazon::$pause = 0;
/** Titre de streaming en cours, tel que getState le donne ; adresse factice à ne jamais voir en clair */
$brut = function ($service, $numero, $titre, $jeton = 'a') {
	$commun = array('type' => 3, 'title' => $titre, 'artist' => 'Essai', 'album' => 'Album', 'extension' => 'flac', 'bits' => 16, 'sampleRateNumber' => 44100, 'albumArtBig' => 'https://static.qobuz.com/images/covers/ab/cd/essai_600.jpg');
	$propre = array('applemusic' => array('id' => -7, 'sourceType' => 31, 'appleMusicId' => $numero), 'soundcloud' => array('id' => intval($numero), 'sourceType' => 22),
		'amazon' => array('id' => -7, 'sourceType' => 11, 'streamId' => 'amazon', 'trackUrl' => 'https://jeton-secret.exemple.invalid/amazon/track/' . $numero . '/' . $jeton));
	return array('duration' => 215000, 'playingMusic' => $commun + ($propre[$service] ?? array('id' => -7, 'sourceType' => 10, 'streamId' => $service, 'trackUrl' => 'https://jeton-secret.exemple.invalid/' . $service . '/track/' . $numero)));
};
$eq = new eversoloEssai();

// Cœur : quelles sources, quel état
verifier('Fichier du NAS non favori puis favori', array(1, 2), array($eq->relever(array('playingMusic' => array('id' => 31277)), false), $eq->relever(array('playingMusic' => array('id' => 31277)), true)));
$etats = array();
foreach (array('qobuz' => '900', 'applemusic' => '900', 'amazon' => 'B0ABCDEF12', 'soundcloud' => '293', 'deezer' => '77', 'tidal' => '78', 'highresaudio' => '79') as $s => $n) { $etats[$s] = $eq->relever($brut($s, $n, 'Titre ' . $s)); }
verifier('Cœur pour chaque service relançable, Amazon et SoundCloud compris', array_fill_keys(array_keys($etats), 1), $etats);
verifier('Amazon et SoundCloud : toujours pas de playlist de l\'appareil', array(0, 0), array($eq->relever($brut('amazon', 'B0ABCDEF12', 'Z')) ? $eq->infos['playlist_ajout'] : -1, $eq->relever($brut('soundcloud', '293', 'Y')) ? $eq->infos['playlist_ajout'] : -1));
verifier('... service nommé comme dans la liste des refus de la tuile (bouton grisé)', array('Amazon Music', 'SoundCloud'), array_map(function ($b) { return (new eversoloApi('127.0.0.1', 9529))->normaliserEtat($b + array('state' => 3, 'playType' => 5))['origine']; }, array($brut('amazon', 'B0ABCDEF12', 'Z'), $brut('soundcloud', '293', 'Y'))));
verifier('Radio, service inconnu ou rien : pas de cœur', array(0, 0, 0), array($eq->relever(array('playingMusic' => array('id' => 3, 'sourceType' => 20, 'stationId' => 'x', 'title' => 'Radio'))), $eq->relever($brut('spotify', '4', 'S')), $eq->relever(array())));
verifier('Rien en cours : refusé', 'Ce titre ne peut pas être ajouté aux favoris.', refus(function () use ($eq) { $eq->basculerFavori(true); }));

// Ajout : liste du plugin, rien sur le lecteur, « Autoriser la modification » inutile
$eq->modif = false; $eq->acces = 0;
$eq->relever($brut('qobuz', '900', 'Titre A'));
verifier('Premier favori', array('etat' => 2, 'total' => 1), $eq->basculerFavori(true));
verifier('Relevé suivant : toujours favori', 2, $eq->relever($brut('qobuz', '900', 'Titre A')));
verifier('Autre titre Qobuz : pas favori', 1, $eq->relever($brut('qobuz', '901', 'Titre B')));
verifier('Même numéro chez Apple Music : pas favori', 1, $eq->relever($brut('applemusic', '900', 'Titre C')));
verifier('Apple Music ajouté', array('etat' => 2, 'total' => 2), $eq->basculerFavori(true));
$eq->relever($brut('qobuz', '900', 'Titre A'));
verifier('Ajouté deux fois : un seul exemplaire, nombre inchangé', array(array('etat' => 2, 'total' => 2), array('applemusic:900', 'qobuz:900')), array($eq->basculerFavori(true), $garde()));
$eq->relever($brut('soundcloud', '-1947784568', 'Titre D'));
$eq->basculerFavori(true);
$eq->relever($brut('amazon', 'B0ABCDEF12', 'Titre Z'));
$eq->basculerFavori(true);
verifier('Du plus récent au plus ancien ; numéro SoundCloud au-delà de 2^31', array('amazon:B0ABCDEF12', 'soundcloud:2347182728', 'applemusic:900', 'qobuz:900'), $garde());
verifier('Rien n\'est envoyé au lecteur, tuile jamais redessinée', array('', 0), array(file_get_contents($journal), $eq->redessins));
$texte = file_get_contents($fichier);
verifier('Fichier : aucune adresse en clair, celle d\'Amazon chiffrée', array(false, 1, 'https://jeton-secret.exemple.invalid/amazon/track/B0ABCDEF12/a'), array(strpos($texte, 'jeton') !== false, substr_count($texte, '"adresse"'), eversoloFavoris::adresse(eversoloFavoris::titre(5, 'amazon:B0ABCDEF12'))));
verifier('Dossier fermé au serveur web', "Require all denied\n", file_get_contents($dossier . '/.htaccess'));
verifier('Amazon rejoué : adresse à jour', array(2, 'https://jeton-secret.exemple.invalid/amazon/track/B0ABCDEF12/b'), array($eq->relever($brut('qobuz', '1', 'x')) + $eq->relever($brut('amazon', 'B0ABCDEF12', 'Titre Z', 'b')) - 1, eversoloFavoris::adresse(eversoloFavoris::titre(5, 'amazon:B0ABCDEF12'))));
$sansAdresse = $brut('amazon', 'B0ABCDEF12', 'Titre Z'); unset($sansAdresse['playingMusic']['trackUrl']);
verifier('Amazon relancé par le plugin (sans adresse) : reconnu', 2, $eq->relever($sansAdresse));
utils::$marche = false;
eversoloFavoris::ajouter(5, array('service' => 'amazon', 'id' => 'B0SANS', 'titre' => 'Sans'), 'https://jeton-secret.exemple.invalid/x');
verifier('Jeedom ne chiffre pas : adresse non gardée', false, isset(eversoloFavoris::titre(5, 'amazon:B0SANS')['adresse']));
utils::$marche = true; eversoloFavoris::retirer(5, 'amazon:B0SANS');

// Fenêtre : onglets, listes et nombres
verifier('Un onglet par service, puis Bibliothèque ; ouverte sur le service en cours', array('qobuz:1(titres:1) applemusic:1(titres:1) amazon:1(titres:1) soundcloud:1(titres:1) bibliotheque:0(titres:0,albums:0,artistes:0,compositeurs:0)', 'amazon', false), $eq->onglets());
$fixture = file_get_contents(__DIR__ . '/fixtures/getDeviceFavorites_synthetique.json');
file_put_contents($appareil, $fixture); $eq->memo['favorisAppareil'] = array();
verifier('Avec les favoris de l\'appareil', array('qobuz:1(titres:1) applemusic:3(titres:1,playlists:1,albums:1) amazon:5(titres:1,playlists:2,albums:1,artistes:1) soundcloud:1(titres:1) nouveau:1(playlists:1) bibliotheque:0(titres:0,albums:0,artistes:0,compositeurs:0)', 'amazon', false), $eq->onglets());
verifier('Total gardé pour la tuile', 11, $eq->memo['favorisTotal']);
verifier('Aucune adresse dans le cache de la fenêtre', false, strpos(json_encode($eq->memo['favorisAppareil']), 'jeton') !== false);
$eq->relever(array('playingMusic' => array('id' => 31277)), false);
verifier('Fichier du NAS en cours : ouverte sur Bibliothèque', 'bibliotheque', $eq->onglets()[1]);
$eq->relever(array());
verifier('Rien en cours : premier onglet', 'qobuz', $eq->onglets()[1]);
$titres = $eq->biblioVue(array('vue' => 'favoris', 'service' => 'applemusic', 'cat' => 'titres', 'debut' => 0));
verifier('Titres d\'un service : ligne, cœur, pochette par le relais, aucune adresse', array(1, true, 1, true, false), array($titres['total'], strpos($titres['html'], 'Essai · Album') !== false, substr_count($titres['html'], 'data-evs-bi-retirer="streaming" data-evs-bi-titre="applemusic:900"'), strpos($titres['html'], 'action=imageExterne') !== false, strpos($titres['html'], 'jeton') !== false));
$playlists = $eq->biblioVue(array('vue' => 'favoris', 'service' => 'amazon', 'cat' => 'playlists', 'debut' => 0));
verifier('Playlists d\'un service : la plus récente d\'abord, nombre de titres, pas de cœur, ni adresse ni identifiant', array(2, true, true, 0, false), array($playlists['total'], strpos($playlists['html'], 'Une playlist') < strpos($playlists['html'], 'Rivages du soir'), strpos($playlists['html'], 'Playlist Amazon Music · 265 titres') !== false,
	substr_count($playlists['html'], 'evs-bi-coeur'), preg_match('/jeton|amzn1/', $playlists['html']) === 1));
verifier('Album : artiste et nombre de titres', true, strpos($eq->biblioVue(array('vue' => 'favoris', 'service' => 'amazon', 'cat' => 'albums', 'debut' => 0))['html'], 'The Halden Line · 12 titres') !== false);
$bloques = function ($service, $liste) use ($eq) { return substr_count($eq->biblioVue(array('vue' => 'favoris', 'service' => $service, 'cat' => $liste, 'debut' => 0))['html'], 'aria-disabled="true"'); };
$apple = function ($liste) use ($eq) { return $eq->biblioVue(array('vue' => 'favoris', 'service' => 'applemusic', 'cat' => $liste, 'debut' => 0))['html']; };
verifier('Apple Music : auteur et nombre de titres d\'une playlist (comptés) et d\'un album (donné)', array(true, true), array(strpos($apple('playlists'), 'Apple Music pour Essai · 3 titres') !== false, strpos($apple('albums'), ' · 14 titres') !== false));
verifier('Apple Music : taille de pochette mise à la place du modèle', array(true, false), array(strpos($apple('playlists') . $apple('albums'), 'mzstatic') !== false, preg_match('/%7Bw|\{w/', $apple('playlists') . $apple('albums')) === 1));
verifier('Artiste : montré, non lançable ; playlists et album d\'Apple Music lançables', array(1, 0, 0, 0), array($bloques('amazon', 'artistes'), $bloques('applemusic', 'playlists'), $bloques('applemusic', 'albums'), $bloques('nouveau', 'playlists')));
verifier('Service inconnu du plugin : son nom vient du lecteur', true, strpos($eq->biblioVue(array('vue' => 'favoris', 'service' => 'nouveau', 'cat' => 'playlists', 'debut' => 0))['html'], 'Playlist Nouveau · 1 titre') !== false);

// Lancement d'une playlist et d'un album de l'appareil
$ref = function ($service, $genre, $item) { return sha1($service . '|' . $genre . '|' . $item); };
$dernier = function () use ($journal) { $l = array_filter(explode("\n", file_get_contents($journal))); return end($l); };
$cles = 'playlistUrl,musicJson,isShuffle,trackUrl,page,type,playMode,playlistId';
$eq->biblioJouer(array('quoi' => 'appareil', 'genre' => 'playlists', 'ref' => $ref('amazon', 'playlists', 'amzn1.pl.1')));
verifier('Playlist Amazon : demande de l\'appli Eversolo, dans le même ordre', 'liste amazon/playlist/amzn1.pl.1 par amazon/track/B0LISTE001/jetonB ' . $cles . ' amazon B0LISTE001 flac', $dernier());
$eq->biblioJouer(array('quoi' => 'appareil', 'genre' => 'playlists', 'ref' => $ref('applemusic', 'playlists', 'pl.essai0001')));
verifier('Playlist Apple Music entière : demande de l\'appli Eversolo', 'playAppleMusicSongs liste pl.essai0001 titre 2001  biblio 0 type 0 playlist -1', $dernier());
$eq->biblioJouer(array('quoi' => 'appareil', 'genre' => 'albums', 'ref' => $ref('applemusic', 'albums', '1000')));
verifier('Album Apple Music : son numéro et son premier titre', 'playAppleMusicSongs album 1000 titre 1001 type 0 playlist -1', $dernier());
$changer = function ($genre, $changer) use ($appareil, $fixture) {
	$d = json_decode($fixture, true);
	foreach ($d[$genre] as &$x) { if ($x['fromType'] === 31) { $x = $changer($x); } }
	unset($x); file_put_contents($appareil, json_encode($d));
};
$changer('playlist', function ($x) { $x['rawJson'] = array(); return $x; });
verifier('Playlist sans ses titres : message', 'Ce favori se lance seulement sur l\'écran du lecteur.', refus(function () use ($eq, $ref) { $eq->biblioJouer(array('quoi' => 'appareil', 'genre' => 'playlists', 'ref' => $ref('applemusic', 'playlists', 'pl.essai0001'))); }));
$changer('playlist', function ($x) { $x['itemId'] = 'p.Essai42'; $t = &$x['rawJson']['relationships']['tracks']['data'][0]; $t['id'] = 'i.Essai7'; $t['attributes']['playParams'] = array('id' => 'i.Essai7', 'catalogId' => '2001', 'isLibrary' => true, 'kind' => 'song'); return $x; });
$eq->biblioJouer(array('quoi' => 'appareil', 'genre' => 'playlists', 'ref' => $ref('applemusic', 'playlists', 'p.Essai42')));
verifier('Playlist de la bibliothèque Apple Music du compte', 'playAppleMusicSongs liste p.Essai42 titre 2001 i.Essai7 biblio 1 type 0 playlist -1', $dernier());
$changer('playlist', function ($x) { $x['itemId'] = 'pl.x&y=1'; return $x; });
verifier('Identifiant de playlist inattendu : rien n\'est envoyé', 'Ce favori se lance seulement sur l\'écran du lecteur.', refus(function () use ($eq, $ref) { $eq->biblioJouer(array('quoi' => 'appareil', 'genre' => 'playlists', 'ref' => $ref('applemusic', 'playlists', 'pl.x&y=1'))); }));
file_put_contents($appareil, $fixture);
verifier('Favori retiré entre-temps', 'Ce favori n\'est plus sur le lecteur.', refus(function () use ($eq) { $eq->biblioJouer(array('quoi' => 'appareil', 'genre' => 'albums', 'ref' => 'x')); }));
verifier('Genre inconnu', 'Action inconnue', refus(function () use ($eq) { $eq->biblioJouer(array('quoi' => 'appareil', 'genre' => 'x', 'ref' => 'x')); }));
cache::$v['eversolo::catalogue::' . sha1('https://itunes.apple.com/lookup?id=1000&entity=song&country=FR&limit=200')] = json_decode(file_get_contents(__DIR__ . '/fixtures/apple_album_synthetique.json'), true);
$changer('album', function ($x) { $x['rawJson'] = array(); return $x; }); file_put_contents($journal, '');
$eq->biblioJouer(array('quoi' => 'appareil', 'genre' => 'albums', 'ref' => $ref('applemusic', 'albums', '1000')));
verifier('Album Apple Music sans ses titres : relus dans le catalogue public', true, strpos($dernier(), 'playAppleMusicSongs album ') === 0);
file_put_contents($appareil, $fixture);

// Playlist ou album Apple Music entier vers une playlist de l'appareil : par lots de 5, titre par titre
$ajouts = sys_get_temp_dir() . '/evs_sim_ajouts.json';
$d = json_decode($fixture, true);
foreach ($d['playlist'] as &$x) {
	if ($x['fromType'] === 31) {
		$modele = $x['rawJson']['relationships']['tracks']['data'][0];
		for ($i = 1; $i <= 12; $i++) { $t = $modele; $t['id'] = $t['attributes']['playParams']['id'] = (string) (3000 + $i); $x['rawJson']['relationships']['tracks']['data'][$i - 1] = $t; }
	}
}
unset($x); file_put_contents($appareil, json_encode($d)); file_put_contents($ajouts, json_encode(array('n' => array(), 'listes' => array(), 'pleines' => array(11))));
$liste = $ref('applemusic', 'playlists', 'pl.essai0001');
$bouton = function ($service, $cat) use ($eq) { return substr_count($eq->biblioVue(array('vue' => 'favoris', 'service' => $service, 'cat' => $cat, 'debut' => 0))['html'], '&quot;vue&quot;:&quot;cibles&quot;'); };
$eq->modif = true; $eq->acces = 1;
verifier('Bouton d\'ajout : Apple Music seulement', array(1, 1, 0, 0), array($bouton('applemusic', 'playlists'), $bouton('applemusic', 'albums'), $bouton('amazon', 'playlists'), $bouton('amazon', 'albums')));
$cibles = $eq->biblioVue(array('vue' => 'cibles', 'genre' => 'playlists', 'ref' => $liste, 'texte' => 'Jazz / du "dimanche"', 'debut' => 0));
verifier('Choix : « Nouvelle playlist » au nom du favori, puis les playlists de l\'appareil', array(3, true, true, false), array($cibles['total'], strpos($cibles['html'], '« Jazz du dimanche »') !== false, strpos($cibles['html'], 'Nouvelle playlist') < strpos($cibles['html'], 'Essai'), $cibles['encore']));
file_put_contents($journal, '');
$lots = array(); $debut = 0;
do { $l = $eq->ajouterFavoriPlaylist('playlists', $liste, 2, $debut); $lots[] = $l['fait']; $debut = $l['fait']; } while ($debut < $l['total'] && count($lots) < 9);
verifier('Playlist entière : trois lots, tous les titres dans l\'ordre', array(array(5, 10, 12), 13, 0, 3001, 3012), array($lots, $l['morceaux'], $l['refuses'], intval(substr(explode("\n", file_get_contents($journal))[0], -4)), intval(substr($dernier(), -4))));
verifier('Demande de l\'appli Eversolo pour un titre d\'une playlist', array(6, 'pl.x', 4, 0, 7), (function ($p) { return array($p['playType'], $p['parentId'], $p['type'], $p['isLibrary'], $p['playlistId']); })(eversoloApi::commandeApple(array('id' => '1', 'titre' => 'a', 'artiste' => 'b', 'album' => 'c', 'pochette' => '', 'duree' => 1, 'idAlbum' => 'pl.x'), 7)[1]));
$l = $eq->ajouterFavoriPlaylist('albums', $ref('applemusic', 'albums', '1000'), 0, 0);
verifier('Nouvelle playlist au nom de l\'album', array(10, 'Les Heures claires', 0, 2, 2, 2), array($l['id'], $l['nom'], $l['avant'], $l['morceaux'], $l['fait'], $l['total']));
verifier('Playlist absente', 'Playlist introuvable sur le lecteur.', refus(function () use ($eq, $liste) { $eq->ajouterFavoriPlaylist('playlists', $liste, 99, 0); }));
verifier('Favori d\'un autre service', 'Ce favori ne peut pas être ajouté à une playlist de l\'appareil.', refus(function () use ($eq, $ref) { $eq->ajouterFavoriPlaylist('playlists', $ref('amazon', 'playlists', 'amzn1.pl.1'), 2, 0); }));
$eq->modif = false; $eq->acces = 0;
verifier('Lecture seule : pas de bouton, ajout refusé', array(0, true), array($bouton('applemusic', 'playlists'), strpos(refus(function () use ($eq, $liste) { $eq->ajouterFavoriPlaylist('playlists', $liste, 2, 0); }), '« Accès aux réglages »') !== false));
// « Playlists et écran » : les playlists et les favoris de la bibliothèque changent, sans les réglages avancés
$bibliotheque = function () use ($eq) { return refus(function () use ($eq) { $eq->retirerFavori('biblio', '1'); }); };
verifier('Lecture seule : favori de la bibliothèque refusé', true, strpos($bibliotheque(), 'Lecture seule') === 0);
$eq->acces = 'playlists';
verifier('Playlists et écran : bouton présent, ajout et favori de la bibliothèque acceptés', array(true, '', ''), array($bouton('applemusic', 'playlists') > 0, refus(function () use ($eq, $liste) { $eq->ajouterFavoriPlaylist('playlists', $liste, 2, 0); }), $bibliotheque()));
$eq->acces = 0;
@unlink($ajouts); file_put_contents($appareil, $fixture);

// Lancement d'un titre gardé
$eq->biblioJouer(array('quoi' => 'favori', 'cle' => 'amazon:B0ABCDEF12'));
verifier('Titre Amazon seul : son adresse, avec la liste Amazon la plus récente', 'liste amazon/playlist/amzn1.pl.2 par amazon/track/B0ABCDEF12/b ' . $cles . ' amazon B0ABCDEF12 flac', $dernier());
eversoloFavoris::ajouter(5, array('service' => 'amazon', 'id' => 'B0LISTE003', 'titre' => 'Tambour', 'artiste' => 'Kémia'));
$eq->biblioJouer(array('quoi' => 'favori', 'cle' => 'amazon:B0LISTE003'));
verifier('Titre Amazon présent dans une liste favorite : adresse à jour de cette liste', 'liste amazon/playlist/amzn1.pl.1 par amazon/track/B0LISTE003/jetonB ' . $cles . ' amazon B0LISTE003 flac', $dernier());
eversoloFavoris::ajouter(5, array('service' => 'amazon', 'id' => 'B0AAAAAAA1', 'titre' => 'Titre Amazon', 'artiste' => 'Artiste A'));
file_put_contents($journal, '');
$eq->biblioJouer(array('quoi' => 'favori', 'cle' => 'amazon:B0AAAAAAA1'));
verifier('Titre Amazon sans adresse : relancé depuis une file précédente', '', file_get_contents($journal));
file_put_contents($appareil, json_encode(array('refus' => true) + json_decode($fixture, true)));
verifier('Titre Amazon qui ne part pas : message clair, aucun autre titre lancé', true, strpos(refus(function () use ($eq) { $eq->biblioJouer(array('quoi' => 'favori', 'cle' => 'amazon:B0ABCDEF12')); }), 'Amazon Music ne permet plus de relancer ce titre.') === 0);
@unlink($appareil);
file_put_contents($sc, json_encode(array('titre' => 1, 'file' => array())));
$eq->biblioJouer(array('quoi' => 'favori', 'cle' => 'soundcloud:2347182728'));
verifier('Titre SoundCloud seul', 'playSoundCloudMusic mode 0 playlist 0 titre 2347182728 playMode -1', $dernier()); @unlink($sc);
file_put_contents($qobuz, json_encode(array('titre' => array('trackId' => '1', 'id' => -1, 'type' => 3, 'sourceType' => 10, 'title' => 'Autre', 'artist' => 'x'), 'file' => array())));
$eq->biblioJouer(array('quoi' => 'favori', 'cle' => 'qobuz:900'));
verifier('Titre Qobuz seul, par son numéro', 'qobuz track/900 par track/900', $dernier()); @unlink($qobuz);
eversoloFavoris::ajouter(5, array('service' => 'deezer', 'id' => '12', 'titre' => 'D')); unset(cache::$v['eversolo::streaming::5']['deezer']);
verifier('Service jamais joué : marche à suivre', true, strpos(refus(function () use ($eq) { $eq->biblioJouer(array('quoi' => 'favori', 'cle' => 'deezer:12')); }), 'Lancez d\'abord un titre Deezer') === 0);
verifier('Titre absent de la liste', 'Ce titre n\'est plus dans les favoris.', refus(function () use ($eq) { $eq->biblioJouer(array('quoi' => 'favori', 'cle' => 'qobuz:4')); }));

// Retrait : depuis la fenêtre (le cœur du titre en cours suit), depuis la tuile, et fichier de la bibliothèque
foreach (array('deezer:12', 'amazon:B0LISTE003', 'amazon:B0AAAAAAA1') as $c) { eversoloFavoris::retirer(5, $c); }
$eq->relever($brut('qobuz', '900', 'Titre A')); $eq->memo['favorisTotal'] = 4;
verifier('Retrait depuis la fenêtre', array(array('total' => 3), array('amazon:B0ABCDEF12', 'soundcloud:2347182728', 'applemusic:900')), array($eq->retirerFavori('streaming', 'qobuz:900'), $garde()));
verifier('Le cœur du titre en cours suit', 1, $eq->relever($brut('qobuz', '900', 'Titre A')));
verifier('Titre déjà retiré', 'Ce titre n\'est plus dans les favoris.', refus(function () use ($eq) { $eq->retirerFavori('streaming', 'qobuz:900'); }));
$eq->relever($brut('applemusic', '900', 'Titre C'));
verifier('Retrait depuis la tuile', array('etat' => 1, 'total' => 2), $eq->basculerFavori(false));
$eq->relever(array('playingMusic' => array('id' => 31277)), false);
verifier('Bibliothèque sans « Autoriser la modification » : ajout et retrait refusés', array(true, true), array(refus(function () use ($eq) { $eq->basculerFavori(true); }) !== '', refus(function () use ($eq) { $eq->retirerFavori('biblio', '31277'); }) !== ''));
$eq->modif = true; $eq->acces = 1; file_put_contents($journal, '');
verifier('Bibliothèque : favoris du lecteur', array('etat' => 2, 'total' => 3), $eq->basculerFavori(true));
$eq->retirerFavori('biblio', '31277');
verifier('Appels « favor »', array(1, 1), array(substr_count(file_get_contents($journal), 'favor id=31277&favor=1'), substr_count(file_get_contents($journal), 'favor id=31277&favor=0')));

// Lecteur injoignable : la liste du plugin reste lisible
$eq->port = 9; $eq->memo['favorisAppareil'] = array();
verifier('Lecteur injoignable', array('amazon:1(titres:1) soundcloud:1(titres:1) bibliotheque:0(titres:0,albums:0,artistes:0,compositeurs:0)', 'bibliotheque', true), $eq->onglets());
$eq->port = 9529;

// Mise à jour depuis une ancienne version : sa playlist « Favoris » est reprise une fois, dans l'ordre ; jamais relue à chaque relevé
eversoloFavoris::supprimer(5);
verifier('Lecteur supprimé : liste effacée', false, is_file($fichier));
$ancien = function ($piste, $source, $nom) { return array('id' => -$piste, 'trackId' => (string) $piste, 'sourceType' => $source, 'title' => $nom, 'artist' => 'Essai', 'duration' => 200000); };
file_put_contents($anciens, json_encode(array($ancien(900, 10, 'Titre A'), $ancien(901, 31, 'Titre B'), $ancien(5, 0, 'Fichier du NAS'))));
$eq->memo = array('favorisLus' => time() - 60, 'favorisStreaming' => array('qobuz:900' => 1));
$compter = function () use ($eq) { if ($eq->appeler('favorisARelire')) { foreach ($eq->appeler('etapesFavoris') as $rien) { } } };
$compter();
verifier('Playlist « Favoris » reprise tout de suite, le dernier ajouté d\'abord', array(array('applemusic:901', 'qobuz:900'), 2, 2), array($garde(), $eq->memo['favorisTotal'], $eq->relever($brut('qobuz', '900', 'Titre A'))));
verifier('Playlist du lecteur intacte', 3, count(json_decode(file_get_contents($anciens), true)));
eversoloFavoris::retirer(5, 'qobuz:900'); $eq->memo['favorisLus'] = 0; $compter();
verifier('Reprise faite une seule fois', array('applemusic:901'), $garde());
$lu = $eq->memo['favorisLus'] = time() - 60;
$compter();
verifier('Pas de relecture avant 30 minutes', $lu, $eq->memo['favorisLus']);

// Cœur et « + » des titres trouvés dans une recherche : le navigateur n'envoie que des numéros, le titre est relu dans le catalogue
$fixtureSynth = function ($nom) { return json_decode(file_get_contents(__DIR__ . '/fixtures/' . $nom . '_synthetique.json'), true); };
foreach (array('/search/track?limit=100&q=essai' => $fixtureSynth('deezer_titres'), '/album/4305070002' => $fixtureSynth('deezer_album')['album'], '/album/4305070002/tracks?limit=300' => $fixtureSynth('deezer_album')['titres']) as $a => $d) { cache::$v['eversolo::catalogue::' . sha1(eversoloRecherche::DEEZER_API . $a)] = $d; }
cache::$v['eversolo::catalogue::' . sha1('https://itunes.apple.com/search?media=music&entity=song&country=FR&limit=100&term=essai')] = $fixtureSynth('apple_titres');
cache::$v['eversolo::verifies::pochettes'] = array('0088497757032' => array(false, time() + 600), '0884977570328' => array(true, time() + 600));
eversoloFavoris::supprimer(5); $eq->memo = array(); file_put_contents($journal, '');
/** État des cœurs des titres d'une liste : numéro du titre => clé du favori, '' s'il n'en est pas un */
$coeurs = function ($html) { preg_match_all('/data-evs-coeur-titre="([^"]*)" data-evs-coeur-cle="([^"]*)" aria-pressed="(true|false)"/', $html, $m, PREG_SET_ORDER); $r = array(); foreach ($m as $c) { $r[$c[1]] = ($c[2] !== '') === ($c[3] === 'true') ? $c[2] : 'incohérent'; } return $r; };
$liste = function ($service) use ($eq) { return $service === 'applemusic' ? $eq->appleListe('titres', 'essai')['html'] : $eq->catalogueListe($service, 'titres', 'essai')['html']; };
verifier('Qobuz : un cœur vide et un « + » par titre', array(array('3000000002' => '', '3000000009' => ''), 2), array($coeurs($liste('qobuz')), substr_count($liste('qobuz'), 'data-evs-am-ajout')));
verifier('Deezer : cœur et « + »', array(array('3000000002' => '', '3000000009' => ''), 2), array($coeurs($liste('deezer')), substr_count($liste('deezer'), 'data-evs-am-ajout')));
$eq->modif = false; $eq->acces = 0;
verifier('Deezer sans « Autoriser la modification » : cœur, pas de « + »', array(2, 0), array(count($coeurs($liste('deezer'))), substr_count($liste('deezer'), 'data-evs-am-ajout')));
verifier('Apple Music : gardé avec son vrai numéro', array('cle' => 'applemusic:2003', 'total' => 1), $eq->favoriChercher('applemusic', '1000', '2003'));
verifier('Apple Music : cœur plein sur ce titre seulement, pareil dans son album', array(array('2003' => 'applemusic:2003', '2001' => ''), 'applemusic:2003'), array(array_intersect_key($coeurs($liste('applemusic')), array('2003' => 1, '2001' => 1)), $coeurs($eq->appleAlbum('1000')['html'])['2003'] ?? ''));
verifier('Deezer : gardé avec son vrai numéro ; deux appuis, un seul exemplaire', array(array('cle' => 'deezer:3000000002', 'total' => 2), array('cle' => 'deezer:3000000002', 'total' => 2)), array($eq->favoriChercher('deezer', '4305070002', '3000000002'), $eq->favoriChercher('deezer', '4305070002', '3000000002')));
verifier('Qobuz : gardé avec les numéros du catalogue', array('cle' => 'qobuz:dz3000000002', 'total' => 3), $eq->favoriChercher('qobuz', '4305070002', '3000000002'));
cache::$v['eversolo::liens::5'] = array('derniers' => array(), 'reconnus' => array('soundcloud-titre-293' => array('cle' => 'soundcloud-titre-293', 'service' => 'soundcloud', 'genre' => 'titre', 'id' => '293', 'titre' => 'Aube sur le port', 'auteur' => 'Collectif Lagune', 'pochette' => ''),
	'soundcloud-playlist-18' => array('cle' => 'soundcloud-playlist-18', 'service' => 'soundcloud', 'genre' => 'playlist', 'id' => '18', 'titre' => 'Fin de soirée', 'auteur' => 'Marée Haute', 'pochette' => '')));
verifier('SoundCloud : titre reconnu, avec son auteur', array(array('cle' => 'soundcloud:293', 'total' => 4), 'Collectif Lagune'), array($eq->favoriChercher('soundcloud', '', 'soundcloud-titre-293'), eversoloFavoris::titre(5, 'soundcloud:293')['artiste']));
$lignesSc = $eq->appeler('lignesLiens', cache::$v['eversolo::liens::5']['reconnus']);
verifier('SoundCloud : cœur sur un titre, pas sur une playlist', array('soundcloud-titre-293' => 'soundcloud:293'), $coeurs($lignesSc));
verifier('Titre absent, playlist, service sans recherche : refusés', array('Titre introuvable', 'Lien oublié : relancez la recherche, ou collez-le de nouveau', 'Service inconnu'),
	array(refus(function () use ($eq) { $eq->favoriChercher('qobuz', '4305070002', '42'); }), refus(function () use ($eq) { $eq->favoriChercher('soundcloud', '', 'soundcloud-playlist-18'); }), refus(function () use ($eq) { $eq->favoriChercher('amazon', '1', '2'); })));
verifier('Cœurs Qobuz et Deezer indépendants', array(array('3000000002' => 'qobuz:dz3000000002', '3000000009' => ''), array('3000000002' => 'deezer:3000000002', '3000000009' => '')), array($coeurs($liste('qobuz')), $coeurs($liste('deezer'))));
verifier('Rien n\'est envoyé au lecteur', '', file_get_contents($journal));

// Favori Qobuz mis depuis une recherche : lancé par son album, puis reconnu et gardé avec son numéro dès qu'il joue
$connuDe = function ($service) { return array('service' => $service, 'id' => '900', 'titre' => 'Connu', 'artiste' => 'A', 'album' => '', 'pochette' => '', 'qualite' => 'lossless', 'format' => 'flac', 'bits' => 16, 'frequence' => 44100, 'debit' => 900, 'adresse' => 'https://jeton-secret.exemple.invalid/' . $service . '/track/900', 'le' => time()); };
cache::$v['eversolo::streaming::5'] = array();
verifier('Aucun titre Qobuz encore joué : dit clairement', 0, strpos(refus(function () use ($eq) { $eq->biblioJouer(array('quoi' => 'favori', 'cle' => 'qobuz:dz3000000002')); }), 'Lancez d\'abord un titre Qobuz'));
cache::$v['eversolo::streaming::5'] = array('qobuz' => $connuDe('qobuz'), 'deezer' => $connuDe('deezer'));
file_put_contents($qobuz, json_encode(array('titre' => array('id' => 5, 'trackId' => '5', 'title' => 'Ancien'), 'file' => array(array('id' => 5, 'sourceType' => 22, 'title' => 'Ancien')))));
$eq->biblioJouer(array('quoi' => 'favori', 'cle' => 'qobuz:dz3000000002'));
verifier('Lancé par son album, à partir de ce titre', "qobuz album/0884977570328 par track/900\nplayMusic -12", trim(file_get_contents($journal)));
@unlink($qobuz);
/** Titre Qobuz du groupe de l'essai en cours de lecture */
$joue = function ($numero, $titre, $artiste, $duree) use ($brut) { $b = $brut('qobuz', $numero, $titre); $b['playingMusic']['artist'] = $artiste; $b['duration'] = $duree * 1000; return $b; };
$avant = $garde();
verifier('Même nom, autre enregistrement (durée) : ni favori ni changé', array(1, $avant), array($eq->relever($joue('70', 'Suite (Live)', 'Collectif Lagune', 420)), $garde()));
verifier('Autre artiste : pas favori', 1, $eq->relever($joue('71', 'Suite', 'Marée Haute', 301)));
verifier('Durée pas encore connue : attendue', array(1, $avant), array($eq->relever($joue('72', 'Suite', 'Collectif Lagune', 0)), $garde()));
verifier('Le titre joue : cœur plein, numéro du service gardé à la même place', array(2, array('soundcloud:293', 'qobuz:123456', 'deezer:3000000002', 'applemusic:2003')), array($eq->relever($joue('123456', 'Suite (Remastered)', 'Collectif Lagune feat. Un Invité', 303)), $garde()));
verifier('Toujours reconnu dans la recherche, avec sa nouvelle clé', 'qobuz:123456', $coeurs($liste('qobuz'))['3000000002']);
verifier('Relevé suivant : toujours favori', 2, $eq->relever($joue('123456', 'Suite (Remastered)', 'Collectif Lagune feat. Un Invité', 303)));
file_put_contents($qobuz, json_encode(array('titre' => array('id' => 5, 'trackId' => '5', 'title' => 'Ancien'), 'file' => array())));
$eq->biblioJouer(array('quoi' => 'favori', 'cle' => 'qobuz:123456')); @unlink($qobuz);
verifier('Ensuite lancé seul, directement', 'qobuz track/123456 par track/123456', $dernier());
verifier('Retiré depuis la recherche', array(array('total' => 3), ''), array($eq->retirerFavori('streaming', 'qobuz:123456'), $coeurs($liste('qobuz'))['3000000002']));
$eq->relever($joue('123456', 'Suite', 'Collectif Lagune', 301)); $eq->basculerFavori(true);
verifier('Favori mis depuis la tuile : reconnu dans la recherche par son nom et sa durée', array('3000000002' => 'qobuz:123456', '3000000009' => ''), $coeurs($liste('qobuz')));
verifier('Pas de second exemplaire', array('cle' => 'qobuz:123456', 'total' => 4), $eq->favoriChercher('qobuz', '4305070002', '3000000002'));

// « + » de Deezer
$ajouter = function ($service, $album, $titre) use ($eq) { return $eq->titreAjouter($service, $album, $titre, 2); };
verifier('« + » sans « Autoriser la modification »', 0, strpos(refus(function () use ($ajouter) { $ajouter('deezer', '4305070002', '3000000002'); }), 'Pour ajouter à une playlist de l\'appareil, changez « Accès aux réglages »'));
$eq->modif = true; $eq->acces = 1; file_put_contents($ajouts, json_encode(array('n' => array(), 'listes' => array(), 'pleines' => array()))); file_put_contents($journal, '');
$r = $ajouter('deezer', '4305070002', '3000000002');
verifier('Deezer : ajouté à la playlist, nombre relu', array(2, true), array($r['id'], $r['ajoute']));
verifier('Demande d\'ajout envoyée au lecteur', true, strpos(file_get_contents($journal), 'playlist addAirAbleMusicListToPlayQueue') === 0);
$m = eversoloApi::titreNumero('deezer', $connuDe('deezer'), '3000000002', 'Suite', 'Collectif Lagune');
verifier('Adresse du titre : partie du compte et numéro du titre', array('https://jeton-secret.exemple.invalid/deezer/track/3000000002', 'Suite', 'flac'), array($m['adresse'], $m['titre'], $m['format']));
verifier('SoundCloud : pas d\'ajout, la raison est dite', 0, strpos(refus(function () use ($ajouter) { $ajouter('soundcloud', '4305070002', '3000000002'); }), 'SoundCloud : pas d\'ajout'));

// « + » de Qobuz : les numéros sont lus dans une playlist provisoire, aussitôt supprimée ; ensuite l'ajout est direct
$lire = function () use ($journal) { $l = explode("\n", trim(file_get_contents($journal))); file_put_contents($journal, ''); return $l; };
$etat = function (array $plus = array()) use ($ajouts) { file_put_contents($ajouts, json_encode($plus + array('n' => (object) array(), 'listes' => (object) array(), 'pleines' => array()))); };
$listes = function () use ($ajouts) { return array_values(json_decode(file_get_contents($ajouts), true)['listes']); };
$numeros = function () { return cache::$v['eversolo::titres::qobuz'] ?? null; };
$oublier = function () { unset(cache::$v['eversolo::titres::qobuz'], cache::$v['eversolo::numeros::qobuz']); };
$SUITE = array('playlist addSongList name=Jeedom%20%28provisoire%29 0', 'playlist album 0884977570328 10', 'playlist deleteSongList 10 « Jeedom (provisoire) »');
$etat(); $lire(); $oublier();
$r = $ajouter('qobuz', '4305070002', '3000000002');
verifier('Qobuz : ajouté à la playlist', array(2, 2, true), array($r['id'], $r['morceaux'], $r['ajoute']));
verifier('Playlist provisoire créée, remplie, supprimée, puis le seul titre demandé est ajouté', array_merge($SUITE, array('playlist addAirAbleMusicListToPlayQueue 2')), $lire());
verifier('Rien ne reste sur l\'appareil, ni noté', array(array(), 0), array($listes(), $eq->getCache('playlistProvisoire')));
verifier('Numéros de tout l\'album gardés', array('3000000001' => '52000001', '3000000002' => '52000000'), $numeros());
$ajouter('qobuz', '4305070002', '3000000001');
verifier('Autre titre du même album : ajouté directement', array('playlist addAirAbleMusicListToPlayQueue 2'), $lire());
verifier('Cœur d\'un titre dont le numéro est connu : numéro du service, pas provisoire', 'qobuz:52000001', $eq->favoriChercher('qobuz', '4305070002', '3000000001')['cle']);
verifier('... reconnu dans la recherche', 'qobuz:52000001', $coeurs($eq->catalogueAlbum('qobuz', '4305070002')['html'])['3000000001']); $eq->retirerFavori('streaming', 'qobuz:52000001');
// Titres qui arrivent un par un ; playlist créée en même temps
$etat(array('lent' => true)); $oublier();
$r = $eq->titreAjouter('qobuz', '4305070002', '3000000002', 0, 'Neuve');
verifier('Titres attendus, playlist nouvelle créée', array('Neuve', true, array('Neuve'), 2), array($r['nom'], $r['ajoute'], $listes(), count($numeros()))); $lire();
// Album refusé par le lecteur, numéro erroné : la provisoire est supprimée quand même, rien d'autre n'est ajouté
$etat(array('refuse' => array('0884977570328'))); $oublier();
verifier('Album refusé : dit clairement', '« Suite » est introuvable dans cet album sur Qobuz.', refus(function () use ($ajouter) { $ajouter('qobuz', '4305070002', '3000000002'); }));
verifier('... provisoire supprimée, aucun titre ajouté', array($SUITE, array(), null), array($lire(), $listes(), $numeros()));
// Suppression refusée : l'ajout réussit, la provisoire est reprise la fois suivante et reste absente des listes du plugin
$etat(array('garde' => true)); $oublier();
$r = $ajouter('qobuz', '4305070002', '3000000002');
verifier('Suppression refusée : titre ajouté, provisoire notée et cachée', array(true, 10, array('Essai', 'Favoris', 'Route')), array($r['ajoute'], $eq->getCache('playlistProvisoire'), array_column($eq->listePlaylists(true), 'nom')));
$e = json_decode(file_get_contents($ajouts), true); unset($e['garde']); $e['listes'][11] = 'Jeedom (provisoire)'; file_put_contents($ajouts, json_encode($e)); $lire(); $oublier();
$ajouter('qobuz', '4305070002', '3000000002');
verifier('Fois suivante : l\'ancienne est supprimée, jamais une autre du même nom', array('playlist deleteSongList 10 « Jeedom (provisoire) »', array('Jeedom (provisoire)'), 0), array($lire()[0], $listes(), $eq->getCache('playlistProvisoire')));
$api = $eq->getApi();
$etat(array('listes' => array('10' => 'Précieuse')));
verifier('Même numéro, autre nom : jamais supprimée', array(false, array('Précieuse')), array($api->supprimerPlaylistProvisoire(10), $listes())); $lire();
$oublier(); $eq->modif = false; $eq->acces = 0;
verifier('Lecture seule : refusé avant toute écriture', array(0, array('')), array(strpos(refus(function () use ($ajouter) { $ajouter('qobuz', '4305070002', '3000000002'); }), 'Pour ajouter à une playlist'), $lire()));
$eq->modif = true; $eq->acces = 1;
cache::$v['eversolo::streaming::5'] = array();
foreach (array('deezer' => 'Deezer', 'qobuz' => 'Qobuz') as $s => $nom) { verifier('Aucun titre ' . $nom . ' encore joué : dit clairement', 0, strpos(refus(function () use ($ajouter, $s) { $ajouter($s, '4305070002', '3000000002'); }), 'Lancez d\'abord un titre ' . $nom)); }
@unlink($ajouts); eversoloFavoris::supprimer(5);

// Fichier abîmé, liste pleine
file_put_contents($fichier, '{abîmé');
verifier('Fichier abîmé : jamais écrasé', array('Liste des favoris illisible.', '{abîmé'), array(refus(function () { eversoloFavoris::ajouter(5, array('service' => 'qobuz', 'id' => '1', 'titre' => 'x')); }), file_get_contents($fichier)));
$t = array(); for ($i = 1; $i <= eversoloFavoris::MAXIMUM; $i++) { $t[] = array('service' => 'qobuz', 'id' => (string) $i, 'titre' => 'T' . $i, 'artiste' => '', 'album' => '', 'duree' => 1, 'pochette' => '', 'le' => 1); }
file_put_contents($fichier, json_encode(array('version' => 1, 'repris' => true, 'titres' => $t)));
verifier('Liste pleine', 'La liste des favoris est pleine (1000 titres).', refus(function () { eversoloFavoris::ajouter(5, array('service' => 'qobuz', 'id' => '5000', 'titre' => 'x')); }));
$page = $eq->biblioVue(array('vue' => 'favoris', 'service' => 'qobuz', 'cat' => 'titres', 'debut' => 100));
verifier('Pages de 100 titres', array(1000, 200, true, 100), array($page['total'], $page['suite'], $page['encore'], substr_count($page['html'], 'evs-bi-ligne')));

verifier('Aucune adresse dans les journaux', false, strpos(implode(' ', log::$lignes) . file_get_contents($journal), 'secret') !== false);
$nettoyer(); eversoloFavoris::supprimer(5); @unlink($dossier . '/.htaccess'); @rmdir($dossier);
echo "$ok réussis, $ko échec(s)\n";
exit($ko ? 1 : 0);
