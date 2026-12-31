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
 * Favoris de streaming.
 * - Titres : liste gardée par le plugin (le lecteur n'accepte pas un titre seul), un fichier par lecteur dans data/eversolo/favoris/.
 * - Playlists, albums et artistes d'un service : « favoris de l'appareil », lus sur le lecteur (getDeviceFavorites) et lancés comme le fait l'appli Eversolo
 *   (capture et essai) ; ils s'ajoutent et se retirent sur l'écran du lecteur.
 *
 * Sécurité : les adresses de lecture d'Airable contiennent un jeton du compte. Celles des favoris de l'appareil sont relues au moment du lancement et ne sont ni
 * gardées, ni journalisées, ni envoyées au navigateur. Celle d'un titre Amazon Music, nécessaire pour le relancer, est gardée chiffrée.
 */

require_once __DIR__ . '/eversoloApi.class.php';

class eversoloFavoris {

	/** Services dont un titre peut être relancé d'après ce que le plugin garde : clé => nom, étiquette du lecteur (icône), numéro de source ; aussi l'ordre des onglets */
	const SERVICES = array(
		'qobuz' => array('nom' => 'Qobuz', 'tag' => 'qobuz', 'source' => 10),
		'applemusic' => array('nom' => 'Apple Music', 'tag' => 'applemusicsdks', 'source' => 31),
		'amazon' => array('nom' => 'Amazon Music', 'tag' => 'amazon', 'source' => 11),
		'soundcloud' => array('nom' => 'SoundCloud', 'tag' => 'soundcloud', 'source' => 22),
		'deezer' => array('nom' => 'Deezer', 'tag' => 'deezer', 'source' => 17),
		'tidal' => array('nom' => 'TIDAL', 'tag' => 'tidal', 'source' => 9),
		'highresaudio' => array('nom' => 'HIGHRESAUDIO', 'tag' => 'highresaudio', 'source' => 12),
	);
	/** Favoris de l'appareil : liste de la fenêtre => favoriteType du lecteur */
	const GENRES = array('playlists' => 'playlist', 'albums' => 'album', 'artistes' => 'artist');
	/** Nombre de titres gardés au plus par lecteur */
	const MAXIMUM = 1000;
	/** Favori mis depuis une recherche dont le catalogue n'est pas celui du service (Qobuz) : ce préfixe et le numéro du catalogue remplacent le numéro du service, connu seulement quand le titre joue */
	const PROVISOIRE = 'dz';
	/** Écart de durée admis entre le catalogue et le service pour un même enregistrement (s) */
	const ECART_DUREE = 5;

	/** Dossier de remplacement, pour les tests seulement */
	public static $dossierTest = null;

	/* ------------------------------------------------------------ Titres gardés par le plugin ------------------------------------------------------------ */

	/** Dossier des listes ; @return string chemin absolu (sans barre finale) */
	public static function dossier() {
		return self::$dossierTest !== null ? self::$dossierTest : __DIR__ . '/../../../../data/eversolo/favoris';
	}

	/** Clé d'un titre chez son service ; @param string $service clé de SERVICES, string $id numéro du titre ; @return string ex. « qobuz:123 » */
	public static function cle($service, $id) {
		return $service . ':' . $id;
	}

	/** Contenu du fichier d'un lecteur ; @param string $texte JSON ('' : fichier vide ou absent) ; @return array repris (bool), titres ; @throws Exception fichier abîmé */
	private static function decoder($texte) {
		if (trim((string) $texte) === '') {
			return array('repris' => false, 'titres' => array());
		}
		$d = json_decode($texte, true);
		if (!is_array($d) || !isset($d['titres']) || !is_array($d['titres'])) {
			throw new Exception(__('Liste des favoris illisible.', __FILE__));
		}
		$titres = array_filter($d['titres'], function ($t) { return is_array($t) && isset($t['service'], $t['id'], $t['titre'], self::SERVICES[$t['service']]); });
		return array('repris' => !empty($d['repris']), 'titres' => array_values($titres));
	}

	/** Liste d'un lecteur, du plus récent au plus ancien ; @param int $idEq équipement ; @return array repris (bool : ancienne playlist « Favoris » déjà reprise), titres */
	public static function lire($idEq) {
		$fichier = self::dossier() . '/' . intval($idEq) . '.json';
		return self::decoder(is_file($fichier) ? @file_get_contents($fichier) : '');
	}

	/**
	 * Change la liste d'un lecteur sous verrou (la tuile et le démon peuvent écrire en même temps).
	 * @param int $idEq équipement ; callable $changer reçoit la liste (lire) et rend la nouvelle ; @return array liste écrite ; @throws Exception écriture impossible
	 */
	private static function changer($idEq, $changer) {
		$dossier = self::dossier();
		if (!is_dir($dossier)) {
			@mkdir($dossier, 0775, true);
		}
		// Le dossier data de Jeedom est servi par le serveur web : cette liste personnelle ne doit pas l'être
		if (is_dir($dossier) && !is_file($dossier . '/.htaccess')) {
			@file_put_contents($dossier . '/.htaccess', "Require all denied\n");
		}
		$f = @fopen($dossier . '/' . intval($idEq) . '.json', 'c+');
		if ($f === false || !flock($f, LOCK_EX)) {
			throw new Exception(__('Le plugin ne peut pas écrire dans le dossier data/eversolo/favoris de Jeedom.', __FILE__));
		}
		try {
			$avant = self::decoder(stream_get_contents($f));
			$apres = $changer($avant);
			if ($apres !== $avant) {
				$texte = json_encode(array('version' => 1, 'repris' => $apres['repris'], 'titres' => $apres['titres']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
				if ($texte === false || !rewind($f) || fwrite($f, $texte) !== strlen($texte)) {
					throw new Exception(__('Écriture de la liste des favoris impossible.', __FILE__));
				}
				ftruncate($f, strlen($texte));
				fflush($f);
			}
			return $apres;
		} finally {
			flock($f, LOCK_UN);
			fclose($f);
		}
	}

	/** Titre prêt à être gardé : pochette publique seulement ; @param array $t service, id, titre, artiste, album, duree (s), pochette[, catalogue : numéros de l'album et du titre dans le catalogue de la recherche] ; int $le date ; @return array */
	private static function ligne(array $t, $le) {
		$court = function ($texte) { return mb_substr(trim((string) $texte), 0, 200); };
		return array('service' => (string) $t['service'], 'id' => (string) $t['id'], 'titre' => $court($t['titre']), 'artiste' => $court($t['artiste'] ?? ''), 'album' => $court($t['album'] ?? ''),
			'duree' => max(0, intval($t['duree'] ?? 0)), 'pochette' => eversoloApi::imageExterneAutorisee($t['pochette'] ?? '') ? (string) $t['pochette'] : '', 'le' => intval($le))
			+ (isset($t['catalogue'][0], $t['catalogue'][1]) ? array('catalogue' => array((string) $t['catalogue'][0], (string) $t['catalogue'][1])) : array());
	}

	/** Titre dont le numéro chez son service n'est pas encore connu ; @param array $t titre ; @return bool */
	public static function provisoire(array $t) {
		return isset($t['catalogue']) && strpos((string) $t['id'], self::PROVISOIRE) === 0;
	}

	/** Titre et artiste réduits à leurs mots, sans précision d'édition ni invités, pour reconnaître un titre d'un catalogue à l'autre ; @param array $t titre, artiste ; @return string */
	public static function empreinte(array $t) {
		return eversoloRecherche::nomCourt($t['titre']) . '|' . eversoloRecherche::mots(eversoloAlbums::principal($t['artiste'] ?? ''));
	}

	/** Deux durées (s) d'un même enregistrement ? Une durée inconnue (0) ne départage pas ; @return bool */
	private static function dureeProche($a, $b) {
		return intval($a) === 0 || intval($b) === 0 || abs($a - $b) <= self::ECART_DUREE;
	}

	/**
	 * Favoris d'un service rangés pour retrouver vite les titres d'une recherche (cle ou dansReperes). @param array $titres (lire) ; string $service
	 * @return array ids et catalogue (numéro => clé), noms (empreinte => liste de [clé, durée]) des titres mis depuis la tuile, sans numéro de catalogue ;
	 * Provisoires (même forme que noms) : titres mis depuis une recherche, dont le numéro chez le service manque encore
	 */
	public static function reperes(array $titres, $service) {
		$r = array('ids' => array(), 'catalogue' => array(), 'noms' => array(), 'provisoires' => array());
		foreach ($titres as $t) {
			if ($t['service'] !== $service) {
				continue;
			}
			$cle = self::cle($service, $t['id']);
			$r['ids'][$t['id']] = $cle;
			if (isset($t['catalogue'][1])) {
				$r['catalogue'][$t['catalogue'][1]] = $cle;
				if (self::provisoire($t)) {
					$r['provisoires'][self::empreinte($t)][] = array($cle, $t['duree']);
				}
			} elseif ((eversoloRecherche::SERVICES[$service]['site'] ?? '') !== '') {
				// Seulement quand la recherche ne connaît pas les numéros du service
				$r['noms'][self::empreinte($t)][] = array($cle, $t['duree']);
			}
		}
		return $r;
	}

	/** Clé du favori qui correspond à un titre d'une recherche, ou de « À suivre » (sans catalogue) ; @param array $reperes (reperes) ; array $t id, titre, artiste, duree (s)[, catalogue] ; @return string '' : pas favori */
	public static function dansReperes(array $reperes, array $t) {
		if (isset($reperes['ids'][$t['id']])) {
			return $reperes['ids'][$t['id']];
		}
		$catalogue = isset($t['catalogue'][1]);
		if ($catalogue && isset($reperes['catalogue'][$t['catalogue'][1]])) {
			return $reperes['catalogue'][$t['catalogue'][1]];
		}
		$noms = $reperes[$catalogue ? 'noms' : 'provisoires'];
		foreach (count($noms) > 0 ? ($noms[self::empreinte($t)] ?? array()) : array() as $f) {
			if (self::dureeProche($f[1], $t['duree'])) {
				return $f[0];
			}
		}
		return '';
	}

	/**
	 * Le titre en cours est un favori dont le numéro manquait : il est gardé avec son numéro chez le service, à la même place. @param int $idEq équipement ; array $titre (titreEnCours)
	 * @return array liste (inchangée si aucun favori ne correspond) ; @throws Exception écriture impossible
	 */
	public static function preciser($idEq, array $titre) {
		return self::changer($idEq, function ($d) use ($titre) {
			$empreinte = self::empreinte($titre);
			foreach ($d['titres'] as $i => $t) {
				if ($t['service'] === $titre['service'] && $titre['duree'] > 0 && self::provisoire($t) && self::empreinte($t) === $empreinte && self::dureeProche($t['duree'], $titre['duree'])) {
					$d['titres'][$i] = self::ligne(array('catalogue' => $t['catalogue']) + $titre, $t['le']);
					break;
				}
			}
			return $d;
		});
	}

	/**
	 * Ajoute un titre en tête de la liste (rien s'il y est déjà).
	 * @param int $idEq équipement ; array $titre voir ligne() ; string $adresse adresse de lecture à garder chiffrée ('' : aucune) ; @return array liste ; @throws Exception liste pleine ou écriture impossible
	 */
	public static function ajouter($idEq, array $titre, $adresse = '') {
		return self::changer($idEq, function ($d) use ($titre, $adresse) {
			if (self::rang($d['titres'], self::cle($titre['service'], $titre['id'])) !== null) {
				return $d;
			}
			if (count($d['titres']) >= self::MAXIMUM) {
				throw new Exception(sprintf(__('La liste des favoris est pleine (%s titres).', __FILE__), self::MAXIMUM));
			}
			$ligne = self::ligne($titre, time());
			$chiffree = self::chiffrer($adresse);
			array_unshift($d['titres'], $chiffree === '' ? $ligne : $ligne + array('adresse' => $chiffree));
			return $d;
		});
	}

	/** Retire un titre ; @param int $idEq équipement ; string $cle clé du titre ; @return array liste ; @throws Exception titre absent */
	public static function retirer($idEq, $cle) {
		return self::changer($idEq, function ($d) use ($cle) {
			$rang = self::rang($d['titres'], $cle);
			if ($rang === null) {
				throw new Exception(__('Ce titre n\'est plus dans les favoris.', __FILE__));
			}
			array_splice($d['titres'], $rang, 1);
			return $d;
		});
	}

	/** Place d'un titre dans une liste ; @param array $titres ; string $cle ; @return int|null */
	private static function rang(array $titres, $cle) {
		foreach ($titres as $i => $t) {
			if (self::cle($t['service'], $t['id']) === (string) $cle) {
				return $i;
			}
		}
		return null;
	}

	/** Titre gardé d'après sa clé ; @param int $idEq équipement ; string $cle ; @return array|null */
	public static function titre($idEq, $cle) {
		$titres = self::lire($idEq)['titres'];
		$rang = self::rang($titres, $cle);
		return $rang === null ? null : $titres[$rang];
	}

	/** Adresse de lecture rejouée par le lecteur : gardée à la place de l'ancienne ; @param int $idEq équipement ; string $cle ; string $adresse */
	public static function garderAdresse($idEq, $cle, $adresse) {
		if ($adresse === '' || self::adresse((array) self::titre($idEq, $cle)) === $adresse) {
			return;
		}
		self::changer($idEq, function ($d) use ($cle, $adresse) {
			$rang = self::rang($d['titres'], $cle);
			$chiffree = $rang === null ? '' : self::chiffrer($adresse);
			if ($chiffree !== '') {
				$d['titres'][$rang]['adresse'] = $chiffree;
			}
			return $d;
		});
	}

	/** Adresse chiffrée par Jeedom ; @param string $adresse ; @return string '' si Jeedom ne chiffre pas : l'adresse n'est alors pas gardée */
	private static function chiffrer($adresse) {
		$adresse = (string) $adresse;
		$chiffree = $adresse !== '' && method_exists('utils', 'encrypt') ? (string) utils::encrypt($adresse) : '';
		return $chiffree === '' || strpos($chiffree, $adresse) !== false || utils::decrypt($chiffree) !== $adresse ? '' : $chiffree;
	}

	/** Adresse de lecture d'un titre gardé, à ne jamais journaliser ni envoyer au navigateur ; @param array $titre ; @return string '' si inconnue */
	public static function adresse(array $titre) {
		$adresse = !empty($titre['adresse']) && method_exists('utils', 'decrypt') ? (string) utils::decrypt($titre['adresse']) : '';
		return preg_match('#^https://[^\s"\'<>]+$#', $adresse) === 1 ? $adresse : '';
	}

	/**
	 * Reprend une seule fois les titres de l'ancienne playlist « Favoris » de l'appareil (cœur d'une ancienne version) ; elle n'est ni modifiée ni supprimée.
	 * @param int $idEq équipement ; array $titres titres de la playlist (normaliserMorceaux), du plus ancien au plus récent ; @return array liste
	 */
	public static function reprendre($idEq, array $titres) {
		return self::changer($idEq, function ($d) use ($titres) {
			$le = time() - count($titres);
			foreach ($titres as $i => $t) {
				$service = self::service('', $t['source']);
				if (isset(self::SERVICES[$service]) && $t['piste'] !== '' && self::rang($d['titres'], self::cle($service, $t['piste'])) === null && count($d['titres']) < self::MAXIMUM) {
					array_unshift($d['titres'], self::ligne(array('service' => $service, 'id' => $t['piste']) + $t, $le + $i));
				}
			}
			$d['repris'] = true;
			return $d;
		});
	}

	/**
	 * Remet les titres d'une sauvegarde du plugin dans la liste, sans toucher à ceux qui y sont déjà ; l'ordre d'ajout est gardé. @param int $idEq équipement ;
	 * array $sauves repris (bool), titres ; @return array liste, ajoutes (nombre), sansAdresse (titres Amazon Music illisibles sur ce Jeedom, laissés de côté) ; @throws Exception écriture impossible
	 */
	public static function restaurer($idEq, array $sauves) {
		$ajoutes = 0;
		$sansAdresse = 0;
		$liste = self::changer($idEq, function ($d) use ($sauves, &$ajoutes, &$sansAdresse) {
			foreach (is_array($sauves['titres'] ?? null) ? $sauves['titres'] : array() as $t) {
				if (!is_array($t) || !isset($t['service'], $t['id'], $t['titre']) || !is_string($t['service']) || !isset(self::SERVICES[$t['service']]) || !is_scalar($t['id']) || !is_string($t['titre'])
					|| preg_match('/^[A-Za-z0-9._:-]{1,120}$/', (string) $t['id']) !== 1 || count($d['titres']) >= self::MAXIMUM || self::rang($d['titres'], self::cle($t['service'], $t['id'])) !== null) {
					continue;
				}
				foreach (array('artiste', 'album', 'pochette') as $texte) {
					$t[$texte] = is_string($t[$texte] ?? null) ? $t[$texte] : '';
				}
				if (!is_array($t['catalogue'] ?? null) || count(array_filter($t['catalogue'], 'is_scalar')) !== 2) {
					unset($t['catalogue']);
				}
				$adresse = isset($t['adresse']) && is_string($t['adresse']) ? self::adresse($t) : '';
				if ($t['service'] === 'amazon' && $adresse === '') {
					// Sans son adresse, un titre Amazon Music ne peut pas être relancé
					$sansAdresse++;
					continue;
				}
				$d['titres'][] = self::ligne($t, is_numeric($t['le'] ?? null) ? $t['le'] : time()) + ($adresse !== '' ? array('adresse' => $t['adresse']) : array());
				$ajoutes++;
			}
			usort($d['titres'], function ($a, $b) { return $b['le'] <=> $a['le']; });
			$d['repris'] = $d['repris'] || !empty($sauves['repris']);
			return $d;
		});
		return array('liste' => $liste, 'ajoutes' => $ajoutes, 'sansAdresse' => $sansAdresse);
	}

	/** Efface la liste d'un lecteur supprimé ; @param int $idEq équipement */
	public static function supprimer($idEq) {
		@unlink(self::dossier() . '/' . intval($idEq) . '.json');
	}

	/**
	 * Titre de streaming en cours, s'il peut devenir un favori (service de SERVICES, titre que le plugin saura relancer).
	 * @param array $brut réponse de getState ; @return array|null service, id ('' : le lecteur ne redonne pas le numéro d'un titre relancé), titre, artiste, album, duree (s), pochette
	 */
	public static function titreEnCours(array $brut) {
		$m = isset($brut['playingMusic']) && is_array($brut['playingMusic']) ? $brut['playingMusic'] : array();
		if (intval($m['sourceType'] ?? -1) === self::SERVICES['soundcloud']['source'] && empty($m['stationId'])) {
			$id = intval($m['id'] ?? 0);
			$titre = trim((string) ($m['title'] ?? ''));
			return $id === 0 || $titre === '' ? null : array('service' => 'soundcloud', 'id' => eversoloApi::numeroSoundcloud($id), 'titre' => $titre, 'artiste' => trim((string) ($m['artist'] ?? '')),
				'album' => trim((string) ($m['album'] ?? '')), 'duree' => intdiv(max(0, intval($brut['duration'] ?? 0)), 1000), 'pochette' => (string) ($m['albumArtBig'] ?? $m['albumArt'] ?? ''));
		}
		$t = eversoloApi::memoireStreaming($brut);
		if ($t === null || !isset(self::SERVICES[$t['service']]) || ($t['id'] !== '' && in_array($t['service'], eversoloApi::SERVICES_AIRABLE, true) && !eversoloApi::numeroServiceValide($t['service'], 'titre', $t['id']))) {
			return null;
		}
		return array('service' => $t['service'], 'id' => $t['id'], 'titre' => $t['titre'], 'artiste' => $t['artiste'], 'album' => $t['album'], 'duree' => intdiv($t['duree'], 1000), 'pochette' => $t['pochette']);
	}

	/* ------------------------------------------------------------ Favoris de l'appareil ------------------------------------------------------------ */

	/** Clé d'un service d'après l'étiquette ou le numéro de source du lecteur ; @param string $tag ; int $source ; @return string clé de SERVICES, sinon l'étiquette nettoyée ('' si aucune) */
	public static function service($tag, $source = 0) {
		foreach (self::SERVICES as $cle => $s) {
			if ($s['source'] === intval($source)) {
				return $cle;
			}
		}
		$tag = mb_substr(preg_replace('/[^a-z0-9]/', '', preg_replace('/sdks?$/', '', mb_strtolower((string) $tag))), 0, 40);
		$autres = array('amazonmusic' => 'amazon', 'apple' => 'applemusic');
		return isset($autres[$tag]) ? $autres[$tag] : $tag;
	}

	/** Pochette d'Apple Music : taille mise à la place de {w} et {h} quand le lecteur donne le modèle d'adresse ; @param mixed $adresse ; @return string */
	private static function imageApple($adresse) {
		return is_string($adresse) ? strtr($adresse, array('{w}' => '400', '{h}' => '400', '{c}' => 'bb', '{f}' => 'jpg')) : '';
	}

	/**
	 * Titres d'une playlist ou d'un album Apple Music des favoris de l'appareil (relevé : relationships.tracks.data).
	 * @param array $brut contenu de rawJson ; @return array liste de titres pour eversoloApi::commandeApple (id, titre, artiste, album, pochette, duree en ms, idBiblio)
	 */
	private static function titresApple(array $brut) {
		$titres = array();
		foreach (is_array($brut['relationships']['tracks']['data'] ?? null) ? $brut['relationships']['tracks']['data'] : array() as $t) {
			$a = is_array($t['attributes'] ?? null) ? $t['attributes'] : array();
			$propre = (string) ($t['id'] ?? '');
			// Titre de la bibliothèque du compte (« i.… ») : son numéro public est à part
			$id = (string) ($a['playParams']['catalogId'] ?? $propre);
			if (preg_match('/^[1-9][0-9]{0,18}$/D', $id) === 1) {
				$titres[] = array('id' => $id, 'titre' => (string) ($a['name'] ?? ''), 'artiste' => (string) ($a['artistName'] ?? ''), 'album' => (string) ($a['albumName'] ?? ''),
					'pochette' => self::imageApple($a['artwork']['url'] ?? ''), 'duree' => intval($a['durationInMillis'] ?? 0), 'idBiblio' => preg_match('/^i\.[A-Za-z0-9]{1,40}$/D', $propre) === 1 ? $propre : '');
			}
		}
		return $titres;
	}

	/**
	 * Favori de l'appareil ramené à ce que le plugin utilise. « adresse » et « titres » contiennent des adresses liées au compte : voir sansAdresses().
	 * @param array $e élément de getDeviceFavorites ; string $genre clé de GENRES ; @return array|null ref (empreinte, seule envoyée au navigateur), service, tag, genre, nom, auteur, nombre, pochette, le, item, adresse, titres
	 */
	private static function normaliser(array $e, $genre) {
		$brut = is_array($e['rawJson'] ?? null) ? $e['rawJson'] : json_decode((string) ($e['rawJson'] ?? ''), true);
		$brut = is_array($brut) ? $brut : array();
		$tag = (string) ($e['platformTag'] ?? '');
		$service = self::service($tag, $e['fromType'] ?? 0);
		$item = is_scalar($e['itemId'] ?? null) ? (string) $e['itemId'] : '';
		$nom = trim((string) ($e['title'] ?? ($brut['title'] ?? '')));
		// Favoris de la bibliothèque : déjà dans leur onglet
		if ($service === '' || $service === 'local' || $nom === '' || $item === '') {
			return null;
		}
		$https = function ($adresse) { return is_string($adresse) && preg_match('#^https://[^\s"\'<>]+$#', $adresse) === 1 ? $adresse : ''; };
		$titres = array_values(array_filter(is_array($brut['content']['entries'] ?? null) ? $brut['content']['entries'] : array(), function ($t) use ($https) {
			return is_array($t) && isset($t['id'][1], $t['id'][2]) && $t['id'][1] === 'track' && $https($t['url'] ?? '') !== '';
		}));
		$nombre = intval($brut['content']['collection']['size'] ?? 0);
		$infos = is_array($brut['attributes'] ?? null) ? $brut['attributes'] : array();
		if ($service === 'applemusic') {
			$titres = self::titresApple($brut);
			// Une playlist d'Apple ne donne pas son nombre de titres : compté sur la liste, sauf si elle peut être incomplète (100 titres par page)
			$nombre = intval($infos['trackCount'] ?? 0) ?: (count($titres) < 100 && !isset($brut['relationships']['tracks']['next']) ? count($titres) : 0);
		}
		$pochette = '';
		foreach (array(self::imageApple($e['coverUrl'] ?? ''), $brut['images'][0]['url'] ?? '', self::imageApple($infos['artwork']['url'] ?? '')) as $image) {
			if ($pochette === '' && is_string($image) && eversoloApi::imageExterneAutorisee($image)) {
				$pochette = $image;
			}
		}
		// Le sous-titre du lecteur : artiste d'un album, auteur d'une playlist
		$auteur = $genre === 'artistes' ? '' : trim((string) ($e['subtitle'] ?? ''));
		if ($auteur === '' && $genre === 'albums') {
			$auteur = trim((string) ($brut['artist']['title'] ?? ($titres[0]['artist']['title'] ?? ($infos['artistName'] ?? ''))));
		}
		return array('ref' => sha1($service . '|' . $genre . '|' . $item), 'service' => $service, 'tag' => $tag, 'genre' => $genre, 'nom' => mb_substr($nom, 0, 200), 'auteur' => mb_substr($auteur, 0, 200),
			'nombre' => max(0, $nombre), 'pochette' => $pochette, 'le' => intval(floatval($e['favoriteAt'] ?? 0) / 1000), 'item' => $item,
			'adresse' => $https($e['navigation']['detailUrl'] ?? '') ?: $https($brut['url'] ?? ''), 'titres' => $titres);
	}

	/**
	 * Favoris de l'appareil d'un genre, du plus récent au plus ancien (200 au plus). Un lecteur dont la version ne les connaît pas rend une liste vide.
	 * @param eversoloApi $api ; string $genre clé de GENRES ; @return array liste de normaliser() ; @throws Exception lecteur injoignable
	 */
	public static function appareil($api, $genre) {
		$liste = array();
		for ($debut = 0; $debut < 200; $debut += 50) {
			try {
				$r = $api->requete('/ZidooMusicControl/v2/getDeviceFavorites', array('start' => $debut, 'count' => 50, 'favoriteType' => self::GENRES[$genre]));
			} catch (Exception $e) {
				if (strpos($e->getMessage(), 'injoignable') !== false) {
					throw $e;
				}
				break;
			}
			$page = isset($r['array']) && is_array($r['array']) ? $r['array'] : array();
			foreach ($page as $e) {
				$f = is_array($e) ? self::normaliser($e, $genre) : null;
				if ($f !== null) {
					$liste[$f['ref']] = $f;
				}
			}
			if (count($page) < 50) {
				break;
			}
		}
		usort($liste, function ($a, $b) { return $b['le'] - $a['le']; });
		return $liste;
	}

	/** Le plugin sait-il lancer ce favori ? Liste d'Airable avec ses titres, ou playlist et album d'Apple Music ; @param array $f favori (normaliser) ; @return bool */
	public static function lancable(array $f) {
		return ($f['adresse'] !== '' && count($f['titres']) > 0) || self::apple($f);
	}

	/**
	 * Favori d'Apple Music que le plugin sait lancer : playlist (pl.…, p.…) ou album (numéro, l.…) avec ses titres ; pour un album, le numéro public suffit.
	 * @param array $f favori (normaliser) ; @return bool
	 */
	public static function apple(array $f) {
		if ($f['service'] !== 'applemusic') {
			return false;
		}
		$numero = $f['genre'] === 'albums' && preg_match('/^[1-9][0-9]{0,14}$/D', $f['item']) === 1;
		return $numero || (count($f['titres']) > 0 && preg_match($f['genre'] === 'playlists' ? '/^pl?\.[A-Za-z0-9.-]{1,80}$/D' : '/^l\.[A-Za-z0-9]{1,40}$/D', $f['item']) === 1);
	}

	/** Ce favori peut-il être ajouté en entier à une playlist de l'appareil ? Apple Music, avec ses titres ; @param array $f favori (normaliser) ; @return bool */
	public static function ajoutable(array $f) {
		return self::apple($f) && count($f['titres']) > 0;
	}

	/** Favori de l'appareil sans rien qui touche au compte, pour le cache et la fenêtre ; @param array $f favori (normaliser) ; @return array avec lancable et ajoutable (bool) */
	public static function sansAdresses(array $f) {
		return array('lancable' => self::lancable($f), 'ajoutable' => self::ajoutable($f)) + array_diff_key($f, array('adresse' => 1, 'titres' => 1, 'item' => 1));
	}

	/**
	 * Commande de lecture d'une liste d'Airable à partir d'un titre, telle que l'appli Eversolo l'envoie (capture). Contient des adresses liées au compte.
	 * @param array $f favori de l'appareil (normaliser) ; array $titre titre d'Airable (title, id, artist, images, streams, url) ; @return array chemin et paramètres
	 */
	public static function commandeListe(array $f, array $titre) {
		$flux = is_array($titre['streams'][0] ?? null) ? $titre['streams'][0] : array();
		$codec = is_array($flux['codec'] ?? null) ? $flux['codec'] : array();
		$options = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
		$json = array('name' => (string) ($titre['title'] ?? ''), 'id' => (string) $titre['id'][2],
			'streams' => array(array('quality' => (string) ($flux['quality'] ?? ''), 'audioType' => (string) ($codec['name'] ?? ''), 'codec' => json_encode($codec, $options))),
			'sourceFrom' => $f['tag'], 'artistName' => (string) ($titre['artist']['title'] ?? ''), 'albumArtUrl' => (string) ($titre['images'][0]['url'] ?? ''));
		return array('/ZidooMusicControl/v2/playAirAbleServerMusicList', array('playlistUrl' => $f['adresse'], 'musicJson' => json_encode($json, $options), 'isShuffle' => 0, 'trackUrl' => $titre['url'],
			'page' => 0, 'type' => 0, 'playMode' => -1, 'playlistId' => -1));
	}

	/**
	 * Commande qui relance un titre Amazon Music seul : il part avec l'adresse d'une playlist ou d'un album favori de l'appareil, qui s'enchaîne ensuite (essai).
	 * @param array $t titre gardé (id, titre, artiste, pochette) ; array $listes favoris de l'appareil (appareil) ; string $adresse adresse du titre si l'appelant la connaît, sinon celle gardée avec $t ; @return array|null chemin et paramètres ; null s'il manque une liste Amazon ou l'adresse du titre
	 */
	public static function commandeAmazon(array $t, array $listes, $adresse = '') {
		$listes = array_values(array_filter($listes, function ($f) { return $f['service'] === 'amazon' && $f['adresse'] !== '' && count($f['titres']) > 0; }));
		foreach ($listes as $f) {
			foreach ($f['titres'] as $entree) {
				// Le titre est dans cette liste : son adresse y est à jour
				if ((string) $entree['id'][2] === $t['id']) {
					return self::commandeListe($f, $entree);
				}
			}
		}
		$adresse = $adresse !== '' ? $adresse : self::adresse($t);
		if (count($listes) === 0 || $adresse === '') {
			return null;
		}
		return self::commandeListe($listes[0], array('title' => $t['titre'], 'id' => array('amazon', 'track', $t['id']), 'artist' => array('title' => $t['artiste'] ?? ''), 'images' => array(array('url' => $t['pochette'] ?? '')),
			'streams' => $listes[0]['titres'][0]['streams'] ?? array(), 'url' => $adresse));
	}
}
