<?php
/* Tests hors Jeedom : php tests/test_ailleurs.php : titre, artiste et pochette d'une musique jouée en AirPlay ou par une application (getState relevés, titres et images remplacés) */
error_reporting(E_ALL);
function __($t, $f = '') { return $t; }
$racine = sys_get_temp_dir() . '/evs-jeedom-ailleurs-' . getmypid();
@mkdir($racine . '/core/php', 0777, true);
@mkdir($racine . '/plugins/eversolo', 0777, true);
file_put_contents($racine . '/core/php/core.inc.php', '<?php
class eqLogic { public static function byId($i) { return null; } public static function byType($t, $a = false) { return array(); } }
class cmd {}
class log { public static function add($a, $b, $c = "") {} }
class config { public static function byKey($k, $p = "core", $d = "") { return $d; } public static function save() {} }
class cacheValeur { public $v; public $k; public function __construct($v, $k = "") { $this->v = $v; $this->k = $k; } public function getValue($d = null) { return $this->v === null ? $d : $this->v; } public function remove() { unset(cache::$v[$this->k]); } }
class cache { public static $v = array(); public static function byKey($k) { return new cacheValeur(self::$v[$k] ?? null, $k); } public static function set($k, $v, $d = 0) { self::$v[$k] = $v; } }
');
exec('cp -r ' . escapeshellarg(realpath(__DIR__ . '/../core')) . ' ' . escapeshellarg(realpath(__DIR__ . '/../desktop')) . ' ' . escapeshellarg($racine . '/plugins/eversolo/'));
require $racine . '/plugins/eversolo/core/class/eversolo.class.php';
exec('rm -rf ' . escapeshellarg($racine));

/** Équipement en mémoire ; le lecteur ne répond à rien d'autre qu'au relevé donné */
class eversoloAilleurs extends eversolo {
	public $memo = array(); public $infos = array();
	public function __construct() {}
	public function getId() { return 5; }
	public function getHumanName() { return '[Salon][Eversolo]'; }
	public function getConfiguration($k = '', $d = '') { return $k === '' ? array() : $d; }
	public function getCache($k = '', $d = null) { return $this->memo[$k] ?? $d; }
	public function setCache($k, $v = null) { $this->memo[$k] = $v; }
	public function getApi($delai = 3.0) { return new eversoloApi('127.0.0.1', 9, 1); }
	public function aCapacite($nom) { return false; }
	public function checkAndUpdateCmd($l, $v, $d = null, ...$a) { $this->infos[$l] = $v; }
	public function refreshWidget() {}
	public function reglagesModifiables() { return true; }
	public function playlistsModifiables() { return true; }
	public function save($d = false) {}
	public function getCmd($type = null, $lid = null, $v = null, $m = false) { return $type === 'info' && isset($this->infos[$lid]) ? new commandeLue($this->infos[$lid]) : null; }
}
/** Commande info : rend la dernière valeur écrite */
class commandeLue { private $v; public function __construct($v) { $this->v = $v; } public function execCmd() { return $this->v; } }
$ok = 0; $ko = 0;
/** Compare deux valeurs et compte le résultat */
function verifier($nom, $attendu, $obtenu) {
	global $ok, $ko;
	if ($attendu === $obtenu) { $ok++; return; }
	$ko++; echo "ÉCHEC : $nom\n  attendu : " . var_export($attendu, true) . "\n  obtenu  : " . var_export($obtenu, true) . "\n";
}
$lire = function ($nom) { return json_decode(file_get_contents(__DIR__ . '/fixtures/getState_' . $nom . '_dmpa10_reel.json'), true); };
$api = new eversoloApi('10.0.0.1', 9529, 1);
$base = 'http://10.0.0.1:9529';

// Lecture du relevé : le titre reçu, jamais l'ancien titre du lecteur
$vu = function ($e) { return array($e['statut'], $e['titre'], $e['artiste'], $e['album'], $e['duree'], $e['origine'], $e['appliPaquet'], $e['appliNom']); };
$airplay = $api->normaliserEtat($lire('airplay')); $apple = $api->normaliserEtat($lire('appli_apple')); $amazon = $api->normaliserEtat($lire('appli_amazon'));
verifier('AirPlay : titre et artiste, sans album', array('Lecture', 'Titre AirPlay', 'Artiste AirPlay', '', 477, 'Flux externe', '', ''), $vu($airplay));
verifier('Apple Music par Apps', array('Lecture', 'Titre Apple', 'Artiste Apple', 'Album Apple', 139, 'Flux externe', 'com.apple.android.music', 'Apple Music'), $vu($apple));
verifier('Amazon Music par Apps', array('Lecture', 'Titre Amazon', 'Artiste Amazon', 'Album Amazon', 188, 'Flux externe', 'com.amazon.mp3', 'Amazon Music'), $vu($amazon));
verifier('AirPlay en pause : le lecteur redonne son propre titre', array('Arrêt', '', 'Ancien titre', 'Apple Music'), array_values(array_intersect_key($api->normaliserEtat($lire('airplay_pause')), array_flip(array('statut', 'titre', 'origine', 'appliPaquet')))));
verifier('Paroles, identifiant et favori de l\'ancien titre oubliés', array_fill(0, 3, array(false, false, 0, -1, null)), array_map(function ($e) { return array($e['paroles'], $e['parolesRecherche'], $e['idMorceau'], $e['sourceMorceau'], $e['favoriBiblio']); }, array($airplay, $apple, $amazon)));

verifier('File d\'attente : celle de l\'application, pas l\'ancienne file du lecteur en AirPlay', array(true, true, false), array_map(function ($e) { return $e['fileAttente']; }, array($apple, $amazon, $airplay)));

// Bluetooth (relevé) : le titre du téléphone, son codec, ni image, ni durée ; ni l'ancien titre, ni le nom du téléphone
$bluetooth = $api->normaliserEtat($lire('bluetooth'));
verifier('Bluetooth : titre du téléphone', array('Lecture', 'Titre Bluetooth', 'Artiste Bluetooth', 'Album Bluetooth', 0, 'Bluetooth', '', ''), $vu($bluetooth));
verifier('Bluetooth : ni image, ni qualité, ni sortie du DAC de l\'ancien titre', array('', 'AAC · 44,1 kHz', '', 196, false, false), array($bluetooth['pochette'], $bluetooth['caracteristiques'], $bluetooth['sortieDac'], $bluetooth['position'], $bluetooth['avancePossible'], $bluetooth['local']));
verifier('Bluetooth : paroles, identifiant et favori de l\'ancien titre oubliés', array(false, false, 0, -1, null), array($bluetooth['paroles'], $bluetooth['parolesRecherche'], $bluetooth['idMorceau'], $bluetooth['sourceMorceau'], $bluetooth['favoriBiblio']));
// Nom de l'appareil connecté, pour la tuile : seulement sur l'entrée Bluetooth, jamais une adresse
$nomBt = function ($nom, $type = 4, $entree = 'BT-BT') use ($api, $lire) { $e = $lire('bluetooth'); $e['playType'] = $type; $e['volumeData']['intputTag'] = $entree; $e['everSoloPlayInfo']['everSoloBtInInfo']['connectBTName'] = $nom; return $api->normaliserEtat($e)['appareilBluetooth']; };
verifier('Bluetooth : nom de l\'appareil', array('Telephone Essai', '', ''), array($bluetooth['appareilBluetooth'], $airplay['appareilBluetooth'], $apple['appareilBluetooth']));
verifier('Bluetooth : nom nettoyé, coupé, connu aussi sans musique', array('iPhone de Paul', 60, 'Tablette'), array($nomBt(" iPhone\n de  Paul\t"), mb_strlen($nomBt(str_repeat('é', 90))), $nomBt('Tablette', 5)));
verifier('Bluetooth : ni adresse, ni nom gardé sur une autre entrée', array('', '', '', ''), array($nomBt('00:11:22:33:44:55'), $nomBt('001122334455'), $nomBt('Téléphone', 5, 'XMOS'), $nomBt(array('x'))));
$btVide = $lire('bluetooth'); $btVide['everSoloPlayInfo']['everSoloPlayAudioInfo'] = array('songName' => '', 'artistName' => '');
verifier('Bluetooth : à défaut, titre des informations Bluetooth', array('Titre Bluetooth', 'Artiste Bluetooth', 'Album Bluetooth'), array_values(array_intersect_key($api->normaliserEtat($btVide), array_flip(array('titre', 'artiste', 'album')))));
unset($btVide['everSoloPlayInfo']['everSoloBtInInfo']);
$btVide = $api->normaliserEtat($btVide);
verifier('Bluetooth sans titre : rien, jamais l\'ancien titre', array('', '', '', '', ''), array($btVide['titre'], $btVide['artiste'], $btVide['album'], $btVide['pochette'], $btVide['caracteristiques']));
verifier('Bluetooth : fiche technique du titre reçu', array(array('Titre', 'Titre Bluetooth'), array('Artiste', 'Artiste Bluetooth'), array('Album', 'Album Bluetooth'), array('Source', 'Bluetooth'), array('Format', 'AAC'), array('Fréquence', '44,1 kHz'), array('Traitements actifs', 'Aucun')), eversoloApi::ficheTechnique($lire('bluetooth')));

// Pochette : image du titre servie par le lecteur ou par Internet ; ni logo d'application, ni fichier interne du lecteur
verifier('Pochette AirPlay : « icon »', true, strpos($airplay['pochette'], $base . '/SystemSettings/getItemSettingIcon?iconName=') === 0);
verifier('Pochette Apple Music : « onlineIcon » du lecteur', true, strpos($apple['pochette'], $base . '/SystemSettings/getItemSettingIcon?iconName=online_app_') === 0);
verifier('Pochette Amazon Music : adresse Internet', 'https://m.media-amazon.com/images/I/essai.jpg', $amazon['pochette']);
$image = function ($type, $info, $album = '') use ($api) { return $api->normaliserEtat(array('state' => 3, 'playType' => $type, 'everSoloPlayInfo' => $info + array('everSoloPlayAudioInfo' => array('songName' => 'T', 'albumUrl' => $album))))['pochette']; };
verifier('Pochette : logo d\'application, fichier du lecteur, adresse douteuse et valeur inattendue refusés', array('', '', '', ''),
	array($image(8, array('icon' => '/ZidooControlCenter/Apps/getAppIcon?packageName=x')), $image(6, array(), '/storage/emulated/0/a.png'), $image(6, array('icon' => '//exemple.fr/a.png')), $image(8, array('onlineIcon' => array('x')))));
verifier('Pochette : à défaut, image de l\'album si elle est lisible', array('https://exemple.fr/a.jpg', $base . '/ZidooMusicControl/v2/getImage?id=1'), array($image(6, array(), 'https://exemple.fr/a.jpg'), $image(8, array(), '/ZidooMusicControl/v2/getImage?id=1')));

// Relevé complet : commandes Jeedom et nom affiché, l'application ayant été ouverte sur l'écran du lecteur (Jeedom ne l'a pas lancée)
$eq = new eversoloAilleurs();
$eq->memo['applisClassees'] = array('installes' => array(array('paquet' => 'com.apple.android.music', 'nom' => 'Apple Music (appli)', 'icone' => '')), 'eversolo' => array());
$releve = function ($nom) use ($eq, $lire) { $eq->rafraichir(false, false, $lire($nom)); $i = $eq->infos; return array($i['recepteur'], $i['titre'], $i['artiste'], $i['album'], $i['favori_local'], $i['playlist_ajout'], $i['paroles_dispo']); };
verifier('Relevé Apple Music : nom de la liste des applications, ni cœur, ni playlist, ni paroles de l\'ancien titre', array('Apple Music (appli)', 'Titre Apple', 'Artiste Apple', 'Album Apple', 0, 0, 0), $releve('appli_apple'));
verifier('Relevé Amazon Music : application absente de la liste, nom du lecteur', array('Amazon Music', 'Titre Amazon', 'Artiste Amazon', 'Album Amazon', 0, 0, 0), $releve('appli_amazon'));
verifier('Relevé Bluetooth : ni récepteur, ni cœur, ni playlist, ni paroles', array('', 'Titre Bluetooth', 'Artiste Bluetooth', 'Album Bluetooth', 0, 0, 0), $releve('bluetooth'));
verifier('Relevé AirPlay', array('AirPlay', 'Titre AirPlay', 'Artiste AirPlay', '', 0, 0, 0), $releve('airplay'));
verifier('Ancien titre jamais retenu comme dernier titre d\'un service', array(), cache::$v['eversolo::streaming::5'] ?? array());
verifier('Fin d\'AirPlay : la tuile revient au lecteur', array('', 'Ancien titre'), array_slice($releve('airplay_pause'), 0, 2));
// Cœur et « + » : seulement pour la musique du lecteur, quel que soit le titre que le lecteur garde en mémoire
$possible = function ($type) use ($eq, $lire) { $e = $lire('airplay_pause'); $e['state'] = 3; $e['playType'] = $type; $eq->rafraichir(false, false, $e); return array($eq->infos['favori_local'], $eq->infos['playlist_ajout']); };
$refus = function () use ($eq) { $n = array(); foreach (array(function () use ($eq) { $eq->basculerFavori(true); }, function () use ($eq) { $eq->ajouterPlaylist(3); }) as $f) { try { $f(); } catch (Exception $e) { $n[] = $e->getMessage(); } } return $n; };
verifier('Titre Apple Music joué par le lecteur : cœur et « + » possibles', array(1, 2), $possible(5));
foreach (array(4 => 'Bluetooth', 6 => 'AirPlay ou Connect', 7 => 'DLNA', 8 => 'application') as $type => $nom) { verifier($nom . ' : ni cœur, ni « + », et demande refusée', array(array(0, 0), array('Ce titre ne peut pas être ajouté aux favoris.', 'Ce titre ne peut pas être ajouté à une playlist de l\'appareil.')), array($possible($type), $refus())); }
$eq->infos['recepteur'] = ''; $eq->memo['recepteurMode'] = null;
$eq->memo['entrees'] = array(array('nom' => 'Optique 1', 'tag' => 'SPDIF1')); $eq->infos['source'] = 'Optique 1';
verifier('Entrée externe : ni cœur, ni « + »', array(0, 0), $possible(5));
$eq->infos['source'] = 'Lecteur interne';
verifier('Retour au lecteur : cœur et « + » de nouveau possibles', array(1, 2), $possible(5));
verifier('Titre du lecteur : lui est retenu', array('applemusic'), array_keys(cache::$v['eversolo::streaming::5'] ?? array()));

// Pause d'une application : le lecteur dit toujours « Lecture » (relevé), seule sa position s'arrête. Relevés : array(heure, titre, position en ms, statut annoncé)
$suite = function (array $releves, array $commandes = array()) {
	$m = array(); $vus = array();
	foreach ($releves as $n => $r) {
		$m = eversoloAppli::statut($m, $r[3] ?? 'Lecture', $r[1], $r[2], $r[0]);
		$vus[] = substr(eversoloAppli::affiche($m), 0, 1);
		if (isset($commandes[$n])) { $m = array_merge($m, array('attendu' => $commandes[$n], 'jusque' => $r[0] + eversoloAppli::ATTENTE)); }
	}
	return implode('', $vus);
};
verifier('Application en lecture, relevés rapprochés compris', 'LLLLL', $suite(array(array(10, 'A', 5000), array(11, 'A', 6010), array(11.2, 'A', 6010), array(11.4, 'A', 6400), array(13, 'A', 8000))));
verifier('Mise en pause sur l\'écran du lecteur : vue après 1,5 s, reprise vue au premier mouvement', 'LLLPPL', $suite(array(array(10, 'A', 5000), array(11, 'A', 6000), array(12, 'A', 6000), array(13, 'A', 6000), array(14, 'A', 6000), array(15, 'A', 6700))));
verifier('Pause demandée par Jeedom : montrée tout de suite, sans retour en arrière', 'LLPPPP', $suite(array(array(10, 'A', 5000), array(11, 'A', 6000), array(11.3, 'A', 6200), array(12.3, 'A', 6250), array(13.3, 'A', 6250), array(15, 'A', 6250)), array(1 => 'Pause')));
verifier('Pause demandée mais sans effet : la tuile revient à « Lecture »', 'LLPPPL', $suite(array(array(10, 'A', 5000), array(11, 'A', 6000), array(12, 'A', 7000), array(13, 'A', 8000), array(13.9, 'A', 8900), array(15, 'A', 10000)), array(1 => 'Pause')));
verifier('En pause, titre suivant (Apple Music) ou déplacement : toujours en pause', 'LLLPPPPP', $suite(array(array(10, 'A', 5000), array(11, 'A', 6000), array(12, 'A', 6000), array(13, 'A', 6000), array(14, 'B', 0), array(15, 'B', 0), array(16, 'B', 60000), array(17, 'B', 60000))));
verifier('En lecture, titre suivant ou déplacement : toujours en lecture', 'LLLLL', $suite(array(array(10, 'A', 5000), array(11, 'A', 6000), array(12, 'B', 0), array(13, 'B', 900), array(14, 'B', 60000))));
verifier('Le lecteur annonce lui-même « Pause » : cru', 'LPP', $suite(array(array(10, 'A', 5000), array(11, 'A', 6000, 'Pause'), array(12, 'A', 6000, 'Pause'))));
$pause = $lire('appli_apple'); $eq->memo['statutAppli'] = array();
$eq->rafraichir(false, false, $pause); $eq->memo['statutAppli']['depuis'] -= 2; $eq->rafraichir(false, false, $pause);
verifier('Relevé complet : commande « Statut » en pause, l\'application reste sur la tuile', array('Pause', 'Apple Music (appli)', false), array($eq->infos['statut'], $eq->infos['recepteur'], $eq->applicationJoue()));
$eq->attendreApplication('Lecture'); $eq->rafraichir(false, false, $pause);
verifier('Reprise demandée : « Lecture » montré tout de suite', array('Lecture', true), array($eq->infos['statut'], $eq->applicationJoue()));
$eq->rafraichir(false, false, $lire('airplay')); verifier('Une autre musique : état de l\'application oublié', array(), $eq->memo['statutAppli']);

// Récepteur choisi pendant une application : la tuile passe sur AirPlay dès que l'application est en pause, et y reste jusqu'à la lecture du téléphone
$eq->memo['services'] = json_decode('[]', true); $eq->memo['statutAppli'] = array(); $eq->memo['recepteurMode'] = null;
$choisir = function ($age) use ($eq) { $eq->memo['recepteurMode'] = array('cle' => 'connect:airplay', 'nom' => 'AirPlay', 'depuis' => time() - $age); };
$voir = function ($etat) use ($eq) { $eq->rafraichir(false, false, $etat); return array($eq->infos['recepteur'], $eq->infos['origine'], $eq->infos['statut']); };
$enPause = $pause; $enPause['state'] = 4;
verifier('Application en lecture, aucun récepteur choisi', array('Apple Music (appli)', 'Flux externe', 'Lecture'), $voir($pause));
$choisir(1);
verifier('AirPlay choisi, pause en cours : la tuile l\'attend déjà, l\'application n\'est plus que l\'origine', array('AirPlay', 'Apple Music', 'Lecture'), $voir($pause));
$choisir(600);
verifier('Application en pause depuis dix minutes : toujours AirPlay', array('AirPlay', 'Apple Music', 'Pause'), $voir($enPause));
verifier('Le téléphone lance AirPlay', array('AirPlay', 'Flux externe', 'Lecture'), $voir($lire('airplay')));
$choisir(600);
verifier('L\'application rejoue : la tuile la montre et oublie AirPlay', array(array('Apple Music (appli)', 'Flux externe', 'Lecture'), null), array($voir($pause), $eq->memo['recepteurMode']));
verifier('Puis en pause : elle reste sur la tuile', array('Apple Music (appli)', 'Flux externe', 'Pause'), $voir($enPause));
$choisir(2000);
verifier('Attente limitée', array('Apple Music (appli)', 'Flux externe', 'Pause'), $voir($enPause));
$eq->memo['recepteurMode'] = array('cle' => 'appli:com.apple.android.music', 'nom' => 'Apple Music (appli)', 'depuis' => time());
verifier('Application ouverte par Jeedom : inchangé', array('Apple Music (appli)', 'Flux externe', 'Pause'), $voir($enPause));
// AirPlay choisi dans Jeedom, puis mis en pause ou déconnecté : la tuile revient au titre du lecteur et à ses boutons ; AirPlay revient avec le téléphone
$choisir(1); $retour = $lire('airplay_pause');
verifier('AirPlay choisi, en attente : la tuile l\'attend, même si le lecteur est à l\'arrêt', 'AirPlay', $voir($retour)[0]);
verifier('AirPlay joue', array('AirPlay', 'Titre AirPlay'), array($voir($lire('airplay'))[0], $eq->infos['titre']));
verifier('AirPlay en pause : titre du lecteur, sans récepteur', array('', 'Ancien titre'), array($voir($retour)[0], $eq->infos['titre']));
verifier('Le téléphone relance : AirPlay revient ; puis pause : le lecteur aussi', array('AirPlay', ''), array($voir($lire('airplay'))[0], $voir($retour)[0]));
$reconnecte = $lire('airplay'); $reconnecte['state'] = 4;
verifier('Téléphone reconnecté sans relancer : son titre en pause s\'affiche de nouveau, avec AirPlay', array('AirPlay', 'Flux externe', 'Pause', 'Titre AirPlay'), array_merge($voir($reconnecte), array($eq->infos['titre'])));
verifier('Puis déconnecté : le titre du lecteur revient', '', $voir($retour)[0]);
$encours = $retour; $encours['state'] = 3; $eq->memo['recepteurMode']['depuis'] -= 20;
verifier('Titre du lecteur relancé depuis la tuile : il joue, AirPlay est oublié', array('', 'Lecture', null), array($voir($encours)[0], $eq->infos['statut'], $eq->memo['recepteurMode']));
$choisir(1); $voir($lire('airplay')); $voir($retour); $choisir(0);
verifier('AirPlay choisi de nouveau : la tuile l\'attend de nouveau', 'AirPlay', $voir($retour)[0]);
$choisir(1); $voir($lire('airplay'));
verifier('AirPlay s\'arrête sur une application en pause : la tuile montre l\'application', 'Apple Music (appli)', $voir($enPause)[0]);
$eq->memo['recepteurMode'] = null;

// Reprise après une pause. Faux lecteur : playOrPause arrête l'application sans jamais la relancer, et l'état annoncé reste « lecture » (relevé) ;
// $mode : « même » : choisir le titre en pause le relance ; « détour » : il faut choisir un autre titre ; « sourd » : rien ne la relance ; « franc » : pause annoncée et bascule normale
class lecteurAppli extends eversoloApi {
	public $mode; public $rang = 1; public $ms = 60000; public $joue = false; public $ordres = array(); public $titres = array('A', 'B', 'C');
	public function __construct($mode) { $this->mode = $mode; }
	public function requete($chemin, $p = array()) {
		$nom = basename($chemin);
		if ($nom === 'getState') {
			$this->ms += $this->joue ? 400 : 0;
			return array('state' => $this->mode === 'franc' && !$this->joue ? 4 : 3, 'playType' => 8, 'position' => $this->ms, 'everSoloPlayInfo' => array('everSoloPlayAudioInfo' => array('songName' => $this->titres[$this->rang], 'artistName' => 'X')));
		}
		if ($nom === 'getPlayQueue') {
			$l = array(); foreach ($this->titres as $n => $t) { $l[] = array('id' => 100 + $n, 'type' => 3, 'title' => $t, 'artist' => 'X', 'sourceType' => 48, 'trackId' => 'P' . $n); }
			return array('total' => count($l), 'array' => array_slice($l, $p['start'], $p['count']));
		}
		$this->ordres[] = $nom . (isset($p['musicId']) ? ' ' . $p['musicId'] . ' ' . $p['queueId'] : (isset($p['time']) ? ' ' . $p['time'] : ''));
		if ($nom === 'playOrPause') { $this->joue = $this->mode === 'franc' ? !$this->joue : false; }
		if ($nom === 'seekTo') { $this->ms = $p['time']; }
		if ($nom === 'playMusic' && $this->mode !== 'sourd' && ($this->mode === 'même' || $p['musicId'] - 100 !== $this->rang)) { $this->rang = $p['musicId'] - 100; $this->ms = 0; $this->joue = true; }
		return array('status' => 200);
	}
}
eversoloAppli::$pause = 0;
$l = new lecteurAppli('même'); $l->lirePisteFile(2);
verifier('Titre choisi dans « À suivre » : même demande que l\'appli Eversolo', array('playMusic 102 P2'), $l->ordres);
$file = eversoloApi::normaliserFileAttente(array('array' => array(array('id' => -5, 'title' => 'T', 'artist' => 'X', 'duration' => 0, 'albumArt' => 'https://is1-ssl.mzstatic.com/image/thumb/Music122/a/630x630bb.jpg', 'sourceType' => 48, 'databaseId' => 0))));
verifier('« À suivre » d\'une application : titre, pochette, sans durée', array('T', 'X', 0, 'https://is1-ssl.mzstatic.com/image/thumb/Music122/a/630x630bb.jpg', 0), array($file[0]['titre'], $file[0]['artiste'], $file[0]['duree'], $file[0]['pochette'], $file[0]['idBiblio']));
$reprise = function ($mode, $rang = 1, $ms = 60000) { $l = new lecteurAppli($mode); $l->rang = $rang; $l->ms = $ms; $r = eversoloAppli::reprendre($l, $l->getEtat()); return array($r, $l->titres[$l->rang], intval($l->ms / 1000), $l->ordres); };
verifier('Reprise : le même titre repart, puis revient à l\'endroit de la pause', array(true, 'B', 60, array('playMusic 101 P1', 'seekTo 60000')), $reprise('même'));
verifier('Reprise au début du titre : pas de déplacement', array(true, 'B', 0, array('playMusic 101 P1')), $reprise('même', 1, 2000));
verifier('Reprise par un détour : le titre d\'avant, puis le bon', array(true, 'B', 60, array('playMusic 101 P1', 'playMusic 100 P0', 'playMusic 101 P1', 'seekTo 60000')), $reprise('détour'));
verifier('Reprise du premier titre par un détour : le deuxième sert de relais', array(true, 'A', 60, array('playMusic 100 P0', 'playMusic 101 P1', 'playMusic 100 P0', 'seekTo 60000')), $reprise('détour', 0));
verifier('Application sourde : échec annoncé', false, $reprise('sourd')[0]);
verifier('Pause annoncée par le lecteur : la bascule suffit', array(true, 'B', 60, array('playOrPause')), $reprise('franc'));
// Pochette d'un titre Bluetooth : catalogue de Deezer simulé, option « Pochette et durée en Bluetooth »
/** Équipement qui compte les recherches lancées au lieu de démarrer un processus */
class eversoloBluetooth extends eversoloAilleurs {
	public $conf = array('affichage' => 'template', 'pochetteBluetooth' => 'oui'); public $lances = array();
	public function getConfiguration($k = '', $d = '') { return $this->conf[$k] ?? ($k === '' ? array() : $d); }
	protected function lancerPochetteBluetooth($empreinte) { $this->lances[] = $empreinte; }
}
$image = function ($n) { return 'https://cdn-images.dzcdn.net/images/cover/' . str_repeat($n, 32) . '/500x500-000000-80-0-0.jpg'; };
$pochette = function ($t, $a, $d) { return eversoloRecherche::titreParNom($t, $a, $d)['image']; };
$piste = function ($titre, $artiste, $album, $n, $masquee = false, $duree = 240) use ($image) { return array('title' => $titre, 'duration' => $duree, 'artist' => array('name' => $artiste), 'md5_image' => str_repeat($n, 32), 'album' => array('title' => $album, 'cover_big' => $masquee ? null : $image($n))); };
$catalogue = function ($objet, $texte, array $resultats) { cache::$v['eversolo::catalogue::' . sha1('https://api.deezer.com/search/' . $objet . '?limit=25&q=' . rawurlencode($texte))] = array('data' => $resultats); };
$catalogue('track', 'titre bluetooth Artiste Bluetooth', array($piste('Titre Bluetooth (Live)', 'Artiste Bluetooth', 'Album Bluetooth', '1'), $piste('Titre Bluetooth', 'Un autre', 'Album Bluetooth', '2'), $piste('Titre Bluetooth', 'Artiste Bluetooth', 'Compilation', '3'), $piste('Titre Bluetooth', 'Artiste Bluetooth', 'Album Bluetooth', '4')));
verifier('Pochette : bon titre, bon artiste, album annoncé d\'abord', $image('4'), $pochette('Titre Bluetooth', 'Artiste Bluetooth', 'Album Bluetooth'));
verifier('Pochette : album inconnu, premier disque du même titre', $image('3'), $pochette('Titre Bluetooth', 'Artiste Bluetooth', ''));
verifier('Pochette : enregistrement en concert reconnu', $image('1'), $pochette('Titre Bluetooth (Live)', 'Artiste Bluetooth', ''));
$catalogue('track', 'chanson Duo', array($piste('Chanson', 'Duo', 'Disque', '5', true)));
verifier('Pochette : invités et version après un tiret ignorés, image retrouvée par son empreinte', $image('5'), $pochette('Chanson - Remastered 2011', 'Duo feat. Invité', 'Disque (Deluxe Edition)'));
$catalogue('track', 'inconnu Duo', array($piste('Autre chose', 'Duo', 'Disque', '6')));
$catalogue('album', 'disque Duo', array(array('title' => 'Disque live', 'artist' => array('name' => 'Duo'), 'cover_big' => $image('7')), array('title' => 'Disque', 'artist' => array('name' => 'Duo'), 'cover_big' => $image('8'))));
verifier('Pochette : titre absent, album trouvé ; rien ne correspond : pas d\'image', array($image('8'), ''), array($pochette('Inconnu', 'Duo', 'Disque'), $pochette('Inconnu', 'Duo', '')));
verifier('Pochette : image d\'un autre hôte refusée', '', (function () use ($catalogue, $pochette) { $catalogue('track', 'piege Duo', array(array('title' => 'Piège', 'artist' => array('name' => 'Duo'), 'album' => array('title' => 'X', 'cover_big' => 'https://exemple.fr/a.jpg')))); return $pochette('Piège', 'Duo', ''); })());

// Durée : celle du bon album ; sinon seulement si les disques du catalogue sont d'accord
$duree = function (array $pistes, $album) use ($catalogue, $piste) { $catalogue('track', 'duree Duo', array_map(function ($p) use ($piste) { return $piste('Durée', 'Duo', $p[0], '9', false, $p[1]); }, $pistes)); return eversoloRecherche::titreParNom('Durée', 'Duo', $album)['duree']; };
verifier('Durée : bon album, puis disques d\'accord, puis pas d\'accord, puis inconnue', array(200, 251, 0, 0), array($duree(array(array('A', 300), array('B', 200)), 'B'), $duree(array(array('A', 251), array('B', 252), array('C', 400)), 'Z'), $duree(array(array('A', 251), array('B', 300), array('C', 400)), ''), $duree(array(array('A', 0)), 'A')));

$b = new eversoloBluetooth();
$suivre = function ($nom = 'bluetooth') use ($b, $lire) { $b->rafraichir(false, false, $lire($nom)); return array($b->infos['pochette'], count($b->lances)); };
verifier('Option sur Oui : un nouveau titre lance une seule recherche', array(array('', 1), array('', 1)), array($suivre(), $suivre()));
$b->chercherPochetteBluetooth($b->lances[0]);
verifier('Pochette trouvée : affichée au relevé suivant, sans autre recherche', array($image('4'), 1), $suivre());
verifier('Pochette trouvée : gardée à un seul endroit', array(1, 0), array(count(eversolo::pochettesTrouvees()), count(array_filter(array_keys(cache::$v), function ($k) { return strpos($k, eversolo::POCHETTE_CACHE) === 0; }))));
$temps = function ($s) use ($b, $lire) { $e = $lire('bluetooth'); $e['position'] = $e['everSoloPlayInfo']['currentPosition'] = $s * 1000; $b->rafraichir(false, false, $e); return array($b->infos['position'], $b->infos['duree']); };
verifier('Temps : position du lecteur, durée de Deezer ; un peu dépassée : barre pleine ; bien dépassée : inconnue', array(array(196, 240), array(245, 245), array(300, 0)), array($temps(196), $temps(245), $temps(300)));
verifier('Mémoire : ni nom de téléphone, ni adresse Bluetooth', false, strpos(json_encode(cache::$v), 'Telephone') !== false || strpos(json_encode(cache::$v), '001122334455') !== false);
// Paroles d'un titre Bluetooth : cache LRCLIB rempli ici, paroles inventées
eversoloParoles::$dossierTest = sys_get_temp_dir() . '/evs-paroles-bt-' . getmypid(); @mkdir(eversoloParoles::$dossierTest);
$lrc = "[00:01.00] Première ligne\n[00:05.00] Deuxième ligne";
$garder = function ($duree, $lrc, $texte) { file_put_contents(eversoloParoles::$dossierTest . '/' . eversoloParoles::cle('Artiste Bluetooth', 'Titre Bluetooth', $duree, 'Album Bluetooth') . '.json', json_encode(array('t' => time(), 'etat' => 'trouve', 'lrc' => $lrc, 'texte' => $texte))); };
$lues = function () use ($b) { $r = $b->parolesLrclib(); return array($r['etat'], $r['synchro'], $r['mode'] ?? '', array_column($r['lignes'], 0), array_column($r['lignes'], 1), !empty($r['attend']), ($r['note'] ?? '') !== ''); };
$temps(196); verifier('Paroles Bluetooth : option LRCLIB sur Non : bouton caché, rien n\'est cherché', array(0, 'inactif'), array($b->infos['paroles_dispo'], $lues()[0]));
$b->conf['parolesLrclib'] = 'oui'; $temps(196); $garder(240, $lrc, 'Autre');
verifier('Paroles Bluetooth : bouton visible, durée connue : synchronisées', array(1, array('trouve', true, 'ligne', array(1000, 5000), array('Première ligne', 'Deuxième ligne'), false, false)), array($b->infos['paroles_dispo'], $lues()));
$temps(300); $garder(0, $lrc, "Première ligne\n\nDeuxième ligne");
verifier('Paroles Bluetooth : durée inconnue, version reconnue : synchronisées, relues si la durée arrive', array('trouve', true, 'ligne', array(1000, 5000), array('Première ligne', 'Deuxième ligne'), true, false), $lues());
$garder(0, '', "Première ligne\n\nDeuxième ligne");
verifier('Paroles Bluetooth : version inconnue : texte seul, avec l\'explication', array('trouve', false, 'texte', array(-1, -1, -1), array('Première ligne', '', 'Deuxième ligne'), true, true), $lues());
$b->conf['pochetteBluetooth'] = 'non'; $temps(196); verifier('Paroles Bluetooth : sans la recherche de la durée, rien à attendre', array(false, true), array_slice($lues(), 5));
array_map('unlink', glob(eversoloParoles::$dossierTest . '/*.json')); rmdir(eversoloParoles::$dossierTest); eversoloParoles::$dossierTest = null;
unset($b->conf['parolesLrclib']);
$b->conf['pochetteBluetooth'] = 'non';
verifier('Option sur Non : image Bluetooth, pas de durée, rien n\'est cherché', array('', 1, 0), array_merge($suivre(), array($b->infos['duree'])));
$b->conf = array('affichage' => 'standard', 'pochetteBluetooth' => 'oui');
verifier('Standard Jeedom : rien n\'est cherché', array('', 1), $suivre());
$b->conf = array('affichage' => 'template', 'pochetteBluetooth' => 'oui');
verifier('AirPlay : la recherche ne concerne que le Bluetooth', 1, $suivre('airplay')[1]);
$sans = $lire('bluetooth'); $sans['everSoloPlayInfo']['everSoloPlayAudioInfo']['artistName'] = $sans['everSoloPlayInfo']['everSoloBtInInfo']['audioArtist'] = '';
$b->rafraichir(false, false, $sans); verifier('Titre sans artiste : rien n\'est cherché', 1, count($b->lances));
$autre = $lire('bluetooth'); $autre['everSoloPlayInfo']['everSoloPlayAudioInfo'] = array('songName' => 'Inconnu', 'artistName' => 'Duo', 'albumName' => ''); $autre['everSoloPlayInfo']['everSoloBtInInfo'] = array();
$b->rafraichir(false, false, $autre); $b->chercherPochetteBluetooth($b->lances[1]); $b->rafraichir(false, false, $autre);
verifier('Titre absent du catalogue : image Bluetooth, une seule recherche', array('', 2), array($b->infos['pochette'], count($b->lances)));
verifier('Recherche sans titre en attente : rien', '', $b->chercherPochetteBluetooth(str_repeat('a', 40)));
echo "$ok réussis, $ko échec(s)\n";
exit($ko > 0 ? 1 : 0);
