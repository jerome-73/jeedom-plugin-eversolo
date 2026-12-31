<?php
/* Tests de eversoloTemplates : lecture des templates livrés, import ZIP strict. Usage : php tests/test_templates.php */
require __DIR__ . '/../core/class/eversoloTemplates.class.php';
$echecs = 0;
function verifier($ok, $msg) { global $echecs; echo ($ok ? '  ok   ' : '  ECHEC ') . $msg . "\n"; if (!$ok) { $echecs++; } }
$tmp = sys_get_temp_dir() . '/evs-tpl-' . getmypid();
@mkdir($tmp, 0775, true);
// 1. templates livrés
foreach (eversoloTemplates::idsLivres() as $id) {
	$t = eversoloTemplates::lire($id);
	verifier($t !== null && strpos(eversoloTemplates::css($t), '.evs-t-' . $id) !== false, 'template livré « ' . $id . ' » lisible, CSS généré');
}
verifier(count(eversoloTemplates::idsLivres()) === 10, '10 templates livrés');
// 2. ZIP valide / invalides (dossier d'import dans /tmp via lien : on teste la validation seulement)
function zipDepuis($base, $retirer, $ajouter, $remplacer, $fichier) {
	$src = new ZipArchive(); $src->open($base);
	$dst = new ZipArchive(); @unlink($fichier); $dst->open($fichier, ZipArchive::CREATE);
	for ($i = 0; $i < $src->numFiles; $i++) {
		$n = $src->getNameIndex($i);
		if (in_array($n, $retirer, true)) { continue; }
		$dst->addFromString($n, isset($remplacer[$n]) ? $remplacer[$n] : $src->getFromIndex($i));
	}
	foreach ($ajouter as $n => $c) { $dst->addFromString($n, $c); }
	$dst->close(); $src->close();
}
$base = $tmp . '/base.zip';
exec('python3 ' . escapeshellarg(__DIR__ . '/templates/make_example.py') . ' ' . escapeshellarg($base));
$json = json_decode(file_get_contents(__DIR__ . '/../core/templates/saphir.json'), true);
eversoloTemplates::$racineTest = $tmp . '/data';
$r = eversoloTemplates::importerZip($base);
verifier($r['ok'] === true && $r['id'] === 'exemple', 'import du template d\'exemple valide' . ($r['ok'] ? '' : ' : ' . implode(' ; ', $r['erreurs'])));
verifier(eversoloTemplates::lire('exemple') !== null && is_file($tmp . '/data/exemple/icons/radio.svg'), 'template importé relu, icônes écrites');
$v = array(eversoloTemplates::versionIcones('exemple')); touch($tmp . '/data/exemple/icons/radio.svg', time() + 5); clearstatcache(); $v[] = eversoloTemplates::versionIcones('exemple');
verifier($v[0] !== '' && $v[0] !== $v[1] && eversoloTemplates::versionIcones('saphir') === '', 'icônes du template : leur version change quand une icône est remplacée');
$r = eversoloTemplates::importerZip($base);
verifier($r['ok'] === false, 'second import du même id refusé');
verifier(eversoloTemplates::supprimer('exemple') && !is_dir($tmp . '/data/exemple'), 'suppression du template importé');
verifier(eversoloTemplates::supprimer('saphir') === false, 'un template livré ne se supprime pas');
$cas = array(
	'icône manquante' => array(array('icons/radio.svg'), array(), array()),
	'fichier inconnu' => array(array(), array('exe.sh' => 'x'), array()),
	'SVG avec script' => array(array(), array(), array('icons/radio.svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><script>alert(1)</script></svg>')),
	'SVG viewBox 32' => array(array(), array(), array('icons/radio.svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><path d="M0 0h10"/></svg>')),
	'sans licence' => array(array('LICENSE'), array(), array()),
	'police absente du ZIP' => array(array(), array(), array('template.json' => json_encode(array_replace_recursive(array_merge($json, array('id' => 'exemple', 'licence' => 'x')), array('polices' => array('corps' => array('famille' => 'Inconnue Sans'))))))),
	'couleur dangereuse' => array(array(), array(), array('template.json' => json_encode(array_merge($json, array('id' => 'exemple', 'licence' => 'x', 'clair' => array_merge($json['clair'], array('accent' => 'red;} body{display:none'))))))),
	'paramètre d\'afficheur manquant' => array(array(), array(), array('template.json' => json_encode(array_merge($json, array('id' => 'exemple', 'licence' => 'x', 'clair' => array_merge($json['clair'], array('afficheur' => array('type' => 'vu', 'fond' => '#000')))))))),
	'id réservé' => array(array(), array(), array('template.json' => json_encode(array_merge($json, array('id' => 'saphir', 'licence' => 'x'))))),
	'PNG trop grand' => array(array(), array('preview.png' => str_repeat('x', 300000)), array()),
);
foreach ($cas as $nom => $c) {
	zipDepuis($base, $c[0], $c[1], $c[2], $tmp . '/cas.zip');
	$r = eversoloTemplates::importerZip($tmp . '/cas.zip');
	verifier($r['ok'] === false && count($r['erreurs']) > 0, 'refusé : ' . $nom . ' → ' . (isset($r['erreurs'][0]) ? $r['erreurs'][0] : ''));
}
verifier(!is_dir($tmp . '/data/exemple'), 'aucun dossier créé par les imports refusés');
// 3. éditeur : duplication d'un template livré, enregistrement, export, réimport
$dup = $json; $dup['id'] = 'mon-saphir'; $dup['nom'] = 'Mon Saphir'; $dup['licence'] = 'Création personnelle';
$dup['sombre']['accent'] = '#ff00aa';
$r = eversoloTemplates::enregistrer($dup, 'creer', false);
verifier($r['ok'] === true && !is_dir($tmp . '/data/mon-saphir'), 'contrôle seul : valide, rien d\'écrit');
$r = eversoloTemplates::enregistrer($dup, 'creer');
verifier($r['ok'] === true && is_file($tmp . '/data/mon-saphir/template.json'), 'enregistrement d\'une copie de Saphir' . ($r['ok'] ? '' : ' : ' . implode(' ; ', $r['erreurs'])));
$lu = eversoloTemplates::lire('mon-saphir');
verifier($lu !== null && $lu['sombre']['accent'] === '#ff00aa' && $lu['livre'] === false && !eversoloTemplates::aIconesPerso('mon-saphir'), 'copie relue, accent modifié, icônes du plugin');
verifier(eversoloTemplates::enregistrer($dup, 'creer')['ok'] === false, 'création refusée si l\'identifiant existe');
$dup['sombre']['accent'] = '#00ff00';
verifier(eversoloTemplates::enregistrer($dup, 'modifier')['ok'] === true && eversoloTemplates::lire('mon-saphir')['sombre']['accent'] === '#00ff00', 'modification enregistrée');
$mauvais = $dup; $mauvais['id'] = 'saphir';
verifier(eversoloTemplates::enregistrer($mauvais, 'creer')['ok'] === false, 'un id de template livré est refusé');
$mauvais = $dup; $mauvais['sombre']['accent'] = 'red;} body{display:none';
$r = eversoloTemplates::enregistrer($mauvais, 'modifier');
verifier($r['ok'] === false && strpos($r['erreurs'][0], 'accent') !== false && strpos($r['erreurs'][0], 'valeur absente') === false, 'couleur dangereuse refusée, message en français courant : ' . (isset($r['erreurs'][0]) ? $r['erreurs'][0] : ''));
$mauvais = $dup; $mauvais['polices']['titre']['famille'] = 'Police Inconnue';
verifier(eversoloTemplates::enregistrer($mauvais, 'modifier')['ok'] === false, 'police non fournie refusée');
$zipExport = eversoloTemplates::exporterZip('mon-saphir');
verifier($zipExport !== null && filesize($zipExport) > 0, 'export ZIP produit');
verifier(eversoloTemplates::exporterZip('saphir') === null, 'un template livré ne s\'exporte pas en ZIP');
verifier(eversoloTemplates::supprimer('mon-saphir'), 'suppression de la copie');
$r = eversoloTemplates::importerZip($zipExport);
verifier($r['ok'] === true && $r['id'] === 'mon-saphir', 'le ZIP exporté se réimporte (icônes du plugin)' . ($r['ok'] ? '' : ' : ' . implode(' ; ', $r['erreurs'])));
verifier(count(eversoloTemplates::famillesDisponibles()) >= 5 && count(eversoloTemplates::afficheursDefauts()) >= 8, 'polices et afficheurs proposés à l\'éditeur');
// Limite de 10 templates personnels : le 11e est refusé (création et import), avec un message clair
$zipExport2 = eversoloTemplates::exporterZip('mon-saphir');
eversoloTemplates::supprimer('mon-saphir');
// Contrôle seul d'un ZIP : valide, mais rien n'est écrit
$r = eversoloTemplates::importerZip($zipExport2, false);
verifier($r['ok'] === true && $r['id'] === 'mon-saphir' && $r['nom'] === 'Mon Saphir' && eversoloTemplates::lire('mon-saphir') === null, 'contrôle seul d\'un ZIP valide : rien n\'est importé');
for ($i = 1; $i <= 10; $i++) { $c = $dup; $c['id'] = 'perso-' . $i; $c['nom'] = 'Perso ' . $i; eversoloTemplates::enregistrer($c, 'creer'); }
verifier(eversoloTemplates::limiteAtteinte(), '10 templates personnels : limite atteinte');
$c = $dup; $c['id'] = 'perso-11'; $c['nom'] = 'Perso 11';
$r = eversoloTemplates::enregistrer($c, 'creer');
verifier($r['ok'] === false && strpos(implode(' ', $r['erreurs']), 'maximum') !== false, 'le 11e template est refusé à la création : ' . implode(' ; ', $r['erreurs']));
$c = $dup; $c['id'] = 'perso-3'; $c['nom'] = 'Perso 3 modifié';
verifier(eversoloTemplates::enregistrer($c, 'modifier')['ok'] === true, 'modifier reste possible à la limite');
$r = eversoloTemplates::importerZip($zipExport2);
verifier($r['ok'] === false && strpos(implode(' ', $r['erreurs']), 'limite') !== false, 'import refusé à la limite');
for ($i = 1; $i <= 10; $i++) { eversoloTemplates::supprimer('perso-' . $i); }
verifier(!eversoloTemplates::limiteAtteinte(), 'après suppression, la limite est levée');
// Fond de tuile : une couleur seule ou en dernière couche est enveloppée dans un dégradé (sinon le fond de la tuile disparaît)
verifier(eversoloTemplates::fondEnCouches('#1b1d1a') === 'linear-gradient(#1b1d1a,#1b1d1a)', 'fond uni : enveloppé dans un dégradé');
verifier(eversoloTemplates::fondEnCouches('radial-gradient(circle at 12% 0%,rgba(1,2,3,.4),transparent 45%),#0c0b14') === 'radial-gradient(circle at 12% 0%,rgba(1,2,3,.4),transparent 45%),linear-gradient(#0c0b14,#0c0b14)', 'fond dégradé + couleur : couleur enveloppée');
verifier(eversoloTemplates::fondEnCouches('linear-gradient(#fff,#000)') === 'linear-gradient(#fff,#000)', 'fond dégradé : inchangé');
// Texte posé sur l'accent toujours lisible ; les templates livrés gardent le leur, un blanc sur vert clair devient foncé
$fixe = 0; $perso = null;
foreach (glob(__DIR__ . '/../core/templates/*.json') as $f) {
	$t = json_decode(file_get_contents($f), true);
	$fixe += substr_count(eversoloTemplates::css($t), '--evs-sur-accent:' . $t['clair']['surAccent'] . ';') > 0 && strpos(eversoloTemplates::css($t), '--evs-sur-accent:' . $t['sombre']['surAccent'] . ';') !== false ? 1 : 0;
	$perso = $t;
}
verifier($fixe === 10, 'texte sur l\'accent : inchangé pour les 10 templates livrés');
$perso['sombre']['accent'] = '#4ADE80'; $perso['sombre']['surAccent'] = '#fff'; $perso['clair']['accent'] = '#15803D'; $perso['clair']['surAccent'] = '#111';
$cssPerso = eversoloTemplates::css($perso);
verifier(strpos($cssPerso, '--evs-sur-accent:#111111;') !== false && strpos($cssPerso, '--evs-sur-accent:#ffffff;') !== false, 'texte sur l\'accent : foncé sur un vert clair, blanc sur un vert foncé');
// Activation des templates (coche verte / croix rouge de l'éditeur)
verifier(eversoloTemplates::estActif('saphir'), 'un template est actif par défaut');
eversoloTemplates::definirActif('saphir', false);
verifier(!eversoloTemplates::estActif('saphir') && eversoloTemplates::estActif('epure'), 'désactivation d\'un seul template');
eversoloTemplates::definirActif('inconnu-xyz', false);
verifier(eversoloTemplates::desactives() === array('saphir'), 'un identifiant inconnu n\'est pas retenu');
eversoloTemplates::definirActif('saphir', true);
verifier(eversoloTemplates::desactives() === array(), 'réactivation');
// Comme Jeedom : config::byKey décode lui-même un JSON enregistré (la liste revient en tableau, pas en texte)
class config {
	public static $v = array();
	public static function save($k, $val, $p = 'core') { self::$v[$p . '/' . $k] = (is_array($val) || is_object($val)) ? json_encode($val) : $val; }
	public static function byKey($k, $p = 'core', $def = '') { $r = self::$v[$p . '/' . $k] ?? $def; if (is_string($r)) { $d = json_decode($r, true); if (json_last_error() === JSON_ERROR_NONE && is_array($d)) { return $d; } } return $r; }
}
eversoloTemplates::definirActif('regie', false);
verifier(eversoloTemplates::desactives() === array('regie') && !eversoloTemplates::estActif('regie'), 'désactivation conservée avec la config de Jeedom (liste décodée)');
eversoloTemplates::definirActif('regie', true);
verifier(eversoloTemplates::desactives() === array() && eversoloTemplates::estActif('regie'), 'réactivation avec la config de Jeedom');
echo $echecs === 0 ? "Tous les tests sont passés\n" : "$echecs échec(s)\n";
exit($echecs === 0 ? 0 : 1);
