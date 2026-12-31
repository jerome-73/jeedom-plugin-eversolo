<?php
/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Jeedom is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
 */

/**
 * Recherche dans les services de streaming (table SERVICES) et dans SoundCloud. Albums, artistes et titres viennent du catalogue public de Deezer
 * (api.deezer.com). Le numéro d'un album chez le service est celui du catalogue (Deezer), ou se trouve par le moteur de recherche Tavily (api.tavily.com, clé gratuite
 * propre à l'utilisateur) ou par son code-barres (Qobuz). SoundCloud : adresses trouvées par Tavily, puis décrites par SoundCloud (oembed). Aucune page de ces services n'est lue.
 */
class eversoloRecherche {
	const DEEZER_API = 'https://api.deezer.com';
	const TAVILY_API = 'https://api.tavily.com';
	/** Clé de configuration du plugin qui garde la clé Tavily, chiffrée par Jeedom */
	const CONFIG_CLE = 'cleRecherche';
	/** Types de la recherche Deezer : mode => objet de l'API ; résultats demandés (maximum de l'API) */
	const DEEZER_MODES = array('albums' => 'album', 'artistes' => 'artist', 'titres' => 'track');
	const DEEZER_MAX = 100;
	/** Pochette d'un titre Bluetooth : résultats demandés, et mots qui désignent un autre enregistrement */
	const POCHETTE_MAX = 25;
	const ENREGISTREMENTS = array('live', 'remix', 'acoustic', 'acoustique', 'demo', 'instrumental', 'karaoke');
	/** Moteur web : délai (s), résultats demandés, taille maximum d'une réponse, durée de garde d'une recherche (s) */
	const DELAI = 20;
	const WEB_MAX = 20;
	const REPONSE_MAX = 2097152;
	const CACHE_WEB = 3600;
	/** Pochettes publiques de Qobuz : /<2 derniers signes du numéro>/<les 2 d'avant>/<numéro>_50.jpg ; elles existent si, et seulement si, l'album existe */
	const QOBUZ_POCHETTES = 'https://static.qobuz.com/images/covers';
	/** Durées (s) pendant lesquelles un album trouvé, un album absent et un code-barres restent connus ; nombre d'entrées gardées */
	const MEMOIRE_TROUVE = 2592000;
	const MEMOIRE_ABSENT = 604800;
	/** Numéro trouvé par le moteur web : gardé un an, pour ne pas dépenser une autre recherche */
	const MEMOIRE_NUMERO = 31536000;
	const MEMOIRE_MAX = 1000;
	/** Numéros trouvés par le moteur web : davantage d'entrées, car les retrouver compte dans le quota du moteur */
	const MEMOIRE_NUMEROS_MAX = 3000;
	/** Résultats SoundCloud décrits au plus */
	const SOUNDCLOUD_MAX = 12;
	/** Mots qui désignent une autre version que celle cherchée, et ceux des reprises par d'autres (écartées) */
	const VERSIONS = array('live', 'remix', 'remixes', 'remixed', 'deluxe', 'expanded', 'acoustic', 'acoustique', 'demo', 'demos', 'anniversary', 'edition', 'instrumental', 'instrumentals');
	const REPRISES = array('karaoke', 'tribute', 'covers', 'lullaby', 'hommage', 'ringtone');
	/** Premiers mots d'une adresse SoundCloud qui ne sont pas un auteur, et pages d'un auteur qui ne sont pas un titre */
	const SOUNDCLOUD_PAGES = array('discover', 'search', 'charts', 'tags', 'stream', 'upload', 'you', 'pages', 'settings', 'jobs', 'terms-of-use', 'imprint', 'people', 'groups', 'mobile', 'pro', 'apps', 'events', 'feed', 'messages', 'notifications', 'signin', 'login', 'logout');
	const SOUNDCLOUD_ONGLETS = array('tracks', 'albums', 'sets', 'likes', 'reposts', 'popular-tracks', 'followers', 'following', 'comments', 'spotlight', 'toptracks', 'groups');

	/*     * ********************Clé du moteur de recherche******************** */

	/** Forme d'une clé Tavily ; @return bool */
	public static function cleValide($cle) {
		return preg_match('/^[A-Za-z0-9_-]{16,200}$/', (string) $cle) === 1;
	}

	/** Clé Tavily enregistrée, déchiffrée ; jamais journalisée ni envoyée au navigateur ; @return string '' si aucune */
	public static function cle() {
		$chiffree = (string) config::byKey(self::CONFIG_CLE, 'eversolo', '');
		$cle = $chiffree !== '' && method_exists('utils', 'decrypt') ? (string) utils::decrypt($chiffree) : '';
		return self::cleValide($cle) ? $cle : '';
	}

	/** Enregistre la clé Tavily chiffrée ('' : la retire) ; @throws Exception clé mal formée, ou chiffrement de Jeedom indisponible */
	public static function garderCle($cle) {
		if ((string) $cle === '') {
			config::remove(self::CONFIG_CLE, 'eversolo');
			return;
		}
		$chiffree = self::cleValide($cle) && method_exists('utils', 'encrypt') ? (string) utils::encrypt($cle) : '';
		if ($chiffree === '' || strpos($chiffree, $cle) !== false || utils::decrypt($chiffree) !== $cle) {
			throw new Exception('Clé non enregistrée : elle est mal copiée, ou Jeedom n\'a pas pu la chiffrer');
		}
		config::save(self::CONFIG_CLE, $chiffree, 'eversolo');
	}

	/** Essaie une clé Tavily en lisant son compteur, sans dépenser de recherche ; @return array utilisees, limite (0 : inconnue) ; @throws Exception clé refusée ou service muet */
	public static function essayerCle($cle) {
		if (!self::cleValide($cle)) {
			throw new Exception('Clé vide ou mal copiée');
		}
		$r = self::demander('/usage', $cle);
		$compte = isset($r['account']) && is_array($r['account']) ? $r['account'] : array();
		$propre = isset($r['key']) && is_array($r['key']) ? $r['key'] : array();
		// Limite propre à la clé si elle en a une, sinon celle du compte
		return !empty($propre['limit']) ? array('utilisees' => intval($propre['usage'] ?? 0), 'limite' => intval($propre['limit']))
			: array('utilisees' => intval($compte['plan_usage'] ?? ($propre['usage'] ?? 0)), 'limite' => intval($compte['plan_limit'] ?? 0));
	}

	/**
	 * Demande au moteur Tavily (adresse fixe, sans redirection). @param string $chemin /usage ou /search ; string $cle ; array|null $corps null : lecture (GET)
	 * @return array réponse ; @throws Exception message clair, sans la clé
	 */
	private static function demander($chemin, $cle, $corps = null) {
		$r = self::lireEnsemble(array(self::demandeWeb($chemin, $cle, $corps)))[0];
		return self::lireReponseWeb($r['code'], $r['corps']);
	}

	/** Demande à Tavily, sous la forme attendue par lireEnsemble ; @param array|null $corps null : lecture (GET) ; @return array options de curl */
	private static function demandeWeb($chemin, $cle, $corps = null) {
		return array(CURLOPT_URL => self::TAVILY_API . $chemin, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => self::DELAI, CURLOPT_HTTPHEADER => array('Authorization: Bearer ' . $cle, 'Content-Type: application/json', 'Accept: application/json'))
			+ ($corps === null ? array() : array(CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($corps)));
	}

	/** Réponse de Tavily d'après son code HTTP ; @return array ; @throws Exception message clair */
	public static function lireReponseWeb($code, $corps) {
		$messages = array(0 => 'Le moteur de recherche Tavily ne répond pas', 401 => 'Tavily refuse cette clé', 403 => 'Tavily refuse cette clé', 429 => 'Trop de recherches à la suite : réessayez dans une minute',
			432 => 'Les recherches gratuites de ce mois sont épuisées (Tavily)', 433 => 'La limite de recherches de votre compte Tavily est atteinte');
		if ($code !== 200) {
			throw new Exception($messages[$code] ?? 'Le moteur de recherche Tavily a répondu une erreur (' . intval($code) . ')', intval($code));
		}
		$r = json_decode((string) $corps, true);
		if (!is_array($r)) {
			throw new Exception('Réponse de Tavily illisible');
		}
		return $r;
	}

	/**
	 * Recherche limitée à un site (une recherche du quota mensuel, gardée 1 h). @param string $texte ; string $site domaine ; string $cle
	 * @return array liste de array(url, titre), dans l'ordre du moteur ; @throws Exception message clair
	 */
	public static function chercherWeb($texte, $site, $cle) {
		$r = self::chercherEnsemble(array($texte), $site, $cle)[0];
		if ($r instanceof Exception) {
			throw $r;
		}
		return $r;
	}

	/** Plusieurs recherches limitées à un site, faites ensemble (chercherWeb) ; @param array $textes clé => texte ; @return array clé => liste de array(url, titre), ou l'Exception qui dit pourquoi elle manque */
	private static function chercherEnsemble(array $textes, $site, $cle) {
		$memoire = function ($texte) use ($site) { return 'eversolo::web::' . sha1($site . '|' . mb_strtolower($texte)); };
		$listes = array();
		$demandes = array();
		foreach ($textes as $n => $texte) {
			$garde = cache::byKey($memoire($texte))->getValue(null);
			if (is_array($garde)) {
				$listes[$n] = $garde;
				continue;
			}
			$demandes[$n] = self::demandeWeb('/search', $cle, array('query' => (string) $texte, 'search_depth' => 'basic', 'topic' => 'general', 'country' => 'france', 'max_results' => self::WEB_MAX, 'include_domains' => array($site)));
		}
		foreach (self::lireEnsemble($demandes) as $n => $recu) {
			try {
				$r = self::lireReponseWeb($recu['code'], $recu['corps']);
			} catch (Exception $e) {
				$listes[$n] = $e;
				continue;
			}
			$listes[$n] = array();
			foreach (isset($r['results']) && is_array($r['results']) ? $r['results'] : array() as $x) {
				if (is_array($x) && isset($x['url']) && is_string($x['url']) && strlen($x['url']) < 500) {
					$listes[$n][] = array('url' => $x['url'], 'titre' => isset($x['title']) && is_string($x['title']) ? mb_substr($x['title'], 0, 200) : '');
				}
			}
			cache::set($memoire($textes[$n]), $listes[$n], self::CACHE_WEB);
		}
		return $listes;
	}

	/**
	 * Services dont un album se lance par son numéro public (eversoloApi::lancerNumero), par nom interne du lecteur. nom ; source : numéro de source de leurs titres dans la file ;
	 * numero : forme du numéro d'un album ; site et adresse : où le moteur web trouve ce numéro (groupes numero, et nom ou pays s'ils existent). Sans site, le numéro du
	 * catalogue est celui du service (Deezer) : ni moteur web, ni clé. Un service ajouté ici a aussitôt sa fenêtre de recherche.
	 */
	const SERVICES = array(
		'qobuz' => array('nom' => 'Qobuz', 'source' => 10, 'numero' => '[A-Za-z0-9]{6,24}', 'site' => 'qobuz.com',
			'adresse' => '~^https?://(?:www|open|play)\.qobuz\.com/(?:(?<pays>[a-z]{2}-[a-z]{2})/)?album/(?:(?<nom>[^/?#]+)/)?(?<numero>[A-Za-z0-9]{8,24})/?(?:[?#]|$)~'),
		'deezer' => array('nom' => 'Deezer', 'source' => 17, 'numero' => '[1-9][0-9]{0,14}', 'site' => ''),
		'tidal' => array('nom' => 'TIDAL', 'source' => 9, 'numero' => '[1-9][0-9]{0,14}', 'site' => 'tidal.com',
			'adresse' => '~^https?://(?:www\.|listen\.)?tidal\.com/(?:browse/)?album/(?:(?<nom>[^/?#]+)/)?(?<numero>[1-9][0-9]{0,14})(?:/u)?/?(?:[?#]|$)~'),
		'highresaudio' => array('nom' => 'HIGHRESAUDIO', 'source' => 12, 'numero' => '[A-Za-z0-9]{4,24}', 'site' => 'highresaudio.com',
			'adresse' => '~^https?://(?:www\.)?highresaudio\.com/(?:[a-z]{2}/)?album/view/(?<numero>[A-Za-z0-9]{4,24})(?:/(?<nom>[^/?#]+))?/?(?:[?#]|$)~'),
	);

	/**
	 * Services où une playlist publique se cherche et se lance par son numéro (essais). site et adresse : où le moteur web trouve ce numéro (groupes
	 * numero, et nom ou pays s'ils existent) ; sans site : recherche du catalogue de Deezer, sans clé. Amazon Music : essayé, impossible par le seul numéro.
	 */
	const PLAYLISTS = array(
		'qobuz' => array('site' => 'qobuz.com', 'adresse' => '~^https?://(?:www|open|play)\.qobuz\.com/(?:[a-z]{2}-(?<pays>[a-z]{2})/)?playlists?/(?:(?<nom>[^/?#]+)/)?(?<numero>[1-9][0-9]{3,11})/?(?:[?#]|$)~'),
		'applemusic' => array('site' => 'music.apple.com', 'adresse' => '~^https?://music\.apple\.com/(?<pays>[a-z]{2})/playlist/(?:(?<nom>[^/?#]+)/)?(?<numero>pl\.[A-Za-z0-9-]{4,60})/?(?:[?#]|$)~'),
		'deezer' => array('site' => '', 'adresse' => ''),
	);
	/** Ce qui entoure le nom d'une playlist dans le titre d'une page : « Playlist X - Streaming Hi-Res - Qobuz », « X – Liste de lecture – Apple Music », « X sur Apple Music » */
	const PLAYLIST_FIN = '~(?:\s*[-–—|]\s*(?:streaming(?:\s+hi-?res)?[^-–—|]*|qobuz|apple\s?music|playlists?|liste de lecture|lista de reproducción)|\s+(?:sur|on|en|auf|su|no) (?:apple\s?music|qobuz))\s*$~iu';

	/*     * ********************Catalogue (Deezer)******************** */

	/** Identifiant de Deezer en texte (il dépasse 2^31, donc un flottant sur un PHP 32 bits) ; @return string '' s'il est invalide */
	public static function identifiant($id) {
		$id = is_float($id) ? sprintf('%.0f', $id) : (is_scalar($id) ? (string) $id : '');
		return preg_match('/^[1-9][0-9]{0,17}$/', $id) === 1 ? $id : '';
	}

	/** Recherche dans le catalogue ; @param string $mode albums, artistes ou titres ; @return array éléments (normaliser) */
	public static function chercher($mode, $texte) {
		if (!isset(self::DEEZER_MODES[$mode])) {
			throw new Exception('Recherche inconnue');
		}
		return self::normaliser(eversoloCatalogue::lire(self::DEEZER_API . '/search/' . self::DEEZER_MODES[$mode] . '?limit=' . self::DEEZER_MAX . '&q=' . rawurlencode($texte), eversoloCatalogue::CACHE_LISTE), $mode);
	}

	/**
	 * Playlists publiques d'un service (PLAYLISTS) : recherche de Deezer, ou une recherche du moteur web. @param string $langue deux lettres : ses pages passent devant ; string $cle clé Tavily (inutile pour Deezer)
	 * @return array éléments id, titre, auteur, nombre (0 : inconnu), pochette ('' : inconnue) ; @throws Exception message clair
	 */
	public static function chercherPlaylists($service, $texte, $langue, $cle) {
		if (!isset(self::PLAYLISTS[$service])) {
			throw new Exception('Recherche inconnue');
		}
		$site = self::PLAYLISTS[$service]['site'];
		return $site === '' ? self::normaliser(eversoloCatalogue::lire(self::DEEZER_API . '/search/playlist?limit=' . self::DEEZER_MAX . '&q=' . rawurlencode($texte), eversoloCatalogue::CACHE_LISTE), 'playlists')
			: self::playlistsWeb($service, self::chercherWeb((stripos($texte, 'playlist') === false ? 'playlist ' : '') . $texte, $site, $cle), $langue);
	}

	/** Playlists d'un service parmi les réponses du moteur web, sans doublon ; celles de la langue voulue d'abord, sinon dans l'ordre du moteur ; @param array $resultats liste de array(url, titre) ; @return array éléments (chercherPlaylists) */
	public static function playlistsWeb($service, array $resultats, $langue) {
		$proches = array();
		$autres = array();
		foreach ($resultats as $x) {
			if (preg_match(self::PLAYLISTS[$service]['adresse'], $x['url'], $m) !== 1) {
				continue;
			}
			$e = array('id' => $m['numero'], 'nombre' => 0, 'pochette' => '') + self::nomPlaylist($x['titre'], rawurldecode($m['nom'] ?? ''));
			if ($e['titre'] === '') {
				continue;
			}
			if (($m['pays'] ?? '') === $langue) {
				$proches += array($e['id'] => $e);
			} else {
				$autres += array($e['id'] => $e);
			}
		}
		return array_values($proches + $autres);
	}

	/**
	 * Nom et auteur d'une playlist d'après le titre de sa page (« X par Y – Apple Music », « Playlist X - Streaming Hi-Res - Qobuz »). @param string $page ; string $adresse nom écrit dans l'adresse,
	 * '' s'il manque : il dit si « par » appartient au nom ; @return array titre ('' si rien d'utilisable), auteur
	 */
	public static function nomPlaylist($page, $adresse) {
		// Marques invisibles de sens d'écriture (Apple), puis fins ajoutées par le site, une par une
		$nom = trim(preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{FEFF}]/u', '', eversoloPodcast::texteBrut($page, 200)));
		do {
			$avant = $nom;
			$nom = trim(preg_replace(self::PLAYLIST_FIN, '', $nom));
		} while ($nom !== $avant);
		$nom = trim(preg_replace('/^playlist\s+(?=\S)/iu', '', $nom));
		$mots = self::mots(str_replace('-', ' ', $adresse));
		if ($nom === '' || preg_match('~^(?:https?://|playlists?$)~i', $nom) === 1) {
			return array('titre' => $mots !== '' ? mb_strtoupper(mb_substr($mots, 0, 1)) . mb_substr($mots, 1) : '', 'auteur' => '');
		}
		if (self::mots($nom) !== $mots && preg_match('/^(.+)\s(?:par|by|von|di|door)\s(.+)$/iu', $nom, $m) === 1) {
			return array('titre' => trim($m[1]), 'auteur' => trim($m[2]));
		}
		return array('titre' => $nom, 'auteur' => '');
	}

	/** Albums d'un artiste, du plus récent au plus ancien ; @return array éléments (normaliser) */
	public static function albumsArtiste($idArtiste) {
		$albums = self::normaliser(eversoloCatalogue::lire(self::DEEZER_API . '/artist/' . self::exiger($idArtiste) . '/albums?limit=300', eversoloCatalogue::CACHE_LISTE), 'albums');
		usort($albums, function ($a, $b) { return strcmp($b['date'], $a['date']); });
		return $albums;
	}

	/** Album et ses titres ; @return array album (élément, avec son codeBarres), titres (éléments, dans l'ordre du disque) ; @throws Exception album absent */
	public static function album($idAlbum) {
		$id = self::exiger($idAlbum);
		$brut = eversoloCatalogue::lire(self::DEEZER_API . '/album/' . $id, eversoloCatalogue::CACHE_LISTE);
		$albums = self::normaliser(array('data' => array($brut)), 'albums');
		if (count($albums) === 0) {
			throw new Exception('Album introuvable');
		}
		$album = $albums[0] + array('codeBarres' => preg_match('/^[0-9]{8,14}$/', (string) ($brut['upc'] ?? '')) === 1 ? (string) $brut['upc'] : '');
		$titres = self::normaliser(eversoloCatalogue::lire(self::DEEZER_API . '/album/' . $id . '/tracks?limit=300', eversoloCatalogue::CACHE_LISTE), 'titres', $album);
		usort($titres, function ($a, $b) { return $a['disque'] !== $b['disque'] ? $a['disque'] - $b['disque'] : $a['piste'] - $b['piste']; });
		return array('album' => $album, 'titres' => $titres);
	}

	/*     * ********************Pochette et durée d'un titre connu par son nom (Bluetooth)******************** */

	/**
	 * Pochette et durée d'un titre dont on ne connaît que le nom : même titre et même artiste dans le catalogue, l'album annoncé d'abord ; à défaut, la pochette de l'album seul.
	 * @param string $titre, $artiste, $album ('' si inconnu) ; @return array image (adresse, '' si rien ne correspond vraiment), duree (s, 0 si elle n'est pas sûre) ; @throws Exception catalogue injoignable
	 */
	public static function titreParNom($titre, $artiste, $album) {
		// Premier artiste seulement : le catalogue ne trouve rien avec trop de noms
		$principal = trim(preg_split('/\s+(?:feat|ft|featuring|with)\b|[,;\/]/iu', (string) $artiste)[0]);
		$principal = $principal !== '' ? $principal : trim((string) $artiste);
		if (self::mots($titre) === '' || self::mots($principal) === '') {
			return array('image' => '', 'duree' => 0);
		}
		$chercher = function ($objet, $texte) {
			$r = eversoloCatalogue::lire(self::DEEZER_API . '/search/' . $objet . '?limit=' . self::POCHETTE_MAX . '&q=' . rawurlencode(mb_substr($texte, 0, 120)), eversoloCatalogue::CACHE_LISTE);
			return array_filter(isset($r['data']) && is_array($r['data']) ? $r['data'] : array(), 'is_array');
		};
		$choix = array();
		foreach (array_values($chercher('track', self::nomSimple($titre) . ' ' . $principal)) as $rang => $t) {
			$nom = is_scalar($t['title'] ?? null) ? (string) $t['title'] : '';
			$image = self::imageAlbum(is_array($t['album'] ?? null) ? $t['album'] : array(), $t['md5_image'] ?? '');
			if (self::memeTitre($titre, $artiste, $nom, $t['artist']['name'] ?? '')) {
				$choix[] = array(-self::memeAlbum($album, $t['album']['title'] ?? ''), self::mots($nom) === self::mots($titre) ? 0 : 1, $rang, $image, max(0, intval(is_scalar($t['duration'] ?? null) ? $t['duration'] : 0)));
			}
		}
		sort($choix);
		$duree = self::dureeSure($choix);
		$images = array_values(array_filter(array_column($choix, 3)));
		if (count($images) > 0) {
			return array('image' => $images[0], 'duree' => $duree);
		}
		foreach (self::mots($album) !== '' ? $chercher('album', self::nomCourt($album) . ' ' . $principal) : array() as $a) {
			$image = self::imageAlbum($a, $a['md5_image'] ?? '');
			if ($image !== '' && self::memeAlbum($album, $a['title'] ?? '') > 0 && self::memeArtiste($artiste, $a['artist']['name'] ?? '')) {
				return array('image' => $image, 'duree' => $duree);
			}
		}
		return array('image' => '', 'duree' => $duree);
	}

	/** Durée du titre retenu : celle du bon album ; sans album reconnu, seulement si la moitié au moins des disques du catalogue donnent la même (à 5 s près) ; @param array $choix lignes triées de titreParNom ; @return int s, 0 si elle n'est pas sûre */
	private static function dureeSure(array $choix) {
		$durees = array_values(array_filter(array_column($choix, 4)));
		if (count($durees) === 0 || ($choix[0][0] < 0 && $choix[0][4] > 0)) {
			return count($durees) === 0 ? 0 : $choix[0][4];
		}
		$proches = array_filter($durees, function ($d) use ($durees) { return abs($d - $durees[0]) <= 5; });
		return 2 * count($proches) >= count($durees) ? $durees[0] : 0;
	}

	/** Même titre, même genre d'enregistrement (concert, remix…) et même artiste ? ; @return bool */
	public static function memeTitre($titre, $artiste, $autreTitre, $autreArtiste) {
		return self::nomSimple($titre) === self::nomSimple($autreTitre) && self::version($titre) === self::version($autreTitre) && self::memeArtiste($artiste, $autreArtiste);
	}

	/**
	 * Durée la plus probable d'un titre d'après ses versions connues : la plus fréquente sur l'album annoncé, à défaut sur tous les disques ; il en faut la moitié au moins, à 3 s près.
	 * @param array $versions liste de array(album, durée en s) ; @param string $album album annoncé, '' si inconnu ; @return int s, 0 si les versions ne sont pas d'accord
	 */
	public static function dureeProbable(array $versions, $album) {
		$versions = array_filter($versions, function ($v) { return $v[1] > 0; });
		foreach (array(array_filter($versions, function ($v) use ($album) { return self::memeAlbum($album, $v[0]) > 0; }), $versions) as $groupe) {
			$durees = array_map(function ($v) { return intval(round($v[1])); }, array_values($groupe));
			sort($durees);
			$mieux = array();
			foreach ($durees as $d) {
				$proches = array_values(array_filter($durees, function ($x) use ($d) { return abs($x - $d) <= 3; }));
				$mieux = count($proches) > count($mieux) ? $proches : $mieux;
			}
			if (count($mieux) > 0 && 2 * count($mieux) >= count($durees)) {
				return $mieux[intdiv(count($mieux) - 1, 2)];
			}
		}
		return 0;
	}

	/** Titre sans invités (« feat. … »), ni parenthèses, ni version après un tiret (« - Remastered 2011 ») ; @return string mots */
	private static function nomSimple($titre) {
		$court = preg_replace(array('/\s*[(\[][^)\]]*[)\]]/u', '/\s+[-–]\s+[^-–]*\b(?:remaster(?:ed)?|version|edit|mix|remix|live|mono|stereo|acoustic|demo|instrumental)\b.*$/iu', '/\s+(?:feat|ft|featuring)\b.*$/iu'), '', (string) $titre);
		return self::mots($court) !== '' ? self::mots($court) : self::mots($titre);
	}

	/** Mots d'un titre qui désignent un autre enregistrement (en concert, remix…) : la pochette peut être tout autre ; @return array triée */
	private static function version($titre) {
		$mots = array_values(array_unique(array_intersect(explode(' ', self::mots($titre)), self::ENREGISTREMENTS)));
		sort($mots);
		return $mots;
	}

	/** Un des deux noms d'artiste contient-il l'autre (« A feat. B » et « A ») ? ; @return bool */
	private static function memeArtiste($a, $b) {
		list($a, $b) = array(self::mots(is_scalar($a) ? $a : ''), self::mots(is_scalar($b) ? $b : ''));
		return $a !== '' && $b !== '' && (strpos(" $a ", " $b ") !== false || strpos(" $b ", " $a ") !== false);
	}

	/** Même album ? ; @return int 2 : même nom, 1 : même nom sans l'édition (« Deluxe »…), 0 : non */
	private static function memeAlbum($a, $b) {
		$b = is_scalar($b) ? (string) $b : '';
		return self::mots($a) === '' || self::mots($b) === '' ? 0 : (self::mots($a) === self::mots($b) ? 2 : (self::nomCourt($a) === self::nomCourt($b) ? 1 : 0));
	}

	/** Image de 500 px d'un album du catalogue ; certains albums n'ont que l'empreinte de leur image ($empreinte) ; @return string adresse autorisée ou '' */
	private static function imageAlbum(array $album, $empreinte) {
		$image = is_string($album['cover_big'] ?? null) ? $album['cover_big'] : '';
		if ($image === '' && is_string($empreinte) && preg_match('/^[0-9a-f]{32}$/', $empreinte) === 1) {
			$image = 'https://cdn-images.dzcdn.net/images/cover/' . $empreinte . '/500x500-000000-80-0-0.jpg';
		}
		return strpos($image, 'https://') === 0 && eversoloApi::imageExterneAutorisee($image) ? $image : '';
	}

	/** Identifiant contrôlé ; @throws Exception identifiant invalide */
	private static function exiger($id) {
		$id = self::identifiant($id);
		if ($id === '') {
			throw new Exception('Identifiant invalide');
		}
		return $id;
	}

	/**
	 * Éléments utiles d'une réponse de Deezer, de même forme que eversoloCatalogue::normaliserApple (identifiants en texte). @param array|null $album album des titres,
	 * quand la réponse ne le rappelle pas ; @return array
	 */
	public static function normaliser($brut, $mode, $album = null) {
		$liste = array();
		$vus = array();
		$texte = function ($valeur) { return is_scalar($valeur) ? eversoloPodcast::texteBrut((string) $valeur, 200) : ''; };
		$image = function ($r, $champ) { return isset($r[$champ]) && is_string($r[$champ]) && eversoloApi::imageExterneAutorisee($r[$champ]) ? $r[$champ] : ''; };
		foreach (isset($brut['data']) && is_array($brut['data']) ? $brut['data'] : array() as $r) {
			$id = is_array($r) ? self::identifiant($r['id'] ?? '') : '';
			if ($id === '' || isset($vus[$id])) {
				continue;
			}
			if ($mode === 'artistes') {
				$nombre = intval($r['nb_album'] ?? 0);
				$e = array('id' => $id, 'titre' => $texte($r['name'] ?? ''), 'genre' => $nombre > 0 ? $nombre . ' ' . ($nombre > 1 ? 'albums' : 'album') : '', 'pochette' => $image($r, 'picture_medium'));
			} elseif ($mode === 'playlists') {
				$nombre = intval($r['nb_tracks'] ?? 0);
				// Une playlist vide ne se lance pas
				$e = array('id' => $id, 'titre' => $nombre > 0 ? $texte($r['title'] ?? '') : '', 'auteur' => '', 'nombre' => $nombre, 'pochette' => $image($r, 'picture_medium'));
			} elseif ($mode === 'albums') {
				$date = preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/', (string) ($r['release_date'] ?? '')) === 1 ? $r['release_date'] : '';
				$e = array('id' => $id, 'titre' => $texte($r['title'] ?? ''), 'artiste' => $texte($r['artist']['name'] ?? ''), 'date' => $date, 'annee' => substr($date, 0, 4),
					'nombre' => intval($r['nb_tracks'] ?? 0), 'pochette' => $image($r, 'cover_medium'));
			} else {
				$idAlbum = $album !== null ? $album['id'] : self::identifiant($r['album']['id'] ?? '');
				if ($idAlbum === '') {
					continue;
				}
				$e = array('id' => $id, 'titre' => $texte($r['title'] ?? ''), 'artiste' => $texte($r['artist']['name'] ?? ''), 'album' => $album !== null ? $album['titre'] : $texte($r['album']['title'] ?? ''),
					'idAlbum' => $idAlbum, 'duree' => intval($r['duration'] ?? 0) * 1000, 'piste' => intval($r['track_position'] ?? 0), 'disque' => intval($r['disk_number'] ?? 1),
					'pochette' => $album !== null ? $album['pochette'] : $image(is_array($r['album'] ?? null) ? $r['album'] : array(), 'cover_medium'));
			}
			if ($e['titre'] === '') {
				continue;
			}
			$vus[$id] = true;
			$liste[] = $e;
		}
		return $liste;
	}

	/*     * ********************Numéro d'un album chez un service******************** */

	/** Texte réduit à ses mots (minuscules, sans accent ni ponctuation), pour comparer deux noms ; @return string */
	public static function mots($texte) {
		$texte = htmlentities(html_entity_decode((string) $texte, ENT_QUOTES, 'UTF-8'), ENT_NOQUOTES, 'UTF-8');
		$texte = preg_replace(array('/&szlig;/', '/&([a-z]{1,2})(?:acute|grave|circ|uml|cedil|tilde|ring|slash|caron|lig);/i', '/&[rl]squo;|[\'’`]/u'), array('ss', '$1', ' '), $texte);
		return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower(html_entity_decode($texte, ENT_QUOTES, 'UTF-8'))));
	}

	/** Nom d'album sans ses précisions d'édition (« (Remastered) », « [Deluxe] ») ; @return string mots */
	public static function nomCourt($album) {
		$court = self::mots(preg_replace('/\s*[(\[][^)\]]*[)\]]/u', '', (string) $album));
		return $court !== '' ? $court : self::mots($album);
	}

	/**
	 * Rapproche les titres d'un album du catalogue de ceux lus sur le lecteur, dans un autre ordre : même nom (exact, puis sans précision d'édition) et durée la plus proche ; enfin
	 * le dernier restant des deux côtés s'il a la même durée. @param array $catalogue titres (id, titre, duree en ms) ; array $lus titres (titre, duree en s, piste) ; @return array id du catalogue => numéro chez le service
	 */
	public static function associerTitres(array $catalogue, array $lus) {
		$lus = array_filter($lus, function ($t) { return $t['piste'] !== ''; });
		$reste = array_column($catalogue, null, 'id');
		$r = array();
		foreach (array('mots', 'nomCourt') as $forme) {
			$paires = array();
			foreach ($reste as $id => $c) {
				foreach ($lus as $rang => $t) {
					if (self::$forme($c['titre']) === self::$forme($t['titre'])) {
						$paires[] = array(intval($c['duree']) > 0 && $t['duree'] > 0 ? abs($c['duree'] / 1000 - $t['duree']) : 9999, $id, $rang);
					}
				}
			}
			sort($paires);
			foreach ($paires as list(, $id, $rang)) {
				if (isset($reste[$id], $lus[$rang])) {
					$r[(string) $id] = $lus[$rang]['piste'];
					unset($reste[$id], $lus[$rang]);
				}
			}
		}
		if (count($reste) === 1 && count($lus) === 1 && count($r) > 0 && abs(reset($reste)['duree'] / 1000 - reset($lus)['duree']) <= 2) {
			$r[(string) key($reste)] = reset($lus)['piste'];
		}
		return $r;
	}

	/** Le texte contient-il le nom de l'album, puis ailleurs celui de l'artiste ? ; @param string $texte mots ; @return bool */
	private static function designe($texte, $artiste, $album) {
		$position = strpos(' ' . $texte . ' ', ' ' . $album . ' ');
		return $position !== false && ($artiste === '' || strpos(' ' . substr_replace(' ' . $texte . ' ', ' ', $position, strlen($album) + 2) . ' ', ' ' . $artiste . ' ') !== false);
	}

	/**
	 * Numéros de l'album cherché parmi des résultats web, du plus sûr au moins sûr. Un résultat n'est gardé que s'il nomme l'album et l'artiste, ou s'il porte le code-barres
	 * de l'album (Qobuz). @param string $service clé de SERVICES ; array $resultats chercherWeb ; array $album titre, artiste, codeBarres ; @return array numéros
	 */
	public static function numerosAlbum($service, array $resultats, array $album) {
		$artiste = self::mots($album['artiste']);
		$artiste = in_array($artiste, array('various artists', 'various', 'multi interpretes', 'compilation'), true) ? '' : $artiste;
		$court = self::nomCourt($album['titre']);
		$complet = self::mots($album['titre']);
		$codesBarres = $service === 'qobuz' ? self::numerosCodeBarres($album['codeBarres'] ?? '') : array();
		$notes = array();
		foreach (array_values($resultats) as $rang => $r) {
			if (preg_match(self::SERVICES[$service]['adresse'], $r['url'], $m) !== 1) {
				continue;
			}
			$adresse = self::mots(rawurldecode($m['nom'] ?? ''));
			$titre = self::mots($r['titre']);
			$note = 100 - 2 * $rang;
			if (in_array($m['numero'], $codesBarres, true)) {
				$note += 1000;
			} elseif ($court === '' || (!self::designe($adresse, $artiste, $court) && !self::designe($titre, $artiste, $court))) {
				continue;
			}
			$trouves = explode(' ', $adresse . ' ' . $titre);
			$voulus = explode(' ', $complet . ' ' . $artiste);
			if ($note < 1000 && count(array_diff(array_intersect(self::REPRISES, $trouves), $voulus)) > 0) {
				continue;
			}
			$note += $artiste !== '' && ($adresse === $complet . ' ' . $artiste || $adresse === $court . ' ' . $artiste) ? 40 : 0;
			$note += strpos($adresse . ' ', $court . ' ') === 0 ? 20 : 0;
			$note += ($m['pays'] ?? '') === 'fr-fr' ? 10 : 0;
			foreach (self::VERSIONS as $mot) {
				$note -= in_array($mot, $trouves, true) !== in_array($mot, $voulus, true) ? 25 : 0;
			}
			$notes[$m['numero']] = max($note, $notes[$m['numero']] ?? -1000);
		}
		arsort($notes);
		return array_map('strval', array_keys($notes));
	}

	/** Numéro d'album public contenu dans l'adresse d'une pochette Qobuz (…/covers/70/03/0884977570328_600.jpg) ; @return string '' si absent */
	public static function numeroPochette($adresse) {
		return preg_match('~^https://static\.qobuz\.com/images/covers/[^/]+/[^/]+/([A-Za-z0-9]{6,24})_~', (string) $adresse, $m) === 1 ? $m[1] : '';
	}

	/**
	 * Numéro Qobuz d'un album que le lecteur a déjà joué, lu dans la pochette de ses titres : le même que celui de l'appli Eversolo, donc le plus sûr.
	 * @param array $titres eversoloApi::normaliserMorceaux ; array $album titre, artiste ; @return string '' si le lecteur ne le connaît pas (édition exacte préférée à une autre)
	 */
	public static function numeroLecteur(array $titres, array $album) {
		$artiste = self::mots($album['artiste']);
		$complet = self::mots($album['titre']);
		$autre = '';
		foreach ($titres as $t) {
			$numero = $t['source'] === self::SERVICES['qobuz']['source'] ? self::numeroPochette($t['pochette']) : '';
			if ($numero === '' || $artiste === '' || strpos(' ' . self::mots($t['artiste']) . ' ', ' ' . $artiste . ' ') === false) {
				continue;
			}
			if (self::mots($t['album']) === $complet) {
				return $numero;
			}
			$autre = $autre === '' && self::nomCourt($t['album']) === self::nomCourt($album['titre']) ? $numero : $autre;
		}
		return $autre;
	}

	/**
	 * Numéros Qobuz possibles d'après le code-barres : écrit sur 14 chiffres et coupé à 13 (Universal), ou tel quel sur 13 chiffres. Vérifié sur 14 numéros réels sur 16 ; les autres
	 * albums de Qobuz (un peu plus de la moitié) ont un numéro en lettres et chiffres, sans rapport avec le code-barres. @return array 0 ou 2 numéros
	 */
	public static function numerosCodeBarres($codeBarres) {
		$code = preg_match('/^[0-9]{8,14}$/', (string) $codeBarres) === 1 ? ltrim((string) $codeBarres, '0') : '';
		if ($code === '' || strlen($code) > 13) {
			return array();
		}
		$code = str_pad($code, 13, '0', STR_PAD_LEFT);
		return array(substr('0' . $code, 0, 13), $code);
	}

	/** Mémoire commune aux lecteurs : 'pochettes' (numéro Qobuz => existe), 'barres' (album de Deezer => code-barres) ou 'numeros' (album de Deezer => numéro Qobuz trouvé par le moteur web) ; @return array clé => array(valeur, fin), sans les entrées périmées */
	private static function memoire($quoi) {
		$memoire = cache::byKey('eversolo::verifies::' . $quoi)->getValue(array());
		return array_filter(is_array($memoire) ? $memoire : array(), function ($e) { return is_array($e) && ($e[1] ?? 0) > time(); });
	}

	/** Ajoute des valeurs vérifiées à une mémoire (memoire), les plus récentes en premier ; une valeur false ou '' est gardée moins longtemps */
	private static function memoriser($quoi, array $valeurs) {
		if (count($valeurs) > 0) {
			$duree = $quoi === 'numeros' ? self::MEMOIRE_NUMERO : self::MEMOIRE_TROUVE;
			$neuf = array_map(function ($v) use ($duree) { return array($v, time() + ($v === false || $v === '' ? self::MEMOIRE_ABSENT : $duree)); }, $valeurs);
			cache::set('eversolo::verifies::' . $quoi, array_slice($neuf + self::memoire($quoi), 0, $quoi === 'numeros' ? self::MEMOIRE_NUMEROS_MAX : self::MEMOIRE_MAX, true));
		}
	}

	/** Ces numéros d'albums existent-ils chez Qobuz ? (leur pochette publique existe) ; @return array numéro => bool, sans ceux dont Qobuz n'a rien dit */
	public static function albumsQobuz(array $numeros) {
		$connus = self::memoire('pochettes');
		$adresses = array();
		foreach ($numeros as $n) {
			if (!isset($connus[$n]) && preg_match('/^[A-Za-z0-9]{6,24}$/', (string) $n) === 1) {
				$adresses[$n] = self::QOBUZ_POCHETTES . '/' . substr($n, -2) . '/' . substr($n, -4, 2) . '/' . $n . '_50.jpg';
			}
		}
		$codes = array_filter(array_map(function ($r) { return $r['code']; }, self::lireEnsemble($adresses, true)), function ($code) { return $code === 200 || $code === 404; });
		$neufs = array_map(function ($code) { return $code === 200; }, $codes);
		self::memoriser('pochettes', $neufs);
		return $neufs + array_map(function ($e) { return $e[0]; }, array_intersect_key($connus, array_flip($numeros)));
	}

	/** Numéro que le lecteur dit inconnu de Qobuz : ni proposé ni essayé pendant une semaine */
	public static function oublierQobuz($numero) {
		self::memoriser('pochettes', array($numero => false));
	}

	/**
	 * Numéros Qobuz trouvés par le moteur web pour des albums du catalogue : ceux déjà en mémoire et, avec une clé, ceux des autres (une recherche chacun, faites ensemble).
	 * @param array $albums éléments (id, titre, artiste) ; string $cle '' : la mémoire seulement ; string $probleme reçoit le message d'un moteur en panne ; @return array id => numéro, '' si l'album n'a pas été trouvé
	 */
	public static function numerosWeb(array $albums, $cle = '', &$probleme = '') {
		$albums = array_column($albums, null, 'id');
		$connus = array_map(function ($e) { return (string) $e[0]; }, array_intersect_key(self::memoire('numeros'), $albums));
		$textes = array();
		foreach ($cle === '' ? array() : array_diff_key($albums, $connus) as $id => $album) {
			$textes[$id] = self::texteAlbum($album);
		}
		$trouves = array();
		foreach (count($textes) > 0 ? self::chercherEnsemble($textes, self::SERVICES['qobuz']['site'], $cle) : array() as $id => $r) {
			if ($r instanceof Exception) {
				$probleme = $r->getMessage();
			} else {
				$trouves[$id] = self::numerosAlbum('qobuz', $r, $albums[$id]);
			}
		}
		// Un numéro n'est retenu que si Qobuz le connaît ; sans réponse de Qobuz, rien n'est gardé
		$existe = self::albumsQobuz(count($trouves) > 0 ? array_merge(...array_values($trouves)) : array());
		$neufs = array();
		foreach ($trouves as $id => $numeros) {
			$surs = array_values(array_filter($numeros, function ($n) use ($existe) { return $existe[$n] ?? false; }));
			if (count($surs) > 0 || count(array_diff_key(array_flip($numeros), $existe)) === 0) {
				$neufs[$id] = (string) ($surs[0] ?? '');
			}
		}
		self::memoriser('numeros', $neufs);
		// Un numéro refusé depuis par le lecteur (oublierQobuz) ne compte plus
		$refuses = self::memoire('pochettes');
		return array_map(function ($n) use ($refuses) { return ($refuses[$n][0] ?? true) === false ? '' : $n; }, $connus + $neufs);
	}

	/** Mots envoyés au moteur web pour trouver un album ; @param array $album titre, artiste ; @return string */
	public static function texteAlbum(array $album) {
		return trim($album['artiste'] . ' ' . self::nomCourt($album['titre']));
	}

	/**
	 * Codes-barres d'albums du catalogue de Deezer, lus ensemble. Deezer accepte 50 demandes par 5 secondes : les demandes refusées sont refaites une fois, après une pause.
	 * @param array $ids 40 au plus ; @return array identifiant => code-barres ('' sans code), sans les albums restés sans réponse
	 */
	public static function codesBarres(array $ids) {
		$connus = self::memoire('barres');
		$codes = array();
		$adresses = array();
		foreach ($ids as $id) {
			if (isset($connus[$id])) {
				$codes[$id] = (string) $connus[$id][0];
			} elseif (self::identifiant($id) !== '') {
				$adresses[$id] = self::DEEZER_API . '/album/' . $id;
			}
		}
		$neufs = array();
		for ($essai = 0; $essai < 2 && count($adresses) > 0; $essai++) {
			if ($essai > 0) {
				sleep(4);
			}
			$refuses = array();
			foreach (self::lireEnsemble($adresses) as $id => $r) {
				$lu = $r['code'] === 200 ? json_decode($r['corps'], true) : null;
				if (is_array($lu) && intval($lu['error']['code'] ?? 0) === 4) {
					$refuses[$id] = $adresses[$id];
				} elseif (is_array($lu)) {
					$neufs[$id] = preg_match('/^[0-9]{8,14}$/', (string) ($lu['upc'] ?? '')) === 1 ? (string) $lu['upc'] : '';
				}
			}
			$adresses = $refuses;
		}
		self::memoriser('barres', $neufs);
		return $codes + $neufs;
	}

	/**
	 * Lit plusieurs adresses à la fois (12 connexions au plus). @param array $adresses clé => adresse construite par le plugin, ou options de curl (demandeWeb) ; bool $existe true : demande seulement si l'adresse existe (HEAD)
	 * @return array clé => array(code : réponse HTTP, 0 sans réponse ; corps : texte)
	 */
	private static function lireEnsemble(array $adresses, $existe = false) {
		$lus = array();
		$poignees = array();
		$multi = curl_multi_init();
		curl_multi_setopt($multi, CURLMOPT_MAX_TOTAL_CONNECTIONS, 12);
		foreach ($adresses as $cle => $adresse) {
			$c = curl_init();
			curl_setopt_array($c, (is_array($adresse) ? $adresse : array(CURLOPT_URL => $adresse)) + array(CURLOPT_RETURNTRANSFER => true, CURLOPT_NOBODY => $existe, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => $existe ? 5 : 10, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
				CURLOPT_USERAGENT => 'Jeedom-eversolo', CURLOPT_ENCODING => '', CURLOPT_NOSIGNAL => 1));
			curl_multi_add_handle($multi, $c);
			$poignees[$cle] = $c;
		}
		do {
			$etat = curl_multi_exec($multi, $actifs);
			if ($actifs) {
				curl_multi_select($multi, 0.2);
			}
		} while ($actifs && $etat === CURLM_OK);
		foreach ($poignees as $cle => $c) {
			$corps = (string) curl_multi_getcontent($c);
			$lus[$cle] = array('code' => intval(curl_getinfo($c, CURLINFO_HTTP_CODE)), 'corps' => strlen($corps) <= self::REPONSE_MAX ? $corps : '');
			curl_multi_remove_handle($multi, $c);
			curl_close($c);
		}
		curl_multi_close($multi);
		return $lus;
	}

	/*     * ********************SoundCloud******************** */

	/** Adresses de titres et de playlists publics parmi des résultats web, sans doublon ; @param string $genre '' : tout, titre ou playlist ; @return array adresses */
	public static function adressesSoundcloud(array $resultats, $genre = '') {
		$adresses = array();
		foreach ($resultats as $r) {
			if (preg_match('~^https?://(?:www\.|m\.)?soundcloud\.com/([\w-]+)/(sets/)?([\w-]+)/?(?:[?#]|$)~i', $r['url'], $m) !== 1 || in_array(strtolower($m[1]), self::SOUNDCLOUD_PAGES, true)
				|| ($m[2] === '' && in_array(strtolower($m[3]), self::SOUNDCLOUD_ONGLETS, true)) || ($genre !== '' && ($m[2] === '') !== ($genre === 'titre'))) {
				continue;
			}
			$adresses[strtolower($m[1] . '/' . $m[2] . $m[3])] = 'https://soundcloud.com/' . $m[1] . '/' . $m[2] . $m[3];
		}
		return array_slice(array_values($adresses), 0, self::SOUNDCLOUD_MAX);
	}

	/**
	 * Titres et playlists décrits par SoundCloud, lus ensemble (cache 1 h) ; un contenu supprimé, privé ou muet est passé. @param array $adresses adressesSoundcloud
	 * @return array éléments (eversoloCatalogue::normaliserSoundcloud), dans l'ordre reçu, sans doublon
	 */
	public static function decrireSoundcloud(array $adresses) {
		$brut = array();
		$aLire = array();
		foreach ($adresses as $adresse) {
			$url = eversoloCatalogue::SOUNDCLOUD_OEMBED . '?format=json&url=' . rawurlencode($adresse);
			$garde = cache::byKey('eversolo::catalogue::' . sha1($url))->getValue(null);
			$brut[$url] = is_array($garde) ? $garde : null;
			if (!is_array($garde)) {
				$aLire[$url] = $url;
			}
		}
		foreach (self::lireEnsemble($aLire) as $url => $r) {
			$lu = $r['code'] === 200 && strlen($r['corps']) < 65536 ? json_decode($r['corps'], true) : null;
			if (is_array($lu)) {
				$brut[$url] = $lu;
				cache::set('eversolo::catalogue::' . sha1($url), $lu, eversoloCatalogue::CACHE_LISTE);
			}
		}
		$elements = array();
		foreach ($brut as $lu) {
			try {
				$e = $lu === null ? null : eversoloCatalogue::normaliserSoundcloud($lu);
				if ($e !== null) {
					$elements[$e['cle']] = $e;
				}
			} catch (Exception $e) {
				// Contenu privé ou page d'un artiste : passé
			}
		}
		return array_values($elements);
	}
}
