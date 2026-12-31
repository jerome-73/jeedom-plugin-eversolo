<?php
// Tests sans Jeedom : php tests/test_fondu.php
// Charge eversolo.class.php dans une arborescence Jeedom factice (core.inc.php de substitution, créé dans /tmp).

$racine = sys_get_temp_dir() . '/evs-jeedom-' . getmypid();
@mkdir($racine . '/core/php', 0777, true);
@mkdir($racine . '/plugins', 0777, true);
file_put_contents($racine . '/core/php/core.inc.php', '<?php
// Substituts minimaux de Jeedom pour les tests
if (!function_exists("__")) { function __($t, $f = "") { return $t; } }
class eqLogic { public static $liste = array(); public static function byType($t) { return self::$liste; } }
class cmd {}
class log { public static function add() {} }
class config { public static $v = array(); public static function byKey($k, $p = "core", $d = "") { return isset(self::$v[$k]) ? self::$v[$k] : $d; } public static function save($k, $v, $p = "core") { self::$v[$k] = $v; } }
');
// Copie du dossier core du plugin (un lien symbolique ne marche pas : __DIR__ suit le lien)
@mkdir($racine . '/plugins/eversolo', 0777, true);
exec('cp -r ' . escapeshellarg(realpath(__DIR__ . '/../core')) . ' ' . escapeshellarg(realpath(__DIR__ . '/../desktop')) . ' ' . escapeshellarg($racine . '/plugins/eversolo/'));
require_once $racine . '/plugins/eversolo/core/class/eversolo.class.php';

$echecs = 0;
// Compare strictement attendu et obtenu, affiche OK/ECHEC et compte les échecs
function verifier($libelle, $attendu, $obtenu) {
	global $echecs;
	if ($attendu === $obtenu) {
		echo "OK    $libelle\n";
	} else {
		$echecs++;
		echo "ECHEC $libelle : attendu " . var_export($attendu, true) . ', obtenu ' . var_export($obtenu, true) . "\n";
	}
}

// ---------- 6 : fiche du modèle ----------
$f = eversolo::ficheModele('DMP-A10');
verifier('Fiche A10 : titre', true, strpos($f['titre'], 'DMP-A10') !== false);
verifier('Fiche A10 : lien officiel https', true, strpos($f['lien'], 'https://www.eversolo.com/') === 0);
verifier('Fiche A10 : stockage « jusqu\'à 4 To »', true, strpos(json_encode($f['lignes'], JSON_UNESCAPED_UNICODE), "jusqu'à 4 To chacune (SSD non fournis)") !== false);
verifier('Fiche A6 Master (motif dmpa6)', true, strpos(eversolo::ficheModele('DMP-A6 Master Edition')['titre'], 'DMP-A6') !== false);
verifier('Fiche A8 minuscules', true, strpos(eversolo::ficheModele('dmp a8')['titre'], 'DMP-A8') !== false);
$inconnu = eversolo::ficheModele('DAC-Z10');
verifier('Modèle inconnu : pas de lignes', array(), $inconnu['lignes']);
verifier('Modèle inconnu : lien général', 'https://www.eversolo.com/en/downloads', $inconnu['lien']);

// ---------- 7 : SCAN (serveur local qui imite getModel) ----------
$port = 19529;
$doc = sys_get_temp_dir() . '/evs-scan-' . getmypid();
@mkdir($doc);
file_put_contents($doc . '/routeur.php', '<?php header("Content-Type: application/json"); if (strpos($_SERVER["REQUEST_URI"], "/ControlCenter/getModel") === 0) { echo json_encode(array("model" => "DMP-A10", "firmware" => "1.0")); } else { http_response_code(404); }');
$serveur = proc_open(array(PHP_BINARY, '-S', '127.0.0.1:' . $port, $doc . '/routeur.php'), array(1 => array('file', '/dev/null', 'w'), 2 => array('file', '/dev/null', 'w')), $tubes);
usleep(400000);
$t0 = microtime(true);
$trouves = eversolo::sonderAdresses(array('127.0.0.1', '127.0.0.2'), array('127.0.0.2' => 'Salon'), $port);
verifier('SCAN : lecteur trouvé', array(array('ip' => '127.0.0.1', 'modele' => 'DMP-A10', 'deja' => '')), $trouves);
verifier('SCAN : rapide (< 3 s)', true, microtime(true) - $t0 < 3);
proc_terminate($serveur);
verifier('Sous-réseaux : préfixes privés seulement', true, count(array_filter(eversolo::sousReseauxLocaux(), function ($p) { return preg_match('/^(10|172|192)\./', $p) !== 1; })) === 0);

// ---------- 10 : fiche technique de la piste ----------
$etat = json_decode(file_get_contents(__DIR__ . '/fixtures/getState_dmpa10_qobuz_reel.json'), true);
$ft = eversoloApi::ficheTechnique($etat);
$libelles = array_map(function ($l) { return $l[0]; }, $ft);
verifier('Fiche piste : titre présent', true, in_array('Titre', $libelles, true));
verifier('Fiche piste : source Qobuz', true, in_array(array('Source', 'Qobuz'), $ft, true));
verifier('Fiche piste : sortie du DAC', true, in_array('Sortie du DAC', $libelles, true));
verifier('Fiche piste : aucune adresse ni jeton', false, (bool) preg_match('/https?:|JETON|airable/i', json_encode($ft)));
verifier('Fiche piste : état vide = liste vide', array(), eversoloApi::ficheTechnique(array()));

// Fondu de volume (logique pure)
$r = array('actif' => true, 'fin' => true, 'finDuree' => 8, 'debut' => true, 'debutDuree' => 4, 'pasDb' => 0.5);
$m = array('statut' => 'Lecture', 'position' => 100, 'duree' => 200, 'volumeBrut' => 120, 'volumeMax' => 200, 'titre' => 'A', 'artiste' => 'X',
	'indexPiste' => 1, 'origine' => 'Qobuz', 'radio' => false, 'podcast' => false, 'muet' => false, 'fileAttente' => true);
$e = eversoloFondu::decider(array(), $m, $r, 0);
verifier('Fondu : rien en milieu de piste', array('aucune', null, null), array($e['etat']['phase'], $e['volume'], $e['intervalle']));
$e = eversoloFondu::decider($e['etat'], array_merge($m, array('position' => 190)), $r, 1);
verifier('Fondu : relevé resserré avant la fenêtre', 0.5, $e['intervalle']);
$e = eversoloFondu::decider($e['etat'], array_merge($m, array('position' => 194)), $r, 2);
verifier('Fondu de fin démarré, volume bas = -20 dB (40 pas)', array('fin', 80, null), array($e['etat']['phase'], $e['etat']['bas'], $e['volume']));
$e = eversoloFondu::decider($e['etat'], array_merge($m, array('position' => 197)), $r, 5);
verifier('Fondu de fin à mi-course', 100, $e['volume']);
$e2 = eversoloFondu::decider($e['etat'], array_merge($m, array('position' => 198, 'volumeBrut' => 150)), $r, 5);
verifier('Hausse de l\'utilisateur ignorée', 100, $e2['volume']);
$e2 = eversoloFondu::decider($e['etat'], array_merge($m, array('position' => 198, 'volumeBrut' => 60)), $r, 6);
verifier('Baisse de l\'utilisateur gardée', array('aucune', null), array($e2['etat']['phase'], $e2['volume']));
$e2 = eversoloFondu::decider($e['etat'], array_merge($m, array('position' => 197, 'statut' => 'Pause')), $r, 6);
verifier('Pause pendant le fondu : volume rendu', array('aucune', 120), array($e2['etat']['phase'], $e2['volume']));
$suivante = array_merge($m, array('position' => 0, 'titre' => 'B', 'indexPiste' => 2, 'volumeBrut' => 100));
$e = eversoloFondu::decider($e['etat'], $suivante, $r, 7);
verifier('Piste suivante : fondu d\'entrée depuis le volume du fondu', array('debut', 100), array($e['etat']['phase'], $e['etat']['depart']));
$e = eversoloFondu::decider($e['etat'], array_merge($suivante, array('position' => 2)), $r, 9);
verifier('Fondu d\'entrée à mi-course', 110, $e['volume']);
$e = eversoloFondu::decider($e['etat'], array_merge($suivante, array('position' => 4, 'volumeBrut' => 110)), $r, 12);
verifier('Fondu d\'entrée terminé au volume d\'origine', array('aucune', 120), array($e['etat']['phase'], $e['volume']));
$enCours = array('phase' => 'fin', 'cle' => eversoloFondu::clePiste($m), 'origine' => 'Qobuz', 'ref' => 120, 'bas' => 80, 'debut' => 0, 'duree' => 8, 'envoye' => 100);
$e = eversoloFondu::decider($enCours, array_merge($suivante, array('origine' => 'Tidal', 'fileAttente' => false)), $r, 7);
verifier('Changement de service hors liste : volume rendu d\'un coup', array('aucune', 120), array($e['etat']['phase'], $e['volume']));
$e = eversoloFondu::decider(array(), array_merge($m, array('position' => 195, 'radio' => true)), $r, 0);
verifier('Radio : jamais de fondu', 'aucune', $e['etat']['phase']);
$e = eversoloFondu::decider(array(), array_merge($m, array('position' => 195, 'origine' => 'Podcast')), $r, 0);
verifier('Podcast : jamais de fondu', 'aucune', $e['etat']['phase']);
$e = eversoloFondu::decider($enCours, $m, array_merge($r, array('actif' => false)), 1);
verifier('Fondu désactivé en cours : volume rendu', 120, $e['volume']);
$e = eversoloFondu::decider($enCours, $m, $r, 100);
verifier('Fondu trop vieux : abandonné, volume rendu', 120, $e['volume']);
$e = eversoloFondu::decider(array('phase' => 'aucune', 'cle' => eversoloFondu::clePiste($m), 'origine' => 'Qobuz'), $suivante, array_merge($r, array('fin' => false)), 0);
verifier('Fondu d\'entrée seul : départ du volume bas', array('debut', 60), array($e['etat']['phase'], $e['volume']));
verifier('Durées bornées', array(30, 2, 3, 4), array(eversoloFondu::borner(99, 2, 30, 8), eversoloFondu::borner(0, 2, 30, 8), eversoloFondu::borner('1', 3, 10, 4), eversoloFondu::borner('abc', 3, 10, 4)));

// Diagnostic : rien de sensible ne sort
$ligne = '[2026-12-19 10:00:00][ERROR] : Salon 192.168.1.42 MAC AA:BB:CC:DD:EE:FF url=http://192.168.1.42:9529/x?token=abc streamUrl:"https://cdn/x" token=secret123';
$masque = eversolo::masquerTexte($ligne);
verifier('Diagnostic : IP, MAC, adresses et jetons masqués', array(false, false, false, false, false), array(strpos($masque, '192.168') !== false, stripos($masque, 'AA:BB') !== false, strpos($masque, 'http') !== false, strpos($masque, 'secret123') !== false, strpos($masque, 'cdn') !== false));
verifier('Diagnostic : date et niveau gardés', true, strpos($masque, '[2026-12-19 10:00:00][ERROR]') === 0);

// Une option réglée sur « non » (0) reste « non » (getConfiguration rend le défaut pour 0)
class eversoloTestOption extends eversolo { public $cfg = array(); public function getConfiguration($k = '', $d = '') { return $k === '' ? $this->cfg : (isset($this->cfg[$k]) && !empty($this->cfg[$k]) ? $this->cfg[$k] : $d); } }
$eo = new eversoloTestOption();
$eo->cfg = array('fonduFin' => '0', 'fonduDebut' => 0, 'historique' => '1', 'fondu' => '1');
verifier('Option « non » gardée (chaîne et entier), absente = défaut', array(false, false, true, true, false, true), array($eo->optionOui('fonduFin', 1), $eo->optionOui('fonduDebut', 1), $eo->optionOui('historique', 0), $eo->optionOui('fondu', 0), $eo->optionOui('absent', 0), $eo->optionOui('absent', 1)));

verifier('Durées de fondu : valeur la plus proche de la liste', array(6, 12, 7, 4), array(eversoloFondu::plusProche(7, eversoloFondu::LISTE_FIN, 8), eversoloFondu::plusProche(13, eversoloFondu::LISTE_FIN, 8), eversoloFondu::plusProche(7, eversoloFondu::LISTE_DEBUT, 4), eversoloFondu::plusProche('x', eversoloFondu::LISTE_DEBUT, 4)));
$cas = array(array('fonduEtat' => 'inactif', 'fondu' => '1'), array('fonduEtat' => 'actif'), array('fonduEtat' => 'cache', 'fonduIcone' => '1'), array('fondu' => '1'), array('fondu' => '0', 'fonduIcone' => '1'), array('fondu' => '0'), array(), array('fonduEtat' => 'x'));
$res = array();
foreach ($cas as $c) { $eo->cfg = $c; $res[] = $eo->etatFondu(); }
verifier('État du fondu (réglage récent, anciennes versions, inconnu = caché)', array('inactif', 'actif', 'cache', 'actif', 'inactif', 'cache', 'cache', 'cache'), $res);

// ---------- Écran de veille (économiseur) : lecture et écriture contre un lecteur factice à mémoire ----------
/** Lecteur factice : réponses des relevés DMP-A10, écritures gardées en mémoire ; le format « 1/0 » seul est accepté pour les interrupteurs */
class eversoloApiVeille extends eversoloApi {
	public $appels = array();
	public $etat = array('duree' => 4, 'mode' => 2, 'conseils' => true, 'album' => true, 'volume' => true);
	public function __construct() {}
	/** Répond comme le lecteur relevé, ou garde l'écriture ; @return array réponse JSON décodée */
	public function requete($chemin, $parametres = array()) {
		$this->appels[] = $chemin . (count($parametres) ? '?' . http_build_query($parametres) : '');
		$f = __DIR__ . '/fixtures/';
		if ($chemin === '/SystemSettings/displaySettings/getScreensaverSettingList') {
			$r = json_decode(file_get_contents($f . 'getScreensaverSettingList_dmpa10_reel.json'), true);
			$t = array('SettingsItemTagScreensaverTips' => 'conseils', 'SettingsItemTagScreensaverAlbum' => 'album', 'SettingsItemTagScreenSaverVolumeChange' => 'volume');
			foreach ($r['items'] as &$i) { if (isset($t[$i['tag']])) $i['switchStatus'] = $this->etat[$t[$i['tag']]]; }
			return $r;
		}
		if ($chemin === '/SystemSettings/displaySettings/getScreensaverTimeList') { $r = json_decode(file_get_contents($f . 'getScreensaverTimeList_dmpa10_reel.json'), true); $r['currentIndex'] = $this->etat['duree']; return $r; }
		if ($chemin === '/SystemSettings/displaySettings/getScreenModeList') { $r = json_decode(file_get_contents($f . 'getScreenModeList_dmpa10_reel.json'), true); $r['currentIndex'] = $this->etat['mode']; return $r; }
		if ($chemin === '/SystemSettings/displaySettings/setScreensaverTime') { $this->etat['duree'] = intval($parametres['index']); return array('status' => 200); }
		if ($chemin === '/SystemSettings/displaySettings/setScreenMode') { $this->etat['mode'] = intval($parametres['index']); return array('status' => 200); }
		$sw = array('setScreensaverTipsEnable' => 'conseils', 'setScreensaverAlbumEnable' => 'album', 'setScreensaverVolumeChangeEnable' => 'volume');
		$nom = substr($chemin, strrpos($chemin, '/') + 1);
		if (isset($sw[$nom])) {
			if (!in_array($parametres['switch'], array('1', '0'), true)) throw new Exception('format refusé', 405);
			$this->etat[$sw[$nom]] = ($parametres['switch'] === '1');
			return array('status' => 200);
		}
		throw new Exception('appel inattendu ' . $chemin);
	}
}
$av = new eversoloApiVeille();
$v = $av->lireVeille();
verifier('Veille : durée 2 h (index 4), 6 choix', array(4, 6, '3 heures'), array($v['duree']['courant'], count($v['duree']['choix']), $v['duree']['choix'][5]['titre']));
verifier('Veille : mode Horloge Classique, 10 choix', array(2, 10), array($v['mode']['courant'], count($v['mode']['choix'])));
verifier('Veille : 3 interrupteurs lus', array('conseils' => true, 'album' => true, 'volume' => true), $v['interrupteurs']);
$r = $av->ecrireVeille('duree', '5');
verifier('Veille : durée 3 h écrite et relue', array(true, 5), array($r['ok'], $r['veille']['duree']['courant']));
$r = $av->ecrireVeille('mode', '0');
verifier('Veille : mode « Éteindre l\'écran » écrit', array(true, 0), array($r['ok'], $r['veille']['mode']['courant']));
$r = $av->ecrireVeille('album', 'off', 'true');
verifier('Veille : interrupteur coupé (repli sur le format 1/0)', array(true, false, 'num'), array($r['ok'], $r['veille']['interrupteurs']['album'], $r['format']));
$refus = array();
foreach (array(array('duree', '9'), array('mode', '-1'), array('volume', 'peut-être'), array('resetFactory', '1')) as $c) {
	try { $av->ecrireVeille($c[0], $c[1]); $refus[] = false; } catch (Exception $e) { $refus[] = true; }
}
verifier('Veille : valeurs et réglages hors liste refusés', array(true, true, true, true), $refus);
$ecritures = array_values(array_filter($av->appels, function ($a) { return strpos($a, '/set') !== false; }));
verifier('Veille : seules les 5 adresses d\'écriture prévues sont appelées', true, count(array_filter($ecritures, function ($a) { return preg_match('#/displaySettings/(setScreensaverTime|setScreenMode|setScreensaverTipsEnable|setScreensaverAlbumEnable|setScreensaverVolumeChangeEnable)\?#', $a) !== 1; })) === 0);
exec('rm -rf ' . escapeshellarg($racine) . ' ' . escapeshellarg($doc));
echo $echecs === 0 ? "Tous les tests sont passés\n" : "$echecs échec(s)\n";
exit($echecs === 0 ? 0 : 1);
