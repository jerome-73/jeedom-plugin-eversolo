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
 * Bibliothèque du lecteur (recherche, dossiers du NAS, ajoutés récemment, albums, artistes, compositeurs, favoris)
 * et radio Laut.fm (genres et recherche sur l'API publique api.laut.fm, lecture et favoris par le lecteur).
 * Appels relevés sur un DMP-A10.
 *
 * Sécurité : getFolders renvoie l'adresse SMB du partage avec l'identifiant et le mot de passe du NAS ; le champ « url »
 * n'est jamais lu, gardé, journalisé ni affiché. Les adresses de fichiers (uri des titres) ne sont jamais affichées.
 * Seuls des flux https de laut.fm sont envoyés au lecteur.
 */

require_once __DIR__ . '/eversoloApi.class.php';
require_once __DIR__ . '/eversoloPodcast.class.php';

class eversoloBiblio {

	/** Taille d'une page de résultats de la bibliothèque (comme l'appli) */
	const PAGE = 40;
	/** Recherche dans la bibliothèque : catégorie => adresse du lecteur */
	const RECHERCHES = array(
		'titres' => '/ZidooMusicControl/v2/searchMusic',
		'albums' => '/ZidooMusicControl/v2/searchAlbum',
		'artistes' => '/ZidooMusicControl/v2/searchArtist',
		'compositeurs' => '/ZidooMusicControl/v2/searchComposer',
	);
	/** Types d'image du lecteur (getImage) : album, artiste, titre, compositeur */
	const IMAGES = array('album' => 1, 'artiste' => 2, 'titre' => 4, 'compositeur' => 9);
	/** Tris des dossiers vus dans l'appli (0 = par nom, 2 = dossiers d'abord) */
	const TRIS_DOSSIER = array(0, 2);
	/** API publique de laut.fm (navigation : genres, stations d'un genre, recherche) */
	const LAUT_API = 'https://api.laut.fm';
	/** Taille d'une page de stations Laut.fm */
	const LAUT_PAGE = 30;
	/** Durées de cache des listes Laut.fm (s) : genres 24 h, stations 10 min */
	const LAUT_CACHE_GENRES = 86400;
	const LAUT_CACHE_STATIONS = 600;

	/**
	 * Chemin de dossier envoyé par le navigateur : absolu (« /A-E/ACDC ») ou vide (racine), sans « .. » ni caractère de contrôle.
	 * @param string $uri chemin reçu ; @return bool vrai si acceptable
	 */
	public static function cheminValide($uri) {
		$uri = (string) $uri;
		return $uri === '' || (strlen($uri) <= 600 && $uri[0] === '/' && strpos($uri, '..') === false && preg_match('/[\x00-\x1F\x7F\\\\]/', $uri) !== 1);
	}

	/**
	 * Flux Laut.fm accepté pour le lecteur : https sur stream.laut.fm (ou un sous-domaine), un seul segment de chemin.
	 * @param string $flux adresse ; @return bool
	 */
	public static function fluxLautValide($flux) {
		return preg_match('#^https://([a-z0-9-]{1,60}\.)?stream\.laut\.fm/[A-Za-z0-9_.-]{1,80}$#', (string) $flux) === 1;
	}

	/** Nom court d'une station Laut.fm (« jazz_world ») ; @param string $nom ; @return bool */
	public static function nomLautValide($nom) {
		return preg_match('/^[A-Za-z0-9_.-]{1,80}$/', (string) $nom) === 1;
	}

	/** Durée en secondes depuis des millisecondes du lecteur ; @param mixed $ms ; @return int */
	private static function secondes($ms) {
		return max(0, intval(round(intval($ms) / 1000)));
	}

	/**
	 * Titre de la bibliothèque (réponse search/getAlbumMusics/getRecentlyAddedMusics, ou « audio » d'un dossier), sans adresse de fichier.
	 * @param array $m titre brut ; @return array|null type, id, nom, detail, duree, album, image
	 */
	public static function titre(array $m) {
		if (!isset($m['id']) || intval($m['id']) <= 0) {
			return null;
		}
		$nom = isset($m['title']) && trim((string) $m['title']) !== '' ? (string) $m['title'] : (isset($m['fileName']) ? trim((string) $m['fileName'], ' .') : '');
		$artiste = isset($m['artist']) ? (string) $m['artist'] : '';
		$album = isset($m['album']) ? (string) $m['album'] : '';
		return array('type' => 'titre', 'id' => intval($m['id']), 'nom' => $nom, 'detail' => trim($artiste . ($album !== '' ? ' · ' . $album : ''), ' ·'),
			'duree' => self::secondes(isset($m['duration']) ? $m['duration'] : 0), 'album' => isset($m['albumId']) ? intval($m['albumId']) : 0,
			'qualite' => isset($m['SampleRate']) && intval($m['SampleRate']) > 0 ? round(intval($m['SampleRate']) / 1000, 1) . ' kHz' . (isset($m['extension']) ? ' · ' . strtoupper(preg_replace('/[^a-z0-9]/i', '', (string) $m['extension'])) : '') : '');
	}

	/**
	 * Album, artiste ou compositeur (id, name, artist, pubDate) ; directoryUri (chemin du NAS) n'est pas repris.
	 * @param array $e élément brut ; $type album|artiste|compositeur ; @return array|null
	 */
	public static function element(array $e, $type) {
		if (!isset($e['id']) || intval($e['id']) <= 0) {
			return null;
		}
		$nom = isset($e['name']) ? trim((string) $e['name']) : '';
		if ($nom === '') {
			return null;
		}
		$detail = '';
		if ($type === 'album') {
			$detail = trim((isset($e['artist']) ? (string) $e['artist'] : '') . (!empty($e['pubDate']) ? ' · ' . (string) $e['pubDate'] : ''), ' ·');
		}
		return array('type' => $type, 'id' => intval($e['id']), 'nom' => $nom, 'detail' => $detail);
	}

	/**
	 * Liste paginée du lecteur ramenée en lignes.
	 * @param array $r réponse {total, array[]} ; $type titre|album|artiste|compositeur ; @return array total, lignes
	 */
	public static function lignes($r, $type) {
		$lignes = array();
		foreach (is_array($r) && isset($r['array']) && is_array($r['array']) ? $r['array'] : array() as $e) {
			if (!is_array($e)) {
				continue;
			}
			$l = $type === 'titre' ? self::titre($e) : self::element($e, $type);
			if ($l !== null) {
				$lignes[] = $l;
			}
		}
		return array('total' => isset($r['total']) ? intval($r['total']) : count($lignes), 'lignes' => $lignes);
	}

	/** Type de ligne d'une catégorie de recherche ou de favoris ; @param string $cat ; @return string */
	public static function typeCategorie($cat) {
		$types = array('titres' => 'titre', 'albums' => 'album', 'artistes' => 'artiste', 'compositeurs' => 'compositeur');
		return isset($types[$cat]) ? $types[$cat] : 'titre';
	}

	/**
	 * Recherche dans la bibliothèque du lecteur.
	 * @param eversoloApi $api ; string $cat titres|albums|artistes|compositeurs ; $texte ; int $debut ; @return array total, lignes
	 */
	public static function rechercher($api, $cat, $texte, $debut = 0) {
		if (!isset(self::RECHERCHES[$cat])) {
			throw new Exception('Catégorie de recherche inconnue');
		}
		$texte = trim(mb_substr((string) $texte, 0, 80));
		if ($texte === '') {
			return array('total' => 0, 'lignes' => array());
		}
		return self::lignes($api->requete(self::RECHERCHES[$cat], array('key' => $texte, 'start' => max(0, intval($debut)), 'count' => self::PAGE)), self::typeCategorie($cat));
	}

	/**
	 * Sources de dossiers du lecteur (partages SMB, UPnP, WebDAV), SANS le champ « url » qui contient le mot de passe du NAS.
	 * @param eversoloApi $api ; @return array liste [id, nom, titres]
	 */
	public static function sources($api) {
		$sources = array();
		foreach ($api->requete('/ZidooMusicControl/v2/getFolders', array('sort' => 3)) as $s) {
			if (is_array($s) && isset($s['id']) && intval($s['id']) > 0) {
				$sources[] = array('id' => intval($s['id']), 'nom' => isset($s['name']) && trim((string) $s['name']) !== '' ? (string) $s['name'] : 'Source ' . intval($s['id']), 'titres' => isset($s['count']) ? intval($s['count']) : 0);
			}
		}
		return $sources;
	}

	/**
	 * Contenu d'un dossier d'une source : sous-dossiers (chemin, nombre d'éléments) puis titres.
	 * @param eversoloApi $api ; int $source ; string $uri chemin (vide = racine) ; int $debut ; int $tri ; @return array total, lignes
	 */
	public static function dossier($api, $source, $uri, $debut = 0, $tri = 0) {
		if (!self::cheminValide($uri)) {
			throw new Exception('Chemin refusé');
		}
		$tri = in_array(intval($tri), self::TRIS_DOSSIER, true) ? intval($tri) : 0;
		$r = $api->requete('/ZidooMusicControl/v2/getDirectoryMusics', array('id' => intval($source), 'uri' => (string) $uri, 'start' => max(0, intval($debut)), 'count' => 60, 'sort' => $tri));
		$lignes = array();
		foreach (isset($r['array']) && is_array($r['array']) ? $r['array'] : array() as $e) {
			if (!is_array($e) || !isset($e['name'])) {
				continue;
			}
			if (!empty($e['isDirectory'])) {
				$chemin = isset($e['uri']) ? (string) $e['uri'] : '';
				if (self::cheminValide($chemin) && $chemin !== '') {
					$n = isset($e['childCount']) ? intval($e['childCount']) : 0;
					$lignes[] = array('type' => 'dossier', 'id' => 0, 'nom' => (string) $e['name'], 'detail' => $n > 0 ? $n . ' ' . ($n > 1 ? 'éléments' : 'élément') : '', 'chemin' => $chemin);
				}
			} elseif (isset($e['audio']) && is_array($e['audio'])) {
				$t = self::titre($e['audio']);
				if ($t !== null) {
					$lignes[] = $t;
				}
			}
		}
		return array('total' => isset($r['total']) ? intval($r['total']) : count($lignes), 'lignes' => $lignes);
	}

	/** Albums ou titres ajoutés récemment ; @param eversoloApi $api ; string $cat albums|titres ; int $debut ; @return array total, lignes */
	public static function recents($api, $cat, $debut = 0) {
		$titres = $cat === 'titres';
		return self::lignes($api->requete($titres ? '/ZidooMusicControl/v2/getRecentlyAddedMusics' : '/ZidooMusicControl/v2/getRecentlyAddedAlbums', array('start' => max(0, intval($debut)), 'count' => self::PAGE)), $titres ? 'titre' : 'album');
	}

	/** Titres d'un album ; @param eversoloApi $api ; int $id ; int $debut ; @return array total, lignes */
	public static function titresAlbum($api, $id, $debut = 0) {
		return self::lignes($api->requete('/ZidooMusicControl/v2/getAlbumMusics', array('id' => intval($id), 'start' => max(0, intval($debut)), 'count' => 100)), 'titre');
	}

	/** Albums d'un artiste ou d'un compositeur ; @param eversoloApi $api ; string $type artiste|compositeur ; int $id ; @return array total, lignes */
	public static function albumsDe($api, $type, $id, $debut = 0) {
		$chemin = $type === 'compositeur' ? '/ZidooMusicControl/v2/getComposerAlbumList' : '/ZidooMusicControl/v2/getArtistAlbums';
		$parametres = array('id' => intval($id), 'start' => max(0, intval($debut)), 'count' => 60);
		$parametres[$type === 'compositeur' ? 'sort' : 'sortNew'] = 0;
		return self::lignes($api->requete($chemin, $parametres), 'album');
	}

	/** Favoris d'une catégorie (titres, albums, artistes, compositeurs) ; @param eversoloApi $api ; string $cat ; @return array total, lignes */
	public static function favoris($api, $cat, $debut = 0) {
		if (!isset(eversoloApi::FAVORIS[$cat])) {
			throw new Exception('Catégorie de favoris inconnue');
		}
		$f = eversoloApi::FAVORIS[$cat];
		return self::lignes($api->requete($f[0], array_merge($f[1], array('start' => max(0, intval($debut)), 'count' => 100))), self::typeCategorie($cat));
	}

	/**
	 * Titres de la playlist « Favoris » de l'appareil, où une ancienne version rangeait les favoris de streaming (la plus ancienne si plusieurs portent ce nom) ; repris une fois par le plugin.
	 * @param eversoloApi $api ; @return array id (0 : pas encore de playlist), titres (normaliserMorceaux)
	 */
	public static function favorisStreaming($api) {
		$favoris = null;
		foreach (eversoloApi::normaliserPlaylists($api->getPlaylists()) as $p) {
			if (mb_strtolower($p['nom']) === mb_strtolower(eversoloApi::PLAYLIST_FAVORIS) && ($favoris === null || $p['id'] < $favoris['id'])) {
				$favoris = $p;
			}
		}
		return $favoris === null ? array('id' => 0, 'titres' => array()) : array('id' => $favoris['id'], 'titres' => $api->titresPlaylist($favoris['id'], $favoris['morceaux']));
	}

	/** Titre de streaming gardé par le plugin ramené à une ligne de la fenêtre « Favoris » ; @param array $t titre (eversoloFavoris::lire) ; @return array ligne « favori » */
	public static function ligneFavori(array $t) {
		return array('type' => 'favori', 'id' => eversoloFavoris::cle($t['service'], $t['id']), 'nom' => $t['titre'], 'detail' => implode(' · ', array_filter(array($t['artiste'], $t['album']), 'strlen')),
			'duree' => $t['duree'], 'pochette' => $t['pochette']);
	}

	/** Playlist, album ou artiste des favoris de l'appareil ramené à une ligne ; @param array $f favori (eversoloFavoris::sansAdresses) ; string $service nom du service ; @return array ligne « appareil » */
	public static function ligneFavoriAppareil(array $f, $service) {
		$genres = array('playlists' => __('Playlist %s', __FILE__), 'albums' => __('Album %s', __FILE__), 'artistes' => __('Artiste %s', __FILE__));
		return array('type' => 'appareil', 'id' => 0, 'ref' => $f['ref'], 'genre' => $f['genre'], 'nom' => $f['nom'], 'pochette' => $f['pochette'], 'lancable' => $f['lancable'], 'ajoutable' => $f['ajoutable'],
			'detail' => implode(' · ', array_filter(array($f['auteur'] !== '' ? $f['auteur'] : sprintf($genres[$f['genre']], $service), $f['nombre'] > 0 ? $f['nombre'] . ' ' . ($f['nombre'] > 1 ? __('titres', __FILE__) : __('titre', __FILE__)) : ''), 'strlen')));
	}

	/** Paramètres communs de playMusic (relevés de l'appli) ; @param array $propres paramètres propres ; @return array */
	private static function parametresLecture(array $propres) {
		return array_merge(array('musicType' => 1, 'trackIndex' => -1, 'seekTime' => -1, 'dsfIndex' => -1, 'sort' => 0, 'isSkipPlay' => 1, 'artistId' => -1, 'isNewRecentPlay' => 1), $propres);
	}

	/**
	 * Lance un album à partir d'un titre (premier titre de l'album si $musique vaut 0) ; tout l'album part dans la file.
	 * @param eversoloApi $api ; int $album ; int $musique ; @return bool
	 */
	public static function lancerAlbum($api, $album, $musique = 0) {
		$musique = intval($musique);
		if ($musique <= 0) {
			$t = self::titresAlbum($api, $album);
			if (count($t['lignes']) === 0) {
				throw new Exception('Album vide');
			}
			$musique = $t['lignes'][0]['id'];
		}
		$api->requete('/ZidooMusicControl/v2/playMusic', self::parametresLecture(array('type' => 4, 'id' => intval($album), 'musicId' => $musique, 'playMode' => 3)));
		return true;
	}

	/**
	 * Lance un titre d'un dossier : le dossier entier part dans la file à partir de ce titre (comme l'appli).
	 * @param eversoloApi $api ; int $source ; string $uri dossier ; int $musique ; int $tri ; @return bool
	 */
	public static function lancerDossier($api, $source, $uri, $musique, $tri = 0) {
		if (!self::cheminValide($uri) || intval($musique) <= 0) {
			throw new Exception('Titre refusé');
		}
		$tri = in_array(intval($tri), self::TRIS_DOSSIER, true) ? intval($tri) : 0;
		$api->requete('/ZidooMusicControl/v2/playMusic', self::parametresLecture(array('type' => 9, 'id' => intval($source), 'musicId' => intval($musique), 'sort' => $tri, 'uri' => (string) $uri, 'playMode' => -1)));
		return true;
	}

	/** Ajoute un titre de la bibliothèque à la fin de la file (playType 2, relevé de l'appli) ; @param eversoloApi $api ; int $musique ; @return bool */
	public static function ajouterFile($api, $musique) {
		if (intval($musique) <= 0) {
			throw new Exception('Titre refusé');
		}
		$api->requete('/ZidooMusicControl/v2/addLocalSongsToPlayQueue', array('id' => intval($musique), 'type' => 0, 'playType' => 2, 'playlistId' => -1));
		return true;
	}

	/* ------------------------------------------------------------ Laut.fm ------------------------------------------------------------ */

	/**
	 * Station Laut.fm (API publique ou listes du lecteur) ramenée à une ligne, sans rien d'autre que le flux public.
	 * @param array $s station brute ; @return array|null type, nom, titre, detail, image, flux
	 */
	public static function stationLaut(array $s) {
		if (isset($s['station']) && is_array($s['station'])) {
			$s = $s['station'];
		}
		$nom = isset($s['name']) ? (string) $s['name'] : '';
		if (!self::nomLautValide($nom)) {
			return null;
		}
		$flux = isset($s['stream_url']) ? (string) $s['stream_url'] : 'https://stream.laut.fm/' . $nom;
		if (!self::fluxLautValide($flux)) {
			return null;
		}
		$image = '';
		foreach (array(isset($s['images']['station_80x80']) ? $s['images']['station_80x80'] : '', isset($s['images']['station']) ? $s['images']['station'] : '', isset($s['imageUrl']) ? $s['imageUrl'] : '') as $i) {
			if (is_string($i) && $i !== '' && eversoloApi::imageExterneAutorisee($i)) {
				$image = $i;
				break;
			}
		}
		$titre = isset($s['display_name']) && trim((string) $s['display_name']) !== '' ? (string) $s['display_name'] : $nom;
		$detail = trim((isset($s['format']) ? trim((string) $s['format'], ' .') : '') . (!empty($s['location']) ? ' · ' . (string) $s['location'] : ''), ' ·');
		return array('type' => 'station', 'id' => 0, 'nom' => $titre, 'court' => $nom, 'detail' => mb_substr($detail, 0, 140), 'image' => $image, 'flux' => $flux);
	}

	/**
	 * Lit une liste de l'API publique laut.fm (cache Jeedom) ; jamais d'adresse reçue du navigateur.
	 * @param string $chemin chemin construit par le plugin ; int $duree durée du cache (s) ; @return array JSON décodé
	 */
	private static function lireLaut($chemin, $duree) {
		$cle = 'eversolo::lautfm::' . sha1($chemin);
		$enCache = class_exists('cache') ? cache::byKey($cle)->getValue(null) : null;
		if (is_array($enCache)) {
			return $enCache;
		}
		$r = eversoloPodcast::telecharger(self::LAUT_API . $chemin, 2000000, 8);
		$donnees = json_decode($r['corps'], true);
		if (!is_array($donnees)) {
			throw new Exception('Réponse de laut.fm illisible');
		}
		if (class_exists('cache')) {
			cache::set($cle, $donnees, $duree);
		}
		return $donnees;
	}

	/** Genres de laut.fm (noms) ; @return array liste de noms triés */
	public static function genresLaut() {
		$genres = array();
		foreach (self::lireLaut('/genres', self::LAUT_CACHE_GENRES) as $g) {
			$nom = is_string($g) ? $g : (is_array($g) && isset($g['name']) ? (string) $g['name'] : '');
			if ($nom !== '' && mb_strlen($nom) <= 60) {
				$genres[$nom] = true;
			}
		}
		$genres = array_keys($genres);
		natcasesort($genres);
		return array_values($genres);
	}

	/** Stations d'une liste brute laut.fm (tableau, {items}, {results[].items}) ; @param mixed $donnees ; @return array lignes uniques */
	public static function stationsDepuis($donnees) {
		$brutes = array();
		if (isset($donnees['results']) && is_array($donnees['results'])) {
			foreach ($donnees['results'] as $groupe) {
				foreach (isset($groupe['items']) && is_array($groupe['items']) ? $groupe['items'] : array() as $i) {
					$brutes[] = $i;
				}
			}
		} elseif (isset($donnees['items']) && is_array($donnees['items'])) {
			$brutes = $donnees['items'];
		} elseif (isset($donnees['data']) && is_array($donnees['data'])) {
			$brutes = $donnees['data'];
		} elseif (is_array($donnees)) {
			$brutes = $donnees;
		}
		$lignes = array();
		foreach ($brutes as $s) {
			if (is_array($s) && ($l = self::stationLaut($s)) !== null && !isset($lignes[$l['court']])) {
				$lignes[$l['court']] = $l;
			}
		}
		return array_values($lignes);
	}

	/** Stations d'un genre laut.fm ; @param string $genre ; int $debut ; @return array total (-1 inconnu), lignes */
	public static function stationsGenreLaut($genre, $debut = 0) {
		$genre = trim(mb_substr((string) $genre, 0, 60));
		$l = self::stationsDepuis(self::lireLaut('/stations/genre/' . rawurlencode($genre) . '?limit=' . self::LAUT_PAGE . '&offset=' . max(0, intval($debut)), self::LAUT_CACHE_STATIONS));
		return array('total' => -1, 'lignes' => $l);
	}

	/** Recherche de stations laut.fm ; @param string $texte ; int $debut ; @return array total, lignes */
	public static function chercherLaut($texte, $debut = 0) {
		$texte = trim(mb_substr((string) $texte, 0, 60));
		if ($texte === '') {
			return array('total' => 0, 'lignes' => array());
		}
		$d = self::lireLaut('/search/stations?query=' . rawurlencode($texte) . '&limit=' . self::LAUT_PAGE . '&offset=' . max(0, intval($debut)), self::LAUT_CACHE_STATIONS);
		return array('total' => isset($d['total']) ? intval($d['total']) : -1, 'lignes' => self::stationsDepuis($d));
	}

	/** Favoris (favoris) ou stations récentes (recents) Laut.fm tenus par le lecteur ; @param eversoloApi $api ; string $liste ; @return array total, lignes */
	public static function listeLautLecteur($api, $liste) {
		$chemin = $liste === 'favoris' ? '/ZidooMusicControl/v2/getLAutFmFavoriteList' : '/ZidooMusicControl/v2/getLAutFmRecordsList';
		$lignes = self::stationsDepuis($api->requete($chemin, array('start' => 0, 'count' => 100, 'sort' => 0)));
		return array('total' => count($lignes), 'lignes' => $lignes);
	}

	/** Flux des favoris Laut.fm du lecteur (pour l'étoile) ; @param eversoloApi $api ; @return array flux => true */
	public static function fluxFavorisLaut($api) {
		$flux = array();
		try {
			foreach (self::listeLautLecteur($api, 'favoris')['lignes'] as $l) {
				$flux[$l['flux']] = true;
			}
		} catch (Exception $e) {
			// Étoiles vides si le lecteur ne répond pas
		}
		return $flux;
	}

	/** Lance une station Laut.fm sur le lecteur ; @param eversoloApi $api ; string $flux ; string $nom ; @return bool */
	public static function lancerLaut($api, $flux, $nom) {
		if (!self::fluxLautValide($flux) || !self::nomLautValide($nom)) {
			throw new Exception('Station refusée');
		}
		$api->requete('/ZidooMusicControl/v2/playLAutFmStation', array('stream_url' => $flux, 'name' => $nom));
		return true;
	}

	/**
	 * Ajoute ou retire une station des favoris Laut.fm du lecteur (l'appel bascule), puis relit l'état.
	 * @param eversoloApi $api ; string $flux ; string $nom ; @return bool vrai si la station est maintenant en favori
	 */
	public static function basculerFavoriLaut($api, $flux, $nom) {
		if (!self::fluxLautValide($flux) || !self::nomLautValide($nom)) {
			throw new Exception('Station refusée');
		}
		$api->requete('/ZidooMusicControl/v2/getLAutFmFavoriteOrCancel', array('stream_url' => $flux, 'name' => $nom));
		$r = $api->requete('/ZidooMusicControl/v2/checkLAutFmFavorite', array('stream_url' => $flux));
		return !empty($r['data']['favor']);
	}

	/* ------------------------------------------------------------ Affichage ------------------------------------------------------------ */

	/**
	 * Lignes HTML d'une liste de la bibliothèque. Chaque action est décrite en JSON dans un attribut, contrôlé
	 * à nouveau par le serveur à l'envoi. @param array $lignes ; array $contexte source, uri, tri (dossier)
	 * @return string HTML
	 */
	public static function htmlLignes(array $lignes, array $contexte = array()) {
		$h = function ($t) {
			return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8');
		};
		$j = function (array $d) use ($h) {
			return $h(json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
		};
		$icones = array('dossier' => 'fa-folder', 'titre' => 'fa-music', 'favori' => 'fa-music', 'appareil' => 'fa-list', 'cible' => 'fa-stream', 'album' => 'fa-compact-disc', 'artiste' => 'fa-user', 'compositeur' => 'fa-feather-alt');
		$html = '';
		foreach ($lignes as $l) {
			$type = $l['type'];
			$icone = '<i class="fas ' . $icones[$type] . '" aria-hidden="true"></i>';
			if (($type === 'favori' || $type === 'appareil') && eversoloApi::imageExterneAutorisee($l['pochette'])) {
				$visuel = '<span class="evs-lh-image evs-lh-icone">' . $icone . '<img src="' . $h(eversolo::urlImageRelais($l['pochette'], true)) . '" alt="" loading="lazy" onerror="this.remove()"></span>';
			} elseif ($type === 'cible') {
				$visuel = '<span class="evs-lh-image evs-lh-icone">' . $icone . ($l['image'] !== '' ? '<img src="' . $h($l['image']) . '" alt="" loading="lazy" onerror="this.remove()">' : '') . '</span>';
			} elseif (isset(self::IMAGES[$type]) && ($type !== 'titre' || $l['id'] > 0)) {
				$visuel = '<span class="evs-lh-image evs-lh-icone">' . $icone . '<img src="' . $h('plugins/eversolo/core/ajax/eversolo.ajax.php?action=imageBiblio&id=' . intval(isset($contexte['eq']) ? $contexte['eq'] : 0) . '&type=' . self::IMAGES[$type] . '&n=' . intval($l['id'])) . '" alt="" loading="lazy" onerror="this.remove()"></span>';
			} else {
				$visuel = '<span class="evs-lh-image evs-lh-icone">' . $icone . '</span>';
			}
			$actions = '';
			if ($type === 'dossier') {
				$principal = array('ouvrir' => array('vue' => 'dossier', 'source' => intval(isset($l['source']) ? $l['source'] : (isset($contexte['source']) ? $contexte['source'] : 0)), 'uri' => $l['chemin'], 'titre' => $l['nom']));
			} elseif ($type === 'album' || $type === 'artiste' || $type === 'compositeur') {
				$principal = array('ouvrir' => array('vue' => $type, 'id' => $l['id'], 'titre' => $l['nom']));
				if ($type === 'album') {
					$actions .= '<button type="button" data-role="none" class="evs-bi-act" data-evs-bi-jouer="' . $j(array('quoi' => 'album', 'album' => $l['id'])) . '" title="' . $h(__('Lire l\'album', __FILE__)) . '" aria-label="' . $h(__('Lire l\'album', __FILE__)) . '"><i class="fas fa-play" aria-hidden="true"></i></button>';
				}
			} elseif ($type === 'favori') {
				// Titre d'un service de streaming, gardé par le plugin : lancé seul
				$principal = array('jouer' => array('quoi' => 'favori', 'cle' => $l['id']));
			} elseif ($type === 'appareil') {
				// Playlist ou album d'un service, dans les favoris de l'appareil : lancé en entier
				$principal = array('jouer' => array('quoi' => 'appareil', 'genre' => $l['genre'], 'ref' => $l['ref']));
				if (!empty($contexte['ajouter']) && $l['ajoutable']) {
					$aide = $l['genre'] === 'albums' ? __('Ajouter l\'album entier à une playlist de l\'appareil', __FILE__) : __('Ajouter la playlist entière à une playlist de l\'appareil', __FILE__);
					$actions .= '<button type="button" data-role="none" class="evs-bi-act" data-evs-bi-ouvrir="' . $j(array('vue' => 'cibles', 'genre' => $l['genre'], 'ref' => $l['ref'], 'texte' => $l['nom'], 'titre' => $l['nom'])) . '" title="' . $h($aide) . '" aria-label="' . $h($aide . ' : ' . $l['nom']) . '"><i class="fas fa-list-ul" aria-hidden="true"></i></button>';
				}
			} elseif ($type === 'cible') {
				// Playlist de l'appareil où ajouter un favori entier
				$principal = array('cible' => $l['cible']);
			} else {
				// Titre : depuis un dossier, tout le dossier part dans la file ; sinon tout l'album, à partir de ce titre
				$principal = array('jouer' => isset($contexte['uri']) ? array('quoi' => 'dossier', 'source' => intval($contexte['source']), 'uri' => (string) $contexte['uri'], 'musique' => $l['id'], 'tri' => intval(isset($contexte['tri']) ? $contexte['tri'] : 0))
					: ($l['album'] > 0 ? array('quoi' => 'album', 'album' => $l['album'], 'musique' => $l['id']) : array('quoi' => 'file', 'musique' => $l['id'])));
				$actions .= '<button type="button" data-role="none" class="evs-bi-act" data-evs-bi-jouer="' . $j(array('quoi' => 'file', 'musique' => $l['id'])) . '" title="' . $h(__('Ajouter à la file', __FILE__)) . '" aria-label="' . $h(__('Ajouter à la file', __FILE__)) . '"><i class="fas fa-plus" aria-hidden="true"></i></button>';
			}
			if (!empty($contexte['retirer'])) {
				// Fenêtre « Favoris », titres : cœur plein, qui retire le titre des favoris
				$actions .= '<button type="button" data-role="none" class="evs-bi-act evs-bi-coeur" data-evs-bi-retirer="' . ($type === 'favori' ? 'streaming' : 'biblio') . '" data-evs-bi-titre="' . $h($l['id']) . '" title="' . $h(__('Retirer des favoris', __FILE__)) . '" aria-label="' . $h(__('Retirer des favoris', __FILE__) . ' : ' . $l['nom']) . '"><i class="fas fa-heart" aria-hidden="true"></i></button>';
			}
			$action = key($principal);
			$attr = ' data-evs-bi-' . $action . '="' . $j($principal[$action]) . '"';
			// Favori de l'appareil que le plugin ne sait pas lancer : montré, sans lecture
			$bloque = $type === 'appareil' && !$l['lancable'];
			$aide = $bloque ? __('Ce favori se lance seulement sur l\'écran du lecteur.', __FILE__) : $l['nom'];
			$detail = $l['detail'] . (!empty($l['qualite']) ? ($l['detail'] !== '' ? ' · ' : '') . $l['qualite'] : '');
			$html .= '<div class="evs-lh-ligne evs-bi-ligne"><button type="button" data-role="none" class="evs-bi-principal"' . $attr . ($bloque ? ' aria-disabled="true"' : '') . ' title="' . $h($aide) . '">'
				. $visuel . '<span class="evs-lh-texte"><b>' . $h($l['nom']) . '</b>' . ($detail !== '' ? '<small>' . $h($detail) . '</small>' : '') . '</span>'
				. (!empty($l['duree']) ? '<span class="evs-lh-duree">' . $h(eversolo::dureeTexte($l['duree'])) . '</span>' : '')
				. ($bloque ? '' : '<i class="fas ' . ($action === 'ouvrir' ? 'fa-chevron-right' : ($action === 'cible' ? 'fa-plus' : 'fa-play')) . ' evs-lh-lancer" aria-hidden="true"></i>') . '</button>' . $actions . '</div>';
		}
		return $html;
	}

	/**
	 * Fenêtre (bibliotheque ou favoris) : onglets, zone de recherche, fil d'Ariane, liste et état. Tout le contenu
	 * se charge ensuite par ajax (action « biblio »). @param string $fenetre ; int $idEq ; array $onglets cle => libellé ; string $note
	 * @return string HTML
	 */
	public static function htmlFenetre($fenetre, $idEq, array $onglets, $note = '') {
		$h = function ($t) {
			return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8');
		};
		$html = '<div class="evs-lh evs-bi" data-evs-bi="' . $h($fenetre) . '" data-evs-bi-eq="' . intval($idEq) . '">'
			// Fenêtre « Favoris » : un onglet par service, comme la fenêtre « Radios », ajoutés par le script
			. '<div class="' . ($fenetre === 'favoris' ? 'evs-rb-onglets evs-bi-services' : 'evs-lh-onglets') . '" role="tablist">';
		$premier = true;
		foreach ($onglets as $cle => $nom) {
			$html .= '<button type="button" data-role="none" role="tab" data-evs-bi-onglet="' . $h($cle) . '" aria-selected="' . ($premier ? 'true' : 'false') . '">' . $h($nom) . '</button>';
			$premier = false;
		}
		$html .= '</div><div class="evs-bi-barre"><button type="button" data-role="none" class="evs-bi-retour" hidden aria-label="' . $h(__('Retour', __FILE__)) . '" title="' . $h(__('Retour', __FILE__)) . '"><i class="fas fa-arrow-left" aria-hidden="true"></i></button>'
			. '<span class="evs-bi-chemin" aria-live="polite"></span></div>'
			. '<div class="evs-lh-puces evs-bi-puces" hidden></div>'
			. '<form class="evs-bi-recherche" hidden><span class="evs-bi-champ"><input type="search" data-role="none" maxlength="80" placeholder="' . $h(__('Rechercher', __FILE__)) . '" aria-label="' . $h(__('Rechercher', __FILE__)) . '">'
			. '<button type="button" data-role="none" class="evs-bi-effacer" hidden aria-label="' . $h(__('Effacer', __FILE__)) . '" title="' . $h(__('Effacer', __FILE__)) . '"><i class="fas fa-times" aria-hidden="true"></i></button></span>'
			. '<button type="submit" data-role="none" aria-label="' . $h(__('Rechercher', __FILE__)) . '"><i class="fas fa-search" aria-hidden="true"></i></button></form>'
			. '<p class="evs-lh-etat" aria-live="polite"></p><div class="evs-lh-liste evs-bi-liste"></div>'
			. '<button type="button" data-role="none" class="evs-lh-plus evs-bi-plus" hidden>' . $h(__('Afficher la suite', __FILE__)) . '</button>'
			. ($note !== '' ? '<p class="evs-lh-note">' . $h($note) . '</p>' : '') . '</div>';
		return $html;
	}

	/**
	 * Script des fenêtres Bibliothèque et Favoris : onglets, puces, recherche, navigation avec retour, suite des
	 * listes, lecture et favoris. Sans « # » (réservé aux tags des templates). @return string JavaScript
	 */
	public static function script() {
		$t = array(
			'chargement' => __('Chargement…', __FILE__), 'vide' => __('Rien à afficher.', __FILE__), 'erreur' => __('Lecture impossible.', __FILE__),
			'envoi' => __('Envoi au lecteur…', __FILE__), 'envoiAmazon' => eversolo::attenteAmazon(), 'lance' => __('Lecture lancée.', __FILE__), 'ajoute' => __('Ajouté à la file.', __FILE__),
			'echec' => __('Le lecteur a refusé.', __FILE__), 'tapez' => __('Tapez au moins 2 caractères.', __FILE__),
			'elements' => __('éléments', __FILE__),
			'aucunFavori' => __('Aucun favori. Le cœur de la tuile ajoute le titre en cours.', __FILE__), 'recents' => __('Du plus récent au plus ancien', __FILE__),
			'noteTitres' => __('Titres gardés par le plugin, ajoutés avec le cœur de la tuile. Toucher un titre le lance.', __FILE__),
			'noteAppareil' => __('Favoris de l\'appareil : ils s\'ajoutent et se retirent sur l\'écran du lecteur. En toucher un le lance en entier.', __FILE__),
			'noteCibles' => __('Les titres sont ajoutés un par un : restez sur cette page jusqu\'au message de fin.', __FILE__),
			'noteBiblio' => __('Favoris du lecteur, les mêmes que dans l\'appli Eversolo. Toucher un titre ou un album le lance ; un artiste ou un compositeur ouvre ses albums.', __FILE__),
			'ajout' => __('Ajout à « %p »… %n / %t', __FILE__), 'ajoutFait' => __('Ajouté à « %p » : %n (%m)', __FILE__), 'ajoutPartiel' => __('« %p » : %n ajoutés sur %t (%m). Les autres y sont peut-être déjà.', __FILE__),
			'ajoutRien' => __('« %p » compte toujours %m : ces titres y sont peut-être déjà.', __FILE__),
			'ajoutArret' => __('Ajout arrêté après %n titres sur %t.', __FILE__), 'titre' => __('titre', __FILE__), 'titres' => __('titres', __FILE__), 'morceau' => __('morceau', __FILE__), 'morceaux' => __('morceaux', __FILE__),
			'retirer' => __('Retirer des favoris', __FILE__), 'retirerBouton' => __('Retirer', __FILE__), 'retirerQuestion' => __('Retirer « %t » des favoris ?', __FILE__),
			'retirerNote' => __('Le morceau reste dans votre bibliothèque ou dans son service.', __FILE__), 'retire' => __('Titre retiré des favoris.', __FILE__),
		);
		return ';var T_BI = ' . json_encode($t, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . "\n" . <<<'JS'
;(function () {
  var zone = m.querySelector('.evs-bi')
  if (!zone) return
  var fenetre = zone.getAttribute('data-evs-bi'), eq = zone.getAttribute('data-evs-bi-eq')
  var liste = zone.querySelector('.evs-bi-liste'), etat = zone.querySelector('.evs-lh-etat'), plus = zone.querySelector('.evs-bi-plus')
  var puces = zone.querySelector('.evs-bi-puces'), form = zone.querySelector('.evs-bi-recherche'), champ = form.querySelector('input')
  var retour = zone.querySelector('.evs-bi-retour'), chemin = zone.querySelector('.evs-bi-chemin')
  // pile : vues ouvertes ; chaque vue = { vue, ..., titre } ; suite : début de la page suivante
  var pile = [], suite = 0, numero = 0, onglet = '', puce = '', total = 0
  var dire = function (t) { etat.textContent = t || '' }
  var appel = function (donnees) {
    var corps = new URLSearchParams(); corps.append('id', eq)
    Object.keys(donnees).forEach(function (k) { corps.append(k, typeof donnees[k] === 'object' ? JSON.stringify(donnees[k]) : donnees[k]) })
    return fetch('plugins/eversolo/core/ajax/eversolo.ajax.php', { method: 'POST', credentials: 'same-origin', body: corps }).then(function (r) { return r.json() })
      .then(function (r) { if (!r || r.state != 'ok') throw new Error(r && r.result ? String(r.result) : ''); return r.result })
  }
  // Puces propres à chaque onglet ; la première est choisie par défaut
  var PUCES = {
    bibliotheque: { recherche: { titres: 'Titres', albums: 'Albums', artistes: 'Artistes', compositeurs: 'Compositeurs' }, recents: { albums: 'Albums', titres: 'Titres' } }
  }
  var ONGLET_RECHERCHE = { bibliotheque: 'recherche' }
  var vueOnglet = function () {
    if (fenetre === 'favoris') return { vue: 'favoris', service: onglet, cat: puce }
    if (onglet === 'recherche') return { vue: 'recherche', cat: puce, texte: champ.value }
    if (onglet === 'recents') return { vue: 'recents', cat: puce }
    return { vue: 'sources' }
  }
  var majBarre = function () {
    retour.hidden = pile.length < 2
    chemin.textContent = pile.slice(1).map(function (v) { return v.titre || '' }).join(' › ')
  }
  // Nombre de lignes affichées sur le total, ou « Rien à afficher »
  var compter = function () {
    var vus = liste.querySelectorAll('.evs-bi-ligne').length
    if (favoris && pile.length < 2 && vus === total) { dire(favoris.avis || (!vus ? (nombreFavoris() ? T_BI.vide : T_BI.aucunFavori) : onglet !== 'bibliotheque' && vus > 1 ? T_BI.recents : '')); return }
    dire(vus ? (total > 0 ? vus + ' / ' + total + ' ' + T_BI.elements : '') : T_BI.vide)
  }
  // Fenêtre « Favoris » : onglets (services, puis Bibliothèque) et puces avec leurs nombres, lus sur le serveur (eversolo::favorisResume)
  var favoris = null
  var nombreFavoris = function () { return favoris.onglets.reduce(function (n, o) { return n + o.total }, 0) }
  var trouver = function (tableau, cle) { return tableau.filter(function (x) { return x.cle === cle })[0] }
  var bouton = function (attribut, x, choisi) {
    var b = document.createElement('button')
    b.type = 'button'; b.setAttribute('data-role', 'none'); b.setAttribute(attribut, x.cle); b.innerHTML = x.visuel || ''
    ;[['evs-bi-nom', x.nom], ['evs-bi-nombre', x.total]].forEach(function (t) { var s = document.createElement('span'); s.className = t[0]; s.textContent = t[1]; b.appendChild(s) })
    b.title = x.nom; b.setAttribute('aria-label', x.nom + ' (' + x.total + ')')
    return b
  }
  var dessinerFavoris = function () {
    var barre = zone.querySelector('.evs-bi-services'), o = trouver(favoris.onglets, onglet)
    barre.textContent = ''; puces.textContent = ''; puces.hidden = false
    favoris.onglets.forEach(function (x) {
      var b = bouton('data-evs-bi-onglet', x)
      b.className = 'evs-rb-og evs-rb-choix' + (x === o ? ' evs-rb-on' : ''); b.setAttribute('role', 'tab'); b.setAttribute('aria-selected', x === o ? 'true' : 'false'); barre.appendChild(b)
    })
    o.listes.forEach(function (x) { var b = bouton('data-evs-bi-puce', x); b.setAttribute('aria-pressed', x.cle === puce ? 'true' : 'false'); puces.appendChild(b) })
  }
  // Ouvre une liste : l'onglet et la puce demandés, sinon les premiers qui restent
  var ouvrirFavoris = function (cle, liste) {
    var o = trouver(favoris.onglets, cle) || favoris.onglets[0]
    onglet = o.cle; puce = (trouver(o.listes, liste) || o.listes[0]).cle
    dessinerFavoris(); pile = [vueOnglet()]; majBarre(); charger(false)
  }
  // Un titre retiré : nombres à jour ; une liste ou un service sans favori disparaît (sauf « Bibliothèque »)
  var retirerNombre = function () {
    var o = trouver(favoris.onglets, onglet), l = trouver(o.listes, puce)
    o.total--; l.total--
    if (l.total > 0 || onglet === 'bibliotheque') { dessinerFavoris(); return }
    o.listes.splice(o.listes.indexOf(l), 1)
    if (!o.listes.length) favoris.onglets.splice(favoris.onglets.indexOf(o), 1)
    ouvrirFavoris(onglet, '')
  }
  // Cœur d'une ligne des favoris : question, puis retrait et ligne effacée
  var retirer = function (b) {
    var ligne = b.closest('.evs-bi-ligne')
    window.eversoloDemander({ dans: m, titre: T_BI.retirer, texte: T_BI.retirerQuestion.replace('%t', function () { return ligne.querySelector('b').textContent }), note: T_BI.retirerNote, ok: T_BI.retirerBouton, icone: 'fas fa-heart', danger: true }).then(function (oui) {
      if (!oui) return
      b.disabled = true; dire(T_BI.envoi)
      appel({ action: 'favoriRetirer', type: b.getAttribute('data-evs-bi-retirer'), titre: b.getAttribute('data-evs-bi-titre') })
        .then(function (r) { if (window.evsFavoris && window.evsFavoris[eq]) window.evsFavoris[eq](r.total); ligne.remove(); suite = Math.max(0, suite - 1); total = Math.max(0, total - 1); compter(); retirerNombre(); if (total) dire(T_BI.retire) })
        .catch(function (x) { b.disabled = false; dire((x && x.message) || T_BI.echec) })
    })
  }
  // Ajoute un favori entier à une playlist de l'appareil : le serveur envoie quelques titres à chaque demande, le message en bas de la fenêtre suit
  var ajouterTout = function (b) {
    if (liste.querySelector('[data-evs-bi-cible][disabled]')) return
    var d = JSON.parse(b.getAttribute('data-evs-bi-cible')), detail = b.querySelector('small'), signe = b.querySelector('.evs-lh-lancer'), nom = d.playlist ? b.querySelector('b').textContent : detail.textContent.replace(/^« | »$/g, '')
    var remplir = function (texte, valeurs) { return texte.replace(/%([pntm])/g, function (tout, c) { return c === 'p' ? nom : valeurs[c] }) }
    var fait = 0, total = '…', avant = 0
    var suivant = function () {
      furtif(remplir(T_BI.ajout, { n: fait, t: total }), 'attente')
      return appel({ action: 'favoriAjouter', genre: d.genre, ref: d.ref, playlist: d.playlist, debut: fait }).then(function (r) {
        if (!fait) avant = r.avant
        d.playlist = r.id; nom = r.nom || nom; total = r.total
        if (r.fait > fait && r.fait < r.total) { fait = r.fait; return suivant() }
        fait = r.fait; return r
      })
    }
    b.disabled = true; signe.className = 'fas fa-spinner fa-spin evs-lh-lancer'
    suivant().then(function (r) {
      var ajoutes = Math.max(0, r.morceaux - avant), complet = ajoutes >= r.total, morceaux = r.morceaux + ' ' + (r.morceaux > 1 ? T_BI.morceaux : T_BI.morceau)
      furtif(remplir(complet ? T_BI.ajoutFait : (ajoutes ? T_BI.ajoutPartiel : T_BI.ajoutRien), { n: complet ? ajoutes + ' ' + (ajoutes > 1 ? T_BI.titres : T_BI.titre) : ajoutes, t: r.total, m: morceaux }), complet ? '' : 'info')
      // Une playlist créée devient une ligne comme les autres, son nombre à jour
      b.querySelector('b').textContent = b.title = nom; detail.textContent = morceaux; b.setAttribute('data-evs-bi-cible', JSON.stringify(d))
      signe.className = 'fas ' + (ajoutes ? 'fa-check' : 'fa-plus') + ' evs-lh-lancer'
      if (ajoutes) setTimeout(function () { signe.className = 'fas fa-plus evs-lh-lancer' }, 4000)
    }).catch(function (x) {
      signe.className = 'fas fa-plus evs-lh-lancer'
      furtif((fait ? remplir(T_BI.ajoutArret, { n: fait, t: total }) + ' ' : '') + ((x && x.message) || T_BI.echec), 'erreur')
    }).then(function () { b.disabled = false })
  }
  var charger = function (ajout) {
    var vue = pile[pile.length - 1], n = ++numero
    if (favoris) zone.querySelector('.evs-lh-note').textContent = vue.vue === 'cibles' ? T_BI.noteCibles : (onglet === 'bibliotheque' ? T_BI.noteBiblio : (puce === 'titres' ? T_BI.noteTitres : T_BI.noteAppareil))
    if (!ajout) { suite = 0; liste.innerHTML = '' }
    if (vue.vue === 'recherche' && String(vue.texte || '').trim().length < 2) { dire(T_BI.tapez); plus.hidden = true; return }
    dire(T_BI.chargement); plus.hidden = true
    var d = { action: 'biblio', debut: suite }
    Object.keys(vue).forEach(function (k) { if (k !== 'titre') d[k] = vue[k] })
    appel(d).then(function (r) {
      if (n !== numero) return
      var lot = document.createElement('div'); lot.innerHTML = r.html || ''
      while (lot.firstChild) liste.appendChild(lot.firstChild)
      suite = r.suite || 0; total = r.total || 0
      compter()
      if (r.aide) dire(r.aide)
      plus.hidden = !r.encore
    }).catch(function (x) { if (n === numero) dire((x && x.message) || T_BI.erreur) })
  }
  // Onglet « Historique » de Ma musique : la section historique du lecteur, lue à la première ouverture
  var histo = m.querySelector('[data-evs-bi-histo]'), histoLu = false
  var montrerHisto = function (oui) {
    if (!histo) return
    histo.hidden = !oui
    ;[liste, etat, zone.querySelector('.evs-bi-barre'), zone.querySelector('.evs-lh-note')].forEach(function (x) { if (x) x.hidden = oui })
    if (oui) { plus.hidden = true; puces.hidden = true; form.hidden = true }
  }
  var ouvrirOnglet = function (cle) {
    onglet = cle
    if (cle === 'historique' && histo) {
      zone.querySelectorAll('[data-evs-bi-onglet]').forEach(function (o) { o.setAttribute('aria-selected', o.getAttribute('data-evs-bi-onglet') === cle ? 'true' : 'false') })
      montrerHisto(true); numero++
      if (!histoLu) {
        histoLu = true; histo.textContent = T_BI.chargement
        appel({ action: 'historiqueHtml' }).then(function (r) { histo.innerHTML = r || '' })
          .catch(function (x) { histoLu = false; histo.textContent = (x && x.message) || T_BI.erreur })
      }
      return
    }
    montrerHisto(false)
    zone.querySelectorAll('[data-evs-bi-onglet]').forEach(function (o) { o.setAttribute('aria-selected', o.getAttribute('data-evs-bi-onglet') === cle ? 'true' : 'false') })
    var p = (PUCES[fenetre] || {})[cle] || null
    puces.innerHTML = ''; puces.hidden = !p
    if (p) {
      puce = Object.keys(p)[0]
      Object.keys(p).forEach(function (k) {
        var b = document.createElement('button'); b.type = 'button'; b.setAttribute('data-role', 'none'); b.setAttribute('data-evs-bi-puce', k)
        b.setAttribute('aria-pressed', k === puce ? 'true' : 'false'); b.textContent = p[k]; puces.appendChild(b)
      })
    }
    form.hidden = ONGLET_RECHERCHE[fenetre] !== cle
    pile = [vueOnglet()]; majBarre(); charger(false)
    if (!form.hidden) champ.focus()
  }
  zone.addEventListener('click', function (e) {
    var o = e.target.closest('[data-evs-bi-onglet]')
    if (o) { e.preventDefault(); if (favoris) ouvrirFavoris(o.getAttribute('data-evs-bi-onglet'), ''); else ouvrirOnglet(o.getAttribute('data-evs-bi-onglet')); return }
    var p = e.target.closest('[data-evs-bi-puce]')
    if (p) {
      e.preventDefault()
      if (favoris) { ouvrirFavoris(onglet, p.getAttribute('data-evs-bi-puce')); return }
      puce = p.getAttribute('data-evs-bi-puce')
      puces.querySelectorAll('[data-evs-bi-puce]').forEach(function (x) { x.setAttribute('aria-pressed', x === p ? 'true' : 'false') })
      pile = [vueOnglet()]; majBarre(); charger(false); return
    }
    if (e.target.closest('.evs-bi-retour')) { e.preventDefault(); if (pile.length > 1) { pile.pop(); majBarre(); charger(false) } return }
    if (e.target.closest('.evs-bi-plus')) { e.preventDefault(); charger(true); return }
    var ou = e.target.closest('[data-evs-bi-ouvrir]')
    if (ou) {
      e.preventDefault()
      try { pile.push(JSON.parse(ou.getAttribute('data-evs-bi-ouvrir'))) } catch (x) { return }
      majBarre(); charger(false); return
    }
    var ci = e.target.closest('[data-evs-bi-cible]')
    if (ci) { e.preventDefault(); ajouterTout(ci); return }
    var re = e.target.closest('[data-evs-bi-retirer]')
    if (re) { e.preventDefault(); retirer(re); return }
    var j = e.target.closest('[data-evs-bi-jouer]')
    if (j) {
      e.preventDefault()
      if (j.getAttribute('aria-disabled') === 'true') { dire(j.title); return }
      var quoi; try { quoi = JSON.parse(j.getAttribute('data-evs-bi-jouer')) } catch (x) { return }
      // Amazon Music : plusieurs voies essayées, plus long (eversoloAmazon)
      j.disabled = true; dire(String(quoi.cle || '').indexOf('amazon:') === 0 ? T_BI.envoiAmazon : T_BI.envoi)
      appel({ action: 'biblioJouer', quoi: quoi }).then(function () { dire(quoi.quoi === 'file' ? T_BI.ajoute : T_BI.lance) })
        .catch(function (x) { dire((x && x.message) || T_BI.echec) }).then(function () { j.disabled = false })
      return
    }
  })
  form.addEventListener('submit', function (e) { e.preventDefault(); pile = [vueOnglet()]; majBarre(); charger(false) })
  // Croix pour effacer la recherche (liste vidée, champ prêt pour une nouvelle saisie)
  var effF = form.querySelector('.evs-bi-effacer')
  champ.addEventListener('input', function () { effF.hidden = champ.value === '' })
  effF.addEventListener('click', function (e) { e.preventDefault(); champ.value = ''; effF.hidden = true; liste.innerHTML = ''; plus.hidden = true; dire(''); pile = [vueOnglet()]; majBarre(); champ.focus() })
  var premier = zone.querySelector('[data-evs-bi-onglet]')
  if (premier) ouvrirOnglet(premier.getAttribute('data-evs-bi-onglet'))
  if (fenetre === 'favoris') {
    dire(T_BI.chargement)
    appel({ action: 'biblio', vue: 'favorisResume' }).then(function (r) { favoris = r; ouvrirFavoris(r.ouvrir, '') }).catch(function (x) { dire((x && x.message) || T_BI.erreur) })
  }
})()

JS;
	}
}
