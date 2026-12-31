<?php
/* This file is part of Jeedom.
*
* Jeedom is free software: you can redistribute it and/or modify
* it under the terms of the GNU General Public License as published by
* the Free Software Foundation, either version 3 of the License, or
* (at your option) any later version.
*
* Jeedom is distributed in the hope that it will be useful,
* but WITHOUT ANY WARRANTY; without even the implied warranty of
* MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
* GNU General Public License for more details.
*
* You should have received a copy of the GNU General Public License
* along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
*/

/*
 * Sauvegarde et restauration du plugin.
 * Un fichier .json par sauvegarde, dans data/eversolo/sauvegardes-plugin de Jeedom (hors du plugin : il reste quand le plugin est supprimé), gardé 3 mois.
 * Contenu : pour chaque équipement, ses options, services affichés, réveil et favoris ; les templates personnels (leur ZIP en base64) et les caches.
 *
 * Jamais dans le fichier : les commandes Jeedom, recréées avec l'équipement, la clé Tavily (à garder ailleurs, elle est effacée avec le plugin), ce qui est dans le lecteur (playlists, profils DSP), et les derniers titres
 * par service, dont les adresses contiennent un jeton. L'adresse d'un titre Amazon Music favori y reste chiffrée par ce Jeedom.
 */

require_once __DIR__ . '/eversoloFavoris.class.php';
require_once __DIR__ . '/eversoloParoles.class.php';
require_once __DIR__ . '/eversoloTemplates.class.php';

class eversoloSauvegarde {

	const FORMAT = 'eversolo-sauvegarde';
	const VERSION = 1;
	/** Durée de conservation (strtotime) ; la plus récente est toujours gardée */
	const CONSERVATION = '-3 months';
	/** Taille permise d'un fichier, et part des paroles (octets) */
	const MAX_OCTETS = 52428800;
	/* Nettoyage à la demande : sauvegardes automatiques gardées pour chaque équipement */
	const AUTOMATIQUES = 3;
	/* Après « Tout effacer », durée (secondes) sans sauvegarde automatique : le temps de supprimer le plugin */
	const PAUSE_SAUVEGARDE = 3600;
	const MAX_PAROLES = 8388608;
	/** Nom d'un fichier : date, heure, origine (lettre de MOTIFS) et suite au hasard, impossible à deviner depuis le web */
	const NOM = '/^eversolo-([0-9]{8})-([0-9]{6})-([mrsi])-[0-9a-f]{12}\.json$/D';
	/** Origine d'une sauvegarde */
	const MOTIFS = array('m' => '', 'r' => 'avant une restauration', 's' => 'avant la suppression d\'un équipement', 'i' => 'venue de l\'ordinateur');

	/** Options de l'équipement mises dans la sauvegarde ; leurs valeurs sont recontrôlées par eversolo::preSave */
	const OPTIONS = array('actionFile', 'affichage', 'afficherPochette', 'afficheurAnime', 'animation', 'appuiMuet', 'barresNavigateur', 'couleur', 'flechesTemplate', 'fonduDebutDuree', 'fonduEtat', 'fonduFinDuree',
		'fonduMode', 'formatBoutons', 'formatTuile', 'imageEquipement', 'infobullesDoigt', 'intervalle', 'liaisonManuelle', 'libellesHaut', 'masquerRadiosRisque', 'modeKaraoke', 'parolesLrclib', 'parolesPolice',
		'parolesTaille', 'pasVolumeDb', 'pasVolumePourcent', 'pleinEcranPivote', 'pochetteBluetooth', 'recopieEcran', 'recopieQualite', 'recopieTouches', 'reglagesModifiables', 'reveilProgressif', 'tailleListe',
		'template', 'uniteVolume', 'variante', 'veilleEmpecher');
	/** Champs de la page de l'équipement qui ne sont pas des options : relevés sur le lecteur, ou traités à part (adresse, commande d'allumage) */
	const HORS_OPTIONS = array('allumageDistance', 'capacitesDetectees', 'cmdAllumageSecondaire', 'firmware', 'ip', 'liaisonDetectee', 'liaisonSousReseau', 'mac', 'modele', 'port');

	/** Dossier de remplacement, pour les tests seulement */
	public static $dossierTest = null;

	/* ------------------------------------------------------------ Fichiers gardés sur Jeedom ------------------------------------------------------------ */

	/** Dossier des sauvegardes ; @return string chemin absolu (sans barre finale) */
	public static function dossier() {
		return self::$dossierTest !== null ? self::$dossierTest : __DIR__ . '/../../../../data/eversolo/sauvegardes-plugin';
	}

	/** Chemin d'une sauvegarde gardée ; @param string $nom nom de fichier (liste) ; @return string ; @throws Exception nom inconnu */
	public static function chemin($nom) {
		$f = self::dossier() . '/' . $nom;
		if (!is_string($nom) || preg_match(self::NOM, $nom) !== 1 || !is_file($f)) {
			throw new Exception(__('Cette sauvegarde n\'existe plus.', __FILE__));
		}
		return $f;
	}

	/** Date d'une sauvegarde d'après son nom ; @param string $nom ; @return int heure Unix */
	private static function date($nom) {
		preg_match(self::NOM, $nom, $m);
		$d = DateTime::createFromFormat('YmdHis', $m[1] . $m[2]);
		return $d === false ? 0 : $d->getTimestamp();
	}

	/** Nom d'un équipement et son modèle, tels qu'on les montre ; @param mixed $l nom, modele ; @return string « Salon (DMP-A10) », '' si inconnu */
	private static function nomLecteur($l) {
		$texte = function ($cle) use ($l) { return is_string($l[$cle] ?? null) ? trim(mb_substr($l[$cle], 0, 80)) : ''; };
		return $texte('nom') . ($texte('modele') !== '' ? ' (' . $texte('modele') . ')' : '');
	}

	/**
	 * Équipements d'une sauvegarde, lus dans les premières lignes du fichier : il peut être gros, et la fenêtre en montre toute une liste.
	 * @param string $chemin ; @return array equipements (noms), origine (nom de l'équipement supprimé ou restauré, '' sinon)
	 */
	private static function entete($chemin) {
		$debut = (string) @file_get_contents($chemin, false, null, 0, 65536);
		$lu = array();
		foreach (array('origine' => '\{.*?\n {4}\}', 'equipements' => '\[.*?\n {4}\]') as $cle => $motif) {
			// JSON écrit par ecrire() : un retour à la ligne suivi de quatre espaces ferme toujours une section
			$lu[$cle] = preg_match('/^ {4}"' . $cle . '": (' . $motif . ')/ms', $debut, $m) === 1 ? json_decode($m[1], true) : null;
		}
		if (!is_array($lu['equipements'])) {
			// Sauvegarde faite avant l'ajout de cet en-tête : ses équipements sont dans son contenu
			try {
				$lu['equipements'] = self::lire($chemin)['lecteurs'];
			} catch (Exception $e) {
				$lu['equipements'] = array();
			}
		}
		return array('equipements' => array_values(array_filter(array_map(array(__CLASS__, 'nomLecteur'), $lu['equipements']))), 'origine' => self::nomLecteur($lu['origine']));
	}

	/** Sauvegardes gardées, de la plus récente à la plus ancienne ; @return array liste de nom, le (jj/mm/aaaa à hh:mm), taille (texte), motif ('' : faite à la main) */
	public static function liste() {
		$liste = array();
		foreach ((array) glob(self::dossier() . '/eversolo-*.json') as $f) {
			$nom = basename($f);
			if (preg_match(self::NOM, $nom, $m) !== 1) {
				continue;
			}
			$octets = intval(@filesize($f));
			$liste[] = array('nom' => $nom, 'date' => self::date($nom), 'le' => date('d/m/Y', self::date($nom)) . ' ' . __('à', __FILE__) . ' ' . date('H:i', self::date($nom)),
				'taille' => self::taille($octets), 'motif' => self::MOTIFS[$m[3]] === '' ? '' : __(self::MOTIFS[$m[3]], __FILE__));
		}
		usort($liste, function ($a, $b) { return strcmp($b['nom'], $a['nom']); });
		return $liste;
	}

	/** Liste de la fenêtre : chaque sauvegarde avec les équipements qu'elle contient (nom et modèle), et celui qui a été supprimé ou restauré ; @return array (liste) + equipements (texte) */
	public static function listeDetaillee() {
		return array_map(function ($s) {
			$e = self::entete(self::dossier() . '/' . $s['nom']);
			if ($s['motif'] !== '' && $e['origine'] !== '') {
				$s['motif'] .= ' : ' . $e['origine'];
			}
			return $s + array('equipements' => implode(', ', $e['equipements']));
		}, self::liste());
	}

	/** Efface une sauvegarde ; @param string $nom ; @throws Exception sauvegarde inconnue, ou dossier protégé */
	public static function supprimer($nom) {
		if (!@unlink(self::chemin($nom))) {
			throw new Exception(__('Suppression impossible : le plugin ne peut pas écrire dans le dossier data/eversolo de Jeedom.', __FILE__));
		}
		log::add('eversolo', 'info', __('Sauvegarde du plugin supprimée', __FILE__) . ' : ' . $nom);
	}

	/** Taille lisible ; @param int $octets ; @return string « 412 Ko », « 1,2 Mo » */
	private static function taille($octets) {
		return $octets < 1048576 ? max(1, (int) round($octets / 1024)) . ' Ko' : str_replace('.', ',', (string) round($octets / 1048576, 1)) . ' Mo';
	}

	/**
	 * Fichiers du plugin devenus inutiles. Jamais une sauvegarde faite à la main ou venue de l'ordinateur, ni la plus récente de toutes.
	 * @return array clé (anciennes, favoris, restes, supprimes) => fichiers (chemins), noms (équipements concernés)
	 */
	private static function inutiles() {
		$r = array_fill_keys(array('anciennes', 'favoris', 'restes', 'supprimes'), array('fichiers' => array(), 'noms' => array()));
		$ids = array();
		$noms = array();
		foreach (eqLogic::byType('eversolo') as $eq) {
			$ids[] = intval($eq->getId());
			$noms[] = trim(mb_substr((string) $eq->getName(), 0, 80));
		}
		// Sauvegardes automatiques, de la plus récente à la plus ancienne : au-delà de trois par équipement, elles sont anciennes
		$vues = array();
		foreach (self::liste() as $i => $s) {
			preg_match(self::NOM, $s['nom'], $m);
			if (!in_array($m[3], array('r', 's'), true)) {
				continue;
			}
			$f = self::dossier() . '/' . $s['nom'];
			$origine = self::entete($f)['origine'];
			$vues[$origine] = ($vues[$origine] ?? 0) + 1;
			if ($i === 0) {
				continue;
			}
			if ($vues[$origine] > self::AUTOMATIQUES) {
				$r['anciennes']['fichiers'][] = $f;
			} elseif ($origine !== '' && !array_filter($noms, function ($n) use ($origine) { return $origine === $n || strpos($origine, $n . ' (') === 0; })) {
				$r['supprimes']['fichiers'][] = $f;
				$r['supprimes']['noms'][$origine] = $origine;
			}
		}
		foreach ((array) glob(eversoloFavoris::dossier() . '/*.json') as $f) {
			if (preg_match('/^([0-9]+)\.json$/D', basename($f), $m) === 1 && !in_array(intval($m[1]), $ids, true)) {
				$r['favoris']['fichiers'][] = $f;
			}
		}
		// Une écriture en cours ne dure que quelques secondes : seuls les restes de plus d'une heure comptent
		foreach ((array) glob(self::dossier() . '/.eversolo-*.json.tmp') as $f) {
			if (intval(@filemtime($f)) < time() - 3600) {
				$r['restes']['fichiers'][] = $f;
			}
		}
		return $r;
	}

	/** Ce que la fenêtre de nettoyage propose, sans aucun nom de fichier ; @return array liste de cle, nombre, octets, taille, noms (équipements supprimés) */
	public static function aNettoyer() {
		$liste = array();
		foreach (self::inutiles() as $cle => $x) {
			$octets = array_sum(array_map(function ($f) { return intval(@filesize($f)); }, $x['fichiers']));
			$liste[] = array('cle' => $cle, 'nombre' => count($x['fichiers']), 'octets' => $octets, 'taille' => self::taille($octets), 'noms' => implode(', ', $x['noms']));
		}
		return $liste;
	}

	/** Efface les fichiers inutiles des catégories choisies, cherchés de nouveau à cet instant ; @param array $cles clés de aNettoyer ; @return array effaces, refuses (int) ; @throws Exception rien de choisi */
	public static function nettoyerFichiers(array $cles) {
		$choix = array_intersect_key(self::inutiles(), array_flip(array_filter($cles, 'is_string')));
		if (count($choix) === 0) {
			throw new Exception(__('Choisissez au moins une ligne.', __FILE__));
		}
		$r = array('effaces' => 0, 'refuses' => 0);
		foreach ($choix as $x) {
			foreach ($x['fichiers'] as $f) {
				$r[@unlink($f) ? 'effaces' : 'refuses']++;
			}
		}
		log::add('eversolo', 'info', __('Nettoyage des fichiers du plugin', __FILE__) . ' (' . implode(', ', array_keys($choix)) . ') : ' . $r['effaces'] . ' ' . __('effacé(s)', __FILE__) . ', ' . $r['refuses'] . ' ' . __('refusé(s)', __FILE__));
		return $r;
	}

	/** Efface un dossier et tout son contenu, sans suivre les liens ; @param string $dossier ; bool $garder garde le dossier vide ; @return array effaces, refuses (int, fichiers) */
	private static function viderDossier($dossier, $garder = false) {
		$r = array('effaces' => 0, 'refuses' => 0);
		foreach (is_dir($dossier) && !is_link($dossier) ? array_diff((array) @scandir($dossier), array('.', '..', false)) : array() as $nom) {
			$f = $dossier . '/' . $nom;
			if (is_dir($f) && !is_link($f)) {
				$sous = self::viderDossier($f);
				$r['effaces'] += $sous['effaces'];
				$r['refuses'] += $sous['refuses'];
			} else {
				$r[@unlink($f) ? 'effaces' : 'refuses']++;
			}
		}
		if (!$garder) {
			@rmdir($dossier);
		}
		return $r;
	}

	/**
	 * Avant de supprimer le plugin, efface tout ce qu'il a écrit hors de son dossier : data/eversolo (sauvegardes faites à la main comprises), fichiers temporaires, cache.
	 * Le démon est arrêté d'abord, car il réécrirait. Jeedom efface lui-même les équipements et le dossier du plugin.
	 * @return array effaces, refuses (int), apacheRetire (bool), apache (string : commande à taper si Jeedom n'a pas pu le faire, '' sinon)
	 */
	public static function toutEffacer() {
		eversolo::deamon_stop();
		cache::set('eversolo::toutEfface', 1, self::PAUSE_SAUVEGARDE);
		$r = self::viderDossier(dirname(self::dossier()));
		$temporaire = rtrim((string) jeedom::getTmpFolder('eversolo'), '/');
		if (basename($temporaire) === 'eversolo') {
			$t = self::viderDossier($temporaire, true);
			$r = array('effaces' => $r['effaces'] + $t['effaces'], 'refuses' => $r['refuses'] + $t['refuses']);
		}
		foreach (eqLogic::byType('eversolo') as $eq) {
			$eq->effacerMemoires();
		}
		foreach (array_keys(eversoloFavoris::SERVICES) as $service) {
			cache::byKey('eversolo::numeros::' . $service)->remove();
			cache::byKey('eversolo::titres::' . $service)->remove();
		}
		eversolo::oublierPochettes();
		foreach (array('pochettes', 'numeros', 'barres') as $quoi) {
			cache::byKey('eversolo::verifies::' . $quoi)->remove();
		}
		log::add('eversolo', 'info', __('Tout effacer, avant la suppression du plugin', __FILE__) . ' : ' . $r['effaces'] . ' ' . __('effacé(s)', __FILE__) . ', ' . $r['refuses'] . ' ' . __('refusé(s)', __FILE__));
		$retire = self::retirerApache();
		return $r + array('apacheRetire' => $retire, 'apache' => self::commandeApache());
	}

	/** Retire d'Apache l'autorisation de tous les lecteurs ; @return bool vrai si elle y était et a été retirée */
	private static function retirerApache() {
		return self::commandeApache() !== '' && self::scriptApache() === 'OK';
	}

	/** Lance resources/retirer_csp.sh avec sudo ; @param string $ip un seul lecteur ('' : tous) ; @return string premier mot de sa réponse, '' si elle n'est pas reconnue (sudo refusé) */
	public static function scriptApache($ip = '') {
		$sortie = array();
		exec(system::getCmdSudo() . 'bash ' . escapeshellarg(__DIR__ . '/../../resources/retirer_csp.sh') . ($ip === '' ? '' : ' ' . escapeshellarg($ip)) . ' 2>&1', $sortie);
		$mot = (string) strtok(trim((string) end($sortie)), ' ');
		$mot = preg_match('/^[A-Z_]{2,20}$/D', $mot) === 1 ? $mot : '';
		log::add('eversolo', in_array($mot, array('OK', 'RIEN'), true) ? 'info' : 'warning', __('Autorisation du serveur web pour la recopie : retrait', __FILE__) . ' ' . ($mot !== '' ? $mot : __('refusé', __FILE__)));
		return $mot;
	}

	/** « Tout effacer » a-t-il été fait il y a moins d'une heure ? @return bool */
	public static function vientDeToutEffacer() {
		return (bool) cache::byKey('eversolo::toutEfface')->getValue(0);
	}

	/** Commande qui retire d'Apache l'autorisation de la recopie de l'écran (resources/autoriser_csp.sh) ; @param string $fichier réglage d'Apache ; @return string '' si le plugin n'y a rien laissé */
	public static function commandeApache($fichier = '/etc/apache2/conf-available/security.conf') {
		$copies = count((array) glob($fichier . '.evs-*')) > 0;
		$ajout = preg_match('~ ws://[0-9.]+:9599~', (string) @file_get_contents($fichier)) === 1;
		$etapes = array();
		if ($ajout) {
			$etapes[] = 'sudo sed -i -E \'s| ws://[0-9.]+:9599||g\' ' . $fichier . ' && sudo apache2ctl configtest && sudo systemctl reload apache2';
		}
		if ($copies) {
			$etapes[] = 'sudo rm ' . $fichier . '.evs-*';
		}
		return implode(' && ', $etapes);
	}

	/** Nombre et taille de toutes les sauvegardes gardées ; @return array nombre (int), taille (string) */
	public static function bilan() {
		$liste = self::liste();
		return array('nombre' => count($liste), 'taille' => self::taille(array_sum(array_map(function ($s) { return intval(@filesize(self::dossier() . '/' . $s['nom'])); }, $liste))));
	}

	/** Met toutes les sauvegardes dans un ZIP provisoire, à effacer par l'appelant ; @return string chemin ; @throws Exception aucune sauvegarde, ou ZIP impossible */
	public static function zipper() {
		$liste = self::liste();
		if (count($liste) === 0) {
			throw new Exception(__('Aucune sauvegarde à télécharger.', __FILE__));
		}
		$f = tempnam(sys_get_temp_dir(), 'evs');
		$z = new ZipArchive();
		$fait = $f !== false && $z->open($f, ZipArchive::OVERWRITE) === true;
		foreach ($fait ? $liste : array() as $s) {
			$fait = $z->addFile(self::dossier() . '/' . $s['nom'], $s['nom']) && $fait;
		}
		if (!$fait || !$z->close()) {
			@unlink((string) $f);
			throw new Exception(__('Le fichier ZIP n\'a pas pu être préparé : l\'espace disque manque peut-être.', __FILE__));
		}
		return $f;
	}

	/** Efface les sauvegardes de plus de 3 mois, sauf la plus récente ; @return int nombre de fichiers effacés */
	public static function nettoyer() {
		$limite = strtotime(self::CONSERVATION);
		$effacees = 0;
		foreach (array_slice(self::liste(), 1) as $s) {
			if ($s['date'] < $limite) {
				$effacees += @unlink(self::dossier() . '/' . $s['nom']) ? 1 : 0;
			}
		}
		return $effacees;
	}

	/** Écrit une sauvegarde sur Jeedom ; @param array $s contenu ; string $motif lettre de MOTIFS ; @return string nom du fichier ; @throws Exception écriture impossible */
	private static function ecrire(array $s, $motif) {
		$dossier = self::dossier();
		if (!is_dir($dossier)) {
			@mkdir($dossier, 0775, true);
		}
		// Le dossier data de Jeedom est servi par le serveur web : ces fichiers personnels ne doivent pas l'être
		if (is_dir($dossier) && !is_file($dossier . '/.htaccess')) {
			@file_put_contents($dossier . '/.htaccess', "Require all denied\n");
		}
		// En tête du fichier, avant le reste : à quels équipements il correspond (lu par entete)
		$s = array('format' => self::FORMAT, 'version' => self::VERSION, 'plugin' => $s['plugin'] ?? '', 'date' => $s['date'] ?? '', 'origine' => $s['origine'] ?? null,
			'equipements' => array_map(function ($l) { return array('nom' => $l['nom'], 'modele' => $l['modele']); }, $s['lecteurs'])) + $s;
		$texte = json_encode($s, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
		$nom = 'eversolo-' . date('Ymd-His') . '-' . $motif . '-' . bin2hex(random_bytes(6)) . '.json';
		$provisoire = $dossier . '/.' . $nom . '.tmp';
		// Écrit à part puis renommé : jamais de fichier à moitié écrit dans la liste
		if ($texte === false || @file_put_contents($provisoire, $texte) !== strlen($texte) || !@rename($provisoire, $dossier . '/' . $nom)) {
			@unlink($provisoire);
			throw new Exception(__('Sauvegarde impossible : le plugin ne peut pas écrire dans le dossier data/eversolo de Jeedom.', __FILE__));
		}
		self::nettoyer();
		return $nom;
	}

	/* ------------------------------------------------------------ Sauvegarde ------------------------------------------------------------ */

	/** Sauvegarde tout le plugin ; @param string $motif lettre de MOTIFS ; eversolo|null $origine équipement supprimé ou restauré ; @return string nom du fichier ; @throws Exception écriture impossible */
	public static function creer($motif = 'm', $origine = null) {
		$lecteurs = array();
		foreach (eqLogic::byType('eversolo') as $eq) {
			$lecteurs[] = self::lecteur($eq);
		}
		$general = array();
		foreach (array('templatesDesactives', 'servicesDecouverts', 'sourcesApprises') as $cle) {
			$general[$cle] = self::reglage($cle);
		}
		$nom = self::ecrire(array('format' => self::FORMAT, 'version' => self::VERSION, 'plugin' => eversolo::versionPlugin(), 'date' => date('c'),
			'origine' => is_object($origine) ? array('nom' => (string) $origine->getName(), 'modele' => (string) $origine->getConfiguration('modele', '')) : null, 'general' => $general, 'lecteurs' => $lecteurs,
			'templates' => self::templates(), 'caches' => self::caches()), $motif);
		log::add('eversolo', 'info', __('Sauvegarde du plugin faite', __FILE__) . ' : ' . $nom);
		return $nom;
	}

	/** Réglage commun du plugin, liste ou table ; @param string $cle clé de config ; @return array */
	private static function reglage($cle) {
		$v = config::byKey($cle, 'eversolo', array());
		$v = is_string($v) ? json_decode($v, true) : $v;
		return is_array($v) ? $v : array();
	}

	/** Réglages d'un équipement ; @param eversolo $eq ; @return array nom, modele, mac (pour le reconnaître), connexion, options, tuile, services, radios, reveil, allumage, favoris */
	private static function lecteur($eq) {
		$options = array();
		// Tableau lu en direct : pour certaines versions de Jeedom, une option à 0 passe pour vide
		$config = self::table($eq->getConfiguration());
		foreach (self::OPTIONS as $cle) {
			$v = $config[$cle] ?? '';
			if (is_scalar($v) && (string) $v !== '') {
				$options[$cle] = $v;
			}
		}
		$reveil = $eq->getConfiguration('reveil', array());
		if (is_array($reveil) && count($reveil) > 0) {
			$reveil = eversoloReveil::normaliser($reveil);
			// Le numéro d'un scénario peut changer : son nom le retrouve
			$scenario = $reveil['scenario'] > 0 && class_exists('scenario') ? scenario::byId($reveil['scenario']) : null;
			$reveil['scenarioNom'] = is_object($scenario) ? (string) $scenario->getHumanName() : '';
		} else {
			$reveil = array();
		}
		try {
			$favoris = eversoloFavoris::lire(intval($eq->getId()));
		} catch (Exception $e) {
			// Liste abîmée : le reste est sauvegardé quand même
			log::add('eversolo', 'warning', $eq->getHumanName() . ' ' . __('sauvegarde sans les favoris', __FILE__) . ' : ' . $e->getMessage());
			$favoris = array('repris' => false, 'titres' => array());
		}
		return array('nom' => (string) $eq->getName(), 'modele' => (string) $eq->getConfiguration('modele', ''), 'mac' => (string) $eq->getConfiguration('mac', ''),
			'connexion' => array('ip' => (string) $eq->getConfiguration('ip', ''), 'port' => intval($eq->getConfiguration('port', eversoloApi::PORT_DEFAUT))), 'options' => $options,
			'tuile' => array('largeur' => (string) $eq->getDisplay('width', 'auto'), 'hauteur' => (string) $eq->getDisplay('height', 'auto')),
			'services' => self::table($eq->getConfiguration('servicesAffichage', array())), 'radiosMasquees' => array_values(self::table($eq->getConfiguration('radiosMasquees', array()))), 'reveil' => $reveil,
			'allumageSecondaire' => self::nomCommande($eq->commandeAllumageSecondaire()), 'favoris' => $favoris);
	}

	/** Valeur attendue en tableau ; @return array vide si ce n'en est pas un */
	private static function table($v) {
		return is_array($v) ? $v : array();
	}

	/** Nom lisible de la commande d'allumage secondaire (son numéro change d'un Jeedom à l'autre) ; @param string $saisie #12# ou #[Objet][Équipement][Commande]# ; @return string */
	private static function nomCommande($saisie) {
		if (preg_match('/^#([0-9]+)#$/', $saisie, $m) !== 1) {
			return $saisie;
		}
		$cmd = cmd::byId(intval($m[1]));
		return is_object($cmd) ? '#' . $cmd->getHumanName() . '#' : '';
	}

	/** Templates personnels ; @return array liste de id, nom, zip (fichier d'export, en base64) */
	private static function templates() {
		$liste = array();
		foreach (eversoloTemplates::idsImportes() as $id) {
			$zip = eversoloTemplates::exporterZip($id);
			if ($zip === null) {
				continue;
			}
			$t = eversoloTemplates::lire($id);
			$liste[] = array('id' => $id, 'nom' => (string) ($t['nom'] ?? $id), 'zip' => base64_encode((string) @file_get_contents($zip)));
			@unlink($zip);
		}
		return $liste;
	}

	/**
	 * Efface de Jeedom les templates personnels qu'une sauvegarde contient à l'identique ; les autres restent.
	 * @param string $nom sauvegarde ; @return array noms des templates effacés ; @throws Exception sauvegarde illisible
	 */
	public static function effacerTemplates($nom) {
		$effaces = array();
		foreach (self::lire(self::chemin($nom))['templates'] as $t) {
			$id = is_string($t['id'] ?? null) ? $t['id'] : '';
			$zip = is_string($t['zip'] ?? null) ? base64_decode($t['zip'], true) : false;
			if ($zip === false || !in_array($id, eversoloTemplates::idsImportes(), true)) {
				continue;
			}
			$f = tempnam(sys_get_temp_dir(), 'evs');
			$z = new ZipArchive();
			$garde = file_put_contents($f, $zip) !== false && $z->open($f) === true ? $z->getFromName('template.json') : false;
			@unlink($f);
			if ($garde !== false && $garde === @file_get_contents(eversoloTemplates::dossierUtilisateur() . '/' . $id . '/template.json') && eversoloTemplates::supprimer($id)) {
				$effaces[] = is_string($t['nom'] ?? null) ? $t['nom'] : $id;
			}
		}
		return $effaces;
	}

	/** Caches utiles : paroles, adresses des pochettes Bluetooth et numéros des titres et albums trouvés chez les services ; @return array */
	private static function caches() {
		$numeros = array();
		foreach (array_keys(eversoloFavoris::SERVICES) as $service) {
			foreach (array('albums' => 'numeros', 'titres' => 'titres') as $genre => $cle) {
				$connus = self::table(cache::byKey('eversolo::' . $cle . '::' . $service)->getValue(array()));
				if (count($connus) > 0) {
					$numeros[$service][$genre] = $connus;
				}
			}
		}
		return array('paroles' => eversoloParoles::exporter(self::MAX_PAROLES), 'pochettes' => eversolo::pochettesTrouvees(), 'numeros' => $numeros);
	}

	/* ------------------------------------------------------------ Restauration ------------------------------------------------------------ */

	/** Lit et contrôle un fichier de sauvegarde ; @param string $chemin ; @return array contenu, sections toujours présentes ; @throws Exception ce n'est pas une sauvegarde du plugin, ou elle est abîmée */
	public static function lire($chemin) {
		if (!is_file($chemin) || filesize($chemin) > self::MAX_OCTETS) {
			throw new Exception(__('Fichier absent, ou trop gros pour une sauvegarde du plugin.', __FILE__));
		}
		$s = json_decode((string) @file_get_contents($chemin), true);
		if (!is_array($s) || ($s['format'] ?? '') !== self::FORMAT || !isset($s['version']) || !is_int($s['version'])) {
			throw new Exception(__('Ce fichier n\'est pas une sauvegarde du plugin Eversolo, ou il est abîmé.', __FILE__));
		}
		if ($s['version'] > self::VERSION) {
			throw new Exception(__('Cette sauvegarde vient d\'une version plus récente du plugin : mettez d\'abord le plugin à jour.', __FILE__));
		}
		foreach (array('general', 'lecteurs', 'templates', 'caches') as $cle) {
			$s[$cle] = self::table($s[$cle] ?? null);
		}
		foreach (array('lecteurs', 'templates') as $cle) {
			$s[$cle] = array_values(array_filter($s[$cle], 'is_array'));
		}
		foreach ($s['lecteurs'] as $i => $l) {
			foreach (array('connexion', 'options', 'tuile', 'services', 'radiosMasquees', 'reveil', 'favoris') as $cle) {
				$l[$cle] = self::table($l[$cle] ?? null);
			}
			foreach (array('nom', 'modele', 'mac', 'allumageSecondaire') as $cle) {
				$l[$cle] = is_string($l[$cle] ?? null) ? mb_substr($l[$cle], 0, 200) : '';
			}
			$s['lecteurs'][$i] = $l;
		}
		return $s;
	}

	/** Range parmi les sauvegardes un fichier venu de l'ordinateur ; @param string $chemin fichier reçu ; @return string nom ; @throws Exception fichier refusé */
	public static function importer($chemin) {
		$s = self::lire($chemin);
		$nom = self::ecrire($s, 'i');
		log::add('eversolo', 'info', __('Sauvegarde du plugin reçue de l\'ordinateur', __FILE__) . ' : ' . $nom);
		return $nom;
	}

	/** Équipement de la sauvegarde qui correspond à celui de la page : même adresse MAC, sinon même nom, sinon celui dont la suppression a fait faire la sauvegarde, sinon le premier ; @param array $s ; eversolo $eq ; @return int rang */
	public static function rang(array $s, $eq) {
		foreach (array('mac' => (string) $eq->getConfiguration('mac', ''), 'nom' => (string) $eq->getName()) as $cle => $valeur) {
			foreach ($s['lecteurs'] as $i => $l) {
				if ($valeur !== '' && strcasecmp($l[$cle], $valeur) === 0) {
					return $i;
				}
			}
		}
		// Équipement recréé sous un autre nom, sans adresse encore
		$origine = self::nomLecteur($s['origine'] ?? null);
		foreach ($s['lecteurs'] as $i => $l) {
			if ($origine !== '' && self::nomLecteur($l) === $origine) {
				return $i;
			}
		}
		return 0;
	}

	/**
	 * Ce que contient une sauvegarde, pour choisir quoi remettre.
	 * @param array $s (lire) ; eversolo $eq équipement de la page ; int|null $rang équipement choisi dans la sauvegarde (null : celui qui correspond)
	 * @return array date, plugin, rang, ip (celle de l'équipement, sinon celle de la sauvegarde), lecteurs (noms), parties : liste de cle, nom, detail, possible
	 */
	public static function contenu(array $s, $eq, $rang = null) {
		$rang = $rang === null || !isset($s['lecteurs'][$rang]) ? self::rang($s, $eq) : intval($rang);
		$l = $s['lecteurs'][$rang] ?? array('options' => array(), 'services' => array(), 'reveil' => array(), 'favoris' => array(), 'connexion' => array());
		$favoris = count(self::table($l['favoris']['titres'] ?? null));
		$noms = array_map(function ($t) { return is_string($t['nom'] ?? null) ? mb_substr($t['nom'], 0, 60) : ''; }, $s['templates']);
		$paroles = count(self::table($s['caches']['paroles'] ?? null));
		$pochettes = count(self::table($s['caches']['pochettes'] ?? null));
		$numeros = 0;
		foreach (self::table($s['caches']['numeros'] ?? null) as $n) {
			$numeros += count(self::table($n['titres'] ?? null)) + count(self::table($n['albums'] ?? null));
		}
		$reveil = count($l['reveil']) > 0 ? eversoloReveil::normaliser($l['reveil']) : null;
		$parties = array(
			array('options', __('Options de l\'équipement', __FILE__), __('Affichage, volume, fondu, paroles, taille de la tuile et services affichés', __FILE__), count($l['options']) > 0),
			array('reveil', __('Réveil', __FILE__), $reveil === null ? __('Aucun réveil dans cette sauvegarde', __FILE__) : eversoloReveil::resume($reveil, $eq->reveilVolumeTexte($reveil['depart']), $eq->reveilVolumeTexte($reveil['final']), is_string($l['reveil']['scenarioNom'] ?? null) ? mb_substr($l['reveil']['scenarioNom'], 0, 120) : ''), $reveil !== null),
			array('favoris', __('Favoris de streaming', __FILE__), $favoris > 0 ? $favoris . ' ' . ($favoris > 1 ? __('titres', __FILE__) : __('titre', __FILE__)) . ', ' . __('ajoutés à ceux déjà présents', __FILE__) : __('Aucun favori dans cette sauvegarde', __FILE__), $favoris > 0),
			array('templates', __('Templates personnels', __FILE__), count($noms) > 0 ? implode(', ', $noms) : __('Aucun template dans cette sauvegarde', __FILE__), count($noms) > 0),
			array('caches', __('Caches', __FILE__), $paroles + $pochettes + $numeros > 0 ? sprintf(__('Paroles : %1$s, pochettes : %2$s, numéros de titres et d\'albums : %3$s', __FILE__), $paroles, $pochettes, $numeros) : __('Aucun cache dans cette sauvegarde', __FILE__), $paroles + $pochettes + $numeros > 0),
		);
		$le = is_string($s['date'] ?? null) ? strtotime($s['date']) : false;
		return array('date' => $le === false ? '' : date('d/m/Y', $le) . ' ' . __('à', __FILE__) . ' ' . date('H:i', $le), 'plugin' => is_string($s['plugin'] ?? null) && preg_match('/^[0-9.]{1,12}$/', $s['plugin']) === 1 ? $s['plugin'] : '', 'rang' => $rang, 'ip' => (string) $eq->getConfiguration('ip', '') !== '' ? (string) $eq->getConfiguration('ip', '') : self::adresse($l)['ip'],
			'lecteurs' => array_map(array(__CLASS__, 'nomLecteur'), $s['lecteurs']),
			'parties' => array_map(function ($p) { return array_combine(array('cle', 'nom', 'detail', 'possible'), $p); }, $parties));
	}

	/**
	 * Remet sur un équipement les parties choisies d'une sauvegarde ; l'état d'avant est d'abord sauvegardé. Une partie qui échoue n'empêche pas les autres.
	 * @param array $s (lire) ; eversolo $eq équipement de la page ; int $rang équipement choisi dans la sauvegarde ; array $parties clés de contenu()
	 * @param string $ip adresse du lecteur choisie dans la fenêtre ('' : celle de l'équipement ne change pas) ; bool $forcer accepte un autre appareil que celui de la sauvegarde (lecteur remplacé)
	 * @return array lignes du compte rendu : genre (ok, info ou erreur), texte ; @throws Exception rien à remettre, autre appareil non accepté, ou sauvegarde préalable impossible
	 */
	public static function restaurer(array $s, $eq, $rang, array $parties, $ip = '', $forcer = false) {
		$possibles = array();
		foreach (self::contenu($s, $eq, $rang)['parties'] as $p) {
			if ($p['possible'] && in_array($p['cle'], $parties, true)) {
				$possibles[] = $p['cle'];
			}
		}
		if (count($possibles) === 0) {
			throw new Exception(__('Choisissez au moins une partie à remettre.', __FILE__));
		}
		$l = $s['lecteurs'][$rang] ?? array();
		if (!$forcer && self::lecteurA($s, $eq, $rang, $ip)['etat'] === 'autre') {
			throw new Exception(__('Ce lecteur n\'est pas celui de la sauvegarde : cochez « Forcer sur ce nouveau lecteur ».', __FILE__));
		}
		self::creer('r', $eq);
		$rendu = self::remettreAdresse($l, $eq, trim((string) $ip));
		// Les templates d'abord : l'équipement peut en utiliser un
		foreach (array('templates' => 'Templates', 'options' => 'Options', 'reveil' => 'Reveil', 'favoris' => 'Favoris', 'caches' => 'Caches') as $cle => $methode) {
			if (!in_array($cle, $possibles, true)) {
				continue;
			}
			try {
				$rendu = array_merge($rendu, call_user_func(array(__CLASS__, 'remettre' . $methode), $cle === 'templates' || $cle === 'caches' ? $s : $l, $eq));
			} catch (Throwable $e) {
				log::add('eversolo', 'warning', $eq->getHumanName() . ' ' . __('restauration du plugin', __FILE__) . ' (' . $cle . ') : ' . $e->getMessage());
				$rendu[] = array('genre' => 'erreur', 'texte' => $e->getMessage());
			}
		}
		$rendu = array_merge($rendu, self::testerConnexion($eq, $l, in_array('reveil', $possibles, true)));
		log::add('eversolo', 'info', $eq->getHumanName() . ' ' . __('sauvegarde du plugin restaurée', __FILE__) . ' : ' . implode(', ', $possibles));
		eversolo::rafraichirTuiles();
		return $rendu;
	}

	/** Remet les templates personnels absents et la liste des templates cachés ; @param array $s ; @return array compte rendu */
	private static function remettreTemplates(array $s, $eq) {
		$rendu = array();
		foreach ($s['templates'] as $t) {
			$nom = is_string($t['nom'] ?? null) ? mb_substr($t['nom'], 0, 60) : '';
			if (in_array($t['id'] ?? '', eversoloTemplates::idsImportes(), true)) {
				$rendu[] = array('genre' => 'info', 'texte' => sprintf(__('Template « %s » : déjà présent, laissé tel quel', __FILE__), $nom));
				continue;
			}
			$zip = is_string($t['zip'] ?? null) ? base64_decode($t['zip'], true) : false;
			$f = tempnam(sys_get_temp_dir(), 'evs');
			try {
				// Mêmes contrôles qu'un template importé à la main
				$r = $zip !== false && file_put_contents($f, $zip) !== false ? eversoloTemplates::importerZip($f) : array('ok' => false, 'erreurs' => array(__('fichier abîmé', __FILE__)));
			} finally {
				@unlink($f);
			}
			$rendu[] = $r['ok'] ? array('genre' => 'ok', 'texte' => sprintf(__('Template « %s » remis', __FILE__), $nom))
				: array('genre' => 'erreur', 'texte' => sprintf(__('Template « %s » refusé', __FILE__), $nom) . ' : ' . implode(' ; ', array_slice($r['erreurs'], 0, 3)));
		}
		foreach (array_filter(self::table($s['general']['templatesDesactives'] ?? null), 'is_string') as $id) {
			eversoloTemplates::definirActif($id, false);
		}
		return $rendu;
	}

	/** Remet les options, la taille de la tuile, et les services affichés ; @param array $l lecteur sauvegardé ; @return array compte rendu */
	private static function remettreOptions(array $l, $eq) {
		$rendu = array();
		foreach (self::OPTIONS as $cle) {
			$v = $l['options'][$cle] ?? null;
			if (is_scalar($v) && preg_match($cle === 'imageEquipement' ? '/^[^<>"\'\x00-\x1f]{1,200}$/u' : '/^[A-Za-z0-9_.+-]{1,40}$/D', (string) $v) === 1) {
				$eq->setConfiguration($cle, $v);
			}
		}
		foreach (array('width' => 'largeur', 'height' => 'hauteur') as $cle => $nom) {
			if (is_string($l['tuile'][$nom] ?? null) && preg_match('/^(auto|[0-9]{2,4}(\.[0-9]{1,3})?px)$/D', $l['tuile'][$nom]) === 1) {
				$eq->setDisplay($cle, $l['tuile'][$nom]);
			}
		}
		$services = array();
		foreach ($l['services'] as $cle => $v) {
			if (eversoloServices::cleValide($cle) && is_scalar($v) && count($services) < 300) {
				$services[$cle] = intval($v) ? 1 : 0;
			}
		}
		$eq->setConfiguration('servicesAffichage', $services);
		$eq->setConfiguration('radiosMasquees', array_slice(array_values(array_filter($l['radiosMasquees'], function ($id) { return is_string($id) && preg_match('/^[0-9A-Za-z-]{1,64}$/', $id) === 1; })), -100));
		// Commande d'allumage secondaire : seulement si elle existe encore
		if ($l['allumageSecondaire'] !== '' && $eq->commandeAllumageSecondaire() === '') {
			try {
				$cmd = cmd::byString($l['allumageSecondaire']);
			} catch (Throwable $e) {
				$cmd = null;
			}
			if (is_object($cmd) && $cmd->getType() === 'action') {
				$eq->setConfiguration('cmdAllumageSecondaire', '#' . $cmd->getId() . '#');
			} else {
				$rendu[] = array('genre' => 'info', 'texte' => __('Commande d\'allumage secondaire à choisir de nouveau : elle n\'existe plus dans Jeedom', __FILE__));
			}
		}
		$eq->save();
		return array_merge(array(array('genre' => 'ok', 'texte' => __('Options et services affichés remis', __FILE__))), $rendu);
	}

	/** Adresse du lecteur gardée dans une sauvegarde ; @param array $l lecteur sauvegardé ; @return array ip ('' si absente ou refusée), port */
	private static function adresse(array $l) {
		$ip = is_string($l['connexion']['ip'] ?? null) ? trim($l['connexion']['ip']) : '';
		return array('ip' => eversoloApi::hoteValide($ip) ? $ip : '', 'port' => is_numeric($l['connexion']['port'] ?? null) ? max(1, min(65535, intval($l['connexion']['port']))) : eversoloApi::PORT_DEFAUT);
	}

	/** Un lecteur est-il un autre appareil que celui de la sauvegarde (lecteur remplacé) ? Même adresse MAC ; si elle manque d'un côté, même modèle ; @param array $l lecteur sauvegardé ; array $id (eversolo::lireIdentite) ; @return bool */
	private static function autreLecteur(array $l, array $id) {
		list($a, $b) = ($l['mac'] ?? '') !== '' && $id['mac'] !== '' ? array($l['mac'], $id['mac']) : array($l['modele'] ?? '', $id['modele']);
		return $a !== '' && $b !== '' && strcasecmp($a, $b) !== 0;
	}

	/**
	 * Lecteur qui répond à une adresse, comparé à celui de la sauvegarde ; rien n'est enregistré.
	 * @param array $s (lire) ; eversolo $eq équipement de la page ; int $rang ; string $ip adresse à essayer ('' : celle de l'équipement)
	 * @return array etat (meme, autre, absent, pris : utilisée par un autre équipement, ou vide), modele, nom (équipement qui l'utilise) ; @throws Exception adresse refusée
	 */
	public static function lecteurA(array $s, $eq, $rang, $ip) {
		$ip = trim((string) $ip);
		$ip = $ip === '' ? (string) $eq->getConfiguration('ip', '') : $ip;
		if ($ip === '') {
			return array('etat' => 'vide', 'modele' => '', 'nom' => '');
		}
		if (!eversoloApi::hoteValide($ip)) {
			throw new Exception(__('Cette adresse IP n\'est pas valable.', __FILE__));
		}
		$l = $s['lecteurs'][$rang] ?? array();
		$port = self::port($l, $eq);
		$pris = self::adressePrise($ip, $port, $eq);
		if ($pris !== '') {
			return array('etat' => 'pris', 'modele' => '', 'nom' => $pris);
		}
		try {
			$id = $eq->lireIdentite($ip, $port);
		} catch (Exception $e) {
			return array('etat' => 'absent', 'modele' => '', 'nom' => '');
		}
		return array('etat' => self::autreLecteur($l, $id) ? 'autre' : 'meme', 'modele' => $id['modele'], 'nom' => '');
	}

	/** Port du lecteur : celui de l'équipement s'il a une adresse, sinon celui de la sauvegarde ; @return int */
	private static function port(array $l, $eq) {
		return (string) $eq->getConfiguration('ip', '') !== '' ? intval($eq->getConfiguration('port', eversoloApi::PORT_DEFAUT)) : self::adresse($l)['port'];
	}

	/** Autre équipement qui utilise déjà cette adresse ; @return string son nom, '' si elle est libre */
	private static function adressePrise($ip, $port, $eq) {
		$autres = array();
		foreach (eqLogic::byType('eversolo') as $autre) {
			if ($autre->getId() != $eq->getId()) {
				$autres[] = array('nom' => $autre->getHumanName(), 'ip' => $autre->getConfiguration('ip', ''), 'port' => $autre->getConfiguration('port', eversoloApi::PORT_DEFAUT));
			}
		}
		return eversoloApi::lecteurEnDoublon($ip, $port, $autres);
	}

	/** Test de connexion à la fin d'une restauration : remplit le modèle et le firmware de l'équipement ; @param eversolo $eq ; array $l lecteur sauvegardé ; bool $reveil réveil remis ; @return array compte rendu, vide sans adresse */
	private static function testerConnexion($eq, array $l, $reveil) {
		if ((string) $eq->getConfiguration('ip', '') === '') {
			return array();
		}
		try {
			$f = $eq->relireFiche();
			$rendu = array(array('genre' => 'ok', 'texte' => __('Lecteur trouvé', __FILE__) . ' : ' . $f['modele'] . ($f['firmware'] !== '' ? ' (' . $f['firmware'] . ')' : '')));
			if (self::autreLecteur($l, $f)) {
				$rendu[] = array('genre' => 'info', 'texte' => __('Ce n\'est pas le lecteur de la sauvegarde : ses réglages sont repris, et l\'équipement garde l\'adresse MAC du nouveau', __FILE__));
				// Le numéro d'une playlist de l'appareil n'a de sens que sur l'ancien lecteur
				if ($reveil && strpos((string) ($l['reveil']['musique'] ?? ''), 'playlist:') === 0) {
					$rendu[] = array('genre' => 'info', 'texte' => __('Playlist du réveil à choisir de nouveau : elle était dans l\'ancien lecteur', __FILE__));
				}
			}
			return $rendu;
		} catch (Throwable $e) {
			log::add('eversolo', 'info', $eq->getHumanName() . ' ' . __('test de connexion après la restauration', __FILE__) . ' : ' . eversolo::masquerTexte($e->getMessage()));
			return array(array('genre' => 'info', 'texte' => __('Lecteur injoignable : quand il sera allumé, vérifiez son adresse IP et cliquez sur « Tester la connexion » pour remplir le modèle et le firmware', __FILE__)));
		}
	}

	/** Enregistre l'adresse du lecteur choisie dans la fenêtre, si elle change et si aucun autre équipement ne l'utilise ; @param array $l lecteur sauvegardé ; string $ip ; @return array compte rendu ; @throws Exception adresse refusée */
	private static function remettreAdresse(array $l, $eq, $ip) {
		if ($ip === '' || $ip === (string) $eq->getConfiguration('ip', '')) {
			return array();
		}
		if (!eversoloApi::hoteValide($ip)) {
			throw new Exception(__('Cette adresse IP n\'est pas valable.', __FILE__));
		}
		$port = self::port($l, $eq);
		$pris = self::adressePrise($ip, $port, $eq);
		if ($pris !== '') {
			return array(array('genre' => 'info', 'texte' => sprintf(__('Adresse du lecteur non remise : elle est déjà utilisée par %s', __FILE__), $pris)));
		}
		$eq->setConfiguration('ip', $ip);
		$eq->setConfiguration('port', $port);
		$eq->save();
		return array(array('genre' => 'ok', 'texte' => __('Adresse du lecteur enregistrée', __FILE__) . ' : ' . $ip));
	}

	/** Remet tous les réglages du réveil, et l'option qui affiche son onglet ; son scénario est retrouvé par son nom ; @param array $l lecteur sauvegardé ; @return array compte rendu */
	private static function remettreReveil(array $l, $eq) {
		$c = eversoloReveil::normaliser($l['reveil']);
		$nom = is_string($l['reveil']['scenarioNom'] ?? null) ? $l['reveil']['scenarioNom'] : '';
		$rendu = array(array('genre' => 'ok', 'texte' => __('Réveil remis', __FILE__) . ' : ' . eversoloReveil::heureTexte($c['heure'])));
		if ($c['scenario'] > 0) {
			$trouve = 0;
			foreach (class_exists('scenario') ? scenario::all() : array() as $s) {
				if ($nom !== '' && (string) $s->getHumanName() === $nom) {
					$trouve = intval($s->getId());
					break;
				}
			}
			$c['scenario'] = $trouve;
			if ($trouve === 0) {
				$rendu[] = array('genre' => 'info', 'texte' => __('Scénario du réveil à choisir de nouveau : il n\'existe plus dans Jeedom', __FILE__));
			}
		}
		// Un réveil dont l'heure vient de passer attend la prochaine sonnerie
		$c['modifie'] = time();
		$eq->setConfiguration('reveil', $c);
		// Le réveil remis seul, sans les options, garde son onglet « Réveil »
		if (($l['options']['reveilProgressif'] ?? '') === 'oui') {
			$eq->setConfiguration('reveilProgressif', 'oui');
		}
		$eq->save();
		return $rendu;
	}

	/** Ajoute les favoris de streaming sauvegardés ; @param array $l lecteur sauvegardé ; @return array compte rendu */
	private static function remettreFavoris(array $l, $eq) {
		$r = $eq->restaurerFavoris($l['favoris']);
		$rendu = array(array('genre' => 'ok', 'texte' => $r['ajoutes'] > 0 ? sprintf(__('Favoris ajoutés : %s', __FILE__), $r['ajoutes']) : __('Favoris : rien à ajouter', __FILE__)));
		if ($r['sansAdresse'] > 0) {
			$rendu[] = array('genre' => 'info', 'texte' => sprintf(__('Favoris Amazon Music laissés de côté : %s (leur adresse ne peut être lue que par le Jeedom qui les a sauvegardés)', __FILE__), $r['sansAdresse']));
		}
		return $rendu;
	}

	/** Remet les caches et les services appris, sans remplacer ce qui est déjà connu ; @param array $s ; @return array compte rendu */
	private static function remettreCaches(array $s, $eq) {
		$paroles = eversoloParoles::restaurer(self::table($s['caches']['paroles'] ?? null));
		$pochettes = eversolo::remettrePochettes(self::table($s['caches']['pochettes'] ?? null));
		$numeros = 0;
		foreach (self::table($s['caches']['numeros'] ?? null) as $service => $genres) {
			foreach (isset(eversoloFavoris::SERVICES[$service]) ? array('albums' => array('numeros', eversolo::NUMEROS_RETENUS), 'titres' => array('titres', eversolo::TITRES_RETENUS)) : array() as $genre => $c) {
				$cle = 'eversolo::' . $c[0] . '::' . $service;
				$connus = self::table(cache::byKey($cle)->getValue(array()));
				$neufs = array();
				foreach (self::table($genres[$genre] ?? null) as $catalogue => $numero) {
					if (!isset($connus[$catalogue]) && preg_match('/^[A-Za-z0-9_-]{1,40}$/D', (string) $catalogue) === 1 && is_scalar($numero) && preg_match('/^[A-Za-z0-9_-]{1,40}$/D', (string) $numero) === 1) {
						$neufs[$catalogue] = (string) $numero;
					}
				}
				$neufs = array_slice($neufs, 0, max(0, $c[1] - count($connus)), true);
				if (count($neufs) > 0) {
					cache::set($cle, $connus + $neufs);
					$numeros += count($neufs);
				}
			}
		}
		foreach (array('servicesDecouverts' => 40, 'sourcesApprises' => 50) as $cle => $maximum) {
			$connus = self::reglage($cle);
			$neufs = array_filter(self::table($s['general'][$cle] ?? null), function ($nom, $id) { return is_string($nom) && preg_match('/^[^<>"\x00-\x1f]{1,60}$/u', $nom) === 1 && preg_match('/^[A-Za-z0-9_.]{1,60}$/D', (string) $id) === 1; }, ARRAY_FILTER_USE_BOTH);
			$tous = array_slice($connus + $neufs, 0, max($maximum, count($connus)), true);
			if (count($tous) > count($connus)) {
				config::save($cle, $tous, 'eversolo');
			}
		}
		return array(array('genre' => 'ok', 'texte' => $paroles + $pochettes + $numeros > 0 ? sprintf(__('Caches remis : paroles %1$s, pochettes %2$s, numéros %3$s', __FILE__), $paroles, $pochettes, $numeros) : __('Caches : rien à ajouter', __FILE__)));
	}
}
