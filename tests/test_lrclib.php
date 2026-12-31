<?php
// Tests sans Jeedom : php tests/test_lrclib.php (avec le simulateur lancé sur 127.0.0.1:9529)
// Paroles de secours LRCLIB (cache commun, mise en forme, nettoyage), sans réseau.

$racine = sys_get_temp_dir() . '/evs-jeedom-026-' . getmypid();
@mkdir($racine . '/core/php', 0777, true);
@mkdir($racine . '/plugins/eversolo', 0777, true);
file_put_contents($racine . '/core/php/core.inc.php', '<?php
// Substituts minimaux de Jeedom pour les tests
if (!function_exists("__")) { function __($t, $f = "") { return $t; } }
class eqLogic { public static $liste = array(); public static $conf = array(); public static function byType($t) { return self::$liste; } public function getConfiguration($k, $d = "") { return isset(self::$conf[$k]) ? self::$conf[$k] : $d; } public function getCmd($t = null, $l = null) { return null; } public function getId() { return 7; } public function getCache($k, $d = null) { return $d; } }
class cmd {}
class log { public static $lignes = array(); public static function add($a, $b, $c = "") { self::$lignes[] = $c; } }
class config { public static $v = array(); public static function byKey($k, $p = "core", $d = "") { return isset(self::$v[$k]) ? self::$v[$k] : $d; } public static function save($k, $v, $p = "core") { self::$v[$k] = $v; } }
class cacheValeur { public $v; public function __construct($v) { $this->v = $v; } public function getValue($d = null) { return $this->v === null ? $d : $this->v; } }
class cache { public static $v = array(); public static function byKey($k) { return new cacheValeur(isset(self::$v[$k]) ? self::$v[$k] : null); } public static function set($k, $v, $d = 0) { self::$v[$k] = $v; } }
');
exec('cp -r ' . escapeshellarg(realpath(__DIR__ . '/../core')) . ' ' . escapeshellarg(realpath(__DIR__ . '/../desktop')) . ' ' . escapeshellarg($racine . '/plugins/eversolo/'));
require_once $racine . '/plugins/eversolo/core/class/eversolo.class.php';

$echecs = 0;
/** Compare strictement attendu et obtenu, affiche OK/ECHEC et compte les échecs */
function verifier($libelle, $attendu, $obtenu) {
	global $echecs;
	if ($attendu === $obtenu) {
		echo "OK    $libelle\n";
		return;
	}
	$echecs++;
	echo "ECHEC $libelle : attendu " . json_encode($attendu) . ", obtenu " . json_encode($obtenu) . "\n";
}

$dir = $racine . '/cache-paroles';
eversoloParoles::$dossierTest = $dir;

// Clé : insensible à la casse et aux espaces, durée arrondie à 2 s
verifier('clé stable', eversoloParoles::cle('Pink Floyd', 'Time', 413), eversoloParoles::cle(' pink  floyd ', 'TIME', 412));
verifier('clé selon le titre', true, eversoloParoles::cle('A', 'B', 100) !== eversoloParoles::cle('A', 'C', 100));

// Mise en forme des réponses LRCLIB
verifier('instrumental', 'instrumental', eversoloParoles::resultat(array('instrumental' => true))['etat']);
verifier('vide = absent', 'absent', eversoloParoles::resultat(array('syncedLyrics' => '', 'plainLyrics' => ''))['etat']);
$r = eversoloParoles::resultat(array('syncedLyrics' => "[00:01.00]un\n[00:02.50]deux", 'plainLyrics' => "un\ndeux"));
verifier('trouvé', 'trouve', $r['etat']);
verifier('analyse LRC', array(array(1000, 'un'), array(2500, 'deux')), eversoloApi::analyserLrc($r['lrc']));

// Cache : lu sans réseau, périmé ignoré, absent gardé moins longtemps
@mkdir($dir, 0775, true);
$cle = eversoloParoles::cle('Artiste', 'Titre', 200);
file_put_contents($dir . '/' . $cle . '.json', json_encode(array('t' => time(), 'etat' => 'trouve', 'lrc' => '[00:01.00]salut', 'texte' => 'salut')));
$l = eversoloParoles::lire('Artiste', 'Titre', 'Album', 200);
verifier('lecture du cache', array('trouve', '[00:01.00]salut', true), array($l['etat'], $l['lrc'], $l['cache']));
verifier('sans titre = absent, sans appel', 'absent', eversoloParoles::lire('', 'Titre', '', 200)['etat']);

$vieux = eversoloParoles::cle('Vieux', 'Titre', 100);
file_put_contents($dir . '/' . $vieux . '.json', json_encode(array('t' => time() - 8000000, 'etat' => 'trouve', 'lrc' => '', 'texte' => 'x')));
touch($dir . '/' . $vieux . '.json', time() - 8000000);
$absent = eversoloParoles::cle('Rien', 'Titre', 100);
file_put_contents($dir . '/' . $absent . '.json', json_encode(array('t' => time() - 700000, 'etat' => 'absent', 'lrc' => '', 'texte' => '')));
touch($dir . '/' . $absent . '.json', time() - 700000);
verifier('nettoyage : supprime le périmé et l\'absent ancien', 2, eversoloParoles::nettoyer());
verifier('nettoyage : garde le récent', true, is_file($dir . '/' . $cle . '.json'));

// Cœur des favoris : état lu dans getState (fichier de la bibliothèque : id > 0, type 1, favor booléen, sans sourceType)
$api = new eversoloApi('127.0.0.1', 9529);
$base = json_decode(file_get_contents(__DIR__ . '/fixtures/getState_interne.json'), true);
$base['playingMusic'] = array('id' => 31277, 'type' => 1, 'favor' => false, 'title' => 'Titre', 'artist' => 'A', 'album' => 'B');
verifier('NAS non favori', false, $api->normaliserEtat($base)['favoriBiblio']);
$base['playingMusic']['favor'] = true;
verifier('NAS favori', true, $api->normaliserEtat($base)['favoriBiblio']);
$base['playingMusic']['sourceType'] = 31;
verifier('Apple Music : pas de favori de bibliothèque', null, $api->normaliserEtat($base)['favoriBiblio']);
unset($base['playingMusic']['sourceType'], $base['playingMusic']['favor']);
verifier('sans champ favor : inconnu', null, $api->normaliserEtat($base)['favoriBiblio']);

// Entrées affichées : lecture (liste complète + hideInputTag), écriture editInputSource, relecture ; le lecteur interne reste fixe (simulateur sur 127.0.0.1:9529)
@unlink(sys_get_temp_dir() . '/evs-sim-masques.json');
$api = new eversoloApi('127.0.0.1', 9529, 2);
$liste = eversoloReglages::entreesAffichees($api);
verifier('11 entrées lues', 11, count($liste));
verifier('Optique 2 masquée au départ', false, array_values(array_filter($liste, function ($e) { return $e['tag'] === 'SPDIF1'; }))[0]['affichee']);
verifier('lecteur interne fixe', true, $liste[0]['fixe']);
$r = eversoloReglages::ecrire($api, 'src:SPDIF1', 'on');
verifier('affichage d\'Optique 2', array(true, true), array($r['ok'], $r['reel']['etat']));
$r = eversoloReglages::ecrire($api, 'src:USB', 'off');
verifier('masquage d\'USB-B', array(true, false), array($r['ok'], $r['reel']['etat']));
$err = '';
try { eversoloReglages::ecrire($api, 'src:XMOS', 'off'); } catch (Exception $e) { $err = $e->getMessage(); }
verifier('lecteur interne jamais masqué', 'Entrée non modifiable : XMOS', $err);
$err = '';
try { eversoloReglages::ecrire($api, 'src:INCONNUE', 'off'); } catch (Exception $e) { $err = $e->getMessage(); }
verifier('entrée inconnue refusée', 'Entrée absente du lecteur : INCONNUE', $err);
$err = '';
try { $api->afficherEntree('BT;rm', false); } catch (Exception $e) { $err = $e->getMessage(); }
verifier('tag invalide refusé', 'Entrée invalide', $err);
$lu = eversoloReglages::lire($api);
$titres = array_column($lu['onglets']['entrees']['sections'], 'titre');
verifier('section dans l\'onglet Entrées', true, in_array('Entrées affichées dans les listes du lecteur', $titres, true));
@unlink(sys_get_temp_dir() . '/evs-sim-masques.json');


// Édition des profils : liste blanche, validation, sauvegarde, niveaux (simulateur 127.0.0.1:9529)
@unlink(sys_get_temp_dir() . '/evs-sim-profils.json');
eversoloReglages::$dossierSauvegardes = $racine . '/sauvegardes';
$api = new eversoloApi('127.0.0.1', 9529, 2);
verifier('adresse addDSPConfig autorisée', true, eversoloReglages::cheminProfilEcritureAutorise('/ZidooMusicControl/v2/addDSPConfig'));
verifier('deleteDSPConfig autorisée (niveau 2 seulement)', true, eversoloReglages::cheminProfilEcritureAutorise('/ZidooMusicControl/v2/deleteDSPConfig'));
verifier('saveDSPConfig autorisée (profil complet)', true, eversoloReglages::cheminProfilEcritureAutorise('/ZidooMusicControl/v2/saveDSPConfig'));
verifier('factoryReset hors liste', false, eversoloReglages::cheminProfilEcritureAutorise('/ZidooMusicControl/v2/factoryReset'));
verifier('resetDSP hors liste', false, eversoloReglages::cheminProfilEcritureAutorise('/ZidooMusicControl/v2/resetDSP'));
verifier('nom valide', 'Salon 2', eversoloReglages::nomProfilValide('  Salon 2 '));
verifier('nom avec & refusé', '', eversoloReglages::nomProfilValide('a&b'));
verifier('nom trop long refusé', '', eversoloReglages::nomProfilValide(str_repeat('a', 25)));
$r = eversoloReglages::profilEcrire($api, 'ajouter', false, 0, 'Test A');
verifier('ajout d\'un profil égaliseur', array(true, true), array($r['ok'], in_array('Test A', $r['profils'], true)));
$idA = array_search('Test A', $r['profils'], true);
$err = '';
try { eversoloReglages::profilEcrire($api, 'ajouter', false, 0, 'test a'); } catch (Exception $e) { $err = $e->getMessage(); }
verifier('doublon refusé', 'Un profil porte déjà ce nom.', $err);
$r = eversoloReglages::profilEcrire($api, 'renommer', false, $idA, 'Test B');
verifier('renommage relu', array(true, 'Test B'), array($r['ok'], $r['profils'][$idA]));
verifier('sauvegarde avant renommage', true, $r['sauvegarde'] !== '' && is_file($racine . '/sauvegardes/' . $r['sauvegarde']));
$r = eversoloReglages::profilEcrire($api, 'preset', false, $idA, '', 5);
verifier('préréglage Jazz appliqué', true, $r['ok']);
$err = '';
try { eversoloReglages::profilEcrire($api, 'preset', false, $idA, '', 99); } catch (Exception $e) { $err = $e->getMessage(); }
verifier('préréglage inconnu refusé', 'Préréglage inconnu.', $err);
$err = '';
try { eversoloReglages::profilEcrire($api, 'renommer', false, 9999, 'X'); } catch (Exception $e) { $err = $e->getMessage(); }
verifier('profil inconnu refusé', true, strpos($err, 'Profil inconnu du lecteur') === 0);
$err = '';
try { eversoloReglages::profilEcrire($api, 'supprimer', false, $idA, '', 0, 'Test B', 1); } catch (Exception $e) { $err = $e->getMessage(); }
verifier('suppression refusée au niveau 1', true, strpos($err, 'La suppression') === 0);
$err = '';
try { eversoloReglages::profilEcrire($api, 'supprimer', false, $idA, '', 0, 'autre', 2); } catch (Exception $e) { $err = $e->getMessage(); }
verifier('suppression : nom retapé exigé', true, strpos($err, 'Confirmation') === 0);
$r = eversoloReglages::profilEcrire($api, 'supprimer', false, $idA, '', 0, 'Test B', 2);
verifier('suppression confirmée', array(true, false), array($r['ok'], isset($r['profils'][$idA])));
// 40 sauvegardes au plus, les plus anciennes effacées d'abord : un profil DSP ne perd pas la sienne quand il y en a beaucoup d'égaliseur
$dossierSauv = $racine . '/sauvegardes/'; $anciennes = array();
for ($i = 0; $i < 45; $i++) { $anciennes[] = $dossierSauv . 'profil-eq-4-202601' . sprintf('%02d', 1 + $i % 28) . '-1200' . sprintf('%02d', $i) . '-000.json'; file_put_contents(end($anciennes), '{}'); }
$r = eversoloReglages::profilEcrire($api, 'preset', true, 1, '', 0); $reste = glob($dossierSauv . 'profil-*.json');
verifier('sauvegardes : la nouvelle reste, 40 en tout, les plus anciennes effacées', array(true, 40, false, true), array(is_file($dossierSauv . $r['sauvegarde']), count($reste), is_file($anciennes[0]), is_file($anciennes[27])));
foreach ($anciennes as $f) { @unlink($f); }
// Le premier profil du lecteur (type 0, sans date de création) n'est jamais supprimé, même renommé
$refusOriginal = function ($dsp, $id, $nom) use ($api) { try { eversoloReglages::profilEcrire($api, 'supprimer', $dsp, $id, '', 0, $nom, 2); return 'supprimé'; } catch (Exception $e) { return $e->getMessage(); } };
eversoloReglages::profilEcrire($api, 'renommer', false, 2, 'Mon son');
verifier('premier profil, renommé ou non : suppression refusée (EQ, DSP)', array_fill(0, 2, 'Le premier profil du lecteur ne peut pas être supprimé, seulement renommé.'), array($refusOriginal(false, 2, 'Mon son'), $refusOriginal(true, 1, 'Config 1')));
verifier('premier profil toujours là', true, isset(eversoloReglages::profilEcrire($api, 'renommer', false, 2, 'Config 1')['profils'][2]));
verifier('aucune suppression envoyée au lecteur pour lui', 0, preg_match('/deleteDSPConfig\?(.*&)?id=[12](&|$)/m', (string) file_get_contents(sys_get_temp_dir() . '/evs_sim_journal.txt')));
verifier('profil d\'origine : par type et date, par la date seule, par le numéro à défaut, liste vide', array(9, 7, 3, null), array(
	eversoloReglages::profilOriginal(array(array('id' => 4, 'type' => 1, 'createTime' => 1754832886034), array('id' => 9, 'type' => 0, 'createTime' => 0))),
	eversoloReglages::profilOriginal(array(array('id' => 5, 'createTime' => 1754832886034), array('id' => 7, 'createTime' => 0))),
	eversoloReglages::profilOriginal(array(array('id' => 8, 'name' => 'B'), array('id' => 3, 'name' => 'A'))), eversoloReglages::profilOriginal(array())));
$err = '';
try { eversoloReglages::profilEcrire($api, 'effacer', false, $idA); } catch (Exception $e) { $err = $e->getMessage(); }
verifier('action inconnue refusée', true, $err !== '');

// Réglage fin d'un profil : détail, gain global (dixièmes de dB), gain et Q des bandes, bornes, restauration
@unlink(sys_get_temp_dir() . '/evs_sim_journal.txt');
$d0 = eversoloReglages::profilDetail($api, false, 2);
verifier('détail : 10 bandes et 15 gains graphique', array(10, 15), array(count($d0['bandes']), count($d0['geq'])));
$r = eversoloReglages::profilModifier($api, false, 2, array('global' => 2.5, 'bandes' => array(1 => array('gain' => -2.5, 'q' => 3.83, 'type' => 5, 'fc' => 66.5)), 'geq' => array(3 => 1.5), 'balance' => -2, 'delaiG' => 250, 'delaiD' => 310, 'enableGeq' => !$d0['enableGeq']));
$d1 = eversoloReglages::profilDetail($api, false, 2);
verifier('gain global relu', 2.5, $d1['global']);
verifier('gain et Q de la bande 63 Hz relus', array(-2.5, 3.83), array($d1['bandes'][1][1], $d1['bandes'][1][2]));
verifier('type de filtre NOTCH (5) et fréquence relus', array(5, 66.5), array($d1['bandes'][1][3], $d1['bandes'][1][0]));
verifier('gain du graphique relu', 1.5, $d1['geq'][3][1]);
verifier('balance −2 dB relue', -2.0, $d1['balance']);
verifier('paramétrique non activé tout seul, graphique basculé à la demande', array($d0['enableEQ'], !$d0['enableGeq']), array($d1['enableEQ'], $d1['enableGeq']));
verifier('distances relues et appel changeDSPDelayValue', array(250, 310, 1, 1), array($d1['delaiG'], $d1['delaiD'], substr_count((string) @file_get_contents(sys_get_temp_dir() . '/evs_sim_journal.txt'), 'delai 0=250'), substr_count((string) @file_get_contents(sys_get_temp_dir() . '/evs_sim_journal.txt'), 'delai 1=310')));
$err = '';
try { eversoloReglages::profilModifier($api, false, 2, array('delaiG' => 1001)); } catch (Exception $e) { $err = $e->getMessage(); }
verifier('distance hors limites refusée', 'Valeur hors limites.', $err);
$err = '';
try { eversoloReglages::profilModifier($api, false, 2, array('balance' => 6.5)); } catch (Exception $e) { $err = $e->getMessage(); }
verifier('balance hors limites refusée', 'Valeur hors limites.', $err);
verifier('sauvegarde avant modification', true, $r['sauvegarde'] !== '' && is_file($racine . '/sauvegardes/' . $r['sauvegarde']));
$err = '';
try { eversoloReglages::profilModifier($api, false, 2, array('global' => 40)); } catch (Exception $e) { $err = $e->getMessage(); }
verifier('gain global hors limites refusé', 'Valeur hors limites.', $err);
$err = '';
try { eversoloReglages::profilModifier($api, false, 2, array('bandes' => array(99 => array('gain' => 1)))); } catch (Exception $e) { $err = $e->getMessage(); }
verifier('bande inconnue refusée', 'Bande inconnue.', $err);
$err = '';
try { eversoloReglages::profilModifier($api, false, 2, array('bandes' => array(0 => array('q' => 'abc')))); } catch (Exception $e) { $err = $e->getMessage(); }
verifier('Q non numérique refusé', 'Valeur hors limites.', $err);
$err = '';
try { eversoloReglages::profilModifier($api, false, 2, array('bandes' => array(0 => array('type' => 15)))); } catch (Exception $e) { $err = $e->getMessage(); }
verifier('type de filtre inconnu refusé', 'Type de filtre inconnu.', $err);
// Égaliseur graphique : −20 à +20 dB (capture)
eversoloReglages::profilModifier($api, false, 2, array('geq' => array(11 => 20, 0 => -20)));
$dg = eversoloReglages::profilDetail($api, false, 2)['geq'];
$err = '';
try { eversoloReglages::profilModifier($api, false, 2, array('geq' => array(3 => 20.1))); } catch (Exception $e) { $err = $e->getMessage(); }
verifier('graphique : +20 et −20 dB acceptés, au-delà refusé', array(20.0, -20.0, 'Valeur hors limites.'), array($dg[11][1], $dg[0][1], $err));
// 8 filtres dans un profil d'égaliseur (capture), 14 dans un profil DSP
$err = '';
try { eversoloReglages::profilModifier($api, false, 2, array('bandes' => array(0 => array('type' => 10)))); } catch (Exception $e) { $err = $e->getMessage(); }
verifier('égaliseur : filtre réservé au DSP refusé', 'Type de filtre inconnu.', $err);
$listeFiltres = function ($dsp, $id) use ($api) { $h = eversoloReglages::profilEditeurHtml(eversoloReglages::profilDetail($api, $dsp, $id)); preg_match('#data-evs-champ="type"[^>]*>(.*?)</select>#s', $h, $m); preg_match_all('/<option value="(\d+)"/', $m[1], $o); return array_map('intval', $o[1]); };
verifier('égaliseur : 8 filtres proposés', range(2, 9), $listeFiltres(false, 2));
verifier('DSP : 14 filtres proposés', range(1, 14), $listeFiltres(true, 1));
verifier('égaliseur : un filtre déjà posé hors liste reste montré', array(2, 3, 4, 5, 6, 7, 8, 9, 12), array_keys(eversoloReglages::filtresProposes(false, 12)));
eversoloReglages::profilRestaurer($api, false, 2, $r['sauvegarde']);
$d2 = eversoloReglages::profilDetail($api, false, 2);
verifier('restauration : gain global, bande et balance revenus', array($d0['global'], $d0['bandes'][1][1], $d0['balance'], $d0['delaiG']), array($d2['global'], $d2['bandes'][1][1], $d2['balance'], $d2['delaiG']));
$err = '';
try { eversoloReglages::profilRestaurer($api, false, 2, '../../etc/passwd'); } catch (Exception $e) { $err = $e->getMessage(); }
verifier('nom de sauvegarde invalide refusé', 'Sauvegarde invalide.', $err);
verifier('fenêtre d\'édition : curseurs', true, substr_count(eversoloReglages::profilEditeurHtml($d1), 'type="range"') === 1 + 30 + 15);
$hEd = eversoloReglages::profilEditeurHtml($d1, true);
verifier('fenêtre d\'édition : voyant vert, 4 boutons, Enregistrer, 4 info-bulles par bande', array(1, 1, 1, 1, 1, 1, true), array(substr_count($hEd, 'evs-reg-ed-oui'), substr_count($hEd, 'data-evs-ed="essayer"'), substr_count($hEd, 'data-evs-ed="garder"'), substr_count($hEd, 'data-evs-ed="revenir"'), substr_count($hEd, 'data-evs-ed="restaurer"'), substr_count($hEd, 'data-evs-ed="enregistrer"'), substr_count($hEd, 'class="evs-reg-i"') >= 6));
verifier('fenêtre d\'édition : voyant rouge, ou aucun', array(1, 0), array(substr_count(eversoloReglages::profilEditeurHtml($d1, false), 'evs-reg-ed-non'), substr_count(eversoloReglages::profilEditeurHtml($d1), 'evs-reg-ed-voyant')));
@unlink(sys_get_temp_dir() . '/evs-sim-profils.json');

// Choix du candidat LRCLIB : synchronisé à ±5 s (le plus proche), sinon texte seul sans synchro
$liste = array(
	array('duration' => 200, 'syncedLyrics' => '[00:01.00] a', 'plainLyrics' => 'a'),
	array('duration' => 213, 'syncedLyrics' => '[00:01.00] b', 'plainLyrics' => 'b'),
	array('duration' => 214, 'syncedLyrics' => '', 'plainLyrics' => 'c'),
);
$m = eversoloParoles::meilleur($liste, 212);
verifier('LRCLIB : candidat synchronisé le plus proche', 'b', $m['plainLyrics']);
$m = eversoloParoles::meilleur($liste, 300);
verifier('LRCLIB : autre version = texte seul, sans synchro', array('', true), array($m['syncedLyrics'], $m['plainLyrics'] !== ''));
verifier('LRCLIB : liste vide', null, eversoloParoles::meilleur(array(), 100));
verifier('LRCLIB : instrumental ignoré', null, eversoloParoles::meilleur(array(array('instrumental' => true, 'duration' => 100)), 100));
// Durée inconnue (Bluetooth) : version reconnue à son album, puis à la durée la plus fréquente ; sinon texte seul
$ligne = function ($album, $duree, $titre = 'Chanson', $synchro = true, $artiste = 'Duo Essai') { return array('trackName' => $titre, 'artistName' => $artiste, 'albumName' => $album, 'duration' => $duree, 'instrumental' => false, 'syncedLyrics' => $synchro ? '[00:01.00] ' . $duree . "\n[00:03.00] fin" : '', 'plainLyrics' => (string) $duree); };
$probable = function (array $l, $album, $titre = 'Chanson') { $r = eversoloParoles::versionProbable($l, 'Duo Essai feat. Invité', $titre, $album); return $r === null ? null : array($r['duration'], $r['syncedLyrics'] !== ''); };
$disques = array($ligne('Radio', 200), $ligne('Radio 2', 201), $ligne('Radio 3', 199), $ligne('Le disque (Deluxe)', 301), $ligne('Le disque', 300), $ligne('En public', 420, 'Chanson (Live)'));
verifier('Version probable : celle de l\'album annoncé', array(300, true), $probable($disques, 'Le disque'));
verifier('Version probable : album inconnu, durée la plus fréquente', array(200, true), $probable($disques, ''));
verifier('Version probable : en concert, seulement si le titre le dit', array(420, true), $probable($disques, '', 'Chanson - Live'));
verifier('Version probable : versions trop différentes, texte seul', array(150, false), $probable(array($ligne('A', 150), $ligne('B', 200), $ligne('C', 250)), ''));
verifier('Version probable : une autre chanson ou un autre artiste ne compte pas', array(240, true), $probable(array($ligne('X', 100, 'Autre'), $ligne('Y', 100, 'Chanson', true, 'Quelqu\'un'), $ligne('Z', 240)), ''));
verifier('Version probable : bonne version sans paroles synchronisées', array(200, false), $probable(array($ligne('A', 200, 'Chanson', false), $ligne('B', 200, 'Chanson', false)), ''));
verifier('Version probable : rien', null, $probable(array(), ''));
$seul = eversoloParoles::versionProbable(array(array('plainLyrics' => '') + $ligne('A', 150), array('plainLyrics' => '') + $ligne('B', 200), array('plainLyrics' => '') + $ligne('C', 250)), 'Duo Essai', 'Chanson', '');
verifier('Version probable : texte tiré des paroles synchronisées, sans leurs temps', array('', "150\nfin"), array($seul['syncedLyrics'], $seul['plainLyrics']));
verifier('Clé sans durée : une par album', array(true, true), array(eversoloParoles::cle('A', 'B', 0, 'C') !== eversoloParoles::cle('A', 'B', 0, 'D'), eversoloParoles::cle('A', 'B', 100, 'C') === eversoloParoles::cle('A', 'B', 100)));

// Mode karaoké, origine des paroles et script de la fenêtre Paroles (sans Jeedom : instance sans constructeur)
$eq = (new ReflectionClass('eversolo'))->newInstanceWithoutConstructor();
$rm = new ReflectionMethod('eversolo', 'htmlKaraoke');
$rm->setAccessible(true);
$echapper = function ($t) { return htmlspecialchars((string) $t, ENT_QUOTES); };
verifier('karaoké : rien sans l\'option', '', $rm->invoke($eq, $echapper));
$js = new ReflectionMethod('eversolo', 'scriptParoles');
$js->setAccessible(true);
$script = $js->invoke($eq);
eqLogic::$conf['modeKaraoke'] = 'oui';
$kar = $rm->invoke($eq, $echapper);
verifier('karaoké : ligne de contrôle avec l\'option', true, strpos($kar, 'data-evs-karaoke') !== false && strpos($kar, 'data-evs-kar="lecture"') !== false);
eqLogic::$conf = array();
$fichierJs = sys_get_temp_dir() . '/evs-paroles-' . getmypid() . '.js';
file_put_contents($fichierJs, "var m = null;\n" . $script);
exec('node --check ' . escapeshellarg($fichierJs) . ' 2>&1', $sortie, $code);
verifier('script Paroles : syntaxe JS valide' . ($code ? ' ' . implode(' ', $sortie) : ''), 0, $code);
@unlink($fichierJs);
verifier('script Paroles : badge d\'origine LRCLIB', true, strpos($script, "dire0('LRCLIB', true)") !== false);

// Ajout à une playlist de l'appareil (bibliothèque et streaming), nom de playlist, aucune adresse dans les erreurs
@unlink(sys_get_temp_dir() . '/evs_sim_journal.txt');
$api = new eversoloApi('127.0.0.1', 9529, 2);
$api->ajouterTitrePlaylist(12, 5);
$api->creerPlaylist('Soirée jazz (été)');
$qobuz = array('service' => 'qobuz', 'id' => '123', 'titre' => 'Titre', 'artiste' => 'Artiste', 'qualite' => '7', 'format' => 'FLAC', 'bits' => 24, 'frequence' => 96000, 'debit' => 4608, 'adresse' => 'https://exemple.invalid/jeton-secret');
$api->ajouterStreamingPlaylist($qobuz, 5);
$journal = (string) @file_get_contents(sys_get_temp_dir() . '/evs_sim_journal.txt');
verifier('playlist : trois appels journalisés', array(1, 1, 1), array(substr_count($journal, 'addAudioToSongList 5'), substr_count($journal, 'addSongList name='), substr_count($journal, 'addAirAbleMusicListToPlayQueue 5')));
verifier('playlist : nom encodé en %20 (pas de +)', true, strpos($journal, 'name=Soir%C3%A9e%20jazz%20%28%C3%A9t%C3%A9%29') !== false);
verifier('playlist : aucune adresse dans le journal du simulateur', false, strpos($journal, 'jeton') !== false);
// Ajout d'un titre Apple Music (identifiant seul) et retrait d'un titre à identifiant négatif
$api->ajouterStreamingPlaylist(array('service' => 'applemusic', 'id' => '1443550005', 'titre' => 'Titre', 'artiste' => 'Artiste', 'album' => 'Album', 'pochette' => '', 'duree' => 200000, 'adresse' => ''), 13);
verifier('playlist : ajout Apple Music envoyé', true, strpos((string) @file_get_contents(sys_get_temp_dir() . '/evs_sim_journal.txt'), 'playlist playAppleMusicSongs 13 1443550005') !== false);
$err = '';
try { $api->retirerTitrePlaylist(-519937785, 13); } catch (Exception $e) { $err = $e->getMessage(); }
verifier('playlist : retrait d\'un titre à identifiant négatif accepté', '', $err);
// Catalogues publics de Spreaker et d'Apple (réponses synthétiques, aucun réseau)
$fixture = function ($nom) { return json_decode((string) file_get_contents(__DIR__ . '/fixtures/' . $nom . '_synthetique.json'), true); };
$cat = eversoloCatalogue::normaliserCategories($fixture('spreaker_categories'));
verifier('Spreaker : catégories de premier niveau, en français et triées', array(17, 'Actualités', 'Éducation', false), array(count($cat), $cat[0]['nom'], $cat[4]['nom'], in_array('Current Events', array_column($cat, 'nom'), true)));
$page = eversoloCatalogue::normaliserEmissions($fixture('spreaker_recherche'));
verifier('Spreaker : émissions valides et page suivante', array(20, 20), array(count($page['podcasts']), $page['suivant']));
verifier('Spreaker : flux et clé d\'une émission', array('https://www.spreaker.com/show/100/episodes/feed', true), array($page['podcasts'][0]['feed'], eversoloPodcast::cleValide($page['podcasts'][0]['cle'])));
verifier('Spreaker : page suivante d\'une catégorie (last_id)', 302, eversoloCatalogue::normaliserEmissions($fixture('spreaker_categorie'))['suivant']);
verifier('Spreaker : réponse vide ou inattendue', array(array(), 0), array_values(eversoloCatalogue::normaliserEmissions(array('response' => 'x'))));
verifier('Spreaker : flux reconnu', array(true, false, false), array_map(array('eversoloCatalogue', 'fluxSpreaker'), array('https://www.spreaker.com/show/1/episodes/feed', 'https://spreaker.com.exemple.invalid/', '')));
$albums = eversoloCatalogue::normaliserApple($fixture('apple_albums'), 'albums');
verifier('Apple : albums', array(25, 1000, '1990', 'https://is1-ssl.mzstatic.com/image/thumb/Music/x/y/z.jpg/600x600bb.jpg'), array(count($albums), $albums[0]['id'], $albums[0]['annee'], $albums[0]['pochette']));
verifier('Apple : artistes', array('Artiste Essai', 'Autre artiste'), array_column(eversoloCatalogue::normaliserApple($fixture('apple_artistes'), 'artistes'), 'titre'));
$adresseAlbum = 'https://itunes.apple.com/lookup?id=1000&entity=song&country=FR&limit=200';
cache::set('eversolo::catalogue::' . sha1($adresseAlbum), $fixture('apple_album'));
$album = eversoloCatalogue::appleAlbum(1000, 'FR');
verifier('Apple : titres dans l\'ordre du disque, sans le titre indisponible', array(2001, 2002, 2003, 2101), array_column($album['titres'], 'id'));
verifier('Apple : ni extrait audio ni adresse dans un titre', false, strpos(json_encode($album), 'm4a') !== false);
verifier('Apple : pochette d\'un autre hôte écartée', '', eversoloCatalogue::normaliserApple(array('results' => array(array('wrapperType' => 'collection', 'collectionId' => 5, 'collectionName' => 'x', 'artworkUrl100' => 'https://exemple.invalid/a.jpg'))), 'albums')[0]['pochette']);
list($cheminApple, $paramApple) = eversoloApi::commandeApple($album['titres'][1]);
verifier('Apple : lecture d\'un album à partir d\'un titre (relevé)', array('/ZidooMusicControl/v2/playAppleMusicSongs', 1, 1000, 0, -1, '2002', 265000), array($cheminApple, $paramApple['playType'], $paramApple['parentId'], $paramApple['type'], $paramApple['playlistId'], json_decode($paramApple['playJson'], true)['songId'], json_decode($paramApple['playJson'], true)['duration']));
$paramApple = eversoloApi::commandeApple($album['titres'][1], 13)[1];
verifier('Apple : ajout à une playlist (relevé)', array(6, 1000, 4, 13), array($paramApple['playType'], $paramApple['parentId'], $paramApple['type'], $paramApple['playlistId']));
verifier('Apple : pays de la boutique', array('FR', 'BE', 'FR'), array_map(array('eversoloCatalogue', 'pays'), array('fr_FR', 'fr_BE', 'x')));
verifier('catalogue : recherche nettoyée', array('', 'céline dion', 60), array(eversoloCatalogue::texteRecherche(' a '), eversoloCatalogue::texteRecherche("  céline \n dion "), mb_strlen(eversoloCatalogue::texteRecherche(str_repeat('é', 90)))));
$err = '';
try { eversoloCatalogue::lire('https://exemple.invalid/x', 10); } catch (Exception $e) { $err = $e->getMessage(); }
verifier('catalogue : autre hôte refusé', 'Adresse refusée', $err);
// SoundCloud sans clé : lien collé, description publique (réponses synthétiques), lecture
$essayer = function ($faire) { try { return $faire(); } catch (Exception $e) { return $e->getMessage(); } };
$prive = 'Ce lien est privé : seuls les titres et playlists publics peuvent être lancés';
foreach (array(
	array('https://soundcloud.com/forss/flickermood', 'https://soundcloud.com/forss/flickermood'), array('m.soundcloud.com/forss/flickermood?si=abc&utm_source=clipboard', 'https://soundcloud.com/forss/flickermood'),
	array("Écoute « Titre » sur #SoundCloud\nhttps://on.soundcloud.com/AbC123xyz", 'https://on.soundcloud.com/AbC123xyz'), array('https://www.soundcloud.com/forss/sets/soulhack/', 'https://soundcloud.com/forss/sets/soulhack'),
	array('https://soundcloud.com/a/titre-prive/s-AbCdEf12345', $prive), array('https://soundcloud.com/a/sets/liste/s-AbCdEf12345', $prive), array('https://exemple.invalid/soundcloud.com/a/b', ''),
	array('https://faux-soundcloud.com/a/b', ''), array('https://x@soundcloud.com/a/b', ''), array('https://soundcloud.com/', ''), array('jazz soundcloud', ''), array('', '')) as $cas) {
	verifier('SoundCloud : adresse de « ' . mb_substr(str_replace("\n", ' ', $cas[0]), 0, 50) . ' »', $cas[1], $essayer(function () use ($cas) { return eversoloCatalogue::adresseSoundcloud($cas[0]); }));
}
verifier('SoundCloud : playlist d\'où un titre a été ouvert', array('https://soundcloud.com/a/sets/liste', 'https://soundcloud.com/a/sets/liste', '', '', ''), array_map(array('eversoloCatalogue', 'playlistDuLien'),
	array('https://soundcloud.com/b/titre?in=a/sets/liste', 'https://soundcloud.com/b/titre?si=x&in=a%2Fsets%2Fliste&utm_source=clipboard', 'https://soundcloud.com/b/titre?in=a/sets/liste/s-AbCdEf123', 'https://soundcloud.com/b/titre?si=x', 'https://soundcloud.com/b/titre?plein=a/sets/liste')));
$sc = $fixture('soundcloud_oembed');
$e = eversoloCatalogue::normaliserSoundcloud($sc['titre']);
verifier('SoundCloud : titre', array('soundcloud-titre-293', 'soundcloud', 'titre', '293', 'Aube sur le port', 'Collectif Lagune', $sc['titre']['thumbnail_url']), array_values($e));
verifier('SoundCloud : playlist', array('soundcloud-playlist-18', 'soundcloud', 'playlist', '18', 'Fin de soirée', 'Marée Haute'), array_slice(array_values(eversoloCatalogue::normaliserSoundcloud($sc['playlist'])), 0, 6));
verifier('SoundCloud : artiste refusé avec un conseil', true, strpos($essayer(function () use ($sc) { return eversoloCatalogue::normaliserSoundcloud($sc['artiste']); }), 'celui d\'un artiste') !== false);
verifier('SoundCloud : contenu privé refusé (jeton secret)', $prive, $essayer(function () use ($sc) { return eversoloCatalogue::normaliserSoundcloud($sc['prive']); }));
verifier('SoundCloud : réponse inattendue', 'Réponse de SoundCloud inattendue', $essayer(function () { return eversoloCatalogue::normaliserSoundcloud(array('html' => '<iframe src="https://exemple.invalid/tracks/12"></iframe>')); }));
verifier('SoundCloud : pochette d\'un autre hôte écartée', '', eversoloCatalogue::normaliserSoundcloud(array('thumbnail_url' => 'https://exemple.invalid/a.jpg') + $sc['titre'])['pochette']);
verifier('SoundCloud : hôtes des pochettes', array(true, true, false, false), array_map(array('eversoloApi', 'imageExterneAutorisee'), array('https://i1.sndcdn.com/a.jpg', 'https://a1.sndcdn.com/b.png', 'https://i5.sndcdn.com/a.jpg', 'https://i1.sndcdn.com.exemple.invalid/a.jpg')));
verifier('SoundCloud : titre seul (relevé)', array('/ZidooMusicControl/v2/playSoundCloudMusic', array('mode' => 0, 'itemId' => 0, 'trackId' => '293', 'isChange' => 0, 'isShuffle' => 0, 'playMode' => -1)), eversoloApi::commandeSoundcloud(293));
verifier('SoundCloud : playlist (relevé)', array('mode' => 1, 'itemId' => '2277550442', 'trackId' => '2347182728', 'isChange' => 1, 'isShuffle' => 0, 'playMode' => 3), eversoloApi::commandeSoundcloud('2347182728', '2277550442')[1]);
verifier('SoundCloud : playlist sans titre de départ refusée', 'Titre invalide', $essayer(function () { return eversoloApi::commandeSoundcloud(0, 18); }));
verifier('SoundCloud : numéro rendu négatif par le lecteur', array('2347182728', '41770793'), array(eversoloApi::numeroSoundcloud(-1947784568), eversoloApi::numeroSoundcloud(41770793)));
// Playlist sans titre connu : le titre d'appel la charge, puis elle part de son premier titre ; ensuite, même playlist déjà dans la file ; enfin playlist jamais chargée
$memoireSc = sys_get_temp_dir() . '/evs-sim-soundcloud.json';
$journalSc = function ($faire) { @unlink(sys_get_temp_dir() . '/evs_sim_journal.txt'); $r = $faire(); return array($r, trim((string) @file_get_contents(sys_get_temp_dir() . '/evs_sim_journal.txt'))); };
$lancerSc = function ($id, $depart = '') use ($api, $journalSc) { return $journalSc(function () use ($api, $id, $depart) { return $api->lancerPlaylistSoundcloud($id, $depart, 0.02); }); };
$etatSc = function () use ($memoireSc) { $m = json_decode((string) file_get_contents($memoireSc), true); return array($m['titre'], $m['etat']); };
file_put_contents($memoireSc, json_encode(array('titre' => 5, 'file' => array(array('id' => 7, 'title' => 'Ancien', 'sourceType' => 10)))));
$directSc = 'playSoundCloudMusic mode 1 playlist 18 titre 2347182728 playMode 3';
$attenduSc = array('2347182728', "playSoundCloudMusic mode 1 playlist 18 titre 293 playMode 3\n" . $directSc);
verifier('SoundCloud : playlist lancée depuis son premier titre', $attenduSc, $lancerSc('18'));
verifier('SoundCloud : même playlist relancée', $attenduSc, $lancerSc('18'));
verifier('SoundCloud : titre de départ connu et déjà en cours, pas d\'arrêt', array($attenduSc, 3), array($lancerSc('18', '2347182728'), $etatSc()[1]));
verifier('SoundCloud : titre de départ connu, lancé directement', array('41772991', 'playSoundCloudMusic mode 1 playlist 18 titre 41772991 playMode 3'), $lancerSc('18', '41772991'));
verifier('SoundCloud : titre seul', array('playSoundCloudMusic mode 0 playlist 0 titre 55 playMode -1', array(55, 3)), array($journalSc(function () use ($api) { $api->lancerTitreSoundcloud('55'); })[1], $etatSc()));
verifier('SoundCloud : titre déjà en cours, repris du début sans être relancé', array(false, array(55, 3)), array(strpos($journalSc(function () use ($api) { $api->lancerTitreSoundcloud('55'); })[1], 'playSoundCloudMusic'), $etatSc()));
verifier('SoundCloud : playlist non chargée signalée', 'playlist SoundCloud non chargée par le lecteur', $essayer(function () use ($lancerSc) { return $lancerSc('999'); }));
@unlink($memoireSc);
// Qobuz par numéro (essai) : la partie propre au compte vient du dernier titre joué
$connu = array('service' => 'qobuz', 'id' => '900', 'titre' => 'Connu', 'artiste' => 'A', 'pochette' => '', 'qualite' => 'lossless', 'format' => 'flac', 'bits' => 16, 'frequence' => 44100, 'debit' => 900, 'adresse' => 'https://essai.exemple.invalid/qobuz/track/900');
$c = eversoloApi::commandeNumero('qobuz', $connu, 'album', '0884977570328')[1];
verifier('Qobuz : album chargé avec le titre connu', array('https://essai.exemple.invalid/qobuz/album/0884977570328', 'https://essai.exemple.invalid/qobuz/track/900', '900', 0, 0, -1, -1), array($c['playlistUrl'], $c['trackUrl'], json_decode($c['musicJson'], true)['id'], $c['page'], $c['type'], $c['playMode'], $c['playlistId']));
$c = eversoloApi::commandeNumero('qobuz', $connu, 'titre', '17282704', 'Un titre')[1];
verifier('Qobuz : titre seul, comme « Rejouer »', array('https://essai.exemple.invalid/qobuz/track/17282704', 'https://essai.exemple.invalid/qobuz/track/17282704', 'Un titre'), array($c['playlistUrl'], $c['trackUrl'], json_decode($c['musicJson'], true)['name']));
verifier('Qobuz : aucun titre encore joué, ou numéro invalide', array('Aucun titre Qobuz connu', 'Numéro Qobuz invalide', 'Numéro Qobuz invalide'), array($essayer(function () { return eversoloApi::commandeNumero('qobuz', array(), 'album', '0884977570328'); }),
	$essayer(function () use ($connu) { return eversoloApi::commandeNumero('qobuz', $connu, 'album', '../track/1'); }), $essayer(function () use ($connu) { return eversoloApi::commandeNumero('qobuz', $connu, 'artiste', '123456'); })));
$memoireQb = sys_get_temp_dir() . '/evs-sim-qobuz.json';
$ancienneFile = json_encode(array('titre' => array('id' => 5, 'trackId' => '5', 'title' => 'Ancien'), 'file' => array(array('id' => 5, 'sourceType' => 22, 'title' => 'Ancien'))));
file_put_contents($memoireQb, $ancienneFile);
$lancerQb = function ($genre, $numero) use ($api, $journalSc, $connu) { return $journalSc(function () use ($api, $genre, $numero, $connu) { return implode('|', $api->lancerNumero('qobuz', $connu, $genre, $numero, '', 0.01)); }); };
$album = array('Les heures claires|Collectif Lagune|https://static.qobuz.com/images/covers/00/00/0884977570328_600.jpg', "qobuz album/0884977570328 par track/900\nplayMusic -11");
verifier('Qobuz : album lancé depuis son premier titre, nommé par le lecteur', $album, $lancerQb('album', '0884977570328'));
verifier('Qobuz : même album relancé', $album, $lancerQb('album', '0884977570328'));
verifier('Qobuz : playlist', array('||', "qobuz playlist/73639374 par track/900\nplayMusic -11"), $lancerQb('playlist', '73639374'));
verifier('Qobuz : même playlist relancée', array('||', "qobuz playlist/73639374 par track/900\nplayMusic -11"), $lancerQb('playlist', '73639374'));
verifier('Qobuz : titre seul', array('Titre joué|Collectif Lagune|https://static.qobuz.com/images/covers/00/00/0000000000000_600.jpg', 'qobuz track/17282704 par track/17282704'), $lancerQb('titre', '17282704'));
verifier('Qobuz : album non chargé signalé, rien d\'autre n\'est lancé', 'liste Qobuz non chargée par le lecteur', $essayer(function () use ($lancerQb) { return $lancerQb('album', 'inconnu0'); }));
// Numéro inconnu de Qobuz (essai) : vu après 4 lectures de la file réduite au titre envoyé, ou 12 si elle l'était déjà ; un autre album se lance ensuite
// Les lectures de la file sont comptées, pas chronométrées : une machine chargée faussait la comparaison des durées (GitHub)
class eversoloApiCompte extends eversoloApi { public $lectures = 0; public function getFileAttente(...$a) { $this->lectures++; return parent::getFileAttente(...$a); } }
$lectures = function ($numero) use ($essayer, $connu) { $a = new eversoloApiCompte('127.0.0.1', 9529, 2); $m = $essayer(function () use ($a, $connu, $numero) { return implode('|', $a->lancerNumero('qobuz', $connu, 'album', $numero, '', 0.01)); }); return array($m, $a->lectures); };
verifier('Qobuz : numéro refusé, vu vite', array('numéro inconnu de Qobuz', 5), $lectures('refuse00'));
verifier('Qobuz : ... file déjà réduite à ce titre, plus de patience', array('numéro inconnu de Qobuz', 13), $lectures('refuse00'));
verifier('Qobuz : album lancé après un refus', $album, $lancerQb('album', '0884977570328'));
@unlink($memoireQb);
// Relevé après un lancement : répété jusqu'au nouveau titre en lecture, arrêté dès qu'il est là, quatre fois au plus
class eversoloReleve extends eversolo {
	public $suite; public $releves = 0;
	public function getCmd($type = null, $lid = null, $v = null, $m = false) { $e = $this->suite[min($this->releves, count($this->suite) - 1)]; return new class($e[$lid] ?? '') { public $v; public function __construct($v) { $this->v = $v; } public function execCmd() { return $this->v; } }; }
	public function rafraichir($a = true, $b = false, $c = null) { $this->releves++; if ($this->releves === 1) { throw new Exception('Lecteur occupé'); } return true; }
	public function essayer(array $suite) { $this->suite = $suite; $this->releves = 0; $this->releverLancement('Ancien||Lecture'); return $this->releves; }
}
$ancien = array('titre' => 'Ancien', 'statut' => 'Lecture');
$releve = new eversoloReleve();
verifier('lancement : relevé jusqu\'au nouveau titre en lecture', array(3, 4), array($releve->essayer(array($ancien, $ancien, array('titre' => 'Nouveau', 'statut' => 'Pause'), array('titre' => 'Nouveau', 'statut' => 'Lecture'))), $releve->essayer(array($ancien))));
// Titres d'une playlist et retrait d'un titre (aucune adresse ni chemin rendu au navigateur)
@unlink(sys_get_temp_dir() . '/evs_sim_retraits.json');
$titres = eversoloApi::normaliserMorceaux($api->getMorceauxPlaylist(1, 200, 0));
verifier('playlist : titres lus', array(101, 102, 103), array_column($titres['titres'], 'id'));
verifier('playlist : ni adresse ni chemin', false, strpos(json_encode($titres), 'secret') !== false);
$api->retirerTitrePlaylist(102, 1);
$titres = eversoloApi::normaliserMorceaux($api->getMorceauxPlaylist(1, 200, 0));
verifier('playlist : titre retiré', array(101, 103), array_column($titres['titres'], 'id'));
$err = '';
try {
	$api->retirerTitrePlaylist(0, 1);
} catch (Exception $e) {
	$err = $e->getMessage();
}
verifier('playlist : retrait sans titre refusé', 'Titre ou playlist invalide', $err);
@unlink(sys_get_temp_dir() . '/evs_sim_retraits.json');
foreach (array('', str_repeat('a', 61), 'a/b', 'a#b', 'x?y=1', "a\nb", '   ') as $mauvais) {
	verifier('nom de playlist refusé : ' . json_encode($mauvais), false, eversoloApi::nomPlaylistValide($mauvais));
}
foreach (array('Jazz', 'Été 2024 - Soirée (1)', 'Rock & Roll!') as $bon) {
	verifier('nom de playlist accepté : ' . $bon, true, eversoloApi::nomPlaylistValide($bon));
}
$err = '';
try { $api->ajouterTitrePlaylist(0, 5); } catch (Exception $e) { $err = $e->getMessage(); }
verifier('playlist : titre invalide refusé', 'Titre ou playlist invalide', $err);
$err = '';
try { $api->ajouterStreamingPlaylist(array('service' => 'amazon', 'id' => '1', 'adresse' => 'x'), 5); } catch (Exception $e) { $err = $e->getMessage(); }
verifier('playlist : service sans ajout connu (Amazon) refusé', 'Titre non ajoutable', $err);
try { $api->creerPlaylist('a/b'); } catch (Exception $e) { $err = $e->getMessage(); }
verifier('playlist : création avec nom refusé', 'Nom de playlist invalide', $err);
@unlink(sys_get_temp_dir() . '/evs_sim_journal.txt');

// Aucune adresse réelle ni secret dans le script de la fenêtre
verifier('pas de # dans les scripts', true, strpos((string) file_get_contents(__DIR__ . '/../core/class/eversoloParoles.class.php'), "'#") === false);

// Fenêtre du fondu de la tuile : le choix met à jour l'état, le type et les drapeaux lus par le démon (équipement simulé en mémoire)
class EquipementFonduTest extends eversolo {
	public $c = array();
	public function getConfiguration($cle = '', $defaut = '') { return $cle === '' ? $this->c : (isset($this->c[$cle]) ? $this->c[$cle] : $defaut); }
	public function setConfiguration($cle, $valeur) { $this->c[$cle] = $valeur; return $this; }
	public function save($direct = false) { return $this; }
	public function checkAndUpdateCmd($l, $v, $d = null, ...$a) { $this->infos[$l] = $v; }
	public $infos = array();
	public static function signalerChangementEquipements() { }
}
$ef = (new ReflectionClass('EquipementFonduTest'))->newInstanceWithoutConstructor();
$ef->c = array('fonduEtat' => 'inactif', 'fonduMode' => 'les2');
$ef->choisirFondu('fin');
verifier('fondu : fin seule', array('actif', 'fin', '1', '0'), array($ef->c['fonduEtat'], $ef->c['fonduMode'], $ef->c['fonduFin'], $ef->c['fonduDebut']));
$ef->choisirFondu('debut');
verifier('fondu : début seul', array('actif', 'debut', '0', '1'), array($ef->c['fonduEtat'], $ef->c['fonduMode'], $ef->c['fonduFin'], $ef->c['fonduDebut']));
$ef->choisirFondu('les2');
verifier('fondu : les deux', array('actif', 'les2', '1', '1', '1'), array($ef->c['fonduEtat'], $ef->c['fonduMode'], $ef->c['fonduFin'], $ef->c['fonduDebut'], $ef->c['fondu']));
$ef->choisirFondu('off');
verifier('fondu : désactivé garde le type', array('inactif', 'les2', '0'), array($ef->c['fonduEtat'], $ef->c['fonduMode'], $ef->c['fondu']));
verifier('fondu : état relu après désactivation', 'inactif', $ef->etatFondu());
verifier('fondu : info « Fondu actif » à jour', 0, $ef->infos['fondu_actif']);
// Flèches de template sur la tuile : affichées par défaut, « Masqué » (0) conservé
$fleches = array();
foreach (array(array(), array('flechesTemplate' => '0'), array('flechesTemplate' => 0), array('flechesTemplate' => '1'), array('flechesTemplate' => 'x')) as $cfgFleches) {
	$ef->c = $cfgFleches;
	$fleches[] = $ef->optionOui('flechesTemplate', 1);
}
verifier('flèches de template : affichées sauf si « Masqué »', array(true, false, false, true, true), $fleches);
// La touche Échap est prise en charge dans la page de la tuile
verifier('Échap : script joint aux scripts communs', true, strpos(eversoloCommun::contenu('listes', eversolo::scriptOuvrirListe(), 'strval'), 'eversoloEchap') !== false);

// Noms de services lus dans la liste du lecteur (fromType)
$tous = json_decode(file_get_contents(__DIR__ . '/fixtures/getSearchMusicPlatformList_tous_dmpa10_reel.json'), true);
$src = eversoloApi::sourcesDesPlateformes($tous);
verifier('services : Tidal (9) lu', 'TIDAL', $src[9] ?? null);
verifier('services : Qobuz (10) déjà connu, non repris', false, isset($src[10]));
verifier('services : Laut.fm (34) lu', 'Laut.fm', $src[34] ?? null);

$api = new eversoloApi('127.0.0.1', 9529, 2);
$etq = $api->getEtiquettesFamilles()['musicservice'];
verifier('services : étiquettes annoncées (19)', 19, count($etq));
verifier('services : hotmixsdk annoncé', true, in_array('hotmixsdk', $etq, true));

// Un profil DSP n'a pas d'égaliseur graphique (réservé aux 2 sorties numériques)
$dd = eversoloReglages::profilDetail($api, true, 1);
verifier('DSP : pas de graphique 15 bandes', array(0, false), array(count($dd['geq']), $dd['enableGeq']));
// Style sonore (Mseb) et qualité de streaming
@unlink(sys_get_temp_dir() . '/evs-sim-mseb.json');
verifier('style : un curseur seul', array('values' => array(20, null, null, null, null, null, null, null, null, null)), eversoloStyle::configurer('values', '20', 0));
verifier('style : ordre des index (sub-basses 1, clarté des voix 5, mordant 8)', array('Quantité de sub-basses', 'Clarté des voix', 'Mordant du son'), array(eversoloStyle::CURSEURS[1][0], eversoloStyle::CURSEURS[5][0], eversoloStyle::CURSEURS[8][0]));
$ordre = eversoloStyle::ORDRE_CURSEURS; sort($ordre);
verifier('style : les 10 curseurs affichés une fois', range(0, 9), $ordre);
$panneau = eversoloStyle::panneauStyle();
verifier('style : onglet (5 sorties, 10 curseurs + gain, contrôles bloqués hors modification)', array(5, 11, 0), array(substr_count($panneau, 'data-evs-st-sortie='), substr_count($panneau, 'type="range"'), preg_match_all('/<input(?![^>]* disabled)/', $panneau)));
$panneau = eversoloStyle::panneauQualite('applemusic');
verifier('qualité : onglet (6 services, celui de l\'origine choisi)', array(6, 1), array(substr_count($panneau, 'data-evs-qu-service='), substr_count($panneau, 'aria-pressed="true" data-evs-qu-service="applemusic"')));
// Onglets ajoutés aux réglages avancés : après un onglet donné, ou à la fin
$h = eversoloReglages::html(eversoloReglages::lire($api, false), array('Style sonore' => array('valeur' => 'Non', 'repere' => 'style')), 0, 1, array('style' => array('titre' => 'Style sonore', 'apres' => 'egaliseur', 'html' => 'S'), 'qualite' => array('titre' => 'Qualité', 'apres' => '', 'html' => 'Q')));
preg_match_all('/data-evs-onglet="([a-z]+)"/', $h, $o);
verifier('réglages : onglets dans l\'ordre, bandeau repéré', array('dsp', 'egaliseur', 'style', 'qualite', 1), array($o[1][0], $o[1][1], $o[1][2], end($o[1]), substr_count($h, 'data-evs-bandeau="style">Non<')));
verifier('style : le dernier curseur', 20, eversoloStyle::configurer('values', 20, 9)['values'][9]);
foreach (array(array('values', 101, 0), array('values', 5, 10), array('manualGainDb', 13, -1), array('manualGainDb', 'abc', -1), array('range', 4, -1), array('mode', 2, -1), array('resetFactory', 1, -1)) as $m) {
	$refus = false;
	try { eversoloStyle::configurer($m[0], $m[1], $m[2]); } catch (Exception $e) { $refus = true; }
	verifier('style : refuse ' . $m[0] . ' ' . $m[1], true, $refus);
}
verifier('style : gain arrondi', -9.55, eversoloStyle::configurer('manualGainDb', '-9.549', -1)['manualGainDb']);
verifier('style : sortie inconnue', false, eversoloStyle::sortieValide('resetFactory'));
$e = $api->getStyleSonore(null);
verifier('style : lecture (inactif, mode 1, plage 3, gain -10)', array(false, 1, 3, -10.0), array($e['actif'], $e['mode'], $e['plage'], $e['gain']['manuel']));
verifier('style : sortie active', 'XLR', $e['sortieActive']);
$e = $api->ecrireStyleSonore('XLR', eversoloStyle::configurer('enabled', '1', -1));
verifier('style : activé après écriture', true, $e['actif']);
$e = $api->ecrireStyleSonore('RCA', eversoloStyle::configurer('values', 40, 3));
verifier('style : curseur 3 écrit', 40, $e['valeurs'][3]);
verifier('style : amplitude de la plage', 100, $e['amplitude']);
$e = $api->ecrireStyleSonore('XLR', eversoloStyle::configurer('manualGainDb', -5.5, -1));
verifier('style : gain écrit, effectif = manuel + automatique', array(-5.5, -4.91), array($e['gain']['manuel'], $e['gain']['effectif']));
$e = $api->reinitialiserStyleSonore('XLR');
verifier('style : réinitialisation (gain -10, curseurs à 0, actif gardé)', array(-10.0, 0, true), array($e['gain']['manuel'], $e['valeurs'][3], $e['actif']));
$refus = false;
try { $api->ecrireStyleSonore('XLR', array('enabled' => true, 'mode' => 0)); } catch (Exception $e2) { $refus = true; }
verifier('style : une seule clé par écriture', true, $refus);
$refus = false;
try { $api->ecrireStyleSonore('XLR', array('factoryReset' => true)); } catch (Exception $e2) { $refus = true; }
verifier('style : clé hors liste refusée', true, $refus);
// Commandes Jeedom du style sonore, sur la sortie en cours, et droit de modification sans personne connectée (démon, scénario)
/** Équipement factice : réglages avancés annoncés, valeurs des infos gardées dans $infos, droit d'exécution au choix */
class eversoloStyleTest extends eversolo {
	public $infos = array(); public $niveau = 1; public $droit = false;
	public function getApi($delai = 3.0) { return new eversoloApi('127.0.0.1', 9529, 3); }
	public $memoire = array();
	public function getCache($k = '', $d = null) { return array_key_exists($k, $this->memoire) ? $this->memoire[$k] : $d; }
	public function setCache($k, $v = null) { $this->memoire[$k] = $v; }
	public function getConfiguration($k = '', $d = '') { return $k === 'reglagesModifiables' ? $this->niveau : $d; }
	public function aCapacite($c) { return true; }
	public function hasRight($r) { return $this->droit; }
	public function checkAndUpdateCmd($l, $v, $d = null, ...$a) { $this->infos[$l] = $v; }
}
$eqs = new eversoloStyleTest();
$eqs->styleCommande('style_couper');
verifier('style : commande Couper (info à 0)', 0, $eqs->infos['style_sonore']);
$eqs->styleCommande('style_activer');
verifier('style : commande Activer (info à 1)', 1, $eqs->infos['style_sonore']);
$eqs->styleCommande('style_gain_regler', '-7.5');
verifier('style : commande Gain (info relue)', -7.5, $eqs->infos['style_gain']);
$refus = false;
try { $eqs->styleCommande('style_gain_regler', '20'); } catch (Exception $e2) { $refus = true; }
verifier('style : commande Gain hors plage refusée', true, $refus);
$eqs->styleCommande('style_reinitialiser');
verifier('style : commande Réinitialiser (gain -10)', -10.0, $eqs->infos['style_gain']);
$eqs->niveau = 0; $refus = false;
try { $eqs->styleCommande('style_activer'); } catch (Exception $e2) { $refus = true; }
verifier('style : commande refusée en lecture seule', true, $refus);
$eqs->niveau = 1;
verifier('réglages : modifiables pour un scénario (personne de connecté)', true, $eqs->reglagesModifiables());
// Quatre choix de « Accès aux réglages » : niveau des réglages, réglages modifiables, playlists de l'appareil modifiables
foreach (array(array(0, 0, false, false), array('0', 0, false, false), array('', 0, false, false), array('playlists', 0, false, true), array('1', 1, true, true), array('2', 2, true, true)) as $c) {
	$eqs->niveau = $c[0];
	verifier('accès aux réglages « ' . $c[0] . ' »', array($c[1], $c[2], $c[3]), array($eqs->reglagesNiveau(), $eqs->reglagesModifiables(), $eqs->playlistsModifiables()));
}
// « Lecture seule » : rien n'est écrit sur le lecteur (listes, écran, molette) ; « Playlists et écran » : ces écritures partent
/** Commande d'écran jouée comme un clic ou un scénario ; le faux lecteur note chaque demande */
class eversoloCmdEcran extends eversoloCmd { public $l; public $eq; public function getType() { return 'action'; } public function getLogicalId() { return $this->l; } public function getEqLogic() { return $this->eq; } }
class eversoloApiEcran extends eversoloApi { public $ordres = array(); public function requete($chemin, $parametres = array(), ...$reste) { $this->ordres[] = $chemin; return array('status' => 200, 'array' => array(), 'data' => array()); } }
class eversoloEcranTest extends eversoloStyleTest { public $api; public function getApi($delai = 3.0) { return $this->api; } public function getId() { return 26; } public function getHumanName() { return 'essai'; } public function fichierVerrou() { return sys_get_temp_dir() . '/evs-ecran-verrou'; }
	public function getCmd($t = null, $l = null, $v = null, $m = false) { return null; } }
$essaiEcran = function ($acces, $quoi) {
	$eq = new eversoloEcranTest(); $eq->niveau = $acces; $eq->api = new eversoloApiEcran('127.0.0.1', 9, 1); $eq->memoire = array('themesMolette' => array(array('tag' => '1', 'nom' => 'Un')), 'couleursMolette' => array(array('tag' => '1', 'nom' => 'Un')), 'stylesVu' => array(array('tag' => '1', 'nom' => 'Un')), 'stylesSpectre' => array(array('tag' => '1', 'nom' => 'Un')));
	try { $quoi($eq); } catch (Throwable $e) { return array(strpos($e->getMessage(), 'Lecture seule : rien ne se modifie') === 0 ? 'refus' : 'autre', count($eq->api->ordres)); }
	return array('fait', count($eq->api->ordres) > 0);
};
$commandeEcran = function ($l) { return function ($eq) use ($l) { $c = new eversoloCmdEcran(); $c->l = $l; $c->eq = $eq; $c->execute(array('select' => '1', 'slider' => 40)); }; };
foreach (eversoloCmd::COMMANDES_ECRAN as $l) { verifier('Lecture seule : commande ' . $l . ' refusée, rien n\'est demandé au lecteur', array('refus', 0), $essaiEcran(0, $commandeEcran($l))); }
foreach (array('ecran_on', 'ecran_off', 'luminosite_ecran_regler', 'luminosite_molette_regler', 'style_vu_choisir', 'style_spectre_choisir', 'theme_molette_choisir', 'couleur_molette_choisir') as $l) { verifier('Playlists et écran : commande ' . $l . ' envoyée', array('fait', true), $essaiEcran('playlists', $commandeEcran($l))); }
foreach (array('pause' => 0, 'volume_regler' => 0, 'mode_lecture_choisir' => 0) as $l => $x) { verifier('Lecture seule : ' . $l . ' reste possible', true, $essaiEcran(0, $commandeEcran($l))[0] !== 'refus'); }
$listes = array('radio en favori' => function ($eq) { $eq->radiosFavori('abc', true); }, 'radio Laut.fm en favori' => function ($eq) { $eq->lautFavori('essai'); }, 'abonnement à un podcast' => function ($eq) { $eq->podcastAbonner('x', true); },
	'favori de la bibliothèque' => function ($eq) { $eq->retirerFavori('biblio', 3); }, 'écran de veille' => function ($eq) { $eq->veilleEcrire('duree', '1'); });
foreach ($listes as $nom => $quoi) {
	verifier('Lecture seule : ' . $nom . ', refusé', array('refus', 0), $essaiEcran(0, $quoi));
	verifier('Playlists et écran : ' . $nom . ', permis', true, $essaiEcran('playlists', $quoi)[0] !== 'refus');
}
$eqs->niveau = 1;
if (!function_exists('isConnect')) { function isConnect($p = '') { return true; } }
verifier('réglages : refusés à une personne connectée sans droit', false, $eqs->reglagesModifiables() || $eqs->playlistsModifiables());
$eqs->droit = true;
verifier('réglages : permis à une personne connectée avec droit', true, $eqs->reglagesModifiables());
$cat = json_decode(file_get_contents(__DIR__ . '/../core/config/commands.json'), true);
$style = array_filter($cat['commandes'] ?? reset($cat), function ($c) { return isset($c['capacite']) && $c['capacite'] === 'styleSonore'; });
verifier('style : 2 infos et 4 actions (actions réservées au mode modification)', array(6, 4), array(count($style), count(array_filter($style, function ($c) { return !empty($c['modifiable']) && $c['type'] === 'action'; }))));
$q = $api->getQualitesStreaming('qobuz');
verifier('qualité : 5 niveaux, HiRes coché', array(5, 'highres', 4), array(count($q['liste']), $q['liste'][4]['qualite'], $q['choisi']));
$q = $api->getQualitesStreaming('radioparadise');
verifier('qualité : Radio Paradise a ses valeurs 0 à 4', array('0', 'Low (32k)'), array($q['liste'][0]['qualite'], $q['liste'][0]['titre']));
$refus = false;
try { $api->choisirQualiteStreaming('qobuz', 'bad value!'); } catch (Exception $e2) { $refus = true; }
verifier('qualité : valeur de forme invalide refusée', true, $refus);
verifier('qualité : choix accepté', 200, $api->choisirQualiteStreaming('qobuz', 'lossless')['status']);
@unlink(sys_get_temp_dir() . '/evs-sim-mseb.json');

// Radio Paradise, Hotmix et BBC, et services cochés dans l'appli Eversolo
$rp = $api->getStationsService('radioparadise');
verifier('radios : 9 canaux Radio Paradise', array(9, '0', 'The Main Mix'), array(count($rp), $rp[0]['id'], $rp[0]['nom']));
$hm = $api->getStationsService('hotmixsdk');
verifier('radios : Hotmix lu sur deux pages (163 stations)', array(163, '163'), array(count($hm), $hm[162]['id']));
verifier('radios : BBC', array(3, 'BBC Radio 1'), array(count($bbc = $api->getStationsService('bbcradiosdk')), $bbc[0]['nom']));
verifier('radios : jamais l\'adresse d\'un flux', false, strpos(json_encode(array($rp, $hm, $bbc)), 'secret'));
$n = eversoloApi::normaliserStationsService('hotmixsdk', array('data' => array(array('id' => 5, 'name' => 'Coupée', 'enable' => false), array('id' => '../x', 'name' => 'Faux'), array('id' => 6, 'name' => 'Bonne', 'icon' => 'http://autre.invalid/a.jpg'))));
verifier('radios : station coupée ou identifiant invalide écartés, logo d\'un autre hôte refusé', array(array('id' => '6', 'nom' => 'Bonne', 'logo' => '')), array_values($n));
verifier('radios : canal lancé', true, strpos($api->lancerStationService('radioparadise', '2')['recu'], 'playRPStation?channel=2') !== false);
verifier('radios : BBC lancée', true, strpos($api->lancerStationService('bbcradiosdk', '44491')['recu'], 'playBBCMusic?id=44491') !== false);
foreach (array(array('internetradio', '2'), array('hotmixsdk', '2&x=1'), array('hotmixsdk', ''), array('hotmixsdk', '999999')) as $cas) {
	$refus = false;
	try { $api->lancerStationService($cas[0], $cas[1]); } catch (Exception $e2) { $refus = true; }
	verifier('radios : lancement refusé (' . $cas[0] . ' « ' . $cas[1] . ' »)', true, $refus);
}
/** État factice : lecteur interne qui joue $musique ; @return array état normalisé */
$jouer = function (array $musique, $duree = 0) use ($api) { return $api->normaliserEtat(array('state' => 3, 'playType' => 5, 'duration' => $duree, 'position' => 1000, 'playingMusic' => $musique + array('type' => 3))); };
$e = $jouer(array('id' => 2, 'title' => "2000's", 'artist' => 'Une chanson', 'album' => 'UN GROUPE', 'sourceType' => 37, 'hotMixId' => '2'));
verifier('radios : Hotmix reconnu, chanson et interprète remis à leur place', array(true, 'Hotmix', 'hotmixsdk:2', false, 'UN GROUPE', 'Une chanson'), array($e['radio'], $e['origine'], $e['idStation'], $e['local'], $e['artiste'], $e['album']));
$e = $jouer(array('id' => 44491, 'title' => 'BBC Radio 6 Music', 'sourceType' => 40, 'bbcRadioId' => '44491'));
verifier('radios : BBC reconnue', array(true, 'BBC Radio', 'bbcradiosdk:44491', false), array($e['radio'], $e['origine'], $e['idStation'], $e['avancePossible']));
$e = $jouer(array('id' => -7, 'title' => 'T', 'artist' => 'A', 'album' => 'B', 'sourceType' => 16, 'rpChannel' => '2', 'streamId' => 'radioparadise'), 645005);
verifier('radios : Radio Paradise reconnue, durée de la chanson gardée', array(true, 'Radio Paradise', 'radioparadise:2', 645, 'A'), array($e['radio'], $e['origine'], $e['idStation'], $e['duree'], $e['artiste']));
/** Équipement factice relié au simulateur : cache en mémoire, option « Services à masquer » au choix, actualisations de la tuile comptées */
class eversoloServicesTest extends eversolo {
	public $memoire = array(); public $masque = ''; public $tuiles = 0; public $choix = array(); public $commande = null; public $sauves = 0;
	public function getId() { return 7; }
	public function getHumanName() { return 'test'; }
	public function getApi($delai = 3.0) { return new eversoloApi('127.0.0.1', 9529, 3); }
	public function getConfiguration($k = '', $d = '') { return $k === 'servicesAffichage' ? $this->choix : ($this->masque !== '' && $k === 'masque_' . $this->masque ? '1' : $d); }
	public function setConfiguration($k, $v) { if ($k === 'servicesAffichage') { $this->choix = $v; } return $this; }
	public function save($d = false) { $this->sauves++; }
	public function getCache($k = '', $d = null) { return array_key_exists($k, $this->memoire) ? $this->memoire[$k] : $d; }
	public function setCache($k, $v = null) { $this->memoire[$k] = $v; }
	public function getCmd($t = null, $l = null, $v = null, $m = false) { return $l === 'service_choisir' ? $this->commande : null; }
	public function refreshWidget() { $this->tuiles++; }
	public function rafraichir($a = true, $b = false, $c = null) { return true; }
	/** Coche ces services dans l'appli (simulateur) et relit la liste ; @return array étiquettes des radios puis du streaming */
	public function cocher(array $tags) {
		file_put_contents(sys_get_temp_dir() . '/evs-sim-services.json', json_encode(array('musicservice' => $tags)));
		unset($this->memoire['etiquettesServices']);
		$g = $this->lirePlateformes();
		return array(array_column($g['radio'], 'tag'), array_column($g['streaming'], 'tag'));
	}
}
$eqr = new eversoloServicesTest();
verifier('services : cochés dans l\'appli = affichés', array(array('internetradio', 'radioparadise', 'hotmixsdk'), array('qobuz')), $eqr->cocher(array('qobuz', 'internetradio', 'radioparadise', 'hotmixsdk')));
verifier('services : premier relevé, tuile non actualisée', 0, $eqr->tuiles);
verifier('services : décoché = retiré, coché = ajouté', array(array('internetradio', 'bbcradiosdk'), array('qobuz', 'deezer')), $eqr->cocher(array('qobuz', 'deezer', 'internetradio', 'bbcradiosdk')));
verifier('services : tuile actualisée une fois', 1, $eqr->tuiles);
$eqr->cocher(array('qobuz', 'nouveausdk'));
$inconnu = end($eqr->memoire['plateformes']['streaming']);
verifier('services : inconnu du plugin, affiché grisé', array('Nouveau', false, true), array($inconnu['nom'], $inconnu['configure'], $inconnu['annonce']));
verifier('services : liste vide = rien n\'est retiré', true, count($eqr->cocher(array())[1]) > 5);
verifier('services : « radio » coché garde Internet Radio', array('internetradio', 'radioparadise'), $eqr->cocher(array('radio', 'radioparadise'))[0]);
verifier('services : nouveau service classé d\'après son nom', array('radio', 'podcast', 'streaming'), array(eversoloApi::typeService('superradiosdk'), eversoloApi::typeService('xpodcasts'), eversoloApi::typeService('nouveausdk')));
$eqr->masque = 'hotmixsdk';
verifier('services : option « à masquer » en plus des coches', array('radioparadise'), $eqr->cocher(array('radioparadise', 'hotmixsdk'))[0]);
$refus = false;
try { $eqr->radiosService('hotmixsdk'); } catch (Exception $e2) { $refus = true; }
verifier('radios : service masqué refusé', true, $refus);
$eqr->memoire['radioStation'] = 'radioparadise:2';
$html = eversolo::htmlStationsRadio($eqr->radiosService('radioparadise'));
verifier('radios : 9 lignes, sans étoile, logos relayés par Jeedom', array(9, 0, 9), array(substr_count($html, 'data-evs-rb-id='), substr_count($html, 'data-evs-rb-fav='), substr_count($html, 'action=imageExterne')));
verifier('radios : aucune adresse web dans les liens des logos', 0, preg_match('/ajax\.php\?[^"]*(?:https?%3A|https?:)/i', $html));

// Fenêtre « Services affichés sur la tuile » : six listes, choix enregistrés, effet sur la tuile et sur « Ouvrir un service »
/** Commande factice : garde sa liste de choix */
class cmdListeTest { public $liste = ''; public function getConfiguration($k, $d = '') { return $this->liste; } public function setConfiguration($k, $v) { $this->liste = $v; } public function save() {} }
$familles = array('musicservice' => array('qobuz', 'amazon', 'radio', 'radioparadise', 'podcastsdk'), 'musicapp' => array('applemusic', 'qobuzbtmusic', 'spotifymusic'), 'musicconnect' => array('airplay', 'spotifyconnect', 'nouveauconnect'), 'musiccloud' => array('upnp', 'everplex'));
file_put_contents(sys_get_temp_dir() . '/evs-sim-services.json', json_encode($familles));
$eqs = new eversoloServicesTest();
$eqs->masque = 'amazon'; // ancienne case « Services à masquer »
$eqs->commande = new cmdListeTest();
$r = $eqs->listesServices(true);
$parCle = array_column($r['listes'], null, 'cle');
$cles = function ($type) use (&$parCle) { return array_map(function ($e) { return $e['cle'] . '=' . intval($e['affiche']); }, $parCle[$type]['elements']); };
verifier('fenêtre des services : six listes, sans erreur, heure du relevé', array(array('streaming', 'radio', 'podcast', 'app', 'connect', 'cloud'), '', true), array(array_keys($parCle), $r['erreur'], time() - $r['lu'] < 5));
verifier('fenêtre des services : streaming, ancienne case « masquer » reprise', array('service:qobuz=1', 'service:amazon=0'), $cles('streaming'));
verifier('fenêtre des services : radios dans l\'ordre du lecteur, « radio » = Internet Radio', array('service:internetradio=1', 'service:radioparadise=1'), $cles('radio'));
verifier('fenêtre des services : Connect en entier (même décoché dans l\'appli), Cloud coché, non affichés par défaut', array(array('connect:airplay=0', 'connect:dlna=0', 'connect:naaconnect=0', 'connect:nouveauconnect=0', 'connect:qobuzconnect=0', 'connect:roonready=0', 'connect:spotifyconnect=0', 'connect:squeezelite=0', 'connect:tidalconnect=0'), array('cloud:everplex=0', 'cloud:upnp=0')), array(call_user_func(function ($l) { sort($l); return $l; }, $cles('connect')), call_user_func(function ($l) { sort($l); return $l; }, $cles('cloud'))));
verifier('fenêtre des services : applications installées et cochées, Eversolo comprises', array('app:com.apple.android.music=1', 'app:com.qobuz.music=1', 'app:com.eversolo.eversolocd=1', 'app:com.eversolo.listen.app=1', 'app:com.eversolo.mycollection.app=1'), $cles('app'));
verifier('fenêtre des services : installée mais décochée, puis non installées', array(array('Décochés dans l\'appli Eversolo', array('Amazon Music')), 11), array(array_values($parCle['app']['replies'][0]), count($parCle['app']['replies'][1]['noms'])));
verifier('fenêtre des services : décochés repliés', true, in_array('Deezer', $parCle['streaming']['replies'][0]['noms'], true));
verifier('« Ouvrir un service » : applications affichées seulement', false, strpos($eqs->commande->liste, 'com.amazon.mp3'));
$avant = $eqs->tuiles;
$eqs->enregistrerServicesAffiches(array('service:amazon' => 1, 'service:internetradio' => 0, 'app:com.qobuz.music' => 0, 'connect:airplay' => 1));
verifier('choix : enregistrés, tuile redessinée une fois', array(1, $avant + 1, array('service:amazon' => 1, 'service:internetradio' => 0, 'app:com.qobuz.music' => 0, 'connect:airplay' => 1)), array($eqs->sauves, $eqs->tuiles, $eqs->choix));
$parCle = array_column($eqs->listesServices()['listes'], null, 'cle');
verifier('choix : priment sur l\'ancienne case', array('service:qobuz=1', 'service:amazon=1'), $cles('streaming'));
verifier('choix : Internet Radio masquée tout de suite, sans relire le lecteur', array(false, true), array($eqs->internetRadioDisponible(), $eqs->radioServiceDisponible('radioparadise')));
verifier('choix : application retirée de la commande, toujours acceptée pour un scénario', array(false, true), array(strpos($eqs->commande->liste, 'com.qobuz.music'), $eqs->trouverElement('services', 'com.qobuz.music') !== null));
$eqs->enregistrerServicesAffiches(array('service:internetradio' => 1));
verifier('choix : remis, les autres gardés', array(true, 4, 0), array($eqs->internetRadioDisponible(), count($eqs->choix), $eqs->choix['app:com.qobuz.music']));
foreach (array('famille inconnue' => array('autre:x' => 1), 'clé dangereuse' => array('service:a"b' => 1), 'valeur' => array('service:qobuz' => 'oui'), 'liste sans clé' => array('x')) as $nom => $mauvais) {
	$refus = false;
	try { $eqs->enregistrerServicesAffiches($mauvais); } catch (Exception $e3) { $refus = true; }
	verifier('choix refusé : ' . $nom, array(true, 4), array($refus, count($eqs->choix)));
}
/** Lecteur éteint : adresse sans serveur */
class eversoloEteintTest extends eversoloServicesTest { public function getApi($delai = 3.0) { return new eversoloApi('127.0.0.1', 9, 1); } }
$eteint = new eversoloEteintTest();
$eteint->memoire = $eqs->memoire; $eteint->memoire['etiquettesServices']['lu'] = 1000;
$r = $eteint->listesServices(true);
verifier('lecteur éteint : dernières listes connues et message', array(1000, true, 2), array($r['lu'], $r['erreur'] !== '', count(array_column($r['listes'], null, 'cle')['streaming']['elements'])));

// Icônes : chaque service, récepteur, serveur et application connu a la sienne, présente dans les sprites du plugin
$sprites = file_get_contents(__DIR__ . '/../core/template/eversolo-services.svg') . file_get_contents(__DIR__ . '/../core/template/eversolo-icones.svg');
$iconesConnues = array('applis' => 'evs-applis', 'cloud' => 'evs-cloud', 'file' => 'evs-file-attente');
foreach (array_keys(eversoloApi::SERVICES_MASQUABLES) as $tag) { $iconesConnues[$tag] = eversoloServices::iconeService($tag); }
foreach (array_keys(eversoloServices::APPLIS) as $paquet) { $iconesConnues[$paquet] = eversoloServices::iconeAppli($paquet); }
foreach (eversoloServices::CONNECT + eversoloServices::CLOUD as $tag => $infos) { $iconesConnues[$tag] = $infos[1]; }
foreach (array_keys(eversoloApi::REGLES_ICONES_SERVICES) as $icone) { $iconesConnues[$icone] = $icone; }
verifier('icônes : toutes dans les sprites', array(), array_values(array_filter($iconesConnues, function ($i) use ($sprites) { return substr_count($sprites, '<symbol id="' . $i . '"') !== 1; })));
verifier('icônes : plus d\'icône générique, sauf le micro des podcasts', array('podcastsdk'), array_keys(array_intersect($iconesConnues, array('evs-service', 'evs-radio', 'evs-podcast', 'evs-nas', 'evs-svc-connect'))));
verifier('icônes : d\'après le nom du service en cours', array('evs-svc-hotmix', 'evs-svc-bbcradio', 'evs-svc-soundcloud', 'evs-svc-lautfm', ''), array_map(function ($n) { return eversoloApi::symboleService('', $n); }, array('Hotmix', 'BBC Radio', 'SoundCloud', 'Laut.fm', 'Bibliothèque')));

// « Afficher la pochette » selon le format de la tuile : mêmes choix dans la page (EVS_POCHETTES) et côté serveur
$page = file_get_contents(__DIR__ . '/../desktop/js/eversolo.js');
foreach (array('complete' => array(1, 0), 'mini' => array(2, 0), 'mini_mobile' => array(1, 2, 0), 'mini_faible' => array(1, 2, 0)) as $format => $choix) {
	preg_match('/^  ' . $format . ': \\[(.*)\\],?$/m', $page, $m);
	preg_match_all("/\\['([012])', /", isset($m[1]) ? $m[1] : '', $proposes);
	verifier('pochette : choix proposés, ' . $format, $choix, array_map('intval', $proposes[1]));
	verifier('pochette : choix gardés, ' . $format, $choix, array_map(function ($v) use ($format) { return eversolo::choixPochette($format, $v); }, $choix));
	verifier('pochette : équipement sans choix ou choix d\'un autre format, ' . $format, array($choix[0], $choix[0], true), array(eversolo::choixPochette($format, ''), eversolo::choixPochette($format, 'x'), in_array(eversolo::choixPochette($format, '1'), $choix, true) && in_array(eversolo::choixPochette($format, '2'), $choix, true)));
}

// Récepteurs (AirPlay, Spotify Connect…) : boutons de la tuile, indice du lecteur, bascule et retour
verifier('récepteur : indice sans titre, artiste ni adresse', 'Shairport Sync LMS', eversoloApi::indiceRecepteur(array('playTypeSubtitle' => 'Shairport Sync', 'title' => 'Spotify', 'sourceUrl' => 'http://x/y', 'isLMS' => true)));
verifier('récepteur : reconnu', array('airplay', 'spotifyconnect', 'naaconnect', '', ''), array_map(array('eversoloServices', 'recepteurReconnu'), array('Shairport Sync', 'spotify', 'NAA 5', 'Banaat', '')));
/** Équipement factice : garde la valeur de la commande info « Récepteur en cours » */
class eversoloRecepteurTest extends eversoloServicesTest {
	public $recepteur = '';
	public function checkAndUpdateCmd($l, $v, $d = null, ...$a) { if ($l === 'recepteur') { $this->recepteur = $v; } }
	/** Un relevé du lecteur (type de lecture, statut, indice, position de l'écran) ; @return string récepteur affiché */
	public function releve($type, $statut, $indice = '', $position = null) {
		$f = new ReflectionMethod('eversolo', 'majRecepteur'); $f->setAccessible(true);
		$f->invoke($this, array('typeLecture' => $type, 'statut' => $statut, 'indiceRecepteur' => $indice, 'positionEcran' => $position));
		return $this->recepteur;
	}
}
$rec = new eversoloRecepteurTest();
$rec->memoire = $eqs->memoire; $rec->choix = array('connect:airplay' => 1);
verifier('récepteur : un bouton par élément choisi', array(array('connect:airplay'), array()), array(array_column($rec->elementsCategorie('connect'), 'cle'), $rec->elementsCategorie('cloud')));
verifier('récepteur : lecture externe sans indice, seul récepteur choisi', array('', 'AirPlay', 'Spotify Connect'), array($rec->releve(5, 'Lecture'), $rec->releve(6, 'Lecture'), $rec->releve(6, 'Lecture', 'spotify')));
$rec->choix['connect:qobuzconnect'] = 1;
verifier('récepteur : deux choisis et aucun indice = flux externe ; DLNA par le type', array(eversoloServices::RECEPTEUR_INCONNU, 'DLNA'), array($rec->releve(6, 'Lecture'), $rec->releve(7, 'Lecture')));
$rec->choisirRecepteur('connect:qobuzconnect');
verifier('récepteur : choisi dans Jeedom, en attente puis en lecture', array('Qobuz Connect', 'Qobuz Connect', 'Qobuz Connect'), array($rec->recepteur, $rec->releve(5, 'Arrêt'), $rec->releve(6, 'Lecture')));
$rec->memoire['recepteurMode']['depuis'] = time() - 20;
verifier('récepteur : le lecteur relance sa musique, la tuile revient', array('', null), array($rec->releve(5, 'Lecture'), $rec->memoire['recepteurMode']));
$rec->choisirRecepteur('connect:airplay'); $rec->memoire['recepteurMode']['depuis'] = time() - 2000;
verifier('récepteur : attente sans lecture limitée', '', $rec->releve(5, 'Pause'));
$rec->choisirRecepteur('connect:airplay'); $rec->choisirRecepteur('aucun');
verifier('récepteur : « Revenir au lecteur » pendant une pause externe, puis reprise', array('', '', true), array($rec->recepteur, $rec->releve(6, 'Pause'), $rec->releve(6, 'Lecture') !== ''));
$refus = false;
try { $rec->choisirRecepteur('connect:tidalconnect'); } catch (Exception $e3) { $refus = true; }
verifier('récepteur : non choisi dans la fenêtre des services, refusé', true, $refus);
// Application ouverte sur le lecteur : la tuile la montre comme un récepteur, jusqu'au retour de la musique du lecteur ou de son menu
$rec->memoire['applisClassees'] = array('installes' => array(array('paquet' => 'com.spotify.music', 'nom' => 'Spotify', 'icone' => ''), array('paquet' => 'org.exemple.radio', 'nom' => 'Exemple', 'icone' => '')), 'eversolo' => array(array('paquet' => 'com.eversolo.eversolocd', 'nom' => 'CD Player', 'icone' => '')));
$rec->memoire['recepteurMode'] = null;
$ouvrir = function ($age = 0) use ($rec) { $rec->choisirApplication('com.spotify.music'); $rec->memoire['recepteurMode']['depuis'] = time() - $age; return $rec->recepteur; };
verifier('application : affichée dès l\'ouverture, puis en attente', array('Spotify', true, 'Spotify', 'Spotify'), array($ouvrir(), $rec->applicationAffichee(), $rec->releve(5, 'Pause'), $rec->releve(5, 'Lecture')));
verifier('application : elle joue, même si le lecteur dit « spotify » ; AirPlay nommé passe devant', array('Spotify', 'Spotify', 'AirPlay'), array($rec->releve(6, 'Lecture'), $rec->releve(6, 'Lecture', 'spotify'), $rec->releve(6, 'Lecture', 'Shairport Sync')));
$ouvrir(20);
verifier('application : type de lecture inconnu, elle reste ; musique du lecteur, elle s\'en va', array('Spotify', '', false), array($rec->releve(9, 'Lecture'), $rec->releve(5, 'Lecture'), $rec->applicationAffichee()));
$ouvrir(3);
verifier('application : menu du lecteur vu pendant l\'ouverture, sans effet', array('Spotify', 'Spotify'), array($rec->releve(5, 'Pause', '', 'menu'), $rec->releve(5, 'Pause', '', 'pochette')));
$ouvrir(20);
verifier('application : menu du lecteur après l\'avoir vue à l\'écran, elle est quittée', array('Spotify', 'Spotify', ''), array($rec->releve(5, 'Pause', '', 'menu'), $rec->releve(5, 'Pause', '', 'pochette'), $rec->releve(5, 'Pause', '', 'menu')));
$ouvrir(); $rec->choisirRecepteur('aucun');
verifier('application : « Revenir au lecteur » ; paquet inconnu sans effet', array('', false, ''), array($rec->recepteur, $rec->applicationAffichee(), (function () use ($rec) { $rec->choisirApplication('com.inconnu'); return $rec->recepteur; })()));
/** Lecteur factice : garde l'ordre des ordres reçus ; $lit : musique du lecteur en cours */
class eversoloApiAppli extends eversoloApi {
	public $ordres = array(); public $lit = true; public $type = 5; public $bascule = false;
	public function __construct() {}
	public function requete($chemin, $parametres = array()) {
		if (strpos($chemin, 'getState') !== false) { return array('state' => $this->lit ? 3 : 4, 'playType' => $this->type, 'vuDisplayMode' => -1, 'spDisplayMode' => -1); }
		$this->ordres[] = basename($chemin) . ':' . implode(',', $parametres);
		if (in_array('Key.MediaPause', $parametres, true)) { $this->lit = false; }
		if ($this->bascule && strpos($chemin, 'playOrPause') !== false) { $this->lit = !$this->lit; }
		return array('status' => 200);
	}
}
/** Commande action jouée comme un clic sur la tuile */
class eversoloCmdAppli extends eversoloCmd {
	public $l; public $eq;
	public function getType() { return 'action'; } public function getLogicalId() { return $this->l; } public function getName() { return $this->l; } public function getEqLogic() { return $this->eq; }
}
class eversoloAppliTest extends eversoloRecepteurTest { public $api; public function getApi($delai = 3.0) { return $this->api; } public function fichierVerrou() { return sys_get_temp_dir() . '/evs-appli-verrou'; } }
$jouer = function ($commande, $choix, $lit, $mode = null, $type = 5) use ($rec) {
	$eq = new eversoloAppliTest(); $eq->memoire = $rec->memoire; $eq->choix = $rec->choix; $eq->api = new eversoloApiAppli(); $eq->api->lit = $lit; $eq->api->type = $type; $eq->memoire['recepteurMode'] = $mode;
	$eq->memoire['services'] = array(array('tag' => 'com.spotify.music', 'nom' => 'Spotify'), array('tag' => 'com.eversolo.eversolocd', 'nom' => 'CD Player'));
	$c = new eversoloCmdAppli(); $c->l = $commande; $c->eq = $eq; $c->execute(array('select' => $choix));
	return array($eq->api->ordres, $eq->recepteur);
};
verifier('application : musique du lecteur en pause, puis ouverture, et la tuile suit', array(array('sendkey:Key.MediaPause', 'openApp:com.spotify.music'), 'Spotify'), $jouer('service_choisir', 'com.spotify.music', true));
verifier('application d\'Eversolo : la musique continue et la tuile la garde ; sans musique, la tuile la montre', array(array(array('openApp:com.eversolo.eversolocd'), ''), array(array('openApp:com.eversolo.eversolocd'), 'CD Player')), array($jouer('service_choisir', 'com.eversolo.eversolocd', true), $jouer('service_choisir', 'com.eversolo.eversolocd', false)));
verifier('« Revenir au lecteur » : touche Accueil depuis une application, rien depuis un récepteur', array(array(array('sendkey:Key.Home'), ''), array(array(), '')), array($jouer('recepteur_choisir', 'aucun', false, array('cle' => 'appli:com.spotify.music', 'nom' => 'Spotify', 'depuis' => time())), $jouer('recepteur_choisir', 'aucun', false, array('cle' => 'connect:airplay', 'nom' => 'AirPlay', 'depuis' => time()))));
// Récepteur choisi pendant une application : elle est mise en pause et la tuile passe sur lui ; déjà en pause, rien n'est envoyé ; lecture du téléphone jamais touchée
verifier('AirPlay choisi : application en pause par une seule bascule, téléphone laissé tranquille', array(array(array('playOrPause:', 'getInputAndOutputList:'), 'AirPlay'), array(array('getInputAndOutputList:'), 'AirPlay'), array(array('getInputAndOutputList:'), 'AirPlay')),
	array($jouer('recepteur_choisir', 'connect:airplay', true, null, 8), $jouer('recepteur_choisir', 'connect:airplay', false, null, 8), $jouer('recepteur_choisir', 'connect:airplay', true, null, 6)));
// Une application joue (type 8) : un seul ordre, jamais de seconde bascule (reprise : test_ailleurs.php) ; rien si elle est déjà dans l'état demandé ; musique du lecteur : touche officielle, comme avant
$ordres = function ($commande, $lit, $type) use ($jouer) { return $jouer($commande, '', $lit, null, $type)[0]; };
verifier('application : pause, suivant et précédent', array(array('playOrPause:'), array('playNext:'), array('playLast:')), array($ordres('pause', true, 8), $ordres('suivant', true, 8), $ordres('precedent', true, 8)));
verifier('application déjà en pause ou en lecture : rien n\'est envoyé', array(array(), array()), array($ordres('pause', false, 8), $ordres('lecture', true, 8)));
verifier('musique du lecteur : touche Pause, sans bascule si elle suffit ; touche Lecture ignorée, bascule', array(array('sendkey:Key.MediaPause'), array('sendkey:Key.MediaPlay', 'playOrPause:')), array($ordres('pause', true, 5), $ordres('lecture', false, 5)));
// Touche Lecture sans effet (DMP-A10) : attendue une fois, puis la bascule part tout de suite ; la touche Pause, qui agit, rend la main dès que l'état change
$appuis = function (array $commandes, $memoire = array()) use ($rec) {
	$eq = new eversoloAppliTest(); $eq->memoire = $memoire + $rec->memoire; $eq->choix = $rec->choix; $eq->api = new eversoloApiAppli(); $eq->api->lit = false; $eq->api->bascule = true; $eq->memoire['recepteurMode'] = null;
	$r = array();
	foreach ($commandes as $commande) {
		$c = new eversoloCmdAppli(); $c->l = $commande; $c->eq = $eq; $eq->api->ordres = array(); $debut = microtime(true); $c->execute();
		$r[] = array($eq->api->ordres, $eq->api->lit, microtime(true) - $debut < 0.4);
	}
	return $r;
};
$lente = array(array('sendkey:Key.MediaPlay', 'playOrPause:'), true, false); $directe = array(array('playOrPause:'), true, true); $pause = array(array('sendkey:Key.MediaPause'), false, true);
verifier('Lecture, Pause, Lecture : la touche sans effet n\'est essayée qu\'une fois', array($lente, $pause, $directe), $appuis(array('lecture', 'pause', 'lecture')));
verifier('touche sans effet notée depuis plus d\'une semaine : essayée de nouveau', array($lente), $appuis(array('lecture'), array('touchesIgnorees' => array('Key.MediaPlay' => time() - 604801))));
// Entrée choisie, puis « Suivant » : un seul ordre chacun, sans relire les entrées, l'écran ni les réglages (le démon le fait ensuite)
$eq = new eversoloAppliTest(); $eq->memoire = $rec->memoire; $eq->choix = $rec->choix; $eq->api = new eversoloApiAppli(); $eq->memoire['entrees'] = array(array('index' => 2, 'tag' => 'SPDIF', 'nom' => 'Optique 1'));
foreach (array('source_choisir', 'suivant') as $l) { $c = new eversoloCmdAppli(); $c->l = $l; $c->eq = $eq; $c->execute(array('select' => 'SPDIF')); }
verifier('entrée choisie puis « Suivant » : aucune lecture en plus', array(2, 'playNext:'), array(count($eq->api->ordres), end($eq->api->ordres)));
// Pas de volume cumulés par la tuile : une seule commande pour plusieurs pas, bornée ; une commande lente est notée au journal
class eversoloVolumeTest extends eversoloAppliTest { public $pas = array(); public function changerVolume($api, $sens) { $this->pas[] = $sens; } }
$pasDe = function ($commande, $options) {
	$eq = new eversoloVolumeTest(); $eq->api = new eversoloApiAppli(); $c = new eversoloCmdAppli(); $c->l = $commande; $c->eq = $eq; $c->execute($options);
	return $eq->pas;
};
verifier('volume : un pas, plusieurs, valeur absurde', array(array(1), array(-1), array(6), array(-9), array(1), array(40)), array($pasDe('volume_monter', null), $pasDe('volume_baisser', array()),
	$pasDe('volume_monter', array('pas' => 6)), $pasDe('volume_baisser', array('pas' => '9')), $pasDe('volume_monter', array('pas' => -3)), $pasDe('volume_monter', array('pas' => 5000))));
$dessins = eversoloServices::pochettes(array(array('cle' => 'appli:com.spotify.music', 'nom' => 'Spotify', 'icone' => 'evs-svc-spotify'), array('cle' => 'appli:org.exemple.radio', 'nom' => 'Exemple', 'icone' => 'evs-service')));
verifier('application : pochette à ses couleurs, logo du lecteur si le plugin n\'a pas son icône', array(array('applis', '#1fb457', false), array('applis', 'org.exemple.radio')), array(array($dessins['Spotify']['famille'], $dessins['Spotify']['haut'], isset($dessins['Spotify']['paquet'])), array($dessins['Exemple']['famille'], $dessins['Exemple']['paquet'])));
@unlink(sys_get_temp_dir() . '/evs-sim-services.json');

exec('rm -rf ' . escapeshellarg($racine));
echo $echecs === 0 ? "Tous les tests sont passés\n" : "$echecs échec(s)\n";
exit($echecs === 0 ? 0 : 1);
