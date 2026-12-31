<?php
// Génère les pages de contrôle de la fenêtre Réglages avancés (HTML + CSS seuls) dans $argv[1] (défaut /tmp/rg).
// Prérequis : simulateurs sur 9529 (normal) et 9530 (EVS_SIM_PROFILS=8) ; puis : node tests/reglages/verif.js
$sortie = isset($argv[1]) ? rtrim($argv[1], '/') : '/tmp/rg';
$racine = dirname(__DIR__, 2);
require $racine . '/core/class/eversoloApi.class.php';
require $racine . '/core/class/eversoloReglages.class.php';
$css = file_get_contents($racine . '/core/template/eversolo.reglages.css') . file_get_contents($racine . '/core/template/eversolo.boutons.css');
$css0 = file_get_contents($racine . '/core/template/eversolo.listes.css');
foreach (array('std' => 9529, 'charge' => 9530) as $nom => $port) {
	$d = eversoloReglages::lire(new eversoloApi('127.0.0.1', $port, 3));
	$b = array('Entrée' => 'Lecteur interne', 'Sortie' => 'XLR / RCA', 'DSP' => 'Non', 'Caisson' => 'Non', 'Firmware' => 'v1.6.15');
	$h = eversoloReglages::html($d, $b, 3);
	foreach (array('tpl' => 'evs-modale evs-nuit evs-sombre evs-c-ambre evs-fen evs-f-rond', 'clair' => 'evs-modale evs-nuit evs-c-ocean evs-fen evs-f-rond', 'standard' => 'evs-modale-std evs-fen evs-f-rond') as $m => $cl) {
		$page = '<!doctype html><meta charset=utf-8><meta name=viewport content="width=device-width,initial-scale=1"><style>body{margin:0;font-family:sans-serif}' . ($m === 'standard' ? '' : $css0) . $css . '</style><div id="m" class="' . $cl . '">' . $h . '</div><script>var m=document.getElementById("m");' . eversoloReglages::script() . '</script>';
		file_put_contents("$sortie/$nom-$m.html", $page);
	}
}
echo "ok\n";
