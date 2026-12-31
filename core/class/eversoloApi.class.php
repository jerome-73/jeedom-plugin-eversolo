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
 * Client de l'API HTTP locale des lecteurs Eversolo (port 9529 par défaut).
 *
 * Sources : documentation officielle Eversolo des touches de télécommande
 * (Eversolo_DMP-A6_TCP_en_v1.0.pdf) et, pour la lecture d'état, l'intégration
 * Home Assistant hchris1/Eversolo. Toutes les requêtes sont des GET HTTP,
 * sans authentification. Le lecteur ne pousse aucun événement : il faut l'interroger.
 *
 * Cette classe ne dépend pas du core Jeedom : elle peut être testée seule.
 */
require_once __DIR__ . '/eversoloPodcast.class.php';
require_once __DIR__ . '/eversoloCatalogue.class.php';
require_once __DIR__ . '/eversoloRecherche.class.php';
require_once __DIR__ . '/eversoloStyle.class.php';
require_once __DIR__ . '/eversoloServices.class.php';

class eversoloApi {
	/** Port par défaut de l'API Eversolo */
	const PORT_DEFAUT = 9529;

	/** Codes d'état de lecture renvoyés par getState */
	const ETAT_ARRET = 0;
	const ETAT_LECTURE = 3;
	const ETAT_PAUSE = 4;

	/** Type de lecture : lecteur interne */
	const LECTURE_INTERNE = 5;
	/** Type de lecture : flux externe (AirPlay, Spotify Connect, Bluetooth...) */
	const LECTURE_EXTERNE = 6;
	/** Type de lecture : Bluetooth */
	const LECTURE_BLUETOOTH = 4;
	/** Type de lecture : DLNA */
	const LECTURE_DLNA = 7;
	/** Type de lecture : application ouverte sur le lecteur par « Apps » (Apple Music, Amazon Music… ; relevé) */
	const LECTURE_APPLI = 8;
	/** Type de source des titres de la file d'une application (getPlayQueue, relevé) */
	const SOURCE_APPLI = 48;
	/** PlayingMusic.sourceType d'une station Internet Radio (getState relevé sur DMP-A10 v1.6.15) */
	const SOURCE_INTERNET_RADIO = 19;

	/**
	 * Radios annoncées par le lecteur (getDisplayMusicServerTagList) mais absentes de sa liste des plateformes : chacune a sa
	 * propre liste et sa propre adresse de lecture (capture, firmware récent). Étiquette => nom, icône servie par le lecteur (vide : il n'en sert pas,
	 * l'icône du plugin est affichée),
	 * source et champ de getState, liste (adresse, paramètres, pages de « page » stations), champs id / titre / image, lecture (adresse, paramètre).
	 */
	const RADIOS_SERVICES = array(
		'radioparadise' => array('nom' => 'Radio Paradise', 'icone' => 'musicplay_nav_rp.png', 'source' => 16, 'champ' => 'rpChannel',
			'liste' => '/ZidooMusicControl/v2/getRPChannel', 'parametres' => array('clientID' => 32), 'page' => 0,
			'id' => 'chan', 'titre' => 'title', 'image' => 'image', 'lecture' => '/ZidooMusicControl/v2/playRPStation', 'parametre' => 'channel'),
		'hotmixsdk' => array('nom' => 'Hotmix', 'icone' => '', 'source' => 37, 'champ' => 'hotMixId',
			'liste' => '/ZidooMusicControl/v2/getHotMixRadioList', 'parametres' => array('sort' => 0, 'isEnable' => 1), 'page' => 160,
			'id' => 'id', 'titre' => 'name', 'image' => 'icon', 'lecture' => '/ZidooMusicControl/v2/playHotMixMusic', 'parametre' => 'id'),
		'bbcradiosdk' => array('nom' => 'BBC Radio', 'icone' => '', 'source' => 40, 'champ' => 'bbcRadioId',
			'liste' => '/ZidooMusicControl/v2/getBBCRadioList', 'parametres' => array('sort' => 0, 'isEnable' => 1), 'page' => 160,
			'id' => 'id', 'titre' => 'name', 'image' => 'icon', 'lecture' => '/ZidooMusicControl/v2/playBBCMusic', 'parametre' => 'id'),
	);

	/** Nombre maximum d'éléments renvoyés par les recherches de la bibliothèque (limite du lecteur) */
	const RECHERCHE_MAX = 30;
	/** Taille maximale d'une pochette relayée par Jeedom (octets) */
	const IMAGE_MAX = 5242880;
	/**
	 * Hôtes Internet dont Jeedom accepte de relayer les images : pochettes Qobuz de la file
	 * d'attente et logos des services du catalogue Eversolo. Aucun autre hôte n'est relayé.
	 */
	const HOTES_IMAGES = array('static.qobuz.com', 'music.eversolo.com', 'assets.laut.fm', 'm.media-amazon.com',
		// Pochettes de Radio Paradise et logos des stations BBC
		'img.radioparadise.com', 'cdn-profiles.tunein.com', 'cdn-radiotime-logos.tunein.com',
		// Pochettes de TIDAL
		'resources.tidal.com');
	/** Application « Mes favoris » d'Eversolo, proposée avec les services de streaming */
	const APPLI_FAVORIS = 'com.eversolo.mycollection.app';

	/**
	 * Icônes des services (sprite core/template/eversolo-services.svg), par nom d'application.
	 * Seuls les services actuellement pris en charge sont reliés ; le sprite contient déjà
	 * les icônes des autres services (TIDAL, Spotify, Deezer…), à ajouter ici le moment venu.
	 */
	const ICONES_SERVICES = array(
		'com.qobuz.music' => 'evs-svc-qobuz',
		'com.apple.android.music' => 'evs-svc-applemusic',
		'com.amazon.mp3' => 'evs-svc-amazonmusic',
		// Autres services du catalogue Eversolo qui ont une icône dans le sprite (repli si le lecteur n'en sert pas)
		'com.apple.android.music.classical' => 'evs-svc-applemusic-classique',
		'com.aspiro.tidal' => 'evs-svc-tidal',
		'com.spotify.music' => 'evs-svc-spotify',
		'deezer.android.app' => 'evs-svc-deezer',
		'com.rhapsody.napster' => 'evs-svc-napster',
		'com.prestomusic.app' => 'evs-svc-presto',
		'tunein.player' => 'evs-svc-tunein',
		'com.earthflare.anddroid.radioparadisewidget' => 'evs-svc-radioparadise',
		'com.bbc.sounds' => 'evs-svc-bbcsounds',
		'com.audials' => 'evs-svc-audials',
		// Applis de radio
		'net.programmierecke.radiodroid2' => 'evs-svc-radiodroid',
		'com.yuriy.openradio' => 'evs-svc-openradio',
	);

	/**
	 * Services intégrés au lecteur (onglets Streaming et Radio de l'appli Eversolo), lus par
	 * getSearchMusicPlatformList (capture de l'appli). Étiquettes demandées, dans l'ordre de l'appli ;
	 * « local » (bibliothèque) est lue mais pas proposée.
	 */
	const TAGS_PLATEFORMES = 'local,tidal,qobuz,highresaudio,tuneInradio,amazon,deezer,idagio,soundcloud,calmradio,kkboxmusic,applemusicsdks,podcastsdk,prestomusicsdk,internetradio,lautfmsdk,spreakersdk';

	/** Étiquettes des services classés dans la fenêtre « Radios » (onglet Radio de l'appli Eversolo) */
	const TAGS_RADIOS = array('internetradio', 'calmradio', 'lautfmsdk', 'radioparadise', 'hotmixsdk', 'bbcradiosdk', 'radio');
	/** Services que l'on peut masquer dans les options de l'équipement (tag du lecteur => nom affiché) */
	const SERVICES_MASQUABLES = array('tidal' => 'Tidal', 'qobuz' => 'Qobuz', 'highresaudio' => 'HIGHRESAUDIO', 'amazon' => 'Amazon Music', 'deezer' => 'Deezer',
		'idagio' => 'IDAGIO', 'soundcloud' => 'SoundCloud', 'kkboxmusic' => 'KKBOX', 'applemusicsdks' => 'Apple Music', 'prestomusicsdk' => 'Presto Music',
		'tuneInradio' => 'TuneIn Radio', 'podcastsdk' => 'Podcast', 'internetradio' => 'Internet Radio', 'calmradio' => 'Calm Radio', 'lautfmsdk' => 'Laut.fm',
		'radioparadise' => 'Radio Paradise', 'hotmixsdk' => 'Hotmix', 'bbcradiosdk' => 'BBC Radio', 'spreakersdk' => 'Spreaker');

	/** Applications Eversolo proposées dans la fenêtre des services quand elles sont installées (nom affiché) */
	const APPLIS_EVERSOLO = array(
		'com.eversolo.mycollection.app' => 'Mes favoris',
		'com.eversolo.listen.app' => 'Listen at Will',
		'com.eversolo.eversolocd' => 'CD Player',
	);

	/** Icône générique (sprite du plugin) des applications Eversolo */
	const ICONES_GENERIQUES = array(
		'com.eversolo.listen.app' => 'evs-casque',
		'com.eversolo.eversolocd' => 'evs-disque',
		'com.eversolo.mycollection.app' => 'evs-favoris',
	);

	/** Mots-clés de l'origine de lecture (streamId du lecteur, en minuscules) => icône du service */
	const REGLES_ICONES_SERVICES = array(
		'evs-svc-qobuz' => array('qobuz'),
		'evs-svc-applemusic' => array('apple'),
		'evs-svc-amazonmusic' => array('amazon'),
		// Les autres services du lecteur (nom affiché par le lecteur ou par le plugin)
		'evs-svc-tidal' => array('tidal'),
		'evs-svc-spotify' => array('spotify'),
		'evs-svc-deezer' => array('deezer'),
		'evs-svc-highresaudio' => array('highres'),
		'evs-svc-idagio' => array('idagio'),
		'evs-svc-soundcloud' => array('soundcloud'),
		'evs-svc-kkbox' => array('kkbox'),
		'evs-svc-presto' => array('presto'),
		'evs-svc-napster' => array('napster'),
		'evs-svc-audials' => array('audials'),
		'evs-svc-tunein' => array('tunein'),
		'evs-svc-calmradio' => array('calm radio', 'calmradio'),
		'evs-svc-radioparadise' => array('radio paradise', 'radioparadise'),
		'evs-svc-hotmix' => array('hotmix'),
		'evs-svc-bbcradio' => array('bbc'),
		'evs-svc-lautfm' => array('laut.fm', 'lautfm'),
		'evs-svc-internetradio' => array('internet radio', 'internetradio'),
		'evs-svc-spreaker' => array('spreaker'),
	);

	/**
	 * Modes de lecture (valeur loopModel de getState, paramètre loop de setLoopMode).
	 * Seul 1 (répéter le morceau) est vérifié sur le lecteur ; les autres valeurs suivent
	 * le lecteur de musique Zidoo et restent à confirmer.
	 */
	const MODES_LECTURE = array(0 => 'Dans l\'ordre', 3 => 'Répéter tout', 1 => 'Répéter 1', 2 => 'Aléatoire');

	private $hote;
	private $port;
	private $delaiConnexion;
	private $delaiTotal;

	/**
	 * @param string $hote adresse IP ou nom d'hôte du lecteur
	 * @param int $port port de l'API
	 * @param float $delaiTotal délai maximum d'une requête, en secondes
	 */
	public function __construct($hote, $port = self::PORT_DEFAUT, $delaiTotal = 3.0) {
		if (!self::hoteValide($hote)) {
			throw new Exception('Adresse du lecteur invalide : ' . $hote);
		}
		$port = intval($port);
		if ($port < 1 || $port > 65535) {
			throw new Exception('Port invalide : ' . $port);
		}
		$this->hote = trim($hote);
		$this->port = $port;
		$this->delaiTotal = max(0.5, floatval($delaiTotal));
		$this->delaiConnexion = min(1.5, $this->delaiTotal);
	}

	/**
	 * Intervalle d'interrogation d'un lecteur hors ligne, croissant : 15 s, puis 30 s, puis 60 s.
	 * @param int $relevesHorsLigne relevés manqués depuis le passage hors ligne (0 = le premier)
	 * @return int secondes avant le prochain essai
	 */
	public static function intervalleHorsLigne($relevesHorsLigne) {
		$paliers = array(15, 30, 60);
		return $paliers[max(0, min(count($paliers) - 1, intval($relevesHorsLigne)))];
	}

	/**
	 * Verrou exclusif sur un fichier (flock), pour qu'un seul échange avec un lecteur ait lieu à la fois.
	 * @param string $fichier chemin du fichier verrou (créé au besoin)
	 * @param int $attenteMs attente maximale en millisecondes (0 = un seul essai)
	 * @param callable|null $abandon fonction() qui renvoie true pour cesser d'attendre (demande remplacée)
	 * @return resource|null poignée à rendre à deverrouiller(), null si le verrou est pris ailleurs
	 */
	public static function verrouiller($fichier, $attenteMs = 0, $abandon = null, $qui = '') {
		$poignee = @fopen($fichier, 'c');
		if ($poignee === false) {
			return null;
		}
		$limite = microtime(true) + max(0, intval($attenteMs)) / 1000;
		do {
			if (flock($poignee, LOCK_EX | LOCK_NB)) {
				// Diagnostic : on note qui tient le verrou et depuis quand (lu par quiTientLeVerrou)
				if ($qui !== '') {
					@ftruncate($poignee, 0);
					@fwrite($poignee, $qui . '|' . microtime(true));
					@fflush($poignee);
				}
				return $poignee;
			}
			if (microtime(true) >= $limite || (is_callable($abandon) && call_user_func($abandon))) {
				break;
			}
			// Nouvel essai toutes les 25 ms (au lieu de 100) : la commande part dès que le relevé du démon se termine
			usleep(25000);
		} while (true);
		fclose($poignee);
		return null;
	}

	/**
	 * Diagnostic : décrit qui tient le verrou (« démon pid 123 », « commande volume_regler ») et depuis combien de ms.
	 * @param string $fichier chemin du fichier verrou ; @return string texte lisible, 'inconnu' si rien n'est noté
	 */
	public static function quiTientLeVerrou($fichier) {
		$c = @file_get_contents($fichier);
		if (!is_string($c) || strpos($c, '|') === false) {
			return 'inconnu';
		}
		$p = explode('|', $c);
		return $p[0] . ' depuis ' . round((microtime(true) - floatval($p[1])) * 1000) . ' ms';
	}

	/**
	 * Niveaux audio réels (relevé DMP-A10, réponses dans « data ») : getVuData?type=0 (gauche/droite, 25 au repos, ~115 au plus fort)
	 * et getSpectrumData (20 bandes de 0 à 45, à zéro en pause). @param string $utile 'vu' ou 'sp' : une seule demande au lecteur, '' : les deux
	 * @return array vu [g, d] et sp (bandes), de 0 à 1 ; sans spectre lisible, les niveaux gauche et droite le remplacent
	 */
	public function niveaux($utile = '') {
		$sp = array();
		if ($utile !== 'vu') {
			try {
				$sp = $this->requete('/ZidooMusicControl/v2/getSpectrumData');
			} catch (Exception $e) {
				$sp = array();
			}
			$lus = self::normaliserNiveaux(array(), $sp);
			if ($utile === 'sp' && count($lus['sp']) > 0) {
				return $lus;
			}
		}
		return self::normaliserNiveaux($this->requete('/ZidooMusicControl/v2/getVuData', array('type' => 0)), $sp);
	}

	/** Ramène les réponses getVuData et getSpectrumData à des valeurs de 0 à 1 ; @param array $vu ; array $sp ; @return array vu, sp */
	public static function normaliserNiveaux($vu, $sp) {
		$f = function ($v, $bas, $haut) {
			return round(max(0, min(1, (floatval($v) - $bas) / ($haut - $bas))), 2);
		};
		// Le lecteur enveloppe les valeurs dans « data » ({"status":200,"data":{...}}, relevé)
		if (is_array($vu) && isset($vu['data']) && is_array($vu['data'])) {
			$vu = $vu['data'];
		}
		if (is_array($sp) && isset($sp['data']) && is_array($sp['data'])) {
			$sp = $sp['data'];
		}
		$dispo = is_array($vu) && !empty($vu['available']);
		$bandes = array();
		foreach (is_array($sp) && isset($sp['spectrum']) && is_array($sp['spectrum']) ? array_slice($sp['spectrum'], 0, 64) : array() as $b) {
			// Spectre : bandes relevées surtout entre 0 et 30 (45 au plus) ; échelle 0 → 45 et courbe ^1,2 pour garder de la marge (15 ≈ 0,27 ; 30 ≈ 0,61)
			$bandes[] = round(pow($f($b, 0, 45), 1.2), 2);
		}
		$aiguille = function ($v) {
			// Vumètre : la musique donne surtout 70 à 115 (repos 25). Échelle 40 → 125 puis courbe ^1,5 pour étaler le haut :
			// 74 ≈ 0,25 ; 100 ≈ 0,59 ; 115 ≈ 0,83 (comme un vrai VU, la zone rouge n'est atteinte que sur les crêtes)
			$x = max(0, min(1, (floatval($v) - self::VU_BAS) / (self::VU_HAUT - self::VU_BAS)));
			return round(pow($x, 1.5), 2);
		};
		return array('vu' => $dispo ? array($aiguille(isset($vu['leftVoltage']) ? $vu['leftVoltage'] : 0), $aiguille(isset($vu['rightVoltage']) ? $vu['rightVoltage'] : 0)) : array(0, 0), 'sp' => $bandes);
	}

	/** Bornes de l'échelle du vumètre (valeurs leftVoltage/rightVoltage du lecteur) */
	const VU_BAS = 40;
	const VU_HAUT = 125;

	/**
	 * Une commande attend le verrou (marque posée avant l'attente, retirée dès qu'elle l'a) : le démon raccourcit
	 * alors son relevé (lectures secondaires reportées). @param string $fichier fichier verrou ; bool $oui ; @return void
	 */
	public static function signalerAttente($fichier, $oui) {
		if ($oui) {
			@touch($fichier . '.attente');
		} else {
			@unlink($fichier . '.attente');
		}
	}

	/** Une commande attend-elle le verrou (marque de moins de 6 s) ? @param string $fichier ; @return bool */
	public static function commandeEnAttente($fichier) {
		clearstatcache(true, $fichier . '.attente');
		$t = @filemtime($fichier . '.attente');
		return $t !== false && time() - $t < 6;
	}

	/** Libère un verrou obtenu par verrouiller() (sans effet sur null) */
	public static function deverrouiller($poignee) {
		if (is_resource($poignee)) {
			flock($poignee, LOCK_UN);
			fclose($poignee);
		}
	}

	/**
	 * Cherche un autre lecteur déclaré avec la même adresse et le même port.
	 * @param string $ip adresse du lecteur ; @param int $port port ; @param array $autres liste de array(id, nom, ip, port)
	 * @return string nom du lecteur en doublon, '' s'il n'y en a pas
	 */
	public static function lecteurEnDoublon($ip, $port, $autres) {
		$ip = strtolower(trim((string) $ip));
		if ($ip === '') {
			return '';
		}
		foreach ($autres as $autre) {
			if (strtolower(trim((string) $autre['ip'])) === $ip && intval($autre['port']) === intval($port)) {
				return (string) $autre['nom'];
			}
		}
		return '';
	}

	/**
	 * Vérifie qu'une adresse est une IPv4 ou un nom d'hôte simple (pas d'URL, pas de chemin).
	 */
	public static function hoteValide($hote) {
		$hote = trim((string) $hote);
		if ($hote === '') {
			return false;
		}
		if (filter_var($hote, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
			return true;
		}
		return preg_match('/^(?=.{1,253}$)([a-zA-Z0-9]([a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?)(\.[a-zA-Z0-9]([a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?)*$/', $hote) === 1;
	}

	/** Adresse de base du lecteur, ex. http://192.168.1.50:9529 (sans barre finale) */
	public function getUrlBase() {
		return 'http://' . $this->hote . ':' . $this->port;
	}

	/**
	 * Exécute une requête GET et renvoie la réponse JSON décodée.
	 *
	 * @param string $chemin chemin de l'API, commençant par /
	 * @param array $parametres paramètres de la requête
	 * @return array
	 * @throws Exception si le lecteur ne répond pas ou renvoie une réponse invalide
	 */
	public function requete($chemin, $parametres = array()) {
		$ch = $this->preparerRequete($chemin, $parametres);
		$reponse = curl_exec($ch);
		$erreur = curl_error($ch);
		$codeHttp = curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);
		return $this->lireReponse($chemin, $reponse, $erreur, $codeHttp);
	}

	/** Poignée cURL prête pour une requête GET sur le lecteur (délais de l'objet) */
	private function preparerRequete($chemin, $parametres = array()) {
		$url = $this->getUrlBase() . $chemin;
		if (count($parametres) > 0) {
			$url .= '?' . http_build_query($parametres);
		}
		$ch = curl_init($url);
		curl_setopt_array($ch, array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT_MS => intval($this->delaiConnexion * 1000),
			CURLOPT_TIMEOUT_MS => intval($this->delaiTotal * 1000),
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_HTTPHEADER => array('Accept: application/json'),
		));
		return $ch;
	}

	/**
	 * Contrôle et décode une réponse du lecteur.
	 * @param string|false $reponse corps reçu (false si la requête a échoué) ; $erreur message cURL ; $codeHttp code HTTP
	 * @return array JSON décodé
	 * @throws Exception lecteur injoignable, code HTTP, JSON invalide ou statut d'erreur dans le JSON
	 */
	private function lireReponse($chemin, $reponse, $erreur, $codeHttp) {
		if ($reponse === false || ($reponse === '' && $codeHttp == 0)) {
			throw new Exception('Lecteur injoignable (' . $this->hote . ') : ' . $erreur);
		}
		if ($codeHttp < 200 || $codeHttp >= 300) {
			throw new Exception('Réponse HTTP ' . $codeHttp . ' du lecteur pour ' . $chemin);
		}
		if (trim($reponse) === '') {
			return array();
		}
		$donnees = json_decode($reponse, true);
		if (!is_array($donnees)) {
			throw new Exception('Réponse non JSON du lecteur pour ' . $chemin);
		}
		// Le lecteur répond HTTP 200 presque toujours : le vrai statut est dans le champ « status »
		// du JSON (200 ou absent = succès ; 401, 405, 801 à 806 = erreur)
		// AddSongList répond {status: 0, msg: success} : ce « 0 / success » est un succès
		$succes0 = isset($donnees['status'], $donnees['msg']) && is_numeric($donnees['status']) && intval($donnees['status']) === 0 && strtolower(trim((string) $donnees['msg'])) === 'success';
		// Les écritures du style sonore répondent 202 « ACCEPTED » (confirmation à lire ensuite avec getMsebRequestResult) : accepté
		$succes202 = isset($donnees['status'], $donnees['code']) && is_numeric($donnees['status']) && intval($donnees['status']) === 202 && $donnees['code'] === 'ACCEPTED';
		if (isset($donnees['status']) && is_numeric($donnees['status']) && intval($donnees['status']) != 200 && !$succes0 && !$succes202) {
			$message = isset($donnees['msg']) ? (string) $donnees['msg'] : '';
			throw new Exception('Le lecteur a refusé ' . $chemin . ' (statut ' . intval($donnees['status']) . ($message !== '' ? ' : ' . $message : '') . ')', intval($donnees['status']));
		}
		return $donnees;
	}

	/**
	 * Lit l'état (getState) de plusieurs lecteurs en même temps (curl_multi) : un tour du démon dure
	 * le temps du lecteur le plus lent, et non la somme de tous.
	 * @param array $apis clé => eversoloApi
	 * @return array clé => état brut (array) ou Exception si ce lecteur n'a pas répondu
	 */
	public static function etatsEnParallele($apis) {
		$chemin = '/ZidooMusicControl/v2/getState';
		$multi = curl_multi_init();
		$poignees = array();
		foreach ($apis as $cle => $api) {
			$poignees[$cle] = $api->preparerRequete($chemin);
			curl_multi_add_handle($multi, $poignees[$cle]);
		}
		do {
			$statut = curl_multi_exec($multi, $actifs);
			if ($actifs) {
				curl_multi_select($multi, 0.1);
			}
		} while ($actifs && $statut == CURLM_OK);
		$resultats = array();
		foreach ($poignees as $cle => $ch) {
			try {
				$resultats[$cle] = $apis[$cle]->lireReponse($chemin, curl_multi_getcontent($ch), curl_error($ch), curl_getinfo($ch, CURLINFO_HTTP_CODE));
			} catch (Exception $e) {
				$resultats[$cle] = $e;
			}
			curl_multi_remove_handle($multi, $ch);
			curl_close($ch);
		}
		curl_multi_close($multi);
		return $resultats;
	}

	/*     * *************************Lecture des informations************************* */

	/** True si l'adresse IPv4 $ip est dans le réseau $cidr (ex. 192.168.0.0/24) */
	public static function ipDansReseau($ip, $cidr) {
		if (!preg_match('/^([0-9.]+)\/([0-9]{1,2})$/', (string) $cidr, $m) || intval($m[2]) > 32) {
			return false;
		}
		$a = ip2long((string) $ip);
		$b = ip2long($m[1]);
		if ($a === false || $b === false) {
			return false;
		}
		$masque = intval($m[2]) === 0 ? 0 : ((-1 << (32 - intval($m[2]))) & 0xFFFFFFFF);
		return (($a & $masque) === ($b & $masque));
	}

	/**
	 * Le lecteur est-il dans un des sous-réseaux de Jeedom (interfaces IPv4 lues par « ip addr ») ?
	 * true / false, ou null si les interfaces de Jeedom ne sont pas lisibles (la détection reste tentée).
	 */
	public static function memeSousReseau($ip) {
		if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || !function_exists('shell_exec')) {
			return null;
		}
		$sortie = (string) @shell_exec('ip -o -4 addr show 2>/dev/null');
		if (!preg_match_all('/inet\s+([0-9.]+\/[0-9]{1,2})/', $sortie, $m) || count($m[1]) === 0) {
			return null;
		}
		foreach ($m[1] as $cidr) {
			if (strpos($cidr, '127.') === 0) {
				continue;
			}
			if (self::ipDansReseau($ip, $cidr)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * MAC annoncée par le lecteur pour une adresse IP, lue dans la table réseau de Jeedom
	 * (/proc/net/arp, puis « ip neigh »). Une connexion récente au lecteur remplit cette table.
	 * Renvoie la MAC en minuscules, ou '' si elle n'est pas connue (autre sous-réseau, par exemple).
	 */
	public static function macVueParIp($ip) {
		if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
			return '';
		}
		$lignes = array();
		$arp = @file('/proc/net/arp', FILE_IGNORE_NEW_LINES);
		if (is_array($arp)) {
			$lignes = $arp;
		}
		foreach (array(0, 1) as $essai) {
			foreach ($lignes as $ligne) {
				if (preg_match('/^' . preg_quote($ip, '/') . '\s+\S+\s+\S+\s+([0-9a-f]{2}(?::[0-9a-f]{2}){5})\b/i', $ligne, $m) && $m[1] !== '00:00:00:00:00:00') {
					return strtolower($m[1]);
				}
			}
			// Repli : « ip neigh » quand /proc/net/arp est absent ou ne donne rien
			if ($essai === 0 && function_exists('shell_exec')) {
				$sortie = (string) @shell_exec('ip neigh show ' . escapeshellarg($ip) . ' 2>/dev/null');
				$lignes = explode("\n", preg_replace('/^(\S+)\s+dev\s+\S+\s+lladdr\s+(\S+)/m', '$1 0x1 0x2 $2', $sortie));
			}
		}
		return '';
	}

	/**
	 * Liaison réseau du lecteur par corrélation IP/MAC. $macVue est la MAC qui répond à l'IP ;
	 * la carte câblée (net_mac) donne 'lan', la carte Wi-Fi (wif_mac) donne 'wifi', le reste (routeur
	 * entre Jeedom et le lecteur, MAC inconnue) donne '' : le réglage manuel s'applique alors.
	 */
	public static function liaisonParMac($macVue, $netMac, $wifMac) {
		$norm = function ($mac) {
			return strtolower(str_replace('-', ':', trim((string) $mac)));
		};
		$macVue = $norm($macVue);
		if ($macVue === '') {
			return '';
		}
		if ($norm($netMac) === $macVue) {
			return 'lan';
		}
		return ($norm($wifMac) === $macVue) ? 'wifi' : '';
	}

	/** Modèle, firmware, adresse MAC, capacité d'allumage à distance */
	public function getModele() {
		return $this->requete('/ControlCenter/getModel');
	}

	/** État complet de la lecture */
	public function getEtat() {
		return $this->requete('/ZidooMusicControl/v2/getState');
	}

	/** Listes des entrées et des sorties, avec l'entrée et la sortie actives */
	public function getEntreesSorties() {
		return $this->requete('/ZidooMusicControl/v2/getInputAndOutputList');
	}

	/**
	 * Toutes les entrées, masquées comprises, avec la liste des entrées masquées (hideInputTag) : relevé.
	 * @return array réponse du lecteur (isSupportHideInput, hideInputTag, inputData)
	 */
	public function getEntreesAvecMasquees() {
		return $this->requete('/ZidooMusicControl/v2/getInputAndOutputList', array('isLight' => 1, 'ignoreHide' => 1));
	}

	/** Affiche (true) ou masque (false) une entrée dans les listes du lecteur ; tag : lettres, chiffres, _ ; @throws Exception tag invalide */
	public function afficherEntree($tag, $affichee) {
		if (preg_match('/^[A-Za-z0-9_]{1,20}$/', (string) $tag) !== 1) {
			throw new Exception('Entrée invalide');
		}
		return $this->requete('/ZidooMusicControl/v2/editInputSource', array('tag' => (string) $tag, 'type' => 0, 'isShow' => $affichee ? 1 : 0));
	}

	/** Titres lus à la fois dans la file en cours, comme l'appli Eversolo */
	const PAGE_FILE = 200;

	/** File de lecture en cours (bibliothèque locale et services de streaming comme Qobuz) ; @param int $nombre titres lus ; int $debut rang du premier */
	public function getFileAttente($nombre = 50, $debut = 0) {
		return $this->requete('/ZidooMusicControl/v2/getPlayQueue', array('start' => max(0, intval($debut)), 'count' => max(1, intval($nombre))));
	}

	/**
	 * Rang du morceau en cours dans la file du lecteur, même au-delà de la première page (le lecteur ne le donne pas pendant le streaming).
	 * @param string $titre, string $artiste morceau en cours ; array $pistes rangs à essayer d'abord (celui du lecteur, le dernier trouvé) ; @return int -1 s'il n'y est pas (2 000 titres lus au plus)
	 */
	public function rangEnCours($titre, $artiste, array $pistes = array()) {
		$net = function ($texte) { return mb_strtolower(trim((string) $texte)); };
		$titre = $net($titre);
		if ($titre === '') {
			return -1;
		}
		// 2 : même titre et même artiste ; 1 : même titre ; 0 : un autre
		$note = function ($e) use ($net, $titre, $artiste) { return $net($e['title'] ?? $e['fileName'] ?? '') !== $titre ? 0 : ($net($e['artist'] ?? '') === $net($artiste) ? 2 : 1); };
		foreach (array_unique($pistes) as $rang) {
			// Le morceau d'après aussi : c'est le cas le plus courant d'une ouverture à l'autre
			foreach ($rang >= 0 ? self::elements($this->getFileAttente(2, $rang)) : array() as $n => $e) {
				if ($note($e) === 2) {
					return $rang + $n;
				}
			}
		}
		$repli = -1;
		for ($debut = 0; $debut < 10 * self::PAGE_FILE; $debut += self::PAGE_FILE) {
			$page = self::elements($this->getFileAttente(self::PAGE_FILE, $debut));
			foreach ($page as $n => $e) {
				$valeur = $note($e);
				if ($valeur === 2) {
					return $debut + $n;
				}
				$repli = $valeur === 1 && $repli < 0 ? $debut + $n : $repli;
			}
			if (count($page) < self::PAGE_FILE) {
				break;
			}
		}
		return $repli;
	}

	/**
	 * Recherche d'albums dans la bibliothèque locale du lecteur.
	 * Le lecteur limite la réponse à 30 albums et ignore la pagination.
	 */
	public function rechercherAlbums($cle) {
		return $this->requete('/ZidooMusicControl/v2/searchAlbum', array('key' => (string) $cle, 'start' => 0, 'count' => self::RECHERCHE_MAX));
	}

	/** Playlists de l'appareil (liste de {count, obj: {id, name, m3uMusicSize…}}), relevé sur DMP-A10 */
	public function getPlaylists() {
		return $this->requete('/ZidooMusicControl/v2/getSongLists');
	}

	/** Morceaux d'une playlist de l'appareil (array de morceaux, total), $nombre au plus à partir de $debut */
	public function getMorceauxPlaylist($id, $nombre = 1, $debut = 0) {
		return $this->requete('/ZidooMusicControl/v2/getSongListMusics', array('id' => intval($id), 'start' => max(0, intval($debut)), 'count' => max(1, intval($nombre))));
	}

	/** Lance une playlist de l'appareil depuis son premier morceau (type 5 : playlist, comme l'API Zidoo) */
	public function lancerPlaylist($id) {
		return $this->requete('/ZidooMusicControl/v2/playMusic', array('type' => 5, 'id' => intval($id), 'musicId' => -1, 'music_type' => 0, 'trackIndex' => 1, 'sort' => 0));
	}

	/** Playlist de l'appareil où le cœur de la tuile rangeait les titres de streaming dans une ancienne version ; le plugin les reprend une fois dans sa propre liste */
	const PLAYLIST_FAVORIS = 'Favoris';

	/**
	 * Titres d'une playlist de l'appareil, lus par pages de 200 (2000 au plus) ; une playlist vide n'est pas lue, car le lecteur répond une erreur.
	 * @param int $id playlist, int $nombre nombre de titres annoncé par la liste des playlists ; @return array titres (normaliserMorceaux)
	 */
	public function titresPlaylist($id, $nombre) {
		$titres = array();
		for ($debut = 0; $debut < min(intval($nombre), 2000); $debut += 200) {
			$page = self::normaliserMorceaux($this->getMorceauxPlaylist($id, 200, $debut))['titres'];
			$titres = array_merge($titres, $page);
			if (count($page) < 200) {
				break;
			}
		}
		return $titres;
	}

	/** Playlist créée puis supprimée par le plugin pour lire les numéros des titres d'un album (titresAlbum) ; absente de ses listes */
	const PLAYLIST_PROVISOIRE = 'Jeedom (provisoire)';

	/**
	 * Liste des playlists de l'appareil, triée par nom.
	 * @param array $donnees réponse de getPlaylists ; bool $provisoire garder aussi PLAYLIST_PROVISOIRE
	 * @return array liste de array(id, nom, morceaux, couverture : index du morceau dont la pochette illustre la playlist)
	 */
	public static function normaliserPlaylists($donnees, $provisoire = false) {
		$playlists = array();
		foreach (is_array($donnees) ? $donnees : array() as $element) {
			$obj = (is_array($element) && isset($element['obj']) && is_array($element['obj'])) ? $element['obj'] : null;
			if ($obj === null || !isset($obj['id']) || !is_numeric($obj['id'])) {
				continue;
			}
			$nom = trim(self::texte(isset($obj['name']) ? $obj['name'] : ''));
			if ($nom === '' || (!$provisoire && $nom === self::PLAYLIST_PROVISOIRE)) {
				continue;
			}
			$morceaux = isset($element['count']) ? intval($element['count']) : (isset($obj['m3uMusicSize']) ? intval($obj['m3uMusicSize']) : 0);
			// randomCoverIndex : morceau dont l'appareil montre la pochette pour la playlist
			$couverture = isset($obj['randomCoverIndex']) ? max(0, intval($obj['randomCoverIndex'])) : 0;
			$playlists[] = array('id' => intval($obj['id']), 'nom' => $nom, 'morceaux' => $morceaux, 'couverture' => ($couverture < $morceaux) ? $couverture : 0);
		}
		usort($playlists, function ($a, $b) {
			return strcasecmp($a['nom'], $b['nom']);
		});
		return $playlists;
	}

	/** Styles de VU-mètres proposés par l'écran du lecteur (data, currentIndex) */
	public function getStylesVu() {
		return $this->requete('/SystemSettings/displaySettings/getVUModeList');
	}

	/** Styles de spectre proposés par l'écran du lecteur (data, currentIndex) */
	public function getStylesSpectre() {
		return $this->requete('/SystemSettings/displaySettings/getSpPlayModeList');
	}

	/**
	 * Appels candidats (lecture, choix) des styles de la pochette. Aucun n'est publié : les noms suivent ceux
	 * des VU-mètres et du spectre (getSpPlayModeList / setSpPlayModeList). Le premier qui répond une liste
	 * est retenu par l'équipement ; un appel inconnu est refusé par le lecteur (statut 405) sans effet.
	 */
	const ROUTES_STYLES_POCHETTE = array(
		array('/SystemSettings/displaySettings/getPlayModeList', '/SystemSettings/displaySettings/setPlayModeList'),
		array('/SystemSettings/displaySettings/getCoverModeList', '/SystemSettings/displaySettings/setCoverMode'),
		array('/SystemSettings/displaySettings/getAlbumModeList', '/SystemSettings/displaySettings/setAlbumMode'),
		array('/SystemSettings/displaySettings/getPlayUIModeList', '/SystemSettings/displaySettings/setPlayUIMode'),
		array('/SystemSettings/displaySettings/getMusicPlayModeList', '/SystemSettings/displaySettings/setMusicPlayMode'),
		array('/SystemSettings/displaySettings/getPlayStyleList', '/SystemSettings/displaySettings/setPlayStyle'),
	);

	/**
	 * Cherche l'appel des styles de la pochette parmi ROUTES_STYLES_POCHETTE (lectures seulement).
	 * @return array route (index dans ROUTES_STYLES_POCHETTE, -1 si aucun) et donnees (réponse brute, array() si aucun)
	 */
	public function chercherStylesPochette() {
		foreach (self::ROUTES_STYLES_POCHETTE as $route => $chemins) {
			try {
				$donnees = $this->requete($chemins[0]);
			} catch (Exception $e) {
				if (strpos($e->getMessage(), 'injoignable') !== false) {
					throw $e;
				}
				continue;
			}
			if (isset($donnees['data']) && is_array($donnees['data']) && count($donnees['data']) > 0) {
				return array('route' => $route, 'donnees' => $donnees);
			}
		}
		return array('route' => -1, 'donnees' => array());
	}

	/** Styles de la pochette (data, currentIndex) par l'appel $route de ROUTES_STYLES_POCHETTE */
	public function getStylesPochette($route) {
		if (!isset(self::ROUTES_STYLES_POCHETTE[$route])) {
			throw new Exception('Styles de la pochette : appel inconnu');
		}
		return $this->requete(self::ROUTES_STYLES_POCHETTE[$route][0]);
	}

	/** Choisit le style de la pochette (index de getStylesPochette) par l'appel $route */
	public function setStylePochette($index, $route) {
		if (!isset(self::ROUTES_STYLES_POCHETTE[$route])) {
			throw new Exception('Styles de la pochette : appel inconnu');
		}
		return $this->requete(self::ROUTES_STYLES_POCHETTE[$route][1], array('index' => max(0, intval($index))));
	}

	/** Actions d'alimentation proposées par le lecteur, dont l'écran (tag « screen ») */
	public function getOptionsAlimentation() {
		return $this->requete('/ZidooMusicControl/v2/getPowerOption');
	}

	/** Catalogue Eversolo des services de streaming, avec leur état d'installation */
	public function getCatalogueServices() {
		return $this->requete('/ZidooMusicControl/v2/getStreamMediaAppList', array('start' => 0, 'count' => 100, 'showMusicApp' => 'true', 'sort' => 4));
	}

	/**
	 * Services intégrés au lecteur. $tous vrai : tous les services proposés (ignoreLogin=1) ;
	 * faux : seulement ceux où un compte est enregistré, plus ceux sans compte (podcasts, radios).
	 */
	public function getPlateformes($tous, $tags = null) {
		return $this->requete('/ZidooMusicControl/v2/getSearchMusicPlatformList', array('ignoreLogin' => $tous ? 1 : 0, 'tags' => ($tags === null || $tags === '') ? self::TAGS_PLATEFORMES : $tags, 'type' => 1));
	}

	/**
	 * Étiquettes cochées dans l'appli Eversolo (« Choisir le service affiché ici »), par famille : services intégrés, applications,
	 * récepteurs (Connect) et serveurs (Cloud). Lecture seule : le plugin ne coche ni ne décoche jamais rien dans l'appli.
	 * @return array musicservice, musicapp, musicconnect, musiccloud : listes d'étiquettes (vides si absentes)
	 */
	public function getEtiquettesFamilles() {
		$reponse = $this->requete('/ZidooMusicControl/v2/getDisplayMusicServerTagList');
		$sortie = array();
		foreach (array('musicservice', 'musicapp', 'musicconnect', 'musiccloud') as $famille) {
			$sortie[$famille] = array();
			foreach (isset($reponse[$famille]) && is_array($reponse[$famille]) ? $reponse[$famille] : array() as $tag) {
				if (is_string($tag) && preg_match('/^[A-Za-z0-9_]{1,40}$/', $tag) && count($sortie[$famille]) < 60) {
					$sortie[$famille][] = $tag;
				}
			}
		}
		return $sortie;
	}

	/**
	 * Services pouvant être masqués : ceux du plugin, plus ceux découverts sur les lecteurs (config servicesDecouverts : tag => nom).
	 * @return array tag => nom
	 */
	public static function servicesMasquables() {
		$v = class_exists('config') ? config::byKey('servicesDecouverts', 'eversolo', array()) : array();
		$v = is_string($v) ? json_decode($v, true) : $v;
		$sortie = self::SERVICES_MASQUABLES;
		foreach (is_array($v) ? $v : array() as $tag => $nom) {
			if (is_string($tag) && is_string($nom) && preg_match('/^[A-Za-z0-9_]{1,40}$/', $tag) && $nom !== '' && $tag !== 'local' && !isset($sortie[$tag])) {
				$sortie[$tag] = $nom;
			}
		}
		return $sortie;
	}

	/**
	 * Type d'un service d'après son étiquette (le lecteur ne le dit pas) : classement connu du plugin, sinon d'après le nom.
	 * @return string 'streaming', 'radio' ou 'podcast'
	 */
	public static function typeService($tag) {
		if (in_array($tag, array('podcastsdk', 'spreakersdk'), true) || stripos($tag, 'podcast') !== false) {
			return 'podcast';
		}
		return in_array($tag, self::TAGS_RADIOS, true) || (!isset(self::SERVICES_MASQUABLES[$tag]) && stripos($tag, 'radio') !== false) ? 'radio' : 'streaming';
	}

	/*     * ********************Internet Radio******************** */

	/** Listes directes d'Internet Radio (base Radio-Browser du lecteur) : clé du plugin => type getRBStations */
	const RB_LISTES = array('favoris' => 0, 'locales' => 1, 'top' => 2, 'recentes' => 4);
	/** Types de catégories de getRBCategoryStations : 6 = tag (style), 7 = pays */
	const RB_STYLE = 6;
	const RB_PAYS = 7;
	/** Stations par page, comme l'appli Eversolo */
	const RB_PAGE = 60;
	/** Styles proposés dans le filtre : tag Radio-Browser => libellé (les tags bruts sont des milliers, souvent en doublon) */
	const RB_STYLES = array(
		'jazz' => 'Jazz', 'blues' => 'Blues', 'classical' => 'Classique', 'rock' => 'Rock', 'pop' => 'Pop',
		'oldies' => 'Oldies', '80s' => 'Années 80', '90s' => 'Années 90', 'electronic' => 'Électronique', 'dance' => 'Dance',
		'house' => 'House', 'techno' => 'Techno', 'hip hop' => 'Hip-hop', 'soul' => 'Soul', 'funk' => 'Funk',
		'reggae' => 'Reggae', 'country' => 'Country', 'folk' => 'Folk', 'world' => 'Musiques du monde', 'latin' => 'Latino',
		'lounge' => 'Lounge', 'chillout' => 'Chillout', 'ambient' => 'Ambient', 'metal' => 'Metal', 'news' => 'Infos', 'talk' => 'Talk',
	);

	/** Stations d'une liste directe (type RB_LISTES), $nombre au plus à partir de $debut */
	public function getStationsRadio($type, $debut = 0, $nombre = self::RB_PAGE) {
		return $this->requete('/ZidooMusicControl/v2/getRBStations', array('offset' => max(0, intval($debut)), 'limit' => max(1, intval($nombre)), 'type' => intval($type)));
	}

	/** Catégories d'Internet Radio : RB_PAYS (code pays, libellé anglais, nombre de stations) ou RB_STYLE (tags bruts) */
	public function getCategoriesRadio($type, $debut = 0, $nombre = self::RB_PAGE) {
		return $this->getStationsRadio($type, $debut, $nombre);
	}

	/** Stations d'un pays (RB_PAYS, code « FR ») ou d'un style (RB_STYLE, tag « jazz »), triées par popularité */
	public function getStationsCategorieRadio($type, $valeur, $debut = 0, $nombre = self::RB_PAGE) {
		return $this->requete('/ZidooMusicControl/v2/getRBCategoryStations', array('offset' => max(0, intval($debut)), 'limit' => max(1, intval($nombre)), 'query' => (string) $valeur, 'type' => intval($type)));
	}

	/** Recherche de stations par nom */
	public function chercherStationsRadio($texte, $debut = 0, $nombre = self::RB_PAGE) {
		return $this->requete('/ZidooMusicControl/v2/searchRBStations', array('offset' => max(0, intval($debut)), 'limit' => max(1, intval($nombre)), 'query' => (string) $texte));
	}

	/**
	 * Lance une station (identifiant Radio-Browser), avec le contexte de la liste comme l'appli Eversolo
	 * ($type de liste, $index de la station, $requete : pays, style ou texte cherché ; $recherche : liste de recherche).
	 * Le lecteur répond 805 alors que la station joue (relevé sur DMP-A10) : cette réponse vaut succès.
	 */
	public function lancerStationRadio($id, $type, $index, $requete = '', $recherche = false) {
		if (!self::idStationValide($id)) {
			throw new Exception('Station invalide');
		}
		// L'appli du firmware récent (capture) envoie playType=0 pour une liste directe (favoris, locales, top…),
		// 1 pour une catégorie (pays, style) et 2 pour une recherche ; l'ancien firmware attendait 1 pour une liste directe
		$categorie = !$recherche && (string) $requete !== '';
		$essais = $recherche ? array(2) : ($categorie ? array(1) : array(0, 1));
		foreach ($essais as $rang => $playType) {
			try {
				return $this->requete('/ZidooMusicControl/v2/playRBStation', array('id' => $id, 'type' => intval($type), 'index' => max(0, intval($index)), 'query' => (string) $requete, 'playType' => $playType));
			} catch (Exception $e) {
				if ($e->getCode() == 805) {
					return array('status' => 805);
				}
				if ($e->getCode() == 405 && $rang < count($essais) - 1) {
					continue;
				}
				throw $e;
			}
		}
		return array('status' => 805);
	}

	/**
	 * Stations d'une radio à liste propre (RADIOS_SERVICES), sans l'adresse des flux (jamais gardée).
	 * @param string $tag étiquette du service ; @return array liste de array(id, nom, logo) ; @throws Exception service inconnu ou liste illisible
	 */
	public function getStationsService($tag) {
		if (!isset(self::RADIOS_SERVICES[$tag])) {
			throw new Exception('Radio inconnue');
		}
		$s = self::RADIOS_SERVICES[$tag];
		$stations = array();
		for ($page = 0; $page < 5; $page++) {
			$parametres = $s['page'] > 0 ? array('start' => $page * $s['page'], 'count' => $s['page']) + $s['parametres'] : $s['parametres'];
			$reponse = $this->requete($s['liste'], $parametres);
			$stations += self::normaliserStationsService($tag, $reponse);
			if ($s['page'] == 0 || !isset($reponse['data']) || !is_array($reponse['data']) || count($reponse['data']) < $s['page']) {
				break;
			}
		}
		return array_values($stations);
	}

	/** Réponse de la liste d'une radio à liste propre => stations par identifiant : array(id, nom, logo (hôte autorisé, '' sinon)) */
	public static function normaliserStationsService($tag, $reponse) {
		$s = self::RADIOS_SERVICES[$tag];
		$stations = array();
		foreach (is_array($reponse) && isset($reponse['data']) && is_array($reponse['data']) ? $reponse['data'] : array() as $d) {
			$id = is_array($d) && isset($d[$s['id']]) && is_scalar($d[$s['id']]) ? (string) $d[$s['id']] : '';
			$nom = is_array($d) && isset($d[$s['titre']]) ? trim(self::texte($d[$s['titre']])) : '';
			// Station désactivée par le lecteur (enable à faux) : non proposée
			if (!self::idStationServiceValide($id) || $nom === '' || (isset($d['enable']) && $d['enable'] === false)) {
				continue;
			}
			$logo = isset($d[$s['image']]) ? trim(self::texte($d[$s['image']])) : '';
			$stations['s' . $id] = array('id' => $id, 'nom' => mb_substr($nom, 0, 120), 'logo' => self::imageExterneAutorisee($logo) ? $logo : '');
		}
		return $stations;
	}

	/** Identifiant de station d'une radio à liste propre (nombre de 9 chiffres au plus) */
	public static function idStationServiceValide($id) {
		return preg_match('/^[0-9]{1,9}$/', (string) $id) === 1;
	}

	/** Lance une station d'une radio à liste propre ($tag de RADIOS_SERVICES, $id numérique) ; @throws Exception si l'un des deux est invalide */
	public function lancerStationService($tag, $id) {
		if (!isset(self::RADIOS_SERVICES[$tag]) || !self::idStationServiceValide($id)) {
			throw new Exception('Station invalide');
		}
		return $this->requete(self::RADIOS_SERVICES[$tag]['lecture'], array(self::RADIOS_SERVICES[$tag]['parametre'] => (string) $id));
	}

	/**
	 * Radio à liste propre en cours de lecture, d'après son type de source.
	 * @param array $musique playingMusic de getState ; @return array|null tag, nom, station (« étiquette:identifiant », '' si inconnue)
	 */
	public static function radioServiceEnCours(array $musique) {
		$source = isset($musique['sourceType']) && is_numeric($musique['sourceType']) ? intval($musique['sourceType']) : -1;
		foreach (self::RADIOS_SERVICES as $tag => $s) {
			if ($s['source'] === $source) {
				$id = isset($musique[$s['champ']]) && is_scalar($musique[$s['champ']]) ? (string) $musique[$s['champ']] : '';
				return array('tag' => $tag, 'nom' => $s['nom'], 'station' => self::idStationServiceValide($id) ? $tag . ':' . $id : '');
			}
		}
		return null;
	}

	/**
	 * Ajoute (true) ou retire (false) un titre de la bibliothèque du lecteur (NAS) des favoris (relevé : favor?id=&favor=1|0).
	 * @param int $id identifiant de bibliothèque du titre (playingMusic.id d'un fichier local, > 0) ; @throws Exception identifiant invalide
	 */
	public function favoriBibliotheque($id, $favori) {
		if (intval($id) <= 0) {
			throw new Exception('Titre invalide');
		}
		return $this->requete('/ZidooMusicControl/v2/favor', array('id' => intval($id), 'favor' => $favori ? 1 : 0));
	}

	/** Nom de playlist accepté (1 à 60 caractères : lettres, chiffres, espaces et . - _ ( ) + \' ’ & ! , :) */
	public static function nomPlaylistValide($nom) {
		return is_string($nom) && preg_match('/^[\p{L}\p{N} _\-\.\(\)\+\'’&!,:]{1,60}$/u', $nom) === 1 && trim($nom) !== '';
	}

	/**
	 * Ajoute un titre de la bibliothèque du lecteur à une playlist de l'appareil (relevé : addAudioToSongList).
	 * @param int $idTitre identifiant de bibliothèque (> 0) ; $idPlaylist identifiant de la playlist (> 0) ; @throws Exception identifiant invalide
	 */
	public function ajouterTitrePlaylist($idTitre, $idPlaylist) {
		if (intval($idTitre) <= 0 || intval($idPlaylist) <= 0) {
			throw new Exception('Titre ou playlist invalide');
		}
		return $this->requete('/ZidooMusicControl/v2/addAudioToSongList', array('id' => intval($idTitre), 'songListId' => intval($idPlaylist)));
	}

	/**
	 * Retire un titre d'une playlist de l'appareil (relevé : removeSongFromSongList ; « sheetId » désigne la playlist).
	 * @param int $idTitre identifiant du titre tel que getSongListMusics le donne (négatif pour un titre Apple Music, jamais 0) ; $idPlaylist identifiant de la playlist (> 0) ; @throws Exception identifiant invalide
	 */
	public function retirerTitrePlaylist($idTitre, $idPlaylist) {
		if (intval($idTitre) === 0 || intval($idPlaylist) <= 0) {
			throw new Exception('Titre ou playlist invalide');
		}
		return $this->requete('/ZidooMusicControl/v2/removeSongFromSongList', array('audioId' => intval($idTitre), 'sheetId' => intval($idPlaylist)));
	}

	/** Crée une playlist de l'appareil (relevé : addSongList?name=) ; @throws Exception nom refusé */
	public function creerPlaylist($nom) {
		if (!self::nomPlaylistValide($nom)) {
			throw new Exception('Nom de playlist invalide');
		}
		// Nom encodé en %20 (comme l'appli) : le lecteur garderait un « + » à la place de l'espace
		return $this->requete('/ZidooMusicControl/v2/addSongList?name=' . rawurlencode($nom));
	}

	/**
	 * Ajoute à une playlist de l'appareil un titre d'un service gardé en mémoire : Airable (Qobuz…, relevé :
	 * addAirAbleMusicListToPlayQueue, type 4, playlistId) ou Apple Music (relevé : playAppleMusicSongs, playType 6, type 4). L'adresse du titre n'est jamais journalisée.
	 * @param array $m titre mémorisé (voir memoireStreaming) ; @throws Exception service ou adresse manquants
	 */
	public function ajouterStreamingPlaylist(array $m, $idPlaylist) {
		$service = isset($m['service']) ? (string) $m['service'] : '';
		if ($service === 'applemusic' && !empty($m['id']) && intval($idPlaylist) > 0) {
			return $this->jouerCommande(self::commandeApple($m, intval($idPlaylist)));
		}
		if (!in_array($service, self::SERVICES_AIRABLE, true) || empty($m['adresse']) || empty($m['id']) || intval($idPlaylist) <= 0) {
			throw new Exception('Titre non ajoutable');
		}
		$codec = array('channels' => 2, 'distribution' => 'download', 'bitdepth' => intval($m['bits']), 'name' => (string) $m['format'],
			'bitrate' => intval($m['debit']), 'samplerate' => intval($m['frequence']));
		$titre = array('name' => $m['titre'], 'id' => (string) $m['id'],
			'streams' => array(array('quality' => (string) $m['qualite'], 'audioType' => (string) $m['format'], 'codec' => json_encode($codec))),
			'sourceFrom' => $service, 'artistName' => $m['artiste']);
		return $this->requete('/ZidooMusicControl/v2/addAirAbleMusicListToPlayQueue', array('playlistUrl' => '',
			'musicJson' => json_encode($titre, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'isShuffle' => 0, 'trackUrl' => $m['adresse'],
			'page' => 0, 'type' => 4, 'playMode' => -1, 'playlistId' => intval($idPlaylist)));
	}

	/**
	 * Titres d'un album chez un service, avec leurs numéros, sans rien lancer (essai) : l'album entre dans PLAYLIST_PROVISOIRE, relue puis supprimée dans tous les cas.
	 * @param array $connu dernier titre gardé du service ; string $numero de l'album chez le service ; int $attendus nombre de titres du catalogue ; callable $suivre reçoit l'identifiant
	 * de la playlist provisoire à sa création, puis 0 une fois supprimée ; @return array titres (normaliserMorceaux, triés par nom) ; @throws Exception numéro invalide ou refus du lecteur
	 */
	public function titresAlbum($service, array $connu, $numero, $attendus, $suivre) {
		if (!self::numeroServiceValide($service, 'album', $numero)) {
			throw new Exception('Numéro d\'album invalide');
		}
		$adresse = self::adresseCompte($service, $connu) . '/album/' . $numero;
		$avant = array_column(self::normaliserPlaylists($this->getPlaylists(), true), 'id');
		$this->creerPlaylist(self::PLAYLIST_PROVISOIRE);
		$id = 0;
		foreach (self::normaliserPlaylists($this->getPlaylists(), true) as $p) {
			$id = $p['nom'] === self::PLAYLIST_PROVISOIRE && !in_array($p['id'], $avant, true) ? $p['id'] : $id;
		}
		if ($id <= 0) {
			throw new Exception('Playlist provisoire absente');
		}
		$suivre($id);
		try {
			$this->requete('/ZidooMusicControl/v2/addAirAbleMusicListToPlayQueue', array('playlistUrl' => $adresse, 'musicJson' => '', 'isShuffle' => 0, 'trackUrl' => '', 'page' => 0, 'type' => 4,
				'playMode' => -1, 'playlistId' => $id));
			// Les titres peuvent arriver peu à peu : attendus jusqu'au compte, sinon jusqu'à un nombre qui ne bouge plus depuis 1,5 s
			$nombre = 0;
			$fin = microtime(true) + 12;
			for ($stable = 0; $nombre < $attendus && $stable < 5 && microtime(true) < $fin; $stable++) {
				if ($stable > 0 || $nombre > 0) {
					usleep(300000);
				}
				$lu = array_column(self::normaliserPlaylists($this->getPlaylists(), true), 'morceaux', 'id')[$id] ?? 0;
				if ($lu > $nombre) {
					$nombre = $lu;
					$stable = 0;
				}
			}
			return $this->titresPlaylist($id, $nombre);
		} finally {
			try {
				$this->supprimerPlaylistProvisoire($id);
				$suivre(0);
			} catch (Exception $e) {
				// L'identifiant reste noté : nouvelle tentative au prochain ajout
			}
		}
	}

	/** Supprime de l'appareil la playlist provisoire du plugin, et jamais une autre : numéro ET nom sont relus avant ; @param int $id ; @return bool false si elle n'existe plus ; @throws Exception refus du lecteur */
	public function supprimerPlaylistProvisoire($id) {
		foreach (self::normaliserPlaylists($this->getPlaylists(), true) as $p) {
			if ($p['id'] === intval($id) && $p['nom'] === self::PLAYLIST_PROVISOIRE) {
				$this->requete('/ZidooMusicControl/v2/deleteSongList', array('id' => $p['id']));
				return true;
			}
		}
		return false;
	}

	/** Ajoute (true) ou retire (false) une station des favoris d'Internet Radio du lecteur */
	public function favoriStationRadio($id, $favori) {
		if (!self::idStationValide($id)) {
			throw new Exception('Station invalide');
		}
		return $this->requete('/ZidooMusicControl/v2/favorRBStation', array('id' => $id, 'favor' => $favori ? 1 : 0));
	}

	/*     * ********************Podcasts******************** */

	/** Source de lecture « Podcast » (getState : playingMusic.sourceType) */
	const SOURCE_PODCAST = 30;
	/** Numéro de source des titres Apple Music */
	const SOURCE_APPLE = 31;
	/** Numéro de source de SoundCloud dans la file du lecteur */
	const SOURCE_SOUNDCLOUD = 22;
	/** Épisode de Spreaker lancé depuis l'appli ou l'historique du lecteur (relevé) */
	const SOURCE_SPREAKER = 35;

	/** Top des podcasts du pays du lecteur (200 podcasts, sans paramètre) */
	public function getPodcastsTop() {
		return $this->requete('/ZidooMusicControl/v2/getTopPodcast');
	}

	/** Moteurs de recherche de podcasts du firmware récent : choix => appel (« standard » existe sur tous les firmwares) */
	const MOTEURS_PODCASTS = array('standard' => 'getSearchPodcasts', 'apple' => 'getSearchApplePodcasts', 'fyyd' => 'getSearchFyydPodcasts');

	/**
	 * Recherche de podcasts par mot (jusqu'à 60 résultats, avec l'adresse du flux).
	 * @param string $texte mot cherché ; $moteur standard, apple ou fyyd (firmware récent ; autre valeur : standard)
	 */
	public function chercherPodcasts($texte, $moteur = 'standard') {
		$appel = isset(self::MOTEURS_PODCASTS[$moteur]) ? self::MOTEURS_PODCASTS[$moteur] : self::MOTEURS_PODCASTS['standard'];
		return $this->requete('/ZidooMusicControl/v2/' . $appel, array('keyword' => (string) $texte));
	}

	/** Fiche d'un podcast du Top (annuaire Apple) : flux, genres, nombre d'épisodes */
	public function getPodcastFiche($idApple) {
		return $this->requete('/ZidooMusicControl/v2/getTopPodcastInfo', array('id' => intval($idApple)));
	}

	/** Podcasts auxquels le lecteur est abonné */
	public function getPodcastsAbonnes() {
		return $this->requete('/ZidooMusicControl/v2/getOnlineSubscribedPodcasts', array('sort' => 0));
	}

	/** Derniers épisodes des podcasts suivis */
	public function getPodcastsRecents() {
		return $this->requete('/ZidooMusicControl/v2/getPodcastRecentlyUpdated');
	}

	/** Historique d'écoute des podcasts */
	public function getPodcastsHistorique() {
		return $this->requete('/ZidooMusicControl/v2/getPodcastPlayHistory');
	}

	/** Le lecteur est-il abonné à ce flux ? */
	public function podcastAbonne($feed) {
		$r = $this->requete('/ZidooMusicControl/v2/getPodcastSubscriptionStatus', array('formTag' => 'onlinePodcast', 'feedUrl' => (string) $feed));
		return !empty($r['data']['subscriptionStatus']);
	}

	/** S'abonne (true) ou se désabonne (false) d'un podcast ; l'abonnement garde le titre, le résumé et la pochette */
	public function podcastAbonner($feed, $abonner, $titre = '', $description = '', $pochette = '') {
		if ($abonner) {
			return $this->requete('/ZidooMusicControl/v2/scribePodcast', array('formTag' => 'onlinePodcast', 'feedUrl' => (string) $feed,
				'title' => (string) $titre, 'description' => (string) $description, 'artworkUrl' => (string) $pochette));
		}
		return $this->requete('/ZidooMusicControl/v2/unsubscribePodcast', array('formTag' => 'onlinePodcast', 'feedUrl' => (string) $feed));
	}

	/** Lance un épisode (adresse du flux et du fichier audio, jamais montrées au navigateur) */
	public function lancerEpisodePodcast($feed, $audio) {
		return $this->requete('/ZidooMusicControl/v2/playPodcastMusic', array('feedUrl' => (string) $feed, 'enclosureUrl' => (string) $audio, 'playMode' => eversoloPodcast::MODE_LECTURE));
	}

	/** Services de streaming dont on mémorise le dernier titre, avec le nom affiché */
	const SERVICES_MEMOIRE = array('qobuz' => 'Qobuz', 'applemusic' => 'Apple Music', 'amazon' => 'Amazon Music',
		'tidal' => 'Tidal', 'deezer' => 'Deezer', 'highresaudio' => 'HIGHRESAUDIO', 'spotify' => 'Spotify',
		'idagio' => 'IDAGIO', 'kkbox' => 'KKBOX', 'soundcloud' => 'SoundCloud', 'presto' => 'Presto Music', 'tunein' => 'TuneIn Radio');
	/** Services lus par Airable comme Qobuz (même commande de lecture) : Qobuz relevé, Deezer essayé, les autres supposés et non testés */
	const SERVICES_AIRABLE = array('qobuz', 'tidal', 'deezer', 'highresaudio');

	/**
	 * Ce qu'il faut garder du titre en cours (réponse brute de getState) pour pouvoir le relancer plus tard.
	 * Rien pour une radio, un podcast, la bibliothèque ou un service non géré. Les adresses du titre (jetons)
	 * ne sont gardées que dans le cache du plugin : jamais dans un journal, ni envoyées au navigateur.
	 *
	 * @return array|null service, id, titre, artiste, album, pochette, qualite, format, bits, frequence, debit, duree, adresse ; null si aucun
	 */
	public static function memoireStreaming(array $etat) {
		$m = isset($etat['playingMusic']) && is_array($etat['playingMusic']) ? $etat['playingMusic'] : array();
		$type = isset($m['sourceType']) && is_numeric($m['sourceType']) ? intval($m['sourceType']) : -1;
		if ($m === array() || $type == self::SOURCE_INTERNET_RADIO || $type == self::SOURCE_PODCAST || !empty($m['stationId']) || self::radioServiceEnCours($m) !== null) {
			return null;
		}
		$flux = isset($m['streamId']) ? mb_strtolower(trim((string) $m['streamId'])) : '';
		$service = '';
		foreach (array_keys(self::SERVICES_MEMOIRE) as $cle) {
			if ($flux !== '' && strpos($flux, $cle) !== false) {
				$service = $cle;
				break;
			}
		}
		if ($service === '' && ($flux !== '' && strpos($flux, 'apple') !== false || isset($m['appleMusicId']) || $type == self::SOURCE_APPLE)) {
			$service = 'applemusic';
		}
		$titre = isset($m['title']) ? trim(self::texte($m['title'])) : '';
		if ($service === '' || $titre === '') {
			return null;
		}
		$adresse = (isset($m['trackUrl']) && preg_match('#^https://[^\s"\'<>]+$#', (string) $m['trackUrl']) === 1) ? (string) $m['trackUrl'] : '';
		// Identifiant du titre chez le service : fin de l'adresse (Qobuz) ou appleMusicId (Apple)
		$id = '';
		if ($service === 'applemusic' && isset($m['appleMusicId']) && preg_match('/^[0-9]{1,20}$/', (string) $m['appleMusicId']) === 1) {
			$id = (string) $m['appleMusicId'];
		} elseif ($service === 'amazon' && $adresse !== '' && preg_match('#/track/([A-Za-z0-9_-]{1,40})(?:/|$)#', (string) parse_url($adresse, PHP_URL_PATH), $r) === 1) {
			// Amazon : l'adresse est /amazon/track/<identifiant>/<jeton>
			$id = $r[1];
		} elseif ($adresse !== '' && preg_match('#/([A-Za-z0-9_-]{1,60})/?$#', (string) parse_url($adresse, PHP_URL_PATH), $r) === 1) {
			$id = $r[1];
		}
		// Débit en kbit/s : « 1,07 Mbps » ou « 320,00 Kbps »
		$debit = 0;
		if (isset($m['bitrate']) && preg_match('/^\s*([0-9]+(?:[.,][0-9]+)?)\s*([KkMm])/', (string) $m['bitrate'], $r) === 1) {
			$debit = intval(round(floatval(str_replace(',', '.', $r[1])) * (strtolower($r[2]) === 'm' ? 1000 : 1)));
		}
		$pochette = !empty($m['albumArtBig']) ? (string) $m['albumArtBig'] : (isset($m['albumArt']) ? (string) $m['albumArt'] : '');
		return array(
			'service' => $service, 'id' => $id,
			'titre' => mb_substr($titre, 0, 200),
			'artiste' => mb_substr(trim(self::texte(isset($m['artist']) ? $m['artist'] : '')), 0, 200),
			'album' => mb_substr(trim(self::texte(isset($m['album']) ? $m['album'] : '')), 0, 200),
			'pochette' => preg_match('#^https?://[^\s"\'<>]+$#i', $pochette) === 1 ? $pochette : '',
			'qualite' => isset($m['streamQuality']) ? mb_substr(trim(self::texte($m['streamQuality'])), 0, 20) : '',
			'format' => isset($m['extension']) ? mb_substr(trim(self::texte($m['extension'])), 0, 12) : '',
			'bits' => isset($m['bits']) ? intval($m['bits']) : 0,
			'frequence' => isset($m['sampleRateNumber']) ? intval($m['sampleRateNumber']) : 0,
			'debit' => $debit,
			'qualiteAudio' => isset($m['audioQuality']) ? mb_substr(trim(self::texte($m['audioQuality'])), 0, 20) : '',
			'comportement' => (isset($m['behaviour']) && is_string($m['behaviour']) && strlen($m['behaviour']) < 600 && is_array(json_decode($m['behaviour'], true))) ? $m['behaviour'] : '',
			'duree' => isset($etat['duration']) ? max(0, intval($etat['duration'])) : 0,
			'adresse' => $adresse,
		);
	}

	/**
	 * Commande de lecture du titre mémorisé, sur le modèle de celles que l'appli officielle envoie (relevées
	 * dans les captures, DMP-A10 v1.6.15). Qobuz (relevé), Apple Music (relevé), Tidal, Deezer et HIGHRESAUDIO
	 * (supposés lus par Airable comme Qobuz, non testés). Rien pour Amazon Music, car le lecteur se bloquait après la relance, il manque l'adresse du mix, ni pour Spotify et les autres.
	 *
	 * @return array|null chemin et paramètres de la requête, ou null si ce titre ne peut pas être relancé
	 */
	public static function commandeRelecture(array $m) {
		$service = isset($m['service']) ? (string) $m['service'] : '';
		if (in_array($service, self::SERVICES_AIRABLE, true) && !empty($m['adresse']) && !empty($m['id'])) {
			$codec = array('channels' => 2, 'distribution' => 'download', 'bitdepth' => intval($m['bits']), 'name' => (string) $m['format'],
				'bitrate' => intval($m['debit']), 'samplerate' => intval($m['frequence']));
			$titre = array('name' => $m['titre'], 'id' => (string) $m['id'],
				'streams' => array(array('quality' => (string) $m['qualite'], 'audioType' => (string) $m['format'], 'codec' => json_encode($codec))),
				'sourceFrom' => $service, 'artistName' => $m['artiste'], 'albumArtUrl' => $m['pochette']);
			// L'adresse de l'album n'est pas donnée par getState : celle du titre la remplace (à vérifier sur le lecteur)
			return array('/ZidooMusicControl/v2/playAirAbleServerMusicList', array('playlistUrl' => $m['adresse'], 'musicJson' => json_encode($titre, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
				'isShuffle' => 0, 'trackUrl' => $m['adresse']));
		}
		if ($service === 'applemusic' && !empty($m['id'])) {
			return self::commandeApple($m);
		}
		return null;
	}

	/**
	 * Commande d'un titre Apple Music (relevé) : lecture de son album à partir de ce titre (playType 1, type 0), ou ajout à une
	 * playlist de l'appareil (playType 6, type 4). Sans idAlbum (titre lu dans getState), l'identifiant du titre le remplace (accepté pour la lecture).
	 * IdAlbum peut aussi être une playlist d'Apple (« pl.… », playType 3) ; « l.… » et « p.… » viennent de la bibliothèque Apple Music du compte (isLibrary 1).
	 * @param array $m id, titre, artiste, album, pochette, duree (ms)[, idAlbum, idBiblio] ; int $idPlaylist 0 : lecture ; @return array chemin et paramètres
	 */
	public static function commandeApple(array $m, $idPlaylist = 0) {
		$titre = array('albumName' => $m['album'], 'coverUrl' => $m['pochette'], 'songName' => $m['titre'], 'songId' => (string) $m['id'],
			'artistName' => $m['artiste'], 'duration' => intval($m['duree'])) + (!empty($m['idBiblio']) ? array('librarySongId' => $m['idBiblio']) : array());
		$parent = !empty($m['idAlbum']) ? $m['idAlbum'] : $m['id'];
		return array('/ZidooMusicControl/v2/playAppleMusicSongs', array('tag' => 'applemusic', 'openDetail' => 0, 'playType' => $idPlaylist > 0 ? 6 : (preg_match('/^pl?\./', $parent) === 1 ? 3 : 1),
			'parentId' => $parent, 'isLibrary' => preg_match('/^[lp]\./', $parent) === 1 ? 1 : 0, 'playMode' => 3, 'type' => $idPlaylist > 0 ? 4 : 0,
			'playJson' => json_encode($titre, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'playlistId' => $idPlaylist > 0 ? intval($idPlaylist) : -1));
	}

	/** Titre public cité pour charger une playlist SoundCloud dont aucun titre n'est connu (« Flickermood », de Forss) */
	const SOUNDCLOUD_TITRE_APPEL = '293';

	/**
	 * Commande SoundCloud (relevé) : un titre seul (mode 0) ou une playlist (mode 1) à partir d'un de ses titres. Numéros publics,
	 * sans jeton. Sans numéro de titre valable, le lecteur répond 200 mais ne lance rien. @param string $idTitre ; string $idPlaylist '' : titre seul
	 * (en texte : un numéro dépasse souvent 2^31) ; @return array chemin et paramètres ; @throws Exception numéro invalide
	 */
	public static function commandeSoundcloud($idTitre, $idPlaylist = '') {
		$idPlaylist = (string) $idPlaylist;
		$liste = $idPlaylist !== '';
		foreach (array($idTitre, $liste ? $idPlaylist : '1') as $numero) {
			if (preg_match('/^[1-9][0-9]{0,17}$/', (string) $numero) !== 1) {
				throw new Exception('Titre invalide');
			}
		}
		return array('/ZidooMusicControl/v2/playSoundCloudMusic', array('mode' => $liste ? 1 : 0, 'itemId' => $liste ? $idPlaylist : 0, 'trackId' => (string) $idTitre,
			'isChange' => $liste ? 1 : 0, 'isShuffle' => 0, 'playMode' => $liste ? 3 : -1));
	}

	/** Numéro SoundCloud d'un titre de la file : le lecteur le rend sur 32 bits, donc négatif au-delà de 2^31 ; @return string */
	public static function numeroSoundcloud($id) {
		return $id < 0 ? sprintf('%.0f', $id + 4294967296.0) : (string) $id;
	}

	/** Numéro et état (ETAT_*) du titre SoundCloud en cours ; @return array numero ('' si aucun), etat */
	private function enCoursSoundcloud() {
		$e = $this->getEtat();
		return array('numero' => isset($e['playingMusic']['id']) ? self::numeroSoundcloud(intval($e['playingMusic']['id'])) : '', 'etat' => isset($e['state']) ? intval($e['state']) : -1);
	}

	/**
	 * Lance un titre SoundCloud seul (le lecteur le place dans sa file, après le titre en cours). Relancer le titre déjà en cours l'arrêterait (essai) :
	 * il reprend du début, ou reprend s'il est en pause. @param string $idTitre
	 */
	public function lancerTitreSoundcloud($idTitre) {
		$commande = self::commandeSoundcloud($idTitre);
		$c = $this->enCoursSoundcloud();
		if ($c['numero'] === (string) $idTitre && $c['etat'] === self::ETAT_LECTURE) {
			$this->allerA(0);
		} elseif ($c['numero'] === (string) $idTitre && $c['etat'] === self::ETAT_PAUSE) {
			$this->lecture();
		} else {
			$this->jouerCommande($commande);
		}
	}

	/**
	 * Lance une playlist SoundCloud (essais). Sans titre connu, un titre d'appel la charge dans la file du lecteur, où son premier titre se lit ; il
	 * s'entend un court instant. @param string $idPlaylist numéro ; string $depart numéro du titre de départ, '' : le premier ; float $pause secondes entre deux lectures de la file
	 * @return string numéro du titre lancé, à garder pour s'en passer la fois suivante ; @throws Exception playlist non chargée (supprimée, privée ou vide)
	 */
	public function lancerPlaylistSoundcloud($idPlaylist, $depart = '', $pause = 0.3) {
		$depart = (string) $depart;
		$appel = self::commandeSoundcloud(self::SOUNDCLOUD_TITRE_APPEL, $idPlaylist);
		if ($depart !== '') {
			if ($this->enCoursSoundcloud()['numero'] === $depart) {
				// Le titre de départ est déjà en cours : le relancer l'arrêterait, le titre d'appel prend d'abord sa place
				$this->jouerCommande($appel);
				usleep(intval($pause * 2000000));
			}
			$this->jouerCommande(self::commandeSoundcloud($depart, $idPlaylist));
			return $depart;
		}
		$file = function () {
			$titres = self::normaliserMorceaux($this->getFileAttente(3));
			return array($titres['total'], array_column($titres['titres'], 'id'), array_column($titres['titres'], 'source'));
		};
		$avant = $file();
		$this->jouerCommande($appel);
		$inchangee = 0;
		for ($essai = 0; $essai < 20; $essai++) {
			usleep(intval($pause * 1000000));
			$apres = $file();
			if ($apres === $avant) {
				// File inchangée : cette playlist y était peut-être déjà ; admis quand le titre d'appel joue depuis 8 lectures (le temps qu'une autre se charge)
				$inchangee += $this->enCoursSoundcloud()['numero'] === self::SOUNDCLOUD_TITRE_APPEL ? 1 : 0;
			}
			if (($apres !== $avant || $inchangee >= 8) && count($apres[1]) > 0 && ($apres[2][0] === 22 || $apres[2][0] <= 0)) {
				$depart = self::numeroSoundcloud($apres[1][0]);
				$this->jouerCommande(self::commandeSoundcloud($depart, $idPlaylist));
				return $depart;
			}
		}
		throw new Exception('playlist SoundCloud non chargée par le lecteur');
	}

	/** Numéro public valable chez un service (eversoloRecherche::SERVICES) selon le genre (album : forme propre au service ; titre et playlist : chiffres ; playlist d'Apple Music, « pl.… ») */
	public static function numeroServiceValide($service, $genre, $numero) {
		if ($service === 'applemusic') {
			return $genre === 'playlist' && preg_match('/^pl\.[A-Za-z0-9-]{4,60}$/D', (string) $numero) === 1;
		}
		$formes = array('album' => eversoloRecherche::SERVICES[$service]['numero'] ?? '', 'titre' => '[1-9][0-9]{0,14}', 'playlist' => '[1-9][0-9]{0,14}');
		return !empty($formes[$genre]) && preg_match('/^' . $formes[$genre] . '$/D', (string) $numero) === 1;
	}

	/** Début des adresses d'un service, propre au compte, repris du dernier titre joué ; jamais journalisé ; @param array $connu dernier titre gardé (memoireStreaming) ; @return string ; @throws Exception aucun titre encore joué */
	private static function adresseCompte($service, array $connu) {
		if (preg_match('#^(https://[^/\s]+/' . preg_quote($service, '#') . ')/track/[A-Za-z0-9]+$#', $connu['adresse'] ?? '', $m) !== 1) {
			throw new Exception('Aucun titre ' . (eversoloRecherche::SERVICES[$service]['nom'] ?? (string) $service) . ' connu');
		}
		return $m[1];
	}

	/**
	 * Titre d'un service (Airable) d'après son numéro public, prêt pour ajouterStreamingPlaylist : le reste (qualité, format) vient du dernier titre joué dans ce service.
	 * @param array $connu dernier titre gardé (memoireStreaming) ; @return array ; @throws Exception numéro invalide, ou aucun titre encore joué
	 */
	public static function titreNumero($service, array $connu, $numero, $nom, $artiste) {
		if (!self::numeroServiceValide($service, 'titre', $numero)) {
			throw new Exception('Numéro de titre invalide');
		}
		return array('service' => $service, 'id' => (string) $numero, 'titre' => (string) $nom, 'artiste' => (string) $artiste, 'adresse' => self::adresseCompte($service, $connu) . '/track/' . $numero) + $connu;
	}

	/**
	 * Commande d'un service d'après un numéro public (Qobuz : relevé et essai ; Deezer : essai). Les adresses du lecteur commencent par la partie propre au compte, reprise du
	 * dernier titre joué dans ce service ; elles ne sont jamais journalisées. Un album ou une playlist ne se charge qu'avec un titre : celui de départ si son numéro est connu,
	 * sinon le dernier titre joué, qui s'entend un court instant.
	 * @param string $service clé de eversoloRecherche::SERVICES ; array $connu dernier titre gardé (memoireStreaming) ; string $genre album, titre ou playlist ; string $nom nom du
	 * titre, montré en attendant celui du lecteur ; string $idDepart numéro du titre de départ ; @return array chemin et paramètres ; @throws Exception numéro invalide, ou aucun titre encore joué
	 */
	public static function commandeNumero($service, array $connu, $genre, $numero, $nom = '', $idDepart = '') {
		$nomService = eversoloRecherche::SERVICES[$service]['nom'] ?? (string) $service;
		if (!self::numeroServiceValide($service, $genre, $numero) || ($idDepart !== '' && !self::numeroServiceValide($service, 'titre', $idDepart))) {
			throw new Exception('Numéro ' . $nomService . ' invalide');
		}
		$compte = self::adresseCompte($service, $connu);
		$titre = function ($id) use ($compte, $nom, $connu) { return array('id' => (string) $id, 'titre' => (string) $nom, 'artiste' => '', 'pochette' => '', 'adresse' => $compte . '/track/' . $id) + $connu; };
		if ($genre === 'titre') {
			return self::commandeRelecture($titre($numero));
		}
		list($chemin, $parametres) = self::commandeRelecture($idDepart !== '' ? $titre($idDepart) : $connu);
		return array($chemin, array('playlistUrl' => $compte . '/' . $genre . '/' . $numero) + $parametres + array('page' => 0, 'type' => 0, 'playMode' => -1, 'playlistId' => -1));
	}

	/**
	 * Lance un album, un titre ou une playlist d'un service par son numéro (commandeNumero). Une liste entre dans la file du lecteur, puis part du titre voulu.
	 * @param float $pause secondes entre deux lectures de la file ; array|null $depart titre d'où partir (titre, rang à partir de 0, id : son numéro chez le service, '' si inconnu, seul : la liste n'a que lui),
	 * null : le premier ; @return array titre, auteur, pochette donnés par le lecteur ('' si inconnus) ; @throws Exception liste non chargée
	 * Aussi une playlist publique d'Apple Music (essai : elle entre dans la file, mais le lecteur joue d'abord le titre de la demande, même étranger à elle).
	 */
	public function lancerNumero($service, array $connu, $genre, $numero, $nom = '', $pause = 0.3, $depart = null) {
		$idDepart = (string) ($depart['id'] ?? '');
		$apple = $service === 'applemusic';
		if ($apple && (!self::numeroServiceValide($service, $genre, $numero) || empty($connu['id']))) {
			throw new Exception('Numéro Apple Music invalide');
		}
		$commande = $apple ? self::commandeApple(array('idAlbum' => (string) $numero, 'idBiblio' => '') + $connu) : self::commandeNumero($service, $connu, $genre, $numero, $nom, $idDepart);
		$nomService = $apple ? 'Apple Music' : eversoloRecherche::SERVICES[$service]['nom'];
		$rien = array('titre' => '', 'auteur' => '', 'pochette' => '');
		$enCours = function ($id) use ($service) {
			$m = self::memoireStreaming($this->getEtat());
			return $m !== null && $m['service'] === $service && $m['id'] === (string) $id ? array('titre' => $m['titre'], 'auteur' => $m['artiste'], 'pochette' => $m['pochette']) : null;
		};
		if ($genre === 'titre') {
			$this->jouerCommande($commande);
			for ($essai = 0; $essai < 8; $essai++) {
				usleep(intval($pause * 1000000));
				$titre = $enCours($numero);
				if ($titre !== null) {
					return $titre;
				}
			}
			return $rien;
		}
		$lire = function () { return self::normaliserMorceaux($this->getFileAttente(3)); };
		$source = $apple ? self::SOURCE_APPLE : eversoloRecherche::SERVICES[$service]['source'];
		$idConnu = $idDepart !== '' ? $idDepart : (string) $connu['id'];
		$avant = $lire();
		$this->jouerCommande($commande);
		$precedente = null;
		$seul = 0;
		for ($essai = 0; $essai < 25; $essai++) {
			usleep(intval($pause * 1000000));
			$file = $lire();
			$stable = $file === $precedente;
			$precedente = $file;
			$premier = $file['titres'][0] ?? null;
			if ($premier === null || ($premier['source'] !== $source && $premier['source'] > 0)) {
				continue;
			}
			// La pochette d'un titre Qobuz porte le numéro de son album. Sinon : file changée et stable (hors titre envoyé seul), ou même liste déjà dans la file (attente de 10 lectures)
			$sur = $service === 'qobuz' && $genre === 'album' && strpos($premier['pochette'], '/' . $numero . '_') !== false;
			$seulConnu = $file['total'] === 1 && ($premier['piste'] === $idConnu || ($apple && $premier['titre'] === $connu['titre'])) && ($idDepart === '' || empty($depart['seul']));
			$dejaLa = $essai >= 9 && ($genre === 'playlist' || $idDepart !== '');
			// Un total qui change seul est la suite d'un grand album lancé juste avant (20 titres, puis 36 : essai), pas la liste demandée
			$change = $file['titres'] !== $avant['titres'];
			// Numéro inconnu du service : le lecteur ne garde que le titre envoyé avec la demande, 1,5 s après (essai) ; une liste valable est entière dès 0,8 s
			$seul = $seulConnu && !$sur ? $seul + 1 : 0;
			// Apple Music : temps de chargement pas mesuré, donc plus de patience
			if ($seul >= ($file !== $avant && !$apple ? 4 : 12)) {
				throw new Exception('numéro inconnu de ' . $nomService);
			}
			if ($sur || ($stable && !$seulConnu && ($change || $dejaLa))) {
				// Titre de départ envoyé par son numéro : il joue déjà
				if ($idDepart === '' || $enCours($idDepart) === null) {
					$rang = 0;
					$voulu = $premier;
					if ($depart !== null) {
						$titres = self::normaliserMorceaux($this->getFileAttente(300))['titres'];
						$rang = self::rangDansFile($titres, $depart['titre'], $depart['rang']);
						$voulu = $titres[$rang] ?? $premier;
					}
					$e = $this->getEtat();
					if (!isset($e['playingMusic']['id'], $e['state']) || intval($e['playingMusic']['id']) !== $voulu['id'] || intval($e['state']) !== self::ETAT_LECTURE) {
						$this->lirePisteFile($rang);
					}
				}
				return $genre === 'album' ? array('titre' => $premier['album'], 'auteur' => $premier['artiste'], 'pochette' => $premier['pochette']) : $rien;
			}
		}
		throw new Exception('liste ' . $nomService . ' non chargée par le lecteur');
	}

	/**
	 * Rang dans la file d'un titre cherché par son nom : même nom, sinon nom contenu dans l'autre (« (Remastered) »), au plus près du rang attendu ; à défaut ce rang.
	 * @param array $titres normaliserMorceaux ; string $nom ; int $rang rang attendu (0 : premier) ; @return int 0 si la file est plus courte
	 */
	public static function rangDansFile(array $titres, $nom, $rang) {
		$nom = eversoloRecherche::mots($nom);
		$choix = null;
		foreach ($titres as $i => $t) {
			$autre = eversoloRecherche::mots($t['titre']);
			$ecart = $autre === $nom ? 0 : ($autre !== '' && $nom !== '' && (strpos($autre . ' ', $nom . ' ') === 0 || strpos($nom . ' ', $autre . ' ') === 0) ? 1000 : -1);
			if ($ecart >= 0 && ($choix === null || $ecart + abs($i - $rang) < $choix[0])) {
				$choix = array($ecart + abs($i - $rang), $i);
			}
		}
		return $choix !== null ? $choix[1] : (isset($titres[$rang]) ? intval($rang) : 0);
	}

	/** Envoie au lecteur une commande de lecture construite par commandeRelecture */
	public function jouerCommande(array $commande) {
		return $this->requete($commande[0], $commande[1]);
	}

	/** Identifiant de station Radio-Browser (UUID) */
	public static function idStationValide($id) {
		return is_string($id) && preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/', $id) === 1;
	}

	/**
	 * Stations d'une réponse Internet Radio, sans l'adresse du flux (jamais gardée ni affichée).
	 * @return array liste de array(id, nom, pays, codePays, styles (liste), codec, debit, logo (https ou http), favori)
	 */
	public static function normaliserStations($donnees) {
		$liste = (is_array($donnees) && isset($donnees['data']) && is_array($donnees['data'])) ? $donnees['data'] : array();
		$stations = array();
		foreach ($liste as $s) {
			if (!is_array($s) || !isset($s['stationuuid']) || !self::idStationValide($s['stationuuid'])) {
				continue;
			}
			$nom = trim(self::texte(isset($s['name']) ? $s['name'] : ''));
			if ($nom === '') {
				continue;
			}
			$styles = array_values(array_filter(array_map('trim', explode(',', mb_strtolower(self::texte(isset($s['tags']) ? $s['tags'] : '')))), function ($t) { return $t !== ''; }));
			$logo = trim(self::texte(isset($s['favicon']) ? $s['favicon'] : ''));
			$codec = strtoupper(self::texte(isset($s['codec']) ? $s['codec'] : ''));
			$stations[] = array(
				'id' => $s['stationuuid'], 'nom' => mb_substr($nom, 0, 120),
				'pays' => self::texte(isset($s['country']) ? $s['country'] : ''), 'codePays' => strtoupper(self::texte(isset($s['countrycode']) ? $s['countrycode'] : '')),
				'styles' => array_slice($styles, 0, 12), 'codec' => $codec,
				'debit' => isset($s['bitrate']) ? intval($s['bitrate']) : 0,
				'logo' => preg_match('#^https?://[^\s"\'<>]+$#i', $logo) === 1 ? $logo : '',
				'favori' => !empty($s['favor']),
				// Flux HLS ou de format inconnu, qui peut bloquer getState (l'adresse du flux sert au test, puis est oubliée)
				'risque' => self::stationARisque($codec, $styles, self::texte(isset($s['url']) ? $s['url'] : '')),
			);
		}
		return $stations;
	}

	/**
	 * Station à risque : flux HLS (étiquette « hls »/« m3u8 », codec HLS ou adresse en .m3u8).
	 * Sur le DMP-A10 (v1.6.15), France Info (HLS) bloque getState (statut 405) jusqu'à un autre flux ou un redémarrage.
	 * Un codec seulement inconnu ne suffit pas : FIP (« UNKNOWN », sans étiquette HLS) se lit sans souci.
	 */
	public static function stationARisque($codec, array $styles, $url = '') {
		if (strpos(strtoupper((string) $codec), 'HLS') !== false) {
			return true;
		}
		foreach ($styles as $tag) {
			if (preg_match('/(^|\W)(hls|m3u8)($|\W)/i', (string) $tag) === 1) {
				return true;
			}
		}
		return preg_match('/\.m3u8($|[?#])/i', (string) $url) === 1;
	}

	/** Vrai si la station porte le style (tag exact ou mot du tag : « smooth jazz » compte pour « jazz ») */
	public static function stationDeStyle(array $station, $style) {
		$style = mb_strtolower(trim((string) $style));
		foreach ($station['styles'] as $tag) {
			if ($tag === $style || preg_match('/(^|[\s\-\/+&])' . preg_quote($style, '/') . '($|[\s\-\/+&])/u', $tag) === 1) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Pays d'Internet Radio (réponse getRBStations type 7) : code => array(nom en français si possible, nombre de stations)
	 */
	public static function normaliserPaysRadio($donnees) {
		$liste = (is_array($donnees) && isset($donnees['data']) && is_array($donnees['data'])) ? $donnees['data'] : array();
		$pays = array();
		foreach ($liste as $p) {
			$code = strtoupper(trim(self::texte(is_array($p) && isset($p['name']) ? $p['name'] : '')));
			if (preg_match('/^[A-Z]{2}$/', $code) !== 1) {
				continue;
			}
			$nom = trim(self::texte(isset($p['label']) ? $p['label'] : ''));
			if (class_exists('Locale')) {
				$francais = Locale::getDisplayRegion('-' . $code, 'fr');
				if (is_string($francais) && $francais !== '' && $francais !== $code) {
					$nom = $francais;
				}
			}
			$pays[$code] = array('nom' => $nom !== '' ? $nom : $code, 'nombre' => isset($p['stationcount']) ? intval($p['stationcount']) : 0);
		}
		return $pays;
	}

	/** Applications installées sur le lecteur (le chemin change selon le firmware) */
	public function getApplications() {
		try {
			return $this->requete('/ZidooControlCenter/Apps/getApps');
		} catch (Exception $e) {
			return $this->requete('/ControlCenter/Apps/getApps');
		}
	}

	/*     * *************************Actions************************* */

	/** Bascule lecture / pause sur le lecteur. @return array réponse du lecteur */
	public function lecturePause() {
		return $this->requete('/ZidooMusicControl/v2/playOrPause');
	}

	/**
	 * Touches de télécommande documentées par Eversolo
	 * (Eversolo_DMP-A6_TCP_en_v1.0.pdf, commande sendkey sur le port 9529).
	 */
	const TOUCHES = array(
		'Key.MediaPlay', 'Key.MediaPause', 'Key.MediaPlay.Pause', 'Key.MediaNext', 'Key.MediaPrev',
		'Key.VolumeUp', 'Key.VolumeDown', 'Key.Mute', 'Key.Repeat', 'Key.Info',
		'Key.Poweroff', 'Key.Reboot', 'Key.Screen.ON', 'Key.Screen.OFF', 'Key.Screen.Display',
		// Touches Retour et Accueil des lecteurs Zidoo, base des Eversolo (Accueil : menu des icônes du lecteur)
		'Key.Back', 'Key.Home',
	);

	/** Envoie une touche de télécommande (liste fermée, voir TOUCHES) */
	public function envoyerTouche($touche) {
		if (!in_array($touche, self::TOUCHES, true)) {
			throw new Exception('Touche non autorisée : ' . $touche);
		}
		return $this->requete('/ZidooControlCenter/RemoteControl/sendkey', array('key' => $touche));
	}

	/** Lance la lecture (touche officielle Key.MediaPlay) ; retourne la réponse du lecteur */
	public function lecture() {
		return $this->envoyerTouche('Key.MediaPlay');
	}

	/** Met en pause (touche officielle Key.MediaPause) ; retourne la réponse du lecteur */
	public function pause() {
		return $this->envoyerTouche('Key.MediaPause');
	}

	/** Passe au morceau suivant de la file ; retourne la réponse du lecteur */
	public function suivant() {
		return $this->requete('/ZidooMusicControl/v2/playNext');
	}

	/** Revient au morceau précédent de la file ; retourne la réponse du lecteur */
	public function precedent() {
		return $this->requete('/ZidooMusicControl/v2/playLast');
	}

	/** @param int $volume volume dans l'échelle du lecteur (0 à maxVolume) */
	public function setVolume($volume) {
		return $this->requete('/ZidooMusicControl/v2/setDevicesVolume', array('volume' => max(0, intval($volume))));
	}

	/**
	 * Nombre de pas du lecteur pour un appui sur + ou −.
	 * @param string $unite 'db' ou 'pourcent' ; $pasVoulu : dB (0,5 à 5) ou % (1 à 5)
	 * @param float $pasDb dB par pas du lecteur (0 si inconnu : 0,5 dB, valeur du DMP-A10) ; $volumeMax : pas du lecteur pour 100 %
	 * @return int au moins 1
	 */
	public static function pasVolumeBrut($unite, $pasVoulu, $pasDb, $volumeMax) {
		if ($unite == 'db') {
			$pasDb = ($pasDb > 0) ? $pasDb : 0.5;
			return max(1, intval(round(floatval($pasVoulu) / $pasDb)));
		}
		$volumeMax = ($volumeMax > 0) ? $volumeMax : 100;
		return max(1, intval(round(floatval($pasVoulu) * $volumeMax / 100)));
	}

	/** Coupe (true) ou rétablit (false) le son ; retourne la réponse du lecteur */
	public function setMuet($muet) {
		return $this->requete('/ZidooMusicControl/v2/setMuteVolume', array('isMute' => $muet ? 1 : 0));
	}

	/** Se place à une position du morceau en cours, en secondes */
	public function allerA($secondes) {
		return $this->requete('/ZidooMusicControl/v2/seekTo', array('time' => max(0, intval($secondes)) * 1000));
	}

	/** Allume ou éteint l'écran du lecteur (touches documentées par Eversolo) */
	public function setEcran($allume) {
		return $this->envoyerTouche($allume ? 'Key.Screen.ON' : 'Key.Screen.OFF');
	}

	/** Tout éteint quand l'écran seul l'est déjà : Key.Screen.ON puis Key.Screen.OFF (sinon la molette reste allumée) */
	public function eteindreTout() {
		$this->setEcran(true);
		usleep(800000);
		return $this->setEcran(false);
	}

	/**
	 * Bascule l'écran du lecteur vers les VU-mètres (0) ou le spectre (1) ; appelé pendant une
	 * visualisation, quelle qu'elle soit, il revient à la pochette.
	 */
	public function afficherVisualisation($spectre) {
		return $this->requete('/ZidooMusicControl/v2/changVUDisplay', array('openType' => $spectre ? 1 : 0));
	}

	/** Attente maximale de l'annonce d'un changement d'écran après un appui (le lecteur l'annonce en retard) */
	const ATTENTE_ECRAN_MS = 3000;
	/** Intervalle des relectures de getState pendant cette attente */
	const RELECTURE_ECRAN_MS = 250;
	/** Pause après un appui dont l'effet n'est pas visible dans getState (menu vers pochette) */
	const PAUSE_ECRAN_MS = 900;

	/**
	 * Amène l'écran du lecteur sur la pochette, les VU-mètres ou le spectre.
	 *
	 * changVUDisplay est le bouton VU de la télécommande : chaque appui avance d'un cran dans le cycle
	 * menu (icônes du lecteur) → pochette → visualisation avec infos → visualisation seule (zoom) → menu.
	 * openType choisit la visualisation (0 VU-mètres, 1 spectre) à l'entrée dans le cycle. getState ne dit
	 * que « visualisation ou non » (isVuMode, annoncé avec retard) : après chaque appui on relit l'état
	 * jusqu'à voir le changement attendu, et on ne compte jamais plus d'appuis que le cycle n'en demande.
	 *
	 * @param string $cible 'pochette', 'vu' ou 'spectre'
	 * Hors visualisation, isVuMode ne distingue pas le menu de la pochette. Indice : everSoloPlayInfo.isOpenApp,
	 * relevé à chaque fois que Jeedom sait le lecteur sur la pochette ($appliPochette). S'il diffère, le
	 * lecteur est sur le menu ou une autre appli. Sans cet indice on suppose la pochette ; vers une
	 * visualisation, un premier appui sans effet visible révèle de toute façon le menu.
	 *
	 * @param string $visuActuelle visualisation à l'écran d'après Jeedom ('vu', 'spectre' ou '' si inconnue)
	 * @param bool|null $appliPochette isOpenApp relevé sur la pochette (null si jamais relevé)
	 * @param callable|null $journal fonction(string) qui reçoit le détail de chaque étape
	 * @param bool $surAccueil true si Jeedom a lui-même affiché l'accueil (menu) juste avant
	 * @param callable|null $annule fonction() qui renvoie true si une demande plus récente remplace celle-ci :
	 *                              on s'arrête alors avant l'appui suivant
	 * @param bool|null $plein visualisation voulue en plein écran (true), avec infos (false) ou peu importe (null) ;
	 *                         seulement quand la position est connue (vuDisplayMode/spDisplayMode)
	 * @return array mode ('pochette', 'vu', 'spectre', ou 'accueil' si interrompu sur le menu), appuis (int), brut,
	 *               appliPochette (isOpenApp sur la pochette si le lecteur y est sûrement, sinon null),
	 *               annule (true si interrompu)
	 */
	public function allerEcran($cible, $visuActuelle = '', $appliPochette = null, $journal = null, $surAccueil = false, $annule = null, $plein = null) {
		$famille = $visuActuelle;
		$ecran = null;
		$appuis = 0;
		$surMenu = false;
		try {
			$ecran = $this->lireEcran();
			if ($ecran['position'] !== null) {
				return $this->parcourirPositions($cible, $journal, $annule, $ecran, $appuis, $plein);
			}
			return $this->parcourirEcran($cible, $visuActuelle, $appliPochette, $journal, $surAccueil, $annule, $famille, $ecran, $appuis, $surMenu);
		} catch (eversoloEcranAnnule $e) {
			// Interrompu : on dit ce qu'on sait de l'écran (position exacte, ou visualisation en cours ou non)
			if (is_callable($journal)) {
				call_user_func($journal, 'interrompu par une demande plus récente après ' . $appuis . ' appui(s)');
			}
			if (is_array($ecran) && $ecran['position'] !== null) {
				return array('mode' => self::modeDePosition($ecran), 'appuis' => $appuis, 'brut' => $ecran['brut'], 'appliPochette' => null, 'annule' => true);
			}
			$visu = is_array($ecran) && $ecran['visu'];
			return array('mode' => $visu ? ($famille != '' ? $famille : 'vu') : ($surMenu ? 'accueil' : 'pochette'), 'appuis' => $appuis, 'brut' => is_array($ecran) ? $ecran['brut'] : '', 'appliPochette' => null, 'annule' => true);
		}
	}

	/**
	 * Corps de allerEcran pour les lecteurs sans vuDisplayMode/spDisplayMode (isVuMode seul) ;
	 * $famille (visualisation entrée), $ecran (dernier état lu, déjà lu au départ), $appuis et $surMenu
	 * (sortie de visualisation : menu affiché) sont tenus à jour par référence pour le cas d'une interruption.
	 */
	private function parcourirEcran($cible, $visuActuelle, $appliPochette, $journal, $surAccueil, $annule, &$famille, &$ecran, &$appuis, &$surMenu) {
		$spectre = ($cible == 'spectre');
		$noter = function ($texte) use ($journal) {
			if (is_callable($journal)) {
				call_user_func($journal, $texte);
			}
		};
		$noter('départ (sans vuDisplayMode/spDisplayMode) : ' . $ecran['brut']);
		// Un appui, puis attente de l'état voulu ($visu : true, false, ou null pour une simple pause)
		$appuyer = function ($visu) use (&$appuis, &$ecran, &$famille, &$surMenu, $spectre, $cible, $noter, $annule) {
			if (is_callable($annule) && call_user_func($annule)) {
				throw new eversoloEcranAnnule();
			}
			$avant = $ecran['visu'];
			$this->afficherVisualisation($spectre);
			$appuis++;
			$ecran = ($visu === null) ? $this->attendreEcran(null, self::PAUSE_ECRAN_MS) : $this->attendreEcran($visu, self::ATTENTE_ECRAN_MS);
			if (!$avant && $ecran['visu']) {
				$famille = $cible;
			}
			// Visualisation quittée : le cycle passe par le menu ; tout autre appui le quitte
			$surMenu = ($avant && !$ecran['visu']);
			$noter('appui ' . $appuis . ' : ' . $ecran['brut']);
		};

		$surePochette = false;
		if ($ecran['visu']) {
			if ($cible != 'pochette' && $visuActuelle == $cible) {
				return array('mode' => $cible, 'appuis' => 0, 'brut' => $ecran['brut'], 'appliPochette' => null);
			}
			// Sortie de la visualisation : avec infos → zoom → menu (deux appuis au plus), puis menu → pochette
			$appuyer(false);
			if ($ecran['visu']) {
				$appuyer(false);
			}
			if ($ecran['visu']) {
				return array('mode' => $visuActuelle != '' ? $visuActuelle : 'vu', 'appuis' => $appuis, 'brut' => $ecran['brut'], 'appliPochette' => null);
			}
			$appuyer(null);
			$surePochette = true;
		} elseif ($surAccueil || ($appliPochette !== null && $ecran['appli'] !== null && $ecran['appli'] !== $appliPochette)) {
			// Pas la pochette (accueil affiché par Jeedom, ou isOpenApp différent) : un appui y ramène
			$noter($surAccueil ? 'accueil affiché par Jeedom' : 'isOpenApp différent de la pochette : menu ou autre appli');
			$appuyer(null);
			$surePochette = true;
		}
		if ($cible == 'pochette') {
			return array('mode' => 'pochette', 'appuis' => $appuis, 'brut' => $ecran['brut'], 'appliPochette' => $surePochette ? $ecran['appli'] : null);
		}
		// Pochette → visualisation ; si rien ne vient, le lecteur était sur le menu ou une autre appli :
		// ce premier appui l'a ramené à la pochette, le second ouvre la visualisation
		$avant = $ecran;
		$appuyer(true);
		if (!$ecran['visu']) {
			// Le lecteur est maintenant sûrement sur la pochette : on relève son isOpenApp
			$appliVue = $ecran['appli'];
			$appuyer(true);
			return array('mode' => $ecran['visu'] ? $cible : 'pochette', 'appuis' => $appuis, 'brut' => $ecran['brut'], 'appliPochette' => $appliVue);
		}
		// Une visualisation dès le premier appui : on était sur la pochette
		return array('mode' => $cible, 'appuis' => $appuis, 'brut' => $ecran['brut'], 'appliPochette' => $avant['appli']);
	}

	/** Position suivante dans le cycle du bouton VU (une appli plein écran, vue comme la pochette, y revient aussi) */
	const CYCLE_ECRAN = array('menu' => 'pochette', 'pochette' => 'infos', 'infos' => 'zoom', 'zoom' => 'menu');
	/** Appuis au plus pour un changement d'écran (le plus long : visualisation de l'autre famille, 4 appuis, plus un Retour sans effet) */
	const APPUIS_MAX_ECRAN = 7;

	/**
	 * Mode d'écran de Jeedom pour une lecture de lireEcran avec position.
	 * @return string 'accueil' (menu), 'pochette', 'vu' ou 'spectre'
	 */
	public static function modeDePosition($ecran) {
		if ($ecran['position'] == 'menu') {
			return 'accueil';
		}
		return ($ecran['position'] == 'pochette') ? 'pochette' : $ecran['famille'];
	}

	/**
	 * Corps de allerEcran quand getState donne vuDisplayMode/spDisplayMode (écran exact, relevés
	 * sur DMP-A10 v1.6.15) : on sait où l'on est dans le cycle, chaque appui attend la position suivante.
	 * Une pochette qui ne bouge pas après un appui était une appli plein écran (même relevé 0/0) : l'appui
	 * l'a ramenée à la pochette. Deux appuis de suite sans effet : on s'arrête (écran éteint…).
	 * $ecran (dernier état lu) et $appuis sont tenus à jour par référence pour le cas d'une interruption.
	 * $plein : true = visualisation en plein écran (zoom), false = avec infos, null = l'une ou l'autre.
	 */
	private function parcourirPositions($cible, $journal, $annule, &$ecran, &$appuis, $plein = null) {
		$noter = function ($texte) use ($journal) {
			if (is_callable($journal)) {
				call_user_func($journal, $texte);
			}
		};
		$noter('départ : ' . $ecran['brut']);
		$visu = ($cible == 'vu' || $cible == 'spectre');
		$sansEffet = 0;
		$retourEssaye = false;
		while (true) {
			$position = $ecran['position'];
			// Visualisation : la bonne famille, et le plein écran demandé s'il l'est (zoom → infos fait le tour du cycle)
			$positionsVisu = ($plein === null) ? array('infos', 'zoom') : array($plein ? 'zoom' : 'infos');
			$arrive = $visu ? (in_array($position, $positionsVisu, true) && $ecran['famille'] == $cible) : ($position == 'pochette');
			if ($arrive || $appuis >= self::APPUIS_MAX_ECRAN || $sansEffet >= 2) {
				break;
			}
			if (is_callable($annule) && call_user_func($annule)) {
				throw new eversoloEcranAnnule();
			}
			// Plein écran à quitter : Retour mène droit à la pochette (relevé, DMP-A10 v1.6.15), sans passer par le menu.
			// Essayé une fois ; sans effet, le cycle du bouton VU reprend
			if ($position == 'zoom' && !$retourEssaye) {
				$retourEssaye = true;
				$this->envoyerTouche('Key.Back');
				$appuis++;
				$ecran = $this->attendrePosition('pochette', self::ATTENTE_ECRAN_MS);
				$noter('appui ' . $appuis . ' (Retour, zoom → pochette attendu) : ' . $ecran['brut']);
				continue;
			}
			$attendue = self::CYCLE_ECRAN[$position];
			$this->afficherVisualisation($cible == 'spectre');
			$appuis++;
			$ecran = $this->attendrePosition($attendue, self::ATTENTE_ECRAN_MS);
			$sansEffet = ($ecran['position'] == $position) ? $sansEffet + 1 : 0;
			$noter('appui ' . $appuis . ' (' . $position . ' → ' . $attendue . ' attendu) : ' . $ecran['brut']);
		}
		return array('mode' => self::modeDePosition($ecran), 'appuis' => $appuis, 'brut' => $ecran['brut'], 'appliPochette' => null, 'zoom' => $ecran['position'] == 'zoom');
	}

	/**
	 * Relit l'écran jusqu'à la position voulue ou la fin de l'attente.
	 * @param string $position menu, pochette, infos ou zoom ; @param int $attenteMs attente maximale
	 * @return array comme lireEcran
	 */
	private function attendrePosition($position, $attenteMs) {
		$fin = microtime(true) + $attenteMs / 1000;
		do {
			usleep(self::RELECTURE_ECRAN_MS * 1000);
			try {
				$ecran = $this->lireEcran();
			} catch (Exception $e) {
				continue;
			}
			if ($ecran['position'] === $position) {
				return $ecran;
			}
		} while (microtime(true) < $fin);
		return isset($ecran) ? $ecran : $this->lireEcran();
	}

	/**
	 * Affiche l'accueil du lecteur (menu des icônes : catégories et réglages) par la touche Accueil.
	 * @return array comme lireEcran, lu après la touche
	 */
	public function allerAccueil() {
		$this->envoyerTouche('Key.Home');
		$ecran = $this->lireEcran();
		return ($ecran['position'] !== null) ? $this->attendrePosition('menu', self::ATTENTE_ECRAN_MS) : $this->attendreEcran(false, self::ATTENTE_ECRAN_MS);
	}

	/**
	 * Indicateurs d'écran de getState.
	 * @return array visu (bool : visualisation à l'écran), appli (isOpenApp, null si absent),
	 *               position (menu, pochette, infos ou zoom ; null sans vuDisplayMode/spDisplayMode),
	 *               famille ('vu', 'spectre' ou '' hors visualisation), brut (texte des champs, pour le journal)
	 */
	public function lireEcran() {
		$brut = $this->getEtat();
		$etat = $this->normaliserEtat($brut);
		$info = (isset($brut['everSoloPlayInfo']) && is_array($brut['everSoloPlayInfo'])) ? $brut['everSoloPlayInfo'] : array();
		return array(
			'position' => $etat['positionEcran'],
			'famille' => in_array($etat['modeEcran'], array('vu', 'spectre'), true) ? $etat['modeEcran'] : '',
			'visu' => in_array($etat['modeEcran'], array('visu', 'vu', 'spectre'), true),
			'appli' => array_key_exists('isOpenApp', $info) ? (bool) $info['isOpenApp'] : null,
			'brut' => $etat['ecranBrut'],
		);
	}

	/**
	 * Relit l'écran jusqu'à ce que la visualisation soit ($visu) affichée ou non, ou que l'attente soit écoulée.
	 * @param bool|null $visu état attendu ; null : attendre $attenteMs puis lire une fois
	 * @return array comme lireEcran
	 */
	private function attendreEcran($visu, $attenteMs) {
		$fin = microtime(true) + $attenteMs / 1000;
		if ($visu === null) {
			usleep($attenteMs * 1000);
			return $this->lireEcran();
		}
		do {
			usleep(self::RELECTURE_ECRAN_MS * 1000);
			try {
				$ecran = $this->lireEcran();
			} catch (Exception $e) {
				continue;
			}
			if ($ecran['visu'] === $visu) {
				return $ecran;
			}
		} while (microtime(true) < $fin);
		return isset($ecran) ? $ecran : $this->lireEcran();
	}

	/** Choisit le mode de lecture (clé de MODES_LECTURE) */
	public function setModeLecture($mode) {
		$mode = intval($mode);
		if (!isset(self::MODES_LECTURE[$mode])) {
			throw new Exception('Mode de lecture inconnu : ' . $mode);
		}
		return $this->requete('/ZidooMusicControl/v2/setLoopMode', array('loop' => $mode));
	}

	/** Choisit le style des VU-mètres (index de getStylesVu) */
	public function setStyleVu($index) {
		return $this->requete('/SystemSettings/displaySettings/setVUMode', array('index' => max(0, intval($index))));
	}

	/** Choisit le style du spectre (index de getStylesSpectre) */
	public function setStyleSpectre($index) {
		return $this->requete('/SystemSettings/displaySettings/setSpPlayModeList', array('index' => max(0, intval($index))));
	}

	/** Ouvre un service de streaming (application) sur l'écran du lecteur */
	public function ouvrirService($paquet) {
		if (!self::paquetValide($paquet)) {
			throw new Exception('Service invalide : ' . $paquet);
		}
		try {
			return $this->requete('/ZidooControlCenter/Apps/openApp', array('packageName' => $paquet));
		} catch (Exception $e) {
			return $this->requete('/ControlCenter/Apps/openApp', array('packageName' => $paquet));
		}
	}

	/** Nom d'application Android (com.qobuz.music) : lettres, chiffres, points et soulignés */
	public static function paquetValide($paquet) {
		return is_string($paquet) && preg_match('/^[A-Za-z][A-Za-z0-9_]*(\.[A-Za-z0-9_]+)+$/', $paquet) === 1 && strlen($paquet) <= 150;
	}

	/** Icône d'une application, servie par le lecteur (getAppIcon, vérifié sur DMP-A10) : array(type, donnees) */
	public function lireIconeAppli($paquet) {
		if (!self::paquetValide($paquet)) {
			throw new Exception('Service invalide : ' . $paquet);
		}
		return $this->lireImage($this->getUrlBase() . '/ZidooControlCenter/Apps/getAppIcon?' . http_build_query(array('packageName' => $paquet)));
	}

	/** Met le lecteur hors tension (option « Hors-tension » du menu d'alimentation, même appel que la télécommande officielle) */
	public function eteindre() {
		try {
			return $this->requete('/ZidooMusicControl/v2/setPowerOption', array('tag' => 'poweroff'));
		} catch (Exception $e) {
			// Repli sur la touche documentée si l'appel n'existe pas sur ce modèle
			return $this->envoyerTouche('Key.Poweroff');
		}
	}

	/**
	 * Tag de la mise en veille dans le menu d'alimentation (getPowerOption), '' si le lecteur n'en propose pas.
	 * Le DMP-A10 v1.6.15 ne propose que poweroff, reboot, timeshutdown et screen (relevé).
	 */
	public static function tagVeille(array $donnees) {
		$liste = isset($donnees['data']) && is_array($donnees['data']) ? $donnees['data'] : array();
		foreach ($liste as $option) {
			$tag = (is_array($option) && isset($option['tag'])) ? (string) $option['tag'] : '';
			if (preg_match('/^[A-Za-z_]+$/', $tag) && preg_match('/standby|sleep|suspend/i', $tag)) {
				return $tag;
			}
		}
		return '';
	}

	/** Met le lecteur en veille avec le tag annoncé par getPowerOption (voir tagVeille) */
	public function mettreEnVeille($tag) {
		if (!preg_match('/^[A-Za-z_]+$/', (string) $tag) || !preg_match('/standby|sleep|suspend/i', (string) $tag)) {
			throw new Exception('Mise en veille non proposée par ce lecteur');
		}
		return $this->requete('/ZidooMusicControl/v2/setPowerOption', array('tag' => $tag));
	}

	/** Luminosité de l'écran en % (le lecteur compte de 0 à 115), null si l'appel ne répond pas comme attendu */
	public function getLuminositeEcran() {
		$r = $this->requete('/SystemSettings/displaySettings/getScreenBrightness');
		return (is_array($r) && isset($r['currentValue']) && is_numeric($r['currentValue'])) ? (int) round(max(0, min(115, $r['currentValue'])) * 100 / 115) : null;
	}

	/**
	 * Requête dont la réponse peut être du texte brut (paroles LRC de getLyric).
	 * @return string texte reçu ; '' si le lecteur répond un statut d'erreur en JSON (805 : pas de paroles)
	 * @throws Exception lecteur injoignable ou erreur HTTP
	 */
	private function requeteTexte($chemin, $parametres = array()) {
		$ch = $this->preparerRequete($chemin, $parametres);
		$reponse = curl_exec($ch);
		$erreur = curl_error($ch);
		$codeHttp = curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);
		if ($reponse === false || ($reponse === '' && $codeHttp == 0)) {
			throw new Exception('Lecteur injoignable (' . $this->hote . ') : ' . $erreur);
		}
		if ($codeHttp < 200 || $codeHttp >= 300) {
			throw new Exception('Réponse HTTP ' . $codeHttp . ' du lecteur pour ' . $chemin);
		}
		$json = json_decode($reponse, true);
		if (is_array($json)) {
			return (isset($json['status']) && intval($json['status']) != 200) ? '' : (isset($json['lyric']) ? (string) $json['lyric'] : '');
		}
		return (string) $reponse;
	}

	/**
	 * Paroles du titre en cours fournies par le lecteur (getLyric, relevé, firmware v1.6.40).
	 * @param int $id identifiant du titre (playingMusic.id) ; $type playingMusic.type ; $dureeMs durée en ms
	 * @return string texte LRC (« [mm:ss.xx] ligne »), '' si le titre n'a pas de paroles
	 */
	public function lireParoles($id, $type, $dureeMs) {
		return $this->requeteTexte('/ZidooMusicControl/v2/getLyric', array('id' => intval($id), 'type' => intval($type), 'duration' => max(0, intval($dureeMs)), 'number' => 0));
	}

	/**
	 * Cherche des paroles par le service d'Eversolo (searchSongLyrics).
	 * @return array candidats [index, chanteur, titre, duree (s)]
	 */
	public function chercherParoles($id, $titre, $artiste) {
		$r = $this->requete('/ZidooMusicControl/v2/searchSongLyrics', array('audioId' => intval($id), 'audioTitle' => (string) $titre, 'audioArtist' => (string) $artiste));
		$candidats = array();
		foreach (isset($r['lyricsResult']) && is_array($r['lyricsResult']) ? $r['lyricsResult'] : array() as $i => $c) {
			if (is_array($c)) {
				$candidats[] = array('index' => intval($i), 'chanteur' => isset($c['singer']) ? (string) $c['singer'] : '', 'titre' => isset($c['song']) ? (string) $c['song'] : '',
					'duree' => isset($c['duration']) ? intval(round(intval($c['duration']) / 1000)) : 0);
			}
		}
		return $candidats;
	}

	/** Texte LRC d'un candidat de la dernière recherche (getSearchLyricByIndex) ; '' si vide */
	public function parolesCandidat($index) {
		return $this->requeteTexte('/ZidooMusicControl/v2/getSearchLyricByIndex', array('index' => max(0, intval($index))));
	}

	/** Enregistre sur le lecteur les paroles d'un candidat pour ce titre (saveSongLyrics) ; écriture, appelée seulement en mode modification */
	public function enregistrerParoles($index, $id) {
		return $this->requete('/ZidooMusicControl/v2/saveSongLyrics', array('selectIndex' => max(0, intval($index)), 'audioId' => intval($id)));
	}

	/**
	 * Découpe un texte LRC en lignes horodatées, triées ; les balises d'en-tête ([ar:], [ti:]…) sont ignorées.
	 * @param string $texte LRC ; @return array liste de [ms, texte]
	 */
	public static function analyserLrc($texte) {
		$lignes = array();
		foreach (preg_split('/\r\n|\r|\n/', (string) $texte) as $ligne) {
			if (preg_match_all('/\[(\d{1,3}):(\d{2})(?:[.:](\d{1,3}))?\]/', $ligne, $m, PREG_SET_ORDER) === 0) {
				continue;
			}
			$mots = trim(preg_replace('/\s{2,}/', ' ', preg_replace('/<\d{1,3}:\d{2}(?:[.:]\d{1,3})?>|\[[^\]]*\]/', '', $ligne)));
			foreach ($m as $t) {
				$fraction = isset($t[3]) ? $t[3] : '';
				$ms = (intval($t[1]) * 60 + intval($t[2])) * 1000 + ($fraction === '' ? 0 : intval(str_pad(substr($fraction, 0, 3), 3, '0')));
				$lignes[] = array($ms, $mots);
			}
		}
		usort($lignes, function ($a, $b) { return $a[0] - $b[0]; });
		return $lignes;
	}

	/** Services connus par type de source du lecteur (sourceType) */
	const SOURCES_MORCEAU = array(10 => 'Qobuz', 31 => 'Apple Music', 11 => 'Amazon Music', 30 => 'Podcast', 22 => 'SoundCloud', 35 => 'Spreaker', 37 => 'Hotmix', 16 => 'Radio Paradise', 40 => 'BBC Radio', 0 => 'Bibliothèque');

	/** Nom d'un service d'après le type de source du lecteur ; un service inconnu (nouveau) reçoit un nom générique stable, pour apparaître quand même dans les filtres */
	public static function nomSource($source) {
		$nom = self::nomSourceConnue($source);
		return $nom === '' && intval($source) > 0 ? 'Service ' . intval($source) : $nom;
	}

	/** Nom d'un service connu du plugin ou appris d'après son numéro de source ; @param int $source numéro ; @return string '' si inconnu */
	public static function nomSourceConnue($source) {
		$source = intval($source);
		if (isset(self::SOURCES_MORCEAU[$source])) {
			return self::SOURCES_MORCEAU[$source];
		}
		$appris = self::sourcesApprises();
		return isset($appris[$source]) ? $appris[$source] : '';
	}

	/**
	 * Numéros de source (fromType) et noms des services de la liste du lecteur (getSearchMusicPlatformList), sauf ceux déjà connus.
	 * @return array numéro de source => nom (40 caractères au plus)
	 */
	public static function sourcesDesPlateformes($tous) {
		$sortie = array();
		foreach (is_array($tous) && isset($tous['data']) && is_array($tous['data']) ? $tous['data'] : array() as $p) {
			if (!is_array($p) || !isset($p['fromType']) || !is_numeric($p['fromType']) || !isset($p['title'])) {
				continue;
			}
			$n = intval($p['fromType']);
			$nom = trim(preg_replace('/[^\p{L}\p{N} .+&\'-]/u', '', strip_tags((string) $p['title'])));
			if ($n > 0 && $nom !== '' && !isset(self::SOURCES_MORCEAU[$n])) {
				$sortie[$n] = function_exists('mb_substr') ? mb_substr($nom, 0, 40) : substr($nom, 0, 40);
			}
		}
		return $sortie;
	}

	/** Services appris par le plugin (numéro de source => nom), communs à tous les lecteurs ; gardés en mémoire, $relire force la relecture */
	public static function sourcesApprises($relire = false) {
		static $cache = null;
		if ($cache === null || $relire) {
			$v = class_exists('config') ? config::byKey('sourcesApprises', 'eversolo', array()) : array();
			$v = is_string($v) ? json_decode($v, true) : $v;
			$cache = array();
			foreach (is_array($v) ? $v : array() as $n => $nom) {
				if (is_numeric($n) && is_string($nom) && $nom !== '') {
					$cache[intval($n)] = $nom;
				}
			}
		}
		return $cache;
	}

	/**
	 * Nom de service à retenir pour un numéro de source inconnu, d'après l'origine affichée sur la tuile.
	 * @return string nom nettoyé (40 caractères au plus) ; '' si rien à apprendre (source connue, origine non streaming)
	 */
	public static function sourceAApprendre($source, $origine) {
		$source = intval($source);
		$origine = trim(preg_replace('/[^\p{L}\p{N} .+&\'-]/u', '', strip_tags((string) $origine)));
		if ($source <= 0 || isset(self::SOURCES_MORCEAU[$source]) || $origine === '' || in_array($origine, array('Flux externe', 'Bluetooth', 'DLNA', 'Internet Radio', 'Bibliothèque', 'Podcast'), true)) {
			return '';
		}
		return function_exists('mb_substr') ? mb_substr($origine, 0, 40) : substr($origine, 0, 40);
	}

	/**
	 * Titres d'une liste du lecteur (récemment écoutés, file précédente, favoris), sans adresse de flux :
	 * url et uri (adresses Qobuz signées) ne sont jamais repris. La pochette n'est gardée que si c'est une adresse https.
	 * @param array $reponse réponse {array[], total} ; @return array total, titres[id, titre, artiste, album, duree (s), pochette, source, service, piste]
	 */
	public static function normaliserMorceaux($reponse) {
		$titres = array();
		foreach (is_array($reponse) && isset($reponse['array']) && is_array($reponse['array']) ? $reponse['array'] : array() as $m) {
			if (!is_array($m) || !isset($m['id'])) {
				continue;
			}
			// Un fichier de la bibliothèque (NAS, disque) n'a pas de sourceType mais un databaseId : rangé sous « Bibliothèque »
			$source = isset($m['sourceType']) ? intval($m['sourceType']) : (isset($m['databaseId']) || isset($m['folderId']) ? 0 : -1);
			$pochette = isset($m['albumArt']) && preg_match('#^https://[^\s"<>]+$#', (string) $m['albumArt']) ? (string) $m['albumArt'] : '';
			$titres[] = array('id' => intval($m['id']), 'titre' => isset($m['title']) ? (string) $m['title'] : '', 'artiste' => isset($m['artist']) ? (string) $m['artist'] : '',
				'album' => isset($m['album']) ? (string) $m['album'] : '', 'duree' => isset($m['duration']) ? intval(round(intval($m['duration']) / 1000)) : 0,
				'pochette' => $pochette, 'source' => $source, 'service' => self::nomSource($source),
				'piste' => isset($m['trackId']) && preg_match('/^[A-Za-z0-9]{1,40}$/', (string) $m['trackId']) ? (string) $m['trackId'] : '');
		}
		return array('total' => isset($reponse['total']) ? intval($reponse['total']) : count($titres), 'titres' => $titres);
	}

	/** « Récemment écoutés » tenus par le lecteur (200 titres au plus), par pages ; @return array total, titres (normaliserMorceaux) */
	public function recemmentEcoutes($debut = 0, $nombre = 40) {
		return self::normaliserMorceaux($this->requete('/ZidooMusicControl/v2/getRecentlyPlayedMusicList', array('sort' => 0, 'start' => max(0, intval($debut)), 'count' => max(1, min(200, intval($nombre))))));
	}

	/** Titres que le lecteur connaît déjà : file en cours puis écoutes récentes ; une liste illisible est passée ; @return array normaliserMorceaux */
	public function titresConnus() {
		$titres = array();
		foreach (array(function () { return self::normaliserMorceaux($this->getFileAttente(300)); }, function () { return $this->recemmentEcoutes(0, 200); }) as $lire) {
			try {
				$titres = array_merge($titres, $lire()['titres']);
			} catch (Exception $e) {
				// L'autre liste suffit
			}
		}
		return $titres;
	}

	/**
	 * Files de lecture précédentes gardées par le lecteur (getPlayQueueTab, « History queue 1 » à 4).
	 * @return array liste de [nom, fichier] (fichier : « queue » suivi de chiffres)
	 */
	public function filesPrecedentes() {
		$r = $this->requete('/ZidooMusicControl/v2/getPlayQueueTab');
		$files = array();
		foreach (isset($r['data']) && is_array($r['data']) ? $r['data'] : array() as $f) {
			if (is_array($f) && isset($f['fileName']) && self::fichierFileValide($f['fileName'])) {
				$files[] = array('nom' => isset($f['title']) ? (string) $f['title'] : (string) $f['fileName'], 'fichier' => (string) $f['fileName']);
			}
		}
		return $files;
	}

	/** Titres d'une file, avec leur service ; @param string $fichier '' : file en cours (200 premiers titres, sans la file d'une application), sinon file précédente ; @return array titres (normaliserMorceaux) */
	public function titresDeFile($fichier) {
		if ((string) $fichier !== '') {
			return $this->titresFilePrecedente($fichier, 0, 200)['titres'];
		}
		return array_values(array_filter(self::normaliserMorceaux($this->getFileAttente(self::PAGE_FILE))['titres'], function ($t) { return $t['source'] !== self::SOURCE_APPLI; }));
	}

	/**
	 * Retrouve un titre de l'historique. Relancer une file la sort des files précédentes (elle devient la file en cours, l'ancienne prend sa place ;
	 * captures) : le fichier connu à l'ouverture d'une fenêtre n'existe alors plus et le lecteur refuse (405, vu).
	 * @param string $fichier, int $id file et identifiant affichés ; array $t piste, titre, artiste : pour le chercher ailleurs
	 * @return array|null fichier ('' : file en cours), rang, titre (normaliserMorceaux) ; null : plus dans aucune file
	 */
	public function retrouverTitre($fichier, $id, array $t) {
		$net = function ($texte) { return mb_strtolower(trim((string) $texte)); };
		$chercher = function ($f, $exact) use ($id, $t, $net) {
			$titres = array();
			try {
				// 1 000 titres au plus, par pages
				for ($debut = 0; $debut < 5 * self::PAGE_FILE; $debut += self::PAGE_FILE) {
					$page = $f === '' ? self::normaliserMorceaux($this->getFileAttente(self::PAGE_FILE, $debut)) : $this->titresFilePrecedente($f, $debut, self::PAGE_FILE);
					$titres = array_merge($titres, $page['titres']);
					if (count($page['titres']) < self::PAGE_FILE) {
						break;
					}
				}
			} catch (Exception $e) {
				// File inconnue du lecteur : le titre est cherché ailleurs
			}
			foreach ($titres as $rang => $m) {
				$bon = $exact ? $m['id'] === intval($id) : ($m['piste'] !== '' && $m['piste'] === (string) ($t['piste'] ?? ''))
					|| ($net($m['titre']) !== '' && $net($m['titre']) === $net($t['titre'] ?? '') && $net($m['artiste']) === $net($t['artiste'] ?? ''));
				if ($bon && $m['source'] !== self::SOURCE_APPLI) {
					return array('fichier' => $f, 'rang' => $rang, 'titre' => $m);
				}
			}
			return null;
		};
		$trouve = self::fichierFileValide($fichier) ? $chercher((string) $fichier, true) : null;
		if ($trouve === null) {
			$trouve = $chercher('', false);
		}
		foreach ($trouve === null ? $this->filesPrecedentes() : array() as $f) {
			$trouve = $trouve === null ? $chercher($f['fichier'], false) : $trouve;
		}
		return $trouve;
	}

	/** Nom de fichier d'une file précédente accepté (« queue » + chiffres seulement) */
	public static function fichierFileValide($fichier) {
		return preg_match('/^queue[0-9]{1,20}$/', (string) $fichier) === 1;
	}

	/** Titres d'une file précédente (getPlayQueueHistory), par pages de 200 ; @return array total, titres */
	public function titresFilePrecedente($fichier, $debut = 0, $nombre = 200) {
		if (!self::fichierFileValide($fichier)) {
			throw new Exception('File inconnue');
		}
		return self::normaliserMorceaux($this->requete('/ZidooMusicControl/v2/getPlayQueueHistory', array('start' => max(0, intval($debut)), 'count' => max(1, min(200, intval($nombre))), 'fileName' => $fichier)));
	}

	/** Relance un titre des « Récemment écoutés » par son identifiant (playMusic type 8, relevé) ; $piste : trackId du titre (chiffres Qobuz/Apple, ASIN Amazon) */
	public function relancerRecent($id, $piste) {
		return $this->requete('/ZidooMusicControl/v2/playMusic', array('type' => 8, 'id' => -1, 'musicId' => intval($id), 'musicType' => 3, 'trackIndex' => -1, 'seekTime' => -1,
			'dsfIndex' => -1, 'sort' => 0, 'isSkipPlay' => 0, 'playMode' => -1, 'artistId' => -1, 'isNewRecentPlay' => 1, 'queueId' => preg_match('/^[A-Za-z0-9]{1,40}$/', (string) $piste) ? (string) $piste : ''));
	}

	/** Commande qui lit un titre de la file en cours par son identifiant, comme l'appli Eversolo (capture) ; @param int $id identifiant dans la file ; string $piste numéro chez le service ; @return array chemin et paramètres */
	public static function commandeTitreFile($id, $piste) {
		return array('/ZidooMusicControl/v2/playMusic', array('type' => 0, 'id' => -1, 'musicId' => intval($id), 'musicType' => 3, 'trackIndex' => -1, 'seekTime' => -1,
			'dsfIndex' => -1, 'sort' => 0, 'isSkipPlay' => 0, 'playMode' => -1, 'artistId' => -1, 'isNewRecentPlay' => 1, 'queueId' => preg_match('/^[A-Za-z0-9]{1,40}$/', (string) $piste) ? (string) $piste : ''));
	}

	/** Relance un titre d'une file précédente (playMusic type 0 avec le fichier de la file, relevé) */
	public function relancerFile($fichier, $id) {
		if (!self::fichierFileValide($fichier)) {
			throw new Exception('File inconnue');
		}
		return $this->requete('/ZidooMusicControl/v2/playMusic', array('type' => 0, 'fileName' => $fichier, 'musicId' => intval($id), 'musicType' => 3, 'trackIndex' => -1));
	}

	/** Favoris de la bibliothèque du lecteur par catégorie => [adresse, paramètres] (relevé) */
	const FAVORIS = array(
		'titres' => array('/ZidooMusicControl/v2/getFavorites', array('sort' => 3)),
		'albums' => array('/ZidooMusicControl/v2/getFavoriteAlbums', array('sortNew' => 0)),
		'artistes' => array('/ZidooMusicControl/v2/getFavoriteArtists', array('sort' => 3)),
		'compositeurs' => array('/ZidooMusicControl/v2/getFavoriteComposers', array('sort' => 3)),
	);

	/**
	 * Favoris d'une catégorie de la bibliothèque du lecteur (lecture seule).
	 * @return array total, elements[nom, detail] ; titres : aussi id, duree, pochette
	 */
	public function favoris($categorie, $nombre = 60) {
		if (!isset(self::FAVORIS[$categorie])) {
			throw new Exception('Catégorie de favoris inconnue');
		}
		$r = $this->requete(self::FAVORIS[$categorie][0], array_merge(self::FAVORIS[$categorie][1], array('start' => 0, 'count' => max(1, min(200, intval($nombre))))));
		if ($categorie === 'titres') {
			$n = self::normaliserMorceaux($r);
			return array('total' => $n['total'], 'elements' => array_map(function ($t) { return array('nom' => $t['titre'], 'detail' => trim($t['artiste'] . ($t['album'] !== '' ? ' · ' . $t['album'] : '')), 'duree' => $t['duree'], 'pochette' => $t['pochette']); }, $n['titres']));
		}
		$elements = array();
		foreach (isset($r['array']) && is_array($r['array']) ? $r['array'] : array() as $e) {
			if (is_array($e)) {
				$nom = isset($e['name']) ? (string) $e['name'] : (isset($e['title']) ? (string) $e['title'] : (isset($e['album']) ? (string) $e['album'] : ''));
				$detail = isset($e['artist']) ? (string) $e['artist'] : (isset($e['count']) ? intval($e['count']) . ' ' . (intval($e['count']) > 1 ? 'titres' : 'titre') : '');
				if ($nom !== '') {
					$elements[] = array('nom' => $nom, 'detail' => $detail, 'duree' => 0, 'pochette' => '');
				}
			}
		}
		return array('total' => isset($r['total']) ? intval($r['total']) : count($elements), 'elements' => $elements);
	}

	/** Écran de veille (économiseur) : listes (durée, mode) => [adresse de lecture, adresse d'écriture] ; seules ces deux écritures de liste sont permises */
	const VEILLE_LISTES = array(
		'duree' => array('/SystemSettings/displaySettings/getScreensaverTimeList', '/SystemSettings/displaySettings/setScreensaverTime'),
		'mode' => array('/SystemSettings/displaySettings/getScreenModeList', '/SystemSettings/displaySettings/setScreenMode'),
	);
	/** Écran de veille : interrupteurs => [tag annoncé par getScreensaverSettingList, adresse d'écriture « ?switch= »] */
	const VEILLE_INTERRUPTEURS = array(
		'conseils' => array('SettingsItemTagScreensaverTips', '/SystemSettings/displaySettings/setScreensaverTipsEnable'),
		'album' => array('SettingsItemTagScreensaverAlbum', '/SystemSettings/displaySettings/setScreensaverAlbumEnable'),
		'volume' => array('SettingsItemTagScreenSaverVolumeChange', '/SystemSettings/displaySettings/setScreensaverVolumeChangeEnable'),
	);

	/**
	 * Écran de veille du lecteur (relevé DMP-A10) : durée et mode (listes) et trois interrupteurs.
	 * @return array duree[courant, choix[[index, titre]]], mode[idem], interrupteurs[conseils|album|volume => bool|null]
	 * @throws Exception lecteur injoignable ou réponse inattendue
	 */
	/**
	 * Durée de l'écran de veille en secondes, d'après le libellé du choix courant (« 5 minutes », « 2 heures »…).
	 * @param array $veille réponse de lireVeille ; @return int secondes, 0 si illisible
	 */
	public static function dureeVeilleSecondes(array $veille) {
		foreach (isset($veille['duree']['choix']) && is_array($veille['duree']['choix']) ? $veille['duree']['choix'] : array() as $c) {
			if ($c['index'] === $veille['duree']['courant'] && preg_match('/(\d+)\s*(h|heure|hour|stunde|min)/i', (string) $c['titre'], $m)) {
				return intval($m[1]) * (stripos($m[2], 'min') === 0 ? 60 : 3600);
			}
		}
		return 0;
	}

	/** Lit les réglages de l'écran de veille du lecteur. @return array réponse du lecteur */
	public function lireVeille() {
		$page = $this->requete('/SystemSettings/displaySettings/getScreensaverSettingList');
		$etats = array('conseils' => null, 'album' => null, 'volume' => null);
		foreach (is_array($page) && isset($page['items']) && is_array($page['items']) ? $page['items'] : array() as $item) {
			foreach (self::VEILLE_INTERRUPTEURS as $cle => $infos) {
				if (is_array($item) && isset($item['tag']) && $item['tag'] === $infos[0] && isset($item['switchStatus'])) {
					$etats[$cle] = ($item['switchStatus'] === true || $item['switchStatus'] === 1 || $item['switchStatus'] === 'true');
				}
			}
		}
		$veille = array('interrupteurs' => $etats);
		foreach (self::VEILLE_LISTES as $cle => $adresses) {
			$liste = $this->requete($adresses[0]);
			$choix = array();
			foreach (is_array($liste) && isset($liste['data']) && is_array($liste['data']) ? $liste['data'] : array() as $d) {
				if (is_array($d) && isset($d['index'])) {
					$choix[] = array('index' => intval($d['index']), 'titre' => isset($d['title']) ? (string) $d['title'] : (string) $d['index']);
				}
			}
			if (count($choix) == 0) {
				throw new Exception('Écran de veille illisible : ' . $cle);
			}
			$veille[$cle] = array('courant' => isset($liste['currentIndex']) ? intval($liste['currentIndex']) : -1, 'choix' => $choix);
		}
		return $veille;
	}

	/**
	 * Écrit un réglage de l'écran de veille puis le relit. Durée et mode : index d'un choix annoncé par le lecteur ;
	 * interrupteur : 'on' ou 'off' (format « true/false » puis « 1/0 », le premier relu correctement est gardé).
	 * @param string $cle duree|mode|conseils|album|volume ; $valeur index ou on/off ; $format format d'interrupteur essayé en premier (true|num)
	 * @return array ok (valeur relue = valeur demandée), veille (relecture), format
	 * @throws Exception réglage ou valeur refusés
	 */
	public function ecrireVeille($cle, $valeur, $format = 'true') {
		$cle = (string) $cle;
		$formatUtilise = $format;
		if (isset(self::VEILLE_LISTES[$cle])) {
			$avant = $this->lireVeille();
			$index = intval($valeur);
			$permis = array_map(function ($c) { return $c['index']; }, $avant[$cle]['choix']);
			if (!in_array($index, $permis, true)) {
				throw new Exception('Choix refusé pour l\'écran de veille : ' . $cle);
			}
			$this->requete(self::VEILLE_LISTES[$cle][1], array('index' => $index));
			$apres = $this->lireVeille();
			return array('ok' => $apres[$cle]['courant'] === $index, 'veille' => $apres, 'format' => $format);
		}
		if (!isset(self::VEILLE_INTERRUPTEURS[$cle]) || !in_array((string) $valeur, array('on', 'off'), true)) {
			throw new Exception('Réglage de l\'écran de veille refusé : ' . $cle);
		}
		$veut = ((string) $valeur === 'on');
		$formats = array('true' => array('true', 'false'), 'num' => array('1', '0'));
		$apres = null;
		foreach (array_unique(array($format, 'true', 'num')) as $essai) {
			$formatUtilise = $essai;
			try {
				$this->requete(self::VEILLE_INTERRUPTEURS[$cle][1], array('switch' => $formats[$essai][$veut ? 0 : 1]));
			} catch (Exception $e) {
				continue; // le lecteur a refusé ce format : l'autre est essayé
			}
			$apres = $this->lireVeille();
			if ($apres['interrupteurs'][$cle] === $veut) {
				break;
			}
		}
		if ($apres === null) {
			throw new Exception('Le lecteur a refusé le réglage : ' . $cle);
		}
		return array('ok' => $apres['interrupteurs'][$cle] === $veut, 'veille' => $apres, 'format' => $formatUtilise);
	}

	/** Règle la luminosité de l'écran (en %, convertie sur l'échelle 0 à 115 du lecteur) */
	public function setLuminositeEcran($pourcent) {
		return $this->requete('/SystemSettings/displaySettings/setScreenBrightness', array('index' => (int) round(max(0, min(100, floatval($pourcent))) * 115 / 100)));
	}

	/**
	 * Réglage « luminosité de l'écran de la molette » annoncé par getKnobSettingOption (tag SettingsItemTagKnobScreenBrightness,
	 * relevé DMP-A10 : currentValue 60, maxValue 60, url setKnobScreenBrightness?index=). Renvoie [chemin, valeur, max] ou null.
	 */
	public static function reglageEcranMolette($donnees) {
		$trouve = null;
		// Parcourt toute la réponse : la liste peut être sous items, data ou un autre niveau selon le firmware
		$chercher = function ($noeud) use (&$chercher, &$trouve) {
			if (!is_array($noeud) || $trouve !== null) return;
			if (isset($noeud['tag']) && $noeud['tag'] === 'SettingsItemTagKnobScreenBrightness') { $trouve = $noeud; return; }
			foreach ($noeud as $enfant) $chercher($enfant);
		};
		$chercher($donnees);
		if ($trouve === null || !isset($trouve['maxValue']) || !is_numeric($trouve['maxValue']) || $trouve['maxValue'] <= 0) return null;
		// Chemin d'appel : celui de l'url annoncée s'il est sûr, sinon le chemin connu
		$chemin = '/SystemSettings/displaySettings/setKnobScreenBrightness';
		$url = isset($trouve['url']) ? (string) parse_url((string) $trouve['url'], PHP_URL_PATH) : '';
		if (preg_match('#^(/[A-Za-z]+)+$#', $url) && strpos($url, 'setKnobScreenBrightness') !== false) $chemin = $url;
		elseif (preg_match('#^[A-Za-z]+$#', $url) && $url === 'setKnobScreenBrightness') $chemin = '/SystemSettings/displaySettings/' . $url;
		$valeur = (isset($trouve['currentValue']) && is_numeric($trouve['currentValue'])) ? floatval($trouve['currentValue']) : null;
		return array('chemin' => $chemin, 'valeur' => $valeur, 'max' => floatval($trouve['maxValue']));
	}

	/** Réglage de l'écran de la molette, null si getKnobSettingOption manque ou ne l'annonce pas (lecteur injoignable : exception) */
	private function lireReglageEcranMolette() {
		try {
			return self::reglageEcranMolette($this->requete('/SystemSettings/displaySettings/getKnobSettingOption'));
		} catch (Exception $e) {
			if (strpos($e->getMessage(), 'injoignable') !== false) throw $e;
			return null;
		}
	}

	/** Vrai si la molette a un écran à luminosité réglable (getKnobSettingOption, DMP-A10) : permet « Écran éteint » seul */
	public function aEcranMolette() {
		return $this->lireReglageEcranMolette() !== null;
	}

	/**
	 * Éteint l'écran principal en gardant la molette allumée (test sur DMP-A10) : la touche
	 * écran éteint coupe les deux, puis la luminosité de l'écran de la molette, renvoyée à sa valeur, la rallume seule.
	 */
	public function eteindreEcranSeul() {
		$reglage = $this->lireReglageEcranMolette();
		if ($reglage === null) {
			throw new Exception('Écran de la molette non réglable sur ce lecteur');
		}
		// Valeur actuelle gardée ; à 0 (ou inconnue), pleine luminosité pour que la molette reste visible
		$valeur = ($reglage['valeur'] !== null && $reglage['valeur'] > 0) ? $reglage['valeur'] : $reglage['max'];
		$this->setEcran(false);
		usleep(800000);
		return $this->requete($reglage['chemin'], array('index' => (int) round($valeur)));
	}

	/** Luminosité de la molette en % : écran de la molette (getKnobSettingOption) si annoncé, sinon getKnobBrightness (0 à 255) */
	public function getLuminositeMolette() {
		$reglage = $this->lireReglageEcranMolette();
		if ($reglage !== null && $reglage['valeur'] !== null) {
			return (int) round(max(0, min($reglage['max'], $reglage['valeur'])) * 100 / $reglage['max']);
		}
		$r = $this->requete('/SystemSettings/displaySettings/getKnobBrightness');
		return (is_array($r) && isset($r['currentValue']) && is_numeric($r['currentValue'])) ? (int) round(max(0, min(255, $r['currentValue'])) * 100 / 255) : null;
	}

	/** Règle la luminosité de la molette en % : setKnobScreenBrightness (échelle maxValue) si annoncé, sinon setKnobBrightness (0 à 255) */
	public function setLuminositeMolette($pourcent) {
		$pourcent = max(0, min(100, floatval($pourcent)));
		$reglage = $this->lireReglageEcranMolette();
		if ($reglage !== null) {
			return $this->requete($reglage['chemin'], array('index' => (int) round($pourcent * $reglage['max'] / 100)));
		}
		return $this->requete('/SystemSettings/displaySettings/setKnobBrightness', array('index' => (int) round($pourcent * 255 / 100)));
	}

	/**
	 * Couleurs de la molette (getKnobLightColorList : data de {index, title, displayColor}, currentIndex),
	 * relevé sur DMP-A10 v1.6.15 : 16 couleurs. getKnobSettingOption ne la cite pas sur ce modèle.
	 * @return array liste comme normaliserStyles, plus pastille : couleur CSS (#RRGGBB ou dégradé de deux), '' si absente
	 */
	public static function normaliserCouleurs(array $donnees) {
		$couleurs = self::normaliserStyles($donnees);
		$parIndex = array();
		foreach ((isset($donnees['data']) && is_array($donnees['data'])) ? $donnees['data'] : array() as $position => $element) {
			if (is_array($element)) {
				$parIndex[isset($element['index']) ? intval($element['index']) : $position] = isset($element['displayColor']) ? (string) $element['displayColor'] : '';
			}
		}
		foreach ($couleurs as &$couleur) {
			// Seuls des codes #RRGGBB passent dans le style (aucune autre valeur venue du lecteur)
			$codes = array_values(array_filter(array_map('trim', explode(',', isset($parIndex[$couleur['index']]) ? $parIndex[$couleur['index']] : '')), function ($c) {
				return preg_match('/^#[0-9A-Fa-f]{6}$/', $c) === 1;
			}));
			$couleur['pastille'] = count($codes) >= 2 ? 'linear-gradient(135deg, ' . $codes[0] . ', ' . $codes[1] . ')' : (count($codes) == 1 ? $codes[0] : '');
		}
		return $couleurs;
	}

	/**
	 * Thèmes de la molette (getKnobThemeModeList, relevé DMP-A10 v1.6.15 : 13 thèmes dont « Off », currentIndex,
	 * icon /SystemSettings/getItemSettingIcon?iconName=setting_knob_defaultNN.png).
	 * @return array liste comme normaliserStyles, plus icone : nom de fichier de l'image du lecteur ('' si douteux)
	 */
	public static function normaliserThemes(array $donnees) {
		$themes = self::normaliserStyles($donnees);
		$icones = array();
		foreach ((isset($donnees['data']) && is_array($donnees['data'])) ? $donnees['data'] : array() as $position => $element) {
			if (is_array($element)) {
				$icones[isset($element['index']) ? intval($element['index']) : $position] = isset($element['icon']) ? (string) $element['icon'] : '';
			}
		}
		foreach ($themes as &$theme) {
			// Seul un nom de fichier image simple est gardé (relu ensuite par le relais Jeedom)
			$requete = (string) parse_url(isset($icones[$theme['index']]) ? $icones[$theme['index']] : '', PHP_URL_QUERY);
			parse_str($requete, $parametres);
			$nom = isset($parametres['iconName']) ? (string) $parametres['iconName'] : '';
			$theme['icone'] = self::nomIconeReglageValide($nom) ? $nom : '';
		}
		return $themes;
	}

	/** Nom d'image de réglage accepté : lettres, chiffres, _ et -, extension png/jpg/webp */
	public static function nomIconeReglageValide($nom) {
		return preg_match('/^[A-Za-z0-9_-]{1,80}\.(png|jpg|webp)$/', (string) $nom) === 1;
	}

	/**
	 * Réglages annoncés par le menu de la molette (getKnobSettingOption) : liste des tags, null si le menu ne répond pas.
	 * DMP-A10 v1.6.15 : SettingsItemTagKnobScreenBrightness, SettingsItemTagKnobThemeMode ; DMP-A6 (intégration Home
	 * Assistant hchris1/Eversolo) : SettingsItemTagKnobLightColorList pour la couleur de l'anneau.
	 */
	public function getMenuMolette() {
		try {
			$options = $this->requete('/SystemSettings/displaySettings/getKnobSettingOption');
		} catch (Exception $e) {
			if (strpos($e->getMessage(), 'injoignable') !== false) throw $e;
			return null;
		}
		return self::tagsMenuMolette($options);
	}

	/** Tags des réglages d'une réponse getKnobSettingOption (items), null si elle n'a pas de liste items */
	public static function tagsMenuMolette($options) {
		if (!is_array($options) || !isset($options['items']) || !is_array($options['items'])) {
			return null;
		}
		$tags = array();
		foreach ($options['items'] as $item) {
			if (is_array($item) && isset($item['tag']) && is_string($item['tag'])) {
				$tags[] = $item['tag'];
			}
		}
		return $tags;
	}

	/** Thèmes de la molette, null si le menu de la molette ($menu : tags de getMenuMolette) ne les annonce pas */
	public function getThemesMolette($menu = false) {
		$menu = ($menu === false) ? $this->getMenuMolette() : $menu;
		return (is_array($menu) && in_array('SettingsItemTagKnobThemeMode', $menu, true)) ? $this->requete('/SystemSettings/displaySettings/getKnobThemeModeList') : null;
	}

	/** Choisit le thème de la molette (index de getThemesMolette, 0 = Off sur DMP-A10) */
	public function setThemeMolette($index) {
		return $this->requete('/SystemSettings/displaySettings/setKnobThemeMode', array('index' => max(0, intval($index))));
	}

	/** Image d'un réglage servie par le lecteur (vignette d'un thème de la molette) */
	public function lireIconeReglage($nom) {
		if (!self::nomIconeReglageValide($nom)) {
			throw new Exception('Image de réglage refusée');
		}
		return $this->lireImage($this->getUrlBase() . '/SystemSettings/getItemSettingIcon?' . http_build_query(array('iconName' => $nom)));
	}

	/**
	 * Couleurs de l'anneau de la molette, au format des listes de styles (data, currentIndex), seulement si le menu
	 * de la molette annonce ce réglage (règle de l'intégration Home Assistant, testée sur DMP-A6) ; null sinon.
	 * Le DMP-A10 répond à getKnobLightColorList sans l'annoncer, et le choix n'y change pas l'anneau (test).
	 */
	public function getCouleursMolette($menu = false) {
		$menu = ($menu === false) ? $this->getMenuMolette() : $menu;
		return (is_array($menu) && in_array('SettingsItemTagKnobLightColorList', $menu, true)) ? $this->requete('/SystemSettings/displaySettings/getKnobLightColorList') : null;
	}

	/** Choisit la couleur de la molette (index de getCouleursMolette) */
	public function setCouleurMolette($index) {
		return $this->requete('/SystemSettings/displaySettings/setKnobLightColor', array('index' => max(0, intval($index))));
	}

	/**
	 * Joue le morceau n° $index (0 = premier) de la file de lecture : même appel que l'appli Eversolo
	 * (relevé du projet astrion-custom-dashboard). Le morceau est relu dans la file pour son id et son type.
	 */
	public function lirePisteFile($index) {
		$index = intval($index);
		if ($index < 0) {
			throw new Exception('Piste inconnue');
		}
		// Ce morceau seulement, pas toute la file jusqu'à lui
		$piste = self::elements($this->getFileAttente(1, $index))[0] ?? null;
		if (!is_array($piste) || !isset($piste['id'])) {
			throw new Exception('Piste absente de la file de lecture');
		}
		// File d'une application (Apple Music, Amazon Music…) : même demande que l'appli Eversolo (capture)
		if (intval($piste['sourceType'] ?? 0) === self::SOURCE_APPLI) {
			return $this->jouerCommande(self::commandeTitreFile($piste['id'], $piste['trackId'] ?? ''));
		}
		return $this->requete('/ZidooMusicControl/v2/playMusic', array('type' => 0, 'id' => -1, 'musicId' => intval($piste['id']),
			'musicType' => isset($piste['type']) ? intval($piste['type']) : 0, 'trackIndex' => $index, 'seekTime' => -1, 'sort' => 0, 'isSkipPlay' => 0, 'playMode' => -1));
	}

	/** Redémarre le lecteur (option « Redémarrer » du menu d'alimentation) */
	public function redemarrer() {
		return $this->requete('/ZidooMusicControl/v2/setPowerOption', array('tag' => 'reboot'));
	}

	/**
	 * Allume un lecteur en veille par réveil réseau (Wake-on-LAN).
	 * Le paquet magique part vers l'adresse de diffusion générale et vers celle du réseau /24 du lecteur.
	 *
	 * @param string $mac adresse MAC du lecteur (lue par « Tester la connexion »)
	 * @param string $ip adresse IP du lecteur, pour viser son réseau
	 * @return int nombre de paquets envoyés
	 */
	public static function reveilReseau($mac, $ip = '') {
		$hex = strtolower(preg_replace('/[^0-9a-fA-F]/', '', (string) $mac));
		if (strlen($hex) != 12) {
			throw new Exception('Adresse MAC invalide : ' . $mac);
		}
		$paquet = str_repeat(chr(255), 6) . str_repeat(pack('H12', $hex), 16);
		$cibles = array('255.255.255.255');
		if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
			$octets = explode('.', $ip);
			$octets[3] = '255';
			$cibles[] = implode('.', $octets);
		}
		$envoyes = 0;
		foreach ($cibles as $cible) {
			foreach (array(9, 7) as $port) {
				if (function_exists('socket_create')) {
					$socket = @socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
					if ($socket !== false) {
						@socket_set_option($socket, SOL_SOCKET, SO_BROADCAST, 1);
						if (@socket_sendto($socket, $paquet, strlen($paquet), 0, $cible, $port) !== false) {
							$envoyes++;
						}
						socket_close($socket);
						continue;
					}
				}
				$contexte = stream_context_create(array('socket' => array('so_broadcast' => true)));
				$flux = @stream_socket_client('udp://' . $cible . ':' . $port, $errno, $errstr, 1, STREAM_CLIENT_CONNECT, $contexte);
				if ($flux !== false) {
					if (@fwrite($flux, $paquet) !== false) {
						$envoyes++;
					}
					fclose($flux);
				}
			}
		}
		if ($envoyes == 0) {
			throw new Exception('Envoi du réveil réseau impossible');
		}
		return $envoyes;
	}

	/**
	 * Télécharge une image servie par le lecteur (pochette), pour la relayer par Jeedom.
	 * Seules les adresses du lecteur lui-même sont acceptées.
	 *
	 * @return array type (image/...), donnees (octets)
	 */
	public function lireImage($url) {
		$base = $this->getUrlBase() . '/';
		if (strpos((string) $url, $base) !== 0) {
			throw new Exception('Image hors du lecteur refusée');
		}
		return self::telechargerImage($url, max(3, $this->delaiTotal), $this->delaiConnexion);
	}

	/** Sépare l'adresse d'une image pour le relais ; @param string $url ; @return array hote, chemin (avec ses paramètres), http (true si l'adresse n'est pas en https) */
	public static function decouperImage($url) {
		$trouve = preg_match('#^(https?)://([^/?\#]+)(.*)$#is', (string) $url, $m) === 1;
		return array('hote' => $trouve ? $m[2] : '', 'chemin' => $trouve ? $m[3] : '', 'http' => $trouve && strtolower($m[1]) === 'http');
	}

	/** Adresse d'une image à partir des paramètres du relais ; @param string $hote, $chemin, bool $http ; @return string adresse, '' si l'image n'est pas d'un hôte autorisé */
	public static function recomposerImage($hote, $chemin, $http) {
		$url = ($http ? 'http' : 'https') . '://' . $hote . $chemin;
		return self::imageExterneAutorisee($url) ? $url : '';
	}

	/** L'adresse est-elle une image d'un des hôtes Internet autorisés (HOTES_IMAGES) ? */
	public static function imageExterneAutorisee($url) {
		$url = (string) $url;
		$parties = parse_url($url);
		if (!is_array($parties) || !isset($parties['scheme'], $parties['host']) || !in_array(strtolower($parties['scheme']), array('http', 'https'), true)) {
			return false;
		}
		if (isset($parties['user']) || isset($parties['pass']) || isset($parties['port'])) {
			return false;
		}
		// Pochettes Apple Music servies par is1-ssl à is5-ssl.mzstatic.com
		$hote = strtolower($parties['host']);
		// Pochettes de SoundCloud (i1 à i4.sndcdn.com, a1.sndcdn.com) et de Deezer (cdn-images.dzcdn.net)
		$autorise = in_array($hote, self::HOTES_IMAGES, true) || preg_match('/^(?:(?:is[1-5]-ssl\.mzstatic|(?:i[1-4]|a1)\.sndcdn)\.com|(?:e-)?cdns?-images\.dzcdn\.net)$/', $hote) === 1;
		return $autorise && preg_match('/^[\x21-\x7E]+$/', $url) === 1;
	}

	/**
	 * Télécharge une image d'un hôte Internet autorisé (pochette Qobuz, logo de service).
	 * Deux redirections au plus, chacune vers un hôte autorisé ; une adresse http qui échoue est relue en https.
	 * @return array type (image/...), donnees (octets) ; @throws Exception image refusée ou illisible (motif sans l'adresse)
	 */
	public static function lireImageExterne($url) {
		for ($essai = 0; $essai < 3; $essai++) {
			if (!self::imageExterneAutorisee($url)) {
				throw new Exception('Image refusée');
			}
			$redirection = '';
			try {
				$image = self::telechargerImage($url, 10, 4, $redirection);
			} catch (Exception $e) {
				if (stripos($url, 'http://') !== 0) {
					throw $e;
				}
				$redirection = 'https://' . substr($url, 7);
				$image = null;
			}
			if ($image !== null) {
				return $image;
			}
			$url = $redirection;
		}
		throw new Exception('Image illisible (trop de redirections)');
	}

	/** Côté (pixels) d'une vignette de liste, et taille maximale (pixels) d'une image à réduire (mémoire de PHP) */
	const VIGNETTE = 160;
	const VIGNETTE_SOURCE_MAX = 12000000;

	/**
	 * Réduit une image à une vignette de 160 pixels (logos des listes, souvent de plusieurs centaines de Ko).
	 * @param array $image type, donnees ; @return array vignette, ou l'image reçue si elle est déjà petite ou si PHP ne sait pas la réduire
	 */
	public static function reduireImage(array $image) {
		$taille = function_exists('imagecreatefromstring') ? @getimagesizefromstring($image['donnees']) : false;
		if (!is_array($taille) || max($taille[0], $taille[1]) <= self::VIGNETTE || $taille[0] * $taille[1] > self::VIGNETTE_SOURCE_MAX) {
			return $image;
		}
		$source = @imagecreatefromstring($image['donnees']);
		if ($source === false) {
			return $image;
		}
		$rapport = self::VIGNETTE / max($taille[0], $taille[1]);
		$largeur = max(1, intval(round($taille[0] * $rapport)));
		$hauteur = max(1, intval(round($taille[1] * $rapport)));
		$vignette = imagecreatetruecolor($largeur, $hauteur);
		// Transparence gardée (PNG, GIF, WebP)
		imagealphablending($vignette, false);
		imagesavealpha($vignette, true);
		imagecopyresampled($vignette, $source, 0, 0, 0, 0, $largeur, $hauteur, $taille[0], $taille[1]);
		$jpeg = $image['type'] === 'image/jpeg' || $image['type'] === 'image/jpg';
		ob_start();
		$ok = $jpeg ? imagejpeg($vignette, null, 85) : imagepng($vignette);
		$donnees = (string) ob_get_clean();
		return $ok && $donnees !== '' ? array('type' => $jpeg ? 'image/jpeg' : 'image/png', 'donnees' => $donnees) : $image;
	}

	/** Type d'une image d'après ses premiers octets (JPEG, PNG, GIF, WebP) ; @param string $donnees octets ; @return string '' si ce n'est pas une image connue */
	public static function typeImage($donnees) {
		$debut = substr((string) $donnees, 0, 12);
		if (substr($debut, 0, 3) == "\xFF\xD8\xFF") {
			return 'image/jpeg';
		}
		if (substr($debut, 0, 4) == "\x89PNG") {
			return 'image/png';
		}
		if (substr($debut, 0, 4) == 'GIF8') {
			return 'image/gif';
		}
		return (substr($debut, 0, 4) == 'RIFF' && substr($debut, 8, 4) == 'WEBP') ? 'image/webp' : '';
	}

	/**
	 * Téléchargement d'une image, sans suivre de redirection, taille limitée, type vérifié.
	 * @param string|null $redirection reçoit l'adresse de redirection si l'appelant sait la contrôler ; @return array|null type, donnees ; null si redirection
	 */
	private static function telechargerImage($url, $delaiTotal, $delaiConnexion, &$redirection = null) {
		$ch = curl_init($url);
		curl_setopt_array($ch, array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT_MS => intval($delaiConnexion * 1000),
			CURLOPT_TIMEOUT_MS => intval($delaiTotal * 1000),
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
			CURLOPT_MAXFILESIZE => self::IMAGE_MAX,
			// Music.eversolo.com refuse (403) une demande sans nom de programme (vérifié)
			CURLOPT_USERAGENT => 'Jeedom-eversolo',
		));
		$donnees = curl_exec($ch);
		$type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
		$codeHttp = curl_getinfo($ch, CURLINFO_HTTP_CODE);
		$suite = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
		$erreur = curl_errno($ch);
		curl_close($ch);
		if ($redirection !== null && $codeHttp >= 300 && $codeHttp < 400 && $suite !== '') {
			$redirection = $suite;
			return null;
		}
		if ($donnees === false || $codeHttp < 200 || $codeHttp >= 300 || strlen($donnees) > self::IMAGE_MAX) {
			throw new Exception('Image illisible (code ' . intval($codeHttp) . ($erreur > 0 ? ', erreur ' . $erreur : '') . ')');
		}
		$type = strtolower(trim(explode(';', $type)[0]));
		if (strpos($type, 'image/') !== 0 || $type == 'image/svg+xml') {
			// Le lecteur ne précise pas toujours le type : on le déduit des premiers octets
			$type = self::typeImage($donnees);
			if ($type === '') {
				throw new Exception('Contenu qui n\'est pas une image');
			}
		}
		return array('type' => $type, 'donnees' => $donnees);
	}

	/** Choisit l'entrée : $index position dans la liste du lecteur, $tag identifiant (ex. XMOS) */
	public function setEntree($index, $tag) {
		return $this->requete('/ZidooMusicControl/v2/setInputList', array('tag' => $tag, 'index' => intval($index)));
	}

	/** Choisit la sortie : $index position dans la liste du lecteur, $tag identifiant (ex. XLR) */
	public function setSortie($index, $tag) {
		return $this->requete('/ZidooMusicControl/v2/setOutInputList', array('tag' => $tag, 'index' => intval($index)));
	}

	/*     * *************************Normalisation des réponses************************* */

	/**
	 * Mots de everSoloPlayInfo qui peuvent nommer le récepteur en cours. Jamais le titre, l'artiste ni une adresse.
	 * @param array $info everSoloPlayInfo ; @return string mots séparés par une espace, 120 caractères au plus ('' si aucun)
	 */
	public static function indiceRecepteur(array $info) {
		$mots = array();
		foreach ($info as $cle => $v) {
			if (is_string($v) && preg_match('/type|subtitle|source|from/i', (string) $cle) === 1 && preg_match('#://|/#', $v) !== 1) {
				$mots[] = trim($v);
			}
		}
		if (!empty($info['isLMS'])) {
			$mots[] = 'LMS';
		}
		return mb_substr(trim(implode(' ', array_filter($mots))), 0, 120);
	}

	/** Le titre vient-il d'ailleurs que du lecteur (AirPlay, Connect ou application) ? @param array $etat réponse de getState ; @return bool */
	public static function lectureAilleurs(array $etat) {
		return isset($etat['playType']) && in_array(intval($etat['playType']), array(self::LECTURE_EXTERNE, self::LECTURE_APPLI), true);
	}

	/**
	 * Pendant AirPlay, Connect ou une application, « playingMusic » décrit encore l'ancien titre du lecteur (relevé) : il est retiré,
	 * avec ses paroles, pour que ni le cœur, ni les playlists, ni les paroles ne s'appliquent à lui. de même en Bluetooth (relevé) : le titre du
	 * téléphone prend sa place. @param array $etat réponse de getState ; @return array réponse nettoyée
	 */
	public static function sansAncienTitre(array $etat) {
		$bluetooth = self::enBluetooth($etat);
		if ($bluetooth || self::lectureAilleurs($etat)) {
			$etat['playingMusic'] = $bluetooth ? self::titreBluetooth($etat) : array();
			$etat['hasLyric'] = $etat['hasSearchLyric'] = false;
		}
		return $etat;
	}

	/** La musique vient-elle d'un téléphone en Bluetooth ? @param array $etat réponse de getState ; @return bool */
	private static function enBluetooth(array $etat) {
		return isset($etat['playType']) && intval($etat['playType']) === self::LECTURE_BLUETOOTH;
	}

	/**
	 * Nom de l'appareil connecté en Bluetooth, tel qu'il s'annonce (« iPhone de Paul ») : pour la tuile seulement, jamais dans un journal.
	 * @param array $etat réponse de getState ; @return string '' hors de l'entrée Bluetooth, sans nom, ou si le nom est une adresse Bluetooth
	 */
	private static function appareilBluetooth(array $etat) {
		$entree = isset($etat['volumeData']) && is_array($etat['volumeData']) ? self::texte($etat['volumeData']['intputTag'] ?? '') : '';
		$recu = $etat['everSoloPlayInfo']['everSoloBtInInfo'] ?? array();
		if (!is_array($recu) || (!self::enBluetooth($etat) && preg_match('/^BT\b/i', $entree) !== 1)) {
			return '';
		}
		$nom = trim((string) preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', self::texte($recu['connectBTName'] ?? '')));
		return preg_match('/^(?:[0-9A-F]{2}[:-]?){5}[0-9A-F]{2}$/i', $nom) === 1 ? '' : mb_substr($nom, 0, 60);
	}

	/**
	 * Titre envoyé en Bluetooth, écrit comme « playingMusic » (relevé) : textes, codec et fréquence. Le lecteur ne donne ni image, ni durée.
	 * Le nom du téléphone est lu à part (appareilBluetooth) ; l'adresse Bluetooth n'est jamais reprise. @param array $etat réponse de getState ; @return array champs vides omis
	 */
	private static function titreBluetooth(array $etat) {
		$info = isset($etat['everSoloPlayInfo']) && is_array($etat['everSoloPlayInfo']) ? $etat['everSoloPlayInfo'] : array();
		$audio = isset($info['everSoloPlayAudioInfo']) && is_array($info['everSoloPlayAudioInfo']) ? $info['everSoloPlayAudioInfo'] : array();
		$recu = isset($info['everSoloBtInInfo']) && is_array($info['everSoloBtInInfo']) ? $info['everSoloBtInInfo'] : array();
		$titre = array();
		foreach (array('title' => array('songName', 'audioTitle'), 'artist' => array('artistName', 'audioArtist'), 'album' => array('albumName', 'audioAlbum')) as $cle => $noms) {
			$texte = trim(self::texte($audio[$noms[0]] ?? ''));
			$titre[$cle] = $texte !== '' ? $texte : trim(self::texte($recu[$noms[1]] ?? ''));
		}
		$titre['extension'] = trim(self::texte($recu['audioDecodec'] ?? ''));
		$titre['sampleRate'] = $titre['sampleRateNumber'] = is_numeric($recu['audioSampleRate'] ?? null) ? intval($recu['audioSampleRate']) : 0;
		return array_filter($titre, function ($v) { return $v !== '' && $v !== 0; });
	}

	/**
	 * Pochette d'un titre reçu d'ailleurs (relevé). AirPlay et Connect : « icon » est l'image du titre ; application : « icon » est son logo
	 * et « onlineIcon » l'image du titre. « albumUrl » ne sert qu'à défaut : en AirPlay c'est un fichier du lecteur (/storage/…), illisible d'ici.
	 * @param array $info everSoloPlayInfo ; @param bool $appli lecture par une application ; @return string adresse complète, '' sans image
	 */
	private function pochetteAilleurs(array $info, $appli) {
		$audio = isset($info['everSoloPlayAudioInfo']) && is_array($info['everSoloPlayAudioInfo']) ? $info['everSoloPlayAudioInfo'] : array();
		foreach (array($appli ? ($info['onlineIcon'] ?? '') : ($info['icon'] ?? ''), $audio['albumUrl'] ?? '') as $image) {
			$image = trim(self::texte($image));
			if (preg_match('#^/(?:SystemSettings|Zidoo[A-Za-z]+)/#', $image) === 1) {
				return $this->getUrlBase() . $image;
			}
			if (preg_match('#^https?://[^\s"\'<>]+$#i', $image) === 1) {
				return $image;
			}
		}
		return '';
	}

	/**
	 * Transforme la réponse de getState en valeurs prêtes pour les commandes Jeedom.
	 *
	 * @return array etat (bool), statut, titre, artiste, album, pochette, volume (0-100), volumeMax, volumeBrut (pas du lecteur), muet (bool)
	 */
	public function normaliserEtat(array $etat) {
		$etat = self::sansAncienTitre($etat);
		$code = isset($etat['state']) ? intval($etat['state']) : -1;
		$statuts = array(
			self::ETAT_ARRET => 'Arrêt',
			self::ETAT_LECTURE => 'Lecture',
			self::ETAT_PAUSE => 'Pause',
		);
		$statut = isset($statuts[$code]) ? $statuts[$code] : 'Inconnu';

		$typeLecture = isset($etat['playType']) ? intval($etat['playType']) : 0;
		$titre = $artiste = $album = $pochette = '';
		$caracteristiques = '';
		$local = false;
		$radio = false;
		$podcast = false;
		$idStation = '';
		$origine = '';
		$paquet = '';
		if (self::lectureAilleurs($etat)) {
			$info = isset($etat['everSoloPlayInfo']['everSoloPlayAudioInfo']) ? $etat['everSoloPlayInfo']['everSoloPlayAudioInfo'] : array();
			$titre = isset($info['songName']) ? $info['songName'] : '';
			$artiste = isset($info['artistName']) ? $info['artistName'] : '';
			$album = isset($info['albumName']) ? $info['albumName'] : '';
			$ailleurs = isset($etat['everSoloPlayInfo']) && is_array($etat['everSoloPlayInfo']) ? $etat['everSoloPlayInfo'] : array();
			$pochette = $this->pochetteAilleurs($ailleurs, $typeLecture == self::LECTURE_APPLI);
			$origine = 'Flux externe';
			// Application qui joue : son nom Android, pour retrouver son nom et son logo
			if ($typeLecture == self::LECTURE_APPLI && preg_match('/^[A-Za-z0-9_.]{1,120}$/', self::texte($ailleurs['playTypePackageName'] ?? '')) === 1) {
				$paquet = (string) $ailleurs['playTypePackageName'];
			}
		} else {
			$musique = isset($etat['playingMusic']) && is_array($etat['playingMusic']) ? $etat['playingMusic'] : array();
			$titre = isset($musique['title']) ? $musique['title'] : '';
			$artiste = isset($musique['artist']) ? $musique['artist'] : '';
			$album = isset($musique['album']) ? $musique['album'] : '';
			$caracteristiques = self::caracteristiques($musique);
			$service = isset($musique['streamId']) ? trim((string) $musique['streamId']) : '';
			$idMorceau = isset($musique['id']) && is_numeric($musique['id']) ? intval($musique['id']) : 0;
			// Radio du lecteur (Internet Radio : sourceType 19, avec l'identifiant de la station)
			$typeSource = isset($musique['sourceType']) && is_numeric($musique['sourceType']) ? intval($musique['sourceType']) : -1;
			$idStation = (isset($musique['stationId']) && self::idStationValide($musique['stationId'])) ? (string) $musique['stationId'] : '';
			// Radio Paradise, Hotmix et BBC : leur propre type de source et leur propre identifiant de station
			$radioService = self::radioServiceEnCours($musique);
			if ($radioService !== null) {
				$idStation = $radioService['station'];
				// Hotmix range le titre de la chanson dans « artist » et l'interprète dans « album » (capture) : remis à leur place
				if ($radioService['tag'] === 'hotmixsdk') {
					list($artiste, $album) = array($album, $artiste);
				}
			}
			$radio = ($typeSource == self::SOURCE_INTERNET_RADIO || $idStation !== '' || $radioService !== null);
			// Podcast du lecteur (sourceType 30) ; ou épisode de Spreaker (35)
			$podcast = ($typeSource == self::SOURCE_PODCAST || $typeSource == self::SOURCE_SPREAKER);
			if ($podcast) {
				$origine = self::SOURCES_MORCEAU[$typeSource];
			} elseif ($radioService !== null) {
				$origine = $radioService['nom'];
			} elseif ($radio) {
				$origine = ($typeSource == self::SOURCE_INTERNET_RADIO || $service === '') ? 'Internet Radio' : ucfirst($service);
			} elseif ($typeLecture == self::LECTURE_BLUETOOTH) {
				$origine = 'Bluetooth';
			} elseif ($typeLecture == self::LECTURE_DLNA) {
				$origine = 'DLNA';
			} elseif ($service !== '') {
				$origine = ucfirst($service);
			} elseif ($typeSource > 0 && self::nomSourceConnue($typeSource) !== '') {
				// SoundCloud… : si le lecteur ne nomme pas le service (pas de streamId), son numéro de source suffit. Avant la
				// bibliothèque : un titre SoundCloud a un identifiant positif (relevé)
				$origine = self::nomSourceConnue($typeSource);
			} elseif ($typeLecture == self::LECTURE_INTERNE && $idMorceau >= 0) {
				$origine = 'Bibliothèque';
				$local = true;
			}
			// Service de streaming reconnu (Apple Music n'a pas de streamId : l'origine restait vide) : son nom complet,
			// pour le bouton Services de la tuile et le service encadré dans la fenêtre
			if (!$radio && !$podcast && $typeLecture != self::LECTURE_BLUETOOTH && $typeLecture != self::LECTURE_DLNA) {
				$streaming = self::memoireStreaming($etat);
				if ($streaming !== null) {
					$origine = self::SERVICES_MEMOIRE[$streaming['service']];
					$local = false;
				}
			}
			if (!empty($musique['albumArtBig']) && !$local) {
				$pochette = $musique['albumArtBig'];
			} elseif (!empty($musique['albumArt'])) {
				$pochette = $musique['albumArt'];
			} elseif (isset($musique['id'])) {
				$pochette = $this->getUrlBase() . '/ZidooMusicControl/v2/getImage?' . http_build_query(array('id' => $musique['id'], 'target' => 16));
			}
		}

		$donneesVolume = isset($etat['volumeData']) && is_array($etat['volumeData']) ? $etat['volumeData'] : array();
		$volumeMax = isset($donneesVolume['maxVolume']) ? intval($donneesVolume['maxVolume']) : 0;
		// L'API écrit bien « currenttVolume » avec deux t
		$volumeActuel = isset($donneesVolume['currenttVolume']) ? intval($donneesVolume['currenttVolume']) : 0;
		$volume = ($volumeMax > 0) ? intval(round($volumeActuel * 100 / $volumeMax)) : 0;

		// Volume en dB tel que l'affiche le lecteur (« -44.0 dB ») ; vide si le lecteur ne le donne pas
		$volumeDb = null;
		if (isset($donneesVolume['display']) && preg_match('/^\s*(-?[0-9]+(?:[.,][0-9]+)?)\s*dB\s*$/i', (string) $donneesVolume['display'], $m)) {
			$volumeDb = floatval(str_replace(',', '.', $m[1]));
		}

		$infoLecture = isset($etat['everSoloPlayInfo']) && is_array($etat['everSoloPlayInfo']) ? $etat['everSoloPlayInfo'] : array();
		$musique = isset($etat['playingMusic']) && is_array($etat['playingMusic']) ? $etat['playingMusic'] : array();
		$appareil = isset($etat['deviceInfo']) && is_array($etat['deviceInfo']) ? $etat['deviceInfo'] : array();

		// Écran affiché. vuDisplayMode / spDisplayMode le donnent exactement (relevés, DMP-A10
		// v1.6.15) : -1/-1 menu du lecteur (icônes, réglages, choix de source ou d'appli), 0/0 pochette (ou
		// appli plein écran, écran éteint), 1 visualisation avec infos, 2 visualisation seule (zoom), sur le
		// champ de la famille affichée. isVuMode et isOpenApp restent figés : ils ne servent qu'aux lecteurs
		// sans ces deux champs ('visu' : visualisation sans dire laquelle).
		$modeEcran = 'pochette';
		$positionEcran = null;
		$vuLu = isset($etat['vuDisplayMode']) && is_numeric($etat['vuDisplayMode']);
		$spLu = isset($etat['spDisplayMode']) && is_numeric($etat['spDisplayMode']);
		if ($vuLu || $spLu) {
			// Un champ absent compte comme 0 ; le menu demande les deux à -1
			$vu = $vuLu ? intval($etat['vuDisplayMode']) : 0;
			$sp = $spLu ? intval($etat['spDisplayMode']) : 0;
			if ($vu < 0 && $sp < 0) {
				$modeEcran = 'accueil';
				$positionEcran = 'menu';
			} elseif ($vu > 0 || $sp > 0) {
				$modeEcran = ($vu > 0) ? 'vu' : 'spectre';
				$positionEcran = (max($vu, $sp) >= 2) ? 'zoom' : 'infos';
			} else {
				$positionEcran = 'pochette';
			}
		} elseif (array_key_exists('isVuMode', $infoLecture)) {
			if (!empty($infoLecture['isVuMode'])) {
				$modeEcran = 'visu';
			}
		}
		$ecranBrut = 'isVuMode=' . (array_key_exists('isVuMode', $infoLecture) ? var_export((bool) $infoLecture['isVuMode'], true) : 'absent')
			. ' vuDisplayMode=' . (isset($etat['vuDisplayMode']) ? intval($etat['vuDisplayMode']) : 'absent')
			. ' spDisplayMode=' . (isset($etat['spDisplayMode']) ? intval($etat['spDisplayMode']) : 'absent')
			. ' isOpenApp=' . (array_key_exists('isOpenApp', $infoLecture) ? var_export((bool) $infoLecture['isOpenApp'], true) : 'absent');


		return array(
			'etat' => true,
			'statut' => $statut,
			// Type de lecture brut et mots du lecteur qui peuvent nommer le récepteur (AirPlay, Spotify Connect…)
			'typeLecture' => $typeLecture,
			'indiceRecepteur' => self::indiceRecepteur($infoLecture),
			// Application qui joue sur le lecteur (type 8) : son nom Android et le nom donné par le lecteur ('' sinon)
			'appliPaquet' => $paquet,
			'appliNom' => $typeLecture == self::LECTURE_APPLI ? mb_substr(trim(self::texte($infoLecture['playTypeSubtitle'] ?? '')), 0, 60) : '',
			'titre' => self::texte($titre),
			'artiste' => self::texte($artiste),
			'album' => self::texte($album),
			'pochette' => self::texte($pochette),
			'volume' => $volume,
			'volumeMax' => $volumeMax,
			'volumeBrut' => $volumeActuel,
			'muet' => !empty($donneesVolume['isMute']),
			'caracteristiques' => $caracteristiques,
			'origine' => $origine,
			'appareilBluetooth' => self::appareilBluetooth($etat),
			'local' => $local,
			'position' => isset($etat['position']) ? max(0, intval(round(intval($etat['position']) / 1000))) : 0,
			'duree' => isset($etat['duration']) ? max(0, intval(round(intval($etat['duration']) / 1000))) : 0,
			'volumeDb' => $volumeDb,
			'mac' => self::macValide(isset($appareil['net_mac']) ? $appareil['net_mac'] : '') ? strtoupper((string) $appareil['net_mac']) : '',
			// Barre de temps utilisable : le lecteur dit si le morceau accepte un déplacement
			// (jamais pour une radio, même si le lecteur l'annonce)
			'avancePossible' => !$radio && (isset($infoLecture['isCanSeek']) ? !empty($infoLecture['isCanSeek']) : ($podcast || $typeLecture == self::LECTURE_INTERNE)),
			// Radio en cours et identifiant de sa station ('' si inconnu)
			'radio' => $radio,
			'idStation' => $idStation,
			// Podcast en cours (sourceType 30) : durée connue, déplacement dans l'épisode possible
			'podcast' => $podcast,
			// Application, AirPlay ou Connect : « hasQueue » dit si la file donnée par getPlayQueue est la leur (relevé : oui pour Apple Music et Amazon Music, non en AirPlay)
			'fileAttente' => self::lectureAilleurs($etat) ? !empty($infoLecture['hasQueue']) : !empty($etat['hasPlayQueue']),
			// Paroles annoncées par le lecteur pour le titre en cours (Qobuz, Apple Music ; jamais Amazon) et recherche possible
			'paroles' => !empty($etat['hasLyric']),
			'parolesRecherche' => !empty($etat['hasSearchLyric']),
			// Titre de la bibliothèque (fichier du NAS, type 1, sans sourceType) : getState donne son état favori (playingMusic.favor)
			'favoriBiblio' => (isset($etat['playingMusic']['favor']) && is_bool($etat['playingMusic']['favor']) && !isset($etat['playingMusic']['sourceType'])
				&& isset($etat['playingMusic']['id']) && is_numeric($etat['playingMusic']['id']) && intval($etat['playingMusic']['id']) > 0) ? $etat['playingMusic']['favor'] : null,
			'idMorceau' => isset($etat['playingMusic']['id']) && is_numeric($etat['playingMusic']['id']) ? intval($etat['playingMusic']['id']) : 0,
			// Type de source du titre en cours (numéro du service), pour apprendre le nom des nouveaux services
			'sourceMorceau' => isset($etat['playingMusic']['sourceType']) && is_numeric($etat['playingMusic']['sourceType']) ? intval($etat['playingMusic']['sourceType']) : -1,
			'typeMorceau' => isset($etat['playingMusic']['type']) && is_numeric($etat['playingMusic']['type']) ? intval($etat['playingMusic']['type']) : 3,
			'indexPiste' => isset($etat['trackIndex']) ? intval($etat['trackIndex']) : -1,
			'modeEcran' => $modeEcran,
			// everSoloPlayInfo.isOpenApp (null si absent) : distingue l'accueil de la pochette
			'appliOuverte' => array_key_exists('isOpenApp', $infoLecture) ? (bool) $infoLecture['isOpenApp'] : null,
			// Valeurs brutes de l'écran, pour le journal en mode debug
			'ecranBrut' => $ecranBrut,
			'positionEcran' => $positionEcran,
			// null quand le lecteur ne donne pas de mode de lecture
			'modeLecture' => isset($etat['loopModel']) && isset(self::MODES_LECTURE[intval($etat['loopModel'])]) ? intval($etat['loopModel']) : null,
			// null quand le lecteur n'a pas ce réglage
			'dsp' => !empty($etat['hasDspSetting']) ? !empty($etat['dspActive']) : null,
			'caisson' => !empty($etat['hasSubSetting']) ? !empty($etat['subActive']) : null,
			'iconeService' => self::iconeService($musique, $this->getUrlBase()),
			// En Bluetooth, le lecteur répète ici le codec reçu (« AAC »), pas ce qui sort du DAC
			'sortieDac' => self::enBluetooth($etat) ? '' : self::sortieDac(isset($infoLecture['everSoloPlayOutputInfo']) && is_array($infoLecture['everSoloPlayOutputInfo']) ? $infoLecture['everSoloPlayOutputInfo'] : array()),
		);
	}

	/** Valeur du lecteur vers texte : '' pour un tableau, un objet ou null (réponse inattendue) */
	public static function texte($valeur) {
		return is_scalar($valeur) ? (string) $valeur : '';
	}

	/** Adresse MAC au format 00:11:22:33:44:55 (les adresses nulles ou de diffusion sont refusées) */
	public static function macValide($mac) {
		$mac = trim((string) $mac);
		if (preg_match('/^([0-9A-Fa-f]{2}[:-]){5}[0-9A-Fa-f]{2}$/', $mac) !== 1) {
			return false;
		}
		$hex = strtolower(preg_replace('/[^0-9a-fA-F]/', '', $mac));
		return $hex !== '000000000000' && $hex !== 'ffffffffffff';
	}

	/**
	 * Logo du service en cours (Qobuz, TIDAL...), servi par le lecteur : chemin
	 * /SystemSettings/getItemSettingIcon?iconName=... de getState, converti en adresse complète.
	 */
	public static function iconeService(array $musique, $urlBase) {
		$icone = isset($musique['formIcon']) ? trim((string) $musique['formIcon']) : '';
		if ($icone === '' || $icone[0] !== '/' || strpos($icone, '//') === 0) {
			return '';
		}
		return $urlBase . $icone;
	}

	/**
	 * Fiche technique de la piste en cours, d'après getState seulement (aucune recherche web, jamais d'adresse ni de jeton).
	 * Entrée : réponse brute de getState. Sortie : liste de array(libellé, valeur), champs vides omis.
	 */
	public static function ficheTechnique(array $etat) {
		$bluetooth = self::enBluetooth($etat);
		$etat = $bluetooth ? self::sansAncienTitre($etat) : $etat;
		$m = isset($etat['playingMusic']) && is_array($etat['playingMusic']) ? $etat['playingMusic'] : array();
		$info = isset($etat['everSoloPlayInfo']) && is_array($etat['everSoloPlayInfo']) ? $etat['everSoloPlayInfo'] : array();
		$audio = isset($info['everSoloPlayAudioInfo']) && is_array($info['everSoloPlayAudioInfo']) ? $info['everSoloPlayAudioInfo'] : array();
		$sortie = isset($info['everSoloPlayOutputInfo']) && is_array($info['everSoloPlayOutputInfo']) ? $info['everSoloPlayOutputInfo'] : array();
		$t = function ($v) { return mb_substr(trim(self::texte($v)), 0, 120); };
		$l = array();
		$ajouter = function ($libelle, $valeur) use (&$l) { if ($valeur !== '' && $valeur !== null) { $l[] = array($libelle, (string) $valeur); } };
		$ajouter('Titre', isset($m['title']) ? $t($m['title']) : '');
		$ajouter('Artiste', isset($m['artist']) ? $t($m['artist']) : '');
		$ajouter('Album', isset($m['album']) ? $t($m['album']) : '');
		$service = isset($m['streamId']) ? $t($m['streamId']) : '';
		// Sans streamId, nom du service d'après le type de source (31 = Apple Music…, nom appris sinon « Service N »)
		$ajouter('Source', $bluetooth ? 'Bluetooth' : ($service !== '' ? ucfirst($service) : (isset($m['stationId']) ? 'Radio' : (isset($m['sourceType']) && is_numeric($m['sourceType']) ? self::nomSource($m['sourceType']) : ''))));
		$qualite = isset($m['audioQuality']) && trim(self::texte($m['audioQuality'])) !== '' ? $t($m['audioQuality']) : (isset($m['streamQuality']) ? $t($m['streamQuality']) : '');
		$ajouter('Qualité annoncée', $qualite);
		$ajouter('Format', isset($m['extension']) ? strtoupper($t($m['extension'])) : '');
		$bits = isset($m['bits']) ? intval($m['bits']) : (isset($audio['audioBitsPerSample']) ? intval($audio['audioBitsPerSample']) : 0);
		$ajouter('Résolution', $bits > 0 ? $bits . ' bits' : '');
		$freq = isset($m['sampleRateNumber']) && floatval($m['sampleRateNumber']) > 0 ? floatval($m['sampleRateNumber']) : (isset($audio['audioSampleRate']) ? floatval($audio['audioSampleRate']) : 0);
		$ajouter('Fréquence', $freq > 0 ? self::nombreFr(round($freq / 1000, 1)) . ' kHz' : (isset($m['sampleRate']) && !is_numeric($m['sampleRate']) ? $t($m['sampleRate']) : ''));
		$debit = isset($m['bitrate']) ? $m['bitrate'] : '';
		if (is_numeric($debit) && floatval($debit) > 0) {
			$debit = floatval($debit) >= 1000000 ? self::nombreFr(round(floatval($debit) / 1000000, 2)) . ' Mb/s' : self::nombreFr(round(floatval($debit) / 1000)) . ' kb/s';
		} else {
			$debit = is_string($debit) && trim($debit) !== '0' ? $t($debit) : '';
		}
		$ajouter('Débit', $debit);
		$canaux = isset($m['channels']) ? intval($m['channels']) : 0;
		$ajouter('Canaux', $canaux > 0 ? ($canaux == 2 ? 'Stéréo (2)' : ($canaux == 1 ? 'Mono (1)' : (string) $canaux)) : '');
		$ajouter('Replay Gain', isset($m['replayGain']) ? $t($m['replayGain']) : '');
		if (isset($etat['duration']) && intval($etat['duration']) > 0) {
			$s = intdiv(intval($etat['duration']), 1000);
			$ajouter('Durée', intdiv($s, 60) . ':' . str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT));
		}
		$dac = $bluetooth ? '' : self::sortieDac($sortie);
		$bitsSortie = isset($sortie['outPutBits']) ? intval($sortie['outPutBits']) : 0;
		$ajouter('Sortie du DAC', $dac !== '' ? $dac . ($bitsSortie > 0 ? ' · ' . $bitsSortie . ' bits' : '') : '');
		$ajouter('MQA', !empty($sortie['outPutMqaType']) ? 'Oui' : '');
		$traitements = array();
		foreach (array('dspActive' => 'DSP', 'eqActive' => 'Égaliseur', 'subActive' => 'Caisson') as $cle => $nom) {
			if (!empty($etat[$cle])) {
				$traitements[] = $nom;
			}
		}
		$ajouter('Traitements actifs', $traitements ? implode(', ', $traitements) : (isset($etat['dspActive']) ? 'Aucun' : ''));
		return $l;
	}

	/** Ce qui sort réellement du DAC : « PCM 768 kHz », « DSD 11,2 MHz » ; vide si inconnu */
	public static function sortieDac(array $sortie) {
		$codage = isset($sortie['outPutDecodec']) ? strtoupper(trim((string) $sortie['outPutDecodec'])) : '';
		$frequence = isset($sortie['outPutSampleRate']) ? floatval($sortie['outPutSampleRate']) : 0;
		if ($frequence <= 0) {
			return '';
		}
		$texte = ($frequence >= 1000000) ? self::nombreFr(round($frequence / 1000000, 2)) . ' MHz' : self::nombreFr(round($frequence / 1000, 1)) . ' kHz';
		return trim($codage . ' ' . $texte);
	}

	/**
	 * Résume les caractéristiques du morceau : « FLAC · 24 bits · 96 kHz · 1,53 Mb/s ».
	 * Le lecteur donne la fréquence et le débit soit en texte (« 44.1 kHz », « 1.53 Mbps »),
	 * soit en nombre (Hz, bit/s) ; les valeurs à 0 (début d'un flux) sont ignorées.
	 */
	public static function caracteristiques(array $musique) {
		$parties = array();
		if (!empty($musique['extension'])) {
			$parties[] = strtoupper((string) $musique['extension']);
		}
		if (!empty($musique['bits']) && intval($musique['bits']) > 0) {
			$parties[] = intval($musique['bits']) . ' bits';
		}
		$frequence = isset($musique['sampleRate']) ? $musique['sampleRate'] : (isset($musique['SampleRate']) ? $musique['SampleRate'] : '');
		if (is_numeric($frequence) && floatval($frequence) > 0) {
			$parties[] = self::nombreFr(floatval($frequence) / 1000) . ' kHz';
		} elseif (is_string($frequence) && preg_match('/^([0-9]+(?:[.,][0-9]+)?)\s*kHz$/i', trim($frequence), $m) && floatval(str_replace(',', '.', $m[1])) > 0) {
			$parties[] = self::nombreFr(floatval(str_replace(',', '.', $m[1]))) . ' kHz';
		}
		$debit = isset($musique['bitrate']) ? $musique['bitrate'] : '';
		if (is_numeric($debit) && floatval($debit) > 0) {
			$parties[] = self::nombreFr(round(floatval($debit) / 1000000, 2)) . ' Mb/s';
		} elseif (is_string($debit) && preg_match('/^([0-9]+(?:[.,][0-9]+)?)\s*([kM])bps$/i', trim($debit), $m) && floatval(str_replace(',', '.', $m[1])) > 0) {
			$parties[] = self::nombreFr(floatval(str_replace(',', '.', $m[1]))) . ' ' . (strtolower($m[2]) == 'k' ? 'kb/s' : 'Mb/s');
		}
		return implode(' · ', $parties);
	}

	/** Nombre au format français, sans zéros inutiles (96 ; 44,1 ; 1,53) */
	private static function nombreFr($nombre) {
		$texte = rtrim(rtrim(number_format($nombre, 2, ',', ''), '0'), ',');
		return $texte === '' ? '0' : $texte;
	}

	/** Liste d'éléments d'une réponse de la bibliothèque (clé « array », ou liste directe) */
	private static function elements(array $donnees) {
		if (isset($donnees['array']) && is_array($donnees['array'])) {
			return array_values($donnees['array']);
		}
		if (isset($donnees[0]) && is_array($donnees[0])) {
			return array_values($donnees);
		}
		return array();
	}

	/**
	 * Morceaux à suivre de la file de lecture : ceux qui suivent le morceau en cours, repéré
	 * par trackIndex de getState s'il est connu et cohérent, sinon par son titre (les id de la
	 * file ne sont pas ceux de la bibliothèque).
	 *
	 * @param int $premier rang, dans la file du lecteur, du premier morceau reçu (page d'une longue file)
	 * @return array liste de array(index, titre, artiste, duree en secondes, pochette, idBiblio) ; aussi album, source, numero (chez le service, ou dans la
	 * bibliothèque ; '' si inconnu) et favori (vrai pour un fichier de la bibliothèque que le lecteur donne en favori)
	 */
	public static function normaliserFileAttente(array $donnees, $titreEnCours = '', $maximum = 20, $indexPiste = -1, $premier = 0) {
		$morceaux = array();
		foreach (self::elements($donnees) as $position => $element) {
			$duree = isset($element['duration']) ? intval($element['duration']) : 0;
			$pochette = isset($element['albumArt']) ? (string) $element['albumArt'] : '';
			$idBiblio = isset($element['databaseId']) && intval($element['databaseId']) > 0 && intval($element['sourceType'] ?? 0) === 0 ? intval($element['databaseId']) : 0;
			$source = isset($element['sourceType']) ? intval($element['sourceType']) : ($idBiblio > 0 ? 0 : -1);
			$morceaux[] = array(
				// Rang dans la file (0 = premier) : sert à lancer ce morceau au clic (lirePisteFile)
				'index' => intval($premier) + intval($position),
				'titre' => isset($element['title']) ? (string) $element['title'] : (isset($element['fileName']) ? (string) $element['fileName'] : ''),
				'artiste' => isset($element['artist']) ? (string) $element['artist'] : '',
				'duree' => $duree > 10000 ? intval(round($duree / 1000)) : $duree,
				// Seules les pochettes des hôtes autorisés sont gardées (jamais d'adresse de flux)
				'pochette' => self::imageExterneAutorisee($pochette) ? $pochette : '',
				// Fichier de la bibliothèque : sa pochette est lue sur le lecteur (getImage type 4, comme l'appli)
				'idBiblio' => $idBiblio,
				// Cœur et « + » de chaque ligne
				'album' => isset($element['album']) ? (string) $element['album'] : '', 'source' => $source,
				'numero' => $idBiblio > 0 ? (string) $idBiblio : ($source === self::SOURCE_SOUNDCLOUD && !empty($element['id']) ? self::numeroSoundcloud(intval($element['id']))
					: (isset($element['trackId']) && preg_match('/^[A-Za-z0-9]{1,40}$/', (string) $element['trackId']) === 1 ? (string) $element['trackId'] : '')),
				'favori' => !empty($element['favor']),
			);
		}
		$debut = 0;
		$titreEnCours = trim((string) $titreEnCours);
		$indexPiste = intval($indexPiste);
		if ($indexPiste >= 0 && $indexPiste < count($morceaux) && ($titreEnCours === '' || strcasecmp(trim($morceaux[$indexPiste]['titre']), $titreEnCours) == 0)) {
			$debut = $indexPiste + 1;
		} elseif ($titreEnCours !== '') {
			foreach ($morceaux as $index => $morceau) {
				if (strcasecmp(trim($morceau['titre']), $titreEnCours) == 0) {
					$debut = $index + 1;
					break;
				}
			}
		}
		return array_slice($morceaux, $debut, max(1, intval($maximum)));
	}

	/**
	 * Albums de la bibliothèque dont l'artiste correspond (sans tenir compte de la casse),
	 * sans l'album en cours, du plus récent au plus ancien.
	 *
	 * @return array liste de array(id, nom, annee, pistes)
	 */
	public static function normaliserAlbums(array $donnees, $artiste, $albumEnCours = '') {
		$artiste = mb_strtolower(trim((string) $artiste));
		$albumEnCours = mb_strtolower(trim((string) $albumEnCours));
		$albums = array();
		foreach (self::elements($donnees) as $element) {
			$nom = isset($element['name']) ? (string) $element['name'] : '';
			$artisteAlbum = mb_strtolower(trim(isset($element['artist']) ? (string) $element['artist'] : ''));
			if ($nom === '' || ($artiste !== '' && $artisteAlbum !== '' && strpos($artisteAlbum, $artiste) === false && strpos($artiste, $artisteAlbum) === false)) {
				continue;
			}
			if ($albumEnCours !== '' && mb_strtolower(trim($nom)) === $albumEnCours) {
				continue;
			}
			$albums[] = array(
				'id' => isset($element['id']) ? intval($element['id']) : 0,
				'nom' => $nom,
				'annee' => isset($element['pubDate']) ? (string) $element['pubDate'] : '',
				'pistes' => isset($element['count']) ? intval($element['count']) : 0,
			);
		}
		usort($albums, function ($a, $b) {
			return strcmp($b['annee'], $a['annee']);
		});
		return $albums;
	}

	/**
	 * Styles de l'écran (VU-mètres ou spectre) : réponse { data: [...], currentIndex }.
	 * @return array liste de array(index, nom, actif)
	 */
	public static function normaliserStyles(array $donnees) {
		$styles = array();
		$actuel = isset($donnees['currentIndex']) ? intval($donnees['currentIndex']) : -1;
		$liste = isset($donnees['data']) && is_array($donnees['data']) ? array_values($donnees['data']) : array();
		foreach ($liste as $position => $style) {
			// Liste de simples libellés (couleurs de la molette sur certains firmwares) : index = rang
			if (is_string($style) && trim($style) !== '') {
				$styles[] = array('index' => $position, 'nom' => trim($style), 'actif' => ($position === $actuel));
				continue;
			}
			if (!is_array($style)) {
				continue;
			}
			$index = isset($style['index']) ? intval($style['index']) : $position;
			$nom = '';
			foreach (array('title', 'name', 'tag') as $cle) {
				if (isset($style[$cle]) && trim((string) $style[$cle]) !== '') {
					$nom = trim((string) $style[$cle]);
					break;
				}
			}
			if ($nom === '') {
				continue;
			}
			$styles[] = array('index' => $index, 'nom' => $nom, 'actif' => ($index === $actuel));
		}
		return $styles;
	}

	/**
	 * État de l'écran d'après getPowerOption : l'action « screen » s'appelle « Éteindre l'écran »
	 * quand l'écran est allumé. Renvoie null si la réponse ne permet pas de conclure.
	 */
	public static function ecranAllume(array $donnees) {
		$liste = isset($donnees['data']) && is_array($donnees['data']) ? $donnees['data'] : array();
		foreach ($liste as $option) {
			if (!is_array($option) || !isset($option['tag']) || $option['tag'] !== 'screen') {
				continue;
			}
			foreach (array('isOn', 'isOpen', 'enabled', 'checked') as $cle) {
				if (array_key_exists($cle, $option)) {
					return !empty($option[$cle]);
				}
			}
			// Libellés comparés sans accents ni majuscules (le DMP-A10 écrit « Ecran éteint » / « Ecran allumé »)
			$nom = self::sansAccents(isset($option['name']) ? (string) $option['name'] : '');
			foreach (array('eteindre l\'ecran', 'ecran eteint', 'screen off', 'turn off screen', 'bildschirm aus') as $libelle) {
				if (strpos($nom, $libelle) !== false) {
					return true;
				}
			}
			foreach (array('allumer l\'ecran', 'ecran allume', 'screen on', 'turn on screen', 'bildschirm an') as $libelle) {
				if (strpos($nom, $libelle) !== false) {
					return false;
				}
			}
		}
		return null;
	}

	/** Texte en minuscules sans accents (« Écran éteint » → « ecran eteint »), pour comparer des libellés du lecteur */
	public static function sansAccents($texte) {
		$texte = mb_strtolower((string) $texte, 'UTF-8');
		return strtr($texte, array('à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
			'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u', 'ÿ' => 'y', 'ñ' => 'n', '’' => '\''));
	}

	/**
	 * Icône du sprite des services (evs-svc-…) d'un service de streaming.
	 * Par nom d'application si on le connaît (fenêtre des services), sinon d'après l'origine
	 * de la lecture en cours (« Qobuz »). Chaîne vide si le service n'a pas encore d'icône :
	 * on garde alors le logo servi par le lecteur.
	 *
	 * @param string $paquet nom d'application Android (com.qobuz.music) ou chaîne vide
	 * @param string $origine origine de la lecture, utilisée si $paquet est vide
	 * @return string identifiant du symbole ou chaîne vide
	 */
	public static function symboleService($paquet, $origine = '') {
		$paquet = (string) $paquet;
		if ($paquet !== '') {
			return isset(self::ICONES_SERVICES[$paquet]) ? self::ICONES_SERVICES[$paquet] : '';
		}
		$texte = mb_strtolower(trim((string) $origine));
		if ($texte === '') {
			return '';
		}
		foreach (self::REGLES_ICONES_SERVICES as $icone => $mots) {
			foreach ($mots as $mot) {
				if (strpos($texte, $mot) !== false) {
					return $icone;
				}
			}
		}
		return '';
	}

	/**
	 * Services de la fenêtre « Services », en trois groupes :
	 * - installes : services du catalogue Eversolo installés (appStatus 0 = installé, 2 = mise à jour disponible : maj vrai) ;
	 * - eversolo : applications Eversolo installées (Mes favoris, Listen at Will, CD Player) ;
	 * - nonInstalles : services du catalogue absents du lecteur (appStatus 1), affichés grisés.
	 * Les applications système ne sont pas proposées. Chaque groupe est trié par nom.
	 *
	 * @param array $catalogue réponse de getStreamMediaAppList
	 * @param array|null $applis réponse de getApps (null si illisible : on se fie à appStatus)
	 * @return array installes, eversolo, nonInstalles : listes de array(paquet, nom, icone, maj)
	 */
	public static function classerServices(array $catalogue, $applis = null) {
		$installes = null;
		if (is_array($applis) && isset($applis['apps']) && is_array($applis['apps'])) {
			$installes = array();
			foreach ($applis['apps'] as $appli) {
				if (is_array($appli) && isset($appli['packageName']) && (!isset($appli['isCanOpen']) || !empty($appli['isCanOpen']))) {
					$installes[(string) $appli['packageName']] = isset($appli['label']) ? (string) $appli['label'] : '';
				}
			}
		}
		$groupes = array('installes' => array(), 'eversolo' => array(), 'nonInstalles' => array());
		$liste = isset($catalogue['data']) && is_array($catalogue['data']) ? $catalogue['data'] : array();
		foreach ($liste as $appli) {
			if (!is_array($appli) || !isset($appli['packageName']) || !self::paquetValide((string) $appli['packageName'])) {
				continue;
			}
			$paquet = (string) $appli['packageName'];
			$statutAppli = isset($appli['appStatus']) ? intval($appli['appStatus']) : 1;
			$installe = ($installes !== null) ? isset($installes[$paquet]) : ($statutAppli != 1);
			$icone = isset($appli['iconUrl']) ? (string) $appli['iconUrl'] : '';
			$groupes[$installe ? 'installes' : 'nonInstalles'][$paquet] = array(
				'paquet' => $paquet,
				'nom' => isset($appli['title']) && trim((string) $appli['title']) !== '' ? trim((string) $appli['title']) : $paquet,
				'icone' => self::imageExterneAutorisee($icone) ? $icone : '',
				'maj' => $installe && $statutAppli == 2,
			);
		}
		// Applications Eversolo : seulement si getApps les liste (absentes du catalogue des services)
		if ($installes !== null) {
			foreach (self::APPLIS_EVERSOLO as $paquet => $nom) {
				if (isset($installes[$paquet])) {
					$groupes['eversolo'][$paquet] = array('paquet' => $paquet, 'nom' => $nom, 'icone' => '', 'maj' => false);
				}
			}
		}
		foreach ($groupes as $cle => $services) {
			uasort($services, function ($a, $b) {
				return strcasecmp($a['nom'], $b['nom']);
			});
			$groupes[$cle] = array_values($services);
		}
		return $groupes;
	}

	/**
	 * Services intégrés au lecteur, en deux groupes : streaming et radio, dans l'ordre du lecteur.
	 * La bibliothèque (local) n'est pas proposée. configure : un compte est enregistré sur le lecteur
	 * (présent dans la réponse ignoreLogin=0 ; tous configurés si cette réponse manque).
	 *
	 * @param array $tous réponse de getSearchMusicPlatformList avec ignoreLogin=1
	 * @param array|null $configures réponse avec ignoreLogin=0 (null si illisible)
	 * @return array streaming, radio : listes de array(tag, nom, icone (nom d'image du lecteur), configure)
	 */
	public static function normaliserPlateformes(array $tous, $configures = null) {
		$tagsConfigures = null;
		if (is_array($configures) && isset($configures['data']) && is_array($configures['data'])) {
			$tagsConfigures = array();
			foreach ($configures['data'] as $p) {
				if (is_array($p) && isset($p['tag'])) {
					$tagsConfigures[(string) $p['tag']] = true;
				}
			}
		}
		$groupes = array('streaming' => array(), 'radio' => array(), 'podcast' => array());
		$vus = array();
		foreach ((isset($tous['data']) && is_array($tous['data'])) ? $tous['data'] : array() as $p) {
			if (!is_array($p) || !isset($p['tag']) || !preg_match('/^[A-Za-z0-9_]{1,40}$/', (string) $p['tag'])) {
				continue;
			}
			$tag = (string) $p['tag'];
			if ($tag === 'local' || isset($vus[$tag])) {
				continue;
			}
			$vus[$tag] = true;
			// Icône : seul le nom d'image (eversolotrack10.png) est gardé, relu ensuite sur le lecteur par le relais
			$icone = '';
			$requete = isset($p['iconUrl']) ? parse_url((string) $p['iconUrl'], PHP_URL_QUERY) : null;
			if (is_string($requete)) {
				parse_str($requete, $params);
				if (isset($params['iconName']) && self::nomIconeReglageValide($params['iconName'])) {
					$icone = (string) $params['iconName'];
				}
			}
			// Les podcasts (Podcast, Spreaker) ne sont plus rangés avec le streaming
			$groupes[self::typeService($tag)][] = array(
				'tag' => $tag,
				'nom' => isset($p['title']) && trim((string) $p['title']) !== '' ? trim((string) $p['title']) : $tag,
				'icone' => $icone,
				'configure' => ($tagsConfigures === null) || isset($tagsConfigures[$tag]),
			);
		}
		return $groupes;
	}

	/**
	 * Transforme la réponse de getInputAndOutputList.
	 *
	 * Les index utilisés par l'API sont : la position dans la liste complète pour les
	 * entrées, la position parmi les sorties activées pour les sorties.
	 *
	 * @return array entrees et sorties (listes de array(index, tag, nom)), entree et sortie actives (nom)
	 */
	public static function normaliserEntreesSorties(array $donnees) {
		$entrees = array();
		if (isset($donnees['inputData']) && is_array($donnees['inputData'])) {
			foreach (array_values($donnees['inputData']) as $index => $entree) {
				$entrees[] = array(
					'index' => $index,
					'tag' => str_replace('/', '', isset($entree['tag']) ? (string) $entree['tag'] : ''),
					'nom' => isset($entree['name']) ? (string) $entree['name'] : '',
				);
			}
		}
		$sorties = array();
		if (isset($donnees['outputData']) && is_array($donnees['outputData'])) {
			$index = 0;
			foreach ($donnees['outputData'] as $sortie) {
				if (!isset($sortie['enable']) || intval($sortie['enable']) != 1) {
					continue;
				}
				$sorties[] = array(
					'index' => $index,
					'tag' => str_replace('/', '', isset($sortie['tag']) ? (string) $sortie['tag'] : ''),
					'nom' => isset($sortie['name']) ? (string) $sortie['name'] : '',
				);
				$index++;
			}
		}
		$indexEntree = isset($donnees['inputIndex']) ? intval($donnees['inputIndex']) : -1;
		$indexSortie = isset($donnees['outputIndex']) ? intval($donnees['outputIndex']) : -1;
		return array(
			'entrees' => $entrees,
			'sorties' => $sorties,
			'entree' => isset($entrees[$indexEntree]) ? $entrees[$indexEntree]['nom'] : '',
			'sortie' => isset($sorties[$indexSortie]) ? $sorties[$indexSortie]['nom'] : '',
		);
	}

	/*     * ********************Style sonore et qualité de streaming******************** */

	/** État du style sonore d'une sortie (getMsebState) ; @param string|null $sortie étiquette de eversoloStyle::SORTIES (null : sortie active) ; @return array état réduit (eversoloStyle::normaliser) */
	public function getStyleSonore($sortie) {
		if ($sortie !== null && !eversoloStyle::sortieValide($sortie)) {
			throw new Exception('Sortie inconnue');
		}
		return eversoloStyle::normaliser($this->requete('/ZidooMusicControl/v2/getMsebState', $sortie === null ? array() : array('outputTag' => $sortie)));
	}

	/**
	 * Attend la confirmation d'une écriture asynchrone (getMsebRequestResult), 8 essais de 0,4 s au plus ; état relu si la confirmation ne le contient pas.
	 * @return array état réduit une fois enregistré ; @throws Exception refus du lecteur ou délai dépassé
	 */
	private function attendreStyle($requestId, $sortie) {
		for ($i = 0; $i < 8; $i++) {
			$r = $this->requete('/ZidooMusicControl/v2/getMsebRequestResult', array('requestId' => $requestId));
			if (!empty($r['completed'])) {
				return isset($r['data']['config']['values'], $r['data']['gain'], $r['data']['runtime']) ? eversoloStyle::normaliser($r) : $this->getStyleSonore($sortie);
			}
			usleep(400000);
		}
		throw new Exception('Le lecteur n\'a pas confirmé le réglage du style sonore');
	}

	/**
	 * Change UN paramètre du style sonore d'une sortie (setMsebConfig puis confirmation du lecteur).
	 * @param string $sortie étiquette de la sortie ; $config tableau issu de eversoloStyle::configurer ; @return array état réduit
	 */
	public function ecrireStyleSonore($sortie, array $config) {
		if (!eversoloStyle::sortieValide($sortie) || count($config) !== 1 || !in_array(key($config), array('enabled', 'mode', 'range', 'manualGainDb', 'values'), true)) {
			throw new Exception('Réglage de style sonore refusé');
		}
		$id = eversoloStyle::idRequete();
		$this->requete('/ZidooMusicControl/v2/setMsebConfig', array('config' => json_encode($config), 'outputTag' => $sortie, 'requestId' => $id));
		return $this->attendreStyle($id, $sortie);
	}

	/** Remet le style sonore d'une sortie à zéro (resetMsebConfig, JAMAIS la réinitialisation usine) ; @return array état réduit */
	public function reinitialiserStyleSonore($sortie) {
		if (!eversoloStyle::sortieValide($sortie)) {
			throw new Exception('Sortie inconnue');
		}
		$id = eversoloStyle::idRequete();
		$this->requete('/ZidooMusicControl/v2/resetMsebConfig', array('outputTag' => $sortie, 'requestId' => $id));
		return $this->attendreStyle($id, $sortie);
	}

	/** Qualités de streaming d'un service (getMusicStreamQuality) ; @return array liste et rang choisi (eversoloStyle::normaliserQualites) */
	public function getQualitesStreaming($service) {
		if (!eversoloStyle::formeQualite($service)) {
			throw new Exception('Service inconnu');
		}
		return eversoloStyle::normaliserQualites($this->requete('/ZidooMusicControl/v2/getMusicStreamQuality', array('id' => $service)));
	}

	/** Choisit la qualité de streaming d'un service (setAirAbleStreamQuality) ; @param string $qualite valeur annoncée par le lecteur pour ce service */
	public function choisirQualiteStreaming($service, $qualite) {
		if (!eversoloStyle::formeQualite($service) || !eversoloStyle::formeQualite($qualite)) {
			throw new Exception('Qualité refusée');
		}
		return $this->requete('/ZidooMusicControl/v2/setAirAbleStreamQuality', array('id' => $service, 'quality' => $qualite));
	}
}

/** Changement d'écran interrompu par une demande plus récente (voir eversoloApi::allerEcran) */
class eversoloEcranAnnule extends Exception {
}
