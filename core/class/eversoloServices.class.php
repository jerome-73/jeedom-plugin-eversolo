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
 * Fenêtre « Services affichés sur la tuile » (page de l'équipement) : six listes (Streaming, Radios, Podcasts, Applications,
 * Connect, Cloud) tirées des étiquettes cochées dans l'appli Eversolo. Le lecteur ne donne que des étiquettes : noms et icônes sont ici.
 * Aucun appel au lecteur dans cette classe, et rien n'y est jamais écrit.
 */
class eversoloServices {
	/** Familles d'un choix enregistré (configuration servicesAffichage : « famille:clé » => 0 ou 1) => affiché tant que rien n'est choisi */
	const FAMILLES = array('service' => true, 'app' => true, 'connect' => false, 'cloud' => false);

	/** Récepteurs (famille musicconnect du lecteur) : étiquette => nom, icône du plugin */
	const CONNECT = array(
		'spotifyconnect' => array('Spotify Connect', 'evs-svc-spotify-connect'), 'airplay' => array('AirPlay', 'evs-svc-airplay'),
		'qobuzconnect' => array('Qobuz Connect', 'evs-svc-qobuz-connect'), 'tidalconnect' => array('TIDAL Connect', 'evs-svc-tidal-connect'),
		'roonready' => array('Roon Ready', 'evs-svc-roon'), 'dlna' => array('DLNA', 'evs-svc-dlna'),
		'squeezelite' => array('Squeezelite', 'evs-svc-squeeze'), 'naaconnect' => array('NAA', 'evs-svc-naa'),
	);

	/** Serveurs de musique (famille musiccloud du lecteur) : étiquette => nom, icône du plugin */
	const CLOUD = array(
		'upnp' => array('UPnP', 'evs-serveur-upnp'), 'webdav' => array('WebDAV', 'evs-svc-webdav'), 'dropbox' => array('Dropbox', 'evs-svc-dropbox'),
		'everemby' => array('Emby', 'evs-svc-emby'), 'everjellyfin' => array('Jellyfin', 'evs-svc-jellyfin'), 'everplex' => array('Plex', 'evs-svc-plex'),
		'jriversdk' => array('JRiver', 'evs-svc-jriver'), 'navidromesdk' => array('Navidrome', 'evs-svc-navidrome'),
	);

	/** Mots du lecteur qui désignent un récepteur => étiquette (premier trouvé) */
	const MOTS_RECEPTEURS = array(
		'airplay' => 'airplay', 'raop' => 'airplay', 'shairport' => 'airplay', 'spotify' => 'spotifyconnect', 'qobuz' => 'qobuzconnect', 'tidal' => 'tidalconnect',
		'roon' => 'roonready', 'squeeze' => 'squeezelite', 'lms' => 'squeezelite', 'hqplayer' => 'naaconnect', 'naa' => 'naaconnect', 'dlna' => 'dlna', 'upnp' => 'dlna',
	);

	/** Dégradé (haut, bas) de la pochette d'un récepteur ou d'un serveur ; les autres prennent POCHETTE_DEFAUT */
	const POCHETTES = array(
		'airplay' => array('#3f7df6', '#7a3ff0'), 'spotifyconnect' => array('#1fb457', '#0a3a1e'), 'qobuzconnect' => array('#3465d9', '#0b1640'),
		'tidalconnect' => array('#3c4654', '#07090c'), 'roonready' => array('#7a63e8', '#221a55'), 'dlna' => array('#2f9e79', '#0c3329'),
		'squeezelite' => array('#e08a2e', '#4d2306'), 'naaconnect' => array('#1f94ab', '#07303b'), 'upnp' => array('#2f9e79', '#0c3329'),
		'webdav' => array('#4f82b8', '#142c47'), 'dropbox' => array('#3a7be0', '#0e2759'), 'everemby' => array('#4bab53', '#12361a'),
		'everjellyfin' => array('#8a5fc9', '#133a63'), 'everplex' => array('#dda21a', '#402c05'), 'jriversdk' => array('#5b87a8', '#182c3b'), 'navidromesdk' => array('#3d8fc4', '#0e2c45'),
	);
	const POCHETTE_DEFAUT = array('#4a5768', '#151a21');

	/** Même dégradé pour l'image d'une entrée externe (Bluetooth, optique…), selon l'icône de sa prise */
	const POCHETTES_ENTREES = array(
		'evs-bluetooth' => array('#2f7de0', '#0b2a5c'), 'evs-prise-usb-b' => array('#1f94ab', '#07303b'), 'evs-prise-usb-c' => array('#1f94ab', '#07303b'),
		'evs-prise-optique' => array('#d8404f', '#3d0f18'), 'evs-prise-coaxiale' => array('#e08a2e', '#4d2306'), 'evs-prise-hdmi' => array('#7a63e8', '#221a55'),
		'evs-prise-hdmi-arc' => array('#7a63e8', '#221a55'), 'evs-prise-rca' => array('#4f9b58', '#12361a'), 'evs-prise-xlr' => array('#5b87a8', '#182c3b'),
	);

	/** Même dégradé pour la pochette d'une application ouverte sur le lecteur, selon son icône */
	const POCHETTES_APPLIS = array(
		'evs-svc-spotify' => array('#1fb457', '#0a3a1e'), 'evs-svc-applemusic' => array('#f2475c', '#5a0f2a'), 'evs-svc-applemusic-classique' => array('#d8404f', '#4a0d1c'),
		'evs-svc-amazonmusic' => array('#2fa8d8', '#0b2f4a'), 'evs-svc-qobuz' => array('#3465d9', '#0b1640'), 'evs-svc-tidal' => array('#3c4654', '#07090c'),
		'evs-svc-deezer' => array('#a03ff0', '#2a0b4d'), 'evs-svc-napster' => array('#2f7fd0', '#0c2747'), 'evs-svc-presto' => array('#c23b4e', '#3d0f18'),
		'evs-svc-tunein' => array('#23b3a6', '#0a3a3a'), 'evs-svc-radioparadise' => array('#e08a2e', '#4d2306'), 'evs-svc-bbcsounds' => array('#f0642a', '#4d1a06'),
		'evs-svc-audials' => array('#3f9be0', '#0e2c4d'), 'evs-svc-radiodroid' => array('#5a8f3f', '#1a3012'), 'evs-svc-openradio' => array('#4f82b8', '#142c47'),
		'evs-favoris' => array('#dd5c78', '#3f1222'),
	);

	/** Récepteurs dont le nom peut aussi désigner l'application du même service (Spotify, Qobuz, TIDAL) */
	const RECEPTEURS_APPLIS = array('spotifyconnect', 'qobuzconnect', 'tidalconnect');

	/** Nom donné à une lecture externe dont le récepteur n'est pas connu */
	const RECEPTEUR_INCONNU = 'Flux externe';

	/** Icône du plugin des services intégrés au lecteur (les autres prennent celle de leur type) */
	const ICONES = array(
		'qobuz' => 'evs-svc-qobuz', 'amazon' => 'evs-svc-amazonmusic', 'applemusicsdks' => 'evs-svc-applemusic', 'soundcloud' => 'evs-svc-soundcloud',
		'tidal' => 'evs-svc-tidal', 'deezer' => 'evs-svc-deezer', 'highresaudio' => 'evs-svc-highresaudio', 'idagio' => 'evs-svc-idagio',
		'kkboxmusic' => 'evs-svc-kkbox', 'prestomusicsdk' => 'evs-svc-presto', 'tuneInradio' => 'evs-svc-tunein', 'calmradio' => 'evs-svc-calmradio',
		'radioparadise' => 'evs-svc-radioparadise', 'bbcradiosdk' => 'evs-svc-bbcradio', 'hotmixsdk' => 'evs-svc-hotmix', 'lautfmsdk' => 'evs-svc-lautfm',
		'internetradio' => 'evs-svc-internetradio', 'spreakersdk' => 'evs-svc-spreaker',
	);

	/** Applications Android du catalogue : paquet => étiquette de la famille musicapp (coche de l'appli Eversolo) */
	const APPLIS = array(
		'com.apple.android.music' => 'applemusic', 'com.apple.android.music.classical' => 'classical', 'com.prestomusic.app' => 'prestomusic',
		'com.spotify.music' => 'spotifymusic', 'com.audials' => 'audialsplaymusic', 'com.amazon.mp3' => 'amazonmusicmusic', 'deezer.android.app' => 'deezermusic',
		'com.rhapsody.napster' => 'Napstermusic', 'tunein.player' => 'tuneInradiomusic', 'com.qobuz.music' => 'qobuzbtmusic',
		'com.earthflare.anddroid.radioparadisewidget' => 'radioparadise', 'com.bbc.sounds' => 'bbcsounds', 'net.programmierecke.radiodroid2' => 'radiodroid',
		'com.yuriy.openradio' => 'openradio',
	);

	/** Un choix « famille:clé » est-il bien formé ? (clé : étiquette du lecteur ou nom d'application Android) */
	public static function cleValide($cle) {
		return is_string($cle) && preg_match('/^(service|app|connect|cloud):[A-Za-z0-9_.]{1,120}$/', $cle) === 1;
	}

	/**
	 * Choix enregistrés complétés par de nouveaux ; seules les clés bien formées et les valeurs 0 ou 1 sont gardées.
	 * @param mixed $actuels choix déjà enregistrés ; @param array $nouveaux « famille:clé » => 0|1 ; @return array ; @throws Exception choix refusé
	 */
	public static function fusionner($actuels, array $nouveaux) {
		$sortie = array();
		foreach (is_array($actuels) ? $actuels : array() as $cle => $v) {
			if (self::cleValide($cle)) {
				$sortie[$cle] = intval($v) ? 1 : 0;
			}
		}
		foreach ($nouveaux as $cle => $v) {
			if (!self::cleValide($cle) || !in_array((string) $v, array('0', '1'), true)) {
				throw new Exception(__('Choix inconnu', __FILE__) . ' : ' . (is_string($cle) ? substr($cle, 0, 60) : ''));
			}
			$sortie[$cle] = intval($v);
		}
		if (count($sortie) > 300) {
			throw new Exception(__('Trop de choix enregistrés', __FILE__));
		}
		return $sortie;
	}

	/** Nom et icône d'un récepteur (connect) ou d'un serveur (cloud) ; étiquette inconnue : nom tiré de l'étiquette, icône de la famille */
	public static function nomIcone($famille, $tag) {
		$connus = $famille === 'connect' ? self::CONNECT : self::CLOUD;
		return isset($connus[$tag]) ? $connus[$tag] : array(ucfirst(preg_replace('/sdks?$/i', '', $tag)), $famille === 'connect' ? 'evs-svc-connect' : 'evs-nas');
	}

	/** Récepteur désigné par les mots du lecteur (eversoloApi::indiceRecepteur) ; @return string étiquette de CONNECT, '' si aucun mot connu */
	public static function recepteurReconnu($indice) {
		foreach (self::MOTS_RECEPTEURS as $mot => $tag) {
			// « naa » et « lms » : mots entiers seulement (trop courts)
			if (preg_match('/' . (strlen($mot) < 4 ? '\b' . $mot . '\b' : $mot) . '/i', (string) $indice) === 1) {
				return $tag;
			}
		}
		return '';
	}

	/**
	 * Ce qu'il faut à la tuile pour dessiner la pochette de chaque récepteur ou serveur connu (et de chaque application installée).
	 * @param array $enPlus éléments de array(cle, nom, icone), ajoutés s'ils ne sont pas connus du plugin ; clé « connect:… », « cloud:… » ou « appli:… »
	 * @return array nom => array(famille, icone, haut, bas ; paquet pour une application sans icône dans le plugin)
	 */
	public static function pochettes(array $enPlus = array()) {
		$sortie = array();
		foreach (array('connect' => self::CONNECT, 'cloud' => self::CLOUD) as $famille => $connus) {
			foreach ($connus as $tag => $infos) {
				list($haut, $bas) = isset(self::POCHETTES[$tag]) ? self::POCHETTES[$tag] : self::POCHETTE_DEFAUT;
				$sortie[$infos[0]] = array('famille' => $famille, 'icone' => $infos[1], 'haut' => $haut, 'bas' => $bas);
			}
		}
		$enPlus[] = array('cle' => 'connect:', 'nom' => self::RECEPTEUR_INCONNU, 'icone' => 'evs-svc-connect');
		foreach ($enPlus as $e) {
			if (isset($sortie[$e['nom']])) {
				continue;
			}
			$famille = strpos($e['cle'], 'cloud:') === 0 ? 'cloud' : (strpos($e['cle'], 'appli:') === 0 ? 'applis' : 'connect');
			list($haut, $bas) = $famille === 'applis' && isset(self::POCHETTES_APPLIS[$e['icone']]) ? self::POCHETTES_APPLIS[$e['icone']] : self::POCHETTE_DEFAUT;
			$sortie[$e['nom']] = array('famille' => $famille, 'icone' => $e['icone'], 'haut' => $haut, 'bas' => $bas);
			if ($famille === 'applis' && $e['icone'] === 'evs-service') {
				$sortie[$e['nom']]['paquet'] = substr($e['cle'], 6);
			}
		}
		return $sortie;
	}

	/** Icône du plugin d'un service intégré, selon son étiquette puis son type */
	public static function iconeService($tag) {
		$parType = array('streaming' => 'evs-service', 'radio' => 'evs-radio', 'podcast' => 'evs-podcast');
		return isset(self::ICONES[$tag]) ? self::ICONES[$tag] : $parType[eversoloApi::typeService($tag)];
	}

	/** Icône du plugin d'une application Android */
	public static function iconeAppli($paquet) {
		$symbole = eversoloApi::symboleService($paquet);
		return $symbole !== '' ? $symbole : (isset(eversoloApi::ICONES_GENERIQUES[$paquet]) ? eversoloApi::ICONES_GENERIQUES[$paquet] : 'evs-service');
	}

	/** Application cochée dans l'appli Eversolo ? (vrai si le lecteur ne le dit pas : famille vide, ou application hors de sa liste comme CD Player) */
	public static function appliCochee($paquet, array $familles) {
		return !isset(self::APPLIS[$paquet]) || empty($familles['musicapp']) || in_array(self::APPLIS[$paquet], $familles['musicapp'], true);
	}

	/**
	 * Les six listes de la fenêtre.
	 * @param array $familles étiquettes cochées par famille (musicservice, musicapp, musicconnect, musiccloud ; vide : inconnues, tout est proposé)
	 * @param array $services services intégrés connus : étiquette => nom
	 * @param array $applis groupes installes, eversolo et nonInstalles (eversoloApi::classerServices)
	 * @param callable $affiche fonction (famille, clé) rendant vrai si l'élément est affiché dans Jeedom
	 * @return array listes de array(cle, nom, icone, aide, elements : array(cle, nom, icone, affiche)[], replies : array(titre, noms[])[])
	 */
	public static function listes(array $familles, array $services, array $applis, $affiche) {
		$element = function ($famille, $cle, $nom, $icone) use ($affiche) {
			return array('cle' => $famille . ':' . $cle, 'nom' => $nom, 'icone' => $icone, 'affiche' => (bool) call_user_func($affiche, $famille, $cle));
		};
		$decoches = __('Décochés dans l\'appli Eversolo', __FILE__);
		$sortie = array(
			'streaming' => array('nom' => __('Streaming', __FILE__), 'icone' => 'evs-service', 'aide' => __('bouton « Streaming » de la tuile', __FILE__)),
			'radio' => array('nom' => __('Radios', __FILE__), 'icone' => 'evs-radio', 'aide' => __('bouton « Radio » de la tuile', __FILE__)),
			'podcast' => array('nom' => __('Podcasts', __FILE__), 'icone' => 'evs-podcast', 'aide' => __('bouton « Podcasts » de la tuile', __FILE__)),
			'app' => array('nom' => __('Applications', __FILE__), 'icone' => 'evs-applis', 'aide' => __('bouton « Apps » de la tuile', __FILE__)),
			'connect' => array('nom' => __('Connect', __FILE__), 'icone' => 'evs-diffusion', 'aide' => __('bouton « Connect » de la tuile', __FILE__)),
			'cloud' => array('nom' => __('Cloud', __FILE__), 'icone' => 'evs-cloud', 'aide' => __('bouton « Cloud » de la tuile', __FILE__)),
		);
		$dedans = array_fill_keys(array_keys($sortie), array());
		$dehors = $dedans;
		// Services intégrés, rangés par type dans l'ordre du lecteur ; « radio » est une rubrique de l'appli (Internet Radio), pas un service
		$coches = isset($familles['musicservice']) ? $familles['musicservice'] : array();
		$ordre = array_intersect_key(array_fill_keys($coches, ''), $services);
		foreach (array_replace($ordre, $services) as $tag => $nom) {
			$tag = (string) $tag;
			if ($tag === 'radio' || $tag === 'local') {
				continue;
			}
			$type = eversoloApi::typeService($tag);
			if (count($coches) == 0 || in_array($tag, $coches, true)) {
				$dedans[$type][] = $element('service', $tag, $nom, self::iconeService($tag));
			} else {
				$dehors[$type][] = $nom;
			}
		}
		foreach (array('installes', 'eversolo') as $groupe) {
			foreach (isset($applis[$groupe]) ? $applis[$groupe] : array() as $appli) {
				if (self::appliCochee($appli['paquet'], $familles)) {
					$dedans['app'][] = $element('app', $appli['paquet'], $appli['nom'], self::iconeAppli($appli['paquet']));
				} else {
					$dehors['app'][] = $appli['nom'];
				}
			}
		}
		foreach (array('connect' => self::CONNECT, 'cloud' => self::CLOUD) as $famille => $connus) {
			$coches = isset($familles['music' . $famille]) ? $familles['music' . $famille] : array();
			foreach (array_unique(array_merge(array_map('strval', array_keys($connus)), $coches)) as $tag) {
				list($nom, $icone) = self::nomIcone($famille, $tag);
				// Un récepteur (AirPlay…) marche même s'il est décoché dans l'appli : la famille Connect est proposée en entier
				if ($famille === 'connect' || count($coches) == 0 || in_array($tag, $coches, true)) {
					$dedans[$famille][] = $element($famille, $tag, $nom, $icone);
				} else {
					$dehors[$famille][] = $nom;
				}
			}
		}
		foreach ($sortie as $type => $l) {
			$sortie[$type]['cle'] = $type;
			$sortie[$type]['elements'] = $dedans[$type];
			sort($dehors[$type], SORT_FLAG_CASE | SORT_STRING);
			$sortie[$type]['replies'] = count($dehors[$type]) ? array(array('titre' => $decoches, 'noms' => $dehors[$type])) : array();
		}
		if (!empty($applis['nonInstalles'])) {
			$sortie['app']['replies'][] = array('titre' => __('Non installées sur le lecteur', __FILE__), 'noms' => array_column($applis['nonInstalles'], 'nom'));
		}
		return array_values($sortie);
	}
}
