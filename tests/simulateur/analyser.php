<?php
/*
 * Analyse des journaux des faux lecteurs : php tests/simulateur/analyser.php [dossier] [depuis_secondes]
 * Pour chaque lecteur : requêtes par minute, écart moyen et maximal entre deux getState,
 * et nombre de requêtes superposées (une requête commencée avant la fin de la précédente).
 */
$dossier = isset($argv[1]) ? $argv[1] : __DIR__ . '/etat';
$depuis = isset($argv[2]) ? microtime(true) - floatval($argv[2]) : 0;

/** Lit un journal : liste de array(debut, fin, pid, chemin) triée par début, après $depuis */
function lireJournal($fichier, $depuis) {
	$lignes = array();
	foreach (file($fichier, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) {
		$p = explode(' ', $l, 4);
		if (count($p) == 4 && floatval($p[0]) >= $depuis) {
			$lignes[] = array(floatval($p[0]), floatval($p[1]), intval($p[2]), $p[3]);
		}
	}
	usort($lignes, function ($a, $b) { return $a[0] <=> $b[0]; });
	return $lignes;
}

printf("%-12s %8s %8s %10s %10s %12s\n", 'Lecteur', 'Requêtes', 'Par min', 'Écart moy', 'Écart max', 'Superposées');
foreach (glob($dossier . '/*.log') as $fichier) {
	$req = lireJournal($fichier, $depuis);
	if (count($req) == 0) {
		continue;
	}
	$duree = max(1, end($req)[1] - $req[0][0]);
	$etats = array_values(array_filter($req, function ($r) { return $r[3] == '/ZidooMusicControl/v2/getState'; }));
	$ecarts = array();
	for ($i = 1; $i < count($etats); $i++) {
		$ecarts[] = $etats[$i][0] - $etats[$i - 1][0];
	}
	$superposees = 0;
	$finMax = 0;
	foreach ($req as $r) {
		if ($r[0] < $finMax) {
			$superposees++;
		}
		$finMax = max($finMax, $r[1]);
	}
	printf("%-12s %8d %8.1f %9.2fs %9.2fs %12d\n", basename($fichier, '.log'), count($req), count($req) * 60 / $duree,
		$ecarts ? array_sum($ecarts) / count($ecarts) : 0, $ecarts ? max($ecarts) : 0, $superposees);
}
