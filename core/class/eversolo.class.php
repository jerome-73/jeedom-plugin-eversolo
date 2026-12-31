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

/* * ***************************Includes********************************* */
require_once __DIR__ . '/../../../../core/php/core.inc.php';
require_once __DIR__ . '/eversoloApi.class.php';
require_once __DIR__ . '/eversoloReglages.class.php';
require_once __DIR__ . '/eversoloTemplates.class.php';
require_once __DIR__ . '/eversoloFondu.class.php';
require_once __DIR__ . '/eversoloReveil.class.php';
require_once __DIR__ . '/eversoloAlbums.class.php';
require_once __DIR__ . '/eversoloBiblio.class.php';
require_once __DIR__ . '/eversoloFavoris.class.php';
require_once __DIR__ . '/eversoloAmazon.class.php';
require_once __DIR__ . '/eversoloAppli.class.php';
require_once __DIR__ . '/eversoloCommun.class.php';
require_once __DIR__ . '/eversoloParoles.class.php';
require_once __DIR__ . '/eversoloSauvegarde.class.php';

/**
 * Équipement Eversolo : un lecteur réseau Eversolo (DMP-A6, DMP-A8, DMP-A10, Play...).
 *
 * Les informations sont mises à jour par le démon (resources/eversolod/eversolod.php),
 * qui appelle rafraichir() sur chaque lecteur actif.
 */
class eversolo extends eqLogic {
	/*     * *************************Attributs****************************** */

	/** Intervalle d'interrogation par défaut, en secondes */
	const INTERVALLE_DEFAUT = 1;
	const INTERVALLE_MIN = 1;
	const INTERVALLE_MAX = 60;

	/** Nom du script du démon */
	const SCRIPT_DEMON = 'eversolod.php';

	/** Modes d'affichage de la tuile : standard Jeedom ou l'un des templates du plugin */
	/** Polices proposées pour les paroles : clé => famille CSS (listes de polices courantes, sans téléchargement) */
	const POLICES_PAROLES = array(
		'theme' => 'inherit',
		'sans' => 'Arial, Helvetica, sans-serif',
		'lisible' => 'Verdana, Geneva, sans-serif',
		'arrondie' => '"Trebuchet MS", "Segoe UI", sans-serif',
		'serif' => 'Georgia, "Times New Roman", serif',
		'mono' => '"Courier New", Courier, monospace',
	);
	const AFFICHAGES = array('standard', 'studio', 'nuit', 'template');
	/** Variantes d'un template (suit le thème Jeedom, sombre ou clair), animations et valeurs d'animation */
	const VARIANTES = array('auto', 'sombre', 'clair');
	/** Animation du mini vumètre : normale, amplitude réduite, amplitude réduite et lente */
	const ANIMATIONS = array('normal', 'reduite', 'lente');
	// Choix du plein écran de la tuile, le premier par défaut
	const CHOIX_PLEIN_ECRAN = array('barresNavigateur' => array('cacher', 'mobile', 'garder'), 'pleinEcranPivote' => array('garder', 'quitter'));
	/** Afficheur (mini vumètre) : animé (décoratif), synchronisé sur les niveaux réels du lecteur, fixe, caché */
	const AFFICHEURS_MODES = array('anime', 'synchro', 'fixe', 'non');
	/** Script du démon fils qui lit les niveaux audio (vumètre, spectre) pour l'afficheur synchronisé */
	const SCRIPT_NIVEAUX = 'eversolo_niveaux.php';
	/** Une tuile qui n'a rien demandé depuis N secondes ne fait plus lire les niveaux */
	const NIVEAUX_DEMANDE_MAX = 5;
	/** Modèles de couleur des templates */
	const COULEURS = array('ambre', 'ocean', 'foret', 'framboise');
	/** Largeur par défaut de la tuile template sur le dashboard */
	const LARGEUR_TEMPLATE = '680px';
	/** Largeur par défaut de la mini-tuile */
	const LARGEUR_MINI = '380px';
	/** Listes ouvertes en fenêtre depuis la tuile */
	const LISTES = array('playlists', 'file', 'albums', 'modes', 'entrees', 'sorties', 'ecran', 'reglages', 'services', 'radios', 'podcasts', 'connect', 'applis', 'cloud');
	/** Boutons de catégorie de la tuile (fenêtre d'icônes), présents dès qu'un élément est choisi dans « Services affichés sur la tuile » */
	const CATEGORIES = array('applis', 'connect', 'cloud');
	/** Listes présentées en grille de boutons (hauteur de la fenêtre selon le nombre d'éléments) */
	/** Fenêtres ouvertes depuis la tuile ou une autre fenêtre, sans bouton dans l'affichage standard */
	/** Service dont les titres demandent une relance particulière (eversoloAmazon) */
	const SERVICE_FILES = 'Amazon Music';

	const LISTES_ANNEXES = array('veille', 'paroles', 'favoris', 'bibliotheque', 'recopie', 'fondu', 'playlistAjout', 'redemarrer', 'applemusic', 'qobuz', 'deezer', 'tidal', 'highresaudio', 'soundcloud', 'appareil');
	const LISTES_GRILLE = array('modes', 'entrees', 'sorties', 'services', 'applis', 'connect', 'cloud', 'fondu', 'redemarrer');
	/** Récepteur choisi : temps (s) laissé au lecteur pour arrêter sa propre musique, puis durée d'attente maximale du téléphone */
	const RECEPTEUR_DEPART = 6;
	const RECEPTEUR_ATTENTE = 1800;
	/** Temps (s) laissé à une application pour s'ouvrir sur l'écran du lecteur */
	const APPLI_OUVERTURE = 10;
	/** Délai de relecture des listes de réglages (styles d'écran, services), en secondes */
	const DELAI_LISTES_REGLAGES = 600;
	/** Délai (s) entre deux lectures des infos des réglages avancés */
	const DELAI_COMMANDES_REGLAGES = 30;
	/** Nombre de relevés manqués de suite avant d'afficher « Hors ligne » */
	const ECHECS_HORS_LIGNE = 3;
	/** Après une extinction demandée, réponses du lecteur ignorées pendant ce délai (secondes) */
	const DELAI_EXTINCTION = 45;
	/** Délai maximal d'une requête du démon, en secondes (un lecteur lent retarde moins les autres) */
	const DELAI_RELEVE_DEMON = 1.5;
	/** Attente maximale d'une commande quand le lecteur est déjà occupé, en millisecondes */
	const ATTENTE_VERROU_COMMANDE = 5000;
	/** Unités d'affichage du volume : pourcentage ou décibels */
	const UNITES_VOLUME = array('pourcent', 'db');
	/** Pas des boutons + et − du volume, au choix par équipement, et leurs valeurs par défaut */
	const PAS_VOLUME_DB = array('0.5', '1', '2', '3', '4', '5');
	const PAS_VOLUME_POURCENT = array('1', '2', '3', '4', '5');
	const PAS_VOLUME_DB_DEFAUT = '1';
	const PAS_VOLUME_POURCENT_DEFAUT = '2';
	/** Appuis rapprochés sur + ou − : on part du dernier volume demandé s'il date de moins de N secondes */
	const DELAI_VOLUME_VOULU = 3;

	/*     * ***********************Méthodes statiques*************************** */

	/** Chemin du fichier contenant le PID du démon */
	public static function fichierPid() {
		return jeedom::getTmpFolder(__CLASS__) . '/deamon.pid';
	}

	/** État du démon, lu par le core (le nom « deamon » est imposé par le core) */
	public static function deamon_info() {
		$retour = array(
			'log' => __CLASS__ . '_daemon',
			'state' => 'nok',
			'launchable' => 'ok',
		);
		$fichierPid = self::fichierPid();
		if (file_exists($fichierPid)) {
			$pid = trim(file_get_contents($fichierPid));
			if (is_numeric($pid) && file_exists('/proc/' . intval($pid))) {
				$retour['state'] = 'ok';
			} else {
				@unlink($fichierPid);
			}
		}
		return $retour;
	}

	/** Démarrage du démon par le core */
	public static function deamon_start() {
		self::deamon_stop();
		$info = self::deamon_info();
		if ($info['launchable'] != 'ok') {
			throw new Exception(__('Veuillez vérifier la configuration', __FILE__));
		}
		$script = realpath(__DIR__ . '/../../resources/eversolod/' . self::SCRIPT_DEMON);
		$commande = 'php ' . escapeshellarg($script) . ' --pid ' . escapeshellarg(self::fichierPid());
		log::add(__CLASS__, 'info', __('Lancement du démon', __FILE__) . ' : ' . $commande);
		exec($commande . ' >> ' . escapeshellarg(log::getPathToLog(__CLASS__ . '_daemon')) . ' 2>&1 &');
		for ($i = 0; $i < 20; $i++) {
			$info = self::deamon_info();
			if ($info['state'] == 'ok') {
				message::removeAll(__CLASS__, 'unableStartDeamon');
				return true;
			}
			sleep(1);
		}
		log::add(__CLASS__, 'error', __('Impossible de lancer le démon, vérifiez le log', __FILE__) . ' ' . __CLASS__ . '_daemon', 'unableStartDeamon');
		return false;
	}

	/** Arrêt du démon par le core */
	public static function deamon_stop() {
		$fichierPid = self::fichierPid();
		if (file_exists($fichierPid)) {
			$pid = intval(trim(file_get_contents($fichierPid)));
			if ($pid > 0) {
				system::kill($pid);
			}
			@unlink($fichierPid);
		}
		system::kill(self::SCRIPT_DEMON);
		self::arreterDemonNiveaux();
		sleep(1);
	}

	/** Fichier PID du démon fils des niveaux audio */
	public static function fichierPidNiveaux() {
		return jeedom::getTmpFolder(__CLASS__) . '/niveaux.pid';
	}

	/** Le démon fils des niveaux tourne-t-il ? @return bool */
	public static function demonNiveauxActif() {
		$pid = intval(trim((string) @file_get_contents(self::fichierPidNiveaux())));
		return $pid > 0 && file_exists('/proc/' . $pid);
	}

	/**
	 * Lance le démon fils des niveaux (appelé par le démon principal quand un équipement a l'afficheur « synchronisé »).
	 * Il tourne à part : sa lecture rapide (≈ 0,35 s) ne retarde ni les relevés ni les commandes. @param int $pidParent ; @return void
	 */
	public static function lancerDemonNiveaux($pidParent) {
		if (self::demonNiveauxActif()) {
			return;
		}
		$script = realpath(__DIR__ . '/../../resources/eversolod/' . self::SCRIPT_NIVEAUX);
		$commande = 'php ' . escapeshellarg($script) . ' --pid ' . escapeshellarg(self::fichierPidNiveaux()) . ' --parent ' . intval($pidParent);
		log::add(__CLASS__, 'info', __('Lancement du démon des niveaux audio (afficheur synchronisé)', __FILE__));
		exec($commande . ' >> ' . escapeshellarg(log::getPathToLog(__CLASS__ . '_daemon')) . ' 2>&1 &');
	}

	/** Arrête le démon fils des niveaux (option retirée de tous les équipements, ou arrêt du démon principal) */
	public static function arreterDemonNiveaux() {
		$pid = intval(trim((string) @file_get_contents(self::fichierPidNiveaux())));
		if ($pid > 0) {
			system::kill($pid);
		}
		@unlink(self::fichierPidNiveaux());
		system::kill(self::SCRIPT_NIVEAUX);
	}

	/**
	 * Niveaux lus par le démon fils pour la tuile ; note aussi la demande, qui garde la lecture active.
	 * @return array vu [g, d] et sp (bandes) de 0 à 1, age (s) ; vide si rien de récent
	 */
	public function niveauxTuile() {
		// Demande notée au plus toutes les 2 secondes : elle reste valable NIVEAUX_DEMANDE_MAX secondes
		$cle = 'eversolo::niveauxDemande::' . intval($this->getId());
		if (time() - intval(cache::byKey($cle)->getValue(0)) >= 2) {
			cache::set($cle, time(), 60);
		}
		$n = cache::byKey('eversolo::niveaux::' . intval($this->getId()))->getValue(null);
		if (!is_array($n) || !isset($n['t']) || microtime(true) - floatval($n['t']) > 3) {
			return array();
		}
		return array('vu' => $n['vu'], 'sp' => $n['sp']);
	}

	/** Ce que montre l'afficheur du template : niveaux gauche et droite, ou spectre ; @return string 'vu' ou 'sp' (une seule demande au lecteur suffit) */
	public function niveauxUtiles() {
		$tpl = $this->templateActif();
		return $tpl !== null && in_array($tpl['sombre']['afficheur']['type'], array('vu', 'vu1', 'vu2', 'barre', 'led', 'dial'), true) ? 'vu' : 'sp';
	}

	/** Catalogue des commandes standard (core/config/commands.json) */
	public static function catalogueCommandes() {
		$fichier = __DIR__ . '/../config/commands.json';
		$donnees = json_decode(file_get_contents($fichier), true);
		if (!is_array($donnees) || !isset($donnees['commandes'])) {
			throw new Exception(__('Catalogue des commandes illisible', __FILE__));
		}
		return $donnees['commandes'];
	}

	/*     * *********************Méthodes d'instance************************* */

	/**
	 * Vérifie le chemin d'une image choisie dans la bibliothèque Jeedom.
	 * Accepte uniquement une image de data/img/ (dossier des images utilisateur),
	 * sans remontée de dossier. Retourne le chemin nettoyé, ou '' s'il est refusé.
	 */
	public static function cheminImageValide($chemin) {
		$chemin = trim((string) $chemin);
		if ($chemin === '' || strpos($chemin, '..') !== false || strpos($chemin, '\\') !== false) {
			return '';
		}
		if (strpos($chemin, '/') === 0) {
			$chemin = ltrim($chemin, '/');
		}
		if (strpos($chemin, 'data/img/') !== 0) {
			return '';
		}
		if (!preg_match('/\.(png|jpe?g|gif|svg|webp)$/i', $chemin)) {
			return '';
		}
		return $chemin;
	}

	// Colonnes de la grille sur mobile : 4 choix en 2 × 2, sinon 3 colonnes au plus
	public static function colonnesMobile($nombre) {
		if ($nombre == 4) {
			return 2;
		}
		return max(1, min(3, (int) $nombre));
	}

	// Image de la vignette : celle choisie sur la page de l'équipement, sinon celle du plugin
	public function getImage() {
		$chemin = self::cheminImageValide($this->getConfiguration('imageEquipement', ''));
		if ($chemin !== '' && file_exists(__DIR__ . '/../../../../' . $chemin)) {
			return $chemin;
		}
		return parent::getImage();
	}

	// Vérification de la configuration avant la sauvegarde
	public function preSave() {
		$ip = trim($this->getConfiguration('ip', ''));
		if ($ip !== '' && !eversoloApi::hoteValide($ip)) {
			throw new Exception(__('Adresse IP ou nom du lecteur invalide', __FILE__) . ' : ' . $ip);
		}
		$this->setConfiguration('ip', $ip);
		$this->setConfiguration('imageEquipement', self::cheminImageValide($this->getConfiguration('imageEquipement', '')));

		$port = trim((string) $this->getConfiguration('port', ''));
		if ($port === '') {
			$port = eversoloApi::PORT_DEFAUT;
		}
		if (!is_numeric($port) || intval($port) < 1 || intval($port) > 65535) {
			throw new Exception(__('Port invalide', __FILE__) . ' : ' . $port);
		}
		$this->setConfiguration('port', intval($port));

		// Deux équipements sur le même lecteur se gêneraient (relevés et commandes en double)
		$autres = array();
		foreach (eqLogic::byType(__CLASS__) as $autre) {
			if ($autre->getId() != $this->getId()) {
				$autres[] = array('nom' => $autre->getHumanName(), 'ip' => $autre->getConfiguration('ip', ''), 'port' => $autre->getConfiguration('port', eversoloApi::PORT_DEFAUT));
			}
		}
		$doublon = eversoloApi::lecteurEnDoublon($ip, intval($port), $autres);
		if ($doublon !== '') {
			throw new Exception(__('Ce lecteur est déjà déclaré', __FILE__) . ' : ' . $doublon . ' (' . $ip . ':' . intval($port) . ')');
		}

		$intervalle = trim((string) $this->getConfiguration('intervalle', ''));
		if ($intervalle === '') {
			$intervalle = self::INTERVALLE_DEFAUT;
		}
		if (!is_numeric($intervalle)) {
			throw new Exception(__('Intervalle d\'interrogation invalide', __FILE__));
		}
		$this->setConfiguration('intervalle', max(self::INTERVALLE_MIN, min(self::INTERVALLE_MAX, intval($intervalle))));

		// Fondu de volume (expérimental, désactivé par défaut) : durées bornées (fin 2-30 s, début 3-10 s)
		// État du fondu : actif, inactif (icône barrée sur la tuile) ou caché (fondu coupé, pas d'icône) ; « fondu » (1/0) en est déduit
		$this->setConfiguration('fonduEtat', $this->etatFondu());
		$this->setConfiguration('fondu', $this->etatFondu() === 'actif' ? '1' : '0');
		// Type de fondu (fin, début ou les deux) : reprend les anciens réglages Oui/Non si le type n'existe pas encore ;
		// fonduFin et fonduDebut en sont déduits (lus par le démon)
		$mode = (string) $this->getConfiguration('fonduMode', '');
		if (!in_array($mode, array('les2', 'fin', 'debut'), true)) {
			$fin = $this->optionOui('fonduFin', 1);
			$debut = $this->optionOui('fonduDebut', 1);
			$mode = ($fin && !$debut) ? 'fin' : ((!$fin && $debut) ? 'debut' : 'les2');
			if (!$fin && !$debut) {
				$this->setConfiguration('fonduEtat', 'inactif');
			}
		}
		$this->setConfiguration('fonduMode', $mode);
		$this->setConfiguration('fonduFin', $mode !== 'debut' ? '1' : '0');
		$this->setConfiguration('fonduDebut', $mode !== 'fin' ? '1' : '0');
		$this->setConfiguration('fonduFinDuree', eversoloFondu::plusProche(eversoloFondu::borner($this->getConfiguration('fonduFinDuree', ''), eversoloFondu::FIN_MIN, eversoloFondu::FIN_MAX, eversoloFondu::FIN_DEFAUT), eversoloFondu::LISTE_FIN, eversoloFondu::FIN_DEFAUT));
		$this->setConfiguration('fonduDebutDuree', eversoloFondu::plusProche(eversoloFondu::borner($this->getConfiguration('fonduDebutDuree', ''), eversoloFondu::DEBUT_MIN, eversoloFondu::DEBUT_MAX, eversoloFondu::DEBUT_DEFAUT), eversoloFondu::LISTE_DEBUT, eversoloFondu::DEBUT_DEFAUT));

		// Format de la tuile (complète ou mini-tuile)
		if (!in_array($this->getConfiguration('formatTuile', 'complete'), array('complete', 'mini', 'mini_mobile', 'mini_faible'), true)) {
			$this->setConfiguration('formatTuile', 'complete');
		}
		// Paroles de secours LRCLIB (non par défaut : le titre et l'artiste sont envoyés à lrclib.net)
		if (!in_array($this->getConfiguration('parolesLrclib', 'non'), array('oui', 'non'), true)) {
			$this->setConfiguration('parolesLrclib', 'non');
		}
		// Pochettes en Bluetooth (non par défaut : le titre et l'artiste sont envoyés à Deezer)
		if (!in_array($this->getConfiguration('pochetteBluetooth', 'non'), array('oui', 'non'), true)) {
			$this->setConfiguration('pochetteBluetooth', 'non');
		}
		// Réveil progressif (expérimental, désactivé par défaut) ; réactivé, il attend la prochaine sonnerie au lieu de rattraper celle qui vient de passer
		if (!in_array($this->getConfiguration('reveilProgressif', 'non'), array('oui', 'non'), true)) {
			$this->setConfiguration('reveilProgressif', 'non');
		}
		// Fondu et réveil remis en marche par une commande avec « Standard Jeedom » : cette demande s'efface avec un template
		if ($this->tuileDuPlugin()) {
			$this->setConfiguration('fonduStandard', '');
			$this->setConfiguration('reveilStandard', '');
		}
		$reveil = $this->getConfiguration('reveil', array());
		if (is_array($reveil) && count($reveil) > 0 && $this->reveilActive() === !empty($reveil['suspendu'])) {
			$reveil['suspendu'] = $this->reveilActive() ? 0 : 1;
			$reveil['modifie'] = time();
			$this->setConfiguration('reveil', $reveil);
		}
		// Recopie de l'écran du lecteur (expérimental, désactivée par défaut) : listes fermées
		if (!in_array($this->getConfiguration('recopieEcran', 'non'), array('oui', 'non'), true)) {
			$this->setConfiguration('recopieEcran', 'non');
		}
		if (!in_array($this->getConfiguration('recopieQualite', 'auto'), array('auto', 'fluide'), true)) {
			$this->setConfiguration('recopieQualite', 'auto');
		}
		if (!in_array($this->getConfiguration('recopieTouches', 'oui'), array('oui', 'non'), true)) {
			$this->setConfiguration('recopieTouches', 'oui');
		}
		if (!in_array($this->getConfiguration('modeKaraoke', 'non'), array('oui', 'non'), true)) {
			$this->setConfiguration('modeKaraoke', 'non');
		}
		// Police et taille des paroles (listes fermées)
		if (!isset(self::POLICES_PAROLES[$this->getConfiguration('parolesPolice', 'theme')])) {
			$this->setConfiguration('parolesPolice', 'theme');
		}
		if (!in_array($this->getConfiguration('parolesTaille', '22'), array('16', '18', '20', '22', '26', '30', '36'), true)) {
			$this->setConfiguration('parolesTaille', '22');
		}
		if (!in_array($this->getConfiguration('affichage', 'standard'), self::AFFICHAGES, true)) {
			$this->setConfiguration('affichage', 'standard');
		}
		// Template de tuile choisi (id), variante, animations
		if (!eversoloTemplates::idValide((string) $this->getConfiguration('template', ''))) {
			$this->setConfiguration('template', 'saphir');
		}
		if (!in_array($this->getConfiguration('variante', 'auto'), self::VARIANTES, true)) {
			$this->setConfiguration('variante', 'auto');
		}
		// Afficheur (animé / fixe / non) et animation (normale / réduite / lente) ; reprise des anciennes valeurs (on, reduced, off, cacher ; 1 / 0)
		$ancienneAnim = (string) $this->getConfiguration('animation', 'on');
		$ancienAff = (string) $this->getConfiguration('afficheurAnime', '');
		if (!in_array($ancienAff, self::AFFICHEURS_MODES, true)) {
			if ($ancienneAnim === 'cacher') {
				$ancienAff = 'non';
			} elseif ($ancienAff === '0' || $ancienneAnim === 'off') {
				$ancienAff = 'fixe';
			} else {
				$ancienAff = 'anime';
			}
			$this->setConfiguration('afficheurAnime', $ancienAff);
		}
		if (!in_array($ancienneAnim, self::ANIMATIONS, true)) {
			$this->setConfiguration('animation', $ancienneAnim === 'reduced' ? 'reduite' : 'normal');
		}
		if (!in_array($this->getConfiguration('libellesHaut', 'auto'), array('auto', 'jamais'), true)) {
			$this->setConfiguration('libellesHaut', 'auto');
		}
		// Flèches de template et point clair / sombre sur la tuile (affichés par défaut)
		$this->setConfiguration('flechesTemplate', $this->optionOui('flechesTemplate', 1) ? '1' : '0');
		// Info-bulles au doigt sur téléphone et tablette (désactivées par défaut)
		$this->setConfiguration('infobullesDoigt', $this->optionOui('infobullesDoigt', 0) ? '1' : '0');
		// Plein écran de la tuile : barres du navigateur et pivotement (listes fermées)
		foreach (self::CHOIX_PLEIN_ECRAN as $cle => $choix) {
			if (!in_array($this->getConfiguration($cle, $choix[0]), $choix, true)) {
				$this->setConfiguration($cle, $choix[0]);
			}
		}
		// Format des boutons des fenêtres : liste fermée
		if (!in_array($this->getConfiguration('formatBoutons', 'arrondi'), array('arrondi', 'rectangulaire'), true)) {
			$this->setConfiguration('formatBoutons', 'arrondi');
		}
		// Le choix de pochette suit le format de la tuile
		$this->setConfiguration('afficherPochette', self::choixPochette($this->getConfiguration('formatTuile', 'complete'), $this->getConfiguration('afficherPochette', '')));
		if (!in_array($this->getConfiguration('couleur', 'ambre'), self::COULEURS, true)) {
			$this->setConfiguration('couleur', 'ambre');
		}
		// Appui sur le bouton de volume rotatif : coupe ou remet le son (oui par défaut)
		if (!in_array((string) $this->getConfiguration('appuiMuet', ''), array('0', '1'), true)) {
			$this->setConfiguration('appuiMuet', 1);
		}
		// Unité du volume : pourcentage pour un nouveau lecteur
		if (!in_array($this->getConfiguration('uniteVolume', ''), self::UNITES_VOLUME, true)) {
			$this->setConfiguration('uniteVolume', self::uniteVolumeParDefaut());
		}
		// Pas des boutons + et − : 1 dB et 2 % par défaut (les deux sont gardés, l'unité choisit)
		if (!in_array((string) $this->getConfiguration('pasVolumeDb', ''), self::PAS_VOLUME_DB, true)) {
			$this->setConfiguration('pasVolumeDb', self::PAS_VOLUME_DB_DEFAUT);
		}
		if (!in_array((string) $this->getConfiguration('pasVolumePourcent', ''), self::PAS_VOLUME_POURCENT, true)) {
			$this->setConfiguration('pasVolumePourcent', self::PAS_VOLUME_POURCENT_DEFAUT);
		}
		$this->appliquerDefautsCreation();
	}

	/**
	 * Valeurs par défaut des options d'un lecteur, posées seulement quand elles sont vides
	 * (un lecteur existant garde ses choix). L'adresse IP reste vide, à saisir ; la catégorie
	 * « multimédia » de Jeedom n'est cochée qu'à la création de l'équipement.
	 */
	public function appliquerDefautsCreation() {
		$defauts = array('actionFile' => 'fermer', 'masquerRadiosRisque' => '0');
		foreach ($defauts as $cle => $valeur) {
			if ((string) $this->getConfiguration($cle, '') === '') {
				$this->setConfiguration($cle, $valeur);
			}
		}
		if ((string) $this->getId() === '') {
			$this->setCategory('multimedia', 1);
		}
	}

	/**
	 * Unité du volume d'un nouveau lecteur : pourcentage. L'ancienne option du plugin (jusqu'à la 0.1.7)
	 * n'est plus lue que pendant la mise à jour, avant d'être supprimée.
	 */
	public static function uniteVolumeParDefaut() {
		$unite = config::byKey('uniteVolume', __CLASS__, 'pourcent');
		return in_array($unite, self::UNITES_VOLUME, true) ? $unite : 'pourcent';
	}

	/** Templates valides (livrés puis personnels) pour les boutons précédent / suivant de la tuile. @return array liste de array(id, nom) */
	public static function listeNavTemplates() {
		$liste = array();
		foreach (eversoloTemplates::ids() as $idTpl) {
			$t = eversoloTemplates::lire($idTpl);
			if ($t !== null && eversoloTemplates::estActif($idTpl)) {
				$liste[] = array('id' => $idTpl, 'nom' => $t['livre'] ? $t['nom'] : $t['nom'] . ' - custom');
			}
		}
		return $liste;
	}

	/** Entrée : rien. Sortie : rien ; vide le cache des tuiles de tous les lecteurs (liste des templates des flèches, etc.) et les redessine. */
	public static function rafraichirTuiles() {
		foreach (eqLogic::byType('eversolo') as $eq) {
			$eq->refreshWidget();
		}
	}

	/** Sortie : mode de l'afficheur (mini vumètre) de la tuile : 'anime', 'fixe' ou 'non' (anciennes valeurs 1 / 0 et animation « cacher » / « off » reprises). */
	public function modeAfficheur() {
		$m = (string) $this->getConfiguration('afficheurAnime', '');
		if (in_array($m, self::AFFICHEURS_MODES, true)) {
			return $m;
		}
		$a = (string) $this->getConfiguration('animation', 'on');
		return $a === 'cacher' ? 'non' : (($m === '0' || $a === 'off') ? 'fixe' : 'anime');
	}

	/** Sortie : animation du mini vumètre : 'normal', 'reduite' ou 'lente' (ancienne valeur « reduced » reprise comme « reduite »). */
	public function animationAfficheur() {
		$a = (string) $this->getConfiguration('animation', 'normal');
		return in_array($a, self::ANIMATIONS, true) ? $a : ($a === 'reduced' ? 'reduite' : 'normal');
	}

	/** Version du plugin, lue dans plugin_info/info.json */
	public static function versionPlugin() {
		$info = json_decode((string) @file_get_contents(__DIR__ . '/../../plugin_info/info.json'), true);
		return (is_array($info) && isset($info['pluginVersion'])) ? (string) $info['pluginVersion'] : '';
	}

	/**
	 * Build lu dans plugin_info/build.json (écrit à chaque ZIP par dev/construire-zip.sh) : numéro = nombre de commits git.
	 * @return array|null build (entier), commit (court, + si non commité), date (jj/mm/aaaa hh:mm, heure de Paris) ; null si le fichier est absent
	 */
	public static function infoBuild() {
		$b = json_decode((string) @file_get_contents(__DIR__ . '/../../plugin_info/build.json'), true);
		if (!is_array($b) || !isset($b['build'], $b['date'])) {
			return null;
		}
		return array('build' => intval($b['build']), 'commit' => isset($b['commit']) ? preg_replace('/[^0-9a-f+]/', '', (string) $b['commit']) : '', 'date' => (string) $b['date']);
	}

	/**
	 * Description de la version dans les paramètres du plugin ; à mettre à jour à chaque ZIP. une phrase courte (grands thèmes),
	 * puis en info-bulle les points de la version et une ligne par version précédente (les 0.1.x regroupées).
	 * @return array titre (une phrase), puces (textes de la version), versions (numéro => résumé)
	 */
	public static function descriptionVersion() {
		return array(
			'titre' => __('Tuile et fenêtres plus légères', __FILE__),
			'puces' => array(
				__('Tuile : style et scripts chargés une seule fois, puis gardés par le navigateur.', __FILE__),
				__('Fenêtres : style gardé de la même façon, ouverture avec moins de données.', __FILE__),
				__('Suivant, Précédent, Lecture, Pause et choix d\'une entrée : réponse plus rapide, le reste est lu juste après par le démon.', __FILE__),
				__('Bouton Paroles : des lèvres, rouges quand le titre a des paroles.', __FILE__),
				__('Mise à jour du plugin : les pages ouvertes et les icônes suivent toutes seules.', __FILE__),
			),
			'versions' => array(
				'0.3.0' => __('moins de demandes au lecteur, volume plus réactif.', __FILE__),
				'0.2.13' => __('sauvegarde du plugin, recherche de playlists et musique en Bluetooth.', __FILE__),
				'0.2.12' => __('favoris de streaming, applications et entrées externes, tuile adaptable.', __FILE__),
				'0.2.11' => __('réveil progressif et albums de l\'artiste.', __FILE__),
				'0.2.10' => __('fenêtres plus homogènes, curseurs et listes au même style.', __FILE__),
				'0.2.9' => __('recherche Qobuz, Deezer, SoundCloud, Apple Music et Spreaker.', __FILE__),
				'0.2.8' => __('services, style sonore et nouvelle tuile.', __FILE__),
				'0.2.7' => __('playlists du lecteur et recopie de l\'écran.', __FILE__),
				'0.2.6' => __('tuile compacte, paroles LRCLIB, édition des profils DSP.', __FILE__),
				'0.2.5' => __('« Ma musique », Laut.fm, vumètres synchronisés.', __FILE__),
				'0.2.4' => __('paroles, historique du lecteur, favoris.', __FILE__),
				'0.2.3' => __('mini-tuile, fiches « i », SCAN, écran de veille.', __FILE__),
				'0.2.2' => __('éditeur de templates.', __FILE__),
				'0.2.1' => __('10 templates de tuile.', __FILE__),
				'0.2.0' => __('réglages avancés.', __FILE__),
				'0.1' => __('commandes, tuiles Studio et Nuit, services, radios, podcasts.', __FILE__),
			),
		);
	}

	/** True si le lecteur est en Wi-Fi (choix manuel, sinon liaison détectée) : le réveil réseau n'y marche pas */
	public function liaisonWifi() {
		$choix = $this->getConfiguration('liaisonManuelle', 'auto');
		if ($choix === 'wifi' || $choix === 'lan') {
			return $choix === 'wifi';
		}
		return $this->getConfiguration('liaisonDetectee', '') === 'wifi';
	}

	/** Commande Jeedom saisie pour l'allumage secondaire ('' si aucune) */
	public function commandeAllumageSecondaire() {
		return trim((string) $this->getConfiguration('cmdAllumageSecondaire', ''));
	}

	/** Option active = lecteur en Wi-Fi ET commande Jeedom saisie (sinon pas de commande secondaire) */
	public function allumageSecondaireActif() {
		return $this->liaisonWifi() && $this->commandeAllumageSecondaire() !== '';
	}

	/**
	 * Allume le lecteur en Wi-Fi en appelant la commande action Jeedom saisie dans l'équipement
	 * (prise connectée, etc.). N'agit que si le lecteur est éteint ; la commande est donnée en clair
	 * (#[Objet][Équipement][Commande]#) ou par son identifiant (#12#).
	 */
	public function allumerSecondaire() {
		if (!$this->allumageSecondaireActif()) {
			throw new Exception(__('Allumage secondaire non configuré : saisissez une commande Jeedom dans les paramètres de l\'équipement (lecteur en Wi-Fi)', __FILE__));
		}
		$etat = $this->getCmd('info', 'etat');
		if (is_object($etat) && intval($etat->execCmd()) === 1) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('allumage secondaire ignoré : le lecteur est déjà allumé', __FILE__));
			return;
		}
		$saisie = $this->commandeAllumageSecondaire();
		$cible = null;
		if (preg_match('/^#([0-9]+)#$/', $saisie, $m)) {
			$cible = cmd::byId(intval($m[1]));
		} else {
			try {
				$cible = cmd::byString($saisie);
			} catch (Throwable $e) {
				$cible = null;
			}
		}
		if (!is_object($cible) || $cible->getType() !== 'action') {
			throw new Exception(__('Commande d\'allumage secondaire introuvable ou qui n\'est pas une action', __FILE__));
		}
		// Jamais une commande de ce même équipement (boucle possible)
		if (intval($cible->getEqLogic_id()) === intval($this->getId())) {
			throw new Exception(__('La commande d\'allumage secondaire ne peut pas appartenir à ce lecteur', __FILE__));
		}
		$cible->execCmd();
		$this->setCache('eteintA', 0);
		log::add('eversolo', 'info', $this->getHumanName() . ' ' . __('allumage secondaire envoyé', __FILE__));
	}

	/**
	 * Allume le lecteur par réveil réseau. L'adresse MAC est lue par « Tester la connexion »,
	 * quand le lecteur est allumé.
	 */
	public function allumer() {
		$mac = trim((string) $this->getConfiguration('mac', ''));
		if ($mac === '') {
			throw new Exception(__('Adresse MAC du lecteur inconnue : elle est lue automatiquement dès que le lecteur est allumé et joignable (ou avec « Tester la connexion »)', __FILE__));
		}
		if (intval($this->getConfiguration('allumageDistance', 1)) === 0) {
			log::add('eversolo', 'info', $this->getHumanName() . ' ' . __('le lecteur n\'annonce pas l\'allumage à distance : réveil réseau envoyé quand même', __FILE__));
		}
		eversoloApi::reveilReseau($mac, $this->getConfiguration('ip', ''));
		log::add('eversolo', 'info', $this->getHumanName() . ' ' . __('réveil réseau envoyé', __FILE__));
	}

	/**
	 * Adresse de la pochette telle que le navigateur doit la charger : une image servie par
	 * le lecteur passe par Jeedom (accès hors du réseau local, pas de contenu mixte en https).
	 */
	public function urlPochetteRelais() {
		return 'plugins/eversolo/core/ajax/eversolo.ajax.php?action=pochette&id=' . intval($this->getId());
	}

	// Création des commandes manquantes après la sauvegarde ; le démon relit les équipements
	public function postSave() {
		$this->creerCommandes();
		$this->noterOptions();
		self::signalerChangementEquipements();
		// Création du lecteur (adresse renseignée) : détection de ses fonctions, une seule fois
		$this->detecterSiBesoin();
	}

	/** Suppression en cours d'un équipement (cache, 10 minutes au plus) : le démon le laisse de côté */
	const SUPPRESSION = 'eversolo::suppression::';

	/**
	 * Supprime l'équipement sans que le démon y touche : Jeedom efface d'abord ses commandes une à une, pendant que le démon les mettait encore à jour.
	 * Le verrou du lecteur arrête aussitôt les relevés, la marque arrête aussi les niveaux audio. @return mixed réponse de Jeedom
	 */
	public function remove(...$_options) {
		$debut = microtime(true);
		$nom = $this->getHumanName();
		$marque = self::SUPPRESSION . intval($this->getId());
		log::add('eversolo', 'info', $nom . ' ' . __('suppression demandée', __FILE__));
		cache::set($marque, 1, 600);
		self::signalerChangementEquipements();
		$verrou = $this->prendreVerrou(5000, 'suppression');
		try {
			$r = parent::remove(...$_options);
			log::add('eversolo', 'info', $nom . ' ' . __('équipement supprimé', __FILE__) . ' (' . round(microtime(true) - $debut, 1) . ' s)');
			return $r;
		} finally {
			eversoloApi::deverrouiller($verrou);
			cache::set($marque, 0, 1);
			self::signalerChangementEquipements();
		}
	}

	/** Cet équipement est-il en cours de suppression ? @return bool */
	public function enSuppression() {
		return intval(cache::byKey(self::SUPPRESSION . intval($this->getId()))->getValue(0)) === 1;
	}

	/**
	 * Met à jour une commande info, sauf si elle est déjà vide et le reste : Jeedom enverrait sinon un évènement à chaque relevé pour chaque commande vide.
	 * @param mixed $_logicalId, $_value, $_updateTime comme dans Jeedom ; @return bool commande mise à jour
	 */
	public function checkAndUpdateCmd($_logicalId, $_value, $_updateTime = null, ...$_autres) {
		if ($_value === '') {
			$cmd = is_object($_logicalId) ? $_logicalId : $this->getCmd('info', $_logicalId);
			if (is_object($cmd) && $cmd->execCmd() === '') {
				return false;
			}
		}
		return parent::checkAndUpdateCmd($_logicalId, $_value, $_updateTime, ...$_autres);
	}

	/** Fichier de la sauvegarde faite par preRemove ('' : aucune) ; le trait bas dit à Jeedom de ne pas l'enregistrer */
	private $_sauvegardeSuppression = '';

	/** Avant la suppression d'un équipement, le plugin est sauvegardé, pour pouvoir remettre ses réglages s'il est recréé */
	public function preRemove() {
		if (eversoloSauvegarde::vientDeToutEffacer()) {
			// « Tout effacer » vient d'être fait avant de supprimer le plugin : aucun nouveau fichier
			return;
		}
		try {
			$this->_sauvegardeSuppression = eversoloSauvegarde::creer('s', $this);
		} catch (Throwable $e) {
			// La suppression demandée se fait quand même
			log::add('eversolo', 'warning', $this->getHumanName() . ' ' . __('suppression sans sauvegarde du plugin', __FILE__) . ' : ' . $e->getMessage());
		}
	}

	// Lecteur supprimé : le démon cesse de l'interroger au tour suivant
	public function postRemove() {
		self::signalerChangementEquipements();
		@unlink($this->fichierVerrou());
		eversoloFavoris::supprimer(intval($this->getId()));
		$this->effacerMemoires();
		$this->effacerTemplatesSansEquipement();
	}

	/** Efface du cache de Jeedom ce que le plugin y garde pour cet équipement (derniers titres et leurs adresses, liens, podcasts, réveil) */
	public function effacerMemoires() {
		$cles = array('streaming', 'liens', 'reveil', 'reveilDemande', 'reveilMusiques', 'fondu', 'lautflux', 'liaison', 'niveaux', 'niveauxDemande', 'ecranDemande');
		foreach ($cles as $cle) {
			cache::byKey('eversolo::' . $cle . '::' . intval($this->getId()))->remove();
		}
		foreach (array_unique(array_values(eversoloCmd::GROUPES_REMPLACABLES)) as $groupe) {
			cache::byKey('eversolo::demande::' . intval($this->getId()) . '::' . $groupe)->remove();
		}
		foreach (array('reglages', 'reglagesFormat') as $cle) {
			cache::byKey('eversolo::' . $cle . intval($this->getId()))->remove();
		}
		foreach (array('podcastsCles', 'podcastsFlux', 'podcastsInfos', 'podcastsMoteurs', 'podcastsTop') as $nom) {
			cache::byKey('eversolo::podcasts::' . intval($this->getId()) . '::' . $nom)->remove();
		}
	}

	/** Dernier équipement du plugin supprimé : les templates personnels, communs à tous, sont effacés aussi ; seulement ceux qui sont dans la sauvegarde faite juste avant ; @return void */
	private function effacerTemplatesSansEquipement() {
		if ($this->_sauvegardeSuppression === '') {
			return;
		}
		foreach (eqLogic::byType(__CLASS__) as $autre) {
			if ($autre->getId() != $this->getId()) {
				return;
			}
		}
		try {
			$effaces = eversoloSauvegarde::effacerTemplates($this->_sauvegardeSuppression);
			if (count($effaces) > 0) {
				log::add('eversolo', 'info', __('Dernier équipement supprimé : templates personnels effacés, gardés dans la sauvegarde', __FILE__) . ' : ' . implode(', ', $effaces));
			}
		} catch (Throwable $e) {
			log::add('eversolo', 'warning', __('Templates personnels non effacés', __FILE__) . ' : ' . $e->getMessage());
		}
	}

	/** Note qu'un équipement a changé : le démon compare cette valeur à chaque tour et relit la liste */
	public static function signalerChangementEquipements() {
		cache::set('eversolo::versionEquipements', uniqid('', true));
	}

	/** Valeur notée par signalerChangementEquipements() ('' si aucune) */
	public static function versionEquipements() {
		return (string) cache::byKey('eversolo::versionEquipements')->getValue('');
	}

	/** Fichier verrou du lecteur : une seule requête Jeedom à la fois par lecteur */
	public function fichierVerrou() {
		return jeedom::getTmpFolder(__CLASS__) . '/verrou_' . intval($this->getId()) . '.lock';
	}

	/**
	 * Prend le verrou du lecteur.
	 * @param int $attenteMs attente maximale (0 pour le démon, qui saute alors son relevé)
	 * @return resource|null poignée à rendre à eversoloApi::deverrouiller(), null si occupé
	 */
	public function prendreVerrou($attenteMs = 0, $qui = '') {
		return eversoloApi::verrouiller($this->fichierVerrou(), $attenteMs, null, $qui);
	}

	/** Crée les commandes du catalogue qui n'existent pas encore sur l'équipement */
	public function creerCommandes() {
		$catalogue = self::catalogueCommandes();
		$ordre = 0;
		// Les infos d'abord, pour pouvoir lier les actions à leur info
		usort($catalogue, function ($a, $b) {
			return ($a['type'] == $b['type']) ? 0 : (($a['type'] == 'info') ? -1 : 1);
		});
		foreach ($catalogue as $definition) {
			$ordre++;
			if (isset($definition['actif']) && $definition['actif'] === false) {
				continue;
			}
			// Commande propre à certains modèles : créée seulement quand le lecteur a annoncé la capacité
			if (isset($definition['capacite']) && !$this->aCapacite($definition['capacite'])) {
				continue;
			}
			// « Allumer (secondaire) » seulement en Wi-Fi avec une commande saisie
			if ($definition['logicalId'] == 'allumer_secondaire' && !$this->allumageSecondaireActif()) {
				continue;
			}
			// Actions qui écrivent sur le lecteur, seulement si la modification des réglages avancés est autorisée sur l'équipement
			if (!empty($definition['modifiable']) && !$this->reglagesModifiables()) {
				continue;
			}
			$cmd = $this->getCmd(null, $definition['logicalId']);
			if (is_object($cmd)) {
				continue;
			}
			$cmd = new eversoloCmd();
			$cmd->setEqLogic_id($this->getId());
			$cmd->setLogicalId($definition['logicalId']);
			$cmd->setName(__($definition['nom'], __FILE__));
			$cmd->setType($definition['type']);
			$cmd->setSubType($definition['subType']);
			$cmd->setOrder($ordre);
			$cmd->setIsVisible((isset($definition['visible']) && $definition['visible'] === false) ? 0 : 1);
			if (isset($definition['generic_type'])) {
				$cmd->setGeneric_type($definition['generic_type']);
			}
			if (isset($definition['unite'])) {
				$cmd->setUnite($definition['unite']);
			}
			if ($definition['subType'] == 'slider') {
				$cmd->setConfiguration('minValue', isset($definition['min']) ? $definition['min'] : 0);
				$cmd->setConfiguration('maxValue', isset($definition['max']) ? $definition['max'] : 100);
			}
			if ($definition['logicalId'] == 'mode_lecture_choisir') {
				$cmd->setConfiguration('listValue', self::listeModesLecture());
			}
			if (isset($definition['valeur'])) {
				$info = $this->getCmd('info', $definition['valeur']);
				if (is_object($info)) {
					$cmd->setValue($info->getId());
				}
			}
			$cmd->save();
		}
		// Pas du volume proposés selon l'affichage et l'unité choisis dans la page
		$this->majListe('volume_pas_choisir', 'pasVolume', array_map(function ($t) { return array('tag' => $t, 'nom' => $t); }, $this->pasProposes()));
		// Modification non autorisée (ou plus autorisée) : les actions d'écriture sont retirées
		if (!$this->reglagesModifiables()) {
			foreach ($catalogue as $definition) {
				if (!empty($definition['modifiable'])) {
					$ancienne = $this->getCmd(null, $definition['logicalId']);
					if (is_object($ancienne)) {
						$ancienne->remove();
					}
				}
			}
		}
		// Option désactivée ou commande vidée : la commande secondaire est retirée
		$secondaire = $this->getCmd(null, 'allumer_secondaire');
		if (is_object($secondaire) && !$this->allumageSecondaireActif()) {
			$secondaire->remove();
		}
		$this->majListeRecepteurs();
	}

	/**
	 * Masque ce qui ne doit jamais sortir d'un diagnostic : adresses web, IP, MAC, jetons.
	 * Entrée : texte (ligne de journal…). Sortie : texte masqué.
	 */
	public static function masquerTexte($texte) {
		$texte = preg_replace('#\b[a-z][a-z0-9+.-]*://\S+#i', '[adresse masquée]', (string) $texte);
		$texte = preg_replace('/\b(?:[0-9a-f]{2}[:-]){5}[0-9a-f]{2}\b/i', '[MAC masquée]', $texte);
		$texte = preg_replace('/\b\d{1,3}(?:\.\d{1,3}){3}\b/', '[IP masquée]', $texte);
		$texte = preg_replace('/\b(token|jeton|apikey|api_key|key|sign|signature|auth|authorization|password|streamUrl|trackUrl|playlistUrl|url|uri)(["\']?\s*[=:]\s*["\']?)[^\s"\'&,}]+/i', '$1$2[masqué]', $texte);
		return $texte;
	}

	/**
	 * Diagnostic du plugin à exporter en JSON (bouton de la configuration du plugin) : versions, démon,
	 * lecteurs (modèle, firmware, capacités, options utiles) et dernières erreurs du journal. Jamais d'IP, de MAC ni de jeton.
	 * Sortie : array prêt pour json_encode.
	 */
	public static function diagnostic() {
		$lecteurs = array();
		foreach (eqLogic::byType('eversolo') as $eq) {
			$capacites = $eq->getConfiguration('capacites', array());
			$lecteurs[] = array(
				'id' => intval($eq->getId()),
				'actif' => intval($eq->getIsEnable()) == 1,
				'modele' => (string) $eq->getConfiguration('modele', ''),
				'firmware' => (string) $eq->getConfiguration('firmware', ''),
				'capacites' => is_array($capacites) ? array_keys(array_filter($capacites)) : array(),
				'joignable' => intval($eq->getCache('joignable', 0)) == 1,
				'intervalle' => intval($eq->getConfiguration('intervalle', self::INTERVALLE_DEFAUT)),
				'affichage' => (string) $eq->getConfiguration('affichage', 'standard'),
				'template' => (string) $eq->getConfiguration('template', ''),
				'formatTuile' => (string) $eq->getConfiguration('formatTuile', 'complete'),
				'pochette' => self::choixPochette($eq->getConfiguration('formatTuile', 'complete'), $eq->getConfiguration('afficherPochette', '')),
				'uniteVolume' => $eq->uniteVolume(),
				'fondu' => $eq->fonduActif(),
				'reglagesAvances' => $eq->getConfiguration('reglagesModifiables', 0) === self::ACCES_PLAYLISTS ? self::ACCES_PLAYLISTS : intval($eq->getConfiguration('reglagesModifiables', 0)),
			);
		}
		$erreurs = array();
		foreach (array('eversolo', 'eversolo_daemon') as $journal) {
			$chemin = log::getPathToLog($journal);
			if (!is_file($chemin)) {
				continue;
			}
			$lignes = preg_split('/\r?\n/', (string) shell_exec('tail -n 2000 ' . escapeshellarg($chemin)));
			foreach ($lignes as $ligne) {
				if (preg_match('/\[(ERROR|WARNING)\]/i', $ligne)) {
					$erreurs[] = $journal . ' ' . self::masquerTexte(mb_substr($ligne, 0, 400));
				}
			}
		}
		$build = self::infoBuild();
		$demon = self::deamon_info();
		return array(
			'diagnostic' => 'eversolo',
			'genere' => date('c'),
			'plugin' => array('version' => self::versionPlugin(), 'build' => $build),
			'jeedom' => method_exists('jeedom', 'version') ? jeedom::version() : '',
			'php' => PHP_VERSION,
			'demon' => array('etat' => $demon['state']),
			'lecteurs' => $lecteurs,
			'templates' => array('custom' => count(array_filter(eversoloTemplates::ids(), function ($i) { return !eversoloTemplates::estLivre($i); }))),
			'erreursRecentes' => array_slice($erreurs, -50),
		);
	}

	/** true si la détection a trouvé cette fonction (voir CAPACITES et detecterCapacites) */
	public function aCapacite($capacite) {
		$capacites = $this->getConfiguration('capacites', array());
		return is_array($capacites) && !empty($capacites[$capacite]);
	}

	/** Capacités détectées par detecterCapacites (clé de capacite dans commands.json) */
	const CAPACITES = array('luminositeEcran', 'luminositeMolette', 'ecranSeul', 'themeMolette', 'couleurMolette', 'veille', 'styleVu', 'styleSpectre', 'stylePochette', 'reglagesAvances', 'styleSonore');

	/**
	 * Détecte les fonctions du lecteur, comme à la création de l'équipement :
	 * une fonction absente ou en erreur n'est pas proposée et ses commandes sont retirées, une fonction
	 * présente a ses commandes créées (postSave). Lecteur injoignable : exception, rien ne change.
	 * @return array capacité => bool
	 */
	public function detecterCapacites($api = null) {
		return self::terminer($this->etapesDetection(($api === null) ? $this->getApi() : $api));
	}

	/** Détection des fonctions, une demande au lecteur par étape (voir lireSecondaires) ; @return Generator, résultat : capacités (nom => bool) */
	private function etapesDetection($api) {
		// Un appel qui échoue compte comme une absence, sauf lecteur injoignable (détection impossible)
		$essayer = function ($appel) {
			try {
				return $appel();
			} catch (Exception $e) {
				if (strpos($e->getMessage(), 'injoignable') !== false) throw $e;
				return null;
			}
		};
		$capacites = array();
		$capacites['luminositeEcran'] = $essayer(function () use ($api) { return $api->getLuminositeEcran(); }) !== null;
		yield;
		$capacites['luminositeMolette'] = $essayer(function () use ($api) { return $api->getLuminositeMolette(); }) !== null;
		// « Écran éteint » seul : la molette doit avoir un écran à luminosité réglable
		yield;
		$capacites['ecranSeul'] = (bool) $essayer(function () use ($api) { return $api->aEcranMolette(); });
		yield;
		$menu = $essayer(function () use ($api) { return $api->getMenuMolette(); });
		yield;
		$themes = $essayer(function () use ($api, $menu) { return $api->getThemesMolette($menu); });
		$capacites['themeMolette'] = is_array($themes) && count(eversoloApi::normaliserThemes($themes)) > 0;
		yield;
		$couleurs = $essayer(function () use ($api, $menu) { return $api->getCouleursMolette($menu); });
		$capacites['couleurMolette'] = is_array($couleurs) && count(eversoloApi::normaliserCouleurs($couleurs)) > 0;
		yield;
		$alimentation = $essayer(function () use ($api) { return $api->getOptionsAlimentation(); });
		$capacites['veille'] = is_array($alimentation) && eversoloApi::tagVeille($alimentation) !== '';
		yield;
		$vu = $essayer(function () use ($api) { return $api->getStylesVu(); });
		$capacites['styleVu'] = is_array($vu) && count(eversoloApi::normaliserStyles($vu)) > 0;
		yield;
		$spectre = $essayer(function () use ($api) { return $api->getStylesSpectre(); });
		$capacites['styleSpectre'] = is_array($spectre) && count(eversoloApi::normaliserStyles($spectre)) > 0;
		// Styles de la pochette : la route est recherchée de nouveau
		$this->setCache('routeStylesPochetteA', 0);
		yield;
		$pochette = $essayer(function () use ($api) { return $this->lireStylesPochette($api); });
		$capacites['stylePochette'] = is_array($pochette) && count($pochette) > 0;
		// Réglages avancés (arbre des réglages du lecteur, lecture seule)
		yield;
		$arbre = $essayer(function () use ($api) { return eversoloReglages::appeler($api, eversoloReglages::ARBRE); });
		$capacites['reglagesAvances'] = is_array($arbre) && isset($arbre['settings']) && is_array($arbre['settings']) && count($arbre['settings']) > 0;
		// Style sonore (firmware récent) : la lecture doit donner une sortie connue
		yield;
		$style = $essayer(function () use ($api) { return $api->getStyleSonore(null); });
		$capacites['styleSonore'] = is_array($style) && eversoloStyle::sortieValide($style['sortieActive'] !== '' ? $style['sortieActive'] : $style['sortie']);
		foreach ($capacites as $capacite => $presente) {
			if (!$presente) {
				$this->supprimerCommandesCapacite($capacite);
			}
		}
		yield;
		// La liaison réseau est relue en même temps (bouton « Redétecter les fonctions »)
		try {
			$this->detecterLiaison($api);
		} catch (Throwable $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('liaison réseau illisible', __FILE__) . ' : ' . $e->getMessage());
		}
		// Enregistré sur une copie relue en base : la détection dure quelques secondes, un réglage changé entre-temps est gardé
		$frais = eqLogic::byId($this->getId());
		$frais = is_object($frais) ? $frais : $this;
		foreach (array('capacites' => $capacites, 'capacitesDetectees' => date('Y-m-d H:i:s')) as $cle => $valeur) {
			$this->setConfiguration($cle, $valeur);
			$frais->setConfiguration($cle, $valeur);
		}
		log::add('eversolo', 'info', $this->getHumanName() . ' ' . __('fonctions détectées', __FILE__) . ' : ' . json_encode($capacites));
		// postSave crée les commandes des fonctions présentes (creerCommandes)
		$frais->save();
		// Listes des choix (styles, thèmes, couleurs) remplies tout de suite
		yield from $this->etapesListes($api);
		return $capacites;
	}

	/** Comme « Tester la connexion », après une restauration : relit le modèle, le firmware, l'adresse MAC et l'allumage à distance, et les enregistre ; @return array (lireIdentite) ; @throws Exception lecteur injoignable */
	public function relireFiche() {
		$fiche = $this->lireIdentite();
		foreach ($fiche as $cle => $valeur) {
			if ($valeur !== '') {
				$this->setConfiguration($cle, $valeur);
			}
		}
		$this->save(true);
		return $fiche;
	}

	/** Première détection si elle n'a pas encore été faite (lecteur éteint à la création, mise à jour depuis la 0.1.12) */
	public function detecterSiBesoin($api = null) {
		if (!$this->detectionNecessaire()) {
			return;
		}
		try {
			$this->detecterCapacites($api);
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('détection des fonctions reportée', __FILE__) . ' : ' . $e->getMessage());
		}
	}

	/** Vrai si les fonctions du lecteur n'ont pas été détectées, ou si une version plus récente du plugin en ajoute une */
	private function detectionNecessaire() {
		if (trim((string) $this->getConfiguration('ip', '')) === '') {
			return false;
		}
		$connues = $this->getConfiguration('capacites', array());
		return $this->getConfiguration('capacitesDetectees', '') === '' || !is_array($connues) || count(array_diff(self::CAPACITES, array_keys($connues))) > 0;
	}

	/** Supprime les commandes liées à une capacité (clé capacite de commands.json) que le lecteur n'a pas */
	private function supprimerCommandesCapacite($capacite) {
		foreach (self::catalogueCommandes() as $definition) {
			if (!isset($definition['capacite']) || $definition['capacite'] !== $capacite) {
				continue;
			}
			$cmd = $this->getCmd(null, $definition['logicalId']);
			if (is_object($cmd)) {
				log::add('eversolo', 'info', $this->getHumanName() . ' ' . __('commande retirée, réglage absent de ce lecteur', __FILE__) . ' : ' . $definition['nom']);
				$cmd->remove();
			}
		}
	}

	/** Liste de choix Jeedom des modes de lecture : « 0|Dans l'ordre;3|Répéter tout;… » */
	public static function listeModesLecture() {
		$paires = array();
		foreach (eversoloApi::MODES_LECTURE as $valeur => $nom) {
			$paires[] = $valeur . '|' . __($nom, __FILE__);
		}
		return implode(';', $paires);
	}

	/**
	 * Met à jour l'info « Mode d'écran ». Le lecteur dit seulement qu'une visualisation est à
	 * l'écran ('visu') : on garde la dernière demandée depuis Jeedom (VU-mètres par défaut).
	 * Après une demande depuis Jeedom ($brut vide), les relevés des 5 secondes suivantes sont
	 * ignorés : le lecteur annonce le nouveau mode avec retard.
	 * @param string $mode vu, spectre, pochette, accueil ou visu ; $brut : champs lus (vide si demande Jeedom)
	 * @param bool|null $appli isOpenApp du relevé, pour reconnaître l'accueil (lecteurs sans position exacte)
	 * @param string|null $position menu, pochette, infos ou zoom quand le lecteur la donne (vuDisplayMode/spDisplayMode) :
	 *                              le mode est alors exact et l'info « Écran plein écran » suit le zoom
	 */
	public function majModeEcran($mode, $brut = '', $appli = null, $position = null) {
		if ($brut === '') {
			// Demande faite depuis Jeedom : le lecteur met quelques secondes à l'annoncer
			$this->setCache('ecranDemandeA', time());
		} elseif ($position === null && time() - intval($this->getCache('ecranDemandeA', 0)) < 5) {
			// Sans position exacte (isVuMode seul, annoncé en retard) : relevés ignorés 5 s après une demande
			return;
		}
		// Hors visualisation : accueil si isOpenApp diffère de sa valeur sur la pochette ; sans isOpenApp,
		// l'accueil affiché par Jeedom reste affiché
		if ($position !== null) {
			$this->checkAndUpdateCmd('ecran_zoom', $position == 'zoom' ? 1 : 0);
		} elseif ($mode == 'pochette' && $brut !== '') {
			$appliPochette = $this->getCache('appliPochette', null);
			if (is_bool($appli) && is_bool($appliPochette)) {
				$mode = ($appli !== $appliPochette) ? 'accueil' : 'pochette';
			} elseif ($appli === null && $this->modeEcranActuel() == 'accueil') {
				$mode = 'accueil';
			}
		}
		if ($mode == 'visu') {
			$demandee = $this->getCache('visuDemandee', '');
			if ($demandee != 'vu' && $demandee != 'spectre') {
				$actuel = $this->modeEcranActuel();
				$demandee = ($actuel == 'spectre') ? 'spectre' : 'vu';
			}
			$mode = $demandee;
		}
		$modes = array('vu' => __('VU-mètres', __FILE__), 'spectre' => __('Spectre', __FILE__), 'pochette' => __('Pochette', __FILE__), 'accueil' => __('Accueil', __FILE__));
		if (!isset($modes[$mode])) {
			return;
		}
		if ($brut !== '' && $this->modeEcranActuel() != $mode) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' écran : ' . $mode . ' (' . $brut . ')');
		}
		$this->checkAndUpdateCmd('mode_ecran', $modes[$mode]);
	}

	/**
	 * Affiche la pochette, les VU-mètres ou le spectre sur le lecteur (eversoloApi::allerEcran : appuis
	 * vérifiés un à un sur l'état du lecteur), puis met l'info « Mode d'écran » à jour.
	 * @param string $cible 'pochette', 'vu', 'spectre' ou 'accueil'
	 * @param callable|null $annule vrai si une demande plus récente arrive : arrêt avant l'appui suivant
	 */
	public function changerEcran($api, $cible, $annule = null, $plein = null) {
		$actuel = $this->modeEcranActuel();
		$nom = $this->getHumanName();
		if ($cible == 'accueil') {
			// Touche Accueil : le menu du lecteur, quel que soit l'écran affiché. isOpenApp lu sur
			// l'accueil sert ensuite à le reconnaître (valeur contraire sur la pochette)
			$ecran = $api->allerAccueil();
			log::add('eversolo', 'debug', $nom . ' écran, accueil : ' . $ecran['brut']);
			if ($ecran['position'] === null && is_bool($ecran['appli']) && !$ecran['visu']) {
				$this->setCache('appliPochette', !$ecran['appli']);
			}
			$this->majModeEcran($ecran['position'] !== null ? eversoloApi::modeDePosition($ecran) : 'accueil', '', null, $ecran['position']);
			return;
		}
		$appli = $this->getCache('appliPochette', null);
		$journal = function ($texte) use ($nom) {
			log::add('eversolo', 'debug', $nom . ' écran, ' . $texte);
		};
		$resultat = $api->allerEcran($cible, in_array($actuel, array('vu', 'spectre'), true) ? $actuel : '', is_bool($appli) ? $appli : null, $journal, $actuel == 'accueil', $annule, $plein);
		log::add('eversolo', 'debug', $nom . ' écran : ' . $cible . ' demandé, ' . $resultat['mode'] . ' obtenu en ' . $resultat['appuis'] . ' appui(s)' . (empty($resultat['annule']) ? '' : ', interrompu par une demande plus récente'));
		// isOpenApp relevé sur la pochette : sert ensuite à reconnaître le menu
		if (is_bool($resultat['appliPochette'])) {
			$this->setCache('appliPochette', $resultat['appliPochette']);
		}
		if ($resultat['mode'] == 'vu' || $resultat['mode'] == 'spectre') {
			$this->setCache('visuDemandee', $resultat['mode']);
		}
		// Position connue (vuDisplayMode/spDisplayMode) : l'info plein écran suit aussi
		$this->majModeEcran($resultat['mode'], '', null, isset($resultat['zoom']) ? ($resultat['zoom'] ? 'zoom' : $resultat['mode']) : null);
	}

	/**
	 * Affiche les VU-mètres ou le spectre selon l'écran en cours : depuis un autre écran, en affichage normal
	 * (avec infos) ; si cette visualisation est déjà à l'écran, bascule normal ↔ plein écran. Sans la position
	 * exacte de l'écran (ancien firmware), on garde l'ancien comportement (aucune bascule).
	 * $nouveauChoix : vrai si la demande d'écran précédente, récente, visait un autre écran (pas de bascule).
	 */
	public function afficherVisualisation($api, $famille, $annule = null, $nouveauChoix = false) {
		$ecran = $api->lireEcran();
		if ($ecran['position'] === null) {
			$this->changerEcran($api, $famille, $annule);
			return;
		}
		// Clic juste après un autre écran (clics rapides) : l'écran lu peut être une étape d'un changement interrompu, pas un re-clic
		$plein = (!$nouveauChoix && $ecran['famille'] === $famille) ? ($ecran['position'] != 'zoom') : false;
		log::add('eversolo', 'debug', $this->getHumanName() . ' écran : ' . $famille . ($ecran['famille'] === $famille ? ' recliqué, ' : ', ') . ($plein ? 'plein écran' : 'affichage normal') . ' demandé');
		$this->changerEcran($api, $famille, $annule, $plein);
	}

	/**
	 * Bascule la visualisation affichée entre « avec infos » et plein écran (zoom). Hors visualisation,
	 * affiche en plein écran la dernière visualisation demandée (VU-mètres par défaut).
	 * Il faut la position exacte de l'écran (vuDisplayMode/spDisplayMode, DMP-A10 v1.6.15).
	 */
	public function basculerPleinEcran($api, $annule = null) {
		$ecran = $api->lireEcran();
		if ($ecran['position'] === null) {
			throw new Exception(__('Plein écran non disponible : le lecteur ne donne pas la position exacte de l\'écran', __FILE__));
		}
		if ($ecran['famille'] != '') {
			$famille = $ecran['famille'];
			$plein = ($ecran['position'] != 'zoom');
		} else {
			$famille = $this->getCache('visuDemandee', 'vu');
			$famille = in_array($famille, array('vu', 'spectre'), true) ? $famille : 'vu';
			$plein = true;
		}
		log::add('eversolo', 'debug', $this->getHumanName() . ' écran : ' . ($plein ? 'plein écran' : 'retour aux infos') . ' (' . $famille . ') demandé');
		$this->changerEcran($api, $famille, $annule, $plein);
	}

	/** Mode actuel de l'écran (vu, spectre, pochette ou accueil), d'après l'info « Mode d'écran » */
	public function modeEcranActuel() {
		$mode = $this->valeurInfo('mode_ecran');
		if ($mode == __('VU-mètres', __FILE__)) {
			return 'vu';
		}
		if ($mode == __('Accueil', __FILE__)) {
			return 'accueil';
		}
		return ($mode == __('Spectre', __FILE__)) ? 'spectre' : 'pochette';
	}

	/** Client API configuré pour ce lecteur */
	public function getApi($delaiTotal = 3.0) {
		$ip = $this->getConfiguration('ip', '');
		if ($ip === '') {
			throw new Exception(__('Adresse IP du lecteur non renseignée', __FILE__) . ' : ' . $this->getHumanName());
		}
		return new eversoloApi($ip, $this->getConfiguration('port', eversoloApi::PORT_DEFAUT), $delaiTotal);
	}

	/**
	 * Extinction demandée : la tuile passe tout de suite à « Éteint » (boutons inactifs), sans
	 * attendre que le démon constate l'absence de réponse.
	 */
	public function marquerEteint() {
		$this->setCache('eteintA', time());
		$this->quitterRecepteur();
		$this->checkAndUpdateCmd('etat', 0);
		$this->checkAndUpdateCmd('statut', __('Éteint', __FILE__));
	}

	/**
	 * État de l'écran (menu d'alimentation getPowerOption) et présence de la mise en veille.
	 * Fonction à part, aussi appelée à l'ouverture de la fenêtre Écran (relireEcran).
	 */
	private function lireEtatEcran($api) {
		try {
			$alimentation = $api->getOptionsAlimentation();
			$ecran = eversoloApi::ecranAllume($alimentation);
			if ($ecran !== null) {
				$this->checkAndUpdateCmd('ecran', $ecran ? 1 : 0);
				// Écran rallumé (molette touchée, télécommande) : l'état « Écran éteint » seul est oublié
				if ($ecran) {
					$this->majCache('ecranSeulEteint', false);
				}
			}
			// Mise en veille : seulement si le menu d'alimentation du lecteur la propose
			$tagVeille = eversoloApi::tagVeille($alimentation);
			$this->majCache('tagVeille', $tagVeille);
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('état de l\'écran illisible', __FILE__) . ' : ' . $e->getMessage());
		}
	}

	/**
	 * Relit le lecteur avant d'ouvrir la fenêtre Écran, pour que la sélection suive l'état réel : écran allumé
	 * ou éteint, mode affiché (getState), thème et luminosités de la molette.
	 */
	public function relireEcran() {
		try {
			$this->rafraichir(false);
		} catch (Exception $e) {
			// Relevé manqué : la fenêtre garde les dernières valeurs connues
		}
		$api = $this->getApi();
		$this->lireEtatEcran($api);
		// Thème et luminosités de la molette (les styles VU, Spectre et Pochette sont relus par la fenêtre elle-même)
		$this->lireReglagesAffichage($api);
	}

	/**
	 * Le lecteur répond 405 à getState (flux HLS qui le bloque) : il reste « allumé », la tuile affiche
	 * « Le lecteur ne donne plus son état » avec Redémarrer, Marche/arrêt, Stop et Suivant actifs. Le démon ne
	 * compte pas ce relevé comme manqué (le lecteur a répondu).
	 * @return bool true (le lecteur a répondu)
	 */
	private function marquerEtatBloque($raison) {
		$this->derniereErreur = '';
		if (time() - intval($this->getCache('eteintA', 0)) < self::DELAI_EXTINCTION) {
			return true;
		}
		if (intval($this->getCache('etatBloqueDepuis', 0)) == 0) {
			$this->setCache('etatBloqueDepuis', time());
			log::add('eversolo', 'warning', $this->getHumanName() . ' ' . __('ne donne plus son état (flux HLS ?) : lancer une autre source, ou redémarrer le lecteur si cela dure', __FILE__) . ' (' . $raison . ')');
		}
		$this->majCache('joignable', 1);
		$this->checkAndUpdateCmd('etat', 1);
		$this->checkAndUpdateCmd('etat_bloque', 1);
		return true;
	}

	/**
	 * Radio en cours : info « Radio en cours », identifiant de la station (station « En cours » de la
	 * fenêtre Radios) et début d'écoute (compteur de la tuile), remis à zéro à chaque changement de station.
	 */
	private function majRadio(array $etat) {
		$this->checkAndUpdateCmd('lecture_radio', $etat['radio'] ? 1 : 0);
		$this->majCache('radioStation', $etat['radio'] ? $etat['idStation'] : '');
		$cle = $etat['radio'] ? ($etat['idStation'] !== '' ? $etat['idStation'] : $etat['titre']) : '';
		if ($cle !== (string) $this->getCache('radioCle', '')) {
			$this->setCache('radioCle', $cle);
			$this->checkAndUpdateCmd('debut_ecoute', $cle !== '' ? time() : 0);
		}
	}

	/** Raison du dernier relevé manqué ('' si le dernier a réussi) */
	public $derniereErreur = '';
	/** Relevé resserré (s) demandé par le fondu de volume au démon, null sinon */
	public $intervalleFondu = null;
	/** Lectures secondaires, de la plus utile à la moins urgente */
	const LECTURES = array('entrees', 'paroles', 'ecran', 'reglages', 'detection', 'listes', 'favoris', 'recents', 'liaison');
	/** Lectures secondaires demandées, par lecteur : objet eversolo qui les fait, et file (nom => Generator commencé ou null) */
	private static $lectures = array();

	/** Relecture par le démon des entrées et sorties, et de l'état de l'écran, sans changement remarqué (s) */
	const DELAI_ENTREES = 60;
	const DELAI_ECRAN = 30;
	/** Lecture arrêtée depuis REPOS_APRES secondes : un relevé du démon toutes les REPOS_INTERVALLE secondes au plus */
	const REPOS_APRES = 300;
	const REPOS_INTERVALLE = 3;
	/** Mémoire du démon, par lecteur : heure de la dernière demande de chaque lecture ('entrees', 'ecran') et de l'arrêt de la lecture ('arret') */
	private static $rythme = array();

	/** Vrai si la lecture $nom date de plus de $delai secondes pour ce lecteur, ou si $forcer ; elle est alors notée comme faite */
	private function lectureEchue($nom, $delai, $forcer = false) {
		$id = intval($this->getId());
		if (!$forcer && time() - (self::$rythme[$id][$nom] ?? 0) < $delai) {
			return false;
		}
		self::$rythme[$id][$nom] = time();
		return true;
	}

	/** Note depuis quand la lecture est arrêtée ; @param bool $joue true : lecture en cours, ou commande reçue (retour au rythme normal) */
	public function noterLecture($joue) {
		$id = intval($this->getId());
		if ($joue) {
			unset(self::$rythme[$id]['arret']);
		} elseif (!isset(self::$rythme[$id]['arret'])) {
			self::$rythme[$id]['arret'] = time();
		}
	}

	/** Vrai si la lecture est arrêtée depuis assez longtemps pour espacer les relevés (démon) */
	public function auRepos() {
		$arret = self::$rythme[intval($this->getId())]['arret'] ?? null;
		return $arret !== null && time() - $arret >= self::REPOS_APRES;
	}

	/** Secondes jusqu'au relevé suivant du démon : intervalle choisi, plus long au repos ; @return int */
	public function intervalleReleve() {
		$intervalle = intval($this->getConfiguration('intervalle', self::INTERVALLE_DEFAUT));
		return $this->auRepos() ? max($intervalle, self::REPOS_INTERVALLE) : $intervalle;
	}

	/** Ajoute à la file de ce lecteur les lectures marquées true dans $voulues (nom => bool) ; une lecture déjà commencée continue */
	private function demanderLectures(array $voulues) {
		$id = intval($this->getId());
		if (!isset(self::$lectures[$id])) {
			self::$lectures[$id] = array('objet' => $this, 'file' => array());
		}
		foreach (array_keys(array_filter($voulues)) as $nom) {
			if (!array_key_exists($nom, self::$lectures[$id]['file'])) {
				self::$lectures[$id]['file'][$nom] = null;
			}
		}
	}

	/** Vrai si des lectures secondaires restent à faire pour ce lecteur */
	public function lecturesEnAttente() {
		$id = intval($this->getId());
		return isset(self::$lectures[$id]) && count(self::$lectures[$id]['file']) > 0;
	}

	/**
	 * Fait les lectures secondaires en attente, étape par étape, sous le verrou du lecteur. Avec un budget (démon), s'arrête dès qu'il est dépassé ou
	 * qu'une commande attend le lecteur : la suite est faite au passage suivant. @param float|null $budget secondes, null : tout lire
	 */
	public function lireSecondaires($budget = null) {
		$id = intval($this->getId());
		if (!isset(self::$lectures[$id])) {
			return;
		}
		$suivi = &self::$lectures[$id];
		// Équipement relu par le démon : une lecture commencée avec l'ancien objet repart du début, pour ne pas enregistrer d'anciens réglages
		if ($suivi['objet'] !== $this) {
			$suivi['objet'] = $this;
			$suivi['file'] = array_fill_keys(array_keys($suivi['file']), null);
		}
		$fin = $budget === null ? INF : microtime(true) + $budget;
		foreach (self::LECTURES as $nom) {
			while (array_key_exists($nom, $suivi['file'])) {
				if ($budget !== null && (microtime(true) >= $fin || eversoloApi::commandeEnAttente($this->fichierVerrou()))) {
					return;
				}
				try {
					if ($suivi['file'][$nom] === null) {
						$suivi['file'][$nom] = $this->etapesLecture($nom);
						$suivi['file'][$nom]->current();
					} else {
						$suivi['file'][$nom]->next();
					}
					$finie = !$suivi['file'][$nom]->valid();
				} catch (Exception $e) {
					$finie = true;
					log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('lecture reportée', __FILE__) . ' (' . $nom . ') : ' . $e->getMessage());
				}
				if ($finie) {
					unset($suivi['file'][$nom]);
				}
			}
		}
	}

	/** Étapes d'une lecture secondaire ($nom : voir LECTURES) ; @return Generator, une pause possible après chaque étape */
	private function etapesLecture($nom) {
		$api = $this->getApi();
		switch ($nom) {
			case 'entrees':
				$this->majEntreesSorties(eversoloApi::normaliserEntreesSorties($api->getEntreesSorties()));
				break;
			case 'paroles':
				$this->lireEtatParoles();
				break;
			case 'ecran':
				$this->lireEtatEcran($api);
				break;
			case 'reglages':
				$this->majCommandesReglages(false);
				break;
			case 'detection':
				// Relue après l'enregistrement de l'équipement, une détection finie ne recommence pas
				if ($this->detectionNecessaire()) {
					yield from $this->etapesDetection($api);
				}
				break;
			case 'listes':
				// La détection vient peut-être de les lire
				if ($this->listesARelire()) {
					yield from $this->etapesListes($api);
				}
				break;
			case 'favoris':
				yield from $this->etapesFavoris();
				break;
			case 'recents':
				$this->lireRecents();
				break;
			case 'liaison':
				$this->majLiaisonPeriodique();
				break;
		}
	}

	/** Va au bout d'une lecture par étapes ; @return mixed son résultat */
	private static function terminer(Generator $etapes) {
		while ($etapes->valid()) {
			$etapes->next();
		}
		return $etapes->getReturn();
	}

	/**
	 * Passe le lecteur hors ligne (appelé par le démon après ECHECS_HORS_LIGNE relevés manqués de suite).
	 * @param string $raison message de la dernière erreur, pour le journal
	 */
	public function declarerHorsLigne($raison = '') {
		if ($this->getCache('joignable', 1) == 1) {
			log::add('eversolo', 'warning', $this->getHumanName() . ' ' . __('ne répond pas', __FILE__) . ' : ' . $raison);
		}
		$this->majCache('joignable', 0);
		$this->quitterRecepteur();
		$this->checkAndUpdateCmd('etat', 0);
		$this->checkAndUpdateCmd('statut', __('Hors ligne', __FILE__));
	}

	/**
	 * Interroge le lecteur et met à jour les commandes info.
	 * Une commande n'émet un événement que si sa valeur change.
	 *
	 * Un relevé manqué ne change rien à l'affichage : seul le démon, qui compte les échecs de
	 * suite, déclare le lecteur hors ligne (declarerHorsLigne).
	 *
	 * @param bool $avecEntreesSorties relire aussi les listes d'entrées et de sorties
	 * @param bool $depuisDemon relevé du démon : délai de requête réduit (DELAI_RELEVE_DEMON)
	 * @param array|Throwable|null $etatBrut réponse getState déjà lue (relevé groupé du démon) ou son erreur ;
	 *                                       null : on interroge le lecteur ici
	 * @return bool true si le lecteur a répondu ; sinon la raison est dans $derniereErreur
	 */
	public function rafraichir($avecEntreesSorties = true, $depuisDemon = false, $etatBrut = null) {
		$api = $depuisDemon ? $this->getApi(self::DELAI_RELEVE_DEMON) : $this->getApi();
		try {
			if ($etatBrut instanceof Throwable) {
				throw $etatBrut;
			}
			$brut = $etatBrut === null ? $api->getEtat() : $etatBrut;
			// AirPlay, Connect ou application : l'ancien titre du lecteur ne compte plus (cœur, playlists, relance)
			$brut = is_array($brut) ? eversoloApi::sansAncienTitre($brut) : $brut;
			$etat = $api->normaliserEtat($brut);
			$etat['statut'] = $this->statutApplication($etat, intval($brut['position'] ?? 0));
		} catch (Exception $e) {
			// Statut 405 = le lecteur répond mais ne donne plus son état (bloqué par certains flux HLS)
			if ($e->getCode() == 405) {
				return $this->marquerEtatBloque($e->getMessage());
			}
			$this->derniereErreur = $e->getMessage();
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('relevé manqué', __FILE__) . ' : ' . $e->getMessage());
			return false;
		}
		$this->derniereErreur = '';
		// Dernier titre de chaque service de streaming (pour le relancer plus tard)
		$this->memoriserStreaming($brut);
		// L'état revient après un blocage (405) : bandeau retiré
		if ($this->getCache('etatBloqueDepuis', 0) > 0) {
			log::add('eversolo', 'info', $this->getHumanName() . ' ' . __('donne de nouveau son état', __FILE__));
			$this->setCache('etatBloqueDepuis', 0);
		}
		$this->checkAndUpdateCmd('etat_bloque', 0);
		// Extinction demandée il y a peu : le lecteur répond encore quelques secondes en s'arrêtant,
		// on garde la tuile « éteinte » au lieu de la rallumer
		if (time() - intval($this->getCache('eteintA', 0)) < self::DELAI_EXTINCTION) {
			return true;
		}
		if ($this->getCache('joignable', 1) == 0) {
			// De retour : entrées, sorties et écran relus sans attendre
			unset(self::$rythme[intval($this->getId())]);
			log::add('eversolo', 'info', $this->getHumanName() . ' ' . __('répond de nouveau', __FILE__));
		}
		$this->majCache('joignable', 1);
		$this->majCache('volumeMax', $etat['volumeMax']);

		$this->checkAndUpdateCmd('etat', 1);
		$this->checkAndUpdateCmd('statut', $etat['statut']);
		$this->checkAndUpdateCmd('titre', $etat['titre']);
		$this->checkAndUpdateCmd('artiste', $etat['artiste']);
		$this->checkAndUpdateCmd('album', $etat['album']);
		// Radio (avant la pochette, qui peut reprendre le logo de la station)
		$this->majRadio($etat);
		$pochette = $etat['pochette'];
		if ($pochette === '' && $etat['radio'] && $etat['idStation'] !== '') {
			$logos = $this->getCache('logosRadios', array());
			$pochette = (is_array($logos) && isset($logos[$etat['idStation']])) ? (string) $logos[$etat['idStation']] : '';
		}
		// Bluetooth : pochette et durée du catalogue de Deezer, si l'utilisateur l'a choisi
		$bluetooth = $this->completerBluetooth($etat);
		$pochette = $pochette !== '' ? $pochette : $bluetooth['image'];
		$this->checkAndUpdateCmd('pochette', $pochette);
		$this->checkAndUpdateCmd('volume', $etat['volume']);
		$this->checkAndUpdateCmd('muet', $etat['muet'] ? 1 : 0);
		$this->checkAndUpdateCmd('caracteristiques', $etat['caracteristiques']);
		// Application mise en pause pour laisser la place à un récepteur choisi : elle est l'origine, comme un service de streaming en pause, et la tuile attend le téléphone
		$this->checkAndUpdateCmd('origine', $this->recepteurAttendu($etat) ? $etat['appliNom'] : $etat['origine']);
		$this->majRecepteur($etat);
		// Téléphone, tablette ou ordinateur connecté en Bluetooth, nommé sur la pochette
		$this->checkAndUpdateCmd('appareil_bluetooth', (string) ($etat['appareilBluetooth'] ?? ''));
		$this->checkAndUpdateCmd('lecture_locale', $etat['local'] ? 1 : 0);
		// Podcast en cours (la tuile masque alors À suivre, Albums et le mode de lecture, comme pour une radio)
		$this->checkAndUpdateCmd('lecture_podcast', !empty($etat['podcast']) ? 1 : 0);
		$this->checkAndUpdateCmd('position', $etat['position']);
		$this->checkAndUpdateCmd('duree', $etat['duree'] > 0 ? $etat['duree'] : $bluetooth['duree']);
		if ($etat['volumeDb'] !== null) {
			$this->checkAndUpdateCmd('volume_db', $etat['volumeDb']);
			$this->majEchelleDb($etat['volumeDb'], $etat['volume'], $etat['volumeMax']);
		}
		$this->majModeEcran($etat['modeEcran'], $etat['ecranBrut'], $etat['appliOuverte'], $etat['positionEcran']);
		$this->checkAndUpdateCmd('dsp', $etat['dsp'] ? 1 : 0);
		$this->checkAndUpdateCmd('caisson', $etat['caisson'] ? 1 : 0);
		$this->noterIndicateurs(array('dsp' => $etat['dsp'] !== null, 'caisson' => $etat['caisson'] !== null));
		$this->majCache('iconeService', $etat['iconeService']);
		$this->checkAndUpdateCmd('sortie_dac', $etat['sortieDac']);
		$this->checkAndUpdateCmd('file_attente', $etat['fileAttente'] ? 1 : 0);
		// Paroles annoncées par le lecteur pour ce titre, et ce qu'il faut pour les lire (identifiant, type, durée)
		self::apprendreSource(intval($etat['sourceMorceau'] ?? -1), (string) ($etat['origine'] ?? ''));
		$this->majCache('parolesTitre', array('id' => intval($etat['idMorceau'] ?? 0), 'type' => intval($etat['typeMorceau'] ?? 3), 'recherche' => !empty($etat['parolesRecherche']), 'dureeMs' => intval($etat['duree']) * 1000));
		// Titre ajoutable à une playlist de l'appareil (0 : non, 1 : fichier de la bibliothèque, 2 : titre Qobuz ou autre service Airable)
		// Ni cœur ni playlist pour une musique qui n'est pas celle du lecteur (application, Connect, AirPlay, DLNA, Bluetooth, entrée externe)
		$aLui = $this->titreDuLecteur($etat);
		$favoriBiblio = $aLui && array_key_exists('favoriBiblio', $etat) ? $etat['favoriBiblio'] : null;
		$this->majPlaylistAjout($aLui ? $brut : null, $favoriBiblio !== null ? intval($etat['idMorceau'] ?? 0) : 0);
		// Cœur de la tuile ; aussi pour un titre de streaming (liste gardée par le plugin)
		$this->majFavoriTitre($favoriBiblio, intval($etat['idMorceau'] ?? 0), $aLui && $favoriBiblio === null ? $this->favoriEnCours($brut) : null);
		$this->checkAndUpdateCmd('paroles_dispo', $this->etatParoles(!empty($etat['paroles']), intval($etat['idMorceau'] ?? 0), intval($etat['duree']) * 1000));
		$this->checkAndUpdateCmd('avance_possible', $etat['avancePossible'] ? 1 : 0);
		if ($etat['modeLecture'] !== null) {
			$this->checkAndUpdateCmd('mode_lecture', __(eversoloApi::MODES_LECTURE[$etat['modeLecture']], __FILE__));
		}
		$this->majCache('modeLecturePresent', $etat['modeLecture'] !== null);
		$this->majCache('indexPiste', $etat['indexPiste']);
		// Fondu de volume entre les pistes (démon seulement, sous le verrou du lecteur)
		$this->intervalleFondu = null;
		if ($depuisDemon && !$this->reveilRelever($api, $etat)) {
			$this->etapeFondu($api, $etat);
		}
		$this->majMac($etat['mac']);
		if ($depuisDemon) {
			$this->maintenirEcranEveille($api);
		}
		// Lectures secondaires (entrées, écran, listes, favoris) : le démon les fait ensuite, peu à peu ; une commande fait tout de suite celles qui la concernent
		// Une simple commande (suivant, pause…) ne relit pas les entrées et sorties : le démon remarque le changement au relevé suivant et s'en charge
		$change = ($depuisDemon || $avecEntreesSorties) && $this->entreeSortieARelire($etat);
		if ($depuisDemon) {
			// Entrée externe, Bluetooth ou application : jamais au repos, le lecteur n'y annonce pas toujours la lecture
			$this->noterLecture(!in_array($etat['statut'], array('Pause', 'Arrêt'), true) || !$this->titreDuLecteur($etat));
			$entrees = ($change || $avecEntreesSorties) && $this->lectureEchue('entrees', self::DELAI_ENTREES, $change);
			$ecran = $avecEntreesSorties && $this->lectureEchue('ecran', self::DELAI_ECRAN);
		} else {
			$entrees = $change || $avecEntreesSorties;
			$ecran = $avecEntreesSorties;
		}
		$recents = $depuisDemon && $this->recentsARelire(intval($etat['idMorceau'] ?? 0));
		$this->demanderLectures(array(
			'entrees' => $entrees,
			'paroles' => $depuisDemon && $this->parolesAVerifier(!empty($etat['paroles']), intval($etat['idMorceau'] ?? 0), intval($etat['duree']) * 1000),
			'ecran' => $ecran,
			'reglages' => $avecEntreesSorties || ($depuisDemon && $this->choixRecent()),
			'detection' => $avecEntreesSorties && $this->detectionNecessaire(),
			'listes' => $avecEntreesSorties && $this->listesARelire(),
			'favoris' => ($depuisDemon || $avecEntreesSorties) && $this->favorisARelire(),
			'recents' => $recents,
			'liaison' => $depuisDemon || $avecEntreesSorties,
		));
		if (!$depuisDemon) {
			$this->lireSecondaires();
		}
		return true;
	}

	/** Marge avant l'écran de veille pour le réveil de l'écran (s) ; durée relue sur le lecteur au plus toutes les 30 min */
	const VEILLE_MARGE = 60;
	const VEILLE_RELIRE = 1800;

	/**
	 * Option « Empêcher l'écran de veille » : 1 min avant la durée de veille du lecteur, envoie la touche « écran allumé »
	 * (Key.Screen.ON), qui remet à zéro le compte à rebours sans éteindre l'écran (test, DMP-A10).
	 * Rien n'est envoyé si l'écran est éteint (choix de l'utilisateur) ; appelé par le démon à chaque relevé.
	 */
	private function maintenirEcranEveille($api) {
		if (!$this->optionOui('veilleEmpecher', 0)) {
			return;
		}
		$maintenant = time();
		$duree = intval($this->getCache('veilleDureeS', 0));
		if ($duree <= 0 || $maintenant - intval($this->getCache('veilleDureeLue', 0)) >= self::VEILLE_RELIRE) {
			try {
				$duree = eversoloApi::dureeVeilleSecondes($api->lireVeille());
			} catch (Exception $e) {
				$duree = 0;
			}
			$this->setCache('veilleDureeLue', $maintenant);
			$this->setCache('veilleDureeS', $duree);
		}
		if ($duree <= 0) {
			return;
		}
		$dernier = intval($this->getCache('veilleReveilA', 0));
		if ($dernier <= 0) {
			$this->setCache('veilleReveilA', $maintenant);
			return;
		}
		if ($maintenant - $dernier < max(30, $duree - self::VEILLE_MARGE)) {
			return;
		}
		// Écran éteint volontairement : on ne le rallume pas (état relu juste avant)
		$this->lireEtatEcran($api);
		$this->setCache('veilleReveilA', $maintenant);
		if ($this->valeurInfo('ecran') !== '1' || $this->getCache('ecranSeulEteint', false)) {
			return;
		}
		try {
			$api->envoyerTouche('Key.Screen.ON');
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('écran réveillé avant l\'écran de veille', __FILE__));
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('réveil de l\'écran impossible', __FILE__) . ' : ' . $e->getMessage());
		}
	}

	/** Heure prévue du prochain réveil de l'écran (« HH:MM ») ; '' si l'option est coupée ou la durée inconnue */
	public function prochainReveilEcran() {
		$duree = intval($this->getCache('veilleDureeS', 0));
		if (!$this->optionOui('veilleEmpecher', 0) || $duree <= 0) {
			return '';
		}
		$dernier = intval($this->getCache('veilleReveilA', 0));
		return date('H:i', ($dernier > 0 ? $dernier : time()) + max(30, $duree - self::VEILLE_MARGE));
	}

	/**
	 * Option oui/non (0 ou 1) de l'équipement. Lit le tableau de configuration en direct : getConfiguration($cle, $defaut)
	 * rend le défaut pour la valeur « 0 » (vide en PHP), ce qui remettait à « oui » une option réglée sur « non ».
	 * Entrée : clé, défaut (0/1). Sortie : bool.
	 */
	public function optionOui($cle, $defaut = 1) {
		$config = $this->getConfiguration();
		if (!is_array($config) || !isset($config[$cle]) || !in_array((string) $config[$cle], array('0', '1'), true)) {
			return intval($defaut) == 1;
		}
		return (string) $config[$cle] === '1';
	}

	/**
	 * État du fondu de volume : 'actif', 'inactif' (icône barrée sur la tuile) ou 'cache' (fondu coupé, pas d'icône).
	 * Sans réglage « fonduEtat » (anciennes versions) : fondu = 1 donne actif, fondu = 0 avec icône donne inactif, sinon caché.
	 * Lit le tableau de configuration en direct (voir optionOui). Sortie : texte.
	 */
	public function etatFondu() {
		$config = $this->getConfiguration();
		$config = is_array($config) ? $config : array();
		$e = isset($config['fonduEtat']) ? (string) $config['fonduEtat'] : '';
		if (in_array($e, array('actif', 'inactif', 'cache'), true)) {
			return $e;
		}
		if (isset($config['fondu']) && (string) $config['fondu'] === '1') {
			return 'actif';
		}
		return (isset($config['fonduIcone']) && (string) $config['fonduIcone'] === '1') ? 'inactif' : 'cache';
	}

	/**
	 * Applique le choix de la fenêtre du fondu : 'fin', 'debut' ou 'les2' (fondu actif de ce type), 'off' (fondu désactivé, type conservé).
	 * Enregistre fonduEtat, fondu, fonduMode, fonduFin et fonduDebut (lus par le démon) puis prévient les tuiles. Entrée : texte ; sans sortie.
	 */
	public function choisirFondu($choix) {
		if ($choix !== 'off') {
			$this->setConfiguration('fonduMode', $choix);
			$this->setConfiguration('fonduFin', $choix !== 'debut' ? '1' : '0');
			$this->setConfiguration('fonduDebut', $choix !== 'fin' ? '1' : '0');
		}
		$this->setConfiguration('fonduEtat', $choix === 'off' ? 'inactif' : 'actif');
		$this->setConfiguration('fondu', $choix === 'off' ? '0' : '1');
		$this->save(true);
		self::signalerChangementEquipements();
		$this->noterOptions();
	}

	/**
	 * La tuile est-elle celle du plugin (Studio, Nuit ou template avancé) ? Avec « Standard Jeedom », la recopie de l'écran, les paroles
	 * de secours, le fondu et le réveil (sauf remis en marche par une commande) sont inactifs ; leurs choix reviennent avec un template. @return bool
	 */
	public function tuileDuPlugin() {
		return $this->getConfiguration('affichage', 'standard') !== 'standard';
	}

	/** Le fondu ou le réveil peut-il servir ? Oui avec un template ; avec « Standard Jeedom », seulement après sa commande « Activer ». @param string $cle fondu ou reveil ; @return bool */
	private function optionPermise($cle) {
		return $this->tuileDuPlugin() || (string) $this->getConfiguration($cle . 'Standard', '') === '1';
	}

	/** Met à jour les infos « Pas du volume », « Fondu actif », « Réveil actif » et « Heure du réveil » ; sans entrée ni sortie */
	public function noterOptions() {
		$this->checkAndUpdateCmd('volume_pas', self::textePas($this->pasVolume(), $this->unitePas()));
		$this->checkAndUpdateCmd('fondu_actif', $this->fonduActif() ? 1 : 0);
		$this->reveilNoterHeure();
	}

	/**
	 * Commandes « Activer » et « Couper » du fondu et du réveil, quel que soit l'affichage ; le type de fondu, l'heure et les jours sont gardés.
	 * @param string $commande fondu_activer, fondu_couper, reveil_activer ou reveil_couper ; @throws Exception réveil jamais réglé ou sans jour
	 */
	public function optionCommande($commande) {
		list($cle, $action) = explode('_', $commande);
		$activer = $action === 'activer';
		$reveil = $this->getConfiguration('reveil', array());
		$regle = is_array($reveil) && count($reveil) > 0;
		$reveil = eversoloReveil::normaliser($reveil);
		if ($cle === 'reveil' && $activer && (!$regle || count($reveil['jours']) === 0)) {
			throw new Exception(__('Réveil jamais réglé : avec un template, choisissez d\'abord l\'heure et les jours dans « Réglages avancés », onglet « Réveil »', __FILE__));
		}
		// Réveil déjà en marche : rien à changer (une sonnerie en préparation serait remise au lendemain)
		if ($cle === 'reveil' && $activer && $this->reveilConfig()['actif']) {
			return;
		}
		$this->setConfiguration($cle . 'Standard', $activer && !$this->tuileDuPlugin() ? '1' : '');
		if ($cle === 'fondu' && ($activer || $this->etatFondu() === 'actif')) {
			$mode = (string) $this->getConfiguration('fonduMode', 'les2');
			$this->choisirFondu(!$activer ? 'off' : (in_array($mode, array('fin', 'debut'), true) ? $mode : 'les2'));
			return;
		}
		if ($cle === 'reveil' && $regle) {
			$this->setConfiguration('reveil', array('actif' => $activer, 'modifie' => time()) + $reveil);
		}
		if ($cle === 'reveil' && $activer) {
			$this->setConfiguration('reveilProgressif', 'oui');
		}
		$this->save(true);
		self::signalerChangementEquipements();
		$this->noterOptions();
	}

	/** Le fondu de volume est-il actif ? (option expérimentale de l'équipement et bouton de la tuile) */
	public function fonduActif() {
		return $this->optionPermise('fondu') && $this->etatFondu() === 'actif' && ($this->optionOui('fonduFin', 1) || $this->optionOui('fonduDebut', 1));
	}

	/**
	 * Une étape du fondu de volume (voir eversoloFondu::decider), à chaque relevé du démon.
	 * Entrée : API du lecteur, état normalisé. Envoie le volume si besoin ; ne fait jamais échouer le relevé.
	 */
	private function etapeFondu($api, array $etat) {
		try {
			$cle = 'eversolo::fondu::' . intval($this->getId());
			$memoire = cache::byKey($cle)->getValue(array());
			$memoire = is_array($memoire) ? $memoire : array();
			// Entrée externe (optique, coaxiale, RCA, XLR, ARC, USB, Bluetooth) : début et fin des pistes inconnus, jamais de fondu ; le volume est rendu si un fondu était en cours
			$actif = $this->fonduActif() && !isset($this->entreesExternes()[(string) $this->valeurInfo('source')]);
			if (!$actif && ($memoire['phase'] ?? 'aucune') === 'aucune') {
				if (count($memoire) > 0) {
					cache::set($cle, array());
				}
				return;
			}
			$reglages = array(
				'actif' => $actif,
				'fin' => $this->optionOui('fonduFin', 1),
				'finDuree' => eversoloFondu::borner($this->getConfiguration('fonduFinDuree', ''), eversoloFondu::FIN_MIN, eversoloFondu::FIN_MAX, eversoloFondu::FIN_DEFAUT),
				'debut' => $this->optionOui('fonduDebut', 1),
				'debutDuree' => eversoloFondu::borner($this->getConfiguration('fonduDebutDuree', ''), eversoloFondu::DEBUT_MIN, eversoloFondu::DEBUT_MAX, eversoloFondu::DEBUT_DEFAUT),
				'pasDb' => floatval($this->getCache('pasDb', 0)),
			);
			$etape = eversoloFondu::decider($memoire, $etat, $reglages, microtime(true));
			if ($etape['volume'] !== null) {
				$api->setVolume($etape['volume']);
				$this->checkAndUpdateCmd('volume', intval(round($etape['volume'] * 100 / max(1, intval($etat['volumeMax'])))));
			}
			if ($etape['note'] !== '') {
				log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('fondu', __FILE__) . ' : ' . $etape['note']);
			}
			if ($etape['etat'] !== $memoire) {
				cache::set($cle, $etape['etat']);
			}
			$this->intervalleFondu = $etape['intervalle'];
		} catch (Throwable $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('fondu impossible', __FILE__) . ' : ' . $e->getMessage());
		}
	}

	/*     * ********************Réveil progressif******************** */

	/** Nombre de demandes d'allumage par la commande secondaire : une toutes les N (une commande « bascule » ne doit pas éteindre un lecteur qui démarre) */
	const REVEIL_SECONDAIRE = 4;

	/** Le réveil progressif est-il proposé (option d'équipement expérimentale) ? Sinon : ni onglet, ni heure sur la tuile, ni sonnerie ; ses réglages sont gardés */
	public function reveilActive() {
		return $this->optionPermise('reveil') && $this->getConfiguration('reveilProgressif', 'non') === 'oui';
	}

	/** Refuse une action du réveil quand son option est désactivée ; @throws Exception */
	private function reveilExiger() {
		if (!$this->reveilActive()) {
			throw new Exception(__('Le réveil progressif est désactivé dans l\'équipement', __FILE__));
		}
	}

	/** Réglages du réveil, complets et contrôlés ; jamais actif si l'option est désactivée ; @return array eversoloReveil::normaliser */
	public function reveilConfig() {
		$c = eversoloReveil::normaliser($this->getConfiguration('reveil', array()));
		$c['actif'] = $c['actif'] && $this->reveilActive();
		return $c;
	}

	/** Met à jour les infos « Heure du réveil » (vide si aucune sonnerie n'est prévue) et « Réveil actif » */
	private function reveilNoterHeure() {
		$c = $this->reveilConfig();
		$prevu = eversoloReveil::prochain($c, time()) !== null;
		$this->checkAndUpdateCmd('reveil_heure', $prevu ? eversoloReveil::heureTexte($c['heure']) : '');
		$this->checkAndUpdateCmd('reveil_actif', $prevu ? 1 : 0);
	}

	/** État mémorisé du réveil (phase, heure…) ; @return array */
	private function reveilMemoire() {
		$m = cache::byKey('eversolo::reveil::' . intval($this->getId()))->getValue(array());
		return is_array($m) ? $m : array();
	}

	/** Unité et bornes des deux volumes du réveil, d'après l'option « Affichage du volume » ; en % tant que l'échelle en dB du lecteur est inconnue ; @return array unite, min, max, pas, saut */
	private function reveilVolume() {
		$pasDb = floatval($this->getCache('pasDb', 0));
		$max = intval($this->getCache('volumeMax', 0));
		if ($this->uniteVolume() === 'db' && $pasDb > 0 && $max > 0) {
			return array('unite' => 'db', 'min' => -$max * $pasDb, 'max' => 0, 'pas' => $pasDb, 'saut' => $this->pasVolume('db'));
		}
		return array('unite' => 'pourcent', 'min' => 0, 'max' => 100, 'pas' => 1, 'saut' => $this->uniteVolume() === 'db' ? 1 : $this->pasVolume('pourcent'));
	}

	/** Volume du réveil en clair (« −32,5 dB » ou « 40 % »), dans l'unité affichée par l'onglet « Réveil » ; @param float $part 0 à 100 ; @return string */
	public function reveilVolumeTexte($part) {
		$v = $this->reveilVolume();
		$x = self::reveilVolumeAffiche($part, $v);
		return ($x < 0 ? '−' : '') . str_replace('.', ',', (string) round(abs($x), 1)) . ' ' . ($v['unite'] === 'db' ? 'dB' : '%');
	}

	/** Volume gardé en pour cent, dans l'unité affichée ; @param float $part 0 à 100 ; array $volume reveilVolume ; @return float|int */
	private static function reveilVolumeAffiche($part, array $volume) {
		return $volume['unite'] === 'db' ? round(round((100 - $part) * $volume['min'] / 100 / $volume['pas']) * $volume['pas'], 2) : intval(round($part));
	}

	/** Prochaine sonnerie, celle qui vient de se terminer exclue ; @return array|null texte (« lundi 28 décembre à 07:00 »), a (heure Unix) ; null si aucune n'est prévue */
	private function reveilProchain() {
		$t = eversoloReveil::prochain($this->reveilConfig(), max(time(), intval($this->reveilMemoire()['fait'] ?? 0)));
		return $t === null ? null : array('texte' => eversoloReveil::dateTexte($t), 'a' => $t);
	}

	/** Tout ce que montre l'onglet « Réveil » ; @return array réglages en clair, volume (unité), prochain (texte ou ''), prochainA (heure Unix ou 0), enCours, admin, demon, limites */
	public function reveilEtat() {
		$c = $this->reveilConfig();
		$volume = $this->reveilVolume();
		$memoire = $this->reveilMemoire();
		$demande = (string) cache::byKey('eversolo::reveilDemande::' . intval($this->getId()))->getValue('');
		$prochain = $this->reveilProchain();
		$scenario = $c['scenario'] > 0 && class_exists('scenario') ? scenario::byId($c['scenario']) : null;
		$phase = $memoire['phase'] ?? '';
		$demon = self::deamon_info();
		return array_merge($c, array(
			'depart' => self::reveilVolumeAffiche($c['depart'], $volume), 'final' => self::reveilVolumeAffiche($c['final'], $volume), 'volume' => $volume,
			'musiqueTexte' => $c['musique'] === 'reprendre' ? __('Reprendre la dernière lecture', __FILE__) : $c['musiqueNom'],
			'scenarioNom' => $c['scenario'] === 0 ? '' : (is_object($scenario) ? $scenario->getHumanName() : __('Scénario supprimé', __FILE__)),
			'prochain' => $prochain === null ? '' : $prochain['texte'], 'prochainA' => $prochain === null ? 0 : $prochain['a'],
			'enCours' => $demande === 'essai' || ($demande !== 'arret' && ($phase !== '' && ($phase !== 'arme' || !empty($memoire['essai']) || time() >= $memoire['t']))),
			'admin' => function_exists('isConnect') && isConnect('admin'),
			'demon' => $demon['state'] === 'ok',
			'limites' => $this->reveilLimites(),
		));
	}

	/** Le lecteur peut-il être allumé par Jeedom ? ; @return array ok (bool), texte affiché sous « Limites » */
	private function reveilLimites() {
		if ($this->liaisonWifi()) {
			return $this->allumageSecondaireActif() ? array('ok' => true, 'texte' => __('Wi-Fi, allumage secondaire défini', __FILE__)) : array('ok' => false, 'texte' => __('Wi-Fi sans allumage secondaire, laissez-le allumé', __FILE__));
		}
		return trim((string) $this->getConfiguration('mac', '')) !== '' ? array('ok' => true, 'texte' => __('câble, allumage par le réseau', __FILE__)) : array('ok' => false, 'texte' => __('adresse réseau pas encore lue, allumez-le une fois', __FILE__));
	}

	/**
	 * Enregistre un réglage du réveil dans l'équipement, puis prévient le démon et la tuile. @param string $cle actif, heure, jours, musique, depart, final, montee, scenario, quand ou delai ;
	 * string $valeur ; string $unite unité affichée des volumes (db ou pourcent) ; @return array reveilEtat ; @throws Exception réglage inconnu, choix absent ou droit insuffisant
	 */
	public function reveilEcrire($cle, $valeur, $unite = 'pourcent') {
		$this->reveilExiger();
		$c = $this->reveilConfig();
		$valeur = (string) $valeur;
		if (in_array($cle, array('heure', 'montee', 'delai', 'depart', 'final'), true) && !is_numeric($valeur)) {
			throw new Exception(__('Valeur invalide', __FILE__));
		}
		switch ($cle) {
			case 'actif':
				$c['actif'] = $valeur === '1';
				break;
			case 'heure':
			case 'montee':
			case 'delai':
				$c[$cle] = intval($valeur);
				break;
			case 'quand':
				$c['quand'] = $valeur;
				break;
			case 'jours':
				$c['jours'] = $valeur === '' ? array() : explode(',', $valeur);
				break;
			case 'depart':
			case 'final':
				$pasDb = floatval($this->getCache('pasDb', 0));
				$max = intval($this->getCache('volumeMax', 0));
				if ($unite === 'db' && ($pasDb <= 0 || $max <= 0)) {
					throw new Exception(__('Échelle en décibels inconnue : rouvrez la fenêtre', __FILE__));
				}
				$c[$cle] = max(0, min(100, $unite === 'db' ? (floatval($valeur) / $pasDb + $max) * 100 / $max : floatval($valeur)));
				// Le volume final n'est jamais sous celui de départ : l'autre suit
				if ($c['final'] < $c['depart']) {
					$c[$cle === 'final' ? 'depart' : 'final'] = $c[$cle];
				}
				break;
			case 'musique':
			case 'scenario':
				if ($cle === 'scenario' && !(function_exists('isConnect') && isConnect('admin'))) {
					throw new Exception(__('Seul un administrateur de Jeedom peut choisir le scénario', __FILE__));
				}
				// Scénario donné par son numéro, ou par son nom complet (#[Objet][Groupe][Nom]#)
				$choix = null;
				foreach ($cle === 'musique' ? $this->reveilMusiques(false) : self::reveilScenarios() as $x) {
					$choix = (string) $x['id'] === $valeur || ($cle === 'scenario' && $x['nom'] === trim($valeur, '#')) ? $x : $choix;
				}
				if ($choix === null) {
					throw new Exception(__('Choix inconnu', __FILE__));
				}
				$c[$cle] = $choix['id'];
				if ($cle === 'musique') {
					$c['musiqueNom'] = $choix['nom'];
				}
				break;
			default:
				throw new Exception(__('Réglage inconnu', __FILE__));
		}
		$c['modifie'] = time();
		$c = eversoloReveil::normaliser($c);
		$this->setConfiguration('reveil', $c);
		$this->save(true);
		self::signalerChangementEquipements();
		$this->reveilNoterHeure();
		return $this->reveilEtat();
	}

	/** Choix d'une liste de l'onglet « Réveil » ; @param string $liste musique ou scenario ; @return array liste de array(id, nom) ; @throws Exception liste inconnue ou réservée */
	public function reveilChoix($liste) {
		$this->reveilExiger();
		if ($liste === 'musique') {
			return $this->reveilMusiques(true);
		}
		if ($liste !== 'scenario' || !(function_exists('isConnect') && isConnect('admin'))) {
			throw new Exception(__('Seul un administrateur de Jeedom peut choisir le scénario', __FILE__));
		}
		return self::reveilScenarios();
	}

	/** Musiques proposées : dernière lecture, playlists du lecteur, stations favorites d'Internet Radio ; @param bool $relire false, ou lecteur éteint : dernière liste lue ; @return array liste de array(id, nom) */
	private function reveilMusiques($relire) {
		$cle = 'eversolo::reveilMusiques::' . intval($this->getId());
		$garde = cache::byKey($cle)->getValue(array());
		$garde = is_array($garde) ? $garde : array();
		if ($relire && intval($this->valeurInfo('etat')) === 1) {
			$lues = array();
			try {
				foreach ($this->listePlaylists(false) as $p) {
					$lues[] = array('id' => 'playlist:' . intval($p['id']), 'nom' => __('Playlist', __FILE__) . ' : ' . $p['nom']);
				}
				if ($this->internetRadioDisponible()) {
					foreach ($this->radiosStations('favoris', '', '', '', 0, eversoloApi::RB_PAGE)['stations'] as $s) {
						$lues[] = array('id' => 'radio:' . $s['id'], 'nom' => __('Radio', __FILE__) . ' : ' . $s['nom']);
					}
				}
			} catch (Exception $e) {
				log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('réveil : liste des musiques incomplète', __FILE__) . ' : ' . $e->getMessage());
			}
			$garde = array_values(array_filter($lues, function ($x) { return eversoloReveil::musiqueValide($x['id']); }));
			cache::set($cle, $garde);
		}
		$liste = array_merge(array(array('id' => 'reprendre', 'nom' => __('Reprendre la dernière lecture', __FILE__))), $garde);
		// La musique déjà choisie reste proposée même si le lecteur ne la donne plus
		$c = $this->reveilConfig();
		if (!in_array($c['musique'], array_column($liste, 'id'), true)) {
			$liste[] = array('id' => $c['musique'], 'nom' => $c['musiqueNom']);
		}
		return $liste;
	}

	/** Scénarios de Jeedom, par nom, précédés de « Aucun » ; @return array liste de array(id, nom) */
	private static function reveilScenarios() {
		$liste = array();
		foreach (class_exists('scenario') ? scenario::all() : array() as $s) {
			$liste[] = array('id' => intval($s->getId()), 'nom' => $s->getHumanName());
		}
		usort($liste, function ($a, $b) { return strnatcasecmp($a['nom'], $b['nom']); });
		return array_merge(array(array('id' => 0, 'nom' => __('Aucun', __FILE__))), $liste);
	}

	/** Essai du réveil, ou arrêt de celui qui sonne : le démon s'en charge dans la seconde ; @param string $act essai ou arret ; @return array reveilEtat ; @throws Exception action inconnue ou démon arrêté */
	public function reveilAgir($act) {
		if (!in_array($act, array('essai', 'arret'), true)) {
			throw new Exception(__('Action inconnue', __FILE__));
		}
		$this->reveilExiger();
		if (self::deamon_info()['state'] !== 'ok') {
			throw new Exception(__('Le démon du plugin est arrêté', __FILE__));
		}
		$sonne = eversoloReveil::enCours($this->reveilMemoire());
		cache::set('eversolo::reveilDemande::' . intval($this->getId()), $act, 60);
		if ($act === 'arret' && $sonne) {
			$pause = $this->getCmd('action', 'pause');
			if (is_object($pause)) {
				$pause->execCmd();
			}
		}
		return $this->reveilEtat();
	}

	/**
	 * Suite du réveil, chaque seconde par le démon, lecteur allumé ou non : heure, allumage, scénario (voir eversoloReveil::preparer). N'interroge jamais le lecteur et ne lève jamais d'erreur.
	 * @param int $t heure ; @return int|null relevé voulu dans N secondes au plus (null : cadence habituelle)
	 */
	public function etapeReveil($t) {
		try {
			$c = $this->reveilConfig();
			$cle = 'eversolo::reveil::' . intval($this->getId());
			$cleDemande = 'eversolo::reveilDemande::' . intval($this->getId());
			$demande = (string) cache::byKey($cleDemande)->getValue('');
			$memoire = $this->reveilMemoire();
			if (!$c['actif'] && $demande === '' && ($memoire['phase'] ?? '') === '') {
				return null;
			}
			// Option désactivée pendant une sonnerie ou un essai : tout s'arrête
			$demande = $this->reveilActive() ? $demande : 'arret';
			$joue = $this->valeurInfo('statut') === 'Lecture' && intval($this->valeurInfo('muet')) !== 1;
			$r = eversoloReveil::preparer($c, $memoire, $t, intval($this->valeurInfo('etat')) === 1, $demande, $joue);
			if ($demande !== '') {
				cache::set($cleDemande, '');
			}
			if ($r['etat'] !== $memoire) {
				cache::set($cle, $r['etat']);
			}
			if ($r['note'] !== '') {
				log::add('eversolo', 'info', $this->getHumanName() . ' ' . __('réveil', __FILE__) . ' : ' . $r['note']);
			}
			foreach ($r['actions'] as $action) {
				if ($action === 'scenario') {
					self::lancerScenario($c['scenario']);
				} else {
					$this->reveilAllumer(intval($r['etat']['allumages'] ?? 1));
				}
			}
			return $r['intervalle'];
		} catch (Throwable $e) {
			log::add('eversolo', 'error', $this->getHumanName() . ' ' . __('réveil', __FILE__) . ' : ' . $e->getMessage());
			return null;
		}
	}

	/** Allume le lecteur pour le réveil : réseau en câble, commande secondaire en Wi-Fi (plus rarement) ; @param int $rang numéro de la demande, à partir de 1 */
	private function reveilAllumer($rang) {
		try {
			if (!$this->liaisonWifi()) {
				$this->setCache('eteintA', 0);
				$this->allumer();
			} elseif (($rang - 1) % self::REVEIL_SECONDAIRE === 0) {
				$this->allumerSecondaire();
			}
		} catch (Exception $e) {
			log::add('eversolo', $rang === 1 ? 'warning' : 'debug', $this->getHumanName() . ' ' . __('réveil : allumage impossible', __FILE__) . ' : ' . $e->getMessage());
		}
	}

	/** Durées (s) : titre absent du catalogue, recherche en cours, catalogue injoignable */
	const POCHETTE_ABSENTE = 604800;
	const POCHETTE_ATTENTE = 60;
	const POCHETTE_ECHEC = 600;
	const POCHETTE_CACHE = 'eversolo::pochetteBt::';
	/** Écart (s) au-delà duquel la durée trouvée n'est pas celle du titre écouté */
	const POCHETTE_ECART = 15;
	/** Pochettes et durées trouvées (empreinte du titre => image, duree), et leur nombre au plus ; POCHETTE_CACHE ne garde que les titres en attente ou introuvables */
	const POCHETTES_LISTE = 'eversolo::pochettesBt';
	const POCHETTES_RETENUES = 1000;

	/** Dernier titre Bluetooth trouvé (empreinte => image, duree) : le démon ne relit pas la liste à chaque relevé */
	private static $pochetteCourante = array();

	/** Recherche des pochettes en Bluetooth activée (option d'équipement, « Non » par défaut : le titre et l'artiste sont envoyés à Deezer) ? */
	public function pochetteBluetoothActive() {
		return $this->tuileDuPlugin() && $this->getConfiguration('pochetteBluetooth', 'non') === 'oui';
	}

	/**
	 * Pochette et durée déjà trouvées pour un titre Bluetooth (le lecteur n'en donne pas) ; un titre nouveau est cherché une seule fois, dans un processus à part, sans retarder
	 * le démon : la tuile les montre au relevé suivant. @param array $etat normaliserEtat ; @return array image (adresse, '' si inconnue), duree (s, 0 si inconnue)
	 */
	private function completerBluetooth(array $etat) {
		if ($etat['typeLecture'] != eversoloApi::LECTURE_BLUETOOTH || !$this->pochetteBluetoothActive() || trim($etat['titre']) === '' || trim($etat['artiste']) === '') {
			return array('image' => '', 'duree' => 0);
		}
		$titre = array('titre' => $etat['titre'], 'artiste' => $etat['artiste'], 'album' => $etat['album']);
		$empreinte = sha1(implode("\n", $titre));
		if (!isset(self::$pochetteCourante[$empreinte])) {
			$connue = cache::byKey(self::POCHETTE_CACHE . $empreinte)->getValue(null);
			if (!is_array($connue)) {
				$connue = self::pochettesTrouvees()[$empreinte] ?? null;
				self::$pochetteCourante = is_array($connue) ? array($empreinte => $connue) : array();
			}
		} else {
			$connue = self::$pochetteCourante[$empreinte];
		}
		if (is_array($connue) && isset($connue['image'])) {
			$duree = intval($connue['duree'] ?? 0);
			// Le titre dure un peu plus que prévu : la barre reste pleine ; bien plus : c'est un autre enregistrement, durée inconnue
			$duree = $duree > 0 && $etat['position'] <= $duree + self::POCHETTE_ECART ? max($duree, intval($etat['position'])) : 0;
			return array('image' => (string) $connue['image'], 'duree' => $duree);
		}
		cache::set(self::POCHETTE_CACHE . $empreinte, array('image' => '') + $titre, self::POCHETTE_ATTENTE);
		$this->lancerPochetteBluetooth($empreinte);
		return array('image' => '', 'duree' => 0);
	}

	/** Lance la recherche de la pochette et de la durée dans un processus à part (voir eversolo_pochette.php) ; @param string $empreinte titre mis en attente par completerBluetooth */
	protected function lancerPochetteBluetooth($empreinte) {
		$script = realpath(__DIR__ . '/../../resources/eversolod/eversolo_pochette.php');
		exec('php ' . escapeshellarg($script) . ' --equipement ' . intval($this->getId()) . ' --titre ' . escapeshellarg($empreinte) . ' >> ' . escapeshellarg(log::getPathToLog(__CLASS__ . '_daemon')) . ' 2>&1 &');
	}

	/** Cherche la pochette et la durée d'un titre Bluetooth en attente dans le catalogue de Deezer et les garde en cache ; @param string $empreinte celle de completerBluetooth ; @return string adresse de la pochette, '' si rien ne correspond */
	public function chercherPochetteBluetooth($empreinte) {
		$cle = self::POCHETTE_CACHE . $empreinte;
		$titre = cache::byKey($cle)->getValue(null);
		if (!$this->pochetteBluetoothActive() || !is_array($titre) || !isset($titre['titre'], $titre['artiste'], $titre['album'])) {
			return '';
		}
		try {
			$trouve = eversoloRecherche::titreParNom($titre['titre'], $titre['artiste'], $titre['album']);
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('pochette Bluetooth : Deezer injoignable', __FILE__) . ' : ' . $e->getMessage());
			cache::set($cle, array('image' => ''), self::POCHETTE_ECHEC);
			return '';
		}
		$image = $trouve['image'];
		log::add('eversolo', 'debug', $this->getHumanName() . ' ' . ($image !== '' ? __('pochette Bluetooth trouvée', __FILE__) : __('pochette Bluetooth : rien dans le catalogue', __FILE__)) . ' : ' . $titre['titre'] . ' - ' . $titre['artiste']);
		if ($image !== '') {
			cache::set(self::POCHETTES_LISTE, array_slice(array($empreinte => $trouve) + self::pochettesTrouvees(), 0, self::POCHETTES_RETENUES, true));
			cache::byKey($cle)->remove();
		} else {
			cache::set($cle, $trouve, self::POCHETTE_ABSENTE);
		}
		return $image;
	}

	/** Pochettes et durées Bluetooth trouvées, pour la sauvegarde du plugin ; @return array empreinte du titre => array(image, duree) */
	public static function pochettesTrouvees() {
		$connues = cache::byKey(self::POCHETTES_LISTE)->getValue(array());
		return is_array($connues) ? $connues : array();
	}

	/** Oublie les pochettes et durées Bluetooth trouvées (« Tout effacer ») */
	public static function oublierPochettes() {
		foreach (array_keys(self::pochettesTrouvees()) as $empreinte) {
			cache::byKey(self::POCHETTE_CACHE . $empreinte)->remove();
		}
		cache::byKey(self::POCHETTES_LISTE)->remove();
	}

	/** Remet les pochettes Bluetooth d'une sauvegarde du plugin, sans changer celles déjà connues ; @param array $pochettes (pochettesTrouvees) ; @return int nombre remis */
	public static function remettrePochettes(array $pochettes) {
		$connues = self::pochettesTrouvees();
		$neuves = array();
		foreach (array_slice($pochettes, 0, self::POCHETTES_RETENUES, true) as $empreinte => $p) {
			if (!isset($connues[$empreinte]) && preg_match('/^[0-9a-f]{40}$/D', (string) $empreinte) === 1 && is_string($p['image'] ?? null) && eversoloApi::imageExterneAutorisee($p['image'])) {
				$neuves[$empreinte] = array('image' => $p['image'], 'duree' => is_int($p['duree'] ?? null) ? max(0, min(86400, $p['duree'])) : 0);
				cache::byKey(self::POCHETTE_CACHE . $empreinte)->remove();
			}
		}
		if (count($neuves) > 0) {
			cache::set(self::POCHETTES_LISTE, array_slice($connues + $neuves, 0, self::POCHETTES_RETENUES, true));
		}
		return count($neuves);
	}

	/** Lance un scénario Jeedom dans un processus à part (voir eversolo_scenario.php) ; @param int $id identifiant */
	private static function lancerScenario($id) {
		$script = realpath(__DIR__ . '/../../resources/eversolod/eversolo_scenario.php');
		exec('php ' . escapeshellarg($script) . ' --scenario ' . intval($id) . ' >> ' . escapeshellarg(log::getPathToLog(__CLASS__ . '_daemon')) . ' 2>&1 &');
	}

	/** Réveil qui sonne : lance la musique et monte le volume d'après le relevé (démon, sous le verrou du lecteur) ; @param array $etat état normalisé du lecteur ; @return bool vrai si le réveil règle le volume */
	private function reveilRelever($api, array $etat) {
		$memoire = $this->reveilMemoire();
		if (($memoire['phase'] ?? '') === '') {
			return false;
		}
		try {
			$c = $this->reveilConfig();
			$r = eversoloReveil::jouer($c, $memoire, $etat, microtime(true));
			if ($r['etat'] !== $memoire) {
				cache::set('eversolo::reveil::' . intval($this->getId()), $r['etat']);
			}
			if ($r['note'] !== '') {
				log::add('eversolo', 'info', $this->getHumanName() . ' ' . __('réveil', __FILE__) . ' : ' . $r['note']);
			}
			if ($r['volume'] !== null) {
				$api->setVolume($r['volume']);
				$this->setCache('volumeVoulu', null);
				$this->checkAndUpdateCmd('volume', intval(round($r['volume'] * 100 / max(1, intval($etat['volumeMax'])))));
			}
			if ($r['lancer'] > 0) {
				$this->reveilLancer($c, $r['lancer'], $etat);
			}
			return eversoloReveil::enCours($r['etat']);
		} catch (Throwable $e) {
			log::add('eversolo', 'warning', $this->getHumanName() . ' ' . __('réveil', __FILE__) . ' : ' . $e->getMessage());
			return true;
		}
	}

	/**
	 * Lance la musique du réveil : son rétabli, entrée « Lecteur interne », puis playlist, radio favorite ou dernière lecture (aussi au dernier essai, si la musique choisie ne part pas).
	 * @param array $c réglages ; int $essai numéro de l'essai ; array $etat état normalisé du lecteur ; @throws Exception refus du lecteur (nouvel essai plus tard)
	 */
	private function reveilLancer(array $c, $essai, array $etat) {
		$api = $this->getApi(8.0);
		// Un fondu commencé juste avant ne doit pas remettre son volume après le réveil
		cache::set('eversolo::fondu::' . intval($this->getId()), array());
		if (!empty($etat['muet'])) {
			$api->setMuet(false);
		}
		if ($essai === 1) {
			try {
				$this->quitterRecepteur();
				$es = eversoloApi::normaliserEntreesSorties($api->getEntreesSorties());
				foreach ($es['entrees'] as $entree) {
					if (strpos($entree['tag'], 'XMOS') === 0 && $entree['nom'] !== $es['entree']) {
						$api->setEntree($entree['index'], $entree['tag']);
					}
				}
			} catch (Exception $e) {
				log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('réveil : entrée non vérifiée', __FILE__) . ' : ' . $e->getMessage());
			}
		}
		list($genre, $id) = array_pad(explode(':', $essai >= eversoloReveil::ESSAIS ? 'reprendre' : $c['musique'], 2), 2, '');
		if ($genre === 'playlist') {
			$api->lancerPlaylist(intval($id));
		} elseif ($genre === 'radio') {
			// Rang de la station dans les favoris, relu : il change quand un favori est ajouté ou retiré
			$rang = 0;
			foreach (eversoloApi::normaliserStations($api->getStationsRadio(eversoloApi::RB_LISTES['favoris'], 0, eversoloApi::RB_PAGE)) as $i => $s) {
				$rang = (string) $s['id'] === $id ? $i : $rang;
			}
			$api->lancerStationRadio($id, eversoloApi::RB_LISTES['favoris'], $rang);
		} elseif (($etat['statut'] ?? '') !== 'Lecture') {
			// La touche « Lecture » est ignorée par le DMP-A10 : bascule, puisque rien ne joue
			$api->lecturePause();
		}
	}

	/**
	 * État des paroles pour la puce de la tuile : 0 source sans paroles (puce cachée, sauf option LRCLIB), 1 source avec paroles mais
	 * pas ce titre (la fenêtre propose de les chercher), 2 paroles présentes (micro coloré). Le lecteur n'est pas interrogé ici :
	 * le démon vérifie les paroles une fois par titre, après le relevé (lireEtatParoles).
	 */
	private function etatParoles($annoncees, $id, $dureeMs) {
		if (!$annoncees || $id === 0) {
			// Avec les paroles de secours LRCLIB, la puce reste disponible même si la source n'en annonce pas
			return $this->lrclibActif() ? 1 : 0;
		}
		$connu = $this->getCache('parolesVerifiees', null);
		return is_array($connu) && isset($connu['id']) && intval($connu['id']) === $id && $dureeMs > 0 === !empty($connu['duree']) ? intval($connu['etat']) : 1;
	}

	/** Vrai si les paroles annoncées pour ce titre restent à vérifier sur le lecteur (lireEtatParoles) ; @param bool $annoncees ; int $id, $dureeMs titre en cours */
	private function parolesAVerifier($annoncees, $id, $dureeMs) {
		$connu = $this->getCache('parolesVerifiees', null);
		return $annoncees && $id !== 0 && !(is_array($connu) && isset($connu['id']) && intval($connu['id']) === $id && $dureeMs > 0 === !empty($connu['duree']));
	}

	/** Lecture de fond : demande au lecteur les paroles du titre en cours (cache parolesTitre) et note s'il y en a vraiment (2) ou non (1) */
	private function lireEtatParoles() {
		$t = $this->getCache('parolesTitre', array());
		if (!is_array($t) || empty($t['id'])) {
			return;
		}
		$etat = trim($this->getApi()->lireParoles($t['id'], $t['type'], $t['dureeMs'])) !== '' ? 2 : 1;
		$this->setCache('parolesVerifiees', array('id' => intval($t['id']), 'etat' => $etat, 'duree' => $t['dureeMs'] > 0));
		$this->checkAndUpdateCmd('paroles_dispo', $etat);
	}

	/**
	 * Découverte des nouveaux services : un numéro de source inconnu qui joue avec un nom de service connu (origine) est retenu
	 * dans la configuration du plugin (sourcesApprises, 50 au plus), puis affiché par l'historique du lecteur et ses filtres.
	 */
	private static function apprendreSource($source, $origine) {
		self::retenirSource($source, eversoloApi::sourceAApprendre($source, $origine));
	}

	/**
	 * Retient le nom d'un numéro de source (config sourcesApprises, 50 au plus) ; sans écriture si déjà connu.
	 * @param int $source numéro de source du lecteur ; $nom nom du service ('' : rien à retenir)
	 */
	private static function retenirSource($source, $nom) {
		if ($nom === '') {
			return;
		}
		// Déjà connu en mémoire, puis après relecture (un autre processus a pu l'apprendre) : aucune écriture
		$appris = eversoloApi::sourcesApprises();
		if (isset($appris[$source]) && $appris[$source] === $nom) {
			return;
		}
		$appris = eversoloApi::sourcesApprises(true);
		if (isset($appris[$source]) && $appris[$source] === $nom) {
			return;
		}
		$v = config::byKey('sourcesApprises', 'eversolo', array());
		$v = is_string($v) ? json_decode($v, true) : $v;
		$v = is_array($v) ? $v : array();
		if (!isset($v[$source]) && count($v) >= 50) {
			return;
		}
		$v[$source] = $nom;
		config::save('sourcesApprises', $v, 'eversolo');
		eversoloApi::sourcesApprises(true);
		log::add('eversolo', 'info', __('Nouveau service découvert', __FILE__) . ' : ' . $nom . ' (source ' . intval($source) . ')');
	}

	/**
	 * Retient dans la configuration du plugin (servicesDecouverts, 40 au plus) les services du lecteur absents de la liste du plugin,
	 * pour que les options « Services à masquer » les proposent. @param array $groupes groupes de normaliserPlateformes
	 */
	private static function retenirServices(array $groupes) {
		$connus = eversoloApi::servicesMasquables();
		$v = config::byKey('servicesDecouverts', 'eversolo', array());
		$v = is_string($v) ? json_decode($v, true) : $v;
		$v = is_array($v) ? $v : array();
		$change = false;
		foreach ($groupes as $liste) {
			foreach ($liste as $p) {
				if (!isset($connus[$p['tag']]) && !isset($v[$p['tag']]) && count($v) < 40) {
					$v[$p['tag']] = $p['nom'];
					$change = true;
					log::add('eversolo', 'info', __('Nouveau service du lecteur', __FILE__) . ' : ' . $p['nom'] . ' (' . $p['tag'] . ')');
				}
			}
		}
		if ($change) {
			config::save('servicesDecouverts', $v, 'eversolo');
		}
	}

	/**
	 * Garde dans « Services à masquer » les services annoncés par le lecteur (écran « Choisir la source à afficher »)
	 * même si la liste des plateformes ne les renvoie pas (ex. Radio Paradise). Nom lisible connu, sinon dérivé de l'étiquette.
	 * @param array $tags étiquettes annoncées (déjà contrôlées) ; sans sortie
	 */
	private static function retenirEtiquettes(array $tags) {
		$connus = eversoloApi::servicesMasquables();
		$v = config::byKey('servicesDecouverts', 'eversolo', array());
		$v = is_string($v) ? json_decode($v, true) : $v;
		$v = is_array($v) ? $v : array();
		$change = false;
		foreach ($tags as $tag) {
			if (!is_string($tag) || isset($connus[$tag]) || isset($v[$tag]) || $tag === 'local' || $tag === 'radio' || count($v) >= 40) {
				continue;
			}
			$v[$tag] = self::nomEtiquette($tag);
			$change = true;
			log::add('eversolo', 'info', __('Nouveau service annoncé par le lecteur', __FILE__) . ' : ' . $v[$tag] . ' (' . $tag . ')');
		}
		if ($change) {
			config::save('servicesDecouverts', $v, 'eversolo');
		}
	}

	/** Nom affiché d'un service d'après son étiquette : nom connu, sinon l'étiquette sans « sdk », avec une majuscule */
	private static function nomEtiquette($tag) {
		$connus = eversoloApi::servicesMasquables();
		if (isset(eversoloApi::RADIOS_SERVICES[$tag])) {
			return eversoloApi::RADIOS_SERVICES[$tag]['nom'];
		}
		return isset($connus[$tag]) ? $connus[$tag] : ucfirst(preg_replace('/sdks?$/i', '', $tag));
	}

	/**
	 * Aligne les groupes sur les services cochés dans l'appli Eversolo (« Choisir le service affiché ici », gardé par le lecteur) :
	 * un service décoché est retiré ; un service coché que le lecteur ne renvoie pas dans sa liste des plateformes est ajouté : radio à liste
	 * propre (RADIOS_SERVICES), jouable, ou service encore inconnu du plugin, affiché grisé (annonce vrai).
	 * @param array $groupes groupes streaming, radio et podcast ; @param array $tags étiquettes cochées (vide : inconnues, rien n'est changé) ; @return array groupes
	 */
	private static function suivreAnnonces(array $groupes, array $tags) {
		if (count($tags) == 0) {
			return $groupes;
		}
		$tags = self::avecInternetRadio($tags);
		foreach ($groupes as $groupe => $liste) {
			$groupes[$groupe] = array_values(array_filter($liste, function ($p) use ($tags) { return in_array($p['tag'], $tags, true); }));
		}
		$presents = array_merge(array_column($groupes['streaming'], 'tag'), array_column($groupes['radio'], 'tag'), array_column($groupes['podcast'], 'tag'));
		foreach ($tags as $tag) {
			if (!is_string($tag) || in_array($tag, $presents, true) || in_array($tag, array('local', 'radio', 'internetradio'), true)) {
				continue;
			}
			if (isset(eversoloApi::RADIOS_SERVICES[$tag])) {
				$groupes['radio'][] = array('tag' => $tag, 'nom' => self::nomEtiquette($tag), 'icone' => eversoloApi::RADIOS_SERVICES[$tag]['icone'], 'configure' => true);
			} elseif (!isset(eversoloApi::SERVICES_MASQUABLES[$tag])) {
				$groupes[eversoloApi::typeService($tag)][] = array('tag' => $tag, 'nom' => self::nomEtiquette($tag), 'icone' => '', 'configure' => false, 'annonce' => true);
			}
		}
		return $groupes;
	}

	/** Délai entre deux comptages complets des favoris du lecteur, en secondes ; un ajout ou un retrait dans Jeedom est compté aussitôt */
	const DELAI_FAVORIS = 21600;

	/** Délai après un changement de titre avant de relire les récents du lecteur (le temps qu'il les mette à jour), en secondes */
	const DELAI_RECENTS = 30;

	/**
	 * Préchargement par le démon des 200 derniers titres du lecteur (cache recentsLecteur), relus une seule fois par
	 * changement de titre, au moins DELAI_RECENTS s après ; les fenêtres Services et Ma musique les lisent sans attendre le lecteur.
	 * @param int $idMorceau identifiant du titre en cours (0 si aucun) ; @return bool true : à lire maintenant (lireRecents)
	 */
	private function recentsARelire($idMorceau) {
		$suivi = $this->getCache('recentsSuivi', array());
		$suivi = is_array($suivi) ? $suivi : array();
		if (!isset($suivi['id']) || intval($suivi['id']) !== $idMorceau) {
			// Nouveau titre : relecture prévue dans DELAI_RECENTS s
			$this->setCache('recentsSuivi', array('id' => $idMorceau, 'depuis' => time(), 'lu' => false));
			return false;
		}
		if (!empty($suivi['lu']) || time() - intval($suivi['depuis']) < self::DELAI_RECENTS) {
			return false;
		}
		$suivi['lu'] = true;
		$this->setCache('recentsSuivi', $suivi);
		return true;
	}

	/** Lit les 200 derniers titres du lecteur et les garde en cache (recentsLecteur) */
	private function lireRecents() {
		try {
			$this->setCache('recentsLecteur', array('le' => time(), 'titres' => $this->getApi()->recemmentEcoutes(0, 200)['titres'], 'demon' => true));
		} catch (Exception $e) {
			// Les fenêtres reliront le lecteur elles-mêmes
		}
	}

	/** Compte les favoris (titres gardés par le plugin, favoris de l'appareil, bibliothèque) et les titres de la bibliothèque, toutes les 6 heures ; redessine la tuile si un nombre change ; @return Generator, une lecture par étape */
	private function etapesFavoris() {
		$total = 0;
		try {
			$total = count($this->lireFavorisStreaming(true));
		} catch (Exception $e) {
			log::add('eversolo', 'warning', $this->getHumanName() . ' ' . __('favoris de streaming illisibles', __FILE__) . ' : ' . $e->getMessage());
		}
		yield;
		try {
			$total += count($this->favorisAppareil(0)['favoris']);
			yield;
			$total += array_sum($this->favorisBibliotheque());
		} catch (Exception $e) {
			$this->setCache('favorisLus', time());
			return;
		}
		yield;
		// Nombre de titres de la bibliothèque (sources de dossiers), pour le bouton « Bibliothèque » de la tuile
		$titres = intval($this->getCache('biblioTitres', 0));
		try {
			$titres = array_sum(array_map(function ($src) { return $src['titres']; }, eversoloBiblio::sources($this->getApi())));
		} catch (Exception $e) {
			// Valeur précédente gardée
		}
		if (intval($this->getCache('favorisTotal', 0)) !== $total || intval($this->getCache('biblioTitres', 0)) !== $titres) {
			$this->setCache('favorisTotal', $total);
			$this->setCache('biblioTitres', $titres);
			$this->refreshWidget();
		}
		$this->setCache('favorisLus', time());
		$this->majCache('favorisVersion', self::VERSION_FAVORIS);
	}

	/** Vrai si les favoris sont à recompter : toutes les 6 heures, ou liste du plugin jamais lue (mise à jour) */
	private function favorisARelire() {
		return time() - intval($this->getCache('favorisLus', 0)) >= self::DELAI_FAVORIS || intval($this->getCache('favorisVersion', 0)) !== self::VERSION_FAVORIS;
	}

	/** Version des favoris gardés en cache : un changement les fait relire dès le relevé suivant */
	const VERSION_FAVORIS = 2;

	/**
	 * Titres de streaming favoris gardés par le plugin ; leurs clés vont en cache pour le cœur de la tuile. À la première lecture, reprend la playlist
	 * « Favoris » de l'appareil où une ancienne version les rangeait. @param bool $reprise ; @return array titres (eversoloFavoris::lire) ; @throws Exception liste illisible
	 */
	private function lireFavorisStreaming($reprise = false) {
		$id = intval($this->getId());
		$liste = eversoloFavoris::lire($id);
		if ($reprise && !$liste['repris']) {
			try {
				$liste = eversoloFavoris::reprendre($id, eversoloBiblio::favorisStreaming($this->getApi())['titres']);
			} catch (Exception $e) {
				// Playlists illisibles pour l'instant : nouvel essai au prochain comptage
			}
		}
		$this->garderFavorisStreaming($liste['titres']);
		return $liste['titres'];
	}

	/** Ajoute les favoris de streaming d'une sauvegarde du plugin ; @param array $sauves repris, titres ; @return array ajoutes, sansAdresse (eversoloFavoris::restaurer) ; @throws Exception écriture impossible */
	public function restaurerFavoris(array $sauves) {
		$r = eversoloFavoris::restaurer(intval($this->getId()), $sauves);
		$this->garderFavorisStreaming($r['liste']['titres']);
		$this->ajusterFavoris($r['ajoutes']);
		return array('ajoutes' => $r['ajoutes'], 'sansAdresse' => $r['sansAdresse']);
	}

	/** Garde les clés des titres favoris ; l'état du titre en cours est recalculé au relevé suivant ; @param array $titres (eversoloFavoris::lire) */
	private function garderFavorisStreaming(array $titres) {
		$cles = array();
		foreach ($titres as $t) {
			$cles[eversoloFavoris::cle($t['service'], $t['id'])] = 1;
			if (eversoloFavoris::provisoire($t)) {
				// Numéro chez le service encore inconnu : reconnu par son nom quand il joue (majFavoriTitre)
				$cles[$t['service'] . '?' . eversoloFavoris::empreinte($t)] = 1;
			}
		}
		if ($this->getCache('favorisStreaming', null) !== $cles) {
			$this->setCache('favorisStreaming', $cles);
			$this->setCache('favoriTitre', array());
		}
	}

	/**
	 * Favoris de l'appareil (playlists, albums et artistes des services), sans aucune adresse ; gardés en cache.
	 * @param int $age âge accepté du cache (s) ; @return array le, favoris (eversoloFavoris::sansAdresses) ; @throws Exception lecteur injoignable
	 */
	private function favorisAppareil($age) {
		$garde = $this->getCache('favorisAppareil', array());
		if (is_array($garde) && isset($garde['le'], $garde['favoris']) && time() - $garde['le'] < $age) {
			return $garde;
		}
		$favoris = array();
		foreach (array_keys(eversoloFavoris::GENRES) as $genre) {
			$favoris = array_merge($favoris, array_map(array('eversoloFavoris', 'sansAdresses'), eversoloFavoris::appareil($this->getApi(), $genre)));
		}
		$garde = array('le' => time(), 'favoris' => $favoris);
		$this->setCache('favorisAppareil', $garde);
		return $garde;
	}

	/** Nombre de favoris de la bibliothèque du lecteur ; @return array catégorie (eversoloApi::FAVORIS) => nombre ; @throws Exception lecteur injoignable ou refus */
	private function favorisBibliotheque() {
		$nombres = array();
		foreach (array_keys(eversoloApi::FAVORIS) as $categorie) {
			$nombres[$categorie] = intval($this->getApi()->favoris($categorie, 1)['total']);
		}
		return $nombres;
	}

	/** Titre de streaming en cours qui peut devenir un favori ; @param mixed $brut réponse de getState ; @return array|null (eversoloFavoris::titreEnCours) */
	private function favoriEnCours($brut) {
		$titre = is_array($brut) ? eversoloFavoris::titreEnCours($brut) : null;
		if ($titre === null || $titre['id'] !== '') {
			return $titre;
		}
		// Titre relancé par le plugin : le lecteur ne redonne pas son numéro, gardé avec le dernier titre de ce service
		$m = $this->cacheStreaming()[$titre['service']] ?? array();
		return !empty($m['id']) && $m['titre'] === $titre['titre'] && $m['artiste'] === $titre['artiste'] ? array('id' => (string) $m['id']) + $titre : null;
	}

	/**
	 * Cœur de la tuile : met à jour favori_local (0 : ce titre ne peut pas être favori, 1 : pas favori, 2 : favori).
	 * @param bool|null $biblio état donné par le lecteur pour un fichier de la bibliothèque (null : autre source), int $id son identifiant, array|null $titre titre de streaming (favoriEnCours)
	 */
	private function majFavoriTitre($biblio, $id, $titre) {
		if ($biblio !== null) {
			$suivi = array('id' => $id, 'etat' => $biblio ? 2 : 1);
		} elseif ($titre !== null) {
			// La liste des favoris n'est relue en cache que si le titre ou les favoris changent
			$suivi = $this->getCache('favoriTitre', array());
			if (!is_array($suivi) || !isset($suivi['titre'], $suivi['etat']) || $suivi['titre'] !== $titre) {
				$cle = eversoloFavoris::cle($titre['service'], $titre['id']);
				$cles = $this->getCache('favorisStreaming', array());
				if (is_array($cles) && !isset($cles[$cle]) && isset($cles[$titre['service'] . '?' . eversoloFavoris::empreinte($titre)])) {
					$this->preciserFavori($titre);
					$cles = $this->getCache('favorisStreaming', array());
				}
				$suivi = array('id' => 0, 'cle' => $cle, 'titre' => $titre, 'etat' => is_array($cles) && isset($cles[$cle]) ? 2 : 1);
				if ($suivi['etat'] === 2) {
					$this->rafraichirAdresseFavori($titre);
				}
			}
		} else {
			$suivi = array('id' => 0, 'etat' => 0);
		}
		$this->majCache('favoriTitre', $suivi);
		$this->checkAndUpdateCmd('favori_local', $suivi['etat']);
	}

	/** Un favori mis depuis une recherche joue : son numéro chez le service est gardé, il partira ensuite directement ; ne fait jamais échouer le relevé ; @param array $titre (favoriEnCours) */
	private function preciserFavori(array $titre) {
		try {
			$this->garderFavorisStreaming(eversoloFavoris::preciser(intval($this->getId()), $titre)['titres']);
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('favori non mis à jour', __FILE__) . ' : ' . $e->getMessage());
		}
	}

	/** Adresse de lecture d'un titre Amazon Music, seul service qui la demande pour relancer un titre ; jamais journalisée ; @param array $titre service, id ; @return string '' si inconnue */
	private function adresseAmazon(array $titre) {
		$m = $titre['service'] === 'amazon' ? ($this->cacheStreaming()['amazon'] ?? array()) : array();
		return isset($m['id'], $m['adresse']) && (string) $m['id'] === (string) $titre['id'] ? (string) $m['adresse'] : '';
	}

	/** Un favori Amazon Music rejoue : son adresse, qui change avec le temps, est gardée à la place de l'ancienne ; ne fait jamais échouer le relevé */
	private function rafraichirAdresseFavori(array $titre) {
		try {
			eversoloFavoris::garderAdresse(intval($this->getId()), eversoloFavoris::cle($titre['service'], $titre['id']), $this->adresseAmazon($titre));
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('favori non mis à jour', __FILE__) . ' : ' . $e->getMessage());
		}
	}

	/** Écrit une valeur en cache seulement si elle change */
	private function majCache($cle, $valeur) {
		if ($this->getCache($cle, null) !== $valeur) {
			$this->setCache($cle, $valeur);
		}
	}

	/**
	 * Échelle des décibels du lecteur (dB par pas de volume), déduite du volume affiché par le
	 * lecteur : la tuile s'en sert pour afficher des dB pendant qu'on tourne le bouton.
	 * Exemple DMP-A10 : 112 sur 200 = -44,0 dB, soit 0,5 dB par pas et 200 = 0 dB.
	 */
	/** Unité du volume de l'équipement ('pourcent' ou 'db') */
	public function uniteVolume() {
		$unite = $this->getConfiguration('uniteVolume', '');
		return in_array($unite, self::UNITES_VOLUME, true) ? $unite : self::uniteVolumeParDefaut();
	}

	/**
	 * Unité du pas de + et − : celle de l'affichage du volume ; avec « Standard Jeedom », où cette option est cachée, celle du dernier pas choisi
	 * par la commande « Régler le pas du volume ». @return string pourcent ou db
	 */
	public function unitePas() {
		$unite = (string) $this->getConfiguration('unitePasStandard', '');
		return !$this->tuileDuPlugin() && in_array($unite, self::UNITES_VOLUME, true) ? $unite : $this->uniteVolume();
	}

	/** Pas d'un appui sur + ou − ; @param string|null $unite db ou pourcent, null : celle du pas (unitePas) ; @return float */
	public function pasVolume($unite = null) {
		if (($unite === null ? $this->unitePas() : $unite) === 'db') {
			$pas = (string) $this->getConfiguration('pasVolumeDb', self::PAS_VOLUME_DB_DEFAUT);
			return floatval(in_array($pas, self::PAS_VOLUME_DB, true) ? $pas : self::PAS_VOLUME_DB_DEFAUT);
		}
		$pas = (string) $this->getConfiguration('pasVolumePourcent', self::PAS_VOLUME_POURCENT_DEFAUT);
		return floatval(in_array($pas, self::PAS_VOLUME_POURCENT, true) ? $pas : self::PAS_VOLUME_POURCENT_DEFAUT);
	}

	/** Pas écrit pour les commandes, « 0,5 dB » ou « 2 % » ; @param float|string $pas ; string $unite db ou pourcent ; @return string */
	private static function textePas($pas, $unite) {
		return str_replace('.', ',', (string) floatval($pas)) . ($unite === 'db' ? ' dB' : ' %');
	}

	/** Pas proposés par « Régler le pas du volume » : ceux de l'unité affichée ; en dB et en % avec « Standard Jeedom » ; @return array textes (textePas) */
	public function pasProposes() {
		$textes = array();
		foreach (array('db' => self::PAS_VOLUME_DB, 'pourcent' => self::PAS_VOLUME_POURCENT) as $unite => $liste) {
			foreach (!$this->tuileDuPlugin() || $unite === $this->uniteVolume() ? $liste : array() as $pas) {
				$textes[] = self::textePas($pas, $unite);
			}
		}
		return $textes;
	}

	/**
	 * Commande « Régler le pas du volume » : change l'option de l'équipement, sans demande au lecteur.
	 * @param string $choix « 1 dB », « 0,5 dB », « 2 % », ou un nombre seul (unité en cours) ; @throws Exception pas non proposé
	 */
	public function reglerPasVolume($choix) {
		$choix = trim((string) $choix);
		if (preg_match('/^([0-9]+(?:[.,][0-9]+)?)\s*(db|%)?$/i', $choix, $r) === 1) {
			$unite = isset($r[2]) ? ($r[2] === '%' ? 'pourcent' : 'db') : $this->unitePas();
			$pas = (string) floatval(str_replace(',', '.', $r[1]));
			if (in_array(self::textePas($pas, $unite), $this->pasProposes(), true)) {
				$this->setConfiguration($unite === 'db' ? 'pasVolumeDb' : 'pasVolumePourcent', $pas);
				if (!$this->tuileDuPlugin()) {
					$this->setConfiguration('unitePasStandard', $unite);
				}
				$this->save(true);
				self::signalerChangementEquipements();
				$this->noterOptions();
				return;
			}
		}
		throw new Exception(sprintf(__('Pas du volume inconnu : « %s ». Choix possibles : %s.', __FILE__), mb_substr($choix, 0, 20), implode(' ; ', $this->pasProposes())));
	}

	/**
	 * Monte ($sens = 1) ou baisse (-1) le volume d'un pas réglé sur l'équipement (plusieurs : 3, -2…), en pas du lecteur
	 * (un demi-décibel exact n'existe pas en %). Part du dernier volume demandé si les appuis se suivent,
	 * sinon du volume lu sur le lecteur. Met la commande Volume à jour aussitôt.
	 */
	public function changerVolume($api, $sens) {
		$voulu = $this->getCache('volumeVoulu', null);
		if (is_array($voulu) && microtime(true) - floatval($voulu['a']) < self::DELAI_VOLUME_VOULU) {
			$brut = intval($voulu['brut']);
			$volumeMax = intval($voulu['max']);
		} else {
			$etat = $api->normaliserEtat($api->getEtat());
			$brut = intval($etat['volumeBrut']);
			$volumeMax = intval($etat['volumeMax']);
		}
		if ($volumeMax <= 0) {
			$volumeMax = max(1, intval($this->getCache('volumeMax', 100)));
		}
		$pas = eversoloApi::pasVolumeBrut($this->unitePas(), $this->pasVolume(), floatval($this->getCache('pasDb', 0)), $volumeMax);
		$this->envoyerVolume($api, max(0, min($volumeMax, $brut + $sens * $pas)), $volumeMax);
	}

	/**
	 * Envoie un volume au lecteur et met la tuile à jour sans relire le lecteur : l'appui suivant part plus tôt, et le démon confirme au relevé suivant.
	 * @param int $brut volume voulu, en pas du lecteur ; $volumeMax maximum du lecteur
	 */
	public function envoyerVolume($api, $brut, $volumeMax) {
		$api->setVolume($brut);
		$this->setCache('volumeVoulu', array('brut' => $brut, 'max' => $volumeMax, 'a' => microtime(true)));
		$this->checkAndUpdateCmd('volume', intval(round($brut * 100 / $volumeMax)));
		$pasDb = floatval($this->getCache('pasDb', 0));
		if ($pasDb > 0) {
			$this->checkAndUpdateCmd('volume_db', ($brut - $volumeMax) * $pasDb);
		}
	}

	/** Mémorise la correspondance entre décibels et pourcentage, lue pendant les relevés. @param float $db ; $volume et $volumeMax pas du lecteur */
	private function majEchelleDb($db, $volume, $volumeMax) {
		$brut = intval(round(intval($volume) * intval($volumeMax) / 100));
		if ($volumeMax <= 0 || $brut >= $volumeMax || $db >= 0) {
			return;
		}
		$pas = round($db / ($brut - $volumeMax), 3);
		if ($pas > 0 && $pas <= 2) {
			$this->majCache('pasDb', $pas);
		}
	}

	/**
	 * Enregistre l'adresse MAC lue dans getState : l'allumage par réveil réseau marche sans passer
	 * par « Tester la connexion ». La configuration n'est écrite que si l'adresse change.
	 */
	private function majMac($mac) {
		if ($mac === '' || strtoupper(trim((string) $this->getConfiguration('mac', ''))) === $mac) {
			return;
		}
		// L'objet du démon peut dater de plusieurs minutes : on enregistre sur une copie relue en base
		$frais = eqLogic::byId($this->getId());
		if (!is_object($frais)) {
			return;
		}
		$frais->setConfiguration('mac', $mac);
		$frais->save(true);
		$this->setConfiguration('mac', $mac);
		log::add('eversolo', 'info', $this->getHumanName() . ' ' . __('adresse MAC enregistrée pour l\'allumage à distance', __FILE__));
	}

	/** Délai entre deux détections de la liaison réseau par le démon, en secondes */
	const DELAI_LIAISON = 600;

	/** Relit la liaison réseau au plus toutes les DELAI_LIAISON secondes (appelé à chaque relevé du démon) */
	private function majLiaisonPeriodique() {
		$cle = 'eversolo::liaison::' . intval($this->getId());
		if ((time() - intval(cache::byKey($cle)->getValue(0))) < self::DELAI_LIAISON) {
			return;
		}
		cache::set($cle, time());
		try {
			$this->detecterLiaison();
		} catch (Throwable $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('liaison réseau illisible', __FILE__) . ' : ' . $e->getMessage());
		}
	}

	/** Note si le lecteur est dans le même sous-réseau que Jeedom (meme ou different), enregistré seulement si cela change */
	private function noterSousReseau($etat) {
		if ($this->getConfiguration('liaisonSousReseau', '') === $etat) {
			return;
		}
		$frais = eqLogic::byId($this->getId());
		if (is_object($frais)) {
			$frais->setConfiguration('liaisonSousReseau', $etat);
			// Autre sous-réseau : une ancienne liaison détectée ne vaut plus
			if ($etat === 'different') {
				$frais->setConfiguration('liaisonDetectee', '');
			}
			$frais->save(true);
			$this->setConfiguration('liaisonSousReseau', $etat);
			if ($etat === 'different') {
				$this->setConfiguration('liaisonDetectee', '');
			}
		}
	}

	/**
	 * Détecte la liaison (wifi ou lan) : getModel donne les deux MAC du lecteur, la table réseau
	 * de Jeedom donne celle qui répond à son IP. Enregistrée seulement si elle change ; une liaison
	 * inconnue ne remplace jamais une liaison déjà trouvée. Renvoie 'wifi', 'lan' ou ''.
	 */
	public function detecterLiaison($api = null) {
		$api = $api ? $api : $this->getApi();
		$modele = $api->getModele();
		$ip = gethostbyname(trim((string) $this->getConfiguration('ip', '')));
		// Lecteur dans un autre sous-réseau que Jeedom : l'ARP ne voit pas sa MAC, le choix est manuel
		if (eversoloApi::memeSousReseau($ip) === false) {
			$this->noterSousReseau('different');
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('lecteur dans un autre sous-réseau que Jeedom : liaison à choisir à la main', __FILE__));
			return '';
		}
		$macVue = eversoloApi::macVueParIp($ip);
		$this->noterSousReseau('meme');
		$liaison = eversoloApi::liaisonParMac(
			$macVue,
			isset($modele['net_mac']) ? $modele['net_mac'] : '',
			isset($modele['wif_mac']) ? $modele['wif_mac'] : ''
		);
		log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('liaison réseau', __FILE__) . ' : ' . ($liaison === '' ? __('inconnue', __FILE__) : $liaison));
		if (($liaison !== 'wifi' && $liaison !== 'lan') || $this->getConfiguration('liaisonDetectee', '') === $liaison) {
			return $liaison;
		}
		// L'objet du démon peut dater de plusieurs minutes : on enregistre sur une copie relue en base
		$frais = eqLogic::byId($this->getId());
		if (is_object($frais)) {
			$frais->setConfiguration('liaisonDetectee', $liaison);
			$frais->save(true);
			$this->setConfiguration('liaisonDetectee', $liaison);
			log::add('eversolo', 'info', $this->getHumanName() . ' ' . __('liaison réseau détectée', __FILE__) . ' : ' . $liaison);
		}
		return $liaison;
	}

	/**
	 * Relit les listes des styles de l'écran et des services de streaming, au plus toutes les
	 * DELAI_LISTES_REGLAGES secondes (elles changent rarement), ou tout de suite si $forcer.
	 */
	public function majListesReglages($forcer = true) {
		if (!$forcer && !$this->listesARelire()) {
			return;
		}
		self::terminer($this->etapesListes($this->getApi()));
	}

	/** Vrai si les listes de majListesReglages ont plus de DELAI_LISTES_REGLAGES secondes */
	private function listesARelire() {
		return (time() - intval($this->getCache('listesReglagesLues', 0))) >= self::DELAI_LISTES_REGLAGES;
	}

	/** Lecture des listes de majListesReglages, en étapes courtes ; l'heure est notée à la fin : une lecture abandonnée est refaite. @return Generator */
	private function etapesListes($api) {
		$this->lireListesStyles($api);
		yield;
		yield from $this->etapesReglagesAffichage($api);
		yield;
		try {
			$this->listePlaylists(false, $api);
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('playlists de l\'appareil illisibles', __FILE__) . ' : ' . $e->getMessage());
		}
		yield;
		try {
			$this->majListeServices($this->lireServices($api));
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('services de streaming illisibles', __FILE__) . ' : ' . $e->getMessage());
		}
		yield;
		// Services intégrés (fenêtres Services et Radios)
		try {
			$this->lirePlateformes($api);
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('services intégrés illisibles', __FILE__) . ' : ' . $e->getMessage());
		}
		$this->setCache('listesReglagesLues', time());
	}

	/** Styles de l'écran (VU, Spectre, Pochette) avec le style courant ; partagé avec relireEcran */
	private function lireListesStyles($api) {
		// Listes des styles de l'écran (les fonctions proposées sont fixées par detecterCapacites)
		foreach (array('vu' => array('getStylesVu', 'style_vu_choisir', 'stylesVu', 'styleVu'), 'spectre' => array('getStylesSpectre', 'style_spectre_choisir', 'stylesSpectre', 'styleSpectre')) as $infos) {
			try {
				$styles = eversoloApi::normaliserStyles($api->{$infos[0]}());
				$this->majListeStyles($infos[1], $infos[2], $styles);
			} catch (Exception $e) {
				log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('styles de l\'écran illisibles', __FILE__) . ' : ' . $e->getMessage());
			}
		}
		try {
			$this->lireStylesPochette($api);
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('styles de la pochette illisibles', __FILE__) . ' : ' . $e->getMessage());
		}
	}

	/**
	 * Luminosité de l'écran et de la molette, couleurs de la molette : relève la capacité (l'appel répond
	 * comme attendu), met à jour les infos et la liste des couleurs. Chaque réglage est lu à part.
	 * @return array luminositeEcran et luminositeMolette (en %, null si absent), couleurs (comme normaliserStyles)
	 */
	public function lireReglagesAffichage($api = null) {
		return self::terminer($this->etapesReglagesAffichage(($api === null) ? $this->getApi() : $api));
	}

	/** Corps de lireReglagesAffichage, une demande au lecteur par étape ; @return Generator, résultat : réglages lus */
	private function etapesReglagesAffichage($api) {
		$reglages = array('luminositeEcran' => null, 'luminositeMolette' => null, 'couleurs' => array());
		foreach (array('luminositeEcran' => array('getLuminositeEcran', 'luminosite_ecran'), 'luminositeMolette' => array('getLuminositeMolette', 'luminosite_molette')) as $cle => $infos) {
			try {
				$reglages[$cle] = $api->{$infos[0]}();
			} catch (Exception $e) {
				if (strpos($e->getMessage(), 'injoignable') !== false) {
					return $reglages;
				}
			}
			if ($reglages[$cle] !== null) {
				$this->checkAndUpdateCmd($infos[1], $reglages[$cle]);
			}
			yield;
		}
		$reglages['themes'] = array();
		// Menu de la molette lu une fois : chaque réglage n'est proposé que s'il y est annoncé (adapté au modèle)
		try {
			$menu = $api->getMenuMolette();
		} catch (Exception $e) {
			return $reglages;
		}
		yield;
		try {
			// Thèmes (DMP-A10 : 13, avec leur image)
			$themes = $api->getThemesMolette($menu);
			$reglages['themes'] = is_array($themes) ? eversoloApi::normaliserThemes($themes) : array();
			$this->majListeThemes($reglages['themes']);
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('thèmes de la molette illisibles', __FILE__) . ' : ' . $e->getMessage());
		}
		yield;
		try {
			// Couleur de l'anneau (DMP-A6) ; sur DMP-A10 la liste répond mais n'est pas annoncée et reste sans effet
			$couleurs = $api->getCouleursMolette($menu);
			$reglages['couleurs'] = is_array($couleurs) ? eversoloApi::normaliserCouleurs($couleurs) : array();
			$this->majListeCouleurs($reglages['couleurs']);
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('couleurs de la molette illisibles', __FILE__) . ' : ' . $e->getMessage());
		}
		return $reglages;
	}

	/** Vrai si la fenêtre Écran a une colonne de droite (luminosités, thème ou couleur de la molette) */
	public function aReglagesMolette() {
		return $this->aCapacite('luminositeEcran') || $this->aCapacite('luminositeMolette') || $this->aCapacite('themeMolette') || $this->aCapacite('couleurMolette');
	}

	/** Liste de la commande « Choisir le thème de la molette » ; le cache garde aussi l'image et le thème actif */
	private function majListeThemes(array $themes) {
		$elements = array();
		foreach ($themes as $t) {
			$elements[] = array('tag' => (string) $t['index'], 'nom' => $t['nom'], 'icone' => isset($t['icone']) ? $t['icone'] : '', 'actif' => !empty($t['actif']));
		}
		$this->majListe('theme_molette_choisir', 'themesMolette', $elements);
	}

	/** Liste de la commande « Choisir la couleur de la molette » ; le cache garde aussi la teinte et la couleur active */
	private function majListeCouleurs(array $couleurs) {
		$elements = array();
		foreach ($couleurs as $c) {
			$elements[] = array('tag' => (string) $c['index'], 'nom' => $c['nom'], 'pastille' => isset($c['pastille']) ? $c['pastille'] : '', 'actif' => !empty($c['actif']));
		}
		$this->majListe('couleur_molette_choisir', 'couleursMolette', $elements);
	}

	/**
	 * Services du lecteur, en groupes (installes, eversolo, nonInstalles : voir eversoloApi::classerServices).
	 * Les applications et leur logo du catalogue sont gardés en cache pour le relais des icônes (action iconeAppli).
	 */
	public function lireServicesClasses($api = null) {
		$api = ($api === null) ? $this->getApi() : $api;
		$catalogue = $api->getCatalogueServices();
		try {
			$applis = $api->getApplications();
		} catch (Exception $e) {
			$applis = null;
		}
		$groupes = eversoloApi::classerServices($catalogue, $applis);
		$connus = array();
		foreach ($groupes as &$services) {
			foreach ($services as &$service) {
				if (isset(eversoloApi::APPLIS_EVERSOLO[$service['paquet']])) {
					$service['nom'] = __(eversoloApi::APPLIS_EVERSOLO[$service['paquet']], __FILE__);
				}
				$connus[$service['paquet']] = $service['icone'];
			}
			unset($service);
		}
		unset($services);
		$this->majCache('iconesApplis', $connus);
		$this->majCache('applisClassees', $groupes);
		return $groupes;
	}

	/** « radio » coché garde aussi Internet Radio, à sa place (relevé : le lecteur annonce « radio » sans « internetradio ») ; @return array étiquettes */
	private static function avecInternetRadio(array $tags) {
		$place = array_search('radio', $tags, true);
		if ($place !== false && !in_array('internetradio', $tags, true)) {
			array_splice($tags, $place + 1, 0, array('internetradio'));
		}
		return $tags;
	}

	/** Étiquettes cochées dans l'appli Eversolo, par famille, d'après le dernier relevé (sans appel au lecteur) ; @return array familles, vide si inconnues */
	private function famillesCochees() {
		$annonces = $this->getCache('etiquettesServices', null);
		$familles = is_array($annonces) && isset($annonces['familles']) && is_array($annonces['familles']) ? $annonces['familles'] : array();
		if (!empty($familles['musicservice'])) {
			$familles['musicservice'] = self::avecInternetRadio($familles['musicservice']);
		}
		return $familles;
	}

	/**
	 * Élément affiché dans Jeedom ? Choix de la fenêtre « Services affichés sur la tuile » (configuration servicesAffichage), sinon
	 * ancienne case « Services à masquer » (masque_<étiquette>), sinon la valeur par défaut de la famille (Connect et Cloud : non affichés).
	 * @param string $famille service, app, connect ou cloud ; @param string $cle étiquette ou nom d'application ; @return bool
	 */
	public function serviceAffiche($famille, $cle) {
		$choix = $this->getConfiguration('servicesAffichage', array());
		if (is_array($choix) && isset($choix[$famille . ':' . $cle])) {
			return intval($choix[$famille . ':' . $cle]) === 1;
		}
		if ($famille === 'service' && $this->getConfiguration('masque_' . $cle, '0') == '1') {
			return false;
		}
		return eversoloServices::FAMILLES[$famille];
	}

	/**
	 * Les six listes de la fenêtre « Services affichés sur la tuile » (voir eversoloServices::listes).
	 * @param bool $relire true : coches et applications relues sur le lecteur (en cas d'échec, dernier relevé et message) ; false : dernier relevé, sans attendre
	 * @return array listes, lu (heure du relevé, 0 si aucun), erreur ('' si tout a été lu), icones (adresses des deux fichiers d'icônes)
	 */
	public function listesServices($relire = false) {
		$erreur = '';
		if ($relire) {
			$debut = time();
			try {
				$this->lirePlateformes(null, true);
				$this->majListeServices($this->lireServices());
			} catch (Exception $e) {
				$debut = PHP_INT_MAX;
				log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('services illisibles', __FILE__) . ' : ' . $e->getMessage());
			}
			$annonces = $this->getCache('etiquettesServices', null);
			if (!isset($annonces['lu']) || intval($annonces['lu']) < $debut) {
				$erreur = __('Lecteur injoignable : dernières listes connues.', __FILE__);
			}
		}
		$annonces = $this->getCache('etiquettesServices', null);
		$applis = $this->getCache('applisClassees', array());
		return array(
			'listes' => eversoloServices::listes($this->famillesCochees(), eversoloApi::servicesMasquables(), is_array($applis) ? $applis : array(), array($this, 'serviceAffiche')),
			'lu' => is_array($annonces) && isset($annonces['lu']) ? intval($annonces['lu']) : 0,
			'erreur' => $erreur,
			'icones' => array(self::urlIcones(), self::urlIcones('evs-svc-')),
		);
	}

	/**
	 * Enregistre des choix de la fenêtre « Services affichés sur la tuile » et met à jour la tuile et la commande « Ouvrir un service ».
	 * Rien n'est envoyé au lecteur. @param array $choix « famille:clé » => 0|1 ; @throws Exception choix refusé
	 */
	public function enregistrerServicesAffiches(array $choix) {
		$this->setConfiguration('servicesAffichage', eversoloServices::fusionner($this->getConfiguration('servicesAffichage', array()), $choix));
		$this->save(true);
		self::signalerChangementEquipements();
		$applis = $this->getCache('applisClassees', array());
		if (is_array($applis) && isset($applis['installes'], $applis['eversolo'])) {
			$this->majListeServices(array_merge($applis['installes'], $applis['eversolo']));
		}
		$this->majListeRecepteurs();
		$this->refreshWidget();
	}

	/** Applications Android affichées dans Jeedom : cochées dans l'appli Eversolo et gardées dans la fenêtre des services ; @return array applications reçues, filtrées */
	private function applisAffichees(array $applis) {
		$familles = $this->famillesCochees();
		return array_values(array_filter($applis, function ($a) use ($familles) {
			return is_array($a) && isset($a['paquet']) && eversoloServices::appliCochee($a['paquet'], $familles) && $this->serviceAffiche('app', $a['paquet']);
		}));
	}

	/**
	 * Éléments d'un bouton de catégorie de la tuile : ceux choisis dans la fenêtre des services (sans appel au lecteur).
	 * @param string $categorie applis, connect ou cloud ; @return array liste de array(cle, nom, icone) ; cle : nom d'application ou « famille:étiquette »
	 */
	public function elementsCategorie($categorie) {
		$sortie = array();
		if ($categorie === 'applis') {
			$applis = $this->getCache('applisClassees', array());
			if (!is_object($this->getCmd('action', 'service_choisir')) || !isset($applis['installes'], $applis['eversolo'])) {
				return $sortie;
			}
			foreach ($this->applisAffichees(array_merge($applis['installes'], $applis['eversolo'])) as $a) {
				$sortie[] = array('cle' => $a['paquet'], 'nom' => $a['nom'], 'icone' => eversoloServices::iconeAppli($a['paquet']));
			}
			return $sortie;
		}
		$familles = $this->famillesCochees();
		// Comme dans la fenêtre des services : récepteurs proposés en entier, serveurs cochés dans l'appli (tous si elle n'a pas encore été lue)
		$coches = !empty($familles['music' . $categorie]) ? $familles['music' . $categorie] : array();
		$tags = $categorie === 'connect' ? array_unique(array_merge(array_keys(eversoloServices::CONNECT), $coches)) : (count($coches) ? $coches : array_keys(eversoloServices::CLOUD));
		foreach ($tags as $tag) {
			if ($this->serviceAffiche($categorie, $tag)) {
				list($nom, $icone) = eversoloServices::nomIcone($categorie, $tag);
				$sortie[] = array('cle' => $categorie . ':' . $tag, 'nom' => $nom, 'icone' => $icone);
			}
		}
		return $sortie;
	}

	/** Récepteurs et serveurs choisis, pour la commande « Basculer vers un récepteur » ; @return array liste de array(cle, nom, icone) */
	private function recepteursProposes() {
		return array_merge($this->elementsCategorie('connect'), $this->elementsCategorie('cloud'));
	}

	/** Liste de la commande « Basculer vers un récepteur » : le lecteur lui-même (aucun), puis les récepteurs et serveurs choisis */
	private function majListeRecepteurs() {
		$elements = array(array('tag' => 'aucun', 'nom' => __('Lecteur', __FILE__)));
		foreach ($this->recepteursProposes() as $r) {
			$elements[] = array('tag' => $r['cle'], 'nom' => $r['nom']);
		}
		$this->majListe('recepteur_choisir', 'recepteurs', $elements);
	}

	/**
	 * La tuile passe sur un récepteur (AirPlay, Spotify Connect…), en attente de la lecture lancée depuis le téléphone, ou revient au lecteur.
	 * @param string $cle « famille:étiquette » proposée par la commande, ou « aucun » ; @throws Exception choix inconnu
	 */
	public function choisirRecepteur($cle) {
		if ($cle === 'aucun') {
			$this->quitterRecepteur();
			$this->setCache('recepteurIgnore', true);
			return;
		}
		$this->majCache('recepteurIgnore', false);
		foreach ($this->recepteursProposes() as $r) {
			if ($r['cle'] === $cle) {
				$this->setCache('recepteurMode', array('cle' => $r['cle'], 'nom' => $r['nom'], 'depuis' => time()));
				$this->checkAndUpdateCmd('recepteur', $r['nom']);
				return;
			}
		}
		throw new Exception(__('Choix inconnu', __FILE__) . ' : ' . $cle);
	}

	/** Applications installées sur le lecteur, affichées ou non sur la tuile ; @return array liste de array(cle « appli:paquet », nom, icone) */
	private function applisInstallees() {
		$applis = $this->getCache('applisClassees', array());
		$sortie = array();
		foreach (isset($applis['installes'], $applis['eversolo']) ? array_merge($applis['installes'], $applis['eversolo']) : array() as $a) {
			$sortie[] = array('cle' => 'appli:' . $a['paquet'], 'nom' => $a['nom'], 'icone' => eversoloServices::iconeAppli($a['paquet']));
		}
		return $sortie;
	}

	/**
	 * La tuile passe sur une application que Jeedom vient d'ouvrir sur l'écran du lecteur (même affichage que pour un récepteur).
	 * @param string $paquet nom Android de l'application ; sans effet si elle n'est pas dans la liste lue sur le lecteur
	 */
	public function choisirApplication($paquet) {
		foreach ($this->applisInstallees() as $a) {
			if ($a['cle'] === 'appli:' . $paquet) {
				$this->majCache('recepteurIgnore', false);
				$this->setCache('recepteurMode', array('cle' => $a['cle'], 'nom' => $a['nom'], 'depuis' => time()));
				$this->checkAndUpdateCmd('recepteur', $a['nom']);
				return;
			}
		}
	}

	/** Nom d'une application qui joue, tel que la tuile le connaît. @param string $paquet nom Android ; $nom nom donné par le lecteur, pris si elle n'est pas dans sa liste ; @return string */
	private function nomApplication($paquet, $nom) {
		foreach ($paquet !== '' ? $this->applisInstallees() : array() as $a) {
			if ($a['cle'] === 'appli:' . $paquet) {
				return $a['nom'];
			}
		}
		return $nom !== '' ? $nom : __('Application', __FILE__);
	}

	/** Statut d'un relevé ; pendant une application (« Apps »), corrigé d'après le mouvement de sa position. @param array $etat normaliserEtat ; int $ms position en millisecondes ; @return string */
	private function statutApplication(array $etat, $ms) {
		if ($etat['typeLecture'] != eversoloApi::LECTURE_APPLI) {
			$this->majCache('statutAppli', array());
			return $etat['statut'];
		}
		$memoire = $this->getCache('statutAppli', array());
		$m = eversoloAppli::statut(is_array($memoire) ? $memoire : array(), $etat['statut'], $etat['titre'] . "\n" . $etat['artiste'], $ms, microtime(true));
		$this->setCache('statutAppli', $m);
		return eversoloAppli::affiche($m);
	}

	/** L'application est-elle vraiment en lecture, d'après les derniers relevés ? @return bool */
	public function applicationJoue() {
		$m = $this->getCache('statutAppli', array());
		return !is_array($m) || !isset($m['statut'], $m['attendu']) || eversoloAppli::affiche($m) === 'Lecture';
	}

	/** Note le statut demandé à l'application : la tuile le montre tout de suite. @param string $statut Lecture ou Pause */
	public function attendreApplication($statut) {
		$m = $this->getCache('statutAppli', array());
		if (is_array($m) && isset($m['statut'])) {
			$this->setCache('statutAppli', array_merge($m, array('attendu' => $statut, 'jusque' => microtime(true) + eversoloAppli::ATTENTE)));
		}
	}

	/** Une application ouverte par Jeedom est-elle affichée sur la tuile ? @return bool */
	public function applicationAffichee() {
		$mode = $this->getCache('recepteurMode', null);
		return is_array($mode) && isset($mode['cle']) && strpos($mode['cle'], 'appli:') === 0;
	}

	/** Fin du mode récepteur (retour au lecteur, extinction, hors ligne) */
	public function quitterRecepteur() {
		$this->majCache('recepteurMode', null);
		$this->checkAndUpdateCmd('recepteur', '');
	}

	/**
	 * Un récepteur ou un serveur (AirPlay…) vient-il d'être choisi pendant qu'une application (« Apps ») était en cours ? Vrai tant qu'elle reste en pause,
	 * ou le temps que sa pause agisse. @param array $etat sortie de eversoloApi::normaliserEtat ; @return bool
	 */
	private function recepteurAttendu(array $etat) {
		$mode = $this->getCache('recepteurMode', null);
		if ($etat['typeLecture'] != eversoloApi::LECTURE_APPLI || !is_array($mode) || !isset($mode['cle'], $mode['nom'], $mode['depuis']) || !empty($mode['joue']) || strpos($mode['cle'], 'appli:') === 0) {
			return false;
		}
		return time() - intval($mode['depuis']) <= ($etat['statut'] === 'Lecture' ? self::RECEPTEUR_DEPART : self::RECEPTEUR_ATTENTE);
	}

	/**
	 * Récepteur en cours à chaque relevé : nommé par le lecteur, sinon celui choisi dans Jeedom, sinon le seul coché. Le mode choisi dure tant
	 * que le lecteur ne relance pas sa propre musique (ou RECEPTEUR_ATTENTE sans lecture). @param array $etat sortie de eversoloApi::normaliserEtat
	 * De même pour une application ouverte par Jeedom, jusqu'à ce que le lecteur revienne aussi à son menu.
	 * AirPlay mis en pause ou déconnecté : le lecteur reprend son propre titre, la tuile aussi, avec ses boutons ; le récepteur revient dès que le téléphone relance.
	 */
	private function majRecepteur(array $etat) {
		$mode = $this->getCache('recepteurMode', null);
		$mode = is_array($mode) && isset($mode['cle'], $mode['nom'], $mode['depuis']) ? $mode : null;
		$appli = $mode !== null && strpos($mode['cle'], 'appli:') === 0;
		$dlna = $etat['typeLecture'] == eversoloApi::LECTURE_DLNA;
		// Une application qui joue se nomme elle-même, qu'elle soit ouverte depuis Jeedom ou sur l'écran du lecteur
		$appliJoue = $etat['typeLecture'] == eversoloApi::LECTURE_APPLI;
		$externe = ($dlna || $appliJoue || $etat['typeLecture'] == eversoloApi::LECTURE_EXTERNE) && in_array($etat['statut'], array('Lecture', 'Pause'), true);
		// « Revenir au lecteur » pendant une lecture externe en pause : la tuile reste sur le lecteur tant que le téléphone ne relance rien
		if ($externe && $etat['statut'] === 'Pause' && $this->getCache('recepteurIgnore', false)) {
			$this->checkAndUpdateCmd('recepteur', '');
			return;
		}
		$this->majCache('recepteurIgnore', false);
		if ($this->recepteurAttendu($etat)) {
			$this->checkAndUpdateCmd('recepteur', $mode['nom']);
			return;
		}
		if ($externe && $appliJoue) {
			// Récepteur choisi, mais l'application joue toujours ou de nouveau : c'est elle que la tuile montre
			if ($mode !== null && !$appli) {
				$this->majCache('recepteurMode', null);
				$mode = null;
			}
			$nom = $this->nomApplication($etat['appliPaquet'] ?? '', $etat['appliNom'] ?? '');
			if ($mode !== null && time() - $mode['depuis'] > 60) {
				$this->setCache('recepteurMode', array_merge($mode, array('depuis' => time())));
			}
			if ($this->valeurInfo('recepteur') !== $nom) {
				log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('lecture depuis une application', __FILE__) . ' : ' . $nom);
			}
			$this->checkAndUpdateCmd('recepteur', $nom);
			return;
		}
		if ($externe) {
			$tag = eversoloServices::recepteurReconnu($etat['indiceRecepteur']);
			$tag = $tag === '' && $dlna ? 'dlna' : $tag;
			// Une application joue : elle garde son nom, sauf si le lecteur nomme un récepteur sans application (AirPlay, Roon…)
			$appli = $appli && ($tag === '' || in_array($tag, eversoloServices::RECEPTEURS_APPLIS, true));
			if ($tag === '' && $mode !== null && strpos($mode['cle'], 'connect:') === 0) {
				$tag = substr($mode['cle'], 8);
			}
			// Lecture sans nom pendant une entrée externe (Bluetooth…) : elle vient de cette entrée, la tuile montre l'image de l'entrée
			if ($tag === '' && !$appli && isset($this->entreesExternes()[$this->valeurInfo('source')])) {
				$this->checkAndUpdateCmd('recepteur', '');
				return;
			}
			if ($tag === '' && !$appli) {
				$connect = $this->elementsCategorie('connect');
				$tag = count($connect) == 1 ? substr($connect[0]['cle'], 8) : '';
			}
			$nom = $appli ? $mode['nom'] : ($tag !== '' ? eversoloServices::nomIcone('connect', $tag)[0] : eversoloServices::RECEPTEUR_INCONNU);
			// Le délai d'attente repart de la fin de la lecture (noté une fois par minute, pas à chaque relevé) ; « joue » : le récepteur choisi a vraiment joué
			if ($mode !== null && (empty($mode['joue']) || time() - $mode['depuis'] > 60)) {
				$this->setCache('recepteurMode', array_merge($mode, array('depuis' => time(), 'joue' => true)));
			}
			if ($this->valeurInfo('recepteur') !== $nom) {
				log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('lecture depuis un récepteur', __FILE__) . ' : ' . $nom . ' (type ' . intval($etat['typeLecture']) . ', « ' . self::masquerTexte($etat['indiceRecepteur']) . ' »)');
			}
			$this->checkAndUpdateCmd('recepteur', $nom);
			return;
		}
		if ($mode === null) {
			$this->checkAndUpdateCmd('recepteur', '');
			return;
		}
		$age = time() - intval($mode['depuis']);
		// Le type de lecture d'une application peut être inconnu du plugin : seule la musique du lecteur ou du Bluetooth la remplace
		$joue = $etat['statut'] === 'Lecture' && (!$appli || in_array($etat['typeLecture'], array(eversoloApi::LECTURE_INTERNE, eversoloApi::LECTURE_BLUETOOTH)));
		$position = isset($etat['positionEcran']) ? $etat['positionEcran'] : null;
		$ferme = $appli && $position === 'menu' && !empty($mode['vue']);
		if (($joue && $age >= self::RECEPTEUR_DEPART) || $ferme || $age > self::RECEPTEUR_ATTENTE) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('retour au lecteur', __FILE__) . ' : ' . $mode['nom'] . ' (type ' . intval($etat['typeLecture']) . ', ' . $etat['statut'] . ', ' . ($ferme ? 'menu' : $age . ' s') . ')');
			$this->quitterRecepteur();
			return;
		}
		// Application vue à l'écran une fois ouverte : le menu du lecteur voudra ensuite dire qu'elle a été quittée
		if ($appli && empty($mode['vue']) && $age >= self::APPLI_OUVERTURE && $position !== null && $position !== 'menu') {
			$this->setCache('recepteurMode', array_merge($mode, array('vue' => true)));
		}
		// Le récepteur a joué, puis le lecteur montre de nouveau son propre titre (pause ou fin d'AirPlay) : la tuile aussi. Le choix est gardé pour nommer la reprise
		$rendu = !empty($mode['joue']) && strpos($mode['cle'], 'appli:') !== 0 && !in_array($etat['typeLecture'], array(eversoloApi::LECTURE_EXTERNE, eversoloApi::LECTURE_DLNA));
		if ($rendu && $this->valeurInfo('recepteur') !== '') {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('le récepteur ne joue plus, la tuile montre le titre du lecteur', __FILE__) . ' : ' . $mode['nom']);
		}
		$this->checkAndUpdateCmd('recepteur', $rendu ? '' : $mode['nom']);
	}

	/**
	 * Le titre en cours est-il joué par le lecteur lui-même (streaming ou bibliothèque) ? Lui seul peut aller dans les favoris ou dans une playlist de l'appareil.
	 * À appeler après majRecepteur. @param array $etat sortie de eversoloApi::normaliserEtat ; @return bool
	 */
	private function titreDuLecteur(array $etat) {
		$ailleurs = array(eversoloApi::LECTURE_BLUETOOTH, eversoloApi::LECTURE_EXTERNE, eversoloApi::LECTURE_DLNA, eversoloApi::LECTURE_APPLI);
		return !in_array($etat['typeLecture'], $ailleurs, true) && (string) $this->valeurInfo('recepteur') === '' && !isset($this->entreesExternes()[(string) $this->valeurInfo('source')]);
	}

	/**
	 * Entrées qui reçoivent le son d'un autre appareil (toutes sauf le lecteur interne), avec leur image pour la tuile.
	 * @return array nom de l'entrée => array(icone, haut, bas), couleurs du dégradé comme pour un récepteur
	 */
	private function entreesExternes() {
		$externes = array();
		foreach ((array) $this->getCache('entrees', array()) as $e) {
			if (!is_array($e) || !isset($e['nom'], $e['tag']) || $e['nom'] === '') {
				continue;
			}
			// L'étiquette du lecteur d'abord : l'utilisateur peut avoir renommé l'entrée
			$icone = strpos($e['tag'], 'XMOS') === 0 ? 'evs-streamer' : (isset(self::ENTREES_ICONES[$e['tag']]) ? self::ENTREES_ICONES[$e['tag']] : self::iconeEntree($e['nom'] . ' ' . $e['tag']));
			if ($icone !== 'evs-streamer') {
				list($haut, $bas) = isset(eversoloServices::POCHETTES_ENTREES[$icone]) ? eversoloServices::POCHETTES_ENTREES[$icone] : eversoloServices::POCHETTE_DEFAUT;
				$externes[$e['nom']] = array('icone' => $icone, 'haut' => $haut, 'bas' => $bas);
			}
		}
		return $externes;
	}

	/** Étiquettes des services intégrés masqués dans Jeedom (fenêtre « Services affichés sur la tuile ») */
	public function servicesMasques() {
		return array_values(array_filter(array_map('strval', array_keys(eversoloApi::servicesMasquables())), function ($tag) { return !$this->serviceAffiche('service', $tag); }));
	}

	/** Retire des groupes de services ceux que l'on a masqués */
	private function sansServicesMasques(array $groupes) {
		$masques = $this->servicesMasques();
		if (count($masques) == 0) {
			return $groupes;
		}
		foreach ($groupes as $groupe => $liste) {
			$groupes[$groupe] = array_values(array_filter(is_array($liste) ? $liste : array(), function ($p) use ($masques) {
				return !is_array($p) || !isset($p['tag']) || !in_array($p['tag'], $masques, true);
			}));
		}
		return $groupes;
	}

	/**
	 * Services intégrés au lecteur (voir eversoloApi::normaliserPlateformes), gardés en cache pour la tuile
	 * (nombre de choix, bouton Radio) et pour le relais des icônes (seuls ces noms d'images sont relus sur le lecteur).
	 * Le cache garde tous les services cochés dans l'appli ; ceux masqués dans Jeedom sont retirés à la lecture (plateformesAffichees).
	 * @param bool $relireCoches true : coches de l'appli relues même si le relevé a moins d'une minute ; @return array groupes streaming, radio et podcast, sans les masqués
	 */
	public function lirePlateformes($api = null, $relireCoches = false) {
		$api = ($api === null) ? $this->getApi() : $api;
		// Étiquettes demandées = celles du plugin + celles que le lecteur annonce (services récents), relues par le démon (toutes les 10 min) et à l'ouverture des fenêtres
		$tags = eversoloApi::TAGS_PLATEFORMES;
		$annonces = $this->getCache('etiquettesServices', null);
		if ($relireCoches || !is_array($annonces) || !isset($annonces['date'], $annonces['familles']) || time() - intval($annonces['date']) > 60) {
			try {
				$familles = $api->getEtiquettesFamilles();
				$annonces = array('date' => time(), 'lu' => time(), 'tags' => $familles['musicservice'], 'familles' => $familles);
			} catch (Exception $e) {
				// Lecteur muet : les services du relevé précédent restent, nouvel essai au relevé suivant
				$annonces = array('date' => time() - 60, 'lu' => isset($annonces['lu']) ? intval($annonces['lu']) : 0, 'tags' => is_array($annonces) && isset($annonces['tags']) && is_array($annonces['tags']) ? $annonces['tags'] : array(),
					'familles' => isset($annonces['familles']) && is_array($annonces['familles']) ? $annonces['familles'] : array());
			}
			$this->majCache('etiquettesServices', $annonces);
			$this->majListeRecepteurs();
		}
		if (!empty($annonces['tags']) && is_array($annonces['tags'])) {
			$tags = implode(',', array_values(array_unique(array_merge(explode(',', eversoloApi::TAGS_PLATEFORMES), $annonces['tags']))));
		}
		if (!empty($annonces['tags']) && is_array($annonces['tags'])) {
			self::retenirEtiquettes($annonces['tags']);
		}
		$tous = $api->getPlateformes(true, $tags);
		try {
			$configures = $api->getPlateformes(false, $tags);
		} catch (Exception $e) {
			$configures = null;
		}
		// La liste des services donne le numéro de source (fromType) de chacun : nom retenu pour les listes et filtres
		foreach (eversoloApi::sourcesDesPlateformes($tous) as $numero => $nom) {
			self::retenirSource($numero, $nom);
		}
		$groupes = eversoloApi::normaliserPlateformes($tous, $configures);
		self::retenirServices($groupes);
		$groupes = self::suivreAnnonces($groupes, is_array($annonces['tags']) ? $annonces['tags'] : array());
		$icones = array();
		foreach ($groupes as $liste) {
			foreach ($liste as $p) {
				if ($p['icone'] !== '') {
					$icones[] = $p['icone'];
				}
			}
		}
		// Service coché ou décoché dans l'appli Eversolo depuis le relevé précédent : boutons de la tuile remis à jour
		$avant = $this->getCache('plateformes', null);
		$this->majCache('plateformes', $groupes);
		$this->majCache('iconesPlateformes', $icones);
		$etiquettes = function (array $g) { return array_merge(array_column($g['streaming'] ?? array(), 'tag'), array_column($g['radio'] ?? array(), 'tag'), array_column($g['podcast'] ?? array(), 'tag')); };
		if (is_array($avant) && $etiquettes($avant) !== $etiquettes($groupes)) {
			$this->refreshWidget();
		}
		return $this->sansServicesMasques($groupes);
	}

	/** Services du dernier relevé, sans ceux masqués dans Jeedom ; @return array groupes streaming, radio et podcast (vides si aucun relevé) */
	private function plateformesAffichees() {
		$groupes = $this->getCache('plateformes', array());
		return $this->sansServicesMasques(array_merge(array('streaming' => array(), 'radio' => array(), 'podcast' => array()), is_array($groupes) ? $groupes : array()));
	}

	/*     * ********************Internet Radio******************** */

	/** Délai d'un appel à l'annuaire des radios (le lecteur interroge Radio-Browser sur Internet), en secondes */
	const DELAI_ANNUAIRE_RADIOS = 10.0;
	/** Filtre Pays + Style : pages du pays lues au plus, une par appel (30 stations par page, les 600 plus écoutées) */
	const RB_PAGES_FILTRE = 20;
	const RB_PAGE_FILTRE = 30;

	/** Internet Radio est-elle proposée par le lecteur ? (service intégré « internetradio », d'après le cache des plateformes) */
	public function internetRadioDisponible() {
		foreach ($this->plateformesAffichees()['radio'] as $p) {
			if (is_array($p) && isset($p['tag']) && $p['tag'] === 'internetradio' && !empty($p['configure'])) {
				return true;
			}
		}
		return false;
	}

	/** Pays d'Internet Radio, code => array(nom, nombre), triés par nom ; gardés 7 jours en cache (liste longue, sur plusieurs pages) */
	public function radiosPays() {
		$cache = $this->getCache('radiosPays', array());
		if (is_array($cache) && isset($cache['date'], $cache['pays']) && is_array($cache['pays']) && count($cache['pays']) > 0 && time() - intval($cache['date']) < 7 * 86400) {
			return $cache['pays'];
		}
		$api = $this->getApi(6.0);
		$pays = array();
		for ($page = 0; $page < 8; $page++) {
			$brut = $api->getCategoriesRadio(eversoloApi::RB_PAYS, $page * eversoloApi::RB_PAGE);
			$pays += eversoloApi::normaliserPaysRadio($brut);
			if (!isset($brut['data']) || !is_array($brut['data']) || count($brut['data']) < eversoloApi::RB_PAGE) {
				break;
			}
		}
		$cle = function ($nom) {
			$t = @iconv('UTF-8', 'ASCII//TRANSLIT', (string) $nom);
			return strtolower($t === false ? (string) $nom : $t);
		};
		uasort($pays, function ($a, $b) use ($cle) {
			return strcmp($cle($a['nom']), $cle($b['nom']));
		});
		if (count($pays) > 0) {
			$this->setCache('radiosPays', array('date' => time(), 'pays' => $pays));
		}
		return $pays;
	}

	/**
	 * Une page de stations pour la fenêtre Radios.
	 * $mode : favoris, locales, top, recentes (listes directes), filtre (pays et/ou style) ou recherche ($texte).
	 * @return array stations (avec index pour la lecture), suite (encore des stations après), debutSuivant (rang du lot suivant),
	 *               filtre (filtre pays + style, lu page par page), risques, masques, contexte (type, requete, recherche)
	 */
	public function radiosStations($mode, $pays = '', $style = '', $texte = '', $debut = 0, $nombre = eversoloApi::RB_PAGE) {
		try {
			return $this->lireStationsRadio($mode, $pays, $style, $texte, $debut, $nombre);
		} catch (Exception $e) {
			// Le lecteur interroge l'annuaire Radio-Browser sur Internet : message clair plutôt que l'erreur technique
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('stations illisibles', __FILE__) . ' : ' . $e->getMessage());
			throw new Exception(__('L\'annuaire des radios ne répond pas (le lecteur le consulte sur Internet). Réessayez dans un instant.', __FILE__));
		}
	}

	/**
	 * Un lot de stations (voir radiosStations). petits lots ($nombre, 12 au premier affichage) pour une
	 * réponse rapide, la fenêtre chargeant la suite en arrière-plan ; filtre pays + style : une page du pays par appel.
	 */
	private function lireStationsRadio($mode, $pays, $style, $texte, $debut, $nombre) {
		$api = $this->getApi(self::DELAI_ANNUAIRE_RADIOS);
		$debut = max(0, intval($debut));
		$nombre = min(eversoloApi::RB_PAGE, max(1, intval($nombre)));
		$pays = strtoupper(trim((string) $pays));
		$pays = preg_match('/^[A-Z]{2}$/', $pays) === 1 ? $pays : '';
		$style = array_key_exists((string) $style, eversoloApi::RB_STYLES) ? (string) $style : '';
		$indexer = function (array $stations, $premier) {
			foreach ($stations as $i => $s) {
				$stations[$i]['index'] = $premier + $i;
			}
			return $stations;
		};
		if ($mode == 'recherche') {
			$texte = mb_substr(trim((string) $texte), 0, 60);
			if ($texte === '') {
				return array('stations' => array(), 'suite' => false, 'contexte' => array('type' => 0, 'requete' => '', 'recherche' => true));
			}
			$brut = $api->chercherStationsRadio($texte, $debut, $nombre);
			$contexte = array('type' => 0, 'requete' => $texte, 'recherche' => true);
		} elseif ($mode == 'filtre' && $pays !== '' && $style !== '') {
			// Pays + style : le lecteur ne sait pas combiner. un appel = une page des stations du pays (les plus
			// écoutées d'abord), filtrée sur le style ; $debut est le rang de cette page. Pages gardées 1 h.
			$taille = self::RB_PAGE_FILTRE;
			$n = intdiv($debut, $taille);
			$cache = $this->getCache('radiosFiltre', array());
			if (!is_array($cache) || !isset($cache['pays'], $cache['date'], $cache['pages']) || $cache['pays'] !== $pays || time() - intval($cache['date']) > 3600) {
				$cache = array('pays' => $pays, 'date' => time(), 'pages' => array());
			}
			if (!isset($cache['pages'][$n])) {
				$lot = $api->getStationsCategorieRadio(eversoloApi::RB_PAYS, $pays, $n * $taille, $taille);
				$recues = (isset($lot['data']) && is_array($lot['data'])) ? count($lot['data']) : 0;
				$cache['pages'][$n] = array('stations' => $indexer(eversoloApi::normaliserStations($lot), $n * $taille), 'derniere' => $recues < $taille);
				$this->setCache('radiosFiltre', $cache);
			}
			$choisies = array_values(array_filter($cache['pages'][$n]['stations'], function ($s) use ($style) {
				return eversoloApi::stationDeStyle($s, $style);
			}));
			$suite = !$cache['pages'][$n]['derniere'] && $n + 1 < self::RB_PAGES_FILTRE;
			return $this->finaliserStationsRadio($choisies, $suite, array('type' => eversoloApi::RB_PAYS, 'requete' => $pays, 'recherche' => false))
				+ array('debutSuivant' => ($n + 1) * $taille, 'filtre' => true);
		} elseif ($mode == 'filtre' && ($pays !== '' || $style !== '')) {
			$type = $pays !== '' ? eversoloApi::RB_PAYS : eversoloApi::RB_STYLE;
			$valeur = $pays !== '' ? $pays : $style;
			$brut = $api->getStationsCategorieRadio($type, $valeur, $debut, $nombre);
			$contexte = array('type' => $type, 'requete' => $valeur, 'recherche' => false);
		} else {
			// Listes directes ; un filtre vide revient au Top
			$type = isset(eversoloApi::RB_LISTES[$mode]) ? eversoloApi::RB_LISTES[$mode] : eversoloApi::RB_LISTES['top'];
			$brut = $api->getStationsRadio($type, $debut, $nombre);
			$contexte = array('type' => $type, 'requete' => '', 'recherche' => false);
		}
		$recues = (isset($brut['data']) && is_array($brut['data'])) ? count($brut['data']) : 0;
		// Trace de diagnostic (nombre reçu, stations distinctes) pour repérer une liste en double renvoyée par le lecteur
		log::add('eversolo', 'debug', $this->getHumanName() . ' radios ' . $mode . ' : ' . $recues . ' reçues, ' . count(array_unique(array_map(function ($s) { return $s['id']; }, eversoloApi::normaliserStations($brut)))) . ' distinctes');
		return $this->finaliserStationsRadio($indexer(eversoloApi::normaliserStations($brut), $debut), $recues >= $nombre, $contexte)
			+ array('debutSuivant' => $debut + $recues, 'filtre' => false);
	}

	/**
	 * Fin commune d'un lot de stations : logos gardés (pochette), flux à risque comptés puis retirés si
	 * l'option les masque, station en cours marquée.
	 */
	private function finaliserStationsRadio(array $stations, $suite, array $contexte) {
		if (isset($contexte['type']) && intval($contexte['type']) === eversoloApi::RB_LISTES['favoris']) {
			$stations = $this->nettoyerFavorisRadio($stations);
		}
		$this->memoriserLogosRadios($stations);
		$risques = count(array_filter($stations, function ($s) { return !empty($s['risque']); }));
		if ($this->masquerRadiosRisque()) {
			$stations = array_values(array_filter($stations, function ($s) { return empty($s['risque']); }));
		}
		return array('stations' => $this->marquerStationEnCours($stations), 'suite' => (bool) $suite, 'risques' => $risques,
			'masques' => $this->masquerRadiosRisque() ? $risques : 0, 'contexte' => $contexte);
	}

	/** Option de l'équipement « Masquer les radios à risque » (décochée par défaut : flux à risque grisés) */
	public function masquerRadiosRisque() {
		return $this->getConfiguration('masquerRadiosRisque', '0') === '1';
	}

	/** Garde le logo des stations affichées (300 au plus), pour la pochette d'une radio que le lecteur donne sans image */
	private function memoriserLogosRadios(array $stations) {
		$logos = $this->getCache('logosRadios', array());
		$logos = is_array($logos) ? $logos : array();
		$avant = $logos;
		foreach ($stations as $s) {
			if ($s['logo'] !== '') {
				unset($logos[$s['id']]);
				$logos[$s['id']] = $s['logo'];
			}
		}
		if ($logos !== $avant) {
			$this->setCache('logosRadios', array_slice($logos, -300, null, true));
		}
	}

	/**
	 * Ajoute enCours aux stations : par l'identifiant de la station que joue le lecteur (deux stations
	 * peuvent porter le même nom) ; sinon par le nom affiché par le lecteur (titre, album ou artiste).
	 */
	private function marquerStationEnCours(array $stations) {
		$idEnCours = (string) $this->getCache('radioStation', '');
		if ($idEnCours !== '' && intval($this->valeurInfo('lecture_radio')) == 1) {
			foreach ($stations as $i => $s) {
				$stations[$i]['enCours'] = ($s['id'] === $idEnCours);
			}
			return $stations;
		}
		$enCours = array();
		foreach (array('titre', 'album', 'artiste') as $info) {
			$v = mb_strtolower(trim($this->valeurInfo($info)));
			if ($v !== '') {
				$enCours[] = $v;
			}
		}
		foreach ($stations as $i => $s) {
			$stations[$i]['enCours'] = in_array(mb_strtolower(trim($s['nom'])), $enCours, true);
		}
		return $stations;
	}

	/** Titre, artiste et statut affichés sur la tuile, pour savoir si un lancement les a changés ; @return string */
	private function titreAffiche() {
		return $this->valeurInfo('titre') . '|' . $this->valeurInfo('artiste') . '|' . $this->valeurInfo('statut');
	}

	/**
	 * Relève l'état après un lancement depuis une fenêtre, jusqu'à ce que le nouveau titre joue (4 relevés en 2 s environ) : le lecteur met une à deux
	 * secondes à l'annoncer, et la tuile ne doit pas dépendre du démon (arrêté un moment après une mise à jour). @param string $avant titreAffiche() avant le lancement
	 */
	protected function releverLancement($avant) {
		for ($essai = 0; $essai < 4; $essai++) {
			if ($essai > 0) {
				usleep(700000);
			}
			try {
				$this->rafraichir(false);
			} catch (Exception $e) {
				// Lecteur occupé : relevé suivant, sinon celui du démon
			}
			if ($this->titreAffiche() !== $avant && $this->valeurInfo('statut') === 'Lecture') {
				return;
			}
		}
	}

	/** Lance une station de la fenêtre Radios ($type : type de la liste affichée, contrôlé) puis relève l'état du lecteur */
	public function radiosJouer($id, $type, $index, $requete, $recherche) {
		$types = array_merge(array_values(eversoloApi::RB_LISTES), array(eversoloApi::RB_STYLE, eversoloApi::RB_PAYS));
		if (!in_array(intval($type), $types, true)) {
			throw new Exception(__('Liste de stations inconnue', __FILE__));
		}
		$avant = $this->titreAffiche();
		$this->getApi(8.0)->lancerStationRadio((string) $id, intval($type), intval($index), mb_substr((string) $requete, 0, 60), (bool) $recherche);
		$this->releverLancement($avant);
	}

	/** Durée de garde de la liste d'une radio à liste propre (Radio Paradise, Hotmix, BBC), en secondes */
	const DUREE_STATIONS_SERVICE = 21600;

	/** Radio à liste propre proposée par ce lecteur et non masquée ? ($tag de eversoloApi::RADIOS_SERVICES, d'après le dernier relevé) */
	public function radioServiceDisponible($tag) {
		return isset(eversoloApi::RADIOS_SERVICES[$tag]) && in_array($tag, array_column($this->plateformesAffichees()['radio'], 'tag'), true);
	}

	/**
	 * Stations d'une radio à liste propre, au format de htmlStationsRadio (sans étoile : favoris de ces services inconnus).
	 * La liste est gardée 6 h ; l'adresse des flux n'est jamais lue ni gardée.
	 * @param string $tag étiquette du service ; @return array stations ; @throws Exception service non proposé ou liste illisible
	 */
	public function radiosService($tag) {
		if (!$this->radioServiceDisponible($tag)) {
			throw new Exception(__('Radio non proposée par ce lecteur', __FILE__));
		}
		$cle = 'eversolo::radiosService::' . intval($this->getId()) . '::' . $tag;
		$gardees = cache::byKey($cle)->getValue(null);
		if (!is_array($gardees) || count($gardees) == 0) {
			$gardees = $this->getApi(self::DELAI_ANNUAIRE_RADIOS)->getStationsService($tag);
			if (count($gardees) > 0) {
				cache::set($cle, $gardees, self::DUREE_STATIONS_SERVICE);
			}
		}
		$enCours = intval($this->valeurInfo('lecture_radio')) == 1 ? (string) $this->getCache('radioStation', '') : '';
		$stations = array();
		foreach ($gardees as $i => $s) {
			$stations[] = array('id' => $s['id'], 'nom' => $s['nom'], 'logo' => $s['logo'] !== '' ? self::urlImageRelais($s['logo'], true) : '', 'index' => $i,
				'pays' => '', 'styles' => array(), 'codec' => 'UNKNOWN', 'debit' => 0, 'risque' => false, 'favori' => null, 'enCours' => $enCours === $tag . ':' . $s['id']);
		}
		return $stations;
	}

	/** Lance une station d'une radio à liste propre ($tag, $id numérique) puis relève l'état du lecteur */
	public function radiosServiceJouer($tag, $id) {
		if (!$this->radioServiceDisponible($tag)) {
			throw new Exception(__('Radio non proposée par ce lecteur', __FILE__));
		}
		$avant = $this->titreAffiche();
		$this->getApi(8.0)->lancerStationService($tag, $id);
		$this->releverLancement($avant);
	}

	/** Durée de garde du flux des stations Laut.fm déjà listées (secondes), et nombre de stations gardées */
	const DUREE_FLUX_LAUT = 86400;
	const FLUX_LAUT_MAX = 1000;

	/**
	 * Stations Laut.fm de la fenêtre Radios, au format de htmlStationsRadio. Le flux reste sur Jeedom : le navigateur ne reçoit que le nom court.
	 * @param string $mode genre, recherche (api.laut.fm), favoris ou recents (lecteur) ; string $texte genre ou texte cherché ; int $debut
	 * @return array stations, total (-1 : inconnu), debutSuivant, suite ; @throws Exception liste inconnue ou illisible
	 */
	public function lautStations($mode, $texte = '', $debut = 0) {
		$api = $this->getApi();
		$debut = max(0, intval($debut));
		if ($mode === 'genre') {
			$r = eversoloBiblio::stationsGenreLaut($texte, $debut);
		} elseif ($mode === 'recherche') {
			$r = eversoloBiblio::chercherLaut($texte, $debut);
		} elseif ($mode === 'favoris' || $mode === 'recents') {
			$r = eversoloBiblio::listeLautLecteur($api, $mode);
		} else {
			throw new Exception(__('Liste de stations inconnue', __FILE__));
		}
		$favoris = eversoloBiblio::fluxFavorisLaut($api);
		$stations = array();
		$flux = array();
		foreach ($r['lignes'] as $i => $l) {
			$flux[$l['court']] = $l['flux'];
			$stations[] = array('id' => $l['court'], 'nom' => $l['nom'], 'logo' => $l['image'] !== '' ? self::urlImageRelais($l['image'], true) : '', 'index' => $debut + $i,
				'pays' => $l['detail'], 'styles' => array(), 'codec' => 'UNKNOWN', 'debit' => 0, 'risque' => false, 'favori' => isset($favoris[$l['flux']]));
		}
		$cle = 'eversolo::lautflux::' . intval($this->getId());
		$connus = cache::byKey($cle)->getValue(array());
		cache::set($cle, array_slice($flux + (is_array($connus) ? $connus : array()), 0, self::FLUX_LAUT_MAX, true), self::DUREE_FLUX_LAUT);
		// Listes du lecteur : complètes. Laut.fm : page suivante tant que le total n'est pas atteint (total inconnu : tant que la page est pleine)
		$suivant = $debut + eversoloBiblio::LAUT_PAGE;
		$suite = $mode !== 'favoris' && $mode !== 'recents' && count($stations) > 0 && ($r['total'] >= 0 ? $suivant < $r['total'] : count($stations) >= eversoloBiblio::LAUT_PAGE - 3);
		return array('stations' => $this->marquerStationEnCours($stations), 'total' => intval($r['total']), 'debutSuivant' => $suivant, 'suite' => $suite);
	}

	/** Flux d'une station Laut.fm déjà listée ; @param string $nom nom court ; @return string ; @throws Exception station inconnue du plugin */
	private function fluxLaut($nom) {
		$connus = cache::byKey('eversolo::lautflux::' . intval($this->getId()))->getValue(array());
		if (!eversoloBiblio::nomLautValide($nom) || !is_array($connus) || !isset($connus[$nom])) {
			throw new Exception(__('Station inconnue : rouvrez la liste de Laut.fm', __FILE__));
		}
		return (string) $connus[$nom];
	}

	/** Lance une station Laut.fm déjà listée ($nom : nom court) puis relève l'état du lecteur */
	public function lautJouer($nom) {
		$avant = $this->titreAffiche();
		eversoloBiblio::lancerLaut($this->getApi(8.0), $this->fluxLaut($nom), $nom);
		$this->releverLancement($avant);
	}

	/** Ajoute ou retire une station Laut.fm des favoris du lecteur ; @param string $nom nom court ; @return bool vrai si elle est maintenant en favori */
	public function lautFavori($nom) {
		$this->exigerListes();
		return eversoloBiblio::basculerFavoriLaut($this->getApi(), $this->fluxLaut($nom), $nom);
	}

	/** Ajoute ou retire une station des favoris d'Internet Radio du lecteur */
	public function radiosFavori($id, $favori) {
		$this->exigerListes();
		try {
			$this->getApi()->favoriStationRadio((string) $id, (bool) $favori);
		} catch (Exception $e) {
			// Le firmware récent refuse de retirer certains favoris (405, ex. doublons) : la station est alors masquée côté plugin
			if ($favori || $e->getCode() != 405) {
				throw $e;
			}
			$masquees = $this->getConfiguration('radiosMasquees', array());
			$masquees = is_array($masquees) ? $masquees : array();
			if (!in_array((string) $id, $masquees, true)) {
				$masquees[] = (string) $id;
				$this->setConfiguration('radiosMasquees', array_slice($masquees, -100));
				$this->save(true);
			}
			return;
		}
		// Une station masquée remise en favori est de nouveau affichée
		$masquees = $this->getConfiguration('radiosMasquees', array());
		if ($favori && is_array($masquees) && in_array((string) $id, $masquees, true)) {
			$this->setConfiguration('radiosMasquees', array_values(array_diff($masquees, array((string) $id))));
			$this->save(true);
		}
	}

	/**
	 * Liste des favoris Internet Radio sans doublon (même identifiant) ni station masquée par le plugin.
	 * @param array $stations stations normalisées ; @return array stations restantes
	 */
	private function nettoyerFavorisRadio(array $stations) {
		$masquees = $this->getConfiguration('radiosMasquees', array());
		$masquees = is_array($masquees) ? $masquees : array();
		$vues = array();
		$gardees = array();
		foreach ($stations as $s) {
			if (isset($vues[$s['id']]) || in_array($s['id'], $masquees, true)) {
				continue;
			}
			$vues[$s['id']] = true;
			$gardees[] = $s;
		}
		return $gardees;
	}

	/** Miniature Radio des stations sans logo (liste) et pochette Radio d'une radio sans image (tuile) */
	const MINIATURE_RADIO = 'radio-miniature.svg';
	const POCHETTE_RADIO = 'radio-pochette.svg';

	/**
	 * Lignes HTML de stations de la fenêtre Radios (logo du site de la station chargé par le navigateur, miniature
	 * Radio sinon ; l'adresse du flux n'est jamais transmise). Les libellés de styles viennent de la base Radio-Browser.
	 * Flux à risque grisés, avec une icône d'alerte et son explication (infobulle).
	 */
	public static function htmlStationsRadio(array $stations) {
		$h = function ($texte) {
			return htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8');
		};
		$bulle = self::texteRadioRisque();
		$html = '';
		foreach ($stations as $s) {
			$risque = !empty($s['risque']);
			$detail = trim($s['pays'] . (count($s['styles']) > 0 ? ' · ' . implode(', ', array_slice($s['styles'], 0, 4)) : ''), ' ·');
			$badge = trim($s['codec'] !== 'UNKNOWN' ? $s['codec'] . ($s['debit'] > 0 ? ' ' . $s['debit'] : '') : '');
			// Logo qui ne se charge pas (lien mort, site bloqué) : miniature Radio à la place
			$miniature = self::urlImage(self::MINIATURE_RADIO);
			$logo = '<span class="evs-rb-lg" aria-hidden="true"><img src="' . $h($s['logo'] !== '' ? $s['logo'] : $miniature) . '" alt="" loading="lazy" referrerpolicy="no-referrer"'
				. ($s['logo'] !== '' ? ' onerror="this.onerror=null;this.src=\'' . $h($miniature) . '\'"' : '') . '></span>';
			$html .= '<div class="evs-rb-st' . (!empty($s['enCours']) ? ' evs-rb-actif' : '') . ($risque ? ' evs-rb-risque' : '') . '" role="button" tabindex="0" data-evs-rb-id="' . $h($s['id']) . '" data-evs-rb-index="' . intval($s['index']) . '"'
				. ($risque ? ' data-evs-rb-risque="1"' : '') . ' title="' . $h($s['nom']) . '">'
				. $logo . '<span class="evs-rb-tx"><span class="evs-rb-nm">' . $h($s['nom']) . '</span><span class="evs-rb-dt">' . $h($detail) . '</span></span>'
				. ($badge !== '' ? '<span class="evs-rb-bd">' . $h($badge) . '</span>' : '')
				. ($risque ? '<span class="evs-rb-alerte" role="button" tabindex="0" data-evs-rb-alerte="1" aria-label="' . $h(__('Flux à risque', __FILE__)) . '">⚠<span class="evs-rb-bulle" role="tooltip">' . $bulle . '</span></span>' : '')
				. '<span class="evs-rb-eq">' . $h(__('En cours', __FILE__)) . '</span>'
				// Pas d'étoile pour Radio Paradise, Hotmix et BBC (favori null)
				. ($s['favori'] === null ? '' : '<span class="evs-rb-fav" role="button" tabindex="0" data-evs-rb-fav="' . (!empty($s['favori']) ? '1' : '0') . '" aria-pressed="' . (!empty($s['favori']) ? 'true' : 'false') . '" title="' . $h(__('Favori du lecteur', __FILE__)) . '">' . (!empty($s['favori']) ? '★' : '☆') . '</span>')
				. '</div>';
		}
		return $html;
	}

	/** Explication d'un flux à risque (infobulle de la fenêtre Radios et aide de l'option), en HTML échappé */
	public static function texteRadioRisque() {
		$h = function ($texte) {
			return htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8');
		};
		return $h(__('Flux HLS (m3u8), comme France Info. Sur le DMP-A10 (firmware 1.6.15), sa lecture peut bloquer le lecteur : le son continue, mais il ne donne plus son état, et la tuile affiche « Le lecteur ne donne plus son état ».', __FILE__))
			. '<br><b>' . $h(__('Pour débloquer', __FILE__)) . '</b> : ' . $h(__('lancer une autre source (Stop ou un autre flux). En dernier recours, si le plugin ne répond toujours pas, bouton Redémarrer de la tuile.', __FILE__));
	}

	/*     * ********************Podcasts******************** */

	/** Délai d'un appel du lecteur pour les podcasts (il interroge l'annuaire Apple sur Internet), en secondes */
	const DELAI_PODCASTS = 8.0;
	/** Durée de garde du Top des podcasts et du flux d'un podcast, en secondes ; podcasts gardés en mémoire (clés) */
	const DUREE_TOP_PODCASTS = 3600;
	const DUREE_FLUX_PODCAST = 900;
	const PODCASTS_MAX = 800;
	/** Podcasts par lot de la liste (un premier lot rapide, la suite à la demande) */
	const PODCASTS_PAGE = 20;
	/** Miniature d'un podcast sans pochette */
	const MINIATURE_PODCAST = 'podcast-miniature.svg';

	/**
	 * Mémoire des podcasts, dans des clés de cache Jeedom propres à l'équipement et non dans son cache d'attributs
	 * (setCache) : le démon réécrit celui-ci à chaque relevé et effaçait les podcasts mémorisés pendant ce temps.
	 */
	private function cachePodcasts($nom, $defaut = array()) {
		return cache::byKey('eversolo::podcasts::' . intval($this->getId()) . '::' . $nom)->getValue($defaut);
	}

	/** Écrit une mémoire des podcasts (voir cachePodcasts) */
	private function ecrireCachePodcasts($nom, $valeur) {
		cache::set('eversolo::podcasts::' . intval($this->getId()) . '::' . $nom, $valeur);
	}

	/** Le lecteur propose-t-il des podcasts ? (service intégré « podcastsdk », ou Spreaker, d'après le cache des plateformes) */
	public function podcastsDisponibles() {
		foreach ($this->plateformesAffichees() as $liste) {
			foreach (is_array($liste) ? $liste : array() as $p) {
				if (is_array($p) && isset($p['tag']) && in_array($p['tag'], array('podcastsdk', 'spreakersdk'), true) && !empty($p['configure'])) {
					return true;
				}
			}
		}
		return false;
	}

	/** Podcasts connus de cet équipement : clé => adresse du flux, identifiant Apple, titre, auteur, résumé, pochette (jamais envoyés au navigateur) */
	private function memoriserPodcasts(array $podcasts) {
		$connus = $this->cachePodcasts('podcastsCles', array());
		$connus = is_array($connus) ? $connus : array();
		foreach ($podcasts as $p) {
			$ancien = isset($connus[$p['cle']]) && is_array($connus[$p['cle']]) ? $connus[$p['cle']] : array();
			unset($connus[$p['cle']]);
			$connus[$p['cle']] = array(
				'feed' => $p['feed'] !== '' ? $p['feed'] : (isset($ancien['feed']) ? $ancien['feed'] : ''),
				'idApple' => $p['idApple'], 'titre' => $p['titre'], 'auteur' => $p['auteur'], 'description' => $p['description'],
				'pochette' => $p['pochette'] !== '' ? $p['pochette'] : (isset($ancien['pochette']) ? $ancien['pochette'] : ''),
			);
		}
		if (count($connus) > self::PODCASTS_MAX) {
			$connus = array_slice($connus, -self::PODCASTS_MAX, null, true);
		}
		$this->ecrireCachePodcasts('podcastsCles', $connus);
	}

	/** Podcast connu (clé reçue du navigateur : jamais une adresse) ; sinon exception */
	private function podcastConnu($cle) {
		$connus = $this->cachePodcasts('podcastsCles', array());
		if (!eversoloPodcast::cleValide($cle) || !is_array($connus) || !isset($connus[$cle]) || !is_array($connus[$cle])) {
			throw new Exception(__('Podcast introuvable : rouvrez la fenêtre Podcasts', __FILE__));
		}
		return $connus[$cle];
	}

	/** Image d'un podcast (pochette lue sur Internet par Jeedom, voir l'action imagePodcast) : adresse de sa pochette ou '' */
	public function podcastPochette($cle) {
		$p = $this->podcastConnu($cle);
		return (string) $p['pochette'];
	}

	/**
	 * Le firmware propose-t-il le choix du moteur de recherche (Apple, Fyyd) ? Détecté par un essai de getSearchApplePodcasts
	 * (refusé par un ancien firmware), gardé un jour si oui, dix minutes si non ; aucune version de firmware n'est supposée.
	 */
	public function podcastsMoteurs() {
		$etat = $this->cachePodcasts('podcastsMoteurs', array());
		if (is_array($etat) && isset($etat['date'], $etat['ok']) && time() - intval($etat['date']) < (!empty($etat['ok']) ? 86400 : 600)) {
			return !empty($etat['ok']);
		}
		try {
			$this->getApi(6.0)->chercherPodcasts('ab', 'apple');
			$ok = true;
		} catch (Exception $e) {
			$ok = false;
		}
		$this->ecrireCachePodcasts('podcastsMoteurs', array('date' => time(), 'ok' => $ok));
		log::add('eversolo', 'debug', $this->getHumanName() . ' podcasts : choix du moteur de recherche ' . ($ok ? 'disponible' : 'absent (ancien firmware)'));
		return $ok;
	}

	/** Informations déjà lues d'un podcast (langue, genre) : clé => array(langue, genre) */
	private function podcastsInfos() {
		$infos = $this->cachePodcasts('podcastsInfos', array());
		return is_array($infos) ? $infos : array();
	}

	/**
	 * Liste de la fenêtre Podcasts. top : 200 podcasts du pays du lecteur (gardés une heure) ; recherche : mot cherché ;
	 * abonnements, recents, historique : listes du lecteur. La langue et le genre déjà connus sont ajoutés (voir podcastsDetails).
	 * @return array podcasts (cle, titre, auteur, description, abonne, date, langue, genre), mode
	 */
	public function podcastsListe($mode, $texte = '', $debut = 0, $nombre = self::PODCASTS_PAGE, $moteur = 'standard') {
		if (!in_array($mode, eversoloPodcast::MODES, true)) {
			throw new Exception(__('Liste de podcasts inconnue', __FILE__));
		}
		$texte = trim(mb_substr((string) $texte, 0, 60));
		try {
			// Le moteur Fyyd est lent (relevé : plusieurs secondes) ; un moteur absent du firmware retombe sur le moteur standard
			$moteur = ($moteur !== 'standard' && isset(eversoloApi::MOTEURS_PODCASTS[$moteur]) && $this->podcastsMoteurs()) ? $moteur : 'standard';
			$api = $this->getApi($moteur == 'fyyd' ? 25.0 : self::DELAI_PODCASTS);
			if ($mode == 'top') {
				$cache = $this->cachePodcasts('podcastsTop', array());
				if (is_array($cache) && isset($cache['date'], $cache['brut']) && !empty($cache['brut']['data']) && time() - intval($cache['date']) < self::DUREE_TOP_PODCASTS) {
					$brut = $cache['brut'];
				} else {
					$brut = $api->getPodcastsTop();
					$this->ecrireCachePodcasts('podcastsTop', array('date' => time(), 'brut' => $brut));
				}
			} elseif ($mode == 'recherche') {
				if (mb_strlen($texte) < 2) {
					return array('podcasts' => array(), 'mode' => $mode, 'suite' => false, 'debutSuivant' => 0, 'total' => 0);
				}
				$brut = $api->chercherPodcasts($texte, $moteur);
			} elseif ($mode == 'abonnements') {
				$brut = $api->getPodcastsAbonnes();
			} elseif ($mode == 'recents') {
				$brut = $api->getPodcastsRecents();
			} else {
				$brut = $api->getPodcastsHistorique();
			}
		} catch (Exception $e) {
			throw new Exception(__('Le lecteur ne répond pas pour les podcasts', __FILE__) . ' (' . $e->getMessage() . ')');
		}
		$podcasts = eversoloPodcast::normaliserListe($brut);
		// Trace de diagnostic (aucune adresse) : mode, éléments reçus du lecteur, éléments gardés
		log::add('eversolo', 'debug', $this->getHumanName() . ' podcasts ' . $mode . ' : ' . (is_array($brut) && isset($brut['data']) && is_array($brut['data']) ? count($brut['data']) : 0) . ' reçus, ' . count($podcasts) . ' gardés');
		// Liste découpée en lots (comme les radios) : seul le lot demandé est mémorisé et envoyé
		$total = count($podcasts);
		$debut = max(0, intval($debut));
		$nombre = max(1, min(60, intval($nombre)));
		$podcasts = array_slice($podcasts, $debut, $nombre);
		$this->memoriserPodcasts($podcasts);
		$infos = $this->podcastsInfos();
		foreach ($podcasts as $i => $p) {
			$podcasts[$i]['langue'] = isset($infos[$p['cle']]['langue']) ? (string) $infos[$p['cle']]['langue'] : null;
			$podcasts[$i]['genre'] = isset($infos[$p['cle']]['genre']) ? (string) $infos[$p['cle']]['genre'] : '';
		}
		return array('podcasts' => $podcasts, 'mode' => $mode, 'suite' => ($debut + $nombre) < $total, 'debutSuivant' => $debut + $nombre, 'total' => $total);
	}

	/**
	 * Complète quelques podcasts en arrière-plan (4 au plus par appel, 9 secondes au plus) : genre et adresse du flux d'un
	 * podcast du Top (fiche du lecteur), puis langue lue dans les premiers octets du flux RSS. Une langue illisible vaut '?'
	 * (on ne réessaie pas). Résultat : clé => array(langue, genre).
	 */
	public function podcastsDetails(array $cles) {
		$debut = microtime(true);
		$connus = $this->cachePodcasts('podcastsCles', array());
		$connus = is_array($connus) ? $connus : array();
		$infos = $this->podcastsInfos();
		$sortie = array();
		// Entrées modifiées par cet appel : relues puis fusionnées à l'écriture (un autre appel du navigateur, par exemple une
		// recherche, a pu en ajouter pendant ce temps : on ne remet pas à la main l'ancienne liste entière)
		$majCles = array();
		$majInfos = array();
		$api = null;
		foreach (array_slice($cles, 0, 4) as $cle) {
			if (microtime(true) - $debut > 9 || !eversoloPodcast::cleValide($cle) || !isset($connus[$cle])) {
				continue;
			}
			$p = $connus[$cle];
			$fiche = isset($infos[$cle]) && is_array($infos[$cle]) ? $infos[$cle] : array();
			try {
				if ($p['feed'] === '' && $p['idApple'] !== '') {
					$api = ($api === null) ? $this->getApi(self::DELAI_PODCASTS) : $api;
					$f = eversoloPodcast::normaliserFiche($api->getPodcastFiche($p['idApple']));
					if ($f !== null) {
						$p['feed'] = $f['feed'];
						$p['pochette'] = $p['pochette'] !== '' ? $p['pochette'] : $f['pochette'];
						$fiche['genre'] = $f['genre'];
					}
					$connus[$cle] = $p;
					$majCles[$cle] = $p;
				}
				if (!isset($fiche['langue'])) {
					$fiche['langue'] = $p['feed'] !== '' ? eversoloPodcast::langueDuFlux($p['feed']) : '?';
					if ($fiche['langue'] === '') {
						$fiche['langue'] = '?';
					}
				}
			} catch (Exception $e) {
				log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('détails d\'un podcast illisibles', __FILE__) . ' : ' . $e->getMessage());
				$fiche['langue'] = '?';
			}
			if (!isset($fiche['genre'])) {
				$fiche['genre'] = '';
			}
			$infos[$cle] = $fiche;
			$majInfos[$cle] = $fiche;
			$sortie[$cle] = array('langue' => $fiche['langue'] === '?' ? '' : $fiche['langue'], 'genre' => $fiche['genre']);
		}
		$frais = $this->cachePodcasts('podcastsCles', array());
		$frais = is_array($frais) ? $frais : array();
		foreach ($majCles as $cle => $p) {
			$frais[$cle] = $p;
		}
		if (count($majCles) > 0) {
			$this->ecrireCachePodcasts('podcastsCles', $frais);
		}
		$fraisInfos = $this->podcastsInfos();
		foreach ($majInfos as $cle => $fiche) {
			$fraisInfos[$cle] = $fiche;
		}
		if (count($fraisInfos) > self::PODCASTS_MAX) {
			$fraisInfos = array_slice($fraisInfos, -self::PODCASTS_MAX, null, true);
		}
		$this->ecrireCachePodcasts('podcastsInfos', $fraisInfos);
		return $sortie;
	}

	/** Flux d'un podcast (analysé), gardé 15 minutes ; trois podcasts au plus en mémoire */
	private function podcastFlux($cle) {
		$p = $this->podcastConnu($cle);
		if ($p['feed'] === '' && $p['idApple'] !== '') {
			$f = eversoloPodcast::normaliserFiche($this->getApi(self::DELAI_PODCASTS)->getPodcastFiche($p['idApple']));
			// Trace de diagnostic (aucune adresse) : le lecteur a-t-il donné une fiche et un flux ?
			log::add('eversolo', 'debug', $this->getHumanName() . ' podcast « ' . $p['titre'] . ' » : fiche ' . ($f === null ? 'absente' : ($f['feed'] === '' ? 'sans flux valide' : 'avec flux')));
			if ($f !== null) {
				$p['feed'] = $f['feed'];
				$connus = $this->cachePodcasts('podcastsCles', array());
				$connus[$cle]['feed'] = $f['feed'];
				$this->ecrireCachePodcasts('podcastsCles', $connus);
			}
		}
		// Certaines fiches Apple n'ont pas d'adresse de flux (podcasts de grands éditeurs) : on cherche le même titre avec le moteur
		// de recherche du lecteur, qui donne l'adresse du flux ; seul un titre identique est retenu
		if ($p['feed'] === '' && $p['titre'] !== '') {
			try {
				$trouves = eversoloPodcast::normaliserListe($this->getApi(self::DELAI_PODCASTS)->chercherPodcasts(mb_substr($p['titre'], 0, 60)));
				foreach ($trouves as $t) {
					if ($t['feed'] !== '' && mb_strtolower(trim($t['titre'])) === mb_strtolower(trim($p['titre']))) {
						$p['feed'] = $t['feed'];
						$connus = $this->cachePodcasts('podcastsCles', array());
						if (isset($connus[$cle])) {
							$connus[$cle]['feed'] = $t['feed'];
							$this->ecrireCachePodcasts('podcastsCles', $connus);
						}
						log::add('eversolo', 'debug', $this->getHumanName() . ' podcast « ' . $p['titre'] . ' » : flux trouvé par la recherche');
						break;
					}
				}
			} catch (Exception $e) {
				log::add('eversolo', 'debug', $this->getHumanName() . ' podcast « ' . $p['titre'] . ' » : recherche du flux impossible (' . $e->getMessage() . ')');
			}
		}
		if ($p['feed'] === '') {
			log::add('eversolo', 'debug', $this->getHumanName() . ' podcast « ' . $p['titre'] . ' » : aucune adresse de flux (identifiant ' . ($p['idApple'] !== '' ? 'présent' : 'absent') . ')');
			throw new Exception(__('Ce podcast n\'a pas d\'adresse de flux connue', __FILE__));
		}
		$flux = $this->cachePodcasts('podcastsFlux', array());
		$flux = is_array($flux) ? $flux : array();
		if (isset($flux[$cle]) && time() - intval($flux[$cle]['date']) < self::DUREE_FLUX_PODCAST) {
			return array($p, $flux[$cle]['flux']);
		}
		try {
			$lu = eversoloPodcast::lireFlux($p['feed']);
		} catch (Exception $e) {
			throw new Exception(__('Le flux de ce podcast ne répond pas', __FILE__) . ' (' . $e->getMessage() . ')');
		}
		unset($flux[$cle]);
		$flux[$cle] = array('date' => time(), 'flux' => $lu);
		$this->ecrireCachePodcasts('podcastsFlux', array_slice($flux, -3, null, true));
		return array($p, $lu);
	}

	/**
	 * Fiche d'un podcast et une page de ses épisodes (lus dans le flux RSS) : titre, auteur, genre, langue, abonnement du
	 * lecteur, épisodes (rang, titre, date, durée, en cours). Les adresses du flux et des fichiers audio ne sortent pas.
	 */
	public function podcastFiche($cle, $debut = 0, $nombre = eversoloPodcast::PAGE_EPISODES) {
		list($p, $flux) = $this->podcastFlux($cle);
		$abonne = false;
		try {
			$abonne = $this->getApi(self::DELAI_PODCASTS)->podcastAbonne($p['feed']);
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('abonnement du podcast illisible', __FILE__) . ' : ' . $e->getMessage());
		}
		$infos = $this->podcastsInfos();
		$debut = max(0, intval($debut));
		$nombre = max(1, min(60, intval($nombre)));
		$enCours = mb_strtolower(trim($this->valeurInfo('titre')));
		$episodes = array();
		foreach (array_slice($flux['episodes'], $debut, $nombre, true) as $rang => $e) {
			$episodes[] = array('index' => $rang, 'titre' => $e['titre'], 'date' => eversoloPodcast::dateTexte($e['date']), 'duree' => eversoloPodcast::dureeTexte($e['duree']),
				'enCours' => $enCours !== '' && mb_strtolower($e['titre']) === $enCours);
		}
		$langue = isset($infos[$cle]['langue']) && $infos[$cle]['langue'] !== '?' ? (string) $infos[$cle]['langue'] : $flux['langue'];
		return array(
			'cle' => $cle, 'titre' => $p['titre'] !== '' ? $p['titre'] : $flux['titre'], 'auteur' => $p['auteur'],
			'description' => $p['description'] !== '' ? $p['description'] : $flux['description'],
			'genre' => isset($infos[$cle]['genre']) ? (string) $infos[$cle]['genre'] : '', 'langue' => $langue,
			'total' => count($flux['episodes']), 'abonne' => $abonne, 'episodes' => $episodes,
			'suite' => ($debut + $nombre) < count($flux['episodes']), 'debutSuivant' => $debut + $nombre,
		);
	}

	/** Lance un épisode d'un podcast puis relève l'état du lecteur */
	public function podcastJouer($cle, $index) {
		list($p, $flux) = $this->podcastFlux($cle);
		$index = intval($index);
		if (!isset($flux['episodes'][$index])) {
			throw new Exception(__('Épisode introuvable : rouvrez le podcast', __FILE__));
		}
		$avant = $this->titreAffiche();
		$this->getApi(10.0)->lancerEpisodePodcast($p['feed'], $flux['episodes'][$index]['audio']);
		$this->releverLancement($avant);
	}

	/** S'abonne à un podcast (ou s'en désabonne) sur le lecteur */
	public function podcastAbonner($cle, $abonner) {
		$this->exigerListes();
		$p = $this->podcastConnu($cle);
		if ($p['feed'] === '') {
			list($p, ) = $this->podcastFlux($cle);
		}
		$this->getApi(self::DELAI_PODCASTS)->podcastAbonner($p['feed'], (bool) $abonner, $p['titre'], $p['description'], $p['pochette']);
	}

	/**
	 * Spreaker dans la fenêtre Podcasts : catégories, émissions d'une catégorie, recherche, ou émissions déjà écoutées (historique du lecteur).
	 * Chaque émission est ensuite un podcast comme un autre : fiche, épisodes (flux RSS), lecture et abonnement par le lecteur.
	 * @param int $curseur 0, puis « debutSuivant » de la page précédente ; @return array categories, podcasts, suite, debutSuivant, total
	 */
	public function spreakerListe($mode, $texte = '', $categorie = 0, $curseur = 0) {
		$vide = array('categories' => array(), 'podcasts' => array(), 'suite' => false, 'debutSuivant' => 0, 'total' => 0);
		try {
			if ($mode === 'categories' && intval($categorie) <= 0) {
				$vide['categories'] = eversoloCatalogue::spreakerCategories();
				return $vide;
			}
			if ($mode === 'historique') {
				$podcasts = array_values(array_filter(eversoloPodcast::normaliserListe($this->getApi(self::DELAI_PODCASTS)->getPodcastsHistorique()), function ($p) {
					return eversoloCatalogue::fluxSpreaker($p['feed']);
				}));
				$page = array('podcasts' => $podcasts, 'suivant' => 0);
			} elseif ($mode === 'categories' || $mode === 'recherche') {
				$texte = eversoloCatalogue::texteRecherche($texte);
				if ($mode === 'recherche' && $texte === '') {
					return $vide;
				}
				$page = eversoloCatalogue::spreakerEmissions($mode === 'categories' ? intval($categorie) : 0, $texte, $curseur);
			} else {
				throw new Exception('liste inconnue');
			}
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' Spreaker ' . preg_replace('/[^a-z]/', '', (string) $mode) . ' : ' . $e->getMessage());
			throw new Exception(__('Spreaker ne répond pas', __FILE__) . ' (' . $e->getMessage() . ')');
		}
		// Étoile : abonnements du lecteur (s'il ne répond pas, les étoiles restent vides)
		try {
			$abonnes = count($page['podcasts']) > 0 ? array_column(eversoloPodcast::normaliserListe($this->getApi()->getPodcastsAbonnes()), 'cle') : array();
		} catch (Exception $e) {
			$abonnes = array();
		}
		foreach ($page['podcasts'] as $i => $p) {
			$page['podcasts'][$i]['abonne'] = in_array($p['cle'], $abonnes, true);
			// Ni langue ni genre dans ces listes : aucune lecture en arrière-plan
			$page['podcasts'][$i]['langue'] = '';
			$page['podcasts'][$i]['genre'] = '';
		}
		$this->memoriserPodcasts($page['podcasts']);
		return array('categories' => array(), 'podcasts' => $page['podcasts'], 'suite' => $page['suivant'] > 0, 'debutSuivant' => $page['suivant'], 'total' => count($page['podcasts']));
	}

	/*     * ********************Apple Music : recherche******************** */

	/** Éléments par lot de la recherche Apple Music */
	const APPLE_PAGE = 20;

	/** Boutique Apple utilisée pour la recherche, d'après la langue de Jeedom ; @return string pays en deux lettres */
	private function applePays() {
		return eversoloCatalogue::pays(config::byKey('language', 'core', 'fr_FR'));
	}

	/** Exécute une lecture du catalogue d'Apple ; @param callable $lire ; @throws Exception message clair, détail dans le journal */
	private function lireApple($lire) {
		try {
			return $lire();
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' Apple Music : ' . $e->getMessage());
			throw new Exception(__('La recherche Apple ne répond pas', __FILE__) . ' (' . $e->getMessage() . ')');
		}
	}

	/**
	 * Recherche Apple Music (artistes, albums ou titres), ou albums d'un artiste ($idArtiste > 0), par lots.
	 * @return array html, suite, debutSuivant, total
	 */
	public function appleListe($mode, $texte, $idArtiste = 0, $debut = 0) {
		if ($mode === 'playlists') {
			return $this->playlistsListe('applemusic', $texte, $debut);
		}
		$texte = eversoloCatalogue::texteRecherche($texte);
		$mode = intval($idArtiste) > 0 ? 'albums' : (string) $mode;
		if (intval($idArtiste) <= 0 && $texte === '') {
			return array('html' => '', 'suite' => false, 'debutSuivant' => 0, 'total' => 0);
		}
		$liste = $this->lireApple(function () use ($mode, $texte, $idArtiste) {
			return intval($idArtiste) > 0 ? eversoloCatalogue::appleAlbumsArtiste($idArtiste, $this->applePays()) : eversoloCatalogue::appleChercher($mode, $texte, $this->applePays());
		});
		$debut = max(0, intval($debut));
		$fin = $debut + self::APPLE_PAGE;
		return array('html' => $this->lignesCatalogue(array_slice($liste, $debut, self::APPLE_PAGE), $mode, 'applemusic'), 'suite' => $fin < count($liste), 'debutSuivant' => $fin, 'total' => count($liste));
	}

	/** Album Apple Music et ses titres ; @return array id, titre, detail, image, html (lignes des titres), total ; @throws Exception album introuvable */
	public function appleAlbum($idAlbum) {
		$r = $this->lireApple(function () use ($idAlbum) { return eversoloCatalogue::appleAlbum($idAlbum, $this->applePays()); });
		if ($r['album'] === null || count($r['titres']) === 0) {
			throw new Exception(__('Cet album n\'est pas disponible sur Apple Music.', __FILE__));
		}
		$a = $r['album'];
		return array('id' => $a['id'], 'titre' => $a['titre'], 'detail' => implode(' · ', array_filter(array($a['artiste'], $a['annee'], count($r['titres']) . ' ' . (count($r['titres']) > 1 ? __('titres', __FILE__) : __('titre', __FILE__))))),
			'image' => $a['pochette'] !== '' ? self::urlImageRelais($a['pochette']) : '', 'html' => $this->lignesCatalogue($r['titres'], 'album', 'applemusic'), 'total' => count($r['titres']));
	}

	/** Titre d'un album, relu dans le catalogue d'Apple à partir de ses identifiants ($idTitre 0 : premier titre) ; @return array ; @throws Exception titre absent */
	private function titreApple($idAlbum, $idTitre) {
		$r = $this->lireApple(function () use ($idAlbum) { return eversoloCatalogue::appleAlbum($idAlbum, $this->applePays()); });
		foreach ($r['titres'] as $t) {
			if (intval($idTitre) <= 0 || $t['id'] === intval($idTitre)) {
				return $t;
			}
		}
		throw new Exception(__('Ce titre n\'est pas disponible sur Apple Music.', __FILE__));
	}

	/** Lance un album Apple Music sur le lecteur, à partir d'un titre (0 : le premier), puis relève l'état du lecteur */
	public function appleJouer($idAlbum, $idTitre = 0) {
		$titre = $this->titreApple($idAlbum, $idTitre);
		$avant = $this->titreAffiche();
		try {
			$this->getApi(10.0)->jouerCommande(eversoloApi::commandeApple($titre));
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' Apple Music : ' . __('lecture refusée', __FILE__) . ' : ' . $e->getMessage());
			throw new Exception(__('Le lecteur a refusé de lancer ce titre', __FILE__));
		}
		$this->releverLancement($avant);
	}

	/*     * ********************Cœur et « + » des titres trouvés******************** */

	/** Le numéro d'un titre dans la recherche est-il celui du service ? Vrai pour Apple Music et Deezer, faux pour Qobuz, TIDAL et HIGHRESAUDIO (catalogue de Deezer) ; @return bool */
	private static function numeroDuService($service) {
		return $service === 'applemusic' || (eversoloRecherche::SERVICES[$service]['site'] ?? null) === '';
	}

	/** Titre d'une recherche au format de la liste des favoris ; @param string $service clé de eversoloFavoris::SERVICES ; array $e élément du catalogue (id, idAlbum, titre, artiste, album, duree en ms, pochette) ; @return array */
	private static function titreCatalogue($service, array $e) {
		$propre = self::numeroDuService($service);
		$numero = $propre ? (string) $e['id'] : (self::numerosTitres($service)[$e['id']] ?? eversoloFavoris::PROVISOIRE . $e['id']);
		return array('service' => $service, 'id' => $numero, 'titre' => $e['titre'], 'artiste' => $e['artiste'], 'album' => $e['album'],
			'duree' => intdiv(intval($e['duree']), 1000), 'pochette' => $e['pochette']) + ($propre ? array() : array('catalogue' => array((string) $e['idAlbum'], (string) $e['id'])));
	}

	/** Titre d'une recherche relu dans le catalogue du service, le navigateur n'en donnant que les numéros ; @return array élément du catalogue ; @throws Exception titre absent */
	private function titreTrouve($service, $idAlbum, $idTitre) {
		if ($service === 'applemusic') {
			if (intval($idTitre) <= 0) {
				throw new Exception(__('Ce titre n\'est pas disponible sur Apple Music.', __FILE__));
			}
			return $this->titreApple(intval($idAlbum), intval($idTitre));
		}
		foreach ($this->lireRecherche(self::nomCatalogue($service), function () use ($idAlbum) { return eversoloRecherche::album($idAlbum); })['titres'] as $t) {
			if ((string) $t['id'] === (string) $idTitre) {
				return $t;
			}
		}
		throw new Exception(__('Titre introuvable', __FILE__));
	}

	/**
	 * Cœur d'une ligne de recherche : garde ce titre dans les favoris du plugin, sans le lancer ; rien ne change sur le lecteur. Le retrait passe par retirerFavori().
	 * @param string $service clé de eversoloFavoris::SERVICES ; string $idAlbum ('' pour SoundCloud) ; string $idTitre numéro du catalogue, ou clé d'un élément SoundCloud déjà reconnu ;
	 * « file » : titre de « À suivre », $idAlbum son rang et $idTitre son repère (repereFile) ; un fichier de la bibliothèque va alors dans les favoris du lecteur
	 * @return array cle (du favori), total (nombre de favoris) ; @throws Exception titre absent, liste pleine ou écriture impossible
	 */
	public function favoriChercher($service, $idAlbum, $idTitre) {
		if ($service === 'file') {
			$titre = $this->titreFile(intval($idAlbum), $idTitre);
			$service = $titre['service'];
			if ($service === self::BIBLIOTHEQUE) {
				$this->exigerListes();
				$this->getApi()->favoriBibliotheque($titre['id'], true);
				log::add('eversolo', 'info', $this->getHumanName() . ' ' . __('titre ajouté aux favoris', __FILE__) . ' (' . $service . ')');
				return array('cle' => $service . ':' . $titre['id'], 'total' => $this->ajusterFavoris(1));
			}
		} elseif ($service === 'soundcloud') {
			$m = $this->memoireLiens();
			$e = $m['reconnus'][$idTitre] ?? ($m['derniers'][$idTitre] ?? null);
			if (!is_array($e) || $e['genre'] !== 'titre') {
				throw new Exception(__('Lien oublié : relancez la recherche, ou collez-le de nouveau', __FILE__));
			}
			$titre = array('service' => 'soundcloud', 'id' => (string) $e['id'], 'titre' => $e['titre'], 'artiste' => $e['auteur'], 'album' => '', 'duree' => 0, 'pochette' => $e['pochette']);
		} else {
			$titre = self::titreCatalogue($service, $this->titreTrouve($service, $idAlbum, $idTitre));
		}
		$id = intval($this->getId());
		$cle = eversoloFavoris::dansReperes(eversoloFavoris::reperes(eversoloFavoris::lire($id)['titres'], $service), $titre);
		$nouveau = $cle === '';
		if ($nouveau) {
			$cle = eversoloFavoris::cle($service, $titre['id']);
			$this->garderFavorisStreaming(eversoloFavoris::ajouter($id, $titre)['titres']);
			log::add('eversolo', 'info', $this->getHumanName() . ' ' . __('titre ajouté aux favoris', __FILE__) . ' (' . $service . ')');
		}
		return array('cle' => $cle, 'total' => $this->ajusterFavoris($nouveau ? 1 : 0));
	}

	/** Numéros de titres trouvés chez un service dont la recherche ne les donne pas (Qobuz, TIDAL, HIGHRESAUDIO) ; @return array numéro du catalogue => numéro chez le service */
	private static function numerosTitres($service) {
		$connus = cache::byKey('eversolo::titres::' . $service)->getValue(array());
		return is_array($connus) ? $connus : array();
	}

	/** Numéros de titres gardés au plus par service */
	const TITRES_RETENUS = 1000;

	/**
	 * Numéro d'un titre chez un service dont la recherche ne le donne pas : gardé, sinon lu sur le lecteur avec ceux de tout l'album (eversoloApi::titresAlbum), sans rien lancer.
	 * @param array $connu dernier titre gardé du service ; array $t titre du catalogue ; @return string ; @throws Exception message clair (album ou titre absent du service, refus du lecteur)
	 */
	private function numeroTitre($service, array $connu, array $t) {
		// Un seul album à la fois : une seule playlist provisoire
		$verrou = @fopen(jeedom::getTmpFolder(__CLASS__) . '/numeros_' . intval($this->getId()) . '.lock', 'c');
		if ($verrou !== false) {
			flock($verrou, LOCK_EX);
		}
		try {
			$trouves = self::numerosTitres($service);
			if (isset($trouves[$t['id']])) {
				return (string) $trouves[$t['id']];
			}
			$nom = self::nomCatalogue($service);
			$r = $this->lireRecherche($nom, function () use ($t) { return eversoloRecherche::album($t['idAlbum']); });
			$probleme = '';
			$numeros = $this->numerosService($service, $r['album'], $probleme);
			if (count($numeros) === 0) {
				throw new Exception(($probleme !== '' ? __($probleme, __FILE__) : sprintf(__('Album introuvable sur %s', __FILE__), $nom)) . '. ' . __('Rien n\'a été changé sur le lecteur.', __FILE__));
			}
			$api = $this->getApi(10.0);
			$suivre = function ($id) { $this->setCache('playlistProvisoire', intval($id)); };
			if (intval($this->getCache('playlistProvisoire', 0)) > 0) {
				// Restée d'un essai interrompu
				$api->supprimerPlaylistProvisoire($this->getCache('playlistProvisoire', 0));
				$suivre(0);
			}
			foreach ($numeros as $numero) {
				try {
					$neufs = eversoloRecherche::associerTitres($r['titres'], $api->titresAlbum($service, $connu, $numero, count($r['titres']), $suivre));
				} catch (Exception $e) {
					log::add('eversolo', 'debug', $this->getHumanName() . ' ' . $nom . ' : ' . __('album refusé par le lecteur', __FILE__) . ' (' . $numero . ') : ' . $e->getMessage());
					continue;
				}
				log::add('eversolo', 'debug', $this->getHumanName() . ' ' . $nom . ' : ' . sprintf(__('%1$s numéros de titres trouvés sur %2$s', __FILE__), count($neufs), count($r['titres'])));
				if (count($neufs) > 0) {
					cache::set('eversolo::numeros::' . $service, array_slice(array($r['album']['id'] => $numero) + self::numerosRetenus($service), 0, self::NUMEROS_RETENUS, true));
					cache::set('eversolo::titres::' . $service, array_slice($neufs + $trouves, 0, self::TITRES_RETENUS, true));
				}
				if (isset($neufs[$t['id']])) {
					return (string) $neufs[$t['id']];
				}
			}
			throw new Exception(sprintf(__('« %1$s » est introuvable dans cet album sur %2$s.', __FILE__), $t['titre'], $nom));
		} finally {
			if ($verrou !== false) {
				flock($verrou, LOCK_UN);
				fclose($verrou);
			}
		}
	}

	/**
	 * « + » d'une ligne de recherche, ou de « À suivre » (service « file », voir favoriChercher) : ajoute ce titre à une playlist de l'appareil, sans le lancer ; $nouveau : nom d'une playlist à créer d'abord. @return array playlist (ajouterPlaylist)
	 * @throws Exception service sans ajout possible, aucun titre de ce service encore joué, modification non autorisée ou refus du lecteur
	 */
	public function titreAjouter($service, $idAlbum, $idTitre, $idPlaylist, $nouveau = '') {
		$deFile = $service === 'file';
		$e = null;
		if ($deFile) {
			$this->exigerPlaylists();
			$e = $this->titreFile(intval($idAlbum), $idTitre);
			// Durée en millisecondes, comme dans les catalogues
			$e['duree'] *= 1000;
			$service = $e['service'];
		}
		if (self::motifSansAjout($service) !== '') {
			throw new Exception(self::motifSansAjout($service));
		}
		$this->exigerPlaylists();
		$e = $deFile ? $e : $this->titreTrouve($service, $idAlbum, $idTitre);
		if ($service !== 'applemusic' && $service !== self::BIBLIOTHEQUE) {
			$connu = $this->cacheStreaming()[$service] ?? array();
			if (empty($connu['adresse'])) {
				throw new Exception(self::messageServiceInconnu(self::nomCatalogue($service)));
			}
			$e = eversoloApi::titreNumero($service, $connu, $deFile || self::numeroDuService($service) ? $e['id'] : $this->numeroTitre($service, $connu, $e), $e['titre'], $e['artiste']);
		}
		return $this->ajouterPlaylist($idPlaylist, $nouveau, array('service' => $service) + $e);
	}

	/** Cœur d'une ligne de recherche ; @param callable $h échappement ; string $service, $idAlbum, $idTitre voir favoriChercher ; string $cle clé du favori, '' : pas favori ; string $motif cœur grisé, qui dit pourquoi ; @return string HTML */
	private static function coeurTitre($h, $service, $idAlbum, $idTitre, $cle, $motif = '') {
		$aide = $h($motif !== '' ? $motif : ($cle !== '' ? __('Retirer des favoris', __FILE__) : __('Ajouter aux favoris', __FILE__)));
		return '<span class="evs-rb-fav evs-am-coeur" role="button" tabindex="0" data-evs-coeur="' . $h($service) . '" data-evs-coeur-de="' . $h($idAlbum) . '" data-evs-coeur-titre="' . $h($idTitre) . '" data-evs-coeur-cle="' . $h($cle) . '"' . ($motif !== '' ? ' data-evs-am-non aria-disabled="true"' : '')
			. ' aria-pressed="' . ($cle !== '' ? 'true' : 'false') . '" title="' . $aide . '" aria-label="' . $aide . '"><i class="' . ($cle !== '' ? 'fas' : 'far') . ' fa-heart" aria-hidden="true"></i></span>';
	}

	/** Pourquoi un titre de ce service ne peut pas aller dans une playlist de l'appareil ; @param string $service clé de eversoloFavoris::SERVICES, ou BIBLIOTHEQUE ; @return string '' : l'ajout est possible */
	private static function motifSansAjout($service) {
		if ($service === 'soundcloud') {
			return __('SoundCloud : pas d\'ajout à une playlist de l\'appareil, comme dans l\'application Eversolo.', __FILE__);
		}
		return $service === 'applemusic' || $service === self::BIBLIOTHEQUE || isset(eversoloRecherche::SERVICES[$service]) ? '' : __('Ce titre ne peut pas être ajouté à une playlist de l\'appareil.', __FILE__);
	}

	/** « + » d'une ligne de recherche, au même endroit pour tous les services : grisé si l'ajout est impossible, il dit alors pourquoi ; @param callable $h échappement ; @return string HTML */
	private static function plusTitre($h, $service) {
		$motif = self::motifSansAjout($service);
		$aide = $h($motif !== '' ? $motif : __('Ajouter à une playlist de l\'appareil', __FILE__));
		return '<span class="evs-rb-fav evs-am-plus" role="button" tabindex="0" ' . ($motif !== '' ? 'data-evs-am-non aria-disabled="true"' : 'data-evs-am-ajout') . ' title="' . $aide . '" aria-label="' . $aide . '">+</span>';
	}

	/** Favoris d'un service pour les cœurs d'une recherche ; @param string $service '' : lignes sans cœur ; @return array|null (eversoloFavoris::reperes), null : pas de cœur (liste illisible, dit dans le journal) */
	private function reperesFavoris($service) {
		if (!isset(eversoloFavoris::SERVICES[$service])) {
			return null;
		}
		try {
			return eversoloFavoris::reperes(eversoloFavoris::lire(intval($this->getId()))['titres'], $service);
		} catch (Exception $e) {
			log::add('eversolo', 'warning', $this->getHumanName() . ' ' . __('favoris de streaming illisibles', __FILE__) . ' : ' . $e->getMessage());
			return null;
		}
	}
	/** « service » d'un fichier de la bibliothèque du lecteur dans « À suivre » (les autres : clés de eversoloFavoris::SERVICES) */
	const BIBLIOTHEQUE = 'bibliotheque';

	/**
	 * Morceau de « À suivre » qui peut aller dans les favoris ou dans une playlist. @param array $m ligne de eversoloApi::normaliserFileAttente
	 * @return array|null service, id (numéro chez le service ou dans la bibliothèque), titre, artiste, album, duree (s), pochette ; null : radio, podcast, service non géré ou numéro inconnu
	 */
	private static function titreDeFile(array $m) {
		$service = $m['idBiblio'] > 0 ? self::BIBLIOTHEQUE : eversoloFavoris::service('', $m['source']);
		if ($service === '' || $m['numero'] === '' || trim($m['titre']) === '' || (in_array($service, eversoloApi::SERVICES_AIRABLE, true) && !eversoloApi::numeroServiceValide($service, 'titre', $m['numero']))) {
			return null;
		}
		return array('service' => $service, 'id' => $m['numero'], 'titre' => $m['titre'], 'artiste' => $m['artiste'], 'album' => $m['album'], 'duree' => $m['duree'], 'pochette' => $m['pochette']);
	}

	/** Repère d'un titre de « À suivre », donné au navigateur pour vérifier ensuite que c'est toujours lui à ce rang ; @param array $t (titreDeFile) ; @return string 16 caractères */
	private static function repereFile(array $t) {
		return substr(sha1($t['service'] . '|' . $t['id'] . '|' . $t['titre']), 0, 16);
	}

	/**
	 * Titre de « À suivre » relu dans la file du lecteur, d'abord à son rang, puis autour si la file a bougé. @param int $rang ; string $repere (repereFile)
	 * @return array (titreDeFile) ; @throws Exception titre sorti de la file, ou lecteur injoignable
	 */
	private function titreFile($rang, $repere) {
		$api = $this->getApi();
		$rang = max(0, intval($rang));
		$autour = max(0, $rang - intdiv(eversoloApi::PAGE_FILE, 2));
		foreach (array(array(1, $rang), array(eversoloApi::PAGE_FILE, $autour)) as $page) {
			foreach (eversoloApi::normaliserFileAttente($api->getFileAttente($page[0], $page[1]), '', $page[0], -1, $page[1]) as $m) {
				$t = self::titreDeFile($m);
				if ($t !== null && self::repereFile($t) === (string) $repere) {
					return $t;
				}
			}
		}
		throw new Exception(__('La file de lecture a changé : fermez puis rouvrez « À suivre ».', __FILE__));
	}

	/**
	 * Cœurs et « + » des lignes de « À suivre ». @param array $titres (pageFileAttente)
	 * @return array rang de la ligne => array(repere, html) ; une ligne sans favori possible (radio, podcast…) n'y est pas ; vide sans droit d'exécution
	 */
	private function boutonsFile(array $titres) {
		$boutons = array();
		$biblio = null;
		$reperes = array();
		$h = function ($texte) { return htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8'); };
		$listes = $this->playlistsModifiables();
		foreach ($this->hasRight('x') ? array_values($titres) : array() as $n => $m) {
			$t = self::titreDeFile($m);
			if ($t === null) {
				continue;
			}
			$service = $t['service'];
			$repere = self::repereFile($t);
			if ($service === self::BIBLIOTHEQUE) {
				$biblio = $biblio === null ? $this->favorisFichiers() : $biblio;
				$favori = isset($biblio['ids'][$t['id']]) || (!$biblio['complet'] && $m['favori']);
				$coeur = self::coeurTitre($h, 'file', $m['index'], $repere, $favori ? $service . ':' . $t['id'] : '', $listes ? '' : self::texteLectureSeule());
			} else {
				$reperes[$service] = array_key_exists($service, $reperes) ? $reperes[$service] : $this->reperesFavoris($service);
				$coeur = $reperes[$service] === null ? '' : self::coeurTitre($h, 'file', $m['index'], $repere, eversoloFavoris::dansReperes($reperes[$service], $t));
			}
			$boutons[$n] = array('repere' => $repere, 'html' => $coeur . ($listes ? self::plusTitre($h, $service) : ''));
		}
		return $boutons;
	}

	/** Fichiers de la bibliothèque déjà en favoris sur le lecteur (100 premiers) ; @return array ids (numéro => vrai), complet (faux : liste plus longue ou illisible, l'état donné par la file compte alors aussi) */
	private function favorisFichiers() {
		try {
			$f = eversoloBiblio::favoris($this->getApi(), 'titres');
			return array('ids' => array_fill_keys(array_map('strval', array_column($f['lignes'], 'id')), true), 'complet' => count($f['lignes']) >= $f['total']);
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('favoris de la bibliothèque illisibles', __FILE__) . ' : ' . $e->getMessage());
			return array('ids' => array(), 'complet' => false);
		}
	}


	/*     * ********************SoundCloud******************** */

	/** Derniers titres et playlists lancés gardés au plus, et résultats en attente de lecture */
	const LIENS_GARDES = 20;
	const LIENS_RECONNUS = 40;

	/** Mémoire des titres SoundCloud lancés depuis leur fenêtre ; @return array derniers (lancés, du plus récent au plus ancien), reconnus (pas encore lancés) : éléments par clé */
	private function memoireLiens() {
		$m = cache::byKey('eversolo::liens::' . intval($this->getId()))->getValue(array());
		return array('derniers' => isset($m['derniers']) && is_array($m['derniers']) ? $m['derniers'] : array(), 'reconnus' => isset($m['reconnus']) && is_array($m['reconnus']) ? $m['reconnus'] : array());
	}

	/** Enregistre cette mémoire (numéros, noms et adresses d'image publics ; jamais le lien collé) */
	private function garderLiens(array $m) {
		cache::set('eversolo::liens::' . intval($this->getId()), array('derniers' => array_slice($m['derniers'], 0, self::LIENS_GARDES, true), 'reconnus' => array_slice($m['reconnus'], 0, self::LIENS_RECONNUS, true)));
	}

	/** Garde des éléments (lien reconnu ou résultats de recherche) en attente de lecture : le navigateur ne renvoie que leur clé */
	private function attendreLecture(array $elements) {
		$m = $this->memoireLiens();
		$m['reconnus'] = array_column($elements, null, 'cle') + $m['reconnus'];
		$this->garderLiens($m);
	}

	/** Éléments d'un lien SoundCloud : titre (et sa playlist à partir de lui, s'il a été ouvert depuis elle) ou playlist ; @return array */
	private function elementsSoundcloud($texte, $adresse) {
		$e = eversoloCatalogue::soundcloudLien($adresse);
		$elements = array($e);
		$adressePlaylist = $e['genre'] === 'titre' ? eversoloCatalogue::playlistDuLien($texte) : '';
		if ($adressePlaylist !== '') {
			$elements[] = array('depart' => $e['id'], 'departTitre' => $e['titre']) + eversoloCatalogue::soundcloudLien($adressePlaylist);
		}
		return $elements;
	}

	/** Message montré tant qu'aucun titre d'un service n'a été lancé une fois sur ce lecteur ; @param string $nom nom du service ; @return string */
	private static function messageServiceInconnu($nom) {
		return sprintf(__('Lancez d\'abord un titre %1$s depuis l\'application Eversolo : une seule fois suffit, Jeedom saura ensuite lancer %1$s', __FILE__), $nom);
	}

	/**
	 * Lance un titre ou une playlist SoundCloud déjà reconnu, et le place en tête des derniers lancés. @param string $cle soundcloud-genre-numéro
	 * @throws Exception message clair, détail dans le journal (mode debug), sans adresse
	 */
	public function lienJouer($cle) {
		$cle = (string) $cle;
		$m = $this->memoireLiens();
		$e = $m['reconnus'][$cle] ?? ($m['derniers'][$cle] ?? null);
		if (!is_array($e) || $e['service'] !== 'soundcloud') {
			throw new Exception(__('Lien oublié : relancez la recherche, ou collez-le de nouveau', __FILE__));
		}
		$avant = $this->titreAffiche();
		try {
			$api = $this->getApi(10.0);
			if ($e['genre'] === 'playlist') {
				$e['depart'] = $api->lancerPlaylistSoundcloud($e['id'], $e['depart'] ?? '');
			} else {
				$api->lancerTitreSoundcloud($e['id']);
			}
		} catch (Exception $x) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' SoundCloud : ' . __('lecture refusée', __FILE__) . ' : ' . $x->getMessage());
			throw new Exception($e['genre'] === 'playlist' ? __('Le lecteur n\'a pas pu lancer cette playlist', __FILE__) : __('Le lecteur a refusé de lancer ce titre', __FILE__));
		}
		$this->releverLancement($avant);
		$m['derniers'] = array($cle => $e) + $m['derniers'];
		$this->garderLiens($m);
	}

	/** Lignes HTML de la fenêtre SoundCloud (résultats, lien collé, derniers lancés), au modèle des radios et des podcasts, avec le nom de l'auteur ; @param array $elements ; @return string */
	private function lignesLiens(array $elements) {
		$h = function ($texte) { return htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8'); };
		$enCours = array('origine' => $this->valeurInfo('origine'), 'titre' => mb_strtolower(trim($this->valeurInfo('titre'))));
		$genres = array('titre' => __('Titre', __FILE__), 'playlist' => __('Playlist', __FILE__));
		$icones = array('titre' => 'fa-music', 'playlist' => 'fa-stream');
		$favoris = $this->reperesFavoris('soundcloud');
		$ajout = $this->playlistsModifiables();
		$html = '';
		foreach ($elements as $e) {
			$actif = $e['genre'] === 'titre' && $enCours['titre'] !== '' && $enCours['origine'] === 'SoundCloud' && mb_strtolower($e['titre']) === $enCours['titre'];
			$detail = implode(' · ', array_filter(array($genres[$e['genre']], $e['auteur'], !empty($e['departTitre']) ? __('à partir de', __FILE__) . ' « ' . $e['departTitre'] . ' »' : '')));
			$html .= '<div class="evs-rb-st' . ($actif ? ' evs-rb-actif' : '') . '" role="button" tabindex="0" data-evs-ln-cle="' . $h($e['cle']) . '" data-evs-sc-genre="' . $h($e['genre']) . '" title="' . $h($e['titre']) . '">'
				. '<span class="evs-rb-lg" aria-hidden="true"><i class="fas ' . $icones[$e['genre']] . '"></i>'
				. ($e['pochette'] !== '' && eversoloApi::imageExterneAutorisee($e['pochette']) ? '<img src="' . $h(self::urlImageRelais($e['pochette'], true)) . '" alt="" loading="lazy" onerror="this.remove()">' : '') . '</span>'
				. '<span class="evs-rb-tx"><span class="evs-rb-nm">' . $h($e['titre']) . '</span><span class="evs-rb-dt">' . $h($detail) . '</span></span>'
				. '<span class="evs-rb-eq">' . $h(__('En cours', __FILE__)) . '</span>' . ($favoris !== null && $e['genre'] === 'titre' ? self::coeurTitre($h, 'soundcloud', '', $e['cle'], $favoris['ids'][$e['id']] ?? '') : '')
				. ($e['genre'] !== 'titre' ? '<span class="evs-rb-fav evs-am-lire" aria-hidden="true">▶</span>' : ($ajout ? self::plusTitre($h, 'soundcloud') : '')) . '</div>';
		}
		return $html;
	}

	/**
	 * Lignes HTML du catalogue d'un service, au modèle des radios et des podcasts. @param string $mode artistes, albums, titres ou album (titres d'un album, numérotés) ; string $service clé du service, '' : bibliothèque
	 * Un titre a les mêmes gestes dans tous les services : la ligne le lance, le cœur (favoris du plugin), le « + » (playlist de l'appareil), montré seulement si « Accès aux réglages » le permet (playlistsModifiables).
	 */
	private function lignesCatalogue(array $elements, $mode, $service) {
		$h = function ($texte) { return htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8'); };
		$titres = $mode === 'titres' || $mode === 'album';
		$ajout = $titres && $this->playlistsModifiables();
		$favoris = $titres ? $this->reperesFavoris($service) : null;
		$enCours = mb_strtolower(trim($this->valeurInfo('titre')) . '|' . trim($this->valeurInfo('artiste')));
		$html = '';
		foreach ($elements as $e) {
			$actif = false;
			$boutons = '';
			$visuel = !empty($e['pochette']) ? '<img src="' . $h(self::urlImageRelais($e['pochette'], true)) . '" alt="" loading="lazy" onerror="this.remove()">' : '';
			if ($mode === 'artistes') {
				$attributs = 'data-evs-am-artiste="' . $h($e['id']) . '"';
				$detail = $e['genre'];
				$visuel = '<i class="fas fa-user"></i>' . $visuel;
			} elseif ($mode === 'albums') {
				$attributs = 'data-evs-am-album="' . $h($e['id']) . '"';
				$detail = implode(' · ', array_filter(array($e['artiste'], $e['annee'], $e['nombre'] > 0 ? $e['nombre'] . ' ' . ($e['nombre'] > 1 ? __('titres', __FILE__) : __('titre', __FILE__)) : '')));
				$visuel = '<i class="fas fa-compact-disc"></i>' . $visuel;
				$boutons = '<span class="evs-rb-fav evs-am-lire" role="button" tabindex="0" data-evs-am-lire title="' . $h(__('Lire l\'album', __FILE__)) . '" aria-label="' . $h(__('Lire l\'album', __FILE__)) . '">▶</span><span class="evs-am-ouvrir" aria-hidden="true">›</span>';
			} else {
				$attributs = 'data-evs-am-titre="' . $h($e['id']) . '" data-evs-am-de="' . $h($e['idAlbum']) . '"';
				$duree = eversoloCatalogue::dureeTitre($e['duree']);
				$detail = implode(' · ', array_filter($mode === 'album' ? array($duree) : array($e['artiste'], $e['album'], $duree)));
				$visuel = $mode === 'album' ? $h($e['piste']) : '<i class="fas fa-music"></i>' . $visuel;
				$actif = $enCours !== '|' && mb_strtolower($e['titre'] . '|' . $e['artiste']) === $enCours;
				$boutons = '<span class="evs-rb-eq">' . $h(__('En cours', __FILE__)) . '</span>' . ($favoris !== null ? self::coeurTitre($h, $service, $e['idAlbum'], $e['id'], eversoloFavoris::dansReperes($favoris, self::titreCatalogue($service, $e))) : '')
					. ($ajout ? self::plusTitre($h, $service) : '');
			}
			$html .= '<div class="evs-rb-st' . ($actif ? ' evs-rb-actif' : '') . '" role="button" tabindex="0" ' . $attributs . ' title="' . $h($e['titre']) . '">'
				. '<span class="evs-rb-lg" aria-hidden="true">' . $visuel . '</span><span class="evs-rb-tx"><span class="evs-rb-nm">' . $h($e['titre']) . '</span><span class="evs-rb-dt">' . $h($detail) . '</span></span>' . $boutons . '</div>';
		}
		return $html;
	}

	/** Bouton « ← Streaming » en haut des fenêtres d'un service : rouvre la fenêtre Streaming (services et historique) ; @return string HTML */
	private function retourStreaming($h) {
		$aide = $h(__('Revenir aux services et à l\'historique', __FILE__));
		return '<button type="button" data-role="none" class="evs-rb-og evs-rb-lien evs-rb-retour" data-evs-ouvre="services" data-evs-eq="' . intval($this->getId()) . '" data-evs-titre="' . $h(self::titresListes()['services']) . '" data-evs-nombre="'
			. $this->nombrePlateformes('streaming') . '" title="' . $aide . '" aria-label="' . $aide . '">← ' . $h(__('Streaming', __FILE__)) . '</button>';
	}

	/** Onglet d'un service de streaming en haut de sa fenêtre : icône et nom donnés par le lecteur ; @param string $tag début du nom interne du service ; @return string HTML */
	private function ongletService($tag, $nom, $h) {
		$service = array('tag' => $tag, 'nom' => $nom, 'icone' => '');
		foreach ($this->plateformesAffichees() as $liste) {
			foreach (is_array($liste) ? $liste : array() as $p) {
				$service = is_array($p) && isset($p['tag'], $p['icone']) && strpos($p['tag'], $tag) === 0 ? $p : $service;
			}
		}
		return '<span class="evs-rb-og evs-rb-on" aria-current="true">' . $this->visuelService($service) . $h($service['nom']) . '</span>';
	}

	/** Ce qui manque pour lancer un album d'un service (un premier titre joué, une clé de recherche), dit avant de chercher ; @param string $cle clé de SERVICES, ou applemusic ; @return string HTML, '' s'il ne manque rien */
	private function avisCatalogue($cle, $h) {
		$service = eversoloRecherche::SERVICES[$cle] ?? null;
		if ($service === null) {
			return '';
		}
		if (empty($this->cacheStreaming()[$cle]['adresse'])) {
			return $h(self::messageServiceInconnu($service['nom'])) . '.';
		}
		if ($service['site'] === '' || eversoloRecherche::cle() !== '') {
			return '';
		}
		return $h($cle === 'qobuz' ? __('Sans clé de recherche (gratuite), une partie seulement des albums peut être lancée.', __FILE__)
			: sprintf(__('Lancer un album %s demande une clé de recherche gratuite.', __FILE__), $service['nom'])) . ' ' . self::lienCleRecherche($h);
	}

	/** Mode d'emploi et origine des résultats, en bas de la fenêtre d'un service ; @param string $cle clé de SERVICES, ou applemusic ; @return string */
	private static function noteCatalogue($cle) {
		$service = eversoloRecherche::SERVICES[$cle] ?? null;
		return $service === null ? __('Toucher un album ouvre ses titres, ▶ le lance. Recherche publique d\'Apple : ni vos playlists ni les nouveautés n\'y figurent.', __FILE__)
			: ($service['site'] === '' ? sprintf(__('Toucher un album ouvre ses titres, ▶ le lance. Catalogue public de %1$s : vos playlists et vos favoris %1$s n\'y figurent pas.', __FILE__), $service['nom'])
			: sprintf(__('Toucher un album ouvre ses titres, ▶ le lance. Catalogue public de Deezer : un album peut manquer sur %1$s ; vos playlists et vos favoris %1$s n\'y figurent pas.', __FILE__), $service['nom']));
	}

	/**
	 * Fenêtre Apple Music ou Qobuz : onglet du service, reprise du dernier titre, recherche, album et choix d'une playlist (même modèle que Podcasts).
	 * @param string $cle applemusic ou qobuz ; callable $h échappement ; @return string HTML
	 */
	private function htmlCatalogue($cle, $h) {
		$service = eversoloRecherche::SERVICES[$cle] ?? null;
		$nom = $service !== null ? $service['nom'] : 'Apple Music';
		$reprise = '';
		foreach ($this->streamingDerniers() as $d) {
			if ($d['service'] === $cle && $d['rejouable']) {
				$dernier = trim($d['titre'] . ($d['artiste'] !== '' ? ' · ' . $d['artiste'] : ''));
				$reprise = '<button type="button" data-role="none" class="evs-rb-og evs-rb-lien evs-am-reprise" data-evs-rejouer="' . $cle . '" data-evs-eq="' . intval($this->getId()) . '" data-evs-groupe="reprise" title="' . $h(__('Reprendre le dernier titre', __FILE__) . ' : ' . $dernier) . '"><i class="fas fa-redo" aria-hidden="true"></i> ' . $h(__('Reprendre le dernier titre', __FILE__)) . '</button>';
			}
		}
		$puces = '';
		$playlists = eversoloRecherche::PLAYLISTS[$cle] ?? null;
		foreach (array('albums' => __('Albums', __FILE__), 'artistes' => __('Artistes', __FILE__), 'titres' => __('Titres', __FILE__)) + ($playlists !== null ? array('playlists' => __('Playlists', __FILE__)) : array()) as $mode => $libelle) {
			$puces .= '<button type="button" data-role="none" class="evs-rb-pc" data-evs-am-mode="' . $mode . '" aria-pressed="false">' . $h($libelle) . '</button>';
		}
		$aide = $h(sprintf(__('Rechercher dans %s', __FILE__), $nom));
		$retour = '<button type="button" data-role="none" class="evs-rb-pc evs-pc-retour">← ' . $h(__('Retour', __FILE__)) . '</button>';
		$avis = $this->avisCatalogue($cle, $h);
		$manque = $avis !== '' ? '<p class="evs-am-avis">' . $avis . '</p>' : '';
		$note = self::noteCatalogue($cle);
		// Textes propres aux playlists, mis à la place des autres par le script quand « Playlists » est choisi
		$web = $playlists !== null && $playlists['site'] !== '';
		$sansCle = $web && eversoloRecherche::cle() === '';
		$manque .= $sansCle ? '<p class="evs-am-avis" data-evs-am-sans-cle hidden>' . $h(sprintf(__('Chercher les playlists %s demande une clé de recherche gratuite.', __FILE__), $nom)) . ' ' . self::lienCleRecherche($h) . '</p>' : '';
		$notePlaylists = __('Toucher une playlist la lance en entier.', __FILE__) . ' ' . ($web ? __('Playlists trouvées par Tavily (une recherche de votre quota).', __FILE__) : sprintf(__('Recherche gratuite de %s, sans clé.', __FILE__), $nom));
		return '<div class="evs-rb-onglets">' . $this->retourStreaming($h) . $this->ongletService($cle, $nom, $h) . $reprise . '</div>'
			. '<div class="evs-rb evs-pc evs-am" data-evs-rb-eq="' . intval($this->getId()) . '" data-evs-am-service="' . ($service !== null ? 'catalogue' : 'apple') . '" data-evs-am-cle="' . $h($cle) . '"' . ($playlists !== null ? ' data-evs-am-note="' . $h($notePlaylists) . '"' : '') . ($web ? ' data-evs-am-web' : '') . '>'
			. '<p class="evs-rb-info evs-dt-etat" aria-live="polite"></p>'
			. '<div class="evs-pc-vue-liste">' . $manque . '<div class="evs-rb-puces">' . $puces . '</div>'
			. '<div class="evs-rb-filtres"><label class="evs-rb-rech"><input type="search" enterkeyhint="search" data-role="none" data-evs-am-texte maxlength="60" placeholder="' . $aide . '" aria-label="' . $aide . '"></label></div>'
			. '<p class="evs-rb-info" aria-live="polite"></p><div class="evs-rb-liste"></div>'
			. '<button type="button" data-role="none" class="evs-rb-plus" hidden>' . $h(__('Plus de résultats', __FILE__)) . '</button>'
			. '<p class="evs-rb-note">' . $h($note) . '</p></div>'
			. '<div class="evs-pc-vue-fiche" hidden>' . $retour . '<div class="evs-pc-entete"></div><p class="evs-rb-info" aria-live="polite"></p><div class="evs-rb-liste"></div>'
			. '<p class="evs-rb-note">' . $h(__('Toucher un titre lance l\'album à partir de ce titre.', __FILE__)) . '</p></div>'
			. self::htmlVueAjout($h) . '</div>';
	}

	/** Vue « Ajouter à une playlist » des fenêtres de recherche, remplie par ouvrirAjout (scriptTitres) ; @param callable $h échappement ; @return string HTML */
	public static function htmlVueAjout($h) {
		return '<div class="evs-am-vue-ajout" hidden><button type="button" data-role="none" class="evs-rb-pc evs-pc-retour">← ' . $h(__('Retour', __FILE__)) . '</button><p class="evs-rb-info" aria-live="polite"></p><div class="evs-rb-liste"></div></div>';
	}

	/*     * ********************Recherche dans les services et dans SoundCloud******************** */

	/** Numéros d'albums retenus au plus par service (communs à tous les lecteurs) */
	const NUMEROS_RETENUS = 500;
	/** Numéros essayés au plus pour lancer un album : un refus du lecteur se voit en 2 à 4 secondes */
	const NUMEROS_ESSAYES = 4;
	/** Onglet Qobuz des albums de l'artiste : albums vérifiés ensemble, et vérifiés au plus par lot affiché (Deezer accepte 50 demandes par 5 secondes) */
	const QOBUZ_VERIFIES = 20;
	const QOBUZ_VERIFIES_MAX = 40;
	/** Albums cherchés au plus d'un appui sur « Chercher avec Tavily » (une recherche chacun) : depuis 2018 environ, le numéro Qobuz ne suit plus le code-barres (essais) */
	const QOBUZ_WEB = 10;

	/** Nom affiché d'un service de eversoloRecherche::SERVICES ; @throws Exception service inconnu */
	private static function nomCatalogue($service) {
		if (!is_string($service) || !isset(eversoloRecherche::SERVICES[$service])) {
			throw new Exception(__('Service inconnu', __FILE__));
		}
		return eversoloRecherche::SERVICES[$service]['nom'];
	}

	/** Invitation à enregistrer la clé de recherche : lien vers la page du plugin pour un administrateur, phrase sinon ; @return string HTML */
	private static function lienCleRecherche($h) {
		return function_exists('isConnect') && isConnect('admin')
			? '<a href="index.php?v=d&amp;p=plugin&amp;id=eversolo">' . $h(__('L\'ajouter dans la configuration du plugin', __FILE__)) . '</a>'
			: $h(__('Un administrateur peut l\'ajouter dans la configuration du plugin.', __FILE__));
	}

	/** Exécute une lecture de la recherche ; @param string $service nom écrit dans le journal ; callable $lire ; @throws Exception message clair, détail dans le journal (jamais la clé) */
	private function lireRecherche($service, $lire) {
		try {
			return $lire();
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . $service . ' : ' . $e->getMessage());
			throw new Exception(__('La recherche ne répond pas', __FILE__) . ' (' . __($e->getMessage(), __FILE__) . ')');
		}
	}

	/** Recherche pour un service (artistes, albums ou titres), ou albums d'un artiste ($idArtiste), par lots ; @param string $service clé de SERVICES ; @return array html, suite, debutSuivant, total */
	public function catalogueListe($service, $mode, $texte, $idArtiste = '', $debut = 0) {
		$nom = self::nomCatalogue($service);
		if ($mode === 'playlists') {
			return $this->playlistsListe($service, $texte, $debut);
		}
		$texte = eversoloCatalogue::texteRecherche($texte);
		$artiste = eversoloRecherche::identifiant($idArtiste);
		$mode = $artiste !== '' ? 'albums' : (string) $mode;
		if ($artiste === '' && $texte === '') {
			return array('html' => '', 'suite' => false, 'debutSuivant' => 0, 'total' => 0);
		}
		$liste = $this->lireRecherche($nom, function () use ($mode, $texte, $artiste) { return $artiste !== '' ? eversoloRecherche::albumsArtiste($artiste) : eversoloRecherche::chercher($mode, $texte); });
		$debut = max(0, intval($debut));
		$fin = $debut + self::APPLE_PAGE;
		return array('html' => $this->lignesCatalogue(array_slice($liste, $debut, self::APPLE_PAGE), $mode, $service), 'suite' => $fin < count($liste), 'debutSuivant' => $fin, 'total' => count($liste));
	}

	/*     * ********************Playlists publiques des services******************** */

	/** Nom d'un service dont les playlists publiques se cherchent (eversoloRecherche::PLAYLISTS) ; @throws Exception service inconnu */
	private static function nomPlaylists($service) {
		if (!is_string($service) || !isset(eversoloRecherche::PLAYLISTS[$service])) {
			throw new Exception(__('Service inconnu', __FILE__));
		}
		return $service === 'applemusic' ? 'Apple Music' : eversoloRecherche::SERVICES[$service]['nom'];
	}

	/** Playlists publiques d'un service, par lots : Deezer sans clé, les autres par une recherche Tavily ; @return array html, suite, debutSuivant, total ; @throws Exception clé absente ou recherche impossible */
	private function playlistsListe($service, $texte, $debut = 0) {
		$nom = self::nomPlaylists($service);
		$texte = eversoloCatalogue::texteRecherche($texte);
		if ($texte === '') {
			return array('html' => '', 'suite' => false, 'debutSuivant' => 0, 'total' => 0);
		}
		$cle = eversoloRecherche::PLAYLISTS[$service]['site'] === '' ? '' : eversoloRecherche::cle();
		if ($cle === '' && eversoloRecherche::PLAYLISTS[$service]['site'] !== '') {
			throw new Exception(__('Il faut une clé de recherche gratuite, à enregistrer dans la configuration du plugin', __FILE__));
		}
		$liste = $this->lireRecherche($nom, function () use ($service, $texte, $cle) { return eversoloRecherche::chercherPlaylists($service, $texte, mb_strtolower($this->applePays()), $cle); });
		$debut = max(0, intval($debut));
		$fin = $debut + self::APPLE_PAGE;
		return array('html' => $this->lignesPlaylists(array_slice($liste, $debut, self::APPLE_PAGE), $service), 'suite' => $fin < count($liste), 'debutSuivant' => $fin, 'total' => count($liste));
	}

	/** Lignes HTML des playlists trouvées, au modèle de celles de SoundCloud : la toucher la lance en entier ; sans pochette connue, le logo du service ; @return string */
	private function lignesPlaylists(array $elements, $service) {
		$h = function ($texte) { return htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8'); };
		$logo = '<span class="evs-rb-ico">' . self::svgIcone(eversoloServices::iconeService($service)) . '</span>';
		$html = '';
		foreach ($elements as $e) {
			$detail = implode(' · ', array_filter(array(__('Playlist', __FILE__), $e['nombre'] > 0 ? $e['nombre'] . ' ' . ($e['nombre'] > 1 ? __('titres', __FILE__) : __('titre', __FILE__)) : '', $e['auteur'] !== '' ? sprintf(__('par %s', __FILE__), $e['auteur']) : '')));
			$html .= '<div class="evs-rb-st" role="button" tabindex="0" data-evs-am-playlist="' . $h($e['id']) . '" title="' . $h($e['titre']) . '">'
				. '<span class="evs-rb-lg" aria-hidden="true">' . $logo . ($e['pochette'] !== '' ? '<img src="' . $h(self::urlImageRelais($e['pochette'], true)) . '" alt="" loading="lazy" onerror="this.remove()">' : '') . '</span>'
				. '<span class="evs-rb-tx"><span class="evs-rb-nm">' . $h($e['titre']) . '</span><span class="evs-rb-dt">' . $h($detail) . '</span></span><span class="evs-rb-fav evs-am-lire" aria-hidden="true">▶</span></div>';
		}
		return $html;
	}

	/**
	 * Lance en entier une playlist publique d'un service par son numéro, depuis son premier titre, puis relève l'état du lecteur. Le lecteur demande un titre du service avec la playlist :
	 * le dernier joué (à défaut, pour Apple Music, un titre du catalogue) s'entend un court instant. @param string $service clé de eversoloRecherche::PLAYLISTS ; string $numero numéro public
	 * @throws Exception message clair, détail dans le journal
	 */
	public function playlistJouer($service, $numero) {
		$nom = self::nomPlaylists($service);
		if (!eversoloApi::numeroServiceValide($service, 'playlist', $numero)) {
			throw new Exception(__('Playlist inconnue', __FILE__));
		}
		$connu = $this->cacheStreaming()[$service] ?? array();
		if ($service === 'applemusic' && empty($connu['id'])) {
			$connu = $this->lireApple(function () { return eversoloCatalogue::appleChercher('titres', 'playlist', $this->applePays()); })[0] ?? array();
		}
		if (empty($connu[$service === 'applemusic' ? 'id' : 'adresse'])) {
			throw new Exception(self::messageServiceInconnu($nom));
		}
		$avant = $this->titreAffiche();
		try {
			$this->getApi(10.0)->lancerNumero($service, $connu, 'playlist', (string) $numero);
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . $nom . ' : ' . __('playlist refusée par le lecteur', __FILE__) . ' (' . $numero . ') : ' . $e->getMessage());
			$this->releverLancement($avant);
			throw new Exception(sprintf(__('Le lecteur n\'a pas pu lancer cette playlist : elle n\'existe peut-être plus sur %s.', __FILE__), $nom));
		}
		$this->releverLancement($avant);
	}

	/** Album du catalogue et ses titres ; @return array id, titre, detail, image, html (lignes des titres), total ; @throws Exception album introuvable */
	public function catalogueAlbum($service, $idAlbum) {
		$r = $this->lireRecherche(self::nomCatalogue($service), function () use ($idAlbum) { return eversoloRecherche::album($idAlbum); });
		$a = $r['album'];
		return array('id' => $a['id'], 'titre' => $a['titre'], 'detail' => implode(' · ', array_filter(array($a['artiste'], $a['annee'], count($r['titres']) . ' ' . (count($r['titres']) > 1 ? __('titres', __FILE__) : __('titre', __FILE__))))),
			'image' => $a['pochette'] !== '' ? self::urlImageRelais($a['pochette']) : '', 'html' => $this->lignesCatalogue($r['titres'], 'album', $service), 'total' => count($r['titres']));
	}

	/** Numéros d'albums déjà lancés avec succès dans un service ; @return array identifiant du catalogue => numéro chez le service */
	private static function numerosRetenus($service) {
		$connus = cache::byKey('eversolo::numeros::' . $service)->getValue(array());
		return is_array($connus) ? $connus : array();
	}

	/**
	 * Numéros à essayer pour un album : celui du catalogue s'il est celui du service (Deezer), celui déjà lancé avec succès, celui que donne le lecteur s'il a déjà joué cet album (Qobuz),
	 * ceux du code-barres s'ils existent chez Qobuz, sinon NUMEROS_ESSAYES au plus parmi ceux du moteur web. Un numéro que Qobuz ne connaît pas n'est jamais envoyé : le lecteur arrêterait la lecture pour rien.
	 * @param array $album eversoloRecherche::album ; string $probleme reçoit le message d'un moteur web en panne ; @return array numéros, le plus sûr en premier
	 */
	private function numerosService($service, array $album, &$probleme = '') {
		$site = eversoloRecherche::SERVICES[$service]['site'];
		$connu = $site === '' ? $album['id'] : (self::numerosRetenus($service)[$album['id']] ?? '');
		if ((string) $connu !== '') {
			return array((string) $connu);
		}
		$lecteur = $service === 'qobuz' ? eversoloRecherche::numeroLecteur($this->getApi(6.0)->titresConnus(), $album) : '';
		if ($lecteur !== '') {
			return array($lecteur);
		}
		$codes = $service === 'qobuz' ? eversoloRecherche::numerosCodeBarres($album['codeBarres']) : array();
		$surs = array_keys(array_filter(eversoloRecherche::albumsQobuz($codes)));
		if (count($surs) > 0) {
			return array_map('strval', $surs);
		}
		// Numéro trouvé par le moteur web à l'ouverture des albums de l'artiste
		$trouve = $service === 'qobuz' ? (eversoloRecherche::numerosWeb(array($album))[$album['id']] ?? '') : '';
		if ($trouve !== '') {
			return array($trouve);
		}
		$numeros = array();
		$cle = eversoloRecherche::cle();
		if ($cle !== '') {
			try {
				$numeros = eversoloRecherche::numerosAlbum($service, eversoloRecherche::chercherWeb(eversoloRecherche::texteAlbum($album), $site, $cle), $album);
			} catch (Exception $e) {
				$probleme = $e->getMessage();
				log::add('eversolo', 'debug', $this->getHumanName() . ' ' . self::nomCatalogue($service) . ' : ' . $probleme);
			}
		} elseif ($service !== 'qobuz') {
			$probleme = 'Il faut une clé de recherche gratuite, à enregistrer dans la configuration du plugin';
		}
		$numeros = array_values(array_unique(array_merge(array_slice($numeros, 0, 1), $codes, $numeros)));
		if ($service === 'qobuz') {
			// Sans réponse de Qobuz, le numéro reste à essayer
			$existe = eversoloRecherche::albumsQobuz($numeros);
			$numeros = array_values(array_filter($numeros, function ($n) use ($existe) { return $existe[$n] ?? true; }));
		}
		return array_slice($numeros, 0, self::NUMEROS_ESSAYES);
	}

	/**
	 * Lance sur le lecteur l'album d'un service qui correspond à un album du catalogue, à partir d'un titre, puis relève l'état du lecteur.
	 * @param string $service clé de eversoloRecherche::SERVICES ; string $idAlbum identifiant du catalogue ; string $idTitre '' ou '0' : le premier titre
	 * @throws Exception message clair (album absent du service, premier titre à lancer dans l'application)
	 */
	public function catalogueJouer($service, $idAlbum, $idTitre = '') {
		$nom = self::nomCatalogue($service);
		$connu = $this->cacheStreaming()[$service] ?? array();
		if (empty($connu['adresse'])) {
			throw new Exception(self::messageServiceInconnu($nom));
		}
		$r = $this->lireRecherche($nom, function () use ($idAlbum) { return eversoloRecherche::album($idAlbum); });
		// Le catalogue donne aussi le numéro des titres quand il est celui du service : la lecture part alors directement du bon titre
		$propre = eversoloRecherche::SERVICES[$service]['site'] === '';
		$depart = null;
		foreach ($r['titres'] as $rang => $t) {
			if ((string) $t['id'] === (string) $idTitre || ($propre && $rang === 0)) {
				$depart = array('titre' => $t['titre'], 'rang' => $rang, 'id' => $propre ? (string) $t['id'] : '', 'seul' => count($r['titres']) === 1);
			}
		}
		$probleme = '';
		$numeros = $this->numerosService($service, $r['album'], $probleme);
		if (count($numeros) === 0) {
			throw new Exception(($probleme !== '' ? __($probleme, __FILE__) : sprintf(__('Album introuvable sur %s', __FILE__), $nom)) . '. ' . __('Rien n\'a été changé sur le lecteur.', __FILE__));
		}
		$avant = $this->titreAffiche();
		$connus = self::numerosRetenus($service);
		foreach ($numeros as $numero) {
			try {
				$this->getApi(10.0)->lancerNumero($service, $connu, 'album', $numero, $r['album']['titre'], 0.3, $depart);
			} catch (Exception $e) {
				log::add('eversolo', 'debug', $this->getHumanName() . ' ' . $nom . ' : ' . __('album refusé par le lecteur', __FILE__) . ' (' . $numero . ') : ' . $e->getMessage());
				if ($service === 'qobuz' && strpos($e->getMessage(), 'numéro inconnu') === 0) {
					eversoloRecherche::oublierQobuz($numero);
				}
				continue;
			}
			if (!$propre) {
				cache::set('eversolo::numeros::' . $service, array_slice(array($r['album']['id'] => $numero) + $connus, 0, self::NUMEROS_RETENUS, true));
			}
			$this->releverLancement($avant);
			return;
		}
		if (isset($connus[$r['album']['id']])) {
			unset($connus[$r['album']['id']]);
			cache::set('eversolo::numeros::' . $service, $connus);
		}
		$this->releverLancement($avant);
		throw new Exception(sprintf(__('Le lecteur n\'a pas pu lancer cet album : il manque peut-être sur %1$s. Le dernier titre %1$s a pu reprendre.', __FILE__), $nom));
	}

	/**
	 * Recherche SoundCloud, ou lien collé dans le champ ; les éléments trouvés attendent leur lecture (lienJouer). @param string $texte ; string $genre '' : tout, titre ou playlist
	 * @return array html (lignes), total ; @throws Exception message clair, clé absente
	 */
	public function soundcloudChercher($texte, $genre = '') {
		$adresse = eversoloCatalogue::adresseSoundcloud($texte);
		if ($adresse !== '') {
			try {
				$elements = $this->elementsSoundcloud($texte, $adresse);
			} catch (Exception $e) {
				log::add('eversolo', 'debug', $this->getHumanName() . ' SoundCloud : ' . __('lien refusé', __FILE__) . ' : ' . $e->getMessage());
				throw $e;
			}
			$this->attendreLecture($elements);
			return array('html' => $this->lignesLiens($elements), 'total' => count($elements));
		}
		$texte = eversoloCatalogue::texteRecherche($texte);
		$genre = in_array($genre, array('titre', 'playlist'), true) ? $genre : '';
		$cle = eversoloRecherche::cle();
		if ($cle === '') {
			throw new Exception(__('La recherche SoundCloud demande une clé gratuite, à enregistrer dans la configuration du plugin', __FILE__));
		}
		if ($texte === '') {
			return array('html' => '', 'total' => 0);
		}
		$elements = $this->lireRecherche('SoundCloud', function () use ($texte, $genre, $cle) {
			$resultats = eversoloRecherche::chercherWeb($texte . ($genre === 'playlist' && stripos($texte, 'playlist') === false ? ' playlist' : ''), 'soundcloud.com', $cle);
			return eversoloRecherche::decrireSoundcloud(eversoloRecherche::adressesSoundcloud($resultats, $genre));
		});
		$this->attendreLecture($elements);
		return array('html' => $this->lignesLiens($elements), 'total' => count($elements));
	}

	/** Fenêtre SoundCloud : filtres, recherche sur Entrée, puis derniers titres et playlists lancés ; @param callable $h échappement ; @return string HTML */
	private function htmlSoundcloud($h) {
		$puces = '';
		foreach (array('' => __('Tout', __FILE__), 'titre' => __('Titres', __FILE__), 'playlist' => __('Playlists', __FILE__)) as $genre => $libelle) {
			$puces .= '<button type="button" data-role="none" class="evs-rb-pc" data-evs-sc-filtre="' . $genre . '" aria-pressed="' . ($genre === '' ? 'true' : 'false') . '">' . $h($libelle) . '</button>';
		}
		$derniers = array_values(array_filter($this->memoireLiens()['derniers'], function ($e) { return $e['service'] === 'soundcloud'; }));
		$cle = eversoloRecherche::cle() !== '';
		$aide = $h($cle ? __('Rechercher dans SoundCloud', __FILE__) : __('Coller un lien SoundCloud', __FILE__));
		return '<div class="evs-rb-onglets">' . $this->retourStreaming($h) . $this->ongletService('soundcloud', 'SoundCloud', $h) . '</div>'
			. '<div class="evs-rb evs-pc evs-am evs-sc" data-evs-rb-eq="' . intval($this->getId()) . '" data-evs-sc-cle="' . ($cle ? '1' : '0') . '">'
			. ($cle ? '' : '<p class="evs-am-avis">' . $h(__('La recherche SoundCloud demande une clé gratuite.', __FILE__)) . ' ' . self::lienCleRecherche($h) . '</p>')
			. ($cle ? '<div class="evs-rb-puces">' . $puces . '</div>' : '')
			. '<div class="evs-rb-filtres"><label class="evs-rb-rech"><input type="search" enterkeyhint="search" data-role="none" data-evs-sc-texte maxlength="500" autocomplete="off" placeholder="' . $aide . '" aria-label="' . $aide . '"></label></div>'
			. '<p class="evs-rb-info evs-sc-etat" aria-live="polite"></p><div class="evs-rb-liste evs-sc-trouves"></div>'
			. '<div class="evs-sc-derniers"' . (count($derniers) === 0 ? ' hidden' : '') . '><p class="evs-rb-info">' . $h(__('Derniers lancés', __FILE__)) . '</p><div class="evs-rb-liste">' . $this->lignesLiens($derniers) . '</div></div>'
			. '<p class="evs-rb-note">' . $h($cle ? __('La recherche part avec la touche Entrée. Un lien SoundCloud collé ici marche aussi. Informations fournies par SoundCloud.', __FILE__) : __('Informations fournies par SoundCloud.', __FILE__)) . '</p></div>';
	}

	/**
	 * Lignes HTML d'une liste de podcasts. La pochette passe par Jeedom (action imagePodcast) : le navigateur ne contacte
	 * aucun site de podcast.
	 */
	public static function htmlPodcasts(array $podcasts, $idEq) {
		$h = function ($texte) {
			return htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8');
		};
		$html = '';
		foreach ($podcasts as $p) {
			$langue = isset($p['langue']) && $p['langue'] !== null ? (string) $p['langue'] : null;
			$image = $p['pochette'] !== '' ? 'plugins/eversolo/core/ajax/eversolo.ajax.php?action=imagePodcast&id=' . intval($idEq) . '&cle=' . rawurlencode($p['cle']) : self::urlImage(self::MINIATURE_PODCAST);
			$logo = '<span class="evs-rb-lg" aria-hidden="true"><img src="' . $h($image) . '" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.onerror=null;this.src=\'' . $h(self::urlImage(self::MINIATURE_PODCAST)) . '\'"></span>';
			$detail = trim($p['auteur'] . (($p['genre'] ?? '') !== '' ? ' · ' . $p['genre'] : ''), ' ·');
			$html .= '<div class="evs-rb-st" role="button" tabindex="0" data-evs-pc-cle="' . $h($p['cle']) . '" data-evs-pc-langue="' . $h($langue === null ? '' : $langue) . '" data-evs-pc-fait="' . ($langue === null ? '0' : '1') . '" data-evs-pc-genre="' . $h($p['genre'] ?? '') . '" title="' . $h($p['titre']) . '">'
				. $logo . '<span class="evs-rb-tx"><span class="evs-rb-nm">' . $h($p['titre']) . '</span><span class="evs-rb-dt">' . $h($detail) . '</span></span>'
				. '<span class="evs-rb-bd" data-evs-pc-badge' . (($langue === null || $langue === '' || $langue === '?') ? ' hidden' : '') . '>' . $h(($langue === null || $langue === '?') ? '' : $langue) . '</span>'
				. '<span class="evs-rb-fav" role="button" tabindex="0" data-evs-pc-abo="' . (!empty($p['abonne']) ? '1' : '0') . '" aria-pressed="' . (!empty($p['abonne']) ? 'true' : 'false') . '" title="' . $h(__('S\'abonner', __FILE__)) . '">' . (!empty($p['abonne']) ? '★' : '☆') . '</span>'
				. '</div>';
		}
		return $html;
	}

	/** Lignes HTML des épisodes d'un podcast (titre, date, durée) ; l'épisode en cours est surligné */
	public static function htmlEpisodes(array $episodes) {
		$h = function ($texte) {
			return htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8');
		};
		$html = '';
		foreach ($episodes as $e) {
			$detail = trim($e['date'] . ($e['duree'] !== '' ? ' · ' . $e['duree'] : ''), ' ·');
			$html .= '<div class="evs-rb-st evs-pc-ep' . (!empty($e['enCours']) ? ' evs-rb-actif' : '') . '" role="button" tabindex="0" data-evs-pc-ep="' . intval($e['index']) . '" title="' . $h($e['titre']) . '">'
				. '<span class="evs-rb-lg evs-pc-lecture" aria-hidden="true">▶</span>'
				. '<span class="evs-rb-tx"><span class="evs-rb-nm evs-pc-titre">' . $h($e['titre']) . '</span><span class="evs-rb-dt">' . $h($detail) . '</span></span>'
				. '<span class="evs-rb-eq">' . $h(__('En cours', __FILE__)) . '</span></div>';
		}
		return $html;
	}

	/**
	 * Mémoire du dernier titre de chaque service de streaming (Qobuz, Apple Music, Amazon Music), dans une clé de
	 * cache Jeedom propre à l'équipement. Elle contient les adresses du titre (jetons) : jamais dans un journal ni dans le navigateur.
	 */
	private function cacheStreaming() {
		$m = cache::byKey('eversolo::streaming::' . intval($this->getId()))->getValue(array());
		return is_array($m) ? $m : array();
	}

	/** Garde le titre de streaming en cours s'il a changé ; ne fait jamais échouer le relevé */
	private function memoriserStreaming($brut) {
		try {
			$titre = is_array($brut) ? eversoloApi::memoireStreaming($brut) : null;
			if ($titre === null) {
				return;
			}
			// Relu juste avant l'écriture : un autre relevé a pu garder un autre service entre-temps
			$memoire = $this->cacheStreaming();
			$ancien = isset($memoire[$titre['service']]) && is_array($memoire[$titre['service']]) ? $memoire[$titre['service']] : array();
			// Le même titre rejoué plus tard peut avoir une nouvelle adresse (Amazon) : elle remplace l'ancienne
			if (isset($ancien['id'], $ancien['titre']) && $ancien['id'] === $titre['id'] && $ancien['titre'] === $titre['titre'] && ($titre['adresse'] === '' || $titre['adresse'] === ($ancien['adresse'] ?? ''))) {
				return;
			}
			// Un titre relancé par le plugin revient du lecteur sans adresse (Amazon) : la mémoire complète du même titre est gardée
			if (isset($ancien['titre'], $ancien['adresse']) && $ancien['adresse'] !== '' && $titre['adresse'] === '' && $ancien['titre'] === $titre['titre']) {
				return;
			}
			$titre['le'] = time();
			$memoire[$titre['service']] = $titre;
			cache::set('eversolo::streaming::' . intval($this->getId()), $memoire);
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('dernier titre gardé', __FILE__) . ' : ' . $titre['service'] . ' (' . ($titre['adresse'] !== '' ? 'adresse connue' : 'sans adresse') . ')');
		} catch (Throwable $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('dernier titre non gardé', __FILE__) . ' : ' . $e->getMessage());
		}
	}

	/** Derniers titres gardés, sans leurs adresses : service, nom, titre, artiste, album, rejouable (bool), le (date) */
	public function streamingDerniers() {
		$liste = array();
		foreach (eversoloApi::SERVICES_MEMOIRE as $cle => $nom) {
			$m = $this->cacheStreaming();
			if (!isset($m[$cle]) || !is_array($m[$cle])) {
				continue;
			}
			$m = $m[$cle];
			$liste[] = array('service' => $cle, 'nom' => $nom, 'titre' => (string) $m['titre'], 'artiste' => (string) $m['artiste'],
				'album' => (string) $m['album'], 'rejouable' => eversoloApi::commandeRelecture($m) !== null || $m['service'] === 'amazon', 'le' => intval($m['le']));
		}
		return $liste;
	}

	/** Relance le dernier titre gardé d'un service (Qobuz ou Apple Music) sur le lecteur */
	public function streamingRejouer($service) {
		$memoire = $this->cacheStreaming();
		if (!isset(eversoloApi::SERVICES_MEMOIRE[$service]) || !isset($memoire[$service]) || !is_array($memoire[$service])) {
			throw new Exception(__('Aucun titre gardé pour ce service', __FILE__));
		}
		// Amazon Music : son adresse, si elle marche encore, sinon les favoris de l'appareil et les files du lecteur
		if ($service === 'amazon') {
			$avant = $this->titreAffiche();
			$this->relancerAmazon($memoire[$service], (string) ($memoire[$service]['adresse'] ?? ''));
			$this->releverLancement($avant);
			return;
		}
		$commande = eversoloApi::commandeRelecture($memoire[$service]);
		if ($commande === null) {
			throw new Exception(__('Ce titre ne peut pas être relancé depuis le plugin', __FILE__));
		}
		$avant = $this->titreAffiche();
		try {
			$this->getApi()->jouerCommande($commande);
		} catch (Exception $e) {
			// Ni adresse ni paramètre dans le journal : seulement le service et le message du lecteur
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('relecture refusée', __FILE__) . ' : ' . $service . ' ' . basename($commande[0]) . ' : ' . $e->getMessage());
			throw new Exception(__('Le lecteur a refusé de relancer ce titre', __FILE__));
		}
		log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('relecture envoyée', __FILE__) . ' : ' . $service . ' ' . basename($commande[0]));
		$this->releverLancement($avant);
	}

	/** Message d'attente d'une relance Amazon Music, plus longue que les autres (voir eversoloAmazon) ; @return string */
	public static function attenteAmazon() {
		return __('Recherche du titre sur Amazon Music : jusqu\'à 30 secondes…', __FILE__);
	}

	/**
	 * Relance un titre Amazon Music (dernier titre, historique ou favori) et vérifie qu'il joue ; voir eversoloAmazon.
	 * @param array $t id, titre, artiste, album, pochette ; string $adresse adresse de lecture connue ou '' ; string $fichier, int $idFile file précédente et identifiant du titre dedans, s'ils sont connus
	 * @throws Exception titre impossible à relancer, avec la marche à suivre
	 */
	private function relancerAmazon(array $t, $adresse = '', $fichier = '', $idFile = 0) {
		$resultat = eversoloAmazon::relancer($this->getApi(8.0), $t, $adresse, $fichier, $idFile, function ($voie) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' Amazon Music, ' . __('relance', __FILE__) . ' : ' . $voie);
		});
		if ($resultat === 'liste') {
			throw new Exception(sprintf(__('« %s » est lancé, mais ce titre n\'y est plus.', __FILE__), $t['album']));
		}
		if ($resultat === '') {
			throw new Exception(__('Amazon Music ne permet plus de relancer ce titre. Mettez la playlist ou l\'album d\'où il vient dans les favoris de l\'appareil, sur l\'écran du lecteur, puis recommencez.', __FILE__));
		}
	}

	/** Services que l'on peut ouvrir : installés puis applications Eversolo (liste de la commande « Ouvrir un service ») */
	public function lireServices($api = null) {
		$groupes = $this->lireServicesClasses($api);
		return array_merge($groupes['installes'], $groupes['eversolo']);
	}

	/** Liste d'une commande de choix de style : valeur = index du style */
	private function majListeStyles($logicalId, $cleCache, array $styles) {
		$elements = array();
		foreach ($styles as $style) {
			$elements[] = array('tag' => (string) $style['index'], 'nom' => $style['nom']);
		}
		$this->majListe($logicalId, $cleCache, $elements);
	}

	/** Durée de vie en cache de la pochette d'une playlist (image du premier morceau), en secondes */
	const DELAI_POCHETTE_PLAYLIST = 3600;

	/**
	 * Playlists de l'appareil ; la liste de la commande « Lancer une playlist » est mise à jour au passage.
	 * @param bool $pochettes true : ajoute l'image de chaque playlist, pochette du morceau randomCoverIndex (gardée une heure en cache)
	 * @return array liste de array(id, nom, morceaux[, pochette])
	 */
	public function listePlaylists($pochettes = true, $api = null) {
		$api = ($api === null) ? $this->getApi() : $api;
		$playlists = eversoloApi::normaliserPlaylists($api->getPlaylists());
		$elements = array();
		foreach ($playlists as $p) {
			$elements[] = array('tag' => (string) $p['id'], 'nom' => $p['nom']);
		}
		$this->majListe('playlist_lancer', 'playlists', $elements);
		if (!$pochettes) {
			return $playlists;
		}
		$memo = $this->getCache('pochettesPlaylists', array());
		$memo = is_array($memo) ? $memo : array();
		foreach ($playlists as &$p) {
			// Le nombre de morceaux fait partie de la clé (une playlist qui change est relue) ; sans image trouvée, nouvelle lecture après 60 s
			$cle = $p['id'] . ':' . $p['couverture'] . ':' . $p['morceaux'];
			if (!isset($memo[$cle]) || !array_key_exists('idTitre', $memo[$cle]) || time() - intval($memo[$cle]['a']) > ($memo[$cle]['url'] === '' && empty($memo[$cle]['idTitre']) ? 60 : self::DELAI_POCHETTE_PLAYLIST)) {
				$url = '';
				$idTitre = 0;
				try {
					$morceaux = $api->getMorceauxPlaylist($p['id'], 1, $p['couverture']);
					// Identifiant du morceau (fichier de la bibliothèque) : sa pochette est lue sur le lecteur (imageBiblio, type titre)
					if (isset($morceaux['array'][0]['id']) && is_numeric($morceaux['array'][0]['id'])) {
						$idTitre = max(0, intval($morceaux['array'][0]['id']));
					}
					if (isset($morceaux['array'][0]['albumArt'])) {
						$url = trim((string) $morceaux['array'][0]['albumArt']);
					}
					// Seules les images des hôtes autorisés passent par le relais ; sinon l'icône reste
					if (!eversoloApi::imageExterneAutorisee($url)) {
						$url = '';
					}
				} catch (Exception $e) {
					$url = '';
				}
				$memo[$cle] = array('url' => $url, 'idTitre' => $idTitre, 'a' => time());
			}
			$p['pochette'] = $memo[$cle]['url'];
			$p['idTitre'] = intval($memo[$cle]['idTitre']);
		}
		unset($p);
		$this->setCache('pochettesPlaylists', $memo);
		return $playlists;
	}

	/**
	 * Liste de la commande « Ouvrir un service » : valeur = nom de l'application. seules les applications affichées dans Jeedom
	 * sont proposées ; les autres restent acceptées (cache « services »), pour ne pas casser un scénario qui en ouvre une.
	 */
	private function majListeServices(array $services) {
		$elements = function (array $liste) { return array_map(function ($s) { return array('tag' => $s['paquet'], 'nom' => $s['nom']); }, $liste); };
		$this->majListe('service_choisir', 'services', $elements($services), $elements($this->applisAffichees($services)));
	}

	/** Après un choix d'entrée ou de sortie dans Jeedom : le choix est affiché sans attendre le lecteur (s), et l'état est relu de près (s) */
	const CHOIX_AFFICHE = 4;
	const CHOIX_SUIVI = 10;

	/** Met à jour l'entrée et la sortie actives, et les listes des commandes de choix si elles ont changé */
	private function majEntreesSorties(array $es) {
		// Le lecteur met un instant à basculer : le choix fait dans Jeedom reste affiché en attendant
		$choix = $this->getCache('choixEntreeSortie', null);
		if (is_array($choix) && time() - intval($choix['a']) < self::CHOIX_AFFICHE) {
			$es[$choix['type']] = $choix['nom'];
		}
		$this->checkAndUpdateCmd('source', $es['entree']);
		$this->checkAndUpdateCmd('sortie', $es['sortie']);
		$this->majListe('source_choisir', 'entrees', $es['entrees']);
		$this->majListe('sortie_choisir', 'sorties', $es['sorties']);
		$this->majEgaliseur((array) $this->getCache('egaliseurs', array()), $es['sortie']);
	}

	/**
	 * Entrée ou sortie choisie dans Jeedom : affichée tout de suite sur la tuile, avec l'égaliseur de la nouvelle sortie ; le reste (DSP, caisson,
	 * style) est relu de près pendant CHOIX_SUIVI secondes. @param string $type entree ou sortie ; @param string $nom nom donné par le lecteur
	 */
	public function noterChoix($type, $nom) {
		$this->setCache('choixEntreeSortie', array('type' => $type, 'nom' => (string) $nom, 'a' => time()));
		$this->setCache('reglagesCmdLues', 0);
		$this->checkAndUpdateCmd($type === 'entree' ? 'source' : 'sortie', $nom);
		if ($type === 'entree') {
			// Un récepteur ou une application choisis avant n'ont plus cours : la tuile montre la nouvelle entrée
			$this->quitterRecepteur();
		} else {
			$this->majEgaliseur((array) $this->getCache('egaliseurs', array()), $nom);
		}
	}

	/** Une entrée ou une sortie vient-elle d'être choisie dans Jeedom (moins de CHOIX_SUIVI secondes) ? @return bool */
	public function choixRecent() {
		$choix = $this->getCache('choixEntreeSortie', null);
		return is_array($choix) && time() - intval($choix['a']) < self::CHOIX_SUIVI;
	}

	/**
	 * L'entrée ou la sortie a pu changer sur le lecteur ou dans l'appli : type de lecture, statut, ou réglages proposés différents du relevé précédent.
	 * @param array $etat sortie de eversoloApi::normaliserEtat ; @return bool true : relire les entrées et sorties sans attendre
	 */
	private function entreeSortieARelire(array $etat) {
		$empreinte = $etat['typeLecture'] . '|' . $etat['statut'] . '|' . intval($etat['dsp'] !== null) . intval($etat['caisson'] !== null);
		$change = $this->getCache('empreinteEtat', '') !== $empreinte;
		$this->majCache('empreinteEtat', $empreinte);
		return $change || $this->choixRecent();
	}

	/** Étiquette du lecteur (XLR, SPDIF…) d'une sortie d'après son nom ; '' si inconnue */
	private function tagSortie($nom) {
		foreach ((array) $this->getCache('sorties', array()) as $s) {
			if (isset($s['nom'], $s['tag']) && $s['nom'] === $nom) {
				return $s['tag'];
			}
		}
		return '';
	}

	/** Enregistre une liste en cache et met à jour la liste de la commande de choix si besoin ($proposes : éléments proposés, tous par défaut) */
	private function majListe($logicalId, $cleCache, array $elements, $proposes = null) {
		$this->majCache($cleCache, $elements);
		$cmd = $this->getCmd('action', $logicalId);
		if (!is_object($cmd)) {
			return;
		}
		$valeurs = array();
		foreach ($proposes === null ? $elements : $proposes as $element) {
			// Le séparateur « | » et « ; » est réservé par le core pour les listes
			$nom = str_replace(array('|', ';'), ' ', $element['nom']);
			$valeurs[] = $element['tag'] . '|' . $nom;
		}
		$liste = implode(';', $valeurs);
		if ($cmd->getConfiguration('listValue', '') !== $liste) {
			$cmd->setConfiguration('listValue', $liste);
			$cmd->save();
		}
	}

	/** Retrouve un élément (entrée ou sortie) en cache à partir de son tag */
	public function trouverElement($cleCache, $tag) {
		$elements = $this->getCache($cleCache, array());
		if (is_array($elements)) {
			foreach ($elements as $element) {
				if ($element['tag'] === $tag) {
					return $element;
				}
			}
		}
		return null;
	}

	/**
	 * Lit l'identité d'un lecteur (modèle, firmware, MAC, allumage à distance), sans rien enregistrer.
	 * @param string $ip, int $port adresse à essayer ('' : celle de l'équipement) ; @return array modele, firmware, mac, allumageDistance ; @throws Exception lecteur injoignable
	 */
	public function lireIdentite($ip = '', $port = eversoloApi::PORT_DEFAUT) {
		$api = $ip === '' ? $this->getApi() : new eversoloApi($ip, $port, 3.0);
		$donnees = $api->getModele();
		$identite = array(
			'modele' => isset($donnees['model']) ? (string) $donnees['model'] : '',
			'firmware' => isset($donnees['firmware']) ? (string) $donnees['firmware'] : '',
			'mac' => isset($donnees['net_mac']) ? (string) $donnees['net_mac'] : '',
			'allumageDistance' => !empty($donnees['ableRemoteBoot']) ? 1 : 0,
		);
		return $identite;
	}

	/*     * *************************Tuile template************************* */

	/** Sortie : le template choisi pour la tuile (tableau) ou null si l'affichage n'est pas « template » ou s'il est invalide. */
	public function templateActif() {
		if ($this->getConfiguration('affichage', 'standard') !== 'template') {
			return null;
		}
		return eversoloTemplates::lire((string) $this->getConfiguration('template', ''));
	}

	/**
	 * Choix de l'option « Afficher la pochette » valable pour un format de tuile (la page de l'équipement propose les mêmes).
	 * @param string $format complete, mini, mini_mobile ou mini_faible ; @param mixed $valeur choix enregistré (vide : oui)
	 * @return int 0 : jamais ; 1 : sur la tuile normale, pas sur la mini-tuile ; 2 : aussi sur la mini-tuile, en petit
	 */
	public static function choixPochette($format, $valeur) {
		if ((string) $valeur === '0') {
			return 0;
		}
		if ($format === 'mini') {
			return 2; // mini-tuile pour tous : « Oui » est forcément la petite pochette
		}
		return in_array($format, array('mini_mobile', 'mini_faible'), true) && (string) $valeur === '2' ? 2 : 1;
	}

	/** HTML de la tuile après un changement de template, pour la redessiner sans recharger la page. @param string $version affichage de Jeedom (ordinateur aussi : dashboard, vue, design) ; renvoie '' pour tout autre */
	public function tuileRedessinee($version) {
		if (!in_array($version, array('mobile', 'mview', 'dashboard', 'dview', 'dplan'), true)) {
			return '';
		}
		if (method_exists($this, 'emptyCacheWidget')) {
			$this->emptyCacheWidget();
		}
		return (string) $this->toHtml($version);
	}

	/**
	 * Tuile de l'équipement. En affichage « standard », c'est la tuile Jeedom classique.
	 * Sinon, c'est le template du plugin (core/template/dashboard/eversolo.html), en
	 * version bureau sur le dashboard et en version une colonne sur Jeedom mobile.
	 * L'application Jeedom native n'utilise pas cette méthode : elle construit son
	 * affichage à partir des types génériques des commandes.
	 */
	public function toHtml($_version = 'dashboard') {
		$affichage = $this->getConfiguration('affichage', 'standard');
		$tpl = $this->templateActif();
		if ($affichage === 'template' && $tpl === null) {
			$affichage = 'studio'; // template absent ou invalide : repli sur Studio
		}
		if (!in_array($affichage, array('studio', 'nuit', 'template'), true)) {
			return $this->ajouterBoutonsListes(parent::toHtml($_version));
		}
		$replace = $this->preToHtml($_version);
		if (!is_array($replace)) {
			return $replace;
		}
		$version = jeedom::versionAlias($_version);
		$mobile = ($version == 'mobile');
		// Mini-tuile (lecture/pause, précédent, suivant, volume) : tuile plus étroite
		// Mini-tuile : toujours (mini), en vue mobile seulement (mini_mobile), ou selon la résolution (mini_faible : décidé par le script de la tuile)
		$formatTuile = (string) $this->getConfiguration('formatTuile', 'complete');
		$mini = $formatTuile === 'mini' || ($formatTuile === 'mini_mobile' && $mobile);
		if (!$mobile && $this->getDisplay('width', 'auto') == 'auto') {
			$replace['#width#'] = $mini ? self::LARGEUR_MINI : self::LARGEUR_TEMPLATE;
		}
		if ($mini || $this->getDisplay('height', 'auto') == 'auto') {
			$replace['#height#'] = 'auto';
		}

		$commandes = array();
		foreach ($this->getCmd() as $cmd) {
			$entree = array('id' => intval($cmd->getId()), 'type' => $cmd->getType());
			if ($cmd->getType() == 'info') {
				$entree['valeur'] = $cmd->execCmd();
			} elseif ($cmd->getSubType() == 'select') {
				$entree['liste'] = $cmd->getConfiguration('listValue', '');
			}
			$commandes[$cmd->getLogicalId()] = $entree;
		}
		$categories = array();
		foreach (self::CATEGORIES as $categorie) {
			$categories[$categorie] = $this->elementsCategorie($categorie);
		}
		$donnees = array(
			'id' => intval($this->getId()),
			'nom' => $this->getName(),
			'modele' => (string) $this->getConfiguration('modele', ''),
			'piece' => is_object($this->getObject()) ? $this->getObject()->getName() : '',
			// Fiche du modèle (« i » à côté du modèle)
			'ficheModele' => self::ficheModele((string) $this->getConfiguration('modele', '')),
			// « Format des boutons » : la croix des fiches le suit, comme celle des fenêtres
			'boutonsCarres' => $this->getConfiguration('formatBoutons', 'arrondi') === 'rectangulaire',
			// Cœur des favoris de la bibliothèque ; figé seulement avec « Lecture seule », comme les autres listes du lecteur
			'favoriModifiable' => $this->hasRight('x') && $this->playlistsModifiables(),
			// Écran et molette figés avec « Lecture seule » (l'ampoule de la tuile est alors grisée)
			'ecranModifiable' => $this->hasRight('x') && $this->ecranModifiable(),
			// Bouton « liste » (ajout à une playlist de l'appareil) : absent avec « Lecture seule »
			'playlistModifiable' => $this->hasRight('x') && $this->playlistsModifiables(),
			// Services dont le lecteur refuse les titres dans ses playlists : bouton grisé
			'sansPlaylist' => array(eversoloApi::SERVICES_MEMOIRE['amazon'], eversoloApi::SERVICES_MEMOIRE['soundcloud']),
			// Titre de streaming : liste gardée par le plugin, le droit de commander suffit
			'favoriStreaming' => $this->hasRight('x'),
			// Petit bouton du fondu de volume (option expérimentale active et icône demandée, droit de modifier)
			'fondu' => array('visible' => $this->etatFondu() !== 'cache' && $this->hasRight('w'), 'droit' => $this->hasRight('w'),
				'actif' => $this->fonduActif(),
				'fin' => $this->optionOui('fonduFin', 1), 'debut' => $this->optionOui('fonduDebut', 1)),
			// Boutons « template précédent / suivant » près du modèle : seulement en affichage template, pour qui peut modifier l'équipement et si l'option les garde
			'navTemplates' => ($affichage === 'template' && $this->hasRight('w') && $this->optionOui('flechesTemplate', 1)) ? self::listeNavTemplates() : null,
			'varianteTpl' => $this->getConfiguration('variante', 'auto'),
			// Un template ne s'applique qu'à la tuile : les fenêtres gardent le look Studio/Nuit
			'style' => $affichage === 'template' ? 'studio' : $affichage,
			'styleFenetre' => $affichage === 'template' ? 'nuit' : $affichage,
			'template' => $tpl === null ? null : array('id' => $tpl['id'], 'nom' => $tpl['nom'], 'type' => $tpl['sombre']['afficheur']['type'], 'afficheur' => in_array($this->modeAfficheur(), array('anime', 'synchro'), true), 'mode' => $this->modeAfficheur(), 'animation' => $this->animationAfficheur(), 'peutModifier' => $this->hasRight('w'), 'libelles' => $this->getConfiguration('libellesHaut', 'auto'), 'iconesPerso' => eversoloTemplates::aIconesPerso($tpl['id']) ? 'data/eversolo/templates/' . $tpl['id'] . '/icons/' : null, 'iconesVersion' => eversoloTemplates::versionIcones($tpl['id']), 'icones' => $tpl['icones'] ?? null),
			'couleur' => $this->getConfiguration('couleur', 'ambre'),
			// Option « Afficher la pochette » : 0 jamais, 1 tuile normale seulement, 2 mini-tuile aussi
			'pochette' => self::choixPochette($formatTuile, $this->getConfiguration('afficherPochette', '')),
			// Format demandé (la tuile compacte est automatique) ; mini_faible : mini-tuile sur une faible résolution
			'formatTuile' => $formatTuile,
			'mobile' => $mobile,
			// Plein écran : barres du navigateur (cacher, mobile, garder) et pivotement (garder, quitter)
			'pleinBarres' => $this->getConfiguration('barresNavigateur', self::CHOIX_PLEIN_ECRAN['barresNavigateur'][0]),
			// Info-bulles au doigt sur téléphone et tablette (option, accessibilité)
			'bulles' => $this->optionOui('infobullesDoigt', 0),
			'pleinPivote' => $this->getConfiguration('pleinEcranPivote', self::CHOIX_PLEIN_ECRAN['pleinEcranPivote'][0]),
			'commandes' => $commandes,
			'titresListes' => self::titresListes(),
			'uniteVolume' => $this->uniteVolume(),
			'pasVolume' => $this->pasVolume(),
			'allumageDistance' => trim((string) $this->getConfiguration('mac', '')) !== '',
			// Lecteur en Wi-Fi (pas de réveil réseau) et commande d'allumage secondaire disponible
			'liaisonWifi' => $this->liaisonWifi(),
			'allumageSecondaire' => $this->allumageSecondaireActif(),
			// Réveil progressif activé : « Réglages avancés » s'ouvre aussi quand le lecteur est éteint
			'reveil' => $this->reveilActive(),
			// Date de la prochaine sonnerie, pour l'info-bulle de l'heure du réveil
			'reveilProchain' => $this->reveilProchain(),
			'pochetteLecteur' => 'http://' . $this->getConfiguration('ip', '') . ':' . intval($this->getConfiguration('port', eversoloApi::PORT_DEFAUT)) . '/',
			'pochetteRelais' => $this->urlPochetteRelais(),
			// Pochette Radio d'une radio sans image
			'pochetteRadio' => self::urlImage(self::POCHETTE_RADIO),
			'iconeServiceRelais' => 'plugins/eversolo/core/ajax/eversolo.ajax.php?action=iconeService&id=' . intval($this->getId()),
			'appuiMuet' => intval($this->getConfiguration('appuiMuet', 1)) == 1,
			// Échelle des dB du lecteur, pour afficher des dB pendant qu'on tourne le bouton
			'echelleDb' => floatval($this->getCache('pasDb', 0)) > 0 ? array('pas' => floatval($this->getCache('pasDb', 0)), 'max' => intval($this->getCache('volumeMax', 0))) : null,
			// Indicateurs du bas de la tuile au premier affichage ; ensuite l'info « indicateurs »
			'indicateurs' => $this->texteIndicateurs(),
			'entreesExternes' => $this->entreesExternes(),
			'nombres' => array('modes' => count(eversoloApi::MODES_LECTURE), 'entrees' => $this->nombreChoix('source_choisir'), 'sorties' => $this->nombreChoix('sortie_choisir'), 'services' => $this->nombrePlateformes('streaming'), 'radios' => $this->nombrePlateformes('radio'), 'podcasts' => $this->podcastsDisponibles() ? 1 : 0, 'ecran' => $this->aReglagesMolette() ? 1 : 0, 'reglages' => $this->aCapacite('reglagesAvances') ? 1 : 0, 'favoris' => intval($this->getCache('favorisTotal', 0)), 'bibliotheque' => intval($this->getCache('biblioTitres', 0)), 'applis' => count($categories['applis']), 'connect' => count($categories['connect']), 'cloud' => count($categories['cloud'])),
			// Boutons de catégorie (un seul élément : le bouton prend son nom et son icône) et pochettes des récepteurs
			'categories' => array_map(function ($l) { return count($l) == 1 ? array('nom' => $l[0]['nom'], 'icone' => $l[0]['icone']) : null; }, $categories),
			'recepteurs' => eversoloServices::pochettes(array_merge($categories['connect'], $categories['cloud'], $this->applisInstallees())),
			// Logo d'une application sans icône dans le plugin, relayé par Jeedom
			'iconeAppliRelais' => 'plugins/eversolo/core/ajax/eversolo.ajax.php?action=iconeAppli&id=' . intval($this->getId()) . '&paquet=',
			// Liste des services lue, mais aucun service de streaming à afficher : le bouton « Streaming » disparaît
			'streamingVide' => $this->streamingVide(),
			// « Albums de l'artiste » : au moins un service de streaming à y montrer
			'albumsStreaming' => count($this->albumsServices()) > 1,
			'modeLecture' => (bool) $this->getCache('modeLecturePresent', false),
			// Noms des radios intégrées (en minuscules), pour allumer le bouton Radio quand l'une d'elles joue
			'radios' => $this->nomsRadios(),
			// Sprite des icônes et mots-clés des prises : l'icône d'Entrée et de Sortie dessine la prise choisie
			'icones' => self::urlIcones(),
			'iconesServices' => self::urlIcones('evs-svc-'),
			'reglesPrises' => self::REGLES_PRISES,
			'reglesServices' => eversoloApi::REGLES_ICONES_SERVICES,
		);
		// JSON sûr dans un <script> et sans « # » (réservé aux tags remplacés par template_replace)
		$json = json_encode($donnees, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
		$replace['#evs_donnees#'] = str_replace('#', '\\u0023', $json);
		if ($affichage === 'template') {
			$replace['#evs_classes#'] = ($mobile ? 'evs-mobile' : 'allowResize') . ' evs-studio evs-c-ambre evs-tpl evs-t-' . $tpl['id'] . ' evs-v-' . $this->getConfiguration('variante', 'auto') . ($mini ? ' evs-mini' : '');
			$replace['#evs_css_template#'] = eversoloTemplates::css($tpl);
		} else {
			$replace['#evs_classes#'] = ($mobile ? 'evs-mobile' : 'allowResize') . ' evs-' . $affichage . ' evs-c-' . $this->getConfiguration('couleur', 'ambre') . ($mini ? ' evs-mini' : '');
			$replace['#evs_css_template#'] = '';
		}
		$replace['#evs_nom#'] = htmlspecialchars($this->getName(), ENT_QUOTES, 'UTF-8');
		$replace['#evs_modele#'] = htmlspecialchars((string) $this->getConfiguration('modele', ''), ENT_QUOTES, 'UTF-8');
		$replace['#evs_piece#'] = htmlspecialchars($donnees['piece'], ENT_QUOTES, 'UTF-8');
		// Info-bulle près du nom = pièce, version du plugin, template (une ligne chacune, séparées par &#10; car « # » est réservé)
		$noms = array('standard' => __('Standard Jeedom', __FILE__), 'studio' => 'Studio', 'nuit' => __('Nuit', __FILE__));
		$nomTpl = $affichage === 'template' ? $tpl['nom'] : ($noms[$affichage] ?? $affichage);
		$lignes = array(__('Pièce', __FILE__) . ' : ' . $donnees['piece'], __('Plugin', __FILE__) . ' : v' . self::versionPlugin(), __('Template', __FILE__) . ' : ' . $nomTpl);
		$replace['#evs_info_bulle#'] = implode('&#10;', array_map(function ($l) { return htmlspecialchars($l, ENT_QUOTES, 'UTF-8'); }, $lignes));
		$replace['#evs_chargeur#'] = self::chargeurCommun('tuile');
		$gabarit = translate::exec(getTemplate('core', 'dashboard', 'eversolo', __CLASS__), 'plugins/eversolo/core/template/dashboard/eversolo.html');
		// Commentaires du gabarit : inutiles au navigateur
		$html = template_replace($replace, preg_replace('/\s*<!--.*?-->/s', '', $gabarit));
		return $this->postToHtml($_version, $html);
	}

	/**
	 * Préfixes /24 des réseaux privés de Jeedom (10.x, 172.16-31.x, 192.168.x), deux au plus.
	 * Entrée : rien. Sortie : liste de préfixes « a.b.c. ».
	 */
	public static function sousReseauxLocaux() {
		$adresses = array();
		if (class_exists('network') && method_exists('network', 'getNetworkAccess')) {
			$adresses[] = (string) network::getNetworkAccess('internal', 'ip');
		}
		$sortie = function_exists('shell_exec') ? @shell_exec('hostname -I 2>/dev/null') : '';
		foreach (preg_split('/\s+/', trim((string) $sortie)) as $a) {
			$adresses[] = $a;
		}
		$prefixes = array();
		foreach ($adresses as $a) {
			if (preg_match('/^(\d+)\.(\d+)\.(\d+)\.\d+$/', trim($a), $m) !== 1) {
				continue;
			}
			$prive = $m[1] == '10' || ($m[1] == '192' && $m[2] == '168') || ($m[1] == '172' && intval($m[2]) >= 16 && intval($m[2]) <= 31);
			if ($prive) {
				$prefixes[$m[1] . '.' . $m[2] . '.' . $m[3] . '.'] = true;
			}
		}
		return array_slice(array_keys($prefixes), 0, 2);
	}

	/**
	 * Adresses qui répondent à une recherche UPnP (SSDP) sur le réseau local, en 1,5 s au plus.
	 * Entrée : rien. Sortie : liste d'adresses IPv4 (vide si la diffusion n'est pas possible).
	 */
	public static function adressesSsdp() {
		$ips = array();
		$sock = @stream_socket_server('udp://0.0.0.0:0', $errno, $errstr, STREAM_SERVER_BIND);
		if (!$sock) {
			return $ips;
		}
		$requete = "M-SEARCH * HTTP/1.1\r\nHOST: 239.255.255.250:1900\r\nMAN: \"ssdp:discover\"\r\nMX: 1\r\nST: ssdp:all\r\n\r\n";
		@stream_socket_sendto($sock, $requete, 0, '239.255.255.250:1900');
		$fin = microtime(true) + 1.5;
		while (($reste = $fin - microtime(true)) > 0) {
			$lire = array($sock);
			$rien = null;
			if (@stream_select($lire, $rien, $rien, 0, (int) ($reste * 1000000)) < 1) {
				break;
			}
			$paquet = @stream_socket_recvfrom($sock, 2048, 0, $source);
			if (is_string($source) && preg_match('/^(\d+\.\d+\.\d+\.\d+):/', $source, $m) === 1) {
				$ips[$m[1]] = true;
			}
		}
		fclose($sock);
		return array_keys($ips);
	}

	/**
	 * Bouton SCAN. Cherche les lecteurs Eversolo du réseau local (UPnP puis balayage des /24 de Jeedom,
	 * port de l'API, lecture seule : getModel). Sortie : liste de array(ip, modele, deja = nom de l'équipement existant ou '').
	 */
	public static function scannerReseau() {
		$candidats = array();
		foreach (self::adressesSsdp() as $ip) {
			$candidats[$ip] = true;
		}
		foreach (self::sousReseauxLocaux() as $prefixe) {
			for ($i = 1; $i <= 254; $i++) {
				$candidats[$prefixe . $i] = true;
			}
		}
		$existants = array();
		foreach (eqLogic::byType(__CLASS__) as $eq) {
			$existants[(string) $eq->getConfiguration('ip', '')] = $eq->getHumanName();
		}
		return self::sonderAdresses(array_keys($candidats), $existants);
	}

	/**
	 * Interroge getModel sur chaque adresse (64 à la fois, 1,5 s au plus par lot, port de l'API).
	 * Entrée : adresses, équipements existants (ip => nom). Sortie : lecteurs trouvés array(ip, modele, deja), triés par adresse.
	 */
	public static function sonderAdresses(array $ips, array $existants = array(), $port = eversoloApi::PORT_DEFAUT) {
		$trouves = array();
		foreach (array_chunk($ips, 64) as $lot) {
			$multi = curl_multi_init();
			$poignees = array();
			foreach ($lot as $ip) {
				$c = curl_init('http://' . $ip . ':' . intval($port) . '/ControlCenter/getModel');
				curl_setopt_array($c, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT_MS => 700, CURLOPT_TIMEOUT_MS => 1500, CURLOPT_NOSIGNAL => 1, CURLOPT_FOLLOWLOCATION => false));
				curl_multi_add_handle($multi, $c);
				$poignees[$ip] = $c;
			}
			do {
				$etat = curl_multi_exec($multi, $actifs);
				if ($actifs) {
					curl_multi_select($multi, 0.2);
				}
			} while ($actifs && $etat == CURLM_OK);
			foreach ($poignees as $ip => $c) {
				$corps = curl_multi_getcontent($c);
				$code = curl_getinfo($c, CURLINFO_HTTP_CODE);
				curl_multi_remove_handle($multi, $c);
				curl_close($c);
				$j = ($code == 200 && is_string($corps)) ? json_decode($corps, true) : null;
				if (is_array($j) && isset($j['model']) && trim((string) $j['model']) !== '') {
					$trouves[] = array('ip' => $ip, 'modele' => mb_substr(trim((string) $j['model']), 0, 40), 'deja' => isset($existants[$ip]) ? $existants[$ip] : '');
				}
			}
			curl_multi_close($multi);
		}
		usort($trouves, function ($a, $b) { return strnatcmp($a['ip'], $b['ip']); });
		return $trouves;
	}

	/**
	 * Crée l'équipement d'un lecteur trouvé par le SCAN (nom = modèle, rendu unique), puis détecte ses fonctions.
	 * Entrée : adresse IP. Sortie : identifiant du nouvel équipement. Exception si déjà déclaré ou injoignable.
	 */
	public static function creerDepuisScan($ip) {
		$ip = trim((string) $ip);
		if (!eversoloApi::hoteValide($ip)) {
			throw new Exception(__('Adresse IP invalide', __FILE__));
		}
		$api = new eversoloApi($ip, eversoloApi::PORT_DEFAUT, 3.0);
		$infos = $api->getModele();
		$modele = is_array($infos) && isset($infos['model']) ? trim((string) $infos['model']) : '';
		if ($modele === '') {
			throw new Exception(__('Ce lecteur ne répond pas comme un Eversolo', __FILE__));
		}
		$noms = array();
		foreach (eqLogic::byType(__CLASS__) as $eq) {
			$noms[$eq->getName()] = true;
		}
		$nom = $modele;
		for ($n = 2; isset($noms[$nom]); $n++) {
			$nom = $modele . ' ' . $n;
		}
		$eq = new eversolo();
		$eq->setEqType_name(__CLASS__);
		$eq->setName($nom);
		$eq->setIsEnable(1);
		$eq->setIsVisible(1);
		$eq->setConfiguration('ip', $ip);
		$eq->setConfiguration('port', eversoloApi::PORT_DEFAUT);
		$eq->save();
		return intval($eq->getId());
	}

	/**
	 * Fiche résumée du modèle (info-bulle « i » à côté du modèle), lue dans core/config/modeles.json.
	 * Entrée : modèle annoncé par le lecteur. Sortie : array(titre, lignes, lien, note) ; sans fiche connue : titre = modèle, lignes vides, lien général.
	 */
	public static function ficheModele($modele) {
		$modele = (string) $modele;
		$fichier = __DIR__ . '/../config/modeles.json';
		$donnees = is_file($fichier) ? json_decode((string) file_get_contents($fichier), true) : null;
		$general = is_array($donnees) && isset($donnees['lienGeneral']) ? (string) $donnees['lienGeneral'] : 'https://www.eversolo.com/en/downloads';
		$cle = preg_replace('/[^a-z0-9]/', '', strtolower($modele));
		$trouve = null;
		$longueur = 0;
		foreach ((is_array($donnees) && isset($donnees['modeles']) ? $donnees['modeles'] : array()) as $m) {
			foreach ((isset($m['motifs']) ? (array) $m['motifs'] : array()) as $motif) {
				if ($motif !== '' && strpos($cle, $motif) !== false && strlen($motif) > $longueur) {
					$trouve = $m;
					$longueur = strlen($motif);
				}
			}
		}
		if ($trouve === null) {
			return array('titre' => $modele !== '' ? 'Eversolo ' . $modele : 'Eversolo', 'lignes' => array(), 'lien' => $general, 'note' => '');
		}
		return array('titre' => (string) $trouve['titre'], 'lignes' => isset($trouve['lignes']) ? $trouve['lignes'] : array(), 'lien' => isset($trouve['lien']) ? (string) $trouve['lien'] : $general, 'note' => isset($trouve['note']) ? (string) $trouve['note'] : '');
	}

	/** Longueurs de liste au choix (« Titres affichés par liste » de l'équipement) : « À suivre », playlists et titres d'une playlist */
	const TAILLES_LISTE = array(10, 20, 30, 40, 50);

	/** Nombre de lignes affichées à l'ouverture d'une liste, puis ajoutées par son bouton « suivants » ; @return int */
	public function tailleListe() {
		$taille = intval($this->getConfiguration('tailleListe', 20));
		return in_array($taille, self::TAILLES_LISTE, true) ? $taille : 20;
	}

	/**
	 * Morceaux à suivre : bibliothèque locale ou service de streaming, dès que le lecteur annonce une file d'attente.
	 * Par pages, d'après le rang du morceau en cours dans toute la file. @param int $debut rang du premier morceau voulu ; -1 : celui qui suit le morceau en cours
	 * @return array titres (eversoloApi::normaliserFileAttente), suite (rang du morceau d'après), reste (nombre de morceaux après cette page)
	 */
	public function pageFileAttente($debut = -1) {
		if (!$this->lectureLocale() && intval($this->valeurInfo('file_attente')) != 1) {
			return array('titres' => array(), 'suite' => 0, 'reste' => 0);
		}
		$api = $this->getApi(6.0);
		if ($debut < 0) {
			$rang = $api->rangEnCours($this->valeurInfo('titre'), $this->valeurInfo('artiste'), array(intval($this->getCache('indexPiste', -1)), intval($this->getCache('rangFile', -1))));
			$this->majCache('rangFile', $rang);
			$debut = $rang + 1;
		}
		$taille = $this->tailleListe();
		$page = $api->getFileAttente($taille, $debut);
		$titres = eversoloApi::normaliserFileAttente($page, '', $taille, -1, $debut);
		$suite = $debut + count($titres);
		return array('titres' => $titres, 'suite' => $suite, 'reste' => count($titres) > 0 && isset($page['total']) ? max(0, intval($page['total']) - $suite) : 0);
	}

	/** Premiers morceaux à suivre (mode karaoké) ; @return array liste de pageFileAttente */
	public function listeFileAttente() {
		return $this->pageFileAttente()['titres'];
	}

	/**
	 * Lignes de « À suivre », à l'ouverture puis à chaque page. @param array $titres (pageFileAttente) ; int $premier numéro affiché de la première ; bool $template affichage avec template ;
	 * int $idLire commande « Lire le morceau n° de la file » (n° = rang + 1), 0 : lignes sans action ; @return string HTML
	 */
	private function lignesFile(array $titres, $premier, $template, $idLire) {
		$h = function ($texte) { return htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8'); };
		$html = '';
		$boutons = $template ? $this->boutonsFile($titres) : array();
		foreach (array_values($titres) as $n => $m) {
			if (!$template) {
				$html .= '<tr><td>' . ($premier + $n) . '</td><td>' . $h($m['titre']) . '</td><td>' . $h($m['artiste']) . '</td><td class="text-right">' . $h(self::dureeTexte($m['duree'])) . '</td></tr>';
				continue;
			}
			// Amazon (m.media-amazon.com) relayé comme Qobuz ; fichier du NAS : pochette lue sur le lecteur (imageBiblio)
			if ($m['pochette'] !== '') {
				$image = '<img class="evs-liste-image" src="' . $h($this->imageTitre($m)) . '" alt="" loading="lazy">';
			} elseif (!empty($m['idBiblio'])) {
				$image = '<img class="evs-liste-image" src="' . $h($this->imageTitre($m)) . '" alt="" loading="lazy" onerror="this.style.visibility=\'hidden\'">';
			} else {
				$image = '<span class="evs-liste-num">' . ($premier + $n) . '</span>';
			}
			$texte = '<span class="evs-liste-texte"><b class="evs-rb-nm">' . $h($m['titre']) . '</b><small>' . $h($m['artiste']) . '</small></span>'
				. '<span class="evs-liste-duree">' . $h(self::dureeTexte($m['duree'])) . '</span>';
			$ligne = $idLire > 0
				? '<button type="button" data-role="none" class="evs-liste-ligne" data-evs-cmd="' . $idLire . '" data-evs-valeur="' . (intval($m['index']) + 1) . '" data-evs-slider="1" data-evs-groupe="file" aria-pressed="false" title="' . $h(__('Lire', __FILE__) . ' ' . $m['titre']) . '">' . $image . $texte . '</button>'
				: '<div class="evs-liste-ligne">' . $image . $texte . '</div>';
			// Cœur et « + » à droite de la ligne, qui se lance toujours en la touchant
			$html .= '<div class="evs-file-rang"' . (isset($boutons[$n]) ? ' data-evs-am-de="' . intval($m['index']) . '" data-evs-am-titre="' . $boutons[$n]['repere'] . '"' : '') . '>' . $ligne . ($boutons[$n]['html'] ?? '') . '</div>';
		}
		return $html;
	}

	/** Page suivante de « À suivre » ; @param int $debut rang dans la file ; int $premier numéro affiché de la première ligne ; @return array html, nombre, suite, reste */
	public function fileSuite($debut, $premier) {
		$page = $this->pageFileAttente(max(0, intval($debut)));
		$cmd = $this->getCmd('action', 'file_lire');
		$html = $this->lignesFile($page['titres'], max(1, intval($premier)), $this->getConfiguration('affichage', 'standard') !== 'standard', is_object($cmd) ? intval($cmd->getId()) : 0);
		return array('html' => $html, 'nombre' => count($page['titres']), 'suite' => $page['suite'], 'reste' => $page['reste']);
	}

	/**
	 * Bouton « 20 suivants » sous une liste, '' s'il ne reste rien. @param string $source « file » (page lue sur le lecteur) ou « lignes » (lignes déjà là, classe evs-suite-cache) ;
	 * int $reste lignes non montrées ; int $pas ; bool $feminin « suivantes » (playlists) ; array $donnees attributs data-evs-* en plus ; @return string HTML
	 */
	private static function boutonSuite($source, $reste, $pas, $feminin = false, array $donnees = array()) {
		if ($reste <= 0) {
			return '';
		}
		$mots = $feminin ? array(__('suivante', __FILE__), __('suivantes', __FILE__)) : array(__('suivant', __FILE__), __('suivants', __FILE__));
		$html = '<button type="button" data-role="none" class="evs-suite" data-evs-suite="' . $source . '" data-evs-pas="' . intval($pas) . '" data-evs-mots="' . htmlspecialchars(implode('|', $mots), ENT_QUOTES, 'UTF-8') . '"';
		foreach ($donnees as $cle => $valeur) {
			$html .= ' data-evs-' . $cle . '="' . intval($valeur) . '"';
		}
		$n = min($reste, $pas);
		return $html . '>' . $n . ' ' . htmlspecialchars($mots[$n > 1 ? 1 : 0], ENT_QUOTES, 'UTF-8') . '</button>';
	}

	/** Script du bouton « suivants » (boutonSuite) des fenêtres « À suivre » et « Playlists » ; @return string JavaScript (« m » : la fenêtre) */
	private static function scriptSuite() {
		return ";(function () {\n"
			. "m.addEventListener('click', function (e) {\n"
			. "  var b = e.target.closest('[data-evs-suite]')\n"
			. "  if (!b || b.disabled || !m.contains(b)) return\n"
			. "  e.preventDefault()\n"
			. "  var pas = parseInt(b.getAttribute('data-evs-pas'), 10), mots = b.getAttribute('data-evs-mots').split('|')\n"
			. "  var ecrire = function (reste) { var n = Math.min(reste, pas); if (n > 0) b.textContent = n + ' ' + mots[n > 1 ? 1 : 0]; else b.remove() }\n"
			. "  if (b.getAttribute('data-evs-suite') === 'lignes') {\n"
			. "    var cachees = Array.prototype.slice.call(b.parentNode.querySelectorAll('.evs-suite-cache'))\n"
			. "    cachees.slice(0, pas).forEach(function (x) { x.classList.remove('evs-suite-cache') })\n"
			. "    return ecrire(cachees.length - pas)\n"
			. "  }\n"
			. "  var corps = new URLSearchParams(), liste = m.querySelector('[data-evs-suite-liste]')\n"
			. "  corps.append('action', 'fileSuite'); corps.append('id', b.getAttribute('data-evs-eq')); corps.append('debut', b.getAttribute('data-evs-debut')); corps.append('premier', b.getAttribute('data-evs-premier'))\n"
			. "  b.disabled = true; b.textContent = " . json_encode(__('Chargement…', __FILE__)) . "\n"
			. "  fetch('plugins/eversolo/core/ajax/eversolo.ajax.php', { method: 'POST', credentials: 'same-origin', body: corps })\n"
			. "    .then(function (r) { return r.json() })\n"
			. "    .then(function (r) {\n"
			. "      if (!r || r.state != 'ok') throw new Error()\n"
			. "      liste.insertAdjacentHTML('beforeend', r.result.html); b.disabled = false\n"
			. "      b.setAttribute('data-evs-debut', r.result.suite); b.setAttribute('data-evs-premier', parseInt(b.getAttribute('data-evs-premier'), 10) + r.result.nombre)\n"
			. "      ecrire(r.result.reste)\n"
			. "    })\n"
			. "    .catch(function () { b.disabled = false; b.textContent = " . json_encode(__('Lecture impossible. Réessayer', __FILE__)) . " })\n"
			. "})\n"
			. "})()\n";
	}

	/*     * ********************Albums de l'artiste******************** */

	/** Fenêtre de recherche d'un service de streaming ; @param string $tag nom interne donné par le lecteur ; @return string applemusic, soundcloud, clé de eversoloRecherche::SERVICES, ou '' */
	private static function fenetreService($tag) {
		return strpos($tag, 'applemusic') === 0 ? 'applemusic' : ($tag === 'soundcloud' || isset(eversoloRecherche::SERVICES[$tag]) ? $tag : '');
	}

	/** Onglets de la fenêtre « Albums de l'artiste » : bibliothèque et services configurés, sauf ceux qui ne donnent rien sans clé de recherche ; @return array clé => array(nom, visuel : HTML) */
	private function albumsServices() {
		$services = array('bibliotheque' => array('nom' => __('Bibliothèque', __FILE__), 'visuel' => '<span class="evs-rb-ico"><i class="fas fa-folder-open"></i></span>'));
		$cle = eversoloRecherche::cle() !== '';
		foreach ($this->plateformesAffichees()['streaming'] as $p) {
			$service = is_array($p) && isset($p['tag'], $p['icone']) && !empty($p['configure']) ? self::fenetreService($p['tag']) : '';
			// Sans clé : SoundCloud ne se cherche pas, TIDAL et HIGHRESAUDIO ne se lancent pas ; Qobuz garde ses albums trouvés par code-barres
			if ($service !== '' && ($cle || $service === 'applemusic' || $service === 'qobuz' || (eversoloRecherche::SERVICES[$service]['site'] ?? 'web') === '')) {
				$services[$service] = array('nom' => $service === 'applemusic' ? 'Apple Music' : $p['nom'], 'visuel' => $this->visuelService($p));
			}
		}
		return $services;
	}

	/** Service de la lecture en cours, parmi ces onglets ; @param array $services albumsServices ; @return string clé, ou '' */
	private function albumsServiceCourant(array $services) {
		if ($this->lectureLocale()) {
			return 'bibliotheque';
		}
		$origine = mb_strtolower(trim($this->valeurInfo('origine')));
		foreach ($services as $cle => $s) {
			if ($origine !== '' && $cle !== 'bibliotheque' && strpos($origine, mb_strtolower($s['nom'])) !== false) {
				return $cle;
			}
		}
		return '';
	}

	/**
	 * Partage des albums de Deezer selon leur présence chez Qobuz : trouvés (déjà lancés avec succès, déjà joués par le lecteur, code-barres connu de Qobuz, ou numéro trouvé par le moteur web)
	 * ou non trouvés. @param array $liste eversoloAlbums::choisir ; string $artiste nom ; int $debut rang du premier album à vérifier
	 * @return array trouves (albums), autres (albums), aChercher (identifiants des autres que le moteur web n'a pas encore cherchés), fin (rang suivant), verifie (false si aucune vérification n'a abouti)
	 */
	private function trierQobuz(array $liste, $artiste, $debut) {
		$liste = array_map(function ($e) use ($artiste) { return array('artiste' => $artiste) + $e; }, $liste);
		$retenus = self::numerosRetenus('qobuz');
		$joues = array_column(array_filter($this->getApi()->titresConnus(), function ($t) { return eversoloRecherche::numeroPochette($t['pochette']) !== ''; }), null, 'pochette');
		$numeros = eversoloRecherche::numerosWeb($liste);
		$r = array('trouves' => array(), 'autres' => array(), 'aChercher' => array(), 'fin' => $debut, 'verifie' => false);
		while ($r['fin'] < count($liste) && $r['fin'] - $debut < self::QOBUZ_VERIFIES_MAX && count($r['trouves']) < eversoloAlbums::PAGE / 2) {
			$lot = array_slice($liste, $r['fin'], self::QOBUZ_VERIFIES);
			$r['fin'] += count($lot);
			// Présence de chaque album : true, false (numéro inconnu de Qobuz), ou null sans réponse
			$presents = array();
			foreach ($lot as $e) {
				$presents[$e['id']] = isset($retenus[$e['id']]) || ($numeros[$e['id']] ?? '') !== '' || eversoloRecherche::numeroLecteur($joues, $e) !== '' ? true : null;
			}
			$codes = array_map('eversoloRecherche::numerosCodeBarres', eversoloRecherche::codesBarres(array_keys($presents, null, true)));
			$existe = eversoloRecherche::albumsQobuz(count($codes) > 0 ? array_merge(...array_values($codes)) : array());
			foreach ($codes as $id => $possibles) {
				$reponses = array_intersect_key($existe, array_flip($possibles));
				$presents[$id] = count($reponses) > 0 ? in_array(true, $reponses, true) : null;
			}
			foreach ($lot as $e) {
				$present = $presents[$e['id']];
				$r['verifie'] = $r['verifie'] || $present !== null;
				$r[$present ? 'trouves' : 'autres'][] = $e;
				if (!$present && !isset($numeros[$e['id']])) {
					$r['aChercher'][] = (string) $e['id'];
				}
			}
		}
		return $r;
	}

	/**
	 * Un lot de la fenêtre : albums, EP et singles, ou artistes proches de l'artiste en cours (ou d'un artiste proche choisi) dans un service. Cherché à l'affichage de l'onglet seulement.
	 * @param string $service clé de albumsServices ; string $genre albums, singles, proches, titre ou playlist ; string $tri ecoutes ou recents ; string $idArtiste artiste proche chez Deezer, ou ''
	 * @return array artiste (nom, image), html, total, suite, debutSuivant, avis (HTML), note, message ; Qobuz : partiel (total de ce lot seulement), autres (HTML des albums non trouvés), nombreAutres,
	 * aChercher (identifiants pour albumsArtisteChercher, vide sans clé), idArtiste (chez Deezer)
	 * @throws Exception message clair
	 */
	public function albumsArtisteListe($service, $genre, $tri, $idArtiste = '', $debut = 0) {
		$services = $this->albumsServices();
		if (!isset($services[$service])) {
			throw new Exception(__('Service inconnu', __FILE__));
		}
		$h = function ($t) { return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8'); };
		$proche = (string) $idArtiste === '' ? null : $this->lireRecherche('Deezer', function () use ($idArtiste) { return eversoloAlbums::artisteParId($idArtiste); });
		$nom = $proche !== null ? $proche['nom'] : trim($this->valeurInfo('artiste'));
		$titre = $proche !== null ? '' : $this->valeurInfo('titre');
		$enCours = $proche !== null ? '' : $this->valeurInfo('album');
		$r = array('artiste' => array('nom' => $nom, 'image' => $proche !== null && $proche['image'] !== '' ? self::urlImageRelais($proche['image']) : ''), 'html' => '', 'total' => 0, 'suite' => false, 'debutSuivant' => 0, 'avis' => '', 'note' => '', 'message' => '');
		if (count(eversoloAlbums::noms($nom)) === 0) {
			$r['message'] = __('Le lecteur ne donne pas d\'artiste pour la lecture en cours.', __FILE__);
			return $r;
		}
		// Nom sans les invités ; celui du catalogue le remplace s'il est trouvé
		$r['artiste']['nom'] = eversoloAlbums::principal($nom);
		if ($service === 'soundcloud') {
			$trouves = $this->soundcloudChercher(eversoloAlbums::principal($nom), $genre === 'playlist' ? 'playlist' : 'titre');
			return array_merge($r, $trouves, array('note' => __('Titres et playlists trouvés avec le nom de l\'artiste. Informations fournies par SoundCloud.', __FILE__)));
		}
		$debut = max(0, intval($debut));
		if ($service === 'bibliotheque') {
			$liste = array();
			foreach (eversoloAlbums::noms($nom) as $essai) {
				$liste = count($liste) > 0 ? $liste : eversoloApi::normaliserAlbums($this->getApi()->rechercherAlbums($essai), $essai);
			}
			$liste = array_map(function ($a) { return array('id' => $a['id'], 'titre' => $a['nom'], 'annee' => $a['annee'], 'image' => $this->urlImageAlbum($a['id'])); }, array_values(array_filter($liste, function ($a) { return $a['id'] > 0; })));
			$r['artiste']['image'] = $r['artiste']['image'] === '' && count($liste) > 0 ? $liste[0]['image'] : $r['artiste']['image'];
			$r['note'] = __('Toucher un album ouvre ses titres, ▶ le lance.', __FILE__);
			$genre = 'albums';
		} else {
			$genre = in_array($genre, eversoloAlbums::GENRES, true) ? $genre : 'albums';
			$apple = $service === 'applemusic';
			$artiste = $proche;
			$deezer = array();
			try {
				$artiste = $proche !== null ? $proche : $this->lireRecherche('Deezer', function () use ($nom, $titre) { return eversoloAlbums::artisteDeezer($nom, $titre); });
				$deezer = $artiste !== null && $genre !== 'proches' ? $this->lireRecherche('Deezer', function () use ($artiste) { return eversoloAlbums::albumsDeezer($artiste['id']); }) : array();
			} catch (Exception $e) {
				// Apple Music se passe de Deezer, qui ne sert qu'à classer ses albums
				if (!$apple || $genre === 'proches') {
					throw $e;
				}
			}
			if ($artiste !== null) {
				$r['artiste'] = array('nom' => $artiste['nom'], 'image' => $artiste['image'] !== '' ? self::urlImageRelais($artiste['image']) : '');
			}
			if ($genre === 'proches') {
				$liste = $artiste === null ? array() : $this->lireRecherche('Deezer', function () use ($artiste) { return eversoloAlbums::proches($artiste['id']); });
				$r['note'] = __('Toucher un artiste montre ses albums. Artistes proches d\'après Deezer.', __FILE__);
			} else {
				$albums = $apple ? $this->lireApple(function () use ($nom, $titre, $deezer) { return eversoloAlbums::albumsApple($nom, $titre, $this->applePays(), $deezer); }) : $deezer;
				$artiste = $apple && $albums === null ? null : ($artiste ?? array());
				$liste = eversoloAlbums::choisir($albums ?? array(), $genre, $tri);
				$r['note'] = $apple ? __('Toucher un album ouvre ses titres, ▶ le lance. Recherche publique d\'Apple ; ordre « Les plus écoutés » d\'après Deezer.', __FILE__) : self::noteCatalogue($service);
				$r['avis'] = $this->avisCatalogue($service, $h);
			}
			if ($artiste === null) {
				$r['message'] = $apple && $genre !== 'proches' ? __('Artiste introuvable sur Apple Music.', __FILE__) : __('Artiste introuvable dans le catalogue public de Deezer.', __FILE__);
			}
		}
		$vignettes = function (array $lot) use ($genre, $enCours) {
			foreach ($lot as &$e) {
				$image = $e['pochette'] ?? $e['image'];
				$e['image'] = isset($e['pochette']) || $genre === 'proches' ? ($image !== '' ? self::urlImageRelais($image) : '') : $image;
			}
			return eversoloAlbums::vignettes($lot, $genre, $enCours);
		};
		if ($service === 'qobuz' && $genre !== 'proches' && count($liste) > 0) {
			$t = $this->trierQobuz($liste, $r['artiste']['nom'], $debut);
			if ($t['verifie']) {
				$r['note'] = __('Toucher un album ouvre ses titres, ▶ le lance. Albums du catalogue public de Deezer retrouvés sur Qobuz.', __FILE__);
				return array_merge($r, array('html' => $vignettes($t['trouves']), 'total' => count($t['trouves']), 'partiel' => true, 'autres' => $vignettes($t['autres']), 'nombreAutres' => count($t['autres']), 'aChercher' => eversoloRecherche::cle() !== '' ? $t['aChercher'] : array(), 'idArtiste' => $artiste['id'] ?? '', 'suite' => $t['fin'] < count($liste), 'debutSuivant' => $t['fin']));
			}
			log::add('eversolo', 'debug', $this->getHumanName() . ' Qobuz : ' . __('albums non vérifiés, sans réponse de Deezer ou de Qobuz', __FILE__));
		}
		$fin = $debut + eversoloAlbums::PAGE;
		return array_merge($r, array('html' => $vignettes(array_slice($liste, $debut, eversoloAlbums::PAGE)), 'total' => count($liste), 'suite' => $fin < count($liste), 'debutSuivant' => $fin));
	}

	/**
	 * Cherche chez Qobuz, avec la clé Tavily, des albums de l'artiste que leur code-barres n'a pas fait trouver (une recherche chacun, QOBUZ_WEB au plus). Seulement à la demande de l'utilisateur.
	 * @param string $idArtiste chez Deezer ; array $ids albums (aChercher) ; @return array cherches (identifiants des albums cherchés), html (vignettes des albums trouvés), total ; @throws Exception message clair, clé absente
	 */
	public function albumsArtisteChercher($idArtiste, array $ids) {
		$cle = eversoloRecherche::cle();
		if ($cle === '') {
			throw new Exception(__('Il faut une clé de recherche gratuite, à enregistrer dans la configuration du plugin', __FILE__));
		}
		$artiste = $this->lireRecherche('Deezer', function () use ($idArtiste) { return eversoloAlbums::artisteParId($idArtiste); });
		$albums = $artiste === null ? array() : $this->lireRecherche('Deezer', function () use ($artiste) { return eversoloAlbums::albumsDeezer($artiste['id']); });
		$albums = array_slice(array_values(array_filter($albums, function ($e) use ($ids) { return in_array((string) $e['id'], $ids, true); })), 0, self::QOBUZ_WEB);
		$albums = array_map(function ($e) use ($artiste) { return array('artiste' => $artiste['nom']) + $e; }, $albums);
		$probleme = '';
		$numeros = eversoloRecherche::numerosWeb($albums, $cle, $probleme);
		if ($probleme !== '') {
			log::add('eversolo', 'debug', $this->getHumanName() . ' Qobuz : ' . $probleme);
		}
		if (count($numeros) === 0) {
			throw new Exception($probleme !== '' ? __($probleme, __FILE__) : __('Qobuz ne répond pas', __FILE__));
		}
		$trouves = array_values(array_filter($albums, function ($e) use ($numeros) { return ($numeros[$e['id']] ?? '') !== ''; }));
		foreach ($trouves as &$e) {
			$e['image'] = $e['pochette'] !== '' ? self::urlImageRelais($e['pochette']) : '';
		}
		return array('cherches' => array_map('strval', array_keys($numeros)), 'html' => eversoloAlbums::vignettes($trouves, 'albums'), 'total' => count($trouves));
	}

	/** Pochette d'un album de la bibliothèque, lue sur le lecteur par Jeedom ; @param int $id ; @return string adresse */
	private function urlImageAlbum($id) {
		return 'plugins/eversolo/core/ajax/eversolo.ajax.php?action=imageBiblio&id=' . intval($this->getId()) . '&type=' . eversoloBiblio::IMAGES['album'] . '&n=' . intval($id);
	}

	/** Album ouvert dans cette fenêtre et ses titres ; @param string $service ; string $idAlbum ; @return array id, titre, detail, image, html (lignes des titres), total ; @throws Exception album introuvable */
	public function albumsArtisteAlbum($service, $idAlbum) {
		if ($service === 'applemusic') {
			return $this->appleAlbum(intval($idAlbum));
		}
		if ($service !== 'bibliotheque') {
			return $this->catalogueAlbum($service, $idAlbum);
		}
		$id = intval($idAlbum);
		$brut = $this->getApi()->requete('/ZidooMusicControl/v2/getAlbumMusics', array('id' => $id, 'start' => 0, 'count' => 100));
		$premier = isset($brut['array'][0]) && is_array($brut['array'][0]) ? $brut['array'][0] : null;
		if ($premier === null) {
			throw new Exception(__('Album introuvable dans la bibliothèque', __FILE__));
		}
		$titres = array();
		foreach (eversoloBiblio::lignes($brut, 'titre')['lignes'] as $rang => $l) {
			$titres[] = array('id' => $l['id'], 'idAlbum' => $id, 'titre' => $l['nom'], 'artiste' => (string) ($brut['array'][$rang]['artist'] ?? ''), 'album' => '', 'duree' => $l['duree'] * 1000, 'piste' => $rang + 1, 'pochette' => '');
		}
		$nombre = count($titres) . ' ' . (count($titres) > 1 ? __('titres', __FILE__) : __('titre', __FILE__));
		return array('id' => $id, 'titre' => (string) ($premier['album'] ?? ''), 'detail' => implode(' · ', array_filter(array((string) ($premier['artist'] ?? ''), $nombre))), 'image' => $this->urlImageAlbum($id), 'html' => $this->lignesCatalogue($titres, 'album', ''), 'total' => count($titres));
	}

	/** Lance un album de cette fenêtre, à partir d'un titre ('' : le premier), ou un élément SoundCloud par sa clé ; @throws Exception message clair */
	public function albumsArtisteJouer($service, $idAlbum, $idTitre = '') {
		if ($service === 'bibliotheque') {
			$this->biblioJouer(array('quoi' => 'album', 'album' => intval($idAlbum), 'musique' => intval($idTitre)));
		} elseif ($service === 'soundcloud') {
			$this->lienJouer($idAlbum);
		} elseif ($service === 'applemusic') {
			$this->appleJouer(intval($idAlbum), intval($idTitre));
		} else {
			$this->catalogueJouer($service, $idAlbum, $idTitre);
		}
	}

	/** Durée pendant laquelle l'appel trouvé (ou l'absence d'appel) des styles de la pochette est gardé, en secondes */
	const DELAI_ROUTE_POCHETTE = 86400;

	/**
	 * Styles de la pochette : l'appel est cherché une fois par jour (eversoloApi::chercherStylesPochette),
	 * puis gardé en cache ; la liste de la commande de choix est mise à jour au passage.
	 * @return array liste de array(index, nom, actif), vide si le lecteur n'a pas d'appel connu
	 */
	public function lireStylesPochette($api = null) {
		$api = ($api === null) ? $this->getApi() : $api;
		$route = $this->getCache('routeStylesPochette', null);
		$donnees = null;
		if (!is_numeric($route) || time() - intval($this->getCache('routeStylesPochetteA', 0)) > self::DELAI_ROUTE_POCHETTE) {
			$trouve = $api->chercherStylesPochette();
			$route = $trouve['route'];
			$donnees = $trouve['donnees'];
			$this->setCache('routeStylesPochette', $route);
			$this->setCache('routeStylesPochetteA', time());
			log::add('eversolo', 'debug', $this->getHumanName() . ' styles de la pochette : ' . ($route >= 0 ? eversoloApi::ROUTES_STYLES_POCHETTE[$route][0] : 'aucun appel connu'));
		}
		if (intval($route) < 0) {
			return array();
		}
		$styles = eversoloApi::normaliserStyles($donnees !== null ? $donnees : $api->getStylesPochette(intval($route)));
		$this->majListeStyles('style_pochette_choisir', 'stylesPochette', $styles);
		return $styles;
	}

	/**
	 * Styles de l'écran lus sur le lecteur ; les listes des commandes de choix sont mises à jour au passage.
	 * @return array pochette, vu et spectre : listes de array(index, nom, actif)
	 */
	public function lireStylesEcran() {
		$api = $this->getApi();
		$styles = array('pochette' => array(), 'vu' => array(), 'spectre' => array());
		try {
			$styles['pochette'] = $this->lireStylesPochette($api);
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('styles de la pochette illisibles', __FILE__) . ' : ' . $e->getMessage());
		}
		try {
			$styles['vu'] = eversoloApi::normaliserStyles($api->getStylesVu());
			$this->majListeStyles('style_vu_choisir', 'stylesVu', $styles['vu']);
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('styles des VU-mètres illisibles', __FILE__) . ' : ' . $e->getMessage());
		}
		try {
			$styles['spectre'] = eversoloApi::normaliserStyles($api->getStylesSpectre());
			$this->majListeStyles('style_spectre_choisir', 'stylesSpectre', $styles['spectre']);
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('styles du spectre illisibles', __FILE__) . ' : ' . $e->getMessage());
		}
		return $styles;
	}

	/**
	 * Titres des listes ouvertes depuis la tuile.
	 * @return array type => titre traduit
	 */
	public static function titresListes() {
		return array(
			'file' => __('À suivre', __FILE__),
			'playlists' => __('Playlists de l\'appareil', __FILE__),
			'albums' => __('Albums de l\'artiste', __FILE__),
			'entrees' => __('Entrées', __FILE__),
			'sorties' => __('Sorties', __FILE__),
			'ecran' => __('Écran du lecteur', __FILE__),
			'modes' => __('Mode de lecture', __FILE__),
			'services' => __('Services de streaming', __FILE__),
			'applis' => __('Applications du lecteur', __FILE__),
			'connect' => __('Connect', __FILE__),
			'cloud' => __('Cloud', __FILE__),
			'radios' => __('Radios', __FILE__),
			'podcasts' => __('Podcasts', __FILE__),
			'reglages' => __('Réglages avancés', __FILE__),
			'veille' => __('Écran de veille', __FILE__),
			'paroles' => __('Paroles', __FILE__),
			'favoris' => __('Favoris', __FILE__),
			'bibliotheque' => __('Ma musique', __FILE__),
			'applemusic' => 'Apple Music',
			'qobuz' => 'Qobuz',
			'deezer' => 'Deezer',
			'tidal' => 'TIDAL',
			'highresaudio' => 'HIGHRESAUDIO',
			'soundcloud' => 'SoundCloud',
			'recopie' => __('Recopie de l\'écran', __FILE__),
			'fondu' => __('Fondu de volume entre les pistes', __FILE__),
			'playlistAjout' => __('Ajouter à une playlist de l\'appareil', __FILE__),
			'redemarrer' => __('Redémarrer le lecteur', __FILE__),
		);
	}

	/**
	 * Adresse du relais Jeedom pour une image Internet autorisée (pochette Qobuz, logo de service).
	 * L'hôte et le chemin sont donnés à part, jamais une adresse web entière (un pare-feu peut y voir une attaque).
	 * @param string $url adresse de l'image ; $vignette image réduite pour une liste ; @return string adresse relative à Jeedom
	 */
	public static function urlImageRelais($url, $vignette = false) {
		$image = eversoloApi::decouperImage($url);
		return 'plugins/eversolo/core/ajax/eversolo.ajax.php?action=imageExterne' . ($vignette ? '&vignette=1' : '') . ($image['http'] ? '&http=1' : '')
			. '&hote=' . rawurlencode($image['hote']) . '&chemin=' . str_replace('%2F', '/', rawurlencode($image['chemin']));
	}

	/**
	 * Script commun aux deux affichages : ouvre une liste dans la fenêtre modale native de Jeedom.
	 * Ordinateur : jeeDialog (Jeedom 4.4 et plus). Version mobile et application : fenêtre de la version mobile.
	 * Envoyé avec les scripts communs (eversoloCommun::contenu).
	 */
	public static function scriptOuvrirListe() {
		return "window.eversoloOuvrirListe = function (id, type, titre, nombre) {\n"
			// Réglages avancés illisibles sur cet appareil : un message les remplace
			. "  if (type == 'reglages' && window.eversoloReglagesLisibles && !window.eversoloReglagesLisibles()) type = 'appareil'\n"
			. "  if (document.getElementById('popupDialog') && window.jeedomUtils && typeof jeedomUtils.loadPage == 'function') {\n"
			. "    // Version mobile : fenêtre de Jeedom mobile ; en cas d'échec, repli sur la fenêtre de l'ordinateur\n"
			. "    try {\n"
			// La croix de Jeedom, visible avant l'arrivée du contenu, reste cachée jusqu'à celle du plugin
			. "      window.eversoloCroixAttendre()\n"
			. "      jeedomUtils.loadPage('listes', titre, { id: id, type: type }, 'eversolo', true)\n"
			. "      return\n"
			. "    } catch (e) {\n"
			. "      window.eversoloCroixPrete()\n"
			. "      if (window.console) console.warn('[eversolo] fenêtre mobile impossible (' + type + ')', e)\n"
			. "    }\n"
			. "  }\n"
			. "  var url = 'index.php?v=d&plugin=eversolo&modal=listes&id=' + encodeURIComponent(id) + '&type=' + encodeURIComponent(type)\n"
			// Largeur est la plus petite, large celle permise si les onglets en ont besoin ; hauteur est celle de l'ouverture,
			// plafond la plus grande (eversolo.taille.js suit ensuite le contenu, zéro : jusqu'à la hauteur de l'écran)
			. "  var largeur = Math.min(560, window.innerWidth - 20), large = 640, plafond = null\n"
			. "  var hauteurMax = window.innerHeight - 100\n"
			. "  var hauteur = Math.min(560, hauteurMax)\n"
			. "  if (" . json_encode(self::LISTES_GRILLE) . ".indexOf(type) >= 0 && nombre > 0) {\n"
			. "    // Grilles de boutons : la fenêtre prend la hauteur de ses rangées (case de 104 px, rangée de 82 px)\n"
			. "    // Peu de choix : fenêtre plus étroite (case de 104 px et espace de 10 px)\n"
			. "    // Colonnes équilibrées : 6 choix donnent 3 + 3 plutôt que 4 + 2\n"
			. "    var voulues = nombre <= 4 ? nombre : Math.min(5, Math.ceil(nombre / 2))\n"
			. "    large = largeur = Math.min(640, window.innerWidth - 20, Math.max(360, voulues * 114 + 42))\n"
			. "    plafond = 0\n"
			. "    var colonnes = Math.max(1, Math.floor((largeur - 42) / 114))\n"
			. "    hauteur = Math.min(hauteurMax, Math.ceil(nombre / colonnes) * 82 + 110)\n"
			// Streaming : services configurés, historique du lecteur, services non configurés (grisés)
			. "    if (type == 'services') { hauteur = Math.min(hauteurMax, hauteur + 2 * 82 + 3 * 34 + 150 + 320); large = largeur = Math.max(largeur, Math.min(window.innerWidth - 20, 560)); plafond = hauteur }\n"
			// Catégories Applications, Connect et Cloud : la grille, une consigne et « Revenir au lecteur »
			. "    if (" . json_encode(self::CATEGORIES) . ".indexOf(type) >= 0) { hauteur = Math.min(hauteurMax, hauteur + 170); large = largeur = Math.max(largeur, Math.min(window.innerWidth - 20, 480)) }\n"
			// Fenêtre Radios (navigation Internet Radio) : haute, la liste des stations défile
			. "  } else if (type == 'radios' || type == 'podcasts' || type == 'applemusic' || type == 'soundcloud' || " . json_encode(array_keys(eversoloRecherche::SERVICES)) . ".indexOf(type) >= 0) {\n"
			. "    hauteur = Math.min(hauteurMax, 680)\n"
			// Radios et podcasts : trois champs sur une ligne (pays, style, recherche), qui seraient coupés dans une fenêtre plus étroite
			. "    if (type == 'radios' || type == 'podcasts') largeur = Math.min(window.innerWidth - 20, 640)\n"
			// Réglages avancés : large et haute, le contenu défile (jusqu'à 1180 px, réglages à gauche et courbes sur deux colonnes à droite)
			. "  } else if (type == 'albums') {\n"
			. "    large = largeur = Math.min(window.innerWidth - 20, 860)\n"
			. "    hauteur = Math.min(hauteurMax, 720)\n"
			. "  } else if (type == 'reglages') {\n"
			. "    largeur = Math.min(window.innerWidth - 20, 1000)\n"
			. "    large = 1180; plafond = 0\n"
			. "    hauteur = Math.min(hauteurMax, 640)\n"
			. "  } else if (type == 'favoris') {\n"
			. "    largeur = Math.min(window.innerWidth - 20, 640)\n"
			. "    large = 800\n"
			. "    hauteur = Math.min(hauteurMax, 640)\n"
			. "  } else if (type == 'paroles' || type == 'bibliotheque' || type == 'playlistAjout') {\n"
			. "    large = 620\n"
			. "    hauteur = Math.min(hauteurMax, 560)\n"
			. "  } else if (type == 'recopie') {\n"
			. "    large = largeur = Math.min(window.innerWidth - 20, 760)\n"
			. "    hauteur = Math.min(hauteurMax, 520); plafond = 0\n"
			. "  } else if (type == 'appareil') {\n"
			. "    large = largeur = Math.min(window.innerWidth - 20, 420)\n"
			. "    hauteur = Math.min(hauteurMax, 200)\n"
			. "  } else if (type == 'veille') {\n"
			. "    large = largeur = Math.min(window.innerWidth - 20, 480)\n"
			. "    hauteur = Math.min(hauteurMax, 400); plafond = 0\n"
			. "  } else if (type == 'ecran') {\n"
			. "    // Écran : 4 colonnes au plus (Pochette, VU-mètres, Spectre, Accueil) ; avec la colonne molette, 3 cases de plus à droite\n"
			. "    // nombre = 1 : le lecteur a des réglages de molette (colonne de droite)\n"
			. "    large = largeur = Math.min(window.innerWidth - 20, 4 * 114 + 42 + (nombre > 0 ? 3 * 114 + 48 : 0))\n"
			// Trois rangées de boutons (allumage, écran de veille, affichage) et trois d'aperçus de styles (74 px), le reste défile
			. "    hauteur = Math.min(hauteurMax, 3 * 82 + 3 * 74 + 3 * 34 + 110); plafond = 0\n"
			. "  }\n"
			. "  if (typeof jeeDialog != 'undefined' && typeof jeeDialog.dialog == 'function') {\n"
			. "    // Une fenêtre neuve à chaque ouverture : jeeDialog garde sinon la taille de la première\n"
			. "    var ancienne = document.getElementById('md_eversoloListes')\n"
			. "    if (ancienne && ancienne._jeeDialog) ancienne._jeeDialog.destroy()\n"
			. "    else if (ancienne) ancienne.remove()\n"
			// Tuile en plein écran (z-index 1040) : la fenêtre inactive (1019 par défaut) passerait derrière elle ;
			// 1045 la garde devant, et le core la monte à 1110 quand elle est active
			// Plein écran seulement sur une fenêtre étroite (Jeedom le force quand le navigateur se déclare téléphone, par exemple Safari en mode iPhone)
			. "    var options = { id: 'md_eversoloListes', title: titre, contentUrl: url, width: largeur + 'px', height: hauteur + 'px', fullScreen: window.innerWidth < 500 }\n"
			. "    if (document.querySelector('.evs-carte.evs-plein')) options.zIndex = 1045\n"
			. "    jeeDialog.dialog(options)\n"
			. "    window.eversoloTaille({ largeur: largeur, largeurMax: large, plafond: plafond === null ? hauteur : plafond || 100000 })\n"
			. "  } else if (window.jQuery && jQuery('[id=md_modal]').length) {\n"
			. "    jQuery('[id=md_modal]').dialog({ title: titre, width: largeur, height: hauteur }).load(url).dialog('open')\n"
			. "  }\n"
			. "};\n";
	}

	/** Version des styles et scripts communs, selon les fichiers du plugin et la langue de Jeedom ; lue une fois par requête */
	public static function versionCommun() {
		static $version = null;
		if ($version === null) {
			$version = eversoloCommun::version((string) config::byKey('language', 'core', 'fr_FR'));
		}
		return $version;
	}

	/** Script qui charge une partie commune (voir eversoloCommun::PARTIES) dans la tuile ou la fenêtre */
	public static function chargeurCommun($partie) {
		return eversoloCommun::chargeur($partie, self::versionCommun());
	}

	/** Partie commune demandée par le navigateur, textes traduits ; @return string script */
	public static function contenuCommun($partie) {
		return eversoloCommun::contenu($partie, $partie === 'fenetres' ? '' : self::scriptOuvrirListe(), function ($texte, $chemin) {
			return translate::exec($texte, $chemin);
		});
	}

	/** La recopie de l'écran du lecteur est-elle activée (option d'équipement expérimentale) ? */
	public function recopieActive() {
		return $this->tuileDuPlugin() && $this->getConfiguration('recopieEcran', 'non') === 'oui';
	}

	/** Les paroles de secours LRCLIB sont-elles activées (option d'équipement) ? */
	public function lrclibActif() {
		return $this->tuileDuPlugin() && $this->getConfiguration('parolesLrclib', 'non') === 'oui';
	}

	/**
	 * Contenu de la fenêtre « Recopie de l'écran » : zone d'image 2:1, pastille d'état, boutons (Retour, Accueil, volume,
	 * texte, relancer, plein écran) et messages d'erreur. Les boutons de commande n'existent que si « Touches et toucher » est
	 * autorisé et si l'utilisateur peut exécuter des commandes. Le navigateur se connecte lui-même au lecteur : l'adresse du lecteur
	 * ne figure que dans le script de la fenêtre, jamais dans un journal.
	 */
	private function htmlRecopie($h, $message) {
		if (!$this->recopieActive()) {
			return $message(__('La recopie de l\'écran est désactivée dans les options de l\'équipement (Paramètres avancés expérimentaux).', __FILE__));
		}
		$commandes = $this->recopieCommandes();
		$bouton = function ($cle, $icone, $libelle, $court = false) use ($h) {
			return '<button type="button" data-role="none" class="evs-rc-bt' . ($court ? ' evs-rc-court' : '') . '" data-evs-rc="' . $cle . '" title="' . $h($libelle) . '" aria-label="' . $h($libelle) . '">'
				. '<svg viewBox="0 0 24 24" aria-hidden="true">' . $icone . '</svg><span>' . $h($libelle) . '</span></button>';
		};
		$icones = array(
			'retour' => '<path d="M15 18l-6-6 6-6"/>',
			'accueil' => '<path d="M3 11l9-7 9 7v9h-6v-6H9v6H3z"/>',
			'vol-' => '<path d="M5 9h4l5-4v14l-5-4H5z"/><path d="M17 12h4"/>',
			'vol+' => '<path d="M5 9h4l5-4v14l-5-4H5z"/><path d="M17 12h4M19 10v4"/>',
			'texte' => '<rect x="2" y="6" width="20" height="12" rx="2"/><path d="M6 10h0M10 10h0M14 10h0M18 10h0M7 14h10"/>',
			'relancer' => '<path d="M4 4v6h6M20 20v-6h-6"/><path d="M5 15a8 8 0 0 0 14 1M19 9A8 8 0 0 0 5 8"/>',
			'plein' => '<path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/>',
		);
		$outils = '';
		if ($commandes) {
			$outils .= $bouton('retour', $icones['retour'], __('Retour', __FILE__), true) . $bouton('accueil', $icones['accueil'], __('Accueil', __FILE__))
				. $bouton('vol-', $icones['vol-'], __('Vol −', __FILE__), true) . $bouton('vol+', $icones['vol+'], __('Vol +', __FILE__), true) . $bouton('texte', $icones['texte'], __('Texte', __FILE__));
		}
		$outils .= '<span class="evs-rc-esp"></span>' . $bouton('relancer', $icones['relancer'], __('Relancer', __FILE__)) . $bouton('plein', $icones['plein'], __('Plein écran', __FILE__));
		// Message seul, montré par le script quand Jeedom est ouvert hors du réseau local (aucune connexion n'est alors tentée)
		$distant = '<div data-evs-rc-distant hidden>' . $message(__('La recopie de l\'écran ne fonctionne qu\'en réseau local. Vous êtes à distance (4G, 5G) ou vous passez par l\'adresse externe de Jeedom. Connectez cet appareil au réseau du lecteur, ou au VPN, puis ouvrez Jeedom par son adresse locale (http).', __FILE__)) . '</div>';
		return $distant . '<div class="evs-rc" data-evs-recopie>'
			. '<div class="evs-rc-tete"><span class="evs-rc-etat" data-evs-rc-etat="att">● ' . $h(__('Connexion…', __FILE__)) . '</span></div>'
			. '<div class="evs-rc-ecran"><video class="evs-rc-video" muted playsinline autoplay></video><span class="evs-rc-doigt" hidden></span>'
			. '<button type="button" data-role="none" class="evs-rc-bt evs-rc-sortie" data-evs-rc="sortir-plein" aria-label="' . $h(__('Quitter le plein écran', __FILE__)) . '">✕</button>'
			. '<div class="evs-rc-voile" hidden><b data-evs-rc-titre></b><span data-evs-rc-detail></span><span class="evs-rc-voile-bt">'
			. '<button type="button" data-role="none" class="evs-rc-bt" data-evs-rc="reessayer" hidden>' . $h(__('Réessayer', __FILE__)) . '</button>'
			. '<button type="button" data-role="none" class="evs-rc-bt" data-evs-rc="ouvrir" hidden>' . $h(__('Ouvrir la page du lecteur', __FILE__)) . '</button>'
			. '<button type="button" data-role="none" class="evs-rc-bt" data-evs-rc="allumer" hidden>' . $h(__('Allumer l\'écran', __FILE__)) . '</button></span></div></div>'
			. '<div class="evs-rc-outils">' . $outils . '</div>'
			. ($commandes ? '<div class="evs-rc-texte" hidden><input type="text" maxlength="200" placeholder="' . $h(__('Texte à écrire sur le lecteur', __FILE__)) . '" aria-label="' . $h(__('Texte à écrire sur le lecteur', __FILE__)) . '">'
				. '<button type="button" data-role="none" class="evs-rc-bt" data-evs-rc="envoyer-texte">' . $h(__('Envoyer', __FILE__)) . '</button>'
				. '<button type="button" data-role="none" class="evs-rc-bt" data-evs-rc="effacer-texte" title="' . $h(__('Effacer un caractère', __FILE__)) . '">⌫</button></div>' : '')
			. '<p class="evs-rc-diag" data-evs-rc-diag></p>'
			. '<p class="evs-rc-aide">' . $h($commandes
				? __('Clic = toucher · glisser ou molette = défiler. « Texte » écrit dans un champ de recherche du lecteur.', __FILE__)
				: __('Image seule : les commandes sont désactivées.', __FILE__)) . '</p></div>';
	}

	/**
	 * Le navigateur est-il hors du réseau local, d'après les adresses reçues par le serveur ? Une IPv4 publique suffit (4G, 5G, accès externe) ;
	 * une adresse de VPN (100.64.0.0/10) compte comme locale ; une IPv6 ne dit rien (un appareil de la maison en a une publique). Rien n'est journalisé.
	 * @param array $serveur $_SERVER ; @return bool
	 */
	public static function navigateurDistant(array $serveur) {
		foreach (array('REMOTE_ADDR', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR') as $cle) {
			foreach (explode(',', (string) ($serveur[$cle] ?? '')) as $ip) {
				$ip = preg_replace('/^::ffff:/i', '', trim($ip));
				if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false
					&& (ip2long($ip) & 0xFFC00000) !== ip2long('100.64.0.0')) {
					return true;
				}
			}
		}
		return false;
	}

	/** La recopie peut-elle envoyer touchers et touches ? (option « Touches et toucher » et droit d'exécution) */
	private function recopieCommandes() {
		return $this->getConfiguration('recopieTouches', 'oui') === 'oui' && $this->hasRight('x');
	}

	/**
	 * Script de la fenêtre de recopie : charge jmuxer (MIT) puis le client (eversolo.recopie.js), avec l'adresse du lecteur,
	 * la qualité et le droit de commande. @return string JavaScript exécuté dans la fenêtre (variable m = contenu de la fenêtre)
	 */
	private function scriptRecopie() {
		$client = @file_get_contents(__DIR__ . '/../template/eversolo.recopie.js');
		$config = array(
			'id' => intval($this->getId()),
			'hote' => trim((string) $this->getConfiguration('ip', '')),
			'port' => 9599,
			'commandes' => $this->recopieCommandes(),
			'distant' => self::navigateurDistant($_SERVER),
			'qualite' => $this->getConfiguration('recopieQualite', 'auto') === 'fluide' ? 'fluide' : 'auto',
		);
		// Point-virgule initial : le script précédent se termine sans point-virgule et « ( » serait lu comme un appel
		// jmuxer (MIT) est inclus dans le script de la fenêtre : aucun fichier à charger (le navigateur ne peut pas le refuser)
		$jmuxer = @file_get_contents(__DIR__ . '/../template/vendor/jmuxer.min.js');
		$entete = ($jmuxer === false) ? '' : "if (!window.JMuxer) { (function () {" . $jmuxer . "\n}).call(window) }\n";
		return ';' . $entete . '(function (m, cfg) {' . ($client === false ? '' : $client) . "\n})(m, " . json_encode($config) . ");\n";
	}

	/** Allume l'écran du lecteur depuis la fenêtre de recopie (même appel que la commande « Allumer l'écran »). @throws Exception si l'appel échoue */
	public function recopieAllumer() {
		if (!$this->recopieActive()) {
			throw new Exception(__('La recopie de l\'écran est désactivée.', __FILE__));
		}
		$this->getApi()->setEcran(true);
		$this->setCache('ecranSeulEteint', false);
		$this->checkAndUpdateCmd('ecran', 1);
	}

	/**
	 * Adresse IPv4 du lecteur pour l'autorisation du serveur web (recopie), ou '' si elle n'est pas une IPv4 valide.
	 * @return string
	 */
	private function ipPourCsp() {
		$ip = trim((string) $this->getConfiguration('ip', ''));
		return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ? $ip : '';
	}

	/**
	 * Le serveur web de Jeedom autorise-t-il le navigateur à se connecter au lecteur (recopie de l'écran) ? Lecture seule
	 * du fichier de sécurité d'Apache (sans droits root). @return string 'oui', 'non', 'inconnu' (fichier absent ou illisible, autre serveur web)
	 */
	public function etatCsp() {
		$ip = $this->ipPourCsp();
		$fichier = '/etc/apache2/conf-available/security.conf';
		if ($ip === '' || !is_readable($fichier)) {
			return 'inconnu';
		}
		foreach ((array) @file($fichier) as $ligne) {
			if (strpos($ligne, 'Content-Security-Policy') !== false) {
				return strpos($ligne, 'ws://' . $ip . ':9599') !== false ? 'oui' : 'non';
			}
		}
		return 'inconnu';
	}

	/**
	 * Ajoute ws://IP-du-lecteur:9599 au connect-src de la politique de sécurité d'Apache (script resources/autoriser_csp.sh lancé avec sudo,
	 * sauvegarde, test de la configuration et retour en arrière si Apache la refuse). Administrateur seulement (contrôlé par l'appelant).
	 * @return string message à afficher ; @throws Exception si l'autorisation n'a pas pu être posée
	 */
	public function autoriserCsp() {
		$ip = $this->ipPourCsp();
		if ($ip === '') {
			throw new Exception(__('L\'adresse IP du lecteur doit être une adresse IPv4 valide (enregistrez l\'équipement).', __FILE__));
		}
		$sudo = class_exists('system') ? system::getCmdSudo() : 'sudo ';
		$commande = $sudo . 'bash ' . escapeshellarg(__DIR__ . '/../../resources/autoriser_csp.sh') . ' ' . escapeshellarg($ip) . ' appliquer 2>&1';
		log::add('eversolo', 'info', 'Autorisation du serveur web pour la recopie : lancement du script (sudo, sauvegarde, test Apache, rechargement)');
		$sortie = array();
		$code = 0;
		exec($commande, $sortie, $code);
		$mot = strtok(trim((string) end($sortie)), ' ');
		// sudo refusé (pas de droit sudo pour l'utilisateur web, mot de passe demandé) : le script n'a pas été lancé, sa sortie est celle de sudo
		if ($code !== 0 && stripos(implode(' ', $sortie), 'sudo') !== false && ($mot === false || !in_array($mot, array('OK', 'DEJA', 'NON_APACHE', 'SANS_CSP', 'FORMAT', 'PAS_ROOT', 'ECHEC_TEST', 'ECHEC_RECHARGE', 'IP_INVALIDE'), true))) {
			$mot = 'PAS_ROOT';
		}
		// Journal : résultat, code de sortie et réponse brute (adresse du lecteur masquée, 300 caractères au plus) ; niveau erreur si l'autorisation a échoué
		$brut = substr(str_replace($ip, 'IP_DU_LECTEUR', trim(implode(' | ', $sortie))), 0, 300);
		$reussi = ($mot === 'OK' || $mot === 'DEJA');
		log::add('eversolo', $reussi ? 'info' : 'error', 'Autorisation du serveur web pour la recopie : résultat ' . ($mot === false || $mot === '' ? 'aucune réponse' : $mot) . ' (code ' . $code . ') ; réponse : ' . $brut . ($reussi ? ' ; état après : ' . $this->etatCsp() : ''));
		$messages = array(
			'OK' => __('Autorisation ajoutée et serveur web rechargé. Rechargez la page de Jeedom dans le navigateur (Ctrl/Cmd + Maj + R).', __FILE__),
			'DEJA' => __('L\'autorisation était déjà en place.', __FILE__),
			'NON_APACHE' => __('Le fichier de sécurité d\'Apache est introuvable (autre serveur web, Docker ?). Suivez la documentation pour ajouter l\'autorisation à la main.', __FILE__),
			'SANS_CSP' => __('Le serveur web n\'envoie pas de politique de sécurité dans ce fichier : suivez la documentation.', __FILE__),
			'FORMAT' => __('La politique de sécurité n\'a pas le format attendu : rien n\'a été modifié. Suivez la documentation.', __FILE__),
			'PAS_ROOT' => __('Jeedom n\'a pas le droit de modifier le serveur web (sudo refusé). Suivez la documentation pour le faire en SSH.', __FILE__),
			'ECHEC_TEST' => __('Apache a refusé la nouvelle configuration : le fichier d\'origine a été remis, rien n\'a changé.', __FILE__),
			'ECHEC_RECHARGE' => __('Apache n\'a pas pu se recharger : le fichier d\'origine a été remis.', __FILE__),
			'IP_INVALIDE' => __('L\'adresse IP du lecteur n\'est pas valide.', __FILE__),
		);
		if ($mot === 'OK' || $mot === 'DEJA') {
			return $messages[$mot];
		}
		throw new Exception(isset($messages[$mot]) ? $messages[$mot] : __('L\'autorisation n\'a pas pu être ajoutée (voir le journal eversolo). Suivez la documentation.', __FILE__));
	}

	/**
	 * Retire de la politique de sécurité d'Apache l'adresse de ce lecteur (script resources/retirer_csp.sh avec sudo : test de la configuration, retour en arrière).
	 * Administrateur seulement (contrôlé par l'appelant). @return string message à afficher ; @throws Exception si rien n'a pu être retiré
	 */
	public function retirerCsp() {
		$ip = $this->ipPourCsp();
		if ($ip === '') {
			throw new Exception(__('L\'adresse IP du lecteur doit être une adresse IPv4 valide (enregistrez l\'équipement).', __FILE__));
		}
		$mot = eversoloSauvegarde::scriptApache($ip);
		$messages = array(
			'OK' => __('Autorisation retirée du serveur web. La recopie de l\'écran ne fonctionne plus pour ce lecteur.', __FILE__),
			'RIEN' => __('Il n\'y avait plus rien à retirer.', __FILE__),
			'ECHEC_TEST' => __('Apache a refusé la nouvelle configuration : le fichier d\'origine a été remis, rien n\'a changé.', __FILE__),
			'ECHEC_RECHARGE' => __('Apache n\'a pas pu se recharger : le fichier d\'origine a été remis.', __FILE__),
		);
		if ($mot === 'OK' || $mot === 'RIEN') {
			return $messages[$mot];
		}
		throw new Exception($messages[$mot] ?? __('L\'autorisation n\'a pas pu être retirée : Jeedom n\'a sans doute pas le droit de modifier le serveur web. Suivez la documentation.', __FILE__));
	}

	/** Le thème de la molette est-il « Off » (premier thème du DMP-A10, index 0) ? */
	public static function themeEstOff(array $theme) {
		return (isset($theme['tag']) && (string) $theme['tag'] === '0') || (isset($theme['nom']) && strcasecmp(trim((string) $theme['nom']), 'Off') === 0);
	}

	/** Repère court d'un thème de la molette : « Off », ou le numéro à la fin de son nom (« Thème 7 » donne « 7 ») ; '' si le nom n'a pas de numéro */
	public static function repereTheme(array $theme) {
		if (self::themeEstOff($theme)) {
			return __('Off', __FILE__);
		}
		return preg_match('/(\d{1,3})\s*$/', (string) (isset($theme['nom']) ? $theme['nom'] : ''), $m) ? $m[1] : '';
	}

	/** Vrai si le thème actif de la molette est « Off » (écran de la molette éteint) */
	public function themeMoletteOffActif() {
		if (!$this->aCapacite('themeMolette')) {
			return false;
		}
		foreach ((array) $this->getCache('themesMolette', array()) as $theme) {
			if (is_array($theme) && !empty($theme['actif'])) {
				return self::themeEstOff($theme);
			}
		}
		return false;
	}

	/**
	 * Nombre de services d'une fenêtre (entrée : groupe streaming ou radio ; sortie : entier) d'après le dernier relevé,
	 * non configurés compris puisqu'ils sont affichés grisés (taille de la fenêtre, bouton Radio)
	 */
	public function nombrePlateformes($groupe) {
		$groupes = $this->plateformesAffichees();
		$liste = isset($groupes[$groupe]) ? $groupes[$groupe] : array();
		return count($liste);
	}

	/** Petit logo d'un service dans un onglet : image du lecteur, remplacée par l'icône du plugin si elle manque ; @param array $p service (tag, icone) ; @return string HTML */
	private function visuelService(array $p) {
		$icone = self::svgIcone(eversoloServices::iconeService($p['tag']));
		if ((string) $p['icone'] === '') {
			return '<span class="evs-rb-ico">' . $icone . '</span>';
		}
		return '<img src="plugins/eversolo/core/ajax/eversolo.ajax.php?action=iconeReglage&id=' . intval($this->getId()) . '&nom=' . rawurlencode($p['icone']) . '" alt="" loading="lazy" onerror="this.nextElementSibling.hidden=false;this.remove()">'
			. '<span class="evs-rb-ico" hidden>' . $icone . '</span>';
	}

	/** Services de podcasts en haut de leur fenêtre, même s'il n'y en a qu'un : celui que la fenêtre utilise d'abord, puis les autres (Spreaker se choisit) ; @return string HTML */
	private function ongletsPodcasts() {
		$h = function ($t) { return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8'); };
		$utilise = null;
		$autres = array();
		foreach ($this->plateformesAffichees() as $liste) {
			foreach (is_array($liste) ? $liste : array() as $p) {
				if (!is_array($p) || !isset($p['tag']) || eversoloApi::typeService($p['tag']) !== 'podcast') {
					continue;
				}
				if ($p['tag'] === 'podcastsdk') {
					$utilise = $p;
				} else {
					$autres[] = $p;
				}
			}
		}
		$seul = $utilise === null;
		$utilise = $utilise !== null ? $utilise : array('tag' => 'podcastsdk', 'nom' => 'Podcast', 'icone' => '');
		// Spreaker se choisit comme une radio : ses émissions s'affichent dans la même fenêtre
		$spreaker = count(array_filter($autres, function ($p) { return $p['tag'] === 'spreakersdk' && !empty($p['configure']); })) > 0;
		$joue = $spreaker && $this->valeurInfo('origine') === 'Spreaker';
		$onglet = function ($p, $service, $actif) use ($h, $joue) {
			return '<button type="button" data-role="none" class="evs-rb-og evs-rb-choix' . ($actif ? ' evs-rb-on' : '') . '" data-evs-pc-service="' . $service . '"' . ($joue && $service === 'spreaker' ? ' data-evs-pc-joue="1"' : '') . ' aria-pressed="' . ($actif ? 'true' : 'false') . '" title="' . $h($p['nom']) . '">' . $this->visuelService($p) . $h($p['nom']) . '</button>';
		};
		// Podcast masqué ou absent : Spreaker reste seul
		$onglets = $spreaker ? ($seul ? '' : $onglet($utilise, '', true)) : '<span class="evs-rb-og evs-rb-on" aria-current="true">' . $this->visuelService($utilise) . $h($utilise['nom']) . '</span>';
		foreach ($autres as $p) {
			if ($spreaker && $p['tag'] === 'spreakersdk') {
				$onglets .= $onglet($p, 'spreaker', false);
				continue;
			}
			$precision = !empty($p['configure']) ? __('à ouvrir depuis l\'appli Eversolo', __FILE__) : __('non configuré', __FILE__);
			$onglets .= '<span class="evs-rb-og' . (empty($p['configure']) ? ' evs-rb-off' : '') . '" title="' . $h($p['nom'] . ' (' . $precision . ')') . '">' . $this->visuelService($p) . $h($p['nom']) . '</span>';
		}
		return '<div class="evs-rb-onglets">' . $onglets . '</div>';
	}

	/** La liste des services a-t-elle été lue sans qu'il reste un service de streaming à afficher ? @return bool */
	private function streamingVide() {
		$lus = $this->getCache('plateformes', array());
		return is_array($lus) && !empty($lus['streaming']) && $this->nombrePlateformes('streaming') == 0;
	}

	/** Noms des radios intégrées au lecteur, en minuscules (dernier relevé) */
	private function nomsRadios() {
		$groupes = $this->getCache('plateformes', array());
		$noms = array();
		foreach ((is_array($groupes) && isset($groupes['radio']) && is_array($groupes['radio'])) ? $groupes['radio'] : array() as $p) {
			$noms[] = mb_strtolower((string) $p['nom']);
		}
		return $noms;
	}

	/** Nombre d'éléments de la liste d'une commande de choix */
	private function nombreChoix($logicalId) {
		$cmd = $this->getCmd('action', $logicalId);
		return is_object($cmd) ? count(array_filter(explode(';', (string) $cmd->getConfiguration('listValue', '')))) : 0;
	}

	/**
	 * Affichage standard : ajoute à la tuile native les boutons des listes, au format Jeedom.
	 * « À suivre » n'apparaît que s'il y a une file d'attente, « Albums » qu'en lecture locale.
	 */
	private function ajouterBoutonsListes($html) {
		if (!is_string($html) || $html === '') {
			return $html;
		}
		$fin = strrpos($html, '</div>');
		if ($fin === false) {
			return $html;
		}
		$id = intval($this->getId());
		// Pendant une radio, ni « À suivre », ni « Albums », ni « Mode de lecture » (la liste des radios reste dans « Radio »)
		$radio = intval($this->valeurInfo('lecture_radio')) == 1 || intval($this->valeurInfo('lecture_podcast')) == 1;
		$visibles = array(
			'file' => !$radio && ($this->lectureLocale() || intval($this->valeurInfo('file_attente')) == 1),
			// Aussi pendant le streaming, s'il y a un artiste et un service configuré
			'albums' => !$radio && ($this->lectureLocale() || (count($this->albumsServices()) > 1 && trim($this->valeurInfo('artiste')) !== '')),
			'playlists' => $this->nombreChoix('playlist_lancer') > 0,
			// Toujours présent (la fenêtre dit quand il est sans effet : radio, podcast, récepteur)
			'modes' => is_object($this->getCmd('action', 'mode_lecture_choisir')),
			'radios' => $this->nombrePlateformes('radio') > 0,
			'podcasts' => $this->podcastsDisponibles(),
			'reglages' => $this->aCapacite('reglagesAvances'),
			'services' => !$this->streamingVide(),
		);
		// Catégories Applications, Connect et Cloud : bouton présent dès qu'un élément y est choisi, à son nom s'il est seul
		$categories = array();
		foreach (self::CATEGORIES as $categorie) {
			$categories[$categorie] = $this->elementsCategorie($categorie);
			$visibles[$categorie] = count($categories[$categorie]) > 0;
		}
		$icones = array('applis' => 'fas fa-mobile-alt', 'connect' => 'fas fa-rss', 'cloud' => 'fas fa-cloud', 'modes' => 'fas fa-redo', 'file' => 'fas fa-list', 'playlists' => 'fas fa-stream', 'albums' => 'fas fa-compact-disc', 'entrees' => 'fas fa-sign-in-alt', 'sorties' => 'fas fa-sign-out-alt', 'ecran' => 'fas fa-tv', 'services' => 'fas fa-th-large', 'radios' => 'fas fa-broadcast-tower', 'podcasts' => 'fas fa-microphone', 'reglages' => 'fas fa-sliders-h');
		$libelles = array('modes' => __('Mode de lecture', __FILE__), 'file' => __('À suivre', __FILE__), 'playlists' => __('Playlists', __FILE__), 'albums' => __('Albums', __FILE__), 'entrees' => __('Entrées', __FILE__), 'sorties' => __('Sorties', __FILE__), 'ecran' => __('Écran', __FILE__), 'services' => __('Streaming', __FILE__), 'applis' => __('Applications', __FILE__), 'connect' => __('Connect', __FILE__), 'cloud' => __('Cloud', __FILE__), 'radios' => __('Radio', __FILE__), 'podcasts' => __('Podcasts', __FILE__), 'reglages' => __('Réglages', __FILE__));
		$nombres = array('playlists' => $this->nombreChoix('playlist_lancer'), 'modes' => count(eversoloApi::MODES_LECTURE), 'entrees' => $this->nombreChoix('source_choisir'), 'sorties' => $this->nombreChoix('sortie_choisir'), 'services' => $this->nombrePlateformes('streaming'), 'radios' => $this->nombrePlateformes('radio'), 'podcasts' => $this->podcastsDisponibles() ? 1 : 0, 'ecran' => $this->aReglagesMolette() ? 1 : 0, 'reglages' => $this->aCapacite('reglagesAvances') ? 1 : 0);
		foreach ($categories as $categorie => $l) {
			$nombres[$categorie] = count($l);
			$libelles[$categorie] = count($l) == 1 ? $l[0]['nom'] : $libelles[$categorie];
		}
		$titres = self::titresListes();
		$boutons = '';
		foreach (self::LISTES as $type) {
			$masque = (isset($visibles[$type]) && !$visibles[$type]) ? 'display:none;' : '';
			$boutons .= '<a class="btn btn-xs btn-default" title="' . htmlspecialchars($titres[$type], ENT_QUOTES, 'UTF-8') . '" data-evs-liste="' . $type . '" data-evs-nombre="' . (isset($nombres[$type]) ? $nombres[$type] : 0) . '" data-evs-titre="' . htmlspecialchars($titres[$type], ENT_QUOTES, 'UTF-8') . '" style="' . $masque . 'margin:0 2px 4px">'
				. '<i class="' . $icones[$type] . '"></i> ' . htmlspecialchars($libelles[$type], ENT_QUOTES, 'UTF-8') . '</a>';
		}
		// Heure du réveil, quand il est actif : simple information
		$heure = $this->valeurInfo('reveil_heure');
		$boutons .= '<span title="' . htmlspecialchars(__('Réveil progressif', __FILE__), ENT_QUOTES, 'UTF-8') . '" data-evs-reveil="1" style="' . ($heure === '' ? 'display:none;' : '') . 'margin:0 6px 4px;font-size:12px;white-space:nowrap"><i class="fas fa-bell"></i> <span>' . htmlspecialchars($heure, ENT_QUOTES, 'UTF-8') . '</span></span>';
		$bloc = '<div class="evs-listes-std" data-evs-eqlogic="' . $id . '" style="padding:4px 4px 6px;text-align:center">' . $boutons . '</div>'
			. '<script>(function () {' . "\n"
			. self::chargeurCommun('listes')
			. "var bloc = document.currentScript ? document.currentScript.previousElementSibling : null\n"
			. "if (!bloc || !bloc.classList.contains('evs-listes-std')) bloc = document.querySelector('.evs-listes-std[data-evs-eqlogic=\"" . $id . "\"]')\n"
			. "if (!bloc) return\n"
			. "bloc.addEventListener('click', function (e) {\n"
			. "  var b = e.target.closest('[data-evs-liste]')\n"
			. "  if (!b) return\n"
			. "  e.preventDefault(); e.stopPropagation()\n"
			. "  window.eversoloOuvrirListe(" . $id . ", b.getAttribute('data-evs-liste'), b.getAttribute('data-evs-titre'), parseInt(b.getAttribute('data-evs-nombre'), 10) || 0)\n"
			. "})\n"
			. "var etat = { local: " . ($this->lectureLocale() ? 'true' : 'false') . ", file: " . (intval($this->valeurInfo('file_attente')) == 1 ? 'true' : 'false') . ", radio: " . ($radio ? 'true' : 'false') . ", artiste: " . ($visibles['albums'] && !$this->lectureLocale() ? 'true' : 'false') . " }\n"
			. "var majBoutons = function () {\n"
			. "  bloc.querySelector('[data-evs-liste=\"file\"]').style.display = (!etat.radio && (etat.local || etat.file)) ? '' : 'none'\n"
			. "  bloc.querySelector('[data-evs-liste=\"albums\"]').style.display = (!etat.radio && (etat.local || etat.artiste)) ? '' : 'none'\n"
			. "}\n"
			. "var suivre = function (cmdId, cle) {\n"
			. "  var f = function (_options) {\n"
			. "    if (!document.body.contains(bloc)) return\n"
			. "    etat[cle] = (_options.value == 1 || _options.display_value == 1)\n"
			. "    majBoutons()\n"
			. "  }\n"
			. "  if (typeof jeedom.cmd.addUpdateFunction == 'function') jeedom.cmd.addUpdateFunction(cmdId, f)\n"
			. "  else jeedom.cmd.update[cmdId] = f\n"
			. "}\n";
		foreach (array('lecture_locale' => 'local', 'file_attente' => 'file', 'lecture_radio' => 'radio') as $logicalId => $cle) {
			$cmd = $this->getCmd('info', $logicalId);
			if (is_object($cmd)) {
				$bloc .= "suivre(" . intval($cmd->getId()) . ", '" . $cle . "')\n";
			}
		}
		$cmd = $this->getCmd('info', 'artiste');
		if (is_object($cmd) && count($this->albumsServices()) > 1) {
			$bloc .= "var majArtiste = function (o) { if (!document.body.contains(bloc)) return; etat.artiste = String(o.value === undefined ? o.display_value : o.value).trim() !== ''; majBoutons() }\n"
				. "if (typeof jeedom.cmd.addUpdateFunction == 'function') jeedom.cmd.addUpdateFunction(" . intval($cmd->getId()) . ", majArtiste)\nelse jeedom.cmd.update[" . intval($cmd->getId()) . "] = majArtiste\n";
		}
		$cmd = $this->getCmd('info', 'reveil_heure');
		if (is_object($cmd)) {
			$bloc .= "var majReveil = function (o) { var b = bloc.querySelector('[data-evs-reveil]'), v = String(o.value === undefined ? o.display_value : o.value); if (!document.body.contains(bloc)) return; b.style.display = v ? '' : 'none'; b.querySelector('span').textContent = v; window.eversoloReveilBulle(b, " . intval($id) . ", " . json_encode(__('Réveil progressif', __FILE__)) . ", v, o.prochain) }\n"
				. "majReveil({ value: " . json_encode($heure) . ", prochain: " . json_encode($this->reveilProchain()) . " })\n"
				. "if (typeof jeedom.cmd.addUpdateFunction == 'function') jeedom.cmd.addUpdateFunction(" . intval($cmd->getId()) . ", majReveil)\nelse jeedom.cmd.update[" . intval($cmd->getId()) . "] = majReveil\n";
		}
		$bloc .= '})()</script>';
		return substr($html, 0, $fin) . $bloc . substr($html, $fin);
	}

	/**
	 * Contenu de la fenêtre « Écran de veille » (économiseur d'écran du lecteur) : durée, mode et trois interrupteurs.
	 * Lus sur le lecteur ; visibles mais grisés avec « Lecture seule » (« Empêcher l'écran de veille » reste actif : c'est une option du plugin).
	 * @param callable $section titre de section avec info-bulle ; $h échappement HTML ; @return string HTML
	 * @throws Exception lecteur injoignable (la fenêtre affiche alors « Lecture de la liste impossible »)
	 */
	private function htmlVeille($section, $h) {
		$veille = $this->getApi()->lireVeille();
		$modifiable = $this->ecranModifiable();
		$aide = __('Économiseur d\'écran du lecteur. Chaque changement est envoyé au lecteur puis relu. Pour que l\'écran ne soit jamais noir : durée « 3 heures » et un mode d\'horloge ou d\'images (pas « Éteindre l\'écran »), car le lecteur n\'a pas de réglage « jamais ».', __FILE__);
		if (!$modifiable) {
			$aide .= ' ' . self::texteLectureSeule();
		}
		$libelles = array(
			'empecher' => array(__('Empêcher l\'écran de veille', __FILE__), __('Oui : le plugin réveille l\'écran 1 min avant la durée réglée ci-dessous (touche « écran allumé », sans clignotement), pour que l\'écran de veille ne démarre jamais. L\'écran éteint volontairement n\'est pas rallumé. Non : le lecteur gère seul.', __FILE__)),
			'duree' => array(__('Durée avant l\'écran de veille', __FILE__), __('Temps sans action avant que l\'écran de veille démarre.', __FILE__)),
			'mode' => array(__('Mode', __FILE__), __('Ce que le lecteur affiche pendant l\'écran de veille (horloge, images, ou écran éteint).', __FILE__)),
			'conseils' => array(__('Compte à rebours de 10 s avant', __FILE__), __('Affiche un compte à rebours de 10 secondes avant d\'entrer dans l\'écran de veille.', __FILE__)),
			'album' => array(__('Accès à l\'album pendant la veille', __FILE__), __('Permet à l\'écran de veille (défilement et bascule d\'albums) d\'afficher les détails de l\'album en le touchant.', __FILE__)),
			'volume' => array(__('Réveil au réglage du volume', __FILE__), __('L\'écran s\'allume tout seul quand on règle le volume.', __FILE__)),
		);
		// Même dessin que les Réglages avancés (DSP) : liste = bouton « valeur ▾ » qui déplie les choix, oui/non = interrupteur
		$html = $section(__('Écran de veille', __FILE__), $aide) . '<div class="evs-reg evs-veille"><div class="evs-reg-liste">';
		$ligne = function ($cle, $controle) use ($libelles, $h) {
			return '<div class="evs-reg-l" data-evs-veille-l="' . $cle . '"><span class="evs-reg-n"><span class="evs-reg-t" title="' . $h($libelles[$cle][0]) . '">' . $h($libelles[$cle][0]) . '</span>'
				. '<span class="evs-reg-i" tabindex="0" role="note" data-i="' . $h($libelles[$cle][1]) . '" aria-label="' . $h($libelles[$cle][1]) . '">i</span></span>'
				. '<span class="evs-reg-ctl">' . $controle . '</span></div>';
		};
		// Option du plugin, en premier ; l'heure du prochain réveil s'affiche dessous quand elle est active
		$empecher = $this->optionOui('veilleEmpecher', 0);
		if ($empecher && intval($this->getCache('veilleDureeS', 0)) <= 0) {
			$this->setCache('veilleDureeS', eversoloApi::dureeVeilleSecondes($veille));
		}
		$html .= $ligne('empecher', '<button type="button" data-role="none" class="evs-reg-inter' . ($empecher ? ' on' : '') . '" data-evs-veille="empecher" role="switch" aria-checked="' . ($empecher ? 'true' : 'false') . '" aria-label="' . $h($libelles['empecher'][0]) . '"' . ($this->hasRight('w') ? '' : ' disabled') . '></button>');
		$prochain = $this->prochainReveilEcran();
		$html .= '<div class="evs-reg-l evs-veille-prochain"' . ($prochain === '' ? ' hidden' : '') . '><span>' . $h(__('Prochain réveil vers', __FILE__)) . ' <b data-evs-veille-prochain>' . $h($prochain) . '</b></span></div>';
		foreach (array('duree', 'mode') as $cle) {
			$choix = array();
			$courant = '';
			foreach ($veille[$cle]['choix'] as $c) {
				$choix[] = array('index' => intval($c['index']), 'titre' => (string) $c['titre']);
				if ($c['index'] === $veille[$cle]['courant']) {
					$courant = (string) $c['titre'];
				}
			}
			$html .= $ligne($cle, '<button type="button" data-role="none" class="evs-reg-sel" data-evs-veille="' . $cle . '" data-evs-courant="' . intval($veille[$cle]['courant']) . '" data-evs-choix="' . $h(json_encode($choix, JSON_UNESCAPED_UNICODE)) . '" aria-haspopup="listbox" aria-expanded="false" aria-label="' . $h($libelles[$cle][0]) . '"' . ($modifiable ? '' : ' disabled') . '><span>' . $h($courant) . '</span></button>');
		}
		foreach (array('conseils', 'album', 'volume') as $cle) {
			if ($veille['interrupteurs'][$cle] === null) {
				continue;
			}
			$actif = $veille['interrupteurs'][$cle];
			$html .= $ligne($cle, '<button type="button" data-role="none" class="evs-reg-inter' . ($actif ? ' on' : '') . '" data-evs-veille="' . $cle . '" role="switch" aria-checked="' . ($actif ? 'true' : 'false') . '" aria-label="' . $h($libelles[$cle][0]) . '"' . ($modifiable ? '' : ' disabled') . '></button>');
		}
		return $html . '</div></div><p class="evs-veille-etat" aria-live="polite"></p>';
	}

	/**
	 * Écrit un réglage de l'écran de veille (durée, mode ou interrupteur) et renvoie la relecture du lecteur.
	 * Droit d'exécution exigé, refusé avec « Lecture seule » ; le réglage et la valeur sont vérifiés contre les listes du lecteur.
	 * @return array ok, veille (relecture), format ; @throws Exception modification non autorisée, réglage ou valeur refusés
	 */
	public function veilleEcrire($cle, $valeur) {
		// « Empêcher l'écran de veille » est une option du plugin (rien n'est écrit sur le lecteur) : droit de modifier l'équipement
		if ($cle === 'empecher') {
			if (!$this->hasRight('w')) {
				throw new Exception(__('401 - Accès non autorisé', __FILE__));
			}
			$this->setConfiguration('veilleEmpecher', $valeur === 'on' ? '1' : '0');
			$this->save(true);
			$this->setCache('veilleReveilA', time());
			eversolo::signalerChangementEquipements();
			$veille = $this->getApi()->lireVeille();
			$this->setCache('veilleDureeS', eversoloApi::dureeVeilleSecondes($veille));
			$this->setCache('veilleDureeLue', time());
			$veille['interrupteurs']['empecher'] = $valeur === 'on';
			return array('ok' => true, 'veille' => $veille, 'prochain' => $this->prochainReveilEcran());
		}
		if (!$this->ecranModifiable()) {
			throw new Exception(self::texteLectureSeule());
		}
		$cleFormat = 'eversolo::reglagesFormat' . intval($this->getId());
		$connu = (string) cache::byKey($cleFormat)->getValue('');
		$format = in_array($connu, array('true', 'num'), true) ? $connu : 'true';
		$resultat = $this->getApi()->ecrireVeille((string) $cle, (string) $valeur, $format);
		if ($resultat['ok'] && isset($resultat['format']) && $resultat['format'] !== $connu && in_array((string) $cle, array('conseils', 'album', 'volume'), true)) {
			cache::set($cleFormat, $resultat['format'], 0);
		}
		log::add('eversolo', 'info', $this->getHumanName() . ' ' . __('écran de veille modifié', __FILE__) . ' : ' . $cle . ' (' . ($resultat['ok'] ? 'relu' : 'écart') . ')');
		if (isset($resultat['veille']) && is_array($resultat['veille'])) {
			$this->setCache('veilleDureeS', eversoloApi::dureeVeilleSecondes($resultat['veille']));
			$this->setCache('veilleDureeLue', time());
			$resultat['veille']['interrupteurs']['empecher'] = $this->optionOui('veilleEmpecher', 0);
		}
		$resultat['prochain'] = $this->prochainReveilEcran();
		return $resultat;
	}

	/**
	 * Script de la fenêtre « Écran de veille » : envoie chaque changement au lecteur puis affiche la valeur relue.
	 * @param int $idEq identifiant de l'équipement ; @return string JavaScript (sans « # »)
	 */
	public static function scriptVeille($idEq) {
		return ";(function () {\n"
			. "  var etat = m.querySelector('.evs-veille-etat')\n"
			. "  var dire = function (t) { if (etat) etat.textContent = t }\n"
			// Relecture du lecteur : texte de la liste et position des interrupteurs
			. "  var appliquer = function (v) {\n"
			. "    ;['duree', 'mode'].forEach(function (k) {\n"
			. "      var b = m.querySelector('.evs-reg-sel[data-evs-veille=\\\"' + k + '\\\"]'); if (!b || !v[k]) return\n"
			. "      b.setAttribute('data-evs-courant', v[k].courant)\n"
			. "      ;(v[k].choix || []).forEach(function (c) { if (c.index === v[k].courant) b.querySelector('span').textContent = c.titre })\n"
			. "    })\n"
			. "    ;['empecher', 'conseils', 'album', 'volume'].forEach(function (k) {\n"
			. "      var b = m.querySelector('.evs-reg-inter[data-evs-veille=\\\"' + k + '\\\"]'); if (!b || v.interrupteurs[k] == null) return\n"
			. "      b.classList.toggle('on', !!v.interrupteurs[k]); b.setAttribute('aria-checked', v.interrupteurs[k] ? 'true' : 'false')\n"
			. "    })\n"
			. "  }\n"
			. "  var envoyer = function (cle, valeur, controle) {\n"
			. "    var corps = new URLSearchParams()\n"
			. "    corps.append('action', 'veilleEcrire'); corps.append('id', " . json_encode($idEq) . "); corps.append('cle', cle); corps.append('valeur', valeur)\n"
			. "    controle.disabled = true; dire(" . json_encode(__('Envoi au lecteur…', __FILE__)) . ")\n"
			. "    fetch('plugins/eversolo/core/ajax/eversolo.ajax.php', { method: 'POST', credentials: 'same-origin', body: corps })\n"
			. "      .then(function (r) { return r.json() })\n"
			. "      .then(function (r) {\n"
			. "        if (!r || r.state != 'ok') { dire(r && r.result ? String(r.result) : " . json_encode(__('Échec de l\'envoi.', __FILE__)) . "); return }\n"
			. "        appliquer(r.result.veille)\n"
			. "        var pr = m.querySelector('.evs-veille-prochain'); if (pr && r.result.prochain !== undefined) { pr.hidden = !r.result.prochain; pr.querySelector('b').textContent = r.result.prochain }\n"
			. "        dire(r.result.ok ? " . json_encode(__('Réglage enregistré sur le lecteur.', __FILE__)) . " : " . json_encode(__('Le lecteur n\'a pas pris la valeur demandée.', __FILE__)) . ")\n"
			. "      })\n"
			. "      .catch(function () { dire(" . json_encode(__('Échec de l\'envoi.', __FILE__)) . ") })\n"
			. "      .then(function () { controle.disabled = false })\n"
			. "  }\n"
			. "  m.addEventListener('click', function (e) {\n"
			. "    var zone = e.target.closest('.evs-veille'); if (!zone) return\n"
			. "    var s = e.target.closest('.evs-reg-sel')\n"
			. "    if (s && !s.disabled) {\n"
			. "      e.preventDefault()\n"
			. "      var liste = [], rang = -1; try { liste = JSON.parse(s.getAttribute('data-evs-choix')) } catch (x) {}\n"
			. "      liste.forEach(function (c, i) { if (String(c.index) === s.getAttribute('data-evs-courant')) rang = i })\n"
			// Liste ouverte par-dessus la fenêtre (eversolo.menus.js)
			. "      window.eversoloMenuOuvrir(m, s, s.getAttribute('aria-label'), liste.map(function (c) { return { texte: c.titre } }), rang, function (i) { envoyer(s.getAttribute('data-evs-veille'), String(liste[i].index), s) })\n"
			. "      return\n"
			. "    }\n"
			. "    var b = e.target.closest('.evs-reg-inter')\n"
			. "    if (b && !b.disabled) { e.preventDefault(); envoyer(b.getAttribute('data-evs-veille'), b.getAttribute('aria-checked') == 'true' ? 'off' : 'on', b) }\n"
			. "  })\n"
			. "})()\n";
	}

	/**
	 * Rangées de titres d'une liste du lecteur (récemment écoutés, file précédente), chacune avec un bouton de relance.
	 * @param array $titres titres normalisés (eversoloApi::normaliserMorceaux) ; $mode recents|file ; $fichier fichier de la file ; @return string HTML échappé
	 */
	public static function htmlMorceaux(array $titres, $mode, $fichier = '') {
		$h = function ($texte) {
			return htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8');
		};
		$html = '';
		foreach ($titres as $t) {
			$filtre = $t['service'] !== '' ? $t['service'] : __('Autres', __FILE__);
			$image = $t['pochette'] !== '' ? '<img class="evs-lh-image" src="' . $h(self::urlImageRelais($t['pochette'], true)) . '" alt="" loading="lazy" onerror="this.style.visibility=\'hidden\'">'
				: '<span class="evs-lh-image evs-lh-icone"><i class="fas fa-music" aria-hidden="true"></i></span>';
			$detail = trim($t['artiste'] . ($t['service'] !== '' ? ' · ' . $t['service'] : ''), ' ·');
			$html .= '<button type="button" data-role="none" class="evs-lh-ligne" data-evs-relancer="' . intval($t['id']) . '" data-evs-mode="' . $h($mode) . '" data-evs-piste="' . $h($t['piste']) . '" data-evs-file="' . $h($fichier) . '" data-evs-service="' . $h($filtre) . '"' . ($mode === 'file' ? ' data-evs-artiste="' . $h($t['artiste']) . '" data-evs-album="' . $h($t['album']) . '"' : '') . ' title="' . $h(__('Relancer', __FILE__) . ' ' . $t['titre']) . '">'
				. $image . '<span class="evs-lh-texte"><b>' . $h($t['titre']) . '</b><small>' . $h($detail) . '</small></span>'
				. '<span class="evs-lh-duree">' . $h(self::dureeTexte($t['duree'])) . '</span><i class="fas fa-play evs-lh-lancer" aria-hidden="true"></i></button>';
		}
		return $html;
	}

	/** Périmètres de l'historique du lecteur : fichiers locaux (fenêtre Ma musique) ou streaming (fenêtre Services) */
	const PERIMETRES_HISTO = array('local', 'streaming');

	/**
	 * Garde les titres du périmètre : « local » = bibliothèque du lecteur, « streaming » = tout le reste, sauf les épisodes de podcasts
	 * (Podcast et Spreaker ont leur historique dans la fenêtre Podcasts) ; @return array titres
	 */
	public static function titresDuPerimetre(array $titres, $perimetre) {
		return array_values(array_filter($titres, function ($t) use ($perimetre) {
			if (in_array($t['service'], array('Podcast', 'Spreaker'), true)) {
				return false;
			}
			return ($t['service'] === 'Bibliothèque') === ($perimetre === 'local');
		}));
	}

	/** Les 200 titres récents du lecteur, du cache s'il est frais ; @param eversoloApi $api ; @return array titres (normaliserMorceaux) */
	private function titresRecents($api) {
		$cache = $this->getCache('recentsLecteur', null);
		// Préchargé par le démon (relu à chaque changement de titre) : valable 30 min ; sinon 1 min
		if (is_array($cache) && isset($cache['le'], $cache['titres']) && time() - intval($cache['le']) < (!empty($cache['demon']) ? 1800 : 60)) {
			return $cache['titres'];
		}
		$tous = $api->recemmentEcoutes(0, 200)['titres'];
		$this->setCache('recentsLecteur', array('le' => time(), 'titres' => $tous));
		return $tous;
	}

	/** Place d'un service parmi les filtres : ordre des icônes de la fenêtre ; @param string $nom ; array $ordre noms de la grille ; @return int 1000 si absent */
	private static function rangService($nom, array $ordre) {
		$n = mb_strtolower($nom);
		foreach (array_values($ordre) as $i => $o) {
			$o = mb_strtolower((string) $o);
			if ($o !== '' && (strpos($o, $n) !== false || strpos($n, $o) !== false)) {
				return $i;
			}
		}
		return 1000;
	}

	/**
	 * Section « Historique du lecteur » : onglets « Récemment écoutés » (filtre par service) et « Files précédentes ».
	 * Limitée à un périmètre (local : fenêtre Ma musique ; streaming : fenêtre Services) ; les 200 récents sont lus
	 * d'un coup puis triés. Tout est lu sur le lecteur. les services présents seulement dans les files sont ajoutés ensuite (servicesDesFiles).
	 * @param callable $section titre de section ; $h échappement ; $perimetre local|streaming ; $ordre noms des services dans l'ordre de la grille
	 * @return string HTML ; @throws Exception lecteur injoignable
	 */
	private function htmlHistoriqueLecteur($section, $h, $perimetre = 'streaming', array $ordre = array()) {
		$perimetre = in_array($perimetre, self::PERIMETRES_HISTO, true) ? $perimetre : 'streaming';
		$api = $this->getApi();
		$tous = $this->titresRecents($api);
		$recents = self::titresDuPerimetre($tous, $perimetre);
		$files = $this->filesDeLecture($perimetre);
		$aide = $perimetre === 'local'
			? __('Fichiers de la bibliothèque écoutés récemment et files de lecture précédentes, tenus par le lecteur lui-même. Toucher un titre le relance.', __FILE__)
			: __('Titres de streaming écoutés et files de lecture précédentes, tenus par le lecteur lui-même. Toucher un titre le relance.', __FILE__);
		$html = $section(__('Historique du lecteur', __FILE__), $aide)
			. '<div class="evs-lh evs-lh-histo" data-evs-lh-perimetre="' . $h($perimetre) . '">'
			. '<div class="evs-lh-onglets" role="tablist">'
			. '<button type="button" data-role="none" role="tab" data-evs-lh-onglet="recents" aria-selected="true">' . $h(__('Récemment écoutés', __FILE__)) . '</button>'
			. '<button type="button" data-role="none" role="tab" data-evs-lh-onglet="files" aria-selected="false"' . (count($files) === 0 ? ' disabled' : '') . '>' . $h(__('Files de lecture', __FILE__)) . '</button></div>'
			. '<div data-evs-lh-panneau="recents">';
		if ($perimetre === 'streaming') {
			// Filtres construits d'après les services présents (un nouveau service apparaît tout seul), dans l'ordre des icônes de la fenêtre
			$noms = array();
			foreach ($recents as $t) {
				$noms[$t['service'] !== '' ? $t['service'] : __('Autres', __FILE__)] = true;
			}
			$noms = array_map('strval', array_keys($noms));
			usort($noms, function ($a, $b) use ($ordre) { return (self::rangService($a, $ordre) - self::rangService($b, $ordre)) ?: strcmp($a, $b); });
			$html .= '<div class="evs-lh-puces"><button type="button" data-role="none" data-evs-lh-filtre="tous" aria-pressed="true">' . $h(__('Tous', __FILE__)) . '</button>';
			foreach ($noms as $nom) {
				$html .= '<button type="button" data-role="none" data-evs-lh-filtre="' . $h($nom) . '" data-evs-lh-rang="' . self::rangService($nom, $ordre) . '" aria-pressed="false">' . $h($nom) . '</button>';
			}
			$html .= '</div>';
		}
		if (count($recents) === 0) {
			$html .= '<p class="evs-lh-vide">' . $h(__('Aucun titre écouté récemment.', __FILE__)) . '</p>';
		}
		$html .= '<div class="evs-lh-liste" data-evs-lh-liste="recents">' . self::htmlMorceaux($recents, 'recents') . '</div>'
			. '<p class="evs-lh-vide" data-evs-lh-filtre-vide hidden>' . $h(__('Aucun titre de ce service dans l\'historique.', __FILE__)) . '</p>';
		$html .= '</div><div data-evs-lh-panneau="files" hidden><div class="evs-lh-puces">';
		foreach ($files as $f) {
			$html .= '<button type="button" data-role="none" data-evs-lh-file="' . $h($f['fichier']) . '" aria-pressed="false">' . $h($f['nom']) . '</button>';
		}
		return $html . '</div><div class="evs-lh-liste" data-evs-lh-liste="files"></div></div><p class="evs-lh-etat" aria-live="polite"></p></div>';
	}

	/**
	 * Files montrées dans l'historique : la file en cours si elle a des titres du périmètre (une file relancée y passe et quitte les files précédentes),
	 * puis les files précédentes. @param string $perimetre local|streaming ; @return array liste de [nom, fichier] ; fichier '' : file en cours
	 */
	public function filesDeLecture($perimetre = 'streaming') {
		$api = $this->getApi();
		$files = array();
		try {
			if (count(self::titresDuPerimetre($api->titresDeFile(''), $perimetre)) > 0) {
				$files[] = array('nom' => __('En cours', __FILE__), 'fichier' => '');
			}
		} catch (Exception $e) {
			// File en cours illisible : les files précédentes suffisent
		}
		try {
			foreach ($api->filesPrecedentes() as $n => $f) {
				$files[] = array('nom' => sprintf(__('File %d', __FILE__), $n + 1), 'fichier' => $f['fichier']);
			}
		} catch (Exception $e) {
			// Files précédentes illisibles : la file en cours suffit
		}
		return $files;
	}

	/**
	 * Titres d'une file précédente pour la fenêtre Services ou Ma musique (appel ajax) ; périmètre local|streaming : seuls les titres de ce périmètre.
	 * @param string $fichier fichier de la file, '' : file en cours ; $perimetre local|streaming ; @return array html, total, suite
	 */
	public function historiqueLecteur($fichier, $perimetre = 'streaming') {
		$titres = self::titresDuPerimetre($this->getApi()->titresDeFile((string) $fichier), $perimetre);
		return array('html' => self::htmlMorceaux($titres, 'file', (string) $fichier), 'total' => count($titres), 'suite' => count($titres));
	}

	/**
	 * Historique du lecteur lu en différé : onglet « Historique » de Ma musique (local) ou section de la fenêtre Services (streaming).
	 * @param string $perimetre local|streaming ; array $ordre noms des services de la grille ; @return string HTML échappé ; @throws Exception lecteur injoignable
	 */
	public function historiqueHtml($perimetre = 'local', array $ordre = array()) {
		$h = function ($t) {
			return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8');
		};
		// Fenêtre Services : son titre de section est déjà affiché ; Ma musique : l'aide sert d'en-tête à l'onglet
		$section = function ($titre, $aide = '') use ($h, $perimetre) {
			return $aide !== '' && $perimetre === 'local' ? '<p class="evs-lh-note">' . $h($aide) . '</p>' : '';
		};
		return $this->htmlHistoriqueLecteur($section, $h, $perimetre === 'streaming' ? 'streaming' : 'local', $ordre);
	}

	/** Titres montrés au plus par service dans servicesDesFiles */
	const MAX_TITRES_FILES = 600;

	/**
	 * Services de streaming trouvés dans les files de lecture et absents des récents (le lecteur n'y inscrit pas Amazon Music ni SoundCloud) :
	 * aucun nom fixé d'avance ; titres sans doublon, chacun garde sa file pour la relance.
	 * La file en cours d'abord, pour que la liste garde les mêmes titres après une relance ; titres rangés sous le nom de leur playlist ou album.
	 * @param array $ordre noms des services de la grille ; @return array liste de [nom, rang, html, total], dans l'ordre des filtres
	 */
	public function servicesDesFiles(array $ordre = array()) {
		$api = $this->getApi();
		$connus = array_flip(array_column($this->titresRecents($api), 'service'));
		$groupes = array();
		$vus = array();
		foreach ($this->filesDeLecture() as $f) {
			try {
				$titres = self::titresDuPerimetre($api->titresDeFile($f['fichier']), 'streaming');
			} catch (Exception $e) {
				continue;
			}
			foreach (array_unique(array_column($titres, 'service')) as $nom) {
				if ($nom === '' || isset($connus[$nom])) {
					continue;
				}
				$siens = array_values(array_filter($titres, function ($t) use ($nom) { return $t['service'] === $nom; }));
				$origine = self::nomDeFile($siens, $f['fichier']);
				foreach ($siens as $t) {
					$cle = $t['piste'] !== '' ? $t['piste'] : $t['titre'] . '|' . $t['artiste'];
					if (isset($vus[$nom][$cle]) || (isset($vus[$nom]) && count($vus[$nom]) >= self::MAX_TITRES_FILES)) {
						continue;
					}
					$vus[$nom][$cle] = true;
					$groupes[$nom][$origine] = ($groupes[$nom][$origine] ?? '') . self::htmlMorceaux(array($t), 'file', $f['fichier']);
				}
			}
		}
		$services = array();
		foreach ($groupes as $nom => $listes) {
			$html = '';
			foreach ($listes as $origine => $lignes) {
				$html .= '<p class="evs-lh-origine">' . htmlspecialchars((string) $origine, ENT_QUOTES, 'UTF-8') . '</p>' . $lignes;
			}
			$services[] = array('nom' => (string) $nom, 'rang' => self::rangService((string) $nom, $ordre), 'html' => $html, 'total' => count($vus[$nom]));
		}
		usort($services, function ($a, $b) { return ($a['rang'] - $b['rang']) ?: strcmp($a['nom'], $b['nom']); });
		return $services;
	}

	/**
	 * Nom donné à une file dans l'historique : la playlist ou l'album si tous ses titres en viennent, sinon la date où elle a été remplacée
	 * (le nom du fichier porte l'heure en millisecondes). @param array $titres titres d'un même service ; string $fichier '' : file en cours ; @return string
	 */
	private static function nomDeFile(array $titres, $fichier) {
		$albums = array_unique(array_column($titres, 'album'));
		if (count($albums) === 1 && trim((string) reset($albums)) !== '') {
			return trim((string) reset($albums));
		}
		if (preg_match('/^queue([0-9]{10})[0-9]{3}$/', (string) $fichier, $r) !== 1) {
			return $fichier === '' ? __('File en cours', __FILE__) : __('File précédente', __FILE__);
		}
		return sprintf(__('File du %s', __FILE__), date('d/m, H \h i', intval($r[1])));
	}

	/**
	 * Relance un titre de l'historique du lecteur (récemment écoutés ou file de lecture) ; journalisé sans adresse de flux.
	 * Un titre dont la file a changé de place depuis l'ouverture de la fenêtre est retrouvé là où il est (eversoloApi::retrouverTitre).
	 * @param string $mode recents|file ; $id identifiant du titre ; $piste trackId ; $fichier fichier de la file ; array $infos titre, artiste, album affichés
	 * @return bool vrai si le lecteur a accepté ; @throws Exception titre introuvable ou refusé, en clair
	 */
	public function relancerHistorique($mode, $id, $piste, $fichier, array $infos = array()) {
		$avant = $this->titreAffiche();
		$api = $this->getApi();
		$infos = array('titre' => (string) ($infos['titre'] ?? ''), 'artiste' => (string) ($infos['artiste'] ?? ''), 'album' => (string) ($infos['album'] ?? ''), 'piste' => (string) $piste, 'pochette' => '');
		$lieu = $mode === 'file' ? $api->retrouverTitre((string) $fichier, intval($id), $infos) : null;
		// Un titre Amazon Music ne repart pas de sa file au bout de quelque temps : autres voies essayées
		$amazon = $this->titreAmazonHistorique($api, $mode, intval($id), $infos, $lieu);
		if ($amazon !== null) {
			$this->relancerAmazon($amazon, '', $lieu !== null ? $lieu['fichier'] : '', $lieu !== null ? $lieu['titre']['id'] : 0);
		} elseif ($mode === 'file' && $lieu === null) {
			throw new Exception(__('Le lecteur n\'a plus ce titre : il ne garde que ses quatre dernières files de lecture. Relancez-le depuis son service.', __FILE__));
		} else {
			try {
				if ($mode !== 'file') {
					$api->relancerRecent(intval($id), (string) $piste);
				} elseif ($lieu['fichier'] === '') {
					$api->lirePisteFile($lieu['rang']);
				} else {
					$api->relancerFile($lieu['fichier'], $lieu['titre']['id']);
				}
			} catch (Exception $e) {
				// Code = statut du lecteur quand il refuse ; 0 s'il ne répond pas
				if (intval($e->getCode()) < 400) {
					throw $e;
				}
				log::add('eversolo', 'warning', $this->getHumanName() . ' ' . __('titre de l\'historique refusé', __FILE__) . ' : ' . $e->getMessage());
				throw new Exception(__('Le lecteur n\'a pas pu relancer ce titre. Relancez-le depuis son service.', __FILE__));
			}
		}
		log::add('eversolo', 'info', $this->getHumanName() . ' ' . __('titre de l\'historique relancé', __FILE__) . ' (' . ($mode === 'file' ? 'file' . ($lieu !== null && $lieu['fichier'] === '' ? ' en cours' : '') : 'récents') . ', id ' . intval($id) . ')');
		$this->releverLancement($avant);
		return true;
	}

	/**
	 * Titre Amazon Music de l'historique, reconnu à son numéro (ASIN) et relu sur le lecteur. @param eversoloApi $api ; string $mode, int $id voir relancerHistorique ;
	 * array $infos piste, titre, artiste, album affichés ; array|null $lieu résultat de retrouverTitre ; @return array|null null : pas un titre Amazon Music
	 */
	private function titreAmazonHistorique($api, $mode, $id, array $infos, $lieu) {
		if (preg_match('/^B[A-Z0-9]{9}$/', $infos['piste']) !== 1) {
			return null;
		}
		if ($mode === 'file') {
			// Sorti des files du lecteur : il reste les favoris de l'appareil, d'après ce que la ligne affichait
			$t = $lieu !== null ? $lieu['titre'] : ($infos['titre'] !== '' ? $infos + array('source' => eversoloAmazon::SOURCE) : null);
			return $t !== null && $t['source'] === eversoloAmazon::SOURCE ? array('id' => $t['piste']) + $t : null;
		}
		foreach ($this->titresRecents($api) as $t) {
			if ($t['id'] === $id && $t['source'] === eversoloAmazon::SOURCE) {
				return array('id' => $t['piste']) + $t;
			}
		}
		return null;
	}

	/**
	 * Fenêtre « Paroles » : paroles du titre en cours fournies par le lecteur, qui défilent avec la lecture.
	 * Sans paroles : recherche par le service d'Eversolo, aperçu et enregistrement sur le lecteur (mode modification seulement).
	 * @param callable $section titre de section ; $h échappement ; $message encadré d'information ; @return string HTML
	 */
	private function htmlParoles($section, $h, $message) {
		$titre = $this->getCache('parolesTitre', array());
		$id = is_array($titre) && isset($titre['id']) ? intval($titre['id']) : 0;
		$bluetooth = $this->titreBluetooth();
		$aide = $bluetooth ? __('Paroles cherchées sur LRCLIB d\'après le titre et l\'artiste envoyés par le téléphone. Elles défilent avec la lecture quand la version jouée est reconnue.', __FILE__)
			: __('Paroles fournies par le lecteur (Qobuz, Apple Music et bibliothèque). Elles défilent avec la lecture quand elles sont synchronisées.', __FILE__);
		// Origine des paroles (à côté de l'info-bulle) : « Lecteur » ou « LRCLIB » (mise à jour par le script) ; roue d'attente pendant la recherche LRCLIB
		$origine = '<span class="evs-par-origine" data-evs-origine hidden><i class="evs-par-roue" aria-hidden="true"></i><span></span></span><span class="evs-par-mode" data-evs-mode hidden></span><span class="evs-par-notes" data-evs-notes hidden></span>';
		$entete = preg_replace('~(</div>|</legend>)$~', $origine . '$1', $section(__('Paroles', __FILE__), $aide));
		$police = self::POLICES_PAROLES[$this->getConfiguration('parolesPolice', 'theme')] ?? 'inherit';
		$taille = intval($this->getConfiguration('parolesTaille', '22'));
		$taille = ($taille >= 16 && $taille <= 36) ? $taille : 22;
		$html = $entete . '<div class="evs-lh evs-par" style="--evs-par-police:' . $h($police) . ';--evs-par-taille:' . $taille . 'px" data-evs-titre-ouvert="' . $h($this->valeurInfo('titre')) . '">'
			. ($this->getConfiguration('modeKaraoke', 'non') === 'oui' ? '' : '<div class="evs-par-entete"><b>' . $h($this->valeurInfo('titre')) . '</b><small>' . $h($this->valeurInfo('artiste')) . '</small></div>')
			. $this->htmlKaraoke($h);
		// Sans identifiant de morceau côté lecteur, LRCLIB reste possible (titre et artiste connus) ; sinon rien à chercher
		$lrclibPossible = $this->lrclibActif() && trim($this->valeurInfo('titre')) !== '' && trim($this->valeurInfo('artiste')) !== '';
		if ($id <= 0 && !$lrclibPossible) {
			return $html . $message(__('Aucun titre en cours.', __FILE__)) . '</div>';
		}
		$brut = $id > 0 ? (string) $this->getApi()->lireParoles($id, isset($titre['type']) ? intval($titre['type']) : 3, isset($titre['dureeMs']) ? intval($titre['dureeMs']) : 0) : '';
		$lignes = eversoloApi::analyserLrc($brut);
		if (count($lignes) > 0) {
			$html .= '<div class="evs-par-lignes" data-evs-par-sync="1" data-evs-origine-texte="' . $h(__('Lecteur', __FILE__)) . '" data-evs-origine-mode="' . (preg_match('/<\d{1,3}:\d{2}(?:[.:]\d{1,3})?>/', $brut) === 1 ? 'mot' : 'ligne') . '">';
			foreach ($lignes as $l) {
				$html .= '<p data-evs-t="' . intval($l[0]) . '">' . ($l[1] === '' ? '&nbsp;' : $h($l[1])) . '</p>';
			}
			return $html . '</div></div>';
		}
		// Message d'état gardé dans l'info-bulle de l'en-tête (à côté de l'origine des paroles)
		if (!$bluetooth) {
			$html .= '<span hidden data-evs-note="' . $h(__('Pas de paroles pour ce titre sur le lecteur.', __FILE__)) . '"></span>';
		}
		// Paroles de secours LRCLIB, chargées après l'ouverture de la fenêtre (option d'équipement)
		if ($lrclibPossible) {
			$html .= '<p class="evs-par-lrclib evs-attente" data-evs-lrclib="1" hidden></p>'
				. '<div class="evs-par-lignes" data-evs-par-lrclib-lignes hidden></div>';
		}
		if (is_array($titre) && !empty($titre['recherche'])) {
			$modifiable = $this->reglagesModifiables();
			$html .= '<div class="evs-par-recherche"><button type="button" data-role="none" class="evs-lh-bouton" data-evs-par-chercher>' . $h(__('Chercher les paroles', __FILE__)) . '</button>'
				. '<div class="evs-lh-liste evs-par-candidats"></div><div class="evs-par-lignes evs-par-apercu" hidden></div>'
				. '<button type="button" data-role="none" class="evs-lh-bouton" data-evs-par-enregistrer hidden disabled data-evs-autorise="' . ($modifiable ? '1' : '0') . '" title="' . $h($modifiable ? __('Enregistre ces paroles sur le lecteur pour ce titre.', __FILE__) : __('Choisissez « Autoriser la modification » dans les options de l\'équipement pour enregistrer sur le lecteur.', __FILE__)) . '">'
				. $h(__('Enregistrer sur le lecteur', __FILE__)) . '</button></div>';
		}
		return $html . '<p class="evs-lh-etat" aria-live="polite"></p></div>';
	}

	/**
	 * Pochette d'un titre de « À suivre » : image de service relayée par Jeedom, ou fichier de la bibliothèque lu sur le lecteur.
	 * @param array $m titre de listeFileAttente ; @return string adresse relative à Jeedom, '' sans pochette
	 */
	private function imageTitre(array $m) {
		if (($m['pochette'] ?? '') !== '') {
			return self::urlImageRelais($m['pochette'], true);
		}
		return empty($m['idBiblio']) ? '' : 'plugins/eversolo/core/ajax/eversolo.ajax.php?action=imageBiblio&id=' . intval($this->getId()) . '&type=4&n=' . intval($m['idBiblio']);
	}

	/**
	 * Pochette d'une playlist de l'appareil : celle de son premier morceau (relais, ou type 4), sinon l'image de la playlist (type 8).
	 * @param array $p playlist de listePlaylists(true) ; @return string adresse relative à Jeedom
	 */
	private function imagePlaylist(array $p) {
		if ($p['pochette'] !== '') {
			return self::urlImageRelais($p['pochette'], true);
		}
		return 'plugins/eversolo/core/ajax/eversolo.ajax.php?action=imageBiblio&id=' . intval($this->getId())
			. ($p['idTitre'] > 0 ? '&type=4&n=' . intval($p['idTitre']) : '&type=8&n=' . intval($p['id'])) . '&v=' . intval($p['morceaux']);
	}

	/** Nombre de morceaux en toutes lettres ; @param int $n ; @return string « 1 morceau », « 12 morceaux » */
	private static function nombreMorceaux($n) {
		return intval($n) . ' ' . (intval($n) > 1 ? __('morceaux', __FILE__) : __('morceau', __FILE__));
	}

	/**
	 * Ligne d'une playlist dans la fenêtre « Ajouter à une playlist » (à l'ouverture, puis relue après un ajout).
	 * @param array $p playlist de listePlaylists(true) ; @return string HTML du bouton (affichage template ou standard)
	 */
	private function lignePlaylistAjout(array $p) {
		$h = function ($texte) { return htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8'); };
		$template = $this->getConfiguration('affichage', 'standard') !== 'standard';
		$image = '<span class="evs-liste-image evs-liste-icone"><i class="fas fa-stream" aria-hidden="true"></i><img class="evs-liste-image evs-liste-sup" src="' . $h($this->imagePlaylist($p)) . '" alt="" loading="lazy" onerror="this.remove()"></span>';
		return '<button type="button" data-role="none" class="' . ($template ? 'evs-liste-ligne' : 'list-group-item') . '" data-evs-ajout-pl="' . intval($p['id']) . '" title="' . $h(__('Ajouter à', __FILE__) . ' ' . $p['nom']) . '">'
			. ($template ? $image . '<span class="evs-liste-texte"><b>' . $h($p['nom']) . '</b><small>' . $h(self::nombreMorceaux($p['morceaux'])) . '</small></span>' : '<b>' . $h($p['nom']) . '</b> <small>(' . $h(self::nombreMorceaux($p['morceaux'])) . ')</small> ')
			. '<i class="fas fa-plus evs-liste-lancer" aria-hidden="true"></i></button>';
	}

	/**
	 * Titres de « À suivre » pour le mode karaoké de la fenêtre Paroles (sans jeton ; avec leur pochette).
	 * @return array liste de array(titre, sous, droite, valeur, image) ; vide si la source n'a pas de file
	 */
	public function fileKaraoke() {
		$sortie = array();
		foreach (array_values($this->listeFileAttente()) as $n => $m) {
			$sortie[] = array('titre' => (string) $m['titre'], 'sous' => (string) $m['artiste'], 'droite' => self::dureeTexte($m['duree']), 'valeur' => (isset($m['index']) ? intval($m['index']) : $n) + 1, 'image' => $this->imageTitre($m));
		}
		return $sortie;
	}

	/**
	 * Playlists de l'appareil pour le mode karaoké de la fenêtre Paroles (avec leur pochette).
	 * @return array liste de array(titre, sous, droite, valeur, image) ; valeur = identifiant de la playlist
	 */
	public function playlistsKaraoke() {
		$sortie = array();
		foreach ($this->listePlaylists(true) as $p) {
			$sortie[] = array('titre' => (string) $p['nom'], 'sous' => intval($p['morceaux']) . ' ' . __('morceaux', __FILE__), 'droite' => '', 'valeur' => intval($p['id']), 'image' => $this->imagePlaylist($p));
		}
		return $sortie;
	}

	/** Adresse de la pochette en cours pour une page Jeedom (relais Jeedom pour une pochette servie par le lecteur) ; '' si aucune */
	private function urlPochetteCourante() {
		$url = $this->valeurInfo('pochette');
		$base = 'http://' . $this->getConfiguration('ip', '') . ':' . intval($this->getConfiguration('port', eversoloApi::PORT_DEFAUT)) . '/';
		if ($url === '' || strpos($url, $base) !== 0) {
			return $url;
		}
		return $this->urlPochetteRelais() . '&v=' . base_convert(sprintf('%u', crc32($url)), 10, 36);
	}

	/**
	 * Ligne de commandes du mode karaoké (option d'équipement) au-dessus des paroles : mini pochette, précédent, lecture/pause, suivant,
	 * barre de temps, volume − / +. Boutons petits ; les commandes passent par jeedom.cmd.execute (script de la fenêtre).
	 * En Bluetooth, ni mode de lecture, ni « À suivre » (ceux du lecteur, sans effet sur le téléphone), et la barre de temps ne se déplace pas.
	 * @param callable $h échappement ; @return string HTML ('' si l'option est désactivée)
	 */
	private function htmlKaraoke($h) {
		if ($this->getConfiguration('modeKaraoke', 'non') !== 'oui') {
			return '';
		}
		$pochette = $this->urlPochetteCourante();
		$bluetooth = $this->titreBluetooth();
		$bouton = function ($action, $icone, $titre) use ($h) {
			return '<button type="button" data-role="none" class="evs-kar-b" data-evs-kar="' . $action . '" title="' . $h($titre) . '" aria-label="' . $h($titre) . '"><i class="fas fa-' . $icone . '"></i></button>';
		};
		return '<div class="evs-kar" data-evs-karaoke>' . ($pochette !== '' ? '<img class="evs-kar-img" alt="" src="' . $h($pochette) . '" onerror="this.hidden=true">' : '')
			. '<div class="evs-kar-col"><div class="evs-par-entete"><b>' . $h($this->valeurInfo('titre')) . '</b><small>' . $h($this->valeurInfo('artiste')) . '</small>' . $this->htmlSourceKaraoke($h) . '</div><div class="evs-kar-l1">'
			. $bouton('precedent', 'step-backward', __('Précédent', __FILE__)) . str_replace('evs-kar-b"', 'evs-kar-b evs-kar-play"', $bouton('lecture', 'play', __('Lecture / pause', __FILE__))) . $bouton('suivant', 'step-forward', __('Suivant', __FILE__)) . ($bluetooth ? '' : '<span class="evs-kar-sep"></span>' . $bouton('mode', 'long-arrow-alt-right', __('Mode de lecture : dans l\'ordre / aléatoire', __FILE__)))
			. '<span class="evs-kar-sep"></span>'
			. $bouton('volume_baisser', 'minus', __('Volume −', __FILE__)) . '<span class="evs-kar-t evs-kar-vol" data-evs-kar-vol></span>' . $bouton('volume_monter', 'plus', __('Volume +', __FILE__)) . ($bluetooth ? '' : '<span class="evs-kar-sep"></span>' . $bouton('file', 'list', __('À suivre : choisir un autre titre', __FILE__))) . '<span class="evs-kar-sep"></span>' . $bouton('playlist', 'stream', __('Playlists de l\'appareil', __FILE__)) . '</div>'
			. '<div class="evs-kar-l2"><span class="evs-kar-t" data-evs-kar-pos title="' . $h(__('Temps écoulé / temps restant (clic pour changer)', __FILE__)) . '"></span>'
			. '<div class="evs-kar-barre" ' . ($bluetooth ? 'style="cursor:default" title="' . $h(__('En Bluetooth, le déplacement dans le morceau se fait sur le téléphone', __FILE__)) . '"' : 'data-evs-kar-barre title="' . $h(__('Cliquer pour se déplacer dans le morceau', __FILE__)) . '"') . '><div class="evs-kar-rempli" data-evs-kar-rempli></div></div>'
			. '<span class="evs-kar-t" data-evs-kar-duree></span></div></div></div><div class="evs-kar-file" data-evs-kar-file hidden></div>';
	}

	/**
	 * Petite icône de la source de la piste (Qobuz, Apple Music…, ou icône « musique locale » pour un fichier de la bibliothèque)
	 * à droite du titre de la ligne karaoké ; le nom de la source est en info-bulle.
	 * @param callable $h échappement ; @return string HTML ('' si la source est inconnue)
	 */
	private function htmlSourceKaraoke($h) {
		$nom = trim((string) $this->valeurInfo('origine'));
		$local = intval($this->valeurInfo('lecture_locale')) == 1 || $nom === 'Bibliothèque';
		if ($local) {
			return '<span class="evs-kar-src" title="' . $h(__('Musique locale (bibliothèque du lecteur)', __FILE__)) . '"><svg aria-hidden="true" focusable="false"><use href="' . $h(self::urlIcones()) . '#evs-musique-locale"></use></svg></span>';
		}
		if ($nom === '' || in_array($nom, array('Bluetooth', 'DLNA'), true)) {
			return '';
		}
		$symbole = eversoloApi::symboleService('', $nom);
		if ($symbole !== '') {
			return '<span class="evs-kar-src" title="' . $h($nom) . '"><svg aria-hidden="true" focusable="false"><use href="' . $h(self::urlIcones($symbole)) . '#' . $h($symbole) . '"></use></svg></span>';
		}
		// Service sans icône du plugin : logo servi par le lecteur, relayé par Jeedom
		return '<span class="evs-kar-src" title="' . $h($nom) . '"><img alt="" src="plugins/eversolo/core/ajax/eversolo.ajax.php?action=iconeService&id=' . intval($this->getId()) . '&v=' . rawurlencode($nom) . '" onerror="this.parentNode.hidden=true"></span>';
	}

	/** Titre en cours (identifiant, titre, artiste) mémorisé au dernier relevé, pour la recherche de paroles ; @throws Exception aucun titre */
	private function parolesTitreCourant() {
		$titre = $this->getCache('parolesTitre', array());
		if (!is_array($titre) || empty($titre['id'])) {
			throw new Exception(__('Aucun titre en cours', __FILE__));
		}
		return array('id' => intval($titre['id']), 'titre' => $this->valeurInfo('titre'), 'artiste' => $this->valeurInfo('artiste'));
	}

	/** Cherche des paroles pour le titre en cours (service d'Eversolo) ; @return array candidats [index, chanteur, titre, duree] */
	public function parolesChercher() {
		$t = $this->parolesTitreCourant();
		return $this->getApi()->chercherParoles($t['id'], $t['titre'], $t['artiste']);
	}

	/** Le titre en cours vient-il d'un téléphone en Bluetooth (dernier relevé) ? @return bool */
	private function titreBluetooth() {
		return $this->valeurInfo('origine') === 'Bluetooth';
	}

	/**
	 * Paroles de secours du titre en cours, lues sur LRCLIB (option « Paroles de secours » ; cache commun, sans le démon).
	 * En Bluetooth, la durée vient de Deezer (option) ; sans elle, LRCLIB donne la version la plus probable, ou le texte seul.
	 * @return array etat ('trouve' | 'absent' | 'instrumental' | 'erreur' | 'inactif'), lignes [ms, texte] (ms -1 : non synchronisées), synchro (bool),
	 * note (explication, '' sinon), attend (bool : la durée du titre Bluetooth peut encore arriver)
	 */
	public function parolesLrclib() {
		if (!$this->lrclibActif()) {
			return array('etat' => 'inactif', 'lignes' => array(), 'synchro' => false);
		}
		$titre = $this->getCache('parolesTitre', array());
		$duree = is_array($titre) && isset($titre['dureeMs']) ? intval(round(intval($titre['dureeMs']) / 1000)) : 0;
		if ($duree <= 0) {
			// Durée absente du relevé (Qobuz) : on prend celle de la commande « durée » de la tuile
			$duree = max(0, intval($this->valeurInfo('duree')));
		}
		$bluetooth = $this->titreBluetooth();
		$r = eversoloParoles::lire($this->valeurInfo('artiste'), $this->valeurInfo('titre'), $this->valeurInfo('album'), $duree);
		$lignes = eversoloApi::analyserLrc($r['lrc']);
		$synchro = count($lignes) > 0;
		if (!$synchro && trim($r['texte']) !== '') {
			foreach (preg_split('/\r\n|\r|\n/', trim($r['texte'])) as $l) {
				$lignes[] = array(-1, trim($l));
			}
		}
		// Nature des paroles : mot par mot (balises <mm:ss.xx> dans le LRC), ligne par ligne, ou texte seul
		$mode = $synchro ? (preg_match('/<\d{1,3}:\d{2}(?:[.:]\d{1,3})?>/', (string) $r['lrc']) === 1 ? 'mot' : 'ligne') : 'texte';
		return array('etat' => count($lignes) > 0 ? 'trouve' : ($r['etat'] === 'trouve' ? 'absent' : $r['etat']), 'lignes' => $lignes, 'synchro' => $synchro, 'mode' => $mode, 'detail' => isset($r['detail']) ? $r['detail'] : '',
			'note' => $bluetooth && !$synchro && count($lignes) > 0 ? __('Les paroles ne défilent pas toutes seules : LRCLIB ne les a pas synchronisées pour la version jouée par le téléphone.', __FILE__)
				. ($duree <= 0 && !$this->pochetteBluetoothActive() ? ' ' . __('« Pochette et durée en Bluetooth » sur « Oui » (page de l\'équipement, « Options tous templates ») aide à la reconnaître.', __FILE__) : '') : '',
			'attend' => $bluetooth && $duree <= 0 && $this->pochetteBluetoothActive());
	}

	/**
	 * Ajoute ou retire des favoris le titre en cours : favoris du lecteur pour un fichier de la bibliothèque (refusé avec « Lecture seule ») ;
	 * Liste gardée par le plugin pour un titre de streaming (rien ne change sur le lecteur).
	 * @return array etat (1 : pas favori, 2 : favori), total (nombre de favoris) ; @throws Exception modification non autorisée, titre sans favori possible, refus du lecteur ou écriture impossible
	 */
	public function basculerFavori($voulu) {
		$suivi = $this->getCache('favoriTitre', array());
		$suivi = is_array($suivi) ? $suivi : array();
		$avant = isset($suivi['etat']) ? intval($suivi['etat']) : 0;
		if (!empty($suivi['id'])) {
			$this->exigerListes();
			$this->getApi()->favoriBibliotheque($suivi['id'], (bool) $voulu);
		} elseif (isset($suivi['titre'], $suivi['cle'])) {
			$id = intval($this->getId());
			$avant = eversoloFavoris::titre($id, $suivi['cle']) !== null ? 2 : 1;
			if ($avant !== ($voulu ? 2 : 1)) {
				$liste = $voulu ? eversoloFavoris::ajouter($id, $suivi['titre'], $this->adresseAmazon($suivi['titre'])) : eversoloFavoris::retirer($id, $suivi['cle']);
				$this->garderFavorisStreaming($liste['titres']);
			}
		} else {
			throw new Exception(__('Ce titre ne peut pas être ajouté aux favoris.', __FILE__));
		}
		$suivi['etat'] = $voulu ? 2 : 1;
		$this->setCache('favoriTitre', $suivi);
		$this->checkAndUpdateCmd('favori_local', $suivi['etat']);
		log::add('eversolo', 'info', $this->getHumanName() . ' ' . ($voulu ? __('titre ajouté aux favoris', __FILE__) : __('titre retiré des favoris', __FILE__)));
		return array('etat' => $suivi['etat'], 'total' => $this->ajusterFavoris($avant === $suivi['etat'] ? 0 : ($voulu ? 1 : -1)));
	}

	/** Change le nombre de favoris gardé pour la tuile, sans la redessiner ; @param int $ecart ; @return int nouveau nombre */
	private function ajusterFavoris($ecart) {
		$total = max(0, intval($this->getCache('favorisTotal', 0)) + $ecart);
		$this->majCache('favorisTotal', $total);
		return $total;
	}

	/**
	 * Retire un titre depuis la fenêtre « Favoris ». @param string $type biblio (favoris de la bibliothèque) ou streaming (liste du plugin), string $titre identifiant ou clé du titre
	 * @return array total nombre de favoris ; @throws Exception modification non autorisée, titre absent ou refus du lecteur
	 */
	public function retirerFavori($type, $titre) {
		if ($type === 'biblio') {
			$this->exigerListes();
			$this->getApi()->favoriBibliotheque(intval($titre), false);
		} else {
			$this->garderFavorisStreaming(eversoloFavoris::retirer(intval($this->getId()), (string) $titre)['titres']);
		}
		return array('total' => $this->ajusterFavoris(-1));
	}

	/**
	 * Onglets de la fenêtre « Favoris » : un par service qui a un favori, puis « Bibliothèque », avec leurs listes et leurs nombres.
	 * Lecteur injoignable : les titres gardés par le plugin restent affichés. @return array onglets [cle, nom, visuel (HTML), total, listes [cle, nom, total]], ouvrir (onglet du service en cours, sinon le premier), avis
	 */
	private function favorisResume() {
		$noms = array('titres' => __('Titres', __FILE__), 'playlists' => __('Playlists', __FILE__), 'albums' => __('Albums', __FILE__), 'artistes' => __('Artistes', __FILE__), 'compositeurs' => __('Compositeurs', __FILE__));
		$nombres = array_fill_keys(array_keys(eversoloFavoris::SERVICES), array());
		$tags = array_map(function ($s) { return $s['tag']; }, eversoloFavoris::SERVICES);
		// Lu avant la liste : un changement de la liste efface le suivi du titre en cours, refait au relevé suivant
		$suivi = $this->getCache('favoriTitre', array());
		$plugin = $this->lireFavorisStreaming(true);
		foreach ($plugin as $t) {
			$nombres[$t['service']]['titres'] = ($nombres[$t['service']]['titres'] ?? 0) + 1;
		}
		$avis = '';
		$biblio = array_fill_keys(array_keys(eversoloApi::FAVORIS), 0);
		try {
			$appareil = $this->favorisAppareil(5)['favoris'];
			$biblio = array_merge($biblio, $this->favorisBibliotheque());
			$this->majCache('favorisTotal', count($plugin) + count($appareil) + array_sum($biblio));
		} catch (Exception $e) {
			$garde = $this->getCache('favorisAppareil', array());
			$appareil = is_array($garde) && isset($garde['favoris']) ? $garde['favoris'] : array();
			$avis = __('Le lecteur ne répond pas : la liste peut être incomplète.', __FILE__);
		}
		foreach ($appareil as $f) {
			$nombres[$f['service']][$f['genre']] = ($nombres[$f['service']][$f['genre']] ?? 0) + 1;
			$tags += array($f['service'] => $f['tag']);
		}
		$onglet = function ($cle, $nom, $visuel, array $listes) use ($noms) {
			$l = array();
			foreach ($noms as $genre => $libelle) {
				if (isset($listes[$genre])) {
					$l[] = array('cle' => $genre, 'nom' => $libelle, 'total' => $listes[$genre]);
				}
			}
			return array('cle' => (string) $cle, 'nom' => $nom, 'visuel' => $visuel, 'total' => array_sum($listes), 'listes' => $l);
		};
		$onglets = array();
		foreach (array_filter($nombres) as $service => $listes) {
			$nom = isset(eversoloFavoris::SERVICES[$service]) ? eversoloFavoris::SERVICES[$service]['nom'] : self::nomEtiquette($tags[$service]);
			$onglets[] = $onglet($service, $nom, $this->visuelService(array('tag' => $tags[$service], 'icone' => '')), $listes);
		}
		$onglets[] = $onglet('bibliotheque', __('Bibliothèque', __FILE__), '<span class="evs-rb-ico">' . self::svgIcone('evs-bibliotheque') . '</span>', $biblio);
		$enCours = !empty($suivi['id']) ? 'bibliotheque' : (string) ($suivi['titre']['service'] ?? '');
		return array('onglets' => $onglets, 'ouvrir' => in_array($enCours, array_column($onglets, 'cle'), true) ? $enCours : $onglets[0]['cle'], 'avis' => $avis);
	}

	/**
	 * Favoris d'un service dans la fenêtre « Favoris », par pages de 100 : titres gardés par le plugin, ou favoris de l'appareil (lus à l'ouverture de la fenêtre).
	 * @param string $service, string $liste titres, playlists, albums ou artistes, int $debut ; @return array total, lignes
	 */
	private function favorisService($service, $liste, $debut) {
		if ($liste === 'titres') {
			$tous = array_values(array_filter($this->lireFavorisStreaming(), function ($t) use ($service) { return $t['service'] === $service; }));
			$ligne = array('eversoloBiblio', 'ligneFavori');
		} else {
			$tous = array_values(array_filter($this->favorisAppareil(120)['favoris'], function ($f) use ($service, $liste) { return (string) $f['service'] === $service && $f['genre'] === $liste; }));
			$nom = isset(eversoloFavoris::SERVICES[$service]) ? eversoloFavoris::SERVICES[$service]['nom'] : (count($tous) > 0 ? self::nomEtiquette($tous[0]['tag']) : '');
			$ligne = function ($f) use ($nom) { return eversoloBiblio::ligneFavoriAppareil($f, $nom); };
		}
		return array('total' => count($tous), 'lignes' => array_map($ligne, array_slice($tous, $debut, 100)));
	}

	/**
	 * Lance un titre gardé par le plugin, seul. @param string $cle clé du titre (eversoloFavoris::cle) ; @throws Exception titre absent, service jamais utilisé ou refus du lecteur
	 */
	private function lancerFavori($cle) {
		$t = eversoloFavoris::titre(intval($this->getId()), $cle);
		if ($t === null) {
			throw new Exception(__('Ce titre n\'est plus dans les favoris.', __FILE__));
		}
		if ($t['service'] === 'amazon') {
			$this->relancerAmazon($t);
			return;
		}
		if (eversoloFavoris::provisoire($t)) {
			// Mis depuis une recherche et jamais joué : le service ne se lance que par l'album, à partir de ce titre ; son numéro est gardé dès qu'il joue (majFavoriTitre)
			$this->catalogueJouer($t['service'], $t['catalogue'][0], $t['catalogue'][1]);
			return;
		}
		$nom = eversoloFavoris::SERVICES[$t['service']]['nom'];
		$api = $this->getApi(10.0);
		$connu = $this->cacheStreaming()[$t['service']] ?? array();
		if (in_array($t['service'], eversoloApi::SERVICES_AIRABLE, true) && empty($connu['adresse'])) {
			throw new Exception(self::messageServiceInconnu($nom));
		}
		try {
			if ($t['service'] === 'applemusic') {
				$api->jouerCommande(eversoloApi::commandeApple(array('duree' => $t['duree'] * 1000) + $t));
			} elseif ($t['service'] === 'soundcloud') {
				$api->lancerTitreSoundcloud($t['id']);
			} else {
				$api->lancerNumero($t['service'], $connu, 'titre', $t['id'], $t['titre']);
			}
		} catch (Exception $e) {
			// Ni adresse ni paramètre dans le journal : seulement le service et le message du lecteur
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('favori refusé', __FILE__) . ' : ' . $nom . ' : ' . $e->getMessage());
			throw new Exception(__('Le lecteur a refusé de lancer ce titre', __FILE__));
		}
	}

	/** Favori de l'appareil relu sur le lecteur ; @param eversoloApi $api ; string $genre clé de eversoloFavoris::GENRES ; string $ref empreinte ; @return array (eversoloFavoris::normaliser) ; @throws Exception */
	private function favoriAppareil($api, $genre, $ref) {
		if (!isset(eversoloFavoris::GENRES[$genre])) {
			throw new Exception(__('Action inconnue', __FILE__));
		}
		foreach (eversoloFavoris::appareil($api, $genre) as $f) {
			if ($f['ref'] === $ref) {
				return $f;
			}
		}
		$this->setCache('favorisAppareil', array());
		throw new Exception(__('Ce favori n\'est plus sur le lecteur.', __FILE__));
	}

	/**
	 * Lance en entier une playlist ou un album favori de l'appareil ; ses adresses, liées au compte, sont relues sur le lecteur à ce moment.
	 * @param string $genre clé de eversoloFavoris::GENRES, string $ref empreinte du favori ; @throws Exception favori retiré, impossible à lancer ou refus du lecteur
	 */
	private function lancerFavoriAppareil($genre, $ref) {
		$api = $this->getApi(10.0);
		$f = $this->favoriAppareil($api, $genre, $ref);
		if (!eversoloFavoris::lancable($f)) {
			throw new Exception(__('Ce favori se lance seulement sur l\'écran du lecteur.', __FILE__));
		}
		try {
			if (eversoloFavoris::apple($f)) {
				// Apple Music : ses titres sont dans le favori ; sinon ceux de l'album sont relus dans le catalogue public
				$api->jouerCommande(eversoloApi::commandeApple(count($f['titres']) > 0 ? array('idAlbum' => $f['item']) + $f['titres'][0] : $this->titreApple($f['item'], 0)));
			} else {
				$api->jouerCommande(eversoloFavoris::commandeListe($f, $f['titres'][0]));
			}
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('favori refusé', __FILE__) . ' : ' . $f['tag'] . ' ' . $genre . ' : ' . $e->getMessage());
			throw new Exception(__('Le lecteur a refusé de lancer ce favori', __FILE__));
		}
	}

	/**
	 * Mémorise ce que le bouton « playlist » de la tuile peut ajouter (fichier de la bibliothèque ou titre Airable)
	 * et met à jour la commande playlist_ajout. @param array $brut réponse de getState ; $idFichier identifiant d'un fichier de la bibliothèque (0 : aucun)
	 */
	private function majPlaylistAjout($brut, $idFichier) {
		$type = 0;
		$suivi = array('type' => 0);
		if ($idFichier > 0) {
			$type = 1;
			$suivi = array('type' => 1, 'id' => $idFichier);
		} else {
			$titre = is_array($brut) ? eversoloApi::memoireStreaming($brut) : null;
			// Apple Music s'ajoute avec son seul identifiant
			if ($titre !== null && $titre['id'] !== '' && ($titre['service'] === 'applemusic' || (in_array($titre['service'], eversoloApi::SERVICES_AIRABLE, true) && $titre['adresse'] !== ''))) {
				$type = 2;
				$suivi = array('type' => 2, 'service' => $titre['service'], 'id' => (string) $titre['id']);
			}
		}
		$this->majCache('playlistTitre', $suivi);
		$this->checkAndUpdateCmd('playlist_ajout', $type);
	}

	/** Script de la fenêtre « Playlists » : titres d'une playlist, et retrait d'un titre (corbeille, puis question du plugin) ; @param int $taille titres montrés à la fois ; @return string JavaScript (« m » : la fenêtre) */
	private static function scriptPlaylists($taille) {
		$t = array(
			'lecture' => __('Lecture des titres…', __FILE__), 'retrait' => __('Retrait en cours…', __FILE__),
			'vide' => __('Cette playlist est vide.', __FILE__), 'retour' => __('Playlists', __FILE__), 'retirer' => __('Retirer', __FILE__), 'titre' => __('Retirer de la playlist', __FILE__), 'retireDe' => __('Retiré de « %p » (%n)', __FILE__),
			'confirmer' => __('Retirer « %t » de la playlist « %p » ?', __FILE__), 'note' => __('Le morceau reste dans votre bibliothèque ou dans son service.', __FILE__),
			'interdit' => __('Pour retirer un titre, changez « Accès aux réglages » dans les options de l\'équipement : « Playlists et écran » suffit.', __FILE__),
			'echec' => __('Action impossible.', __FILE__), 'injoignable' => __('Lecteur injoignable.', __FILE__));
		return ";(function () {\n"
			. "var T = " . json_encode($t + self::textesPlaylist()) . "\n"
			. "var bloc = m.querySelector('.evs-pl'), etat = bloc.querySelector('.evs-pl-etat'), vue = bloc.querySelector('.evs-pl-titres'), liste = bloc.querySelector('.evs-pl-liste')\n"
			. "var dire = function (texte) { etat.hidden = !texte; etat.className = 'evs-pl-etat evs-message'; etat.textContent = texte || '' }\n"
			. "var el = function (nom, classe, texte) { var x = document.createElement(nom); if (classe) x.className = classe; if (texte !== undefined) x.textContent = texte; return x }\n"
			. "var bouton = function (classe, icone, nom) { var b = el('button', classe); b.type = 'button'; b.setAttribute('data-role', 'none'); b.title = nom; b.setAttribute('aria-label', nom); b.appendChild(el('i', icone)); return b }\n"
			. "var duree = function (s) { return s > 0 ? Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2) : '' }\n"
			// Titres montrés par lots ; après un retrait, autant de titres qu'avant
			. "var PAS = " . intval($taille) . ", MOTS = " . json_encode(array(__('suivant', __FILE__), __('suivants', __FILE__))) . "\n"
			. "var dessiner = function (d, montres) {\n"
			. "  vue.textContent = ''\n"
			. "  var tete = el('div', 'evs-pl-tete'), retour = bouton('evs-pl-retour', 'fas fa-chevron-left', T.retour)\n"
			. "  tete.appendChild(retour); tete.appendChild(el('b', '', d.nom + ' (' + d.titres.length + ')')); vue.appendChild(tete)\n"
			. "  if (!d.modifiable) vue.appendChild(el('div', 'evs-message', T.interdit))\n"
			. "  if (!d.titres.length) vue.appendChild(el('div', 'evs-message', T.vide))\n"
			. "  d.titres.forEach(function (x, n) {\n"
			. "    var rang = el('div', 'evs-pl-titre' + (n >= montres ? ' evs-suite-cache' : '')), texte = el('span', 'evs-liste-texte')\n"
			. "    texte.appendChild(el('b', '', x.titre)); texte.appendChild(el('small', '', [x.artiste, duree(x.duree)].filter(Boolean).join(' · '))); rang.appendChild(texte)\n"
			. "    if (d.modifiable) { var b = bouton('evs-pl-retirer', 'fas fa-trash-alt', T.retirer + ' : ' + x.titre); b.setAttribute('data-evs-pl-retirer', x.id); b.setAttribute('data-evs-pl', d.id); b.evsNoms = [x.titre, d.nom]; rang.appendChild(b) }\n"
			. "    vue.appendChild(rang)\n"
			. "  })\n"
			. "  var reste = Math.min(d.titres.length - montres, PAS)\n"
			. "  if (reste > 0) { var b = el('button', 'evs-suite', reste + ' ' + MOTS[reste > 1 ? 1 : 0]); b.type = 'button'; b.setAttribute('data-role', 'none'); b.setAttribute('data-evs-suite', 'lignes'); b.setAttribute('data-evs-pas', PAS); b.setAttribute('data-evs-mots', MOTS.join('|')); vue.appendChild(b) }\n"
			. "  vue.hidden = false; liste.hidden = true\n"
			. "}\n"
			. "var demander = function (action, donnees, ok) {\n"
			. "  var corps = new URLSearchParams(); corps.append('action', action); corps.append('id', bloc.getAttribute('data-evs-eq'))\n"
			. "  Object.keys(donnees).forEach(function (k) { corps.append(k, donnees[k]) })\n"
			. "  return fetch('plugins/eversolo/core/ajax/eversolo.ajax.php', { method: 'POST', credentials: 'same-origin', body: corps })\n"
			. "    .then(function (r) { return r.json() })\n"
			. "    .then(function (r) { if (r && r.state == 'ok' && r.result) ok(r.result); else { dire(''); furtif(r && r.result ? String(r.result) : T.echec, 'erreur') } })\n"
			. "    .catch(function () { dire(''); furtif(T.injoignable, 'erreur') })\n"
			. "}\n"
			// Retour à la liste : le nombre de titres de la playlist modifiée est mis à jour
			. "var fermerVue = function () { vue.hidden = true; liste.hidden = false; dire('') }\n"
			. "m.addEventListener('click', function (e) {\n"
			. "  var b = e.target.closest('[data-evs-pl-voir], [data-evs-pl-retirer], .evs-pl-retour')\n"
			. "  if (!b || !bloc.contains(b)) return\n"
			. "  e.preventDefault()\n"
			. "  if (b.classList.contains('evs-pl-retour')) return fermerVue()\n"
			. "  if (b.hasAttribute('data-evs-pl-voir')) { dire(T.lecture); return demander('playlistTitres', { playlist: b.getAttribute('data-evs-pl-voir') }, function (d) { dire(''); dessiner(d, PAS) }) }\n"
			. "  if (bloc.classList.contains('evs-attente')) return\n"
			. "  window.eversoloDemander({ dans: m, titre: T.titre, texte: T.confirmer.replace('%t', function () { return b.evsNoms[0] }).replace('%p', function () { return b.evsNoms[1] }), note: T.note, ok: T.retirer, icone: 'fas fa-trash-alt', danger: true }).then(function (oui) { if (oui) retirer(b) })\n"
			. "})\n"
			. "var retirer = function (b) {\n"
			. "  bloc.classList.add('evs-attente'); furtif(T.retrait, 'attente')\n"
			. "  demander('playlistRetirer', { playlist: b.getAttribute('data-evs-pl'), titre: b.getAttribute('data-evs-pl-retirer') }, function (d) {\n"
			. "    dessiner(d, Math.max(PAS, vue.querySelectorAll('.evs-pl-titre:not(.evs-suite-cache)').length)); furtif(T.retireDe.replace('%n', nombrePl(d.titres.length, T)).replace('%p', function () { return d.nom }))\n"
			. "    var ligne = liste.querySelector('[data-evs-valeur=\"' + d.id + '\"] small'); if (ligne) ligne.textContent = nombrePl(d.titres.length, T)\n"
			. "  }).then(function () { bloc.classList.remove('evs-attente') })\n"
			. "}\n"
			. "})()\n";
	}

	/**
	 * Playlists de l'appareil proposées par la tuile (id, nom, morceaux, pochette = identifiant pour imageBiblio type playlist).
	 * @throws Exception playlists de l'appareil non modifiables (playlistsModifiables)
	 */
	public function playlistsAjout() {
		$this->exigerPlaylists();
		$liste = array();
		foreach ($this->listePlaylists(true) as $p) {
			$liste[] = array('id' => $p['id'], 'nom' => $p['nom'], 'morceaux' => $p['morceaux'], 'pochette' => (isset($p['pochette']) && $p['pochette'] !== '') ? self::urlImageRelais($p['pochette'], true)
				: ((isset($p['idTitre']) && $p['idTitre'] > 0) ? 'plugins/eversolo/core/ajax/eversolo.ajax.php?action=imageBiblio&id=' . intval($this->getId()) . '&type=4&n=' . intval($p['idTitre']) : ''));
		}
		return $liste;
	}

	/**
	 * Titres d'une playlist de l'appareil, pour les voir et en retirer (lus par pages de 200, 2000 au plus ; jamais d'adresse ni de chemin du NAS).
	 * @param int $idPlaylist ; @return array id, nom, modifiable (bool), titres[id, titre, artiste, duree (s)] ; @throws Exception playlist inconnue
	 */
	public function titresPlaylist($idPlaylist) {
		$api = $this->getApi();
		$playlist = null;
		foreach (eversoloApi::normaliserPlaylists($api->getPlaylists()) as $p) {
			if ($p['id'] === intval($idPlaylist)) {
				$playlist = $p;
			}
		}
		if ($playlist === null) {
			throw new Exception(__('Playlist introuvable sur le lecteur.', __FILE__));
		}
		$titres = array();
		foreach ($api->titresPlaylist($playlist['id'], $playlist['morceaux']) as $t) {
			$titres[] = array('id' => $t['id'], 'titre' => $t['titre'], 'artiste' => $t['artiste'], 'duree' => $t['duree']);
		}
		return array('id' => $playlist['id'], 'nom' => $playlist['nom'], 'modifiable' => $this->playlistsModifiables(), 'titres' => $titres);
	}

	/**
	 * Retire un titre d'une playlist de l'appareil (le fichier reste dans la bibliothèque).
	 * @param int $idPlaylist, int $idTitre ; @return array playlist relue (titresPlaylist) ; @throws Exception modification non autorisée, titre absent ou refus du lecteur
	 */
	public function retirerPlaylist($idPlaylist, $idTitre) {
		if (!$this->playlistsModifiables()) {
			throw new Exception(__('Pour retirer un titre d\'une playlist, changez « Accès aux réglages » dans les options de l\'équipement : « Playlists et écran » suffit.', __FILE__));
		}
		$avant = $this->titresPlaylist($idPlaylist);
		if (intval($idTitre) === 0 || !in_array(intval($idTitre), array_column($avant['titres'], 'id'), true)) {
			throw new Exception(__('Ce titre n\'est plus dans la playlist.', __FILE__));
		}
		try {
			$this->getApi()->retirerTitrePlaylist($idTitre, $avant['id']);
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('retrait d\'une playlist refusé', __FILE__) . ' : ' . $e->getMessage());
			throw new Exception(__('Le lecteur n\'a pas pu retirer ce titre.', __FILE__));
		}
		return $this->titresPlaylist($avant['id']);
	}

	/** Ajout aux playlists de l'appareil permis ? ; @throws Exception réglage « Accès aux réglages » insuffisant */
	private function exigerPlaylists() {
		if (!$this->playlistsModifiables()) {
			throw new Exception(__('Pour ajouter à une playlist de l\'appareil, changez « Accès aux réglages » dans les options de l\'équipement : « Playlists et écran » suffit.', __FILE__));
		}
	}

	/** Crée une playlist sur l'appareil ; @param eversoloApi $api ; string $nouveau nom accepté (eversoloApi::nomPlaylistValide) ; @return int son identifiant, 0 si elle n'apparaît pas */
	private function creerPlaylist($api, $nouveau) {
		$avant = array();
		foreach (eversoloApi::normaliserPlaylists($api->getPlaylists()) as $p) {
			$avant[$p['id']] = true;
		}
		$api->creerPlaylist($nouveau);
		// Le lecteur ne renvoie pas l'identifiant créé : on retient la nouvelle playlist (identifiant absent de la liste d'avant),
		// celle du bon nom de préférence, sinon la plus récente
		$idPlaylist = 0;
		$idNom = 0;
		foreach (eversoloApi::normaliserPlaylists($api->getPlaylists()) as $p) {
			if (isset($avant[$p['id']])) {
				continue;
			}
			$idPlaylist = max($idPlaylist, $p['id']);
			if (mb_strtolower(trim($p['nom'])) === mb_strtolower($nouveau)) {
				$idNom = max($idNom, $p['id']);
			}
		}
		return $idNom > 0 ? $idNom : $idPlaylist;
	}

	/** Titres envoyés par demande quand une playlist ou un album entier est ajouté */
	const LOT_AJOUT = 5;

	/**
	 * Ajoute une playlist ou un album Apple Music des favoris de l'appareil à une playlist de l'appareil, titre par titre (la commande du lecteur n'en prend qu'un).
	 * Appelé par lots par la fenêtre « Favoris ». @param string $genre, string $ref (favoriAppareil) ; int $idPlaylist 0 : en créer une au nom du favori ; int $debut rang du premier titre du lot
	 * @return array id, nom, morceaux (relus au premier et au dernier lot), fait, total, refuses (titres refusés dans ce lot) ; @throws Exception modification non autorisée ou refus du lecteur
	 */
	public function ajouterFavoriPlaylist($genre, $ref, $idPlaylist, $debut = 0) {
		$this->exigerPlaylists();
		$api = $this->getApi();
		$debut = max(0, intval($debut));
		$idPlaylist = intval($idPlaylist);
		// Titres gardés d'un lot à l'autre : rien que des données publiques d'Apple Music
		$garde = $debut > 0 ? $this->getCache('favoriAjout', array()) : array();
		if (!is_array($garde) || ($garde['ref'] ?? '') !== $ref || time() - $garde['le'] > 600) {
			$f = $this->favoriAppareil($api, $genre, $ref);
			if (!eversoloFavoris::ajoutable($f)) {
				throw new Exception(__('Ce favori ne peut pas être ajouté à une playlist de l\'appareil.', __FILE__));
			}
			$garde = array('ref' => $ref, 'le' => time(), 'item' => $f['item'], 'nom' => $f['nom'], 'titres' => $f['titres']);
			$this->setCache('favoriAjout', $garde);
		}
		if ($idPlaylist <= 0 && $debut === 0) {
			$idPlaylist = $this->creerPlaylist($api, self::nomPlaylistPropre($garde['nom']));
		}
		$relire = function () use ($api, $idPlaylist) {
			foreach (eversoloApi::normaliserPlaylists($api->getPlaylists()) as $p) {
				if ($p['id'] === $idPlaylist) {
					return $p;
				}
			}
			throw new Exception(__('Playlist introuvable sur le lecteur.', __FILE__));
		};
		$playlist = $relire();
		$avant = intval($playlist['morceaux']);
		$lot = array_slice($garde['titres'], $debut, self::LOT_AJOUT);
		$refuses = 0;
		foreach ($lot as $t) {
			try {
				$api->ajouterStreamingPlaylist(array('service' => 'applemusic', 'idAlbum' => $garde['item']) + $t, $idPlaylist);
			} catch (Exception $e) {
				$refuses++;
				log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('ajout à une playlist refusé', __FILE__) . ' : ' . $e->getMessage());
			}
		}
		if ($debut === 0 && count($lot) > 0 && $refuses === count($lot)) {
			throw new Exception(__('Le lecteur n\'a pas pu ajouter ces titres à la playlist.', __FILE__));
		}
		// Le lecteur peut répondre avant d'avoir compté les titres : le nombre est relu, deux fois de plus au besoin
		$playlist = $relire();
		for ($essai = 0; $essai < 2 && $playlist['morceaux'] < $avant + count($lot) - $refuses; $essai++) {
			usleep(300000);
			$playlist = $relire();
		}
		$total = count($garde['titres']);
		$fait = min($total, $debut + count($lot));
		if ($fait >= $total) {
			$this->setCache('favoriAjout', array());
			log::add('eversolo', 'info', $this->getHumanName() . ' ' . __('favori Apple Music ajouté à une playlist de l\'appareil', __FILE__) . ' (' . $total . ' ' . __('titres', __FILE__) . ', ' . $playlist['morceaux'] . ')');
		}
		return array('id' => $idPlaylist, 'nom' => $playlist['nom'], 'avant' => $avant, 'morceaux' => intval($playlist['morceaux']), 'fait' => $fait, 'total' => $total, 'refuses' => $refuses);
	}

	/** Nom de playlist accepté par le lecteur, tiré d'un nom quelconque ; @param string $nom ; @return string */
	private static function nomPlaylistPropre($nom) {
		$nom = trim(mb_substr(trim(preg_replace('/\s+/u', ' ', (string) preg_replace('/[^\p{L}\p{N} _\-\.\(\)\+\'’&!,:]/u', ' ', (string) $nom))), 0, 60));
		return eversoloApi::nomPlaylistValide($nom) ? $nom : 'Apple Music';
	}

	/** Playlists de l'appareil où ajouter un favori entier, précédées de « Nouvelle playlist » ; @param string $genre, string $ref, string $nom du favori ; @return array total, lignes (type « cible »), aide */
	private function ciblesPlaylist($genre, $ref, $nom) {
		$cible = array('genre' => $genre, 'ref' => $ref);
		$lignes = array(array('type' => 'cible', 'id' => 0, 'nom' => __('Nouvelle playlist', __FILE__), 'detail' => '« ' . self::nomPlaylistPropre($nom) . ' »', 'image' => '', 'cible' => $cible + array('playlist' => 0)));
		foreach ($this->listePlaylists(true) as $p) {
			$lignes[] = array('type' => 'cible', 'id' => $p['id'], 'nom' => $p['nom'], 'detail' => self::nombreMorceaux($p['morceaux']), 'image' => $this->imagePlaylist($p), 'cible' => $cible + array('playlist' => $p['id']));
		}
		return array('total' => count($lignes), 'lignes' => $lignes);
	}

	/**
	 * Ajoute le titre en cours (fichier de la bibliothèque ou titre Airable) à une playlist de l'appareil, ou, si
	 * $nouveau n'est pas vide, crée d'abord la playlist de ce nom. $choisi = titre d'un service (eversoloApi::ajouterStreamingPlaylist) à ajouter à la place du titre
	 * en cours, ou fichier de la bibliothèque (service BIBLIOTHEQUE et id). @return array id, nom, morceaux et ajoute (false si le lecteur accepte sans que le nombre de morceaux augmente)
	 * @throws Exception modification non autorisée, nom refusé, titre non ajoutable ou refus du lecteur (adresse jamais journalisée)
	 */
	public function ajouterPlaylist($idPlaylist, $nouveau = '', $choisi = null) {
		$this->exigerPlaylists();
		$suivi = $this->getCache('playlistTitre', array());
		$type = is_array($suivi) && isset($suivi['type']) ? intval($suivi['type']) : 0;
		if ($choisi === null && $type !== 1 && $type !== 2) {
			throw new Exception(__('Ce titre ne peut pas être ajouté à une playlist de l\'appareil.', __FILE__));
		}
		$api = $this->getApi();
		$nouveau = trim((string) $nouveau);
		if ($nouveau !== '') {
			if (!eversoloApi::nomPlaylistValide($nouveau)) {
				throw new Exception(__('Nom de playlist refusé (60 caractères au plus : lettres, chiffres, espaces et . - _ ( ) + & ! , :).', __FILE__));
			}
			$idPlaylist = $this->creerPlaylist($api, $nouveau);
		}
		$idPlaylist = intval($idPlaylist);
		if ($idPlaylist <= 0) {
			throw new Exception(__('Playlist introuvable sur le lecteur.', __FILE__));
		}
		$relire = function () use ($api, $idPlaylist) {
			foreach (eversoloApi::normaliserPlaylists($api->getPlaylists()) as $p) {
				if ($p['id'] === $idPlaylist) {
					return array($p['nom'], intval($p['morceaux']));
				}
			}
			return array('', 0);
		};
		$nombreAvant = $relire()[1];
		try {
			if ($choisi !== null && $choisi['service'] === self::BIBLIOTHEQUE) {
				$api->ajouterTitrePlaylist(intval($choisi['id']), $idPlaylist);
			} elseif ($choisi !== null) {
				$api->ajouterStreamingPlaylist($choisi, $idPlaylist);
			} elseif ($type === 1) {
				$api->ajouterTitrePlaylist(intval($suivi['id']), $idPlaylist);
			} else {
				$memoire = $this->cacheStreaming();
				$m = (isset($suivi['service'], $memoire[$suivi['service']]) && is_array($memoire[$suivi['service']])) ? $memoire[$suivi['service']] : array();
				if (!isset($m['id']) || (string) $m['id'] !== (string) $suivi['id']) {
					throw new Exception('titre changé');
				}
				$api->ajouterStreamingPlaylist($m, $idPlaylist);
			}
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('ajout à une playlist refusé', __FILE__) . ' : ' . $e->getMessage());
			throw new Exception(__('Le lecteur n\'a pas pu ajouter ce titre à la playlist.', __FILE__));
		}
		// Le lecteur peut répondre avant d'avoir compté le titre : le nombre est relu, deux fois de plus au besoin
		list($nom, $morceaux) = $relire();
		for ($essai = 0; $essai < 2 && $morceaux <= $nombreAvant; $essai++) {
			usleep(300000);
			list($nom, $morceaux) = $relire();
		}
		log::add('eversolo', 'info', $this->getHumanName() . ' ' . __('titre ajouté à une playlist de l\'appareil', __FILE__) . ' (' . ($choisi !== null ? $choisi['service'] : ($type === 1 ? __('bibliothèque', __FILE__) : $suivi['service'])) . ', ' . $nombreAvant . ' → ' . $morceaux . ')');
		return array('id' => $idPlaylist, 'nom' => $nom, 'morceaux' => $morceaux, 'ajoute' => $morceaux > $nombreAvant);
	}

	/**
	 * Ajout du titre en cours depuis la fenêtre « Ajouter à une playlist ». @param int $idPlaylist, string $nouveau (voir ajouterPlaylist)
	 * @return array réponse d'ajouterPlaylist, et ligne : HTML de la playlist relue (nombre de morceaux, pochette)
	 */
	public function ajouterPlaylistFenetre($idPlaylist, $nouveau = '') {
		$ajout = $this->ajouterPlaylist($idPlaylist, $nouveau);
		$ajout['ligne'] = '';
		foreach ($this->listePlaylists(true) as $p) {
			if ($p['id'] === $ajout['id']) {
				$ajout['ligne'] = $this->lignePlaylistAjout($p);
			}
		}
		return $ajout;
	}

	/** Textes communs aux ajouts et retraits d'une playlist ; @return array clés %n (nombre de morceaux) et %p (playlist) à remplacer */
	private static function textesPlaylist() {
		return array('envoi' => __('Ajout à « %p »…', __FILE__), 'ajoute' => __('Ajouté à « %p » (%n)', __FILE__), 'deja' => __('« %p » compte toujours %n : ce titre y est peut-être déjà.', __FILE__),
			'refus' => __('Ajout impossible.', __FILE__), 'injoignable' => __('Lecteur injoignable.', __FILE__), 'morceau' => __('morceau', __FILE__), 'morceaux' => __('morceaux', __FILE__));
	}

	/**
	 * Message bref en bas de la fenêtre, visible quel que soit le défilement, puis effacé. À joindre au script d'une fenêtre qui a htmlFurtif().
	 * @return string JavaScript : furtif(texte, genre) (genre : vide, « attente », « info » ou « erreur ») et nombrePl(n, T) (« 12 morceaux »)
	 */
	private static function scriptFurtif() {
		return "var minuterieFurtif = 0\n"
			. "var furtif = function (texte, genre) {\n"
			. "  var zone = m.querySelector('.evs-furtif'), bulle = zone && zone.firstElementChild\n"
			. "  if (!bulle) return\n"
			. "  clearTimeout(minuterieFurtif)\n"
			. "  bulle.className = texte ? 'evs-furtif-vu' + (genre ? ' evs-furtif-' + genre : '') : ''\n"
			. "  if (!texte) return\n"
			. "  bulle.innerHTML = '<i class=\"fas ' + (genre === 'erreur' ? 'fa-exclamation-triangle' : genre === 'info' ? 'fa-info-circle' : (genre === 'attente' ? 'fa-spinner fa-spin' : 'fa-check')) + '\" aria-hidden=\"true\"></i><span></span>'\n"
			. "  bulle.lastChild.textContent = texte\n"
			. "  if (genre !== 'attente') minuterieFurtif = setTimeout(function () { bulle.className = '' }, genre === 'erreur' ? 8000 : genre === 'info' ? 6000 : 4000)\n"
			. "}\n"
			. "var nombrePl = function (n, T) { return n + ' ' + (n > 1 ? T.morceaux : T.morceau) }\n"
			// Résultat d'un ajout : nombre de morceaux relu sur le lecteur, qui dit aussi quand rien n'a bougé
			. "var bilanPl = function (r, T) { furtif((r.ajoute ? T.ajoute : T.deja).replace('%n', nombrePl(r.morceaux, T)).replace('%p', function () { return r.nom }), r.ajoute ? '' : 'info') }\n";
	}

	/**
	 * Script commun aux fenêtres qui listent des titres de streaming (recherches, SoundCloud, « Albums de l'artiste »), à joindre après scriptFurtif() : cœurs des lignes, et choix d'une playlist pour le « + ».
	 * @return string JavaScript : ouvrirAjout(service, ligne, quitter) remplit la vue htmlVueAjout() pour le titre de cette ligne ; quitter est appelé par « ← Retour »
	 */
	private static function scriptTitres() {
		$t = array('ajouter' => __('Ajouter aux favoris', __FILE__), 'retirer' => __('Retirer des favoris', __FILE__), 'favori' => __('« %t » ajouté aux favoris', __FILE__), 'plusFavori' => __('« %t » retiré des favoris', __FILE__), 'echec' => __('Favoris non modifiés.', __FILE__),
			'chargement' => __('Chargement…', __FILE__), 'erreur' => __('Playlists illisibles.', __FILE__), 'reessayer' => __('Réessayer', __FILE__), 'choisir' => __('Choisissez la playlist de l\'appareil pour', __FILE__),
			'nouvelle' => __('Nouvelle playlist de l\'appareil…', __FILE__), 'nom' => __('Nom de la playlist', __FILE__), 'creer' => __('Créer et ajouter', __FILE__)) + self::textesPlaylist();
		return 'var T_TI = ' . json_encode($t, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . "\n" . <<<'JS'
var appelTitre = function (donnees) {
  var corps = new URLSearchParams(); corps.append('id', m.querySelector('[data-evs-rb-eq]').getAttribute('data-evs-rb-eq'))
  for (var k in donnees) corps.append(k, donnees[k])
  return fetch('plugins/eversolo/core/ajax/eversolo.ajax.php', { method: 'POST', credentials: 'same-origin', body: corps })
    .then(function (r) { return r.json() }).catch(function () { return { result: T_TI.injoignable } })
    .then(function (r) { if (r && r.state == 'ok') return r.result; throw new Error(r && r.result ? String(r.result) : '') })
}
// Aspect d'un cœur ; une infobulle déjà créée par Jeedom relit son texte à chaque ouverture, sinon elle garderait l'ancien
var poserCoeur = function (b, cle) {
  var aide = cle ? T_TI.retirer : T_TI.ajouter, relire = function (bulle) { bulle.setContent(b.getAttribute('aria-label')) }
  b.setAttribute('data-evs-coeur-cle', cle); b.setAttribute('aria-pressed', cle ? 'true' : 'false'); b.setAttribute('aria-label', aide)
  b.querySelector('i').className = (cle ? 'fas' : 'far') + ' fa-heart'
  if (b._tippy && b._tippy.setProps) b._tippy.setProps({ content: aide, onTrigger: relire, onShow: relire }); else b.title = aide
}
// Cœur d'une ligne : ajoute le titre aux favoris du plugin ou l'en retire, sans le lancer (écouté avant la ligne elle-même, qui lancerait le titre)
var basculerCoeur = function (e) {
  var b = e.target.closest('[data-evs-coeur]:not([data-evs-am-non])')
  if (!b || !m.contains(b)) return
  e.preventDefault(); e.stopPropagation()
  if (b.getAttribute('aria-busy') === 'true') return
  var cle = b.getAttribute('data-evs-coeur-cle'), service = b.getAttribute('data-evs-coeur'), titre = b.getAttribute('data-evs-coeur-titre'), nom = b.closest('.evs-rb-st, .evs-file-rang').querySelector('.evs-rb-nm').textContent
  b.setAttribute('aria-busy', 'true')
  // Fichier de la bibliothèque (« À suivre ») : favori du lecteur, sa clé porte son numéro
  var fichier = /^bibliotheque:([0-9]+)$/.exec(cle)
  appelTitre(cle ? { action: 'favoriRetirer', type: fichier ? 'biblio' : 'streaming', titre: fichier ? fichier[1] : cle } : { action: 'favoriChercher', service: service, album: b.getAttribute('data-evs-coeur-de'), titre: titre }).then(function (r) {
    // Le même titre peut être sur plusieurs lignes de la fenêtre
    m.querySelectorAll('[data-evs-coeur]').forEach(function (x) {
      if (cle ? x.getAttribute('data-evs-coeur-cle') === cle : x.getAttribute('data-evs-coeur') === service && x.getAttribute('data-evs-coeur-titre') === titre) poserCoeur(x, cle ? '' : r.cle)
    })
    furtif((cle ? T_TI.plusFavori : T_TI.favori).replace('%t', function () { return nom }))
    var tuile = window.evsFavoris && window.evsFavoris[m.querySelector('[data-evs-rb-eq]').getAttribute('data-evs-rb-eq')]
    if (tuile) tuile(r.total)
  }).catch(function (x) { furtif(x.message || T_TI.echec, 'erreur') }).then(function () { b.removeAttribute('aria-busy') })
}
// « + » grisé : dit pourquoi, sans lancer le titre
var direMotif = function (e) {
  var b = e.target.closest('[data-evs-am-non]')
  if (b && m.contains(b)) { e.preventDefault(); e.stopPropagation(); furtif(b.getAttribute('aria-label'), 'info') }
}
m.addEventListener('click', direMotif, true)
m.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') direMotif(e) }, true)
m.addEventListener('click', basculerCoeur, true)
m.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') basculerCoeur(e) }, true)
// « + » : choix de la playlist de l'appareil, au même modèle que les autres listes ; en tête, une nouvelle playlist à nommer
var ouvrirAjout = (function () {
  var vue = m.querySelector('.evs-am-vue-ajout'), choisi = null
  if (!vue) return function () {}
  var info = vue.querySelector('.evs-rb-info'), liste = vue.querySelector('.evs-rb-liste')
  /** Ligne d'une liste ; @param icone, nom, detail ('' : aucun), signe (icône de droite, '' : aucune) ; @return élément */
  var rang = function (icone, nom, detail, signe) {
    var l = document.createElement('div'); l.className = 'evs-rb-st'; l.setAttribute('role', 'button'); l.tabIndex = 0; l.title = nom
    l.innerHTML = '<span class="evs-rb-lg"><i class="fas ' + icone + '" aria-hidden="true"></i></span><span class="evs-rb-tx"><span class="evs-rb-nm"></span>' + (detail ? '<span class="evs-rb-dt"></span>' : '') + '</span>' + (signe ? '<i class="fas ' + signe + ' evs-am-signe" aria-hidden="true"></i>' : '')
    l.querySelector('.evs-rb-nm').textContent = nom; if (detail) l.querySelector('.evs-rb-dt').textContent = detail
    return l
  }
  /** Ligne d'une playlist ; @param p id, nom, morceaux, pochette (facultative) ; @return élément */
  var rangPl = function (p) {
    var l = rang('fa-list', p.nom, nombrePl(p.morceaux, T_TI), 'fa-plus'); l.setAttribute('data-evs-am-playlist', p.id)
    if (p.pochette) { var img = document.createElement('img'); img.alt = ''; img.src = p.pochette; img.onerror = function () { img.remove() }; l.querySelector('.evs-rb-lg').appendChild(img) }
    return l
  }
  // Nouvelle playlist : sa ligne ouvre le champ du nom et le bouton « Créer et ajouter »
  var nouvelle = rang('fa-plus', T_TI.nouvelle, '', ''), creer = rang('fa-check', T_TI.creer, '', ''), formulaire = document.createElement('div'), champ = document.createElement('input')
  champ.type = 'text'; champ.maxLength = 60; champ.placeholder = T_TI.nom; champ.setAttribute('aria-label', T_TI.nom); champ.setAttribute('data-role', 'none')
  nouvelle.setAttribute('data-evs-am-nouvelle', '1'); creer.setAttribute('data-evs-am-creer', '1')
  formulaire.className = 'evs-pl-creer'; formulaire.appendChild(champ); formulaire.appendChild(creer)
  var ouvrir = function (service, ligne, quitter) {
    var titre = choisi = { service: service, album: ligne.getAttribute('data-evs-am-de'), titre: ligne.getAttribute('data-evs-am-titre'), nom: ligne.querySelector('.evs-rb-nm').textContent, quitter: quitter }
    liste.innerHTML = ''; info.textContent = T_TI.chargement
    appelTitre({ action: 'playlistsAjout' }).then(function (r) {
      if (choisi !== titre) return
      info.textContent = T_TI.choisir + ' « ' + titre.nom + ' »'
      champ.value = ''; formulaire.hidden = true; liste.appendChild(nouvelle); liste.appendChild(formulaire)
      r.forEach(function (p) { liste.appendChild(rangPl(p)) })
    }).catch(function (x) {
      if (choisi !== titre) return
      info.textContent = (x.message || T_TI.erreur) + ' '
      var b = document.createElement('button'); b.type = 'button'; b.className = 'evs-rb-reessayer'; b.textContent = T_TI.reessayer
      b.addEventListener('click', function () { ouvrir(service, ligne, quitter) }); info.appendChild(b)
    })
  }
  // La vue reste ouverte pour ajouter le titre à une autre playlist : le nombre de morceaux change et le « + » devient une coche quelques secondes
  var ajouter = function (e) {
    var ligne = e.target.closest('[data-evs-am-playlist]'), nom = ''
    // Dans le champ du nom, seule la touche Entrée agit
    if (!choisi || !(ligne || e.target.closest('[data-evs-am-nouvelle], [data-evs-am-creer]') || (e.type === 'keydown' && e.target === champ))) return
    e.preventDefault(); e.stopPropagation()
    if (e.target.closest('[data-evs-am-nouvelle]')) { formulaire.hidden = false; champ.focus(); return }
    if (!ligne) { nom = champ.value.trim(); if (!nom) { champ.focus(); return } }
    if (vue.querySelector('.evs-attente')) return
    var occupe = ligne || formulaire, titre = choisi
    occupe.classList.add('evs-attente'); furtif(T_TI.envoi.replace('%p', function () { return nom || ligne.querySelector('.evs-rb-nm').textContent }), 'attente')
    appelTitre({ action: 'titreAjouter', service: choisi.service, album: choisi.album, titre: choisi.titre, playlist: ligne ? ligne.getAttribute('data-evs-am-playlist') : 0, nouveau: nom }).then(function (r) {
      bilanPl(r, T_TI)
      if (!ligne) {
        champ.value = ''; champ.blur(); formulaire.hidden = true
        // Autre titre choisi entre-temps : sa liste, relue depuis, montre déjà la nouvelle playlist
        if (choisi !== titre || !document.contains(formulaire)) return
        ligne = rangPl(r); formulaire.insertAdjacentElement('afterend', ligne)
      }
      var signe = ligne.querySelector('.evs-am-signe')
      ligne.querySelector('.evs-rb-dt').textContent = nombrePl(r.morceaux, T_TI)
      if (!r.ajoute) return
      ligne.classList.add('evs-pl-fait'); signe.className = 'fas fa-check evs-am-signe'
      setTimeout(function () { ligne.classList.remove('evs-pl-fait'); signe.className = 'fas fa-plus evs-am-signe' }, 4000)
    }).catch(function (x) { furtif(x.message || T_TI.refus, 'erreur') }).then(function () { occupe.classList.remove('evs-attente') })
  }
  liste.addEventListener('click', ajouter)
  liste.addEventListener('keydown', function (e) { if (e.key === 'Enter' || (e.key === ' ' && e.target !== champ)) ajouter(e) })
  vue.querySelector('.evs-pc-retour').addEventListener('click', function () { var quitter = choisi.quitter; choisi = null; quitter() })
  return ouvrir
})()

JS;
	}

	/** Script de « À suivre », à joindre après scriptTitres() : le « + » d'une ligne ouvre le choix de la playlist, « ← Retour » rend la liste là où elle était ; @return string JavaScript (« m » : la fenêtre) */
	private static function scriptFile() {
		return <<<'JS'
;(function () {
  var vue = m.querySelector('.evs-file-vue'), ajout = m.querySelector('.evs-file .evs-am-vue-ajout')
  if (!vue || !ajout) return
  // Élément qui défile autour de la liste (fenêtre de Jeedom, ou page sur mobile)
  var defilant = function () { for (var x = m; x && x !== document.body; x = x.parentElement) if (x.scrollTop > 0) return x; return document.scrollingElement || document.documentElement }
  var choisir = function (e) {
    var b = e.target.closest('[data-evs-am-ajout]')
    if (!b || !vue.contains(b)) return
    e.preventDefault(); e.stopPropagation()
    var zone = defilant(), haut = zone.scrollTop
    vue.hidden = true; ajout.hidden = false; zone.scrollTop = 0
    ouvrirAjout('file', b.closest('.evs-file-rang'), function () { ajout.hidden = true; vue.hidden = false; zone.scrollTop = haut; b.focus({ preventScroll: true }) })
  }
  vue.addEventListener('click', choisir)
  vue.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') choisir(e) })
})()

JS;
	}

	/** Nettoyage quotidien du cache commun des paroles LRCLIB (planifié par Jeedom, jamais par le démon) ; et des sauvegardes du plugin de plus de 3 mois */
	public static function cronDaily() {
		eversoloParoles::nettoyer();
		eversoloSauvegarde::nettoyer();
	}

	/** Aperçu d'un candidat de la recherche ; @return array lignes [ms, texte] (ms -1 : paroles non synchronisées) */
	public function parolesApercu($index) {
		$texte = $this->getApi()->parolesCandidat(intval($index));
		$lignes = eversoloApi::analyserLrc($texte);
		if (count($lignes) === 0) {
			foreach (preg_split('/\r\n|\r|\n/', trim($texte)) as $l) {
				$lignes[] = array(-1, trim($l));
			}
		}
		return $lignes;
	}

	/**
	 * Enregistre sur le lecteur les paroles d'un candidat pour le titre en cours (écriture).
	 * @return bool vrai ; @throws Exception modification non autorisée (option « Autoriser la modification » et droit d'exécution exigés)
	 */
	public function parolesEnregistrer($index) {
		if (!$this->reglagesModifiables()) {
			throw new Exception(__('La modification des réglages avancés n\'est pas autorisée sur cet équipement', __FILE__));
		}
		$t = $this->parolesTitreCourant();
		$this->getApi()->enregistrerParoles(intval($index), $t['id']);
		$this->setCache('parolesVerifiees', null);
		log::add('eversolo', 'info', $this->getHumanName() . ' ' . __('paroles enregistrées sur le lecteur', __FILE__) . ' (id ' . $t['id'] . ')');
		return true;
	}

	/**
	 * Contenu d'une vue des fenêtres Bibliothèque et Favoris, lu sur le lecteur.
	 * Chaque paramètre reçu du navigateur est contrôlé ici. @param array $d vue, cat, texte, source, uri, id, debut, service
	 * @return array html, total, suite (début de la page suivante), encore (une suite existe) ; favorisResume : voir cette méthode
	 */
	public function biblioVue(array $d) {
		$vue = isset($d['vue']) ? (string) $d['vue'] : '';
		$debut = max(0, intval(isset($d['debut']) ? $d['debut'] : 0));
		$contexte = array('eq' => intval($this->getId()));
		$api = $this->getApi();
		switch ($vue) {
			case 'recherche':
				$r = eversoloBiblio::rechercher($api, (string) $d['cat'], (string) $d['texte'], $debut);
				break;
			case 'recents':
				$r = eversoloBiblio::recents($api, (string) $d['cat'] === 'titres' ? 'titres' : 'albums', $debut);
				break;
			case 'favorisResume':
				return $this->favorisResume();
			case 'favoris':
				$titres = (string) $d['cat'] === 'titres';
				$service = isset($d['service']) ? (string) $d['service'] : 'bibliotheque';
				$biblio = $service === 'bibliotheque';
				$r = $biblio ? eversoloBiblio::favoris($api, (string) $d['cat'], $debut) : $this->favorisService($service, (string) $d['cat'], $debut);
				// Titre de streaming : liste du plugin, le droit de commander suffit
				$contexte['retirer'] = $titres && ($biblio ? $this->playlistsModifiables() : $this->hasRight('x'));
				$contexte['ajouter'] = $this->playlistsModifiables();
				break;
			case 'cibles':
				$r = $this->ciblesPlaylist((string) ($d['genre'] ?? ''), (string) ($d['ref'] ?? ''), (string) ($d['texte'] ?? ''));
				break;
			case 'album':
				$r = eversoloBiblio::titresAlbum($api, intval($d['id']), $debut);
				break;
			case 'artiste':
			case 'compositeur':
				$r = eversoloBiblio::albumsDe($api, $vue, intval($d['id']), $debut);
				break;
			case 'sources':
				// Une seule source (cas courant) : sa racine s'ouvre directement
				$sources = eversoloBiblio::sources($api);
				if (count($sources) === 1) {
					return $this->biblioVue(array('vue' => 'dossier', 'source' => $sources[0]['id'], 'uri' => '', 'debut' => $debut));
				}
				$lignes = array();
				foreach ($sources as $src) {
					$lignes[] = array('type' => 'dossier', 'id' => 0, 'nom' => $src['nom'], 'detail' => $src['titres'] . ' ' . __('titres', __FILE__), 'chemin' => '', 'source' => $src['id']);
				}
				$r = array('total' => count($lignes), 'lignes' => $lignes);
				break;
			case 'dossier':
				$uri = isset($d['uri']) ? (string) $d['uri'] : '';
				$r = eversoloBiblio::dossier($api, intval($d['source']), $uri, $debut);
				$contexte += array('source' => intval($d['source']), 'uri' => $uri, 'tri' => 0);
				break;
			default:
				throw new Exception(__('Vue inconnue', __FILE__));
		}
		$n = count($r['lignes']);
		$suite = $debut + $n;
		$encore = !in_array($vue, array('sources', 'album', 'cibles'), true) && $suite < $r['total'];
		return array('html' => eversoloBiblio::htmlLignes($r['lignes'], $contexte), 'total' => max(0, intval($r['total'])), 'suite' => $suite, 'encore' => $encore && $n > 0,
			'aide' => $vue === 'cibles' ? __('Choisissez la playlist de l\'appareil où ajouter tous les titres.', __FILE__) : '');
	}

	/**
	 * Lance ce que décrit $quoi (album, titre d'un dossier, ajout à la file) ; paramètres contrôlés
	 * par eversoloBiblio. Journalisé sans chemin ni adresse de flux. @param array $quoi ; @return bool vrai si le lecteur a accepté
	 */
	public function biblioJouer(array $quoi) {
		$avant = $this->titreAffiche();
		$api = $this->getApi();
		$type = isset($quoi['quoi']) ? (string) $quoi['quoi'] : '';
		if ($type === 'album') {
			eversoloBiblio::lancerAlbum($api, intval($quoi['album']), intval(isset($quoi['musique']) ? $quoi['musique'] : 0));
		} elseif ($type === 'dossier') {
			eversoloBiblio::lancerDossier($api, intval($quoi['source']), (string) $quoi['uri'], intval($quoi['musique']), intval(isset($quoi['tri']) ? $quoi['tri'] : 0));
		} elseif ($type === 'file') {
			eversoloBiblio::ajouterFile($api, intval($quoi['musique']));
		} elseif ($type === 'favori') {
			$this->lancerFavori((string) ($quoi['cle'] ?? ''));
		} elseif ($type === 'appareil') {
			$this->lancerFavoriAppareil((string) ($quoi['genre'] ?? ''), (string) ($quoi['ref'] ?? ''));
		} else {
			throw new Exception(__('Action inconnue', __FILE__));
		}
		log::add('eversolo', 'info', $this->getHumanName() . ' ' . __('lecture depuis la bibliothèque', __FILE__) . ' (' . $type . ')');
		if ($type !== 'file') {
			$this->releverLancement($avant);
		}
		return true;
	}

	/**
	 * Script des fenêtres Services (historique du lecteur) et Favoris : onglets, filtre par service, « Afficher 40 de plus »,
	 * files précédentes chargées à la demande, relance d'un titre. @param int $idEq équipement ; @return string JavaScript (sans « # »)
	 */
	public static function scriptHistorique($idEq) {
		return ";(function () {\n"
			. "  var appel = function (donnees) {\n"
			. "    var corps = new URLSearchParams(); corps.append('id', " . json_encode($idEq) . ")\n"
			. "    Object.keys(donnees).forEach(function (k) { corps.append(k, donnees[k]) })\n"
			. "    return fetch('plugins/eversolo/core/ajax/eversolo.ajax.php', { method: 'POST', credentials: 'same-origin', body: corps }).then(function (r) { return r.json() })\n"
			. "      .then(function (r) { if (!r || r.state != 'ok') throw new Error(r && r.result ? String(r.result) : ''); return r.result })\n"
			. "  }\n"
			. "  var dire = function (zone, t) { var e = zone && zone.querySelector('.evs-lh-etat'); if (e) e.textContent = t }\n"
			// Services présents seulement dans les files précédentes : filtre et titres ajoutés une fois l'historique affiché
			. "  var servicesFiles = function (d) {\n"
			. "    var zone = d.querySelector('.evs-lh[data-evs-lh-perimetre=\"streaming\"]'), puces = zone && zone.querySelector('[data-evs-lh-panneau=\"recents\"] .evs-lh-puces')\n"
			. "    if (!puces) return\n"
			. "    appel({ action: 'lecteurHistorique', mode: 'services', ordre: d.getAttribute('data-evs-lh-ordre') || '[]' }).then(function (r) {\n"
			. "      (r && r.services || []).forEach(function (s) {\n"
			. "        var b = document.createElement('button'), l = document.createElement('div'), avant = null\n"
			. "        b.type = 'button'; b.setAttribute('data-role', 'none'); b.setAttribute('data-evs-lh-filtre', s.nom); b.setAttribute('data-evs-lh-rang', s.rang); b.setAttribute('data-evs-lh-files', '1')\n"
			. "        b.setAttribute('aria-pressed', 'false'); b.title = " . json_encode(__('Titres des files précédentes (le lecteur ne garde pas ce service dans ses récents)', __FILE__)) . "; b.textContent = s.nom\n"
			. "        puces.querySelectorAll('[data-evs-lh-rang]').forEach(function (x) { if (!avant && Number(x.getAttribute('data-evs-lh-rang')) > Number(s.rang)) avant = x })\n"
			. "        puces.insertBefore(b, avant)\n"
			. "        l.className = 'evs-lh-liste'; l.setAttribute('data-evs-lh-liste', 'service'); l.setAttribute('data-evs-lh-service', s.nom); l.hidden = true; l.innerHTML = s.html\n"
			. "        var lr = zone.querySelector('[data-evs-lh-liste=\"recents\"]'); lr.parentNode.insertBefore(l, lr.nextSibling)\n"
			. "      })\n"
			. "    }).catch(function () {})\n"
			. "  }\n"
			// Historique lu après l'ouverture de la fenêtre (elle s'affiche sans attendre le lecteur)
			. "  m.querySelectorAll('[data-evs-lh-differe]').forEach(function (d) {\n"
			. "    appel({ action: 'historiqueHtml', perimetre: d.getAttribute('data-evs-lh-differe'), ordre: d.getAttribute('data-evs-lh-ordre') || '[]' })\n"
			. "      .then(function (r) { d.innerHTML = r || ''; servicesFiles(d) })\n"
			. "      .catch(function (x) { d.textContent = (x && x.message) || " . json_encode(__('Historique illisible.', __FILE__)) . " })\n"
			. "  })\n"
			. "  var filtrer = function (zone) {\n"
			. "    var b = zone.querySelector('[data-evs-lh-filtre][aria-pressed=\"true\"]'), f = b ? b.getAttribute('data-evs-lh-filtre') : 'tous', vus = 0\n"
			// Filtre d'un service lu dans les files précédentes : sa liste remplace celle des récents
			. "    var files = !!(b && b.hasAttribute('data-evs-lh-files')), lr = zone.querySelector('[data-evs-lh-liste=\"recents\"]')\n"
			. "    zone.querySelectorAll('[data-evs-lh-liste=\"service\"]').forEach(function (l) { l.hidden = !files || l.getAttribute('data-evs-lh-service') !== f }); if (lr) lr.hidden = files\n"
			. "    if (files) { var vf = zone.querySelector('[data-evs-lh-filtre-vide]'); if (vf) vf.hidden = true; return }\n"
			. "    zone.querySelectorAll('[data-evs-lh-liste=\"recents\"] .evs-lh-ligne').forEach(function (l) { var ok = f == 'tous' || l.getAttribute('data-evs-service') == f; l.hidden = !ok; if (ok) vus++ })\n"
			. "    var v = zone.querySelector('[data-evs-lh-filtre-vide]'); if (v) v.hidden = vus > 0 || !zone.querySelector('[data-evs-lh-liste=\"recents\"] .evs-lh-ligne')\n"
			. "  }\n"
			. "  var ouvrirFile = function (zone, b) {\n"
			. "    zone.querySelectorAll('[data-evs-lh-file]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false') })\n"
			. "    var liste = zone.querySelector('[data-evs-lh-liste=\"files\"]'); liste.textContent = ''\n"
			. "    dire(zone, " . json_encode(__('Lecture de la file…', __FILE__)) . ")\n"
			. "    appel({ action: 'lecteurHistorique', mode: 'file', fichier: b.getAttribute('data-evs-lh-file'), debut: 0, perimetre: zone.getAttribute('data-evs-lh-perimetre') || 'streaming' })\n"
			. "      .then(function (r) { liste.innerHTML = r.html; dire(zone, r.total ? '' : (zone.getAttribute('data-evs-lh-perimetre') === 'local' ? " . json_encode(__('Aucun fichier local dans cette file.', __FILE__)) . " : " . json_encode(__('Aucun titre de streaming dans cette file.', __FILE__)) . ")) })\n"
			. "      .catch(function () { dire(zone, " . json_encode(__('Lecture de la file impossible.', __FILE__)) . ") })\n"
			. "  }\n"
			// Une file relancée devient « En cours » et les autres changent de rang : boutons refaits, la liste affichée ne bouge pas
			. "  var relireFiles = function (zone) {\n"
			. "    var puces = zone.querySelector('[data-evs-lh-panneau=\"files\"] .evs-lh-puces'); if (!puces) return\n"
			. "    appel({ action: 'lecteurHistorique', mode: 'files', perimetre: zone.getAttribute('data-evs-lh-perimetre') || 'streaming' }).then(function (r) {\n"
			. "      var files = r && r.files || [], choisie = puces.querySelector('[aria-pressed=\"true\"]'), fichier = choisie ? choisie.getAttribute('data-evs-lh-file') : null\n"
			. "      if (!files.length) return\n"
			. "      if (fichier && !files.some(function (f) { return f.fichier === fichier })) fichier = ''\n"
			. "      puces.textContent = ''\n"
			. "      files.forEach(function (f) {\n"
			. "        var b = document.createElement('button'); b.type = 'button'; b.setAttribute('data-role', 'none'); b.setAttribute('data-evs-lh-file', f.fichier)\n"
			. "        b.setAttribute('aria-pressed', f.fichier === fichier ? 'true' : 'false'); b.textContent = f.nom; puces.appendChild(b)\n"
			. "      })\n"
			. "    }).catch(function () {})\n"
			. "  }\n"
			. "  m.addEventListener('click', function (e) {\n"
			. "    var zone = e.target.closest('.evs-lh'); if (!zone) return\n"
			. "    var o = e.target.closest('[data-evs-lh-onglet]')\n"
			. "    if (o && !o.disabled) {\n"
			. "      e.preventDefault()\n"
			. "      zone.querySelectorAll('[data-evs-lh-onglet]').forEach(function (x) { x.setAttribute('aria-selected', x === o ? 'true' : 'false') })\n"
			. "      zone.querySelectorAll('[data-evs-lh-panneau]').forEach(function (p) { p.hidden = p.getAttribute('data-evs-lh-panneau') != o.getAttribute('data-evs-lh-onglet') })\n"
			. "      var premiere = zone.querySelector('[data-evs-lh-panneau=\"files\"]:not([hidden]) [data-evs-lh-file]')\n"
			. "      if (premiere && !zone.querySelector('[data-evs-lh-file][aria-pressed=\"true\"]')) ouvrirFile(zone, premiere)\n"
			. "      return\n"
			. "    }\n"
			. "    var f = e.target.closest('[data-evs-lh-filtre]')\n"
			. "    if (f) {\n"
			. "      e.preventDefault(); zone.querySelectorAll('[data-evs-lh-filtre]').forEach(function (x) { x.setAttribute('aria-pressed', x === f ? 'true' : 'false') }); filtrer(zone)\n"
			. "      return\n"
			. "    }\n"
			. "    var q = e.target.closest('[data-evs-lh-file]')\n"
			. "    if (q) { e.preventDefault(); ouvrirFile(zone, q); return }\n"
			. "    var l = e.target.closest('[data-evs-relancer]')\n"
			. "    if (l && !l.disabled) {\n"
			. "      e.preventDefault(); l.disabled = true; dire(zone, l.getAttribute('data-evs-service') === " . json_encode(self::SERVICE_FILES) . " ? " . json_encode(self::attenteAmazon()) . " : " . json_encode(__('Envoi au lecteur…', __FILE__)) . ")\n"
			. "      appel({ action: 'lecteurRelancer', mode: l.getAttribute('data-evs-mode'), titre: l.getAttribute('data-evs-relancer'), piste: l.getAttribute('data-evs-piste') || '', fichier: l.getAttribute('data-evs-file') || '',\n"
			. "        nom: (l.querySelector('b') || l).textContent, artiste: l.getAttribute('data-evs-artiste') || '', album: l.getAttribute('data-evs-album') || '' })\n"
			// L'icône du service relancé est choisie sans attendre le relevé du démon
			. "        .then(function () { dire(zone, " . json_encode(__('Titre relancé.', __FILE__)) . "); if (m.evsServiceEnCours) m.evsServiceEnCours(l.getAttribute('data-evs-service')); setTimeout(function () { relireFiles(zone) }, 1500) })\n"
			. "        .catch(function (x) { dire(zone, (x && x.message) || " . json_encode(__('Échec de la relance.', __FILE__)) . ") })\n"
			. "        .then(function () { l.disabled = false })\n"
			. "    }\n"
			. "  })\n"
			. "})()\n";
	}

	/**
	 * Script de la fenêtre Streaming : l'icône du service en cours suit la commande info « origine » tant que la fenêtre est ouverte
	 * (m.evsServiceEnCours(nom) la choisit aussitôt après une relance). @return string JavaScript (sans « # »)
	 */
	private function scriptServiceEnCours() {
		$cmd = $this->getCmd('info', 'origine');
		return ";(function () {\n"
			. "  var id = " . json_encode(is_object($cmd) ? intval($cmd->getId()) : 0) . ", icones = Array.prototype.slice.call(m.querySelectorAll('[data-evs-suivi]'))\n"
			. "  if (!icones.length) return\n"
			// Même rapprochement que l'affichage de départ : nom égal, sinon l'un contenu dans l'autre
			. "  m.evsServiceEnCours = function (nom) {\n"
			. "    nom = String(nom || '').trim().toLowerCase()\n"
			. "    var trouve = null\n"
			. "    if (nom) icones.forEach(function (x) {\n"
			. "      var n = x.getAttribute('data-evs-suivi')\n"
			. "      if (n === nom || (!trouve && (n.indexOf(nom) >= 0 || nom.indexOf(n) >= 0))) trouve = x\n"
			. "    })\n"
			. "    icones.forEach(function (x) {\n"
			. "      var actif = x === trouve\n"
			. "      x.setAttribute('aria-pressed', actif ? 'true' : 'false')\n"
			. "      if (x.classList.contains('btn')) { x.classList.toggle('btn-primary', actif); x.classList.toggle('btn-default', !actif) }\n"
			. "    })\n"
			. "  }\n"
			. "  evsSuivreInfo(id, m.evsServiceEnCours)\n"
			. "})()\n" . self::scriptSuivreInfo();
	}

	/**
	 * Fonction evsSuivreInfo(id, f) des fenêtres : f(valeur) est appelée à chaque nouvelle valeur de l'info Jeedom, tant que la fenêtre m est ouverte.
	 * @return string JavaScript (sans « # »)
	 */
	private static function scriptSuivreInfo() {
		return ";function evsSuivreInfo(id, f) {\n"
			. "  if (!id) return\n"
			. "  var suivre = function (v) { if (document.body.contains(m)) f(v) }\n"
			// Tuile du plugin affichée : son registre reçoit déjà la commande
			. "  var tuiles = window.eversoloTuiles && window.eversoloTuiles.parCmd\n"
			. "  if (tuiles && tuiles[id]) {\n"
			. "    suivre.carte = m\n"
			. "    tuiles[id] = tuiles[id].filter(function (x) { return x.carte && document.body.contains(x.carte) }).concat([suivre])\n"
			. "    return\n"
			. "  }\n"
			// Affichage standard : ajouté à la fonction du widget Jeedom, sans la remplacer
			. "  if (!window.jeedom || !jeedom.cmd || !jeedom.cmd.update) return\n"
			. "  var recevoir = function (o) { suivre(o && o.value !== undefined ? o.value : (o ? o.display_value : '')) }, avant = jeedom.cmd.update[id]\n"
			. "  if (Array.isArray(avant)) avant.push(recevoir)\n"
			. "  else if (typeof avant == 'function') jeedom.cmd.update[id] = function (o) { avant.apply(this, arguments); recevoir(o) }\n"
			. "  else if (typeof jeedom.cmd.addUpdateFunction == 'function') jeedom.cmd.addUpdateFunction(id, recevoir)\n"
			. "  else jeedom.cmd.update[id] = recevoir\n"
			. "}\n";
	}

	/** Bandeau des réglages avancés : DSP, égaliseur, style sonore et caisson suivent leurs infos Jeedom, comme la tuile. @return string JavaScript (sans « # ») */
	private function scriptBandeau() {
		$ids = array();
		foreach (array('dsp' => 'dsp', 'egaliseur' => 'egaliseur', 'style' => 'style_sonore', 'caisson' => 'caisson') as $repere => $info) {
			$cmd = $this->getCmd('info', $info);
			$ids[$repere] = is_object($cmd) ? intval($cmd->getId()) : 0;
		}
		return self::scriptSuivreInfo() . "var evsInfosBandeau = " . json_encode($ids) . "\n"
			. "Object.keys(evsInfosBandeau).forEach(function (k) { evsSuivreInfo(evsInfosBandeau[k], function (v) { var x = {}; x[k] = v; evsBandeau(x) }) })\n";
	}

	/**
	 * Script de la fenêtre « Paroles » : défilement synchronisé sur la position de lecture (commande info « position »,
	 * interpolée entre deux relevés), fenêtre relue au changement de titre, recherche / aperçu / enregistrement. @return string JavaScript (sans « # »)
	 */
	private function scriptParoles() {
		$ids = array();
		foreach (array('position', 'statut', 'titre', 'duree', 'volume', 'volume_db', 'mode_lecture') as $lid) {
			$cmd = $this->getCmd('info', $lid);
			$ids[$lid] = is_object($cmd) ? intval($cmd->getId()) : 0;
		}
		// Commandes du mode karaoké (boutons de la ligne de contrôle), par identifiant d'action
		$actions = array();
		foreach (array('lecture', 'pause', 'suivant', 'precedent', 'volume_monter', 'volume_baisser', 'position_regler', 'file_lire', 'playlist_lancer', 'mode_lecture_choisir') as $lid) {
			$cmd = $this->getCmd('action', $lid);
			$actions[$lid] = is_object($cmd) ? intval($cmd->getId()) : 0;
		}
		// Pas des boutons + et − du volume, en % et en dB : la valeur attendue s'affiche sans attendre le lecteur
		$volumeMax = max(1, intval($this->getCache('volumeMax', 100)));
		$pasDb = floatval($this->getCache('pasDb', 0));
		$pasBrut = eversoloApi::pasVolumeBrut($this->unitePas(), $this->pasVolume(), $pasDb, $volumeMax);
		$pas = array('choisi' => $this->pasVolume(), 'pourcent' => $pasBrut * 100 / $volumeMax, 'db' => $pasBrut * ($pasDb > 0 ? $pasDb : 0.5));
		return ";(function () {\n"
			. "  var idEq = " . json_encode(intval($this->getId())) . ", ids = " . json_encode($ids) . ", actions = " . json_encode($actions) . ", pas = " . json_encode($pas) . "\n"
			. "  var zone = m.querySelector('.evs-par'); if (!zone) return\n"
			. "  var pos = " . json_encode(floatval($this->valeurInfo('position'))) . ", depuis = Date.now(), joue = " . json_encode($this->valeurInfo('statut') === 'Lecture') . "\n"
			. "  var titreOuvert = zone.getAttribute('data-evs-titre-ouvert') || ''\n"
			. "  var vivant = function () { return document.body.contains(zone) }\n"
			. "  var ecouter = function (id, f) {\n"
			. "    if (!id || !window.eversoloTuiles) return\n"
			. "    var l = function (v) { if (vivant()) f(v) }; l.carte = zone\n"
			. "    window.eversoloTuiles.parCmd[id] = (window.eversoloTuiles.parCmd[id] || []).filter(function (x) { return x.carte && document.body.contains(x.carte) }).concat([l])\n"
			. "  }\n"
			. "  var relire = function () {\n"
			. "    var parent = m.parentNode, corps = new URLSearchParams()\n"
			. "    corps.append('action', 'listeHtml'); corps.append('id', idEq); corps.append('type', 'paroles')\n"
			. "    fetch('plugins/eversolo/core/ajax/eversolo.ajax.php', { method: 'POST', credentials: 'same-origin', body: corps }).then(function (r) { return r.json() })\n"
			. "      .then(function (r) { if (r && r.state == 'ok' && window.jQuery && parent && document.body.contains(parent)) jQuery(parent).html(r.result) })\n"
			. "  }\n"
			. "  ecouter(ids.position, function (v) { pos = parseFloat(v) || 0; depuis = Date.now() })\n"
			. "  ecouter(ids.statut, function (v) { pos = maintenant() / 1000; depuis = Date.now(); joue = String(v) == 'Lecture' })\n"
			. "  ecouter(ids.titre, function (v) { if (String(v) !== titreOuvert) { titreOuvert = String(v); relire() } })\n"
			. "  var maintenant = function () { return (pos * 1000) + (joue ? Date.now() - depuis : 0) }\n"
			. "  var cadre = zone.querySelector('[data-evs-par-sync]'), lignes = cadre ? Array.prototype.slice.call(cadre.querySelectorAll('[data-evs-t]')) : [], actuelle = null, minuterie = null\n"
			. "  var suivre = function () {\n"
			. "    if (!vivant()) { clearInterval(minuterie); return }\n"
			. "    var t = maintenant(), choisie = null\n"
			. "    for (var i = 0; i < lignes.length; i++) { if (parseInt(lignes[i].getAttribute('data-evs-t'), 10) <= t) choisie = lignes[i]; else break }\n"
			. "    if (choisie === actuelle) return\n"
			. "    if (actuelle) actuelle.classList.remove('evs-par-active')\n"
			. "    actuelle = choisie\n"
			. "    if (actuelle) { actuelle.classList.add('evs-par-active'); cadre.scrollTop = Math.max(0, actuelle.offsetTop - cadre.offsetTop - cadre.clientHeight / 2 + actuelle.offsetHeight / 2) }\n"
			. "  }\n"
			. "  if (lignes.length) { minuterie = setInterval(suivre, 250); suivre() }\n"
			. "  var origine = m.querySelector('[data-evs-origine]'), origineTxt = origine ? origine.querySelector('span:last-child') : null\n"
			. "  var dire0 = function (texte, roue) { if (!origine) return; origine.hidden = !texte; origine.classList.toggle('evs-attente', !!roue); if (origineTxt) origineTxt.textContent = texte || '' }\n"
			. "  var notes = [], zoneNotes = m.querySelector('[data-evs-notes]')\n"
			. "  var noter = function (texte) {\n"
			. "    if (!zoneNotes || !texte) return\n"
			. "    if (notes.indexOf(texte) < 0) notes.push(texte)\n"
			. "    var modele = !!m.querySelector('.evs-section .evs-info'), t = notes.join(' ')\n"
			. "    zoneNotes.textContent = ''; zoneNotes.hidden = false\n"
			. "    if (modele) { var i = document.createElement('span'); i.className = 'evs-info'; i.tabIndex = 0; i.setAttribute('role', 'button'); i.textContent = 'i'; var b = document.createElement('span'); b.className = 'evs-bulle'; b.setAttribute('role', 'tooltip'); b.textContent = t; i.appendChild(b); zoneNotes.appendChild(i) }\n"
			. "    else { var j = document.createElement('i'); j.className = 'fas fa-info-circle'; j.title = t; zoneNotes.appendChild(j) }\n"
			. "  }\n"
			. "  zone.querySelectorAll('[data-evs-note]').forEach(function (e) { noter(e.getAttribute('data-evs-note')) })\n"
			. "  var zoneMode = m.querySelector('[data-evs-mode]'), textesMode = { texte: " . json_encode(__('Texte seul, sans synchronisation', __FILE__)) . ", ligne: " . json_encode(__('Synchronisées ligne par ligne', __FILE__)) . ", mot: " . json_encode(__('Synchronisées au mot (le défilement suit la ligne)', __FILE__)) . ", aucun: " . json_encode(__('Pas de paroles pour ce titre', __FILE__)) . " }, lettresMode = { texte: 'T', ligne: 'S', mot: 'W', aucun: 'N' }\n"
			. "  var direMode = function (mode) {\n"
			. "    if (!zoneMode) return\n"
			. "    zoneMode.textContent = ''\n"
			. "    if (!textesMode[mode]) { zoneMode.hidden = true; return }\n"
			. "    var i = document.createElement('span'); i.className = 'evs-par-lettre evs-par-mode-' + mode; i.textContent = lettresMode[mode]; i.title = textesMode[mode]; i.setAttribute('aria-label', textesMode[mode])\n"
			. "    zoneMode.appendChild(i); zoneMode.hidden = false\n"
			. "  }\n"
			. "  if (zone.querySelector('[data-evs-note]') && !zone.querySelector('[data-evs-lrclib]')) direMode('aucun')\n"
			. "  var syncLecteur = zone.querySelector('[data-evs-origine-texte]')\n"
			. "  if (syncLecteur) { dire0(syncLecteur.getAttribute('data-evs-origine-texte'), false); direMode(syncLecteur.getAttribute('data-evs-origine-mode')) }\n"
			. "  var kar = zone.querySelector('[data-evs-karaoke]')\n"
			. "  if (kar) {\n"
			. "    var exec = function (nom, valeur, suite) { if (!actions[nom] || !window.jeedom) return; var q = { id: actions[nom] }; if (valeur) q.value = valeur; if (suite) q.success = suite; jeedom.cmd.execute(q) }\n"
			. "    var mmss = function (s) { s = Math.max(0, parseInt(s, 10) || 0); return Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2) }\n"
			. "    var durS = parseInt(" . json_encode($this->valeurInfo('duree')) . ", 10) || 0, vol = " . json_encode($this->valeurInfo('volume')) . ", volDb = " . json_encode($this->valeurInfo('volume_db')) . ", enDb = " . json_encode($this->uniteVolume() === 'db') . ", volRecu = vol, volDbRecu = volDb, saisieVol = 0\n"
			. "    var kPos = kar.querySelector('[data-evs-kar-pos]'), kDur = kar.querySelector('[data-evs-kar-duree]'), kRempli = kar.querySelector('[data-evs-kar-rempli]'), kVol = kar.querySelector('[data-evs-kar-vol]'), kPlay = kar.querySelector('[data-evs-kar=lecture] i')\n"
			. "    var dbTxt = function (db) { db = Math.round(db * 2) / 2; return (db > 0 ? '+' : '') + String(db).replace('.', ',') }\n"
			. "    var restant = false; try { restant = window.localStorage.getItem('eversolo_temps_restant') === '1' } catch (e) {}\n"
			. "    // Un pas de volume : valeur attendue affichée tout de suite, celle du lecteur la remplace ensuite ; suite (appui maintenu) : appelée une fois le pas exécuté ; false à la limite\n"
			. "    var pasVol = function (sens, suite) {\n"
			. "      var nom = sens > 0 ? 'volume_monter' : 'volume_baisser', v = parseFloat(vol); if (!actions[nom]) return false\n"
			. "      if (suite && !isNaN(v) && (sens > 0 ? v >= 100 : v <= 0)) return false\n"
			. "      if (!isNaN(v)) { var n = Math.max(0, Math.min(100, v + sens * pas.pourcent)); vol = n; if (!isNaN(parseFloat(volDb))) volDb = parseFloat(volDb) + (n - v) * pas.db / pas.pourcent; saisieVol = Date.now() + 2500; majKar() }\n"
			. "      envoyerPas(sens, suite)\n"
			. "    }\n"
			. "    // Un envoi à la fois : les pas demandés pendant l'attente partent ensemble (eversolo.maintien.js)\n"
			. "    var envoyerPas = window.eversoloUnParUn(function (n, fini) {\n"
			. "      if (!n) return fini()\n"
			. "      saisieVol = Date.now() + 3500\n"
			. "      exec(n > 0 ? 'volume_monter' : 'volume_baisser', Math.abs(n) > 1 ? { pas: Math.abs(n) } : null, function () { saisieVol = Date.now() + 2500; fini() })\n"
			. "    }, function (avant, n) { return avant + n })\n"
			. "    kar.addEventListener('pointerdown', function (e) {\n"
			. "      var b = e.target.closest('[data-evs-kar^=volume]'); if (!b || !window.eversoloMaintien) return\n"
			. "      var sens = b.getAttribute('data-evs-kar') === 'volume_monter' ? 1 : -1\n"
			. "      window.eversoloMaintien(e, b, sens, pas.choisi, function (suite) { return pasVol(sens, suite) })\n"
			. "    })\n"
			. "    var majKar = function () {\n"
			. "      if (Date.now() > saisieVol) { vol = volRecu; volDb = volDbRecu }\n"
			. "      var t = Math.floor(maintenant() / 1000)\n"
			. "      kPos.textContent = (restant && durS > 0) ? '\u2212' + mmss(Math.max(0, durS - t)) : mmss(t); kDur.textContent = durS > 0 ? mmss(durS) : ''; kRempli.style.width = durS > 0 ? Math.min(100, t * 100 / durS) + '%' : '0%'\n"
			. "      kVol.textContent = enDb ? (volDb === '' || isNaN(parseFloat(volDb)) ? '' : dbTxt(parseFloat(volDb)) + ' dB') : (vol === '' ? '' : Math.round(vol) + ' %')\n"
			. "      if (kPlay) kPlay.className = 'fas fa-' + (joue ? 'pause' : 'play')\n"
			. "    }\n"
			. "    ecouter(ids.duree, function (v) { durS = parseInt(v, 10) || 0; majKar() })\n"
			. "    ecouter(ids.volume, function (v) { volRecu = v; majKar() })\n"
			. "    if (ids.volume_db) ecouter(ids.volume_db, function (v) { volDbRecu = v; majKar() })\n"
			. "    ecouter(ids.statut, function () { majKar() })\n"
			. "    var panneau = zone.querySelector('[data-evs-kar-file]'), ouverte = ''\n"
			. "    var fermerFile = function () { if (panneau) { panneau.hidden = true; panneau.textContent = ''; ouverte = '' } }\n"
			. "    var rien = " . json_encode(__('Rien à afficher pour le moment.', __FILE__)) . "\n"
			. "    var ouvrirListe = function (nom, action, cmdId, enSlider) {\n"
			. "      if (!panneau) return\n"
			. "      if (ouverte === nom) { fermerFile(); return }\n"
			. "      ouverte = nom; panneau.hidden = false; panneau.textContent = " . json_encode(__('Chargement…', __FILE__)) . "\n"
			. "      var c = new URLSearchParams(); c.append('action', action); c.append('id', idEq)\n"
			. "      fetch('plugins/eversolo/core/ajax/eversolo.ajax.php', { method: 'POST', credentials: 'same-origin', body: c }).then(function (r) { return r.json() }).then(function (r) {\n"
			. "        if (!vivant() || ouverte !== nom) return\n"
			. "        panneau.textContent = ''\n"
			. "        var liste = (r && r.state == 'ok' && r.result) ? r.result : []\n"
			. "        if (!liste.length || !cmdId) { panneau.textContent = rien; return }\n"
			. "        liste.forEach(function (t) {\n"
			. "          var b = document.createElement('button'); b.type = 'button'; b.className = 'evs-lh-ligne'; b.setAttribute('data-role', 'none'); b.title = " . json_encode(__('Lire', __FILE__)) . "\n"
			// Petite pochette en début de ligne, avec une icône dessous si l'image manque
			. "          var v = document.createElement('span'), vi = document.createElement('i'); v.className = 'evs-kar-vignette'; vi.className = enSlider ? 'fas fa-music' : 'fas fa-stream'; vi.setAttribute('aria-hidden', 'true'); v.appendChild(vi)\n"
			. "          if (t.image) { var im = document.createElement('img'); im.alt = ''; im.loading = 'lazy'; im.addEventListener('error', function () { im.remove() }); im.src = t.image; v.appendChild(im) }\n"
			. "          b.appendChild(v)\n"
			. "          var s = document.createElement('span'); s.className = 'evs-lh-texte'; var t1 = document.createElement('b'); t1.textContent = t.titre; var t2 = document.createElement('small'); t2.textContent = t.sous\n"
			. "          s.appendChild(t1); s.appendChild(t2); b.appendChild(s)\n"
			. "          var d = document.createElement('span'); d.className = 'evs-lh-duree'; d.textContent = t.droite || ''; b.appendChild(d)\n"
			. "          b.addEventListener('click', function () { if (window.jeedom) jeedom.cmd.execute({ id: cmdId, value: enSlider ? { slider: t.valeur } : { select: String(t.valeur) } }); fermerFile() })\n"
			. "          panneau.appendChild(b)\n"
			. "        })\n"
			. "      }).catch(function () { if (vivant()) panneau.textContent = rien })\n"
			. "    }\n"
			. "    var modeAlea = " . json_encode(__('Aléatoire', __FILE__)) . ", modeNom = " . json_encode($this->valeurInfo('mode_lecture')) . "\n"
			. "    var majMode = function () { var m1 = kar.querySelector('[data-evs-kar=mode]'); if (m1) { var alea = modeNom === modeAlea; m1.classList.toggle('evs-kar-actif', alea); m1.setAttribute('aria-pressed', alea ? 'true' : 'false'); var i1 = m1.querySelector('i'); if (i1) i1.className = 'fas fa-' + (alea ? 'random' : 'long-arrow-alt-right') } }\n"
			. "    if (ids.mode_lecture) ecouter(ids.mode_lecture, function (v) { modeNom = String(v); majMode() })\n"
			. "    majMode()\n"
			. "    kar.addEventListener('click', function (e) {\n"
			. "      if (e.target.closest('[data-evs-kar-pos]')) { restant = !restant; try { window.localStorage.setItem('eversolo_temps_restant', restant ? '1' : '0') } catch (x) {} majKar(); return }\n"
			. "      var b = e.target.closest('[data-evs-kar]'); if (b) { e.preventDefault(); var a = b.getAttribute('data-evs-kar'); if (a === 'file') { ouvrirListe('file', 'fileKaraoke', actions.file_lire, true); return } if (a === 'playlist') { ouvrirListe('playlist', 'playlistsKaraoke', actions.playlist_lancer, false); return } if (a === 'mode') { if (actions.mode_lecture_choisir && window.jeedom) jeedom.cmd.execute({ id: actions.mode_lecture_choisir, value: { select: modeNom === modeAlea ? '0' : '2' } }); return } if (a.indexOf('volume_') === 0) { pasVol(a === 'volume_monter' ? 1 : -1); return } exec(a === 'lecture' ? (joue ? 'pause' : 'lecture') : a); return }\n"
			. "      var br = e.target.closest('[data-evs-kar-barre]')\n"
			. "      if (br && durS > 0) { var r = br.getBoundingClientRect(), s = Math.round(durS * Math.max(0, Math.min(1, (e.clientX - r.left) / r.width))); pos = s; depuis = Date.now(); exec('position_regler', { slider: s }); majKar() }\n"
			. "    })\n"
			. "    var kMin = setInterval(function () { if (!vivant()) { clearInterval(kMin); return } majKar() }, 500); majKar()\n"
			. "  }\n"
			. "  var lrc = zone.querySelector('[data-evs-lrclib]')\n"
			. "  if (lrc) {\n"
			. "    var noteLrc = '', attendDuree = false\n"
			. "    var rendre = function (r) {\n"
			// Les paroles d'un titre Bluetooth sont relues quand sa durée arrive : le premier affichage est remplacé
			. "      attendDuree = !!r.attend; if (noteLrc) notes.splice(notes.indexOf(noteLrc), 1); noteLrc = r.note || ''\n"
			. "      lrc.classList.remove('evs-attente'); dire0('LRCLIB', false)\n"
			. "      var cible = zone.querySelector('[data-evs-par-lrclib-lignes]')\n"
			. "      if (r.etat != 'trouve' || !cible) { direMode('aucun'); noter(r.etat == 'instrumental' ? " . json_encode(__('Morceau instrumental (LRCLIB).', __FILE__)) . " : (r.etat == 'erreur' ? " . json_encode(__('LRCLIB est injoignable pour le moment.', __FILE__)) . " + (r.detail ? ' (' + r.detail + ')' : '') : " . json_encode(__('Pas de paroles non plus sur LRCLIB.', __FILE__)) . ")); return }\n"
			. "      cible.textContent = ''; clearInterval(minuterie)\n"
			. "      noter(" . json_encode(__('Paroles fournies par LRCLIB (lrclib.net).', __FILE__)) . "); noter(noteLrc)\n"
			. "      direMode(r.mode)\n"
			. "      r.lignes.forEach(function (l) { var p = document.createElement('p'); if (r.synchro) p.setAttribute('data-evs-t', l[0]); p.textContent = l[1] || '\\u00a0'; cible.appendChild(p) })\n"
			. "      cible.hidden = false\n"
			. "      if (r.synchro) { cible.setAttribute('data-evs-par-sync', '1'); cadre = cible; lignes = Array.prototype.slice.call(cible.querySelectorAll('[data-evs-t]')); minuterie = setInterval(suivre, 250); suivre() }\n"
			. "    }\n"
			. "    var chargerLrc = function () {\n"
			. "      attendDuree = false; dire0('LRCLIB', true)\n"
			. "      var corpsL = new URLSearchParams(); corpsL.append('action', 'parolesLrclib'); corpsL.append('id', idEq)\n"
			. "      fetch('plugins/eversolo/core/ajax/eversolo.ajax.php', { method: 'POST', credentials: 'same-origin', body: corpsL }).then(function (x) { return x.json() })\n"
			. "        .then(function (x) { if (vivant()) rendre(x && x.state == 'ok' ? x.result : { etat: 'erreur' }) }).catch(function () { if (vivant()) rendre({ etat: 'erreur' }) })\n"
			. "    }\n"
			. "    ecouter(ids.duree, function (v) { if (attendDuree && parseInt(v, 10) > 0) chargerLrc() })\n"
			. "    chargerLrc()\n"
			. "  }\n"
			. "  var dire = function (t) { var e = zone.querySelector('.evs-lh-etat'); if (e) e.textContent = t }\n"
			. "  var appel = function (donnees) {\n"
			. "    var corps = new URLSearchParams(); corps.append('id', idEq)\n"
			. "    Object.keys(donnees).forEach(function (k) { corps.append(k, donnees[k]) })\n"
			. "    return fetch('plugins/eversolo/core/ajax/eversolo.ajax.php', { method: 'POST', credentials: 'same-origin', body: corps }).then(function (r) { return r.json() })\n"
			. "      .then(function (r) { if (!r || r.state != 'ok') throw new Error(r && r.result ? String(r.result) : ''); return r.result })\n"
			. "  }\n"
			. "  var choix = -1\n"
			. "  zone.addEventListener('click', function (e) {\n"
			. "    var b = e.target.closest('[data-evs-par-chercher]')\n"
			. "    if (b && !b.disabled) {\n"
			. "      e.preventDefault(); b.disabled = true; dire(" . json_encode(__('Recherche en cours…', __FILE__)) . ")\n"
			. "      var liste = zone.querySelector('.evs-par-candidats'); liste.textContent = ''\n"
			. "      appel({ action: 'parolesChercher' }).then(function (r) {\n"
			. "        dire(r.length ? '' : " . json_encode(__('Aucune parole trouvée.', __FILE__)) . ")\n"
			. "        r.forEach(function (c) {\n"
			. "          var x = document.createElement('button'); x.type = 'button'; x.className = 'evs-lh-ligne'; x.setAttribute('data-role', 'none'); x.setAttribute('data-evs-par-candidat', c.index)\n"
			. "          var s = document.createElement('span'); s.className = 'evs-lh-texte'\n"
			. "          var t1 = document.createElement('b'); t1.textContent = c.titre; var t2 = document.createElement('small'); t2.textContent = c.chanteur\n"
			. "          s.appendChild(t1); s.appendChild(t2); x.appendChild(s)\n"
			. "          if (c.duree) { var d = document.createElement('span'); d.className = 'evs-lh-duree'; d.textContent = Math.floor(c.duree / 60) + ':' + ('0' + (c.duree % 60)).slice(-2); x.appendChild(d) }\n"
			. "          liste.appendChild(x)\n"
			. "        })\n"
			. "      }).catch(function (x) { dire((x && x.message) || " . json_encode(__('Recherche impossible.', __FILE__)) . ") }).then(function () { b.disabled = false })\n"
			. "      return\n"
			. "    }\n"
			. "    var c = e.target.closest('[data-evs-par-candidat]')\n"
			. "    if (c) {\n"
			. "      e.preventDefault(); choix = parseInt(c.getAttribute('data-evs-par-candidat'), 10)\n"
			. "      zone.querySelectorAll('[data-evs-par-candidat]').forEach(function (x) { x.setAttribute('aria-pressed', x === c ? 'true' : 'false') })\n"
			. "      var ap = zone.querySelector('.evs-par-apercu'), en = zone.querySelector('[data-evs-par-enregistrer]')\n"
			. "      appel({ action: 'parolesApercu', index: choix }).then(function (r) {\n"
			. "        ap.textContent = ''; ap.hidden = false\n"
			. "        r.forEach(function (l) { var p = document.createElement('p'); p.textContent = l[1] || '\\u00a0'; ap.appendChild(p) })\n"
			. "        if (en) { en.hidden = false; en.disabled = en.getAttribute('data-evs-autorise') != '1' }\n"
			. "      }).catch(function () { dire(" . json_encode(__('Aperçu impossible.', __FILE__)) . ") })\n"
			. "      return\n"
			. "    }\n"
			. "    var s = e.target.closest('[data-evs-par-enregistrer]')\n"
			. "    if (s && !s.disabled && choix >= 0) {\n"
			. "      e.preventDefault(); s.disabled = true; dire(" . json_encode(__('Envoi au lecteur…', __FILE__)) . ")\n"
			. "      appel({ action: 'parolesEnregistrer', index: choix }).then(function () { dire(" . json_encode(__('Paroles enregistrées sur le lecteur.', __FILE__)) . "); setTimeout(relire, 800) })\n"
			. "        .catch(function (x) { dire((x && x.message) || " . json_encode(__('Échec de l\'enregistrement.', __FILE__)) . "); s.disabled = false })\n"
			. "    }\n"
			. "  })\n"
			. "})()\n";
	}

	/** La modification des réglages avancés est-elle autorisée (option d'équipement, droit d'exécution, réglages annoncés par le lecteur) ? */
	public function reglagesModifiables() {
		return $this->reglagesNiveau() >= 1;
	}

	/** Choix « Playlists et écran » de « Accès aux réglages ». Ce n'est pas un nombre : partout où un niveau est attendu, il vaut 0, lecture seule */
	const ACCES_PLAYLISTS = 'playlists';

	/**
	 * Peut-on changer les listes du lecteur : ses playlists, les favoris de sa bibliothèque et de ses radios, ses abonnements podcast ? Oui avec tout choix de
	 * « Accès aux réglages » sauf « Lecture seule », et le droit d'exécution pour une personne connectée. @return bool
	 */
	public function playlistsModifiables() {
		if (function_exists('isConnect') && isConnect() && !$this->hasRight('x')) {
			return false;
		}
		$acces = $this->getConfiguration('reglagesModifiables', 0);
		return $acces === self::ACCES_PLAYLISTS || intval($acces) >= 1;
	}

	/** Peut-on changer l'écran et la molette du lecteur (allumage, affichage, styles, luminosité, écran de veille) ? Même règle que les listes ; @return bool */
	public function ecranModifiable() {
		return $this->playlistsModifiables();
	}

	/** Phrase affichée quand « Lecture seule » empêche un changement sur le lecteur ; @return string */
	public static function texteLectureSeule() {
		return __('Lecture seule : rien ne se modifie sur le lecteur. Pour le permettre : page de l\'équipement, « Accès aux réglages ».', __FILE__);
	}

	/** À appeler avant de changer une liste du lecteur (favoris, abonnements) ; @throws Exception avec « Lecture seule » */
	private function exigerListes() {
		if (!$this->playlistsModifiables()) {
			throw new Exception(self::texteLectureSeule());
		}
	}

	/**
	 * Niveau de modification des réglages avancés : 0 lecture seule, 1 modification sécurisée (liste fermée), 2 toutes les modifications (dangereux).
	 * Toujours 0 si le lecteur n'annonce pas les réglages avancés, ou pour une personne connectée sans le droit d'exécution.
	 * Sans personne connectée (démon, tâche planifiée, scénario), hasRight répond toujours non : seule l'option de l'équipement compte (l'ajax du plugin exige une connexion).
	 */
	public function reglagesNiveau() {
		if (!$this->aCapacite('reglagesAvances')) {
			return 0;
		}
		if (function_exists('isConnect') && isConnect() && !$this->hasRight('x')) {
			return 0;
		}
		return max(0, min(2, intval($this->getConfiguration('reglagesModifiables', 0))));
	}

	/**
	 * Choix d'une liste de réglages modifiable (lus à l'ouverture de la liste).
	 * @param string $tag tag du réglage ; @return array courant, choix[[index, titre]]
	 * @throws Exception modification non autorisée ou lecteur injoignable
	 */
	public function reglagesChoix($tag) {
		if (!$this->reglagesModifiables()) {
			throw new Exception(__('La modification des réglages avancés n\'est pas autorisée sur cet équipement', __FILE__));
		}
		return eversoloReglages::choix($this->getApi(), (string) $tag, $this->reglagesNiveau() === 2);
	}

	/**
	 * Écrit un réglage de la liste fermée et le relit sur le lecteur ; la lecture gardée en cache est effacée.
	 * Le format d'interrupteur qui a marché est gardé pour les écritures suivantes. Journal : tag et résultat seulement.
	 * @return array ok, reel, format, message
	 * @throws Exception modification non autorisée, réglage ou valeur refusés
	 */
	public function reglagesEcrire($tag, $valeur) {
		if (!$this->reglagesModifiables()) {
			throw new Exception(__('La modification des réglages avancés n\'est pas autorisée sur cet équipement', __FILE__));
		}
		$cleFormat = 'eversolo::reglagesFormat' . intval($this->getId());
		$connu = (string) cache::byKey($cleFormat)->getValue('');
		$format = in_array($connu, array('true', 'num'), true) ? $connu : 'true';
		$resultat = eversoloReglages::ecrire($this->getApi(), (string) $tag, (string) $valeur, $format, $this->reglagesNiveau() === 2);
		if ($resultat['ok'] && $resultat['format'] !== $connu) {
			cache::set($cleFormat, $resultat['format'], 0);
		}
		cache::byKey('eversolo::reglages' . intval($this->getId()))->remove();
		if ((string) $tag === eversoloReglages::TAG_CAISSON) {
			$this->noterReglageEcrit('caisson', $resultat['reel']['etat']);
		}
		$resultat['bandeau'] = $this->bandeauReglages();
		log::add('eversolo', 'info', $this->getHumanName() . ' ' . __('réglage avancé modifié', __FILE__) . ($this->reglagesNiveau() === 2 ? ' [' . __('mode toutes les modifications', __FILE__) . ']' : '') . ' : ' . $tag . ' (' . ($resultat['ok'] ? 'relu' : 'écart') . ')');
		return $resultat;
	}

	/**
	 * Met à jour les infos Jeedom des réglages avancés (entrée DSP en cours, son profil, gapless) et la liste des profils
	 * de la commande « Choisir le profil DSP ». Lecture seule, au plus toutes les 30 s sauf $forcer ; sans effet si le lecteur ne les annonce pas.
	 * @param bool $forcer true : relit tout de suite (après une action)
	 */
	public function majCommandesReglages($forcer = true) {
		if (!$this->aCapacite('reglagesAvances')) {
			return;
		}
		// Relus plus souvent juste après un choix d'entrée ou de sortie : ces réglages en dépendent
		$delai = $this->choixRecent() ? self::CHOIX_AFFICHE : self::DELAI_COMMANDES_REGLAGES;
		if (!$forcer && (time() - intval($this->getCache('reglagesCmdLues', 0))) < $delai) {
			return;
		}
		$this->setCache('reglagesCmdLues', time());
		if ($this->aCapacite('styleSonore')) {
			try {
				$this->majCommandesStyle($this->getApi()->getStyleSonore(null));
			} catch (Exception $e) {
				log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('style sonore illisible', __FILE__) . ' : ' . $e->getMessage());
			}
		}
		try {
			$etat = eversoloReglages::etatCommandes($this->getApi());
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('réglages avancés illisibles', __FILE__) . ' : ' . $e->getMessage());
			return;
		}
		if ($etat['entree'] !== '') {
			$this->checkAndUpdateCmd('dsp_entree', $etat['entree']);
			$this->checkAndUpdateCmd('dsp_profil', $etat['profil']);
		}
		if ($etat['gapless'] !== null) {
			$this->checkAndUpdateCmd('gapless', $etat['gapless'] ? 1 : 0);
		}
		if (is_array($etat['egaliseurs'])) {
			$this->majEgaliseur($etat['egaliseurs']);
		}
		// Le lecteur a un DSP ou un caisson, même si la sortie en cours ne les propose pas (caisson : cherché une fois par jour tant qu'il n'est pas vu)
		if ($etat['entree'] !== '' || count($etat['profils']) > 0) {
			$this->noterReglageConnu('dsp');
		}
		if (!$this->indicateurs()['caisson'] && time() - intval($this->getCache('caissonCherche', 0)) > 86400) {
			$this->setCache('caissonCherche', time());
			if (eversoloReglages::aCaisson($this->getApi())) {
				$this->noterReglageConnu('caisson');
			}
		}
		$cmd = $this->getCmd(null, 'dsp_profil_choisir');
		if (is_object($cmd) && count($etat['profils']) > 0) {
			$paires = array();
			foreach ($etat['profils'] as $id => $nom) {
				$paires[] = $id . '|' . str_replace(array(';', '|'), ' ', $nom);
			}
			$liste = implode(';', $paires);
			if ($cmd->getConfiguration('listValue', '') !== $liste) {
				$cmd->setConfiguration('listValue', $liste);
				$cmd->save();
			}
		}
	}

	/**
	 * Infos « Égaliseur actif » et « Profil d'égaliseur », pour la sortie en cours seulement : un égaliseur actif sur
	 * OPT/COAX ne concerne pas l'écoute en XLR. @param array $sorties voir eversoloReglages::normaliserSources (gardées pour suivre un changement de sortie) ;
	 * @param string|null $nom sortie en cours, null : dernière connue
	 */
	private function majEgaliseur(array $sorties, $nom = null) {
		$this->majCache('egaliseurs', $sorties);
		$nom = $nom === null ? $this->valeurInfo('sortie') : (string) $nom;
		$egaliseur = eversoloReglages::egaliseurSortie($sorties, $nom, $this->tagSortie($nom));
		if (count($sorties) > 0) {
			$this->noterReglageConnu('egaliseur');
		}
		$this->noterIndicateurs(array('egaliseur' => $egaliseur !== null));
		$texte = $egaliseur === null ? '' : eversoloReglages::texteEgaliseurs(array($egaliseur));
		$this->checkAndUpdateCmd('egaliseur_profil', $texte);
		$this->checkAndUpdateCmd('egaliseur', $texte !== '' ? 1 : 0);
	}

	/**
	 * Indicateurs à gauche de la barre du bas de la tuile : visibles seulement si le réglage concerne la sortie en cours.
	 * @return array dsp, egaliseur, style, caisson => true (montré), « sans » (le lecteur a ce réglage, mais pas sur la sortie en cours : caché) ou false
	 */
	private function indicateurs() {
		$connus = $this->getCache('reglagesConnus', array());
		$proposes = $this->getCache('reglagesProposes', array());
		$etats = array();
		foreach (array('dsp', 'egaliseur', 'style', 'caisson') as $cle) {
			$connu = $cle === 'style' ? $this->aCapacite('styleSonore') : !empty($connus[$cle]);
			// Style sonore : proposé tant que le lecteur ne dit pas le contraire
			$etats[$cle] = !$connu ? false : ((isset($proposes[$cle]) ? $proposes[$cle] : $cle === 'style') ? true : 'sans');
		}
		return $etats;
	}

	/** Réglages proposés ou non sur la sortie en cours ; la tuile suit sans être redessinée (info « indicateurs »). @param array $proposes clé d'indicateur => bool */
	private function noterIndicateurs(array $proposes) {
		foreach ($proposes as $cle => $propose) {
			if ($propose && $cle !== 'style') {
				$this->majCache('reglagesConnus', array_merge((array) $this->getCache('reglagesConnus', array()), array($cle => 1)));
			}
		}
		$this->majCache('reglagesProposes', array_merge((array) $this->getCache('reglagesProposes', array()), $proposes));
		$this->checkAndUpdateCmd('indicateurs', $this->texteIndicateurs());
	}

	/** Le lecteur a ce réglage, même s'il ne le propose pas sur la sortie en cours. @param string $cle dsp, egaliseur ou caisson */
	private function noterReglageConnu($cle) {
		$this->majCache('reglagesConnus', array_merge((array) $this->getCache('reglagesConnus', array()), array($cle => 1)));
	}

	/** Indicateurs visibles, séparés par des virgules (« dsp,style ») ; « aucun » si aucun */
	private function texteIndicateurs() {
		$visibles = array_keys(array_filter($this->indicateurs(), function ($e) { return $e === true; }));
		return count($visibles) > 0 ? implode(',', $visibles) : 'aucun';
	}

	/** Met à jour les infos « Style sonore » et « Gain du style sonore » (sortie en cours) ; @param array $etat état réduit (eversoloStyle::normaliser) */
	private function majCommandesStyle(array $etat) {
		$this->noterIndicateurs(array('style' => $etat['sortieActive'] === '' || eversoloStyle::sortieValide($etat['sortieActive'])));
		$this->checkAndUpdateCmd('style_sonore', $etat['actif'] ? 1 : 0);
		$this->checkAndUpdateCmd('style_gain', $etat['gain']['manuel']);
	}

	/**
	 * Commandes Jeedom du style sonore, toujours sur la sortie en cours lue sur le lecteur.
	 * @param string $action style_activer|style_couper|style_gain_regler|style_reinitialiser ; $valeur gain en dB (style_gain_regler)
	 * @throws Exception modification non autorisée, sortie illisible, valeur ou écriture refusée
	 */
	public function styleCommande($action, $valeur = null) {
		if (!$this->reglagesModifiables()) {
			throw new Exception(__('La modification des réglages avancés n\'est pas autorisée sur cet équipement', __FILE__));
		}
		$api = $this->getApi(8.0);
		$etat = $api->getStyleSonore(null);
		$sortie = $etat['sortieActive'] !== '' ? $etat['sortieActive'] : $etat['sortie'];
		if (!eversoloStyle::sortieValide($sortie)) {
			throw new Exception(__('Sortie en cours illisible', __FILE__));
		}
		if ($action === 'style_reinitialiser') {
			$etat = $api->reinitialiserStyleSonore($sortie);
		} elseif ($action === 'style_gain_regler') {
			$etat = $api->ecrireStyleSonore($sortie, eversoloStyle::configurer('manualGainDb', $valeur));
		} else {
			$etat = $api->ecrireStyleSonore($sortie, eversoloStyle::configurer('enabled', $action === 'style_activer' ? '1' : '0'));
		}
		$this->majCommandesStyle($etat);
	}

	/**
	 * Active ou coupe le DSP d'une entrée (ou le profil d'une sortie numérique) et/ou change son profil, puis relit l'état.
	 * Seul setDSPSource est appelé. La lecture gardée en cache est effacée. Journal : source, résultat, jamais de profil complet.
	 * @param int $dsp 1 entrées DSP, 0 sorties égaliseur ; $source identifiant ; $actif '1', '0' ou null ; $eqId profil ou null
	 * @return array ok, reel[actif, eqId, profil], message
	 * @throws Exception modification non autorisée, source ou profil inconnus
	 */
	public function dspEcrire($dsp, $source, $actif = null, $eqId = null) {
		if (!$this->reglagesModifiables()) {
			throw new Exception(__('La modification des réglages avancés n\'est pas autorisée sur cet équipement', __FILE__));
		}
		$resultat = eversoloReglages::dspEcrire($this->getApi(), intval($dsp) === 1, intval($source), $actif === null || $actif === '' ? null : ($actif === '1'), $eqId === null || $eqId === '' ? null : intval($eqId));
		cache::byKey('eversolo::reglages' . intval($this->getId()))->remove();
		log::add('eversolo', 'info', $this->getHumanName() . ' ' . __('DSP modifié', __FILE__) . ' : ' . (intval($dsp) === 1 ? 'entrée ' : 'sortie ') . intval($source) . ' (' . ($resultat['ok'] ? 'relu' : 'écart') . ')');
		if (intval($dsp) !== 1) {
			$this->relireEgaliseur();
		} else {
			$this->relireDspEntree();
		}
		$resultat['bandeau'] = $this->bandeauReglages();
		return $resultat;
	}

	/**
	 * DSP ou caisson changé depuis Jeedom : l'info (tuile, bandeau des réglages) suit tout de suite, sans attendre le relevé du démon.
	 * @param string $cle dsp ou caisson ; @param bool $actif état relu sur le lecteur ; sans effet si la sortie en cours ne propose pas ce réglage
	 */
	private function noterReglageEcrit($cle, $actif) {
		if ($this->indicateurs()[$cle] === true) {
			$this->checkAndUpdateCmd($cle, $actif ? 1 : 0);
		}
	}

	/** Valeurs Oui / Non du bandeau des réglages avancés, d'après les infos Jeedom. @return array dsp, egaliseur, caisson => 0 ou 1 */
	private function bandeauReglages() {
		$valeurs = array();
		foreach (array('dsp', 'egaliseur', 'caisson') as $cle) {
			$valeurs[$cle] = intval($this->valeurInfo($cle)) === 1 ? 1 : 0;
		}
		return $valeurs;
	}

	/** Relit le DSP de l'entrée en cours après une modification (celle d'une autre entrée ne change rien à la tuile) */
	private function relireDspEntree() {
		try {
			$courant = eversoloReglages::entreeDspCourante($this->getApi());
			if (count($courant) > 0) {
				$this->noterReglageEcrit('dsp', $courant['actif']);
				$this->checkAndUpdateCmd('dsp_entree', $courant['entree']);
				$this->checkAndUpdateCmd('dsp_profil', $courant['profil']);
			}
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('DSP illisible', __FILE__) . ' : ' . $e->getMessage());
		}
	}

	/** Relit les sorties à égaliseur après une modification, pour que la tuile suive tout de suite (sinon au relevé suivant) */
	private function relireEgaliseur() {
		try {
			$this->majEgaliseur(eversoloReglages::lireEgaliseurs($this->getApi()));
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('égaliseur illisible', __FILE__) . ' : ' . $e->getMessage());
		}
	}

	/**
	 * Édition des profils DSP / égaliseur (créer, renommer, préréglage, supprimer). Droit d'exécution et option « Autoriser la modification » ;
	 * la suppression demande en plus le mode « toutes les modifications ». Le profil est sauvegardé sur Jeedom avant chaque changement.
	 * @param string $action ajouter|renommer|preset|supprimer ; $dsp 1 profils DSP, 0 égaliseur ; $id profil ; $nom ; $preset ; $confirmation
	 * @return array ok, profils, sauvegarde, message
	 * @throws Exception modification non autorisée ou refus du contrôle
	 */
	public function profilEcrire($action, $dsp, $id = 0, $nom = '', $preset = 0, $confirmation = '') {
		if (!$this->reglagesModifiables()) {
			throw new Exception(__('La modification des réglages avancés n\'est pas autorisée sur cet équipement', __FILE__));
		}
		$resultat = eversoloReglages::profilEcrire($this->getApi(), (string) $action, intval($dsp) === 1, intval($id), (string) $nom, intval($preset), (string) $confirmation, $this->reglagesNiveau());
		cache::byKey('eversolo::reglages' . intval($this->getId()))->remove();
		log::add('eversolo', 'info', $this->getHumanName() . ' ' . __('profil modifié', __FILE__) . ' : ' . $action . ' ' . (intval($dsp) === 1 ? 'DSP' : 'égaliseur') . ' ' . intval($id) . ' (' . ($resultat['ok'] ? 'relu' : 'écart') . ')' . ($resultat['sauvegarde'] !== '' ? ' ' . __('sauvegarde', __FILE__) . ' ' . $resultat['sauvegarde'] : ''));
		if (intval($dsp) !== 1) {
			$this->relireEgaliseur();
		}
		return $resultat;
	}

	/**
	 * Fenêtre d'édition d'un profil. Les modifications ne touchent que l'aperçu de la page ; le lecteur n'est atteint que par
	 * essayer (réglages complets appliqués, profil sauvegardé avant), preset (préréglage), enregistrer et annuler (retour à une sauvegarde).
	 * Mêmes conditions que profilEcrire.
	 * @param string $act ouvrir|essayer|preset|enregistrer|annuler ; $dsp 1/0 ; $id profil ; $donnees JSON des réglages (essayer, enregistrer) ; $preset numéro ; $fichier sauvegarde à restaurer (annuler)
	 * @return array ok, sauvegarde (fichier d'avant l'essai), courbe (courbe exacte du lecteur), donnees (global, bandes, geq relus), html (ouvrir seulement)
	 * @throws Exception modification non autorisée ou valeur refusée
	 */
	public function profilEditeur($act, $dsp, $id, $donnees = '', $preset = 0, $fichier = '') {
		if (!$this->reglagesModifiables()) {
			throw new Exception(__('La modification des réglages avancés n\'est pas autorisée sur cet équipement', __FILE__));
		}
		$api = $this->getApi();
		$dsp = intval($dsp) === 1;
		$id = intval($id);
		$sauvegarde = '';
		$chg = json_decode((string) $donnees, true);
		if ($act === 'enregistrer' || $act === 'essayer') {
			$r = eversoloReglages::profilModifier($api, $dsp, $id, is_array($chg) ? $chg : array());
			$sauvegarde = $r['sauvegarde'];
			log::add('eversolo', 'info', $this->getHumanName() . ' ' . ($act === 'essayer' ? __('réglages essayés', __FILE__) : __('profil réglé', __FILE__)) . ' : ' . ($dsp ? 'DSP' : 'égaliseur') . ' ' . $id . ' ' . __('sauvegarde', __FILE__) . ' ' . $sauvegarde);
		} elseif ($act === 'preset') {
			$r = eversoloReglages::profilEcrire($api, 'preset', $dsp, $id, '', intval($preset), '', $this->reglagesNiveau());
			$sauvegarde = $r['sauvegarde'];
			log::add('eversolo', 'info', $this->getHumanName() . ' ' . __('préréglage essayé', __FILE__) . ' : ' . ($dsp ? 'DSP' : 'égaliseur') . ' ' . $id . ' ' . intval($preset));
		} elseif ($act === 'annuler') {
			eversoloReglages::profilRestaurer($api, $dsp, $id, (string) $fichier);
			log::add('eversolo', 'info', $this->getHumanName() . ' ' . __('profil restauré', __FILE__) . ' : ' . $id);
		} elseif ($act !== 'ouvrir') {
			throw new Exception(__('Action inconnue', __FILE__));
		}
		cache::byKey('eversolo::reglages' . intval($this->getId()))->remove();
		$detail = eversoloReglages::profilDetail($api, $dsp, $id);
		$html = '';
		if ($act === 'ouvrir') {
			// Voyant : le profil est-il celui de l'entrée DSP en cours (profils DSP seulement, l'état courant n'existe pas pour les égaliseurs)
			$utilise = null;
			if ($dsp) {
				$etat = eversoloReglages::etatCommandes($api);
				$utilise = $etat['actif'] === true && intval($etat['profilId']) === $id;
			}
			$html = eversoloReglages::profilEditeurHtml($detail, $utilise);
		}
		return array('ok' => true, 'sauvegarde' => $sauvegarde, 'courbe' => $detail['courbe'], 'donnees' => array('global' => $detail['global'], 'balance' => $detail['balance'], 'delaiG' => $detail['delaiG'], 'delaiD' => $detail['delaiD'], 'bandes' => $detail['bandes'], 'geq' => $detail['geq'], 'enableEQ' => $detail['enableEQ'], 'enableGeq' => $detail['enableGeq']), 'html' => $html);
	}

	/**
	 * Service dont la qualité de streaming est proposée en premier (celui de l'origine affichée), 'qobuz' sinon.
	 * @return string identifiant d'un service de eversoloStyle::SERVICES_QUALITE
	 */
	public function serviceQualiteActuel() {
		$origine = mb_strtolower(trim((string) $this->valeurInfo('origine')));
		$noms = array('qobuz' => 'qobuz', 'amazon' => 'amazon', 'apple' => 'applemusic', 'tidal' => 'tidal', 'deezer' => 'deezer', 'paradise' => 'radioparadise');
		foreach ($noms as $mot => $id) {
			if ($origine !== '' && strpos($origine, $mot) !== false) {
				return $id;
			}
		}
		return 'qobuz';
	}

	/** Le style sonore et la qualité ne se modifient qu'avec le droit d'exécution et « Autoriser la modification » ; @throws Exception sinon */
	private function exigerModification() {
		if (!$this->hasRight('x') || !$this->reglagesModifiables()) {
			throw new Exception(__('Choisissez « Autoriser la modification » dans les options de l\'équipement.', __FILE__));
		}
	}

	/** État du style sonore d'une sortie ('' = sortie active du lecteur) ; @return array état réduit (eversoloStyle::normaliser) */
	public function styleSonoreEtat($sortie) {
		return $this->getApi(8.0)->getStyleSonore($sortie === '' ? null : (string) $sortie);
	}

	/** Change un paramètre du style sonore (enabled, mode, range, manualGainDb, values) ; @return array nouvel état réduit */
	public function styleSonoreEcrire($sortie, $nom, $valeur, $index) {
		$this->exigerModification();
		$etat = $this->getApi(8.0)->ecrireStyleSonore((string) $sortie, eversoloStyle::configurer((string) $nom, $valeur, intval($index)));
		if ($etat['sortieActive'] === (string) $sortie) {
			$this->majCommandesStyle($etat);
		}
		return $etat;
	}

	/** Remet à zéro le style sonore d'une sortie (pas la réinitialisation usine) ; @return array nouvel état réduit */
	public function styleSonoreReinit($sortie) {
		$this->exigerModification();
		$etat = $this->getApi(8.0)->reinitialiserStyleSonore((string) $sortie);
		if ($etat['sortieActive'] === (string) $sortie) {
			$this->majCommandesStyle($etat);
		}
		return $etat;
	}

	/** Qualités de streaming d'un service de la fenêtre ; @return array liste et rang choisi */
	public function qualiteEtat($service) {
		if (!isset(eversoloStyle::SERVICES_QUALITE[$service])) {
			throw new Exception(__('Service inconnu', __FILE__));
		}
		return $this->getApi(8.0)->getQualitesStreaming($service);
	}

	/** Choisit la qualité de streaming d'un service, parmi la liste annoncée par le lecteur pour ce service */
	public function qualiteChoix($service, $qualite) {
		$this->exigerModification();
		$etat = $this->qualiteEtat($service);
		$connues = array_map(function ($q) { return $q['qualite']; }, $etat['liste']);
		if (!in_array($qualite, $connues, true)) {
			throw new Exception(__('Qualité inconnue pour ce service', __FILE__));
		}
		$this->getApi(8.0)->choisirQualiteStreaming($service, $qualite);
	}

	/**
	 * Contenu de la fenêtre Applications, Connect ou Cloud : grille d'icônes, consigne, et « Revenir au lecteur » pendant un récepteur.
	 * @param string $type applis, connect ou cloud ; @param callable $section, $grille, $message, $idCmd, $h outils de htmlListe ; @param bool $template ; @return string HTML
	 */
	private function htmlCategorie($type, $section, $grille, $message, $idCmd, $h, $template) {
		$elements = $this->elementsCategorie($type);
		if (count($elements) == 0) {
			return $message(__('Aucun élément choisi. Cochez-en dans les options de l\'équipement, bouton « Choisir les services… ».', __FILE__));
		}
		$idEq = intval($this->getId());
		$id = $idCmd('recepteur_choisir');
		$actuel = $this->valeurInfo('recepteur');
		// « Revenir au lecteur » : inutile pendant que le téléphone ou l'application joue ; montré par le script dès qu'une icône est touchée
		$retour = function ($groupe, $montre) use ($id, $h, $template) {
			return '<button type="button" data-role="none" class="evs-cat-retour' . ($template ? '' : ' btn btn-default') . '" data-evs-cmd="' . $id . '" data-evs-valeur="aucun" data-evs-groupe="' . $groupe . '"' . ($montre ? '' : ' hidden') . '>'
				. $h(__('Revenir au lecteur', __FILE__)) . '</button>';
		};
		if ($type == 'applis') {
			$idAppli = $idCmd('service_choisir');
			$ouverte = $this->applicationAffichee() && in_array($actuel, array_column($elements, 'nom'), true);
			$joue = $ouverte && $this->valeurInfo('origine') === eversoloServices::RECEPTEUR_INCONNU && $this->valeurInfo('statut') === 'Lecture';
			return $section(__('Applications', __FILE__)) . $grille(array_map(function ($a) use ($idAppli, $idEq, $ouverte, $actuel) {
				return array('cmd' => $idAppli, 'valeur' => $a['cle'], 'groupe' => 'applis', 'nom' => $a['nom'], 'icone' => $a['icone'], 'repli' => true, 'actif' => $ouverte && $a['nom'] === $actuel,
					'image' => 'plugins/eversolo/core/ajax/eversolo.ajax.php?action=iconeAppli&id=' . $idEq . '&paquet=' . rawurlencode($a['cle']));
			}, $elements), 'evs-cat-grille')
				. '<p class="evs-cat-consigne">' . $h($joue ? __('Lecture en cours dans l\'application. Pour revenir au lecteur, l\'arrêter sur l\'écran du lecteur ou lancer un titre du lecteur.', __FILE__)
					: __('Toucher une application l\'ouvre sur l\'écran du lecteur et met sa musique en pause. La lecture se commande ensuite sur cet écran.', __FILE__)) . '</p>'
				. ($joue || !$id ? '' : $retour('applis', $ouverte));
		}
		$joue = $actuel !== '' && in_array($this->valeurInfo('origine'), array(eversoloServices::RECEPTEUR_INCONNU, 'DLNA'), true) && $this->valeurInfo('statut') === 'Lecture';
		$lecteur = trim((string) $this->getConfiguration('modele', '')) !== '' ? (string) $this->getConfiguration('modele', '') : $this->getName();
		$consigne = $type == 'connect' ? str_replace('#lecteur#', $lecteur, __('Toucher une icône met le lecteur en attente. Choisir ensuite « #lecteur# » sur le téléphone : la lecture se commande de là.', __FILE__))
			: __('Toucher une icône met le lecteur en attente. Lancer ensuite la musique dans l\'appli Eversolo.', __FILE__);
		if ($joue) {
			$consigne = __('Lecture en cours depuis le téléphone. Pour revenir au lecteur, l\'arrêter sur le téléphone ou lancer un titre du lecteur.', __FILE__);
		}
		$html = $section($type == 'connect' ? __('Connect', __FILE__) : __('Cloud', __FILE__)) . $grille(array_map(function ($e) use ($id, $actuel) {
			return array('cmd' => $id, 'valeur' => $e['cle'], 'groupe' => 'recepteurs', 'nom' => $e['nom'], 'icone' => $e['icone'], 'actif' => $e['nom'] === $actuel);
		}, $elements), 'evs-cat-grille');
		$html .= '<p class="evs-cat-consigne">' . $h($consigne) . '</p>';
		return $html . ($joue ? '' : $retour('recepteurs', $actuel !== ''));
	}

	/**
	 * Contenu de la fenêtre d'une liste, rendu côté serveur pour l'ordinateur comme pour le mobile.
	 * Affichage standard : tableau et boutons natifs Jeedom. Templates : design de la tuile,
	 * qui remplit toute la fenêtre.
	 *
	 * @param string $type une des listes de LISTES ou LISTES_ANNEXES ; $relire true : relit les réglages avancés (bouton « Relire »)
	 * @return string HTML
	 */
	public function htmlListe($type, $relire = false) {
		if (!in_array($type, array_merge(self::LISTES, self::LISTES_ANNEXES), true)) {
			throw new Exception(__('Liste inconnue', __FILE__) . ' : ' . $type);
		}
		$affichage = $this->getConfiguration('affichage', 'standard');
		if ($affichage === 'template') {
			$affichage = 'nuit'; // les fenêtres ne reprennent pas le template de la tuile
		}
		$template = in_array($affichage, array('studio', 'nuit'), true);
		$couleur = $this->getConfiguration('couleur', 'ambre');
		if (!in_array($couleur, self::COULEURS, true)) {
			$couleur = 'ambre';
		}
		$h = function ($texte) {
			return htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8');
		};
		$uid = 'evs_liste_' . intval($this->getId()) . '_' . mt_rand(1000, 999999);
		$message = function ($texte) use ($template, $h) {
			return $template ? '<div class="evs-message">' . $h($texte) . '</div>' : '<div class="alert alert-info">' . $h($texte) . '</div>';
		};
		// Grille de boutons de choix : chaque bouton exécute une commande Jeedom (avec une valeur pour un choix dans une liste)
		// $classe : classe ajoutée à la grille (evs-apercus : boutons avec un aperçu en image)
		// $fige : « Lecture seule » : les commandes restent visibles, grisées et sans action ; les choix qui ouvrent une fenêtre restent actifs
		$grille = function (array $choix, $classe = '', $fige = false) use ($template, $h) {
			// Nombre de colonnes utiles (3 au plus) : la fenêtre mobile se resserre quand il y a peu de choix
			$html = $template ? '<div class="evs-entrees evs-cols-' . self::colonnesMobile(count($choix)) . ($classe !== '' ? ' ' . $classe : '') . '">' : '<div class="evs-entrees-std">';
			foreach ($choix as $c) {
				// Choix inactif (service non installé) : bouton grisé, sans commande, non cliquable
				// Choix sans action (service intégré configuré) : affiché normalement, sans commande
				$attributs = !empty($c['inactif']) ? ' disabled aria-disabled="true"'
					: (!empty($c['fermer']) ? ' data-evs-fermer="1" data-evs-groupe="' . $h($c['groupe']) . '" aria-pressed="false"'
					: (!empty($c['fondu']) ? ' data-evs-fondu="' . $h($c['fondu']) . '" data-evs-eq="' . intval($this->getId()) . '" data-evs-groupe="fondu" data-evs-aide="' . $h($c['aide']) . '" aria-pressed="' . (!empty($c['actif']) ? 'true' : 'false') . '"'
					: (!empty($c['rejouer']) ? ' data-evs-rejouer="' . $h($c['rejouer']) . '" data-evs-eq="' . intval($this->getId()) . '" data-evs-groupe="' . $h($c['groupe']) . '" aria-pressed="' . (!empty($c['actif']) ? 'true' : 'false') . '"'
					: (!empty($c['ouvre']) ? ' data-evs-ouvre="' . $h($c['ouvre']) . '" data-evs-eq="' . intval($this->getId()) . '" data-evs-titre="' . $h(isset($c['titreOuvre']) ? $c['titreOuvre'] : __('Podcasts', __FILE__)) . '" data-evs-groupe="' . $h($c['groupe']) . '" aria-pressed="' . (!empty($c['actif']) ? 'true' : 'false') . '"'
					: (!empty($c['sansAction']) ? ' data-evs-sans-action="1" data-evs-groupe="' . $h($c['groupe']) . '" aria-pressed="' . (!empty($c['actif']) ? 'true' : 'false') . '"'
					: ($fige ? ' disabled aria-disabled="true" data-evs-fige="1"' : ' data-evs-cmd="' . intval($c['cmd']) . '"') . (isset($c['valeur']) ? ' data-evs-valeur="' . $h($c['valeur']) . '"' : '')
					. ' data-evs-groupe="' . $h($c['groupe']) . '" aria-pressed="' . (!empty($c['actif']) ? 'true' : 'false') . '"'
					. (isset($c['mode']) ? ' data-evs-mode="' . $h($c['mode']) . '"' : '')
					// Thème « Off » de la molette (data-evs-molette-off) et choix masqués avec lui (data-evs-cache-off)
					. (!empty($c['moletteOff']) ? ' data-evs-molette-off="1"' : '')
					. (isset($c['cacheSiOff']) ? ' data-evs-cache-off="1"' . ($c['cacheSiOff'] ? ' hidden' : '') : ''))))));
				// Service suivi en direct (scriptServiceEnCours)
				$attributs .= isset($c['suivi']) ? ' data-evs-suivi="' . $h($c['suivi']) . '"' : '';
				$icone = (strpos($c['icone'], 'evs-') === 0) ? self::svgIcone($c['icone']) : '<i class="' . $h($c['icone']) . '" aria-hidden="true"></i>';
				$visuel = !empty($c['image']) ? '<img src="' . $h($c['image']) . '" alt="" loading="lazy">' : $icone;
				// Repli : si l'image ne se charge pas, l'icône du plugin la remplace
				if (!empty($c['image']) && !empty($c['repli'])) {
					$visuel = '<img src="' . $h($c['image']) . '" alt="" loading="lazy" onerror="this.nextElementSibling.hidden=false;this.remove()"><span class="evs-repli" hidden>' . $icone . '</span>';
				}
				// Pastille « mise à jour » (service à mettre à jour sur le lecteur)
				if (!empty($c['maj'])) {
					$visuel .= '<em class="evs-badge-maj">' . $h(__('mise à jour', __FILE__)) . '</em>';
				}
				// Pastille de couleur (molette) : teinte déjà validée (#RRGGBB ou dégradé de deux) par normaliserCouleurs
				if (!empty($c['pastille'])) {
					$visuel = '<span class="evs-pastille" style="background:' . $h($c['pastille']) . '"></span>';
				}
				// Info-bulle d'un service relançable : son dernier titre
				$gele = $fige && empty($c['ouvre']);
				$bulle = $gele ? self::texteLectureSeule() : (!empty($c['infoBulle']) ? $c['infoBulle'] : $c['nom']);
				if ($template) {
					$html .= '<button type="button" data-role="none" title="' . $h($bulle) . '" aria-label="' . $h($c['nom']) . '"' . $attributs . '>' . $visuel . (isset($c['repereCoin']) ? '<b class="evs-coin" aria-hidden="true">' . $h($c['repereCoin']) . '</b>' : '<span>' . $h($c['nom']) . '</span>') . '</button>';
				} else {
					$html .= '<a class="btn ' . (!empty($c['actif']) ? 'btn-primary' : 'btn-default') . (!empty($c['inactif']) || $gele ? ' disabled' : '') . '" title="' . $h($bulle) . '"' . $attributs . ' style="margin:0 6px 6px 0">'
						. (!empty($c['image']) ? '<img src="' . $h($c['image']) . '" alt="" style="width:18px;height:18px;border-radius:4px;vertical-align:-4px"' . (!empty($c['repli']) ? ' onerror="this.remove()"' : '') . '>' : ((strpos($c['icone'], 'evs-') === 0) ? self::svgIcone($c['icone'], 'evs-ico-std', 'width:18px;height:18px;fill:currentColor;vertical-align:-4px') : '<i class="' . $h($c['icone']) . '"></i>'))
						. ' ' . $h($c['nom']) . (!empty($c['maj']) ? ' <span class="label label-warning">' . $h(__('mise à jour', __FILE__)) . '</span>' : '') . '</a>';
				}
			}
			return $html . '</div>';
		};
		// Titre de section ; $aide : texte d'un « i » (bulle au survol, ou à l'appui sur mobile grâce au focus)
		$section = function ($titre, $aide = '') use ($template, $h) {
			$info = '';
			if ($aide !== '') {
				$info = $template ? ' <span class="evs-info" tabindex="0" role="button" aria-label="' . $h(__('Aide', __FILE__)) . '">i<span class="evs-bulle" role="tooltip">' . $h($aide) . '</span></span>'
					: ' <i class="fas fa-info-circle tooltips" title="' . $h($aide) . '"></i>';
			}
			return $template ? '<div class="evs-section">' . $h($titre) . $info . '</div>' : '<legend style="font-size:14px;margin:10px 0 8px">' . $h($titre) . $info . '</legend>';
		};
		// Curseur 0 à 100 % d'une commande slider (luminosités) : envoyé quand on lâche, ou après les appuis sur « − » et « + » (5 % chacun), valeur affichée en direct.
		// Classe « dial » : le thème Jeedom n'impose alors pas son fond de champ de saisie au curseur
		// $fige : valeur visible mais grisée (« Lecture seule »)
		$curseur = function ($idAction, $libelle, $valeur, $fige = false) use ($h) {
			$valeur = max(0, min(100, intval($valeur)));
			$gele = $fige ? ' disabled' : '';
			$bouton = function ($pas, $signe, $aide) use ($h, $libelle, $gele) { return '<button type="button"' . $gele . ' data-role="none" data-evs-curseur-pas="' . $pas . '" aria-label="' . $h($aide . ' : ' . $libelle) . '">' . $signe . '</button>'; };
			return '<div class="evs-curseur"' . ($fige ? ' data-evs-fige="1" title="' . $h(self::texteLectureSeule()) . '"' : '') . '><span>' . $h($libelle) . '</span><div class="evs-reg-ed-v">' . $bouton(-5, '−', __('Diminuer', __FILE__))
				. '<input type="range"' . $gele . ' class="dial" data-role="none" min="0" max="100" step="1" data-evs-saut="5" value="' . $valeur . '" data-evs-curseur="' . intval($idAction) . '" aria-label="' . $h($libelle) . '">'
				. $bouton(5, '+', __('Augmenter', __FILE__)) . '<output>' . $valeur . ' %</output></div></div>';
		};
		$idCmd = function ($logicalId) {
			$cmd = $this->getCmd('action', $logicalId);
			return is_object($cmd) ? intval($cmd->getId()) : 0;
		};
		$corps = '';
		$boutons = false;
		$scriptRadios = false;
		$scriptPodcasts = false;
		$scriptApple = false;
		$scriptSoundcloud = false;
		$scriptAlbums = false;
		$scriptFile = false;
		$scriptReglages = false;
		$scriptVeille = false;
		$scriptRecopie = false;
		$scriptParoles = false;
		$scriptHistorique = false;
		$scriptPlaylists = false;
		$scriptBiblio = false;
		try {
			if ($type == 'reglages') {
				// Réglages avancés en lecture seule ; lecture gardée 2 minutes, « Relire » force une nouvelle lecture
				// Lecteur éteint : seul l'onglet « Réveil » (gardé par Jeedom) est montré ; « Relire » vérifie d'abord si le lecteur répond de nouveau
				if ($relire && intval($this->valeurInfo('etat')) !== 1) {
					$this->rafraichir(false);
				}
				$eteint = $this->reveilActive() && $this->hasRight('x') && $this->valeurInfo('etat') === '0';
				$cle = 'reglages' . intval($this->getId());
				$enCache = cache::byKey('eversolo::' . $cle)->getValue(null);
				$donnees = (!$relire && is_array($enCache) && isset($enCache['lu']) && isset($enCache['format']) && intval($enCache['format']) === eversoloReglages::FORMAT_LECTURE && time() - intval($enCache['lu']) < 120 && !empty($enCache['tout']) === ($this->reglagesNiveau() === 2)) ? $enCache : null;
				if ($eteint) {
					$donnees = array('lu' => time(), 'onglets' => array(), 'dsp' => array('entrees' => array(), 'sorties' => array(), 'profils' => array(), 'courant' => 0, 'courantEq' => 0), 'erreurs' => 0);
				} elseif ($donnees === null) {
					$donnees = eversoloReglages::lire($this->getApi(), $this->reglagesNiveau() === 2);
					if (count($donnees['dsp']['sorties']) > 0) {
						$this->majEgaliseur($donnees['dsp']['sorties']);
					}
					cache::set('eversolo::' . $cle, $donnees, 600);
				}
				// « Relire » (ou « Terminer » après une modification) : le bandeau reprend l'état actuel du lecteur (DSP, caisson, entrée, sortie)
				if ($relire && !$eteint) {
					try {
						$this->rafraichir(false);
					} catch (Exception $e) {
						// Relevé manqué : le bandeau garde les dernières valeurs connues
					}
				}
				$oui = function ($v) { return intval($v) == 1 ? __('Oui', __FILE__) : __('Non', __FILE__); };
				// Réglage que le lecteur ne propose pas sur la sortie en cours : dit en tête de son onglet
				$donnees['avis'] = array();
				$noms = array('dsp' => __('le DSP', __FILE__), 'egaliseur' => __('l\'égaliseur', __FILE__), 'caisson' => __('le caisson', __FILE__));
				foreach ($eteint ? array() : array_intersect_key($this->indicateurs(), $noms) as $cle => $etatIndicateur) {
					if ($etatIndicateur === 'sans') {
						$donnees['avis'][$cle] = sprintf(__('Sans effet pour l\'instant : le lecteur ne propose pas %1$s avec l\'entrée et la sortie en cours (%2$s, %3$s).', __FILE__), $noms[$cle], $this->valeurInfo('source'), $this->valeurInfo('sortie'));
					}
				}
				$bandeau = array(__('Entrée', __FILE__) => (string) $this->valeurInfo('source'), __('Sortie', __FILE__) => array('valeur' => (string) $this->valeurInfo('sortie'), 'info' => eversoloReglages::infoSortie($this->valeurInfo('sortie'))),
					__('DSP', __FILE__) => array('valeur' => $oui($this->valeurInfo('dsp')), 'repere' => 'dsp'), __('Égaliseur', __FILE__) => array('valeur' => $oui($this->valeurInfo('egaliseur')), 'repere' => 'egaliseur'), __('Caisson', __FILE__) => array('valeur' => $oui($this->valeurInfo('caisson')), 'repere' => 'caisson'));
				if (trim((string) $this->getConfiguration('firmware', '')) !== '') {
					$bandeau[__('Firmware', __FILE__)] = (string) $this->getConfiguration('firmware', '');
				}
				// Onglets Style sonore (après Égaliseur) et Qualité (à la fin), lus par leur script à la première ouverture
				$enPlus = array();
				if (!$eteint && $this->aCapacite('styleSonore')) {
					$enPlus['style'] = array('titre' => __('Style sonore', __FILE__), 'apres' => 'egaliseur', 'html' => eversoloStyle::panneauStyle());
					$bandeau = array_slice($bandeau, 0, 4, true) + array(__('Style sonore', __FILE__) => array('valeur' => $oui($this->valeurInfo('style_sonore')), 'repere' => 'style')) + array_slice($bandeau, 4, null, true);
				}
				if (!$eteint && $this->nombrePlateformes('streaming') > 0) {
					$enPlus['qualite'] = array('titre' => __('Qualité', __FILE__), 'apres' => '', 'html' => eversoloStyle::panneauQualite($this->serviceQualiteActuel()));
				}
				// Onglet Réveil, le dernier, si l'option de l'équipement est activée et pour qui peut commander le lecteur
				if ($this->reveilActive() && $this->hasRight('x')) {
					$reveil = $this->reveilEtat();
					$enPlus['reveil'] = array('titre' => __('Réveil', __FILE__), 'apres' => '', 'classe' => 'evs-rv', 'html' => ($eteint ? '<p class="evs-rv-eteint">' . $h(__('Le lecteur est éteint ou ne répond pas : seul le réveil se règle pour l\'instant.', __FILE__)) . '</p>' : '') . eversoloReveil::panneau($reveil));
				}
				$corps = eversoloReglages::html($donnees, $eteint ? array() : $bandeau, time() - intval($donnees['lu']), $eteint ? 0 : $this->reglagesNiveau(), $enPlus);
				$scriptReglages = true;
			} elseif ($type == 'appareil') {
				// Remplace les réglages avancés sur un écran trop petit ou un navigateur trop ancien (window.eversoloReglagesLisibles)
				$corps = $message(__('L\'écran ou la version de cet appareil ne permet pas d\'afficher ces réglages. Ouvrez-les depuis un appareil plus récent ou un ordinateur.', __FILE__));
			} elseif ($type == 'paroles') {
				$corps = $this->htmlParoles($section, $h, $message);
				$scriptParoles = true;
			} elseif ($type == 'favoris') {
				// Favoris de la bibliothèque ; un onglet par service, puis « Bibliothèque » (onglets lus à l'ouverture : favorisResume)
				$corps = eversoloBiblio::htmlFenetre('favoris', intval($this->getId()), array(), ' ');
				$scriptBiblio = true;
			} elseif ($type == 'bibliotheque') {
				// Bibliothèque du lecteur : recherche (12), dossiers du NAS (13), ajoutés récemment
				// Onglet Historique (fichiers locaux récemment écoutés et files précédentes), lu à la première ouverture
				$onglets = array('recherche' => __('Recherche', __FILE__), 'dossiers' => __('Dossiers', __FILE__), 'recents' => __('Ajoutés récemment', __FILE__), 'historique' => __('Historique', __FILE__));
				$corps = eversoloBiblio::htmlFenetre('bibliotheque', intval($this->getId()), $onglets,
					__('Toucher un titre le lance avec la suite de son album (ou de son dossier) ; « + » l\'ajoute à la fin de la file.', __FILE__))
					. '<div data-evs-bi-histo hidden></div>';
				$scriptBiblio = true;
				$scriptHistorique = true;
			} elseif ($type == 'recopie') {
				// Recopie de l'écran du lecteur (vidéo H.264 lue directement sur le lecteur par le navigateur)
				$corps = $this->htmlRecopie($h, $message);
				$scriptRecopie = true;
			} elseif ($type == 'veille') {
				$corps = $this->htmlVeille($section, $h);
				$scriptVeille = true;
			} elseif ($type == 'albums') {
				// Un onglet par service configuré, chargé par son script (albumsArtisteListe)
				$services = $this->albumsServices();
				$corps = eversoloAlbums::panneau(intval($this->getId()), $services, $this->albumsServiceCourant($services));
				$scriptRadios = true;
				$scriptAlbums = true;
			} elseif ($type == 'file') {
				// Par pages (« Titres affichés par liste »), le bouton « suivants » ajoute la suite
				$page = $this->pageFileAttente();
				$idLire = $template ? $idCmd('file_lire') : 0;
				if (count($page['titres']) == 0) {
					$corps = $message(__('Rien à afficher pour le moment.', __FILE__));
				} elseif ($template) {
					// Un clic sur un morceau le lance (commande « Lire le morceau n° de la file ») ; après le clic : liste remise à jour (rouverte) ou fenêtre fermée, selon l'option « Liste À suivre : action »
					$apres = ($this->getConfiguration('actionFile', 'rafraichir') == 'fermer') ? 'fermer' : 'rafraichir';
					$corps = '<div class="evs-liste' . ($idLire > 0 ? ' evs-liste-choix' : '') . '" data-evs-suite-liste' . ($idLire > 0 ? ' data-evs-apres="' . $apres . '" data-evs-eq="' . intval($this->getId()) . '" data-evs-titre="' . $h(__('À suivre', __FILE__)) . '"' : '') . '>'
						. $this->lignesFile($page['titres'], 1, true, $idLire) . '</div>';
					$boutons = $idLire > 0;
					$scriptFile = true;
				} else {
					$corps = '<table class="table table-condensed table-striped"><thead><tr><th>#</th><th>' . $h(__('Titre', __FILE__)) . '</th><th>' . $h(__('Artiste', __FILE__)) . '</th><th class="text-right">' . $h(__('Durée', __FILE__)) . '</th></tr></thead><tbody data-evs-suite-liste>'
						. $this->lignesFile($page['titres'], 1, false, 0) . '</tbody></table>';
				}
				$corps .= self::boutonSuite('file', $page['reste'], $this->tailleListe(), false, array('eq' => $this->getId(), 'debut' => $page['suite'], 'premier' => count($page['titres']) + 1));
				if ($scriptFile) {
					// « + » : le choix de la playlist prend la place de la liste, comme dans les recherches
					$corps = '<div class="evs-rb evs-pc evs-am evs-file" data-evs-rb-eq="' . intval($this->getId()) . '"><div class="evs-file-vue">' . $corps . '</div>' . self::htmlVueAjout($h) . '</div>';
				}
			} elseif ($type == 'playlists') {
				// Une ligne par playlist (sa pochette, nom, nombre de morceaux) ; un clic la lance ; le bouton à droite montre ses titres
				$elements = $this->listePlaylists(true);
				$idLancer = $idCmd('playlist_lancer');
				if (count($elements) == 0) {
					$corps = $message(__('Aucune playlist sur l\'appareil.', __FILE__));
				} else {
					$corps = '<div class="evs-pl" data-evs-eq="' . intval($this->getId()) . '">'
						. '<div class="evs-pl-etat" hidden></div>'
						. '<div class="evs-pl-titres" hidden></div>'
						. '<div class="' . ($template ? 'evs-liste evs-liste-choix' : 'list-group') . ' evs-pl-liste">';
					$taille = $this->tailleListe();
					foreach (array_values($elements) as $n => $p) {
						// Pochette du premier morceau (relais ou fichier du lecteur), sinon l'image de la playlist (type 8) ; l'icône reste en repli
						$icone = '<i class="fas fa-stream" aria-hidden="true"></i>';
						$image = '<span class="evs-liste-image evs-liste-icone">' . $icone . '<img class="evs-liste-image evs-liste-sup" src="' . $h($this->imagePlaylist($p)) . '" alt="" loading="lazy" onerror="this.remove()"></span>';
						$corps .= '<div class="evs-pl-rang' . ($n >= $taille ? ' evs-suite-cache' : '') . '"><button type="button" data-role="none" class="' . ($template ? 'evs-liste-ligne' : 'list-group-item') . '" data-evs-cmd="' . $idLancer . '" data-evs-valeur="' . $p['id'] . '" data-evs-groupe="playlists" aria-pressed="false" title="' . $h(__('Lancer', __FILE__) . ' ' . $p['nom']) . '">' . ($template ? $image : '')
							. ($template ? '<span class="evs-liste-texte"><b>' : '<b>') . $h($p['nom']) . ($template ? '</b><small>' : '</b> <small>') . $h(self::nombreMorceaux($p['morceaux'])) . ($template ? '</small></span>' : '</small>')
							. ($template ? '<i class="fas fa-play evs-liste-lancer" aria-hidden="true"></i>' : '') . '</button>'
							. '<button type="button" data-role="none" class="evs-pl-voir" data-evs-pl-voir="' . intval($p['id']) . '" title="' . $h(__('Voir les titres', __FILE__)) . '" aria-label="' . $h(__('Voir les titres de', __FILE__) . ' ' . $p['nom']) . '"><i class="fas fa-list-ul" aria-hidden="true"></i></button></div>';
					}
					// La suite par lots, avec le bouton « suivantes »
					$corps .= self::boutonSuite('lignes', count($elements) - $taille, $taille, true) . '</div></div>';
					$scriptPlaylists = true;
				}
				$boutons = true;
			} elseif ($type == 'fondu') {
				// Fenêtre du fondu de volume (ouverte par le petit bouton de la tuile) : fin, début, les deux ou désactivé ; même présentation que le mode de lecture
				$etatFondu = $this->etatFondu();
				if ($etatFondu === 'cache') {
					$corps = $message(__('Le fondu est caché : réglez-le dans les paramètres avancés expérimentaux de la page de l\'équipement.', __FILE__));
				} elseif (!$this->hasRight('w')) {
					$corps = $message(__('Le droit de modification de l\'équipement est nécessaire pour régler le fondu.', __FILE__));
				} else {
					$modeFondu = (string) $this->getConfiguration('fonduMode', 'les2');
					$modeFondu = in_array($modeFondu, array('fin', 'debut', 'les2'), true) ? $modeFondu : 'les2';
					$actuelFondu = $etatFondu === 'actif' ? $modeFondu : 'off';
					$defs = array(
						'fin' => array(__('Fondu de fin', __FILE__), __('Le volume descend en douceur à la fin de chaque piste. Le début de la piste suivante reste à plein volume.', __FILE__), 'fas fa-sort-amount-down'),
						'debut' => array(__('Fondu de début', __FILE__), __('Le volume monte en douceur au début de chaque piste. La fin de la piste reste à plein volume.', __FILE__), 'fas fa-sort-amount-up'),
						'les2' => array(__('Fin et début', __FILE__), __('Descente à la fin de la piste, puis montée au début de la suivante.', __FILE__), 'fas fa-exchange-alt'),
						'off' => array(__('Désactivé', __FILE__), __('Aucun fondu : le volume n\'est jamais modifié entre les pistes. Le bouton reste affiché, barré.', __FILE__), 'fas fa-ban'),
					);
					$choix = array();
					foreach ($defs as $k => $d) {
						$choix[] = array('fondu' => $k, 'groupe' => 'fondu', 'nom' => $d[0], 'aide' => $d[1], 'actif' => ($k === $actuelFondu), 'icone' => $d[2]);
					}
					$corps = $grille($choix)
						. '<div class="' . ($template ? 'evs-message' : 'alert alert-info') . ' evs-fo-aide">' . $h($defs[$actuelFondu][1]) . '</div>'
						. '<div class="' . ($template ? 'evs-message' : 'text-muted') . '">' . $h(__('Les durées se règlent dans les paramètres avancés expérimentaux de l\'équipement', __FILE__)
							. ' : ' . __('fin', __FILE__) . ' ' . intval($this->getConfiguration('fonduFinDuree', 8)) . ' s, ' . __('début', __FILE__) . ' ' . intval($this->getConfiguration('fonduDebutDuree', 4)) . ' s.') . '</div>';
				}
			} elseif ($type == 'redemarrer') {
				// Confirmation du redémarrage (bouton de la tuile) : même présentation que le choix de l'entrée ; « Annuler » ferme la fenêtre
				$cmdRedem = $this->getCmd('action', 'redemarrer');
				if (!is_object($cmdRedem)) {
					$corps = $message(__('Le redémarrage n\'est pas disponible pour ce lecteur.', __FILE__));
				} else {
					$choix = array(
						array('cmd' => $cmdRedem->getId(), 'groupe' => 'redemarrer', 'nom' => __('Redémarrer', __FILE__), 'actif' => false, 'icone' => 'fas fa-redo'),
						array('fermer' => 1, 'groupe' => 'redemarrer', 'nom' => __('Annuler', __FILE__), 'actif' => false, 'icone' => 'fas fa-times'),
					);
					$corps = $message(__('Redémarrer le lecteur ? La lecture s\'arrête pendant environ une minute.', __FILE__))
						. '<div data-evs-apres="fermer" data-evs-eq="' . intval($this->getId()) . '">' . $grille($choix) . '</div>';
					$boutons = true;
				}
			} elseif ($type == 'playlistAjout') {
				// Ajout du titre en cours à une playlist de l'appareil : même présentation que la liste « Playlists de l'appareil » (pochette, nom, nombre de morceaux)
				$suivi = $this->getCache('playlistTitre', array());
				$typeTitre = is_array($suivi) && isset($suivi['type']) ? intval($suivi['type']) : 0;
				if (!$this->playlistsModifiables()) {
					$corps = $message(__('Pour ajouter à une playlist de l\'appareil, changez « Accès aux réglages » dans les options de l\'équipement : « Playlists et écran » suffit.', __FILE__));
				} elseif ($typeTitre !== 1 && $typeTitre !== 2) {
					$corps = $message(__('Ce titre ne peut pas être ajouté à une playlist de l\'appareil.', __FILE__));
				} else {
					$idEq = intval($this->getId());
					$corps = '<div class="' . ($template ? 'evs-message' : 'alert alert-info') . '">' . $h(__('Titre à ajouter', __FILE__) . ' : ' . $this->valeurInfo('titre')) . '</div>'
						. '<div class="' . ($template ? 'evs-liste evs-liste-choix' : 'list-group') . '" data-evs-eq="' . $idEq . '">'
						. '<button type="button" data-role="none" class="' . ($template ? 'evs-liste-ligne' : 'list-group-item') . '" data-evs-ajout-nouveau="1">'
						. ($template ? '<span class="evs-liste-image evs-liste-icone"><i class="fas fa-plus" aria-hidden="true"></i></span><span class="evs-liste-texte"><b>' : '<b>')
						. $h(__('Nouvelle playlist de l\'appareil…', __FILE__)) . ($template ? '</b></span>' : '</b>') . '</button>'
						. '<div class="evs-pl-creer" hidden><input type="text" class="form-control" maxlength="60" placeholder="' . $h(__('Nom de la playlist', __FILE__)) . '" aria-label="' . $h(__('Nom de la nouvelle playlist de l\'appareil', __FILE__)) . '">'
						. '<button type="button" data-role="none" class="' . ($template ? 'evs-liste-ligne' : 'list-group-item') . '" data-evs-ajout-creer="1">'
						. ($template ? '<span class="evs-liste-image evs-liste-icone"><i class="fas fa-check" aria-hidden="true"></i></span><span class="evs-liste-texte"><b>' : '<b>')
						. $h(__('Créer et ajouter', __FILE__)) . ($template ? '</b></span>' : '</b>') . '</button></div>';
					foreach ($this->listePlaylists(true) as $p) {
						$corps .= $this->lignePlaylistAjout($p);
					}
					$corps .= '</div>';
				}
			} elseif ($type == 'entrees' || $type == 'sorties') {
				$logicalId = ($type == 'entrees') ? 'source_choisir' : 'sortie_choisir';
				$cmd = $this->getCmd('action', $logicalId);
				$liste = is_object($cmd) ? trim((string) $cmd->getConfiguration('listValue', '')) : '';
				if ($liste === '') {
					$corps = $message(__('Rien à afficher pour le moment.', __FILE__));
				} else {
					$actuelle = $this->valeurInfo($type == 'entrees' ? 'source' : 'sortie');
					$choix = array();
					foreach (explode(';', $liste) as $paire) {
						$morceaux = explode('|', $paire, 2);
						$tag = $morceaux[0];
						$nom = isset($morceaux[1]) ? $morceaux[1] : $morceaux[0];
						if ($tag === '') {
							continue;
						}
						$choix[] = array('cmd' => $cmd->getId(), 'valeur' => $tag, 'groupe' => $type, 'nom' => $nom, 'actif' => ($nom == $actuelle), 'icone' => self::iconeEntree($nom . ' ' . $tag, $type == 'entrees' ? 'evs-streamer' : 'evs-prise-rca'));
					}
					$corps = $grille($choix);
					$boutons = true;
				}
			} elseif ($type == 'modes') {
				$cmd = $this->getCmd('action', 'mode_lecture_choisir');
				if (intval($this->valeurInfo('lecture_radio')) == 1 || intval($this->valeurInfo('lecture_podcast')) == 1 || $this->valeurInfo('recepteur') !== '') {
					$corps = $message(__('Le mode de lecture est sans effet pendant une radio, un podcast, une application ou une lecture depuis le téléphone.', __FILE__));
				} elseif (!is_object($cmd) || !$this->getCache('modeLecturePresent', false)) {
					$corps = $message(__('Le lecteur ne donne pas de mode de lecture pour cette source.', __FILE__));
				} else {
					$actuel = $this->valeurInfo('mode_lecture');
					$icones = array(0 => 'evs-repeter-off', 3 => 'evs-repeter-tout', 1 => 'evs-repeter-un', 2 => 'evs-aleatoire');
					$choix = array();
					foreach (eversoloApi::MODES_LECTURE as $valeur => $nom) {
						$choix[] = array('cmd' => $cmd->getId(), 'valeur' => (string) $valeur, 'groupe' => 'modes', 'nom' => __($nom, __FILE__), 'actif' => (__($nom, __FILE__) == $actuel), 'icone' => $icones[$valeur]);
					}
					$corps = $grille($choix);
					$boutons = true;
				}
			} elseif ($type == 'radios') {
				// Onglets des radios du lecteur, puis navigation Internet Radio (listes, pays, style, recherche, lecture, favoris)
				// Lecteur lent ou bloqué : onglets du dernier relevé plutôt qu'une erreur à l'ouverture
				try {
					$groupes = $this->lirePlateformes();
				} catch (Exception $e) {
					if (!is_array($this->getCache('plateformes', null))) {
						throw $e;
					}
					$groupes = $this->plateformesAffichees();
				}
				$idEq = intval($this->getId());
				$internet = false;
				$services = 0;
				$laut = false;
				$onglets = '';
				// Internet Radio en premier, puis les autres radios configurées, puis les non configurées
				$radios = $groupes['radio'];
				usort($radios, function ($a, $b) {
					$rang = function ($p) { return $p['tag'] === 'internetradio' ? 0 : ($p['configure'] ? 1 : 2); };
					return $rang($a) - $rang($b);
				});
				foreach ($radios as $p) {
					$actif = $p['configure'] && $p['tag'] === 'internetradio';
					$internet = $internet || $actif;
					$image = $this->visuelService($p);
					// Laut.fm dans la même fenêtre, avec ses propres listes (Favoris, Genres, Récentes) et la recherche commune
					$estLaut = stripos((string) $p['tag'], 'lautfm') !== false;
					$laut = $laut || $estLaut;
					// Internet Radio, Radio Paradise, Hotmix et BBC : l'onglet affiche les stations du service dans la même fenêtre
					$service = $p['configure'] && isset(eversoloApi::RADIOS_SERVICES[$p['tag']]);
					$services += $service ? 1 : 0;
					if ($actif || $service || $estLaut) {
						$onglets .= '<button type="button" data-role="none" class="evs-rb-og evs-rb-choix' . ($actif ? ' evs-rb-on' : '') . '" data-evs-rb-service="' . ($estLaut ? 'lautfm' : ($service ? $h($p['tag']) : '')) . '" aria-pressed="' . ($actif ? 'true' : 'false') . '" title="' . $h($p['nom']) . '">' . $image . $h($p['nom']) . '</button>';
						continue;
					}
					$precision = !empty($p['annonce']) ? __('annoncé par le lecteur, pas encore pris en charge', __FILE__) : __('non configuré', __FILE__);
					$onglets .= '<span class="evs-rb-og' . (!$p['configure'] ? ' evs-rb-off' : '') . '" title="' . $h($p['configure'] ? $p['nom'] : $p['nom'] . ' (' . $precision . ')') . '">' . $image . $h($p['nom']) . '</span>';
				}
				$corps = $onglets !== '' ? '<div class="evs-rb-onglets">' . $onglets . '</div>' : '';
				if (!$internet && !$laut && $services == 0) {
					$corps .= $message(__('Internet Radio n\'est pas proposée par ce lecteur.', __FILE__));
				} else {
					$pays = array();
					try {
						$pays = $internet ? $this->radiosPays() : array();
					} catch (Exception $e) {
						log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('pays des radios illisibles', __FILE__) . ' : ' . $e->getMessage());
					}
					$optionsPays = '<option value="">' . $h(__('Tous les pays', __FILE__)) . '</option>';
					foreach ($pays as $code => $p) {
						$optionsPays .= '<option value="' . $h($code) . '">' . $h($p['nom']) . ' (' . intval($p['nombre']) . ')</option>';
					}
					$optionsStyles = '<option value="">' . $h(__('Tous les styles', __FILE__)) . '</option>';
					foreach (eversoloApi::RB_STYLES as $tag => $nom) {
						$optionsStyles .= '<option value="' . $h($tag) . '">' . $h(__($nom, __FILE__)) . '</option>';
					}
					$puces = '';
					foreach (array('favoris' => '★ ' . __('Favoris', __FILE__), 'locales' => __('Locales', __FILE__), 'top' => __('Top', __FILE__), 'recentes' => __('Récentes', __FILE__), 'filtre' => __('Par pays et style', __FILE__)) as $mode => $libelle) {
						$puces .= '<button type="button" data-role="none" class="evs-rb-pc" data-evs-rb-mode="' . $mode . '" aria-pressed="false">' . $h($libelle) . '</button>';
					}
					$pucesLaut = '';
					foreach (array('favoris' => '★ ' . __('Favoris', __FILE__), 'genres' => __('Genres', __FILE__), 'recents' => __('Récentes', __FILE__)) as $mode => $libelle) {
						$pucesLaut .= '<button type="button" data-role="none" class="evs-rb-pc" data-evs-rb-laut="' . $mode . '" aria-pressed="false">' . $h($libelle) . '</button>';
					}
					$corps .= '<div class="evs-rb" data-evs-rb-eq="' . $idEq . '"' . ($internet ? ' data-evs-rb-internet="1"' : '') . '>'
						. '<div class="evs-rb-puces evs-rb-pour-radio">' . $puces . '</div><div class="evs-rb-puces evs-rb-pour-laut">' . $pucesLaut . '</div>'
						. '<div class="evs-rb-filtres"><label class="evs-ls"><span>' . $h(__('Pays', __FILE__)) . '</span><select data-role="none" data-evs-rb-pays>' . $optionsPays . '</select></label>'
						. '<label class="evs-ls"><span>' . $h(__('Style', __FILE__)) . '</span><select data-role="none" data-evs-rb-style>' . $optionsStyles . '</select></label>'
						. '<label class="evs-rb-rech"><input type="search" data-role="none" data-evs-rb-texte maxlength="60" placeholder="' . $h(__('Rechercher une station', __FILE__)) . '" aria-label="' . $h(__('Rechercher une station', __FILE__)) . '"></label></div><div class="evs-rb-genres" hidden></div>'
						. '<p class="evs-rb-info" aria-live="polite"></p><div class="evs-rb-liste"></div>'
						. '<button type="button" data-role="none" class="evs-rb-plus" hidden>' . $h(__('Plus de stations', __FILE__)) . '</button>'
						. '<p class="evs-rb-note">' . $h(__('Toucher une station la lance. L\'étoile l\'ajoute ou la retire des favoris du lecteur.', __FILE__)) . '</p></div>';
					$scriptRadios = true;
				}
			} elseif ($type == 'podcasts') {
				// Fenêtre Podcasts : Top du pays du lecteur, recherche, abonnements, récents, historique, puis fiche d'un podcast
				// et ses épisodes (flux RSS lu par Jeedom). Filtres langue et catégorie remplis en arrière-plan.
				$idEq = intval($this->getId());
				$puces = '';
				foreach (array('categories' => __('Catégories', __FILE__), 'top' => __('Top', __FILE__), 'recherche' => __('Recherche', __FILE__), 'abonnements' => __('Abonnements', __FILE__), 'recents' => __('Récents', __FILE__), 'historique' => __('Historique', __FILE__)) as $mode => $libelle) {
					// Spreaker : catégories, recherche et historique ; le reste vient de l'annuaire de podcasts du lecteur
					$propre = $mode === 'categories' ? ' data-evs-pc-pour="spreaker" hidden' : (in_array($mode, array('recherche', 'historique'), true) ? '' : ' data-evs-pc-pour="podcast"');
					$puces .= '<button type="button" data-role="none" class="evs-rb-pc" data-evs-pc-mode="' . $mode . '"' . $propre . ' aria-pressed="false">' . $h($libelle) . '</button>';
				}
				$optionsLangues = '<option value="">' . $h(__('Toutes', __FILE__)) . '</option>';
				foreach (eversoloPodcast::LANGUES as $code => $nom) {
					$optionsLangues .= '<option value="' . $h($code) . '">' . $h(__($nom, __FILE__)) . '</option>';
				}
				// Choix du moteur de recherche, seulement si le firmware le propose
				$selMoteur = '';
				if ($this->podcastsMoteurs()) {
					$selMoteur = '<label class="evs-ls"><span>' . $h(__('Moteur', __FILE__)) . '</span><select data-role="none" data-evs-pc-moteur>'
						. '<option value="standard">' . $h(__('Moteur de podcasts', __FILE__)) . '</option><option value="apple">Apple Podcasts</option><option value="fyyd">Fyyd Podcasts</option></select></label>';
				}
				// Avec le firmware récent (moteurs de recherche), l'appli n'a plus de filtre langue ni catégorie : ils sont masqués
				// (valeurs vides, aucune lecture de langue en arrière-plan) ; l'ancien firmware garde les filtres du plugin
				$simple = ($selMoteur !== '');
				$corps = $this->ongletsPodcasts() . '<div class="evs-rb evs-pc" data-evs-rb-eq="' . $idEq . '"' . ($simple ? ' data-evs-pc-simple="1"' : '') . '>'
					. '<div class="evs-pc-vue-liste">'
					. '<div class="evs-rb-puces">' . $puces . '</div>'
					. '<div class="evs-rb-filtres"><label class="evs-ls"' . ($simple ? ' hidden' : '') . '><span>' . $h(__('Langue', __FILE__)) . '</span><select data-role="none" data-evs-pc-langue>' . $optionsLangues . '</select></label>'
					. '<label class="evs-ls"' . ($simple ? ' hidden' : '') . '><span>' . $h(__('Catégorie', __FILE__)) . '</span><select data-role="none" data-evs-pc-genre><option value="">' . $h(__('Toutes', __FILE__)) . '</option></select></label>'
					. $selMoteur . '<label class="evs-rb-rech"><input type="search" data-role="none" data-evs-pc-texte maxlength="60" placeholder="' . $h(__('Rechercher un podcast', __FILE__)) . '" aria-label="' . $h(__('Rechercher un podcast', __FILE__)) . '"></label></div>'
					. '<p class="evs-rb-info" aria-live="polite"></p><div class="evs-rb-puces evs-pc-categories" hidden></div><div class="evs-rb-liste"></div>'
					. '<button type="button" data-role="none" class="evs-rb-plus" data-evs-pc-plus hidden>' . $h(__('Plus de podcasts', __FILE__)) . '</button>'
					. '<p class="evs-rb-note">' . $h(__('Toucher un podcast ouvre ses épisodes. L\'étoile l\'ajoute ou le retire de vos abonnements sur le lecteur. La langue et la catégorie se précisent au fil de l\'eau.', __FILE__)) . '</p></div>'
					. '<div class="evs-pc-vue-fiche" hidden>'
					. '<button type="button" data-role="none" class="evs-rb-pc evs-pc-retour">← ' . $h(__('Retour', __FILE__)) . '</button>'
					. '<div class="evs-pc-entete"></div>'
					. '<p class="evs-rb-info" aria-live="polite"></p><div class="evs-rb-liste evs-pc-episodes"></div>'
					. '<button type="button" data-role="none" class="evs-rb-plus" hidden>' . $h(__('Afficher plus d\'épisodes', __FILE__)) . '</button>'
					. '<p class="evs-rb-note">' . $h(__('Toucher un épisode le lance sur le lecteur. Les épisodes sont lus dans le flux du podcast.', __FILE__)) . '</p></div>'
					. '</div>';
				$scriptRadios = true;
				$scriptPodcasts = true;
			} elseif ($type == 'applemusic') {
				$corps = $this->htmlCatalogue('applemusic', $h);
				$scriptRadios = true;
				$scriptApple = 'Apple Music';
			} elseif (isset(eversoloRecherche::SERVICES[$type])) {
				$corps = $this->htmlCatalogue($type, $h);
				$scriptRadios = true;
				$scriptApple = eversoloRecherche::SERVICES[$type]['nom'];
				$rechercheAlbum = eversoloRecherche::SERVICES[$type]['site'] !== '';
			} elseif ($type == 'soundcloud') {
				$corps = $this->htmlSoundcloud($h);
				$scriptRadios = true;
				$scriptSoundcloud = true;
			} elseif (in_array($type, self::CATEGORIES, true)) {
				// Fenêtre d'une catégorie (Applications, Connect ou Cloud) : icônes des éléments choisis, même s'il n'y en a qu'un
				$corps = $this->htmlCategorie($type, $section, $grille, $message, $idCmd, $h, $template);
				$boutons = true;
			} elseif ($type == 'services') {
				// Services intégrés au lecteur (Streaming ou Radio), configurés puis non configurés (grisés).
				// Aucun appel connu n'ouvre un service sur l'écran du lecteur : les choix n'ont pas d'action
				$groupes = $this->lirePlateformes();
				$liste = $groupes[$type == 'radios' ? 'radio' : 'streaming'];
				$configures = array_values(array_filter($liste, function ($p) { return $p['configure']; }));
				$autres = array_values(array_filter($liste, function ($p) { return !$p['configure']; }));
				if (count($configures) == 0 && count($autres) == 0) {
					$corps = $message($type == 'radios' ? __('Aucune radio proposée par le lecteur.', __FILE__) : __('Aucun service de streaming proposé par le lecteur.', __FILE__));
				} else {
					$origine = mb_strtolower(trim($this->valeurInfo('origine')));
					$idEq = intval($this->getId());
					// Services dont le dernier titre peut être relancé en touchant leur icône
					$rejouables = array();
					$infoBulles = array();
					foreach ($this->streamingDerniers() as $d) {
						// Info-bulle de l'icône : titre et artiste du dernier titre gardé pour ce service, rien d'autre
						// (Amazon Music se relance aussi, depuis la file précédente du lecteur)
						$infoBulles[$d['service']] = trim($d['titre'] . ($d['artiste'] !== '' ? ' · ' . $d['artiste'] : ''));
						if ($d['rejouable']) {
							$rejouables[] = $d['service'];
						}
					}
					// Choix sans commande : icône servie par le lecteur (relais iconeReglage), sinon icône du plugin
					$choixPlateforme = function (array $p) use ($origine, $idEq, $type, $rejouables, $infoBulles) {
						$nom = mb_strtolower($p['nom']);
						$rejouer = '';
						$bulle = '';
						foreach ($infoBulles as $cleService => $titreGarde) {
							if ($p['configure'] && strpos($nom . ' ' . mb_strtolower($p['tag']), $cleService) !== false) {
								$bulle = $titreGarde;
								if (in_array($cleService, $rejouables, true)) {
									$rejouer = $cleService;
								}
							}
						}
						// Apple Music, SoundCloud et tout service de eversoloRecherche::SERVICES ouvrent leur fenêtre de recherche, qui propose aussi de reprendre le dernier titre
						$ouvre = $p['configure'] ? self::fenetreService($p['tag']) : '';
						if ($ouvre !== '') {
							$rejouer = '';
							$bulle = '';
						}
						return array('groupe' => $type, 'nom' => $p['nom'], 'sansAction' => $p['configure'], 'inactif' => !$p['configure'],
							'ouvre' => $ouvre,
							'titreOuvre' => $ouvre === 'applemusic' ? 'Apple Music' : $p['nom'],
							'suivi' => $p['configure'] ? $nom : null,
							// Toucher l'icône relance le dernier titre de ce service
							'rejouer' => $rejouer,
							'infoBulle' => $bulle,
							'actif' => $p['configure'] && $origine !== '' && (strpos($origine, $nom) !== false || strpos($nom, $origine) !== false),
							'icone' => eversoloServices::iconeService($p['tag']), 'repli' => true,
							'image' => $p['icone'] !== '' ? 'plugins/eversolo/core/ajax/eversolo.ajax.php?action=iconeReglage&id=' . $idEq . '&nom=' . rawurlencode($p['icone']) : '');
					};
					$corps = '';
					if (count($configures) > 0) {
						$corps .= $section($type == 'radios' ? __('Radios', __FILE__) : __('Streaming', __FILE__)) . $grille(array_map($choixPlateforme, $configures));
					}
					// Historique tenu par le lecteur ; streaming seulement (les fichiers locaux sont dans « Ma musique »)
					if ($type != 'radios') {
						try {
							// La fenêtre s'ouvre tout de suite ; l'historique est lu juste après (ajax historiqueHtml)
							$corps .= $section(__('Historique du lecteur', __FILE__), __('Titres de streaming écoutés et files de lecture précédentes, tenus par le lecteur lui-même. Toucher un titre le relance.', __FILE__))
								. '<div class="evs-lh-differe" data-evs-lh-differe="streaming" data-evs-lh-ordre="' . $h(json_encode(array_map(function ($p) { return $p['nom']; }, $configures), JSON_UNESCAPED_UNICODE)) . '"><p class="evs-lh-etat">' . $h(__('Chargement de l\'historique…', __FILE__)) . '</p></div>';
							$scriptHistorique = true;
						} catch (Exception $e) {
							log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('historique du lecteur illisible', __FILE__) . ' : ' . $e->getMessage());
						}
					}
					if (count($autres) > 0) {
						$corps .= $section(__('Non configurés', __FILE__), __('Services proposés par le lecteur mais sans compte enregistré. Connectez-vous depuis le lecteur ou l\'appli Eversolo pour les utiliser. Pour ne plus en voir un, décochez-le dans « Choisir les services… » (page de l\'équipement).', __FILE__))
							. $grille(array_map($choixPlateforme, $autres), 'evs-non-installes');
					}
				}
			} else {
				// Écran du lecteur : allumage, visualisation, styles
				// État réel relu sur le lecteur à chaque ouverture (écran, mode, molette)
				$this->relireEcran();
				$ecran = intval($this->valeurInfo('ecran')) == 1;
				$mode = $this->valeurInfo('mode_ecran');
				// Allumé, Écran éteint (molette allumée, si le lecteur le permet) et Tout éteint
				// « Lecture seule » : tout l'écran et la molette restent visibles, mais grisés ; la recopie et la fenêtre de l'écran de veille s'ouvrent toujours
				$fige = !$this->ecranModifiable();
				$seul = !$ecran && (bool) $this->getCache('ecranSeulEteint', false);
				// Thème « Off » actif = écran de la molette éteint : « Tout éteint » et la luminosité de la molette sont masqués
				$moletteOff = $this->themeMoletteOffActif();
				$choixEcran = array(array('cmd' => $idCmd('ecran_on'), 'groupe' => 'ecran', 'nom' => __('Allumé', __FILE__), 'actif' => $ecran, 'icone' => 'evs-ecran-allume'));
				$aideEcran = '';
				if ($idCmd('ecran_seul_off') > 0) {
					$choixEcran[] = array('cmd' => $idCmd('ecran_seul_off'), 'groupe' => 'ecran', 'nom' => __('Écran éteint', __FILE__), 'actif' => $seul, 'icone' => 'evs-ecran-eteint');
					$choixEcran[] = array('cmd' => $idCmd('ecran_off'), 'groupe' => 'ecran', 'nom' => __('Tout éteint', __FILE__), 'actif' => !$ecran && !$seul, 'icone' => 'evs-arret', 'cacheSiOff' => $moletteOff);
					$aideEcran = __('« Écran éteint » éteint l\'écran principal et garde la molette allumée. « Tout éteint » éteint aussi la molette. Toucher la molette ou choisir « Allumé » rallume tout.', __FILE__);
				} else {
					$choixEcran[] = array('cmd' => $idCmd('ecran_off'), 'groupe' => 'ecran', 'nom' => __('Éteint', __FILE__), 'actif' => !$ecran, 'icone' => 'evs-ecran-eteint');
				}
				// « Écran de veille » sous « Allumé » : ouvre la fenêtre de l'économiseur d'écran (lecteurs aux réglages avancés)
				if ($this->aCapacite('reglagesAvances')) {
					$choixEcran[] = array('ouvre' => 'veille', 'titreOuvre' => __('Écran de veille', __FILE__), 'groupe' => 'veille', 'nom' => __('Écran de veille', __FILE__), 'actif' => false, 'icone' => 'fas fa-moon');
				}
				// « Recopie en direct » à côté de « Écran de veille » (option d'équipement expérimentale)
				if ($this->recopieActive()) {
					$choixEcran[] = array('ouvre' => 'recopie', 'titreOuvre' => __('Recopie de l\'écran', __FILE__), 'groupe' => 'recopie', 'nom' => __('Recopie en direct', __FILE__), 'actif' => false, 'icone' => 'fas fa-desktop');
				}
				$corps = ($fige ? '<p class="evs-note-fige">' . $h(self::texteLectureSeule()) . '</p>' : '') . $section(__('Écran', __FILE__), $aideEcran) . $grille($choixEcran, '', $fige);
				$corps .= $section(__('Affichage', __FILE__), __('Choisissez ce que l\'écran du lecteur affiche. Recliquez sur VU-mètres ou Spectre déjà actifs pour passer en plein écran, et recliquez encore pour revenir à l\'affichage normal. Ce retour prend quelques secondes, car le lecteur repasse par la pochette. Choisir un style garde le mode en cours.', __FILE__)) . $grille(array(
					array('cmd' => $idCmd('afficher_pochette'), 'groupe' => 'mode', 'nom' => __('Pochette', __FILE__), 'actif' => $mode == __('Pochette', __FILE__), 'icone' => 'evs-mode-pochette', 'mode' => 'pochette'),
					array('cmd' => $idCmd('afficher_vu'), 'groupe' => 'mode', 'nom' => __('VU-mètres', __FILE__), 'actif' => $mode == __('VU-mètres', __FILE__), 'icone' => 'evs-mode-vu', 'mode' => 'vu'),
					array('cmd' => $idCmd('afficher_spectre'), 'groupe' => 'mode', 'nom' => __('Spectre', __FILE__), 'actif' => $mode == __('Spectre', __FILE__), 'icone' => 'evs-mode-spectre', 'mode' => 'spectre'),
					array('cmd' => $idCmd('afficher_accueil'), 'groupe' => 'mode', 'nom' => __('Accueil', __FILE__), 'actif' => $mode == __('Accueil', __FILE__), 'icone' => 'evs-mode-accueil', 'mode' => 'accueil'),
				), '', $fige);
				$styles = $this->lireStylesEcran();
				foreach (array('pochette' => array('style_pochette_choisir', __('Style de la pochette', __FILE__), 'evs-mode-pochette'), 'vu' => array('style_vu_choisir', __('Style des VU-mètres', __FILE__), 'evs-mode-vu'), 'spectre' => array('style_spectre_choisir', __('Style du spectre', __FILE__), 'evs-mode-spectre')) as $cle => $infos) {
					if (count($styles[$cle]) == 0) {
						continue;
					}
					$choix = array();
					$apercus = false;
					foreach ($styles[$cle] as $style) {
						$image = self::urlApercuStyle($cle, $style['index']);
						$apercus = $apercus || $image !== '';
						$choix[] = array('cmd' => $idCmd($infos[0]), 'valeur' => (string) $style['index'], 'groupe' => $cle, 'nom' => $style['nom'], 'actif' => $style['actif'], 'icone' => $infos[2], 'image' => $image);
					}
					// 3e section : seulement les styles de l'affichage choisi (aucune pour l'accueil)
					$corps .= '<div data-evs-styles="' . $cle . '"' . ($this->modeEcranActuel() == $cle ? '' : ' hidden') . '>' . $section($infos[1], __('Choisit le dessin affiché par le lecteur. Le mode normal ou plein écran est gardé.', __FILE__)) . $grille($choix, $apercus ? 'evs-apercus' : '', $fige) . '</div>';
				}
				// Deux colonnes : à gauche l'écran (allumage, affichage, styles),
				// à droite les luminosités et la molette (thème ou couleur) ; une seule colonne sur une fenêtre étroite
				// Colonne de droite : luminosités de l'écran puis de la molette, puis la molette
				$molette = '';
				$curseurs = '';
				foreach (array('luminosite_ecran' => __('Écran', __FILE__), 'luminosite_molette' => __('Molette', __FILE__)) as $info => $libelle) {
					if ($idCmd($info . '_regler') > 0) {
						$htmlCurseur = $curseur($idCmd($info . '_regler'), $libelle, intval($this->valeurInfo($info)), $fige);
						// Luminosité de la molette : masquée avec le thème « Off » (écran de la molette éteint)
						$curseurs .= ($info == 'luminosite_molette') ? '<div data-evs-cache-off="1"' . ($moletteOff ? ' hidden' : '') . '>' . $htmlCurseur . '</div>' : $htmlCurseur;
					}
				}
				if ($curseurs !== '') {
					$molette .= $section(__('Luminosité', __FILE__), __('Règle la luminosité de l\'écran principal et de celui de la molette.', __FILE__)) . '<div class="evs-curseurs">' . $curseurs . '</div>';
				}
				// Thèmes de la molette, avec l'image du lecteur passée par le relais Jeedom
				$themes = $this->getCache('themesMolette', array());
				if ($idCmd('theme_molette_choisir') > 0 && $this->aCapacite('themeMolette') && is_array($themes) && count($themes) > 0) {
					$choix = array();
					// Un repère dans le coin de l'image (« 7 », « Off ») remplace le nom, si tous les thèmes en ont un
					$coins = array_map(array(__CLASS__, 'repereTheme'), $themes);
					$numeros = !in_array('', $coins, true);
					foreach ($themes as $rang => $t) {
						$image = !empty($t['icone']) ? 'plugins/eversolo/core/ajax/eversolo.ajax.php?action=iconeReglage&id=' . intval($this->getId()) . '&nom=' . rawurlencode($t['icone']) : '';
						$choix[] = array('cmd' => $idCmd('theme_molette_choisir'), 'valeur' => (string) $t['tag'], 'groupe' => 'theme_molette', 'nom' => $t['nom'], 'actif' => !empty($t['actif']), 'icone' => 'evs-luminosite', 'image' => $image, 'moletteOff' => self::themeEstOff($t)) + ($numeros ? array('repereCoin' => $coins[$rang]) : array());
					}
					$molette .= $section(__('Thème de la molette', __FILE__), __('Choisit l\'affichage de la molette. Off éteint son écran : la luminosité de la molette et « Tout éteint » sont alors masqués.', __FILE__)) . $grille($choix, 'evs-apercus evs-themes' . ($numeros ? ' evs-numeros' : ''), $fige);
				}
				// Couleurs : seulement pour une molette sans thèmes (capacité couleurMolette)
				$couleurs = $this->getCache('couleursMolette', array());
				if ($idCmd('couleur_molette_choisir') > 0 && $this->aCapacite('couleurMolette') && is_array($couleurs) && count($couleurs) > 0) {
					$choix = array();
					foreach ($couleurs as $c) {
						$choix[] = array('cmd' => $idCmd('couleur_molette_choisir'), 'valeur' => (string) $c['tag'], 'groupe' => 'couleur', 'nom' => $c['nom'], 'actif' => !empty($c['actif']), 'icone' => 'evs-luminosite',
							'pastille' => isset($c['pastille']) ? (string) $c['pastille'] : '');
					}
					$molette .= $section(__('Couleur de la molette', __FILE__), __('Couleur de l\'anneau lumineux de la molette.', __FILE__)) . $grille($choix, '', $fige);
				}
				if ($molette !== '') {
					$corps = $template ? '<div class="evs-colonnes"><div class="evs-colonne">' . $corps . '</div><div class="evs-colonne evs-colonne-molette">' . $molette . '</div></div>' : $corps . $molette;
				}
				$boutons = true;
			}
		} catch (Exception $e) {
			log::add('eversolo', 'debug', $this->getHumanName() . ' ' . __('liste illisible', __FILE__) . ' (' . $type . ') : ' . $e->getMessage());
			$corps = $template ? '<div class="evs-message">' . $h(__('Lecture de la liste impossible.', __FILE__)) . '</div>'
				: '<div class="alert alert-warning">' . $h(__('Lecture de la liste impossible.', __FILE__)) . '</div>';
		}

		// « Format des boutons » : choix proposé avec un template seulement ; « Standard Jeedom » garde les boutons arrondis
		$classes = ($template ? 'evs-modale evs-' . $affichage . ' evs-c-' . $couleur : 'evs-modale-std') . ' evs-fen ' . ($template && $this->getConfiguration('formatBoutons', 'arrondi') === 'rectangulaire' ? 'evs-f-rect' : 'evs-f-rond') . ($this->optionOui('infobullesDoigt', 0) ? '' : ' evs-sans-bulle')
			// « Lecture seule » : étoiles des radios et des podcasts grisées
			. ($this->playlistsModifiables() ? '' : ' evs-listes-figees');
		$html = '';
		if ($template) {
			$html .= eversoloCommun::baliseStyle('listes');
		}
		// Styles des réglages avancés (affichage template comme standard)
		if ($scriptReglages || $scriptVeille) {
			$html .= eversoloCommun::baliseStyle('reglages');
		}
		// Styles de la fenêtre « Playlists »
		if ($scriptPlaylists) {
			$html .= eversoloCommun::baliseStyle('playlists');
		}
		// Styles de la recopie de l'écran
		if ($scriptRecopie) {
			$html .= eversoloCommun::baliseStyle('recopie');
		}
		// Styles de l'historique du lecteur, des paroles et des favoris (affichage template comme standard)
		if ($scriptHistorique || $scriptParoles || $scriptBiblio) {
			$html .= eversoloCommun::baliseStyle('lecteur');
		}
		// Styles des onglets Style sonore et Qualité des réglages avancés
		if ($scriptReglages) {
			$html .= eversoloCommun::baliseStyle('style');
			$html .= eversoloCommun::baliseStyle('reveil');
		}
		// Styles de la navigation Internet Radio, pour l'affichage template comme standard
		if (!empty($scriptRadios) || $type == 'favoris' || $scriptFile) {
			$html .= eversoloCommun::baliseStyle('radios');
		}
		if ($scriptAlbums) {
			$html .= eversoloCommun::baliseStyle('albums');
		}
		// Style commun des boutons et des curseurs, toujours en dernier
		$html .= eversoloCommun::baliseStyle('boutons');
		// Place du message bref, en bas des fenêtres qui ajoutent ou retirent un titre d'une playlist ou des favoris (voir scriptFurtif)
		$messageBref = $type == 'playlistAjout' || $type == 'favoris' || $scriptPlaylists || $scriptApple || $scriptSoundcloud || $scriptAlbums || $scriptFile;
		$html .= '<div id="' . $uid . '" class="' . $classes . ($messageBref ? ' evs-avec-furtif' : '') . '">' . $corps . ($messageBref ? '<div class="evs-furtif" role="status" aria-live="polite"><div></div></div>' : '') . '</div>';
		$script = '';
		// Un choix qui ouvre une autre fenêtre (service Podcast) : remplace la fenêtre courante
		$script .= "m.addEventListener('click', function (e) {\n"
			. "  var o = e.target.closest('[data-evs-ouvre]')\n"
			. "  if (!o || !window.eversoloOuvrirListe) return\n"
			. "  e.preventDefault()\n"
			. "  window.eversoloOuvrirListe(o.getAttribute('data-evs-eq'), o.getAttribute('data-evs-ouvre'), o.getAttribute('data-evs-titre') || '', parseInt(o.getAttribute('data-evs-nombre'), 10) || 0)\n"
			. "})\n";
		// Bouton « Rejouer » d'un dernier titre (fenêtre Services)
		$script .= "m.addEventListener('click', function (e) {\n"
			. "  var b = e.target.closest('[data-evs-rejouer]')\n"
			. "  if (!b) return\n"
			. "  e.preventDefault()\n"
			. "  var etat = m.querySelector('.evs-dt-etat'), corps = new URLSearchParams()\n"
			. "  corps.append('action', 'streamingRejouer'); corps.append('id', b.getAttribute('data-evs-eq')); corps.append('service', b.getAttribute('data-evs-rejouer'))\n"
			. "  b.disabled = true; if (etat) etat.textContent = b.getAttribute('data-evs-rejouer') === 'amazon' ? " . json_encode(self::attenteAmazon()) . " : " . json_encode(__('Envoi au lecteur…', __FILE__)) . "\n"
			. "  fetch('plugins/eversolo/core/ajax/eversolo.ajax.php', { method: 'POST', credentials: 'same-origin', body: corps })\n"
			. "    .then(function (r) { return r.json() })\n"
			. "    .then(function (r) {\n"
			. "      var bon = r && r.state == 'ok'\n"
			. "      if (etat) etat.textContent = bon ? " . json_encode(__('Titre relancé.', __FILE__)) . " : (r && r.result ? String(r.result) : " . json_encode(__('Échec de la relance.', __FILE__)) . ")\n"
			// Service relancé : son icône passe en « actif » (encadrée), comme un choix des autres grilles
			. "      if (bon) m.querySelectorAll('[data-evs-groupe=\"' + b.getAttribute('data-evs-groupe') + '\"]').forEach(function (x) {\n"
			. "        var actif = x === b\n"
			. "        x.setAttribute('aria-pressed', actif ? 'true' : 'false')\n"
			. "        if (x.classList.contains('btn')) { x.classList.toggle('btn-primary', actif); x.classList.toggle('btn-default', !actif) }\n"
			. "      })\n"
			. "    })\n"
			. "    .catch(function () { if (etat) etat.textContent = " . json_encode(__('Échec de la relance.', __FILE__)) . " })\n"
			. "    .then(function () { b.disabled = false })\n"
			. "})\n";
		// Bouton « Annuler » d'une fenêtre de confirmation (redémarrage) : ferme la fenêtre
		if ($type == 'redemarrer') {
			$script .= "m.addEventListener('click', function (e) {\n"
				. "  var b = e.target.closest('[data-evs-fermer]')\n"
				. "  if (!b || !m.contains(b)) return\n"
				. "  e.preventDefault()\n"
				. "  var d = m.closest('.jeeDialog')\n"
				. "  if (d && d._jeeDialog) d._jeeDialog.close()\n"
				. "  else if (window.jQuery && jQuery('[id=md_modal]').length && jQuery('[id=md_modal]').dialog) jQuery('[id=md_modal]').dialog('close')\n"
				. "  else if (window.jQuery && jQuery('[id=popupDialog]').popup) jQuery('[id=popupDialog]').popup('close')\n"
				. "})\n";
		}
		// Fenêtre du fondu : un clic enregistre le choix sur l'équipement, marque le bouton et met à jour la tuile
		if ($type == 'fondu') {
			$script .= "m.addEventListener('click', function (e) {\n"
				. "  var b = e.target.closest('[data-evs-fondu]')\n"
				. "  if (!b || !m.contains(b)) return\n"
				. "  e.preventDefault()\n"
				. "  var aide = m.querySelector('.evs-fo-aide'), corps = new URLSearchParams(), eq = b.getAttribute('data-evs-eq'), choix = b.getAttribute('data-evs-fondu')\n"
				. "  corps.append('action', 'fonduChoix'); corps.append('id', eq); corps.append('valeur', choix)\n"
				. "  b.classList.add('evs-attente')\n"
				. "  fetch('plugins/eversolo/core/ajax/eversolo.ajax.php', { method: 'POST', credentials: 'same-origin', body: corps })\n"
				. "    .then(function (r) { return r.json() })\n"
				. "    .then(function (r) {\n"
				. "      if (r && r.state == 'ok') {\n"
				. "        m.querySelectorAll('[data-evs-groupe=\"fondu\"]').forEach(function (x) {\n"
				. "          var actif = x === b\n"
				. "          x.setAttribute('aria-pressed', actif ? 'true' : 'false')\n"
				. "          if (x.classList.contains('btn')) { x.classList.toggle('btn-primary', actif); x.classList.toggle('btn-default', !actif) }\n"
				. "        })\n"
				. "        if (aide) aide.textContent = b.getAttribute('data-evs-aide')\n"
				. "        if (window.evsFondu && window.evsFondu[eq]) window.evsFondu[eq](choix)\n"
				. "      } else if (aide) { aide.textContent = r && r.result ? String(r.result) : " . json_encode(__('Choix non enregistré.', __FILE__)) . " }\n"
				. "    })\n"
				. "    .catch(function () { if (aide) aide.textContent = " . json_encode(__('Lecteur injoignable.', __FILE__)) . " })\n"
				. "    .then(function () { b.classList.remove('evs-attente') })\n"
				. "})\n";
		}
		// Fenêtre d'ajout à une playlist de l'appareil : une playlist existante, ou une nouvelle (nom saisi dans la fenêtre)
		if ($type == 'playlistAjout') {
			$script .= self::scriptFurtif() . "var T_PL = " . json_encode(self::textesPlaylist()) . "\n"
				. "var listePl = m.querySelector('[data-evs-eq]'), formPl = m.querySelector('.evs-pl-creer')\n"
				// La playlist relue remplace sa ligne (nombre de morceaux, pochette) ; une playlist créée se place en tête ; son « + » devient une coche quelques secondes
				. "var placerPl = function (r, avant) {\n"
				. "  var boite = document.createElement('div'); boite.innerHTML = r.ligne || ''\n"
				. "  var neuve = boite.firstElementChild, focus = avant && document.activeElement === avant\n"
				. "  if (!neuve) return\n"
				. "  if (avant) avant.replaceWith(neuve); else formPl.insertAdjacentElement('afterend', neuve)\n"
				. "  if (focus) neuve.focus({ preventScroll: true })\n"
				. "  if (!r.ajoute) return\n"
				. "  var icone = neuve.querySelector('.evs-liste-lancer'); neuve.classList.add('evs-pl-fait'); icone.className = 'fas fa-check evs-liste-lancer'\n"
				. "  setTimeout(function () { neuve.classList.remove('evs-pl-fait'); icone.className = 'fas fa-plus evs-liste-lancer' }, 4000)\n"
				. "}\n"
				. "var envoyerPl = function (ligne, nom) {\n"
				. "  if (m.querySelector('[data-evs-ajout-pl].evs-attente, .evs-pl-creer.evs-attente')) return\n"
				. "  var corps = new URLSearchParams(), occupe = ligne || formPl\n"
				. "  corps.append('action', 'ajouterPlaylist'); corps.append('id', listePl.getAttribute('data-evs-eq')); corps.append('playlist', ligne ? ligne.getAttribute('data-evs-ajout-pl') : 0); corps.append('nouveau', nom || '')\n"
				. "  occupe.classList.add('evs-attente'); furtif(T_PL.envoi.replace('%p', function () { return nom || ligne.querySelector('b').textContent }), 'attente')\n"
				. "  fetch('plugins/eversolo/core/ajax/eversolo.ajax.php', { method: 'POST', credentials: 'same-origin', body: corps })\n"
				. "    .then(function (r) { return r.json() })\n"
				. "    .then(function (r) {\n"
				. "      if (!r || r.state != 'ok' || !r.result) return furtif(r && r.result ? String(r.result) : T_PL.refus, 'erreur')\n"
				. "      if (!ligne) { formPl.querySelector('input').value = ''; formPl.querySelector('input').blur(); formPl.hidden = true }\n"
				. "      placerPl(r.result, ligne || m.querySelector('[data-evs-ajout-pl=\"' + parseInt(r.result.id, 10) + '\"]')); bilanPl(r.result, T_PL)\n"
				. "    })\n"
				. "    .catch(function () { furtif(T_PL.injoignable, 'erreur') })\n"
				. "    .then(function () { occupe.classList.remove('evs-attente') })\n"
				. "}\n"
				. "var creerPl = function () { var nom = formPl.querySelector('input').value.trim(); if (nom) envoyerPl(null, nom) }\n"
				. "m.addEventListener('click', function (e) {\n"
				. "  var b = e.target.closest('[data-evs-ajout-pl], [data-evs-ajout-nouveau], [data-evs-ajout-creer]')\n"
				. "  if (!b || !m.contains(b)) return\n"
				. "  e.preventDefault()\n"
				. "  if (b.hasAttribute('data-evs-ajout-nouveau')) { formPl.hidden = false; formPl.querySelector('input').focus() }\n"
				. "  else if (b.hasAttribute('data-evs-ajout-creer')) creerPl()\n"
				. "  else envoyerPl(b, '')\n"
				. "})\n"
				. "if (formPl) formPl.querySelector('input').addEventListener('keydown', function (e) { if (e.key == 'Enter') { e.preventDefault(); creerPl() } })\n";
		}
		if (strpos($corps, 'data-evs-suite') !== false || $scriptPlaylists) {
			$script .= self::scriptSuite();
		}
		if ($scriptPlaylists) {
			$script .= eversoloReglages::scriptQuestion() . self::scriptFurtif() . self::scriptPlaylists($this->tailleListe());
		}
		if ($scriptVeille) {
			$script .= eversoloReglages::scriptMenus() . self::scriptVeille(intval($this->getId()));
		}
		if ($scriptRecopie) {
			$script .= $this->scriptRecopie();
		}
		if ($type == 'services') {
			$script .= $this->scriptServiceEnCours();
		}
		if ($scriptHistorique) {
			$script .= self::scriptHistorique(intval($this->getId()));
		}
		if ($scriptBiblio) {
			$script .= eversoloReglages::scriptQuestion() . ($type == 'favoris' ? self::scriptFurtif() : '') . eversoloBiblio::script();
		}
		if ($scriptParoles) {
			$script .= $this->scriptParoles();
		}
		if ($scriptReglages) {
			// « Relire » : nouvelle lecture des réglages, qui remplace le contenu de la fenêtre (le script du nouveau contenu s'exécute)
			$script .= "window.eversoloRelireReglages = function (zone) {\n"
				. "  var ongletActif = zone.querySelector('[data-evs-onglet][aria-selected=true]')\n"
				. "  ongletActif = ongletActif ? ongletActif.getAttribute('data-evs-onglet') : ''\n"
				. "  var racine = zone.querySelector('.evs-reg'); var enEdition = racine && racine.classList.contains('evs-reg-edition')\n"
				. "  var parent = zone.parentNode\n"
				. "  var corps = new URLSearchParams()\n"
				. "  corps.append('action', 'listeHtml'); corps.append('id', " . json_encode(intval($this->getId())) . "); corps.append('type', 'reglages'); corps.append('relire', '1')\n"
				. "  fetch('plugins/eversolo/core/ajax/eversolo.ajax.php', { method: 'POST', credentials: 'same-origin', body: corps })\n"
				. "    .then(function (r) { return r.json() })\n"
				. "    .then(function (r) {\n"
				. "      if (r && r.state == 'ok' && window.jQuery) {\n"
				. "        jQuery(parent).html(r.result)\n"
				// L'onglet qui était ouvert reste ouvert après la relecture
				. "        parent.querySelectorAll('[data-evs-onglet]').forEach(function (o) { if (ongletActif && o.getAttribute('data-evs-onglet') === ongletActif) o.click() })\n"
				// Le mode modification reste actif après une modification réussie (pas de retour en lecture)
				. "        if (enEdition) { var mo = parent.querySelector('.evs-reg-modifier'); if (mo) mo.click() }\n"
				. "      }\n"
				. "      else { var b = zone.querySelector('.evs-reg-relire'); if (b) { b.disabled = false; b.classList.remove('evs-attente') } }\n"
				. "    })\n"
				. "    .catch(function () { var b = zone.querySelector('.evs-reg-relire'); if (b) { b.disabled = false; b.classList.remove('evs-attente') } })\n"
				. "}\n" . eversoloReglages::script(intval($this->getId())) . $this->scriptBandeau() . eversoloStyle::script() . (isset($reveil) ? eversoloReveil::script($reveil) : '');
		}
		if ($scriptApple) {
			$script .= self::scriptFurtif() . self::scriptTitres() . self::scriptCatalogue($scriptApple, !empty($rechercheAlbum));
		}
		if ($scriptSoundcloud) {
			$script .= self::scriptFurtif() . self::scriptTitres() . self::scriptSoundcloud();
		}
		if ($scriptAlbums) {
			$script .= self::scriptFurtif() . self::scriptTitres() . eversoloAlbums::script();
		}
		if ($scriptFile) {
			$script .= self::scriptFurtif() . self::scriptTitres() . self::scriptFile();
		}
		if (!empty($scriptRadios) && empty($scriptPodcasts) && !$scriptApple && !$scriptSoundcloud && !$scriptAlbums) {
			$script .= eversoloReglages::scriptQuestion() . eversoloReglages::scriptMenus() . self::scriptRadios();
		}
		if (!empty($scriptPodcasts)) {
			$script .= eversoloReglages::scriptMenus() . self::scriptPodcasts();
		}
		if ($template) {
			// Thème sombre, et fenêtre Jeedom (ordinateur ou mobile) entièrement au fond du template :
			// ni marge ni bande d'une autre couleur autour du contenu
			$script .= "var themes = [document.body.getAttribute('data-theme') || '', document.documentElement.getAttribute('data-theme') || '', document.body.className || '']\n"
				. "m.classList.toggle('evs-sombre', themes.join(' ').toLowerCase().indexOf('dark') >= 0)\n"
				. "var fond = getComputedStyle(m).backgroundColor\n"
				// Arrondi des coins : réglage « Arrondi » de l'interface Jeedom (variable --border-radius)
				. "var rayon = (getComputedStyle(document.documentElement).getPropertyValue('--border-radius') || '').trim() || '0'\n"
				. "var contenu = m.closest('.jeeDialogContent')\n"
				. "if (contenu) {\n"
				// Pleine largeur : Jeedom retire 10 px au contenu, qui laissaient voir le bas de la barre de titre à droite
				. "  contenu.style.margin = '0'; contenu.style.padding = '0'; contenu.style.background = fond; contenu.style.width = '100%'\n"
				. "  contenu.style.borderRadius = '0 0 ' + rayon + ' ' + rayon\n"
				. "  m.style.minHeight = '100%'; m.style.borderRadius = '0 0 ' + rayon + ' ' + rayon\n"
				. "  var fenetre = contenu.closest('.jeeDialog')\n"
				. "  if (fenetre) {\n"
				. "    fenetre.style.padding = '0'; fenetre.style.background = fond; fenetre.style.borderRadius = rayon\n"
				. "    var pied = fenetre.querySelector(':scope > .jeeDialogFooter')\n"
				. "    if (pied && !pied.querySelector('button')) pied.style.display = 'none'\n"
				. "  }\n"
				. "}\n"
				. "var popup = m.closest('#popupDialog')\n"
				. "if (popup) {\n"
				. "  m.classList.add('evs-modale-mobile')\n"
				. "  for (var p = m.parentNode; p && p !== popup.parentNode; p = p.parentNode) {\n"
				. "    p.style.background = fond\n"
				. "    if (p !== popup) { p.style.padding = '0'; p.style.margin = '0' }\n"
				. "  }\n"
				. "  popup.style.padding = '0'; popup.style.overflow = 'hidden'; popup.style.borderRadius = rayon\n"
				. "  var cadre = popup.closest('.ui-popup-container') || popup.parentNode\n"
				. "  if (cadre && cadre !== document.body) { cadre.style.borderRadius = rayon; cadre.style.overflow = 'hidden' }\n"
				. "}\n";
		}
		// Sur mobile, croix du plugin et titre à gauche dans la barre de titre, une fois les couleurs de la fenêtre connues
		$script .= "if (window.eversoloTitreFenetre) window.eversoloTitreFenetre(m)\n"
			. "if (window.eversoloCroix) m.querySelectorAll('.evs-rc-sortie').forEach(function (x) { window.eversoloCroix(x, m, m.classList.contains('evs-f-rect'), window.innerWidth < 700) })\n";
		if ($boutons) {
			// Curseurs de luminosité : valeur affichée pendant le glissé, commande envoyée au lâcher (roue d'attente) ; « − » et « + » : envoi une demi-seconde après le dernier appui
			if (strpos($corps, 'data-evs-curseur="') !== false) {
				$script .= eversoloReglages::scriptCurseurs();
			}
			$script .= "m.querySelectorAll('[data-evs-curseur]').forEach(function (c) {\n"
				. "  var ligne = c.closest('.evs-curseur'), sortie = ligne.querySelector('output'), attente = null\n"
				. "  var montrer = function () { sortie.textContent = c.value + ' %' }\n"
				. "  var envoyer = function () {\n"
				. "    clearTimeout(attente); ligne.classList.add('evs-attente')\n"
				. "    jeedom.cmd.execute({ id: c.getAttribute('data-evs-curseur'), value: { slider: c.value }, complete: function () { ligne.classList.remove('evs-attente') } })\n"
				. "  }\n"
				. "  c.addEventListener('input', montrer)\n"
				. "  c.addEventListener('change', envoyer)\n"
				. "  ligne.querySelectorAll('[data-evs-curseur-pas]').forEach(function (b) {\n"
				. "    b.addEventListener('click', function () { c.value = parseInt(c.value, 10) + parseInt(b.getAttribute('data-evs-curseur-pas'), 10) * (b.evsFois || 1); montrer(); clearTimeout(attente); attente = setTimeout(envoyer, 500) })\n"
				. "  })\n"
				. "})\n";
			$script .= "m.addEventListener('click', function (e) {\n"
				. "  var b = e.target.closest('[data-evs-cmd]')\n"
				. "  if (!b || !m.contains(b) || b.getAttribute('data-evs-cmd') == '0') return\n"
				. "  e.preventDefault()\n"
				. "  var params = { id: b.getAttribute('data-evs-cmd') }\n"
				// Commande curseur (morceau de la file) : la valeur part en slider, sinon en select
				. "  if (b.hasAttribute('data-evs-valeur')) params.value = b.hasAttribute('data-evs-slider') ? { slider: b.getAttribute('data-evs-valeur') } : { select: b.getAttribute('data-evs-valeur') }\n"
				// Roue d'attente sur le bouton jusqu'à la réponse (un changement d'écran prend quelques secondes) ;
				// compteur par bouton pour les clics répétés, l'erreur éventuelle reste affichée par Jeedom
				. "  b.evsEnCours = (b.evsEnCours || 0) + 1\n"
				. "  b.classList.add('evs-attente'); b.setAttribute('aria-busy', 'true')\n"
				. "  params.complete = function () {\n"
				. "    b.evsEnCours = Math.max(0, b.evsEnCours - 1)\n"
				. "    if (!b.evsEnCours) { b.classList.remove('evs-attente'); b.removeAttribute('aria-busy') }\n"
				. "  }\n"
				// Morceau de « À suivre » joué : la liste n'est plus à jour, on la rouvre ou on ferme la fenêtre
				. "  var apres = b.closest('[data-evs-apres]')\n"
				. "  if (apres) params.success = function () {\n"
				. "    if (apres.getAttribute('data-evs-apres') === 'fermer') {\n"
				. "      var d = m.closest('.jeeDialog')\n"
				. "      if (d && d._jeeDialog) d._jeeDialog.close()\n"
				. "      else if (window.jQuery && jQuery('[id=md_modal]').length && jQuery('[id=md_modal]').dialog) jQuery('[id=md_modal]').dialog('close')\n"
				. "      else if (window.jQuery && jQuery('[id=popupDialog]').popup) jQuery('[id=popupDialog]').popup('close')\n"
				. "    } else if (window.eversoloOuvrirListe) {\n"
				. "      window.eversoloOuvrirListe(apres.getAttribute('data-evs-eq'), 'file', apres.getAttribute('data-evs-titre'), 0)\n"
				. "    }\n"
				. "  }\n"
				. "  jeedom.cmd.execute(params)\n"
				// Marque un bouton appuyé ou non (bouton de modale ou bouton Bootstrap de l'affichage standard)
				. "  var marquer = function (x, actif) {\n"
				. "    x.setAttribute('aria-pressed', actif ? 'true' : 'false')\n"
				. "    if (x.classList.contains('btn')) { x.classList.toggle('btn-primary', actif); x.classList.toggle('btn-default', !actif) }\n"
				. "  }\n"
				. "  if (b.hasAttribute('data-evs-mode')) m.querySelectorAll('[data-evs-styles]').forEach(function (x) { x.hidden = (x.getAttribute('data-evs-styles') !== b.getAttribute('data-evs-mode')) })\n"
				. "  m.querySelectorAll('[data-evs-groupe=\"' + b.getAttribute('data-evs-groupe') + '\"]').forEach(function (x) { marquer(x, x === b) })\n"
				// Fenêtres Connect et Cloud (et Applications) : « Revenir au lecteur » n'est montré que pendant un récepteur ou une application
				. "  if (['recepteurs', 'applis'].indexOf(b.getAttribute('data-evs-groupe')) >= 0) { var retour = m.querySelector('.evs-cat-retour'); if (retour) retour.hidden = b === retour }\n"
				// Thème « Off » choisi : « Tout éteint » et la luminosité de la molette disparaissent, un autre thème les rend
				. "  if (b.getAttribute('data-evs-groupe') === 'theme_molette') {\n"
				. "    var off = b.hasAttribute('data-evs-molette-off')\n"
				. "    m.querySelectorAll('[data-evs-cache-off]').forEach(function (x) { x.hidden = off })\n"
				. "  }\n"
				. "})\n";
		}
		if ($script !== '') {
			// Le chargeur remplit d'abord les styles de la fenêtre
			$html .= '<script>' . self::chargeurCommun('fenetres') . '(function () {' . "\n" . "var m = document.getElementById('" . $uid . "')\n" . "if (!m) return\n" . $script . '})()</script>';
		}
		return $html;
	}

	/**
	 * Script de la navigation Internet Radio, exécuté dans la fenêtre Radios (variable m : la fenêtre).
	 * Les stations arrivent en HTML par l'ajax du plugin ; le dernier choix (liste, pays, style) est gardé dans le navigateur.
	 */
	public static function scriptRadios() {
		$t = array(
			'chargement' => __('Chargement…', __FILE__), 'erreur' => __('Lecture des stations impossible.', __FILE__),
			'aucune' => __('Aucune station.', __FILE__), 'stations' => __('stations', __FILE__), 'plus' => __('ou plus', __FILE__),
			'lancement' => __('Lancement impossible.', __FILE__), 'favoriErreur' => __('Favori non modifié.', __FILE__), 'fige' => self::texteLectureSeule(),
			'favoris' => __('Favoris du lecteur', __FILE__), 'locales' => __('Stations locales', __FILE__), 'top' => __('Les plus écoutées', __FILE__),
			'recentes' => __('Ajoutées récemment', __FILE__), 'tous' => __('Tous pays et styles : les plus écoutées', __FILE__),
			'recherche' => __('Recherche', __FILE__), 'populaires' => __('par popularité', __FILE__),
			// Flux à risque (compte, confirmation avant lecture)
			'risques' => __('flux à risque', __FILE__), 'masques' => __('flux à risque masqués', __FILE__),
			'risqueLecture' => __('Ce flux peut bloquer le lecteur.', __FILE__), 'risqueTitre' => __('Flux à risque', __FILE__), 'lireQuandMeme' => __('Lire quand même', __FILE__),
			'reessayer' => __('Réessayer', __FILE__), 'suite' => __('(suite en cours…)', __FILE__),
			// Radios à liste propre (Radio Paradise, Hotmix, BBC)
			'noteService' => __('Toucher une station la lance.', __FILE__), 'sur' => __('sur', __FILE__),
			// Laut.fm
			'noteLaut' => __('Toucher une station la lance. L\'étoile l\'ajoute ou la retire des favoris Laut.fm du lecteur. Genres et recherche viennent de laut.fm (accès Internet de Jeedom nécessaire).', __FILE__),
			'lautFavoris' => __('Favoris Laut.fm du lecteur', __FILE__), 'lautRecents' => __('Écoutées récemment', __FILE__), 'choisirGenre' => __('Choisissez un genre.', __FILE__),
		);
		return 'var T = ' . json_encode($t, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . "\n" . <<<'JS'
var rb = m.querySelector('.evs-rb')
if (rb) (function () {
  var eq = rb.getAttribute('data-evs-rb-eq')
  var liste = rb.querySelector('.evs-rb-liste'), info = rb.querySelector('.evs-rb-info'), plus = rb.querySelector('.evs-rb-plus')
  var selPays = rb.querySelector('[data-evs-rb-pays]'), selStyle = rb.querySelector('[data-evs-rb-style]'), champ = rb.querySelector('[data-evs-rb-texte]')
  var cle = 'eversoloRadios' + eq
  var etat = { mode: 'locales', pays: '', style: '', texte: '' }
  try { var garde = JSON.parse(localStorage.getItem(cle) || 'null'); if (garde && garde.mode) etat = garde } catch (e) {}
  etat.texte = ''
  // Service affiché : '' = Internet Radio, sinon étiquette d'une radio à liste propre ; choix gardé, s'il est toujours proposé
  var onglets = Array.prototype.slice.call(m.querySelectorAll('[data-evs-rb-service]')), note = rb.querySelector('.evs-rb-note'), noteRadio = note.textContent
  var ongletDe = function (tag) { return onglets.filter(function (o) { return o.getAttribute('data-evs-rb-service') === tag })[0] }
  if (typeof etat.service !== 'string' || !ongletDe(etat.service)) etat.service = rb.hasAttribute('data-evs-rb-internet') ? '' : onglets[0].getAttribute('data-evs-rb-service')
  // Laut.fm : liste affichée (favoris, genres, recents ou recherche) et dernier genre choisi
  if (['favoris', 'genres', 'recents'].indexOf(etat.laut) < 0) etat.laut = 'genres'
  if (typeof etat.genre !== 'string') etat.genre = ''
  var estLaut = function () { return etat.service === 'lautfm' }
  // Radio à liste propre : toute la liste arrive en une fois, la recherche la filtre sur place
  var listePropre = function () { return etat.service !== '' && !estLaut() }
  var garder = function () { try { localStorage.setItem(cle, JSON.stringify({ mode: etat.mode === 'recherche' ? 'locales' : etat.mode, pays: etat.pays, style: etat.style, service: etat.service, laut: etat.laut === 'recherche' ? 'genres' : etat.laut, genre: etat.genre })) } catch (e) {} }
  var contexte = {}, debut = 0, numero = 0
  // Stations affichées, flux à risque, chargement en cours, stations encore disponibles
  var affichees = 0, risques = 0, masques = false, enCours = false, encore = false
  // Appel ajax du plugin (POST), réponse { state, result } de Jeedom
  var appel = function (donnees, ok, ko) {
    var corps = new URLSearchParams(); corps.append('id', eq)
    for (var k in donnees) corps.append(k, donnees[k])
    fetch('plugins/eversolo/core/ajax/eversolo.ajax.php', { method: 'POST', credentials: 'same-origin', body: corps })
      .then(function (r) { return r.json() })
      .then(function (r) { if (r && r.state == 'ok') ok(r.result); else ko(r && r.result ? String(r.result) : '') })
      .catch(function () { ko('') })
  }
  // Boutons de liste et filtres affichés selon le mode
  var marquer = function () {
    rb.querySelectorAll('[data-evs-rb-mode]').forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-evs-rb-mode') === etat.mode ? 'true' : 'false') })
    rb.classList.toggle('evs-rb-filtrer', etat.mode === 'filtre')
    selPays.value = etat.pays; selStyle.value = etat.style
    // Onglet du service affiché ; sans listes, pays, style ni étoile pour une radio à liste propre
    onglets.forEach(function (o) { var actif = o.getAttribute('data-evs-rb-service') === etat.service; o.classList.toggle('evs-rb-on', actif); o.setAttribute('aria-pressed', actif ? 'true' : 'false') })
    rb.classList.toggle('evs-rb-service', listePropre()); rb.classList.toggle('evs-rb-laut', estLaut())
    rb.querySelectorAll('[data-evs-rb-laut]').forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-evs-rb-laut') === etat.laut ? 'true' : 'false') })
    note.textContent = estLaut() ? T.noteLaut : (listePropre() ? T.noteService : noteRadio)
    montrerGenres()
  }
  // Message d'erreur avec un bouton « Réessayer »
  var echec = function (msg, refaire) {
    info.textContent = (msg || T.erreur) + ' '
    var reprise = document.createElement('button'); reprise.type = 'button'; reprise.className = 'evs-rb-reessayer'; reprise.textContent = T.reessayer
    reprise.addEventListener('click', refaire); info.appendChild(reprise)
  }
  // Genres de Laut.fm : rangée de lettres (« 0-9 » pour le reste) puis genres de la lettre ; pendant une recherche, genres qui contiennent le texte
  var zoneGenres = rb.querySelector('.evs-rb-genres'), genres = null, lettre = ''
  var plat = function (t) { t = String(t || '').toLowerCase(); return t.normalize ? t.normalize('NFD').replace(/[\u0300-\u036f]/g, '') : t }
  var lettreDe = function (t) { var c = plat(t).trim().charAt(0).toUpperCase(); return /[A-Z]/.test(c) ? c : '0-9' }
  var rangeeGenres = function (classe, noms, actif, choisir) {
    var rang = document.createElement('div'); rang.className = 'evs-rb-puces ' + classe
    noms.forEach(function (nom) {
      var b = document.createElement('button'); b.type = 'button'; b.className = 'evs-rb-pc'; b.setAttribute('data-role', 'none'); b.setAttribute('aria-pressed', nom === actif ? 'true' : 'false'); b.textContent = nom
      b.addEventListener('click', function (e) { e.stopPropagation(); choisir(nom) }); rang.appendChild(b)
    })
    zoneGenres.appendChild(rang)
  }
  var montrerGenres = function () {
    var cherche = etat.laut === 'recherche', noms = genres || []
    zoneGenres.innerHTML = ''
    if (cherche) { var v = plat(etat.texte); noms = noms.filter(function (g) { return plat(g).indexOf(v) >= 0 }).slice(0, 12) }
    zoneGenres.hidden = !estLaut() || (etat.laut !== 'genres' && !cherche) || !noms.length
    if (zoneGenres.hidden) return
    if (!cherche) {
      var lettres = noms.map(lettreDe).filter(function (l, i, t) { return t.indexOf(l) === i }).sort(function (a, b) { return a === '0-9' ? 1 : (b === '0-9' ? -1 : (a < b ? -1 : 1)) })
      if (lettres.indexOf(lettre) < 0) lettre = noms.indexOf(etat.genre) >= 0 ? lettreDe(etat.genre) : lettres[0]
      rangeeGenres('evs-rb-lettres', lettres, lettre, function (l) { lettre = l; montrerGenres() })
      noms = noms.filter(function (g) { return lettreDe(g) === lettre })
    }
    rangeeGenres('evs-rb-noms', noms, cherche ? '' : etat.genre, function (g) { etat.laut = 'genres'; etat.genre = g; lettre = lettreDe(g); champ.value = ''; marquer(); charger(false) })
  }
  // Charge une page de stations Laut.fm (genre choisi, recherche, favoris ou récentes du lecteur) ; suite : ajoute à la liste
  var chargerLaut = function (suite) {
    var n = ++numero, cherche = etat.laut === 'recherche'
    if (!suite) { debut = 0; liste.innerHTML = ''; garder() }
    plus.hidden = true; info.textContent = T.chargement
    if (!genres && (cherche || etat.laut === 'genres')) {
      appel({ action: 'radiosLautGenres' }, function (r) { genres = r || []; montrerGenres(); if (n === numero && !cherche) chargerLaut(false) },
        function (msg) { if (n === numero && !cherche) echec(msg, function () { chargerLaut(false) }) })
      if (!cherche) return
    }
    if (etat.laut === 'genres' && !etat.genre) { info.textContent = T.choisirGenre; return }
    appel({ action: 'radiosLautListe', mode: etat.laut === 'genres' ? 'genre' : etat.laut, texte: cherche ? etat.texte : (etat.laut === 'genres' ? etat.genre : ''), debut: debut }, function (r) {
      if (n !== numero) return
      var lot = document.createElement('div'); lot.innerHTML = r.html || ''
      var vus = Array.prototype.map.call(liste.querySelectorAll('[data-evs-rb-id]'), function (x) { return x.getAttribute('data-evs-rb-id') })
      lot.querySelectorAll('[data-evs-rb-id]').forEach(function (l) { if (vus.indexOf(l.getAttribute('data-evs-rb-id')) < 0) liste.appendChild(l) })
      debut = r.debutSuivant; plus.hidden = !r.suite
      var nombre = liste.querySelectorAll('[data-evs-rb-id]').length
      info.textContent = (cherche ? T.recherche + ' « ' + etat.texte + ' »' : (etat.laut === 'genres' ? etat.genre : (etat.laut === 'favoris' ? T.lautFavoris : T.lautRecents)))
        + ' : ' + (nombre ? nombre + (r.total > nombre ? ' ' + T.sur + ' ' + r.total : '') + ' ' + T.stations + (r.suite && r.total < 0 ? ' ' + T.plus : '') : T.aucune)
    }, function (msg) { if (n === numero) echec(msg, function () { chargerLaut(suite) }) })
  }
  var titre = function () {
    if (etat.mode === 'recherche') return T.recherche + ' « ' + etat.texte + ' »'
    if (etat.mode !== 'filtre') return T[etat.mode] || ''
    if (!etat.pays && !etat.style) return T.tous
    return [selPays.value ? selPays.options[selPays.selectedIndex].text.replace(/\s*\(\d+\)$/, '') : '', selStyle.value ? selStyle.options[selStyle.selectedIndex].text : ''].filter(Boolean).join(' · ')
  }
  // Ligne d'info : titre, nombre de stations affichées, suite en cours de chargement, flux à risque
  var majInfo = function () {
    if (!affichees) { info.textContent = enCours ? T.chargement : titre() + ' : ' + T.aucune; if (enCours || risques === 0) return }
    else info.textContent = titre() + ' : ' + affichees + ' ' + T.stations + (enCours ? ' ' + T.suite : (encore ? ' ' + T.plus : '')) + (etat.mode === 'filtre' || etat.mode === 'top' ? ', ' + T.populaires : '')
    // Flux à risque grisés (ou masqués par l'option de l'équipement) signalés en fin de ligne
    if (risques > 0) {
      var alerte = document.createElement('span'); alerte.className = 'evs-rb-info-risque'
      alerte.textContent = '⚠ ' + risques + ' ' + (masques ? T.masques : T.risques)
      info.appendChild(alerte)
    }
  }
  // Charge un lot de stations ; suite : ajoute à la liste. premier lot de 12 (affichage rapide), puis lots
  // de 24 en arrière-plan jusqu'à 60 stations ; filtre pays + style : pages du pays enchaînées jusqu'à la fin
  var PREMIER = 12, LOT = 24, AUTO = 60
  // Filtre sur place la liste d'une radio à liste propre (déjà complète) avec le texte du champ de recherche
  var filtrerService = function () {
    var v = champ.value.trim().toLowerCase(), vues = 0, lignes = liste.querySelectorAll('[data-evs-rb-id]')
    lignes.forEach(function (l) { l.hidden = v !== '' && l.title.toLowerCase().indexOf(v) < 0; if (!l.hidden) vues++ })
    var nom = ongletDe(etat.service).title
    info.textContent = nom + ' : ' + (lignes.length ? vues + (vues < lignes.length ? ' ' + T.sur + ' ' + lignes.length : '') + ' ' + T.stations : T.aucune)
  }
  // Charge en une fois les stations d'une radio à liste propre
  var chargerService = function () {
    var n = ++numero
    garder(); liste.innerHTML = ''; plus.hidden = true; info.textContent = T.chargement
    appel({ action: 'radiosServiceListe', service: etat.service }, function (r) {
      if (n !== numero) return
      liste.innerHTML = r.html || ''; filtrerService()
    }, function (msg) {
      if (n === numero) echec(msg, chargerService)
    })
  }
  var charger = function (suite) {
    if (estLaut()) { chargerLaut(suite); return }
    if (listePropre()) { chargerService(); return }
    var n = ++numero
    if (!suite) {
      debut = 0; affichees = 0; risques = 0; masques = false; encore = false; liste.innerHTML = ''
      garder()
    }
    var nombre = !suite ? PREMIER : (affichees >= AUTO ? 60 : LOT)
    enCours = true; plus.hidden = true; majInfo()
    appel({ action: 'radiosListe', mode: etat.mode, pays: etat.pays, style: etat.style, texte: etat.texte, debut: debut, nombre: nombre }, function (r) {
      if (n !== numero) return
      contexte = r.contexte || {}
      // Une station déjà affichée n'est jamais ajoutée une seconde fois (réponse en double du lecteur)
      var lot = document.createElement('div'); lot.innerHTML = r.html || ''
      lot.querySelectorAll('[data-evs-rb-id]').forEach(function (ligne) {
        var id = ligne.getAttribute('data-evs-rb-id'), vu = false
        liste.querySelectorAll('[data-evs-rb-id]').forEach(function (x) { if (x.getAttribute('data-evs-rb-id') === id) vu = true })
        if (vu) { risques -= ligne.hasAttribute('data-evs-rb-risque') ? 1 : 0 } else liste.appendChild(ligne)
      })
      affichees = liste.querySelectorAll('[data-evs-rb-id]').length
      debut = r.debutSuivant || affichees
      risques += r.risques || 0; masques = !!r.masques; encore = !!r.suite
      // Suite en arrière-plan : tant que la liste n'a pas 60 stations, ou jusqu'à la fin du filtre pays + style
      if (encore && (r.filtre || affichees < AUTO)) {
        majInfo()
        setTimeout(function () { if (n === numero) charger(true) }, 50)
        return
      }
      enCours = false; plus.hidden = !encore; majInfo()
    }, function (msg) {
      if (n !== numero) return
      enCours = false
      // Annuaire lent ou injoignable : message et bouton « Réessayer » (le même lot) ; les stations déjà reçues restent
      echec(msg, function () { charger(affichees > 0) })
    })
  }
  rb.querySelectorAll('[data-evs-rb-mode]').forEach(function (b) {
    b.addEventListener('click', function () { etat.mode = b.getAttribute('data-evs-rb-mode'); champ.value = ''; marquer(); charger(false) })
  })
  rb.querySelectorAll('[data-evs-rb-laut]').forEach(function (b) {
    b.addEventListener('click', function () { etat.laut = b.getAttribute('data-evs-rb-laut'); champ.value = ''; marquer(); charger(false) })
  })
  onglets.forEach(function (o) {
    o.addEventListener('click', function (e) {
      e.stopPropagation()
      etat.service = o.getAttribute('data-evs-rb-service'); champ.value = ''
      if (etat.mode === 'recherche') etat.mode = 'locales'
      if (etat.laut === 'recherche') etat.laut = 'genres'
      marquer(); charger(false)
    })
  })
  selPays.addEventListener('change', function () { etat.mode = 'filtre'; etat.pays = selPays.value; marquer(); charger(false) })
  selStyle.addEventListener('change', function () { etat.mode = 'filtre'; etat.style = selStyle.value; marquer(); charger(false) })
  // Recherche : à la validation, ou après une pause de frappe (3 lettres au moins)
  var minuterie = null
  var chercher = function () {
    var v = champ.value.trim()
    if (listePropre() || v.length < 3) return
    if (estLaut()) etat.laut = 'recherche'; else etat.mode = 'recherche'
    etat.texte = v; marquer(); charger(false)
  }
  champ.addEventListener('input', function () { clearTimeout(minuterie); if (listePropre()) filtrerService(); else minuterie = setTimeout(chercher, 700) })
  champ.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); clearTimeout(minuterie); chercher() } })
  plus.addEventListener('click', function () { charger(true) })
  // Confirmation avant de lire un flux à risque (« Lire quand même » / « Annuler ») ; question du plugin
  var confirmer = function (lire) {
    window.eversoloDemander({ dans: m, titre: T.risqueTitre, texte: T.risqueLecture, ok: T.lireQuandMeme, icone: 'fas fa-play' }).then(function (oui) { if (oui) lire() })
  }
  // Étoile : favori du lecteur ; station : lecture (le lecteur répond lentement, roue d'attente sur la ligne)
  var agir = function (e) {
    var etoile = e.target.closest('[data-evs-rb-fav]')
    var ligne = e.target.closest('[data-evs-rb-id]')
    if (!ligne || !liste.contains(ligne)) return
    e.preventDefault(); e.stopPropagation()
    // Icône d'alerte : affiche ou cache son explication (appui sur mobile), sans lancer la station
    var alerte = e.target.closest('[data-evs-rb-alerte]')
    if (alerte) { alerte.classList.toggle('evs-ouverte'); return }
    var id = ligne.getAttribute('data-evs-rb-id')
    if (etoile) {
      if (m.classList.contains('evs-listes-figees')) { info.textContent = T.fige; return }
      var favori = etoile.getAttribute('data-evs-rb-fav') !== '1'
      appel({ action: estLaut() ? 'radiosLautFavori' : 'radiosFavori', station: id, favori: favori ? 1 : 0 }, function (r) {
        if (estLaut()) favori = !!r // l'appel du lecteur bascule : il donne le nouvel état
        etoile.setAttribute('data-evs-rb-fav', favori ? '1' : '0'); etoile.setAttribute('aria-pressed', favori ? 'true' : 'false'); etoile.textContent = favori ? '★' : '☆'
        if (!favori && (estLaut() ? etat.laut : etat.mode) === 'favoris') ligne.remove()
      }, function (msg) { info.textContent = msg || T.favoriErreur })
      return
    }
    if (ligne.classList.contains('evs-attente')) return
    if (ligne.getAttribute('data-evs-rb-risque') === '1' && !e.evsConfirme) {
      confirmer(function () { agir({ target: ligne, evsConfirme: true, preventDefault: function () {}, stopPropagation: function () {} }) })
      return
    }
    ligne.classList.add('evs-attente')
    appel(estLaut() ? { action: 'radiosLautJouer', station: id } : listePropre() ? { action: 'radiosServiceJouer', service: etat.service, station: id } : { action: 'radiosJouer', station: id, type: contexte.type || 0, index: ligne.getAttribute('data-evs-rb-index'), requete: contexte.requete || '', recherche: contexte.recherche ? 1 : 0 }, function () {
      ligne.classList.remove('evs-attente')
      liste.querySelectorAll('.evs-rb-actif').forEach(function (x) { x.classList.remove('evs-rb-actif') })
      ligne.classList.add('evs-rb-actif')
    }, function (msg) { ligne.classList.remove('evs-attente'); info.textContent = msg || T.lancement })
  }
  liste.addEventListener('click', agir)
  liste.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') agir(e) })
  marquer(); charger(false)
})()

JS;
	}

	/** Script de la fenêtre SoundCloud, exécuté dans la fenêtre (variable m) : recherche sur Entrée, filtres, lien collé et lecture */
	public static function scriptSoundcloud() {
		$t = array(
			'recherche' => __('Recherche…', __FILE__), 'erreur' => __('Recherche impossible.', __FILE__), 'reessayer' => __('Réessayer', __FILE__), 'aucun' => __('aucun résultat', __FILE__),
			'resultats' => __('résultats', __FILE__), 'un' => __('1 résultat', __FILE__), 'reconnu' => __('Lien reconnu', __FILE__), 'entree' => __('Touche Entrée pour chercher.', __FILE__),
			'lancement' => __('Lancement impossible.', __FILE__), 'lance' => __('Lecture lancée sur le lecteur.', __FILE__), 'envoi' => __('Envoi au lecteur…', __FILE__),
		);
		return 'var T = ' . json_encode($t, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . "\n" . <<<'JS'
var sc = m.querySelector('.evs-sc')
if (sc) (function () {
  var champ = sc.querySelector('[data-evs-sc-texte]'), info = sc.querySelector('.evs-sc-etat'), trouves = sc.querySelector('.evs-sc-trouves'), derniers = sc.querySelector('.evs-sc-derniers')
  var filtres = sc.querySelectorAll('[data-evs-sc-filtre]'), cle = sc.getAttribute('data-evs-sc-cle') === '1', genre = '', cherche = '', numero = 0, minuterie = null
  // Appel ajax du plugin (POST), réponse { state, result } de Jeedom
  var appel = function (donnees, ok, ko) {
    var corps = new URLSearchParams(); corps.append('id', sc.getAttribute('data-evs-rb-eq'))
    for (var k in donnees) corps.append(k, donnees[k])
    fetch('plugins/eversolo/core/ajax/eversolo.ajax.php', { method: 'POST', credentials: 'same-origin', body: corps })
      .then(function (r) { return r.json() })
      .then(function (r) { if (r && r.state == 'ok') ok(r.result); else ko(r && r.result ? String(r.result) : '') })
      .catch(function () { ko('') })
  }
  var estLien = function (texte) { return /soundcloud\.com\//i.test(texte) }
  // Derniers lancés : montrés tant qu'aucune recherche n'est affichée
  var montrerDerniers = function () { derniers.hidden = trouves.children.length > 0 || !derniers.querySelector('.evs-rb-st') }
  var vider = function () { numero++; cherche = ''; trouves.innerHTML = ''; info.textContent = ''; montrerDerniers() }
  // Une recherche compte dans le quota de la clé : elle ne part que sur Entrée, un filtre ou un lien collé
  var chercher = function () {
    var texte = champ.value.trim(), n
    if (texte.length < 2) { vider(); return }
    cherche = texte; n = ++numero; trouves.innerHTML = ''; derniers.hidden = true; info.textContent = T.recherche
    appel({ action: 'soundcloudChercher', texte: texte, genre: genre }, function (r) {
      if (n !== numero) return
      trouves.innerHTML = r.html || ''
      info.textContent = estLien(texte) ? T.reconnu : '« ' + texte + ' » : ' + (r.total ? (r.total > 1 ? r.total + ' ' + T.resultats : T.un) : T.aucun)
    }, function (msg) {
      if (n !== numero) return
      cherche = ''; info.textContent = (msg || T.erreur) + ' '
      var b = document.createElement('button'); b.type = 'button'; b.className = 'evs-rb-reessayer'; b.textContent = T.reessayer
      b.addEventListener('click', chercher); info.appendChild(b)
    })
  }
  champ.addEventListener('input', function () {
    var texte = champ.value.trim()
    clearTimeout(minuterie)
    if (texte === '') vider()
    else if (estLien(texte)) minuterie = setTimeout(chercher, 400)
    else if (cle && texte !== cherche) info.textContent = T.entree
  })
  champ.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); clearTimeout(minuterie); champ.blur(); chercher() } })
  filtres.forEach(function (b) {
    b.addEventListener('click', function () {
      genre = b.getAttribute('data-evs-sc-filtre')
      filtres.forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false') })
      if (cherche && !estLien(cherche)) { champ.value = cherche; chercher() }
    })
  })
  var retirerRefus = function () { sc.querySelectorAll('.evs-am-refus').forEach(function (x) { x.remove() }) }
  var eteindre = function () { sc.querySelectorAll('.evs-rb-actif').forEach(function (x) { x.classList.remove('evs-rb-actif') }) }
  // Lecture d'une ligne par sa clé ; lancée, elle passe en tête des derniers lancés
  var agir = function (e) {
    var ligne = e.target.closest('.evs-rb-st')
    if (!ligne || !sc.contains(ligne) || sc.querySelector('.evs-attente')) return
    e.preventDefault(); e.stopPropagation(); retirerRefus()
    ligne.classList.add('evs-attente'); info.textContent = T.envoi
    appel({ action: 'lienJouer', cle: ligne.getAttribute('data-evs-ln-cle') }, function () {
      ligne.classList.remove('evs-attente'); eteindre(); ligne.classList.add('evs-rb-actif'); info.textContent = T.lance
      var liste = derniers.querySelector('.evs-rb-liste'), copie = derniers.contains(ligne) ? ligne : ligne.cloneNode(true)
      liste.querySelectorAll('.evs-rb-st').forEach(function (x) { if (x !== copie && x.getAttribute('data-evs-ln-cle') === copie.getAttribute('data-evs-ln-cle')) x.remove() })
      liste.insertBefore(copie, liste.firstChild)
    }, function (msg) {
      var p = document.createElement('p'); p.className = 'evs-am-avis evs-am-refus'; p.setAttribute('role', 'alert'); p.textContent = msg || T.lancement
      ligne.classList.remove('evs-attente'); info.textContent = ''; ligne.insertAdjacentElement('afterend', p)
    })
  }
  sc.addEventListener('click', agir)
  sc.addEventListener('keydown', function (e) { if ((e.key === 'Enter' || e.key === ' ') && e.target.closest('.evs-rb-st')) agir(e) })
})()

JS;
	}

	/** Script des fenêtres Apple Music et Qobuz, exécuté dans la fenêtre (variable m) : recherche, album, lecture et ajout à une playlist de l'appareil ; @param string $nom nom du service */
	public static function scriptCatalogue($nom, $rechercheAlbum = false) {
		$t = array(
			'chargement' => __('Chargement…', __FILE__), 'erreur' => __('Recherche impossible.', __FILE__), 'reessayer' => __('Réessayer', __FILE__),
			'rechercher' => sprintf(__('Tapez au moins 2 lettres pour chercher dans %s.', __FILE__), $nom), 'envoi' => $rechercheAlbum ? sprintf(__('Recherche de l\'album sur %s, puis envoi au lecteur…', __FILE__), $nom) : __('Envoi au lecteur…', __FILE__), 'aucun' => __('aucun résultat', __FILE__), 'resultats' => __('résultats', __FILE__),
			'un' => __('1 résultat', __FILE__), 'albumsDe' => __('Albums de', __FILE__), 'lire' => __('Lire l\'album', __FILE__), 'lancement' => __('Lancement impossible.', __FILE__), 'lance' => __('Lecture lancée sur le lecteur.', __FILE__),
			'entree' => __('Touche Entrée pour chercher.', __FILE__), 'envoiListe' => __('Envoi au lecteur…', __FILE__), 'playlists' => __('playlists', __FILE__), 'unePlaylist' => __('1 playlist', __FILE__), 'aucunePlaylist' => __('aucune playlist', __FILE__),
			'rechercherListe' => sprintf(__('Tapez au moins 2 lettres pour chercher une playlist %s.', __FILE__), $nom),
		);
		return 'var T = ' . json_encode($t, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . "\n" . <<<'JS'
var am = m.querySelector('.evs-am')
if (am) (function () {
  // Début du nom des actions ajax (appleListe, catalogueListe…) et service de la fenêtre
  var eq = am.getAttribute('data-evs-rb-eq'), service = am.getAttribute('data-evs-am-service'), cle = am.getAttribute('data-evs-am-cle'), etatHaut = am.querySelector('.evs-dt-etat')
  var vues = { liste: am.querySelector('.evs-pc-vue-liste'), fiche: am.querySelector('.evs-pc-vue-fiche'), ajout: am.querySelector('.evs-am-vue-ajout') }
  var dans = function (vue, classe) { return vues[vue].querySelector(classe) }
  var champ = dans('liste', '[data-evs-am-texte]'), plus = dans('liste', '.evs-rb-plus'), entete = dans('fiche', '.evs-pc-entete')
  var memoire = 'eversolo_' + (service === 'apple' ? service : cle) + eq, numero = 0, debut = 0, album = 0
  // Playlists : note propre ; web : une recherche dépense le quota Tavily, elle attend donc la touche Entrée ; sansCle : avis montré à la place de la recherche
  var note = dans('liste', '.evs-rb-note'), noteCatalogue = note.textContent, web = am.hasAttribute('data-evs-am-web'), sansCle = dans('liste', '[data-evs-am-sans-cle]')
  // Mode de recherche (albums, artistes, titres, playlists), ou albums d'un artiste (artiste : identifiant et nom)
  var etat = { mode: 'albums', artiste: 0, nom: '' }
  try { var garde = localStorage.getItem(memoire); if (garde && dans('liste', '[data-evs-am-mode="' + garde + '"]')) etat.mode = garde } catch (e) {}
  var enPlaylists = function () { return etat.mode === 'playlists' && !etat.artiste }
  // Appel ajax du plugin (POST), réponse { state, result } de Jeedom
  var appel = function (donnees, ok, ko) {
    var corps = new URLSearchParams(); corps.append('id', eq); if (service !== 'apple' || donnees.playlist) corps.append('service', cle)
    for (var k in donnees) corps.append(k, donnees[k])
    fetch('plugins/eversolo/core/ajax/eversolo.ajax.php', { method: 'POST', credentials: 'same-origin', body: corps })
      .then(function (r) { return r.json() })
      .then(function (r) { if (r && r.state == 'ok') ok(r.result); else ko(r && r.result ? String(r.result) : '') })
      .catch(function () { ko('') })
  }
  var montrer = function (vue) { for (var v in vues) vues[v].hidden = v !== vue; etatHaut.textContent = '' }
  // Message d'erreur avec un bouton « Réessayer »
  var echec = function (zone, msg, refaire) {
    zone.textContent = (msg || T.erreur) + ' '
    var b = document.createElement('button'); b.type = 'button'; b.className = 'evs-rb-reessayer'; b.textContent = T.reessayer
    b.addEventListener('click', refaire); zone.appendChild(b)
  }
  var marquer = function () {
    vues.liste.querySelectorAll('[data-evs-am-mode]').forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-evs-am-mode') === (etat.artiste ? 'albums' : etat.mode) ? 'true' : 'false') })
    note.textContent = enPlaylists() ? am.getAttribute('data-evs-am-note') : noteCatalogue
    if (sansCle) vues.liste.querySelectorAll('.evs-am-avis:not(.evs-am-refus)').forEach(function (a) { a.hidden = (a === sansCle) !== enPlaylists() })
  }
  // Charge un lot de résultats ; suite : ajoute à la liste, sinon repart du début
  var charger = function (suite) {
    var n = ++numero, info = dans('liste', '.evs-rb-info'), liste = dans('liste', '.evs-rb-liste'), texte = champ.value.trim()
    plus.hidden = true; marquer()
    if (!suite) { liste.innerHTML = ''; debut = 0 }
    if (enPlaylists() && sansCle) { info.textContent = ''; return }
    if (!etat.artiste && texte.length < 2) { info.textContent = enPlaylists() ? T.rechercherListe : T.rechercher; return }
    if (!suite) info.textContent = T.chargement
    appel({ action: service + 'Liste', mode: etat.mode, texte: texte, artiste: etat.artiste, debut: debut }, function (r) {
      if (n !== numero) return
      liste.insertAdjacentHTML('beforeend', r.html || '')
      debut = r.debutSuivant; plus.hidden = !r.suite
      var mots = enPlaylists() ? [T.aucunePlaylist, T.unePlaylist, T.playlists] : [T.aucun, T.un, T.resultats]
      info.textContent = (etat.artiste ? T.albumsDe + ' ' + etat.nom : '« ' + texte + ' »') + ' : ' + (r.total > 1 ? r.total + ' ' + mots[2] : mots[r.total ? 1 : 0])
    }, function (msg) { if (n === numero) echec(info, msg, function () { charger(suite) }) })
  }
  vues.liste.querySelectorAll('[data-evs-am-mode]').forEach(function (b) {
    b.addEventListener('click', function () {
      etat.mode = b.getAttribute('data-evs-am-mode'); etat.artiste = 0
      try { localStorage.setItem(memoire, etat.mode) } catch (e) {}
      charger(false)
    })
  })
  var minuterie = null
  var chercher = function () { etat.artiste = 0; charger(false) }
  champ.addEventListener('input', function () {
    clearTimeout(minuterie)
    if (enPlaylists() && web && champ.value.trim().length > 1) { if (!sansCle) dans('liste', '.evs-rb-info').textContent = T.entree; return }
    minuterie = setTimeout(chercher, 700)
  })
  champ.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); clearTimeout(minuterie); chercher() } })
  plus.addEventListener('click', function () { charger(true) })
  // Lecture d'un album à partir d'un titre (0 : le premier) ; ligne : roue d'attente puis surlignage du titre
  var lire = function (idAlbum, idTitre, ligne, info) { lancer({ action: service + 'Jouer', album: idAlbum, titre: idTitre }, T.envoi, ligne, info) }
  // Envoi d'une lecture (album, titre ou playlist) ; envoi : texte montré en attendant
  var lancer = function (donnees, envoi, ligne, info) {
    if (am.querySelector('.evs-attente')) return
    am.querySelectorAll('.evs-am-refus').forEach(function (x) { x.remove() })
    ligne.classList.add('evs-attente'); info.textContent = envoi
    appel(donnees, function () {
      ligne.classList.remove('evs-attente')
      am.querySelectorAll('.evs-rb-actif').forEach(function (x) { x.classList.remove('evs-rb-actif') })
      var active = ligne.classList.contains('evs-rb-st') ? ligne : dans('fiche', '[data-evs-am-titre]')
      if (active) active.classList.add('evs-rb-actif')
      info.textContent = T.lance
    }, function (msg) {
      // Refus écrit sous la ligne touchée : le haut de la liste peut être hors de vue
      var p = document.createElement('p'); p.className = 'evs-am-avis evs-am-refus'; p.setAttribute('role', 'alert'); p.textContent = msg || T.lancement
      ligne.classList.remove('evs-attente'); info.textContent = ''
      if (ligne.classList.contains('evs-rb-st')) ligne.insertAdjacentElement('afterend', p); else entete.insertAdjacentElement('afterend', p)
    })
  }
  // Album : en-tête (pochette, titre, « Lire l'album »), puis ses titres
  var ouvrirAlbum = function (id) {
    var info = dans('fiche', '.evs-rb-info'), liste = dans('fiche', '.evs-rb-liste')
    vues.fiche.querySelectorAll('.evs-am-refus').forEach(function (x) { x.remove() })
    album = id; entete.textContent = ''; liste.innerHTML = ''; info.textContent = T.chargement; montrer('fiche')
    appel({ action: service + 'Album', album: id }, function (r) {
      if (id !== album) return
      var tx = document.createElement('div'); tx.className = 'evs-pc-fiche-tx'
      if (r.image) { var img = document.createElement('img'); img.className = 'evs-pc-couv'; img.alt = ''; img.src = r.image; img.onerror = function () { img.remove() }; entete.appendChild(img) }
      var t = document.createElement('div'); t.className = 'evs-pc-fiche-titre'; t.textContent = r.titre
      var d = document.createElement('div'); d.className = 'evs-rb-dt'; d.textContent = r.detail
      var b = document.createElement('button'); b.type = 'button'; b.className = 'evs-rb-pc'; b.textContent = '▶ ' + T.lire; b.setAttribute('aria-pressed', 'true')
      b.addEventListener('click', function () { lire(id, 0, b, info) })
      tx.appendChild(t); tx.appendChild(d); tx.appendChild(b); entete.appendChild(tx)
      liste.innerHTML = r.html || ''; info.textContent = ''
    }, function (msg) { if (id === album) echec(info, msg, function () { ouvrirAlbum(id) }) })
  }
  dans('fiche', '.evs-pc-retour').addEventListener('click', function () { album = 0; montrer('liste') })
  // Ajout d'un titre à une playlist : la vue remplace la liste ou l'album, puis lui rend la place
  var ajouter = function (ligne) { var avant = vues.fiche.hidden ? 'liste' : 'fiche'; montrer('ajout'); ouvrirAjout(service === 'apple' ? 'applemusic' : cle, ligne, function () { montrer(avant) }) }
  // Lignes de la liste et de l'album : artiste, album ou titre ; « ▶ » et « + » à droite (cœur et choix d'une playlist : scriptTitres)
  var agir = function (e) {
    var ligne = e.target.closest('.evs-rb-st')
    if (!ligne || !am.contains(ligne) || vues.ajout.contains(ligne)) return
    e.preventDefault(); e.stopPropagation()
    var info = ligne.closest('.evs-rb-liste').parentNode.querySelector('.evs-rb-info')
    if (ligne.hasAttribute('data-evs-am-artiste')) {
      etat.artiste = ligne.getAttribute('data-evs-am-artiste'); etat.nom = ligne.title; charger(false)
    } else if (ligne.hasAttribute('data-evs-am-playlist')) {
      lancer({ action: 'playlistJouer', playlist: ligne.getAttribute('data-evs-am-playlist') }, T.envoiListe, ligne, info)
    } else if (ligne.hasAttribute('data-evs-am-album')) {
      if (e.target.closest('[data-evs-am-lire]')) lire(ligne.getAttribute('data-evs-am-album'), 0, ligne, info)
      else ouvrirAlbum(ligne.getAttribute('data-evs-am-album'))
    } else if (ligne.hasAttribute('data-evs-am-titre')) {
      if (e.target.closest('[data-evs-am-ajout]')) ajouter(ligne)
      else lire(ligne.getAttribute('data-evs-am-de'), ligne.getAttribute('data-evs-am-titre'), ligne, info)
    }
  }
  am.addEventListener('click', agir)
  am.addEventListener('keydown', function (e) { if ((e.key === 'Enter' || e.key === ' ') && e.target.closest('.evs-rb-st')) agir(e) })
  charger(false)
})()

JS;
	}

	/**
	 * Script de la fenêtre Podcasts, exécuté dans la fenêtre (variable m : la fenêtre). Les listes arrivent en HTML
	 * par l'ajax du plugin ; langue et catégorie sont complétées en arrière-plan (4 podcasts par appel) puis filtrent la liste.
	 */
	public static function scriptPodcasts() {
		$t = array(
			'chargement' => __('Chargement…', __FILE__), 'erreur' => __('Lecture des podcasts impossible.', __FILE__), 'aucun' => __('Aucun podcast.', __FILE__),
			'podcasts' => __('podcasts', __FILE__), 'top' => __('Top du pays du lecteur', __FILE__), 'recherche' => __('Recherche', __FILE__),
			'abonnements' => __('Abonnements', __FILE__), 'recents' => __('Récents', __FILE__), 'historique' => __('Historique', __FILE__),
			'rechercher' => __('Tapez au moins 2 lettres pour chercher un podcast.', __FILE__), 'reessayer' => __('Réessayer', __FILE__),
			'analyse' => __('langue lue en arrière-plan', __FILE__), 'sur' => __('sur', __FILE__), 'masques' => __('masqués par le filtre', __FILE__),
			'abonne' => __('Abonné', __FILE__), 'sabonner' => __('S\'abonner', __FILE__), 'episodes' => __('épisodes', __FILE__),
			'lancement' => __('Lancement impossible.', __FILE__), 'abonnementErreur' => __('Abonnement non modifié.', __FILE__), 'miniature' => self::urlImage(self::MINIATURE_PODCAST), 'fige' => self::texteLectureSeule(),
			'emissions' => __('émissions', __FILE__), 'choisirCategorie' => __('Choisissez une catégorie de Spreaker.', __FILE__), 'chercherEmission' => __('Rechercher une émission', __FILE__),
			'noteSpreaker' => __('Toucher une émission ouvre ses épisodes. L\'étoile l\'ajoute ou la retire de vos abonnements sur le lecteur.', __FILE__),
			'vide' => __('Rien à afficher pour le moment.', __FILE__), 'langueIncon' => __('en attente de la langue', __FILE__),
		);
		return 'var T = ' . json_encode($t, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . "\n" . <<<'JS'
var pc = m.querySelector('.evs-pc')
if (pc) (function () {
  var eq = pc.getAttribute('data-evs-rb-eq')
  var vueListe = pc.querySelector('.evs-pc-vue-liste'), vueFiche = pc.querySelector('.evs-pc-vue-fiche')
  var liste = vueListe.querySelector('.evs-rb-liste'), info = vueListe.querySelector('.evs-rb-info'), plusListe = vueListe.querySelector('[data-evs-pc-plus]')
  var selMoteur = vueListe.querySelector('[data-evs-pc-moteur]'), selLangue = vueListe.querySelector('[data-evs-pc-langue]'), selGenre = vueListe.querySelector('[data-evs-pc-genre]'), champ = vueListe.querySelector('[data-evs-pc-texte]')
  var entete = vueFiche.querySelector('.evs-pc-entete'), infoFiche = vueFiche.querySelector('.evs-rb-info'), episodes = vueFiche.querySelector('.evs-pc-episodes'), plus = vueFiche.querySelector('.evs-rb-plus')
  var memoire = 'eversoloPodcasts' + eq
  var etat = { mode: 'top', langue: '' }
  var simple = pc.hasAttribute('data-evs-pc-simple')
  try { var garde = JSON.parse(localStorage.getItem(memoire) || 'null'); if (garde && garde.mode && garde.mode !== 'recherche') etat = garde } catch (e) {}
  if (simple) etat.langue = ''
  // Service affiché : '' = podcasts du lecteur, 'spreaker' = émissions de Spreaker ; choix gardé, s'il est toujours proposé
  var onglets = Array.prototype.slice.call(m.querySelectorAll('[data-evs-pc-service]')), zoneCategories = vueListe.querySelector('.evs-pc-categories'), note = vueListe.querySelector('.evs-rb-note')
  var textes = { champ: champ.placeholder, note: note.textContent }, categorie = { id: 0, nom: '' }
  // Spreaker en cours de lecture, ou seul service affiché : la fenêtre s'ouvre sur lui
  if (onglets.some(function (o) { return o.hasAttribute('data-evs-pc-joue') }) || (onglets.length && !onglets.some(function (o) { return o.getAttribute('data-evs-pc-service') === '' }))) etat.service = 'spreaker'
  if (etat.service !== 'spreaker' || !onglets.length) etat.service = ''
  var spreaker = function () { return etat.service === 'spreaker' }
  // Listes d'un service : la première est celle de repli quand la liste gardée n'existe pas pour lui
  var modeValide = function () { var ms = spreaker() ? ['categories', 'recherche', 'historique'] : ['top', 'recherche', 'abonnements', 'recents', 'historique']; if (ms.indexOf(etat.mode) < 0) etat.mode = ms[0] }
  modeValide()
  var garder = function () { try { localStorage.setItem(memoire, JSON.stringify({ mode: etat.mode === 'recherche' ? (spreaker() ? 'categories' : 'top') : etat.mode, langue: selLangue.value, service: etat.service })) } catch (e) {} }
  var numero = 0
  // Lots de la liste : prochain rang à demander, total de la liste du lecteur, suite disponible
  var debut = 0, total = 0, encore = false
  var ficheCle = '', ficheDebut = 0
  // Appel ajax du plugin (POST), réponse { state, result } de Jeedom
  var appel = function (donnees, ok, ko) {
    var corps = new URLSearchParams(); corps.append('id', eq)
    for (var k in donnees) corps.append(k, donnees[k])
    fetch('plugins/eversolo/core/ajax/eversolo.ajax.php', { method: 'POST', credentials: 'same-origin', body: corps })
      .then(function (r) { return r.json() })
      .then(function (r) { if (r && r.state == 'ok') ok(r.result); else ko(r && r.result ? String(r.result) : '') })
      .catch(function () { ko('') })
  }
  var lignes = function () { return Array.prototype.slice.call(liste.querySelectorAll('[data-evs-pc-cle]')) }
  var marquer = function () {
    vueListe.querySelectorAll('[data-evs-pc-mode]').forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-evs-pc-mode') === etat.mode ? 'true' : 'false') })
    selLangue.value = etat.langue || ''
    onglets.forEach(function (o) { var actif = o.getAttribute('data-evs-pc-service') === etat.service; o.classList.toggle('evs-rb-on', actif); o.setAttribute('aria-pressed', actif ? 'true' : 'false') })
    vueListe.querySelectorAll('[data-evs-pc-pour]').forEach(function (b) { b.hidden = (b.getAttribute('data-evs-pc-pour') === 'spreaker') !== spreaker() })
    pc.classList.toggle('evs-pc-spreaker', spreaker())
    champ.placeholder = spreaker() ? T.chercherEmission : textes.champ; champ.setAttribute('aria-label', champ.placeholder)
    note.textContent = spreaker() ? T.noteSpreaker : textes.note
  }
  // Ajoute une catégorie au filtre quand un podcast la révèle
  var ajouterGenre = function (genre) {
    if (!genre) return
    var existe = Array.prototype.some.call(selGenre.options, function (o) { return o.value === genre })
    if (existe) return
    var o = document.createElement('option'); o.value = genre; o.textContent = genre; selGenre.appendChild(o)
  }
  // Filtre la liste : langue et catégorie choisies (un podcast dont la langue n'est pas encore lue reste visible)
  var majInfo = function (message) {
    if (message) { info.textContent = message; return }
    var toutes = lignes(), visibles = toutes.filter(function (l) { return !l.hidden }).length
    var lus = toutes.filter(function (l) { return l.getAttribute('data-evs-pc-fait') === '1' }).length
    var texte = (etat.mode === 'categories' ? categorie.nom : T[etat.mode] || '') + (etat.mode === 'recherche' ? ' « ' + champ.value.trim() + ' »' : '') + ' : '
    texte += toutes.length ? visibles + ' ' + (spreaker() ? T.emissions : T.podcasts) + (total > toutes.length ? ' (' + T.sur + ' ' + total + ')' : '') : T.vide
    if (toutes.length && visibles < toutes.length) texte += ' (' + T.masques + ' : ' + (toutes.length - visibles) + ')'
    if (!simple && !spreaker() && toutes.length && lus < toutes.length) texte += ' · ' + T.analyse + ' : ' + lus + ' ' + T.sur + ' ' + toutes.length
    info.textContent = texte
  }
  var filtrer = function () {
    var l = selLangue.value, g = selGenre.value
    lignes().forEach(function (ligne) {
      // Langue ou genre encore inconnus ('' ou '?') : le podcast reste visible, il n'est masqué que s'il est connu et différent
      var lg = ligne.getAttribute('data-evs-pc-langue') || '', gr = ligne.getAttribute('data-evs-pc-genre') || ''
      var ok = (!l || lg === '' || lg === '?' || lg === l) && (!g || gr === '' || gr === g)
      ligne.hidden = !ok
    })
    majInfo()
  }
  // Complète en arrière-plan les podcasts dont la langue n'est pas lue : 4 par appel, tant que la liste affichée est la même
  var suite = function (n) {
    if (n !== numero || simple || spreaker()) return
    var restants = lignes().filter(function (l) { return l.getAttribute('data-evs-pc-fait') !== '1' }).slice(0, 4)
    if (!restants.length) {
      majInfo()
      // Filtre actif qui laisse peu de podcasts, tout le lot lu : lot suivant
      var actif = selLangue.value || selGenre.value
      if (actif && encore && lignes().filter(function (l) { return !l.hidden }).length < 8) charger(true)
      return
    }
    var marqueFin = function () { restants.forEach(function (l) { l.setAttribute('data-evs-pc-fait', '1') }) }
    appel({ action: 'podcastsDetails', cles: restants.map(function (l) { return l.getAttribute('data-evs-pc-cle') }).join(',') }, function (r) {
      if (n !== numero) return
      restants.forEach(function (l) {
        var d = r[l.getAttribute('data-evs-pc-cle')]
        l.setAttribute('data-evs-pc-fait', '1')
        if (!d) return
        l.setAttribute('data-evs-pc-langue', d.langue || ''); l.setAttribute('data-evs-pc-genre', d.genre || '')
        var badge = l.querySelector('[data-evs-pc-badge]')
        if (badge) { badge.textContent = d.langue || ''; badge.hidden = !d.langue }
        if (d.genre) { var dt = l.querySelector('.evs-rb-dt'); if (dt && dt.textContent.indexOf(d.genre) < 0) dt.textContent = (dt.textContent ? dt.textContent + ' · ' : '') + d.genre }
        ajouterGenre(d.genre)
      })
      filtrer()
      setTimeout(function () { suite(n) }, 30)
    }, function () { marqueFin(); setTimeout(function () { suite(n) }, 200) })
  }
  var PAGE = 20
  // Charge un lot de la liste ; suiteLot : ajoute à la liste, sinon repart du début
  var charger = function (suiteLot) {
    var n = ++numero
    if (!suiteLot) {
      garder()
      zoneCategories.hidden = true
      liste.innerHTML = ''; debut = 0; total = 0; encore = false
      selGenre.length = 1; selGenre.value = ''
    }
    plusListe.hidden = true
    if (etat.mode === 'recherche' && champ.value.trim().length < 2) { majInfo(T.rechercher); return }
    if (!suiteLot) majInfo(T.chargement)
    appel({ action: 'podcastsListe', service: etat.service, categorie: etat.mode === 'categories' ? categorie.id : 0, mode: etat.mode, texte: champ.value.trim(), debut: debut, nombre: PAGE, moteur: selMoteur ? selMoteur.value : 'standard' }, function (r) {
      if (n !== numero) return
      if (r.categories && r.categories.length) { montrerCategories(r.categories); return }
      // Une station déjà affichée n'est jamais ajoutée une seconde fois (réponse en double du lecteur)
      var lot = document.createElement('div'); lot.innerHTML = r.html || ''
      // Les podcasts portent data-evs-pc-cle (et non data-evs-rb-id) : avec l'ancien sélecteur aucune ligne n'était ajoutée
      lot.querySelectorAll('[data-evs-pc-cle]').forEach(function (ligne) {
        var id = ligne.getAttribute('data-evs-pc-cle'), vu = false
        liste.querySelectorAll('[data-evs-pc-cle]').forEach(function (x) { if (x.getAttribute('data-evs-pc-cle') === id) vu = true })
        if (!vu) liste.appendChild(ligne)
      })
      debut = r.debutSuivant || lignes().length; total = spreaker() ? lignes().length : (r.total || lignes().length); encore = !!r.suite
      plusListe.hidden = !encore
      lignes().forEach(function (l) { ajouterGenre(l.getAttribute('data-evs-pc-genre')) })
      filtrer(); suite(n)
    }, function (msg) {
      if (n !== numero) return
      info.textContent = (msg || T.erreur) + ' '
      var reprise = document.createElement('button'); reprise.type = 'button'; reprise.className = 'evs-rb-reessayer'; reprise.textContent = T.reessayer
      reprise.addEventListener('click', function () { charger(suiteLot) })
      info.appendChild(reprise)
    })
  }
  // Catégories de Spreaker, en puces comme les genres de Laut.fm
  var montrerCategories = function (liste) {
    zoneCategories.textContent = ''; zoneCategories.hidden = false; majInfo(T.choisirCategorie)
    liste.forEach(function (c) {
      var b = document.createElement('button'); b.type = 'button'; b.className = 'evs-rb-pc'; b.textContent = c.nom; b.setAttribute('data-role', 'none')
      b.addEventListener('click', function () { categorie = { id: c.id, nom: c.nom }; charger(false) })
      zoneCategories.appendChild(b)
    })
  }
  onglets.forEach(function (o) {
    o.addEventListener('click', function (e) {
      e.stopPropagation()
      etat.service = o.getAttribute('data-evs-pc-service'); champ.value = ''; categorie = { id: 0, nom: '' }
      if (etat.mode === 'recherche') etat.mode = ''
      modeValide(); ficheCle = ''; vueFiche.hidden = true; vueListe.hidden = false; marquer(); charger(false)
    })
  })
  plusListe.addEventListener('click', function () { charger(true) })
  vueListe.querySelectorAll('[data-evs-pc-mode]').forEach(function (b) {
    b.addEventListener('click', function () {
      etat.mode = b.getAttribute('data-evs-pc-mode'); categorie = { id: 0, nom: '' }
      if (etat.mode !== 'recherche') champ.value = ''
      marquer(); charger(false)
      if (etat.mode === 'recherche') champ.focus()
    })
  })
  // Changer de moteur relance la recherche en cours
  if (selMoteur) selMoteur.addEventListener('change', function () { if (etat.mode === 'recherche' && champ.value.trim().length >= 2) charger(false) })
  selLangue.addEventListener('change', function () { etat.langue = selLangue.value; garder(); filtrer() })
  selGenre.addEventListener('change', filtrer)
  var minuterie = null
  var chercher = function () {
    if (champ.value.trim().length < 2) return
    etat.mode = 'recherche'; marquer(); charger(false)
  }
  champ.addEventListener('input', function () { clearTimeout(minuterie); minuterie = setTimeout(chercher, 700) })
  champ.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); clearTimeout(minuterie); chercher() } })

  // Fiche d'un podcast : en-tête (pochette, titre, abonnement), puis épisodes lus dans le flux, 20 par page
  var cover = function (cle) { return 'plugins/eversolo/core/ajax/eversolo.ajax.php?action=imagePodcast&id=' + encodeURIComponent(eq) + '&cle=' + encodeURIComponent(cle) }
  var majEtoile = function (cle, abonne) {
    var l = liste.querySelector('[data-evs-pc-cle="' + cle + '"] [data-evs-pc-abo]')
    if (l) { l.setAttribute('data-evs-pc-abo', abonne ? '1' : '0'); l.setAttribute('aria-pressed', abonne ? 'true' : 'false'); l.textContent = abonne ? '★' : '☆' }
  }
  var basculer = function (cle, abonne, ok, ko) {
    if (m.classList.contains('evs-listes-figees')) { (ko || function (msg) { info.textContent = msg })(T.fige); return false }
    appel({ action: 'podcastsAbonner', cle: cle, abonne: abonne ? 1 : 0 }, function () { majEtoile(cle, abonne); if (ok) ok() }, function (msg) { (ko || function () { info.textContent = msg || T.abonnementErreur })(msg) })
    return false
  }
  var chargerEpisodes = function (suiteLot) {
    var cle = ficheCle
    infoFiche.textContent = T.chargement; plus.hidden = true
    if (!suiteLot) { episodes.innerHTML = ''; ficheDebut = 0 }
    appel({ action: 'podcastsFiche', cle: cle, debut: ficheDebut, nombre: 20 }, function (r) {
      if (cle !== ficheCle) return
      if (!suiteLot) {
        entete.textContent = ''
        var img = document.createElement('img'); img.className = 'evs-pc-couv'; img.alt = ''; img.src = cover(cle)
        img.onerror = function () { img.onerror = null; img.src = T.miniature }
        var tx = document.createElement('div'); tx.className = 'evs-pc-fiche-tx'
        var t = document.createElement('div'); t.className = 'evs-pc-fiche-titre'; t.textContent = r.titre
        var meta = document.createElement('div'); meta.className = 'evs-rb-dt'
        meta.textContent = [r.auteur, r.genre, r.langue, r.total + ' ' + T.episodes].filter(Boolean).join(' · ')
        var bt = document.createElement('button'); bt.type = 'button'; bt.className = 'evs-rb-pc evs-pc-abo'
        var etiquette = function (a) { bt.textContent = (a ? '★ ' + T.abonne : '☆ ' + T.sabonner); bt.setAttribute('aria-pressed', a ? 'true' : 'false'); bt.setAttribute('data-abonne', a ? '1' : '0') }
        etiquette(r.abonne)
        if (m.classList.contains('evs-listes-figees')) { bt.disabled = true; bt.title = T.fige }
        bt.addEventListener('click', function () {
          var voulu = bt.getAttribute('data-abonne') !== '1'
          basculer(cle, voulu, function () { etiquette(voulu) }, function (msg) { infoFiche.textContent = msg || T.abonnementErreur })
        })
        var desc = document.createElement('div'); desc.className = 'evs-rb-dt evs-pc-desc'; desc.textContent = r.description || ''
        tx.appendChild(t); tx.appendChild(meta); tx.appendChild(bt)
        entete.appendChild(img); entete.appendChild(tx)
        if (r.description) entete.parentNode.insertBefore(desc, infoFiche)
      }
      episodes.insertAdjacentHTML('beforeend', r.html || '')
      ficheDebut = r.debutSuivant; plus.hidden = !r.suite
      infoFiche.textContent = r.total + ' ' + T.episodes
    }, function (msg) {
      if (cle !== ficheCle) return
      infoFiche.textContent = (msg || T.erreur) + ' '
      var reprise = document.createElement('button'); reprise.type = 'button'; reprise.className = 'evs-rb-reessayer'; reprise.textContent = T.reessayer
      reprise.addEventListener('click', function () { chargerEpisodes(suiteLot) })
      infoFiche.appendChild(reprise)
    })
  }
  var ouvrirFiche = function (cle) {
    ficheCle = cle
    vueFiche.querySelectorAll('.evs-pc-desc').forEach(function (d) { d.remove() })
    entete.textContent = ''
    vueListe.hidden = true; vueFiche.hidden = false
    chargerEpisodes(false)
  }
  vueFiche.querySelector('.evs-pc-retour').addEventListener('click', function () { ficheCle = ''; vueFiche.hidden = true; vueListe.hidden = false })
  plus.addEventListener('click', function () { chargerEpisodes(true) })

  // Liste : étoile (abonnement) ou podcast (sa fiche)
  var agirListe = function (e) {
    var ligne = e.target.closest('[data-evs-pc-cle]')
    if (!ligne || !liste.contains(ligne)) return
    e.preventDefault(); e.stopPropagation()
    var cle = ligne.getAttribute('data-evs-pc-cle')
    if (e.target.closest('[data-evs-pc-abo]')) {
      basculer(cle, ligne.querySelector('[data-evs-pc-abo]').getAttribute('data-evs-pc-abo') !== '1')
      return
    }
    ouvrirFiche(cle)
  }
  liste.addEventListener('click', agirListe)
  liste.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') agirListe(e) })

  // Épisode : lecture sur le lecteur (roue d'attente sur la ligne)
  var agirEpisode = function (e) {
    var ligne = e.target.closest('[data-evs-pc-ep]')
    if (!ligne || !episodes.contains(ligne) || ligne.classList.contains('evs-attente')) return
    e.preventDefault(); e.stopPropagation()
    ligne.classList.add('evs-attente')
    appel({ action: 'podcastsJouer', cle: ficheCle, index: ligne.getAttribute('data-evs-pc-ep') }, function () {
      ligne.classList.remove('evs-attente')
      episodes.querySelectorAll('.evs-rb-actif').forEach(function (x) { x.classList.remove('evs-rb-actif') })
      ligne.classList.add('evs-rb-actif')
    }, function (msg) { ligne.classList.remove('evs-attente'); infoFiche.textContent = msg || T.lancement })
  }
  episodes.addEventListener('click', agirEpisode)
  episodes.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') agirEpisode(e) })
  marquer(); charger(false)
})()

JS;
	}

	/** Prise de chaque entrée du DMP-A10, d'après l'étiquette du lecteur (relevé) ; SPDIF = optique, RCA = coaxiale, « _A » = analogique */
	const ENTREES_ICONES = array(
		'BT' => 'evs-bluetooth', 'USB' => 'evs-prise-usb-b', 'SPDIF' => 'evs-prise-optique', 'SPDIF1' => 'evs-prise-optique', 'RCA' => 'evs-prise-coaxiale', 'RCA0' => 'evs-prise-coaxiale',
		'EARC' => 'evs-prise-hdmi-arc', 'RCA_A' => 'evs-prise-rca', 'RCA_A2' => 'evs-prise-rca', 'XLR_A' => 'evs-prise-xlr',
	);

	/** Mots-clés des prises, dans l'ordre de recherche : icône du sprite => mots (minuscules) */
	const REGLES_PRISES = array(
		'evs-casque' => array('casque', 'headphone', 'phones'),
		'evs-bluetooth' => array('bluetooth', 'bt'),
		'evs-prise-usb-c' => array('usb-c', 'usb c', 'type-c', 'typec'),
		'evs-prise-usb-b' => array('usb'),
		'evs-prise-optique' => array('opt', 'toslink'),
		'evs-prise-coaxiale' => array('coax', 'spdif'),
		'evs-prise-hdmi' => array('hdmi', 'arc', 'iis', 'i2s'),
		'evs-prise-xlr' => array('xlr', 'aes', 'balanced', 'symétrique'),
		'evs-prise-rca' => array('rca', 'analog', 'line', 'ligne', 'cinch'),
		'evs-streamer' => array('xmos', 'intern', 'stream', 'network', 'réseau', 'lecteur'),
	);

	/**
	 * Icône (sprite du plugin) d'une entrée ou d'une sortie, d'après son nom et son code :
	 * elle dessine la prise choisie (XLR, RCA, optique, HDMI…).
	 *
	 * @param string $texte nom et code de l'entrée (« Optique SPDIF »)
	 * @param string $defaut icône si aucun mot-clé ne correspond
	 * @return string identifiant du symbole (evs-…)
	 */
	public static function iconeEntree($texte, $defaut = 'evs-prise-rca') {
		$t = mb_strtolower((string) $texte);
		foreach (self::REGLES_PRISES as $icone => $mots) {
			foreach ($mots as $mot) {
				if (preg_match('/(^|[^a-z])' . preg_quote($mot, '/') . '/u', $t)) {
					return $icone;
				}
			}
		}
		return $defaut;
	}

	/**
	 * Adresse d'une image du plugin. Elle change avec le fichier (date et taille), pour que le navigateur ne garde jamais une ancienne copie.
	 * @param string $chemin depuis core/template/
	 */
	public static function urlImage($chemin) {
		return 'plugins/eversolo/core/template/' . $chemin . '?v=' . eversoloTemplates::versionFichier(__DIR__ . '/../template/' . $chemin);
	}

	/**
	 * Adresse du sprite qui contient une icône, avec sa version pour le cache du navigateur :
	 * eversolo-services.svg pour les services de streaming (evs-svc-…), eversolo-icones.svg pour le reste.
	 */
	public static function urlIcones($icone = '') {
		$fichier = (strpos((string) $icone, 'evs-svc-') === 0) ? 'eversolo-services.svg' : 'eversolo-icones.svg';
		return self::urlImage($fichier);
	}

	/**
	 * Aperçu d'un style de VU-mètres ou de spectre (core/template/ecrans/vu-NN.webp, spectre-NN.webp,
	 * NN = index du style + 1, captures de l'écran du DMP-A10).
	 * @param string $type 'vu', 'spectre' ou 'pochette' ; $index : index du style dans la liste du lecteur
	 * @return string adresse de l'image, '' si aucune pour ce style
	 */
	public static function urlApercuStyle($type, $index) {
		$fichier = (in_array($type, array('spectre', 'pochette'), true) ? $type : 'vu') . '-' . sprintf('%02d', intval($index) + 1) . '.webp';
		if (!file_exists(__DIR__ . '/../template/ecrans/' . $fichier)) {
			return '';
		}
		return self::urlImage('ecrans/' . $fichier);
	}

	/** Balise SVG d'une icône du sprite (evs-…) ; la couleur suit celle du texte */
	public static function svgIcone($icone, $classe = 'evs-ico', $style = '') {
		if (!preg_match('/^evs-[a-z0-9-]+$/', (string) $icone)) {
			return '';
		}
		return '<svg class="' . htmlspecialchars($classe, ENT_QUOTES, 'UTF-8') . '"' . ($style !== '' ? ' style="' . htmlspecialchars($style, ENT_QUOTES, 'UTF-8') . '"' : '') . ' aria-hidden="true" focusable="false"><use href="' . htmlspecialchars(self::urlIcones($icone) . '#' . $icone, ENT_QUOTES, 'UTF-8') . '"></use></svg>';
	}

	/** Durée en secondes vers « m:ss » ou « h:mm:ss » (vide si nulle) */
	public static function dureeTexte($secondes) {
		$s = intval($secondes);
		if ($s <= 0) {
			return '';
		}
		$h = intdiv($s, 3600);
		$m = intdiv($s % 3600, 60);
		$r = $s % 60;
		return ($h > 0 ? $h . ':' . str_pad($m, 2, '0', STR_PAD_LEFT) : $m) . ':' . str_pad($r, 2, '0', STR_PAD_LEFT);
	}

	/** La lecture en cours vient-elle de la bibliothèque locale ? */
	public function lectureLocale() {
		return intval($this->valeurInfo('lecture_locale')) == 1;
	}

	/** Valeur actuelle d'une commande info */
	private function valeurInfo($logicalId) {
		$cmd = $this->getCmd('info', $logicalId);
		return is_object($cmd) ? (string) $cmd->execCmd() : '';
	}

	/*     * **********************Getteur Setteur*************************** */
}

class eversoloCmd extends cmd {
	/*     * *************************Attributs****************************** */

	/*     * ***********************Méthodes statiques*************************** */

	/*     * *********************Méthodes d'instance************************* */

	/**
	 * Commandes dont seule la dernière demande compte, par groupe : un clic plus récent du même groupe
	 * remplace celui qui attend le verrou, et interrompt un changement d'écran en cours.
	 */
	const GROUPES_REMPLACABLES = array(
		'afficher_vu' => 'ecran', 'afficher_spectre' => 'ecran', 'afficher_pochette' => 'ecran', 'afficher_accueil' => 'ecran', 'ecran_plein' => 'ecran',
		'style_vu_choisir' => 'style_vu', 'style_spectre_choisir' => 'style_spectre', 'style_pochette_choisir' => 'style_pochette', 'playlist_lancer' => 'playlist', 'volume_regler' => 'volume',
		'luminosite_ecran_regler' => 'luminosite_ecran', 'luminosite_molette_regler' => 'luminosite_molette', 'couleur_molette_choisir' => 'couleur_molette', 'theme_molette_choisir' => 'theme_molette', 'file_lire' => 'file',
	);

	/** Commandes de l'écran et de la molette du lecteur, refusées avec « Accès aux réglages » sur « Lecture seule » (voir eversolo::ecranModifiable) */
	const COMMANDES_ECRAN = array('ecran_on', 'ecran_off', 'ecran_seul_off', 'ecran_plein', 'afficher_vu', 'afficher_spectre', 'afficher_pochette', 'afficher_accueil',
		'style_vu_choisir', 'style_spectre_choisir', 'style_pochette_choisir', 'luminosite_ecran_regler', 'luminosite_molette_regler', 'theme_molette_choisir', 'couleur_molette_choisir');

	/** Commandes qui changent une option de l'équipement, sans demande au lecteur (voir eversolo::optionCommande) */
	const COMMANDES_OPTIONS = array('fondu_activer', 'fondu_couper', 'reveil_activer', 'reveil_couper');

	/** Clics d'écran espacés de moins de DELAI_CLICS_RAPIDES s : le dernier est un nouveau choix, pas un re-clic (bascule plein écran) */
	const DELAI_CLICS_RAPIDES = 10;

	/** Vrai si la demande d'écran en cours suit de près une demande d'un autre écran (voir execute) */
	private $nouveauChoixEcran = false;

	/** Nombre de pas de volume acceptés en une seule commande (appuis cumulés par la tuile) */
	const PAS_VOLUME_ENSEMBLE = 40;

	/** Durée (s) à partir de laquelle une commande est notée dans le journal (niveau debug) */
	const SEUIL_COMMANDE_LENTE = 0.4;

	/** Attente maximale du verrou pour une commande remplaçable (ms) : un changement d'écran peut le garder ~8 s */
	const ATTENTE_VERROU_REMPLACABLE = 15000;

	/**
	 * Exécution d'une commande action, sous le verrou du lecteur : une seule requête Jeedom à la
	 * fois par lecteur. Commande ordinaire : attente de ATTENTE_VERROU_COMMANDE ms, sinon « Lecteur occupé ».
	 * Commande remplaçable (GROUPES_REMPLACABLES) : la dernière demande du groupe gagne, les précédentes
	 * s'effacent sans erreur.
	 */
	public function execute($_options = array()) {
		if ($this->getType() != 'action') {
			return;
		}
		/** @var eversolo $eqLogic */
		$eqLogic = $this->getEqLogic();
		$lid = $this->getLogicalId();
		// Options gardées par Jeedom : rien n'est demandé au lecteur, qui peut être éteint ou occupé
		if (in_array($lid, self::COMMANDES_OPTIONS, true)) {
			$eqLogic->optionCommande($lid);
			return;
		}
		if ($lid === 'volume_pas_choisir') {
			$eqLogic->reglerPasVolume(is_array($_options) && isset($_options['select']) ? $_options['select'] : '');
			return;
		}
		if (in_array($lid, self::COMMANDES_ECRAN, true) && !$eqLogic->ecranModifiable()) {
			throw new Exception(eversolo::texteLectureSeule());
		}
		$groupe = isset(self::GROUPES_REMPLACABLES[$lid]) ? self::GROUPES_REMPLACABLES[$lid] : '';
		$depassee = null;
		if ($groupe !== '') {
			// Ticket de la demande : une demande plus récente du même groupe le remplace
			$cle = 'eversolo::demande::' . intval($eqLogic->getId()) . '::' . $groupe;
			$ticket = uniqid('', true);
			cache::set($cle, $ticket);
			// Dépassée seulement si un autre ticket est lu (une lecture vide ou ratée ne compte pas)
			$depassee = function () use ($cle, $ticket) {
				$lu = (string) cache::byKey($cle)->getValue('');
				return $lu !== '' && $lu !== $ticket;
			};
		}
		if ($groupe === 'ecran') {
			// Demande d'écran précédente, notée au clic (avant l'attente du verrou) : sert à distinguer re-clic et clics rapides
			$cleDemande = 'eversolo::ecranDemande::' . intval($eqLogic->getId());
			$precedente = cache::byKey($cleDemande)->getValue(array());
			cache::set($cleDemande, array('cmd' => $lid, 't' => microtime(true)));
			$this->nouveauChoixEcran = is_array($precedente) && isset($precedente['cmd'], $precedente['t'])
				&& $precedente['cmd'] !== $lid && (microtime(true) - floatval($precedente['t'])) < self::DELAI_CLICS_RAPIDES;
		}
		// Priorité aux commandes : le démon voit qu'une commande attend et écourte son relevé
		$depart = microtime(true);
		eversoloApi::signalerAttente($eqLogic->fichierVerrou(), true);
		try {
			$verrou = eversoloApi::verrouiller($eqLogic->fichierVerrou(), $groupe !== '' ? self::ATTENTE_VERROU_REMPLACABLE : eversolo::ATTENTE_VERROU_COMMANDE, $depassee, 'commande ' . $lid);
		} finally {
			eversoloApi::signalerAttente($eqLogic->fichierVerrou(), false);
		}
		if ($verrou === null || ($depassee !== null && $depassee())) {
			eversoloApi::deverrouiller($verrou);
			if ($depassee !== null && $depassee()) {
				log::add('eversolo', 'debug', $eqLogic->getHumanName() . ' : ' . $lid . ' remplacée par une demande plus récente');
				return;
			}
			throw new Exception(__('Lecteur occupé, réessayez dans un instant', __FILE__) . ' : ' . $eqLogic->getHumanName());
		}
		$obtenu = microtime(true);
		try {
			$this->executerAction($eqLogic, $_options, $depassee);
		} finally {
			eversoloApi::deverrouiller($verrou);
			// Commande lente : sa durée et son attente du verrou, pour savoir d'où vient une latence
			$fin = microtime(true);
			if ($fin - $depart > self::SEUIL_COMMANDE_LENTE) {
				log::add('eversolo', 'debug', $eqLogic->getHumanName() . ' : commande ' . $lid . ' en ' . round(($fin - $depart) * 1000) . ' ms, dont ' . round(($obtenu - $depart) * 1000) . ' ms à attendre la fin d\'un autre échange');
			}
		}
	}

	/**
	 * Corps de execute() : envoie l'action $this au lecteur de $eqLogic ($_options : slider, select…).
	 * $annule : callable vrai si une demande plus récente remplace celle-ci (changement d'écran interrompu)
	 */
	private function executerAction($eqLogic, $_options, $annule = null) {
		$api = $eqLogic->getApi();
		switch ($this->getLogicalId()) {
			case 'lecture':
				$this->lectureOuPause($api, true, $eqLogic);
				break;
			case 'pause':
				$this->lectureOuPause($api, false, $eqLogic);
				break;
			case 'suivant':
				$api->suivant();
				break;
			case 'precedent':
				$api->precedent();
				break;
			case 'volume_regler':
				$pourcentage = max(0, min(100, intval(isset($_options['slider']) ? $_options['slider'] : 0)));
				$volumeMax = intval($eqLogic->getCache('volumeMax', 0));
				if ($volumeMax <= 0) {
					// Maximum du lecteur pas encore lu : 100 par défaut, et relecture ci-dessous
					$api->setVolume($pourcentage);
					$eqLogic->setCache('volumeVoulu', null);
					break;
				}
				$eqLogic->envoyerVolume($api, intval(round($pourcentage * $volumeMax / 100)), $volumeMax);
				return;
			case 'volume_monter':
			case 'volume_baisser':
				// La tuile peut demander plusieurs pas d'un coup (appuis cumulés pendant un ralentissement)
				$nombre = max(1, min(self::PAS_VOLUME_ENSEMBLE, intval(is_array($_options) && isset($_options['pas']) ? $_options['pas'] : 1)));
				$eqLogic->changerVolume($api, $this->getLogicalId() == 'volume_monter' ? $nombre : -$nombre);
				return;
			case 'muet_on':
				$api->setMuet(true);
				break;
			case 'muet_off':
				$api->setMuet(false);
				break;
			case 'source_choisir':
			case 'sortie_choisir':
				$cleCache = ($this->getLogicalId() == 'source_choisir') ? 'entrees' : 'sorties';
				$tag = isset($_options['select']) ? (string) $_options['select'] : '';
				$element = $eqLogic->trouverElement($cleCache, $tag);
				if ($element === null) {
					throw new Exception(__('Choix inconnu', __FILE__) . ' : ' . $tag);
				}
				if ($cleCache == 'entrees') {
					$api->setEntree($element['index'], $element['tag']);
				} else {
					$api->setSortie($element['index'], $element['tag']);
				}
				$eqLogic->noterChoix($cleCache == 'entrees' ? 'entree' : 'sortie', $element['nom']);
				break;
			case 'position_regler':
				$secondes = max(0, intval(isset($_options['slider']) ? $_options['slider'] : 0));
				$cmdDuree = $eqLogic->getCmd('info', 'duree');
				$duree = is_object($cmdDuree) ? intval($cmdDuree->execCmd()) : 0;
				if ($duree > 0) {
					$secondes = min($secondes, max(0, $duree - 1));
				}
				$api->allerA($secondes);
				break;
			case 'ecran_seul_off':
				// Écran principal éteint, molette rallumée (voir eversoloApi::eteindreEcranSeul)
				$api->eteindreEcranSeul();
				$eqLogic->setCache('ecranSeulEteint', true);
				$eqLogic->checkAndUpdateCmd('ecran', 0);
				return;
			case 'ecran_on':
			case 'ecran_off':
				$allume = ($this->getLogicalId() == 'ecran_on');
				if (!$allume && $eqLogic->getCache('ecranSeulEteint', false)) {
					// Écran seul déjà éteint : le lecteur ignore un second Key.Screen.OFF (test),
					// on rallume puis on éteint tout pour éteindre aussi la molette
					$api->eteindreTout();
				} else {
					$api->setEcran($allume);
				}
				$eqLogic->setCache('ecranSeulEteint', false);
				// Le lecteur ne renvoie pas toujours l'état de l'écran : on garde celui demandé
				$eqLogic->checkAndUpdateCmd('ecran', $allume ? 1 : 0);
				return;
			case 'afficher_vu':
			case 'afficher_spectre':
				// Même visualisation déjà affichée : bascule normal ↔ plein écran ; autre visualisation : affichage normal
				$eqLogic->afficherVisualisation($api, substr($this->getLogicalId(), 9), $annule, $this->nouveauChoixEcran);
				return;
			case 'afficher_pochette':
			case 'afficher_accueil':
				$eqLogic->changerEcran($api, substr($this->getLogicalId(), 9), $annule);
				return;
			case 'ecran_plein':
				// Bascule avec infos ↔ plein écran de la visualisation (même groupe « ecran » : la dernière demande gagne)
				$eqLogic->basculerPleinEcran($api, $annule);
				return;
			case 'mode_lecture_choisir':
				$valeur = isset($_options['select']) ? (string) $_options['select'] : '';
				if (!ctype_digit($valeur) || !isset(eversoloApi::MODES_LECTURE[intval($valeur)])) {
					throw new Exception(__('Choix inconnu', __FILE__) . ' : ' . $valeur);
				}
				$api->setModeLecture(intval($valeur));
				break;
			case 'style_vu_choisir':
			case 'style_spectre_choisir':
				$vu = ($this->getLogicalId() == 'style_vu_choisir');
				$valeur = isset($_options['select']) ? (string) $_options['select'] : '';
				if ($eqLogic->trouverElement($vu ? 'stylesVu' : 'stylesSpectre', $valeur) === null || !ctype_digit($valeur)) {
					throw new Exception(__('Choix inconnu', __FILE__) . ' : ' . $valeur);
				}
				if ($vu) {
					$api->setStyleVu(intval($valeur));
				} else {
					$api->setStyleSpectre(intval($valeur));
				}
				break;
			case 'luminosite_ecran_regler':
			case 'luminosite_molette_regler':
				$ecranLum = ($this->getLogicalId() == 'luminosite_ecran_regler');
				$valeur = isset($_options['slider']) ? $_options['slider'] : '';
				if (!is_numeric($valeur)) {
					throw new Exception(__('Valeur invalide', __FILE__) . ' : ' . $valeur);
				}
				$valeur = max(0, min(100, intval(round($valeur))));
				if ($ecranLum) {
					$api->setLuminositeEcran($valeur);
				} else {
					$api->setLuminositeMolette($valeur);
				}
				// Le lecteur ne renvoie pas la valeur : on garde celle demandée
				$eqLogic->checkAndUpdateCmd($ecranLum ? 'luminosite_ecran' : 'luminosite_molette', $valeur);
				return;
			case 'theme_molette_choisir':
				$valeur = isset($_options['select']) ? (string) $_options['select'] : '';
				if ($eqLogic->trouverElement('themesMolette', $valeur) === null || !ctype_digit($valeur)) {
					throw new Exception(__('Choix inconnu', __FILE__) . ' : ' . $valeur);
				}
				$api->setThemeMolette(intval($valeur));
				// Thème actif retenu tout de suite pour la prochaine ouverture de la fenêtre
				$themes = $eqLogic->getCache('themesMolette', array());
				foreach ($themes as &$t) {
					$t['actif'] = ((string) $t['tag'] === $valeur);
				}
				$eqLogic->setCache('themesMolette', $themes);
				return;
			case 'couleur_molette_choisir':
				$valeur = isset($_options['select']) ? (string) $_options['select'] : '';
				if ($eqLogic->trouverElement('couleursMolette', $valeur) === null || !ctype_digit($valeur)) {
					throw new Exception(__('Choix inconnu', __FILE__) . ' : ' . $valeur);
				}
				$api->setCouleurMolette(intval($valeur));
				// Couleur active retenue tout de suite pour la prochaine ouverture de la fenêtre
				$couleurs = $eqLogic->getCache('couleursMolette', array());
				foreach ($couleurs as &$c) {
					$c['actif'] = ((string) $c['tag'] === $valeur);
				}
				$eqLogic->setCache('couleursMolette', $couleurs);
				return;
			case 'veille':
				$tag = (string) $eqLogic->getCache('tagVeille', '');
				if ($tag === '') {
					throw new Exception(__('Ce lecteur ne propose pas la mise en veille', __FILE__));
				}
				log::add('eversolo', 'info', $eqLogic->getHumanName() . ' ' . __('mise en veille demandée', __FILE__));
				$api->mettreEnVeille($tag);
				return;
			case 'file_lire':
				// N° dans la file affichée par « À suivre » : 1 = premier morceau de la file du lecteur
				$valeur = isset($_options['slider']) ? $_options['slider'] : '';
				if (!is_numeric($valeur) || intval($valeur) < 1) {
					throw new Exception(__('Numéro de morceau invalide', __FILE__) . ' : ' . $valeur);
				}
				$api->lirePisteFile(intval($valeur) - 1);
				break;
			case 'playlist_lancer':
				$valeur = isset($_options['select']) ? (string) $_options['select'] : '';
				if ($eqLogic->trouverElement('playlists', $valeur) === null || !ctype_digit($valeur)) {
					throw new Exception(__('Choix inconnu', __FILE__) . ' : ' . $valeur);
				}
				// Une playlist vide est refusée par le lecteur (statut 805) : message clair
				$contenu = $api->getMorceauxPlaylist(intval($valeur), 1);
				if (isset($contenu['total']) && intval($contenu['total']) === 0 || (isset($contenu['array']) && is_array($contenu['array']) && count($contenu['array']) === 0 && !isset($contenu['total']))) {
					throw new Exception(__('Cette playlist de l\'appareil est vide : ajoutez-y d\'abord un titre.', __FILE__));
				}
				$api->lancerPlaylist(intval($valeur));
				break;
			case 'style_pochette_choisir':
				$valeur = isset($_options['select']) ? (string) $_options['select'] : '';
				if ($eqLogic->trouverElement('stylesPochette', $valeur) === null || !ctype_digit($valeur)) {
					throw new Exception(__('Choix inconnu', __FILE__) . ' : ' . $valeur);
				}
				$api->setStylePochette(intval($valeur), intval($eqLogic->getCache('routeStylesPochette', -1)));
				break;
			case 'service_choisir':
				$paquet = isset($_options['select']) ? (string) $_options['select'] : '';
				if ($eqLogic->trouverElement('services', $paquet) === null) {
					throw new Exception(__('Choix inconnu', __FILE__) . ' : ' . $paquet);
				}
				$this->ouvrirApplication($eqLogic, $api, $paquet);
				break;
			case 'recepteur_choisir':
				$this->basculerRecepteur($eqLogic, $api, isset($_options['select']) ? (string) $_options['select'] : '');
				break;
			case 'dsp_entree_activer':
			case 'dsp_entree_couper':
			case 'dsp_profil_choisir':
				// Agit sur l'entrée DSP en cours lue sur le lecteur (jamais sur une entrée donnée par l'appelant)
				$courant = eversoloReglages::etatCommandes($api);
				if ($courant['entreeId'] <= 0) {
					throw new Exception(__('Entrée DSP en cours illisible', __FILE__));
				}
				if ($this->getLogicalId() == 'dsp_profil_choisir') {
					$valeur = isset($_options['select']) ? (string) $_options['select'] : '';
					if (!ctype_digit($valeur)) {
						throw new Exception(__('Choix inconnu', __FILE__) . ' : ' . $valeur);
					}
					$eqLogic->dspEcrire(1, $courant['entreeId'], null, $valeur);
				} else {
					$eqLogic->dspEcrire(1, $courant['entreeId'], $this->getLogicalId() == 'dsp_entree_activer' ? '1' : '0', null);
				}
				$eqLogic->majCommandesReglages(true);
				return;
			case 'gapless_activer':
			case 'gapless_couper':
				$eqLogic->reglagesEcrire(eversoloReglages::TAG_GAPLESS, $this->getLogicalId() == 'gapless_activer' ? 'on' : 'off');
				$eqLogic->majCommandesReglages(true);
				return;
			case 'style_activer':
			case 'style_couper':
			case 'style_gain_regler':
			case 'style_reinitialiser':
				$eqLogic->styleCommande($this->getLogicalId(), isset($_options['slider']) ? $_options['slider'] : null);
				return;
			case 'allumer_secondaire':
				// Appelle la commande Jeedom saisie (lecteur en Wi-Fi), seulement si le lecteur est éteint
				$eqLogic->allumerSecondaire();
				return;
			case 'allumer':
				$eqLogic->setCache('eteintA', 0);
				$eqLogic->allumer();
				// Le lecteur met plusieurs secondes à démarrer : le démon prendra le relais
				return;
			case 'eteindre':
				$api->eteindre();
				$eqLogic->marquerEteint();
				return;
			case 'redemarrer':
				log::add('eversolo', 'info', $eqLogic->getHumanName() . ' ' . __('redémarrage demandé', __FILE__));
				$api->redemarrer();
				return;
			case 'rafraichir':
				$eqLogic->majListesReglages(true);
				break;
			default:
				throw new Exception(__('Commande inconnue', __FILE__) . ' : ' . $this->getLogicalId());
		}
		// Relecture immédiate pour que la tuile reflète l'action sans attendre le démon. Entrée ou sortie choisie : déjà affichée (noterChoix), le démon relit le reste de près
		$eqLogic->rafraichir($this->getLogicalId() == 'rafraichir');
	}

	/**
	 * Lance ou met en pause la lecture de façon fiable.
	 *
	 * Certains modèles (constaté sur DMP-A10) ignorent la touche officielle Key.MediaPlay.
	 * On envoie d'abord la touche officielle, on relit l'état jusqu'à ce qu'il change, puis on bascule avec
	 * playOrPause si le lecteur n'est pas dans l'état voulu. Une touche sans effet est notée : la bascule part alors tout de suite, pendant TOUCHE_IGNOREE secondes.
	 * Application ouverte par « Apps » ($eqLogic donné) : son vrai état vient des relevés ; playOrPause, une fois, pour la pause ; reprise par sa file (eversoloAppli).
	 */
	private function lectureOuPause(eversoloApi $api, $lancer, $eqLogic = null) {
		$etatVoulu = $lancer ? eversoloApi::ETAT_LECTURE : eversoloApi::ETAT_PAUSE;
		$etat = $api->getEtat();
		$etatActuel = isset($etat['state']) ? intval($etat['state']) : -1;
		if ($eqLogic !== null && isset($etat['playType']) && intval($etat['playType']) === eversoloApi::LECTURE_APPLI) {
			if (($etatActuel === eversoloApi::ETAT_LECTURE && $eqLogic->applicationJoue()) === $lancer) {
				return;
			}
			if (!$lancer) {
				$api->lecturePause();
			} elseif (!eversoloAppli::reprendre($api, $etat)) {
				throw new Exception(__('L\'application n\'a pas repris. Relancez sa musique sur l\'écran du lecteur.', __FILE__));
			}
			$eqLogic->attendreApplication($lancer ? 'Lecture' : 'Pause');
			return;
		}
		if ($etatActuel === $etatVoulu) {
			return;
		}
		$touche = $lancer ? 'Key.MediaPlay' : 'Key.MediaPause';
		$ignorees = $eqLogic !== null ? $eqLogic->getCache('touchesIgnorees', array()) : array();
		$ignorees = is_array($ignorees) ? $ignorees : array();
		if (time() - intval($ignorees[$touche] ?? 0) >= self::TOUCHE_IGNOREE) {
			try {
				if ($lancer) {
					$api->lecture();
				} else {
					$api->pause();
				}
			} catch (Exception $e) {
				log::add('eversolo', 'debug', 'Touche ' . $touche . ' refusée : ' . $e->getMessage());
			}
			if ($this->attendreEtat($api, $etatVoulu)) {
				return;
			}
			log::add('eversolo', 'debug', 'Touche ' . $touche . ' sans effet, bascule par playOrPause');
			$ignorees[$touche] = time();
		}
		$api->lecturePause();
		// Notée seulement si la bascule réussit là où la touche n'a rien fait
		if ($this->attendreEtat($api, $etatVoulu) && $eqLogic !== null && $eqLogic->getCache('touchesIgnorees', array()) !== $ignorees) {
			$eqLogic->setCache('touchesIgnorees', $ignorees);
		}
	}

	/** Une touche Lecture ou Pause sans effet n'est plus essayée pendant ce temps (s) : une semaine, un nouveau firmware peut la rendre utile */
	const TOUCHE_IGNOREE = 604800;
	/** Lecture ou pause demandée : attente la plus longue, et temps entre deux relectures de l'état (ms) */
	const ATTENTE_ETAT = 700;
	const RELECTURE_ETAT = 80;

	/** Relit l'état jusqu'à ce qu'il soit celui voulu, ATTENTE_ETAT au plus ; @param int $etatVoulu code du lecteur ; @return bool true s'il est atteint */
	private function attendreEtat(eversoloApi $api, $etatVoulu) {
		$fin = microtime(true) + self::ATTENTE_ETAT / 1000;
		do {
			usleep(self::RELECTURE_ETAT * 1000);
			try {
				if ($this->codeEtat($api) === $etatVoulu) {
					return true;
				}
			} catch (Exception $e) {
				// Relecture manquée : l'ordre est parti, on essaie encore
			}
		} while (microtime(true) < $fin);
		return false;
	}

	/**
	 * Bascule vers un récepteur : la musique du lecteur est mise en pause et l'entrée « Lecteur interne » choisie, pour laisser la place au téléphone.
	 * Une lecture déjà lancée depuis le téléphone n'est pas touchée ; une application ouverte par « Apps » est mise en pause. $choix : « famille:étiquette » ou « aucun » (retour au lecteur, rien n'est envoyé)
	 */
	private function basculerRecepteur($eqLogic, eversoloApi $api, $choix) {
		$application = $eqLogic->applicationAffichee();
		$eqLogic->choisirRecepteur($choix);
		if ($choix === 'aucun') {
			// Retour depuis une application : le lecteur la quitte (touche Accueil)
			if ($application) {
				$eqLogic->changerEcran($api, 'accueil');
			}
			return;
		}
		$this->pauserLecteur($api, $eqLogic);
		$es = eversoloApi::normaliserEntreesSorties($api->getEntreesSorties());
		foreach ($es['entrees'] as $entree) {
			if (strpos($entree['tag'], 'XMOS') === 0 && $entree['nom'] !== $es['entree']) {
				$api->setEntree($entree['index'], $entree['tag']);
			}
		}
	}

	/** Met en pause la musique du lecteur ; une lecture lancée depuis le téléphone n'est pas touchée, une application non plus, sauf si $eqLogic est donné */
	private function pauserLecteur(eversoloApi $api, $eqLogic = null) {
		$etat = $api->getEtat();
		$type = isset($etat['playType']) ? intval($etat['playType']) : 0;
		if ($type === eversoloApi::LECTURE_APPLI && $eqLogic !== null) {
			$this->lectureOuPause($api, false, $eqLogic);
			return;
		}
		if (!in_array($type, array(eversoloApi::LECTURE_EXTERNE, eversoloApi::LECTURE_DLNA, eversoloApi::LECTURE_APPLI), true) && isset($etat['state']) && intval($etat['state']) === eversoloApi::ETAT_LECTURE) {
			$this->lectureOuPause($api, false);
		}
	}

	/**
	 * Ouvre une application sur l'écran du lecteur ; sa musique est mise en pause et la tuile passe sur l'application, comme pour un récepteur.
	 * Les applications d'Eversolo (Mes favoris, CD Player…) se servent du lecteur lui-même : sa musique continue, et la tuile ne change que s'il ne joue pas.
	 */
	private function ouvrirApplication($eqLogic, eversoloApi $api, $paquet) {
		$interne = isset(eversoloApi::APPLIS_EVERSOLO[$paquet]);
		if (!$interne) {
			$this->pauserLecteur($api);
		}
		$api->ouvrirService($paquet);
		if (!$interne || $this->codeEtat($api) !== eversoloApi::ETAT_LECTURE) {
			$eqLogic->choisirApplication($paquet);
		}
	}

	/** Code d'état de lecture actuel du lecteur (3 = lecture, 4 = pause, 0 = arrêt, -1 = inconnu) */
	private function codeEtat(eversoloApi $api) {
		$etat = $api->getEtat();
		return isset($etat['state']) ? intval($etat['state']) : -1;
	}

	/*     * **********************Getteur Setteur*************************** */
}
