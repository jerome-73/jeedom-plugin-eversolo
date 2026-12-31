<?php
/* Banc d'essai de l'éditeur de templates (hors Jeedom) : php -S 127.0.0.1:8082 -t tests/editeur tests/editeur/serveur.php
 * Sert une page avec jQuery et de faux bootbox/showAlert, et répond aux appels ajax avec eversoloTemplates (même logique que eversolo.ajax.php). */
require __DIR__ . '/../../core/class/eversoloTemplates.class.php';
$racine = realpath(__DIR__ . '/../..');
eversoloTemplates::$racineTest = sys_get_temp_dir() . '/evs-editeur-banc';
eversoloTemplates::$desactivesTest = is_file('/tmp/evs-banc-desactives.json') ? (array) json_decode(file_get_contents('/tmp/evs-banc-desactives.json'), true) : array();
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (strpos($uri, '/plugins/eversolo/') === 0 && strpos($uri, '..') === false) {
	$f = $racine . substr($uri, strlen('/plugins/eversolo'));
	if (strpos($uri, 'ajax') === false && is_file($f)) { header('Content-Type: ' . (substr($f, -5) == '.woff2' ? 'font/woff2' : 'application/octet-stream')); readfile($f); exit; }
}
if ($uri == '/jquery.js') { header('Content-Type: application/javascript'); readfile(getenv('JQUERY') ?: '/usr/share/javascript/jquery/jquery.min.js'); exit; }
if ($uri == '/editeur.js') { header('Content-Type: application/javascript'); readfile($racine . '/desktop/js/eversolo.editeur.js'); exit; }
if (strpos($uri, 'eversolo.ajax.php') !== false) {
	$a = $_REQUEST['action'] ?? '';
	$ok = function ($r) { header('Content-Type: application/json'); echo json_encode(array('state' => 'ok', 'result' => $r)); exit; };
	if ($a == 'importerTemplate') {
		$r = isset($_FILES['file']) ? eversoloTemplates::importerZip($_FILES['file']['tmp_name'], ($_REQUEST['controle'] ?? '') != '1') : array('ok' => false, 'erreurs' => array('aucun fichier'));
		if (!$r['ok']) { header('Content-Type: application/json'); echo json_encode(array('state' => 'error', 'result' => "Import refusé :\n- " . implode("\n- ", $r['erreurs']))); exit; }
		$ok(array('id' => $r['id'], 'nom' => $r['nom'] ?? $r['id']));
	}
	if ($a == 'editeurDonnees') {
		$liste = array();
		foreach (eversoloTemplates::ids() as $id) { $t = eversoloTemplates::lire($id); if ($t) { $liste[] = array('id' => $id, 'nom' => $t['nom'], 'livre' => $t['livre'], 'famille' => $t['famille'], 'fond' => $t['sombre']['fond'], 'accent' => $t['sombre']['accent'], 'actif' => eversoloTemplates::estActif($id)); } }
		$css = ''; foreach (eversoloTemplates::famillesDisponibles() as $fam) { $css .= str_replace('plugins/eversolo/', '/plugins/eversolo/', eversoloTemplates::cssPolices(array('id' => 'x', 'livre' => true, 'polices' => array('titre' => array('famille' => $fam))), '0.2.2')); }
		$ok(array('templates' => $liste, 'maxPerso' => eversoloTemplates::MAX_PERSO, 'polices' => eversoloTemplates::famillesDisponibles(), 'cadres' => eversoloTemplates::CADRES, 'afficheurs' => eversoloTemplates::AFFICHEURS, 'afficheursDefauts' => eversoloTemplates::afficheursDefauts(), 'cssPolices' => $css));
	}
	if ($a == 'activerTemplate') { eversoloTemplates::definirActif($_REQUEST['id'], $_REQUEST['actif'] == '1'); file_put_contents('/tmp/evs-banc-desactives.json', json_encode(eversoloTemplates::$desactivesTest)); $ok(array('id' => $_REQUEST['id'], 'actif' => $_REQUEST['actif'] == '1')); }
	if ($a == 'lireTemplate') { $ok(eversoloTemplates::lire($_REQUEST['id'])); }
	if ($a == 'enregistrerTemplate') { $ok(eversoloTemplates::enregistrer(json_decode($_REQUEST['template'], true), $_REQUEST['mode'] == 'modifier' ? 'modifier' : 'creer', ($_REQUEST['controle'] ?? '') != '1')); }
	if ($a == 'supprimerTemplate') { eversoloTemplates::supprimer($_REQUEST['id']); $ok(null); }
	exit;
}
?><!DOCTYPE html><html><head><meta charset="utf-8"><script src="/jquery.js"></script></head><body style="margin:0;font:14px system-ui">
<select id="sel_eversoloTemplate"></select>
<a id="bt_eversoloEditeur" class="btn">Ouvrir l'éditeur</a>
<div class="eversoloEditeurIndispo" style="display:none">Éditeur indisponible sur mobile</div>
<script>
var AJAX_REMPLACE = true; $.fn.showAlert = function (o) { window.__alerte = o.message; }; window.bootbox = { confirm: function (m, cb) { cb(true) } };
var _post = $.post; $.post = function (u, d, f, t) { return _post('/plugins/eversolo/core/ajax/eversolo.ajax.php', d, f, t) };
</script><script src="/editeur.js"></script></body></html>
