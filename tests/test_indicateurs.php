<?php
/* Tests hors Jeedom : php tests/test_indicateurs.php (avec le simulateur lancé sur 127.0.0.1:9529) : indicateurs « Equ » et « Style » de la barre du bas de la tuile */
error_reporting(E_ALL);
function __($t, $f = '') { return $t; }
$racine = sys_get_temp_dir() . '/evs-jeedom-indic-' . getmypid();
@mkdir($racine . '/core/php', 0777, true);
@mkdir($racine . '/plugins/eversolo', 0777, true);
file_put_contents($racine . '/core/php/core.inc.php', '<?php
class eqLogic {}
class cmd {}
class log { public static $lignes = array(); public static function add($a, $b, $c = "") { self::$lignes[] = $c; } }
class config { public static function byKey($k, $p = "core", $d = "") { return $d; } public static function save() {} }
class cacheValeur { public $v; public function __construct($v) { $this->v = $v; } public function getValue($d = null) { return $this->v === null ? $d : $this->v; } public function remove() {} }
class cache { public static $v = array(); public static function byKey($k) { return new cacheValeur(self::$v[$k] ?? null); } public static function set($k, $v, $d = 0) { self::$v[$k] = $v; } }
');
exec('cp -r ' . escapeshellarg(realpath(__DIR__ . '/../core')) . ' ' . escapeshellarg(realpath(__DIR__ . '/../desktop')) . ' ' . escapeshellarg($racine . '/plugins/eversolo/'));
require $racine . '/plugins/eversolo/core/class/eversolo.class.php';
exec('rm -rf ' . escapeshellarg($racine));

/** Équipement relié au simulateur, commandes et cache gardés en mémoire */
class eversoloIndicateurs extends eversolo {
	public $memo = array(); public $infos = array(); public $port = 9529;
	public function __construct() {}
	public function getId() { return 5; }
	public function getHumanName() { return '[Salon][Eversolo]'; }
	public function getConfiguration($k = '', $d = '') { return $d; }
	public function getCache($k = '', $d = null) { return $this->memo[$k] ?? $d; }
	public function setCache($k, $v = null) { $this->memo[$k] = $v; }
	public function getApi($delai = 3.0) { return new eversoloApi('127.0.0.1', $this->port, 1); }
	public function reglagesModifiables() { return true; }
	public function reglagesNiveau() { return 2; }
	public function aCapacite($nom) { return $nom === 'reglagesAvances' || ($nom === 'styleSonore' && $this->style); }
	public function checkAndUpdateCmd($l, $v, $d = null, ...$a) { $this->infos[$l] = $v; }
	public $dessins = 0; public $style = false; public $listesReportees = false;
	public function refreshWidget() { $this->dessins++; }
	public function getCmd($type = null, $lid = null, $v = null, $m = false) { return $type === 'info' && isset($this->infos[$lid]) ? new commandeLue($this->infos[$lid]) : null; }
}
/** Commande info : rend la dernière valeur écrite */
class commandeLue { private $v; public function __construct($v) { $this->v = $v; } public function execCmd() { return $this->v; } }
$ok = 0; $ko = 0;
/** Compare deux valeurs et compte le résultat */
function verifier($nom, $attendu, $obtenu) {
	global $ok, $ko;
	if ($attendu === $obtenu) { $ok++; return; }
	$ko++; echo "ÉCHEC : $nom\n  attendu : " . var_export($attendu, true) . "\n  obtenu  : " . var_export($obtenu, true) . "\n";
}
$api = new eversoloApi('127.0.0.1', 9529, 2);
$api->requete('/__reset');
$infos = function ($eq) { return array($eq->infos['egaliseur'] ?? null, $eq->infos['egaliseur_profil'] ?? null); };

// Texte de l'info-bulle : sorties actives seulement, avec leur profil
$s = function ($nom, $actif, $profil) { return array('id' => 1, 'eqId' => 1, 'nom' => $nom, 'actif' => $actif, 'profil' => $profil, 'type' => 'X'); };
verifier('Texte : aucune sortie active', '', eversoloReglages::texteEgaliseurs(array($s('USB DAC', false, 'Casque'))));
verifier('Texte : deux sorties, une sans profil nommé', 'Sortie OPT/COAX (Salon), USB DAC', eversoloReglages::texteEgaliseurs(array($s('Sortie OPT/COAX', true, 'Salon'), $s('USB DAC', true, ''))));

// Relevé du démon : aucun profil actif, puis profil activé depuis l'appli
$eq = new eversoloIndicateurs(); $eq->infos['sortie'] = 'Sortie OPT/COAX';
$eq->majCommandesReglages(true);
verifier('Relevé : éteint, égaliseur présent', array(0, '', true), array_merge($infos($eq), array(in_array('egaliseur', explode(',', $eq->infos['indicateurs']), true))));
$sorties = eversoloReglages::lireEgaliseurs($api);
verifier('Sorties à égaliseur lues', array('SPDIFOUT', 'USBOUT'), array_column($sorties, 'type'));
eversoloReglages::dspEcrire($api, false, $sorties[0]['id'], true);
verifier('Changement fait ailleurs : pas encore vu', array(0, ''), $infos($eq));
$eq->majCommandesReglages(false);
verifier('Changement fait ailleurs : pas de relecture avant le délai', array(0, ''), $infos($eq));
$eq->majCommandesReglages(true);
verifier('Relevé suivant : allumé, sortie et profil nommés', array(1, 'Sortie OPT/COAX (' . $sorties[0]['profil'] . ')'), $infos($eq));

// Un indicateur n'est visible que si son réglage concerne la sortie en cours ; la tuile suit sans être redessinée
$appeler = function ($eq, $nom, $args = array()) { $m = new ReflectionMethod('eversolo', $nom); $m->setAccessible(true); return $m->invokeArgs($eq, $args); };
$place = new eversoloIndicateurs();
$releve = function ($dsp, $caisson) use ($place, $appeler) { $appeler($place, 'noterIndicateurs', array(array('dsp' => $dsp, 'caisson' => $caisson))); return $place->infos['indicateurs']; };
$etats = function ($dsp, $egaliseur, $style, $caisson) { return array('dsp' => $dsp, 'egaliseur' => $egaliseur, 'style' => $style, 'caisson' => $caisson); };
verifier('Indicateurs : rien vu, rien montré', array($etats(false, false, false, false), 'aucun'), array($appeler($place, 'indicateurs'), $releve(false, false)));
$appeler($place, 'noterReglageConnu', array('dsp'));
verifier('Indicateurs : DSP connu, sortie qui ne le propose pas : caché', array('aucun', 'sans'), array($releve(false, false), $appeler($place, 'indicateurs')['dsp']));
verifier('Indicateurs : sortie avec DSP et caisson, puis sans, puis avec : suivi à chaque relevé', array('dsp,caisson', 'aucun', 'dsp'), array($releve(true, true), $releve(false, false), $releve(true, false)));
$place->style = true;
verifier('Indicateurs : style sonore, sauf sur une sortie qui n\'en a pas', array('dsp,style', 'dsp'), array($releve(true, false), (function () use ($appeler, $place) { $appeler($place, 'noterIndicateurs', array(array('style' => false))); return $place->infos['indicateurs']; })()));
verifier('Indicateurs : jamais de tuile redessinée', 0, $place->dessins);

// Égaliseur : celui de la sortie en cours seulement, même si une autre sortie a un profil actif
$nomEq = function ($nom, $tag = '') use ($sorties) { $e = eversoloReglages::egaliseurSortie($sorties, $nom, $tag); return $e === null ? '' : $e['type']; };
verifier('Égaliseur de la sortie : OPT/COAX, USB, renommée, XLR, RCA, HDMI, inconnue', array('SPDIFOUT', 'USBOUT', 'SPDIFOUT', '', '', '', ''),
	array($nomEq('Sortie OPT/COAX'), $nomEq('USB DAC'), $nomEq('Ampli du salon', 'SPDIF'), $nomEq('XLR', 'XLR'), $nomEq('Sortie XLR/RCA', 'XLRRCA'), $nomEq('HDMI', 'HDMI'), $nomEq('')));
$es = function ($sortie, $entree = 'Lecteur interne') { return array('entree' => $entree, 'sortie' => $sortie, 'entrees' => array(array('index' => 0, 'tag' => 'XMOS', 'nom' => 'Lecteur interne'), array('index' => 1, 'tag' => 'BT', 'nom' => 'Entrée Bluetooth'),
	array('index' => 3, 'tag' => 'SPDIF', 'nom' => 'Télévision'), array('index' => 5, 'tag' => 'RCA', 'nom' => 'Entrée Coaxiale 1'), array('index' => 8, 'tag' => 'RCA_A', 'nom' => 'RCA 1 In')),
	'sorties' => array(array('index' => 0, 'tag' => 'XLR', 'nom' => 'XLR'), array('index' => 1, 'tag' => 'SPDIF', 'nom' => 'Sortie OPT/COAX'))); };
$vu = function () use ($eq) { return array($eq->infos['egaliseur'], $eq->infos['egaliseur_profil'], in_array('egaliseur', explode(',', $eq->infos['indicateurs']), true)); };
$profil = 'Sortie OPT/COAX (' . $sorties[0]['profil'] . ')';
verifier('Sortie OPT/COAX : égaliseur visible et allumé', array(1, $profil, true), $vu());
$appeler($eq, 'majEntreesSorties', array($es('XLR')));
verifier('Passage en XLR : égaliseur caché et éteint, sans relire le lecteur', array(0, '', false), $vu());
verifier('XLR : les Réglages avancés savent que l\'égaliseur est sans effet', 'sans', $appeler($eq, 'indicateurs')['egaliseur']);
$appeler($eq, 'majEntreesSorties', array($es('Sortie OPT/COAX')));
verifier('Retour en OPT/COAX : visible et allumé', array(1, $profil, true), $vu());

// Choix fait dans Jeedom : affiché tout de suite, gardé pendant que le lecteur bascule, puis l'état du lecteur reprend la main
$eq->noterChoix('sortie', 'XLR');
verifier('Choix de la sortie : affiché tout de suite', array('XLR', false, true), array($eq->infos['sortie'], $vu()[2], $eq->choixRecent()));
$appeler($eq, 'majEntreesSorties', array($es('Sortie OPT/COAX')));
verifier('Lecteur pas encore basculé : le choix reste affiché', array('XLR', false), array($eq->infos['sortie'], $vu()[2]));
$eq->memo['choixEntreeSortie']['a'] = time() - 6;
$appeler($eq, 'majEntreesSorties', array($es('Sortie OPT/COAX')));
verifier('Lecteur qui a refusé : sa vraie sortie revient', array('Sortie OPT/COAX', true, true), array($eq->infos['sortie'], $vu()[2], $eq->choixRecent()));
$eq->memo['choixEntreeSortie']['a'] = time() - 11;
verifier('Suivi rapproché terminé', false, $eq->choixRecent());
$eq->infos['recepteur'] = 'AirPlay'; $eq->memo['recepteurMode'] = array('cle' => 'connect:airplay', 'nom' => 'AirPlay', 'depuis' => time());
$eq->noterChoix('entree', 'Entrée Bluetooth');
verifier('Choix de l\'entrée : affiché, récepteur quitté', array('Entrée Bluetooth', '', null), array($eq->infos['source'], $eq->infos['recepteur'], $eq->memo['recepteurMode']));
$eq->memo['choixEntreeSortie'] = null;

// Entrée ou sortie changée sur le lecteur : relue dès que son état change, pas à chaque relevé
$etat = function ($type, $statut, $dsp) use ($eq, $appeler) { return $appeler($eq, 'entreeSortieARelire', array(array('typeLecture' => $type, 'statut' => $statut, 'dsp' => $dsp, 'caisson' => null))); };
verifier('Relire les entrées et sorties : 1er relevé, rien de neuf, DSP disparu, rien, type changé, pause', array(true, false, true, false, true, true),
	array($etat(5, 'Lecture', true), $etat(5, 'Lecture', false), $etat(5, 'Lecture', null), $etat(5, 'Lecture', null), $etat(4, 'Lecture', null), $etat(4, 'Pause', null)));

// Image des entrées externes : la prise vient de l'étiquette du lecteur, même si l'entrée a été renommée ; pas d'image pour le lecteur interne
$externes = $appeler($eq, 'entreesExternes');
verifier('Entrées externes : prises', array('Entrée Bluetooth' => 'evs-bluetooth', 'Télévision' => 'evs-prise-optique', 'Entrée Coaxiale 1' => 'evs-prise-coaxiale', 'RCA 1 In' => 'evs-prise-rca'), array_map(function ($e) { return $e['icone']; }, $externes));
verifier('Entrées externes : toutes les prises ont leurs couleurs', array(), array_diff(array_values(eversolo::ENTREES_ICONES), array_keys(eversoloServices::POCHETTES_ENTREES)));
$rec = function ($type, $source, $indice = '') use ($eq, $appeler) { $eq->infos['source'] = $source; $eq->memo['recepteurMode'] = null; $appeler($eq, 'majRecepteur', array(array('typeLecture' => $type, 'statut' => 'Lecture', 'indiceRecepteur' => $indice))); return $eq->infos['recepteur']; };
verifier('Lecture externe sans nom : l\'entrée Bluetooth garde son image ; sinon flux externe ; AirPlay nommé passe devant', array('', 'Flux externe', 'AirPlay'), array($rec(6, 'Entrée Bluetooth'), $rec(6, 'Lecteur interne'), $rec(6, 'Entrée Bluetooth', 'Shairport Sync')));
$bt = $api->normaliserEtat(array('state' => 3, 'playType' => 4, 'playingMusic' => array('id' => 12, 'title' => 'Ancien', 'artist' => 'A'), 'everSoloPlayInfo' => array('everSoloPlayAudioInfo' => array('songName' => 'T'))));
$interne = $api->normaliserEtat(array('state' => 3, 'playType' => 5, 'playingMusic' => array('id' => 12, 'title' => 'T', 'artist' => 'A')));
verifier('Bluetooth : titre gardé, pas l\'image d\'un ancien titre', array('T', '', true), array($bt['titre'], $bt['pochette'], $interne['pochette'] !== ''));

// Fondu : jamais pendant une entrée externe ; s'il était en cours, le volume est rendu
$faux = new class { public $envois = array(); public function setVolume($v) { $this->envois[] = $v; } };
$fondu = new class extends eversoloIndicateurs { public function fonduActif() { return true; } };
$fondu->memo['entrees'] = $eq->memo['entrees'] ?? array(array('nom' => 'Entrée Coaxiale 1', 'tag' => 'RCA0'));
$enCours = function ($position) { return array('statut' => 'Lecture', 'origine' => 'Qobuz', 'duree' => 200, 'position' => $position, 'volumeBrut' => 100, 'volumeMax' => 200, 'titre' => 'T', 'artiste' => 'A', 'indexPiste' => 1, 'fileAttente' => true, 'muet' => false, 'radio' => false, 'podcast' => false); };
$phase = function () use ($fondu) { return cache::byKey('eversolo::fondu::' . intval($fondu->getId()))->getValue(array())['phase'] ?? 'aucune'; };
$fondu->infos['source'] = 'Entrée Coaxiale 1'; $appeler($fondu, 'etapeFondu', array($faux, $enCours(195)));
verifier('Fondu : rien pendant une entrée externe', array('aucune', array()), array($phase(), $faux->envois));
$fondu->infos['source'] = 'Lecteur interne'; $appeler($fondu, 'etapeFondu', array($faux, $enCours(195)));
verifier('Fondu : il revient avec le lecteur interne', 'fin', $phase());
$fondu->infos['source'] = 'Entrée Coaxiale 1'; $faux->envois = array(); $appeler($fondu, 'etapeFondu', array($faux, $enCours(196)));
verifier('Fondu en cours, puis entrée externe : volume rendu', array('aucune', array(100)), array($phase(), $faux->envois));

// Relevé des réglages : DSP et caisson trouvés sur le lecteur, le caisson n'est cherché qu'une fois par jour
$cherche = new eversoloIndicateurs(); $cherche->infos['sortie'] = 'Sortie OPT/COAX'; $cherche->majCommandesReglages(true);
verifier('Relevé : DSP, égaliseur et caisson trouvés dans les réglages du lecteur', $etats('sans', true, false, 'sans'), $appeler($cherche, 'indicateurs'));
$muet = new eversoloIndicateurs(); $muet->port = 9599; $muet->memo['caissonCherche'] = time() - 10; $muet->majCommandesReglages(true);
verifier('Relevé : lecteur muet, rien d\'inventé', $etats(false, false, false, false), $appeler($muet, 'indicateurs'));

// Depuis les Réglages avancés : la tuile suit tout de suite ; une entrée DSP ne change rien à l'égaliseur
$eq->infos['sortie'] = 'Sortie OPT/COAX';
$eq->dspEcrire(0, $sorties[0]['id'], '0');
verifier('Profil coupé dans les Réglages avancés : éteint tout de suite', array(0, ''), $infos($eq));
$eq->infos['sortie'] = 'USB DAC';
$eq->dspEcrire(0, $sorties[1]['id'], '1');
verifier('Profil activé dans les Réglages avancés : allumé tout de suite', array(1, 'USB DAC (' . $sorties[1]['profil'] . ')'), $infos($eq));

// Caisson et DSP changés dans les Réglages avancés : info de la tuile et bandeau à jour tout de suite, sans relevé du démon
$cs = new eversoloIndicateurs(); $cs->infos = array('sortie' => 'XLR', 'dsp' => 0, 'caisson' => 0, 'egaliseur' => 0);
$appeler($cs, 'noterIndicateurs', array(array('dsp' => true, 'caisson' => true)));
foreach (array('on' => 1, 'off' => 0) as $valeur => $voulu) {
	$r = $cs->reglagesEcrire(eversoloReglages::TAG_CAISSON, $valeur);
	verifier('Caisson ' . $valeur . ' : info et bandeau', array(true, $voulu, array('dsp' => 0, 'egaliseur' => 0, 'caisson' => $voulu)), array($r['ok'], $cs->infos['caisson'], $r['bandeau']));
}
$cs->infos['caisson'] = 0;
$appeler($cs, 'noterIndicateurs', array(array('caisson' => false)));
$r = $cs->reglagesEcrire(eversoloReglages::TAG_CAISSON, 'on');
verifier('Caisson activé, sortie qui ne le propose pas : info et bandeau restent à Non, comme au relevé', array(true, 0, 0), array($r['ok'], $cs->infos['caisson'], $r['bandeau']['caisson']));
$cs->reglagesEcrire(eversoloReglages::TAG_CAISSON, 'off');
$entree = eversoloReglages::entreeDspCourante($api);
$autre = current(array_filter(eversoloReglages::lire($api, false)['dsp']['entrees'], function ($e) use ($entree) { return $e['id'] !== $entree['entreeId'] && $e['eqId'] > 0; }));
$depart = $entree['actif'] ? 1 : 0; $cs->infos['dsp'] = $depart;
$r = $cs->dspEcrire(1, $entree['entreeId'], $depart ? '0' : '1');
verifier('DSP de l\'entrée en cours : info et bandeau suivent', array(1 - $depart, 1 - $depart, $entree['entree']), array($cs->infos['dsp'], $r['bandeau']['dsp'], $cs->infos['dsp_entree']));
$r = $cs->dspEcrire(1, $autre['id'], $autre['actif'] ? '0' : '1');
verifier('DSP d\'une autre entrée : la tuile ne change pas', array(true, 1 - $depart, 1 - $depart), array($r['ok'], $cs->infos['dsp'], $r['bandeau']['dsp']));
$cs->infos['sortie'] = 'Sortie OPT/COAX';
verifier('Égaliseur de la sortie en cours : bandeau', array(1, 0), array($cs->dspEcrire(0, $sorties[0]['id'], '1')['bandeau']['egaliseur'], $cs->dspEcrire(0, $sorties[0]['id'], '0')['bandeau']['egaliseur']));

// Lecteur muet : le dernier état connu est gardé
$eq->port = 9;
$eq->majCommandesReglages(true);
verifier('Lecteur muet : dernier état gardé', array(1, 'USB DAC (' . $sorties[1]['profil'] . ')'), $infos($eq));
$api->requete('/__reset');

// Commandes du catalogue
$cat = json_decode(file_get_contents(__DIR__ . '/../core/config/commands.json'), true);
$cat = array_column(isset($cat['commandes']) ? $cat['commandes'] : reset($cat), null, 'logicalId');
verifier('Commandes : égaliseur binaire et profil en texte, masquées, liées aux réglages avancés', array('binary', 'string', false, false, 'reglagesAvances'),
	array($cat['egaliseur']['subType'], $cat['egaliseur_profil']['subType'], $cat['egaliseur']['visible'], $cat['egaliseur_profil']['visible'], $cat['egaliseur']['capacite']));
echo "$ok réussis, $ko échec(s)\n";
exit($ko ? 1 : 0);
