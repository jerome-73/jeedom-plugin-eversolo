<?php
// Tests des styles et scripts communs (tuile et fenêtres) gardés par le navigateur. Usage : php tests/test_commun.php
require_once __DIR__ . '/../core/class/eversoloCommun.class.php';
$ok = 0; $ko = 0;
/** Compare deux valeurs et compte le résultat */
function verifier($nom, $attendu, $obtenu) {
	global $ok, $ko;
	if ($attendu === $obtenu) { $ok++; return; }
	$ko++; echo "ÉCHEC : $nom\n  attendu : " . var_export($attendu, true) . "\n  obtenu  : " . var_export($obtenu, true) . "\n";
}
verifier('Style : commentaires et lignes vides retirés', ".a { color: red; }\n.b { top: 0; }\n", eversoloCommun::sansCommentaires("/* un\n   deux */\n.a { color: red; /* x */}\n\n\n.b { top: 0; }\n", true));
verifier('Script : seulement les commentaires qui occupent leur ligne', "var u = 'http://exemple.fr/a' // reste\nvar r = '/*' + x\n",
	eversoloCommun::sansCommentaires("/**\n * Entrée : rien\n */\n  // seul\nvar u = 'http://exemple.fr/a' // reste\n\nvar r = '/*' + x\n", false));
verifier('Script : le code qui suit un commentaire sur sa ligne reste', "/* a */ var b = 1\nvar c = 2\n", eversoloCommun::sansCommentaires("/* a */ var b = 1\nvar c = 2\n/* d */\n", false));
verifier('Version : stable, différente selon la langue', array(true, false), array(eversoloCommun::version('fr_FR') === eversoloCommun::version('fr_FR'), eversoloCommun::version('fr_FR') === eversoloCommun::version('en_US')));
$chargeur = eversoloCommun::chargeur('tuile', 'abc');
verifier('Chargeur : sans dièse (tags de Jeedom), terminé par un point-virgule', array(false, ';'), array(strpos($chargeur, '#'), substr(rtrim($chargeur), -1)));
$traduire = function ($texte, $chemin) { return '/*' . $chemin . '*/' . $texte; };
foreach (eversoloCommun::PARTIES as $partie) {
	$js = eversoloCommun::contenu($partie, 'window.essai = 1', $traduire);
	verifier($partie . ' : reconnue par le chargeur, notée comme chargée', array(0, true), array(strpos($js, '/* eversolo'), strpos($js, 'eversoloCommun.parties.' . $partie . ' = true') !== false));
	verifier($partie . ' : ouverture des fenêtres', $partie !== 'fenetres', strpos($js, 'window.essai = 1') !== false && strpos($js, 'eversoloEchap') !== false);
	verifier($partie . ' : script de la tuile traduit', $partie === 'tuile', strpos($js, '/*plugins/eversolo/desktop/js/eversolo.tuile.js*/') !== false);
}
foreach (array_merge(eversoloCommun::STYLES_TUILE, eversoloCommun::STYLES_FENETRES) as $nom) {
	$css = eversoloCommun::fichier('core/template/eversolo.' . $nom . '.css');
	verifier('Style ' . $nom . ' : lu, sans commentaire, accolades équilibrées', array(true, false, 0), array(strlen($css) > 500, strpos($css, '/*'), substr_count($css, '{') - substr_count($css, '}')));
}
// Tout style demandé par le plugin existe parmi les parties envoyées
preg_match_all("/baliseStyle\('([\w-]+)'\)/", file_get_contents(__DIR__ . '/../core/class/eversolo.class.php'), $m);
verifier('Fenêtres : styles tous envoyés', array(), array_values(array_diff($m[1], eversoloCommun::STYLES_FENETRES)));
preg_match_all('/data-evs-style="([\w-]+)"/', file_get_contents(__DIR__ . '/../core/template/dashboard/eversolo.html'), $m);
verifier('Tuile : styles tous envoyés', eversoloCommun::STYLES_TUILE, $m[1]);
// Images et polices : l'adresse suit le fichier, même quand la version du plugin ne change pas
require_once __DIR__ . '/../core/class/eversoloTemplates.class.php';
$f = tempnam(sys_get_temp_dir(), 'evs'); file_put_contents($f, 'ancienne'); touch($f, 1700000000); clearstatcache(); $v = array(eversoloTemplates::versionFichier($f), eversoloTemplates::versionFichier($f));
file_put_contents($f, 'nouvelle image'); touch($f, 1700000000); clearstatcache(); $v[] = eversoloTemplates::versionFichier($f); touch($f, 1700000001); clearstatcache(); $v[] = eversoloTemplates::versionFichier($f); unlink($f);
verifier('Version d\'un fichier : stable, différente si la taille ou la date change', array(true, 3), array($v[0] === $v[1], count(array_unique($v))));
$sansVersion = array();
foreach (array_merge(glob(__DIR__ . '/../core/class/*.php'), glob(__DIR__ . '/../core/ajax/*.php'), glob(__DIR__ . '/../desktop/js/*.js'), glob(__DIR__ . '/../desktop/php/*.php')) as $f) {
	foreach (preg_grep("#[\"']plugins/eversolo/core/template/#", file($f)) as $n => $ligne) {
		// template/dashboard/ : fichier lu par le serveur, jamais par le navigateur
		if (strpos($ligne, '?v=') === false && strpos($ligne, 'template/dashboard/') === false) { $sansVersion[] = basename($f) . ':' . ($n + 1); }
	}
}
verifier('Images et polices du plugin : aucune adresse sans version', array(), $sansVersion);
$css = ''; foreach (eversoloTemplates::ids() as $id) { $css .= eversoloTemplates::cssPolices(eversoloTemplates::lire($id)); }
verifier('Polices des templates : toutes avec leur version', array(true, substr_count($css, 'url(')), array(strpos($css, 'url(') !== false, preg_match_all('/\.woff2\?v=[0-9a-f]+-[0-9a-f]+\)/', $css)));
echo "$ok réussis, $ko échec(s)\n" . ($ko ? '' : "Tous les tests sont passés\n");
exit($ko ? 1 : 0);
