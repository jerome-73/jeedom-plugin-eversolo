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

/**
 * Lecture seule des réglages avancés du lecteur (sorties, caisson, entrées, lecture, DSP / égaliseur).
 * Cette classe ne dépend pas de Jeedom (testable avec le simulateur) : elle lit, normalise et met en forme.
 * Garde-fou : seules les adresses « get… » de la liste blanche sont appelées, jamais d'écriture, de reset ni de suppression.
 */
class eversoloReglages {
	/** Racine de l'arbre des réglages (auto-décrit par le lecteur) */
	const ARBRE = '/SystemSettings/getSystemSettings';
	/** Appels DSP / égaliseur (lecture seule) */
	const DSP_BASE = '/ZidooMusicControl/v2/';
	/** Onglets : identifiant => étiquettes des pages de l'arbre (tag de l'item) qui les composent */
	const ONGLETS = array(
		'analogique' => array('SettingsItemTagXLROutput'),
		'dsp' => array(),
		'egaliseur' => array(),
		'caisson' => array('SettingsItemTagSubOutput'),
		'numeriques' => array('SettingsItemTagSpdifOutput', 'SettingsItemTagUsbDacOutput', 'SettingsItemTagARCOutput'),
		'entrees' => array('SettingsItemTagAnalogInput'),
		'lecture' => array(),
	);

	/**
	 * Réglages modifiables, par tag de l'arbre du lecteur => type de contrôle.
	 * Liste fermée : ni volume (démarrage, pas, protection, limite, transfert, équilibre), ni latence, ni mode des entrées analogiques.
	 */
	const MODIFIABLES = array(
		'SettingsItemTagXLROutputDacFilter' => 'liste', 'SettingsItemTagXlrDacPolar' => 'liste',
		'SettingsItemTagSubSwitchEnable' => 'interrupteur', 'SettingsItemTagSubOutputMode' => 'liste', 'SettingsItemTagSubOutputVolumeOffset' => 'pas', 'SettingsItemTagSubOutputInvert' => 'liste',
		'SettingsItemTagSpdifOutputMode' => 'liste', 'SettingsItemTagSpdifOutputDSD' => 'liste', 'SettingsItemTagSpdifOutputpcm' => 'liste', 'SettingsItemTagSpdifOutputBitDepth' => 'liste',
		'SettingsItemTagSpdifOutputContinuous' => 'liste', 'SettingsItemTagSpdifClockCompensation' => 'interrupteur',
		'SettingsItemTagUsbDacOutputVolume' => 'liste', 'SettingsItemTagUsbDacOutputDSD' => 'liste', 'SettingsItemTagUsbDacPcmOutput' => 'liste', 'SettingsItemTagUsbDacDsdOutput' => 'liste',
		'SettingsItemTagARCOutput' => 'liste',
		'SettingsItemTagReplaygain' => 'liste', 'SettingsItemTagBootPlayMode' => 'liste',
		'SettingsItemTagCDAutoPlay' => 'interrupteur', 'SettingsItemTagGallessnewPlay' => 'interrupteur', 'SettingsItemTagSeekZeroPlay' => 'interrupteur',
		'SettingsItemTagAutoChangeSource' => 'interrupteur', 'SettingsItemTagAlbumSkipPlay' => 'interrupteur', 'SettingsItemTagFolderSkipPlay' => 'interrupteur',
		'SettingsItemTagPlaylistSkipPlay' => 'interrupteur', 'SettingsItemTagPlayOpenDetail' => 'interrupteur', 'SettingsItemTagAutoOpenDetail' => 'interrupteur',
		'SettingsItemTagAutoOpenVuTable' => 'interrupteur', 'SettingsItemTagEOSEngine' => 'interrupteur',
	);
	/**
	 * Libellés courts et explications (obligatoires) des réglages, par tag de l'arbre du lecteur : [libellé court, explication].
	 * Le nom complet donné par le lecteur reste en info-bulle du nom (attribut title). Un tag absent garde le nom du lecteur et son explication,
	 * ou à défaut une explication générique.
	 */
	const LIBELLES = array(
		'SettingsItemTagXLROutputDacFilter' => array('Filtre DAC', 'Caractéristique du filtre numérique du convertisseur (phase minimale, linéaire…). Change la sonorité.'),
		'SettingsItemTagXlrRcaGlobalBalanceVolume' => array('Équilibre G/D', 'Équilibre du volume entre les canaux gauche et droit.'),
		'SettingsItemTagXLROutputBootVolume' => array('Volume au démarrage', 'Volume appliqué à chaque mise en marche du lecteur.'),
		'SettingsItemTagXLROutputStupVolume' => array('Pas de volume', 'Variation du volume à chaque cran de réglage.'),
		'SettingsItemTagXlrRcaVolumeSafe' => array('Seuil de protection', 'Volume plafonné quand la protection est activée. Modifiable seulement en mode « toutes les modifications ».'),
		'SettingsItemTagXlrRcaVolumeSafeEnable' => array('Protection du volume', 'Active ou coupe la protection qui plafonne le volume pour protéger les enceintes. Modifiable seulement en mode « toutes les modifications ».'),
		'SettingsItemTagXlrRcaVolumeLimit' => array('Limite de volume', 'Volume maximal autorisé en sortie. Modifiable seulement en mode « toutes les modifications ».'),
		'SettingsItemTagXLRRCAVolumePassthrough' => array('Transfert du volume', 'Le volume maximal de sortie du système ne peut plus être ajusté depuis le lecteur. Modifiable seulement en mode « toutes les modifications ».'),
		'SettingsItemTagXlrDacPolar' => array('Polarité XLR', 'Polarité de la sortie symétrique XLR : normale ou inversée.'),
		'SettingsItemTagSubSwitchEnable' => array('Caisson', 'Active ou coupe la sortie dédiée au caisson de basses.'),
		'SettingsItemTagSubOutputMode' => array('Mode caisson', 'Mode de fonctionnement de la sortie caisson de basses.'),
		'SettingsItemTagSubOutputVolumeOffset' => array('Niveau caisson', 'Niveau du caisson de basses, par pas de 0,5 dB.'),
		'SettingsItemTagSubOutputInvert' => array('Phase caisson', 'Phase de la sortie caisson, à accorder avec celle des enceintes.'),
		'SettingsItemTagSpdifOutputMode' => array('Mode SPDIF', 'Mode de la sortie numérique SPDIF (optique / coaxiale).'),
		'SettingsItemTagSpdifOutputDSD' => array('DSD SPDIF', 'Façon dont le DSD est envoyé sur la sortie SPDIF.'),
		'SettingsItemTagSpdifOutputpcm' => array('Fréquence max SPDIF', 'Fréquence d\'échantillonnage maximale envoyée sur la sortie SPDIF.'),
		'SettingsItemTagSpdifOutputBitDepth' => array('Profondeur max SPDIF', 'Profondeur de bits maximale envoyée sur la sortie SPDIF.'),
		'SettingsItemTagSpdifOutputContinuous' => array('Sortie continue', 'Garde la sortie numérique active pendant une pause ou un changement de piste, pour éviter les bruits de resynchronisation du DAC.'),
		'SettingsItemTagSpdifOutputSwitchLatency' => array('Délai de changement', 'Attente lors d\'un changement de fréquence d\'échantillonnage, pour éviter un claquement.'),
		'SettingsItemTagSPDIFVolumeSafe' => array('Seuil de protection', 'Volume plafonné quand la protection est activée. Modifiable seulement en mode « toutes les modifications ».'),
		'SettingsItemTagSPDIFVolumeSafeEnable' => array('Protection du volume', 'Active ou coupe la protection qui plafonne le volume pour protéger les enceintes. Modifiable seulement en mode « toutes les modifications ».'),
		'SettingsItemTagSPDIFVolumeLimit' => array('Limite de volume', 'Volume maximal autorisé en sortie. Modifiable seulement en mode « toutes les modifications ».'),
		'SettingsItemTagSPDIFVolumePassthrough' => array('Transfert du volume', 'Le volume maximal de sortie du système ne peut plus être ajusté depuis le lecteur. Modifiable seulement en mode « toutes les modifications ».'),
		'SettingsItemTagSpdifClockCompensation' => array('Compensation d\'horloge', 'Optimise la précision de l\'horloge pour un signal numérique plus stable.'),
		'SettingsItemTagUsbDacOutputVolume' => array('Volume USB', 'Façon dont le volume est géré vers le DAC USB.'),
		'SettingsItemTagUsbDacOutputDSD' => array('DSD USB', 'Façon dont le DSD est envoyé au DAC USB.'),
		'SettingsItemTagUsbDacPcmOutput' => array('Fréquence max USB', 'Fréquence PCM maximale envoyée au DAC USB. Effectif seulement avec le lecteur interne.'),
		'SettingsItemTagUsbDacDsdOutput' => array('DSD max USB', 'Débit DSD maximal pris en charge vers le DAC USB. Effectif seulement avec le lecteur interne.'),
		'SettingsItemTagUsbDacOutputSwitchLatency' => array('Délai de changement', 'Attente lors d\'un changement de fréquence d\'échantillonnage, pour éviter un claquement.'),
		'SettingsItemTagUSBVolumeSafe' => array('Seuil de protection', 'Volume plafonné quand la protection est activée. Modifiable seulement en mode « toutes les modifications ».'),
		'SettingsItemTagUSBVolumeSafeEnable' => array('Protection du volume', 'Active ou coupe la protection qui plafonne le volume pour protéger les enceintes. Modifiable seulement en mode « toutes les modifications ».'),
		'SettingsItemTagUSBVolumeLimit' => array('Limite de volume', 'Volume maximal autorisé en sortie. Modifiable seulement en mode « toutes les modifications ».'),
		'SettingsItemTagUSBVolumePassthrough' => array('Transfert du volume', 'Le volume maximal de sortie du système ne peut plus être ajusté depuis le lecteur. Modifiable seulement en mode « toutes les modifications ».'),
		'SettingsItemTagARCOutput' => array('Mode ARC', 'Mode de la sortie HDMI ARC / eARC.'),
		'SettingsItemTagAnalogInputSignalMode1' => array('Signal RCA 1', 'Mode du signal de l\'entrée analogique RCA 1 (niveau d\'entrée maximal : 2,5 Vrms). ADC : entrée analogique → ADC → DSP → sortie coaxiale ou analogique (le DSP s\'applique). Analogique : entrée analogique → R2R → sortie analogique (ni conversion ADC ni DSP).'),
		'SettingsItemTagAnalogInputSignalMode2' => array('Signal RCA 2', 'Mode du signal de l\'entrée analogique RCA 2 (niveau d\'entrée maximal : 2,5 Vrms). ADC : entrée analogique → ADC → DSP → sortie coaxiale ou analogique (le DSP s\'applique). Analogique : entrée analogique → R2R → sortie analogique (ni conversion ADC ni DSP).'),
		'SettingsItemTagAnalogInputSignalMode3' => array('Signal XLR', 'Mode du signal de l\'entrée analogique XLR (niveau d\'entrée maximal : 5 Vrms). ADC : entrée analogique → ADC → DSP → sortie coaxiale ou analogique (le DSP s\'applique). Analogique : entrée analogique → R2R → sortie analogique (ni conversion ADC ni DSP).'),
		'SettingsItemTagReplaygain' => array('ReplayGain', 'Égalise le volume des morceaux d\'après leurs balises ReplayGain. Effectif seulement avec le lecteur interne.'),
		'SettingsItemTagCDAutoPlay' => array('Lecture auto du CD', 'Lit automatiquement le CD dès qu\'il est détecté.'),
		'SettingsItemTagGallessnewPlay' => array('Lecture sans blanc', 'Gapless : supprime l\'écart entre deux pistes pour une lecture continue.'),
		'SettingsItemTagSeekZeroPlay' => array('Précédent = début', 'Après 5 secondes de lecture, « Précédent » revient au début du morceau au lieu de passer au morceau précédent.'),
		'SettingsItemTagAutoChangeSource' => array('Source automatique', 'Bascule automatiquement vers la source d\'entrée qui reçoit un signal.'),
		'SettingsItemTagAlbumSkipPlay' => array('Saut d\'album', 'En lecture séquentielle, comportement à la fin du dernier morceau d\'un album.'),
		'SettingsItemTagFolderSkipPlay' => array('Saut de dossier', 'En lecture séquentielle, comportement à la fin du dernier morceau d\'un dossier.'),
		'SettingsItemTagPlaylistSkipPlay' => array('Playlist suivante', 'Passe automatiquement à la playlist suivante de l\'appareil à la fin d\'une playlist.'),
		'SettingsItemTagPlayOpenDetail' => array('Écran de lecture', 'Ouvre l\'écran de lecture quand un morceau est lancé depuis la liste des pistes.'),
		'SettingsItemTagBootPlayMode' => array('Autoplay au démarrage', 'Ce que le lecteur lance tout seul à la mise en marche.'),
		'SettingsItemTagAutoOpenDetail' => array('Écran de lecture au démarrage', 'Ouvre l\'écran de lecture au démarrage (lecteur intégré, file d\'attente non vide).'),
		'SettingsItemTagAutoOpenVuTable' => array('VU-mètre au démarrage', 'Ouvre le VU-mètre au démarrage (lecteur intégré, file d\'attente non vide).'),
		'SettingsItemTagEOSEngine' => array('Moteur audio EOS', 'Sort la fréquence d\'échantillonnage d\'origine, sans conversion par le système.'),
	);
	/** Libellés courts des lignes d'un réglage composé (point de croisement, délais), par nom donné par le lecteur : [libellé court, explication] */
	const LIBELLES_LIGNES = array(
		'Point de croisement' => array('Croisement', 'Fréquence au-dessus de laquelle le caisson ne joue plus. À régler 10 à 20 Hz sous la limite basse des enceintes.'),
		'HPF pour caisson de basses' => array('Passe-haut enceintes', 'Filtre passe-haut appliqué aux enceintes quand le caisson est actif.'),
		'Enceinte principale' => array('Délai enceintes', 'Délai et distance d\'écoute de l\'enceinte principale, pour aligner le son avec le caisson.'),
		'Caisson de basses' => array('Délai caisson', 'Délai et distance du caisson de basses, pour l\'aligner avec les enceintes.'),
	);
	/** Choix retirés d'une liste : « Lire une playlist d'un appareil spécifié » demande une playlist (selectSongListId) que la fenêtre ne donne pas */
	const CHOIX_EXCLUS = array('SettingsItemTagBootPlayMode' => array(2));
	/** Valeurs essayées pour un interrupteur (« ?switch= ») : le format n'est dans aucun relevé, la première valeur relue décide */
	const FORMATS_INTERRUPTEUR = array('true' => array('true', 'false'), 'num' => array('1', '0'));

	/** Version du format d'une lecture gardée en cache : une lecture d'une version plus ancienne du plugin est relue au lieu d'être réutilisée */
	const FORMAT_LECTURE = 5;

	/** Mode « toutes les modifications » (niveau 2 de l'option d'équipement) pour l'appel en cours : les réglages hors liste fermée deviennent modifiables */
	private static $tout = false;

	/**
	 * Type de contrôle d'un réglage : liste fermée (MODIFIABLES) ; en mode « toutes les modifications », tout autre réglage simple de l'arbre
	 * (interrupteur, liste, curseur) sauf remise à zéro, effacement, formatage ou mise à jour. Les réglages composés (délais, croisement) restent en lecture seule.
	 * @param string $tag tag du réglage ; $option type d'option annoncé par le lecteur ; $nom titre annoncé
	 * @return string interrupteur|liste|pas ou '' (lecture seule)
	 */
	private static function typeEdition($tag, $option, $nom = '') {
		$attendu = array('interrupteur' => array(0), 'liste' => array(1, 5), 'pas' => array(7));
		if (isset(self::MODIFIABLES[$tag])) {
			return in_array($option, $attendu[self::MODIFIABLES[$tag]], true) ? self::MODIFIABLES[$tag] : '';
		}
		if (!self::$tout || $tag === '' || preg_match('/(reset|factory|clear|delete|format|upgrade|update)/i', $tag . ' ' . $nom) === 1) {
			return '';
		}
		foreach ($attendu as $type => $options) {
			if (in_array($option, $options, true)) {
				return $type;
			}
		}
		return '';
	}

	/** Réglages qui ne se règlent que si leur interrupteur est sur Oui : tag du réglage => tag de l'interrupteur (grisés sinon, en mode modification) */
	const DEPENDANCES = array(
		'SettingsItemTagSubOutputMode' => 'SettingsItemTagSubSwitchEnable', 'SettingsItemTagSubOutputVolumeOffset' => 'SettingsItemTagSubSwitchEnable', 'SettingsItemTagSubOutputInvert' => 'SettingsItemTagSubSwitchEnable',
		'SettingsItemTagXlrRcaVolumeSafe' => 'SettingsItemTagXlrRcaVolumeSafeEnable', 'SettingsItemTagSPDIFVolumeSafe' => 'SettingsItemTagSPDIFVolumeSafeEnable', 'SettingsItemTagUSBVolumeSafe' => 'SettingsItemTagUSBVolumeSafeEnable',
	);

	/** Listes de valeurs en dB montrées en curseur (positions : les choix du lecteur, rangés de la plus petite valeur à la plus grande) */
	const CURSEURS_LISTES = array('SettingsItemTagXLROutputBootVolume', 'SettingsItemTagXLROutputStupVolume');

	/** Caractéristiques des entrées, par type de source du DSP (relevées sur l'appli du lecteur) : explication affichée en info-bulle de l'entrée */
	const INFOS_ENTREES = array(
		'XMOS' => "Tout ce que le lecteur lit lui-même :\n• Streaming : TIDAL, Qobuz, Amazon Music, Apple Music, Deezer, IDAGIO, KKBOX, HIGHRESAUDIO, PrestoMusic, SoundCloud, etc.\n• Radios et podcasts : Internet Radio, TuneIn Radio, Calm Radio, Laut.fm, Podcasts, etc.\n• Fichiers : bibliothèque musicale locale, SMB, NFS, CD-ROM\n• Applications du lecteur (Spotify, Audials Play, Napster, Radio Paradise, BBC Sounds, etc.)\n• Stockages cloud et services de connexion musicale, etc.",
		'RCA' => 'Format maximal : PCM 24 bits, DoP64, 192 kHz.', 'RCA0' => 'Format maximal : PCM 24 bits, DoP64, 192 kHz.',
		'SPDIF' => 'Format maximal : PCM 24 bits, DoP64, 192 kHz.', 'SPDIF1' => 'Format maximal : PCM 24 bits, DoP64, 192 kHz.',
		'EARC' => 'Format maximal : PCM stéréo 24 bits, 192 kHz, sans DSD. Le mode ARC / eARC se règle dans Sorties numériques.',
		'USB' => 'Format maximal : PCM 32 bits, DSD512, 768 kHz.',
		'BT' => 'Format maximal : LDAC, aptX HD, aptX, AAC, 96 kHz.',
		'RCA_A' => 'Entrée analogique RCA : niveau d\'entrée maximal 2,5 Vrms. Mode ADC : ADC → DSP → sortie coaxiale ou analogique. Mode Analogique : R2R → sortie analogique, sans DSP (réglage dans l\'onglet Entrées).',
		'RCA_A2' => 'Entrée analogique RCA : niveau d\'entrée maximal 2,5 Vrms. Mode ADC : ADC → DSP → sortie coaxiale ou analogique. Mode Analogique : R2R → sortie analogique, sans DSP (réglage dans l\'onglet Entrées).',
		'XLR_A' => 'Entrée analogique XLR : niveau d\'entrée maximal 5 Vrms. Mode ADC : ADC → DSP → sortie coaxiale ou analogique. Mode Analogique : R2R → sortie analogique, sans DSP (réglage dans l\'onglet Entrées).',
	);

	/** Caractéristiques des sorties numériques de l'égaliseur, par type de source (relevées sur l'appli du lecteur) : seule la sortie OPT/COAX est connue */
	const INFOS_SORTIES = array(
		'SPDIFOUT' => 'Format maximal de la sortie optique / coaxiale : PCM 24 bits, 96 kHz.',
		'USBOUT' => 'Format maximal de la sortie USB DAC : PCM 32 bits, DSD512 natif, 768 kHz.',
	);

	/**
	 * Info-bulle de la sortie en cours (bandeau) : format et taux d'échantillonnage maximaux relevés sur l'appli du lecteur.
	 * @param string $nom nom de la sortie donné par le lecteur (« Sortie BAL-XLR », « Sortie RCA », « XLR/RCA », « Sortie OPT/COAX ») ; @return string '' si inconnue
	 */
	public static function infoSortie($nom) {
		$n = strtoupper((string) $nom);
		if (preg_match('/OPT|COAX/', $n) === 1) {
			return self::t('Format maximal de la sortie : PCM 24 bits, 96 kHz.');
		}
		if (strpos($n, 'USB') !== false) {
			return self::t('Format maximal de la sortie : PCM 32 bits, DSD512 natif, 768 kHz.');
		}
		if (preg_match('/XLR|RCA/', $n) === 1) {
			return self::t('Format maximal de la sortie : PCM 24 bits, DoP64, 192 kHz.');
		}
		return '';
	}

	/** Texte traduit (le français est la langue du code ; hors Jeedom, le texte est rendu tel quel) */
	private static function t($texte) {
		return function_exists('__') ? __($texte, __FILE__) : $texte;
	}

	/** Titres des onglets, dans l'ordre d'affichage */
	public static function titresOnglets() {
		return array('dsp' => self::t('DSP'), 'egaliseur' => self::t('Égaliseur'), 'caisson' => self::t('Caisson'), 'analogique' => self::t('Sortie analogique'),
			'numeriques' => self::t('Sorties numériques'), 'entrees' => self::t('Entrées'), 'lecture' => self::t('Lecture'));
	}

	/**
	 * Liste blanche : une adresse n'est appelée que si c'est une lecture (« …/get… ») de l'arbre des réglages ou du DSP,
	 * sans mot d'écriture, de remise à zéro ou de suppression.
	 * @param string $chemin adresse sans paramètres
	 * @return bool
	 */
	public static function cheminAutorise($chemin) {
		$chemin = (string) $chemin;
		if (preg_match('#^/(SystemSettings|ZidooMusicControl/v2|ControlCenter)/(?:[A-Za-z0-9_]+/)*get[A-Za-z0-9_]*$#', $chemin) !== 1) {
			return false;
		}
		$pos = strrpos($chemin, '/');
		// Dossiers : aucun mot d'écriture, sans tenir compte des majuscules ; nom de l'appel : mot en majuscule initiale (« Preset » reste permis)
		return preg_match('/(reset|delete|factory|clear|remove|save)/i', substr($chemin, 0, $pos)) !== 1
			&& preg_match('/(Reset|Delete|Factory|Clear|Remove|Save)/', substr($chemin, $pos + 1)) !== 1;
	}

	/**
	 * Appel en lecture seule : refuse toute adresse hors liste blanche.
	 * @param string $adresse adresse annoncée par le lecteur, avec ou sans paramètres (?type=1)
	 * @return array réponse JSON décodée
	 * @throws Exception adresse refusée ou erreur du lecteur
	 */
	public static function appeler($api, $adresse, $parametres = array()) {
		$morceaux = explode('?', (string) $adresse, 2);
		if (!self::cheminAutorise($morceaux[0])) {
			throw new Exception('Adresse non autorisée en lecture seule : ' . $morceaux[0]);
		}
		if (isset($morceaux[1])) {
			parse_str($morceaux[1], $deja);
			$parametres = array_merge($deja, $parametres);
		}
		return $api->requete($morceaux[0], $parametres);
	}

	/**
	 * Interrupteur intégré à un curseur (itemSettings de type interrupteur) : il reprend le titre du curseur.
	 * @return array|null l'interrupteur (option 0, son tag et son adresse), null s'il n'y en a pas
	 */
	private static function sousInterrupteur(array $item) {
		if (!isset($item['itemSettings']) || !is_array($item['itemSettings']) || !isset($item['itemSettings']['option']) || intval($item['itemSettings']['option']) !== 0) {
			return null;
		}
		$sous = $item['itemSettings'];
		if (empty($sous['title']) && isset($item['title'])) {
			$sous['title'] = $item['title'];
		}
		return $sous;
	}

	/**
	 * Items d'une page avec leurs interrupteurs intégrés (un curseur à interrupteur compte pour deux réglages).
	 * @param array $items items de la page ; @return array liste plate d'items
	 */
	private static function aplatir(array $items) {
		$plat = array();
		foreach ($items as $item) {
			if (!is_array($item)) {
				continue;
			}
			$plat[] = $item;
			$sous = self::sousInterrupteur($item);
			if ($sous !== null) {
				$plat[] = $sous;
			}
		}
		return $plat;
	}

	/**
	 * Valeur affichée d'un item de page d'options (le lecteur décrit chaque réglage par un type « option »).
	 * @param array $item item de la page d'options
	 * @return array lignes [nom, valeur, type (texte|oui|non|jauge), pct, info] ; vide si l'item n'est pas un réglage lisible
	 */
	public static function lignesItem(array $item) {
		// Curseur à interrupteur intégré (« Protection du volume ») : une ligne interrupteur, puis le curseur du seuil
		$sous = self::sousInterrupteur($item);
		if ($sous !== null) {
			$curseur = $item;
			unset($curseur['itemSettings']);
			$curseur['selectTitle'] = isset($item['currentTitle']) ? (string) $item['currentTitle'] : '';
			return array_merge(self::lignesItem($sous), self::lignesItem($curseur));
		}
		$nom = isset($item['title']) ? trim((string) $item['title']) : '';
		$info = isset($item['itemDescription']) ? trim((string) $item['itemDescription']) : '';
		$option = isset($item['option']) ? intval($item['option']) : -1;
		$tag = isset($item['tag']) ? (string) $item['tag'] : '';
		// Contrôle d'édition : seulement si le tag est dans la liste fermée ET que le type d'option correspond
		$edit = self::typeEdition($tag, $option, $nom);
		$ligne = function ($n, $valeur, $type = 'texte', $pct = null) use ($info, $tag, $edit, $item, $nom) {
			// Libellé court et explication obligatoire : dictionnaire du plugin, sinon nom et explication du lecteur, sinon explication générique
			$court = $n;
			$bulle = $info;
			if ($n === $nom && isset(self::LIBELLES[$tag])) {
				$court = self::t(self::LIBELLES[$tag][0]);
				$bulle = self::t(self::LIBELLES[$tag][1]);
			} elseif (isset(self::LIBELLES_LIGNES[$n])) {
				$court = self::t(self::LIBELLES_LIGNES[$n][0]);
				$bulle = self::t(self::LIBELLES_LIGNES[$n][1]);
			}
			if ($bulle === '') {
				$bulle = sprintf(self::t('Réglage « %s » du lecteur.'), $n);
			}
			return array('nom' => $court, 'complet' => $n, 'valeur' => $valeur, 'type' => $type, 'pct' => $pct, 'info' => $bulle, 'tag' => $tag, 'edit' => $edit,
				// Modifiable seulement en mode « toutes les modifications » : souligné en rouge pendant la modification
				'danger' => $edit !== '' && !isset(self::MODIFIABLES[$tag]),
				'etat' => !empty($item['switchStatus']), 'progress' => isset($item['currentProgress']) ? intval($item['currentProgress']) : 0, 'max' => isset($item['maxProgress']) ? intval($item['maxProgress']) : 0,
				'echelle' => self::echelle($item));
		};
		if ($nom === '' || in_array($option, array(4, 6), true)) {
			return array(); // 4 = action (reset…), 6 = luminosité
		}
		if ($option === 0) {
			$actif = !empty($item['switchStatus']);
			return array($ligne($nom, $actif ? self::t('Oui') : self::t('Non'), $actif ? 'oui' : 'non'));
		}
		if ($option === 1 || $option === 5) {
			return array($ligne($nom, isset($item['selectTitle']) ? (string) $item['selectTitle'] : '—'));
		}
		if ($option === 7) {
			$max = isset($item['maxProgress']) ? floatval($item['maxProgress']) : 0;
			$pct = $max > 0 && isset($item['currentProgress']) ? max(0, min(100, round(floatval($item['currentProgress']) * 100 / $max))) : null;
			$choix = isset($item['selectTitle']) ? trim((string) $item['selectTitle']) : '';
			$courant = isset($item['currentTitle']) ? trim((string) $item['currentTitle']) : '';
			// Jauge seulement si la valeur est celle du curseur ; un choix particulier (« Off ») s'affiche en texte seul
			$jauge = $pct !== null && ($choix === '' || $choix === $courant);
			return array($ligne($nom, $choix !== '' ? $choix : ($courant !== '' ? $courant : '—'), $jauge ? 'jauge' : 'texte', $pct));
		}
		if ($option === 3) {
			// Réglage composé : « Libellé:valeur » dans chaque objet (point de croisement…), ou texte résumé
			$lignes = array();
			foreach ($item as $cle => $objet) {
				if (is_array($objet) && substr((string) $cle, -3) === 'Obj' && isset($objet['currentTitle'])) {
					$morceaux = explode(':', (string) $objet['currentTitle'], 2);
					$lignes[] = $ligne(count($morceaux) === 2 ? trim($morceaux[0]) : $nom, trim(count($morceaux) === 2 ? $morceaux[1] : $morceaux[0]));
				}
			}
			if (count($lignes) === 0 && isset($item['selectTitle']) && trim((string) $item['selectTitle']) !== '') {
				$lignes[] = $ligne($nom, (string) $item['selectTitle']);
				// « Enceinte principale: délai de 0.0ms, distance de 300cm » : libellé avant les deux-points, valeur après
				foreach (array('mainDelayStr', 'subDelayStr') as $cle) {
					if (!empty($item[$cle])) {
						$morceaux = explode(':', (string) $item[$cle], 2);
						$lignes[] = $ligne(count($morceaux) === 2 ? trim($morceaux[0]) : $nom, trim(count($morceaux) === 2 ? $morceaux[1] : $morceaux[0]));
					}
				}
			}
			return $lignes;
		}
		return array();
	}

	/**
	 * Lit une page d'options (liste d'items) et la met en lignes.
	 * @return array lignes normalisées (voir lignesItem)
	 */
	public static function lignesPage($api, $adresse) {
		$page = self::appeler($api, $adresse);
		$lignes = array();
		foreach (isset($page['items']) && is_array($page['items']) ? $page['items'] : array() as $item) {
			if (is_array($item)) {
				$lignes = array_merge($lignes, self::lignesItem($item));
			}
		}
		return $lignes;
	}

	/**
	 * Courbe de réponse d'un profil telle que la trace l'appli du lecteur (getDSPConfigXY, lecture seule) : 400 points de 20 Hz à 19,6 kHz, gardés un sur deux.
	 * @param bool $dsp true : profil DSP ; false : profil d'égaliseur ; @return array points [log10 de la fréquence, gain en dB] ; vide si le lecteur ne répond pas
	 */
	private static function courbeProfil($api, $id, $dsp) {
		try {
			$rep = self::appeler($api, self::DSP_BASE . 'getDSPConfigXY', array('id' => intval($id), 'isOverLine' => 1, 'isDSP' => $dsp ? 1 : 0, 'isRight' => 0));
		} catch (Exception $e) {
			return array();
		}
		$liste = isset($rep['xyList'][0]) && is_array($rep['xyList'][0]) ? $rep['xyList'][0] : array();
		$points = array();
		foreach (array_values($liste) as $i => $p) {
			if (is_array($p) && isset($p['x']) && isset($p['y']) && ($i % 2 === 0 || $i === count($liste) - 1)) {
				$points[] = array(round(floatval($p['x']), 4), round(floatval($p['y']), 2));
			}
		}
		return count($points) >= 2 ? $points : array();
	}

	/**
	 * Profil d'origine du lecteur, que son appli ne laisse pas supprimer. Reconnu sans son nom, qui peut changer : « type » et « createTime » à 0 (un profil créé a type 1 et
	 * une date) ; sans ces champs, ou si aucun ne convient, le plus petit numéro. @param array $liste champ dspConfig de getDSPConfigList (DSP ou égaliseur) ; @return int|null son numéro
	 */
	public static function profilOriginal($liste) {
		$tous = array();
		$origine = array();
		foreach (is_array($liste) ? $liste : array() as $c) {
			if (!is_array($c) || !isset($c['id'])) {
				continue;
			}
			$tous[] = intval($c['id']);
			if ((isset($c['type']) && intval($c['type']) === 0) || (isset($c['createTime']) && floatval($c['createTime']) <= 0)) {
				$origine[] = intval($c['id']);
			}
		}
		return count($tous) === 0 ? null : min(count($origine) > 0 ? $origine : $tous);
	}

	/**
	 * Profils d'égaliseur / DSP : un profil par configuration, avec ses bandes GEQ et le nombre d'entrées ou de sorties qui l'utilisent.
	 * @param array $configs réponses getDSPConfigList (DSP) puis (égaliseur)
	 * @param array $sources entrées et sorties au format normaliserSources
	 * @return array profils [id, nom, type (DSP|EQ), gainMax, bandes[[freq, gain]], utilisePar, original (profil d'origine du lecteur, voir profilOriginal)]
	 */
	public static function normaliserProfils(array $configs, array $sources) {
		$profils = array();
		foreach (array('DSP' => 0, 'EQ' => 1) as $type => $rang) {
			$liste = isset($configs[$rang]['dspConfig']) && is_array($configs[$rang]['dspConfig']) ? $configs[$rang]['dspConfig'] : array();
			$original = self::profilOriginal($liste);
			foreach ($liste as $c) {
				if (!is_array($c) || !isset($c['id'])) {
					continue;
				}
				$bandes = array();
				$max = 0.0;
				foreach (isset($c['eqGeqGainBeans']) && is_array($c['eqGeqGainBeans']) ? $c['eqGeqGainBeans'] : array() as $b) {
					if (is_array($b) && isset($b['freq']) && isset($b['gain'])) {
						$bandes[] = array(floatval($b['freq']), floatval($b['gain']));
						$max = max($max, floatval($b['gain']));
					}
				}
				// Filtres actifs du profil : graphique (GEQ, 15 bandes) et paramétrique (PEQ, au moins une bande réglée)
				$peqActif = false;
				foreach (isset($c['audioTunningEQList']) && is_array($c['audioTunningEQList']) ? $c['audioTunningEQList'] : array() as $f) {
					if (is_array($f) && empty($f['bypass']) && isset($f['gain']) && floatval($f['gain']) != 0) {
						$peqActif = true;
					}
				}
				$nombre = 0;
				foreach ($sources as $s) {
					if ($s['eqId'] === intval($c['id'])) {
						$nombre++;
					}
				}
				$profils[] = array('id' => intval($c['id']), 'nom' => isset($c['name']) ? (string) $c['name'] : ('#' . intval($c['id'])), 'type' => $type,
					'gainMax' => $max, 'bandes' => $bandes, 'utilisePar' => $nombre, 'original' => intval($c['id']) === $original,
					'geq' => $type === 'EQ' && !empty($c['enableGeq']), 'peq' => !empty($c['enableEQ']) && $peqActif);
			}
		}
		return $profils;
	}

	/**
	 * Entrées (DSP) ou sorties numériques (égaliseur) et leur profil.
	 * @param array $reponse réponse getDSPSourceInList
	 * @return array [id, eqId, nom, actif, profil, type (sourceType du lecteur)]
	 */
	public static function normaliserSources($reponse) {
		$sources = array();
		foreach (isset($reponse['eqSourceList']) && is_array($reponse['eqSourceList']) ? $reponse['eqSourceList'] : array() as $s) {
			if (is_array($s) && isset($s['id'])) {
				$sources[] = array('id' => intval($s['id']), 'eqId' => isset($s['eqId']) ? intval($s['eqId']) : 0, 'nom' => isset($s['name']) ? (string) $s['name'] : '',
					'actif' => !empty($s['enable']) && $s['enable'] !== 'false', 'profil' => isset($s['configName']) ? (string) $s['configName'] : '',
					'type' => isset($s['sourceType']) ? (string) $s['sourceType'] : '');
			}
		}
		return $sources;
	}

	/**
	 * Lit tous les réglages avancés (une dizaine d'appels en lecture seule). Une page illisible n'empêche pas les autres.
	 * @param eversoloApi $api lecteur
	 * @return array lu (horodatage), onglets[id => [titre, sections[[titre, lignes]]]], dsp[entrees, sorties, profils, courant, courantEq], erreurs
	 */
	public static function lire($api, $tout = false) {
		self::$tout = (bool) $tout;
		$resultat = array('lu' => time(), 'tout' => (bool) $tout, 'format' => self::FORMAT_LECTURE, 'onglets' => array(), 'dsp' => array('entrees' => array(), 'sorties' => array(), 'profils' => array(), 'courant' => 0, 'courantEq' => 0), 'erreurs' => 0);
		$titres = self::titresOnglets();
		foreach ($titres as $id => $titre) {
			$resultat['onglets'][$id] = array('titre' => $titre, 'sections' => array());
		}
		try {
			$arbre = self::appeler($api, self::ARBRE);
		} catch (Exception $e) {
			$resultat['erreurs']++;
			$arbre = array();
		}
		// Index des items de l'arbre par tag, et section « play » : réglages de lecture lus directement dans l'arbre
		$items = array();
		foreach (isset($arbre['settings']) && is_array($arbre['settings']) ? $arbre['settings'] : array() as $rubrique) {
			foreach (isset($rubrique['items']) && is_array($rubrique['items']) ? $rubrique['items'] : array() as $item) {
				if (is_array($item) && isset($item['tag'])) {
					$items[(string) $item['tag']] = $item;
				}
			}
			if (isset($rubrique['tag']) && $rubrique['tag'] === 'play') {
				$lignes = array();
				foreach ($rubrique['items'] as $item) {
					if (is_array($item)) {
						$lignes = array_merge($lignes, self::lignesItem($item));
					}
				}
				$resultat['onglets']['lecture']['sections'][] = array('titre' => '', 'lignes' => $lignes);
			}
		}
		foreach (self::ONGLETS as $id => $tags) {
			foreach ($tags as $tag) {
				if (!isset($items[$tag])) {
					continue;
				}
				$item = $items[$tag];
				$lignes = array();
				try {
					if (intval($item['option']) === 3 && !empty($item['url'])) {
						$lignes = self::lignesPage($api, $item['url']);
					} else {
						$lignes = self::lignesItem($item); // liste simple (mode ARC)
					}
				} catch (Exception $e) {
					$resultat['erreurs']++;
				}
				// Une seule page dans l'onglet : pas de titre de section ; plusieurs : le titre de la page
				$resultat['onglets'][$id]['sections'][] = array('titre' => count($tags) > 1 ? (string) $item['title'] : '', 'lignes' => $lignes);
			}
		}
		// Entrées affichées dans les listes du lecteur (onglet Entrées)
		try {
			$affichees = self::entreesAffichees($api);
			if (count($affichees) > 0) {
				$lignes = array();
				foreach ($affichees as $e) {
					$lignes[] = array('nom' => $e['nom'], 'valeur' => $e['fixe'] ? self::t('Toujours') : ($e['affichee'] ? self::t('Oui') : self::t('Non')), 'type' => $e['fixe'] ? 'texte' : ($e['affichee'] ? 'oui' : 'non'), 'pct' => null,
						'info' => $e['fixe'] ? self::t('Le lecteur interne reste toujours affiché.') : self::t('Oui : l\'entrée apparaît dans les listes du lecteur et du plugin. Non : elle est masquée (comme « Choisir la source à afficher » de l\'appli) ; la masquer ne la désactive pas.'), 'tag' => 'src:' . $e['tag'], 'edit' => $e['fixe'] ? '' : 'interrupteur', 'etat' => $e['affichee'], 'progress' => 0, 'max' => 0);
				}
				$resultat['onglets']['entrees']['sections'][] = array('titre' => self::t('Entrées affichées dans les listes du lecteur'), 'lignes' => $lignes);
			}
		} catch (Exception $e) {
			$resultat['erreurs']++;
		}
		// DSP / égaliseur
		$dsp = &$resultat['dsp'];
		$appels = array('entrees' => array('getDSPSourceInList', array('isDSP' => 1)), 'sorties' => array('getDSPSourceInList', array('isDSP' => 0)),
			'configDsp' => array('getDSPConfigList', array('limit' => 50, 'offset' => 0, 'isDSP' => 'true', 'isPEQDrc' => 'false')),
			'configEq' => array('getDSPConfigList', array('limit' => 50, 'offset' => 0, 'isDSP' => 'false', 'isPEQDrc' => 'false')),
			'courant' => array('getDSPCurrentSource', array('isDSP' => 'true')));
		$r = array();
		foreach ($appels as $cle => $appel) {
			try {
				$r[$cle] = self::appeler($api, self::DSP_BASE . $appel[0], $appel[1]);
			} catch (Exception $e) {
				$r[$cle] = array();
				$resultat['erreurs']++;
			}
		}
		$dsp['entrees'] = self::normaliserSources($r['entrees']);
		$dsp['sorties'] = self::normaliserSources($r['sorties']);
		$dsp['profils'] = self::normaliserProfils(array($r['configDsp'], $r['configEq']), array_merge($dsp['entrees'], $dsp['sorties']));
		// Courbe de réponse de chaque profil, calculée par le lecteur (filtres, passe-haut/bas, compresseur compris) ; à défaut, les 15 bandes GEQ
		// Profil DSP : toujours (la courbe du lecteur réunit tous ses filtres) ; profil d'égaliseur : seulement si son paramétrique est actif (le graphique se trace avec ses 15 bandes)
		foreach ($dsp['profils'] as $i => $profil) {
			if ($profil['type'] !== 'DSP' && !$profil['peq']) {
				continue;
			}
			$courbe = self::courbeProfil($api, $profil['id'], $profil['type'] === 'DSP');
			if ($courbe !== array()) {
				$dsp['profils'][$i]['courbe'] = $courbe;
				$dsp['profils'][$i]['gainMax'] = $profil['type'] === 'DSP' ? max(array_column($courbe, 1)) : max($profil['gainMax'], max(array_column($courbe, 1)));
			}
		}
		$dsp['courant'] = isset($r['courant']['dspSource']['id']) ? intval($r['courant']['dspSource']['id']) : 0;
		$dsp['courantEq'] = isset($r['courant']['dspSource']['eqId']) ? intval($r['courant']['dspSource']['eqId']) : (isset($r['courant']['dspConfig']['id']) ? intval($r['courant']['dspConfig']['id']) : 0);
		return $resultat;
	}

	/**
	 * Entrées du lecteur avec leur état affiché / masqué (choix « source à afficher » de l'appli), lu sur getInputAndOutputList?ignoreHide=1.
	 * @return array liste de [tag, nom, affichee (bool), fixe (bool : lecteur interne)] ; vide si le lecteur ne sait pas masquer ses entrées
	 */
	public static function entreesAffichees($api) {
		$r = $api->getEntreesAvecMasquees();
		if (empty($r['isSupportHideInput']) || !isset($r['inputData']) || !is_array($r['inputData'])) {
			return array();
		}
		$masquees = json_decode(isset($r['hideInputTag']) ? (string) $r['hideInputTag'] : '[]', true);
		$masquees = is_array($masquees) ? $masquees : array();
		$liste = array();
		foreach ($r['inputData'] as $e) {
			if (!is_array($e) || !isset($e['tag']) || preg_match('/^[A-Za-z0-9_]{1,20}$/', (string) $e['tag']) !== 1) {
				continue;
			}
			$liste[] = array('tag' => (string) $e['tag'], 'nom' => isset($e['name']) ? (string) $e['name'] : (string) $e['tag'],
				'affichee' => !in_array((string) $e['tag'], $masquees, true), 'fixe' => (string) $e['tag'] === self::ENTREE_FIXE);
		}
		return $liste;
	}

	/** Entrée qui ne peut jamais être masquée (lecteur interne) */
	const ENTREE_FIXE = 'XMOS';

	/**
	 * Affiche ou masque une entrée dans les listes du lecteur (editInputSource, relevé) ; le tag doit être dans la liste lue sur le lecteur,
	 * jamais le lecteur interne. Relit ensuite l'état.
	 * @return array ok, reel[texte, index, etat, progress], format, message ; @throws Exception entrée inconnue ou fixe
	 */
	private static function ecrireEntreeAffichee($api, $tag, $valeur) {
		$veut = ($valeur === 'on');
		$trouvee = null;
		foreach (self::entreesAffichees($api) as $e) {
			if ($e['tag'] === $tag) {
				$trouvee = $e;
			}
		}
		if ($trouvee === null) {
			throw new Exception('Entrée absente du lecteur : ' . $tag);
		}
		if ($trouvee['fixe']) {
			throw new Exception('Entrée non modifiable : ' . $tag);
		}
		$api->afficherEntree($tag, $veut);
		$etat = $veut;
		foreach (self::entreesAffichees($api) as $e) {
			if ($e['tag'] === $tag) {
				$etat = $e['affichee'];
			}
		}
		$ok = $etat === $veut;
		return array('ok' => $ok, 'reel' => array('texte' => $etat ? self::t('Oui') : self::t('Non'), 'index' => -1, 'etat' => $etat, 'progress' => 0), 'format' => 'true',
			'message' => $ok ? '' : self::t('Le lecteur n\'a pas pris la valeur demandée.'));
	}

	/**
	 * Liste blanche des écritures : « …/set… » des réglages audio ou de lecture seulement, sans mot de remise à zéro, d'effacement,
	 * de sauvegarde ou de mise à jour. Jamais le DSP ni le général.
	 * @param string $chemin adresse sans paramètres
	 * @return bool
	 */
	public static function cheminEcritureAutorise($chemin) {
		$chemin = (string) $chemin;
		if (preg_match('#^/SystemSettings/(?:audioSettings|playSettings)/(?:[A-Za-z0-9_]+/)*set[A-Za-z0-9_]*$#', $chemin) !== 1) {
			return false;
		}
		$pos = strrpos($chemin, '/');
		return preg_match('/(reset|delete|factory|clear|remove|save|update|upgrade|format)/i', substr($chemin, 0, $pos)) !== 1
			&& preg_match('/(Reset|Delete|Factory|Clear|Remove|Save|Update|Upgrade|Format)/', substr($chemin, $pos + 1)) !== 1;
	}

	/**
	 * Retrouve un réglage dans l'arbre du lecteur (ou dans la page d'options qui le contient) par son tag.
	 * @return array [item, adresse de la page qui le contient ('' = arbre)] ; null si le lecteur ne l'annonce pas
	 */
	private static function trouverItem($api, $tag) {
		$arbre = self::appeler($api, self::ARBRE);
		$pages = array();
		$tagsPages = array();
		foreach (self::ONGLETS as $liste) {
			$tagsPages = array_merge($tagsPages, $liste);
		}
		foreach (isset($arbre['settings']) && is_array($arbre['settings']) ? $arbre['settings'] : array() as $rubrique) {
			foreach (isset($rubrique['items']) && is_array($rubrique['items']) ? $rubrique['items'] : array() as $item) {
				if (!is_array($item) || !isset($item['tag'])) {
					continue;
				}
				if ($item['tag'] === $tag) {
					return array($item, '');
				}
				if (intval($item['option']) === 3 && !empty($item['url']) && in_array($item['tag'], $tagsPages, true)) {
					$pages[] = (string) $item['url'];
				}
			}
		}
		foreach ($pages as $adresse) {
			$page = self::appeler($api, $adresse);
			foreach (self::aplatir(isset($page['items']) && is_array($page['items']) ? $page['items'] : array()) as $item) {
				if (isset($item['tag']) && $item['tag'] === $tag) {
					return array($item, $adresse);
				}
			}
		}
		return null;
	}

	/**
	 * Valeur actuelle d'un réglage lue sur le lecteur (relecture après écriture).
	 * @param array $item item trouvé par trouverItem ; $adresse page qui le contient
	 * @return array texte (valeur affichée), index (liste), etat (interrupteur), progress (curseur)
	 */
	private static function valeurActuelle($api, $tag, array $item, $adresse) {
		$reel = array('texte' => '', 'index' => -1, 'etat' => false, 'progress' => 0);
		$type = self::typeEdition($tag, isset($item['option']) ? intval($item['option']) : -1, isset($item['title']) ? (string) $item['title'] : '');
		if ($type === 'liste') {
			$page = self::appeler($api, (string) $item['url']);
			$reel['index'] = isset($page['currentIndex']) ? intval($page['currentIndex']) : -1;
			foreach (isset($page['data']) && is_array($page['data']) ? $page['data'] : array() as $d) {
				if (isset($d['index']) && intval($d['index']) === $reel['index']) {
					$reel['texte'] = (string) $d['title'];
				}
			}
			return $reel;
		}
		// Interrupteur ou curseur : on relit la page (ou l'arbre) qui porte le réglage
		$trouve = self::trouverItemDans($api, $tag, $adresse);
		if ($trouve === null) {
			throw new Exception('Réglage introuvable à la relecture');
		}
		$lignes = self::lignesDuTag($trouve, $tag);
		$reel['etat'] = !empty($trouve['switchStatus']);
		$reel['progress'] = isset($trouve['currentProgress']) ? intval($trouve['currentProgress']) : 0;
		$reel['texte'] = isset($lignes[0]) ? (string) $lignes[0]['valeur'] : '';
		return $reel;
	}

	/**
	 * Lignes d'un item qui portent le tag demandé (un curseur à interrupteur intégré donne deux lignes de tags différents).
	 * @return array lignes normalisées (voir lignesItem)
	 */
	private static function lignesDuTag(array $item, $tag) {
		return array_values(array_filter(self::lignesItem($item), function ($l) use ($tag) {
			return $l['tag'] === $tag;
		}));
	}

	/** Relit un item dans sa page ($adresse) ou dans l'arbre ($adresse vide), sans reparcourir toutes les pages */
	private static function trouverItemDans($api, $tag, $adresse) {
		if ($adresse === '') {
			$arbre = self::appeler($api, self::ARBRE);
			foreach (isset($arbre['settings']) && is_array($arbre['settings']) ? $arbre['settings'] : array() as $rubrique) {
				foreach (isset($rubrique['items']) && is_array($rubrique['items']) ? $rubrique['items'] : array() as $item) {
					if (is_array($item) && isset($item['tag']) && $item['tag'] === $tag) {
						return $item;
					}
				}
			}
			return null;
		}
		$page = self::appeler($api, $adresse);
		foreach (self::aplatir(isset($page['items']) && is_array($page['items']) ? $page['items'] : array()) as $item) {
			if (isset($item['tag']) && $item['tag'] === $tag) {
				return $item;
			}
		}
		return null;
	}

	/**
	 * Choix proposés par une liste modifiable (lus à l'ouverture de la liste, pas à chaque ouverture de la fenêtre).
	 * @return array courant (index), choix[[index, titre]]
	 * @throws Exception réglage non modifiable, absent ou illisible
	 */
	public static function choix($api, $tag, $tout = false) {
		self::$tout = (bool) $tout;
		$trouve = self::trouverItem($api, $tag);
		if ($trouve === null || empty($trouve[0]['url'])) {
			throw new Exception('Réglage absent du lecteur : ' . $tag);
		}
		if (self::typeEdition($tag, intval($trouve[0]['option']), isset($trouve[0]['title']) ? (string) $trouve[0]['title'] : '') !== 'liste') {
			throw new Exception('Réglage non modifiable : ' . $tag);
		}
		$page = self::appeler($api, (string) $trouve[0]['url']);
		$exclus = isset(self::CHOIX_EXCLUS[$tag]) ? self::CHOIX_EXCLUS[$tag] : array();
		$choix = array();
		foreach (isset($page['data']) && is_array($page['data']) ? $page['data'] : array() as $d) {
			if (is_array($d) && isset($d['index']) && !in_array(intval($d['index']), $exclus, true)) {
				$choix[] = array('index' => intval($d['index']), 'titre' => isset($d['title']) ? (string) $d['title'] : (string) $d['index']);
			}
		}
		return array('courant' => isset($page['currentIndex']) ? intval($page['currentIndex']) : -1, 'choix' => $choix);
	}

	/**
	 * Écrit un réglage de la liste fermée, puis le relit sur le lecteur.
	 * Liste : $valeur = index d'un choix annoncé par le lecteur. Interrupteur : 'on' ou 'off'. Curseur : index entre 0 et le maximum du lecteur.
	 * @param string $format format d'interrupteur essayé en premier (clé de FORMATS_INTERRUPTEUR) ; $tout true : mode « toutes les modifications »
	 * @return array ok (la valeur relue est celle demandée), reel[texte, index, etat, progress], format (celui qui a marché), message
	 * @throws Exception réglage non modifiable, absent, valeur refusée ou adresse hors liste blanche
	 */
	public static function ecrire($api, $tag, $valeur, $format = 'true', $tout = false) {
		self::$tout = (bool) $tout;
		// Choix des entrées affichées (tag « src:<entrée> »)
		if (strpos((string) $tag, 'src:') === 0) {
			return self::ecrireEntreeAffichee($api, substr((string) $tag, 4), $valeur);
		}
		$trouve = self::trouverItem($api, $tag);
		if ($trouve === null) {
			throw new Exception('Réglage absent du lecteur : ' . $tag);
		}
		$item = $trouve[0];
		$type = self::typeEdition($tag, intval($item['option']), isset($item['title']) ? (string) $item['title'] : '');
		if ($type === '') {
			throw new Exception('Réglage non modifiable : ' . $tag);
		}
		$adresse = $trouve[1];
		if (self::lignesDuTag($item, $tag) === array() || self::lignesDuTag($item, $tag)[0]['edit'] !== $type) {
			throw new Exception('Type de réglage inattendu : ' . $tag);
		}
		$formatUtilise = $format;
		if ($type === 'liste') {
			$index = intval($valeur);
			$page = self::appeler($api, (string) $item['url']);
			$exclus = isset(self::CHOIX_EXCLUS[$tag]) ? self::CHOIX_EXCLUS[$tag] : array();
			$autorises = array();
			foreach (isset($page['data']) && is_array($page['data']) ? $page['data'] : array() as $d) {
				if (is_array($d) && isset($d['index']) && !in_array(intval($d['index']), $exclus, true)) {
					$autorises[] = intval($d['index']);
				}
			}
			if (!in_array($index, $autorises, true)) {
				throw new Exception('Choix refusé pour ' . $tag);
			}
			self::envoyer($api, isset($page['url']) ? (string) $page['url'] : '', 'index', $index);
			$attendu = $index;
		} elseif ($type === 'pas') {
			$index = intval($valeur);
			$max = isset($item['maxProgress']) ? intval($item['maxProgress']) : 0;
			if ($index < 0 || $index > $max) {
				throw new Exception('Valeur hors limites pour ' . $tag);
			}
			self::envoyer($api, isset($item['url']) ? (string) $item['url'] : '', 'index', $index);
			$attendu = $index;
		} else {
			$veut = ($valeur === 'on');
			$attendu = $veut;
			$ordre = array_unique(array($format, 'true', 'num'));
			foreach ($ordre as $essai) {
				$formatUtilise = $essai;
				try {
					self::envoyer($api, isset($item['url']) ? (string) $item['url'] : '', 'switch', self::FORMATS_INTERRUPTEUR[$essai][$veut ? 0 : 1]);
				} catch (Exception $e) {
					if ($e->getCode() === 0 && strpos($e->getMessage(), 'Adresse') === 0) {
						throw $e; // adresse refusée par la liste blanche : on s'arrête
					}
					continue; // le lecteur a refusé ce format (statut d'erreur) : l'autre est essayé
				}
				$actuel = self::valeurActuelle($api, $tag, $item, $adresse);
				if ($actuel['etat'] === $veut) {
					break;
				}
			}
		}
		$reel = self::valeurActuelle($api, $tag, $item, $adresse);
		$ok = ($type === 'interrupteur') ? ($reel['etat'] === $attendu) : (($type === 'liste') ? $reel['index'] === $attendu : $reel['progress'] === $attendu);
		return array('ok' => $ok, 'reel' => $reel, 'format' => $formatUtilise,
			'message' => $ok ? '' : self::t('Le lecteur n\'a pas pris la valeur demandée.'));
	}

	/**
	 * Envoie une écriture : l'adresse annoncée par le lecteur est vérifiée contre la liste blanche des écritures.
	 * @param string $adresse adresse annoncée, terminée par « ?index= » ou « ?switch= » ; $parametre nom du paramètre attendu
	 * @throws Exception adresse hors liste blanche ou refus du lecteur
	 */
	private static function envoyer($api, $adresse, $parametre, $valeur) {
		$morceaux = explode('?', $adresse, 2);
		// L'adresse peut porter des paramètres fixes avant celui qu'on écrit (« …?type=1&index= » pour les signaux d'entrée) : lettres, chiffres et _ seulement
		$requete = isset($morceaux[1]) ? $morceaux[1] : '';
		if (!self::cheminEcritureAutorise($morceaux[0]) || preg_match('/^((?:[A-Za-z0-9_]+=[A-Za-z0-9_]+&)*)' . preg_quote($parametre, '/') . '=$/', $requete, $trouve) !== 1) {
			throw new Exception('Adresse d\'écriture non autorisée : ' . $morceaux[0]);
		}
		$parametres = array();
		if ($trouve[1] !== '') {
			parse_str(rtrim($trouve[1], '&'), $parametres);
		}
		$parametres[$parametre] = $valeur;
		return $api->requete($morceaux[0], $parametres);
	}

	/** Seule écriture DSP autorisée : activer ou couper le DSP d'une entrée / choisir son profil. Jamais addDSPConfig, saveDSPConfig ni suppression. */
	const CHEMIN_DSP_ECRITURE = '/ZidooMusicControl/v2/setDSPSource';

	/**
	 * Liste blanche des écritures DSP : l'adresse exacte de setDSPSource, rien d'autre.
	 * @param string $chemin adresse sans paramètres ; @return bool
	 */
	public static function cheminDspEcritureAutorise($chemin) {
		return (string) $chemin === self::CHEMIN_DSP_ECRITURE;
	}

	/**
	 * Entrées (DSP) ou sorties numériques (égaliseur) du lecteur et identifiants des profils existants.
	 * @param bool $dsp true : entrées DSP ; false : sorties numériques (égaliseur)
	 * @return array sources (format normaliserSources), profils[id => nom], numéro du profil d'origine (profilOriginal)
	 */
	private static function lireSourcesEtProfils($api, $dsp) {
		$sources = self::normaliserSources(self::appeler($api, self::DSP_BASE . 'getDSPSourceInList', array('isDSP' => $dsp ? 1 : 0)));
		$configs = self::appeler($api, self::DSP_BASE . 'getDSPConfigList', array('limit' => 50, 'offset' => 0, 'isDSP' => $dsp ? 'true' : 'false', 'isPEQDrc' => 'false'));
		$profils = array();
		$liste = isset($configs['dspConfig']) && is_array($configs['dspConfig']) ? $configs['dspConfig'] : array();
		foreach ($liste as $c) {
			if (is_array($c) && isset($c['id'])) {
				$profils[intval($c['id'])] = isset($c['name']) ? (string) $c['name'] : ('#' . intval($c['id']));
			}
		}
		return array($sources, $profils, self::profilOriginal($liste));
	}

	/**
	 * Lot C : active ou coupe le DSP d'une entrée et/ou change son profil (setDSPSource), puis relit l'entrée.
	 * Le type de source vient du lecteur (jamais du navigateur) ; le profil doit exister sur le lecteur ; une valeur non fournie (null) garde l'état actuel.
	 * @param bool $dsp true : entrées DSP ; false : sorties numériques ; $id identifiant de la source ; $actif true/false/null ; $eqId profil ou null
	 * @return array ok, reel[actif, eqId, profil], message
	 * @throws Exception source ou profil inconnus, profil manquant ou adresse hors liste blanche
	 */
	public static function dspEcrire($api, $dsp, $id, $actif = null, $eqId = null) {
		list($sources, $profils) = self::lireSourcesEtProfils($api, $dsp);
		$source = null;
		foreach ($sources as $s) {
			if ($s['id'] === intval($id)) {
				$source = $s;
			}
		}
		if ($source === null || preg_match('/^[A-Za-z0-9_]{1,24}$/', $source['type']) !== 1) {
			throw new Exception('Entrée inconnue du lecteur : ' . intval($id));
		}
		$eqVoulu = $eqId === null ? $source['eqId'] : intval($eqId);
		$actifVoulu = $actif === null ? $source['actif'] : (bool) $actif;
		if (!isset($profils[$eqVoulu])) {
			throw new Exception($eqId === null ? 'Choisissez d\'abord un profil pour cette entrée' : 'Profil inconnu du lecteur : ' . $eqVoulu);
		}
		if (!self::cheminDspEcritureAutorise(self::CHEMIN_DSP_ECRITURE)) {
			throw new Exception('Adresse d\'écriture non autorisée : ' . self::CHEMIN_DSP_ECRITURE);
		}
		$api->requete(self::CHEMIN_DSP_ECRITURE, array('id' => $source['id'], 'sourceType' => $source['type'], 'enable' => $actifVoulu ? 1 : 0, 'eqId' => $eqVoulu, 'isDSP' => $dsp ? 1 : 0));
		list($apres) = self::lireSourcesEtProfils($api, $dsp);
		$reel = array('actif' => null, 'eqId' => null, 'profil' => '');
		foreach ($apres as $s) {
			if ($s['id'] === $source['id']) {
				$reel = array('actif' => $s['actif'], 'eqId' => $s['eqId'], 'profil' => $s['profil']);
			}
		}
		$ok = $reel['actif'] === $actifVoulu && $reel['eqId'] === $eqVoulu;
		return array('ok' => $ok, 'reel' => $reel, 'message' => $ok ? '' : self::t('Le lecteur n\'a pas pris la valeur demandée.'));
	}

	/** Adresses d'édition des profils : liste blanche exacte, jamais de remise à zéro ni d'usine */
	const ADRESSES_PROFILS = array('addDSPConfig', 'renameDSPConfig', 'deleteDSPConfig', 'setDSPPresetEQ', 'saveDSPConfig', 'changeDSPDelayValue');

	/** Préréglages de courbe du lecteur (getDSPPresetList), par numéro : Flat à Treble Reducer */
	const PRESETS = array('Flat', 'Pop', 'Dance', 'Blues', 'Classical', 'Jazz', 'Slow song', 'Electronic music', 'Rock', 'Country', 'Vocals', 'Acoustic', 'Deep', 'Game', 'Hip-Hop', 'Latin', 'Loudness', 'Lounge', 'Piano', 'Bass Booster', 'Bass Reducer', 'Treble Booster', 'Treble Reducer');

	/** Dossier des sauvegardes de profils (remplaçable par les tests) */
	public static $dossierSauvegardes = null;

	/**
	 * Liste blanche des écritures de profils : adresse exacte parmi ADRESSES_PROFILS.
	 * @param string $chemin adresse sans paramètres ; @return bool
	 */
	public static function cheminProfilEcritureAutorise($chemin) {
		foreach (self::ADRESSES_PROFILS as $a) {
			if ((string) $chemin === self::DSP_BASE . $a) {
				return true;
			}
		}
		return false;
	}

	/** Nom de profil valide : 1 à 24 caractères (lettres, chiffres, espace, _ - . ( ) +), sans espace en bout ; @return string nom nettoyé ou '' */
	public static function nomProfilValide($nom) {
		$nom = trim((string) $nom);
		return preg_match('/^[\p{L}\p{N} _\-\.\(\)\+]{1,24}$/u', $nom) === 1 ? $nom : '';
	}

	/**
	 * Sauvegarde le profil tel que le lecteur le donne (getDSPConfig) avant toute modification ; garde les 40 plus récentes.
	 * @return string nom du fichier de sauvegarde, '' si le lecteur ne donne pas le profil
	 */
	private static function sauvegarderProfil($api, $dsp, $id) {
		try {
			$rep = self::appeler($api, self::DSP_BASE . 'getDSPConfig', array('id' => $id));
		} catch (Exception $e) {
			return '';
		}
		if (!is_array($rep) || !isset($rep['dspConfig'])) {
			return '';
		}
		$dossier = self::$dossierSauvegardes !== null ? self::$dossierSauvegardes : dirname(__DIR__, 2) . '/data/eversolo/sauvegardes';
		if (!is_dir($dossier) && !@mkdir($dossier, 0775, true)) {
			return '';
		}
		$fichier = 'profil-' . ($dsp ? 'dsp' : 'eq') . '-' . intval($id) . '-' . date('Ymd-His') . '-' . sprintf('%03d', intval(microtime(true) * 1000) % 1000) . '.json';
		if (@file_put_contents($dossier . '/' . $fichier, json_encode($rep['dspConfig'], JSON_UNESCAPED_UNICODE)) === false) {
			return '';
		}
		$anciens = glob($dossier . '/profil-*.json');
		if (is_array($anciens) && count($anciens) > 40) {
			// De la plus ancienne à la plus récente, d'après la date du nom ; l'ordre alphabétique effaçait d'abord les profils DSP, même la copie qui venait d'être faite
			$date = function ($f) { return preg_match('/(\d{8}-\d{6}(-\d{3})?)\.json$/', $f, $m) === 1 ? $m[1] : ''; };
			usort($anciens, function ($a, $b) use ($date) { return strcmp($date($a), $date($b)); });
			foreach (array_slice($anciens, 0, count($anciens) - 40) as $vieux) {
				@unlink($vieux);
			}
		}
		return $fichier;
	}

	/**
	 * Édition des profils : créer, renommer, appliquer un préréglage, supprimer. Profil et type vérifiés contre la liste du lecteur,
	 * sauvegarde du profil avant renommage, préréglage et suppression ; la suppression exige le niveau 2, un autre profil que celui d'origine, un profil sans entrée et le nom retapé.
	 * @param string $action ajouter|renommer|preset|supprimer ; bool $dsp ; int $id profil (inutile pour ajouter) ; $nom ; int $preset 0 à 22 ; $confirmation nom retapé ; int $niveau 1 ou 2
	 * @return array ok, profils[id => nom], sauvegarde (fichier), message
	 * @throws Exception action ou profil inconnus, nom invalide, niveau insuffisant, profil utilisé
	 */
	public static function profilEcrire($api, $action, $dsp, $id = 0, $nom = '', $preset = 0, $confirmation = '', $niveau = 1) {
		list($sources, $profils, $original) = self::lireSourcesEtProfils($api, $dsp);
		$id = intval($id);
		$nomValide = self::nomProfilValide($nom);
		$parametres = array();
		$sauvegarde = '';
		if ($action === 'ajouter') {
			if ($nomValide === '') {
				throw new Exception(self::t('Nom invalide : 1 à 24 caractères (lettres, chiffres, espace, _ - . ( ) +).'));
			}
			foreach ($profils as $n) {
				if (mb_strtolower($n) === mb_strtolower($nomValide)) {
					throw new Exception(self::t('Un profil porte déjà ce nom.'));
				}
			}
			$adresse = 'addDSPConfig';
			$parametres = array('name' => $nomValide, 'isDSP' => $dsp ? 1 : 0);
		} else {
			if (!isset($profils[$id])) {
				throw new Exception(self::t('Profil inconnu du lecteur') . ' : ' . $id);
			}
			if ($action === 'renommer') {
				if ($nomValide === '') {
					throw new Exception(self::t('Nom invalide : 1 à 24 caractères (lettres, chiffres, espace, _ - . ( ) +).'));
				}
				$adresse = 'renameDSPConfig';
				$parametres = array('id' => $id, 'name' => $nomValide, 'isDSP' => $dsp ? 1 : 0);
			} elseif ($action === 'preset') {
				if (intval($preset) < 0 || intval($preset) >= count(self::PRESETS)) {
					throw new Exception(self::t('Préréglage inconnu.'));
				}
				$adresse = 'setDSPPresetEQ';
				$parametres = array('id' => $id, 'isPeq' => 1, 'type' => intval($preset), 'isRight' => 0);
			} elseif ($action === 'supprimer') {
				if (intval($niveau) < 2) {
					throw new Exception(self::t('La suppression d\'un profil demande le mode « toutes les modifications » (dangereux).'));
				}
				// Comme l'appli Eversolo : le premier profil du lecteur se renomme, mais ne se supprime pas
				if ($id === $original) {
					throw new Exception(self::t('Le premier profil du lecteur ne peut pas être supprimé, seulement renommé.'));
				}
				foreach ($sources as $s) {
					if ($s['eqId'] === $id) {
						throw new Exception(self::t('Ce profil est utilisé par une entrée ou une sortie : changez d\'abord son profil.'));
					}
				}
				if (trim((string) $confirmation) !== $profils[$id]) {
					throw new Exception(self::t('Confirmation : retapez exactement le nom du profil.'));
				}
				$adresse = 'deleteDSPConfig';
				$parametres = array('id' => $id, 'isDSP' => $dsp ? 1 : 0);
			} else {
				throw new Exception(self::t('Action inconnue.'));
			}
			$sauvegarde = self::sauvegarderProfil($api, $dsp, $id);
			if ($sauvegarde === '' && $action === 'supprimer') {
				throw new Exception(self::t('Suppression annulée : la sauvegarde du profil n\'a pas pu être faite.'));
			}
		}
		$chemin = self::DSP_BASE . $adresse;
		if (!self::cheminProfilEcritureAutorise($chemin)) {
			throw new Exception('Adresse d\'écriture non autorisée : ' . $chemin);
		}
		$api->requete($chemin, $parametres);
		list(, $apres) = self::lireSourcesEtProfils($api, $dsp);
		$ok = true;
		if ($action === 'ajouter') {
			$ok = in_array($nomValide, $apres, true);
		} elseif ($action === 'renommer') {
			$ok = isset($apres[$id]) && $apres[$id] === $nomValide;
		} elseif ($action === 'supprimer') {
			$ok = !isset($apres[$id]);
		}
		return array('ok' => $ok, 'profils' => $apres, 'sauvegarde' => $sauvegarde, 'message' => $ok ? '' : self::t('Le lecteur n\'a pas pris la modification demandée.'));
	}

	/** Types de filtre d'une bande paramétrique : code du lecteur (champ type de audioTunningEQList, captures : 1 à 9 ; les codes 10 à 14 suivent l'ordre de l'appli) => [nom, explication] */
	const FILTRES = array(
		1 => array('THR', 'Passe le signal tel quel, sans filtrage.'), 2 => array('LPF', 'Passe-bas : ne laisse passer que les fréquences sous la coupure.'),
		3 => array('HPF', 'Passe-haut : ne laisse passer que les fréquences au-dessus de la coupure.'), 4 => array('BPF', 'Passe-bande : ne laisse passer qu\'une plage de fréquences.'),
		5 => array('NOTCH', 'Réjecteur : supprime une résonance ou une interférence à une fréquence précise.'), 6 => array('PEAK', 'Cloche : renforce ou atténue le signal autour d\'une fréquence.'),
		7 => array('LSHELF', 'Plateau grave : renforce ou réduit les basses fréquences.'), 8 => array('HSHELF', 'Plateau aigu : renforce ou réduit les hautes fréquences.'),
		9 => array('APF', 'Passe-tout : l\'amplitude ne change pas, la phase change.'), 10 => array('1STLPF', 'Passe-bas du premier ordre, pente douce.'),
		11 => array('1STHPF', 'Passe-haut du premier ordre, pente douce.'), 12 => array('1STSHL', 'Plateau grave du premier ordre, pente douce.'),
		13 => array('1STSHH', 'Plateau aigu du premier ordre, pente douce.'), 14 => array('1STAPF', 'Passe-tout du premier ordre, pente douce.'));

	/** Codes des filtres proposés par le lecteur dans un profil d'égaliseur : 8 seulement (LPF à APF, capture) ; un profil DSP a les 14 */
	const FILTRES_EGALISEUR = array(2, 3, 4, 5, 6, 7, 8, 9);

	/**
	 * Types de filtre d'un profil. @param bool $dsp profil DSP (sinon égaliseur) ; @param int $actuel type déjà posé sur la bande, gardé même s'il
	 * n'est pas proposé ; @return array code => [nom, explication]
	 */
	public static function filtresProposes($dsp, $actuel = 0) {
		return $dsp ? self::FILTRES : array_intersect_key(self::FILTRES, array_flip(array_merge(self::FILTRES_EGALISEUR, array(intval($actuel)))));
	}

	/** Limites des réglages d'un profil : gain de bande paramétrique (dB, EQ et DSP, vérifié dans l'appli), Q, gain global (dB, le lecteur le garde en dixièmes de dB dans « volume » de chaque bande) */
	const GAIN_MIN = -15.0, GAIN_MAX = 15.0, Q_MIN = 0.1, Q_MAX = 100.0, FC_MIN = 20.0, FC_MAX = 20000.0, GLOBAL_MIN = -30.0, GLOBAL_MAX = 12.0, BALANCE_MIN = -6.0, BALANCE_MAX = 6.0;

	/** Gain d'une bande de l'égaliseur graphique : −20 à +20 dB (capture) */
	const GRAPHIQUE_MIN = -20.0, GRAPHIQUE_MAX = 20.0;

	/** Distance des enceintes (délai) : maximum par unité du profil (0 = cm, 1 = pouces ; relevé capture : 1000 cm, 393 in) */
	const DELAI_MAX = array(0 => 1000, 1 => 393);

	/** Profil complet tel que le lecteur le donne (getDSPConfig) ; @return array ; @throws Exception profil illisible */
	private static function configComplete($api, $id) {
		$rep = self::appeler($api, self::DSP_BASE . 'getDSPConfig', array('id' => intval($id)));
		if (!is_array($rep) || !isset($rep['dspConfig']) || !is_array($rep['dspConfig'])) {
			throw new Exception(self::t('Le lecteur ne donne pas ce profil.'));
		}
		return $rep['dspConfig'];
	}

	/**
	 * Réglages d'un profil pour la fenêtre d'édition : gain global, bandes paramétriques (gain, Q), graphique 15 bandes si actif, courbe du lecteur.
	 * @param bool $dsp ; int $id ; @return array nom, global (dB), bandes[[fc,gain,q]], geq[[freq,gain]], courbe, enableGeq
	 * @throws Exception profil inconnu ou illisible
	 */
	public static function profilDetail($api, $dsp, $id) {
		list(, $profils) = self::lireSourcesEtProfils($api, $dsp);
		if (!isset($profils[intval($id)])) {
			throw new Exception(self::t('Profil inconnu du lecteur') . ' : ' . intval($id));
		}
		$c = self::configComplete($api, $id);
		$bandes = array();
		$volume = 0;
		foreach (isset($c['audioTunningEQList']) && is_array($c['audioTunningEQList']) ? $c['audioTunningEQList'] : array() as $b) {
			if (is_array($b) && isset($b['fc'])) {
				$bandes[] = array(floatval($b['fc']), floatval(isset($b['gain']) ? $b['gain'] : 0), floatval(isset($b['q']) ? $b['q'] : 1), isset($b['type']) ? intval($b['type']) : 6);
				$volume = isset($b['volume']) ? floatval($b['volume']) : $volume;
			}
		}
		$geq = array();
		foreach (isset($c['eqGeqGainBeans']) && is_array($c['eqGeqGainBeans']) ? $c['eqGeqGainBeans'] : array() as $b) {
			if (is_array($b) && isset($b['freq'])) {
				$geq[] = array(floatval($b['freq']), floatval(isset($b['gain']) ? $b['gain'] : 0));
			}
		}
		return array('id' => intval($id), 'dsp' => $dsp, 'nom' => $profils[intval($id)], 'global' => round($volume / 10, 1), 'balance' => round(floatval(isset($c['balance']) ? $c['balance'] : 0), 1), 'unite' => isset($c['unit']) && intval($c['unit']) === 1 ? 1 : 0, 'delaiG' => intval(isset($c['leftDelay']) ? $c['leftDelay'] : 0), 'delaiD' => intval(isset($c['rightDelay']) ? $c['rightDelay'] : 0), 'bandes' => $bandes,
			// L'égaliseur graphique (15 bandes) n'existe que pour les 2 sorties numériques, pas dans les profils DSP
			'geq' => $dsp ? array() : $geq, 'enableGeq' => !$dsp && !empty($c['enableGeq']), 'enableEQ' => !empty($c['enableEQ']), 'courbe' => self::courbeProfil($api, $id, $dsp));
	}

	/**
	 * Applique des réglages à un profil : gain global, gain et Q des bandes paramétriques, gains du graphique. Valeurs bornées et vérifiées,
	 * profil sauvegardé avant, écriture du profil complet par saveDSPConfig, relecture.
	 * @param array $chg global (dB)|absent, bandes[index => [gain, q]], geq[index => gain] ; @return array ok, sauvegarde, message
	 * @throws Exception profil inconnu, index ou valeur invalide
	 */
	public static function profilModifier($api, $dsp, $id, array $chg) {
		list(, $profils) = self::lireSourcesEtProfils($api, $dsp);
		if (!isset($profils[intval($id)])) {
			throw new Exception(self::t('Profil inconnu du lecteur') . ' : ' . intval($id));
		}
		$c = self::configComplete($api, $id);
		$nombre = function ($v, $min, $max) {
			if (!is_numeric($v) || floatval($v) < $min || floatval($v) > $max) {
				throw new Exception(self::t('Valeur hors limites.'));
			}
			return round(floatval($v), 2);
		};
		if (isset($chg['bandes']) && is_array($chg['bandes'])) {
			foreach ($chg['bandes'] as $i => $v) {
				if (!isset($c['audioTunningEQList'][intval($i)]) || !is_array($v)) {
					throw new Exception(self::t('Bande inconnue.'));
				}
				if (isset($v['gain'])) {
					$nouveau = $nombre($v['gain'], self::GAIN_MIN, self::GAIN_MAX);
					$c['audioTunningEQList'][intval($i)]['gain'] = $nouveau;
				}
				if (isset($v['type'])) {
					if (!is_numeric($v['type']) || !isset(self::filtresProposes($dsp, isset($c['audioTunningEQList'][intval($i)]['type']) ? $c['audioTunningEQList'][intval($i)]['type'] : 0)[intval($v['type'])])) {
						throw new Exception(self::t('Type de filtre inconnu.'));
					}
					$c['audioTunningEQList'][intval($i)]['type'] = intval($v['type']);
				}
				if (isset($v['fc'])) {
					$nouveau = $nombre($v['fc'], self::FC_MIN, self::FC_MAX);
					$c['audioTunningEQList'][intval($i)]['fc'] = $nouveau;
				}
				if (isset($v['q'])) {
					$nouveau = $nombre($v['q'], self::Q_MIN, self::Q_MAX);
					$c['audioTunningEQList'][intval($i)]['q'] = $nouveau;
				}
			}
		}
		// Interrupteurs des deux correcteurs : l'appli ne les active pas toute seule quand on change une valeur (capture geqpeq)
		// Un profil DSP n'a pas d'égaliseur graphique (réservé aux 2 sorties numériques) : son interrupteur et ses gains ne sont jamais écrits
		if ($dsp) {
			unset($chg['enableGeq'], $chg['geq']);
		}
		foreach (array('enableEQ', 'enableGeq') as $cle) {
			if (isset($chg[$cle])) {
				$c[$cle] = filter_var($chg[$cle], FILTER_VALIDATE_BOOLEAN);
			}
		}
		if (isset($chg['geq']) && is_array($chg['geq'])) {
			foreach ($chg['geq'] as $i => $g) {
				if (!isset($c['eqGeqGainBeans'][intval($i)])) {
					throw new Exception(self::t('Bande inconnue.'));
				}
				$c['eqGeqGainBeans'][intval($i)]['gain'] = $nombre($g, self::GRAPHIQUE_MIN, self::GRAPHIQUE_MAX);
			}
		}
		if (isset($chg['balance'])) {
			// Équilibre gauche/droite du profil (−6 à +6 dB, relevé capture : champ balance de saveDSPConfig)
			$c['balance'] = $nombre($chg['balance'], self::BALANCE_MIN, self::BALANCE_MAX);
		}
		// Distance des enceintes gauche/droite (le lecteur en déduit le délai) : dans l'unité du profil, 0 au maximum de l'unité
		$delais = array();
		$unite = isset($c['unit']) && intval($c['unit']) === 1 ? 1 : 0;
		foreach (array('delaiG' => array('leftDelay', 0), 'delaiD' => array('rightDelay', 1)) as $cle => $info) {
			if (isset($chg[$cle])) {
				$valeur = intval(round($nombre($chg[$cle], 0, self::DELAI_MAX[$unite])));
				if (!isset($c[$info[0]]) || intval($c[$info[0]]) !== $valeur) {
					$delais[$info[1]] = $valeur;
				}
				$c[$info[0]] = $valeur;
			}
		}
		if (isset($chg['global'])) {
			$dixiemes = intval(round($nombre($chg['global'], self::GLOBAL_MIN, self::GLOBAL_MAX) * 10));
			foreach (array_keys(isset($c['audioTunningEQList']) ? $c['audioTunningEQList'] : array()) as $i) {
				$c['audioTunningEQList'][$i]['volume'] = $dixiemes;
			}
		}
		$sauvegarde = self::sauvegarderProfil($api, $dsp, $id);
		if ($sauvegarde === '') {
			throw new Exception(self::t('Modification annulée : la sauvegarde du profil n\'a pas pu être faite.'));
		}
		self::ecrireProfilComplet($api, $dsp, $c);
		foreach ($delais as $voie => $valeur) {
			self::changerDelai($api, $id, $voie, $valeur);
		}
		return array('ok' => true, 'sauvegarde' => $sauvegarde, 'message' => '');
	}

	/**
	 * Applique la distance d'une voie par l'appel de l'appli (changeDSPDelayValue, isEdit=1) : le lecteur en déduit le délai en ms.
	 * @param int $voie 0 = gauche, 1 = droite ; $valeur distance dans l'unité du profil ; @throws Exception adresse hors liste blanche
	 */
	private static function changerDelai($api, $id, $voie, $valeur) {
		$chemin = self::DSP_BASE . 'changeDSPDelayValue';
		if (!self::cheminProfilEcritureAutorise($chemin)) {
			throw new Exception('Adresse d\'écriture non autorisée : ' . $chemin);
		}
		$api->requete($chemin, array('id' => intval($id), 'type' => intval($voie) === 1 ? 1 : 0, 'value' => intval($valeur), 'isEdit' => 1));
	}

	/** Écrit un profil complet (saveDSPConfig) ; @throws Exception adresse hors liste blanche */
	private static function ecrireProfilComplet($api, $dsp, array $config) {
		$chemin = self::DSP_BASE . 'saveDSPConfig';
		if (!self::cheminProfilEcritureAutorise($chemin)) {
			throw new Exception('Adresse d\'écriture non autorisée : ' . $chemin);
		}
		$api->requete($chemin, array('dspConfig' => json_encode($config, JSON_UNESCAPED_UNICODE), 'isDSP' => $dsp ? 1 : 0));
	}

	/**
	 * Remet un profil dans l'état d'une sauvegarde faite par le plugin (annuler un préréglage ou une modification).
	 * Le fichier doit porter le nom d'une sauvegarde de ce profil, dans le dossier des sauvegardes.
	 * @return array ok ; @throws Exception sauvegarde absente ou nom invalide
	 */
	public static function profilRestaurer($api, $dsp, $id, $fichier) {
		if (preg_match('/^profil-(dsp|eq)-' . intval($id) . '-\d{8}-\d{6}(-\d{3})?\.json$/', (string) $fichier, $m) !== 1 || ($m[1] === 'dsp') !== (bool) $dsp) {
			throw new Exception(self::t('Sauvegarde invalide.'));
		}
		$dossier = self::$dossierSauvegardes !== null ? self::$dossierSauvegardes : dirname(__DIR__, 2) . '/data/eversolo/sauvegardes';
		$config = is_file($dossier . '/' . $fichier) ? json_decode((string) file_get_contents($dossier . '/' . $fichier), true) : null;
		if (!is_array($config) || !isset($config['id']) || intval($config['id']) !== intval($id)) {
			throw new Exception(self::t('Sauvegarde introuvable.'));
		}
		list(, $profils) = self::lireSourcesEtProfils($api, $dsp);
		if (!isset($profils[intval($id)])) {
			throw new Exception(self::t('Profil inconnu du lecteur') . ' : ' . intval($id));
		}
		self::ecrireProfilComplet($api, $dsp, $config);
		// Les distances des enceintes sont aussi remises par l'appel de l'appli, pour que le lecteur recalcule les délais
		foreach (array(0 => 'leftDelay', 1 => 'rightDelay') as $voie => $cle) {
			if (isset($config[$cle]) && is_numeric($config[$cle])) {
				self::changerDelai($api, $id, $voie, intval($config[$cle]));
			}
		}
		return array('ok' => true);
	}

	/**
	 * Contenu de la fenêtre d'édition d'un profil : en-tête (voyant, nom, Enregistrer, fermer), graphique tracé par le script,
	 * barre Essayer / Garder / Revenir en arrière / Restaurer dernier essai, gain DSP et préréglage, bandes (fréquence + type), réglages de la bande choisie.
	 * Les données du profil sont portées par data-evs-d (JSON) pour l'aperçu calculé dans la page.
	 * @param array $d résultat de profilDetail ; $utilise true/false (voyant vert/rouge : profil de l'entrée en cours) ou null (pas de voyant)
	 * @return string HTML
	 */
	public static function profilEditeurHtml(array $d, $utilise = null) {
		$frequence = function ($f) {
			return $f >= 1000 ? rtrim(rtrim(number_format($f / 1000, 1, ',', ''), '0'), ',') . ' kHz' : rtrim(rtrim(number_format($f, 1, ',', ''), '0'), ',') . ' Hz';
		};
		$info = function ($texte) {
			return ' <span class="evs-reg-i" tabindex="0" role="note" data-i="' . self::h($texte) . '" aria-label="' . self::h($texte) . '">i</span>';
		};
		// Curseur : « − », barre, « + » et valeur ; $nom : nom du réglage pour les lecteurs d'écran
		$curseur = function ($nom, $attr, $min, $max, $pas, $val, $unite, $texte) {
			$bouton = function ($sens, $signe, $aide) use ($nom) { return '<button type="button" data-role="none" data-evs-ed="pas" data-evs-sens="' . $sens . '" aria-label="' . self::h($aide . ' : ' . $nom) . '">' . $signe . '</button>'; };
			return '<div class="evs-reg-ed-v">' . $bouton('-1', '−', self::t('Diminuer'))
				. '<input type="range" class="dial" data-role="none" ' . $attr . ' min="' . $min . '" max="' . $max . '" step="' . $pas . '" value="' . $val . '" data-evs-unite="' . self::h($unite) . '" aria-label="' . self::h($nom) . '">'
				. $bouton('1', '+', self::t('Augmenter')) . '<output>' . self::h($texte) . '</output></div>';
		};
		// Champ : libellé (avec info-bulle), puis son curseur
		$champ = function ($libelle, $tip, $attr, $min, $max, $pas, $val, $unite, $texte) use ($info, $curseur) {
			return '<div class="evs-reg-ed-c2"><small>' . self::h($libelle) . ($tip !== '' ? $info($tip) : '') . '</small>' . $curseur($libelle, $attr, $min, $max, $pas, $val, $unite, $texte) . '</div>';
		};
		$donnees = array('global' => $d['global'], 'balance' => $d['balance'], 'delaiG' => $d['delaiG'], 'delaiD' => $d['delaiD'], 'bandes' => $d['bandes'], 'geq' => $d['geq'], 'enableEQ' => $d['enableEQ'], 'enableGeq' => $d['enableGeq'], 'courbe' => $d['courbe']);
		$voyant = $utilise === null ? '' : '<i class="evs-reg-ed-voyant ' . ($utilise ? 'evs-reg-ed-oui' : 'evs-reg-ed-non') . '" role="img" aria-label="' . self::h($utilise ? self::t('Utilisé par l\'entrée en cours') : self::t('Pas utilisé par l\'entrée en cours')) . '" title="' . self::h($utilise ? self::t('Utilisé par l\'entrée en cours') : self::t('Pas utilisé par l\'entrée en cours')) . '"></i>';
		$h = '<div class="evs-reg-ed" data-evs-eid="' . intval($d['id']) . '" data-evs-edsp="' . ($d['dsp'] ? '1' : '0') . '" data-evs-d="' . self::h(json_encode($donnees)) . '">'
			. '<div class="evs-reg-ed-tete"><span class="evs-reg-ed-nom">' . $voyant . '<b>' . self::h($d['nom']) . '</b>' . $info(self::t('Les modifications ne changent que l\'aperçu. « Essayer » les applique au lecteur pour écouter ; « Enregistrer » les garde dans le profil.')) . '</span>'
			. '<span class="evs-reg-ed-stat" aria-live="polite"></span>'
			. '<button type="button" class="evs-reg-ed-x" data-role="none" data-evs-ed="fermer" aria-label="' . self::h(self::t('Fermer')) . '">✕</button></div>'
			// Graphique et boutons restent en place, seuls les réglages défilent dessous
			. '<div class="evs-reg-ed-fixe"><div class="evs-reg-ed-gw"><div class="evs-reg-ed-graph" aria-label="' . self::h(self::t('Courbe de réponse du profil')) . '"></div>'
			. '<div class="evs-reg-ed-legende"><span><i class="evs-reg-lg-avant"></i>' . self::h(self::t('Ouverture')) . '</span><span><i class="evs-reg-lg-peq"></i>' . self::h(self::t('Aperçu')) . '</span></div></div>'
			. '<div class="evs-reg-ed-actions">'
			. '<button type="button" data-role="none" data-evs-ed="essayer" title="' . self::h(self::t('Applique les réglages au lecteur pour les écouter, sans les enregistrer.')) . '">' . self::h(self::t('Essayer')) . '</button>'
			. '<button type="button" data-role="none" data-evs-ed="garder" disabled title="' . self::h(self::t('Garde l\'essai comme « dernier essai » et permet de continuer à régler.')) . '">' . self::h(self::t('Garder')) . '</button>'
			. '<button type="button" data-role="none" data-evs-ed="revenir" disabled title="' . self::h(self::t('Remet sur le lecteur le réglage de l\'ouverture.')) . '">↩ ' . self::h(self::t('Revenir en arrière')) . '</button>'
			. '<button type="button" data-role="none" data-evs-ed="restaurer" disabled title="' . self::h(self::t('Remet sur le lecteur le réglage gardé au dernier « Garder ».')) . '">↪ ' . self::h(self::t('Restaurer dernier essai')) . '</button>'
			. '<button type="button" class="evs-reg-ed-enr" data-role="none" data-evs-ed="enregistrer" title="' . self::h(self::t('Écrit les réglages dans le profil du lecteur.')) . '">' . self::h(self::t('Enregistrer')) . '</button></div></div>';
		$options = '<option value="">' . self::h(self::t('Choisir…')) . '</option>';
		foreach (self::PRESETS as $n => $nom) {
			$options .= '<option value="' . $n . '">' . self::h($nom) . '</option>';
		}
		// Balance gauche/droite : profils DSP seulement (relevée sur un profil DSP)
		$balance = $d['dsp'] ? $champ(self::t('Balance G/D'), self::t('Équilibre gauche/droite du profil, de −6 à +6 dB : négatif = vers la gauche, positif = vers la droite.'), 'data-evs-g="balance"', self::BALANCE_MIN, self::BALANCE_MAX, 0.1, $d['balance'], 'dB', number_format($d['balance'], 1, ',', '') . ' dB') : '';
		// Distance des enceintes gauche/droite (profils DSP) : le lecteur en déduit le délai pour aligner les enceintes
		$uniteDist = $d['unite'] === 1 ? 'in' : 'cm';
		$distMax = self::DELAI_MAX[$d['unite']];
		$tipDist = self::t('Distance de chaque enceinte au point d\'écoute. Le lecteur retarde la voie la plus proche pour que les deux sons arrivent ensemble : délai = écart de distance ÷ vitesse du son (344 m/s). La voie la plus éloignée n\'est pas retardée.');
		$distances = $d['dsp'] ? '<div class="evs-reg-ed-2">'
			. $champ(self::t('Distance gauche'), $tipDist, 'data-evs-g="delaiG" data-evs-ent="1"', 0, $distMax, 1, $d['delaiG'], $uniteDist, $d['delaiG'] . ' ' . $uniteDist)
			. $champ(self::t('Distance droite'), $tipDist, 'data-evs-g="delaiD" data-evs-ent="1"', 0, $distMax, 1, $d['delaiD'], $uniteDist, $d['delaiD'] . ' ' . $uniteDist) . '</div><small class="evs-reg-ed-delai" data-evs-in="' . $d['unite'] . '" aria-live="polite"></small>' : '';
		$h .= '<div class="evs-reg-ed-2">'
			. $champ(self::t('Gain DSP'), self::t('Gain appliqué à tout le profil, avant ses bandes.'), 'data-evs-g="global"', self::GLOBAL_MIN, self::GLOBAL_MAX, 0.1, $d['global'], 'dB', number_format($d['global'], 1, ',', '') . ' dB')
			. '<div class="evs-reg-ed-c2 evs-reg-ed-preset"><small>' . self::h(self::t('Pré-réglage')) . $info(self::t('Charge un préréglage du lecteur dans le profil (appliqué tout de suite au lecteur, « Revenir en arrière » le défait).')) . '</small><span class="evs-ls"><select data-role="none" data-evs-ed="preset" aria-label="' . self::h(self::t('Pré-réglage')) . '">' . $options . '</select></span></div></div>' . ($balance !== '' ? '<div class="evs-reg-ed-2 evs-reg-ed-pleine">' . $balance . '</div>' : '') . $distances;
		if (count($d['bandes']) > 0) {
			$h .= '<h5 class="evs-reg-ed-titre"><span>' . self::h(self::t('Bandes paramétriques')) . $info(self::t('Correcteur à bandes réglables (fréquence, type, gain, Q). Désactivé, ses réglages sont gardés mais n\'agissent pas : l\'appli ne l\'active pas toute seule quand on change une valeur. Il peut être actif en même temps que le graphique.')) . '</span><label class="evs-reg-ed-actif"><input type="checkbox" data-role="none" data-evs-g="enableEQ"' . ($d['enableEQ'] ? ' checked' : '') . '> ' . self::h(self::t('Actif')) . '</label></h5><div class="evs-reg-ed-corps' . ($d['enableEQ'] ? '' : ' evs-reg-ed-eteint') . '" data-evs-corps="enableEQ"><div class="evs-reg-ed-chips">';
			foreach ($d['bandes'] as $i => $b) {
				$h .= '<button type="button" data-role="none" data-evs-ed="bande" data-evs-b="' . $i . '" aria-pressed="' . ($i === 0 ? 'true' : 'false') . '"><b>' . self::h(rtrim(rtrim(number_format($b[0], 1, ',', ''), '0'), ',')) . '</b><small>' . self::h(isset(self::FILTRES[$b[3]]) ? self::FILTRES[$b[3]][0] : '?') . '</small></button>';
			}
			$h .= '</div>';
			foreach ($d['bandes'] as $i => $b) {
				$opts = '';
				foreach (self::filtresProposes($d['dsp'], $b[3]) as $code => $f) {
					$opts .= '<option value="' . $code . '" title="' . self::h(self::t($f[1])) . '"' . ($code === $b[3] ? ' selected' : '') . '>' . self::h($f[0]) . ' : ' . self::h(self::t($f[1])) . '</option>';
				}
				$h .= '<div class="evs-reg-ed-pan" data-evs-b="' . $i . '"' . ($i === 0 ? '' : ' hidden') . '><div class="evs-reg-ed-2">'
					. '<div class="evs-reg-ed-c2"><small>' . self::h(self::t('Filtre')) . $info(self::t('Type de filtre : forme de la correction (cloche, passe-bas, plateau…).')) . '</small><span class="evs-ls"><select data-role="none" data-evs-g="bande" data-evs-i="' . $i . '" data-evs-champ="type" aria-label="' . self::h(self::t('Type de filtre')) . '">' . $opts . '</select></span></div>'
					. $champ(self::t('Fréquence'), self::t('Fréquence centrale (ou de coupure) de la bande, en Hz.'), 'data-evs-g="bande" data-evs-i="' . $i . '" data-evs-champ="fc" data-evs-log="1" data-evs-saut="0.01"', 1.301, 4.301, 0.005, round(log10(max(self::FC_MIN, min(self::FC_MAX, $b[0]))), 3), 'Hz', number_format($b[0], 1, ',', '') . ' Hz') . '</div><div class="evs-reg-ed-2">'
					. $champ(self::t('Gain'), self::t('Renforcement (+) ou atténuation (−) de la bande, en dB.'), 'data-evs-g="bande" data-evs-i="' . $i . '" data-evs-champ="gain"', self::GAIN_MIN, self::GAIN_MAX, 0.1, $b[1], 'dB', number_format($b[1], 1, ',', '') . ' dB')
					. $champ('Q', self::t('Largeur de la bande : Q élevé = étroit, Q faible = large.'), 'data-evs-g="bande" data-evs-i="' . $i . '" data-evs-champ="q" data-evs-log="1" data-evs-saut="0.01"', -1, 2, 0.005, round(log10(max(self::Q_MIN, min(self::Q_MAX, $b[2]))), 3), '', number_format($b[2], 2, ',', '')) . '</div></div>';
			}
			$h .= '</div>';
		}
		if (count($d['geq']) > 0) {
			$h .= '<h5 class="evs-reg-ed-titre"><span>' . self::h(self::t('Graphique (15 bandes)')) . $info(self::t('Égaliseur graphique à 15 fréquences fixes, gain de −20 à +20 dB. Désactivé, ses réglages sont gardés mais n\'agissent pas. Il peut être actif en même temps que le paramétrique ; l\'appli ne trace alors que la courbe du paramétrique.')) . '</span><label class="evs-reg-ed-actif"><input type="checkbox" data-role="none" data-evs-g="enableGeq"' . ($d['enableGeq'] ? ' checked' : '') . '> ' . self::h(self::t('Actif')) . '</label></h5><div class="evs-reg-ed-corps' . ($d['enableGeq'] ? '' : ' evs-reg-ed-eteint') . '" data-evs-corps="enableGeq">';
			foreach ($d['geq'] as $i => $b) {
				$h .= '<div class="evs-reg-ed-bande"><span>' . self::h($frequence($b[0])) . '</span>' . $curseur(self::t('Gain') . ' ' . $frequence($b[0]), 'data-evs-g="geq" data-evs-i="' . $i . '"', self::GRAPHIQUE_MIN, self::GRAPHIQUE_MAX, 0.1, $b[1], 'dB', number_format($b[1], 1, ',', '') . ' dB') . '</div>';
			}
			$h .= '</div>';
		}
		return $h . '</div>';
	}

	/** Réglage « lecture sans interruption » (gapless) : lu et écrit par les commandes Jeedom */
	const TAG_GAPLESS = 'SettingsItemTagGallessnewPlay';

	/** Interrupteur du caisson : l'info « Caisson » le suit */
	const TAG_CAISSON = 'SettingsItemTagSubSwitchEnable';

	/**
	 * Lot D : état lu pour les commandes Jeedom (entrée DSP en cours et son profil, profils DSP existants, gapless). Lecture seule, quelques appels.
	 * Un élément illisible reste à sa valeur vide (null pour le gapless) sans empêcher les autres.
	 * @return array entreeId, entree (nom), actif (bool|null), profilId, profil (nom), profils[id => nom], gapless (bool|null), egaliseurs (sorties à égaliseur, voir normaliserSources ; null si illisible)
	 */
	public static function etatCommandes($api) {
		$etat = array('entreeId' => 0, 'entree' => '', 'actif' => null, 'profilId' => 0, 'profil' => '', 'profils' => array(), 'gapless' => null, 'egaliseurs' => null);
		try {
			$etat = array_merge($etat, self::entreeDspCourante($api));
		} catch (Exception $e) {
			// entrée en cours illisible : champs vides
		}
		try {
			$configs = self::appeler($api, self::DSP_BASE . 'getDSPConfigList', array('limit' => 50, 'offset' => 0, 'isDSP' => 'true', 'isPEQDrc' => 'false'));
			foreach (isset($configs['dspConfig']) && is_array($configs['dspConfig']) ? $configs['dspConfig'] : array() as $c) {
				if (is_array($c) && isset($c['id'])) {
					$etat['profils'][intval($c['id'])] = isset($c['name']) ? (string) $c['name'] : ('#' . intval($c['id']));
				}
			}
		} catch (Exception $e) {
			// liste des profils illisible
		}
		try {
			$trouve = self::trouverItem($api, self::TAG_GAPLESS);
			if ($trouve !== null) {
				$etat['gapless'] = self::valeurActuelle($api, self::TAG_GAPLESS, $trouve[0], $trouve[1])['etat'];
			}
		} catch (Exception $e) {
			// gapless illisible
		}
		try {
			$etat['egaliseurs'] = self::lireEgaliseurs($api);
		} catch (Exception $e) {
			// sorties à égaliseur illisibles : null, le dernier état connu est gardé
		}
		return $etat;
	}

	/** DSP de l'entrée en cours, relu sur le lecteur. @return array entreeId, entree, actif, profilId, profil ; vide si le lecteur n'en donne pas ; @throws Exception lecteur injoignable */
	public static function entreeDspCourante($api) {
		$courant = self::appeler($api, self::DSP_BASE . 'getDSPCurrentSource', array('isDSP' => 'true'));
		if (!isset($courant['dspSource']['id'])) {
			return array();
		}
		$src = $courant['dspSource'];
		return array('entreeId' => intval($src['id']), 'entree' => isset($src['name']) ? (string) $src['name'] : '', 'actif' => !empty($src['enable']) && $src['enable'] !== 'false',
			'profilId' => isset($src['eqId']) ? intval($src['eqId']) : 0, 'profil' => isset($src['configName']) ? (string) $src['configName'] : '');
	}

	/** Le lecteur a-t-il une sortie caisson (page de réglages annoncée dans son arbre) ? @return bool, false aussi si le lecteur ne répond pas */
	public static function aCaisson($api) {
		try {
			return self::trouverItem($api, self::ONGLETS['caisson'][0]) !== null;
		} catch (Exception $e) {
			return false;
		}
	}

	/** Sorties qui ont un égaliseur (optique / coaxiale, USB DAC), un seul appel ; @return array voir normaliserSources ; @throws Exception lecteur muet */
	public static function lireEgaliseurs($api) {
		return self::normaliserSources(self::appeler($api, self::DSP_BASE . 'getDSPSourceInList', array('isDSP' => 0)));
	}

	/**
	 * Égaliseur de la sortie en cours. Le lecteur n'en a que pour ses sorties numériques (types SPDIFOUT et USBOUT, relevé).
	 * @param array $egaliseurs voir normaliserSources ; @param string $nom et $tag nom et étiquette de la sortie en cours (l'utilisateur peut la renommer)
	 * @return array|null élément de $egaliseurs, null si la sortie n'a pas d'égaliseur ou n'est pas connue
	 */
	public static function egaliseurSortie(array $egaliseurs, $nom, $tag = '') {
		$sortie = strtoupper(trim($tag . ' ' . $nom));
		foreach ($sortie === '' ? array() : $egaliseurs as $e) {
			$type = preg_replace('/OUT$/', '', strtoupper(isset($e['type']) ? $e['type'] : ''));
			$motif = $type === 'SPDIF' ? 'SPDIF|OPT|COAX' : preg_quote($type, '/');
			if ($type !== '' && preg_match('/' . $motif . '/', $sortie) === 1) {
				return $e;
			}
		}
		return null;
	}

	/** Sorties dont le profil d'égaliseur est actif, en texte : « Sortie OPT/COAX (Salon), USB DAC (Casque) » ; '' si aucune. @param array $sorties voir normaliserSources */
	public static function texteEgaliseurs(array $sorties) {
		$textes = array();
		foreach ($sorties as $s) {
			if (!empty($s['actif'])) {
				$textes[] = $s['nom'] . ($s['profil'] !== '' ? ' (' . $s['profil'] . ')' : '');
			}
		}
		return implode(', ', $textes);
	}

	/** Échappement HTML */
	private static function h($texte) {
		return htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8');
	}

	/**
	 * Échelle d'un curseur du lecteur, lue dans ses libellés de début et de fin (« -80 dB » à « 0 dB »). Même libellé aux deux bouts
	 * (équilibre : « 15 dB » à « 15 dB ») : 0 au milieu, et la valeur affichée reste sans signe, comme sur le lecteur.
	 * @return array bas, haut, unite, absolu (0/1) ; tableau vide si les libellés ne sont pas des nombres
	 */
	private static function echelle(array $item) {
		$bouts = array();
		foreach (array('startTitle', 'endTitle') as $cle) {
			if (!isset($item[$cle]) || !preg_match('/^\s*(-?\d+(?:[.,]\d+)?)\s*(\D*)$/u', (string) $item[$cle], $m)) {
				return array();
			}
			$bouts[] = array(floatval(str_replace(',', '.', $m[1])), trim($m[2]));
		}
		// L'unité peut manquer aux deux bouts (« 0 » à « 3000 ») : elle est alors lue dans la valeur en cours (« 0 ms »)
		$unite = $bouts[1][1];
		if ($unite === '' && isset($item['currentTitle']) && preg_match('/^\s*-?[\d.,]+\s*(\D+)$/u', (string) $item['currentTitle'], $m)) {
			$unite = trim($m[1]);
		}
		$absolu = $bouts[0][0] == $bouts[1][0] && $bouts[1][0] > 0;
		return array($absolu ? -$bouts[1][0] : $bouts[0][0], $bouts[1][0], $unite, $absolu ? 1 : 0);
	}

	/**
	 * Curseur d'un réglage écrit dès qu'on le lâche : « − », barre, « + » et valeur, comme partout. La barre compte en positions du lecteur,
	 * décalées pour que 0 tombe sur la valeur 0 (la couleur part alors de là).
	 * @param array $l ligne (nom, valeur, progress, max, echelle) ; $attente true : barre inactive tant que les choix de la liste ne sont pas lus
	 * @return string HTML
	 */
	private static function htmlCurseur(array $l, $attente = false) {
		$zero = 0;
		if (count($l['echelle']) === 4 && $l['echelle'][0] < 0 && $l['echelle'][1] > 0) {
			$zero = intval(round(-$l['echelle'][0] * $l['max'] / ($l['echelle'][1] - $l['echelle'][0])));
		}
		$inactif = $attente ? ' disabled' : '';
		$bouton = function ($sens, $signe, $aide) use ($l, $inactif) {
			return '<button type="button" data-role="none" data-evs-pas="' . $sens . '" aria-label="' . self::h($aide . ' : ' . $l['nom']) . '"' . $inactif . '>' . $signe . '</button>';
		};
		return '<div class="evs-reg-ed-v evs-reg-pas">' . $bouton('-1', '−', self::t('Diminuer'))
			. '<input type="range" class="dial" data-role="none" data-evs-zero-a="' . $zero . '" min="' . (-$zero) . '" max="' . ($l['max'] - $zero) . '" step="1" value="' . ($l['progress'] - $zero) . '" aria-label="' . self::h($l['nom']) . '" aria-valuetext="' . self::h($l['valeur']) . '"' . $inactif . '>'
			. $bouton('1', '+', self::t('Augmenter')) . '<output>' . self::h($l['valeur']) . '</output></div>';
	}

	/**
	 * Lignes d'une section en HTML : nom (avec « i » si le lecteur donne une explication), valeur, pastille Oui/Non ou jauge.
	 * Si $modifiable, un réglage de la liste fermée reçoit aussi son contrôle (liste, interrupteur, − / +), visible seulement en mode modification.
	 */
	private static function htmlLignes(array $lignes, $modifiable = false) {
		if (count($lignes) === 0) {
			return '<div class="evs-reg-vide">' . self::h(self::t('Aucun réglage lu.')) . '</div>';
		}
		$html = '<div class="evs-reg-lignes">';
		foreach ($lignes as $l) {
			$info = $l['info'] !== '' ? '<span class="evs-reg-i" tabindex="0" role="note" data-i="' . self::h($l['info']) . '" aria-label="' . self::h($l['info']) . '">i</span>' : '';
			if ($l['type'] === 'oui' || $l['type'] === 'non') {
				$valeur = '<span class="evs-reg-pastille evs-reg-' . $l['type'] . '">' . self::h($l['valeur']) . '</span>';
			} elseif ($l['type'] === 'jauge') {
				$valeur = '<span class="evs-reg-jauge" aria-hidden="true"><i style="width:' . intval($l['pct']) . '%"></i></span> ' . self::h($l['valeur']);
			} else {
				$valeur = self::h($l['valeur']);
			}
			$edit = ($modifiable && $l['edit'] !== '') ? $l['edit'] : '';
			$barre = $edit === 'liste' && in_array($l['tag'], self::CURSEURS_LISTES, true);
			$attributs = $edit === '' ? '' : ' data-evs-tag="' . self::h($l['tag']) . '" data-evs-edit="' . $edit . '"' . (isset(self::DEPENDANCES[$l['tag']]) ? ' data-evs-dep="' . self::h(self::DEPENDANCES[$l['tag']]) . '"' : '') . ($edit === 'pas' ? ' data-evs-progress="' . intval($l['progress']) . '" data-evs-max="' . intval($l['max']) . '" data-evs-echelle="' . self::h(implode('|', $l['echelle'])) . '"' : '') . ($barre ? ' data-evs-barre="1"' : '');
			$controle = '';
			if ($edit === 'liste') {
				$controle = '<button type="button" data-role="none" class="evs-reg-sel" aria-haspopup="listbox" aria-expanded="false"' . ($barre ? ' hidden' : '') . '><span>' . self::h($l['valeur']) . '</span></button>'
					. ($barre ? self::htmlCurseur(array('progress' => 0, 'max' => 1, 'echelle' => array()) + $l, true) : '');
			} elseif ($edit === 'interrupteur') {
				$controle = '<button type="button" data-role="none" class="evs-reg-inter' . ($l['etat'] ? ' on' : '') . '" role="switch" aria-checked="' . ($l['etat'] ? 'true' : 'false') . '" aria-label="' . self::h($l['nom']) . '"></button>';
			} elseif ($edit === 'pas') {
				$controle = self::htmlCurseur($l);
			}
			$html .= '<div class="evs-reg-l' . (!empty($l['danger']) ? ' evs-reg-risque' : '') . '"' . $attributs . '><span class="evs-reg-n"><span class="evs-reg-t" title="' . self::h($l['nom']) . '">' . self::h($l['nom']) . '</span>' . $info . '</span>'
				. '<span class="evs-reg-v">' . $valeur . '</span>'
				. ($edit !== '' ? '<span class="evs-reg-ctl">' . $controle . '</span>' : '') . '</div>';
		}
		return $html . '</div>';
	}

	/**
	 * Section « entrées » ou « sorties » du DSP : tout est affiché sur ordinateur ; sur mobile seules les entrées actives et l'entrée en cours,
	 * avec un bouton « Voir les N … ».
	 * @param string $titre titre de la section ; $sources entrées normalisées ; $courant id de l'entrée en cours ; $mot libellé pluriel (entrées, sorties) ;
	 * $modifiable true : contrôles (interrupteur DSP et choix du profil) en mode modification ; $dsp true : entrées DSP, false : sorties égaliseur ; $profils profils normalisés
	 */
	private static function htmlSources($titre, array $sources, $courant, $mot, $modifiable = false, $dsp = true, array $profils = array()) {
		if (count($sources) === 0) {
			return '';
		}
		$choix = array();
		foreach ($profils as $p) {
			if ($p['type'] === ($dsp ? 'DSP' : 'EQ')) {
				$choix[] = array('index' => $p['id'], 'titre' => $p['nom']);
			}
		}
		$html = '<section class="evs-reg-sec"' . ($modifiable ? ' data-evs-profils="' . self::h(json_encode($choix, JSON_UNESCAPED_UNICODE)) . '"' : '') . '><h4>' . self::h($titre) . '</h4><div class="evs-reg-lignes">';
		$caches = 0;
		foreach ($sources as $s) {
			$utile = $s['actif'] || $s['id'] === $courant;
			$caches += $utile ? 0 : 1;
			$attr = $modifiable ? ' data-evs-edit="dsp" data-evs-dsp="' . intval($s['id']) . '" data-evs-isdsp="' . ($dsp ? 1 : 0) . '" data-evs-actif="' . ($s['actif'] ? 1 : 0) . '" data-evs-eq="' . intval($s['eqId']) . '"' : '';
			$ctl = $modifiable ? '<span class="evs-reg-ctl"><button type="button" data-role="none" class="evs-reg-inter' . ($s['actif'] ? ' on' : '') . '" role="switch" aria-checked="' . ($s['actif'] ? 'true' : 'false') . '" aria-label="' . self::h(sprintf(self::t('DSP actif : %s'), $s['nom'])) . '"></button>'
				. '<button type="button" data-role="none" class="evs-reg-sel" aria-haspopup="listbox" aria-expanded="false"><span>' . self::h($s['profil'] !== '' ? $s['profil'] : self::t('Profil')) . '</span></button></span>' : '';
			$infos = $dsp ? self::INFOS_ENTREES : self::INFOS_SORTIES;
			$bulle = isset($infos[$s['type']]) ? self::t($infos[$s['type']]) : '';
			$infoSource = $bulle !== '' ? '<span class="evs-reg-i" tabindex="0" role="note" data-i="' . self::h($bulle) . '" aria-label="' . self::h($bulle) . '">i</span>' : '';
			$html .= '<div class="evs-reg-l evs-reg-src' . ($utile ? '' : ' evs-reg-repli') . '"' . $attr . '><span class="evs-reg-n"><span class="evs-reg-t">' . self::h($s['nom']) . '</span>' . $infoSource . ($s['id'] === $courant ? ' <em class="evs-reg-courant">' . self::h(self::t('en cours')) . '</em>' : '') . '</span>'
				. '<span class="evs-reg-v"><span class="evs-reg-pastille evs-reg-' . ($s['actif'] ? 'oui' : 'non') . '">' . self::h($s['actif'] ? self::t('DSP actif') : self::t('Inactif')) . '</span> <small>' . self::h($s['profil']) . '</small></span>' . $ctl . '</div>';
		}
		$html .= '</div>';
		if ($caches > 0) {
			$html .= '<button type="button" data-role="none" class="evs-reg-voir" data-evs-voir="' . self::h(sprintf(self::t('Voir les %d %s'), count($sources), $mot)) . '" data-evs-moins="' . self::h(self::t('Réduire')) . '">' . self::h(sprintf(self::t('Voir les %d %s'), count($sources), $mot)) . '</button>';
		}
		return $html . '</section>';
	}

	/**
	 * Courbe(s) d'un profil en SVG, échelle automatique ± max(6, multiple de 3 au-dessus du gain extrême).
	 * Courbe du lecteur (axe logarithmique 20 Hz à 20 kHz) : profil DSP, ou paramétrique actif d'un égaliseur ; graphique (15 bandes GEQ) : tracé en plus si le profil l'utilise,
	 * seul (bandes réparties également) s'il n'y a pas de courbe du lecteur.
	 * @param array $p profil (courbe [[log10 Hz, dB]], bandes [[Hz, dB]], geq, peq) ; @return string HTML ('' si rien à tracer)
	 */
	private static function svgCourbe(array $p) {
		$courbe = isset($p['courbe']) && is_array($p['courbe']) && count($p['courbe']) >= 2 ? $p['courbe'] : array();
		$bandes = isset($p['bandes']) && is_array($p['bandes']) ? $p['bandes'] : array();
		// Le graphique accompagne la courbe du lecteur d'un égaliseur seulement s'il est activé sur ce profil
		$avecBandes = count($bandes) >= 2 && (count($courbe) === 0 || ($p['type'] !== 'DSP' && !empty($p['geq'])));
		if (count($courbe) === 0 && !$avecBandes) {
			return '';
		}
		$extreme = 0.0;
		$avant = isset($p['avant']) && is_array($p['avant']) && count($p['avant']) >= 2 && count($courbe) > 0 ? $p['avant'] : array();
		foreach (array_merge($courbe, $avant, $avecBandes ? $bandes : array()) as $m) {
			$extreme = max($extreme, abs($m[1]));
		}
		$echelle = max(6, intval(ceil($extreme / 3)) * 3);
		$l = 300; $h = 100;
		$xMin = count($courbe) > 0 ? $courbe[0][0] : 0;
		$xMax = count($courbe) > 0 ? $courbe[count($courbe) - 1][0] : count($bandes) - 1;
		$y = function ($gain) use ($h, $echelle) {
			return round($h / 2 - $gain * ($h / 2 - 4) / $echelle, 1);
		};
		$lignes = '';
		if ($avecBandes) {
			$pts = array();
			foreach ($bandes as $i => $b) {
				$x = count($courbe) > 0 ? (log10($b[0]) - $xMin) / ($xMax - $xMin) * $l : $i * $l / (count($bandes) - 1);
				$pts[] = round($x, 1) . ',' . $y($b[1]);
			}
			$lignes .= '<polyline class="' . (count($courbe) > 0 ? 'evs-reg-geq' : 'evs-reg-peq') . '" fill="none" points="' . implode(' ', $pts) . '" vector-effect="non-scaling-stroke"/>';
		}
		if (count($avant) > 0) {
			// Courbe d'avant un préréglage essayé : grise, en pointillés, sous la nouvelle
			$pts = array();
			foreach ($avant as $m) {
				$pts[] = round(($m[0] - $xMin) / ($xMax - $xMin) * $l, 1) . ',' . $y($m[1]);
			}
			$lignes .= '<polyline class="evs-reg-avant" fill="none" points="' . implode(' ', $pts) . '" vector-effect="non-scaling-stroke"/>';
		}
		if (count($courbe) > 0) {
			$pts = array();
			foreach ($courbe as $m) {
				$pts[] = round(($m[0] - $xMin) / ($xMax - $xMin) * $l, 1) . ',' . $y($m[1]);
			}
			$lignes .= '<polyline class="evs-reg-peq" fill="none" points="' . implode(' ', $pts) . '" vector-effect="non-scaling-stroke"/>';
		}
		$svg = '<svg class="evs-reg-courbe" viewBox="0 0 ' . $l . ' ' . $h . '" preserveAspectRatio="none" role="img" aria-label="' . self::h(self::t('Courbe de réponse du profil')) . '">'
			. '<line x1="0" y1="' . ($h / 2) . '" x2="' . $l . '" y2="' . ($h / 2) . '" class="evs-reg-zero"/>' . $lignes . '</svg>';
		// Repères de fréquence : sur l'axe logarithmique du lecteur, sinon répartis également (une par bande)
		$reperes = count($courbe) > 0 ? array(25, 40, 63, 100, 160, 250, 400, 630, 1000, 1600, 2500, 4000, 6300, 10000, 16000) : array_column($bandes, 0);
		$freq = '<div class="evs-reg-freqs' . (count($courbe) > 0 ? ' evs-reg-freqs-log' : '') . '" aria-hidden="true">';
		foreach ($reperes as $i => $f) {
			$texte = $f >= 1000 ? rtrim(rtrim(number_format($f / 1000, 1, ',', ''), '0'), ',') . 'k' : (string) intval($f);
			$pos = count($courbe) > 0 ? ' style="left:' . round((log10($f) - $xMin) / ($xMax - $xMin) * 100, 1) . '%"' : '';
			$freq .= '<span' . ($i % 2 === 1 ? ' class="evs-reg-f2"' : '') . $pos . '>' . self::h($texte) . '</span>';
		}
		// Légende quand les deux courbes sont tracées
		$legende = count($avant) > 0 ? '<span class="evs-reg-legende"><i class="evs-reg-lg-avant"></i>' . self::h(self::t('Avant')) . ' <i class="evs-reg-lg-peq"></i>' . self::h(self::t('Après')) . '</span>' : '';
		$legende .= ($avecBandes && count($courbe) > 0) ? '<span class="evs-reg-legende"><i class="evs-reg-lg-geq"></i>' . self::h(self::t('Graphique')) . ' <i class="evs-reg-lg-peq"></i>' . self::h(self::t('Paramétrique')) . '</span>' : '';
		return '<div class="evs-reg-echelle">' . $legende . '<span>' . self::h(sprintf(self::t('Échelle ± %d dB'), $echelle)) . '</span></div>' . $svg . $freq . '</div>';
	}

	/** Boutons d'un profil (visibles en mode modification) : renommer, préréglage et, au niveau 2 seulement, supprimer (sauf le profil d'origine du lecteur) ; données du profil en attributs */
	private static function htmlActionsProfil(array $p, $niveau) {
		return '<div class="evs-reg-pacts" data-evs-pid="' . intval($p['id']) . '" data-evs-pnom="' . self::h($p['nom']) . '" data-evs-putilise="' . intval($p['utilisePar']) . '">'
			. '<button type="button" data-role="none" data-evs-pact="regler">' . self::h(self::t('Régler…')) . '</button>'
			. '<button type="button" data-role="none" data-evs-pact="renommer">' . self::h(self::t('Renommer')) . '</button>'
			. ($niveau >= 2 && empty($p['original']) ? '<button type="button" data-role="none" class="evs-reg-psup" data-evs-pact="supprimer">⛔ ' . self::h(self::t('Supprimer')) . '</button>' : '')
			. '</div>';
	}

	/** Profils d'un type (DSP ou EQ) en accordéon : une seule courbe ouverte (celle de l'entrée en cours), gain max en orange à partir de +10 dB, repli mobile des autres */
	private static function htmlProfils(array $profils, $courantEq, $type = 'DSP', $niveau = 0) {
		$profils = array_values(array_filter($profils, function ($p) use ($type) { return $p['type'] === $type; }));
		if (count($profils) === 0) {
			return '';
		}
		$estDsp = $type === 'DSP';
		// « Nouveau profil » en mode modification seulement (CSS : .evs-reg-edition) ; sur la ligne du titre
		$html = '<section class="evs-reg-sec evs-reg-profils evs-reg-droite" data-evs-pdsp="' . ($estDsp ? '1' : '0') . '"><div class="evs-reg-ptitre"><h4>' . self::h(sprintf($estDsp ? self::t('Profils DSP (%d)') : self::t('Profils égaliseur (%d)'), count($profils))) . '</h4>'
			. ($niveau >= 1 ? '<div class="evs-reg-pnouveau"><button type="button" data-role="none" data-evs-pact="ajouter">＋ ' . self::h(self::t('Nouveau profil')) . '</button></div>' : '') . '</div>';
		$caches = 0;
		// Les 3 premiers profils ont leur courbe ouverte, les suivants sont repliés (sur téléphone : derrière « Voir les N profils », sauf celui de l'entrée en cours) ;
		// Les 3 suivants (evs-reg-suite) sont ouverts par le script dans une grande fenêtre, où les courbes sont sur deux colonnes
		foreach (array_values($profils) as $rang => $p) {
			$ouvert = $rang < 3;
			$replie = !$ouvert && $p['id'] !== $courantEq;
			$caches += $replie ? 1 : 0;
			$fort = $p['gainMax'] >= 10;
			$html .= '<div class="evs-reg-profil' . ($ouvert ? ' evs-reg-ouvert' : ($rang < 6 ? ' evs-reg-suite' : '')) . ($replie ? ' evs-reg-repli' : '') . '">'
				. '<button type="button" data-role="none" class="evs-reg-profil-tete" aria-expanded="' . ($ouvert ? 'true' : 'false') . '">'
				. '<b>' . self::h($p['nom']) . '</b><span class="evs-reg-type">' . self::h($p['type']) . '</span>'
				. '<small>' . self::h(sprintf(self::t('utilisé par %d'), $p['utilisePar'])) . '</small>'
				. '<span class="evs-reg-gain' . ($fort ? ' evs-reg-fort' : '') . '">' . self::h(sprintf('max %s%s dB', $p['gainMax'] < 0 ? '−' : '+', rtrim(rtrim(number_format(abs($p['gainMax']), 1, ',', ''), '0'), ','))) . '</span></button>'
				. '<div class="evs-reg-profil-corps"' . ($ouvert ? '' : ' hidden') . '>' . self::svgCourbe($p)
				. ($niveau >= 1 ? self::htmlActionsProfil($p, $niveau) : '') . '</div></div>';
		}
		if ($caches > 0) {
			$html .= '<button type="button" data-role="none" class="evs-reg-voir" data-evs-voir="' . self::h(sprintf(self::t('Voir les %d profils'), count($profils))) . '" data-evs-moins="' . self::h(self::t('Réduire')) . '">' . self::h(sprintf(self::t('Voir les %d profils'), count($profils))) . '</button>';
		}
		return $html . '</section>';
	}

	/**
	 * Contenu de la fenêtre « Réglages avancés » (lecture seule).
	 * @param array $donnees résultat de lire() ; $bandeau tableau libellé => valeur de l'état du lecteur ; $depuis âge de la lecture en secondes ;
	 * $modifiable true : l'équipement autorise la modification (bouton « Modifier » et contrôles) ;
	 * $enPlus onglets fournis tout prêts (Style sonore, Qualité) : identifiant => [titre, html, apres : identifiant de l'onglet qui précède, '' : à la fin ; classe : classes du panneau, facultatif]
	 * @return string HTML (sans style ni script : ajoutés par le rendu des fenêtres)
	 */
	public static function html(array $donnees, array $bandeau, $depuis, $modifiable = false, array $enPlus = array()) {
		$onglets = $donnees['onglets'];
		foreach ($enPlus as $id => $o) {
			$rang = array_search($o['apres'], array_keys($onglets), true);
			$rang = $rang === false ? count($onglets) : $rang + 1;
			$onglets = array_slice($onglets, 0, $rang, true) + array($id => $o) + array_slice($onglets, $rang, null, true);
		}
		// $modifiable : false/0 lecture seule ; true/1 modification sécurisée ; 2 toutes les modifications (dangereux)
		$tout = intval($modifiable) === 2;
		// Avis en tête d'un onglet (réglage sans effet sur la sortie en cours)
		$avis = function ($id) use ($donnees) { return isset($donnees['avis'][$id]) ? '<p class="evs-reg-avis"><i class="fas fa-info-circle" aria-hidden="true"></i><span>' . self::h($donnees['avis'][$id]) . '</span></p>' : ''; };
		$html = '<div class="evs-reg' . ($tout ? ' evs-reg-danger' : '') . '"><div class="evs-reg-tete"><div class="evs-reg-haut">';
		if (count($bandeau) > 0) {
			$html .= '<div class="evs-reg-bandeau">';
			foreach ($bandeau as $libelle => $valeur) {
				// Valeur simple, ou tableau [valeur, info, repere] : l'info-bulle s'affiche à côté du libellé, le repère permet au script de mettre la valeur à jour
				$bulleBandeau = is_array($valeur) && isset($valeur['info']) ? (string) $valeur['info'] : '';
				$repere = is_array($valeur) && isset($valeur['repere']) ? ' data-evs-bandeau="' . self::h($valeur['repere']) . '"' : '';
				$valeur = is_array($valeur) ? $valeur['valeur'] : $valeur;
				$html .= '<span><small>' . self::h($libelle) . ($bulleBandeau !== '' ? ' <span class="evs-reg-i" tabindex="0" role="note" data-i="' . self::h($bulleBandeau) . '" aria-label="' . self::h($bulleBandeau) . '">i</span>' : '') . '</small><b' . $repere . '>' . self::h($valeur) . '</b></span>';
			}
			$html .= '</div>';
		}
		// « Relire » et « Modifier » à droite du bandeau, chacun avec son info-bulle
		$aide = function ($texte) {
			return '<span class="evs-reg-i evs-reg-i-bord" tabindex="0" role="note" data-i="' . self::h($texte) . '" aria-label="' . self::h($texte) . '">i</span>';
		};
		// Âge de la lecture (et mention de lecture seule) en tête de l'info-bulle de « Relire » ; phrase sur la modification en tête de celle de « Modifier »
		$debutRelire = sprintf(self::t('Lu il y a %d s.'), max(0, intval($depuis))) . ' ' . ($modifiable ? '' : self::t('Lecture seule : aucun réglage n\'est modifié depuis Jeedom.') . ' ');
		// Mode « toutes les modifications » : avertissement court entre le bandeau et les boutons, la phrase complète est dans l'info-bulle
		if ($tout) {
			$risque = self::t('Mode « toutes les modifications » : une mauvaise valeur (volume, protection…) peut abîmer le matériel ou l\'audition.');
			$html .= '<div class="evs-reg-alerte" role="alert"><small>' . self::h(self::t('Toutes les modifications')) . $aide($risque) . '</small><b>⛔ ' . self::h(self::t('Mode dangereux')) . '</b></div>';
		}
		$html .= '<div class="evs-reg-actions"><div class="evs-reg-boutons"><span class="evs-reg-act"><button type="button" data-role="none" class="evs-reg-relire">' . self::h(self::t('Relire')) . '</button>'
			. $aide($debutRelire . self::t('Relit tous les réglages sur le lecteur et met le bandeau à jour.')) . '</span>';
		if ($modifiable) {
			$html .= '<span class="evs-reg-act"><button type="button" data-role="none" class="evs-reg-modifier" data-evs-modifier="' . self::h(self::t('Modifier')) . '" data-evs-terminer="' . self::h(self::t('Terminer')) . '">' . self::h(self::t('Modifier')) . '</button>'
				. $aide(($tout ? self::t('⛔ Mode « toutes les modifications » (dangereux) : après « Modifier », même la protection, la limite et le transfert du volume sont modifiables ; seuls la remise à zéro et les suppressions restent bloquées.') : self::t('Modification possible après « Modifier » ; protection et limite de volume restent en lecture seule.')) . ' ' . self::t('Chaque changement est appliqué immédiatement sur le lecteur, puis relu. « Terminer » ferme seulement le mode modification (rien à valider).')) . '</span>';
		}
		// Un seul message d'envoi pour toute la fenêtre, sous les boutons (place réservée : le bandeau ne grandit pas)
		$html .= '</div><span class="evs-reg-stat" aria-live="polite"></span></div></div><div class="evs-reg-onglets" role="tablist">';
		$premier = true;
		foreach ($onglets as $id => $o) {
			$html .= '<button type="button" data-role="none" role="tab" data-evs-onglet="' . self::h($id) . '" aria-selected="' . ($premier ? 'true' : 'false') . '">' . self::h($o['titre']) . '</button>';
			$premier = false;
		}
		$html .= '</div></div>';
		$premier = true;
		foreach ($onglets as $id => $o) {
			$html .= '<div class="evs-reg-panneau' . ($id === 'dsp' || $id === 'egaliseur' ? ' evs-reg-deux' : (isset($o['html']) ? ' ' . ($o['classe'] ?? 'evs-reg-deux evs-st') : '')) . '" role="tabpanel" data-evs-panneau="' . self::h($id) . '"' . ($premier ? '' : ' hidden') . '>';
			if (isset($o['html'])) {
				$html .= $o['html'];
			} elseif ($id === 'dsp' || $id === 'egaliseur') {
				$dsp = $donnees['dsp'];
				$html .= $avis($id);
				if ($id === 'dsp') {
					// Onglet DSP : entrées à gauche, profils DSP à droite (deux colonnes ; une seule sur téléphone)
					$html .= self::htmlSources(self::t('Entrées'), $dsp['entrees'], $dsp['courant'], self::t('entrées'), $modifiable, true, $dsp['profils'])
						. self::htmlProfils($dsp['profils'], $dsp['courantEq'], 'DSP', intval($modifiable));
					$vide = count($dsp['entrees']) + count($dsp['profils']) === 0;
				} else {
					// Onglet Égaliseur : sorties numériques à gauche, profils d'égaliseur à droite
					$html .= self::htmlSources(self::t('Sorties numériques'), $dsp['sorties'], -1, self::t('sorties'), $modifiable, false, $dsp['profils'])
						. self::htmlProfils($dsp['profils'], -1, 'EQ', intval($modifiable));
					$vide = count($dsp['sorties']) + count($dsp['profils']) === 0;
				}
				if ($vide) {
					$html .= '<div class="evs-reg-vide">' . self::h(self::t('Ce lecteur ne donne pas de réglage DSP ou d\'égaliseur.')) . '</div>';
				}
			} else {
				$html .= $avis($id);
				foreach ($o['sections'] as $sec) {
					$html .= '<section class="evs-reg-sec">' . ($sec['titre'] !== '' ? '<h4>' . self::h($sec['titre']) . '</h4>' : '') . self::htmlLignes($sec['lignes'], $modifiable) . '</section>';
				}
				if (count($o['sections']) === 0) {
					$html .= '<div class="evs-reg-vide">' . self::h(self::t('Ce lecteur ne propose pas ces réglages.')) . '</div>';
				}
			}
			$html .= '</div>';
			$premier = false;
		}
		if ($donnees['erreurs'] > 0) {
			$html .= '<div class="evs-reg-vide">' . self::h(sprintf(self::t('%d page(s) du lecteur n\'ont pas répondu.'), $donnees['erreurs'])) . '</div>';
		}
		return $html . '</div>';
	}

	/** Script des info-bulles « i » (variable JS « m » : la fenêtre), partagé avec les fenêtres Style sonore et Qualité ; @return string JavaScript */
	public static function scriptBulles() {
		return <<<'JS'
// Info-bulles « i » : un seul élément posé dans la fenêtre, placé à côté du « i » puis ramené dans la zone visible
// (fenêtre, et ancêtres qui défilent ou masquent le débordement) : jamais tronqué ni hors de l'écran
var evsBulle = null
function evsBulleMontrer(i) {
  var racine = i.closest('.evs-reg'); var texte = i.getAttribute('data-i')
  if (!racine || !texte) return
  if (!evsBulle || !racine.contains(evsBulle)) { evsBulle = document.createElement('div'); evsBulle.className = 'evs-reg-bulle'; evsBulle.setAttribute('role', 'tooltip'); racine.appendChild(evsBulle) }
  evsBulle.textContent = texte; evsBulle.style.display = 'block'; evsBulle.style.left = '0px'; evsBulle.style.top = '0px'
  var zone = { l: 0, t: 0, r: window.innerWidth, b: window.innerHeight }
  for (var e = racine.parentNode; e && e.nodeType === 1; e = e.parentNode) {
    var o = window.getComputedStyle(e)
    if (/(auto|scroll|hidden|clip)/.test(o.overflowY + o.overflowX)) {
      var q = e.getBoundingClientRect()
      zone.l = Math.max(zone.l, q.left); zone.t = Math.max(zone.t, q.top); zone.r = Math.min(zone.r, q.right); zone.b = Math.min(zone.b, q.bottom)
    }
  }
  var rr = racine.getBoundingClientRect(), ir = i.getBoundingClientRect()
  evsBulle.style.maxWidth = Math.max(120, Math.min(300, zone.r - zone.l - 16)) + 'px'
  var br = evsBulle.getBoundingClientRect()
  var x = Math.max(zone.l + 8, Math.min(ir.left, zone.r - 8 - br.width))
  var y = ir.bottom + 6
  if (y + br.height > zone.b - 8) y = ir.top - 6 - br.height
  if (y < zone.t + 8) y = Math.max(zone.t + 8, Math.min(ir.bottom + 6, zone.b - 8 - br.height))
  evsBulle.style.left = (x - rr.left) + 'px'; evsBulle.style.top = (y - rr.top) + 'px'
}
function evsBulleCacher() { if (evsBulle) evsBulle.style.display = 'none' }
m.addEventListener('mouseover', function (e) { var i = e.target.closest && e.target.closest('.evs-reg-i'); if (i && m.contains(i)) evsBulleMontrer(i) })
m.addEventListener('mouseout', function (e) { if (e.target.closest && e.target.closest('.evs-reg-i')) evsBulleCacher() })
m.addEventListener('focusin', function (e) { var i = e.target.closest && e.target.closest('.evs-reg-i'); if (i && m.contains(i)) evsBulleMontrer(i) })
m.addEventListener('focusout', function (e) { if (e.target.closest && e.target.closest('.evs-reg-i')) evsBulleCacher() })

JS;
	}

	/** JavaScript de la question du plugin (window.eversoloDemander, voir desktop/js/eversolo.question.js) ; renvoie le script (chaîne) */
	public static function scriptQuestion() {
		return "\n" . file_get_contents(__DIR__ . '/../../desktop/js/eversolo.question.js') . "\n";
	}

	/** JavaScript des listes à choix du plugin (voir desktop/js/eversolo.menus.js), appliqué à la fenêtre « m » ; renvoie le script (chaîne) */
	public static function scriptMenus() {
		return "\n" . file_get_contents(__DIR__ . '/../../desktop/js/eversolo.menus.js') . "\n;window.eversoloMenus(m)\n";
	}

	/**
	 * JavaScript qui colore la barre des curseurs, du bord gauche (ou du 0, s'il est au milieu) jusqu'au bouton (variables --b-d, --b-f et --b-z, de 0 à 1, lues par eversolo.boutons.css).
	 * Suit le glissé et tout changement de la valeur affichée ; « m » est la fenêtre. appui maintenu sur « − » et « + » (desktop/js/eversolo.maintien.js). Renvoie le script (chaîne).
	 */
	public static function scriptCurseurs() {
		return <<<'JS'
;(function () {
  var remplir = function () {
    m.querySelectorAll('input[type=range]').forEach(function (r) {
      var bas = parseFloat(r.min) || 0, haut = parseFloat(r.max), place = function (v) { return haut > bas ? (v - bas) / (haut - bas) : 0 }
      var part = place(parseFloat(r.value)), zero = bas < 0 && haut > 0 && !r.hasAttribute('data-evs-log')
      // De négatif à positif (sauf échelle logarithmique : fréquence, Q) : la couleur va du 0 au bouton ; sinon, du bord gauche au bouton (-1 : avant le bord)
      r.toggleAttribute('data-evs-zero', zero)
      r.style.setProperty('--b-z', place(0).toFixed(4))
      r.style.setProperty('--b-d', zero ? Math.min(part, place(0)).toFixed(4) : '-1')
      r.style.setProperty('--b-f', zero ? Math.max(part, place(0)).toFixed(4) : part.toFixed(4))
    })
  }
  m.addEventListener('input', remplir)
  new MutationObserver(remplir).observe(m, { childList: true, subtree: true, characterData: true })
  remplir()
})()

JS
			. file_get_contents(__DIR__ . '/../../desktop/js/eversolo.maintien.js') . "\nwindow.eversoloMaintienBarres(m)\n";
	}

	/**
	 * Script de la fenêtre (variable JS « m » : la fenêtre) : onglets, accordéons, « Voir les N… », « Relire » et, pour un équipement qui autorise la modification,
	 * le mode modification (listes, interrupteurs, − / +) qui écrit par l'ajax du plugin puis affiche la valeur relue sur le lecteur.
	 * @param int $idEq identifiant de l'équipement ; $urlAjax adresse de l'ajax (réglages Jeedom par défaut)
	 */
	public static function script($idEq = 0, $urlAjax = 'plugins/eversolo/core/ajax/eversolo.ajax.php') {
		$textes = array('oui' => self::t('Oui'), 'non' => self::t('Non'), 'envoi' => self::t('envoi…'), 'erreur' => self::t('Échec de l\'envoi au lecteur.'),
			'valeurActuelle' => self::t('Valeur actuelle sur le lecteur :'), 'profil' => self::t('Profil'), 'dspActif' => self::t('DSP actif'), 'inactif' => self::t('Inactif'), 'choixErreur' => self::t('Choix illisibles.'),
			'profilNom' => self::t('Nom du profil (1 à 24 caractères) :'), 'profilPreset' => self::t('Remplacer la courbe du profil « %n » par le préréglage « %s » ? Le profil est sauvegardé sur Jeedom avant le changement.'),
			'profilSupprimer' => self::t('Supprimer le profil « %n » ? Il est sauvegardé sur Jeedom avant. Retapez son nom pour confirmer :'), 'profilEnregistre' => self::t('Réglages enregistrés sur le lecteur.'), 'delaiLib' => self::t('Délai'), 'gauche' => self::t('gauche'), 'droite' => self::t('droite'), 'edEssaye' => self::t('Essai appliqué au lecteur : écoutez, puis Garder ou Revenir en arrière.'), 'edGarde' => self::t('Réglage gardé : vous pouvez continuer à régler.'), 'edRevenu' => self::t('Réglage d\'ouverture remis sur le lecteur.'), 'edRestaure' => self::t('Dernier essai remis sur le lecteur.'), 'profilUtilise' => self::t('Profil utilisé : changez d\'abord celui des entrées.'), 'profilNouveau' => self::t('Nouveau profil'), 'profilRenommer' => self::t('Renommer le profil'), 'profilSuppr' => self::t('Supprimer le profil'),
			'creer' => self::t('Créer'), 'renommer' => self::t('Renommer'), 'supprimer' => self::t('Supprimer'), 'message' => self::t('Réglages avancés'));
		$js = <<<'JS'
var T = __TEXTES__, EQ = __ID__, URL_AJAX = __URL__, evsModifie = false
// Appel de l'ajax du plugin (POST) : renvoie la réponse JSON {state, result}
function evsPost(action, params) {
  var c = new URLSearchParams(); c.append('action', action); c.append('id', EQ)
  Object.keys(params).forEach(function (k) { c.append(k, params[k]) })
  return fetch(URL_AJAX, { method: 'POST', credentials: 'same-origin', body: c }).then(function (r) { return r.json() })
}
// État d'une ligne : « envoi… » (cls at), ou rien
function evsStat(l, texte, cls) { var s = (l.closest('.evs-reg') || l).querySelector('.evs-reg-stat'); if (s) { s.textContent = texte; s.className = 'evs-reg-stat ' + (cls || '') } }
// Encadré d'écart sous une ligne (texte vide : le retire)
// Liste d'un réglage, ouverte par-dessus la fenêtre (eversolo.menus.js) ; entrées : ligne, choix { index, titre }, index en cours, fonction(index) appelée si le choix change
function evsListe(l, choix, courant, suite) {
  var rang = -1
  choix.forEach(function (o, i) { if (String(o.index) === String(courant)) rang = i })
  window.eversoloMenuOuvrir(m, l.querySelector('.evs-reg-sel'), l.querySelector('.evs-reg-t').textContent, choix.map(function (o) { return { texte: o.titre } }), rang, function (i) { suite(String(choix[i].index)) })
}
function evsEcart(l, texte) {
  var e = l.nextElementSibling
  if (e && e.classList.contains('evs-reg-ecart')) e.remove()
  if (!texte) return
  e = document.createElement('div'); e.className = 'evs-reg-ecart'; e.setAttribute('role', 'alert'); e.textContent = texte
  l.parentNode.insertBefore(e, l.nextSibling)
}
// Grise les réglages dont l'interrupteur est sur Non (entrée : racine de la fenêtre) ; un réglage grisé ne réagit plus aux clics
function evsDep(racine) {
  racine.querySelectorAll('[data-evs-dep]').forEach(function (x) {
    var maitre = racine.querySelector('[data-evs-tag="' + x.getAttribute('data-evs-dep') + '"] .evs-reg-inter')
    var inactif = !!maitre && maitre.getAttribute('aria-checked') !== 'true'
    x.classList.toggle('evs-reg-inactif', inactif)
    x.querySelectorAll('button, input').forEach(function (bt) { bt.disabled = inactif })
  })
}
// Affiche la valeur relue sur le lecteur (réel : texte, etat, progress)
function evsMaj(l, reel) {
  var type = l.getAttribute('data-evs-edit'), v = l.querySelector('.evs-reg-v')
  if (type === 'liste') {
    l.querySelector('.evs-reg-sel span').textContent = reel.texte; v.textContent = reel.texte
    if (l.evsPositions) { l.setAttribute('data-evs-progress', evsPosition(l, reel.index)); if (l.evsVoulu == null) evsPasPoser(l, evsPosition(l, reel.index)) }
  }
  else if (type === 'interrupteur') {
    var b = l.querySelector('.evs-reg-inter'); b.classList.toggle('on', !!reel.etat); b.setAttribute('aria-checked', reel.etat ? 'true' : 'false')
    v.innerHTML = '<span class="evs-reg-pastille evs-reg-' + (reel.etat ? 'oui' : 'non') + '">' + (reel.etat ? T.oui : T.non) + '</span>'
  } else { l.setAttribute('data-evs-progress', reel.progress); v.textContent = reel.texte; if (l.evsVoulu == null) evsPasPoser(l, reel.progress, reel.texte) }
  var rac = l.closest('.evs-reg'); if (rac) evsDep(rac)
}
// Curseur d'un réglage. Position (0 au maximum) d'un choix de la liste du lecteur (index)
function evsPosition(l, index) { for (var i = 0; i < l.evsPositions.length; i++) if (l.evsPositions[i].index === index) return i; return 0 }
// Texte de la position n : titre du choix, ou valeur calculée sur l'échelle du lecteur (« bas|haut|unité|sans signe »)
function evsPasTexte(l, n) {
  if (l.evsPositions) return l.evsPositions[n].titre
  var e = (l.getAttribute('data-evs-echelle') || '').split('|'), max = parseInt(l.getAttribute('data-evs-max'), 10) || 1
  if (e.length !== 4) return Math.round(n * 100 / max) + ' %'
  var x = Math.round((parseFloat(e[0]) + n * (e[1] - e[0]) / max) * 100) / 100
  return (e[3] === '1' ? Math.abs(x) : x) + (e[2] ? ' ' + e[2] : '')
}
// Pose la barre et la valeur sur la position n (texte : celui du lecteur, sinon calculé)
function evsPasPoser(l, n, texte) {
  var r = l.querySelector('.evs-reg-pas input'); if (texte === undefined) texte = evsPasTexte(l, n)
  r.value = n - (parseInt(r.getAttribute('data-evs-zero-a'), 10) || 0); r.setAttribute('aria-valuetext', texte)
  l.querySelector('.evs-reg-pas output').textContent = texte
}
// Demande la position n : affichée tout de suite, envoyée au lecteur après 0,4 s sans autre appui
function evsPasVouloir(l, n) {
  l.evsGlisse = false; l.evsVoulu = n; evsPasPoser(l, n); clearTimeout(l.evsMinuterie)
  l.evsMinuterie = setTimeout(function () { l.evsMinuterie = null; evsPasEnvoyer(l) }, 400)
}
// Envoie la position demandée ; pendant une écriture ou un glissé, elle attend son tour
function evsPasEnvoyer(l) {
  if (l.evsVoulu == null || l.evsOccupe || l.evsMinuterie || l.evsGlisse) return
  var n = l.evsVoulu; l.evsVoulu = null
  if (n !== parseInt(l.getAttribute('data-evs-progress'), 10)) evsEcrire(l, l.evsPositions ? l.evsPositions[n].index : n)
}
// Écriture refusée : la barre revient à la valeur du lecteur (sauf si une autre valeur a été demandée entre-temps)
function evsPasRevenir(l) {
  if (l.evsVoulu == null && l.querySelector('.evs-reg-pas') && l.hasAttribute('data-evs-progress')) evsPasPoser(l, parseInt(l.getAttribute('data-evs-progress'), 10))
  evsPasEnvoyer(l)
}
// Listes montrées en curseur : lit leurs choix (une fois) et règle la barre ; choix illisibles : la liste habituelle revient
function evsBarres(racine) {
  racine.querySelectorAll('[data-evs-barre]').forEach(function (l) {
    if (l.evsPositions || l.evsLecture) return
    l.evsLecture = true
    var liste = function () { l.querySelector('.evs-reg-pas').hidden = true; l.querySelector('.evs-reg-sel').hidden = false }
    evsPost('reglagesChoix', { tag: l.getAttribute('data-evs-tag') }).then(function (rep) {
      if (!rep || rep.state !== 'ok' || rep.result.choix.length < 2) return liste()
      // Choix sans nombre (« Défaut ») au début, puis de la plus petite valeur à la plus grande
      var valeur = function (o) { var x = parseFloat(o.titre.replace(',', '.')); return isNaN(x) ? -Infinity : x }
      l.evsPositions = rep.result.choix.slice().sort(function (a, b) { var x = valeur(a), y = valeur(b); return x === y ? a.index - b.index : x < y ? -1 : 1 })
      var n = evsPosition(l, rep.result.courant), r = l.querySelector('.evs-reg-pas input')
      l.setAttribute('data-evs-max', l.evsPositions.length - 1); l.setAttribute('data-evs-progress', n); r.max = l.evsPositions.length - 1
      l.querySelectorAll('.evs-reg-pas button, .evs-reg-pas input').forEach(function (x) { x.disabled = false })
      evsPasPoser(l, n)
    }).catch(liste)
  })
}
// Bandeau gris du haut : valeurs Oui / Non remises à jour sans relire la fenêtre (valeurs : { dsp: 1, egaliseur: 0, caisson: 1 })
function evsBandeau(valeurs) {
  Object.keys(valeurs || {}).forEach(function (k) { var b = m.querySelector('[data-evs-bandeau="' + k + '"]'); if (b) b.textContent = String(valeurs[k]) === '1' ? T.oui : T.non })
}
// Écrit un réglage (une écriture à la fois par ligne), affiche « envoi… » puis la valeur relue ou l'écart
function evsEcrire(l, valeur) {
  if (l.evsOccupe) return
  l.evsOccupe = true; l.removeAttribute('data-evs-etat'); evsEcart(l, ''); evsStat(l, T.envoi, 'at')
  evsPost('reglagesEcrire', { tag: l.getAttribute('data-evs-tag'), valeur: valeur }).then(function (r) {
    l.evsOccupe = false
    if (!r || r.state !== 'ok') { evsStat(l, '', ''); evsEcart(l, (r && r.result) ? String(r.result) : T.erreur); evsPasRevenir(l); return }
    var d = r.result
    evsMaj(l, d.reel); evsBandeau(d.bandeau)
    evsStat(l, '', '')
    if (d.ok) { evsModifie = true; l.setAttribute('data-evs-etat', 'ok') }
    else evsEcart(l, d.message + ' ' + T.valeurActuelle + ' ' + d.reel.texte)
    evsPasEnvoyer(l)
  }).catch(function () { l.evsOccupe = false; evsStat(l, '', ''); evsEcart(l, T.erreur); evsPasRevenir(l) })
}
// Affiche l'état relu d'une entrée DSP (reel : actif, eqId, profil)
function evsMajDsp(l, reel) {
  l.setAttribute('data-evs-actif', reel.actif ? '1' : '0'); l.setAttribute('data-evs-eq', reel.eqId)
  var b = l.querySelector('.evs-reg-inter'); b.classList.toggle('on', !!reel.actif); b.setAttribute('aria-checked', reel.actif ? 'true' : 'false')
  l.querySelector('.evs-reg-sel span').textContent = reel.profil || T.profil
  var v = l.querySelector('.evs-reg-v')
  v.innerHTML = '<span class="evs-reg-pastille evs-reg-' + (reel.actif ? 'oui' : 'non') + '">' + (reel.actif ? T.dspActif : T.inactif) + '</span> <small></small>'
  v.querySelector('small').textContent = reel.profil || ''
}
// Écrit le DSP d'une entrée (enable : '1', '0' ou null ; eq : id de profil ou null) puis affiche l'état relu
function evsDsp(l, enable, eq) {
  if (l.evsOccupe) return
  l.evsOccupe = true; l.removeAttribute('data-evs-etat'); evsEcart(l, ''); evsStat(l, T.envoi, 'at')
  var p = { source: l.getAttribute('data-evs-dsp'), dsp: l.getAttribute('data-evs-isdsp') }
  if (enable !== null) p.enable = enable
  if (eq !== null) p.eqId = eq
  evsPost('dspEcrire', p).then(function (r) {
    l.evsOccupe = false
    if (!r || r.state !== 'ok') { evsStat(l, '', ''); evsEcart(l, (r && r.result) ? String(r.result) : T.erreur); return }
    var d = r.result
    if (d.reel && d.reel.actif !== null) evsMajDsp(l, d.reel)
    evsBandeau(d.bandeau)
    evsStat(l, '', '')
    if (d.ok) { evsModifie = true; l.setAttribute('data-evs-etat', 'ok') }
    else evsEcart(l, d.message + ' ' + T.valeurActuelle + ' ' + (d.reel.profil || ''))
  }).catch(function () { l.evsOccupe = false; evsStat(l, '', ''); evsEcart(l, T.erreur) })
}
m.addEventListener('click', function (e) {
  var r = m.querySelector('.evs-reg'); if (!r) return
  var mo = e.target.closest('.evs-reg-modifier')
  if (mo) {
    var on = r.classList.toggle('evs-reg-edition'); mo.textContent = on ? mo.getAttribute('data-evs-terminer') : mo.getAttribute('data-evs-modifier')
    if (on) evsBarres(r)
    if (!on) {
      // Terminer : les listes ouvertes et les messages sont annulés, la fenêtre revient en lecture ; si un réglage a changé, tout est relu (bandeau compris)
      window.eversoloMenuFermer()
      m.querySelectorAll('.evs-reg-ecart').forEach(function (x) { x.remove() })
      m.querySelectorAll('.evs-reg-stat').forEach(function (x) { x.textContent = ''; x.className = 'evs-reg-stat' })
      if (evsModifie && window.eversoloRelireReglages) { evsModifie = false; mo.disabled = true; window.eversoloRelireReglages(m) }
    }
    return
  }
  var l = e.target.closest('[data-evs-edit]'); if (!l || !r.classList.contains('evs-reg-edition')) return
  if (l.classList.contains('evs-reg-inactif')) return
  var type = l.getAttribute('data-evs-edit')
  if (type === 'dsp') {
    if (e.target.closest('.evs-reg-inter')) { evsDsp(l, l.getAttribute('data-evs-actif') === '1' ? '0' : '1', null); return }
    if (e.target.closest('.evs-reg-sel')) {
      var liste = []; try { liste = JSON.parse(l.closest('[data-evs-profils]').getAttribute('data-evs-profils')) } catch (x) {}
      evsListe(l, liste, l.getAttribute('data-evs-eq'), function (index) { evsDsp(l, null, index) })
      return
    }
    return
  }
  if (e.target.closest('.evs-reg-inter')) { evsEcrire(l, e.target.closest('.evs-reg-inter').getAttribute('aria-checked') === 'true' ? 'off' : 'on'); return }
  var pas = e.target.closest('[data-evs-pas]')
  if (pas) {
    var base = l.evsVoulu != null ? l.evsVoulu : parseInt(l.getAttribute('data-evs-progress'), 10) || 0
    var n = Math.max(0, Math.min(parseInt(l.getAttribute('data-evs-max'), 10) || 0, base + parseInt(pas.getAttribute('data-evs-pas'), 10) * (pas.evsFois || 1)))
    if (n !== base) evsPasVouloir(l, n)
    return
  }
  var sel = e.target.closest('.evs-reg-sel')
  if (sel) {
    // Les choix sont lus sur le lecteur ; un appui ailleurs pendant la lecture annule l'ouverture
    var annule = false, annuler = function () { annule = true }
    evsStat(l, T.envoi, 'at'); setTimeout(function () { document.addEventListener('click', annuler, { capture: true, once: true }) }, 0)
    evsPost('reglagesChoix', { tag: l.getAttribute('data-evs-tag') }).then(function (rep) {
      evsStat(l, '', ''); document.removeEventListener('click', annuler, true)
      if (annule || !document.contains(l) || !r.classList.contains('evs-reg-edition')) return
      if (!rep || rep.state !== 'ok') { evsEcart(l, (rep && rep.result) ? String(rep.result) : T.choixErreur); return }
      evsListe(l, rep.result.choix, rep.result.courant, function (index) { evsEcrire(l, index) })
    }).catch(function () { document.removeEventListener('click', annuler, true); evsStat(l, '', ''); evsEcart(l, T.choixErreur) })
    return
  }
})
// Curseur d'un réglage : la valeur suit le glissé, l'envoi part quand on le lâche
;['input', 'change'].forEach(function (nom) {
  m.addEventListener(nom, function (e) {
    var r = e.target.closest('.evs-reg-pas input'), l = r && r.closest('[data-evs-edit]'); if (!l) return
    var n = parseInt(r.value, 10) + (parseInt(r.getAttribute('data-evs-zero-a'), 10) || 0)
    l.evsGlisse = nom === 'input'
    if (nom === 'change') return evsPasVouloir(l, n)
    clearTimeout(l.evsMinuterie); l.evsMinuterie = null; l.evsVoulu = n; evsPasPoser(l, n)
  })
})

// Édition des profils (nouveau, renommer, préréglage, supprimer) ; la fenêtre est relue après chaque changement réussi
function evsProfil(bouton) {
  if (bouton.evsOccupe) return
  var act = bouton.getAttribute('data-evs-pact'), sec = bouton.closest('[data-evs-pdsp]'), zone = bouton.closest('[data-evs-pid]')
  var p = { act: act, dsp: sec ? sec.getAttribute('data-evs-pdsp') : '1' }
  if (zone) { p.profil = zone.getAttribute('data-evs-pid'); var nomActuel = zone.getAttribute('data-evs-pnom') }
  if (act === 'ajouter' || act === 'renommer') {
    window.eversoloDemander({ dans: evsZoneDlg(), titre: act === 'renommer' ? T.profilRenommer : T.profilNouveau, texte: T.profilNom, saisie: act === 'renommer' ? nomActuel : '', max: 24,
      ok: act === 'renommer' ? T.renommer : T.creer, icone: act === 'renommer' ? 'fas fa-check' : 'fas fa-plus' }).then(function (n) { if (n !== null) { p.nom = n; evsProfilEnvoyer(bouton, p) } })
  } else if (act === 'regler') {
    evsEditeur('ouvrir', sec.getAttribute('data-evs-pdsp'), zone.getAttribute('data-evs-pid'), {}).then(function (r) { if (r) evsEdOuvrir(r) }); return
  } else if (act === 'supprimer') {
    if (zone.getAttribute('data-evs-putilise') !== '0') { evsMessage(T.profilUtilise); return }
    window.eversoloDemander({ dans: evsZoneDlg(), titre: T.profilSuppr, texte: T.profilSupprimer.replace('%n', function () { return nomActuel }), saisie: '', attendu: nomActuel.trim(), ok: T.supprimer, icone: 'fas fa-trash-alt', danger: true })
      .then(function (c) { if (c !== null) { p.confirmation = c; evsProfilEnvoyer(bouton, p) } })
  } else evsProfilEnvoyer(bouton, p)
}
// Zone où poser une question : la fenêtre ouverte
function evsZoneDlg() { return m.querySelector('.evs-reg') || m }
// Message d'erreur ou d'information, dans une petite fenêtre du plugin
function evsMessage(texte) { window.eversoloDemander({ dans: evsZoneDlg(), titre: T.message, texte: texte, info: true }) }
// Envoie au lecteur la modification d'un profil, puis relit la fenêtre
function evsProfilEnvoyer(bouton, p) {
  var bar = bouton.closest('.evs-reg-profils') || m
  bouton.evsOccupe = true; evsStat(bar, T.envoi, 'at')
  evsPost('profilEcrire', p).then(function (r) {
    bouton.evsOccupe = false; evsStat(bar, '', '')
    if (!r || r.state !== 'ok') { evsMessage((r && r.result) ? String(r.result) : T.erreur); return }
    if (!r.result.ok) { evsMessage(r.result.message); return }
    if (window.eversoloRelireReglages) window.eversoloRelireReglages(m)
  }).catch(function () { bouton.evsOccupe = false; evsStat(bar, '', ''); evsMessage(T.erreur) })
}
m.addEventListener('click', function (e) {
  var b = e.target.closest('[data-evs-pact]'); if (!b) return
  var r = m.querySelector('.evs-reg'); if (!r || !r.classList.contains('evs-reg-edition')) return
  e.stopPropagation(); evsProfil(b)
})
// Fenêtre d'édition d'un profil. Les réglages ne changent que l'aperçu tracé dans la page ; le lecteur n'est atteint que par
// Essayer, un préréglage, Enregistrer et les retours (Revenir en arrière, Restaurer dernier essai).
// Réponse en dB d'un filtre à la fréquence f (Hz) : biquad RBJ pour les filtres du second ordre, formules du premier ordre pour les autres ; approximation de la courbe du lecteur
function evsRepFiltre(t, fc, g, q, f) {
  var x = f / fc, G, re, im, d
  if (t === 10) return -10 * Math.log10(1 + x * x)
  if (t === 11) return 10 * Math.log10(x * x / (1 + x * x))
  if (t === 12 || t === 13) {
    G = Math.pow(10, g / 20); d = 1 + x * x
    if (t === 12) { re = 1 + (G - 1) / d; im = -(G - 1) * x / d } else { re = 1 + (G - 1) * x * x / d; im = (G - 1) * x / d }
    return 10 * Math.log10(re * re + im * im)
  }
  if (t === 1 || t === 9 || t === 14) return 0
  var w0 = 2 * Math.PI * fc / 48000, c = Math.cos(w0), s = Math.sin(w0), al = s / (2 * Math.max(q, 0.01)), A = Math.pow(10, g / 40), r = 2 * Math.sqrt(A) * al
  var b0, b1, b2, a0, a1, a2
  if (t === 2) { b0 = (1 - c) / 2; b1 = 1 - c; b2 = b0; a0 = 1 + al; a1 = -2 * c; a2 = 1 - al }
  else if (t === 3) { b0 = (1 + c) / 2; b1 = -(1 + c); b2 = b0; a0 = 1 + al; a1 = -2 * c; a2 = 1 - al }
  else if (t === 4) { b0 = al; b1 = 0; b2 = -al; a0 = 1 + al; a1 = -2 * c; a2 = 1 - al }
  else if (t === 5) { b0 = 1; b1 = -2 * c; b2 = 1; a0 = 1 + al; a1 = -2 * c; a2 = 1 - al }
  else if (t === 7) { b0 = A * ((A + 1) - (A - 1) * c + r); b1 = 2 * A * ((A - 1) - (A + 1) * c); b2 = A * ((A + 1) - (A - 1) * c - r); a0 = (A + 1) + (A - 1) * c + r; a1 = -2 * ((A - 1) + (A + 1) * c); a2 = (A + 1) + (A - 1) * c - r }
  else if (t === 8) { b0 = A * ((A + 1) + (A - 1) * c + r); b1 = -2 * A * ((A - 1) + (A + 1) * c); b2 = A * ((A + 1) + (A - 1) * c - r); a0 = (A + 1) - (A - 1) * c + r; a1 = 2 * ((A - 1) - (A + 1) * c); a2 = (A + 1) - (A - 1) * c - r }
  else { b0 = 1 + al * A; b1 = -2 * c; b2 = 1 - al * A; a0 = 1 + al / A; a1 = -2 * c; a2 = 1 - al / A }
  var w = 2 * Math.PI * f / 48000, c1 = Math.cos(w), s1 = Math.sin(w), c2 = Math.cos(2 * w), s2 = Math.sin(2 * w)
  var nr = b0 + b1 * c1 + b2 * c2, ni = -(b1 * s1 + b2 * s2), dr = a0 + a1 * c1 + a2 * c2, di = -(a1 * s1 + a2 * s2)
  return 10 * Math.log10((nr * nr + ni * ni) / (dr * dr + di * di))
}
// Gain total (dB) d'un réglage { global, bandes: [[fc, gain, q, type]], geq: [gain] } à la fréquence 10^xl ; freqs = fréquences du graphique 15 bandes
function evsRepTotale(cur, freqs, xl) {
  var f = Math.pow(10, xl), tot = cur.global || 0
  if (cur.enableEQ) cur.bandes.forEach(function (b) { tot += evsRepFiltre(b[3], b[0], b[1], b[2], f) })
  return tot
}
// Part du graphique 15 bandes (interpolée entre ses fréquences) : le lecteur ne la trace pas, l'aperçu l'ajoute en supposant qu'elle s'additionne
function evsRepGeq(cur, freqs, xl) {
  var tot = 0
  if (cur.enableGeq && cur.geq.length > 1 && freqs.length === cur.geq.length) {
    var k = 0; while (k < freqs.length - 2 && xl > Math.log10(freqs[k + 1])) k++
    var x0 = Math.log10(freqs[k]), x1 = Math.log10(freqs[k + 1]), u = Math.max(0, Math.min(1, (xl - x0) / (x1 - x0)))
    tot += cur.geq[k] + (cur.geq[k + 1] - cur.geq[k]) * u
  }
  return tot
}
function evsEdCopie(o) { return JSON.parse(JSON.stringify(o)) }
// Délai déduit des distances (le lecteur retarde la voie la plus proche : écart ÷ 344 m/s) et affiché sous les champs
function evsEdDelai(ed) {
  var z = ed.querySelector('.evs-reg-ed-delai'); if (!z || !ed.evs) return
  var f = z.getAttribute('data-evs-in') === '1' ? 2.54 : 1, g = ed.evs.cur.delaiG * f, d = ed.evs.cur.delaiD * f
  function ms(x) { return (Math.round(x / 34.4 * 100) / 100).toString().replace('.', ',') + ' ms' }
  z.textContent = T.delaiLib + ' : ' + T.gauche + ' ' + ms(Math.max(0, d - g)) + ', ' + T.droite + ' ' + ms(Math.max(0, g - d))
}
// Courbe de référence (grise) : courbe du lecteur + part du graphique 15 bandes du réglage correspondant
function evsEdRef(E, courbe, snap) { return courbe.map(function (p, i) { return p[1] + evsRepGeq(snap, E.freqs, E.xs[i]) }) }
function evsEdDonnees(ed) { return JSON.parse(ed.getAttribute('data-evs-d')) }
// Réglage d'après les données du serveur : global, bandes [[fc, gain, q, type]], geq (gains seuls)
function evsEdSnap(d) { return { enableEQ: !!d.enableEQ, enableGeq: !!d.enableGeq, global: d.global, balance: d.balance || 0, delaiG: d.delaiG || 0, delaiD: d.delaiD || 0, bandes: d.bandes.map(function (b) { return [b[0], b[1], b[2], b[3]] }), geq: (d.geq || []).map(function (g) { return g[1] }) } }
// Trace le graphique : 0 dB, échelle en dB (axe Y), fréquences (axe X), courbe de référence grise pointillée et aperçu en couleur
function evsEdGraphe(ed) {
  var E = ed.evs, zone = ed.querySelector('.evs-reg-ed-graph'); if (!zone) return
  var xs = E.xs, ref = E.ref, ap = [], ext = 0, i, d0 = E.freqs
  for (i = 0; i < xs.length; i++) { ap.push(E.base[i] + evsRepTotale(E.cur, d0, xs[i]) - evsRepTotale(E.baseSnap, d0, xs[i]) + evsRepGeq(E.cur, d0, xs[i])); ext = Math.max(ext, Math.abs(ap[i]), Math.abs(ref[i])) }
  var R = Math.max(6, Math.ceil(ext / 3) * 3), L = 28, W = 364, T0 = 8, H = 122, k = H / 2 / R
  function X(xl) { return (L + (xl - 1.301) / 3 * W).toFixed(1) }
  function Y(g) { return (T0 + H / 2 - g * k).toFixed(1) }
  var s = '<svg class="evs-reg-ed-svg" viewBox="0 0 400 148" role="img">'
  ;[-R, -R / 2, 0, R / 2, R].forEach(function (g) {
    s += '<path class="' + (g === 0 ? 'evs-reg-ed-zero' : 'evs-reg-ed-grille') + '" d="M' + L + ' ' + Y(g) + ' H' + (L + W) + '"/><text class="evs-reg-ed-txt' + (g === 0 ? ' evs-reg-ed-txt0' : '') + '" x="24" y="' + (parseFloat(Y(g)) + 3).toFixed(1) + '" text-anchor="end">' + (g > 0 ? '+' : g < 0 ? '−' : '') + Math.abs(g) + '</text>'
  })
  ;[[20, '20'], [100, '100'], [1000, '1k'], [10000, '10k'], [20000, '20k']].forEach(function (f) {
    var x = X(Math.log10(f[0])); s += '<path class="evs-reg-ed-grille" d="M' + x + ' ' + T0 + ' V' + (T0 + H) + '"/><text class="evs-reg-ed-txt" x="' + x + '" y="' + (T0 + H + 12) + '" text-anchor="middle">' + f[1] + '</text>'
  })
  s += '<text class="evs-reg-ed-txt" x="4" y="' + (T0 + H + 12) + '">dB</text>'
  function ligne(v, cl) { var p = []; for (var j = 0; j < xs.length; j++) p.push(X(xs[j]) + ',' + Y(Math.max(-R, Math.min(R, v[j])))); return '<polyline class="' + cl + '" fill="none" points="' + p.join(' ') + '"/>' }
  zone.innerHTML = s + ligne(ref, 'evs-reg-ed-ref') + ligne(ap, 'evs-reg-ed-ap') + '</svg>'
}
function evsEdPlanifier(ed) { if (ed.evs.att) return; ed.evs.att = true; window.requestAnimationFrame(function () { ed.evs.att = false; evsEdGraphe(ed) }) }
// Active ou grise Garder, Revenir en arrière et Restaurer dernier essai selon l'état de l'essai
function evsEdBoutons(ed) {
  var E = ed.evs
  ed.querySelector('[data-evs-ed="garder"]').disabled = !E.essaye
  ed.querySelector('[data-evs-ed="revenir"]').disabled = !E.sauv
  ed.querySelector('[data-evs-ed="restaurer"]').disabled = !E.dernier
}
// Remet les champs (curseurs, sorties, listes, puces) d'après un réglage
function evsEdChamps(ed, snap) {
  function sortie(c, v) {
    var o = c.parentNode.querySelector('output'), u = c.getAttribute('data-evs-unite'), n = c.getAttribute('data-evs-log') ? 2 : 1
    if (o) o.textContent = String(v.toFixed(c.getAttribute('data-evs-ent') ? 0 : c.getAttribute('data-evs-champ') === 'q' ? 2 : 1)).replace('.', ',') + (u ? ' ' + u : '')
  }
  var g = ed.querySelector('input[data-evs-g="global"]'); if (g) { g.value = String(snap.global); sortie(g, snap.global) }
  ;['enableEQ', 'enableGeq'].forEach(function (k) {
    var sw = ed.querySelector('input[data-evs-g="' + k + '"]'); if (!sw) return
    sw.checked = !!snap[k]; var co = ed.querySelector('[data-evs-corps="' + k + '"]'); if (co) co.classList.toggle('evs-reg-ed-eteint', !snap[k])
  })
  var ba = ed.querySelector('input[data-evs-g="balance"]'); if (ba) { ba.value = String(snap.balance); sortie(ba, snap.balance) }
  ;['delaiG', 'delaiD'].forEach(function (k) { var dl = ed.querySelector('input[data-evs-g="' + k + '"]'); if (dl) { dl.value = String(snap[k]); sortie(dl, snap[k]) } })
  snap.bandes.forEach(function (b, i) {
    ['fc', 'gain', 'q'].forEach(function (ch, j) {
      var c = ed.querySelector('[data-evs-g="bande"][data-evs-i="' + i + '"][data-evs-champ="' + ch + '"]'); if (!c) return
      var v = b[j]; c.value = c.getAttribute('data-evs-log') ? String(Math.log10(Math.max(v, 0.01))) : String(v); sortie(c, v)
    })
    var t = ed.querySelector('select[data-evs-g="bande"][data-evs-i="' + i + '"]'); if (t) t.value = String(b[3])
    var puce = ed.querySelector('[data-evs-ed="bande"][data-evs-b="' + i + '"]')
    if (puce) { puce.firstChild.textContent = String(Math.round(b[0] * 10) / 10).replace('.', ','); puce.querySelector('small').textContent = t ? t.options[t.selectedIndex].text.split(' : ')[0] : '?' }
  })
  snap.geq.forEach(function (v, i) { var c = ed.querySelector('input[data-evs-g="geq"][data-evs-i="' + i + '"]'); if (c) { c.value = String(v); sortie(c, v) } })
}
// Appel au lecteur par le serveur ; promesse avec la réponse ; message d'erreur sinon
function evsEditeur(act, dsp, profil, extra) {
  var p = { act: act, dsp: dsp, profil: profil }
  Object.keys(extra || {}).forEach(function (k) { p[k] = extra[k] })
  var vieux = m.querySelector('.evs-reg-modale'), stat = vieux ? vieux.querySelector('.evs-reg-ed-stat') : null
  if (stat) stat.textContent = T.envoi
  return evsPost('profilEditeur', p).then(function (r) {
    if (!r || r.state !== 'ok') { evsMessage((r && r.result) ? String(r.result) : T.erreur); if (stat) stat.textContent = ''; return null }
    if (act !== 'ouvrir' && act !== 'annuler') evsModifie = true
    return r.result
  }).catch(function () { evsMessage(T.erreur); if (stat) stat.textContent = ''; return null })
}
// Message d'état en haut de la fenêtre, effacé au bout de 10 s
var evsEdMinuteur = 0
function evsEdStat(texte) {
  var st = m.querySelector('.evs-reg-modale .evs-reg-ed-stat'); if (!st) return
  st.textContent = texte || ''; window.clearTimeout(evsEdMinuteur)
  if (texte) evsEdMinuteur = window.setTimeout(function () { st.textContent = '' }, 10000)
}
// Ouvre la fenêtre : mémorise le réglage d'ouverture (référence grise) et trace l'aperçu
function evsEdOuvrir(r) {
  var ov = m.querySelector('.evs-reg-modale')
  // Dans son propre bloc, à côté des réglages : dedans, Safari le placerait par rapport à eux (container-type) et non à l'écran
  if (!ov) { var hors = document.createElement('div'); hors.className = 'evs-reg evs-reg-hors'; ov = document.createElement('div'); ov.className = 'evs-reg-modale'; hors.appendChild(ov); m.appendChild(hors) }
  ov.innerHTML = '<div class="evs-reg-modale-corps"></div>'
  ov.firstChild.innerHTML = r.html
  if (window.eversoloCroix) window.eversoloCroix(ov.querySelector('.evs-reg-ed-x'), m, m.classList.contains('evs-f-rect'), window.innerWidth < 700)
  var ed = ov.querySelector('.evs-reg-ed'), d = evsEdDonnees(ed), xs = [], i
  if (d.courbe.length > 1) { xs = d.courbe.map(function (p) { return p[0] }) } else { for (i = 0; i <= 200; i++) xs.push(1.301 + i * 3 / 200) }
  var base = d.courbe.length > 1 ? d.courbe.map(function (p) { return p[1] }) : xs.map(function () { return 0 })
  var snap = evsEdSnap(d)
  ed.evs = { xs: xs, ref: [], base: base, baseSnap: evsEdCopie(snap), cur: evsEdCopie(snap), ouv: evsEdCopie(snap), freqs: (d.geq || []).map(function (g) { return g[0] }), sauv: '', dernier: null, essaye: false, att: false }
  ed.evs.ref = base.map(function (y, i) { return y + evsRepGeq(snap, ed.evs.freqs, xs[i]) })
  evsEdBoutons(ed); evsEdGraphe(ed); evsEdDelai(ed)
}
// Une valeur du serveur (courbe exacte) devient la base de l'aperçu
function evsEdBase(ed, courbe, snap) {
  var E = ed.evs; if (courbe && courbe.length > 1 && courbe.length === E.xs.length) E.base = courbe.map(function (p) { return p[1] })
  E.baseSnap = evsEdCopie(snap); evsEdGraphe(ed)
}
// Envoie les réglages de l'aperçu au lecteur (Essayer) ; garde le fichier de sauvegarde d'avant le premier essai
function evsEdEssayer(ed, snap) {
  var E = ed.evs, dsp = ed.getAttribute('data-evs-edsp'), id = ed.getAttribute('data-evs-eid')
  var d = { global: snap.global, enableEQ: snap.enableEQ, enableGeq: snap.enableGeq, bandes: {}, geq: {} }
  if (ed.querySelector('input[data-evs-g="balance"]')) { d.balance = snap.balance; d.delaiG = snap.delaiG; d.delaiD = snap.delaiD }
  snap.bandes.forEach(function (b, i) { d.bandes[i] = { fc: b[0], gain: b[1], q: b[2], type: b[3] } })
  snap.geq.forEach(function (g, i) { d.geq[i] = g })
  return evsEditeur('essayer', dsp, id, { donnees: JSON.stringify(d) }).then(function (r) {
    if (!r) return
    if (!E.sauv) E.sauv = r.sauvegarde
    E.essaye = true; evsEdBase(ed, r.courbe, snap); evsEdBoutons(ed); evsEdStat(T.edEssaye)
  })
}
// Remet sur le lecteur le réglage d'ouverture (sauvegarde faite au premier essai) et dans la fenêtre
function evsEdRevenir(ed) {
  var E = ed.evs, dsp = ed.getAttribute('data-evs-edsp'), id = ed.getAttribute('data-evs-eid')
  return evsEditeur('annuler', dsp, id, { fichier: E.sauv }).then(function (r) {
    if (!r) return false
    E.cur = evsEdCopie(E.ouv); E.sauv = ''; E.essaye = false; evsEdChamps(ed, E.cur); evsEdDelai(ed); evsEdBase(ed, r.courbe, E.ouv); evsEdBoutons(ed); evsEdStat(T.edRevenu); return true
  })
}
function evsEditeurFermer() {
  var ov = m.querySelector('.evs-reg-modale'); if (!ov) return
  var ed = ov.querySelector('.evs-reg-ed'), fin = function () {
    ov.remove()
    if (evsModifie && window.eversoloRelireReglages) { evsModifie = false; window.eversoloRelireReglages(m) }
  }
  // Un essai non enregistré est défait : le lecteur retrouve le réglage de l'ouverture
  if (ed && ed.evs && ed.evs.sauv) { evsEdRevenir(ed).then(function (ok) { if (ok) fin() }); return }
  fin()
}
m.addEventListener('input', function (e) {
  var c = e.target.closest('.evs-reg-ed input[type=range]'); if (!c) return
  var ed = c.closest('.evs-reg-ed'), o = c.parentNode.querySelector('output') || c.nextElementSibling, u = c.getAttribute('data-evs-unite')
  // La fréquence et le Q se règlent sur une échelle logarithmique : le curseur porte le logarithme de la valeur
  var val = c.getAttribute('data-evs-log') ? Math.pow(10, parseFloat(c.value)) : parseFloat(c.value)
  if (c.getAttribute('data-evs-log')) val = Math.round(val * 100) / 100
  if (o) o.textContent = String(val.toFixed(c.getAttribute('data-evs-ent') ? 0 : c.getAttribute('data-evs-log') && c.getAttribute('data-evs-champ') === 'q' ? 2 : 1)).replace('.', ',') + (u ? ' ' + u : '')
  var g = c.getAttribute('data-evs-g'), i = parseInt(c.getAttribute('data-evs-i'), 10), ch = c.getAttribute('data-evs-champ'), E = ed.evs
  if (g === 'global') E.cur.global = val
  else if (g === 'balance') E.cur.balance = val
  else if (g === 'delaiG' || g === 'delaiD') { E.cur[g] = val; evsEdDelai(ed) }
  else if (g === 'geq') E.cur.geq[i] = val
  else { E.cur.bandes[i][ch === 'fc' ? 0 : ch === 'gain' ? 1 : 2] = val; var puce = ed.querySelector('[data-evs-ed="bande"][data-evs-b="' + i + '"]'); if (puce && ch === 'fc') puce.firstChild.textContent = String(val).replace('.', ',') }
  evsEdPlanifier(ed)
})
m.addEventListener('change', function (e) {
  var ed = e.target.closest('.evs-reg-ed'); if (!ed) return
  var sw = e.target.closest('input[data-evs-g=enableEQ], input[data-evs-g=enableGeq]')
  if (sw) {
    var cle = sw.getAttribute('data-evs-g'), co = ed.querySelector('[data-evs-corps="' + cle + '"]')
    ed.evs.cur[cle] = sw.checked; if (co) co.classList.toggle('evs-reg-ed-eteint', !sw.checked)
    evsEdPlanifier(ed); return
  }
  var c = e.target.closest('select[data-evs-champ=type]')
  if (c) {
    var i = parseInt(c.getAttribute('data-evs-i'), 10)
    ed.evs.cur.bandes[i][3] = parseInt(c.value, 10)
    var puce = ed.querySelector('[data-evs-ed="bande"][data-evs-b="' + i + '"] small'); if (puce) puce.textContent = c.options[c.selectedIndex].text.split(' : ')[0]
    evsEdPlanifier(ed); return
  }
  var pr = e.target.closest('select[data-evs-ed=preset]'); if (!pr || pr.value === '') return
  var E = ed.evs, dsp = ed.getAttribute('data-evs-edsp'), id = ed.getAttribute('data-evs-eid'), v = pr.value
  pr.value = ''
  evsEditeur('preset', dsp, id, { preset: v }).then(function (r) {
    if (!r) return
    if (!E.sauv) E.sauv = r.sauvegarde
    E.essaye = true; E.cur = evsEdSnap({ enableEQ: r.donnees.enableEQ, enableGeq: r.donnees.enableGeq, global: r.donnees.global, balance: r.donnees.balance, delaiG: r.donnees.delaiG, delaiD: r.donnees.delaiD, bandes: r.donnees.bandes, geq: r.donnees.geq })
    evsEdChamps(ed, E.cur); evsEdDelai(ed); evsEdBase(ed, r.courbe, E.cur); evsEdBoutons(ed); evsEdStat(T.edEssaye)
  })
})
m.addEventListener('click', function (e) {
  var b = e.target.closest('[data-evs-ed]'); if (!b) return
  var ed = b.closest('.evs-reg-ed'); if (!ed) return
  if (b.tagName === 'SELECT') return
  e.stopPropagation()
  var act = b.getAttribute('data-evs-ed'), dsp = ed.getAttribute('data-evs-edsp'), id = ed.getAttribute('data-evs-eid'), E = ed.evs
  if (act === 'bande') {
    var n = b.getAttribute('data-evs-b')
    ed.querySelectorAll('[data-evs-ed="bande"]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false') })
    ed.querySelectorAll('.evs-reg-ed-pan').forEach(function (x) { x.hidden = x.getAttribute('data-evs-b') !== n })
    return
  }
  if (act === 'pas') {
    var cur = b.parentNode.querySelector('input[type=range]'), st = (parseFloat(cur.getAttribute('data-evs-saut')) || parseFloat(cur.step)) * (b.evsFois || 1)
    cur.value = String(Math.max(parseFloat(cur.min), Math.min(parseFloat(cur.max), parseFloat(cur.value) + st * parseInt(b.getAttribute('data-evs-sens'), 10))))
    cur.dispatchEvent(new Event('input', { bubbles: true })); return
  }
  if (act === 'fermer') { evsEditeurFermer(); return }
  if (b.disabled || !E) return
  if (act === 'essayer') { evsEdEssayer(ed, E.cur); return }
  if (act === 'garder') { E.dernier = evsEdCopie(E.cur); evsEdBoutons(ed); evsEdStat(T.edGarde); return }
  if (act === 'revenir') { evsEdRevenir(ed); return }
  if (act === 'restaurer') { E.cur = evsEdCopie(E.dernier); evsEdChamps(ed, E.cur); evsEdDelai(ed); evsEdEssayer(ed, E.cur).then(function () { evsEdStat(T.edRestaure) }); return }
  if (act === 'enregistrer') {
    var d = { global: E.cur.global, enableEQ: E.cur.enableEQ, enableGeq: E.cur.enableGeq, bandes: {}, geq: {} }
    if (ed.querySelector('input[data-evs-g="balance"]')) { d.balance = E.cur.balance; d.delaiG = E.cur.delaiG; d.delaiD = E.cur.delaiD }
    E.cur.bandes.forEach(function (x, i) { d.bandes[i] = { fc: x[0], gain: x[1], q: x[2], type: x[3] } })
    E.cur.geq.forEach(function (g, i) { d.geq[i] = g })
    evsEditeur('enregistrer', dsp, id, { donnees: JSON.stringify(d) }).then(function (r) {
      if (!r) return
      // Le réglage enregistré devient la référence (courbe grise) et le nouveau point de retour
      E.ouv = evsEdCopie(E.cur); E.ref = (r.courbe && r.courbe.length === E.xs.length) ? evsEdRef(E, r.courbe, E.cur) : E.ref
      E.sauv = ''; E.dernier = null; E.essaye = false; evsEdBase(ed, r.courbe, E.cur); evsEdBoutons(ed); evsEdStat(T.profilEnregistre)
    })
  }
})
evsDep(m.querySelector('.evs-reg') || m);
JS;
		$js = str_replace(array('__TEXTES__', '__ID__', '__URL__'), array(json_encode($textes, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), intval($idEq), json_encode($urlAjax)), $js);
		// Grande fenêtre (900 px et plus, courbes sur deux colonnes) : 6 profils ouverts au lieu de 3, une fois la largeur connue
		$suite = "function evsSuite() {\n"
			. "  var r = m.querySelector('.evs-reg'); if (!r || !r.clientWidth) return false\n"
			. "  if (r.clientWidth >= 900) r.querySelectorAll('.evs-reg-suite > .evs-reg-profil-tete[aria-expanded=\"false\"]').forEach(function (t) { t.click() })\n"
			. "  return true\n"
			. "}\n"
			. "if (!evsSuite() && window.ResizeObserver) { var evsObs = new ResizeObserver(function () { if (evsSuite()) evsObs.disconnect() }); evsObs.observe(m) }\n";
		return self::scriptQuestion() . self::scriptMenus() . self::scriptBulles() . self::scriptCurseurs() . $js . "m.addEventListener('click', function (e) {\n"
			. "  var r = m.querySelector('.evs-reg'); if (!r) return\n"
			. "  var o = e.target.closest('[data-evs-onglet]')\n"
			. "  if (o) {\n"
			. "    r.querySelectorAll('[data-evs-onglet]').forEach(function (x) { x.setAttribute('aria-selected', x === o ? 'true' : 'false') })\n"
			. "    r.querySelectorAll('[data-evs-panneau]').forEach(function (x) { x.hidden = x.getAttribute('data-evs-panneau') !== o.getAttribute('data-evs-onglet') })\n"
			. "    return\n"
			. "  }\n"
			. "  var t = e.target.closest('.evs-reg-profil-tete')\n"
			. "  if (t) {\n"
			. "    var ouvre = t.getAttribute('aria-expanded') !== 'true'\n"
			. "    var p = t.parentNode\n"
			. "    p.classList.toggle('evs-reg-ouvert', ouvre); t.setAttribute('aria-expanded', ouvre ? 'true' : 'false'); p.querySelector('.evs-reg-profil-corps').hidden = !ouvre\n"
			. "    return\n"
			. "  }\n"
			. "  var v = e.target.closest('.evs-reg-voir')\n"
			. "  if (v) {\n"
			. "    var sec = v.closest('.evs-reg-sec'); var plus = !sec.classList.contains('evs-reg-tout')\n"
			. "    sec.classList.toggle('evs-reg-tout', plus); v.textContent = plus ? v.getAttribute('data-evs-moins') : v.getAttribute('data-evs-voir')\n"
			. "    return\n"
			. "  }\n"
			. "  var b = e.target.closest('.evs-reg-relire')\n"
			. "  if (b && window.eversoloRelireReglages) { b.disabled = true; b.classList.add('evs-attente'); window.eversoloRelireReglages(m) }\n"
			. "})\n" . $suite;
	}
}
