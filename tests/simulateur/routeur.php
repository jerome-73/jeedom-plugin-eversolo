<?php
/*
 * Faux lecteur Eversolo complet, pour les tests multi-lecteurs (machine d'essai ou poste de développement).
 * Lancement : PHP_CLI_SERVER_WORKERS=4 SIMU_NOM=salon php -S 127.0.0.11:9529 tests/simulateur/routeur.php
 *
 * - Réponses : fixtures réelles du DMP-A10 (tests/fixtures), avec un état mémorisé par lecteur
 *   (lecture/pause, volume, muet, entrée) que les commandes modifient.
 * - Pannes : fichier etat/<nom>.reglages.json relu à chaque requête (voir reglagesParDefaut()).
 * - Journal : etat/<nom>.log, une ligne par requête « début fin pid chemin » (temps en secondes).
 */

$nom = preg_replace('/[^a-z0-9_-]/i', '', getenv('SIMU_NOM') ?: 'lecteur');
$dossier = getenv('SIMU_DOSSIER') ?: __DIR__ . '/etat';
@mkdir($dossier, 0777, true);
$debut = microtime(true);
$uri = $_SERVER['REQUEST_URI'];
$chemin = parse_url($uri, PHP_URL_PATH);
parse_str((string) parse_url($uri, PHP_URL_QUERY), $param);

/** Réglages de panne par défaut ; mode : normal, lent, muet, erreur, json_invalide, types_inattendus, mac_change */
function reglagesParDefaut() {
	return array('mode' => 'normal', 'latenceMs' => 50, 'gigueMs' => 20, 'mediaPlayIgnore' => true);
}

/** Lit un fichier JSON (tableau), ou $defaut s'il est absent ou illisible */
function lireJson($fichier, $defaut) {
	$d = @json_decode((string) @file_get_contents($fichier), true);
	return is_array($d) ? array_merge($defaut, $d) : $defaut;
}

/** Ajoute la requête au journal du lecteur (début, fin, processus, chemin sans paramètres) */
function journaliser($dossier, $nom, $debut, $chemin) {
	file_put_contents($dossier . '/' . $nom . '.log', sprintf("%.3f %.3f %d %s\n", $debut, microtime(true), getmypid(), $chemin), FILE_APPEND | LOCK_EX);
}

/** Envoie une réponse JSON, journalise, et termine */
function repondre($donnees, $dossier, $nom, $debut, $chemin, $brut = null) {
	header('Content-Type: application/json');
	echo $brut !== null ? $brut : json_encode($donnees);
	journaliser($dossier, $nom, $debut, $chemin);
	exit;
}

$reglages = lireJson($dossier . '/' . $nom . '.reglages.json', reglagesParDefaut());
if (!file_exists($dossier . '/' . $nom . '.reglages.json')) {
	file_put_contents($dossier . '/' . $nom . '.reglages.json', json_encode($reglages, JSON_PRETTY_PRINT));
}

// Latence et pannes
$latence = max(0, intval($reglages['latenceMs']) + mt_rand(-intval($reglages['gigueMs']), intval($reglages['gigueMs'])));
switch ($reglages['mode']) {
	case 'lent': $latence = 2900; break;
	case 'muet': sleep(60); exit;
	case 'erreur':
		usleep($latence * 1000);
		http_response_code(503);
		journaliser($dossier, $nom, $debut, $chemin);
		exit;
}
usleep($latence * 1000);
if ($reglages['mode'] == 'json_invalide') {
	repondre(null, $dossier, $nom, $debut, $chemin, '{"state": 3, "playingMusic": {');
}

// État mémorisé, protégé par un verrou (plusieurs workers PHP)
$fichierEtat = $dossier . '/' . $nom . '.etat.json';
$h = fopen($fichierEtat, 'c+');
flock($h, LOCK_EX);
$etat = json_decode((string) stream_get_contents($h), true);
if (!is_array($etat)) {
	$etat = array('state' => 4, 'volume' => 80, 'muet' => false, 'entree' => 'XMOS-XMOS');
}
$reponse = array('status' => 200);
switch ($chemin) {
	case '/ZidooControlCenter/RemoteControl/sendkey':
		$touche = isset($param['key']) ? $param['key'] : '';
		if ($touche == 'Key.MediaPlay' && empty($reglages['mediaPlayIgnore'])) $etat['state'] = 3;
		if ($touche == 'Key.MediaPause') $etat['state'] = 4;
		// Retour depuis une visualisation seule (zoom) : droit à la pochette (relevé DMP-A10 v1.6.15) ; réglage retourIgnore pour un lecteur qui l'ignore
		if ($touche == 'Key.Back' && empty($reglages['retourIgnore']) && (isset($etat['ecran']) ? $etat['ecran'] : 'pochette') == 'zoom') {
			$etat['ecranPrec'] = 'zoom';
			$etat['ecran'] = 'pochette';
			$etat['ecranA'] = microtime(true);
			$etat['ecranAvant'] = true;
		}
		// Accueil : menu des icônes du lecteur, quel que soit l'écran
		if ($touche == 'Key.Home') {
			$etat['ecranAvant'] = in_array(isset($etat['ecran']) ? $etat['ecran'] : 'pochette', array('infos', 'zoom'), true);
			$etat['ecranPrec'] = isset($etat['ecran']) ? $etat['ecran'] : 'pochette';
			$etat['ecran'] = 'menu';
			$etat['ecranA'] = microtime(true);
		}
		break;
	case '/ZidooMusicControl/v2/changVUDisplay':
		// Bouton VU : menu → pochette → visualisation avec infos → visualisation seule → menu
		$cycle = array('menu' => 'pochette', 'pochette' => 'infos', 'infos' => 'zoom', 'zoom' => 'menu', 'appli' => 'pochette');
		$ecran = isset($etat['ecran']) ? $etat['ecran'] : 'pochette';
		$etat['ecranPrec'] = $ecran;
		$etat['ecran'] = $cycle[$ecran];
		if ($ecran == 'pochette') {
			$etat['visu'] = (isset($param['openType']) && $param['openType'] == 1) ? 'spectre' : 'vu';
		}
		$etat['ecranA'] = microtime(true);
		$etat['ecranAvant'] = in_array($ecran, array('infos', 'zoom'), true);
		break;
	case '/SystemSettings/displaySettings/setAlbumMode':
		// Styles de la pochette : appel supposé (le faux lecteur répond au 3e candidat de ROUTES_STYLES_POCHETTE)
		$etat['stylePochette'] = intval(isset($param['index']) ? $param['index'] : 0);
		break;
	case '/ZidooMusicControl/v2/playOrPause':
		$etat['state'] = ($etat['state'] == 3) ? 4 : 3;
		break;
	case '/ZidooMusicControl/v2/setDevicesVolume':
		$etat['volume'] = max(0, min(200, intval(isset($param['volume']) ? $param['volume'] : 0)));
		break;
	case '/ZidooMusicControl/v2/setMuteVolume':
		$etat['muet'] = !empty($param['isMute']);
		break;
	case '/ZidooMusicControl/v2/setInputList':
		$etat['entree'] = isset($param['tag']) ? (string) $param['tag'] : $etat['entree'];
		break;
}
rewind($h);
ftruncate($h, 0);
fwrite($h, json_encode($etat));
flock($h, LOCK_UN);
fclose($h);

$fixtures = __DIR__ . '/../fixtures/';
switch ($chemin) {
	case '/ZidooMusicControl/v2/getState':
		$d = json_decode(file_get_contents($fixtures . 'getState_dmpa10_qobuz_reel.json'), true);
		$d['state'] = $etat['state'];
		$d['volumeData']['currenttVolume'] = $etat['volume'];
		$d['volumeData']['isMute'] = $etat['muet'];
		$d['volumeData']['display'] = number_format(($etat['volume'] - 200) * 0.5, 1, '.', '') . ' dB';
		$d['volumeData']['intputTag'] = $etat['entree'];
		$d['playingMusic']['title'] = 'Morceau de ' . $nom;
		// isVuMode annoncé avec un retard réglable (retardEcranMs), comme sur certains lecteurs
		$ecran = isset($etat['ecran']) ? $etat['ecran'] : 'pochette';
		$visu = in_array($ecran, array('infos', 'zoom'), true);
		$retard = isset($reglages['retardEcranMs']) ? $reglages['retardEcranMs'] : 0;
		if (isset($etat['ecranA']) && (microtime(true) - $etat['ecranA']) * 1000 < $retard) {
			$visu = !empty($etat['ecranAvant']);
		}
		$d['everSoloPlayInfo']['isVuMode'] = $visu;
		$d['everSoloPlayInfo']['isOpenApp'] = !in_array($ecran, array('menu', 'appli'), true);
		// vuDisplayMode / spDisplayMode (relevés DMP-A10 v1.6.15) : -1/-1 menu, 0/0 pochette ou appli,
		// 1 visualisation avec infos, 2 zoom ; même retard d'annonce. Réglages : sansPosition (champs
		// absents, lecteurs plus anciens), isVuModeFige (isVuMode et isOpenApp figés, comme constaté)
		$vue = $ecran;
		if (isset($etat['ecranA']) && (microtime(true) - $etat['ecranA']) * 1000 < $retard && isset($etat['ecranPrec'])) {
			$vue = $etat['ecranPrec'];
		}
		$famille = isset($etat['visu']) ? $etat['visu'] : 'vu';
		$niveau = array('menu' => -1, 'pochette' => 0, 'appli' => 0, 'infos' => 1, 'zoom' => 2);
		$n = $niveau[$vue];
		$d['vuDisplayMode'] = ($n <= 0) ? $n : ($famille == 'vu' ? $n : 0);
		$d['spDisplayMode'] = ($n <= 0) ? $n : ($famille == 'spectre' ? $n : 0);
		// Paroles annoncées pour le titre en cours
		if (!empty($reglages['paroles'])) {
			$d['hasLyric'] = true;
		}
		if (!empty($reglages['sansPosition'])) {
			unset($d['vuDisplayMode'], $d['spDisplayMode']);
		}
		if (isset($reglages['isVuModeFige'])) {
			$d['everSoloPlayInfo']['isVuMode'] = (bool) $reglages['isVuModeFige'];
			$d['everSoloPlayInfo']['isOpenApp'] = (bool) $reglages['isVuModeFige'];
		}
		if ($reglages['mode'] == 'mac_change') {
			$d['deviceInfo']['net_mac'] = sprintf('02:00:00:%02X:%02X:%02X', mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255));
		}
		if ($reglages['mode'] == 'types_inattendus') {
			$d['volumeData'] = 'beaucoup';
			$d['playingMusic']['title'] = array('pas', 'un', 'texte');
			$d['state'] = 'lecture';
			$d['everSoloPlayInfo'] = 42;
		}
		repondre($d, $dossier, $nom, $debut, $chemin);
	case '/ControlCenter/getModel':
		$d = json_decode(file_get_contents($fixtures . 'getModel.json'), true);
		repondre($d, $dossier, $nom, $debut, $chemin);
	case '/ZidooMusicControl/v2/getLyric':
		repondre(array(), $dossier, $nom, $debut, $chemin, "[00:01.00]Première ligne d'essai\n");
	case '/ZidooMusicControl/v2/getInputAndOutputList':
		// L'entrée en cours est celle de l'état du faux lecteur
		$es = json_decode(file_get_contents($fixtures . 'getInputAndOutputList.json'), true);
		$rang = array_search(explode('-', str_replace('/', '-', $etat['entree']))[0], array_column($es['inputData'], 'tag'), true);
		$es['inputIndex'] = $rang === false ? $es['inputIndex'] : $rang;
		repondre($es, $dossier, $nom, $debut, $chemin);
	case '/ZidooMusicControl/v2/getStreamMediaAppList':
		repondre(json_decode(file_get_contents($fixtures . 'getStreamMediaAppList_dmpa10_reel.json'), true), $dossier, $nom, $debut, $chemin);
	case '/ZidooControlCenter/Apps/getApps':
		repondre(json_decode(file_get_contents($fixtures . 'getApps_dmpa10_reel.json'), true), $dossier, $nom, $debut, $chemin);
	case '/SystemSettings/displaySettings/getAlbumModeList':
		$liste = array();
		for ($i = 1; $i <= 7; $i++) $liste[] = array('title' => 'Pochette ' . $i);
		repondre(array('data' => $liste, 'currentIndex' => isset($etat['stylePochette']) ? $etat['stylePochette'] : 0), $dossier, $nom, $debut, $chemin);
	case '/SystemSettings/displaySettings/getPlayModeList':
	case '/SystemSettings/displaySettings/getCoverModeList':
		// Refusés pour essayer la recherche d'un autre appel (le vrai DMP-A10 répond au premier : getPlayModeList_dmpa10_reel.json)
		repondre(array('status' => 405, 'msg' => 'Method Not Allowed: ' . basename($chemin)), $dossier, $nom, $debut, $chemin);
	case '/SystemSettings/displaySettings/getVUModeList':
		repondre(json_decode(file_get_contents($fixtures . 'getVUModeList.json'), true), $dossier, $nom, $debut, $chemin);
}
repondre($reponse, $dossier, $nom, $debut, $chemin);
