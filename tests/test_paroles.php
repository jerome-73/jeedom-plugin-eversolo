<?php
// Tests sans Jeedom : php tests/test_paroles.php (avec le simulateur lancé sur 127.0.0.1:9529)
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

// ---------- Paroles : analyse LRC ----------
$l = eversoloApi::analyserLrc(file_get_contents(__DIR__ . '/fixtures/getLyric_synthetique.lrc'));
verifier('LRC : en-têtes ignorés, refrain doublé', 5, count($l));
verifier('LRC : première ligne', array(1000, 'Première ligne de test'), $l[0]);
verifier('LRC : centièmes', 3500, $l[1][0]);
verifier('LRC : ligne vide gardée', '', $l[2][1]);
verifier('LRC : refrain à 12 s trié en dernier', array(12000, 'Refrain répété'), $l[4]);
verifier('LRC : texte sans horodatage = aucune ligne', 0, count(eversoloApi::analyserLrc("Juste du texte\nsans temps")));

// ---------- Historique : normalisation sans adresse de flux ----------
$brut = json_decode(file_get_contents(__DIR__ . '/fixtures/getRecentlyPlayedMusicList_dmpa10_reel.json'), true);
$brut['array'][0]['url'] = 'https://streaming.example/file?hmac=SECRET';
$brut['array'][0]['uri'] = 'https://streaming.example/file?hmac=SECRET';
$n = eversoloApi::normaliserMorceaux($brut);
verifier('Récents : total 200', 200, $n['total']);
verifier('Récents : 40 titres', 40, count($n['titres']));
verifier('Récents : aucune adresse de flux reprise', false, strpos(json_encode($n), 'SECRET'));
verifier('Récents : clés limitées', array('id', 'titre', 'artiste', 'album', 'duree', 'pochette', 'source', 'service', 'piste'), array_keys($n['titres'][0]));
verifier('Récents : service Apple Music', 'Apple Music', $n['titres'][0]['service']);
verifier('Récents : durée en secondes', true, $n['titres'][0]['duree'] > 0 && $n['titres'][0]['duree'] < 3600);
$brut['array'][1]['albumArt'] = 'javascript:alert(1)';
verifier('Récents : pochette non https refusée', '', eversoloApi::normaliserMorceaux($brut)['titres'][1]['pochette']);
$b2 = array('total' => 1, 'array' => array(array('id' => -91295454, 'title' => 'T', 'sourceType' => 11, 'trackId' => 'B0HFKPC9VQ', 'url' => 'https://cdn.example/DashDrm.mpd?dmid=2')));
$n2 = eversoloApi::normaliserMorceaux($b2);
verifier('Amazon : ASIN gardé comme piste', 'B0HFKPC9VQ', $n2['titres'][0]['piste']);
verifier('Amazon : service', 'Amazon Music', $n2['titres'][0]['service']);
verifier('Amazon : adresse DRM non reprise', false, strpos(json_encode($n2), 'DashDrm'));
verifier('Piste : caractères spéciaux refusés', '', eversoloApi::normaliserMorceaux(array('array' => array(array('id' => 1, 'trackId' => 'a&b=c'))))['titres'][0]['piste']);
verifier('Source inconnue : nom générique', 'Service 42', eversoloApi::nomSource(42));
verifier('Source 0 : Bibliothèque', 'Bibliothèque', eversoloApi::nomSource(0));
verifier('Source négative : vide', '', eversoloApi::nomSource(-1));
verifier('Découverte : Tidal sur source inconnue', 'Tidal', eversoloApi::sourceAApprendre(12, 'Tidal'));
verifier('Découverte : source connue ignorée', '', eversoloApi::sourceAApprendre(10, 'Qobuz'));
verifier('Découverte : Bluetooth ignoré', '', eversoloApi::sourceAApprendre(12, 'Bluetooth'));
verifier('Découverte : balises retirées', 'Deezer', eversoloApi::sourceAApprendre(13, '<b>Deezer</b>'));
config::save('sourcesApprises', array(12 => 'Tidal')); eversoloApi::sourcesApprises(true);
verifier('Découverte : nom appris utilisé', 'Tidal', eversoloApi::nomSource(12));
verifier('File : nom valide', true, eversoloApi::fichierFileValide('queue1797705104493'));
verifier('File : chemin refusé', false, eversoloApi::fichierFileValide('../queue1'));
verifier('File : vide refusé', false, eversoloApi::fichierFileValide(''));

// ---------- Rangées HTML : échappement, relance, filtre ----------
$t = $n['titres'][0];
$t['titre'] = '<script>x</script>';
$html = eversolo::htmlMorceaux(array($t), 'recents');
verifier('Rangée : titre échappé', false, strpos($html, '<script>'));
verifier('Rangée : bouton de relance', true, strpos($html, 'data-evs-relancer="' . $t['id'] . '"') !== false);
verifier('Rangée : filtre par service', true, strpos($html, 'data-evs-service="Apple Music"') !== false);
$t['source'] = 0; $t['service'] = eversoloApi::nomSource(0);
verifier('Rangée : bibliothèque', true, strpos(eversolo::htmlMorceaux(array($t), 'file', 'queue1'), 'data-evs-service="Bibliothèque"') !== false);

// ---------- Client API avec le simulateur ----------
$api = new eversoloApi('127.0.0.1', 9529, 2);
try {
	verifier('API : paroles du titre 1', 5, count(eversoloApi::analyserLrc($api->lireParoles(1, 3, 0))));
	verifier('API : pas de paroles (805) = vide', '', $api->lireParoles(2, 3, 0));
	$c = $api->chercherParoles(1, 'Titre', 'Artiste');
	verifier('API : un candidat', 1, count($c));
	verifier('API : candidat index 0', 0, $c[0]['index']);
	verifier('API : aperçu du candidat', 2, count(eversoloApi::analyserLrc($api->parolesCandidat(0))));
	verifier('API : récents', 200, $api->recemmentEcoutes(0, 40)['total']);
	$f = $api->filesPrecedentes();
	verifier('API : 4 files précédentes', 4, count($f));
	verifier('API : titres d\'une file', true, count($api->titresFilePrecedente($f[0]['fichier'])['titres']) > 0);
	verifier('API : favoris vides', 0, $api->favoris('titres')['total']);
	verifier('API : relance d\'un récent', 200, intval($api->relancerRecent(5, '123')['status']));
	$erreur = '';
	try { $api->relancerFile('../x', 1); } catch (Exception $e) { $erreur = $e->getMessage(); }
	verifier('API : file invalide refusée', 'File inconnue', $erreur);
} catch (Exception $e) {
	$echecs++;
	echo 'ECHEC simulateur injoignable ou erreur : ' . $e->getMessage() . "\n";
}

// ---------- Empêcher l'écran de veille ----------
$v = array('duree' => array('courant' => 4, 'choix' => array(array('index' => 0, 'titre' => '5 minutes'), array('index' => 4, 'titre' => '2 heures'))));
verifier('Veille : 2 heures = 7200 s', 7200, eversoloApi::dureeVeilleSecondes($v));
$v['duree']['courant'] = 0;
verifier('Veille : 5 minutes = 300 s', 300, eversoloApi::dureeVeilleSecondes($v));
$v['duree']['courant'] = 9;
verifier('Veille : choix inconnu = 0', 0, eversoloApi::dureeVeilleSecondes($v));

/** Faux lecteur : écran de veille 5 min, écran allumé ou éteint, touches notées */
class eversoloApiReveil extends eversoloApi {
	public $touches = array(); public $ecran = true;
	public function __construct() {}
	public function lireVeille() { return array('duree' => array('courant' => 0, 'choix' => array(array('index' => 0, 'titre' => '5 minutes'))), 'interrupteurs' => array()); }
	public function getOptionsAlimentation() { return array('data' => array(array('tag' => 'screen', 'name' => $this->ecran ? 'Eteindre l\'écran' : 'Allumer l\'écran'))); }
	public function envoyerTouche($t) { $this->touches[] = $t; return array('status' => 200); }
}
/** Commande factice (valeur d'une info) */
class cmdReveil { public $v; public function __construct($v) { $this->v = $v; } public function execCmd() { return $this->v; } }
/** Équipement factice : cache et infos en mémoire */
class eversoloTestAllumage extends eversolo {
	public $cfg = array('veilleEmpecher' => '1'); public $cache = array(); public $infos = array();
	public function getConfiguration($k = '', $d = '') { return $k === '' ? $this->cfg : (isset($this->cfg[$k]) ? $this->cfg[$k] : $d); }
	public function getCache($k = '', $d = null) { return array_key_exists($k, $this->cache) ? $this->cache[$k] : $d; }
	public function setCache($k, $v = null) { $this->cache[$k] = $v; }
	public function checkAndUpdateCmd($l, $v, $d = null, ...$a) { $this->infos[$l] = (string) $v; }
	public function getCmd($t = null, $l = null, $v = null, $m = false) { return new cmdReveil(isset($this->infos[$l]) ? $this->infos[$l] : ''); }
	public function getHumanName() { return '[t]'; }
}
$eq = new eversoloTestAllumage(); $fa = new eversoloApiReveil();
$mr = new ReflectionMethod('eversolo', 'maintenirEcranEveille'); $mr->setAccessible(true);
$mr->invoke($eq, $fa);
verifier('Réveil : 1er passage = départ du compte, aucune touche', 0, count($fa->touches));
$eq->cache['veilleReveilA'] = time() - 200; $mr->invoke($eq, $fa);
verifier('Réveil : 200 s sur 240, rien', 0, count($fa->touches));
$eq->cache['veilleReveilA'] = time() - 241; $mr->invoke($eq, $fa);
verifier('Réveil : 4 min sur 5 = touche écran allumé', array('Key.Screen.ON'), $fa->touches);
verifier('Réveil : compte remis à zéro', true, time() - $eq->cache['veilleReveilA'] < 2);
$fa->ecran = false; $eq->cache['veilleReveilA'] = time() - 300; $mr->invoke($eq, $fa);
verifier('Réveil : écran éteint, pas rallumé', 1, count($fa->touches));
$eq->cfg['veilleEmpecher'] = '0'; $fa->ecran = true; $eq->cache['veilleReveilA'] = time() - 300; $mr->invoke($eq, $fa);
verifier('Réveil : option coupée, rien', 1, count($fa->touches));
verifier('Réveil : prochain réveil vide si option coupée', '', $eq->prochainReveilEcran());

exec('rm -rf ' . escapeshellarg($racine));
echo $echecs === 0 ? "Tous les tests sont passés\n" : "$echecs échec(s)\n";
exit($echecs === 0 ? 0 : 1);
