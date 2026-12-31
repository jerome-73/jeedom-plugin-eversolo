<?php
// Tests du client API sans Jeedom : php tests/test_api.php (avec le simulateur lancé sur 127.0.0.1:9529)
require_once __DIR__ . '/../core/class/eversoloApi.class.php';
require_once __DIR__ . '/../core/class/eversoloReglages.class.php';

$echecs = 0;
// Compare strictement attendu et obtenu, affiche OK/ECHEC et compte les échecs dans $echecs
function verifier($libelle, $attendu, $obtenu) {
	global $echecs;
	if ($attendu === $obtenu) {
		echo "OK    $libelle\n";
	} else {
		$echecs++;
		echo "ECHEC $libelle : attendu " . var_export($attendu, true) . ', obtenu ' . var_export($obtenu, true) . "\n";
	}
}
// Lit une réponse réelle du lecteur enregistrée dans tests/fixtures/ (tableau décodé)
function fixture($nom) {
	return json_decode(file_get_contents(__DIR__ . '/fixtures/' . $nom), true);
}

// Validation des adresses
verifier('IP valide', true, eversoloApi::hoteValide('192.168.1.50'));
verifier('Nom valide', true, eversoloApi::hoteValide('eversolo.local'));
verifier('URL refusée', false, eversoloApi::hoteValide('http://192.168.1.50'));
verifier('Chemin refusé', false, eversoloApi::hoteValide('192.168.1.50/x'));
verifier('Injection refusée', false, eversoloApi::hoteValide('1.2.3.4;rm'));
verifier('Vide refusé', false, eversoloApi::hoteValide(''));

$api = new eversoloApi('127.0.0.1', 9529, 2);

// Lecteur interne
$e = $api->normaliserEtat(fixture('getState_interne.json'));
verifier('Interne statut', 'Lecture', $e['statut']);
verifier('Interne titre', 'Titre interne', $e['titre']);
verifier('Interne pochette par id', 'http://127.0.0.1:9529/ZidooMusicControl/v2/getImage?id=1234&target=16', $e['pochette']);
verifier('Interne volume %', 45, $e['volume']);
verifier('Interne muet', false, $e['muet']);

verifier('Interne caractéristiques', 'FLAC · 24 bits · 44,1 kHz · 1,53 Mb/s', $e['caracteristiques']);
verifier('Interne origine', 'Bibliothèque', $e['origine']);
verifier('Interne lecture locale', true, $e['local']);
verifier('Interne position (s)', 61, $e['position']);
verifier('Interne durée (s)', 245, $e['duree']);

// Service de streaming (Qobuz)
$e = $api->normaliserEtat(fixture('getState_qobuz.json'));
verifier('Qobuz origine', 'Qobuz', $e['origine']);
verifier('Qobuz pas en local', false, $e['local']);
verifier('Qobuz grande pochette', 'https://exemple.test/grande.jpg', $e['pochette']);
verifier('Qobuz débit à 0 ignoré', 'FLAC · 24 bits · 96 kHz', $e['caracteristiques']);

// Caractéristiques en nombres (Hz, bit/s)
verifier('Caractéristiques numériques', 'DSF · 1 bits · 2822,4 kHz · 5,64 Mb/s', eversoloApi::caracteristiques(array('extension' => 'dsf', 'bits' => 1, 'SampleRate' => 2822400, 'bitrate' => 5644800)));
verifier('Caractéristiques vides', '', eversoloApi::caracteristiques(array()));

// File d'attente : les morceaux après celui en cours, durées en secondes
$f = eversoloApi::normaliserFileAttente(fixture('getPlayQueue.json'), 'Titre interne');
verifier('File : 2 morceaux à suivre', 2, count($f));
verifier('File : premier à suivre', 'Piste 3', $f[0]['titre']);
verifier('File : durée en s', 185, $f[0]['duree']);
verifier('File sans titre en cours : tout', 4, count(eversoloApi::normaliserFileAttente(fixture('getPlayQueue.json'), '')));

// Albums de l'artiste : même artiste, sans l'album en cours, plus récent d'abord
$al = eversoloApi::normaliserAlbums(fixture('searchAlbum.json'), 'Artiste interne', 'Album interne');
verifier('Albums : 2 autres albums', 2, count($al));
verifier('Albums : plus récent d\'abord', 'Album récent', $al[0]['nom']);
verifier('Albums : pistes', 12, $al[1]['pistes']);

// Flux externe
$e = $api->normaliserEtat(fixture('getState_externe.json'));
verifier('Externe statut', 'Pause', $e['statut']);
verifier('Externe artiste', 'Artiste AirPlay', $e['artiste']);
verifier('Externe pochette relative', 'http://127.0.0.1:9529/ZidooMusicControl/v2/getImage?path=abc', $e['pochette']);
verifier('Externe volume % (30/60)', 50, $e['volume']);
verifier('Externe muet', true, $e['muet']);

// Réponse vide ou inattendue
$e = $api->normaliserEtat(array());
verifier('Etat vide statut', 'Inconnu', $e['statut']);
verifier('Etat vide volume', 0, $e['volume']);

// Entrées et sorties
$es = eversoloApi::normaliserEntreesSorties(fixture('getInputAndOutputList.json'));
verifier('Nombre entrées', 3, count($es['entrees']));
verifier('Entrée active', 'Bluetooth', $es['entree']);
verifier('Sorties activées seulement', 2, count($es['sorties']));
verifier('Sortie active (index parmi activées)', 'RCA', $es['sortie']);
verifier('Index sortie RCA', 1, $es['sorties'][1]['index']);

// Touches
try {
	$api->envoyerTouche('Key.Inexistante');
	verifier('Touche hors liste refusée', true, false);
} catch (Exception $ex) {
	verifier('Touche hors liste refusée', true, true);
}

// Appels réseau vers le simulateur
try {
	$m = $api->getModele();
	verifier('Réseau getModel', 'DMP-A10', $m['model']);
	$r = $api->setVolume(25);
	verifier('Réseau setVolume', '/ZidooMusicControl/v2/setDevicesVolume?volume=25', $r['recu']);
	$r = $api->setEntree(1, 'BT');
	verifier('Réseau setEntree', '/ZidooMusicControl/v2/setInputList?tag=BT&index=1', $r['recu']);
	$r = $api->lecture();
	verifier('Réseau lecture', '/ZidooControlCenter/RemoteControl/sendkey?key=Key.MediaPlay', $r['recu']);
	$q = $api->getFileAttente();
	verifier('Réseau getPlayQueue', 4, count($q['array']));
	$q = $api->rechercherAlbums('Artiste interne');
	verifier('Réseau searchAlbum', 4, count($q['array']));
} catch (Exception $ex) {
	verifier('Réseau (simulateur lancé ?)', true, $ex->getMessage());
}

// Statut d'erreur dans le JSON malgré HTTP 200
try {
	$api->requete('/ZidooMusicControl/v2/commandeInconnue');
	verifier('Statut JSON 405 lève une erreur', true, false);
} catch (Exception $ex) {
	verifier('Statut JSON 405 lève une erreur', 405, $ex->getCode());
}

// Pochette relayée par Jeedom : image du lecteur acceptée, type déduit des octets ; autre hôte refusé
try {
	$image = $api->lireImage($api->getUrlBase() . '/ZidooMusicControl/v2/getImage?id=12&target=16');
	verifier('Pochette type PNG', 'image/png', $image['type']);
} catch (Exception $ex) {
	verifier('Pochette lue', true, $ex->getMessage());
}
try {
	$api->lireImage('http://exemple.com/image.jpg');
	verifier('Pochette hors lecteur refusée', true, false);
} catch (Exception $ex) {
	verifier('Pochette hors lecteur refusée', true, true);
}

// Extinction par setPowerOption
try {
	$r = $api->eteindre();
	verifier('Extinction setPowerOption', true, strpos($r['recu'], 'setPowerOption?tag=poweroff') !== false);
} catch (Exception $ex) {
	verifier('Extinction', true, $ex->getMessage());
}

// Réveil réseau : MAC contrôlée, paquets envoyés
try {
	eversoloApi::reveilReseau('12:34');
	verifier('MAC invalide refusée', true, false);
} catch (Exception $ex) {
	verifier('MAC invalide refusée', true, true);
}
verifier('Réveil réseau envoyé', true, eversoloApi::reveilReseau('00:11:22:33:44:55', '127.0.0.1') > 0);

// Informations tirées du getState réel d'un DMP-A10 (Qobuz)
$e = $api->normaliserEtat(fixture('getState_dmpa10_qobuz_reel.json'));
verifier('Réel : volume en dB', -44.0, $e['volumeDb']);
verifier('Réel : MAC (anonymisée)', '00:11:22:33:44:55', $e['mac']);
verifier('Réel : déplacement possible', true, $e['avancePossible']);
verifier('Réel : file d\'attente', true, $e['fileAttente']);
verifier('Réel : mode d\'écran normal', 'pochette', $e['modeEcran']);
verifier('Réel : DSP présent et inactif', false, $e['dsp']);
verifier('Réel : caisson présent et inactif', false, $e['caisson']);
verifier('Réel : sortie du DAC', 'PCM 768 kHz', $e['sortieDac']);
verifier('Réel : logo du service servi par le lecteur', 'http://127.0.0.1:9529/SystemSettings/getItemSettingIcon?iconName=play_logo4@3x.png', $e['iconeService']);
$e = $api->normaliserEtat(array('vuDisplayMode' => 1, 'volumeData' => array('display' => '0 dB')));
verifier('Mode d\'écran VU-mètres', 'vu', $e['modeEcran']);
verifier('Volume 0 dB', 0.0, $e['volumeDb']);
verifier('Sans réglage DSP : null', null, $e['dsp']);
verifier('Sans dB affiché : null', null, $api->normaliserEtat(array())['volumeDb']);
verifier('Sortie DSD en MHz', 'DSD 11,29 MHz', eversoloApi::sortieDac(array('outPutDecodec' => 'dsd', 'outPutSampleRate' => 11289600)));
verifier('MAC nulle refusée', false, eversoloApi::macValide('00:00:00:00:00:00'));
verifier('MAC mal formée refusée', false, eversoloApi::macValide('00:11:22:33:44'));

// Services de streaming : installés, applis Eversolo, non installés ; sans getApps, d'après appStatus
$groupes = eversoloApi::classerServices(fixture('getStreamMediaAppList_dmpa10_reel.json'), fixture('getApps_dmpa10_reel.json'));
$sv = array_merge($groupes['installes'], $groupes['eversolo']);
verifier('Services : 3 installés puis 3 applis Eversolo', array('com.amazon.mp3', 'com.apple.android.music', 'com.qobuz.music', 'com.eversolo.eversolocd', 'com.eversolo.listen.app', 'com.eversolo.mycollection.app'), array_column($sv, 'paquet'));
verifier('Services : logo du catalogue', 'http://music.eversolo.com/dmp/icon/app_qobuzbt.png', $sv[2]['icone']);
verifier('Services : Qobuz à mettre à jour (appStatus 2)', array(false, false, true), array_column(array_slice($sv, 0, 3), 'maj'));
verifier('Services : 11 non installés', 11, count($groupes['nonInstalles']));
verifier('Services : non installés jamais « mise à jour »', array(), array_filter(array_column($groupes['nonInstalles'], 'maj')));
verifier('Services : applis système exclues', array(), array_values(array_intersect(array('com.eversolo.eq', 'com.android.chrome', 'com.eversolo.setting'), array_column(array_merge($groupes['installes'], $groupes['eversolo'], $groupes['nonInstalles']), 'paquet'))));
verifier('Services sans getApps : appStatus, sans applis Eversolo', 3, count(array_merge(...array_values(array_intersect_key(eversoloApi::classerServices(fixture('getStreamMediaAppList_dmpa10_reel.json'), null), array('installes' => 1, 'eversolo' => 1))))));
verifier('Icône RadioDroid (la sienne)', 'evs-svc-radiodroid', eversoloApi::symboleService('net.programmierecke.radiodroid2'));
verifier('Nom d\'appli valide', true, eversoloApi::paquetValide('com.qobuz.music'));
// Icônes du plugin pour les services pris en charge (sprite eversolo-services.svg)
verifier('Icône service Qobuz (appli)', 'evs-svc-qobuz', eversoloApi::symboleService('com.qobuz.music'));
verifier('Icône service Apple Music (appli)', 'evs-svc-applemusic', eversoloApi::symboleService('com.apple.android.music'));
verifier('Icône service Amazon Music (appli)', 'evs-svc-amazonmusic', eversoloApi::symboleService('com.amazon.mp3'));
verifier('Icône service Spotify (sprite, 0.1.14)', 'evs-svc-spotify', eversoloApi::symboleService('com.spotify.music'));
verifier('Icône service inconnu : vide', '', eversoloApi::symboleService('com.exemple.inconnu'));
verifier('Icône service d\'après l\'origine', 'evs-svc-qobuz', eversoloApi::symboleService('', 'Qobuz'));
verifier('Icône service : origine sans icône', '', eversoloApi::symboleService('', 'Bibliothèque'));
$sprite = file_get_contents(__DIR__ . '/../core/template/eversolo-services.svg');
foreach (eversoloApi::ICONES_SERVICES as $paquet => $symbole) {
	verifier('Symbole présent dans le sprite : ' . $symbole, true, strpos($sprite, 'id="' . $symbole . '"') !== false);
}
verifier('Nom d\'appli avec injection refusé', false, eversoloApi::paquetValide('com.x;rm'));
verifier('Nom d\'appli avec chemin refusé', false, eversoloApi::paquetValide('../etc/passwd'));

// Images Internet : seulement les hôtes autorisés, sans port ni identifiants
verifier('Image Qobuz autorisée', true, eversoloApi::imageExterneAutorisee('https://static.qobuz.com/images/covers/47/66/0060253786647_600.jpg'));
verifier('Image autre hôte refusée', false, eversoloApi::imageExterneAutorisee('https://exemple.com/a.jpg'));
verifier('Image faux sous-domaine refusée', false, eversoloApi::imageExterneAutorisee('https://static.qobuz.com.exemple.com/a.jpg'));
verifier('Image avec port refusée', false, eversoloApi::imageExterneAutorisee('https://static.qobuz.com:8080/a.jpg'));
verifier('Image avec identifiants refusée', false, eversoloApi::imageExterneAutorisee('https://x@static.qobuz.com/a.jpg'));
verifier('Image : type d\'après les premiers octets', array('image/jpeg', 'image/png', 'image/gif', 'image/webp', ''), array_map(array('eversoloApi', 'typeImage'), array("\xFF\xD8\xFF\xE0", "\x89PNG\r\n", 'GIF89a', "RIFF\x10\x00\x00\x00WEBPVP8 ", '<html>')));
if (function_exists('imagecreatetruecolor')) {
	$im = imagecreatetruecolor(800, 400);
	ob_start(); imagejpeg($im); $grande = array('type' => 'image/jpeg', 'donnees' => ob_get_clean());
	$t = getimagesizefromstring(eversoloApi::reduireImage($grande)['donnees']);
	verifier('Image : vignette de 160 pixels, proportions gardées', array(160, 80, 'image/jpeg'), array($t[0], $t[1], $t['mime']));
	verifier('Image : contenu illisible laissé tel quel', '<html>', eversoloApi::reduireImage(array('type' => 'image/png', 'donnees' => '<html>'))['donnees']);
}
// Relais par hôte et chemin séparés, sans adresse web dans le lien ; l'adresse recomposée reste limitée aux hôtes autorisés
foreach (array('https://static.qobuz.com/images/covers/47/66/0060253786647_600.jpg', 'http://music.eversolo.com/a b/é.png?v=1&x=2', 'https://img.radioparadise.com/covers/l/12_345.jpg') as $adresse) {
	$i = eversoloApi::decouperImage($adresse);
	verifier('Image relayée : adresse retrouvée ' . $adresse, $adresse, ($i['http'] ? 'http' : 'https') . '://' . $i['hote'] . $i['chemin']);
}
verifier('Image relayée : adresse illisible', array('hote' => '', 'chemin' => '', 'http' => false), eversoloApi::decouperImage('file:///etc/passwd'));
verifier('Image relayée : hôte autorisé', 'https://static.qobuz.com/a.jpg', eversoloApi::recomposerImage('static.qobuz.com', '/a.jpg', false));
verifier('Image relayée : détournements refusés', array('', '', '', '', ''), array(eversoloApi::recomposerImage('exemple.com', '/a.jpg', false), eversoloApi::recomposerImage('static.qobuz.com', '@exemple.com/a.jpg', false),
	eversoloApi::recomposerImage('static.qobuz.com', '.exemple.com/a.jpg', false), eversoloApi::recomposerImage('static.qobuz.com', ':8080/a.jpg', false), eversoloApi::recomposerImage('', '', false)));
verifier('Image file:// refusée', false, eversoloApi::imageExterneAutorisee('file:///etc/passwd'));

// File d'attente en streaming (Qobuz réel) : pochettes autorisées, repérage par trackIndex ou par titre
$f = eversoloApi::normaliserFileAttente(fixture('getPlayQueue_dmpa10_qobuz_reel.json'), 'Titre inventé 17');
verifier('File Qobuz : 2 à suivre après le titre', 2, count($f));
verifier('File Qobuz : pochette gardée', 'https://static.qobuz.com/images/covers/44/45/0884977994544_600.jpg', $f[0]['pochette']);
verifier('File Qobuz : par trackIndex', 'Titre inventé 19', eversoloApi::normaliserFileAttente(fixture('getPlayQueue_dmpa10_qobuz_reel.json'), '', 20, 1)[0]['titre']);
verifier('File Qobuz : trackIndex incohérent ignoré', 'Titre inventé 18', eversoloApi::normaliserFileAttente(fixture('getPlayQueue_dmpa10_qobuz_reel.json'), 'Titre inventé 17', 20, 2)[0]['titre']);

// Styles de l'écran et état de l'écran
$st = eversoloApi::normaliserStyles(array('data' => array(array('title' => 'Analogique'), array('name' => 'Rétro', 'index' => 3)), 'currentIndex' => 3));
verifier('Styles : index du lecteur gardé', 3, $st[1]['index']);
verifier('Styles : actif', true, $st[1]['actif']);
verifier('Écran allumé (libellé « Éteindre l\'écran »)', true, eversoloApi::ecranAllume(array('data' => array(array('tag' => 'screen', 'name' => 'Éteindre l\'écran')))));
verifier('Écran inconnu', null, eversoloApi::ecranAllume(array('data' => array(array('tag' => 'reboot')))));

// Nouveaux appels vers le simulateur
try {
	$r = $api->allerA(61);
	verifier('Réseau seekTo en ms', '/ZidooMusicControl/v2/seekTo?time=61000', $r['recu']);
	$r = $api->setEcran(false);
	verifier('Réseau écran éteint', '/ZidooControlCenter/RemoteControl/sendkey?key=Key.Screen.OFF', $r['recu']);
	$r = $api->afficherVisualisation(true);
	verifier('Réseau spectre', '/ZidooMusicControl/v2/changVUDisplay?openType=1', $r['recu']);
	$r = $api->setStyleVu(2);
	verifier('Réseau style VU', '/SystemSettings/displaySettings/setVUMode?index=2', $r['recu']);
	$r = $api->ouvrirService('com.qobuz.music');
	verifier('Réseau ouverture Qobuz', '/ZidooControlCenter/Apps/openApp?packageName=com.qobuz.music', $r['recu']);
	$c = $api->getCatalogueServices();
	verifier('Réseau catalogue des services', 14, count($c['data']));
	$a = $api->getApplications();
	verifier('Réseau applications installées', 14, count($a['apps']));
	verifier('Réseau styles VU', 3, count(eversoloApi::normaliserStyles($api->getStylesVu())));
} catch (Exception $ex) {
	verifier('Réseau 0.1.6 (simulateur lancé ?)', true, $ex->getMessage());
}

// Mode de lecture, redémarrage, retour à la pochette
verifier('Mode de lecture lu (Qobuz réel : loopModel 3)', 3, $api->normaliserEtat(fixture('getState_dmpa10_qobuz_reel.json'))['modeLecture']);
verifier('Mode de lecture absent : null', null, $api->normaliserEtat(array('state' => 3))['modeLecture']);
verifier('Mode de lecture inconnu : null', null, $api->normaliserEtat(array('state' => 3, 'loopModel' => 99))['modeLecture']);
// Écran lu dans everSoloPlayInfo.isVuMode (le choix de l'écran est testé par tests/simulateur/test_ecran.php)
verifier('isVuMode vrai sans vuDisplayMode/spDisplayMode : visualisation', 'visu', $api->normaliserEtat(array('everSoloPlayInfo' => array('isVuMode' => true)))['modeEcran']);
// Relevé (DMP-A10 v1.6.15) : vuDisplayMode/spDisplayMode exacts, isVuMode et isOpenApp figés
$ecrans = array(
	array(-1, -1, 'accueil', 'menu'), array(0, 0, 'pochette', 'pochette'), array(1, 0, 'vu', 'infos'),
	array(2, 0, 'vu', 'zoom'), array(0, 1, 'spectre', 'infos'), array(0, 2, 'spectre', 'zoom'),
);
foreach ($ecrans as $c) {
	foreach (array(true, false) as $fige) {
		$e = $api->normaliserEtat(array('vuDisplayMode' => $c[0], 'spDisplayMode' => $c[1], 'everSoloPlayInfo' => array('isVuMode' => $fige, 'isOpenApp' => $fige)));
		verifier('Écran ' . $c[0] . '/' . $c[1] . ' (isVuMode ' . var_export($fige, true) . ') : ' . $c[2] . ', ' . $c[3], $c[2] . ' ' . $c[3], $e['modeEcran'] . ' ' . $e['positionEcran']);
	}
}
// Playlists de l'appareil (relevé : getSongLists)
$pl = eversoloApi::normaliserPlaylists(array(
	array('count' => 4, 'obj' => array('id' => 2, 'name' => 'classique', 'm3uMusicSize' => 4, 'randomCoverIndex' => 3)),
	array('count' => 16, 'obj' => array('id' => 8, 'name' => 'Bad brains ', 'm3uMusicSize' => 16, 'randomCoverIndex' => 1)),
	array('count' => 1, 'obj' => array('id' => 3, 'name' => 'clair obscure', 'randomCoverIndex' => 5)),
	array('obj' => array('name' => 'sans id')), 'pas un tableau',
));
verifier('Playlists : 3 valides, triées par nom', 'Bad brains|clair obscure|classique', implode('|', array_column($pl, 'nom')));
verifier('Playlists : nombre de morceaux', 16, $pl[0]['morceaux']);
verifier('Playlists : couverture = randomCoverIndex', 3, $pl[2]['couverture']);
verifier('Playlists : couverture hors liste ramenée à 0', 0, $pl[1]['couverture']);
verifier('Sans vuDisplayMode/spDisplayMode : pas de position', null, $api->normaliserEtat(array('everSoloPlayInfo' => array('isVuMode' => false)))['positionEcran']);
verifier('Valeurs brutes de l\'écran', 'isVuMode=true vuDisplayMode=0 spDisplayMode=absent isOpenApp=absent', $api->normaliserEtat(array('everSoloPlayInfo' => array('isVuMode' => true), 'vuDisplayMode' => 0))['ecranBrut']);
try {
	$api->setModeLecture(7);
	verifier('Mode de lecture 7 refusé', true, false);
} catch (Exception $ex) {
	verifier('Mode de lecture 7 refusé', true, strpos($ex->getMessage(), 'inconnu') !== false);
}
try {
	$r = $api->setModeLecture(2);
	verifier('Réseau mode de lecture', '/ZidooMusicControl/v2/setLoopMode?loop=2', $r['recu']);
	$r = $api->redemarrer();
	verifier('Réseau redémarrage', '/ZidooMusicControl/v2/setPowerOption?tag=reboot', $r['recu']);
} catch (Exception $ex) {
	verifier('Réseau 0.1.7 (simulateur lancé ?)', true, $ex->getMessage());
}

// Lecteur injoignable : erreur rapide
$debut = microtime(true);
try {
	(new eversoloApi('127.0.0.1', 9, 1))->getEtat();
	verifier('Injoignable lève une erreur', true, false);
} catch (Exception $ex) {
	verifier('Injoignable lève une erreur', true, true);
}
verifier('Injoignable en moins de 2 s', true, (microtime(true) - $debut) < 2);

// Pas des boutons + et − en pas du lecteur (DMP-A10 : 200 pas, 0,5 dB par pas)
verifier('Pas 0,5 dB = 1 pas', 1, eversoloApi::pasVolumeBrut('db', 0.5, 0.5, 200));
verifier('Pas 3 dB = 6 pas', 6, eversoloApi::pasVolumeBrut('db', 3, 0.5, 200));
verifier('Pas dB, échelle inconnue : 0,5 dB par pas', 2, eversoloApi::pasVolumeBrut('db', 1, 0, 200));
verifier('Pas 1 % sur 200 = 2 pas', 2, eversoloApi::pasVolumeBrut('pourcent', 1, 0.5, 200));
verifier('Pas 5 % sur 100 = 5 pas', 5, eversoloApi::pasVolumeBrut('pourcent', 5, 0, 100));
verifier('Pas jamais nul', 1, eversoloApi::pasVolumeBrut('pourcent', 1, 0, 50));
verifier('volumeBrut lu dans getState', 112, $api->normaliserEtat(fixture('getState_dmpa10_qobuz_reel.json'))['volumeBrut']);

// Aperçus des styles d'écran (core/template/ecrans, numéro = index du style + 1)
verifier('Aperçus des VU-mètres : 21 images', 21, count(glob(__DIR__ . '/../core/template/ecrans/vu-*.webp')));
verifier('Aperçus du spectre : 4 images', 4, count(glob(__DIR__ . '/../core/template/ecrans/spectre-*.webp')));
verifier('Aperçu du 1er style nommé vu-01', true, file_exists(__DIR__ . '/../core/template/ecrans/vu-01.webp'));

// Relevé groupé du démon : chaque lecteur a sa réponse ou son erreur, sans bloquer les autres
$debut = microtime(true);
$groupe = eversoloApi::etatsEnParallele(array('a' => $api, 'b' => new eversoloApi('127.0.0.1', 9, 1), 'c' => $api));
verifier('Parallèle : réponse du lecteur a', true, is_array($groupe['a']) && isset($groupe['a']['state']));
verifier('Parallèle : erreur du lecteur injoignable', true, $groupe['b'] instanceof Exception);
verifier('Parallèle : même état que getEtat', $api->getEtat()['state'], is_array($groupe['c']) ? $groupe['c']['state'] : null);
verifier('Parallèle : en moins de 2 s', true, (microtime(true) - $debut) < 2);

// Veille selon le menu d'alimentation, couleurs en simples libellés, rang dans la file
$alimDmpA10 = array('data' => array(array('tag' => 'poweroff'), array('tag' => 'reboot'), array('tag' => 'timeshutdown'), array('tag' => 'screen')));
verifier('Veille absente du menu du DMP-A10', '', eversoloApi::tagVeille($alimDmpA10));
verifier('Veille proposée : tag repris', 'standby', eversoloApi::tagVeille(array('data' => array(array('tag' => 'reboot'), array('tag' => 'standby')))));
verifier('Veille : tag douteux refusé', '', eversoloApi::tagVeille(array('data' => array(array('tag' => 'standby&x=1')))));
$couleurs = eversoloApi::normaliserStyles(array('data' => array('Blanc', 'Rouge'), 'currentIndex' => 1));
verifier('Couleurs en libellés : 2, la 2e active', 'Blanc|Rouge|1', $couleurs[0]['nom'] . '|' . $couleurs[1]['nom'] . '|' . ($couleurs[1]['actif'] ? 1 : 0));
$file = eversoloApi::normaliserFileAttente(fixture('getPlayQueue.json'), '', 20, 0);
$douteuse = eversoloApi::normaliserCouleurs(array('data' => array(array('index' => 0, 'title' => 'X', 'displayColor' => 'red;background:url(x)'))));
verifier('Pastille : valeur non #RRGGBB ignorée', '', $douteuse[0]['pastille']);
verifier('File : rang dans la file gardé (2e morceau = index 1)', 1, $file[0]['index']);
// Écran de la molette : réglage annoncé par getKnobSettingOption (forme relevée sur DMP-A10), sinon repli sur setKnobBrightness
$optionsMolette = array('items' => array(array('tag' => 'SettingsItemTagKnobScreenBrightness', 'currentValue' => 60, 'maxValue' => 60, 'url' => '/SystemSettings/displaySettings/setKnobScreenBrightness?index='), array('tag' => 'SettingsItemTagKnobThemeMode')));
$reglage = eversoloApi::reglageEcranMolette($optionsMolette);
verifier('Écran molette : chemin, valeur et maximum lus', '/SystemSettings/displaySettings/setKnobScreenBrightness|60|60', $reglage['chemin'] . '|' . $reglage['valeur'] . '|' . $reglage['max']);
$reglage = eversoloApi::reglageEcranMolette(array('data' => array(array('tag' => 'SettingsItemTagKnobScreenBrightness', 'currentValue' => 20, 'maxValue' => 60, 'url' => 'setKnobScreenBrightness?index='))));
verifier('Écran molette : url courte complétée', '/SystemSettings/displaySettings/setKnobScreenBrightness', $reglage['chemin']);
$reglage = eversoloApi::reglageEcranMolette(array('items' => array(array('tag' => 'SettingsItemTagKnobScreenBrightness', 'maxValue' => 60, 'url' => 'http://ailleurs/x?index='))));
verifier('Écran molette : url douteuse remplacée par le chemin connu', '/SystemSettings/displaySettings/setKnobScreenBrightness', $reglage['chemin']);
verifier('Écran molette : absent = repli', null, eversoloApi::reglageEcranMolette(array('items' => array(array('tag' => 'SettingsItemTagKnobThemeMode')))));
verifier('Écran molette : maximum nul = repli', null, eversoloApi::reglageEcranMolette(array('items' => array(array('tag' => 'SettingsItemTagKnobScreenBrightness', 'maxValue' => 0)))));
verifier('Menu de la molette sans items : inconnu', null, eversoloApi::tagsMenuMolette(array('status' => 200)));
verifier('Menu de la molette : tags lus', 'A|B', implode('|', eversoloApi::tagsMenuMolette(array('items' => array(array('tag' => 'A'), array('x' => 1), array('tag' => 'B'))))));
$douteux = eversoloApi::normaliserThemes(array('data' => array(array('index' => 0, 'title' => 'X', 'icon' => '/SystemSettings/getItemSettingIcon?iconName=../../etc/passwd'), array('index' => 1, 'title' => 'Y', 'icon' => 'http://ailleurs/a.png'))));
verifier('Thème : nom d\'image douteux ignoré', '|', $douteux[0]['icone'] . '|' . $douteux[1]['icone']);
try {
	$api->lireIconeReglage('../x.png');
	verifier('Image de réglage douteuse refusée', true, false);
} catch (Exception $ex) {
	verifier('Image de réglage douteuse refusée', 'Image de réglage refusée', $ex->getMessage());
}
try {
	verifier('Réseau luminosité écran 60/115 = 52 %', 52, $api->getLuminositeEcran());
	verifier('Réseau luminosité de l\'écran de la molette 60/60 = 100 %', 100, $api->getLuminositeMolette());
	$r = $api->setLuminositeEcran(50);
	verifier('Réseau réglage luminosité écran 50 % = 58/115', '/SystemSettings/displaySettings/setScreenBrightness?index=58', $r['recu']);
	$r = $api->setLuminositeMolette(100);
	verifier('Réseau réglage écran de la molette 100 % = 60/60', '/SystemSettings/displaySettings/setKnobScreenBrightness?index=60', $r['recu']);
	$r = $api->setLuminositeMolette(50);
	verifier('Réseau réglage écran de la molette 50 % = 30/60', '/SystemSettings/displaySettings/setKnobScreenBrightness?index=30', $r['recu']);
	$themes = eversoloApi::normaliserThemes($api->getThemesMolette());
	verifier('Réseau thèmes de la molette (DMP-A10 : 13, dont Off)', '13|Off', count($themes) . '|' . $themes[0]['nom']);
	verifier('Thème actif : Thème 2 (currentIndex 2)', 'Thème 2', $themes[2]['actif'] ? $themes[2]['nom'] : '');
	verifier('Thème : nom de l\'image du lecteur', 'setting_knob_default05.png', $themes[1]['icone']);
	$r = $api->setThemeMolette(3);
	verifier('Réseau choix du thème', '/SystemSettings/displaySettings/setKnobThemeMode?index=3', $r['recu']);
	$r = $api->lireIconeReglage('setting_knob_default05.png');
	verifier('Réseau image de thème relue chez le lecteur', true, isset($r['type']));
	verifier('Réseau menu de la molette DMP-A10 : couleur non annoncée', null, $api->getCouleursMolette());
	verifier('Réseau menu de la molette DMP-A10 : 2 réglages', 'SettingsItemTagKnobScreenBrightness|SettingsItemTagKnobThemeMode', implode('|', $api->getMenuMolette()));
	// Molette à anneau de couleur (DMP-A6) : menu qui annonce la couleur
	$couleurs = eversoloApi::normaliserCouleurs($api->getCouleursMolette(array('SettingsItemTagKnobLightColorList')));
	verifier('Réseau couleurs de la molette (DMP-A10 : 16)', 16, count($couleurs));
	verifier('Couleur active : Ivoire (currentIndex 8)', 'Ivoire', $couleurs[8]['actif'] ? $couleurs[8]['nom'] : '');
	verifier('Pastille en dégradé (deux teintes)', 'linear-gradient(135deg, #FFAAF4, #9196FF)', $couleurs[0]['pastille']);
	verifier('Pastille d\'une teinte', '#EF8307', $couleurs[9]['pastille']);
	$r = $api->setCouleurMolette(2);
	verifier('Réseau choix de la couleur', '/SystemSettings/displaySettings/setKnobLightColor?index=2', $r['recu']);
	$r = $api->lirePisteFile(1);
	verifier('Réseau lecture du 2e morceau de la file', '/ZidooMusicControl/v2/playMusic?type=0&id=-1&musicId=12&musicType=0&trackIndex=1&seekTime=-1&sort=0&isSkipPlay=0&playMode=-1', $r['recu']);
	$r = $api->mettreEnVeille('standby');
	verifier('Réseau mise en veille', '/ZidooMusicControl/v2/setPowerOption?tag=standby', $r['recu']);
} catch (Exception $ex) {
	verifier('Réseau 0.1.12 (simulateur lancé ?)', true, $ex->getMessage());
}
try {
	$api->lirePisteFile(99);
	verifier('Morceau absent de la file refusé', true, false);
} catch (Exception $ex) {
	verifier('Morceau absent de la file refusé', true, strpos($ex->getMessage(), 'absente') !== false);
}
try {
	$api->mettreEnVeille('poweroff');
	verifier('Veille : autre tag refusé', true, false);
} catch (Exception $ex) {
	verifier('Veille : autre tag refusé', true, true);
}

// Services intégrés (Streaming et Radio), configurés d'après ignoreLogin=0
$pl = eversoloApi::normaliserPlateformes(fixture('getSearchMusicPlatformList_tous_dmpa10_reel.json'), fixture('getSearchMusicPlatformList_configures_dmpa10_reel.json'));
verifier('Plateformes : 11 streaming sans la bibliothèque', 11, count($pl['streaming']));
verifier('Plateformes : podcasts à part', array('podcastsdk'), array_column($pl['podcast'], 'tag'));
verifier('Plateformes : 3 radios', array('calmradio', 'internetradio', 'lautfmsdk'), array_column($pl['radio'], 'tag'));
verifier('Plateformes : streaming configurés', array('tidal', 'qobuz', 'amazon', 'applemusicsdks'), array_values(array_column(array_filter($pl['streaming'], function ($p) { return $p['configure']; }), 'tag')));
verifier('Plateformes : Calm Radio non configurée', false, $pl['radio'][0]['configure']);
verifier('Plateformes : nom d\'icône seul gardé', 'eversolotrack10.png', $pl['streaming'][1]['icone']);
verifier('Plateformes sans réponse ignoreLogin=0 : toutes configurées', 15, count(array_filter(array_merge(...array_values(eversoloApi::normaliserPlateformes(fixture('getSearchMusicPlatformList_tous_dmpa10_reel.json'), null))), function ($p) { return $p['configure']; })));
verifier('Plateformes : icône douteuse ignorée', '', eversoloApi::normaliserPlateformes(array('data' => array(array('tag' => 'qobuz', 'title' => 'Qobuz', 'iconUrl' => 'http://x/a?iconName=../../etc'))))['streaming'][0]['icone']);
try {
	$r = $api->getPlateformes(true);
	verifier('Réseau plateformes : toutes', 16, count($r['data']));
	verifier('Réseau plateformes : configurées', 8, count($api->getPlateformes(false)['data']));
	$r = $api->eteindreTout();
	verifier('Réseau tout éteint : dernier appui Key.Screen.OFF', '/ZidooControlCenter/RemoteControl/sendkey?key=Key.Screen.OFF', $r['recu']);
} catch (Exception $ex) {
	verifier('Réseau 0.1.15 (simulateur lancé ?)', true, $ex->getMessage());
}

// Internet Radio (stations sans adresse de flux, pays en français, filtre de style, lecture malgré 805)
$st = eversoloApi::normaliserStations(fixture('rb_categorie_FR_dmpa10_reel.json'));
verifier('Radios : 60 stations France', 60, count($st));
verifier('Radios : première station RTL', 'RTL', $st[0]['nom']);
verifier('Radios : adresse du flux jamais gardée', false, strpos(json_encode($st), '"url"') !== false);
verifier('Radios : champs d\'une station', array('id', 'nom', 'pays', 'codePays', 'styles', 'codec', 'debit', 'logo', 'favori', 'risque'), array_keys($st[0]));
verifier('Radios : style « jazz » trouvé dans « smooth jazz »', true, eversoloApi::stationDeStyle(array('styles' => array('smooth jazz')), 'jazz'));
verifier('Radios : style « rock » absent de « rocksteady »', false, eversoloApi::stationDeStyle(array('styles' => array('rocksteady')), 'rock'));
verifier('Radios : identifiant invalide refusé', false, eversoloApi::idStationValide('../x'));
$pays = eversoloApi::normaliserPaysRadio(fixture('rb_pays_p1_dmpa10_reel.json'));
verifier('Radios : pays par code', true, isset($pays['AR']) && $pays['AR']['nombre'] > 0);
try {
	verifier('Réseau radios : pays page 2', true, count(eversoloApi::normaliserPaysRadio($api->getCategoriesRadio(eversoloApi::RB_PAYS, 60))) > 0);
	verifier('Réseau radios : stations d\'un pays', 60, count(eversoloApi::normaliserStations($api->getStationsCategorieRadio(eversoloApi::RB_PAYS, 'FR'))));
	verifier('Réseau radios : recherche', true, count(eversoloApi::normaliserStations($api->chercherStationsRadio('jazz'))) > 0);
	$r = $api->lancerStationRadio('042d3140-227c-4fac-9387-4903b692d5f2', 7, 0, 'FR');
	verifier('Réseau radios : réponse 805 = station lancée', 805, $r['status']);
	verifier('Réseau radios : favori', true, is_array($api->favoriStationRadio('96135b8e-0601-11e8-ae97-52543be04c81', true)));
} catch (Exception $ex) {
	verifier('Réseau 0.1.16 (simulateur lancé ?)', true, $ex->getMessage());
}
try {
	$api->lancerStationRadio('pas-un-uuid', 7, 0);
	verifier('Radios : lancement d\'un identifiant invalide refusé', true, false);
} catch (Exception $ex) {
	verifier('Radios : lancement d\'un identifiant invalide refusé', true, true);
}

// Écran seul éteint (Key.Screen.OFF puis luminosité de la molette remise), icône d'application du lecteur
try {
	verifier('Molette avec écran (getKnobSettingOption)', true, $api->aEcranMolette());
	$r = $api->eteindreEcranSeul();
	verifier('Réseau écran seul : luminosité molette remise à 60/60', '/SystemSettings/displaySettings/setKnobScreenBrightness?index=60', $r['recu']);
	$image = $api->lireIconeAppli('com.qobuz.music');
	verifier('Icône d\'application servie par le lecteur', true, strlen($image['donnees']) > 0);
} catch (Exception $ex) {
	verifier('Réseau 0.1.14 (simulateur lancé ?)', true, $ex->getMessage());
}
try {
	$api->lireIconeAppli('com.spotify.music');
	verifier('Icône absente du lecteur : erreur (repli)', true, false);
} catch (Exception $ex) {
	verifier('Icône absente du lecteur : erreur (repli)', true, true);
}
try {
	$api->lireIconeAppli('../etc');
	verifier('Icône : nom d\'application invalide refusé', true, false);
} catch (Exception $ex) {
	verifier('Icône : nom d\'application invalide refusé', true, strpos($ex->getMessage(), 'invalide') !== false);
}

// Écran (libellés réels sans accent), radio dans getState, flux à risque, statut 405
verifier('Écran allumé (« Ecran éteint » proposé)', true, eversoloApi::ecranAllume(fixture('getPowerOption_ecran_allume_dmpa10_reel.json')));
verifier('Écran éteint (« Ecran allumé » proposé)', false, eversoloApi::ecranAllume(fixture('getPowerOption_ecran_eteint_dmpa10_reel.json')));
verifier('Écran : libellé accentué toujours reconnu', true, eversoloApi::ecranAllume(array('data' => array(array('tag' => 'screen', 'name' => 'Éteindre l\'écran')))));
verifier('Texte sans accents', 'ecran eteint', eversoloApi::sansAccents('Écran Éteint'));
$e = $api->normaliserEtat(fixture('getState_dmpa10_radio_reel.json'));
verifier('Radio : détectée (sourceType 19)', true, $e['radio']);
verifier('Radio : identifiant de la station', '96135b8e-0601-11e8-ae97-52543be04c81', $e['idStation']);
verifier('Radio : origine Internet Radio', 'Internet Radio', $e['origine']);
verifier('Radio : pas de lecture locale', false, $e['local']);
verifier('Radio : pas de déplacement dans le flux', false, $e['avancePossible']);
verifier('Radio : pochette de la station', 'https://www.jazzradio.fr/apple-touch-icon-120x120.png', $e['pochette']);
$e = $api->normaliserEtat(fixture('getState_dmpa10_qobuz_reel.json'));
verifier('Qobuz : pas une radio', array(false, ''), array($e['radio'], $e['idStation']));
$st = eversoloApi::normaliserStations(fixture('rb_categorie_FR_dmpa10_reel.json'));
$risques = array();
foreach ($st as $s) {
	if ($s['risque']) {
		$risques[] = $s['nom'] . ' ' . $s['codec'];
	}
}
verifier('Flux à risque : France Info HLS signalée', true, in_array('France Info UNKNOWN', $risques, true));
verifier('Flux à risque : France Info AAC non signalée', false, in_array('France Info AAC', $risques, true));
verifier('Flux à risque : FIP au codec inconnu sans HLS non signalée', false, in_array('FIP UNKNOWN', $risques, true));
verifier('Flux à risque : adresse .m3u8', true, eversoloApi::stationARisque('MP3', array(), 'https://x/live.m3u8?a=1'));
verifier('Flux à risque : MP3 classique', false, eversoloApi::stationARisque('MP3', array('news'), 'https://x/live.mp3'));
try {
	$api->normaliserEtat(array());
	$apiErr = new eversoloApi('127.0.0.1', 9529, 3.0);
	$m = new ReflectionMethod('eversoloApi', 'lireReponse');
	$m->setAccessible(true);
	$m->invoke($apiErr, '/ZidooMusicControl/v2/getState', '{"status":405,"msg":"request error"}', '', 200);
	verifier('Statut 405 : exception', true, false);
} catch (Exception $ex) {
	verifier('Statut 405 : code de l\'exception (lecteur bloqué)', 405, $ex->getCode());
}

// ---- Podcasts ----
$e = $api->normaliserEtat(fixture('getState_dmpa10_podcast_reel.json'));
verifier('Podcast : détecté', true, $e['podcast']);
verifier('Podcast : pas une radio', false, $e['radio']);
verifier('Podcast : origine', 'Podcast', $e['origine']);
verifier('Podcast : déplacement possible', true, $e['avancePossible']);
verifier('Podcast : durée en secondes', 1590, $e['duree']);
verifier('Podcast : position en secondes', 183, $e['position']);
verifier('Podcast : état en lecture', 'Lecture', $e['statut']);
// Épisode de Spreaker lancé depuis l'historique du lecteur (forme du relevé : sourceType 35, id négatif, pas de streamId)
$brutSpreaker = fixture('getState_dmpa10_podcast_reel.json');
$brutSpreaker['playingMusic'] = array_merge($brutSpreaker['playingMusic'], array('id' => -1588028280, 'sourceType' => 35, 'favor' => false, 'spreakerEpisodeId' => '1000'));
$e = $api->normaliserEtat($brutSpreaker);
verifier('Spreaker : podcast nommé Spreaker', array(true, 'Spreaker', false, false), array($e['podcast'], $e['origine'], $e['local'], $e['radio']));
$brutSpreaker['playingMusic']['sourceType'] = 22;
$e = $api->normaliserEtat($brutSpreaker);
verifier('SoundCloud sans streamId : nommé par sa source', array(false, 'SoundCloud', false), array($e['podcast'], $e['origine'], $e['local']));
// Identifiant positif (relevé) : surtout pas un fichier de la bibliothèque
$brutSpreaker['playingMusic']['id'] = 1000;
$e = $api->normaliserEtat($brutSpreaker);
verifier('SoundCloud : identifiant positif, pas la bibliothèque', array('SoundCloud', false), array($e['origine'], $e['local']));
$brutSpreaker['playingMusic']['id'] = -1000;
$brutSpreaker['playingMusic']['sourceType'] = 99;
verifier('Source inconnue : pas de nom inventé', '', $api->normaliserEtat($brutSpreaker)['origine']);
$e = $api->normaliserEtat(fixture('getState_dmpa10_radio_reel.json'));
verifier('Radio : pas un podcast', false, $e['podcast']);
$liste = eversoloPodcast::normaliserListe(fixture('getTopPodcast_extrait_dmpa10_reel.json'));
verifier('Top : un podcast', 1, count($liste));
verifier('Top : clé Apple (flux inconnu)', 'i369369012', $liste[0]['cle']);
verifier('Top : titre', 'Les Grosses Têtes', $liste[0]['titre']);
verifier('Top : auteur', 'Les Grosses Têtes - RTL', $liste[0]['auteur']);
verifier('Top : pas abonné', false, $liste[0]['abonne']);
verifier('Top : flux vide', '', $liste[0]['feed']);
$liste = eversoloPodcast::normaliserListe(fixture('getSearchPodcasts_science_extrait_dmpa10_reel.json'));
verifier('Recherche : trois podcasts', 3, count($liste));
verifier('Recherche : clé = empreinte du flux', substr(sha1('https://feeds.fireside.fm/scienceforsport/rss'), 0, 16), $liste[0]['cle']);
verifier('Recherche : clé valide', true, eversoloPodcast::cleValide($liste[0]['cle']));
verifier('Recherche : clé Apple valide', true, eversoloPodcast::cleValide('i369369012'));
verifier('Clé : adresse refusée', false, eversoloPodcast::cleValide('https://exemple.fr/flux'));
verifier('Clé : injection refusée', false, eversoloPodcast::cleValide('i1; rm'));
verifier('Recherche : titre nettoyé', "That's What I Call Science!", $liste[2]['titre']);
verifier('Liste vide', array(), eversoloPodcast::normaliserListe(array('code' => 200, 'data' => array())));
$f = eversoloPodcast::normaliserFiche(fixture('getTopPodcastInfo_dmpa10_reel.json'));
verifier('Fiche : flux', 'https://feeds.acast.com/public/shows/9f905938-baf3-4214-bd26-65999b4899d7', $f['feed']);
verifier('Fiche : genre', 'Daily News', $f['genre']);
verifier('Fiche : nombre d\'épisodes', 1949, $f['nbEpisodes']);
verifier('Fiche : titre', 'Code source', $f['titre']);
verifier('Fiche vide (podcast inconnu du lecteur)', null, eversoloPodcast::normaliserFiche(array('code' => 200, 'data' => array('resultCount' => '0', 'results' => array()))));
// Adresses : seules les adresses http(s) publiques sont acceptées
verifier('Adresse publique : https', true, eversoloPodcast::adressePubliqueValide('https://feeds.acast.com/public/shows/x'));
verifier('Adresse publique : ftp refusé', false, eversoloPodcast::adressePubliqueValide('ftp://exemple.fr/x'));
verifier('Adresse publique : identifiants refusés', false, eversoloPodcast::adressePubliqueValide('https://u:p@exemple.fr/x'));
verifier('Adresse publique : port refusé', false, eversoloPodcast::adressePubliqueValide('http://exemple.fr:8080/x'));
verifier('Adresse publique : localhost refusé', false, eversoloPodcast::adressePubliqueValide('http://localhost/x'));
verifier('Adresse publique : espace refusé', false, eversoloPodcast::adressePubliqueValide('http://exemple.fr/a b'));
verifier('IP publique', true, eversoloPodcast::ipPublique('8.8.8.8'));
verifier('IP privée refusée', false, eversoloPodcast::ipPublique('192.168.1.10'));
verifier('IP locale refusée', false, eversoloPodcast::ipPublique('127.0.0.1'));
verifier('IP lien local refusée', false, eversoloPodcast::ipPublique('169.254.169.254'));
verifier('Résolution : IP privée refusée', '', eversoloPodcast::resoudre('10.0.0.5'));
verifier('Résolution : IP publique acceptée', '8.8.8.8', eversoloPodcast::resoudre('8.8.8.8'));
try {
	eversoloPodcast::telecharger('http://127.0.0.1/flux.xml', 1000, 2);
	verifier('Téléchargement vers le réseau local refusé', true, false);
} catch (Exception $ex) {
	verifier('Téléchargement vers le réseau local refusé', 'Hôte refusé', $ex->getMessage());
}
verifier('Redirection relative', 'https://exemple.fr/b/c.xml', eversoloPodcast::adresseAbsolue('https://exemple.fr/a/x.xml', '/b/c.xml'));
verifier('Redirection sans barre', 'https://exemple.fr/a/c.xml', eversoloPodcast::adresseAbsolue('https://exemple.fr/a/x.xml', 'c.xml'));
verifier('Redirection absolue', 'http://autre.fr/z', eversoloPodcast::adresseAbsolue('https://exemple.fr/a/x.xml', 'http://autre.fr/z'));
// Langue, durée, dates
verifier('Langue fr-FR', 'fr', eversoloPodcast::normaliserLangue('fr-FR'));
verifier('Langue en_US', 'en', eversoloPodcast::normaliserLangue('en_US'));
verifier('Langue illisible', '', eversoloPodcast::normaliserLangue('<script>'));
verifier('Langue dans la tête d\'un flux', 'fr', eversoloPodcast::langueDepuisTete('<rss><channel><title>x</title><language>fr</language>'));
verifier('Langue en CDATA', 'de', eversoloPodcast::langueDepuisTete('<channel><language><![CDATA[de-DE]]></language>'));
verifier('Langue absente', '', eversoloPodcast::langueDepuisTete('<channel><title>x</title>'));
verifier('Durée 1:02:03', 3723, eversoloPodcast::duree('1:02:03'));
verifier('Durée 45:10', 2710, eversoloPodcast::duree('45:10'));
verifier('Durée en secondes', 2750, eversoloPodcast::duree('2750'));
verifier('Durée illisible', 0, eversoloPodcast::duree('abc'));
verifier('Durée texte minutes', '20 min', eversoloPodcast::dureeTexte(1215));
verifier('Durée texte heures', '1 h 05', eversoloPodcast::dureeTexte(3900));
verifier('Durée texte inconnue', '', eversoloPodcast::dureeTexte(0));
verifier('Texte brut : balises et entités', 'Un « test » & plus', eversoloPodcast::texteBrut('<p>Un « test » &amp; <b>plus</b></p>'));
verifier('Texte brut : coupé', 10, mb_strlen(eversoloPodcast::texteBrut(str_repeat('a', 50), 10)));
// Flux RSS
$rss = '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" xmlns:itunes="http://www.itunes.com/dtds/podcast-1.0.dtd"><channel><title>Mon podcast</title><description>Résumé</description><language>fr-FR</language>'
	. '<item><title>Épisode 2</title><pubDate>Sat, 12 Dec 2026 10:00:00 +0000</pubDate><itunes:duration>20:15</itunes:duration><guid>g2</guid><enclosure url="https://exemple.fr/ep2.mp3" length="1" type="audio/mpeg"/></item>'
	. '<item><title>Épisode 1</title><pubDate>Fri, 11 Dec 2026 10:00:00 +0000</pubDate><itunes:duration>3723</itunes:duration><enclosure url="http://exemple.fr/ep1.mp3" type="audio/mpeg"/></item>'
	. '<item><title>Sans fichier audio</title></item>'
	. '<item><title>Adresse locale</title><enclosure url="ftp://exemple.fr/x.mp3"/></item></channel></rss>';
$flux = eversoloPodcast::analyserFlux($rss);
verifier('Flux : langue', 'fr', $flux['langue']);
verifier('Flux : titre', 'Mon podcast', $flux['titre']);
verifier('Flux : deux épisodes lisibles', 2, count($flux['episodes']));
verifier('Flux : titre d\'épisode', 'Épisode 2', $flux['episodes'][0]['titre']);
verifier('Flux : durée mm:ss', 1215, $flux['episodes'][0]['duree']);
verifier('Flux : durée en secondes', 3723, $flux['episodes'][1]['duree']);
verifier('Flux : date lue', '2026-12-12', date('Y-m-d', $flux['episodes'][0]['date']));
verifier('Flux : adresse audio gardée côté serveur', 'https://exemple.fr/ep2.mp3', $flux['episodes'][0]['audio']);
verifier('Flux : date en français', '12 déc. 2026', eversoloPodcast::dateTexte($flux['episodes'][0]['date']));
try {
	eversoloPodcast::analyserFlux('<?xml version="1.0"?><!DOCTYPE r [<!ENTITY x SYSTEM "file:///etc/passwd">]><rss><channel><title>&x;</title></channel></rss>');
	verifier('Flux avec entité refusé', true, false);
} catch (Exception $ex) {
	verifier('Flux avec entité refusé', 'Flux refusé', $ex->getMessage());
}
try {
	eversoloPodcast::analyserFlux('pas du xml');
	verifier('Flux illisible refusé', true, false);
} catch (Exception $ex) {
	verifier('Flux illisible refusé', 'Flux illisible', $ex->getMessage());
}
// Flux très long : coupé au dernier épisode complet, puis lisible
$long = '<?xml version="1.0"?><rss version="2.0"><channel><title>Long</title><language>fr</language>';
while (strlen($long) < eversoloPodcast::FLUX_MAX + 5000) {
	$long .= '<item><title>Épisode</title><guid>g' . strlen($long) . '</guid><enclosure url="https://exemple.fr/a.mp3" type="audio/mpeg"/></item>';
}
$coupe = substr($long, 0, eversoloPodcast::FLUX_MAX);
$flux = eversoloPodcast::analyserFlux(eversoloPodcast::refermerFlux($coupe));
verifier('Flux très long : lu jusqu\'à la coupure (300 épisodes au plus)', eversoloPodcast::EPISODES_MAX, count($flux['episodes']));
verifier('Flux court : inchangé', '<rss/>', eversoloPodcast::refermerFlux('<rss/>'));


// Dernier titre de streaming et commande de relecture
$mq = eversoloApi::memoireStreaming(fixture('getState_dmpa10_qobuz_reel.json'));
verifier('Mémoire Qobuz : service', 'qobuz', $mq['service']);
verifier('Mémoire Qobuz : identifiant tiré de l\'adresse du titre', '385301463', $mq['id']);
verifier('Mémoire Qobuz : titre', 'Titre inventé 60', $mq['titre']);
verifier('Mémoire Qobuz : débit en kbit/s', 1070, $mq['debit']);
$cq = eversoloApi::commandeRelecture($mq);
verifier('Relecture Qobuz : route', '/ZidooMusicControl/v2/playAirAbleServerMusicList', $cq[0]);
$jq = json_decode($cq[1]['musicJson'], true);
verifier('Relecture Qobuz : sourceFrom', 'qobuz', $jq['sourceFrom']);
verifier('Relecture Qobuz : identifiant du titre', '385301463', $jq['id']);
verifier('Relecture Qobuz : codec en texte JSON', 'FLAC', json_decode($jq['streams'][0]['codec'], true)['name']);
verifier('Relecture Qobuz : adresse du titre transmise', true, strpos($cq[1]['trackUrl'], '/qobuz/track/385301463') !== false);
$ea = fixture('getState_dmpa10_qobuz_reel.json');
$ea['playingMusic'] = array('id' => '-53468420', 'title' => 'Crépuscule - Transfert', 'artist' => 'Artiste inventé 18', 'album' => 'Fragments d\'hébétude',
	'sourceType' => '31', 'appleMusicId' => '269166712', 'isLibrary' => 'False', 'albumArt' => 'https://exemple.fr/c.jpg', 'bitrate' => '0 Bbps', 'bits' => '0', 'sampleRateNumber' => '44100');
$ea['duration'] = 326733;
$ma = eversoloApi::memoireStreaming($ea);
verifier('Mémoire Apple : service', 'applemusic', $ma['service']);
verifier('Mémoire Apple : identifiant', '269166712', $ma['id']);
$ca = eversoloApi::commandeRelecture($ma);
verifier('Relecture Apple : route', '/ZidooMusicControl/v2/playAppleMusicSongs', $ca[0]);
verifier('Relecture Apple : playJson songId', '269166712', json_decode($ca[1]['playJson'], true)['songId']);
verifier('Relecture Apple : durée', 326733, json_decode($ca[1]['playJson'], true)['duration']);
$eam = fixture('getState_dmpa10_qobuz_reel.json');
$eam['playingMusic']['streamId'] = 'amazon';
$mam = eversoloApi::memoireStreaming($eam);
verifier('Mémoire Amazon : gardée', 'amazon', $mam['service']);
$eam['playingMusic']['trackUrl'] = 'https://exemple.airable.io/amazon/track/B00AXUQPRY/JETON_MASQUE';
$eam['playingMusic']['audioQuality'] = 'lossless';
$mam = eversoloApi::memoireStreaming($eam);
verifier('Mémoire Amazon : identifiant (ASIN) pris avant le jeton', 'B00AXUQPRY', $mam['id']);
verifier('Relecture Amazon : retirée (le lecteur se bloquait)', null, eversoloApi::commandeRelecture($mam));
$et = fixture('getState_dmpa10_qobuz_reel.json');
$et['playingMusic']['streamId'] = 'tidal';
$et['playingMusic']['trackUrl'] = 'https://exemple.airable.io/tidal/track/123456';
$mt = eversoloApi::memoireStreaming($et);
verifier('Mémoire Tidal : service', 'tidal', $mt['service']);
verifier('Relecture Tidal : sourceFrom', 'tidal', json_decode(eversoloApi::commandeRelecture($mt)[1]['musicJson'], true)['sourceFrom']);
$es = fixture('getState_dmpa10_qobuz_reel.json');
$es['playingMusic']['streamId'] = 'spotify';
$ms = eversoloApi::memoireStreaming($es);
verifier('Mémoire Spotify : gardée', 'spotify', $ms['service']);
verifier('Relecture Spotify : impossible', null, eversoloApi::commandeRelecture($ms));
$api019 = new eversoloApi('127.0.0.1', 9529);
verifier('Origine Qobuz', 'Qobuz', $api019->normaliserEtat(fixture('getState_dmpa10_qobuz_reel.json'))['origine']);
verifier('Origine Apple Music (sans streamId)', 'Apple Music', $api019->normaliserEtat($ea)['origine']);
verifier('Origine Amazon Music', 'Amazon Music', $api019->normaliserEtat($eam)['origine']);
verifier('Origine Tidal', 'Tidal', $api019->normaliserEtat($et)['origine']);
verifier('Origine : la radio reste Internet Radio', 'Internet Radio', $api019->normaliserEtat(fixture('getState_dmpa10_radio_reel.json'))['origine']);
verifier('Origine : le podcast reste Podcast', 'Podcast', $api019->normaliserEtat(fixture('getState_dmpa10_podcast_reel.json'))['origine']);
verifier('Mémoire : rien pour une radio', null, eversoloApi::memoireStreaming(fixture('getState_dmpa10_radio_reel.json')));
verifier('Mémoire : rien pour un podcast', null, eversoloApi::memoireStreaming(fixture('getState_dmpa10_podcast_reel.json')));
verifier('Mémoire : rien pour la bibliothèque', null, eversoloApi::memoireStreaming(fixture('getState_interne.json')));
verifier('Relecture : rien sans adresse', null, eversoloApi::commandeRelecture(array('service' => 'qobuz', 'adresse' => '', 'id' => '1')));

// Listes Abonnements / Récents / Historique : formes alternatives acceptées, doublons retirés
$h = eversoloPodcast::normaliserListe(array('data' => array('list' => array(
	array('podcastTitle' => 'Épisode A', 'podcastFeedUrl' => 'https://exemple.fr/a.xml', 'imageUrl' => 'https://exemple.fr/a.jpg'),
	array('podcastTitle' => 'Épisode B', 'podcastFeedUrl' => 'https://exemple.fr/a.xml'),
	array('name' => 'Sans flux', 'collectionId' => 12345),
	array('title' => 'Rien'),
))));
verifier('Historique : doublon du même podcast retiré', 2, count($h));
verifier('Historique : titre alternatif', 'Épisode A', $h[0]['titre']);
verifier('Historique : pochette alternative', 'https://exemple.fr/a.jpg', $h[0]['pochette']);
verifier('Historique : clé de l\'identifiant Apple', 'i12345', $h[1]['cle']);

// Liaison réseau par corrélation IP/MAC (MAC factices)
verifier('Liaison : MAC du câble', 'lan', eversoloApi::liaisonParMac('AA:BB:CC:00:00:01', 'aa:bb:cc:00:00:01', 'aa:bb:cc:00:00:02'));
verifier('Liaison : MAC du Wi-Fi', 'wifi', eversoloApi::liaisonParMac('aa-bb-cc-00-00-02', 'aa:bb:cc:00:00:01', 'AA:BB:CC:00:00:02'));
verifier('Liaison : MAC d\'un routeur', '', eversoloApi::liaisonParMac('11:22:33:44:55:66', 'aa:bb:cc:00:00:01', 'aa:bb:cc:00:00:02'));
verifier('Liaison : MAC non vue', '', eversoloApi::liaisonParMac('', 'aa:bb:cc:00:00:01', 'aa:bb:cc:00:00:02'));
verifier('Table réseau : IP invalide', '', eversoloApi::macVueParIp('pas-une-ip'));

verifier('Réseau : même sous-réseau', true, eversoloApi::ipDansReseau('192.168.0.20', '192.168.0.10/24'));
verifier('Réseau : autre sous-réseau', false, eversoloApi::ipDansReseau('192.168.7.20', '192.168.0.10/24'));
verifier('Réseau : masque /16', true, eversoloApi::ipDansReseau('192.168.7.20', '192.168.0.10/16'));
verifier('Réseau : masque invalide', false, eversoloApi::ipDansReseau('192.168.0.1', 'n-importe-quoi'));

// Réglages avancés en lecture seule — liste blanche des adresses
verifier('Liste blanche : arbre des réglages', true, eversoloReglages::cheminAutorise('/SystemSettings/getSystemSettings'));
verifier('Liste blanche : page d\'options', true, eversoloReglages::cheminAutorise('/SystemSettings/audioSettings/getSubOutputOption'));
verifier('Liste blanche : liste DSP', true, eversoloReglages::cheminAutorise('/ZidooMusicControl/v2/getDSPSourceInList'));
verifier('Liste blanche : « Preset » permis', true, eversoloReglages::cheminAutorise('/ZidooMusicControl/v2/getDSPPresetList'));
verifier('Liste blanche : écriture refusée', false, eversoloReglages::cheminAutorise('/SystemSettings/audioSettings/subOutputOption/setSubSwitchEnable'));
verifier('Liste blanche : saveDSPConfig refusée', false, eversoloReglages::cheminAutorise('/ZidooMusicControl/v2/saveDSPConfig'));
verifier('Liste blanche : réinitialisation usine refusée', false, eversoloReglages::cheminAutorise('/SystemSettings/geneicSettings/factoryReset'));
verifier('Liste blanche : « get » avec mot dangereux refusé', false, eversoloReglages::cheminAutorise('/ZidooMusicControl/v2/getResetDSP'));
verifier('Liste blanche : dossier dangereux refusé', false, eversoloReglages::cheminAutorise('/SystemSettings/factory/getX'));
verifier('Liste blanche : autre racine refusée', false, eversoloReglages::cheminAutorise('/Autre/getX'));
verifier('Liste blanche : remontée de dossier refusée', false, eversoloReglages::cheminAutorise('/SystemSettings/../getX'));
$refus = '';
try {
	eversoloReglages::appeler($api, '/SystemSettings/audioSettings/resetFactory');
} catch (Exception $e) {
	$refus = 'refusé';
}
verifier('Appel hors liste blanche : exception, rien envoyé', 'refusé', $refus);

// Normalisation par type d'option (relevés réels DMP-A10)
$xlr = fixture('reglages/getXlrOutputOption.json');
$l = eversoloReglages::lignesItem($xlr['items'][0]);
verifier('Option 1 : filtre', 'Phase minimale', $l[0]['valeur']);
$l = eversoloReglages::lignesItem($xlr['items'][1]);
verifier('Option 7 : équilibre, jauge à mi-course', array('0 dB', 'jauge', 50.0), array($l[0]['valeur'], $l[0]['type'], $l[0]['pct']));
$l = eversoloReglages::lignesItem($xlr['items'][4]);
verifier('Curseur à interrupteur intégré : interrupteur Non, puis seuil en jauge', array(2, 'SettingsItemTagXlrRcaVolumeSafeEnable', 'non', 'SettingsItemTagXlrRcaVolumeSafe', 'jauge', '-20 dB'), array(count($l), $l[0]['tag'], $l[0]['type'], $l[1]['tag'], $l[1]['type'], $l[1]['valeur']));
$sub = fixture('reglages/getSubOutputOption.json');
$l = eversoloReglages::lignesItem($sub['items'][0]);
verifier('Option 0 : interrupteur Non', array('Non', 'non'), array($l[0]['valeur'], $l[0]['type']));
$l = eversoloReglages::lignesItem($sub['items'][3]);
verifier('Option 3 : point de croisement et HPF', array(2, 'Croisement', '80Hz', 'Passe-haut enceintes'), array(count($l), $l[0]['nom'], $l[0]['valeur'], $l[1]['nom']));
verifier('Option 4 : action ignorée', array(), eversoloReglages::lignesItem(array('title' => 'Réinitialisation usine', 'option' => 4)));
verifier('Option 6 : luminosité ignorée', array(), eversoloReglages::lignesItem(array('title' => 'Luminosité', 'option' => 6)));

// Lecture complète sur le simulateur (A10 réel : DSP désactivé partout)
$r = eversoloReglages::lire($api);
verifier('Lecture : aucune erreur', 0, $r['erreurs']);
verifier('Lecture : sept onglets', array('dsp', 'egaliseur', 'caisson', 'analogique', 'numeriques', 'entrees', 'lecture'), array_keys($r['onglets']));
verifier('Lecture : onglet Lecture rempli', true, count($r['onglets']['lecture']['sections'][0]['lignes']) >= 12);
verifier('Lecture : trois pages dans Sorties numériques', 3, count($r['onglets']['numeriques']['sections']));
verifier('Lecture : 11 entrées DSP', 11, count($r['dsp']['entrees']));
verifier('Lecture : 2 sorties égaliseur', 2, count($r['dsp']['sorties']));
$chargeSim = getenv('EVS_SIM_PROFILS') === '8';
if (!$chargeSim) verifier('Lecture : profils DSP et EQ', array('DSP', 'EQ', 'EQ'), array_column($r['dsp']['profils'], 'type'));
if (!$chargeSim) verifier('Lecture : gain max de la config d\'égaliseur « Config 1 » (+15,5 dB)', 15.5, $r['dsp']['profils'][1]['gainMax']);
// Courbe de réponse calculée par le lecteur (getDSPConfigXY) : tracée si le lecteur la donne, sinon repli sur les bandes GEQ
$profilCourbe = null; foreach ($r['dsp']['profils'] as $pc) { if ($pc['id'] === ($chargeSim ? 12 : 1)) { $profilCourbe = $pc; } }
verifier('Courbe du lecteur : 201 points lus pour le profil (un sur deux + le dernier)', true, $profilCourbe !== null && count($profilCourbe['courbe']) === 201);
if ($chargeSim) { verifier('Courbe du lecteur (config 3 relevée) : gain max +4,57 dB, creux à -10,4 dB', array(4.57, -10.43), array($profilCourbe['gainMax'], min(array_column($profilCourbe['courbe'], 1)))); }
$pageCourbe = eversoloReglages::html($r, array(), 3);
verifier('Courbe du lecteur : repères de fréquence sur l\'axe logarithmique', true, strpos($pageCourbe, 'evs-reg-freqs evs-reg-freqs-log') !== false);
if (!$chargeSim) verifier('Courbe : repli sur les bandes GEQ sans courbe du lecteur (profil d\'égaliseur)', array(false, 15.5), array(isset($r['dsp']['profils'][1]['courbe']), $r['dsp']['profils'][1]['gainMax']));
// Égaliseur : graphique (GEQ) seul, paramétrique (PEQ) seul, ou les deux tracés ensemble
$sim = $r; $courbeTest = array(); for ($k = 0; $k < 40; $k++) { $courbeTest[] = array(round(1.30103 + $k * 0.0750, 4), $k === 20 ? 6.0 : 0.0); }
$sim['dsp']['profils'] = array(array('id' => 9, 'nom' => 'T', 'type' => 'EQ', 'gainMax' => 12.3, 'bandes' => array(array(25, 0), array(100, 12.3), array(1000, -3), array(16000, 0)), 'utilisePar' => 1, 'geq' => true, 'peq' => false));
$pGeq = eversoloReglages::html($sim, array(), 3);
$sim['dsp']['profils'][0]['courbe'] = $courbeTest; $sim['dsp']['profils'][0]['peq'] = true;
$pDeux = eversoloReglages::html($sim, array(), 3);
$sim['dsp']['profils'][0]['geq'] = false;
$pPeq = eversoloReglages::html($sim, array(), 3);
verifier('Égaliseur : graphique seul = 1 courbe sans légende ; paramétrique seul = 1 courbe ; les deux = 2 courbes et une légende', array(array(1, 0), array(1, 0), array(2, 1)), array(array(substr_count($pGeq, '<polyline'), substr_count($pGeq, 'evs-reg-legende')), array(substr_count($pPeq, '<polyline'), substr_count($pPeq, 'evs-reg-legende')), array(substr_count($pDeux, '<polyline'), substr_count($pDeux, 'class="evs-reg-legende"'))));
$page = eversoloReglages::html($r, array('Entrée' => 'Lecteur interne <b>'), 3);
verifier('Rendu : échappement HTML du bandeau', true, strpos($page, 'Lecteur interne &lt;b&gt;') !== false && strpos($page, 'Lecteur interne <b>') === false);
verifier('Rendu : pas d\'adresse de flux ni d\'IP', 0, preg_match('#https?://|streamUrl|\d+\.\d+\.\d+\.\d+#', $page));
verifier('Rendu : sept onglets', 7, substr_count($page, 'data-evs-onglet='));
// Cas chargé (EVS_SIM_PROFILS=8 sur le simulateur) : 8 profils, repli des entrées et des profils
if (getenv('EVS_SIM_PROFILS') === '8') {
	$c = eversoloReglages::lire($api);
	verifier('Chargé : 8 profils DSP', 8, count(array_filter($c['dsp']['profils'], function ($p) { return $p['type'] === 'DSP'; })));
	verifier('Chargé : entrées au DSP actif', 4, count(array_filter($c['dsp']['entrees'], function ($e) { return $e['actif']; })));
	verifier('Chargé : profil de l\'entrée en cours', 12, $c['dsp']['courantEq']);
	$p = eversoloReglages::html($c, array(), 0);
	verifier('Chargé : 3 profils DSP et 2 profils égaliseur ouverts', 5, substr_count($p, 'aria-expanded="true"'));
	verifier('Chargé : gain max orange (+10,5 dB)', true, strpos($p, 'evs-reg-fort') !== false);
}

// Libellés courts et info-bulle obligatoire (retours)
verifier('Libellé court du filtre DAC', array('Filtre DAC', 'Caractéristiques du filtre DAC'), array(eversoloReglages::lignesItem($xlr['items'][0])[0]['nom'], eversoloReglages::lignesItem($xlr['items'][0])[0]['complet']));
$tous = eversoloReglages::lire($api);
$sansBulle = array(); $longs = array();
foreach ($tous['onglets'] as $o) { foreach ($o['sections'] as $sec) { foreach ($sec['lignes'] as $ligne) {
	if (strlen($ligne['info']) < 6) { $sansBulle[] = $ligne['nom']; }
	if (mb_strlen($ligne['nom']) > 32) { $longs[] = $ligne['nom']; }
} } }
verifier('Toutes les lignes ont une explication', array(), $sansBulle);
verifier('Aucun libellé de plus de 32 caractères', array(), $longs);
verifier('Autoplay au démarrage', true, strpos(eversoloReglages::html($tous, array(), 0, true), 'Autoplay au démarrage') !== false);

$pageEntrees = eversoloReglages::html($tous, array(), 0, false);
verifier('DSP : info-bulles sur les entrées et sur les sorties OPT/COAX et USB DAC', 13, substr_count($pageEntrees, 'class="evs-reg-i" tabindex="0" role="note" data-i="Format maximal') + substr_count($pageEntrees, 'data-i="Entrée analogique') + substr_count($pageEntrees, 'data-i="Tout ce que le lecteur'));
verifier('Sortie : info-bulle selon la sortie (XLR, RCA, XLR/RCA, OPT/COAX, inconnue)', array(true, true, true, true, ''), array(strpos(eversoloReglages::infoSortie('Sortie BAL-XLR'), '192 kHz') !== false, strpos(eversoloReglages::infoSortie('Sortie RCA'), '192 kHz') !== false, strpos(eversoloReglages::infoSortie('XLR/RCA'), 'DoP64') !== false, strpos(eversoloReglages::infoSortie('Sortie OPT/COAX'), '96 kHz') !== false, eversoloReglages::infoSortie('Autre')));
verifier('Sortie USB DAC : info-bulle (bandeau et égaliseur)', array(true, true), array(strpos(eversoloReglages::infoSortie('Sortie USB DAC'), 'DSD512 natif, 768 kHz') !== false, strpos(eversoloReglages::INFOS_SORTIES['USBOUT'], '768 kHz') !== false));
verifier('Bandeau : info-bulle à côté de Sortie', true, strpos(eversoloReglages::html($tous, array('Sortie' => array('valeur' => 'RCA', 'info' => 'x y'), 'DSP' => 'Oui'), 0, false), 'Sortie <span class="evs-reg-i"') !== false);
verifier('Égaliseur : info-bulle de la sortie OPT/COAX', 1, substr_count($pageEntrees, 'data-i="Format maximal de la sortie optique'));
// Onglets DSP et Égaliseur séparés : entrées et profils DSP d'un côté, sorties, profils égaliseur et préréglages de l'autre
$pageGroupes = eversoloReglages::html($tous, array(), 0, false);
$parts = explode('data-evs-panneau="egaliseur"', $pageGroupes);
$pDsp = substr($parts[0], strpos($parts[0], 'data-evs-panneau="dsp"'));
$pEq = substr($parts[1], 0, strpos($parts[1], 'data-evs-panneau="caisson"'));
verifier('DSP et Égaliseur : deux onglets séparés, deux colonnes', array(2, 2), array(substr_count($pageGroupes, 'evs-reg-deux"'), substr_count($pageGroupes, 'data-evs-onglet="dsp"') + substr_count($pageGroupes, 'data-evs-onglet="egaliseur"')));
verifier('DSP et Égaliseur : profils DSP et égaliseur séparés', array(true, true), array(strpos($pDsp, $chargeSim ? 'Profils DSP (8)' : 'Profils DSP (1)') !== false, strpos($pEq, 'Profils égaliseur (2)') !== false));
verifier('DSP : aucun profil EQ ni préréglage', array(0, 0), array(substr_count($pDsp, '>EQ<'), substr_count($pDsp, 'Préréglages')));
verifier('Égaliseur : pas de section Préréglages, aucun profil DSP', array(0, 0), array(substr_count($pEq, 'Préréglages'), substr_count($pEq, '>DSP<')));
if ($chargeSim) { verifier('DSP : 3 premiers profils ouverts, les 5 autres repliés', array(3, 5), array(substr_count($pDsp, 'evs-reg-profil evs-reg-ouvert'), substr_count($pDsp, 'evs-reg-profil evs-reg-repli'))); }

// Mode « toutes les modifications » (dangereux) : les réglages de volume deviennent modifiables, jamais la remise à zéro
$tags = function ($d) { $o = array(); foreach ($d['onglets'] as $on) { foreach ($on['sections'] as $sec) { foreach ($sec['lignes'] as $l) { if ($l['edit'] !== '') { $o[$l['tag']] = $l['edit']; } } } } return $o; };
$sur = $tags(eversoloReglages::lire($api, false));
$tout = $tags(eversoloReglages::lire($api, true));
verifier('Mode sécurisé : protection du volume en lecture seule', false, isset($sur['SettingsItemTagXlrRcaVolumeSafe']));
verifier('Mode toutes modifications : protection, limite, transfert et démarrage modifiables', array(true, true, true, true), array(isset($tout['SettingsItemTagXlrRcaVolumeSafe']), isset($tout['SettingsItemTagXlrRcaVolumeLimit']), isset($tout['SettingsItemTagXLRRCAVolumePassthrough']), isset($tout['SettingsItemTagXLROutputBootVolume'])));
verifier('Mode toutes modifications : superset du mode sécurisé', array(), array_diff_key($sur, $tout));
verifier('Mode toutes modifications : aucun reset ni formatage', 0, count(preg_grep('/reset|factory|clear|delete|format|upgrade|update/i', array_keys($tout))));
foreach (array(false => 'sécurisé', true => 'toutes modifications') as $mode => $nomMode) {
	try { eversoloReglages::ecrire($api, 'SettingsItemTagResetFactory', 'on', 'true', (bool) $mode); $refus = false; } catch (Exception $e) { $refus = true; }
	verifier('Remise à zéro usine refusée (' . $nomMode . ')', true, $refus);
}
try { eversoloReglages::ecrire($api, 'SettingsItemTagXlrRcaVolumeSafe', 'on', 'true', false); $refus = false; } catch (Exception $e) { $refus = true; }
verifier('Protection du volume refusée en mode sécurisé', true, $refus);
try { eversoloReglages::ecrire($api, 'SettingsItemTagXlrRcaVolumeSafeEnable', 'on', 'true', false); $refus = false; } catch (Exception $e) { $refus = true; }
verifier('Interrupteur de protection refusé en mode sécurisé', true, $refus);
$r = eversoloReglages::ecrire($api, 'SettingsItemTagXlrRcaVolumeSafeEnable', 'on', 'true', true);
verifier('Interrupteur de protection écrit puis relu (mode toutes modifications)', true, $r['ok']);
$r = eversoloReglages::ecrire($api, 'SettingsItemTagXlrRcaVolumeSafeEnable', 'off', 'true', true);
verifier('Interrupteur de protection remis sur Non', true, $r['ok']);
$lignesTout = array(); foreach (eversoloReglages::lire($api, true)['onglets'] as $on) { foreach ($on['sections'] as $sec) { foreach ($sec['lignes'] as $l) { $lignesTout[$l['tag']] = !empty($l['danger']); } } }
verifier('Dangereux : volume et signaux d\'entrée marqués, filtre DAC et caisson non', array(true, true, false, false), array($lignesTout['SettingsItemTagXlrRcaVolumeSafe'], $lignesTout['SettingsItemTagAnalogInputSignalMode1'], $lignesTout['SettingsItemTagXLROutputDacFilter'], $lignesTout['SettingsItemTagSubSwitchEnable']));
eversoloReglages::lire($api, false);
$pageTout = eversoloReglages::html(eversoloReglages::lire($api, true), array(), 0, 2);
verifier('Mode toutes modifications : cadre et avertissement dans la fenêtre', array(true, true), array(strpos($pageTout, 'evs-reg evs-reg-danger') !== false, strpos($pageTout, 'evs-reg-alerte') !== false));
// Signal d'entrée analogique : l'adresse d'écriture porte un paramètre fixe (?type=1&index=), conservé dans l'écriture
@unlink(sys_get_temp_dir() . '/evs_sim_journal.txt');
try { $rs = eversoloReglages::ecrire($api, 'SettingsItemTagAnalogInputSignalMode2', '1', 'true', true); $okSignal = $rs['ok'] && $rs['reel']['texte'] === 'Analogique'; } catch (Exception $e) { $okSignal = $e->getMessage(); }
verifier('Signal RCA 2 : Analogique écrit avec son paramètre type et relu', true, $okSignal);
verifier('Signal RCA 2 : adresse envoyée avec type=2', true, strpos((string) @file_get_contents(sys_get_temp_dir() . '/evs_sim_journal.txt'), 'setAnalogInputSignalMode?type=2&index=1') !== false);
verifier('Mode toutes modifications : lignes dangereuses repérées dans la fenêtre', true, substr_count($pageTout, 'evs-reg-l evs-reg-risque') >= 10);
verifier('Mode sécurisé : aucune ligne dangereuse', 0, substr_count(eversoloReglages::html(eversoloReglages::lire($api, false), array(), 0, 1), 'evs-reg-risque'));
verifier('Mode sécurisé : pas d\'avertissement', false, strpos(eversoloReglages::html(eversoloReglages::lire($api, false), array(), 0, 1), 'evs-reg-alerte') !== false);

// Écritures, liste blanche et relecture (simulateur avec état : /__reset remet tout à zéro)
verifier('Écriture : réglage audio autorisé', true, eversoloReglages::cheminEcritureAutorise('/SystemSettings/audioSettings/xlrOutputOption/setPcmFilter'));
verifier('Écriture : réglage de lecture autorisé', true, eversoloReglages::cheminEcritureAutorise('/SystemSettings/playSettings/setGallessnewPlay'));
verifier('Écriture : lecture refusée (pas un set)', false, eversoloReglages::cheminEcritureAutorise('/SystemSettings/audioSettings/getSubOutputOption'));
verifier('Écriture : factoryReset refusé', false, eversoloReglages::cheminEcritureAutorise('/SystemSettings/geneicSettings/setFactoryReset'));
verifier('Écriture : général refusé', false, eversoloReglages::cheminEcritureAutorise('/SystemSettings/geneicSettings/setLanguage'));
verifier('Écriture : DSP refusé', false, eversoloReglages::cheminEcritureAutorise('/ZidooMusicControl/v2/setDSPSource'));
verifier('Écriture : mot dangereux refusé', false, eversoloReglages::cheminEcritureAutorise('/SystemSettings/audioSettings/setClearAppData'));
verifier('Écriture : dossier dangereux refusé', false, eversoloReglages::cheminEcritureAutorise('/SystemSettings/audioSettings/factory/setX'));
$api->requete('/__reset');
$nonModifiable = '';
try { eversoloReglages::ecrire($api, 'SettingsItemTagXlrRcaVolumeLimit', '3'); } catch (Exception $e) { $nonModifiable = 'refusé'; }
verifier('Écriture : limite de volume refusée (hors liste fermée)', 'refusé', $nonModifiable);
$nonModifiable = '';
try { eversoloReglages::ecrire($api, 'SettingsItemTagXLROutputDacFilter', '99'); } catch (Exception $e) { $nonModifiable = 'refusé'; }
verifier('Écriture : choix hors de la liste du lecteur refusé', 'refusé', $nonModifiable);
$nonModifiable = '';
try { eversoloReglages::ecrire($api, 'SettingsItemTagBootPlayMode', '2'); } catch (Exception $e) { $nonModifiable = 'refusé'; }
verifier('Écriture : « playlist d\'un appareil » exclue', 'refusé', $nonModifiable);
$c = eversoloReglages::choix($api, 'SettingsItemTagBootPlayMode');
verifier('Choix : 4 sur 5 (playlist d\'un appareil retirée)', array(4, 0), array(count($c['choix']), $c['courant']));
$r = eversoloReglages::ecrire($api, 'SettingsItemTagXLROutputDacFilter', '3');
verifier('Liste : filtre DAC relu à 3', array(true, 3), array($r['ok'], $r['reel']['index']));
verifier('Liste : texte du choix relu', true, $r['reel']['texte'] !== '');
$r = eversoloReglages::ecrire($api, 'SettingsItemTagARCOutput', '1');
verifier('Liste dans l\'arbre (ARC) : EARC', array(true, 'EARC'), array($r['ok'], $r['reel']['texte']));
$r = eversoloReglages::ecrire($api, 'SettingsItemTagGallessnewPlay', 'off');
verifier('Interrupteur : gapless coupé et relu', array(true, false), array($r['ok'], $r['reel']['etat']));
$r = eversoloReglages::ecrire($api, 'SettingsItemTagSubSwitchEnable', 'on');
verifier('Interrupteur d\'une page : caisson allumé et relu', array(true, true, 'true'), array($r['ok'], $r['reel']['etat'], $r['format']));
$r = eversoloReglages::ecrire($api, 'SettingsItemTagSubOutputVolumeOffset', '31');
verifier('Curseur : niveau du caisson +0,5 dB', array(true, 31, '0.5 dB'), array($r['ok'], $r['reel']['progress'], $r['reel']['texte']));
$nonModifiable = '';
try { eversoloReglages::ecrire($api, 'SettingsItemTagSubOutputVolumeOffset', '61'); } catch (Exception $e) { $nonModifiable = 'refusé'; }
verifier('Curseur : valeur au-delà du maximum refusée', 'refusé', $nonModifiable);
$l = eversoloReglages::lire($api);
$vu = array();
foreach ($l['onglets'] as $o) { foreach ($o['sections'] as $sec) { foreach ($sec['lignes'] as $ligne) { if ($ligne['edit'] !== '') { $vu[$ligne['tag']] = $ligne; } } } }
verifier('Lecture : réglages modifiables repérés', true, count($vu) >= 25);
verifier('Lecture : le caisson allumé est relu par la fenêtre', true, $vu['SettingsItemTagSubSwitchEnable']['etat']);
verifier('Lecture : volume de démarrage non modifiable', false, isset($vu['SettingsItemTagXLROutputBootVolume']));
verifier('Lecture : protection du volume non modifiable', false, isset($vu['SettingsItemTagXlrRcaVolumeSafe']));
$page = eversoloReglages::html($l, array(), 0, true);
verifier('Rendu modifiable : bouton Modifier et contrôles', true, strpos($page, 'evs-reg-modifier') !== false && strpos($page, 'data-evs-edit="interrupteur"') !== false && strpos($page, 'data-evs-edit="pas"') !== false);
verifier('Rendu lecture seule : aucun contrôle', 0, substr_count(eversoloReglages::html($l, array(), 0, false), 'data-evs-edit='));
verifier('Rendu : aucune adresse d\'écriture dans la page', 0, preg_match('#/set[A-Z]|SystemSettings#', $page));
// Écriture DSP par entrée (setDSPSource seulement)
verifier('DSP : setDSPSource autorisé', true, eversoloReglages::cheminDspEcritureAutorise('/ZidooMusicControl/v2/setDSPSource'));
foreach (array('saveDSPConfig', 'addDSPConfig', 'deleteDSPConfig', 'setDSPPresetEQ', 'setDSPSourceX', 'resetDSP') as $interdit) {
	verifier('DSP : ' . $interdit . ' refusé', false, eversoloReglages::cheminDspEcritureAutorise('/ZidooMusicControl/v2/' . $interdit));
}
verifier('DSP : autre dossier refusé', false, eversoloReglages::cheminDspEcritureAutorise('/Autre/setDSPSource'));
$api->requete('/__reset');
$entree = $chargeSim ? 2 : 1; // chargé : entrée 2 (inactive, profil 12) ; sinon entrée 1 (inactive, profil 1)
$profilCourant = $chargeSim ? 12 : 1;
$r = eversoloReglages::dspEcrire($api, true, $entree, true, null);
verifier('DSP : entrée activée et relue', array(true, true, $profilCourant), array($r['ok'], $r['reel']['actif'], $r['reel']['eqId']));
$r = eversoloReglages::dspEcrire($api, true, $entree, false, null);
verifier('DSP : entrée coupée et relue, profil gardé', array(true, false, $profilCourant), array($r['ok'], $r['reel']['actif'], $r['reel']['eqId']));
if ($chargeSim) {
	$r = eversoloReglages::dspEcrire($api, true, 2, null, 13);
	verifier('DSP : profil changé et relu (Classique)', array(true, 13, 'Classique', false), array($r['ok'], $r['reel']['eqId'], $r['reel']['profil'], $r['reel']['actif']));
	$apres = eversoloReglages::lire($api);
	verifier('DSP : la lecture complète voit le nouveau profil', 13, $apres['dsp']['entrees'][1]['eqId']);
}
$r = eversoloReglages::dspEcrire($api, false, 12, true, 4);
verifier('DSP : sortie numérique, égaliseur activé avec le profil 4', array(true, true, 4), array($r['ok'], $r['reel']['actif'], $r['reel']['eqId']));
foreach (array('entrée inconnue' => array(true, 99, true, null), 'profil inconnu' => array(true, $entree, true, 99), 'profil d\'égaliseur sur une entrée DSP' => array(true, $entree, null, 4)) as $cas => $a) {
	$refus = '';
	try { eversoloReglages::dspEcrire($api, $a[0], $a[1], $a[2], $a[3]); } catch (Exception $e) { $refus = 'refusé'; }
	verifier('DSP : ' . $cas . ' refusé', 'refusé', $refus);
}
$lDsp = eversoloReglages::lire($api);
$pageDsp = eversoloReglages::html($lDsp, array(), 0, true);
verifier('DSP rendu modifiable : une ligne par entrée et sortie', count($lDsp['dsp']['entrees']) + count($lDsp['dsp']['sorties']), substr_count($pageDsp, 'data-evs-edit="dsp"'));
verifier('DSP rendu modifiable : profils proposés en données', 2, substr_count($pageDsp, 'data-evs-profils='));
verifier('DSP rendu lecture seule : aucun contrôle', 0, substr_count(eversoloReglages::html($lDsp, array(), 0, false), 'data-evs-edit="dsp"'));
verifier('DSP rendu : aucune adresse d\'écriture', 0, preg_match('#setDSP|saveDSP|SystemSettings#', $pageDsp));
// État lu pour les commandes Jeedom (entrée DSP en cours, profil, gapless)
$e = eversoloReglages::etatCommandes($api);
verifier('Commandes : entrée DSP en cours lue', array(1, 'Lecteur interne'), array($e['entreeId'], $e['entree']));
verifier('Commandes : profils DSP listés', $chargeSim ? 8 : 1, count($e['profils']));
verifier('Commandes : gapless lu (booléen)', true, is_bool($e['gapless']));
eversoloReglages::dspEcrire($api, true, 1, true, $chargeSim ? 14 : null);
$e = eversoloReglages::etatCommandes($api);
verifier('Commandes : état DSP relu après écriture', array(true, $chargeSim ? 14 : 1), array($e['actif'], $e['profilId']));
if ($chargeSim) verifier('Commandes : nom du profil relu', 'Casque', $e['profil']);
$api->requete('/__reset');

$api->requete('/__reset');

// Format d'interrupteur : lecteur n'acceptant que 1 / 0 (simulateur sur 9531) et lecteur qui ignore l'écriture (9532)
$essais = array(9531 => 'num', 9532 => 'ignore');
foreach ($essais as $port => $cas) {
	$sock = @fsockopen('127.0.0.1', $port, $en, $es, 1);
	if (!$sock) { echo "SKIP  simulateur $cas absent sur $port\n"; continue; }
	fclose($sock);
	$autre = new eversoloApi('127.0.0.1', $port, 2);
	$autre->requete('/__reset');
	if ($cas === 'num') {
		$r = eversoloReglages::ecrire($autre, 'SettingsItemTagGallessnewPlay', 'off', 'true');
		verifier('Format : repli sur 1 / 0 quand true / false est refusé (805)', array(true, 'num'), array($r['ok'], $r['format']));
	} else {
		$r = eversoloReglages::ecrire($autre, 'SettingsItemTagGallessnewPlay', 'off');
		verifier('Écart : le lecteur ignore l\'écriture, la valeur réelle est rendue', array(false, true), array($r['ok'], $r['reel']['etat']));
		verifier('Écart : message', true, $r['message'] !== '');
	}
}

echo $echecs == 0 ? "\nTous les tests sont passés.\n" : "\n$echecs test(s) en échec.\n";
exit($echecs == 0 ? 0 : 1);
