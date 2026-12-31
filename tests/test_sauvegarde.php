<?php
/* Tests hors Jeedom : php tests/test_sauvegarde.php : sauvegarde et restauration du plugin (eversoloSauvegarde), avec un Jeedom factice en mémoire. */
error_reporting(E_ALL);
function __($t, $f = '') { return $t; }
$racine = sys_get_temp_dir() . '/evs-jeedom-sauvegarde-' . getmypid();
@mkdir($racine . '/core/php', 0777, true);
@mkdir($racine . '/plugins/eversolo', 0777, true);
file_put_contents($racine . '/core/php/core.inc.php', '<?php
class eqLogic {
	public static $liste = array(); public $c = array(); public $d = array(); public $m = array(); public $id = ""; public $nom = ""; public $sauves = 0;
	public static function byType($t) { return array_values(self::$liste); }
	public static function byId($id) { return self::$liste[$id] ?? null; }
	public function getId() { return $this->id; } public function getName() { return $this->nom; } public function getHumanName() { return "[Salon][" . $this->nom . "]"; }
	public function getConfiguration($k = "", $d = "") { if ($k === "") { return $this->c; } return isset($this->c[$k]) && $this->c[$k] !== "" ? $this->c[$k] : $d; } public function setConfiguration($k, $v) { $this->c[$k] = $v; return $this; }
	public function getDisplay($k = "", $d = "") { return $this->d[$k] ?? $d; } public function setDisplay($k, $v) { $this->d[$k] = $v; }
	public function getCache($k = "", $d = "") { return $this->m[$k] ?? $d; } public function setCache($k, $v = null) { $this->m[$k] = $v; }
	public function setCategory($a, $b) {} public function refreshWidget() {} public function checkAndUpdateCmd($l, $v, $d = null, ...$a) {}
	public function getCmd($type = null, $lid = null) { if ($lid === null) { return array_values(cmd::$liste[$this->id] ?? array()); } return cmd::$liste[$this->id][$lid] ?? null; }
	public function save($direct = false) { if ($this->id === "") { $this->id = count(self::$liste) + 20; } self::$liste[$this->id] = $this; if (!$direct) { $this->preSave(); $this->postSave(); } $this->sauves++; }
	public static $pendant = array(); public function remove() { self::$pendant = array($this->enSuppression(), $this->prendreVerrou(0)); unset(cmd::$liste[$this->id]); $this->preRemove(); unset(self::$liste[$this->id]); $this->postRemove(); }
}
class cmd {
	public static $liste = array(); public $p = array("visible" => 1, "ordre" => 0, "historique" => 0, "nom" => "", "type" => "info", "lid" => ""); public $eq; public $sauves = 0;
	public function __call($m, $a) { return null; }
	public function setEqLogic_id($i) { $this->eq = $i; } public function getEqLogic_id() { return $this->eq; } public function setLogicalId($v) { $this->p["lid"] = $v; } public function getLogicalId() { return $this->p["lid"]; }
	public function setName($v) { $this->p["nom"] = str_replace(array("&", "#", "]", "[", "%", "\\\\", "/", "\'"), "", $v); } public function getName() { return $this->p["nom"]; }
	public function setType($v) { $this->p["type"] = $v; } public function getType() { return $this->p["type"]; } public function setSubType($v) {} public function getSubType() { return "string"; }
	public function setOrder($v) { $this->p["ordre"] = $v; } public function getOrder() { return $this->p["ordre"]; } public function setIsVisible($v) { $this->p["visible"] = $v; } public function getIsVisible() { return $this->p["visible"]; }
	public function setIsHistorized($v) { $this->p["historique"] = $v; } public function getIsHistorized() { return $this->p["historique"]; } public function getConfiguration($k = "", $d = "") { return $d; } public function setConfiguration($k, $v) {}
	public function getId() { return $this->eq * 1000 + $this->p["ordre"]; } public function execCmd() { return ""; } public function remove() { unset(self::$liste[$this->eq][$this->p["lid"]]); }
	public function save() { foreach (self::$liste[$this->eq] ?? array() as $c) { if ($c !== $this && $c->getName() === $this->getName()) { throw new Exception("Nom déjà utilisé : " . $this->getName()); } } self::$liste[$this->eq][$this->p["lid"]] = $this; $this->sauves++; }
	public static $prise = null; public static function byId($id) { return self::$prise !== null && $id == 77 ? self::$prise : null; }
	public static function byString($s) { if (self::$prise !== null && $s === "#[Salon][Prise][On]#") { return self::$prise; } throw new Exception("Commande introuvable"); }
}
class priseEssai extends cmd { public function getId() { return 77; } public function getType() { return "action"; } public function getHumanName() { return "[Salon][Prise][On]"; } }
class system { public static function kill($p) {} public static function getCmdSudo() { return ""; } }
class jeedom { public static function getTmpFolder($p) { return sys_get_temp_dir(); } }
class utils { public static $cle = "a"; public static function encrypt($t) { return "crypt:" . base64_encode(self::$cle . strrev($t)); } public static function decrypt($t) { $c = base64_decode(substr($t, 6)); return substr($c, 0, 1) === self::$cle ? strrev(substr($c, 1)) : ""; } }
class log { public static $lignes = array(); public static function add($a, $b, $c = "") { self::$lignes[] = $b . " " . $c; } }
class config { public static $v = array(); public static function byKey($k, $p = "core", $d = "") { return self::$v[$k] ?? $d; } public static function save($k, $v, $p = "core") { self::$v[$k] = $v; } public static function remove($k, $p = "core") { unset(self::$v[$k]); } }
class cacheValeur { public $v; public $k; public function __construct($v, $k = "") { $this->v = $v; $this->k = $k; } public function remove() { unset(cache::$v[$this->k]); } public function getValue($d = null) { return $this->v === null ? $d : $this->v; } }
class cache { public static $v = array(); public static function byKey($k) { return new cacheValeur(self::$v[$k] ?? null, $k); } public static function set($k, $v, $d = 0) { self::$v[$k] = $v; } }
class scenario { public static $noms = array(3 => "[Maison][Réveil]"); public $id; public function __construct($i) { $this->id = $i; } public function getId() { return $this->id; } public function getHumanName() { return self::$noms[$this->id]; }
	public static function byId($i) { return isset(self::$noms[$i]) ? new self($i) : null; } public static function all() { return array_map(function ($i) { return new self($i); }, array_keys(self::$noms)); } }
');
exec('cp -r ' . escapeshellarg(realpath(__DIR__ . '/../core')) . ' ' . escapeshellarg(realpath(__DIR__ . '/../desktop')) . ' ' . escapeshellarg(realpath(__DIR__ . '/../plugin_info')) . ' ' . escapeshellarg($racine . '/plugins/eversolo/'));
require $racine . '/plugins/eversolo/core/class/eversolo.class.php';
require $racine . '/plugins/eversolo/plugin_info/install.php';

/** Équipement du Jeedom factice : jamais d'appel au lecteur */
class eversoloEssai extends eversolo { public static $fiche = null; public function detecterSiBesoin($api = null) {}
	public function lireIdentite($ip = '', $port = 0) { if (self::$fiche === null) { throw new Exception('Lecteur injoignable'); } return self::$fiche; } }
/** Nouvel équipement enregistré ; @param string $nom ; array $c configuration ; @return eversoloEssai */
function equipement($nom, array $c = array()) { $e = new eversoloEssai(); $e->nom = $nom; $e->c = $c; $e->save(); return $e; }
$ok = 0; $ko = 0;
/** Compare deux valeurs et compte le résultat */
function verifier($nom, $voulu, $obtenu) {
	global $ok, $ko;
	if ($voulu === $obtenu) { $ok++; return; }
	$ko++; echo "ÉCHEC : $nom\n  voulu  : " . json_encode($voulu, JSON_UNESCAPED_UNICODE) . "\n  obtenu : " . json_encode($obtenu, JSON_UNESCAPED_UNICODE) . "\n";
}
/** Message de l'exception levée, ou '' */
function refus($f) { try { $f(); } catch (Exception $e) { return $e->getMessage(); } return ''; }
/** Compte rendu en textes courts « genre texte » */
function rendu(array $r) { return array_map(function ($l) { return $l['genre'] . ' ' . $l['texte']; }, $r); }

$tmp = sys_get_temp_dir() . '/evs-sauvegarde-' . getmypid();
eversoloSauvegarde::$dossierTest = $tmp . '/sauvegardes'; eversoloFavoris::$dossierTest = $tmp . '/favoris'; eversoloParoles::$dossierTest = $tmp . '/paroles'; eversoloTemplates::$racineTest = $tmp . '/templates';
@mkdir($tmp . '/templates', 0777, true);

// Champs de la page de l'équipement : tous sauvegardés, ou volontairement laissés de côté
preg_match_all('/data-l1key="configuration" data-l2key="([A-Za-z]+)"/', file_get_contents(__DIR__ . '/../desktop/php/eversolo.php'), $m);
verifier('Toute option de la page est dans la sauvegarde (ou dans HORS_OPTIONS)', array(), array_values(array_diff(array_unique($m[1]), eversoloSauvegarde::OPTIONS, eversoloSauvegarde::HORS_OPTIONS)));

// Plugin bien rempli
cmd::$prise = new priseEssai();
$eq = equipement('Eversolo Salon', array('ip' => '10.0.0.9', 'port' => 9529, 'mac' => 'AA:BB:CC:00:00:01', 'modele' => 'DMP-A10', 'affichage' => 'template', 'template' => 'mon-essai', 'variante' => 'sombre', 'uniteVolume' => 'db', 'pasVolumeDb' => '0.5',
	'reglagesModifiables' => '1', 'fonduEtat' => 'actif', 'fonduMode' => 'fin', 'pochetteBluetooth' => 'oui', 'flechesTemplate' => 0, 'reveilProgressif' => 'oui', 'liaisonManuelle' => 'wifi', 'cmdAllumageSecondaire' => '#77#', 'veilleEmpecher' => '1',
	'servicesAffichage' => array('service:tidal' => 0, 'connect:airplay' => 1), 'radiosMasquees' => array('abc-1'),
	'reveil' => array('actif' => true, 'heure' => 435, 'jours' => array(6, 7), 'musique' => 'playlist:12', 'musiqueNom' => 'Matin', 'montee' => 5, 'scenario' => 3, 'delai' => 30)));
$eq->setDisplay('width', '512px'); $eq->setDisplay('height', '380px');
eversoloFavoris::ajouter($eq->getId(), array('service' => 'qobuz', 'id' => '900', 'titre' => 'Été « 1 »', 'artiste' => 'Essai', 'album' => 'Album', 'duree' => 215, 'pochette' => ''));
eversoloFavoris::ajouter($eq->getId(), array('service' => 'amazon', 'id' => 'B0ABCDEF12', 'titre' => 'Amazon', 'artiste' => 'Essai', 'album' => '', 'duree' => 100, 'pochette' => ''), 'https://jeton-secret.exemple.invalid/amazon/track/B0ABCDEF12');
config::$v = array('cleRecherche' => utils::encrypt('tvly-clef-a-ne-jamais-sauver-123456'), 'templatesDesactives' => array('laiton'), 'servicesDecouverts' => array('nouveausdk' => 'Nouveau'), 'sourcesApprises' => array(99 => 'Quatre-vingt-dix-neuf'));
$parole = sha1('un titre');
@mkdir($tmp . '/paroles', 0777, true);
file_put_contents($tmp . '/paroles/' . $parole . '.json', json_encode(array('t' => time() - 86400, 'etat' => 'trouve', 'lrc' => '[00:01.00]la', 'texte' => 'la'))); touch($tmp . '/paroles/' . $parole . '.json', time() - 86400);
file_put_contents($tmp . '/paroles/' . sha1('absent') . '.json', json_encode(array('t' => time(), 'etat' => 'absent', 'lrc' => '', 'texte' => '')));
$pochette = sha1("T\nA\nB");
cache::set(eversolo::POCHETTES_LISTE, array($pochette => array('image' => 'https://cdn-images.dzcdn.net/images/cover/0123456789abcdef0123456789abcdef/500x500-000000-80-0-0.jpg', 'duree' => 215)));
cache::set('eversolo::titres::qobuz', array('111' => '222')); cache::set('eversolo::numeros::qobuz', array('333' => 'abc4'));
cache::set('eversolo::streaming::' . $eq->getId(), array('qobuz' => array('adresse' => 'https://jeton-secret.exemple.invalid/x')));
// Template personnel, créé depuis un template livré
$modele = json_decode(file_get_contents(__DIR__ . '/../core/templates/saphir.json'), true);
$modele['id'] = 'mon-essai'; $modele['nom'] = 'Mon essai'; $modele['licence'] = 'Création personnelle';
@mkdir($tmp . '/templates/mon-essai', 0777, true); file_put_contents($tmp . '/templates/mon-essai/template.json', json_encode($modele)); $zip = eversoloTemplates::exporterZip('mon-essai');
verifier('Template d\'essai exportable', true, $zip !== null); @unlink((string) $zip);

// Sauvegarde
$nom = eversoloSauvegarde::creer();
$texte = file_get_contents(eversoloSauvegarde::chemin($nom));
verifier('Nom du fichier', 1, preg_match('/^eversolo-\d{8}-\d{6}-m-[0-9a-f]{12}\.json$/', $nom));
verifier('Dossier fermé au web', "Require all denied\n", file_get_contents($tmp . '/sauvegardes/.htaccess'));
verifier('Ni clé Tavily (même chiffrée), ni jeton, ni derniers titres', array(false, false, false, false), array(strpos($texte, 'tvly'), strpos($texte, config::$v['cleRecherche']), strpos($texte, 'jeton-secret'), strpos($texte, 'streaming')));
$s = eversoloSauvegarde::lire(eversoloSauvegarde::chemin($nom));
$l = $s['lecteurs'][0];
verifier('Format et version', array('eversolo-sauvegarde', 1, eversolo::versionPlugin()), array($s['format'], $s['version'], $s['plugin']));
verifier('Équipement : options, taille, services, allumage par son nom', array('mon-essai', '0.5', 'oui0', array('largeur' => '512px', 'hauteur' => '380px'), array('service:tidal' => 0, 'connect:airplay' => 1), '#[Salon][Prise][On]#'),
	array($l['options']['template'], $l['options']['pasVolumeDb'], $l['options']['pochetteBluetooth'] . $l['options']['flechesTemplate'], $l['tuile'], $l['services'], $l['allumageSecondaire']));
verifier('Réveil : scénario par son nom', array(435, '[Maison][Réveil]'), array($l['reveil']['heure'], $l['reveil']['scenarioNom']));
verifier('Template : ZIP entier dans le fichier', array('mon-essai', 'Mon essai', 'PK'), array($s['templates'][0]['id'], $s['templates'][0]['nom'], substr(base64_decode($s['templates'][0]['zip']), 0, 2)));
verifier('Caches : paroles trouvées seulement', array(array($parole), 1, array('albums' => array(333 => 'abc4'), 'titres' => array(111 => '222'))), array(array_keys($s['caches']['paroles']), count($s['caches']['pochettes']), $s['caches']['numeros']['qobuz']));
$c = eversoloSauvegarde::contenu($s, $eq);
verifier('Contenu annoncé', array('options' => true, 'reveil' => true, 'favoris' => true, 'templates' => true, 'caches' => true), array_column($c['parties'], 'possible', 'cle'));
verifier('... détails', array('07:15, sam. dim. ; Matin ; volume de 40 % à 55 % en 5 min ; scénario [Maison][Réveil], 30 s avant la musique', '2 titres, ajoutés à ceux déjà présents', 'Mon essai', 'Paroles : 1, pochettes : 1, numéros de titres et d\'albums : 2', array('Eversolo Salon (DMP-A10)')),
	array($c['parties'][1]['detail'], $c['parties'][2]['detail'], $c['parties'][3]['detail'], $c['parties'][4]['detail'], $c['lecteurs']));

// Équipement supprimé (sauvegarde automatique) puis recréé : tout revient
$second = equipement('Second lecteur'); $second->remove();
verifier('Un équipement supprimé, un autre reste : templates gardés', array('mon-essai'), eversoloTemplates::idsImportes()); array_map(array('eversoloSauvegarde', 'supprimer'), array_column(array_filter(eversoloSauvegarde::liste(), function ($x) { return $x['motif'] !== ''; }), 'nom'));
$eq->remove();
verifier('Dernier équipement supprimé : templates personnels effacés', array(), eversoloTemplates::idsImportes());
$auto = eversoloSauvegarde::liste()[0]['motif'] !== '' ? eversoloSauvegarde::liste()[0] : eversoloSauvegarde::liste()[1];
verifier('Suppression : sauvegardée d\'abord', array('avant la suppression d\'un équipement', 2, false), array($auto['motif'], count(eversoloSauvegarde::lire(eversoloSauvegarde::chemin($auto['nom']))['lecteurs'][0]['favoris']['titres']), isset(eversoloSauvegarde::lire(eversoloSauvegarde::chemin($auto['nom']))['lecteurs'][0]['commandes'])));
// Le démon ne touche plus à un équipement pendant que Jeedom l'efface (suppression sans fin tant que le démon marchait)
verifier('Suppression : équipement laissé de côté, verrou tenu, puis tout est rendu', array(array(true, null), false, true), array(eqLogic::$pendant, $eq->enSuppression(), is_resource($eq->prendreVerrou(0))));

// Commande déjà vide qui le reste : pas d'évènement à chaque relevé (null : passé à Jeedom)
$essai = equipement('Valeurs vides'); verifier('Commande vide', array(false, null), array($essai->checkAndUpdateCmd('artiste', ''), $essai->checkAndUpdateCmd('artiste', 'Un nom')));
unset(eqLogic::$liste[$essai->getId()], cmd::$liste[$essai->getId()]);

// À quels équipements correspond chaque sauvegarde
$detail = array_column(eversoloSauvegarde::listeDetaillee(), null, 'nom');
verifier('Liste : équipements, et celui qui a été supprimé', array('Eversolo Salon (DMP-A10)', '', 'Eversolo Salon (DMP-A10)', 'avant la suppression d\'un équipement : Eversolo Salon (DMP-A10)'), array($detail[$nom]['equipements'], $detail[$nom]['motif'], $detail[$auto['nom']]['equipements'], $detail[$auto['nom']]['motif']));
$deux = eversoloSauvegarde::lire(eversoloSauvegarde::chemin($auto['nom']));
array_unshift($deux['lecteurs'], array_merge($deux['lecteurs'][0], array('nom' => 'Autre "[lecteur]"', 'modele' => 'DMP-A6', 'mac' => '')));
$vierge = equipement('Sans nom connu');
verifier('Plusieurs lecteurs : celui qui a été supprimé est proposé', 1, eversoloSauvegarde::contenu($deux, $vierge)['rang']);
unset(eqLogic::$liste[$vierge->getId()], cmd::$liste[$vierge->getId()]);
file_put_contents($tmp . '/deux.json', json_encode($deux)); $recu = eversoloSauvegarde::importer($tmp . '/deux.json');
verifier('... leurs noms dans la liste, fichier reçu compris', 'Autre "[lecteur]" (DMP-A6), Eversolo Salon (DMP-A10)', array_column(eversoloSauvegarde::listeDetaillee(), 'equipements', 'nom')[$recu]);
$ancien = $deux; unset($ancien['equipements'], $ancien['origine']); file_put_contents(eversoloSauvegarde::chemin($recu), json_encode($ancien, JSON_PRETTY_PRINT));
verifier('... sauvegarde faite avant cet ajout', 'Autre "[lecteur]" (DMP-A6), Eversolo Salon (DMP-A10)', array_column(eversoloSauvegarde::listeDetaillee(), 'equipements', 'nom')[$recu]);
eversoloSauvegarde::supprimer($recu);
verifier('... favoris de l\'équipement effacés', array(), eversoloFavoris::lire($eq->getId())['titres']);
cache::$v = array(); config::$v = array(); array_map('unlink', glob($tmp . '/paroles/*.json')); eversoloTemplates::supprimer('mon-essai');
scenario::$noms = array(8 => '[Maison][Réveil]');
$neuf = equipement('Nouveau');
verifier('Nouvel équipement : valeurs de départ', array('standard', ''), array($neuf->getConfiguration('affichage', 'standard'), $neuf->getConfiguration('ip')));
$s = eversoloSauvegarde::lire(eversoloSauvegarde::chemin($auto['nom']));
$avant = count(eversoloSauvegarde::liste());
eversoloEssai::$fiche = array('modele' => 'DMP-A10', 'firmware' => 'v1.2.3', 'mac' => '00:11:22:33:44:55', 'allumageDistance' => 1);
verifier('Autre appareil : refusé sans « Forcer »', array('autre', 'Ce lecteur n\'est pas celui de la sauvegarde : cochez « Forcer sur ce nouveau lecteur ».'), array(eversoloSauvegarde::lecteurA($s, $neuf, 0, '10.0.0.9')['etat'], refus(function () use ($s, $neuf) { eversoloSauvegarde::restaurer($s, $neuf, 0, array('options'), '10.0.0.9'); })));
verifier('... rien changé, pas de sauvegarde de plus', array('', $avant), array((string) $neuf->getConfiguration('ip'), count(eversoloSauvegarde::liste())));
$r = eversoloSauvegarde::restaurer($s, $neuf, 0, array('options', 'reveil', 'favoris', 'templates', 'caches'), '10.0.0.9', true);
verifier('... test de connexion : fiche remplie', array('DMP-A10', 'v1.2.3', '00:11:22:33:44:55', 1), array_map(function ($k) use ($neuf) { return $neuf->c[$k] ?? null; }, array('modele', 'firmware', 'mac', 'allumageDistance'))); eversoloEssai::$fiche = null;
verifier('Restauration complète', array('ok Adresse du lecteur enregistrée : 10.0.0.9', 'ok Template « Mon essai » remis', 'ok Options et services affichés remis', 'ok Réveil remis : 07:15', 'ok Favoris ajoutés : 2', 'ok Caches remis : paroles 1, pochettes 1, numéros 2', 'ok Lecteur trouvé : DMP-A10 (v1.2.3)', 'info Ce n\'est pas le lecteur de la sauvegarde : ses réglages sont repris, et l\'équipement garde l\'adresse MAC du nouveau', 'info Playlist du réveil à choisir de nouveau : elle était dans l\'ancien lecteur'), rendu($r));
verifier('... état d\'avant sauvegardé', array($avant + 1, 1), array(count(eversoloSauvegarde::liste()), count(array_filter(eversoloSauvegarde::liste(), function ($x) { return $x['motif'] === 'avant une restauration'; }))));
verifier('... options', array('template', 'mon-essai', 'sombre', '0.5', 'actif', 'fin', 'oui', '1', 'wifi', '#77#'), array_map(function ($k) use ($neuf) { return (string) $neuf->getConfiguration($k); }, array('affichage', 'template', 'variante', 'pasVolumeDb', 'fonduEtat', 'fonduMode', 'pochetteBluetooth', 'veilleEmpecher', 'liaisonManuelle', 'cmdAllumageSecondaire')));
verifier('... adresse, taille, services, radios', array('10.0.0.9', 9529, '512px', '380px', array('service:tidal' => 0, 'connect:airplay' => 1), array('abc-1')), array($neuf->c['ip'], $neuf->c['port'], $neuf->d['width'], $neuf->d['height'], $neuf->c['servicesAffichage'], $neuf->c['radiosMasquees']));
$rv = $neuf->reveilConfig();
verifier('... réveil actif, scénario retrouvé sous son nouveau numéro', array(true, 435, array(6, 7), 'playlist:12', 8, true), array($rv['actif'], $rv['heure'], $rv['jours'], $rv['musique'], $rv['scenario'], $rv['modifie'] >= time() - 5));
verifier('... favoris, ordre gardé, adresse Amazon relisible', array(array('amazon', 'qobuz'), 'https://jeton-secret.exemple.invalid/amazon/track/B0ABCDEF12', 2), array(array_column(eversoloFavoris::lire($neuf->getId())['titres'], 'service'), eversoloFavoris::adresse(eversoloFavoris::lire($neuf->getId())['titres'][0]), $neuf->getCache('favorisTotal')));
verifier('... paroles avec leur date, pochette, numéros, services appris, templates cachés', array(true, true, array(111 => '222'), array('nouveausdk' => 'Nouveau'), array(99 => 'Quatre-vingt-dix-neuf'), array('laiton')),
	array(abs(filemtime($tmp . '/paroles/' . $parole . '.json') - (time() - 86400)) < 60, cache::$v[eversolo::POCHETTE_CACHE . $pochette]['duree'] === 215, cache::$v['eversolo::titres::qobuz'], config::$v['servicesDecouverts'], config::$v['sourcesApprises'], config::$v['templatesDesactives']));

// Réveil : tous ses réglages dans la sauvegarde, dits dans la fenêtre, et remis même sans les options
$regle = array('actif' => false, 'heure' => 390, 'jours' => array(1, 7), 'musique' => 'radio:abc-1', 'musiqueNom' => 'Radio : Essai', 'depart' => 22.5, 'final' => 61.5, 'montee' => 14, 'scenario' => 8, 'quand' => 'apres', 'delai' => 20);
$reveille = $neuf->c['reveil']; $neuf->setConfiguration('reveil', $regle);
$sr = eversoloSauvegarde::lire(eversoloSauvegarde::chemin(eversoloSauvegarde::creer()));
$rangNeuf = eversoloSauvegarde::rang($sr, $neuf);
verifier('Réveil : tous les réglages dans le fichier', $regle, array_intersect_key($sr['lecteurs'][$rangNeuf]['reveil'], $regle));
verifier('... et dans la fenêtre', '06:30 (arrêté), lun. dim. ; Radio : Essai ; volume de 23 % à 62 % en 14 min ; scénario [Maison][Réveil], 20 s après la musique', array_column(eversoloSauvegarde::contenu($sr, $neuf)['parties'], 'detail', 'cle')['reveil']);
$neuf->setConfiguration('reveil', array()); $neuf->setConfiguration('reveilProgressif', 'non');
$r = eversoloSauvegarde::restaurer($sr, $neuf, $rangNeuf, array('reveil'));
verifier('... remis seul, avec son onglet', array(array('ok Réveil remis : 06:30', 'info Lecteur injoignable : quand il sera allumé, vérifiez son adresse IP et cliquez sur « Tester la connexion » pour remplir le modèle et le firmware'), $regle, 'oui'), array(rendu($r), array_intersect_key($neuf->c['reveil'], $regle), $neuf->c['reveilProgressif']));
$neuf->setConfiguration('reveil', $reveille);

// Quel lecteur répond à l'adresse : le même, un autre, aucun, ou déjà pris (lecteur remplacé après une panne)
$etats = array(); eversoloEssai::$fiche = array('modele' => 'DMP-A10', 'firmware' => '', 'mac' => 'aa:bb:cc:00:00:01', 'allumageDistance' => 0); $etats[] = eversoloSauvegarde::lecteurA($s, $neuf, 0, '10.0.0.77')['etat'];
eversoloEssai::$fiche['mac'] = ''; $etats[] = eversoloSauvegarde::lecteurA($s, $neuf, 0, '10.0.0.77')['etat']; eversoloEssai::$fiche['modele'] = 'DMP-A6'; $etats[] = eversoloSauvegarde::lecteurA($s, $neuf, 0, '10.0.0.77')['etat'];
eversoloEssai::$fiche = null; $etats[] = eversoloSauvegarde::lecteurA($s, $neuf, 0, '10.0.0.77')['etat']; $voisin = equipement('Voisin', array('ip' => '10.0.0.78')); $etats[] = eversoloSauvegarde::lecteurA($s, $neuf, 0, '10.0.0.78')['etat'];
unset(eqLogic::$liste[$voisin->getId()], cmd::$liste[$voisin->getId()]);
verifier('Lecteur à cette adresse', array('meme', 'meme', 'autre', 'absent', 'pris', 'Cette adresse IP n\'est pas valable.'), array_merge($etats, array(refus(function () use ($s, $neuf) { eversoloSauvegarde::lecteurA($s, $neuf, 0, 'http://x/y'); }))));

// Même équipement, une seconde fois : rien en double, ce qui est là reste
$neuf->setConfiguration('ip', '10.0.0.50');
$r = eversoloSauvegarde::restaurer($s, $neuf, 0, array('options', 'favoris', 'templates', 'caches'));
verifier('Seconde restauration : rien en double', array('info Template « Mon essai » : déjà présent, laissé tel quel', 'ok Options et services affichés remis', 'ok Favoris : rien à ajouter', 'ok Caches : rien à ajouter', 'info Lecteur injoignable : quand il sera allumé, vérifiez son adresse IP et cliquez sur « Tester la connexion » pour remplir le modèle et le firmware'), rendu($r));
verifier('... adresse actuelle gardée', array('10.0.0.50', 2), array($neuf->c['ip'], count(eversoloFavoris::lire($neuf->getId())['titres'])));
$options = $neuf->c;
eversoloSauvegarde::restaurer($s, $neuf, 0, array('favoris'));
verifier('Une seule partie choisie : le reste ne bouge pas', $options, $neuf->c);

// Autre Jeedom : adresses illisibles, scénario et commande d'allumage disparus, adresse du lecteur déjà prise
utils::$cle = 'b'; scenario::$noms = array(); cmd::$prise = null;
$autre = equipement('Autre', array('ip' => '10.0.0.9'));
$vide = equipement('Bureau');
$r = eversoloSauvegarde::restaurer($s, $vide, 0, array('options', 'reveil', 'favoris'), '10.0.0.9');
verifier('Autre Jeedom : ce qui reste à faire est dit', array('info Adresse du lecteur non remise : elle est déjà utilisée par [Salon][Autre]', 'ok Options et services affichés remis', 'info Commande d\'allumage secondaire à choisir de nouveau : elle n\'existe plus dans Jeedom', 'ok Réveil remis : 07:15',
	'info Scénario du réveil à choisir de nouveau : il n\'existe plus dans Jeedom', 'ok Favoris ajoutés : 1', 'info Favoris Amazon Music laissés de côté : 1 (leur adresse ne peut être lue que par le Jeedom qui les a sauvegardés)'), rendu($r));
utils::$cle = 'a';

// Équipement reconnu : même adresse MAC, sinon même nom
$trois = array('lecteurs' => array(array('nom' => 'A', 'mac' => 'AA:00:00:00:00:01'), array('nom' => 'Bureau', 'mac' => 'AA:00:00:00:00:02'), array('nom' => 'C', 'mac' => 'AA:00:00:00:00:03')));
verifier('Reconnu par son nom', 1, eversoloSauvegarde::rang($trois, $vide));
$vide->setConfiguration('mac', 'aa:00:00:00:00:03'); verifier('Reconnu par son adresse MAC', 2, eversoloSauvegarde::rang($trois, $vide));
verifier('Inconnu : le premier', 0, eversoloSauvegarde::rang($trois, $autre));

// Fichiers refusés ou piégés
$f = $tmp . '/essai.json';
$essayer = function ($contenu) use ($f) { file_put_contents($f, $contenu); return refus(function () use ($f) { eversoloSauvegarde::importer($f); }); };
$avant = count(eversoloSauvegarde::liste());
$inconnu = 'Ce fichier n\'est pas une sauvegarde du plugin Eversolo, ou il est abîmé.';
verifier('Fichiers refusés', array($inconnu, $inconnu, $inconnu, $inconnu, 'Cette sauvegarde vient d\'une version plus récente du plugin : mettez d\'abord le plugin à jour.'),
	array($essayer(''), $essayer(substr($texte, 0, 500)), $essayer('[]'), $essayer('{"format":"autre","version":1}'), $essayer('{"format":"eversolo-sauvegarde","version":2}')));
verifier('... rien d\'ajouté à la liste', $avant, count(eversoloSauvegarde::liste()));
verifier('Noms refusés (autres dossiers)', array_fill(0, 4, 'Cette sauvegarde n\'existe plus.'), array_map(function ($n) { return refus(function () use ($n) { eversoloSauvegarde::chemin($n); }); }, array('', '../favoris/20.json', '.htaccess', 'eversolo-20200101-000000-m-000000000000.json')));
$piege = array('format' => 'eversolo-sauvegarde', 'version' => 1, 'general' => 'x', 'templates' => array(array('id' => '../../x', 'nom' => '<b>x</b>', 'zip' => 'pas un zip'), 7), 'caches' => array('paroles' => array('../x' => array('etat' => 'trouve', 'lrc' => 'x', 'texte' => 'x')), 'pochettes' => array(sha1('p') => array('image' => 'http://10.0.0.1/x'), sha1('q') => 'texte', 'abc' => array('image' => 'https://cdn-images.dzcdn.net/x.jpg')), 'numeros' => array('qobuz' => array('titres' => array('9' => array('x'), '8' => '../..')), 'faux' => array('titres' => array('1' => '1')))),
	'lecteurs' => array('x', array('nom' => array(1), 'connexion' => array('ip' => 'a b;c', 'port' => 'x'), 'options' => array('affichage' => '<script>', 'template' => array('x'), 'reglagesModifiables' => "2\n3", 'inconnue' => '1', 'ip' => '1.2.3.4', 'variante' => 'nimporte'), 'tuile' => array('largeur' => '9px;color:red'), 'services' => array('mauvais cle' => 1, 'service:tidal' => 1),
		'radiosMasquees' => array('<x>', 'bon-1'), 'reveil' => array('heure' => 'x', 'musique' => 'fichier:/etc', 'scenario' => 3), 'favoris' => array('titres' => array('x', array('service' => 'faux', 'id' => '1', 'titre' => 't'), array('service' => 'qobuz', 'id' => '../1', 'titre' => 't'), array('service' => 'qobuz', 'id' => array(1), 'titre' => 't'), array('service' => 'deezer', 'id' => '5', 'titre' => 'Bon', 'artiste' => array('x'), 'pochette' => 'http://10.0.0.1/x', 'le' => 'x'))))));
file_put_contents($f, json_encode($piege)); $nomPiege = eversoloSauvegarde::importer($f); $p = eversoloSauvegarde::lire(eversoloSauvegarde::chemin($nomPiege));
verifier('Fichier venu de l\'ordinateur : rangé dans la liste', 'venue de l\'ordinateur', array_column(eversoloSauvegarde::liste(), 'motif', 'nom')[$nomPiege]);
$cible = equipement('Cible', array('reglagesModifiables' => '0', 'affichage' => 'template'));
$r = eversoloSauvegarde::restaurer($p, $cible, 0, array('options', 'reveil', 'favoris', 'templates', 'caches'));
verifier('Fichier piégé : rien de dangereux ne passe', array('template', '0', 'auto', '', 'auto', array('service:tidal' => 1), array('bon-1'), 'reprendre', 0, array('deezer:5')), array($cible->c['affichage'], $cible->c['reglagesModifiables'], $cible->c['variante'], $cible->c['ip'], $cible->getDisplay('width', 'auto'), $cible->c['servicesAffichage'], $cible->c['radiosMasquees'], $cible->reveilConfig()['musique'], $cible->reveilConfig()['scenario'],
	array_map(function ($t) { return $t['service'] . ':' . $t['id']; }, eversoloFavoris::lire($cible->getId())['titres'])));
verifier('... pochette étrangère et paroles hors dossier refusées', array('', array(111 => '222'), false), array(eversoloFavoris::lire($cible->getId())['titres'][0]['pochette'], cache::$v['eversolo::titres::qobuz'], is_file($tmp . '/x.json')));
verifier('... pochettes refusées', array($pochette), array_keys(eversolo::pochettesTrouvees()));
verifier('... template refusé, dit dans le compte rendu', array('erreur', 'Template « <b>x</b> » refusé : ZIP illisible'), array($r[0]['genre'], $r[0]['texte']));
verifier('Rien de choisi', 'Choisissez au moins une partie à remettre.', refus(function () use ($s, $cible) { eversoloSauvegarde::restaurer($s, $cible, 0, array('inconnue')); }));

// Trois mois : les anciennes sont effacées, la plus récente jamais
foreach (glob($tmp . '/sauvegardes/*.json') as $x) { unlink($x); }
$creerAncien = function ($jours, $suite) use ($tmp) { $n = 'eversolo-' . date('Ymd-His', time() - $jours * 86400) . '-m-' . $suite . '.json'; file_put_contents($tmp . '/sauvegardes/' . $n, '{}'); return $n; };
$a = $creerAncien(200, '00000000000a'); $b = $creerAncien(120, '00000000000b');
eversoloSauvegarde::nettoyer(); verifier('Deux anciennes : la plus récente reste', array($b), array_column(eversoloSauvegarde::liste(), 'nom'));
$c1 = $creerAncien(80, '00000000000c'); $d = $creerAncien(1, '00000000000d'); eversoloSauvegarde::nettoyer(); verifier('80 jours : gardée ; 120 jours : effacée', array($d, $c1), array_column(eversoloSauvegarde::liste(), 'nom'));
eversoloSauvegarde::supprimer($d); verifier('Suppression à la main', array($c1), array_column(eversoloSauvegarde::liste(), 'nom'));
verifier('... deux fois', 'Cette sauvegarde n\'existe plus.', refus(function () use ($d) { eversoloSauvegarde::supprimer($d); }));

// Équipement supprimé : ses mémoires quittent le cache de Jeedom, celles des autres restent
$parti = equipement('Parti'); $id = $parti->getId();
foreach (array('streaming::' . $id, 'liens::' . $id, 'reveil::' . $id, 'podcasts::' . $id . '::podcastsTop', 'streaming::9999') as $k) { cache::$v['eversolo::' . $k] = array('x'); }
$cachees = function () use ($id) { return array_values(array_filter(array_keys(cache::$v), function ($k) use ($id) { return (strpos($k . '::', '::' . $id . '::') !== false && strpos($k, 'suppression') === false) || $k === 'eversolo::streaming::9999'; })); };
$parti->remove(); verifier('Équipement supprimé : cache vidé', array('eversolo::streaming::9999'), $cachees());

// Nettoyage à la demande : automatiques au-delà de trois par équipement, favoris orphelins, restes, sauvegardes d'équipements supprimés
eqLogic::$liste = array(); $present = equipement('Bureau');
foreach (array_merge(glob($tmp . '/sauvegardes/*'), glob($tmp . '/sauvegardes/.evers*'), glob($tmp . '/favoris/*.json')) as $x) { unlink($x); }
$poser = function ($jours, $motif, $origine) use ($tmp) { $n = 'eversolo-' . date('Ymd-His', time() - $jours * 86400) . '-' . $motif . '-' . sprintf('%012x', $jours) . '.json';
	file_put_contents($tmp . '/sauvegardes/' . $n, json_encode(array('format' => 'eversolo-sauvegarde', 'version' => 1, 'origine' => $origine === '' ? null : array('nom' => $origine, 'modele' => 'DMP-A10'), 'equipements' => array()), JSON_PRETTY_PRINT)); return $n; };
$poser(1, 's', 'Tout récent'); foreach (array(2, 3, 4, 5, 6) as $j) { $poser($j, 'r', 'Bureau'); } foreach (array(7, 8, 9, 10) as $j) { $poser($j, 'm', 'Disparu'); } $poser(11, 'i', 'Disparu'); $poser(12, 's', 'Disparu'); $poser(13, 's', 'Bureau 2'); $poser(14, 's', '');
@mkdir($tmp . '/favoris', 0777, true); foreach (array($present->getId(), 9998) as $i) { file_put_contents($tmp . '/favoris/' . $i . '.json', '{}'); } file_put_contents($tmp . '/favoris/autre.json', '{}');
foreach (array('a' => 7200, 'b' => 5) as $k => $age) { $x = $tmp . '/sauvegardes/.eversolo-' . $k . '.json.tmp'; file_put_contents($x, 'x'); touch($x, time() - $age); }
$compte = function () { return array_column(eversoloSauvegarde::aNettoyer(), 'nombre', 'cle'); };
verifier('Nettoyage : ce qui est proposé', array('anciennes' => 2, 'favoris' => 1, 'restes' => 1, 'supprimes' => 2), $compte());
verifier('... équipements nommés', 'Disparu (DMP-A10), Bureau 2 (DMP-A10)', array_column(eversoloSauvegarde::aNettoyer(), 'noms', 'cle')['supprimes']);
verifier('... aucun chemin dans la réponse', false, strpos(json_encode(eversoloSauvegarde::aNettoyer()), 'json'));
verifier('... rien de choisi, ou inconnu', array('Choisissez au moins une ligne.', 'Choisissez au moins une ligne.'), array(refus(function () { eversoloSauvegarde::nettoyerFichiers(array()); }), refus(function () { eversoloSauvegarde::nettoyerFichiers(array('../x')); })));
verifier('... effacement choisi', array('effaces' => 4, 'refuses' => 0), eversoloSauvegarde::nettoyerFichiers(array('anciennes', 'favoris', 'restes')));
verifier('... le reste attend', array('anciennes' => 0, 'favoris' => 0, 'restes' => 0, 'supprimes' => 2), $compte());
eversoloSauvegarde::nettoyerFichiers(array('supprimes'));
verifier('... gardés : la plus récente, trois par équipement, celles faites à la main', array('s1', 'r2', 'r3', 'r4', 'm7', 'm8', 'm9', 'm10', 'i11', 's14'), array_map(function ($s) { preg_match('/-([mrsi])-([0-9a-f]+)/', $s['nom'], $m); return $m[1] . hexdec($m[2]); }, eversoloSauvegarde::liste()));
verifier('... favoris présents gardés', array($present->getId() . '.json', 'autre.json'), array_map('basename', glob($tmp . '/favoris/*.json')));
foreach (array_slice(eversoloSauvegarde::liste(), 1) as $x) { eversoloSauvegarde::supprimer($x['nom']); }

// Autorisation d'Apache : commande seulement si le plugin y a laissé quelque chose, et elle remet la ligne comme avant
$conf = $tmp . '/security.conf'; $csp = "Header set Content-Security-Policy \"default-src 'self';connect-src %s'self' ws: data:;frame-src *;\"\n";
file_put_contents($conf, sprintf($csp, '')); verifier('Apache : rien à retirer', '', eversoloSauvegarde::commandeApache($conf));
file_put_contents($conf, sprintf($csp, 'ws://192.0.2.10:9599 ws://192.0.2.11:9599 ')); $commande = eversoloSauvegarde::commandeApache($conf);
exec(str_replace('sudo ', '', explode(' && ', $commande)[0])); verifier('Apache : ligne remise comme avant', sprintf($csp, ''), file_get_contents($conf));
file_put_contents($conf . '.evs-20261230', 'x'); verifier('Apache : copie laissée', 'sudo rm ' . $conf . '.evs-*', eversoloSauvegarde::commandeApache($conf)); unlink($conf); unlink($conf . '.evs-20261230');

// Tout effacer : data/eversolo et cache vides, un lien n'est pas suivi, puis aucune nouvelle sauvegarde pendant la suppression
$dehors = sys_get_temp_dir() . '/evs-dehors-' . getmypid(); mkdir($dehors); file_put_contents($dehors . '/a', 'x'); symlink($dehors, $tmp . '/lien');
$cle = 'eversolo::streaming::' . $present->getId(); cache::$v[$cle] = array('x'); cache::$v['eversolo::titres::qobuz'] = array('x');
$bt = sha1('titre'); cache::$v['eversolo::pochettesBt'] = array($bt => array('image' => 'https://cdn-images.dzcdn.net/images/cover/a/500x500.jpg', 'duree' => 200)); cache::$v['eversolo::pochetteBt::' . $bt] = array('x'); cache::$v['eversolo::reglagesFormat' . $present->getId()] = 'x';
$zip = eversoloSauvegarde::zipper(); $z = new ZipArchive(); $z->open($zip); $noms = array(); for ($i = 0; $i < $z->numFiles; $i++) { $noms[] = $z->getNameIndex($i); } $z->close(); unlink($zip);
verifier('Toutes les sauvegardes dans un ZIP', array_column(eversoloSauvegarde::liste(), 'nom'), $noms); verifier('... leur nombre', count($noms), eversoloSauvegarde::bilan()['nombre']);
$r = eversoloSauvegarde::toutEffacer(); clearstatcache(); verifier('Tout effacer : pochettes Bluetooth et format des réglages oubliés', array(array(), false, false), array(eversolo::pochettesTrouvees(), isset(cache::$v['eversolo::pochetteBt::' . $bt]), isset(cache::$v['eversolo::reglagesFormat' . $present->getId()]))); verifier('Plus rien à mettre dans un ZIP', 'Aucune sauvegarde à télécharger.', refus(function () { eversoloSauvegarde::zipper(); }));
verifier('Tout effacer : dossier et cache vides', array(false, 0, false, false, true), array(file_exists($tmp), $r['refuses'], isset(cache::$v[$cle]), isset(cache::$v['eversolo::titres::qobuz']), is_file($dehors . '/a')));
$present->remove(); verifier('... équipement supprimé ensuite : aucun fichier', array(), glob($tmp . '/sauvegardes/*'));
unlink($dehors . '/a'); rmdir($dehors); unset(cache::$v['eversolo::toutEfface']); eversoloSauvegarde::creer();

// Plugin supprimé : la clé Tavily part, les sauvegardes restent
config::$v['cleRecherche'] = 'x'; eversolo_remove(); verifier('Plugin supprimé', array(false, 1), array(isset(config::$v['cleRecherche']), count(eversoloSauvegarde::liste())));
verifier('Aucune adresse ni clé dans les journaux', array(false, false), array(strpos(implode(' ', log::$lignes), 'secret'), strpos(implode(' ', log::$lignes), 'tvly')));
exec('rm -rf ' . escapeshellarg($racine) . ' ' . escapeshellarg($tmp));
echo "$ok réussis, $ko échec(s)\n";
exit($ko ? 1 : 0);
