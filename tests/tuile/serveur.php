<?php
// Aperçu local de la tuile : le vrai gabarit eversolo.html rendu avec un jeu de valeurs factices et un faux « jeedom ».
// Paramètres : ?t=<id template>|studio|nuit  &v=auto|sombre|clair  &w=<largeur px>  &etat=lecture|pause  &anim=normal|reduite|lente  &afficheur=anime|fixe|non  &theme=dark|light  &charge=1 (noms longs)
$racine = dirname(__DIR__, 2);
require_once $racine . '/core/class/eversoloTemplates.class.php';
if (!function_exists('__')) { function __($t, $f = '') { return $t; } }
require_once $racine . '/core/class/eversoloServices.class.php';
require_once $racine . '/core/class/eversoloApi.class.php';
require_once $racine . '/core/class/eversoloCommun.class.php';
// Styles et scripts communs, comme l'action « commun » du plugin (l'ouverture des fenêtres est factice ici)
if (($_GET['action'] ?? '') === 'commun') {
	header('Content-Type: application/javascript; charset=utf-8');
	$commun = eversoloCommun::contenu((string) $_GET['partie'], '', function ($texte) { return preg_replace('/\{\{(.*?)\}\}/', '$1', $texte); });
	echo $_GET['v'] === 'essai-ancien' ? str_replace('container-type:', 'inconnu-type:', $commun) : $commun;
	return;
}
if (preg_match('#^/fa/#', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) { return false; } // Font Awesome local (lien symbolique non versionné)
// Niveaux audio factices pour l'afficheur synchronisé (vumètre et 20 bandes de spectre qui varient)
if (strpos(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), 'eversolo.ajax.php') !== false) {
	// Playlists factices (noms longs compris) pour le bouton « ajouter à une playlist de l'appareil »
	if (isset($_GET['action']) && $_GET['action'] === 'imageBiblio') { http_response_code(404); return; }
	if (isset($_POST['action']) && $_POST['action'] === 'playlistsAjout') {
		header('Content-Type: application/json');
		echo json_encode(array('state' => 'ok', 'result' => array(array('id' => 1, 'nom' => 'Soirée jazz', 'morceaux' => 24), array('id' => 2, 'nom' => 'Une playlist au nom vraiment très long pour vérifier la coupure du texte', 'morceaux' => 1), array('id' => 3, 'nom' => 'Route', 'morceaux' => 112))));
		return;
	}
	if (isset($_POST['action']) && $_POST['action'] === 'ajouterPlaylist') {
		header('Content-Type: application/json');
		echo json_encode(array('state' => 'ok', 'result' => array('id' => 1, 'nom' => ($_POST['nouveau'] ?? '') !== '' ? $_POST['nouveau'] : 'Soirée jazz', 'morceaux' => 25)));
		return;
	}
	header('Content-Type: application/json');
	$sp = array(); for ($i = 0; $i < 20; $i++) { $sp[] = round(mt_rand(0, 100) / 100, 2); }
	echo json_encode(array('state' => 'ok', 'result' => array('vu' => array(round(mt_rand(20, 95) / 100, 2), round(mt_rand(20, 95) / 100, 2)), 'sp' => $sp)));
	return;
}
if (isset($_GET['fichier'])) { // fichiers statiques du plugin (polices, icônes)
	$f = realpath($racine . '/' . strtok($_GET['fichier'], '?'));
	if ($f && strpos($f, $racine) === 0 && is_file($f)) {
		header('Content-Type: ' . (substr($f, -6) === '.woff2' ? 'font/woff2' : (substr($f, -4) === '.svg' ? 'image/svg+xml' : 'text/plain')));
		readfile($f);
	}
	return;
}
$t = isset($_GET['t']) ? $_GET['t'] : 'saphir';
$v = isset($_GET['v']) && in_array($_GET['v'], array('auto', 'sombre', 'clair'), true) ? $_GET['v'] : 'auto';
$w = isset($_GET['w']) ? intval($_GET['w']) : 680;
$theme = isset($_GET['theme']) && $_GET['theme'] === 'light' ? 'light' : 'dark';
$charge = isset($_GET['charge']);
$statut = (isset($_GET['etat']) && $_GET['etat'] === 'pause') ? 'Pause' : 'Lecture';
$tpl = eversoloTemplates::lire($t);
$classes = ($tpl ? 'evs-studio evs-c-ambre evs-tpl evs-t-' . $t . ' evs-v-' . $v : 'evs-' . $t . ' evs-c-ambre') . (isset($_GET['mini']) ? ' evs-mini' : '') . (isset($_GET['mobile']) ? ' evs-mobile' : '');
$css = $tpl ? eversoloTemplates::css($tpl) : '';
$css = str_replace('url(plugins/eversolo/core/template/', 'url(serveur.php?fichier=core/template/', $css);
$vals = array(
	'titre' => $charge ? 'Un titre vraiment très long pour vérifier que rien ne déborde de la tuile en mode téléphone' : 'Blue in Green',
	'artiste' => $charge ? 'Un artiste au nom aussi long que possible et ses invités spéciaux' : 'Miles Davis', 'album' => $charge ? 'Un album au titre interminable : édition anniversaire remasterisée' : 'Kind of Blue',
	'statut' => $statut, 'etat' => isset($_GET['eteint']) ? 0 : 1, 'position' => 83, 'duree' => 337, 'volume' => isset($_GET['vol']) ? intval($_GET['vol']) : 42, 'volume_db' => -28, 'muet' => isset($_GET['muet']) ? 1 : 0,
	'caracteristiques' => 'FLAC · 96 kHz · 24 bits', 'sortie_dac' => 'PCM 96 kHz · 24 bits', 'dsp' => 'Actif', 'caisson' => 'Actif',
	'favori_local' => isset($_GET['favori']) ? intval($_GET['favori']) : 0, 'playlist_ajout' => isset($_GET['playlist']) ? intval($_GET['playlist']) : 0, 'mode_lecture' => 'Répéter tout', 'source' => 'Lecteur interne', 'sortie' => 'XLR', 'ecran' => 1, 'origine' => isset($_GET['origine']) ? $_GET['origine'] : 'Bibliothèque', 'lecture_locale' => 1, 'lecture_radio' => 0,
);
// ?indic=dsp,eq,style,caisson : indicateurs actifs de la barre du bas (les quatre sont alors présents ; vide : tous éteints) ; ?dac=texte : sortie du DAC ('' : inconnue) ; ?mode=0 : pas de mode de lecture
$indic = isset($_GET['indic']) ? explode(',', $_GET['indic']) : null;
if ($indic !== null) {
	$vals = array_merge($vals, array('dsp' => intval(in_array('dsp', $indic, true)), 'egaliseur' => intval(in_array('eq', $indic, true)), 'egaliseur_profil' => in_array('eq', $indic, true) ? 'Sortie OPT/COAX (Salon)' : '',
		'style_sonore' => intval(in_array('style', $indic, true)), 'caisson' => intval(in_array('caisson', $indic, true))));
}
// ?sans=1 : la sortie en cours ne propose ni DSP ni caisson ; ?entree=<nom de $entreesExternes> : entrée externe sélectionnée, ?btitre=1 : titre envoyé en Bluetooth, &btduree=215 : durée trouvée chez Deezer
$vals['indicateurs'] = isset($_GET['sans']) ? 'egaliseur,style' : ($indic !== null ? 'dsp,egaliseur,style,caisson' : 'dsp,caisson');
$entreesExternes = array();
foreach (array('Entrée Bluetooth' => 'evs-bluetooth', 'Entrée USB-B' => 'evs-prise-usb-b', 'Entrée Optique 1' => 'evs-prise-optique', 'Entrée Coaxiale 1' => 'evs-prise-coaxiale', 'Entrée ARC' => 'evs-prise-hdmi-arc', 'RCA 1 In' => 'evs-prise-rca', 'Entrée XLR' => 'evs-prise-xlr') as $nomEntree => $ico) {
	$entreesExternes[$nomEntree] = array('icone' => $ico, 'haut' => eversoloServices::POCHETTES_ENTREES[$ico][0], 'bas' => eversoloServices::POCHETTES_ENTREES[$ico][1]);
}
if (isset($_GET['entree'])) { $vals['source'] = $_GET['entree']; }
if (isset($_GET['btitre'])) { $vals = array_merge($vals, array('origine' => 'Bluetooth', 'lecture_locale' => 0, 'pochette' => '', 'duree' => intval($_GET['btduree'] ?? 0), 'avance_possible' => 0, 'sortie_dac' => '', 'caracteristiques' => 'AAC · 44,1 kHz')); }
// ?appareil=nom : appareil connecté en Bluetooth
$vals['appareil_bluetooth'] = isset($_GET['appareil']) ? (string) $_GET['appareil'] : '';
if (isset($_GET['dac'])) { $vals['sortie_dac'] = $_GET['dac']; }
if (isset($_GET['mode'])) { $vals['mode_lecture'] = $_GET['mode'] === '0' ? '' : $_GET['mode']; }
// ?radio=rp|hotmix|bbc : radio en cours, valeurs telles que le plugin les écrit pour ces services
$radios = array(
	'rp' => array('titre' => 'Hits of Sunshine', 'artiste' => 'Sonic Youth', 'album' => 'A Thousand Leaves', 'origine' => 'Radio Paradise', 'position' => 156, 'duree' => 645, 'caracteristiques' => 'FLAC · 44,1 kHz · 16 bits'),
	'hotmix' => array('titre' => "2000's", 'artiste' => 'THE RASMUS', 'album' => 'In The Shadows', 'origine' => 'Hotmix', 'position' => 0, 'duree' => 0, 'caracteristiques' => 'MP3 · 44,1 kHz'),
	'bbc' => array('titre' => 'BBC Radio 6 Music', 'artiste' => '', 'album' => '', 'origine' => 'BBC Radio', 'position' => 0, 'duree' => 0, 'caracteristiques' => 'HLS · 48 kHz'),
);
if (isset($_GET['radio'], $radios[$_GET['radio']])) {
	$vals = array_merge($vals, $radios[$_GET['radio']], array('lecture_radio' => 1, 'lecture_locale' => 0, 'avance_possible' => 0, 'debut_ecoute' => time() - 75));
}
// ?rec=attente|lecture|titre&nomrec=AirPlay : récepteur choisi (attente), en lecture sans titre, ou avec un titre et une image ; ?podcast=1 : podcast en cours
$vals['recepteur'] = '';
// ?reveil=07:00 : réveil actif
$vals['reveil_heure'] = isset($_GET['reveil']) ? $_GET['reveil'] : ($charge ? '06:45' : '');
// Info « Fondu actif » ; ?fondudroit=1 : utilisateur qui ne peut pas modifier l'équipement
$vals['fondu_actif'] = isset($_GET['fonduoff']) || isset($_GET['sansfondu']) ? 0 : 1;
// Info « Pas du volume »
$vals['volume_pas'] = '1 dB';
// ?streaming=Qobuz : titre d'un service de streaming ; &sansartiste=1 : sans artiste ; &sansalbums=1 : aucun service pour « Albums de l'artiste »
if (isset($_GET['streaming'])) {
	$vals = array_merge($vals, array('lecture_locale' => 0, 'origine' => $_GET['streaming']), isset($_GET['sansartiste']) ? array('artiste' => '') : array());
}
if (isset($_GET['podcast'])) {
	$vals = array_merge($vals, array('lecture_podcast' => 1, 'lecture_locale' => 0, 'origine' => 'Podcast'));
}
// ?fileattente=1 : le lecteur annonce une file d'attente ; ?avance=1 : il accepte d'avancer dans le titre
foreach (array('fileattente' => 'file_attente', 'avance' => 'avance_possible') as $p => $v) { if (isset($_GET[$p])) { $vals[$v] = 1; } }
if (isset($_GET['rec'])) {
	$vals = array_merge($vals, array('recepteur' => isset($_GET['nomrec']) ? $_GET['nomrec'] : 'AirPlay', 'statut' => $_GET['rec'] === 'attente' ? 'Pause' : 'Lecture'));
	if ($_GET['rec'] !== 'attente') {
		$titre = $_GET['rec'] === 'titre';
		$vals = array_merge($vals, array('origine' => 'Flux externe', 'lecture_locale' => 0, 'titre' => $titre ? 'Take Five' : '', 'artiste' => $titre ? 'Dave Brubeck' : '', 'album' => $titre ? 'Time Out' : '', 'caracteristiques' => '',
			'duree' => $titre ? 324 : 0, 'pochette' => $titre ? 'serveur.php?fichier=core/template/radio-pochette.svg' : ''));
	}
}
// ?par=1|2 : bouton Paroles (1 : pas de paroles pour ce titre, 2 : présentes) ; ?listes=1 : playlists de l'appareil et file d'attente
$vals['paroles_dispo'] = isset($_GET['par']) ? intval($_GET['par']) : 0;
// ?cat=un (un seul élément par catégorie) | plusieurs ; aucune catégorie sans ce paramètre
$cat = isset($_GET['cat']) ? $_GET['cat'] : '';
$categories = array('applis' => $cat === 'un' ? array('nom' => 'Qobuz', 'icone' => 'evs-svc-qobuz') : null, 'connect' => $cat === 'un' ? array('nom' => 'AirPlay', 'icone' => 'evs-svc-airplay') : null, 'cloud' => $cat === 'un' ? array('nom' => 'UPnP', 'icone' => 'evs-serveur-upnp') : null);
$nCat = $cat === 'un' ? 1 : ($cat === 'plusieurs' ? 4 : 0);
$cmds = array();
$i = 100;
foreach (array_keys($vals) as $k) { $cmds[$k] = array('id' => $i++, 'type' => 'info', 'valeur' => $vals[$k]); }
foreach (array('lecture', 'pause', 'suivant', 'precedent', 'volume_monter', 'volume_baisser', 'volume_regler', 'alimentation', 'muet_bascule', 'muet_on', 'muet_off', 'recepteur_choisir') as $k) { $cmds[$k] = array('id' => $i++, 'type' => 'action'); }
$cmds['mode_lecture_choisir'] = array('id' => $i++, 'type' => 'action', 'liste' => '0|Dans l\'ordre;3|Répéter tout;1|Répéter un;2|Aléatoire');
if (isset($_GET['listes'])) { $cmds['playlist_lancer'] = array('id' => $i++, 'type' => 'action', 'liste' => '1|Soirée jazz;2|Dimanche matin'); }
// ?prochain=<secondes> : prochaine sonnerie connue à l'affichage (négatif : tuile gardée en cache par Jeedom, date passée)
$d = array('reveil' => !isset($_GET['sansreveil']), 'reveilProchain' => isset($_GET['prochain']) ? array('texte' => 'lundi 28 décembre à 07:00', 'a' => time() + intval($_GET['prochain'])) : null, 'albumsStreaming' => !isset($_GET['sansalbums']), 'id' => 1, 'nom' => $charge ? 'DMP-A10 du salon avec un nom très long' : 'DMP-A10', 'modele' => 'DMP-A10', 'piece' => 'Salon', 'fondu' => array('visible' => !isset($_GET['sansfondu']), 'droit' => !isset($_GET['fondudroit']), 'actif' => !isset($_GET['fonduoff']), 'fin' => !isset($_GET['sansfin']), 'debut' => !isset($_GET['sansdebut'])), 'ficheModele' => (function () { $j = json_decode(file_get_contents(__DIR__ . '/../../core/config/modeles.json'), true); $m = $j['modeles'][0]; return array('titre' => $m['titre'], 'lignes' => $m['lignes'], 'lien' => $m['lien'], 'note' => ''); })(), 'navTemplates' => $tpl && !isset($_GET['sansfleches']) ? array_map(function ($i) { $x = eversoloTemplates::lire($i); return array('id' => $i, 'nom' => $x['nom']); }, eversoloTemplates::ids()) : null, 'varianteTpl' => (isset($_GET['v']) && ($_GET['v']=='clair'||$_GET['v']=='sombre')) ? $_GET['v'] : 'auto', 'style' => $tpl ? 'studio' : $t, 'styleFenetre' => 'nuit',
	'template' => $tpl ? array('id' => $t, 'nom' => $tpl['nom'], 'type' => $tpl['sombre']['afficheur']['type'], 'afficheur' => (!isset($_GET['afficheur']) || in_array($_GET['afficheur'], array('anime', 'synchro'), true)), 'mode' => isset($_GET['afficheur']) ? $_GET['afficheur'] : 'anime', 'peutModifier' => true, 'animation' => isset($_GET['anim']) ? $_GET['anim'] : 'normal', 'icones' => $tpl['icones'], 'libelles' => isset($_GET['libelles']) ? $_GET['libelles'] : 'auto', 'iconesPerso' => $tpl['livre'] ? null : 'data/eversolo/templates/' . $t . '/icons/') : null,
	'couleur' => 'ambre', 'pochette' => isset($_GET['pochette']) ? intval($_GET['pochette']) : 1, 'mobile' => $w < 560 || isset($_GET['mobile']), 'bulles' => !isset($_GET['sansbulle']), 'pleinBarres' => isset($_GET['barres']) ? $_GET['barres'] : 'cacher', 'pleinPivote' => isset($_GET['pivote']) ? $_GET['pivote'] : 'garder', 'favoriModifiable' => !isset($_GET['favlecture']), 'playlistModifiable' => !isset($_GET['pllecture']), 'sansPlaylist' => array('Amazon Music', 'SoundCloud'), 'ecranModifiable' => !isset($_GET['ecranfige']), 'favoriStreaming' => !isset($_GET['favaucun']), 'formatTuile' => isset($_GET['format']) ? $_GET['format'] : 'complete', 'commandes' => $cmds, 'titresListes' => new stdClass(), 'uniteVolume' => (isset($_GET['unite']) && $_GET['unite'] === 'db') ? 'db' : 'pourcent', 'pasVolume' => isset($_GET['pas']) ? floatval($_GET['pas']) : 1, 'allumageDistance' => false, 'liaisonWifi' => false, 'allumageSecondaire' => false,
	'pochetteLecteur' => '', 'pochetteRelais' => '', 'pochetteRadio' => '', 'iconeServiceRelais' => '', 'appuiMuet' => !isset($_GET['muetvisible']), 'echelleDb' => isset($_GET['echelle']) ? array('pas' => 0.5, 'max' => 200) : null, 'indicateurs' => '', 'entreesExternes' => $entreesExternes,
	'nombres' => array('bibliotheque' => 1234, 'favoris' => isset($_GET['nbfavoris']) ? intval($_GET['nbfavoris']) : 2, 'modes' => 4, 'entrees' => 11, 'sorties' => 5, 'services' => 3, 'radios' => 1, 'podcasts' => 1, 'ecran' => 1, 'reglages' => 1, 'applis' => $nCat, 'connect' => $nCat, 'cloud' => $nCat), 'categories' => $categories, 'recepteurs' => eversoloServices::pochettes(array(array('cle' => 'appli:com.spotify.music', 'nom' => 'Spotify', 'icone' => 'evs-svc-spotify'), array('cle' => 'appli:org.exemple.radio', 'nom' => 'Exemple Radio', 'icone' => 'evs-service'))), 'iconeAppliRelais' => 'serveur.php?fichier=core/template/radio-pochette.svg&paquet=', 'modeLecture' => true, 'radios' => array(), 'icones' => 'serveur.php?fichier=core/template/eversolo-icones.svg',
	'iconesServices' => 'serveur.php?fichier=core/template/eversolo-services.svg', 'reglesPrises' => array(), 'reglesServices' => eversoloApi::REGLES_ICONES_SERVICES);
$json = str_replace('#', '\\u0023', json_encode($d, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE));
$g = file_get_contents($racine . '/core/template/dashboard/eversolo.html');
$g = preg_replace('/\{\{(.*?)\}\}/', '$1', $g);
$rempl = array('#evs_donnees#' => $json, '#evs_classes#' => ($w < 560 || isset($_GET['mobile']) ? 'evs-mobile' : 'allowResize') . ' ' . $classes, '#evs_css_template#' => $css, '#evs_piece#' => 'Salon', '#evs_info_bulle#' => 'Pièce : Salon&#10;Plugin : v0.2.2&#10;Template : ' . $t, '#evs_nom#' => 'DMP-A10', '#evs_modele#' => 'DMP-A10',
	'#evs_chargeur#' => eversoloCommun::chargeur('tuile', isset($_GET['ancien']) ? 'essai-ancien' : 'essai'), '#uid#' => 'uid1', '#id#' => '1', '#width#' => $w . 'px', '#height#' => 'auto', '#style#' => '', '#class#' => '', '#category#' => 'multimedia', '#eqType#' => 'eversolo', '#version#' => 'dashboard',
	'#translate_category#' => '', '#tags#' => '');
$g = strtr($g, $rempl);
// ?ancien=1 : téléphone ancien (iOS 15) : container queries inconnues du navigateur, calculées par eversolo.commun.js ; ?marge=8 : marge autour de la tuile (px)
$ancien = isset($_GET['ancien']);
?><!DOCTYPE html><html data-theme="<?= $theme === 'dark' ? 'Dark' : 'Light' ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="fa/css/all.min.css">
<style>body{margin:0;padding:<?= isset($_GET['marge']) ? intval($_GET['marge']) : 16 ?>px;background:<?= $theme === 'dark' ? '#202225' : '#e9ecef' ?>;font-family:sans-serif}</style>
<script>
window.evsDonneesTest = { commandes: <?php echo json_encode($cmds); ?> }
<?= $ancien ? 'CSS.supports = function () { return false };' : '' ?>
window.jeedom = { cmd: { execute: function (p) { window.__exec = (window.__exec || []).concat([p]) }, addUpdateFunction: function () {}, update: {} } }
window.eversoloTuiles = window.eversoloTuiles || { parCmd: {}, recevoir: function () {} }
</script></head><body data-theme="<?= $theme === 'dark' ? 'Dark' : 'Light' ?>"><?= $g ?></body></html>
