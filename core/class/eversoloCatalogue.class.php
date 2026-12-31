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
 * Catalogues publics lus par Jeedom, sans compte ni jeton : émissions de Spreaker (api.spreaker.com), recherche
 * d'Apple (itunes.apple.com), catalogue de Deezer (api.deezer.com, voir eversoloRecherche) et description d'un lien SoundCloud (soundcloud.com/oembed). Fonctions sans état, réponses gardées en cache Jeedom. Le navigateur n'envoie que des mots
 * et des identifiants numériques : les adresses sont toujours construites ici.
 */
class eversoloCatalogue {
	const SPREAKER_API = 'https://api.spreaker.com/v2';
	const APPLE_API = 'https://itunes.apple.com';
	const SOUNDCLOUD_OEMBED = 'https://soundcloud.com/oembed';
	/** Durées de cache (s) : catégories 24 h, recherches et listes 1 h */
	const CACHE_CATEGORIES = 86400;
	const CACHE_LISTE = 3600;
	/** Taille maximum d'une réponse, délai (s), émissions Spreaker par page, résultats demandés à Apple */
	const REPONSE_MAX = 4194304;
	const DELAI = 10;
	const SPREAKER_PAGE = 20;
	const APPLE_MAX = 100;
	/** Types de la recherche Apple : mode => entité de l'API */
	const APPLE_MODES = array('albums' => 'album', 'artistes' => 'musicArtist', 'titres' => 'song');
	/** Noms français des catégories de Spreaker (l'API ne les donne qu'en anglais, italien et espagnol) */
	const CATEGORIES_FR = array(
		'arts' => 'Arts', 'business' => 'Affaires', 'comedy' => 'Humour', 'education' => 'Éducation', 'fiction' => 'Fiction', 'government' => 'Institutions',
		'health & fitness' => 'Santé et forme', 'health' => 'Santé', 'history' => 'Histoire', 'kids & family' => 'Enfants et famille', 'leisure' => 'Loisirs', 'music' => 'Musique',
		'news' => 'Actualités', 'news & information' => 'Actualités', 'religion & spirituality' => 'Religion et spiritualité', 'science' => 'Sciences', 'science & medicine' => 'Sciences et médecine',
		'society & culture' => 'Société et culture', 'sports' => 'Sport', 'sports & recreation' => 'Sport', 'technology' => 'Technologie', 'true crime' => 'Affaires criminelles',
		'tv & film' => 'Télévision et cinéma', 'games & hobbies' => 'Jeux et loisirs', 'entertainment' => 'Divertissement',
	);

	/**
	 * Lit une réponse JSON d'un des catalogues (cache Jeedom). @param string $url adresse construite par le plugin ; int $duree durée du cache (s)
	 * @return array ; @throws Exception hôte non prévu, trop de demandes ou réponse illisible
	 */
	public static function lire($url, $duree) {
		$deezer = strpos($url, eversoloRecherche::DEEZER_API . '/') === 0;
		if (!$deezer && strpos($url, self::SPREAKER_API . '/') !== 0 && strpos($url, self::APPLE_API . '/') !== 0 && strpos($url, self::SOUNDCLOUD_OEMBED . '?') !== 0) {
			throw new Exception('Adresse refusée');
		}
		$cle = 'eversolo::catalogue::' . sha1($url);
		$enCache = class_exists('cache') ? cache::byKey($cle)->getValue(null) : null;
		if (is_array($enCache)) {
			return $enCache;
		}
		try {
			$r = eversoloPodcast::telecharger($url, self::REPONSE_MAX, self::DELAI);
		} catch (Exception $e) {
			// SoundCloud : 404 pour un lien inconnu ou privé, 403 si l'auteur interdit d'en donner la description
			if (strpos($url, self::SOUNDCLOUD_OEMBED) === 0 && preg_match('/HTTP (?:401|403|404)$/', $e->getMessage()) === 1) {
				throw new Exception('SoundCloud ne reconnaît pas ce lien : titre supprimé, privé ou réservé par son auteur');
			}
			// Les services limitent le nombre de demandes (Apple : environ 20 par minute)
			if (preg_match('/HTTP (?:403|429)$/', $e->getMessage()) === 1) {
				throw new Exception('Trop de recherches à la suite : réessayez dans une minute');
			}
			throw $e;
		}
		$donnees = json_decode($r['corps'], true);
		if (!is_array($donnees)) {
			throw new Exception('Réponse illisible');
		}
		// Deezer répond 200 avec une erreur : 4 = trop de demandes, 800 = rien à cette adresse
		if ($deezer && isset($donnees['error'])) {
			throw new Exception(intval($donnees['error']['code'] ?? 0) === 4 ? 'Trop de recherches à la suite : réessayez dans une minute' : 'Introuvable dans le catalogue');
		}
		if (class_exists('cache')) {
			cache::set($cle, $donnees, $duree);
		}
		return $donnees;
	}

	/** Texte de recherche nettoyé (60 caractères au plus) ; '' s'il a moins de deux lettres */
	public static function texteRecherche($texte) {
		$texte = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $texte)), 0, 60);
		return mb_strlen($texte) < 2 ? '' : $texte;
	}

	/*     * ********************Spreaker******************** */

	/** Catégories principales de Spreaker, noms en français ; @return array liste de array(id, nom), triée */
	public static function spreakerCategories() {
		return self::normaliserCategories(self::lire(self::SPREAKER_API . '/show-categories', self::CACHE_CATEGORIES));
	}

	/** Catégories d'une réponse de Spreaker : premier niveau seulement ; @return array liste de array(id, nom), triée */
	public static function normaliserCategories($brut) {
		$liste = array();
		foreach (isset($brut['response']['categories']) && is_array($brut['response']['categories']) ? $brut['response']['categories'] : array() as $c) {
			if (!is_array($c) || empty($c['category_id']) || empty($c['name']) || (isset($c['level']) && intval($c['level']) !== 1)) {
				continue;
			}
			$nom = eversoloPodcast::texteBrut($c['name'], 60);
			$cle = mb_strtolower($nom);
			$liste[] = array('id' => intval($c['category_id']), 'nom' => isset(self::CATEGORIES_FR[$cle]) ? self::CATEGORIES_FR[$cle] : $nom);
		}
		usort($liste, function ($a, $b) { return strcoll(self::sansAccent($a['nom']), self::sansAccent($b['nom'])); });
		return $liste;
	}

	/** Nom sans accent, en minuscules, pour le tri */
	private static function sansAccent($nom) {
		return strtr(mb_strtolower($nom), array('é' => 'e', 'è' => 'e', 'ê' => 'e', 'à' => 'a', 'â' => 'a', 'ç' => 'c', 'î' => 'i', 'ô' => 'o', 'û' => 'u'));
	}

	/**
	 * Une page d'émissions de Spreaker : d'une catégorie ($categorie > 0) ou d'une recherche ($texte).
	 * @param int $curseur 0 au début, puis la valeur « suivant » de la page précédente ; @return array podcasts (forme de eversoloPodcast::normaliserListe), suivant (0 : fin)
	 */
	public static function spreakerEmissions($categorie, $texte, $curseur = 0) {
		$curseur = max(0, intval($curseur));
		if (intval($categorie) > 0) {
			$url = self::SPREAKER_API . '/explore/categories/' . intval($categorie) . '/items?limit=' . self::SPREAKER_PAGE . ($curseur > 0 ? '&last_id=' . $curseur : '');
		} else {
			$url = self::SPREAKER_API . '/search?type=shows&q=' . rawurlencode($texte) . '&limit=' . self::SPREAKER_PAGE . ($curseur > 0 ? '&offset=' . $curseur : '');
		}
		return self::normaliserEmissions(self::lire($url, self::CACHE_LISTE));
	}

	/** Émissions d'une réponse de Spreaker ; le flux RSS de chaque émission suit sa forme publique ; @return array podcasts, suivant (0 : fin) */
	public static function normaliserEmissions($brut) {
		$reponse = isset($brut['response']) && is_array($brut['response']) ? $brut['response'] : array();
		$podcasts = array();
		foreach (isset($reponse['items']) && is_array($reponse['items']) ? $reponse['items'] : array() as $s) {
			$id = is_array($s) && isset($s['show_id']) ? intval($s['show_id']) : 0;
			$titre = $id > 0 && isset($s['title']) ? eversoloPodcast::texteBrut($s['title'], 160) : '';
			if ($titre === '') {
				continue;
			}
			$pochette = '';
			foreach (array('image_url', 'image_original_url') as $champ) {
				if ($pochette === '' && isset($s[$champ]) && is_string($s[$champ]) && eversoloPodcast::adressePubliqueValide($s[$champ])) {
					$pochette = $s[$champ];
				}
			}
			$feed = 'https://www.spreaker.com/show/' . $id . '/episodes/feed';
			$podcasts[] = array('cle' => eversoloPodcast::cle($feed), 'feed' => $feed, 'idApple' => '', 'titre' => $titre,
				'auteur' => isset($s['author']['fullname']) ? eversoloPodcast::texteBrut($s['author']['fullname'], 120) : '',
				'description' => isset($s['description']) ? eversoloPodcast::texteBrut($s['description'], 300) : '', 'pochette' => $pochette, 'abonne' => false, 'date' => '');
		}
		// Page suivante : seul le nombre utile de next_url est gardé (offset ou last_id), jamais l'adresse
		$suivant = 0;
		if (count($podcasts) > 0 && !empty($reponse['next_url']) && preg_match('/[?&](?:offset|last_id)=([0-9]{1,12})(?:&|$)/', (string) $reponse['next_url'], $m) === 1) {
			$suivant = intval($m[1]);
		}
		return array('podcasts' => $podcasts, 'suivant' => $suivant);
	}

	/** Le flux est-il celui d'une émission de Spreaker ? (historique du lecteur) @return bool */
	public static function fluxSpreaker($feed) {
		return preg_match('/(?:^|\.)spreaker\.com$/i', (string) parse_url((string) $feed, PHP_URL_HOST)) === 1;
	}

	/*     * ********************SoundCloud******************** */

	/**
	 * Adresse SoundCloud contenue dans un texte collé (lien seul ou message de partage), reconstruite sans ses paramètres.
	 * @param string $texte ; @return string '' si le texte ne contient pas de lien SoundCloud ; @throws Exception lien privé (son adresse contient un jeton)
	 */
	public static function adresseSoundcloud($texte) {
		if (preg_match('~(?<![\w.@/-])(?:https?://)?(on\.|www\.|m\.)?soundcloud\.com/([\w/-]+)~i', mb_substr((string) $texte, 0, 2000), $m) !== 1) {
			return '';
		}
		$parties = array_values(array_filter(explode('/', $m[2]), 'strlen'));
		if (count($parties) === 0) {
			return '';
		}
		if (strtolower($m[1]) === 'on.') {
			return 'https://on.soundcloud.com/' . $parties[0];
		}
		if (count($parties) > 2 && preg_match('/^s-\w{4,}$/', end($parties)) === 1) {
			throw new Exception('Ce lien est privé : seuls les titres et playlists publics peuvent être lancés');
		}
		return 'https://soundcloud.com/' . implode('/', array_slice($parties, 0, 3));
	}

	/** Playlist publique d'où un titre a été ouvert, donnée par son adresse (« ?in=auteur/sets/liste ») ; @param string $texte texte collé ; @return string adresse de la playlist, '' sinon */
	public static function playlistDuLien($texte) {
		return preg_match('~soundcloud\.com/[\w/-]+\?(?:[^\s#]*&)?in=([\w-]+)(?:/|%2F)sets(?:/|%2F)([\w-]+)(?![\w/%-])~i', mb_substr((string) $texte, 0, 2000), $m) === 1 ? 'https://soundcloud.com/' . $m[1] . '/sets/' . $m[2] : '';
	}

	/** Titre ou playlist désigné par un lien SoundCloud (adresseSoundcloud) ; @return array élément (normaliserSoundcloud) ; @throws Exception lien inconnu, privé ou d'un artiste */
	public static function soundcloudLien($adresse) {
		return self::normaliserSoundcloud(self::lire(self::SOUNDCLOUD_OEMBED . '?format=json&url=' . rawurlencode($adresse), self::CACHE_LISTE));
	}

	/** Élément utile d'une description SoundCloud : cle (soundcloud-titre-123 ou soundcloud-playlist-123), service, genre, id (en texte : il dépasse souvent 2^31), titre, auteur, pochette ; @throws Exception ni titre ni playlist publics */
	public static function normaliserSoundcloud($brut) {
		// Le numéro n'est que dans l'adresse du lecteur intégré, encodée ; un jeton secret y désigne un contenu privé
		$html = rawurldecode(rawurldecode(isset($brut['html']) && is_string($brut['html']) ? $brut['html'] : ''));
		if (strpos($html, 'secret_token') !== false) {
			throw new Exception('Ce lien est privé : seuls les titres et playlists publics peuvent être lancés');
		}
		if (preg_match('~(?:api\.soundcloud\.com/|soundcloud:)(tracks|playlists|users)[/:](?:soundcloud:[a-z]+:)?([1-9][0-9]{0,17})(?![0-9])~', $html, $m) !== 1) {
			throw new Exception('Réponse de SoundCloud inattendue');
		}
		if ($m[1] === 'users') {
			throw new Exception('Ce lien est celui d\'un artiste : copiez plutôt le lien d\'un de ses titres ou d\'une playlist');
		}
		$texte = function ($champ) use ($brut) { return isset($brut[$champ]) && is_scalar($brut[$champ]) ? eversoloPodcast::texteBrut((string) $brut[$champ], 200) : ''; };
		$auteur = $texte('author_name');
		$titre = $texte('title');
		// SoundCloud écrit « Titre by Auteur » : l'auteur est montré à part
		$fin = ' by ' . $auteur;
		if ($auteur !== '' && mb_strlen($titre) > mb_strlen($fin) && mb_substr($titre, -mb_strlen($fin)) === $fin) {
			$titre = mb_substr($titre, 0, -mb_strlen($fin));
		}
		$genre = $m[1] === 'tracks' ? 'titre' : 'playlist';
		return array('cle' => 'soundcloud-' . $genre . '-' . $m[2], 'service' => 'soundcloud', 'genre' => $genre, 'id' => $m[2], 'titre' => $titre !== '' ? $titre : 'SoundCloud', 'auteur' => $auteur,
			'pochette' => isset($brut['thumbnail_url']) && is_string($brut['thumbnail_url']) && eversoloApi::imageExterneAutorisee($brut['thumbnail_url']) ? $brut['thumbnail_url'] : '');
	}

	/*     * ********************Apple Music******************** */

	/** Boutique Apple (pays en deux lettres) d'après une langue Jeedom (fr_FR => FR) ; FR par défaut */
	public static function pays($langue) {
		return preg_match('/^[a-z]{2}_([A-Z]{2})$/', (string) $langue, $m) === 1 ? $m[1] : 'FR';
	}

	/** Recherche Apple ; @param string $mode albums, artistes ou titres ; @return array éléments (normaliserApple) */
	public static function appleChercher($mode, $texte, $pays) {
		if (!isset(self::APPLE_MODES[$mode])) {
			throw new Exception('Recherche inconnue');
		}
		return self::normaliserApple(self::lire(self::APPLE_API . '/search?media=music&entity=' . self::APPLE_MODES[$mode] . '&country=' . $pays . '&limit=' . self::APPLE_MAX
			. '&term=' . rawurlencode($texte), self::CACHE_LISTE), $mode);
	}

	/** Albums d'un artiste, du plus récent au plus ancien ; @return array éléments (normaliserApple) */
	public static function appleAlbumsArtiste($idArtiste, $pays) {
		$albums = self::normaliserApple(self::lire(self::APPLE_API . '/lookup?id=' . intval($idArtiste) . '&entity=album&country=' . $pays . '&limit=200', self::CACHE_LISTE), 'albums');
		usort($albums, function ($a, $b) { return strcmp($b['date'], $a['date']); });
		return $albums;
	}

	/** Album et ses titres ; @return array album (élément ou null), titres (éléments, dans l'ordre du disque) */
	public static function appleAlbum($idAlbum, $pays) {
		$brut = self::lire(self::APPLE_API . '/lookup?id=' . intval($idAlbum) . '&entity=song&country=' . $pays . '&limit=200', self::CACHE_LISTE);
		$albums = self::normaliserApple($brut, 'albums');
		$titres = self::normaliserApple($brut, 'titres');
		usort($titres, function ($a, $b) { return $a['disque'] !== $b['disque'] ? $a['disque'] - $b['disque'] : $a['piste'] - $b['piste']; });
		return array('album' => count($albums) > 0 ? $albums[0] : null, 'titres' => $titres);
	}

	/**
	 * Éléments utiles d'une réponse d'Apple. albums : id, titre, artiste, date, annee, nombre, pochette ; artistes : id, titre, genre ;
	 * titres : id, titre, artiste, album, idAlbum, duree (ms), piste, disque, pochette. Un titre absent d'Apple Music (isStreamable faux) est écarté.
	 */
	public static function normaliserApple($brut, $mode) {
		$liste = array();
		$vus = array();
		$texte = function (array $r, $champ) {
			return isset($r[$champ]) && is_scalar($r[$champ]) ? eversoloPodcast::texteBrut((string) $r[$champ], 200) : '';
		};
		foreach (isset($brut['results']) && is_array($brut['results']) ? $brut['results'] : array() as $r) {
			$genre = is_array($r) && isset($r['wrapperType']) ? (string) $r['wrapperType'] : '';
			$e = null;
			// Pochette : seulement un hôte d'images déjà admis par le relais, en 600 px (format demandé dans l'adresse)
			$pochette = isset($r['artworkUrl100']) && eversoloApi::imageExterneAutorisee($r['artworkUrl100']) ? preg_replace('#/\d+x\d+(bb|cc)?\.(jpg|png|webp)$#', '/600x600bb.jpg', (string) $r['artworkUrl100']) : '';
			if ($mode === 'artistes' && $genre === 'artist' && !empty($r['artistId'])) {
				$e = array('id' => intval($r['artistId']), 'titre' => $texte($r, 'artistName'), 'genre' => $texte($r, 'primaryGenreName'));
			} elseif ($mode === 'albums' && $genre === 'collection' && !empty($r['collectionId'])) {
				$e = array('id' => intval($r['collectionId']), 'titre' => $texte($r, 'collectionName'), 'artiste' => $texte($r, 'artistName'), 'date' => substr($texte($r, 'releaseDate'), 0, 10),
					'annee' => substr($texte($r, 'releaseDate'), 0, 4), 'nombre' => isset($r['trackCount']) ? intval($r['trackCount']) : 0, 'pochette' => $pochette);
			} elseif ($mode === 'titres' && $genre === 'track' && (!isset($r['kind']) || $r['kind'] === 'song') && !empty($r['trackId']) && !empty($r['collectionId']) && (!isset($r['isStreamable']) || $r['isStreamable'])) {
				$e = array('id' => intval($r['trackId']), 'titre' => $texte($r, 'trackName'), 'artiste' => $texte($r, 'artistName'), 'album' => $texte($r, 'collectionName'), 'idAlbum' => intval($r['collectionId']),
					'duree' => isset($r['trackTimeMillis']) ? intval($r['trackTimeMillis']) : 0, 'piste' => isset($r['trackNumber']) ? intval($r['trackNumber']) : 0,
					'disque' => isset($r['discNumber']) ? intval($r['discNumber']) : 1, 'pochette' => $pochette);
			}
			if ($e === null || $e['titre'] === '' || isset($vus[$e['id']])) {
				continue;
			}
			$vus[$e['id']] = true;
			$liste[] = $e;
		}
		return $liste;
	}

	/** Durée d'un titre : « 4:14 » ; '' si inconnue ; @param int $ms */
	public static function dureeTitre($ms) {
		$s = intval(round(intval($ms) / 1000));
		return $s > 0 ? intval($s / 60) . ':' . sprintf('%02d', $s % 60) : '';
	}
}
