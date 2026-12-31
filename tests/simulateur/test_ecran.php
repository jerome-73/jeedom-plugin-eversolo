<?php
/*
 * Test du choix de l'écran (eversoloApi::allerEcran) sur un faux lecteur qui reproduit le cycle du
 * bouton VU : php tests/simulateur/test_ecran.php
 * Chaque cas part d'un écran posé dans l'état du faux lecteur, demande pochette, VU-mètres ou spectre,
 * et vérifie l'écran obtenu et le nombre d'appuis, sans retard puis avec un écran annoncé 1,5 s en retard.
 * php tests/simulateur/test_ecran.php --ancien : même jeu sur un lecteur sans vuDisplayMode/spDisplayMode.
 */
require __DIR__ . '/../../core/class/eversoloApi.class.php';

$ip = '127.0.0.40';
$dossier = sys_get_temp_dir() . '/evs-ecran-' . getmypid();
@mkdir($dossier, 0777, true);
$serveur = proc_open('PHP_CLI_SERVER_WORKERS=4 SIMU_NOM=ecran SIMU_DOSSIER=' . escapeshellarg($dossier) . ' exec php -S ' . $ip . ':9529 ' . escapeshellarg(__DIR__ . '/routeur.php'),
	array(1 => array('file', '/dev/null', 'w'), 2 => array('file', '/dev/null', 'w')), $tuyaux);
usleep(700000);

/** Pose l'écran du faux lecteur ($ecran : menu, pochette, infos, zoom, appli ; $visu : vu ou spectre) et le retard d'annonce */
function poser($dossier, $ecran, $visu, $retardMs) {
	global $ancien;
	file_put_contents($dossier . '/ecran.etat.json', json_encode(array('state' => 3, 'volume' => 80, 'muet' => false, 'entree' => 'XMOS-XMOS', 'ecran' => $ecran, 'visu' => $visu)));
	// Par défaut : lecteur qui donne vuDisplayMode/spDisplayMode, isVuMode et isOpenApp figés à vrai (DMP-A10 v1.6.15).
	// --ancien : sans ces deux champs, isVuMode fiable mais annoncé en retard
	$reglages = array('mode' => 'normal', 'latenceMs' => 20, 'gigueMs' => 10, 'retardEcranMs' => $retardMs);
	$reglages += $ancien ? array('sansPosition' => true) : array('isVuModeFige' => true);
	file_put_contents($dossier . '/ecran.reglages.json', json_encode($reglages));
}
$ancien = in_array('--ancien', $argv, true);
echo $ancien ? "Lecteur sans vuDisplayMode/spDisplayMode (isVuMode seul)\n" : "Lecteur avec vuDisplayMode/spDisplayMode, isVuMode et isOpenApp figés\n";

/** Écran du faux lecteur vu par l'utilisateur : pochette, menu, vu, spectre, vu-zoom… */
function lu($dossier) {
	$e = json_decode(file_get_contents($dossier . '/ecran.etat.json'), true);
	if ($e['ecran'] == 'infos') return $e['visu'];
	if ($e['ecran'] == 'zoom') return $e['visu'] . '-zoom';
	return $e['ecran'];
}

$depart = array(
	// écran posé, visualisation, ce que Jeedom croit afficher ('' : pochette ou inconnu)
	array('pochette', 'vu', ''), array('menu', 'vu', ''), array('appli', 'vu', ''),
	array('infos', 'vu', 'vu'), array('zoom', 'vu', 'vu'), array('infos', 'spectre', 'spectre'), array('zoom', 'spectre', 'spectre'),
	array('infos', 'vu', ''), array('zoom', 'spectre', 'vu'),
);
$api = new eversoloApi($ip, 9529, 2);
$echecs = 0;
$limites = 0;
// isOpenApp relevé sur la pochette : inconnu au départ, appris au fil des cas comme le fait l'équipement
$appliPochette = null;
$total = 0;
foreach (array(0, 1500) as $retard) {
	foreach ($depart as $d) {
		foreach (array('pochette', 'vu', 'spectre') as $cible) {
			poser($dossier, $d[0], $d[1], $retard);
			$t = microtime(true);
			$r = $api->allerEcran($cible, $d[2], $appliPochette);
			if (is_bool($r['appliPochette'])) $appliPochette = $r['appliPochette'];
			$duree = microtime(true) - $t;
			$obtenu = lu($dossier);
			// Zoom sur la visualisation demandée, quand Jeedom la connaissait : on ne touche à rien (accepté)
			// Avec la position exacte, le zoom de la visualisation demandée est reconnu même si Jeedom croyait l'autre
			$ok = ($obtenu == $cible) || ($d[0] == 'zoom' && $d[1] == $cible && ($d[2] == $cible || !$ancien) && $obtenu == $cible . '-zoom');
			$ok = $ok && $r['mode'] == $cible && $r['appuis'] <= 4;
			// Limite connue : visualisation changée à la télécommande, Jeedom croit voir l'autre (getState ne dit pas laquelle)
			$limite = $ancien && !$ok && $d[0] != 'pochette' && $d[2] == $cible && $d[1] != $cible;
			// Limite connue avec position : une appli plein écran donne 0/0 comme la pochette, « Pochette » n'y touche pas
			$limite = $limite || (!$ancien && !$ok && $d[0] == 'appli' && $cible == 'pochette');
			$total++;
			if ($limite) $limites++;
			elseif (!$ok) $echecs++;
			printf("%-6s retard %4d ms  %-9s %-8s Jeedom:%-8s → %-8s : %-12s %d appui(s) %4.1f s\n", $ok ? 'OK' : ($limite ? 'LIMITE' : 'ÉCHEC'), $retard, $d[0], $d[0] == 'pochette' || $d[0] == 'menu' || $d[0] == 'appli' ? '' : $d[1], $d[2] ?: '-', $cible, $obtenu, $r['appuis'], $duree);
		}
	}
}
// Accueil (touche Accueil) depuis chaque écran, puis retour vers la pochette, les VU-mètres ou le spectre
foreach (array(0, 1500) as $retard) {
	foreach (array(array('pochette', 'vu'), array('infos', 'spectre'), array('zoom', 'vu'), array('appli', 'vu')) as $d) {
		foreach (array('pochette', 'vu', 'spectre') as $cible) {
			poser($dossier, $d[0], $d[1], $retard);
			$e = $api->allerAccueil();
			$accueil = lu($dossier);
			$r = $api->allerEcran($cible, '', $appliPochette, null, true);
			$obtenu = lu($dossier);
			$ok = $accueil == 'menu' && $obtenu == $cible;
			$total++;
			if (!$ok) $echecs++;
			printf("%-6s retard %4d ms  %-9s → accueil : %-5s → %-8s : %-8s %d appui(s)\n", $ok ? 'OK' : 'ÉCHEC', $retard, $d[0], $accueil, $cible, $obtenu, $r['appuis']);
		}
	}
}

// Séquences d'appuis comme sur la tuile (dont le cas signalé : Spectre quatre fois de suite), Jeedom
// retenant à chaque fois l'écran obtenu
$sequences = array(
	array('spectre', 'spectre', 'spectre', 'spectre'),
	array('vu', 'spectre', 'pochette', 'spectre', 'vu', 'pochette', 'pochette'),
	array('spectre', 'accueil', 'spectre', 'accueil', 'pochette', 'accueil', 'vu'),
	array('pochette', 'vu', 'vu', 'pochette', 'spectre', 'pochette'),
);
foreach (array(0, 1500) as $retard) {
	foreach ($sequences as $suite) {
		poser($dossier, 'pochette', 'vu', $retard);
		$croit = '';
		$detail = array();
		$ok = true;
		$surAccueil = false;
		foreach ($suite as $cible) {
			if ($cible == 'accueil') {
				$api->allerAccueil();
				$surAccueil = true;
				$croit = '';
				$obtenu = lu($dossier);
				$ok = $ok && $obtenu == 'menu';
				$detail[] = 'accueil→' . $obtenu;
				continue;
			}
			$r = $api->allerEcran($cible, $croit, $appliPochette, null, $surAccueil);
			$surAccueil = false;
			if (is_bool($r['appliPochette'])) $appliPochette = $r['appliPochette'];
			$croit = ($r['mode'] == 'pochette') ? '' : $r['mode'];
			$obtenu = lu($dossier);
			$ok = $ok && $obtenu == $cible;
			$detail[] = $cible . '→' . $obtenu . '(' . $r['appuis'] . ')';
		}
		$total++;
		if (!$ok) $echecs++;
		printf("%-6s retard %4d ms  séquence : %s\n", $ok ? 'OK' : 'ÉCHEC', $retard, implode(', ', $detail));
	}
}
// Interruption par une demande plus récente (clics rapides) : arrêt après N appuis, écran annoncé conforme
// à l'écran réel, puis la demande suivante part de là et atteint sa cible
foreach (array(0, 1500) as $retard) {
	foreach (array(array('infos', 'spectre', 'spectre', 'vu'), array('zoom', 'vu', 'vu', 'pochette'), array('pochette', 'vu', '', 'spectre')) as $d) {
		foreach (array(1, 2, 3) as $apres) {
			poser($dossier, $d[0], $d[1], $retard);
			$n = 0;
			$annule = function () use (&$n, $apres) { return $n++ >= $apres; };
			$r = $api->allerEcran($d[3], $d[2], $appliPochette, null, false, $annule);
			$reel = lu($dossier);
			// Mode annoncé : la visualisation si elle est à l'écran, accueil sur le menu, sinon pochette
			$attendu = in_array($reel, array('vu', 'spectre', 'vu-zoom', 'spectre-zoom'), true) ? strtok($reel, '-') : ($reel == 'menu' ? 'accueil' : $reel);
			$coherent = $r['mode'] == $attendu;
			$croit = in_array($r['mode'], array('vu', 'spectre'), true) ? $r['mode'] : '';
			$suite = $api->allerEcran('vu', $croit, $appliPochette, null, $r['mode'] == 'accueil');
			$fin = lu($dossier);
			$ok = $coherent && $fin == 'vu';
			$total++;
			if (!$ok) $echecs++;
			printf("%-6s retard %4d ms  %-9s → %-8s interrompu après %d appui(s)%s : écran %-12s annoncé %-8s puis vu → %s\n", $ok ? 'OK' : 'ÉCHEC', $retard, $d[0], $d[3], $r['appuis'], empty($r['annule']) ? ' (fini avant)' : '', $reel, $r['mode'], $fin);
		}
	}
}
// Plein écran demandé (true) ou avec infos (false), depuis chaque écran : position exacte seulement
if (!$ancien) {
	foreach (array(0, 1500) as $retard) {
		foreach (array(array('pochette', 'vu'), array('menu', 'vu'), array('infos', 'vu'), array('zoom', 'vu'), array('infos', 'spectre'), array('zoom', 'spectre')) as $d) {
			foreach (array(array('vu', true), array('vu', false), array('spectre', true), array('spectre', false)) as $c) {
				poser($dossier, $d[0], $d[1], $retard);
				$r = $api->allerEcran($c[0], '', $appliPochette, null, false, null, $c[1]);
				$obtenu = lu($dossier);
				$voulu = $c[0] . ($c[1] ? '-zoom' : '');
				$ok = $obtenu == $voulu && $r['mode'] == $c[0] && $r['zoom'] === $c[1] && $r['appuis'] <= 5;
				$total++;
				if (!$ok) $echecs++;
				printf("%-6s retard %4d ms  %-9s %-8s → %-13s : %-13s %d appui(s)\n", $ok ? 'OK' : 'ÉCHEC', $retard, $d[0], $d[1], $voulu, $obtenu, $r['appuis']);
			}
		}
	}
}
proc_terminate($serveur);
array_map('unlink', glob($dossier . '/*'));
@rmdir($dossier);
echo "\n" . ($total - $echecs - $limites) . "/$total cas OK, $limites limite(s) connue(s), $echecs échec(s)\n";
exit($echecs == 0 ? 0 : 1);
