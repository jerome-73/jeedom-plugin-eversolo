<?php
/*
 * Banc de test du démon multi-lecteurs, hors Jeedom : php tests/simulateur/test_demon.php [T1 T3 …] [--comparer]
 *
 * Monte une arborescence Jeedom factice (jeedom_factice.php) avec le plugin, lance des faux lecteurs
 * (routeur.php) sur 127.0.0.11 et suivants, puis joue les scénarios T1 à T21 (T1 à T11 : analyse
 * « Démon Eversolo : plusieurs lecteurs et appels concurrents » ; T12 à T16 : verrou, extinction, volume, écran, clics rapides, relevé de l'écran ; T18 : re-clic plein écran ; T19 : réveil progressif ; T21 : volume pendant les lectures du démarrage ; T23 : « suivant » sans lecture en plus).
 * --comparer : rejoue aussi T1 à T5 avec le démon 0.1.7 (commit cc2889d) ; --ancien : seulement le 0.1.7.
 * Sortie : tableau des résultats, et rapport Markdown dans tests/simulateur/etat/rapport-demon.md.
 */

$depot = realpath(__DIR__ . '/../..');
$racine = sys_get_temp_dir() . '/evs-banc-' . getmypid();
$choix = array_values(array_filter(array_slice($argv, 1), function ($a) { return $a[0] != '-'; }));
$comparer = in_array('--comparer', $argv, true);
$resultats = array();
$serveurs = array();

// Les faux lecteurs sont sur 127.0.0.x : aucun proxy
foreach (array('http_proxy', 'https_proxy', 'HTTP_PROXY', 'HTTPS_PROXY', 'ALL_PROXY', 'all_proxy') as $v) {
	putenv($v);
}

/** Crée l'arborescence factice $nom avec le plugin du dépôt ('nouveau') ou celui du commit $commit ; retourne son chemin */
function arbre($nom, $commit = null) {
	global $depot, $racine;
	$a = $racine . '/' . $nom;
	exec('rm -rf ' . escapeshellarg($a));
	mkdir($a . '/core/php', 0777, true);
	mkdir($a . '/plugins/eversolo', 0777, true);
	mkdir($a . '/etat', 0777, true);
	copy(__DIR__ . '/jeedom_factice.php', $a . '/core/php/core.inc.php');
	if ($commit === null) {
		exec('cp -r ' . escapeshellarg($depot . '/core') . ' ' . escapeshellarg($depot . '/resources') . ' ' . escapeshellarg($depot . '/plugin_info') . ' ' . escapeshellarg($a . '/plugins/eversolo/'));
	} else {
		exec('cd ' . escapeshellarg($depot) . ' && git archive ' . escapeshellarg($commit) . ' core resources plugin_info | tar -x -C ' . escapeshellarg($a . '/plugins/eversolo'));
	}
	return $a;
}

/** Lance $n faux lecteurs (127.0.0.11…) qui écrivent dans $a/etat ; attend qu'ils répondent */
function lancerLecteurs($a, $n) {
	global $serveurs;
	arreterLecteurs();
	for ($i = 11; $i < 11 + $n; $i++) {
		$env = array('SIMU_NOM' => 'lecteur' . $i, 'SIMU_DOSSIER' => $a . '/etat', 'PHP_CLI_SERVER_WORKERS' => '4', 'PATH' => getenv('PATH'));
		$serveurs[] = proc_open(array('php', '-S', '127.0.0.' . $i . ':9529', __DIR__ . '/routeur.php'), array(array('file', '/dev/null', 'r'), array('file', '/dev/null', 'w'), array('file', '/dev/null', 'w')), $tubes, null, $env);
	}
	for ($i = 11; $i < 11 + $n; $i++) {
		for ($essai = 0; $essai < 50; $essai++) {
			$s = @fsockopen('127.0.0.' . $i, 9529, $no, $msg, 0.2);
			if ($s) { fclose($s); break; }
			usleep(100000);
		}
	}
	// Les requêtes d'attente ne doivent pas compter dans les journaux
	foreach (glob($a . '/etat/*.log') as $f) unlink($f);
}

/** Arrête tous les faux lecteurs */
function arreterLecteurs() {
	global $serveurs;
	foreach ($serveurs as $p) {
		$s = proc_get_status($p);
		if ($s['running']) {
			exec('pkill -TERM -P ' . intval($s['pid']));
			proc_terminate($p);
		}
		proc_close($p);
	}
	$serveurs = array();
}

/** Règle la panne du faux lecteur $i (11…) : normal, lent, muet, erreur, json_invalide, types_inattendus, mac_change */
function panne($a, $i, $mode, $mediaPlayIgnore = true) {
	file_put_contents($a . '/etat/lecteur' . $i . '.reglages.json', json_encode(array('mode' => $mode, 'latenceMs' => 50, 'gigueMs' => 20, 'mediaPlayIgnore' => $mediaPlayIgnore)));
}

/** Écrit equipements.json : $liste de array(id, nom, ip[, actif]) ; intervalle 2 s */
function equipements($a, $liste) {
	$e = array();
	foreach ($liste as $l) {
		$e[] = array('id' => $l[0], 'nom' => $l[1], 'actif' => isset($l[3]) ? $l[3] : 1, 'conf' => array('ip' => $l[2], 'port' => 9529, 'intervalle' => 2, 'reglagesModifiables' => 'playlists'));
	}
	file_put_contents($a . '/equipements.json', json_encode($e));
}

/** Liste d'équipements pour les faux lecteurs 11 à 10+$n */
function lecteurs($n) {
	$l = array();
	for ($i = 11; $i < 11 + $n; $i++) $l[] = array($i, 'L' . $i, '127.0.0.' . $i);
	return $l;
}

/** Démarre le démon de l'arbre $a ; retourne le processus */
function demarrerDemon($a) {
	$env = array('SIMU_JEEDOM' => $a, 'PATH' => getenv('PATH'));
	return proc_open(array('php', $a . '/plugins/eversolo/resources/eversolod/eversolod.php', '--pid', $a . '/demon.pid'), array(array('file', '/dev/null', 'r'), array('file', $a . '/demon.out', 'a'), array('file', $a . '/demon.out', 'a')), $tubes, null, $env);
}

/** Arrête le démon ; retourne true s'il tournait encore (pas de plantage) */
function arreterDemon($p) {
	$s = proc_get_status($p);
	$vivant = $s['running'];
	if ($vivant) {
		proc_terminate($p, 15);
		for ($i = 0; $i < 50 && proc_get_status($p)['running']; $i++) usleep(100000);
	}
	proc_close($p);
	return $vivant;
}

/** Mémoire résidente du processus en Ko (0 si inconnu) */
function memoire($p) {
	$s = proc_get_status($p);
	return intval(trim((string) @shell_exec('ps -o rss= -p ' . intval($s['pid']))));
}

/** Lance une commande action dans un processus séparé (non bloquant) ; retourne le processus et son fichier de sortie */
function commande($a, $id, $logicalId, $valeur = null) {
	$sortie = tempnam($a, 'cmd');
	$args = array('php', __DIR__ . '/commande.php', (string) $id, $logicalId);
	if ($valeur !== null) $args[] = (string) $valeur;
	$p = proc_open($args, array(array('file', '/dev/null', 'r'), array('file', $sortie, 'w'), array('file', $sortie, 'a')), $tubes, null, array('SIMU_JEEDOM' => $a, 'PATH' => getenv('PATH')));
	return array($p, $sortie);
}

/** Attend des commandes lancées par commande() ; retourne leurs sorties */
function attendre($commandes) {
	$sorties = array();
	foreach ($commandes as $c) {
		while (proc_get_status($c[0])['running']) usleep(50000);
		proc_close($c[0]);
		$sorties[] = trim(file_get_contents($c[1]));
	}
	return $sorties;
}

/** Mesures d'un journal de faux lecteur : requêtes, écart moyen et max entre getState (s), requêtes superposées */
function mesures($a, $i, $depuis = 0) {
	$f = $a . '/etat/lecteur' . $i . '.log';
	$req = array();
	if (file_exists($f)) {
		foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) {
			$p = explode(' ', $l, 4);
			if (count($p) == 4 && floatval($p[0]) >= $depuis) $req[] = array(floatval($p[0]), floatval($p[1]), $p[3]);
		}
	}
	usort($req, function ($x, $y) { return $x[0] <=> $y[0]; });
	$etats = array_values(array_filter($req, function ($r) { return $r[2] == '/ZidooMusicControl/v2/getState'; }));
	$ecarts = array();
	for ($k = 1; $k < count($etats); $k++) $ecarts[] = $etats[$k][0] - $etats[$k - 1][0];
	$sup = 0;
	$fin = 0;
	foreach ($req as $r) {
		if ($r[0] < $fin - 0.001) $sup++;
		$fin = max($fin, $r[1]);
	}
	return array('requetes' => count($req), 'moy' => $ecarts ? array_sum($ecarts) / count($ecarts) : 0, 'max' => $ecarts ? max($ecarts) : 0, 'sup' => $sup, 'etats' => count($etats));
}

/** Pire écart moyen et maximal parmi les lecteurs $ids */
function pire($a, $ids, $depuis = 0) {
	$moy = $max = 0;
	$sup = 0;
	foreach ($ids as $i) {
		$m = mesures($a, $i, $depuis);
		$moy = max($moy, $m['moy']);
		$max = max($max, $m['max']);
		$sup += $m['sup'];
	}
	return array('moy' => $moy, 'max' => $max, 'sup' => $sup);
}

/** Lignes du journal Jeedom factice qui contiennent $motif */
function journal($a, $motif) {
	$f = $a . '/jeedom.log';
	return file_exists($f) ? array_values(array_filter(file($f, FILE_IGNORE_NEW_LINES), function ($l) use ($motif) { return strpos($l, $motif) !== false; })) : array();
}

/** Enregistre le résultat d'un scénario */
function resultat($n, $titre, $ok, $mesure) {
	global $resultats;
	$resultats[] = array($n, $titre, $ok ? 'OK' : 'ÉCHEC', $mesure);
	printf("%-4s %-6s %-42s %s\n", $n, $ok ? 'OK' : 'ÉCHEC', $titre, $mesure);
}

/** Vrai si le scénario $n est demandé (tous si aucun choix) */
function joue($n) {
	global $choix;
	return count($choix) == 0 || in_array($n, $choix, true);
}

$versions = array('0.1.9' => null);
if ($comparer) $versions['0.1.7'] = 'cc2889d';
// --ancien : seulement le démon 0.1.7, pour la comparaison (T1 à T5)
if (in_array('--ancien', $argv, true)) $versions = array('0.1.7' => 'cc2889d');
echo "Banc de test du démon (" . implode(', ', array_keys($versions)) . ") dans $racine\n\n";

foreach ($versions as $version => $commit) {
	$v = ($version == '0.1.9') ? '' : ' [0.1.7]';

	if (joue('T1')) {
		$a = arbre('t1' . $version, $commit);
		lancerLecteurs($a, 3);
		equipements($a, lecteurs(3));
		$d = demarrerDemon($a);
		sleep(30);
		$vivant = arreterDemon($d);
		$m = pire($a, array(11, 12, 13));
		resultat('T1', 'Base : 3 lecteurs, 30 s' . $v, $vivant && $m['max'] <= 3.0 && $m['sup'] == 0, sprintf('écart moy %.2f s, max %.2f s, superposées %d', $m['moy'], $m['max'], $m['sup']));
	}

	if (joue('T2')) {
		foreach (array(10, 20) as $n) {
			$a = arbre('t2-' . $n . $version, $commit);
			lancerLecteurs($a, $n);
			equipements($a, lecteurs($n));
			$d = demarrerDemon($a);
			sleep(30);
			$vivant = arreterDemon($d);
			$m = pire($a, range(11, 10 + $n), microtime(true) - 25);
			resultat('T2', "Montée en charge : $n lecteurs" . $v, $vivant && $m['max'] <= 3.5, sprintf('écart moy %.2f s, max %.2f s', $m['moy'], $m['max']));
		}
	}

	if (joue('T3')) {
		$a = arbre('t3' . $version, $commit);
		lancerLecteurs($a, 5);
		panne($a, 15, 'lent');
		equipements($a, lecteurs(5));
		$d = demarrerDemon($a);
		sleep(40);
		$vivant = arreterDemon($d);
		$m = pire($a, array(11, 12, 13, 14));
		resultat('T3', 'Un lecteur lent (2,9 s) parmi 5' . $v, $vivant && $m['max'] <= 4.0, sprintf('4 autres : écart moy %.2f s, max %.2f s', $m['moy'], $m['max']));
	}

	if (joue('T4')) {
		$a = arbre('t4' . $version, $commit);
		lancerLecteurs($a, 3);
		panne($a, 13, 'muet');
		$liste = lecteurs(3);
		$liste[] = array(99, 'Absent', '127.0.0.99');
		$liste[] = array(98, 'Personne', '10.255.255.1');
		equipements($a, $liste);
		$debut = microtime(true);
		$d = demarrerDemon($a);
		sleep(45);
		$vivant = arreterDemon($d);
		$m = pire($a, array(11, 12));
		$hors = array();
		foreach (array('L13', 'Absent', 'Personne') as $nom) {
			$l = journal($a, 'INFO [' . $nom . '] statut=Hors ligne');
			$hors[] = $nom . ' ' . ($l ? round(floatval($l[0]) - $debut) . ' s' : 'jamais');
		}
		$tous = count(array_filter($hors, function ($h) { return strpos($h, 'jamais') === false; })) == 3;
		resultat('T4', 'Lecteurs absents (muet, refus, délai)' . $v, $vivant && $tous && $m['max'] <= 4.0, sprintf('hors ligne : %s ; 2 sains : max %.2f s', implode(', ', $hors), $m['max']));
	}

	if (joue('T5')) {
		$a = arbre('t5' . $version, $commit);
		lancerLecteurs($a, 3);
		panne($a, 13, 'types_inattendus');
		equipements($a, lecteurs(3));
		$d = demarrerDemon($a);
		sleep(12);
		panne($a, 13, 'json_invalide');
		sleep(12);
		$vivant = arreterDemon($d);
		$m = pire($a, array(11, 12));
		$avert = count(file_exists($a . '/demon.out') ? array_filter(file($a . '/demon.out'), function ($l) { return stripos($l, 'warning') !== false || stripos($l, 'error') !== false; }) : array());
		resultat('T5', 'Réponses piégées sur 1 lecteur' . $v, $vivant && $m['max'] <= 3.0, sprintf('démon %s, 2 sains : max %.2f s, alertes PHP %d', $vivant ? 'vivant' : 'ARRÊTÉ', $m['max'], $avert));
	}

	if ($version != '0.1.9') continue;

	if (joue('T6')) {
		$a = arbre('t6');
		lancerLecteurs($a, 1);
		panne($a, 11, 'normal', true);
		equipements($a, lecteurs(1));
		$d = demarrerDemon($a);
		sleep(3);
		$depuis = microtime(true);
		$cmds = array();
		for ($k = 0; $k < 5; $k++) $cmds[] = commande($a, 11, 'lecture');
		$sorties = attendre($cmds);
		sleep(1);
		$vivant = arreterDemon($d);
		$etat = json_decode(file_get_contents($a . '/etat/lecteur11.etat.json'), true);
		$m = mesures($a, 11, $depuis);
		$ok = count(array_filter($sorties, function ($s) { return strpos($s, 'OK') === 0; }));
		resultat('T6', '5 « Lecture » simultanées, même lecteur', $vivant && $etat['state'] == 3 && $m['sup'] == 0, sprintf('fin %s, superposées %d, commandes OK %d/5', $etat['state'] == 3 ? 'en lecture' : 'EN PAUSE', $m['sup'], $ok));
	}

	if (joue('T7')) {
		$a = arbre('t7');
		lancerLecteurs($a, 10);
		equipements($a, lecteurs(10));
		$d = demarrerDemon($a);
		sleep(3);
		$debut = microtime(true);
		$cmds = array();
		for ($i = 11; $i <= 20; $i++) $cmds[] = commande($a, $i, 'volume_regler', 30);
		$sorties = attendre($cmds);
		$duree = microtime(true) - $debut;
		$vivant = arreterDemon($d);
		$bons = 0;
		for ($i = 11; $i <= 20; $i++) {
			$e = json_decode(file_get_contents($a . '/etat/lecteur' . $i . '.etat.json'), true);
			// 30 % de 200 = 60 ; 30 si le volume maximal n'est pas encore en cache (processus neuf du banc)
			if (in_array($e['volume'], array(30, 60), true)) $bons++;
		}
		resultat('T7', 'Volume 30 % sur 10 lecteurs en même temps', $vivant && $bons == 10 && $duree < 3, sprintf('%d/10 appliqués en %.2f s', $bons, $duree));
	}

	if (joue('T8')) {
		$a = arbre('t8');
		lancerLecteurs($a, 4);
		equipements($a, lecteurs(2));
		$d = demarrerDemon($a);
		sleep(4);
		// Ajout de L13 (signalé comme le ferait postSave)
		$liste = lecteurs(3);
		equipements($a, $liste);
		$t = microtime(true);
		exec('SIMU_JEEDOM=' . escapeshellarg($a) . ' php -r ' . escapeshellarg('require getenv("SIMU_JEEDOM") . "/plugins/eversolo/core/class/eversolo.class.php"; eversolo::signalerChangementEquipements();'));
		sleep(3);
		$m13 = mesures($a, 13, $t);
		$ajout = $m13['etats'] > 0;
		// Désactivation de L12
		$liste[1][3] = 0;
		equipements($a, $liste);
		exec('SIMU_JEEDOM=' . escapeshellarg($a) . ' php -r ' . escapeshellarg('require getenv("SIMU_JEEDOM") . "/plugins/eversolo/core/class/eversolo.class.php"; eversolo::signalerChangementEquipements();'));
		sleep(2);
		$t = microtime(true);
		sleep(3);
		$arret = mesures($a, 12, $t)['etats'] == 0;
		// Changement d'IP de L11 vers 127.0.0.14 pendant que le lecteur 14 change d'adresse MAC
		panne($a, 14, 'mac_change');
		$liste[0][2] = '127.0.0.14';
		equipements($a, $liste);
		exec('SIMU_JEEDOM=' . escapeshellarg($a) . ' php -r ' . escapeshellarg('require getenv("SIMU_JEEDOM") . "/plugins/eversolo/core/class/eversolo.class.php"; eversolo::signalerChangementEquipements();'));
		sleep(4);
		$vivant = arreterDemon($d);
		$e = json_decode(file_get_contents($a . '/equipements.json'), true);
		$ipGardee = $e[0]['conf']['ip'] == '127.0.0.14';
		$suivi14 = mesures($a, 14)['etats'] > 0;
		resultat('T8', 'Équipements modifiés en marche', $vivant && $ajout && $arret && $ipGardee && $suivi14, sprintf('ajout %s, désactivation %s, IP %s, nouvelle IP suivie %s', $ajout ? 'pris < 3 s' : 'NON', $arret ? 'prise' : 'NON', $ipGardee ? 'gardée après enregistrement MAC' : 'ÉCRASÉE', $suivi14 ? 'oui' : 'NON'));
	}

	if (joue('T9')) {
		$a = arbre('t9');
		equipements($a, array(array(11, 'Salon', '127.0.0.11'), array(12, 'Bureau', '127.0.0.12')));
		$code = 'require getenv("SIMU_JEEDOM") . "/plugins/eversolo/core/class/eversolo.class.php";'
			. '$e = eqLogic::byId(12); $e->setConfiguration("ip", "127.0.0.11");'
			. 'try { $e->preSave(); echo "accepte"; } catch (Exception $x) { echo "refuse : " . $x->getMessage(); }';
		$sortie = trim((string) shell_exec('SIMU_JEEDOM=' . escapeshellarg($a) . ' php -r ' . escapeshellarg($code)));
		resultat('T9', 'Doublon (même IP et port)', strpos($sortie, 'refuse') === 0, $sortie);
	}

	if (joue('T10')) {
		$a = arbre('t10');
		lancerLecteurs($a, 10);
		equipements($a, lecteurs(10));
		$d = demarrerDemon($a);
		sleep(10);
		$memDebut = memoire($d);
		$modes = array('lent', 'muet', 'erreur', 'json_invalide', 'types_inattendus', 'mac_change', 'normal');
		for ($k = 0; $k < 9; $k++) {
			for ($i = 11; $i <= 20; $i++) panne($a, $i, 'normal');
			panne($a, 11 + mt_rand(0, 9), $modes[mt_rand(0, count($modes) - 1)]);
			sleep(15);
		}
		$memFin = memoire($d);
		$vivant = arreterDemon($d);
		$taille = file_exists($a . '/jeedom.log') ? filesize($a . '/jeedom.log') : 0;
		resultat('T10', 'Endurance : 10 lecteurs, pannes, 2,5 min', $vivant && $memFin <= $memDebut * 1.2 + 512, sprintf('mémoire %d → %d Ko, journal %d Ko', $memDebut, $memFin, $taille / 1024));
	}

	if (joue('T11')) {
		$a = arbre('t11');
		lancerLecteurs($a, 3);
		equipements($a, lecteurs(3));
		$d = demarrerDemon($a);
		sleep(4);
		touch($a . '/panne_bdd');
		exec('SIMU_JEEDOM=' . escapeshellarg($a) . ' php -r ' . escapeshellarg('require getenv("SIMU_JEEDOM") . "/plugins/eversolo/core/class/eversolo.class.php"; eversolo::signalerChangementEquipements();'));
		sleep(6);
		unlink($a . '/panne_bdd');
		$t = microtime(true);
		sleep(6);
		$vivant = arreterDemon($d);
		$repris = mesures($a, 11, $t)['etats'] > 0;
		$erreurs = count(journal($a, 'erreur inattendue'));
		resultat('T11', 'Base de données arrêtée 6 s', $vivant && $repris, sprintf('démon %s, reprise %s, erreurs journalisées %d', $vivant ? 'vivant' : 'ARRÊTÉ', $repris ? 'oui' : 'NON', $erreurs));
	}

	if (joue('T12')) {
		// Verrou : une commande tient le lecteur, le démon reporte son relevé sans compter d'échec
		$a = arbre('t12');
		lancerLecteurs($a, 1);
		equipements($a, lecteurs(1));
		$d = demarrerDemon($a);
		sleep(3);
		$code = 'require getenv("SIMU_JEEDOM") . "/plugins/eversolo/core/class/eversolo.class.php";'
			. '$e = eqLogic::byId(11); $v = $e->prendreVerrou(3000); sleep(8); eversoloApi::deverrouiller($v);';
		$t = microtime(true);
		shell_exec('SIMU_JEEDOM=' . escapeshellarg($a) . ' php -r ' . escapeshellarg($code));
		$libere = microtime(true); // fin réelle du verrou (démarrage de php compris)
		sleep(3);
		$pendant = mesures($a, 11, $t + 0.5)['etats'];
		$vivant = arreterDemon($d);
		$hors = count(journal($a, 'INFO [L11] statut=Hors ligne'));
		$apres = mesures($a, 11, $libere)['etats'];
		resultat('T12', 'Lecteur occupé 8 s par une commande', $vivant && $hors == 0 && $apres > 0 && $pendant == $apres, sprintf('relevés pendant %d, après %d, hors ligne %d fois', $pendant - $apres, $apres, $hors));
	}

	if (joue('T13')) {
		// Extinction : la tuile reste « éteinte » même si le lecteur répond encore en s'arrêtant
		$a = arbre('t13');
		lancerLecteurs($a, 1);
		equipements($a, lecteurs(1));
		$d = demarrerDemon($a);
		sleep(3);
		$sortie = attendre(array(commande($a, 11, 'eteindre')));
		sleep(6);
		$vivant = arreterDemon($d);
		$eteint = journal($a, 'INFO [L11] etat=0');
		$rallume = array_filter(journal($a, 'INFO [L11] etat=1'), function ($l) use ($eteint) { return $eteint && floatval($l) > floatval($eteint[0]); });
		resultat('T13', 'Extinction : tuile éteinte tout de suite', $vivant && count($eteint) > 0 && count($rallume) == 0, sprintf('commande %s, état 0 %s, rallumée par erreur %d fois', $sortie[0], $eteint ? 'oui' : 'NON', count($rallume)));
	}

	if (joue('T14')) {
		// Pas du volume : 3 appuis rapides sur + à 0,5 dB, puis − à 3 dB, puis + à 5 % ; volume brut du faux lecteur (sur 200)
		$a = arbre('t14');
		lancerLecteurs($a, 1);
		$eq = array(array('id' => 11, 'nom' => 'L11', 'actif' => 1, 'conf' => array('ip' => '127.0.0.11', 'port' => 9529, 'intervalle' => 2, 'uniteVolume' => 'db', 'pasVolumeDb' => '0.5')));
		file_put_contents($a . '/equipements.json', json_encode($eq));
		$brut = function () use ($a) { $e = json_decode(file_get_contents($a . '/etat/lecteur11.etat.json'), true); return $e['volume']; };
		attendre(array(commande($a, 11, 'volume_regler', 40)));
		$depart = $brut();
		for ($k = 0; $k < 3; $k++) attendre(array(commande($a, 11, 'volume_monter')));
		$apresPlus = $brut();
		$eq[0]['conf']['pasVolumeDb'] = '3';
		file_put_contents($a . '/equipements.json', json_encode($eq));
		attendre(array(commande($a, 11, 'volume_baisser')));
		$apresMoins = $brut();
		$eq[0]['conf']['uniteVolume'] = 'pourcent';
		$eq[0]['conf']['pasVolumePourcent'] = '5';
		file_put_contents($a . '/equipements.json', json_encode($eq));
		attendre(array(commande($a, 11, 'volume_monter')));
		$apresPct = $brut();
		// Sans démon, l'équipement ignore encore le maximum (200) : 40 % donne 40 pas ; + et − relisent le lecteur
		$ok = $apresPlus == $depart + 3 && $apresMoins == $depart - 3 && $apresPct == $depart + 7;
		resultat('T14', 'Pas du volume (+ et −)', $ok, sprintf('départ %d, 3 × +0,5 dB = %+d pas, −3 dB = %+d pas, +5 %% = %+d pas (attendu +3, −6, +10)', $depart, $apresPlus - $depart, $apresMoins - $apresPlus, $apresPct - $apresMoins));
	}

	if (joue('T15')) {
		// Écran par les commandes : Spectre quatre fois, VU-mètres, Pochette ; l'écran du faux lecteur doit suivre
		$a = arbre('t15');
		lancerLecteurs($a, 1);
		equipements($a, lecteurs(1));
		$d = demarrerDemon($a);
		sleep(2);
		$ecran = function () use ($a) { $e = json_decode(file_get_contents($a . '/etat/lecteur11.etat.json'), true); $x = isset($e['ecran']) ? $e['ecran'] : 'pochette'; return $x == 'infos' ? $e['visu'] : ($x == 'zoom' ? $e['visu'] . '-zoom' : $x); };
		$vu = array();
		foreach (array('afficher_spectre', 'afficher_spectre', 'afficher_spectre', 'afficher_spectre', 'afficher_vu', 'afficher_pochette') as $c) {
			attendre(array(commande($a, 11, $c)));
			$vu[] = $ecran();
		}
		$vivant = arreterDemon($d);
		// Re-clic sur l'écran affiché : bascule plein écran (voir T18)
		$attendu = array('spectre', 'spectre-zoom', 'spectre', 'spectre-zoom', 'vu', 'pochette');
		resultat('T15', 'Écran : Spectre ×4, VU-mètres, Pochette', $vivant && $vu == $attendu, implode(', ', $vu));
	}

	if (joue('T21')) {
		// Volume pendant les longues lectures du démarrage (détection, listes, favoris) : une commande passe entre deux lectures, sans attendre la fin de la série
		$a = arbre('t21');
		lancerLecteurs($a, 1);
		equipements($a, lecteurs(1));
		$d = demarrerDemon($a);
		usleep(400000);
		$durees = array();
		for ($k = 0; $k < 10; $k++) {
			$t = microtime(true);
			attendre(array(commande($a, 11, 'volume_monter')));
			$durees[] = microtime(true) - $t;
		}
		sleep(4);
		$vivant = arreterDemon($d);
		$lu = strpos((string) @file_get_contents($a . '/etat/lecteur11.log'), 'getFavoriteComposers') !== false;
		resultat('T21', 'Volume pendant les lectures du démarrage', $vivant && $lu && max($durees) <= 0.8, sprintf('commande la plus longue %.2f s, lectures %s', max($durees), $lu ? 'terminées' : 'inachevées'));
	}

	if (joue('T22')) {
		// Lecture arrêtée : relevés espacés (attente ramenée ici à 4 s) ; une commande fait revenir aussitôt le rythme normal
		$a = arbre('t22');
		$classe = $a . '/plugins/eversolo/core/class/eversolo.class.php';
		file_put_contents($classe, str_replace('const REPOS_APRES = 300;', 'const REPOS_APRES = 4;', file_get_contents($classe), $remplace));
		lancerLecteurs($a, 1);
		file_put_contents($a . '/equipements.json', json_encode(array(array('id' => 11, 'nom' => 'L11', 'actif' => 1, 'conf' => array('ip' => '127.0.0.11', 'port' => 9529, 'intervalle' => 1)))));
		$releves = function () use ($a) { return substr_count((string) @file_get_contents($a . '/etat/lecteur11.log'), 'getState'); };
		$d = demarrerDemon($a);
		sleep(6);
		$avant = $releves();
		sleep(9);
		$repos = $releves() - $avant;
		attendre(array(commande($a, 11, 'lecture')));
		$avant = $releves();
		sleep(6);
		$reprise = $releves() - $avant;
		$vivant = arreterDemon($d);
		resultat('T22', 'Relevés espacés au repos, rythme normal après une commande', $vivant && $remplace === 1 && $repos >= 2 && $repos <= 4 && $reprise >= 5, sprintf('%d relevés en 9 s au repos, %d en 6 s après « Lecture »', $repos, $reprise));
	}

	if (joue('T23')) {
		// « Suivant » : la commande ne lit ni paroles, ni entrées et sorties ; le démon vérifie ensuite les paroles, une seule fois pour ce titre
		$a = arbre('t23');
		lancerLecteurs($a, 1);
		equipements($a, lecteurs(1));
		file_put_contents($a . '/etat/lecteur11.reglages.json', json_encode(array('mode' => 'normal', 'latenceMs' => 50, 'gigueMs' => 20, 'mediaPlayIgnore' => true, 'paroles' => true)));
		$compte = function ($nom) use ($a) { return substr_count((string) @file_get_contents($a . '/etat/lecteur11.log'), $nom); };
		attendre(array(commande($a, 11, 'suivant')));
		$pendant = $compte('getLyric') + $compte('getInputAndOutputList');
		$d = demarrerDemon($a);
		sleep(8);
		$vivant = arreterDemon($d);
		resultat('T23', '« Suivant » sans lecture en plus, paroles vérifiées ensuite', $vivant && $pendant === 0 && $compte('getState') > 2 && $compte('getLyric') === 1, sprintf('%d lecture en plus pendant la commande, %d vérification des paroles par le démon', $pendant, $compte('getLyric')));
	}

	if (joue('T16')) {
		// Clics rapides : 4 écrans à 150 ms d'écart puis 6 volumes à 100 ms ; aucune erreur « occupé »,
		// les demandes dépassées s'effacent, l'écran et le volume finaux sont ceux du dernier clic
		$a = arbre('t16');
		lancerLecteurs($a, 1);
		equipements($a, lecteurs(1));
		$d = demarrerDemon($a);
		sleep(2);
		$t = microtime(true);
		$lances = array();
		foreach (array('afficher_spectre', 'afficher_vu', 'afficher_pochette', 'afficher_spectre') as $c) {
			$lances[] = commande($a, 11, $c);
			usleep(150000);
		}
		foreach (array(20, 25, 30, 35, 40, 45) as $v) {
			$lances[] = commande($a, 11, 'volume_regler', $v);
			usleep(100000);
		}
		$sorties = attendre($lances);
		$duree = microtime(true) - $t;
		sleep(1);
		$e = json_decode(file_get_contents($a . '/etat/lecteur11.etat.json'), true);
		$x = isset($e['ecran']) ? $e['ecran'] : 'pochette';
		$fin = $x == 'infos' ? $e['visu'] : ($x == 'zoom' ? $e['visu'] . '-zoom' : $x);
		$erreurs = count(array_filter($sorties, function ($s) { return strpos($s, 'ERREUR') === 0; }));
		$remplacees = count(journal($a, 'remplacée par une demande plus récente'));
		$vivant = arreterDemon($d);
		$ok = $vivant && $erreurs == 0 && $fin == 'spectre' && intval($e['volume']) == 45;
		resultat('T16', 'Clics rapides : 4 écrans + 6 volumes', $ok, sprintf('%d erreur(s), %d demande(s) remplacée(s), écran %s, volume %d (attendu spectre, 45), %.1f s', $erreurs, $remplacees, $fin, $e['volume'], $duree));
	}

	if (joue('T17')) {
		// Écran changé à la télécommande : le relevé cyclique du démon met « Mode d'écran » et
		// « plein écran » à jour à partir de vuDisplayMode/spDisplayMode, isVuMode restant figé
		$a = arbre('t17');
		lancerLecteurs($a, 1);
		equipements($a, lecteurs(1));
		file_put_contents($a . '/etat/lecteur11.reglages.json', json_encode(array('mode' => 'normal', 'latenceMs' => 20, 'gigueMs' => 10, 'isVuModeFige' => false)));
		$d = demarrerDemon($a);
		sleep(2);
		$vus = array();
		$attendu = array();
		foreach (array(array('zoom', 'spectre', 'Spectre', 1), array('infos', 'vu', 'VU-mètres', 0), array('menu', 'vu', 'Accueil', 0), array('pochette', 'vu', 'Pochette', 0)) as $c) {
			$f = $a . '/etat/lecteur11.etat.json';
			$e = json_decode(file_get_contents($f), true);
			$e['ecran'] = $c[0];
			$e['visu'] = $c[1];
			unset($e['ecranA']);
			file_put_contents($f, json_encode($e));
			sleep(4);
			$m = journal($a, 'mode_ecran=');
			$z = journal($a, 'ecran_zoom=');
			$vus[] = (count($m) ? substr(strrchr(end($m), '='), 1) : '-') . '/' . (count($z) ? substr(strrchr(end($z), '='), 1) : '-');
			$attendu[] = $c[2] . '/' . $c[3];
		}
		$vivant = arreterDemon($d);
		resultat('T17', 'Écran changé à la télécommande', $vivant && $vus == $attendu, implode(', ', $vus));
	}
	if (joue('T18')) {
		// Re-clic : spectre affiché en normal, re-clic = plein écran, re-clic = normal ; VU ensuite = normal
		$a = arbre('t18');
		lancerLecteurs($a, 1);
		equipements($a, lecteurs(1));
		$d = demarrerDemon($a);
		sleep(2);
		$vus = array();
		foreach (array('afficher_spectre', 'afficher_spectre', 'afficher_spectre', 'afficher_vu') as $c) {
			attendre(array(commande($a, 11, $c)));
			$e = json_decode(file_get_contents($a . '/etat/lecteur11.etat.json'), true);
			$x = isset($e['ecran']) ? $e['ecran'] : 'pochette';
			$vus[] = $x == 'infos' ? $e['visu'] : ($x == 'zoom' ? $e['visu'] . '-zoom' : $x);
		}
		$vivant = arreterDemon($d);
		resultat('T18', 'Re-clic sur la visualisation affichée', $vivant && $vus == array('spectre', 'spectre-zoom', 'spectre', 'vu'), implode(', ', $vus) . ' (attendu spectre, spectre-zoom, spectre, vu)');
	}
	if (joue('T19')) {
		// Réveil progressif : essai demandé par la fenêtre : scénario, musique, volume de départ puis montée ; arrêt à la demande
		$a = arbre('t19');
		lancerLecteurs($a, 1);
		equipements($a, lecteurs(1));
		$e = json_decode(file_get_contents($a . '/equipements.json'), true);
		$e[0]['conf']['affichage'] = 'studio'; // réveil inactif avec « Standard Jeedom »
		$e[0]['conf']['reveilProgressif'] = 'oui';
		$e[0]['conf']['reveil'] = array('actif' => 0, 'depart' => 10, 'final' => 40, 'montee' => 5, 'scenario' => 7, 'quand' => 'avant');
		file_put_contents($a . '/equipements.json', json_encode($e));
		$d = demarrerDemon($a);
		sleep(4);
		$demande = function ($v) use ($a) { $c = json_decode((string) @file_get_contents($a . '/cache.json'), true) ?: array(); $c['eversolo::reveilDemande::11'] = $v; file_put_contents($a . '/cache.json', json_encode($c), LOCK_EX); };
		$volume = function () use ($a) { return intval(json_decode((string) file_get_contents($a . '/etat/lecteur11.etat.json'), true)['volume']); };
		$demande('essai');
		sleep(2);
		$montee = array();
		for ($i = 0; $i < 12; $i++) {
			sleep(1);
			if (end($montee) !== $volume()) $montee[] = $volume();
		}
		$demande('arret');
		sleep(3);
		$apres = $volume();
		sleep(4);
		$fige = $volume() === $apres;
		$croissant = $montee; sort($croissant);
		$vivant = arreterDemon($d);
		$scenarios = count(journal($a, 'SCENARIO 7'));
		resultat('T19', 'Réveil progressif : essai puis arrêt', $vivant && $fige && $scenarios === 1 && count($montee) >= 4 && $montee === $croissant && count(journal($a, 'musique lancée')) === 1 && count(journal($a, 'arrêté à la demande')) === 1,
			'volumes ' . implode(' ', $montee) . ', scénario ' . $scenarios . ' fois, ' . implode(' / ', array_map(function ($l) { return substr($l, 15); }, journal($a, 'réveil :'))));
	}
	if (joue('T20')) {
		// Réveil à l'heure, lecteur déjà allumé : en pause, il sonne ; si une musique joue, rien n'est lancé. Heure ronde déjà passée de moins de 5 min : le démon la rattrape
		$a = arbre('t20');
		lancerLecteurs($a, 2);
		equipements($a, lecteurs(2));
		// Les faux lecteurs démarrent en pause : le deuxième joue
		file_get_contents('http://127.0.0.12:9529/ZidooMusicControl/v2/playOrPause');
		$d = demarrerDemon($a);
		sleep(4);
		// Réglé pendant que le démon tourne, comme depuis la fenêtre
		$e = json_decode(file_get_contents($a . '/equipements.json'), true);
		foreach ($e as &$x) {
			$x['conf']['affichage'] = 'studio';
			$x['conf']['reveilProgressif'] = 'oui';
			$x['conf']['reveil'] = array('actif' => 1, 'heure' => intdiv(intval(date('G')) * 60 + intval(date('i')), 5) * 5, 'jours' => range(1, 7), 'depart' => 10, 'final' => 40, 'montee' => 1);
		}
		unset($x);
		file_put_contents($a . '/equipements.json', json_encode($e), LOCK_EX);
		$c = json_decode((string) @file_get_contents($a . '/cache.json'), true) ?: array(); $c['eversolo::versionEquipements'] = 'reveil'; file_put_contents($a . '/cache.json', json_encode($c), LOCK_EX);
		sleep(9);
		$vivant = arreterDemon($d);
		$volumes = array_map(function ($i) use ($a) { return intval(json_decode((string) file_get_contents($a . '/etat/lecteur' . $i . '.etat.json'), true)['volume']); }, array(11, 12));
		$notes = array_map(function ($l) { return substr($l, 15); }, journal($a, 'réveil :'));
		resultat('T20', 'Réveil à l\'heure, lecteur déjà allumé', $vivant && count(journal($a, '[L11] réveil : musique lancée')) === 1 && count(journal($a, '[L12] réveil : rien à lancer')) === 1 && count(journal($a, '[L12] réveil : musique')) === 0 && $volumes[0] < 80 && $volumes[1] === 80,
			'volumes ' . implode(' et ', $volumes) . ', ' . implode(' / ', $notes));
	}
}

arreterLecteurs();

// Rapport Markdown
$md = "# Banc de test du démon (" . date('Y-m-d H:i') . ")\n\n| N° | Résultat | Scénario | Mesure |\n| --- | --- | --- | --- |\n";
foreach ($resultats as $r) {
	$md .= '| ' . $r[0] . ' | ' . $r[2] . ' | ' . $r[1] . ' | ' . $r[3] . " |\n";
}
@mkdir(__DIR__ . '/etat', 0777, true);
file_put_contents(__DIR__ . '/etat/rapport-demon' . (in_array('--ancien', $argv, true) ? '-0.1.7' : '') . '.md', $md);
$echecs = count(array_filter($resultats, function ($r) { return $r[2] != 'OK'; }));
echo "\n" . (count($resultats) - $echecs) . '/' . count($resultats) . " scénarios OK. Rapport : tests/simulateur/etat/rapport-demon.md\n";
exec('rm -rf ' . escapeshellarg($racine));
exit($echecs == 0 ? 0 : 1);
