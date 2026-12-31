<?php
// Aperçu local de la fenêtre « Réglages avancés » : le vrai code du plugin (eversoloReglages) lu et écrit sur le simulateur de lecteur.
// Paramètres : ?cas=std|charge  &mode=tpl|clair|standard  &largeur=ordi|tel|tel320  ; ?relire=1 renvoie seulement la fenêtre (bouton « Relire »).
$racine = is_dir(__DIR__ . '/plugin') ? __DIR__ . '/plugin' : dirname(__DIR__, 2);
require $racine . '/core/class/eversoloApi.class.php';
require $racine . '/core/class/eversoloReglages.class.php';
eversoloReglages::$dossierSauvegardes = sys_get_temp_dir() . '/evs-sauvegardes-banc';
$ports = array('std' => 9529, 'charge' => 9530, 'ecart' => 9532);
$cas = (isset($_GET['cas']) && isset($ports[$_GET['cas']])) ? $_GET['cas'] : 'std';
$port = $ports[$cas];
// Ajax du plugin simulé : mêmes réponses que eversolo.ajax.php (choix d'une liste, écriture relue), sur le lecteur simulé du cas choisi
if (isset($_GET['ajax'])) {
	header('Content-Type: application/json');
	try {
		$api = new eversoloApi('127.0.0.1', $port, 3);
		$format = isset($_COOKIE['evs_format']) && $_COOKIE['evs_format'] === 'num' ? 'num' : 'true';
		if ($_POST['action'] === 'dspEcrire') {
			$r = array('bandeau' => null) + eversoloReglages::dspEcrire($api, (string) $_POST['dsp'] === '1', intval($_POST['source']), isset($_POST['enable']) ? ($_POST['enable'] === '1') : null, isset($_POST['eqId']) ? intval($_POST['eqId']) : null);
		} elseif ($_POST['action'] === 'profilEcrire') {
			$r = eversoloReglages::profilEcrire($api, (string) $_POST['act'], (string) $_POST['dsp'] === '1', intval(isset($_POST['profil']) ? $_POST['profil'] : 0), (string) (isset($_POST['nom']) ? $_POST['nom'] : ''), intval(isset($_POST['preset']) ? $_POST['preset'] : 0), (string) (isset($_POST['confirmation']) ? $_POST['confirmation'] : ''), isset($_GET['niveau']) && $_GET['niveau'] === '2' ? 2 : 1);
		} elseif ($_POST['action'] === 'profilEditeur') {
			$act = (string) $_POST['act']; $dspB = (string) $_POST['dsp'] === '1'; $pid = intval($_POST['profil']); $avant = array(); $sauv = '';
			if ($act === 'enregistrer' || $act === 'essayerreg') { $c = json_decode((string) $_POST['donnees'], true); $rm = eversoloReglages::profilModifier($api, $dspB, $pid, is_array($c) ? $c : array()); if ($act === 'essayerreg') { $sauv = $rm['sauvegarde']; } }
			elseif ($act === 'essayer') { $avant = eversoloReglages::profilDetail($api, $dspB, $pid)['courbe']; $sauv = eversoloReglages::profilEcrire($api, 'preset', $dspB, $pid, '', intval($_POST['preset']), '', 1)['sauvegarde']; }
			elseif ($act === 'annuler') { eversoloReglages::profilRestaurer($api, $dspB, $pid, (string) $_POST['fichier']); }
			$r = array('ok' => true, 'sauvegarde' => $sauv, 'html' => eversoloReglages::profilEditeurHtml(eversoloReglages::profilDetail($api, $dspB, $pid), $avant, $sauv));
		} elseif ($_POST['action'] === 'reglagesChoix') {
			$r = eversoloReglages::choix($api, (string) $_POST['tag'], isset($_GET['niveau']) && $_GET['niveau'] === '2');
		} else {
			$r = eversoloReglages::ecrire($api, (string) $_POST['tag'], (string) $_POST['valeur'], $format, isset($_GET['niveau']) && $_GET['niveau'] === '2');
			if ($r['ok']) setcookie('evs_format', $r['format']);
			$r['bandeau'] = null;
		}
		// Bandeau joint à chaque écriture, comme eversolo::bandeauReglages
		if (array_key_exists('bandeau', $r)) { $r['bandeau'] = etats(eversoloReglages::lire($api, false)); }
		echo json_encode(array('state' => 'ok', 'result' => $r));
	} catch (Exception $e) {
		echo json_encode(array('state' => 'error', 'result' => $e->getMessage()));
	}
	return;
}
$mode = isset($_GET['mode']) && in_array($_GET['mode'], array('tpl', 'clair', 'standard'), true) ? $_GET['mode'] : 'tpl';
$largeur = isset($_GET['largeur']) && in_array($_GET['largeur'], array('tel', 'tel320'), true) ? $_GET['largeur'] : 'ordi';
$classes = array('tpl' => 'evs-modale evs-nuit evs-sombre evs-c-ambre', 'clair' => 'evs-modale evs-nuit evs-c-ocean', 'standard' => 'evs-modale-std');
/** Bandeau : DSP de l'entrée en cours, égaliseur et caisson relus sur le simulateur (dans Jeedom : commandes info). @param array $d eversoloReglages::lire ; @return array dsp, egaliseur, caisson => 0 ou 1 */
function etats(array $d) {
	$caisson = false;
	foreach ($d['onglets'] as $o) { foreach ($o['sections'] as $sec) { foreach ($sec['lignes'] as $l) { if ($l['tag'] === 'SettingsItemTagSubSwitchEnable') { $caisson = $l['etat']; } } } }
	$dspActif = false;
	foreach ($d['dsp']['entrees'] as $e) { if ($e['id'] === $d['dsp']['courant'] && $e['actif']) { $dspActif = true; } }
	$eqActif = false;
	foreach ($d['dsp']['sorties'] as $e) { if ($e['actif']) { $eqActif = true; } }
	return array('dsp' => $dspActif ? 1 : 0, 'egaliseur' => $eqActif ? 1 : 0, 'caisson' => $caisson ? 1 : 0);
}
/** Fenêtre (HTML) : lecture du simulateur par le vrai code du plugin */
function fenetre($port, $cas = 'std') {
	$tout = isset($_GET['niveau']) && $_GET['niveau'] === '2';
	$d = eversoloReglages::lire(new eversoloApi('127.0.0.1', $port, 3), $tout);
	$valeurs = array();
	foreach (etats($d) as $cle => $v) { $valeurs[$cle] = array('valeur' => $v ? 'Oui' : 'Non', 'repere' => $cle); }
	$bandeau = array('Entrée' => 'Lecteur interne', 'Sortie' => array('valeur' => 'XLR / RCA', 'info' => eversoloReglages::infoSortie('XLR/RCA')), 'DSP' => $valeurs['dsp'], 'Égaliseur' => $valeurs['egaliseur'], 'Caisson' => $valeurs['caisson'], 'Firmware' => 'v1.6.15');
	// ?avis=1 : réglages que le lecteur ne propose pas sur la sortie en cours
	if (isset($_GET['avis'])) { foreach (array('dsp' => 'le DSP', 'egaliseur' => 'l\'égaliseur', 'caisson' => 'le caisson') as $cle => $nom) { $d['avis'][$cle] = 'Sans effet pour l\'instant : le lecteur ne propose pas ' . $nom . ' avec l\'entrée et la sortie en cours (Entrée Bluetooth, Sortie OPT/COAX).'; } }
	return eversoloReglages::html($d, $bandeau, 0, $tout ? 2 : 1);
}
if (isset($_GET['relire'])) { echo fenetre($port, $cas); return; }
// Style commun des boutons ; ?format=rect : boutons rectangulaires
$css = file_get_contents($racine . '/core/template/eversolo.reglages.css') . file_get_contents($racine . '/core/template/eversolo.boutons.css');
$format = ' evs-fen ' . (isset($_GET['format']) && $_GET['format'] === 'rect' ? 'evs-f-rect' : 'evs-f-rond');
if ($mode !== 'standard') $css = file_get_contents($racine . '/core/template/eversolo.listes.css') . $css;
$w = array('ordi' => 760, 'tel' => 390, 'tel320' => 320);
?><!doctype html><html lang="fr"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Aperçu Réglages avancés</title>
<style>body{margin:0;font-family:"Lato","Segoe UI",Arial,sans-serif;background:#cfd3d8}
.barre{display:flex;flex-wrap:wrap;gap:8px;padding:10px 16px;background:#22262e;color:#fff;font-size:13px;align-items:center}
.barre a{color:#fff;padding:4px 10px;border:1px solid #fff5;border-radius:14px;text-decoration:none}.barre a.on{background:#f59e0b;color:#000;border-color:#f59e0b}
.cadre{display:flex;justify-content:center;padding:16px}.fen{width:<?= $w[$largeur] ?>px;max-width:100%;border-radius:10px;overflow:hidden;box-shadow:0 10px 40px #0004;background:<?= $mode === 'standard' ? '#fff' : 'transparent' ?>}
.titre{background:#3c4652;color:#fff;padding:10px 16px;font-size:15px}
#m{max-height:78vh;overflow:auto}
<?= $mode === 'standard' ? '.fen{color:#333}' : '' ?></style><style><?= $css ?></style>
<div class="barre"><b>Aperçu local, vrai code (cliquez « Modifier »)</b>
<?php
foreach (array('cas' => array('std' => 'Relevés A10', 'charge' => '8 profils', 'ecart' => 'Gapless ignoré'), 'mode' => array('tpl' => 'Sombre', 'clair' => 'Clair', 'standard' => 'Standard'), 'largeur' => array('ordi' => 'Ordinateur', 'tel' => 'Téléphone 390', 'tel320' => '320 px')) as $cle => $choix) {
	foreach ($choix as $v => $lib) {
		$p = array('cas' => $cas, 'mode' => $mode, 'largeur' => $largeur); $p[$cle] = $v;
		echo '<a class="' . ($p[$cle] === ${$cle} ? 'on' : '') . '" href="?' . http_build_query($p) . '">' . htmlspecialchars($lib) . '</a> ';
	}
}
?></div>
<div class="cadre"><div class="fen"><div class="titre">Réglages avancés</div><div id="m" class="<?= $classes[$mode] . $format ?>"><?= fenetre($port, $cas) ?></div></div></div>
<script><?php readfile($racine . '/desktop/js/eversolo.croix.js'); ?></script>
<script>var m = document.getElementById('m')
<?= eversoloReglages::script(1, '?ajax=1&cas=' . $cas . (isset($_GET['niveau']) ? '&niveau=' . $_GET['niveau'] : '')) ?>
// « Relire » : relit le simulateur et remplace la fenêtre, comme le fait le plugin dans Jeedom
window.eversoloRelireReglages = function (zone) {
  var actif = zone.querySelector('[data-evs-onglet][aria-selected=true]'); actif = actif ? actif.getAttribute('data-evs-onglet') : ''
  var racine = zone.querySelector('.evs-reg'); var enEdition = racine && racine.classList.contains('evs-reg-edition')
  fetch('?relire=1&cas=<?= $cas ?><?= isset($_GET['niveau']) ? '&niveau=' . $_GET['niveau'] : '' ?>').then(function (r) { return r.text() }).then(function (h) {
    zone.innerHTML = h
    zone.querySelectorAll('[data-evs-onglet]').forEach(function (o) { if (actif && o.getAttribute('data-evs-onglet') === actif) o.click() })
    if (enEdition) { var mo = zone.querySelector('.evs-reg-modifier'); if (mo) mo.click() }
  })
}
</script></html>
