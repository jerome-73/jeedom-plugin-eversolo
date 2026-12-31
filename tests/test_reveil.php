<?php
/* Tests hors Jeedom : php tests/test_reveil.php (réveil progressif : heure, allumage, scénario, montée du volume) */
error_reporting(E_ALL);
date_default_timezone_set('Europe/Paris');
function __($t, $f = '') { return $t; }
// Substituts minimaux de Jeedom, pour l'option de l'équipement
$racine = sys_get_temp_dir() . '/evs-jeedom-027-' . getmypid();
@mkdir($racine . '/core/php', 0777, true);
@mkdir($racine . '/plugins/eversolo', 0777, true);
file_put_contents($racine . '/core/php/core.inc.php', '<?php
class eqLogic { public $c = array(); public $infos = array(); public static function byType($t) { return array(); } public function getId() { return 5; } public function getHumanName() { return "[Salon][Eversolo]"; }
	public function getConfiguration($k = "", $d = "") { return $k === "" ? $this->c : ($this->c[$k] ?? $d); } public function setConfiguration($k, $v) { $this->c[$k] = $v; return $this; } public function checkAndUpdateCmd($l, $v, $d = null, ...$a) { $this->infos[$l] = $v; } public function save($d = false) { }
	public function getCmd($t = null, $l = null) { return null; } public function getCache($k = "", $d = "") { return $d; } public function setCache($k, $v = null) { } }
class cmd {}
class log { public static function add($a, $b, $c = "") { } }
class config { public static function byKey($k, $p = "core", $d = "") { return $d; } }
class cacheValeur { public $v; public function __construct($v) { $this->v = $v; } public function getValue($d = null) { return $this->v === null ? $d : $this->v; } }
class cache { public static $v = array(); public static function byKey($k) { return new cacheValeur(self::$v[$k] ?? null); } public static function set($k, $v, $d = 0) { self::$v[$k] = $v; } }
');
exec('cp -r ' . escapeshellarg(realpath(__DIR__ . '/../core')) . ' ' . escapeshellarg(realpath(__DIR__ . '/../desktop')) . ' ' . escapeshellarg($racine . '/plugins/eversolo/'));
require $racine . '/plugins/eversolo/core/class/eversolo.class.php';
exec('rm -rf ' . escapeshellarg($racine));
$ok = 0; $ko = 0;
/** Compare deux valeurs et compte le résultat */
function verifier($nom, $voulu, $obtenu) {
	global $ok, $ko;
	if ($voulu === $obtenu) { $ok++; return; }
	$ko++; echo "ÉCHEC : $nom\n  voulu  : " . json_encode($voulu) . "\n  obtenu : " . json_encode($obtenu) . "\n";
}
/** Heure Unix d'une date locale */
function h($texte) { return strtotime($texte); }

// Réglages : bornes et défauts
$d = eversoloReveil::normaliser('');
verifier('Défaut coupé, 07:00, semaine', array(false, 420, array(1, 2, 3, 4, 5), 'reprendre'), array($d['actif'], $d['heure'], $d['jours'], $d['musique']));
$c = eversoloReveil::normaliser(array('actif' => 1, 'heure' => 423, 'jours' => array('7', '9', '1', '1'), 'montee' => 99, 'delai' => -3, 'depart' => 140, 'musique' => 'playlist:x', 'quand' => 'zut'));
verifier('Bornes', array(420, array(1, 7), 15, 0, 100.0, 'reprendre', 'avant'), array($c['heure'], $c['jours'], $c['montee'], $c['delai'], $c['depart'], $c['musique'], $c['quand']));
verifier('Montée minimale', 1, eversoloReveil::normaliser(array('montee' => 0))['montee']);
verifier('Musiques valides', array(true, true, true, false, false), array_map(array('eversoloReveil', 'musiqueValide'), array('reprendre', 'playlist:12', 'radio:960cf833-0601-11e8-ae97-52543be04c81', 'radio:a b', 'http://x')));

// Prochaine sonnerie : lundi 28/12/2026 après un dimanche, semaine seulement, changement d'heure, aucun jour
verifier('Délai en secondes, par pas de 10', array(70, 90, 90, 0, 60), array_map(function ($d) { return eversoloReveil::normaliser(array('delai' => $d))['delai']; }, array(68, 900, 2, 0, null)));
$c = eversoloReveil::normaliser(array('actif' => 1, 'heure' => 420));
verifier('Dimanche : lundi', h('2026-12-28 07:00'), eversoloReveil::prochain($c, h('2026-12-27 08:00')));
verifier('Le matin même', h('2026-12-28 07:00'), eversoloReveil::prochain($c, h('2026-12-28 06:59:59')));
verifier('À l\'heure pile : le lendemain', h('2026-12-29 07:00'), eversoloReveil::prochain($c, h('2026-12-28 07:00')));
verifier('Vendredi soir : lundi', h('2027-01-04 07:00'), eversoloReveil::prochain($c, h('2027-01-01 20:00')));
verifier('Passage à l\'heure d\'été', '2027-03-29 07:00', date('Y-m-d H:i', eversoloReveil::prochain($c, h('2027-03-28 01:00'))));
verifier('Coupé', null, eversoloReveil::prochain(eversoloReveil::normaliser(array('heure' => 420)), time()));
verifier('Aucun jour', null, eversoloReveil::prochain(eversoloReveil::normaliser(array('actif' => 1, 'jours' => array())), time()));
verifier('Date en clair', 'lundi 28 décembre à 07:00', eversoloReveil::dateTexte(h('2026-12-28 07:00')));

/**
 * Joue le réveil seconde par seconde contre un faux lecteur. Entrée : réglages, début, fin, options (allume, demarrage : secondes pour démarrer, refus : lancements sans effet,
 * faire : heure relative => fonction(&lecteur, &réglages, &demande)). Sortie : événements « secondes par rapport à 07:00 action », volumes et état final
 */
function jouer(array $c, $debut, $fin, array $o = array()) {
	$c = eversoloReveil::normaliser($c);
	$t0 = $o['t0'] ?? h('2026-12-28 07:00');
	$l = array('allume' => $o['allume'] ?? true, 'statut' => $o['statut'] ?? 'Arrêt', 'volumeBrut' => 150, 'volumeMax' => 200, 'muet' => false, 'pret' => null);
	$etat = array(); $evt = array(); $volumes = array(); $refus = $o['refus'] ?? 0; $demande = ''; $prochain = 0;
	for ($t = $debut; $t <= $fin; $t++) {
		if (isset($o['faire'][$t - $t0])) { $o['faire'][$t - $t0]($l, $c, $demande); }
		if ($l['pret'] !== null && $t >= $l['pret']) { $l['allume'] = true; $l['pret'] = null; }
		$r = eversoloReveil::preparer($c, $etat, $t, $l['allume'], $demande, $l['statut'] === 'Lecture' && !$l['muet']);
		$demande = ''; $etat = $r['etat'];
		if ($r['note'] !== '') { $evt[] = ($t - $t0) . ' ' . $r['note']; }
		foreach ($r['actions'] as $a) {
			$evt[] = ($t - $t0) . ' ' . $a;
			if ($a === 'allumer' && $l['pret'] === null && isset($o['demarrage'])) { $l['pret'] = $t + $o['demarrage']; }
		}
		if ($r['intervalle'] !== null) { $prochain = min($prochain, $t + $r['intervalle']); }
		if (!$l['allume'] || $t < $prochain) { continue; }
		$prochain = $t + 5;
		$r = eversoloReveil::jouer($c, $etat, $l, $t);
		$etat = $r['etat'];
		if ($r['note'] !== '') { $evt[] = ($t - $t0) . ' ' . $r['note']; }
		if ($r['volume'] !== null) { $l['volumeBrut'] = $r['volume']; $volumes[$t - $t0] = $r['volume']; }
		if ($r['lancer'] > 0) { if ($refus > 0) { $refus--; } else { $l['statut'] = 'Lecture'; } }
	}
	return array('evt' => $evt, 'volumes' => $volumes, 'etat' => $etat, 'lecteur' => $l);
}
$base = array('actif' => 1, 'heure' => 420, 'depart' => 40, 'final' => 55, 'montee' => 10);
$t0 = h('2026-12-28 07:00');

// Lecteur allumé : la musique part à l'heure, le volume va de 80 à 110 en 10 minutes, sans jamais dépasser
$r = jouer($base, $t0 - 120, $t0 + 700);
verifier('Lecteur allumé', array('-60 réveil de 07:00 préparé', '0 musique lancée', '603 volume final atteint'), $r['evt']);
verifier('Volume de départ puis final', array(80, 110), array(reset($r['volumes']), end($r['volumes'])));
verifier('Montée régulière', true, $r['volumes'] == array_unique($r['volumes']) && max($r['volumes']) === 110);
verifier('Réveil noté comme fait', array('fait' => $t0), $r['etat']);
verifier('Mi-montée', true, abs(array_values(array_filter($r['volumes'], function ($t) { return $t <= 302; }, ARRAY_FILTER_USE_KEY))[count(array_filter($r['volumes'], function ($t) { return $t <= 302; }, ARRAY_FILTER_USE_KEY)) - 1] - 95) <= 1);

// Lecteur éteint : allumé une minute avant ; trop lent : la musique part dès qu'il est prêt
$r = jouer($base, $t0 - 120, $t0 + 30, array('allume' => false, 'demarrage' => 25));
verifier('Allumage puis musique à l\'heure', array('-60 réveil de 07:00 préparé', '-60 allumer', '1 musique lancée'), $r['evt']);
$r = jouer($base, $t0 - 120, $t0 + 60, array('allume' => false, 'demarrage' => 75));
verifier('Démarrage lent : demandes répétées, 8 s de répit', array('-60 réveil de 07:00 préparé', '-60 allumer', '-30 allumer', '0 allumer', '24 musique lancée'), $r['evt']);
$r = jouer($base, $t0 - 120, $t0 + 700, array('allume' => false));
verifier('Lecteur muet : abandon après 10 min', array('601 abandonné : le lecteur n\'a pas répondu à temps', array('fait' => $t0)), array(end($r['evt']), $r['etat']));

// Scénario : avant (délai compris), après (depuis la musique), après sans musique, délai plus long que l'allumage
$s = $base + array('scenario' => 7);
verifier('Scénario 90 s avant', array('-90 réveil de 07:00 préparé', '-90 scenario', '0 musique lancée'), jouer(array('quand' => 'avant', 'delai' => 90) + $s, $t0 - 300, $t0 + 60)['evt']);
// Délai 0 : le scénario part à l'heure, avec la musique
verifier('Scénario avant, délai 0', array('-60 réveil de 07:00 préparé', '0 scenario', '0 musique lancée'), jouer(array('quand' => 'avant', 'delai' => 0) + $s, $t0 - 300, $t0 + 60)['evt']);
verifier('Scénario après, délai 0', array('-60 réveil de 07:00 préparé', '0 musique lancée', '4 scenario'), jouer(array('quand' => 'apres', 'delai' => 0) + $s, $t0 - 300, $t0 + 200)['evt']);
verifier('Scénario 60 s après', array('-60 réveil de 07:00 préparé', '0 musique lancée', '63 scenario'), jouer(array('quand' => 'apres', 'delai' => 60) + $s, $t0 - 300, $t0 + 200)['evt']);
verifier('Scénario après la fin de la montée', array('63 volume final atteint', '93 scenario'), array_slice(jouer(array('quand' => 'apres', 'delai' => 90, 'montee' => 1) + $s, $t0 - 300, $t0 + 400)['evt'], 2));
verifier('Scénario après, lecteur muet', array('601 abandonné : le lecteur n\'a pas répondu à temps', '601 scenario'), array_slice(jouer(array('quand' => 'apres', 'delai' => 90) + $s, $t0 - 300, $t0 + 700, array('allume' => false))['evt'], -2));
verifier('Scénario lancé une seule fois', 1, count(preg_grep('/scenario/', jouer(array('quand' => 'avant', 'delai' => 90) + $s, $t0 - 1000, $t0 + 900)['evt'])));

// Musique déjà en cours : rien n'est lancé, ni musique, ni volume, ni scénario ; muet, en pause ou arrêtée avant l'heure, le réveil sonne
$rien = 'rien à lancer : une musique joue déjà';
$r = jouer($base, $t0 - 120, $t0 + 700, array('statut' => 'Lecture'));
verifier('Musique en cours', array(array('-60 réveil de 07:00 préparé', '0 ' . $rien), array(), 150, array('fait' => $t0)), array($r['evt'], $r['volumes'], $r['lecteur']['volumeBrut'], $r['etat']));
foreach (array('avant' => '-90 ', 'apres' => '0 ') as $quand => $quandDit) {
	$r = jouer(array('quand' => $quand, 'delai' => 90) + $s, $t0 - 300, $t0 + 700, array('statut' => 'Lecture'));
	verifier('Musique en cours, aucun scénario ' . $quand, 0, count(preg_grep('/scenario/', $r['evt'])));
	verifier('Musique en cours, scénario ' . $quand, array(array($quandDit . $rien), array(), array('fait' => $t0)), array(array_slice($r['evt'], -1), $r['volumes'], $r['etat']));
}
verifier('Musique arrêtée juste avant l\'heure : le réveil sonne', '0 musique lancée', jouer($base, $t0 - 120, $t0 + 30, array('statut' => 'Lecture', 'faire' => array(-10 => function (&$l) { $l['statut'] = 'Arrêt'; })))['evt'][1] ?? '');
verifier('Musique au son coupé : le réveil sonne', '0 musique lancée', jouer($base, $t0 - 120, $t0 + 30, array('statut' => 'Lecture', 'faire' => array(-100 => function (&$l) { $l['muet'] = true; })))['evt'][1] ?? '');
verifier('Musique lancée après le scénario : gardée', array('-90 scenario', '0 ' . $rien), array_slice(jouer(array('quand' => 'avant', 'delai' => 90) + $s, $t0 - 300, $t0 + 60, array('faire' => array(-20 => function (&$l) { $l['statut'] = 'Lecture'; })))['evt'], 1));
verifier('Allumé par le réveil, reprend seul sa lecture : le réveil sonne', '1 musique lancée', jouer($base, $t0 - 120, $t0 + 30, array('statut' => 'Lecture', 'allume' => false, 'demarrage' => 25))['evt'][2] ?? '');
verifier('Essai pendant une musique', '-5000 musique lancée', jouer(array('actif' => 0) + $base, $t0 - 5000, $t0 - 4990, array('statut' => 'Lecture', 'faire' => array(-5000 => function (&$l, &$c, &$d) { $d = 'essai'; })))['evt'][1] ?? '');
$releve = array('statut' => 'Lecture', 'volumeBrut' => 150, 'volumeMax' => 200, 'muet' => false);
verifier('Relevé plus frais que la tuile', array(array('fait' => $t0), 0, null), array_values(array_intersect_key(eversoloReveil::jouer(eversoloReveil::normaliser($base), array('phase' => 'arme', 't' => $t0, 'essai' => false, 'cree' => 1, 'scenario' => false, 'allumages' => 0, 'allumeA' => 0, 'fait' => 0), $releve, $t0), array('etat' => 1, 'lancer' => 1, 'volume' => 1))));

// Musique qui ne part pas : trois essais, puis fin
$r = jouer($base, $t0 - 60, $t0 + 60, array('refus' => 1));
verifier('Deuxième essai', array('0 musique lancée', '12 la musique ne démarre pas, nouvel essai'), array_slice($r['evt'], 1));
$r = jouer($base, $t0 - 60, $t0 + 120, array('refus' => 9));
verifier('Trois essais au plus', array('36 la musique n\'a pas démarré après 3 essais', array('fait' => $t0)), array(end($r['evt']), $r['etat']));

// L'utilisateur garde la main : volume touché, pause, réveil coupé, bouton Arrêter
$touche = function ($f) use ($base, $t0) { $r = jouer($base, $t0 - 60, $t0 + 700, array('faire' => array(200 => $f))); return array(end($r['evt']), $r['lecteur']['volumeBrut']); };
verifier('Volume baissé à la main', array('201 montée arrêtée : volume changé par l\'utilisateur', 60), $touche(function (&$l) { $l['volumeBrut'] = 60; }));
verifier('Pause', '201 montée arrêtée : pause ou son coupé', $touche(function (&$l) { $l['statut'] = 'Pause'; })[0]);
verifier('Réveil coupé pendant la sonnerie', '200 coupé pendant la sonnerie', $touche(function (&$l, &$c) { $c['actif'] = false; })[0]);
verifier('Arrêter', '200 arrêté à la demande', $touche(function (&$l, &$c, &$d) { $d = 'arret'; })[0]);
verifier('Lecteur éteint en pleine montée', '200 montée arrêtée : le lecteur ne répond plus', $touche(function (&$l) { $l['allume'] = false; })[0]);

// Réglages changés : une heure déjà passée attend le lendemain ; un changement juste avant ne relance pas le scénario
verifier('Heure passée d\'une minute', array(), jouer(array('modifie' => $t0 + 60) + $base, $t0 + 60, $t0 + 700)['evt']);
$r = jouer(array('quand' => 'avant', 'delai' => 90) + $s, $t0 - 400, $t0 + 30, array('faire' => array(-50 => function (&$l, &$c) use ($t0) { $c['final'] = 60.0; $c['modifie'] = $t0 - 50; })));
verifier('Changement après le scénario', array('-90 réveil de 07:00 préparé', '-90 scenario', '0 musique lancée'), $r['evt']);
$r = jouer($base, $t0 - 100, $t0 + 400, array('faire' => array(-30 => function (&$l, &$c) use ($t0) { $c['heure'] = 425; $c['modifie'] = $t0 - 30; })));
verifier('Heure repoussée de 5 minutes', array('-60 réveil de 07:00 préparé', '240 réveil de 07:05 préparé', '300 musique lancée'), $r['evt']);
verifier('Démon relancé 3 min après l\'heure', '180 musique lancée', jouer($base, $t0 + 180, $t0 + 200)['evt'][1] ?? '');

// Essai : tout de suite, montée d'une minute, même réveil coupé ; le vrai réveil reste prévu
$r = jouer(array('actif' => 0, 'quand' => 'avant', 'delai' => 90) + $s, $t0 - 5000, $t0 - 4900, array('faire' => array(-5000 => function (&$l, &$c, &$d) { $d = 'essai'; })));
verifier('Essai', array('-5000 essai demandé', '-5000 scenario', '-5000 musique lancée', '-4937 volume final atteint'), $r['evt']);
verifier('Essai oublié ensuite', array('fait' => 0), $r['etat']);

// Option de l'équipement : désactivée, le réveil ne sonne pas et garde ses réglages ; réactivée, il attend la prochaine sonnerie
$e = new eversolo();
$e->c = array('ip' => '', 'affichage' => 'studio', 'reveil' => array('actif' => true, 'heure' => 420, 'jours' => array(1, 2, 3, 4, 5, 6, 7), 'modifie' => 10));
$refus = function ($f) { try { $f(); return ''; } catch (Exception $x) { return $x->getMessage(); } };
$e->preSave();
verifier('Option désactivée par défaut', array(false, false, true), array($e->reveilActive(), $e->reveilConfig()['actif'], $e->c['reveil']['actif']));
verifier('Désactivée : aucun réglage accepté', 'Le réveil progressif est désactivé dans l\'équipement', $refus(function () use ($e) { $e->reveilEcrire('heure', '430'); }));
cache::$v['eversolo::reveil::5'] = array('phase' => 'montee', 't' => 1000, 'debut' => 1000, 'fait' => 0, 'essai' => false);
$e->etapeReveil(1100);
verifier('Désactivée pendant la sonnerie : tout s\'arrête', array('fait' => 1000), cache::$v['eversolo::reveil::5']);
$e->c['reveilProgressif'] = 'oui'; $avant = time(); $e->preSave(); $apres = $e->c['reveil'];
verifier('Réactivée : réglages retrouvés, sonnerie passée oubliée', array(true, 420, true), array($e->reveilConfig()['actif'], $e->reveilConfig()['heure'], $apres['modifie'] >= $avant));
$e->c['reveil']['modifie'] = 10; $e->preSave();
verifier('Sauvegarde ordinaire : rien ne change', 10, $e->c['reveil']['modifie']);

// « Standard Jeedom » : réveil, fondu, recopie et paroles de secours inactifs, choix gardés ; ils reviennent avec un template, sans rattraper une sonnerie passée
$e->c = array_merge($e->c, array('fonduEtat' => 'actif', 'recopieEcran' => 'oui', 'parolesLrclib' => 'oui'));
$actifs = function () use ($e) { return array($e->reveilActive(), $e->reveilConfig()['actif'], $e->fonduActif(), $e->recopieActive(), $e->lrclibActif()); };
$choix = function () use ($e) { return array($e->c['reveilProgressif'], $e->c['reveil']['actif'], $e->c['fonduEtat'], $e->c['fondu'], $e->c['recopieEcran'], $e->c['parolesLrclib']); };
$e->preSave(); $gardes = $choix();
verifier('Template : fonctions actives', array(true, true, true, true, true), $actifs());
foreach (array('nuit', 'template') as $a) { $e->c['affichage'] = $a; verifier('Affichage ' . $a . ' : fonctions actives', array(true, true, true, true, true), $actifs()); }
$e->c['affichage'] = 'standard'; $e->preSave();
verifier('Standard Jeedom : fonctions inactives', array(false, false, false, false, false), $actifs());
verifier('Standard Jeedom : choix gardés', $gardes, $choix());
$e->c['reveil']['modifie'] = 10; $avant = time(); $e->c['affichage'] = 'template'; $e->preSave();
verifier('Retour au template : tout revient, sonnerie passée oubliée', array(array(true, true, true, true, true), $gardes, true), array($actifs(), $choix(), $e->c['reveil']['modifie'] >= $avant));

// Commandes « Activer » et « Couper » du fondu et du réveil, avec un template puis avec « Standard Jeedom »
$etat = function () use ($e) { return array($e->fonduActif(), $e->reveilConfig()['actif'], $e->infos['fondu_actif'], $e->infos['reveil_actif'], $e->infos['reveil_heure']); };
$e->c['fonduMode'] = 'fin';
foreach (array('fondu_couper' => array(false, true, 0, 1, '07:00'), 'reveil_couper' => array(false, false, 0, 0, ''), 'fondu_activer' => array(true, false, 1, 0, ''), 'reveil_activer' => array(true, true, 1, 1, '07:00')) as $commande => $voulu) {
	$e->optionCommande($commande);
	verifier('Template, commande ' . $commande, $voulu, $etat());
}
verifier('Type de fondu, heure et jours gardés', array('fin', '1', '0', 420, array(1, 2, 3, 4, 5, 6, 7)), array($e->c['fonduMode'], $e->c['fonduFin'], $e->c['fonduDebut'], $e->c['reveil']['heure'], $e->c['reveil']['jours']));
$e->c['reveil']['modifie'] = 10; $e->optionCommande('reveil_activer');
verifier('Réveil déjà actif : la sonnerie en préparation n\'est pas remise au lendemain', 10, $e->c['reveil']['modifie']);
$e->c['affichage'] = 'standard'; $e->preSave(); $e->noterOptions();
verifier('Passage en Standard Jeedom : les deux coupés', array(false, false, 0, 0, ''), $etat());
$avant = time(); $e->optionCommande('fondu_activer'); $e->optionCommande('reveil_activer');
verifier('Standard Jeedom : remis en marche par commande, sans changer d\'affichage', array(array(true, true, 1, 1, '07:00'), 'standard', true), array($etat(), $e->c['affichage'], $e->c['reveil']['modifie'] >= $avant));
$e->c['reveil']['modifie'] = 10; $e->preSave();
verifier('Standard Jeedom, page sauvegardée : ils restent en marche', array(array(true, true, 1, 1, '07:00'), 10), array($etat(), $e->c['reveil']['modifie']));
verifier('Standard Jeedom : recopie et paroles de secours toujours inactives', array(false, false), array($e->recopieActive(), $e->lrclibActif()));
cache::$v['eversolo::reveil::5'] = array('phase' => 'montee', 't' => 1000, 'debut' => 1000, 'fait' => 0, 'essai' => false);
$e->optionCommande('fondu_couper'); $e->optionCommande('reveil_couper'); $e->etapeReveil(1100);
verifier('Standard Jeedom : coupés par commande, la sonnerie en cours s\'arrête', array(array(false, false, 0, 0, ''), array('fait' => 1000)), array($etat(), cache::$v['eversolo::reveil::5']));
$e->optionCommande('fondu_activer'); $e->optionCommande('reveil_activer');
foreach (array('studio', 'standard') as $a) { $e->c['affichage'] = $a; $e->preSave(); $e->noterOptions(); }
verifier('Template puis retour en Standard Jeedom : de nouveau coupés', array(false, false, 0, 0, ''), $etat());
$e = new eversolo(); $e->c = array('ip' => '', 'affichage' => 'studio'); $e->preSave();
$message = 'Réveil jamais réglé : avec un template, choisissez d\'abord l\'heure et les jours dans « Réglages avancés », onglet « Réveil »';
verifier('Réveil jamais réglé : refusé, rien n\'est changé', array($message, 'non', false), array($refus(function () use ($e) { $e->optionCommande('reveil_activer'); }), $e->getConfiguration('reveilProgressif', 'non'), isset($e->c['reveil'])));
$e->optionCommande('reveil_couper'); $e->optionCommande('fondu_couper');
verifier('Couper ce qui n\'a jamais servi : ni réglage créé, ni icône du fondu', array(false, 'cache', 0, 0), array(isset($e->c['reveil']), $e->etatFondu(), $e->infos['reveil_actif'], $e->infos['fondu_actif']));
$e->optionCommande('fondu_activer');
verifier('Fondu jamais réglé : activé, aux deux moments', array(true, 'les2', '1', '1'), array($e->fonduActif(), $e->c['fonduMode'], $e->c['fonduFin'], $e->c['fonduDebut']));
$e->c['reveil'] = array('actif' => true, 'jours' => array());
verifier('Réveil sans aucun jour : refusé', $message, $refus(function () use ($e) { $e->optionCommande('reveil_activer'); }));
// Les 6 commandes du catalogue : masquées, chaque action liée à son état et connue de l'équipement ; aucune demande au lecteur
$cat = array(); foreach (json_decode(file_get_contents(__DIR__ . '/../core/config/commands.json'), true)['commandes'] as $x) { $cat[$x['logicalId']] = $x; }
foreach (array('fondu', 'reveil') as $cle) {
	verifier('Catalogue ' . $cle, array('binary', false, false, false, $cle . '_actif', $cle . '_actif'), array($cat[$cle . '_actif']['subType'], $cat[$cle . '_actif']['visible'], $cat[$cle . '_activer']['visible'], $cat[$cle . '_couper']['visible'], $cat[$cle . '_activer']['valeur'], $cat[$cle . '_couper']['valeur']));
}

// Exécution par Jeedom : la commande change l'option sans verrou ni demande au lecteur (getApi et fichierVerrou absents : toute demande lèverait une erreur)
class CommandeOption extends eversoloCmd { public $l; public $eq; public function getType() { return 'action'; } public function getLogicalId() { return $this->l; } public function getEqLogic() { return $this->eq; } }
class EquipementSansLecteur extends eversolo { public function getApi($delaiTotal = 3) { throw new Exception('lecteur interrogé'); } public function fichierVerrou() { throw new Exception('verrou pris'); } }
$k = new CommandeOption(); $k->eq = new EquipementSansLecteur(); $k->eq->c = array('affichage' => 'standard', 'reveil' => array('actif' => false, 'heure' => 390, 'jours' => array(1, 2, 3, 4, 5, 6, 7)));
$suivi = array();
foreach (array('fondu_activer', 'reveil_activer', 'fondu_couper', 'reveil_couper') as $l) { $k->l = $l; $k->execute(); $suivi[] = array($k->eq->infos['fondu_actif'], $k->eq->infos['reveil_heure']); }
verifier('Exécution des 4 commandes, lecteur éteint, Standard Jeedom', array(array(1, ''), array(1, '06:30'), array(0, '06:30'), array(0, '')), $suivi);

// Pas du volume par commande : avec un template, l'unité affichée ; avec « Standard Jeedom », dB et %, sans toucher à l'affichage choisi
$k->l = 'volume_pas_choisir'; $k->eq = $e = new EquipementSansLecteur(); $e->c = array('affichage' => 'template', 'uniteVolume' => 'db', 'pasVolumeDb' => '1', 'pasVolumePourcent' => '2');
$pas = function ($choix) use ($k, $e, $refus) { $m = $refus(function () use ($k, $choix) { $k->execute(array('select' => $choix)); }); return $m !== '' ? 'refus' : array($e->infos['volume_pas'], $e->pasVolume(), $e->unitePas(), $e->c['uniteVolume']); };
verifier('Pas proposés avec un template en dB', array('0,5 dB', '1 dB', '2 dB', '3 dB', '4 dB', '5 dB'), $e->pasProposes());
verifier('Template : pas choisi, écrit avec une virgule, un point ou sans unité', array(array('0,5 dB', 0.5, 'db', 'db'), array('0,5 dB', 0.5, 'db', 'db'), array('3 dB', 3.0, 'db', 'db')), array($pas('0,5 dB'), $pas('0.5'), $pas('3')));
verifier('Template : pas inconnu, dans l\'autre unité ou vide : refusé, rien n\'est changé', array('refus', 'refus', 'refus', '3', '2'), array($pas('7 dB'), $pas('2 %'), $pas(''), $e->c['pasVolumeDb'], $e->c['pasVolumePourcent']));
$e->c['affichage'] = 'standard';
verifier('Standard Jeedom : 11 pas proposés, en dB et en %', array(11, '5 dB', '1 %'), array(count($e->pasProposes()), $e->pasProposes()[5], $e->pasProposes()[6]));
verifier('Standard Jeedom : pas en %, puis un nombre seul ; l\'affichage en dB est gardé', array(array('4 %', 4.0, 'pourcent', 'db'), array('5 %', 5.0, 'pourcent', 'db')), array($pas('4 %'), $pas('5')));
$e->c['affichage'] = 'template'; $e->noterOptions();
verifier('Retour au template : pas de l\'unité affichée', array('3 dB', 3.0), array($e->infos['volume_pas'], $e->pasVolume()));
verifier('Catalogue : pas du volume', array('string', false, 'select', false, 'volume_pas'), array($cat['volume_pas']['subType'], $cat['volume_pas']['visible'], $cat['volume_pas_choisir']['subType'], $cat['volume_pas_choisir']['visible'], $cat['volume_pas_choisir']['valeur']));

// Plein écran de la tuile, choix de l'équipement : défauts, choix gardés, valeur inconnue remise au défaut
foreach (array(array(null, null, 'cacher', 'garder'), array('garder', 'quitter', 'garder', 'quitter'), array('mobile', 'garder', 'mobile', 'garder'), array('x', '1', 'cacher', 'garder')) as $cas) {
	$e = new eversolo();
	$e->c = array_filter(array('ip' => '', 'barresNavigateur' => $cas[0], 'pleinEcranPivote' => $cas[1]), 'is_string');
	$e->preSave();
	$lus = array();
	foreach (eversolo::CHOIX_PLEIN_ECRAN as $cle => $choix) { $lus[] = $e->getConfiguration($cle, $choix[0]); }
	verifier('Plein écran, choix ' . json_encode(array($cas[0], $cas[1])), array($cas[2], $cas[3]), $lus);
}

// Info-bulles au doigt : désactivées par défaut, choix gardé
foreach (array(array(null, false), array('0', false), array('1', true), array('x', false)) as $cas) {
	$e = new eversolo();
	$e->c = array('ip' => '') + ($cas[0] === null ? array() : array('infobullesDoigt' => $cas[0]));
	$e->preSave();
	verifier('Info-bulles au doigt, choix ' . json_encode($cas[0]), array($cas[1], $cas[1] ? '1' : '0'), array($e->optionOui('infobullesDoigt', 0), $e->c['infobullesDoigt']));
}

// Recopie de l'écran hors du réseau local, d'après les adresses vues par le serveur (adresses de documentation)
foreach (array('192.168.1.20' => false, '10.8.0.2' => false, '172.20.0.3' => false, '127.0.0.1' => false, '100.101.5.6' => false, '8.8.4.4' => true, '::ffff:8.8.4.4' => true, '::ffff:192.168.1.4' => false, '2001:db8::1' => false, '' => false) as $ip => $voulu) {
	verifier('Navigateur à distance : ' . ($ip === '' ? 'adresse absente' : $ip), $voulu, eversolo::navigateurDistant(array('REMOTE_ADDR' => $ip)));
}
verifier('Navigateur à distance, derrière un relais', true, eversolo::navigateurDistant(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '8.8.4.4, 10.0.0.1')));

echo "$ok réussis, $ko échec(s)\n";
exit($ko > 0 ? 1 : 0);
