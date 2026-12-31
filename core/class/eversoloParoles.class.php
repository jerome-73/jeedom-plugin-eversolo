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
 * Paroles de secours lues sur LRCLIB (lrclib.net, service public et gratuit, sans compte), quand le lecteur n'en a pas.
 * Interrogé seulement à l'ouverture de la fenêtre « Paroles » (jamais par le démon ni par la tuile). Envoie le titre,
 * l'artiste, l'album et la durée ; rien d'autre. Réponses gardées dans un cache commun à tous les lecteurs
 * (data/eversolo/paroles/), nettoyé une fois par jour (cronDaily).
 */
require_once __DIR__ . '/eversoloPodcast.class.php';
require_once __DIR__ . '/eversoloRecherche.class.php';

class eversoloParoles {
	/** Adresse de l'API LRCLIB */
	const API = 'https://lrclib.net/api/';
	/** Durée de vie du cache : paroles trouvées (90 jours) et titres sans paroles (7 jours, LRCLIB grandit vite) */
	const DUREE_TROUVE = 7776000;
	const DUREE_ABSENT = 604800;
	/** Nombre de fichiers gardés au plus dans le cache (les plus anciens partent d'abord) */
	const MAX_CACHE = 3000;
	/** Écart de durée accepté (secondes) entre le titre en cours et un résultat de recherche */
	const ECART_DUREE = 5;
	/** Délai total d'un appel à LRCLIB (secondes) : la fenêtre s'ouvre sans attendre, le résultat arrive après */
	const DELAI = 6;

	/** Dossier du cache imposé par les tests (null : dossier de Jeedom) */
	public static $dossierTest = null;

	/** Dossier du cache commun ; @return string chemin absolu (sans barre finale) */
	public static function dossier() {
		if (self::$dossierTest !== null) {
			return self::$dossierTest;
		}
		return __DIR__ . '/../../../../data/eversolo/paroles';
	}

	/** Clé du cache d'un titre (artiste, titre, durée arrondie à 2 s ; sans durée, l'album choisit la version), sans accents ni casse ; @return string empreinte sha1 */
	public static function cle($artiste, $titre, $duree, $album = '') {
		$n = function ($t) { return trim(preg_replace('/\s+/u', ' ', mb_strtolower((string) $t, 'UTF-8'))); };
		return sha1($n($artiste) . '|' . $n($titre) . '|' . (intval($duree) > 0 ? intdiv(intval($duree), 2) : 'album ' . $n($album)));
	}

	/**
	 * Paroles d'un titre : cache d'abord, puis LRCLIB (get, puis recherche si rien). Entrée : artiste, titre, album, durée (s).
	 * @return array etat ('trouve' | 'absent' | 'instrumental' | 'erreur'), lrc (texte LRC synchronisé ou ''), texte (paroles simples ou ''), cache (bool)
	 */
	public static function lire($artiste, $titre, $album, $duree) {
		$artiste = trim((string) $artiste);
		$titre = trim((string) $titre);
		if ($artiste === '' || $titre === '') {
			return array('etat' => 'absent', 'lrc' => '', 'texte' => '', 'cache' => false);
		}
		$cle = self::cle($artiste, $titre, $duree, $album);
		$connu = self::lireCache($cle);
		if ($connu !== null) {
			log::add('eversolo', 'info', 'LRCLIB : « ' . $artiste . ' – ' . $titre . ' » lu dans le cache (' . $connu['etat'] . ')');
			$connu['cache'] = true;
			return $connu;
		}
		log::add('eversolo', 'info', 'LRCLIB : recherche de « ' . $artiste . ' – ' . $titre . ' » (album « ' . trim((string) $album) . ' », ' . intval($duree) . ' s)');
		try {
			$r = self::chercher($artiste, $titre, $album, intval($duree));
		} catch (Exception $e) {
			// Service injoignable : rien en cache, on réessaiera à la prochaine ouverture
			log::add('eversolo', 'warning', 'LRCLIB : ' . $e->getMessage());
			return array('etat' => 'erreur', 'lrc' => '', 'texte' => '', 'cache' => false, 'detail' => substr(preg_replace('/https?:\/\/\S+/', '', $e->getMessage()), 0, 120));
		}
		self::ecrireCache($cle, $r);
		log::add('eversolo', 'info', 'LRCLIB : « ' . $artiste . ' – ' . $titre . ' » ' . ($r['etat'] === 'trouve' ? 'trouvé' . ($r['lrc'] !== '' ? ' (synchronisé)' : ' (texte seul)') : ($r['etat'] === 'instrumental' ? 'instrumental' : 'introuvable')) . ', gardé dans le cache commun');
		$r['cache'] = false;
		return $r;
	}

	/**
	 * Appels à LRCLIB : /api/get (titre, artiste, album, durée), puis /api/search si non trouvé (durée à ±3 s).
	 * @return array etat, lrc, texte ; @throws Exception service injoignable ou réponse illisible
	 */
	private static function chercher($artiste, $titre, $album, $duree) {
		// /api/get de LRCLIB exige titre, artiste, album ET durée (sinon erreur 400) : sans album ou durée, on passe directement à la recherche
		if (trim((string) $album) !== '' && $duree > 0) {
			$un = self::appel('get', array('artist_name' => $artiste, 'track_name' => $titre, 'album_name' => trim((string) $album), 'duration' => $duree));
			if ($un !== null) {
				return self::resultat($un);
			}
		}
		// Recherches par titre et artiste ; si rien, titre « nettoyé » (sans « (Remastered) », « - Live »…), puis texte libre
		$propre = trim(preg_replace('/\s*[\(\[][^\)\]]*[\)\]]|\s+-\s+.*$/u', '', $titre));
		$essais = array(array('artist_name' => $artiste, 'track_name' => $titre));
		if ($propre !== '' && $propre !== $titre) {
			$essais[] = array('artist_name' => $artiste, 'track_name' => $propre);
		}
		$essais[] = array('q' => $artiste . ' ' . ($propre !== '' ? $propre : $titre));
		foreach ($essais as $params) {
			$liste = self::appel('search', $params);
			$liste = is_array($liste) ? $liste : array();
			$meilleur = $duree > 0 ? self::meilleur($liste, $duree) : self::versionProbable($liste, $artiste, $titre, $album);
			log::add('eversolo', 'debug', 'LRCLIB recherche ' . implode(' / ', array_keys($params)) . ' : ' . count($liste) . ' résultat(s)' . ($meilleur === null ? '' : ', retenu'));
			if ($meilleur !== null) {
				return self::resultat($meilleur);
			}
		}
		return array('etat' => 'absent', 'lrc' => '', 'texte' => '');
	}

	/**
	 * Meilleur candidat d'une liste LRCLIB : paroles synchronisées dont la durée est à ±ECART_DUREE s de celle du titre (la plus proche),
	 * sinon paroles simples du candidat le plus proche (autre version du morceau : texte juste, mais pas de défilement).
	 * @return array|null candidat (synchronisé ou texte seul), null si aucun avec des paroles
	 */
	public static function meilleur(array $liste, $duree) {
		$sync = null;
		$simple = null;
		$ecartSync = null;
		$ecartSimple = null;
		foreach ($liste as $c) {
			if (!is_array($c) || !empty($c['instrumental'])) {
				continue;
			}
			$e = ($duree > 0 && isset($c['duration'])) ? abs(floatval($c['duration']) - $duree) : 0;
			if (!empty($c['syncedLyrics']) && $e <= self::ECART_DUREE && ($ecartSync === null || $e < $ecartSync)) {
				$sync = $c;
				$ecartSync = $e;
			}
			if (!empty($c['plainLyrics']) && ($ecartSimple === null || $e < $ecartSimple)) {
				$simple = $c;
				$ecartSimple = $e;
			}
		}
		if ($sync !== null) {
			return $sync;
		}
		if ($simple !== null) {
			// Texte seul : on retire les paroles synchronisées d'une autre version (décalées)
			$simple['syncedLyrics'] = '';
			return $simple;
		}
		return null;
	}

	/**
	 * Durée du titre inconnue (Bluetooth) : la version la plus probable, d'après l'album puis les autres disques (eversoloRecherche::dureeProbable), avec ses paroles
	 * synchronisées ; versions trop différentes : texte seul, plutôt qu'un défilement décalé. @return array|null candidat, null si aucun avec des paroles
	 */
	public static function versionProbable(array $liste, $artiste, $titre, $album) {
		$versions = array_values(array_filter($liste, function ($c) use ($artiste, $titre) { return is_array($c) && eversoloRecherche::memeTitre($titre, $artiste, $c['trackName'] ?? '', $c['artistName'] ?? ''); }));
		$duree = eversoloRecherche::dureeProbable(array_map(function ($c) { return array($c['albumName'] ?? '', floatval($c['duration'] ?? 0)); }, $versions), $album);
		if ($duree > 0) {
			$choix = self::meilleur($versions, $duree);
			if ($choix !== null) {
				return $choix;
			}
		}
		$choix = self::meilleur(count($versions) > 0 ? $versions : $liste, 0);
		if ($choix !== null && trim((string) ($choix['plainLyrics'] ?? '')) === '') {
			$choix['plainLyrics'] = implode("\n", array_column(eversoloApi::analyserLrc($choix['syncedLyrics']), 1));
		}
		return $choix === null ? null : array('syncedLyrics' => '') + $choix;
	}

	/** Mise en forme d'une réponse LRCLIB ; @return array etat, lrc, texte */
	public static function resultat(array $c) {
		if (!empty($c['instrumental'])) {
			return array('etat' => 'instrumental', 'lrc' => '', 'texte' => '');
		}
		$lrc = isset($c['syncedLyrics']) && is_string($c['syncedLyrics']) ? $c['syncedLyrics'] : '';
		$texte = isset($c['plainLyrics']) && is_string($c['plainLyrics']) ? $c['plainLyrics'] : '';
		if (trim($lrc) === '' && trim($texte) === '') {
			return array('etat' => 'absent', 'lrc' => '', 'texte' => '');
		}
		return array('etat' => 'trouve', 'lrc' => $lrc, 'texte' => $texte);
	}

	/**
	 * Un appel GET à l'API (lecture publique sûre, sans réseau local, 512 Ko au plus).
	 * @return array|null réponse JSON décodée, null si 404 (non trouvé) ; @throws Exception autre échec
	 */
	private static function appel($chemin, array $params) {
		try {
			$r = eversoloPodcast::telecharger(self::API . $chemin . '?' . http_build_query($params), 524288, self::DELAI);
		} catch (Exception $e) {
			if (strpos($e->getMessage(), 'HTTP 404') !== false || strpos($e->getMessage(), 'HTTP 400') !== false) {
				return null;
			}
			throw $e;
		}
		$json = json_decode($r['corps'], true);
		if (!is_array($json)) {
			throw new Exception('Réponse LRCLIB illisible');
		}
		return $json;
	}

	/** Lit une entrée du cache encore valable ; @return array|null etat, lrc, texte */
	private static function lireCache($cle) {
		$f = self::dossier() . '/' . $cle . '.json';
		if (!is_file($f)) {
			return null;
		}
		$d = json_decode((string) @file_get_contents($f), true);
		if (!is_array($d) || !isset($d['etat'], $d['t'])) {
			return null;
		}
		$vie = $d['etat'] === 'absent' ? self::DUREE_ABSENT : self::DUREE_TROUVE;
		if (time() - intval($d['t']) > $vie) {
			return null;
		}
		return array('etat' => (string) $d['etat'], 'lrc' => (string) ($d['lrc'] ?? ''), 'texte' => (string) ($d['texte'] ?? ''));
	}

	/** Écrit une entrée du cache (dossier créé au besoin, échec silencieux : le cache n'est qu'un plus) ; @param string $cle ; array $r etat, lrc, texte ; int|null $le date de la lecture (null : maintenant) */
	private static function ecrireCache($cle, array $r, $le = null) {
		$dir = self::dossier();
		if (!is_dir($dir)) {
			@mkdir($dir, 0775, true);
		}
		if (is_dir($dir) && is_writable($dir)) {
			$f = $dir . '/' . $cle . '.json';
			@file_put_contents($f, json_encode(array('t' => $le ?? time(), 'etat' => $r['etat'], 'lrc' => $r['lrc'], 'texte' => $r['texte']), JSON_UNESCAPED_UNICODE));
			if ($le !== null) {
				@touch($f, $le);
			}
		}
	}

	/** Paroles trouvées à mettre dans une sauvegarde du plugin, les plus récentes d'abord ; @param int $octets taille totale permise ; @return array clé du titre => t, etat, lrc, texte */
	public static function exporter($octets) {
		$fichiers = array();
		foreach ((array) glob(self::dossier() . '/*.json') as $f) {
			$fichiers[$f] = intval(@filemtime($f));
		}
		arsort($fichiers);
		$sortie = array();
		foreach (array_keys($fichiers) as $f) {
			$cle = basename($f, '.json');
			$d = self::lireCache($cle);
			if ($d === null || $d['etat'] === 'absent') {
				continue;
			}
			$octets -= strlen($d['lrc']) + strlen($d['texte']) + 100;
			if ($octets < 0) {
				break;
			}
			$sortie[$cle] = array('t' => $fichiers[$f]) + $d;
		}
		return $sortie;
	}

	/** Remet les paroles d'une sauvegarde du plugin ; celles déjà gardées ne changent pas ; @param array $paroles (exporter) ; @return int nombre de titres remis */
	public static function restaurer(array $paroles) {
		$remis = 0;
		foreach (array_slice($paroles, 0, self::MAX_CACHE, true) as $cle => $d) {
			if (preg_match('/^[0-9a-f]{40}$/', (string) $cle) !== 1 || !is_array($d) || !in_array($d['etat'] ?? '', array('trouve', 'instrumental'), true) || !is_string($d['lrc'] ?? null) || !is_string($d['texte'] ?? null)
				|| strlen($d['lrc']) + strlen($d['texte']) > 524288 || self::lireCache($cle) !== null) {
				continue;
			}
			// Date d'origine gardée : ces paroles seront relues chez LRCLIB au même moment que sans la sauvegarde
			$le = min(time(), intval($d['t'] ?? 0));
			if (time() - $le > self::DUREE_TROUVE) {
				continue;
			}
			self::ecrireCache($cle, $d, $le);
			$remis += is_file(self::dossier() . '/' . $cle . '.json') ? 1 : 0;
		}
		return $remis;
	}

	/**
	 * Nettoyage quotidien du cache : entrées périmées supprimées, puis les plus anciennes au-delà de MAX_CACHE.
	 * @return int nombre de fichiers supprimés
	 */
	public static function nettoyer() {
		$dir = self::dossier();
		if (!is_dir($dir)) {
			return 0;
		}
		$fichiers = array();
		$supprimes = 0;
		foreach ((array) glob($dir . '/*.json') as $f) {
			$age = time() - intval(@filemtime($f));
			if ($age > self::DUREE_TROUVE) {
				$supprimes += @unlink($f) ? 1 : 0;
				continue;
			}
			if ($age > self::DUREE_ABSENT) {
				$d = json_decode((string) @file_get_contents($f), true);
				if (!is_array($d) || ($d['etat'] ?? '') === 'absent') {
					$supprimes += @unlink($f) ? 1 : 0;
					continue;
				}
			}
			$fichiers[$f] = intval(@filemtime($f));
		}
		if (count($fichiers) > self::MAX_CACHE) {
			asort($fichiers);
			foreach (array_slice(array_keys($fichiers), 0, count($fichiers) - self::MAX_CACHE) as $f) {
				$supprimes += @unlink($f) ? 1 : 0;
			}
		}
		return $supprimes;
	}
}
