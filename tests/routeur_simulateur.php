<?php
// Simulateur minimal de lecteur Eversolo pour les tests : php -S 127.0.0.1:9529 tests/routeur_simulateur.php
$chemin = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$fixtures = array(
	'/ControlCenter/getModel' => 'getModel.json',
	'/ZidooMusicControl/v2/getState' => 'getState_interne.json',
	'/ZidooMusicControl/v2/getInputAndOutputList' => 'getInputAndOutputList.json',
	'/ZidooMusicControl/v2/getPlayQueue' => 'getPlayQueue.json',
	'/ZidooMusicControl/v2/searchAlbum' => 'searchAlbum.json',
	'/ZidooMusicControl/v2/getStreamMediaAppList' => 'getStreamMediaAppList_dmpa10_reel.json',
	'/ZidooControlCenter/Apps/getApps' => 'getApps_dmpa10_reel.json',
	'/SystemSettings/displaySettings/getVUModeList' => 'getVUModeList.json',
	// Écran de veille (relevés DMP-A10)
	'/SystemSettings/displaySettings/getScreensaverSettingList' => 'getScreensaverSettingList_dmpa10_reel.json',
	'/SystemSettings/displaySettings/getScreensaverTimeList' => 'getScreensaverTimeList_dmpa10_reel.json',
	'/SystemSettings/displaySettings/getScreenModeList' => 'getScreenModeList_dmpa10_reel.json',
	'/SystemSettings/displaySettings/getKnobLightColorList' => 'getKnobLightColorList_dmpa10_reel.json',
	'/SystemSettings/displaySettings/getKnobSettingOption' => 'getKnobSettingOption_dmpa10_reel.json',
	'/SystemSettings/displaySettings/getKnobThemeModeList' => 'getKnobThemeModeList_dmpa10_reel.json',
);
// Choix des entrées affichées (relevé) : liste complète avec entrées masquées (ignoreHide=1) et écriture editInputSource, état gardé dans un fichier
$etatMasques = sys_get_temp_dir() . '/evs-sim-masques.json';
if ($chemin == '/ZidooMusicControl/v2/editInputSource') {
	header('Content-Type: application/json');
	$masques = is_file($etatMasques) ? json_decode(file_get_contents($etatMasques), true) : array('SPDIF1', 'RCA0', 'EARC');
	$tag = isset($_GET['tag']) ? $_GET['tag'] : '';
	$masques = array_values(array_diff($masques, array($tag)));
	if (isset($_GET['isShow']) && $_GET['isShow'] === '0') {
		$masques[] = $tag;
	}
	file_put_contents($etatMasques, json_encode($masques));
	echo '{"status":200}';
	return true;
}
if ($chemin == '/ZidooMusicControl/v2/getInputAndOutputList' && isset($_GET['ignoreHide'])) {
	header('Content-Type: application/json');
	$liste = json_decode(file_get_contents(__DIR__ . '/fixtures/getInputAndOutputList_ignoreHide_synthetique.json'), true);
	$liste['hideInputTag'] = json_encode(is_file($etatMasques) ? json_decode(file_get_contents($etatMasques), true) : array('SPDIF1', 'RCA0', 'EARC'));
	echo json_encode($liste);
	return true;
}
// Style sonore (Mseb, relevé) : état par sortie gardé dans un fichier ; les écritures répondent 202 puis la confirmation
$etatMseb = sys_get_temp_dir() . '/evs-sim-mseb.json';
$lireMseb = function () use ($etatMseb) {
	return is_file($etatMseb) ? json_decode(file_get_contents($etatMseb), true) : array('enabled' => false, 'mode' => 1, 'range' => 3, 'gain' => -10, 'values' => array_fill(0, 10, 0));
};
$donneesMseb = function ($c, $tag) {
	return array('apiVersion' => 1, 'outputTag' => $tag, 'configTag' => 'XLRRCAOUT',
		'config' => array('enabled' => $c['enabled'], 'mode' => $c['mode'], 'range' => $c['range'], 'gainReductionCentiDb' => 1000, 'values' => $c['values']),
		'gain' => array('available' => true, 'automaticDb' => 0.59, 'manualDb' => $c['gain'], 'defaultDb' => -10, 'effectiveDb' => $c['gain'] + 0.59, 'minDb' => -30, 'maxDb' => 12, 'stepDb' => 0.01),
		'runtime' => array('statusCode' => 'OFF', 'active' => $c['enabled'], 'activePhysicalOutputTag' => 'XLR', 'message' => 'Off. Original EQ/DSP parameters and switches apply.'));
};
if ($chemin == '/ZidooMusicControl/v2/getMsebState') {
	header('Content-Type: application/json');
	echo json_encode(array('status' => 200, 'code' => 'OK', 'completed' => true, 'data' => $donneesMseb($lireMseb(), isset($_GET['outputTag']) ? $_GET['outputTag'] : 'XLR')));
	exit;
}
if ($chemin == '/ZidooMusicControl/v2/setMsebConfig' || $chemin == '/ZidooMusicControl/v2/resetMsebConfig') {
	header('Content-Type: application/json');
	$c = $lireMseb();
	if ($chemin == '/ZidooMusicControl/v2/resetMsebConfig') {
		$c = array('enabled' => $c['enabled'], 'mode' => $c['mode'], 'range' => $c['range'], 'gain' => -10, 'values' => array_fill(0, 10, 0));
	} else {
		$nouveau = json_decode(isset($_GET['config']) ? $_GET['config'] : '{}', true);
		foreach (array('enabled', 'mode', 'range') as $k) {
			if (isset($nouveau[$k])) { $c[$k] = $nouveau[$k]; }
		}
		if (isset($nouveau['manualGainDb'])) { $c['gain'] = $nouveau['manualGainDb']; }
		if (isset($nouveau['values'])) {
			foreach ($nouveau['values'] as $i => $v) { if ($v !== null) { $c['values'][$i] = $v; } }
		}
	}
	file_put_contents($etatMseb, json_encode($c));
	echo json_encode(array('status' => 202, 'code' => 'ACCEPTED', 'completed' => false, 'requestId' => isset($_GET['requestId']) ? $_GET['requestId'] : ''));
	exit;
}
if ($chemin == '/ZidooMusicControl/v2/getMsebRequestResult') {
	header('Content-Type: application/json');
	echo json_encode(array('status' => 200, 'code' => 'SAVED', 'completed' => true, 'saved' => true, 'data' => $donneesMseb($lireMseb(), 'XLR')));
	exit;
}
// SoundCloud (relevé et essais) : titre seul (mode 0), ou playlist (mode 1), chargée dans la file dès qu'un numéro de titre est donné ; le titre 404 est
// refusé, la playlist 999 ne se charge jamais. Mémoire dans evs-sim-soundcloud.json (effacée par le test), servie ensuite par getPlayQueue et getState.
$memoireSc = sys_get_temp_dir() . '/evs-sim-soundcloud.json';
if ($chemin == '/ZidooMusicControl/v2/playSoundCloudMusic') {
	header('Content-Type: application/json');
	file_put_contents(sys_get_temp_dir() . '/evs_sim_journal.txt', 'playSoundCloudMusic mode ' . (int) $_GET['mode'] . ' playlist ' . $_GET['itemId'] . ' titre ' . $_GET['trackId'] . ' playMode ' . (int) $_GET['playMode'] . "\n", FILE_APPEND);
	if (is_file($memoireSc) && (int) $_GET['trackId'] > 0 && $_GET['itemId'] !== '999') {
		$m = json_decode((string) file_get_contents($memoireSc), true);
		// Relancer le titre en cours l'arrête (état 0)
		$m['etat'] = $m['titre'] === (int) $_GET['trackId'] && ($m['etat'] ?? 3) === 3 ? 0 : 3;
		$m['titre'] = (int) $_GET['trackId'];
		if ($_GET['mode'] === '1') { $m['file'] = array(array('id' => 2347182728 - 4294967296, 'title' => 'Ouverture'), array('id' => 41772991, 'title' => 'Suite')); $m['liste'] = (int) $_GET['itemId']; }
		file_put_contents($memoireSc, json_encode($m));
	}
	echo json_encode(array('status' => $_GET['trackId'] === '404' ? 500 : 200));
	exit;
}
if (is_file($memoireSc) && in_array($chemin, array('/ZidooMusicControl/v2/getPlayQueue', '/ZidooMusicControl/v2/getState'), true)) {
	header('Content-Type: application/json');
	$m = json_decode((string) file_get_contents($memoireSc), true);
	echo json_encode($chemin == '/ZidooMusicControl/v2/getState' ? array('state' => $m['etat'] ?? 3, 'playingMusic' => array('id' => $m['titre'], 'type' => 3, 'title' => 'Titre ' . $m['titre'], 'sourceType' => 22))
		: array('total' => count($m['file']), 'array' => $m['file']));
	exit;
}
// Qobuz par numéro (essai) : une liste entre dans la file et le titre connu joue ; l'album « inconnu0 » ne se charge jamais, « refuse00 » est refusé. Mémoire dans evs-sim-qobuz.json
// (« service » et « source » : autre service lancé de la même façon, Deezer par exemple ; un titre de l'album demandé joue alors sous son nom)
// (effacée par le test) ; le journal ne garde que la fin des adresses.
// Aussi une playlist publique d'Apple Music (essai) : elle entre dans la file, le titre envoyé avec la demande joue ; « pl.inconnue » : la file se réduit à ce titre.
$memoireQb = sys_get_temp_dir() . '/evs-sim-qobuz.json';
$listeApple = $chemin == '/ZidooMusicControl/v2/playAppleMusicSongs' && ($_GET['playType'] ?? '') === '3';
if (is_file($memoireQb) && ($listeApple || in_array($chemin, array('/ZidooMusicControl/v2/playAirAbleServerMusicList', '/ZidooMusicControl/v2/playMusic', '/ZidooMusicControl/v2/getPlayQueue', '/ZidooMusicControl/v2/getState'), true))) {
	header('Content-Type: application/json');
	if ($listeApple) {
		$_GET['playlistUrl'] = 'playlist/' . $_GET['parentId'];
		$_GET['trackUrl'] = 'track/' . (json_decode((string) $_GET['playJson'], true)['songId'] ?? '0');
	}
	$m = json_decode((string) file_get_contents($memoireQb), true);
	$fin = function ($k) { return implode('/', array_slice(explode('/', $_GET[$k] ?? ''), -2)); };
	$service = $m['service'] ?? 'qobuz';
	$titre = function ($id, $piste, $nom, $album, $numero) use ($m) { return array('id' => $id, 'trackId' => $piste, 'type' => 3, 'sourceType' => $m['source'] ?? 10, 'title' => $nom, 'artist' => 'Collectif Lagune', 'album' => $album, 'albumArt' => 'https://static.qobuz.com/images/covers/00/00/' . $numero . '_600.jpg'); };
	if ($chemin == '/ZidooMusicControl/v2/getPlayQueue') {
		if (isset($m['ensuite']) && $m['lectures']-- <= 0) { $m['file'] = $m['ensuite']; unset($m['ensuite'], $m['lectures']); }
		file_put_contents($memoireQb, json_encode($m));
		echo json_encode(array('total' => count($m['file']), 'array' => array_slice($m['file'], (int) ($_GET['start'] ?? 0), (int) $_GET['count'])));
	} elseif ($chemin == '/ZidooMusicControl/v2/getState') {
		echo json_encode(array('state' => 3, 'playingMusic' => $m['titre'] + array('streamId' => $service, 'trackUrl' => 'https://essai.exemple.invalid/' . $service . '/track/' . $m['titre']['trackId'])));
	} else {
		$liste = $chemin != '/ZidooMusicControl/v2/playMusic';
		file_put_contents(sys_get_temp_dir() . '/evs_sim_journal.txt', ($liste ? $service . ' ' . $fin('playlistUrl') . ' par ' . $fin('trackUrl') : 'playMusic ' . (int) $_GET['musicId']) . "\n", FILE_APPEND);
		if (!$liste) {
			foreach ($m['file'] as $t) { $m['titre'] = $t['id'] === (int) $_GET['musicId'] ? $t : $m['titre']; }
		} else {
			list($genre, $numero) = explode('/', $fin('playlistUrl'));
			$m['titre'] = $titre(-900, explode('/', $fin('trackUrl'))[1], 'Titre joué', 'Autre album', '0000000000000');
			if ($numero === 'refuse00' || $numero === 'pl.inconnue') {
				// numéro inconnu de Qobuz, la file se réduit au titre envoyé avec la demande
				$m['file'] = array($m['titre']);
			} elseif ($numero === 'lent0000') {
				// la file reçoit d'abord la suite du grand album lancé juste avant
				$m['ensuite'] = array($titre(-11, '5001', 'Ouverture', 'Les heures claires', $numero), $titre(-12, '5002', 'Suite', 'Les heures claires', $numero));
				$m['lectures'] = 4;
				$m['file'][] = $m['file'][0];
			} elseif ($genre !== 'track' && $numero !== 'inconnu0') {
				$m['file'] = array($titre(-11, '5001', 'Ouverture', 'Les heures claires', $genre === 'album' ? $numero : '0000000000001'), $titre(-12, '5002', 'Suite', 'Les heures claires', '0000000000001'));
			}
		}
		file_put_contents($memoireQb, json_encode($m));
		echo json_encode(array('status' => 200));
	}
	exit;
}
// Favoris de l'appareil (relevé, contenu inventé : fixtures/getDeviceFavorites_synthetique.json copié par le test dans evs_sim_appareil.json, à effacer après l'essai) et leur
// lancement : le titre demandé joue ensuite (« joue »), sauf si « refus » est vrai. Le journal ne garde que la fin des adresses. Sans ce fichier : aucun favori.
$memoireApp = sys_get_temp_dir() . '/evs_sim_appareil.json';
if ($chemin == '/ZidooMusicControl/v2/getDeviceFavorites') {
	header('Content-Type: application/json');
	$m = is_file($memoireApp) ? (array) json_decode((string) file_get_contents($memoireApp), true) : array();
	$liste = $m[$_GET['favoriteType'] ?? ''] ?? array();
	foreach ($liste as $i => $e) { $liste[$i]['rawJson'] = json_encode($e['rawJson'] ?? new stdClass()); }
	echo json_encode(array('status' => 200, 'id' => 0, 'start' => (int) $_GET['start'], 'count' => (int) $_GET['count'], 'total' => count($liste), 'array' => array_slice($liste, (int) $_GET['start'], (int) $_GET['count'])));
	exit;
}
if (is_file($memoireApp) && ($chemin == '/ZidooMusicControl/v2/playAirAbleServerMusicList' || $chemin == '/ZidooMusicControl/v2/getState' || ($chemin == '/ZidooMusicControl/v2/playMusic' && isset($_GET['fileName'])))) {
	$m = (array) json_decode((string) file_get_contents($memoireApp), true);
	// Titre Amazon Music d'une file précédente (voir getPlayQueueHistory) : il joue, sauf « refus »
	if ($chemin == '/ZidooMusicControl/v2/playMusic') {
		if (empty($m['refus']) && $_GET['musicId'] === '-502') { $m['joue'] = array('Titre Amazon', 'Artiste A'); file_put_contents($memoireApp, json_encode($m)); }
		header('Content-Type: application/json');
		echo json_encode(array('status' => 200));
		exit;
	}
	if ($chemin == '/ZidooMusicControl/v2/playAirAbleServerMusicList') {
		$fin = function ($k) { return implode('/', array_slice(explode('/', $_GET[$k] ?? ''), 3)); };
		$j = json_decode((string) $_GET['musicJson'], true);
		file_put_contents(sys_get_temp_dir() . '/evs_sim_journal.txt', 'liste ' . $fin('playlistUrl') . ' par ' . $fin('trackUrl') . ' ' . implode(',', array_keys($_GET)) . ' ' . $j['sourceFrom'] . ' ' . $j['id'] . ' ' . json_decode($j['streams'][0]['codec'], true)['name'] . "\n", FILE_APPEND);
		if (empty($m['refus'])) { $m['joue'] = array($j['name'], $j['artistName']); file_put_contents($memoireApp, json_encode($m)); }
		header('Content-Type: application/json');
		echo json_encode(array('status' => 200));
		exit;
	}
	if (isset($m['joue'])) {
		header('Content-Type: application/json');
		echo json_encode(array('state' => 3, 'position' => 800, 'duration' => 200000, 'playingMusic' => array('id' => -5, 'type' => 3, 'sourceType' => 11, 'streamId' => 'amazon', 'title' => $m['joue'][0], 'artist' => $m['joue'][1])));
		exit;
	}
}
// Qualité de streaming (relevé) : liste générique ; Radio Paradise a sa liste numérique
if ($chemin == '/ZidooMusicControl/v2/getMusicStreamQuality') {
	header('Content-Type: application/json');
	$qualites = (isset($_GET['id']) && $_GET['id'] === 'radioparadise')
		? array(array('0', 'Low (32k)'), array('1', 'Med (64k)'), array('2', 'High (128k)'), array('3', 'Ultra (320k)'), array('4', 'FLAC (lossless)'))
		: array(array('low', 'Low'), array('medium', 'Medium (128 kb/s)'), array('high', 'High (320 kb/s)'), array('lossless', 'Lossless (CD-Quality)'), array('highres', 'HiRes (Master)'));
	echo json_encode(array('data' => array_map(function ($q) { return array('isSupport' => true, 'isTitle' => false, 'isTryPlay' => false, 'quality' => $q[0], 'title' => $q[1]); }, $qualites), 'selectIndex' => 4, 'status' => 200));
	exit;
}
if ($chemin == '/ZidooMusicControl/v2/setAirAbleStreamQuality') {
	header('Content-Type: application/json');
	echo json_encode(array('status' => 200));
	exit;
}
// Services intégrés, tous (ignoreLogin=1) ou seulement les configurés (ignoreLogin=0)
if ($chemin == '/ZidooMusicControl/v2/getDisplayMusicServerTagList') {
	header('Content-Type: application/json');
	// Services cochés dans l'appli : fichier evs-sim-services.json du dossier temporaire s'il existe, sinon la réponse relevée
	$coches = sys_get_temp_dir() . '/evs-sim-services.json';
	readfile(is_file($coches) ? $coches : __DIR__ . '/fixtures/getDisplayMusicServerTagList_dmpa10_reel.json');
	exit;
}
if ($chemin == '/ZidooMusicControl/v2/getSearchMusicPlatformList') {
	header('Content-Type: application/json');
	readfile(__DIR__ . '/fixtures/getSearchMusicPlatformList_' . ((isset($_GET['ignoreLogin']) && $_GET['ignoreLogin'] === '1') ? 'tous' : 'configures') . '_dmpa10_reel.json');
	return true;
}
// Internet Radio (réponses réelles DMP-A10, adresses des flux masquées) ; playRBStation répond 805 même quand la station joue
$rb = array('/ZidooMusicControl/v2/getRBCategoryStations' => 'rb_categorie_FR', '/ZidooMusicControl/v2/searchRBStations' => 'rb_recherche_jazz', '/ZidooMusicControl/v2/favorRBStation' => 'rb_favori', '/ZidooMusicControl/v2/getRBHomeList' => 'rb_home');
if ($chemin == '/ZidooMusicControl/v2/getRBStations') {
	$type = isset($_GET['type']) ? $_GET['type'] : '';
	$rb[$chemin] = $type === '7' ? ((isset($_GET['offset']) && $_GET['offset'] === '60') ? 'rb_pays_p2' : (isset($_GET['offset']) && intval($_GET['offset']) > 60 ? '' : 'rb_pays_p1')) : ($type === '1' ? 'rb_locales' : 'rb_top');
}
if (isset($rb[$chemin])) {
	header('Content-Type: application/json');
	if ($rb[$chemin] === '') {
		echo json_encode(array('type' => 7, 'data' => array()));
	} elseif ($chemin == '/ZidooMusicControl/v2/getRBCategoryStations' && isset($_GET['offset']) && intval($_GET['offset']) > 0) {
		echo json_encode(array('type' => 7, 'offset' => intval($_GET['offset']), 'data' => array()));
	} else {
		readfile(__DIR__ . '/fixtures/' . $rb[$chemin] . '_dmpa10_reel.json');
	}
	return true;
}
// Radio Paradise, Hotmix et BBC (format relevé, adresses des flux factices) ; lecture : station inconnue refusée (805).
$rs = array('/ZidooMusicControl/v2/getRPChannel' => 'rp', '/ZidooMusicControl/v2/getHotMixRadioList' => 'hotmix', '/ZidooMusicControl/v2/getBBCRadioList' => 'bbc');
if (isset($rs[$chemin])) {
	header('Content-Type: application/json');
	$noms = array(
		'rp' => array(0 => 'The Main Mix', 1 => 'Mellow Mix', 2 => 'RockIt!', 3 => 'The Globe', 5 => 'Beyond...', 9 => 'Velvet', 13 => 'ParaSoul', 42 => 'Serenity', 945 => 'KFAT'),
		'hotmix' => array(1 => "2010's", 2 => "2000's", 3 => "90's", 4 => "80's", 5 => 'Lounge', 6 => 'Jazz', 7 => 'Une station au nom vraiment très long pour vérifier la coupure du texte'),
		'bbc' => array(24939 => 'BBC Radio 1', 24940 => 'BBC Radio 2', 44491 => 'BBC Radio 6 Music'),
	)[$rs[$chemin]];
	// Hotmix : 163 stations, pour vérifier la lecture de la seconde page
	for ($i = 8; $rs[$chemin] === 'hotmix' && $i <= 163; $i++) {
		$noms[$i] = 'Hotmix ' . $i;
	}
	$data = array();
	foreach ($noms as $n => $nom) {
		$data[] = $rs[$chemin] === 'rp'
			? array('chan' => (string) $n, 'image' => 'https://img.radioparadise.com/channels/0/' . $n . '/cover_512x512/0.jpg', 'stream_name' => 'canal-' . $n, 'title' => $nom)
			: array('category' => array('0'), 'enable' => true, 'icon' => 'http://' . ($rs[$chemin] === 'bbc' ? 'cdn-profiles.tunein.com' : 'music.eversolo.com') . '/factice-' . $n . '.jpg', 'id' => $n, 'isFavorite' => false, 'name' => $nom, 'trueId' => (string) $n, 'url' => 'https://flux.invalid/secret-' . $n);
	}
	if ($rs[$chemin] !== 'rp') {
		$data = array_slice($data, intval($_GET['start'] ?? 0), intval($_GET['count'] ?? 160));
	}
	echo json_encode(array('status' => 200, 'data' => $data));
	return true;
}
if (in_array($chemin, array('/ZidooMusicControl/v2/playRPStation', '/ZidooMusicControl/v2/playHotMixMusic', '/ZidooMusicControl/v2/playBBCMusic'), true)) {
	header('Content-Type: application/json');
	$id = $chemin == '/ZidooMusicControl/v2/playRPStation' ? ($_GET['channel'] ?? '') : ($_GET['id'] ?? '');
	echo json_encode($id === '' || $id === '999999' ? array('status' => 805, 'msg' => 'The parameter is error or no parameter is submitted') : array('status' => 200, 'recu' => $_SERVER['REQUEST_URI']));
	return true;
}
// Historique tenu par le lecteur, paroles et favoris (relevés DMP-A10, adresses de flux masquées ; paroles synthétiques)
$h24 = array('/ZidooMusicControl/v2/getRecentlyPlayedMusicList' => 'getRecentlyPlayedMusicList_dmpa10_reel.json', '/ZidooMusicControl/v2/getPlayQueueTab' => 'getPlayQueueTab_dmpa10_reel.json',
	'/ZidooMusicControl/v2/getPlayQueueHistory' => 'getPlayQueueHistory_dmpa10_reel.json', '/ZidooMusicControl/v2/searchSongLyrics' => 'searchSongLyrics_dmpa10_reel.json',
	'/ZidooMusicControl/v2/getSearchLyricByIndex' => 'getSearchLyricByIndex_synthetique.json');
if (isset($h24[$chemin])) {
	header('Content-Type: application/json');
	// Dernière file avec un titre SoundCloud et un titre Amazon Music, absents des récents (vu sur le lecteur)
	if ($chemin === '/ZidooMusicControl/v2/getPlayQueueHistory' && ($_GET['fileName'] ?? '') === 'queue1797705104493') {
		$file = json_decode(file_get_contents(__DIR__ . '/fixtures/' . $h24[$chemin]), true);
		$file['array'][] = array('id' => 501, 'title' => 'Titre SoundCloud', 'artist' => 'Artiste S', 'duration' => 180000, 'sourceType' => 22, 'trackId' => '293');
		$file['array'][] = array('id' => -502, 'title' => 'Titre Amazon', 'artist' => 'Artiste A', 'duration' => 200000, 'sourceType' => 11, 'trackId' => 'B0AAAAAAA1');
		echo json_encode($file);
		return true;
	}
	readfile(__DIR__ . '/fixtures/' . $h24[$chemin]);
	return true;
}
if ($chemin == '/ZidooMusicControl/v2/getLyric') {
	// Paroles présentes pour le titre d'identifiant 1 seulement ; sinon 805 comme le vrai lecteur
	if (isset($_GET['id']) && $_GET['id'] === '1') {
		header('Content-Type: text/plain; charset=utf-8');
		readfile(__DIR__ . '/fixtures/getLyric_synthetique.lrc');
	} else {
		header('Content-Type: application/json');
		echo '{"status":805,"msg":"no lyric"}';
	}
	return true;
}
if (in_array($chemin, array('/ZidooMusicControl/v2/getFavorites', '/ZidooMusicControl/v2/getFavoriteAlbums', '/ZidooMusicControl/v2/getFavoriteArtists', '/ZidooMusicControl/v2/getFavoriteComposers'), true)) {
	// EVS_SIM_FAVORIS=1 : deux albums favoris factices ; sinon listes vides
	header('Content-Type: application/json');
	$albums = getenv('EVS_SIM_FAVORIS') === '1' && $chemin == '/ZidooMusicControl/v2/getFavoriteAlbums' ? array(array('id' => 7, 'name' => 'Album factice', 'artist' => 'Groupe factice'), array('id' => 8, 'name' => 'Autre album', 'artist' => 'Artiste test')) : array();
	echo json_encode(array('id' => 0, 'start' => 0, 'count' => 10, 'total' => count($albums), 'array' => $albums));
	return true;
}
// Favori de la bibliothèque : appels journalisés
if ($chemin === '/ZidooMusicControl/v2/favor') {
	header('Content-Type: application/json');
	file_put_contents(sys_get_temp_dir() . '/evs_sim_journal.txt', basename($chemin) . ' ' . $_SERVER['QUERY_STRING'] . "\n", FILE_APPEND);
	echo json_encode(array('status' => 200));
	return true;
}
// Bibliothèque, dossiers, Laut.fm et niveaux audio (fixtures synthétiques d'après les captures) ;
// les écritures (playMusic, addLocalSongsToPlayQueue, Laut.fm) sont notées dans evs_sim_journal_025.txt
$b25 = array('/ZidooMusicControl/v2/getFolders' => 'getFolders', '/ZidooMusicControl/v2/searchMusic' => 'searchMusic', '/ZidooMusicControl/v2/searchArtist' => 'searchArtist',
	'/ZidooMusicControl/v2/getArtistAlbums' => 'getArtistAlbums', '/ZidooMusicControl/v2/getAlbumMusics' => 'getAlbumMusics', '/ZidooMusicControl/v2/getRecentlyAddedAlbums' => 'getRecentlyAddedAlbums',
	'/ZidooMusicControl/v2/getLAutFmFavoriteList' => 'getLAutFmFavoriteList', '/ZidooMusicControl/v2/getLAutFmRecordsList' => 'getLAutFmRecordsList',
	'/ZidooMusicControl/v2/getVuData' => 'getVuData', '/ZidooMusicControl/v2/getSpectrumData' => 'getSpectrumData');
if ($chemin == '/ZidooMusicControl/v2/getDirectoryMusics') {
	$b25[$chemin] = (isset($_GET['uri']) && $_GET['uri'] !== '') ? 'getDirectoryMusics_album' : 'getDirectoryMusics_racine';
}
if ($chemin == '/ZidooMusicControl/v2/getVuData' && !isset($_GET['type'])) {
	header('Content-Type: application/json');
	echo '{"available":false,"leftVoltage":0,"rightVoltage":0}';
	return true;
}
if (isset($b25[$chemin])) {
	header('Content-Type: application/json');
	readfile(__DIR__ . '/fixtures/' . $b25[$chemin] . '_synthetique.json');
	return true;
}
if (in_array($chemin, array('/ZidooMusicControl/v2/addLocalSongsToPlayQueue', '/ZidooMusicControl/v2/playLAutFmStation', '/ZidooMusicControl/v2/getLAutFmFavoriteOrCancel'), true)
	|| ($chemin == '/ZidooMusicControl/v2/playMusic' && isset($_GET['type']) && in_array($_GET['type'], array('4', '9'), true))) {
	file_put_contents(sys_get_temp_dir() . '/evs_sim_journal_025.txt', $chemin . '?' . $_SERVER['QUERY_STRING'] . "\n", FILE_APPEND);
	header('Content-Type: application/json');
	echo '{"status":200}';
	return true;
}
if ($chemin == '/ZidooMusicControl/v2/checkLAutFmFavorite') {
	header('Content-Type: application/json');
	echo json_encode(array('code' => 200, 'status' => 'success', 'data' => array('favor' => isset($_GET['stream_url']) && strpos($_GET['stream_url'], 'jazz') !== false)));
	return true;
}
if ($chemin == '/ZidooMusicControl/v2/playRBStation') {
	header('Content-Type: application/json');
	echo json_encode(array('status' => 805, 'msg' => 'The parameter is error or no parameter is submitted', 'recu' => $_SERVER['REQUEST_URI']));
	return true;
}
// Réglages avancés (lecture seule), réponses réelles DMP-A10 (v1.6.15, MAC et IP absentes) ;
// variable d'environnement EVS_SIM_PROFILS=8 : cas chargé (8 profils d'égaliseur, noms longs, entrées au DSP actif)
$rg = array(
	'/SystemSettings/getSystemSettings' => 'getSystemSettings', '/SystemSettings/audioSettings/getXlrOutputOption' => 'getXlrOutputOption',
	'/SystemSettings/audioSettings/getSubOutputOption' => 'getSubOutputOption', '/SystemSettings/audioSettings/getSpdifOutputOption' => 'getSpdifOutputOption',
	'/SystemSettings/audioSettings/getUsbDacOutputOption' => 'getUsbDacOutputOption', '/SystemSettings/audioSettings/getARCOutputList' => 'getARCOutputList',
	'/SystemSettings/audioSettings/getAnalogInputOption' => 'getAnalogInputOption', '/ZidooMusicControl/v2/getDSPPresetList' => 'getDSPPresetList',
);
$charge = getenv('EVS_SIM_PROFILS') === '8';
if ($chemin == '/ZidooMusicControl/v2/getDSPSourceInList') {
	$rg[$chemin] = ((isset($_GET['isDSP']) && $_GET['isDSP'] === '0') ? 'getDSPSourceInList-dsp0' : 'getDSPSourceInList-dsp1' . ($charge ? '-8profils' : ''));
} elseif ($chemin == '/ZidooMusicControl/v2/getDSPConfigList') {
	$rg[$chemin] = (isset($_GET['isDSP']) && $_GET['isDSP'] === 'false') ? 'getDSPConfigList-false' : 'getDSPConfigList-true' . ($charge ? '-8profils' : '');
} elseif ($chemin == '/ZidooMusicControl/v2/getDSPConfigXY') {
	// Courbe d'un profil : fixture getDSPConfigXY-id<id> si elle existe, sinon 805 (le plugin se rabat sur les bandes GEQ)
	$rg[$chemin] = (isset($_GET['id']) && ctype_digit((string) $_GET['id']) && is_file(__DIR__ . '/fixtures/reglages/getDSPConfigXY-id' . $_GET['id'] . '.json')) ? 'getDSPConfigXY-id' . $_GET['id'] : '';
} elseif ($chemin == '/ZidooMusicControl/v2/getDSPCurrentSource') {
	// Le vrai lecteur répond 805 avec isDSP=false
	$rg[$chemin] = (isset($_GET['isDSP']) && $_GET['isDSP'] === 'true') ? 'getDSPCurrentSource-true' . ($charge ? '-8profils' : '') : '';
}
// Pages de listes (getXxx → fixture du même nom) et écritures avec état gardé dans un fichier (php -S ne garde rien en mémoire)
$etatFichier = sys_get_temp_dir() . '/evs_sim_etat_' . (getenv('EVS_SIM_ID') ?: 'defaut') . '.json';
$etat = is_file($etatFichier) ? json_decode(file_get_contents($etatFichier), true) : array();
if (!is_array($etat)) {
	$etat = array();
}
if ($chemin == '/__reset') {
	@unlink($etatFichier);
	header('Content-Type: application/json');
	echo '{"status":200}';
	return true;
}
if (!isset($rg[$chemin]) && strpos($chemin, '/SystemSettings/') === 0 && is_file(__DIR__ . '/fixtures/reglages/' . basename($chemin) . '.json')) {
	$rg[$chemin] = basename($chemin);
}
// Écriture (…/setXxx?index= ou ?switch=) : 805 si le paramètre est faux, état gardé sinon ; EVS_SIM_IGNORE=fragment : répond 200 sans rien changer ;
// EVS_SIM_SWITCH=num : le « lecteur » n'accepte que 1 / 0 pour les interrupteurs (true / false par défaut)
if (preg_match('#^/SystemSettings/(audioSettings|playSettings)/.*/?set[A-Za-z0-9_]+$#', $chemin)) {
	header('Content-Type: application/json');
	$formatNum = getenv('EVS_SIM_SWITCH') === 'num';
	$bon = false;
	if (isset($_GET['index']) && ctype_digit((string) $_GET['index'])) {
		$bon = true;
	} elseif (isset($_GET['switch']) && in_array((string) $_GET['switch'], $formatNum ? array('1', '0') : array('true', 'false'), true)) {
		$bon = true;
	}
	if (!$bon) {
		echo json_encode(array('status' => 805, 'msg' => 'The parameter is error or no parameter is submitted'));
		return true;
	}
	$ignore = getenv('EVS_SIM_IGNORE');
	if (!($ignore && strpos($chemin, $ignore) !== false)) {
		$etat[$chemin] = isset($_GET['index']) ? (int) $_GET['index'] : (in_array((string) $_GET['switch'], array('true', '1'), true));
		file_put_contents($etatFichier, json_encode($etat));
	}
	file_put_contents(sys_get_temp_dir() . '/evs_sim_journal.txt', $chemin . '?' . $_SERVER['QUERY_STRING'] . "\n", FILE_APPEND);
	echo json_encode(array('status' => 200));
	return true;
}
// SetDSPSource(id, sourceType, enable, eqId, isDSP) ; 805 si un paramètre manque ou est faux, état gardé sinon
// (EVS_SIM_IGNORE=setDSPSource : répond 200 sans rien changer)
if ($chemin == '/ZidooMusicControl/v2/setDSPSource') {
	header('Content-Type: application/json');
	$ok = isset($_GET['id'], $_GET['sourceType'], $_GET['enable'], $_GET['eqId'], $_GET['isDSP']) && ctype_digit((string) $_GET['id']) && ctype_digit((string) $_GET['eqId'])
		&& in_array((string) $_GET['enable'], array('0', '1'), true) && in_array((string) $_GET['isDSP'], array('0', '1'), true) && preg_match('/^[A-Za-z0-9_]+$/', (string) $_GET['sourceType']);
	if (!$ok) {
		echo json_encode(array('status' => 805, 'msg' => 'The parameter is error or no parameter is submitted'));
		return true;
	}
	$ignore = getenv('EVS_SIM_IGNORE');
	if (!($ignore && strpos($chemin, $ignore) !== false)) {
		$etat['dsp_' . $_GET['isDSP'] . '_' . $_GET['id']] = array('enable' => $_GET['enable'] === '1', 'eqId' => (int) $_GET['eqId']);
		file_put_contents($etatFichier, json_encode($etat));
	}
	file_put_contents(sys_get_temp_dir() . '/evs_sim_journal.txt', $chemin . '?' . $_SERVER['QUERY_STRING'] . "\n", FILE_APPEND);
	echo json_encode(array('status' => 200));
	return true;
}
// Édition des profils DSP / égaliseur : addDSPConfig, renameDSPConfig, deleteDSPConfig, setDSPPresetEQ, getDSPConfig.
// État gardé dans /tmp/evs-sim-profils.json (supprimer ce fichier pour repartir des profils de la fixture)
$profilsFichier = sys_get_temp_dir() . '/evs-sim-profils.json';
$profilsEtat = is_file($profilsFichier) ? json_decode(file_get_contents($profilsFichier), true) : array();
if (!is_array($profilsEtat)) {
	$profilsEtat = array();
}
// Playlists de l'appareil, leurs titres (fictifs) et le retrait d'un titre (les retraits sont gardés dans un fichier temporaire)
$plFichier = sys_get_temp_dir() . '/evs_sim_retraits.json';
$plRetraits = is_file($plFichier) ? (array) json_decode(file_get_contents($plFichier), true) : array();
// Playlist « Favoris » (id 3), lue dans un fichier temporaire (à effacer après l'essai) ; le plugin la reprend une fois et n'y écrit plus
$favFichier = sys_get_temp_dir() . '/evs_sim_favoris.json';
$favTitres = is_file($favFichier) ? (array) json_decode(file_get_contents($favFichier), true) : null;
// Ajouts comptés seulement si le fichier existe (à effacer après l'essai) : n (id => titres ajoutés), listes (id => nom des playlists en plus), pleines (id qui acceptent sans rien compter) ;
// facultatifs : refuse (numéros d'albums refusés), lent (true : les titres d'un album arrivent un par un, à chaque lecture des playlists), garde (true : suppression refusée)
$ajFichier = sys_get_temp_dir() . '/evs_sim_ajouts.json';
$ajouts = is_file($ajFichier) ? json_decode(file_get_contents($ajFichier), true) : null;
$ajCompter = function ($id, $nom = null) use ($ajFichier, &$ajouts) {
	if ($ajouts === null) { return; }
	if ($nom !== null) { $ajouts['listes'][max(array_merge(array(9), array_keys($ajouts['listes']))) + 1] = $nom; }
	elseif (!in_array((int) $id, $ajouts['pleines'], true)) { $ajouts['n'][$id] = ($ajouts['n'][$id] ?? 0) + 1; }
	file_put_contents($ajFichier, json_encode($ajouts));
};
// Titres d'un album Qobuz ajouté en entier (essai) : numéros propres au service, rangés par nom et non dans l'ordre de l'album
$plAlbum = array();
foreach (json_decode(file_get_contents(__DIR__ . '/fixtures/deezer_album_synthetique.json'), true)['titres']['data'] as $n => $t) {
	$plAlbum[] = array('id' => 900 + $n, 'title' => $t['title'], 'artist' => $t['artist']['name'], 'duration' => $t['duration'] * 1000 + 400, 'trackId' => (string) (52000000 + $n), 'sourceType' => 10, 'uri' => 'https://jeton-secret.exemple.invalid/qobuz/track/' . $n);
}
usort($plAlbum, function ($a, $b) { return strcmp($a['title'], $b['title']); });
$plTitres = function ($id) use ($plRetraits, $favTitres, $ajouts, $plAlbum) {
	if (isset($ajouts['albums'][$id])) { return array_slice($plAlbum, 0, $ajouts['n'][$id]); }
	if ($id === 3 && $favTitres !== null) { return $favTitres; }
	$titres = array();
	$noms = array(1 => array('Matin calme', 'Blue in Green', 'Un titre au nom vraiment très long pour vérifier qu\'il passe à la ligne sans rien pousser dehors'), 2 => array('Night Drive'));
	foreach (isset($noms[$id]) ? $noms[$id] : array() as $n => $nom) {
		$idTitre = $id * 100 + $n + 1;
		if (!in_array($id . ':' . $idTitre, $plRetraits, true)) {
			$titres[] = array('id' => $idTitre, 'databaseId' => $idTitre, 'title' => $nom, 'artist' => 'Artiste ' . ($n + 1), 'duration' => 200000 + $n * 7000, 'uri' => '/chemin/secret', 'path' => 'smb://secret');
		}
	}
	return $titres;
};
// Suppression d'une playlist (capture)
if ($chemin === '/ZidooMusicControl/v2/deleteSongList') {
	header('Content-Type: application/json');
	$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
	file_put_contents(sys_get_temp_dir() . '/evs_sim_journal.txt', 'playlist deleteSongList ' . $id . ' « ' . ($ajouts['listes'][$id] ?? '?') . " »\n", FILE_APPEND);
	if (!empty($ajouts['garde'])) {
		echo json_encode(array('status' => 805));
		return true;
	}
	unset($ajouts['listes'][$id], $ajouts['n'][$id], $ajouts['albums'][$id]);
	file_put_contents($ajFichier, json_encode($ajouts));
	echo json_encode(array('status' => 200));
	return true;
}
if (in_array($chemin, array('/ZidooMusicControl/v2/getSongLists', '/ZidooMusicControl/v2/getSongListMusics', '/ZidooMusicControl/v2/removeSongFromSongList'), true)) {
	header('Content-Type: application/json');
	if ($chemin === '/ZidooMusicControl/v2/getSongLists') {
		$plus = array();
		foreach (!empty($ajouts['lent']) ? array_keys($ajouts['albums'] ?? array()) : array() as $id) {
			$ajouts['n'][$id] = min(count($plAlbum), $ajouts['n'][$id] + 1);
			file_put_contents($ajFichier, json_encode($ajouts));
		}
		foreach ($ajouts['listes'] ?? array() as $id => $nom) { $plus[] = array('count' => $ajouts['n'][$id] ?? 0, 'obj' => array('id' => (int) $id, 'name' => $nom)); }
		echo json_encode(array_merge(array(array('count' => count($plTitres(1)) + ($ajouts['n'][1] ?? 0), 'obj' => array('id' => 1, 'name' => 'Essai')), array('count' => count($plTitres(2)) + ($ajouts['n'][2] ?? 0), 'obj' => array('id' => 2, 'name' => 'Route'))),
			$favTitres === null ? array() : array(array('count' => count($favTitres), 'obj' => array('id' => 3, 'name' => 'Favoris'))), $plus));
	} elseif ($chemin === '/ZidooMusicControl/v2/getSongListMusics') {
		$titres = $plTitres(intval(isset($_GET['id']) ? $_GET['id'] : 0));
		echo json_encode($titres ? array('total' => count($titres), 'array' => array_slice($titres, intval(isset($_GET['start']) ? $_GET['start'] : 0), intval(isset($_GET['count']) ? $_GET['count'] : 60))) : array('status' => 805));
	} else {
		if (!isset($_GET['audioId'], $_GET['sheetId'])) {
			echo json_encode(array('status' => 805));
			return true;
		}
		$plRetraits[] = intval($_GET['sheetId']) . ':' . intval($_GET['audioId']);
		file_put_contents($plFichier, json_encode($plRetraits));
		echo json_encode(array('status' => 200));
	}
	return true;
}
// Podcasts (Top et recherche réels réduits, historique et abonnements synthétiques avec une émission de Spreaker), lectures journalisées sans adresse
$pod = array('getTopPodcast' => 'getTopPodcast_extrait_dmpa10_reel', 'getSearchPodcasts' => 'getSearchPodcasts_science_extrait_dmpa10_reel', 'getTopPodcastInfo' => 'getTopPodcastInfo_dmpa10_reel', 'getPodcastSubscriptionStatus' => 'getPodcastSubscriptionStatus_dmpa10_reel');
$appel = basename($chemin);
if (isset($pod[$appel])) {
	header('Content-Type: application/json');
	readfile(__DIR__ . '/fixtures/' . $pod[$appel] . '.json');
	return true;
}
if (in_array($appel, array('getOnlineSubscribedPodcasts', 'getPodcastPlayHistory', 'getPodcastRecentlyUpdated'), true)) {
	header('Content-Type: application/json');
	$suivis = array(array('title' => 'Histoires du soir', 'feedUrl' => 'https://www.spreaker.com/show/102/episodes/feed'), array('title' => 'Autre podcast', 'feedUrl' => 'https://exemple.invalid/flux.xml'));
	echo json_encode(array('status' => 200, 'data' => $suivis));
	return true;
}
if ($appel === 'playPodcastMusic' || ($appel === 'playAppleMusicSongs' && isset($_GET['playType']) && $_GET['playType'] === '1')) {
	header('Content-Type: application/json');
	$j = json_decode((string) ($_GET['playJson'] ?? ''), true);
	file_put_contents(sys_get_temp_dir() . '/evs_sim_journal.txt', $appel . ($appel === 'playPodcastMusic' ? ' ' . parse_url((string) $_GET['feedUrl'], PHP_URL_HOST) : ' album ' . (int) $_GET['parentId'] . ' titre ' . (int) ($j['songId'] ?? 0) . ' type ' . (int) $_GET['type'] . ' playlist ' . (int) $_GET['playlistId']) . "\n", FILE_APPEND);
	echo json_encode(array('status' => 200));
	return true;
}
// Playlist d'Apple Music entière (relevés : playType 3, type 0, parentId « pl.… »), avec un de ses titres
if ($chemin === '/ZidooMusicControl/v2/playAppleMusicSongs' && isset($_GET['playType']) && $_GET['playType'] === '3') {
	header('Content-Type: application/json');
	$j = isset($_GET['playJson']) ? json_decode((string) $_GET['playJson'], true) : null;
	if (!is_array($j) || empty($j['songId']) || empty($_GET['parentId'])) {
		echo json_encode(array('status' => 805, 'msg' => 'The parameter is error or no parameter is submitted'));
		return true;
	}
	file_put_contents(sys_get_temp_dir() . '/evs_sim_journal.txt', 'playAppleMusicSongs liste ' . $_GET['parentId'] . ' titre ' . $j['songId'] . ' ' . ($j['librarySongId'] ?? '') . ' biblio ' . $_GET['isLibrary'] . ' type ' . (int) $_GET['type'] . ' playlist ' . (int) $_GET['playlistId'] . "\n", FILE_APPEND);
	echo json_encode(array('status' => 200));
	return true;
}
// Ajout d'un titre Apple Music à une playlist (relevé : playType 6, type 4)
if ($chemin === '/ZidooMusicControl/v2/playAppleMusicSongs' && isset($_GET['playType']) && $_GET['playType'] === '6') {
	header('Content-Type: application/json');
	$j = isset($_GET['playJson']) ? json_decode((string) $_GET['playJson'], true) : null;
	if (!is_array($j) || empty($j['songId']) || empty($_GET['playlistId']) || ($_GET['type'] ?? '') !== '4') {
		echo json_encode(array('status' => 805, 'msg' => 'The parameter is error or no parameter is submitted'));
		return true;
	}
	$ajCompter($_GET['playlistId']);
	file_put_contents(sys_get_temp_dir() . '/evs_sim_journal.txt', 'playlist playAppleMusicSongs ' . (int) $_GET['playlistId'] . ' ' . preg_replace('/[^0-9]/', '', (string) $j['songId']) . "\n", FILE_APPEND);
	echo json_encode(array('status' => 200));
	return true;
}
// Album entier ajouté à une playlist, sans titre de départ (essai)
if ($chemin === '/ZidooMusicControl/v2/addAirAbleMusicListToPlayQueue' && ($_GET['type'] ?? '') === '4' && preg_match('#^https://[^/]+/[a-z]+/album/([A-Za-z0-9]+)$#', (string) ($_GET['playlistUrl'] ?? ''), $album) === 1) {
	header('Content-Type: application/json');
	$id = intval($_GET['playlistId'] ?? 0);
	file_put_contents(sys_get_temp_dir() . '/evs_sim_journal.txt', 'playlist album ' . $album[1] . ' ' . $id . "\n", FILE_APPEND);
	if (($_GET['musicJson'] ?? null) !== '' || ($_GET['trackUrl'] ?? null) !== '' || !isset($ajouts['listes'][$id]) || in_array($album[1], $ajouts['refuse'] ?? array(), true)) {
		echo json_encode(array('status' => 805));
		return true;
	}
	$ajouts['albums'][$id] = $album[1];
	$ajouts['n'][$id] = empty($ajouts['lent']) ? count($plAlbum) : 0;
	file_put_contents($ajFichier, json_encode($ajouts));
	echo json_encode(array('status' => 200));
	return true;
}
// Ajout d'un titre à une playlist de l'appareil (relevés) ; chaque appel est journalisé (sans adresse) pour les tests
if (in_array($chemin, array('/ZidooMusicControl/v2/addAudioToSongList', '/ZidooMusicControl/v2/addSongList', '/ZidooMusicControl/v2/addAirAbleMusicListToPlayQueue'), true)) {
	header('Content-Type: application/json');
	$bon = ($chemin === '/ZidooMusicControl/v2/addSongList') ? isset($_GET['name']) && $_GET['name'] !== ''
		: (($chemin === '/ZidooMusicControl/v2/addAudioToSongList') ? isset($_GET['id'], $_GET['songListId'])
		: (isset($_GET['musicJson'], $_GET['trackUrl'], $_GET['playlistId'], $_GET['type']) && is_array(json_decode((string) $_GET['musicJson'], true))));
	if (!$bon) {
		echo json_encode(array('status' => 805, 'msg' => 'The parameter is error or no parameter is submitted'));
		return true;
	}
	if ($chemin === '/ZidooMusicControl/v2/addSongList') { $ajCompter(0, $_GET['name']); }
	else { $ajCompter($_GET['songListId'] ?? $_GET['playlistId']); }
	file_put_contents(sys_get_temp_dir() . '/evs_sim_journal.txt', 'playlist ' . basename($chemin) . ($chemin === '/ZidooMusicControl/v2/addSongList' ? ' ' . $_SERVER['QUERY_STRING'] : '') . ' ' . (isset($_GET['songListId']) ? (int) $_GET['songListId'] : (isset($_GET['playlistId']) ? (int) $_GET['playlistId'] : 0)) . "\n", FILE_APPEND);
	// addSongList répond {status: 0, msg: success} sur le vrai lecteur (relevé)
	echo json_encode($chemin === '/ZidooMusicControl/v2/addSongList' ? array('status' => 0, 'msg' => 'success') : array('status' => 200));
	return true;
}
if (in_array($chemin, array('/ZidooMusicControl/v2/addDSPConfig', '/ZidooMusicControl/v2/renameDSPConfig', '/ZidooMusicControl/v2/deleteDSPConfig', '/ZidooMusicControl/v2/setDSPPresetEQ', '/ZidooMusicControl/v2/getDSPConfig', '/ZidooMusicControl/v2/saveDSPConfig', '/ZidooMusicControl/v2/changeDSPDelayValue'), true)) {
	header('Content-Type: application/json');
	$mauvais = array('status' => 805, 'msg' => 'The parameter is error or no parameter is submitted');
	$dspVal = isset($_GET['isDSP']) ? (string) $_GET['isDSP'] : '';
	$id = (isset($_GET['id']) && ctype_digit((string) $_GET['id'])) ? (int) $_GET['id'] : -1;
	$nom = isset($_GET['name']) ? (string) $_GET['name'] : '';
	$cle = $dspVal . '_' . $id;
	$action = basename($chemin);
	if ($action === 'saveDSPConfig') {
		$cj = isset($_GET['dspConfig']) ? json_decode((string) $_GET['dspConfig'], true) : null;
		if (!is_array($cj) || !isset($cj['id']) || !in_array($dspVal, array('0', '1'), true)) {
			echo json_encode($mauvais);
			return true;
		}
		$profilsEtat['configs'][$dspVal . '_' . (int) $cj['id']] = $cj;
		file_put_contents($profilsFichier, json_encode($profilsEtat));
		file_put_contents(sys_get_temp_dir() . '/evs_sim_journal.txt', $chemin . "\n", FILE_APPEND);
		echo json_encode(array('status' => 200));
		return true;
	}
	if ($action === 'changeDSPDelayValue') {
		// Distance d'une voie (type 0 gauche, 1 droite), isEdit=1 : appliquée ; journalisée pour les tests
		if ($id < 0 || !isset($_GET['type'], $_GET['value'], $_GET['isEdit'])) {
			echo json_encode($mauvais);
			return true;
		}
		file_put_contents(sys_get_temp_dir() . '/evs_sim_journal.txt', 'delai ' . (int) $_GET['type'] . '=' . (int) $_GET['value'] . "\n", FILE_APPEND);
		echo json_encode(array('status' => '200', 'unit' => 0, 'delayUnit' => 'cm'));
		return true;
	}
	if ($action === 'getDSPConfig') {
		foreach (isset($profilsEtat['configs']) ? $profilsEtat['configs'] : array() as $cj) {
			if ((int) $cj['id'] === $id) {
				echo json_encode(array('status' => 200, 'dspConfig' => $cj));
				return true;
			}
		}
		foreach (array('getDSPConfigList-true' . ($charge ? '-8profils' : ''), 'getDSPConfigList-false') as $f) {
			$cfg = json_decode(file_get_contents(__DIR__ . '/fixtures/reglages/' . $f . '.json'), true);
			foreach ($cfg['dspConfig'] as $c) {
				if ((int) $c['id'] === $id) {
					echo json_encode(array('status' => 200, 'dspConfig' => $c));
					return true;
				}
			}
		}
		foreach (isset($profilsEtat['ajoutes']) ? $profilsEtat['ajoutes'] : array() as $a) {
			if ((int) $a['id'] === $id) {
				echo json_encode(array('status' => 200, 'dspConfig' => array('id' => $id, 'name' => $a['name'])));
				return true;
			}
		}
		echo json_encode($mauvais);
		return true;
	}
	if (!in_array($dspVal, array('0', '1'), true) && $action !== 'setDSPPresetEQ') {
		echo json_encode($mauvais);
		return true;
	}
	if ($action === 'addDSPConfig' && $nom !== '') {
		$profilsEtat['ajoutes'][] = array('id' => 100 + count(isset($profilsEtat['ajoutes']) ? $profilsEtat['ajoutes'] : array()), 'name' => $nom, 'isDSP' => $dspVal);
	} elseif ($action === 'renameDSPConfig' && $id >= 0 && $nom !== '') {
		$profilsEtat['renommes'][$cle] = $nom;
	} elseif ($action === 'deleteDSPConfig' && $id >= 0) {
		$profilsEtat['supprimes'][] = $cle;
	} elseif ($action === 'setDSPPresetEQ' && $id >= 0 && isset($_GET['type']) && ctype_digit((string) $_GET['type'])) {
		$profilsEtat['presets'][(string) $id] = (int) $_GET['type'];
	} else {
		echo json_encode($mauvais);
		return true;
	}
	file_put_contents($profilsFichier, json_encode($profilsEtat));
	file_put_contents(sys_get_temp_dir() . '/evs_sim_journal.txt', $chemin . '?' . $_SERVER['QUERY_STRING'] . "\n", FILE_APPEND);
	echo json_encode(array('status' => 200));
	return true;
}
// Applique l'état gardé aux réponses : index courant d'une liste, interrupteur, curseur (valeur calculée entre ses libellés de début et de fin)
function evs_etat($donnees, $etat) {
	$racine = function ($url) {
		return preg_replace('/\?.*$/', '', (string) $url);
	};
	if (isset($donnees['url'], $donnees['currentIndex']) && isset($etat[$racine($donnees['url'])])) {
		$donnees['currentIndex'] = $etat[$racine($donnees['url'])];
	}
	$rubriques = isset($donnees['settings']) ? $donnees['settings'] : array(array('items' => isset($donnees['items']) ? $donnees['items'] : array()));
	foreach ($rubriques as $r => $rubrique) {
		foreach (isset($rubrique['items']) ? $rubrique['items'] : array() as $i => $item) {
			// Interrupteur intégré à un curseur (« Protection du volume ») : son état est gardé sous sa propre adresse
			if (isset($item['itemSettings']['url']) && isset($etat[$racine($item['itemSettings']['url'])])) {
				$item['itemSettings']['switchStatus'] = (bool) $etat[$racine($item['itemSettings']['url'])];
				if (isset($donnees['settings'])) {
					$donnees['settings'][$r]['items'][$i] = $item;
				} else {
					$donnees['items'][$i] = $item;
				}
			}
			$cle = $racine(isset($item['url']) ? $item['url'] : '');
			if (!isset($etat[$cle])) {
				continue;
			}
			if (isset($item['switchStatus'])) {
				$item['switchStatus'] = (bool) $etat[$cle];
			} elseif (isset($item['currentProgress'])) {
				$item['currentProgress'] = $etat[$cle];
				$bas = floatval($item['startTitle']);
				$haut = floatval($item['endTitle']);
				$milieu = $bas == $haut; // équilibre : 0 au milieu, valeur sans signe
				$bas = $milieu ? -$haut : $bas;
				$db = round($bas + $etat[$cle] * ($haut - $bas) / $item['maxProgress'], 1);
				$db = $milieu ? abs($db) : $db;
				$texte = (($db == (int) $db) ? (int) $db : number_format($db, 1, '.', '')) . ' dB';
				$item['currentTitle'] = $texte;
				$item['selectTitle'] = $texte;
			}
			if (isset($donnees['settings'])) {
				$donnees['settings'][$r]['items'][$i] = $item;
			} else {
				$donnees['items'][$i] = $item;
			}
		}
	}
	return $donnees;
}
if (isset($rg[$chemin])) {
	header('Content-Type: application/json');
	if ($rg[$chemin] === '') {
		echo json_encode(array('status' => 805, 'msg' => 'The parameter is error or no parameter is submitted'));
	} else {
		$donnees = json_decode(file_get_contents(__DIR__ . '/fixtures/reglages/' . $rg[$chemin] . '.json'), true);
		// Signaux d'entrée analogique : l'adresse d'écriture reprend le paramètre type de la page demandée (page reconstituée, voir la fixture)
		if (basename($chemin) === 'getAnalogInputSignalMode' && isset($donnees['url'])) {
			$donnees['url'] = str_replace('type=1', 'type=' . (isset($_GET['type']) ? preg_replace('/[^0-9]/', '', $_GET['type']) : '1'), $donnees['url']);
		}
		// Lot D : l'entrée en cours reflète aussi l'état DSP gardé
		if ($chemin == '/ZidooMusicControl/v2/getDSPCurrentSource' && isset($donnees['dspSource']['id']) && isset($etat['dsp_1_' . $donnees['dspSource']['id']])) {
			$cfg = json_decode(file_get_contents(__DIR__ . '/fixtures/reglages/getDSPConfigList-true' . ($charge ? '-8profils' : '') . '.json'), true);
			$e = $etat['dsp_1_' . $donnees['dspSource']['id']];
			$donnees['dspSource']['enable'] = $e['enable'];
			$donnees['dspSource']['eqId'] = $e['eqId'];
			foreach (isset($cfg['dspConfig']) ? $cfg['dspConfig'] : array() as $c) {
				if ((int) $c['id'] === $e['eqId']) {
					$donnees['dspSource']['configName'] = $c['name'];
				}
			}
		}
		// Lot C : état DSP gardé (marche/arrêt et profil d'une entrée), nom du profil pris dans la liste des configurations
		if ($chemin == '/ZidooMusicControl/v2/getDSPSourceInList' && isset($donnees['eqSourceList'])) {
			$dspEntrees = !(isset($_GET['isDSP']) && $_GET['isDSP'] === '0');
			$configs = json_decode(file_get_contents(__DIR__ . '/fixtures/reglages/' . ($dspEntrees ? 'getDSPConfigList-true' . ($charge ? '-8profils' : '') : 'getDSPConfigList-false') . '.json'), true);
			$noms = array();
			foreach (isset($configs['dspConfig']) ? $configs['dspConfig'] : array() as $c) {
				$noms[(int) $c['id']] = $c['name'];
			}
			foreach ($donnees['eqSourceList'] as $i => $src) {
				$cle = 'dsp_' . ($dspEntrees ? '1' : '0') . '_' . $src['id'];
				if (isset($etat[$cle])) {
					$donnees['eqSourceList'][$i]['enable'] = $etat[$cle]['enable'];
					$donnees['eqSourceList'][$i]['eqId'] = $etat[$cle]['eqId'];
					$donnees['eqSourceList'][$i]['configName'] = isset($noms[$etat[$cle]['eqId']]) ? $noms[$etat[$cle]['eqId']] : '';
				}
			}
		}
		// Profils ajoutés, renommés ou supprimés depuis le plugin
		if ($chemin == '/ZidooMusicControl/v2/getDSPConfigList' && isset($donnees['dspConfig'])) {
			$v = (isset($_GET['isDSP']) && $_GET['isDSP'] === 'false') ? '0' : '1';
			$liste = array();
			foreach ($donnees['dspConfig'] as $c) {
				$k = $v . '_' . $c['id'];
				if (in_array($k, isset($profilsEtat['supprimes']) ? $profilsEtat['supprimes'] : array(), true)) {
					continue;
				}
				if (isset($profilsEtat['renommes'][$k])) {
					$c['name'] = $profilsEtat['renommes'][$k];
				}
				$liste[] = $c;
			}
			foreach (isset($profilsEtat['ajoutes']) ? $profilsEtat['ajoutes'] : array() as $a) {
				if ($a['isDSP'] === $v && !in_array($v . '_' . $a['id'], isset($profilsEtat['supprimes']) ? $profilsEtat['supprimes'] : array(), true)) {
					$modele = $donnees['dspConfig'][0];
					$modele['id'] = $a['id'];
					// Relevé : un profil créé a type 1 et une date de création, le profil d'origine a 0 et 0
					$modele['type'] = 1; $modele['createTime'] = 1766000000000 + $a['id'];
					$modele['name'] = isset($profilsEtat['renommes'][$v . '_' . $a['id']]) ? $profilsEtat['renommes'][$v . '_' . $a['id']] : $a['name'];
					$liste[] = $modele;
				}
			}
			$donnees['dspConfig'] = $liste;
		}
		echo json_encode(is_array($donnees) ? evs_etat($donnees, $etat) : $donnees);
	}
	return true;
}
// Commande inconnue : le vrai lecteur répond HTTP 200 avec un statut d'erreur dans le JSON
if ($chemin == '/ZidooMusicControl/v2/commandeInconnue') {
	header('Content-Type: application/json');
	echo json_encode(array('status' => 405, 'msg' => 'Method Not Allowed: commandeInconnue'));
	return true;
}
// Pochette et images de réglage (vignettes des thèmes de la molette) : petite PNG, servie sans type précis comme le fait parfois le lecteur
// Icône d'application (getAppIcon), servie pour Qobuz seulement pour tester le repli
if ($chemin == '/ZidooMusicControl/v2/getImage' || $chemin == '/SystemSettings/getItemSettingIcon' || ($chemin == '/ZidooControlCenter/Apps/getAppIcon' && isset($_GET['packageName']) && $_GET['packageName'] === 'com.qobuz.music')) {
	header('Content-Type: application/octet-stream');
	echo base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
	return true;
}
header('Content-Type: application/json');
// Luminosités (format relevé par l'intégration Home Assistant hchris1/Eversolo) ; menu de la molette : fixture réelle DMP-A10
$reglages = array(
	'/SystemSettings/displaySettings/getScreenBrightness' => array('currentValue' => 60),
	'/SystemSettings/displaySettings/getKnobBrightness' => array('currentValue' => 128),
);
if (isset($reglages[$chemin])) {
	echo json_encode($reglages[$chemin]);
	return true;
}
// File de lecture par pages (start, count), comme le vrai lecteur ; evs_sim_file.json : longue file, écrite par un test
if ($chemin == '/ZidooMusicControl/v2/getPlayQueue') {
	$longue = sys_get_temp_dir() . '/evs_sim_file.json';
	$file = json_decode((string) file_get_contents(is_file($longue) ? $longue : __DIR__ . '/fixtures/' . $fixtures[$chemin]), true);
	$file['total'] = count($file['array']);
	$file['array'] = array_slice($file['array'], (int) ($_GET['start'] ?? 0), (int) ($_GET['count'] ?? 50));
	echo json_encode($file);
	return true;
}
if (isset($fixtures[$chemin])) {
	readfile(__DIR__ . '/fixtures/' . $fixtures[$chemin]);
} elseif (strpos($chemin, '/ZidooMusicControl/') === 0 || strpos($chemin, '/ZidooControlCenter/') === 0 || strpos($chemin, '/SystemSettings/') === 0) {
	echo json_encode(array('status' => 200, 'recu' => $_SERVER['REQUEST_URI']));
} else {
	http_response_code(404);
}
