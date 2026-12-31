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
 * Podcasts du lecteur. Fonctions sans état (clés, mise en forme des réponses du lecteur, lecture sûre d'un
 * flux RSS public, analyse du flux). Le lecteur ne propose pas d'appel « épisodes d'un podcast » : le plugin lit lui-même
 * le flux RSS (adresse publique donnée par le lecteur) puis envoie l'épisode choisi au lecteur (playPodcastMusic).
 * Les adresses des flux et des fichiers audio restent côté serveur : le navigateur ne reçoit que des clés.
 */
class eversoloPodcast {
	/** Source de lecture « Podcast » du lecteur (getState : playingMusic.sourceType) */
	const SOURCE = 30;
	/** Flux RSS : taille et délai maximum, premiers octets lus pour la langue, épisodes gardés */
	const FLUX_MAX = 4194304;
	const DELAI_FLUX = 10;
	const TETE_MAX = 16384;
	const EPISODES_MAX = 300;
	/** Épisodes par page de la fiche */
	const PAGE_EPISODES = 20;
	/** Images d'un podcast : taille maximum et délai */
	const IMAGE_MAX = 3145728;
	const DELAI_IMAGE = 5;
	/** Langues du filtre : code => libellé */
	const LANGUES = array(
		'fr' => 'Français', 'en' => 'Anglais', 'de' => 'Allemand', 'es' => 'Espagnol', 'it' => 'Italien', 'pt' => 'Portugais',
		'nl' => 'Néerlandais', 'ru' => 'Russe', 'ar' => 'Arabe', 'ja' => 'Japonais', 'zh' => 'Chinois',
	);
	/** Modes de la fenêtre Podcasts */
	const MODES = array('top', 'recherche', 'abonnements', 'recents', 'historique');
	/** Mode de lecture envoyé avec un épisode (seule valeur relevée sur l'appli Eversolo) */
	const MODE_LECTURE = 3;

	/** Clé d'un podcast : empreinte de l'adresse de son flux, ou « i » et l'identifiant Apple quand le flux n'est pas encore connu */
	public static function cle($feed, $idApple = '') {
		$feed = trim((string) $feed);
		if ($feed !== '') {
			return substr(sha1($feed), 0, 16);
		}
		return preg_match('/^[0-9]{1,12}$/', (string) $idApple) === 1 ? 'i' . $idApple : '';
	}

	/** Clé valide (seule forme acceptée venant du navigateur) */
	public static function cleValide($cle) {
		return preg_match('/^(?:[0-9a-f]{16}|i[0-9]{1,12})$/', (string) $cle) === 1;
	}

	/** Adresse IPv4 ou IPv6 publique (ni privée, ni réservée, ni locale) */
	public static function ipPublique($ip) {
		return filter_var((string) $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
	}

	/**
	 * Adresse http(s) d'un hôte public : sans identifiant, port 80 ou 443 seulement, adresse sans caractère
	 * de contrôle. Ne dit rien de l'adresse IP de l'hôte (voir resoudre).
	 */
	public static function adressePubliqueValide($url) {
		$url = (string) $url;
		if ($url === '' || strlen($url) > 2000 || preg_match('/^[\x21-\x7E]+$/', $url) !== 1) {
			return false;
		}
		$p = parse_url($url);
		if (!is_array($p) || !isset($p['scheme'], $p['host']) || !in_array(strtolower($p['scheme']), array('http', 'https'), true)) {
			return false;
		}
		if (isset($p['user']) || isset($p['pass'])) {
			return false;
		}
		if (isset($p['port']) && !in_array(intval($p['port']), array(80, 443), true)) {
			return false;
		}
		return $p['host'] !== '' && strtolower($p['host']) !== 'localhost';
	}

	/** Première adresse IPv4 publique d'un hôte ('' si l'hôte n'en a pas ou en a une non publique) */
	public static function resoudre($hote) {
		$hote = trim((string) $hote, '[]');
		if (filter_var($hote, FILTER_VALIDATE_IP) !== false) {
			return (self::ipPublique($hote) && filter_var($hote, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) ? $hote : '';
		}
		$adresses = @gethostbynamel($hote);
		if (!is_array($adresses) || count($adresses) == 0) {
			return '';
		}
		foreach ($adresses as $ip) {
			if (!self::ipPublique($ip)) {
				return '';
			}
		}
		return $adresses[0];
	}

	/**
	 * Lit une adresse Internet publique, sans jamais joindre le réseau local : l'adresse IP de chaque hôte (redirections
	 * comprises, 4 au plus) est contrôlée puis imposée à cURL. Taille limitée à $max octets ; avec $tete, la lecture
	 * s'arrête sans erreur après $max octets (début d'un flux).
	 * @return array corps, type (Content-Type en minuscules)
	 * @throws Exception adresse refusée, hôte non public, échec ou fichier trop gros
	 */
	public static function telecharger($url, $max, $delai, $tete = false) {
		for ($saut = 0; $saut < 5; $saut++) {
			if (!self::adressePubliqueValide($url)) {
				throw new Exception('Adresse refusée');
			}
			$p = parse_url($url);
			$hote = $p['host'];
			$https = strtolower($p['scheme']) === 'https';
			$ip = self::resoudre($hote);
			if ($ip === '') {
				throw new Exception('Hôte refusé');
			}
			$corps = '';
			$type = '';
			$lieu = '';
			$trop = false;
			$ch = curl_init($url);
			curl_setopt_array($ch, array(
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_CONNECTTIMEOUT => 4,
				CURLOPT_TIMEOUT => max(1, intval($delai)),
				CURLOPT_FOLLOWLOCATION => false,
				CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
				CURLOPT_RESOLVE => array($hote . ':' . ($https ? 443 : 80) . ':' . $ip),
				CURLOPT_USERAGENT => 'Jeedom-eversolo',
				CURLOPT_ENCODING => '',
				CURLOPT_HEADERFUNCTION => function ($c, $ligne) use (&$type, &$lieu) {
					if (stripos($ligne, 'content-type:') === 0) {
						$type = strtolower(trim(explode(';', substr($ligne, 13))[0]));
					} elseif (stripos($ligne, 'location:') === 0) {
						$lieu = trim(substr($ligne, 9));
					}
					return strlen($ligne);
				},
				CURLOPT_WRITEFUNCTION => function ($c, $morceau) use (&$corps, &$trop, $max, $tete) {
					$corps .= $morceau;
					if (strlen($corps) > $max) {
						$trop = true;
						return 0;
					}
					return strlen($morceau);
				},
			));
			curl_exec($ch);
			$code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
			curl_close($ch);
			if ($code >= 300 && $code < 400 && $lieu !== '') {
				// Redirection : adresse relative ou absolue, contrôlée au tour suivant
				$url = self::adresseAbsolue($url, $lieu);
				continue;
			}
			if ($trop) {
				if ($tete) {
					return array('corps' => substr($corps, 0, $max), 'type' => $type);
				}
				throw new Exception('Fichier trop gros');
			}
			if ($code < 200 || $code >= 300) {
				throw new Exception('Réponse HTTP ' . $code);
			}
			return array('corps' => $corps, 'type' => $type);
		}
		throw new Exception('Trop de redirections');
	}

	/** Adresse d'une redirection (relative ou absolue) par rapport à l'adresse demandée */
	public static function adresseAbsolue($base, $lieu) {
		if (preg_match('#^https?://#i', $lieu) === 1) {
			return $lieu;
		}
		$p = parse_url($base);
		$debut = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
		if (strpos($lieu, '//') === 0) {
			return $p['scheme'] . ':' . $lieu;
		}
		if (isset($lieu[0]) && $lieu[0] === '/') {
			return $debut . $lieu;
		}
		$chemin = isset($p['path']) ? preg_replace('#/[^/]*$#', '/', $p['path']) : '/';
		return $debut . $chemin . $lieu;
	}

	/**
	 * Image d'un podcast (pochette) lue sur Internet : type vérifié sur les premiers octets (JPEG, PNG, GIF, WebP ;
	 * jamais de SVG), taille limitée.
	 * @return array type, donnees
	 */
	public static function lireImage($url) {
		$r = self::telecharger($url, self::IMAGE_MAX, self::DELAI_IMAGE);
		$d = $r['corps'];
		if (substr($d, 0, 3) === "\xFF\xD8\xFF") {
			$type = 'image/jpeg';
		} elseif (substr($d, 0, 4) === "\x89PNG") {
			$type = 'image/png';
		} elseif (substr($d, 0, 3) === 'GIF') {
			$type = 'image/gif';
		} elseif (substr($d, 0, 4) === 'RIFF' && substr($d, 8, 4) === 'WEBP') {
			$type = 'image/webp';
		} else {
			throw new Exception('Contenu qui n\'est pas une image');
		}
		return array('type' => $type, 'donnees' => $d);
	}

	/** Code de langue court d'un flux (« fr-FR » => « fr », « en_US » => « en ») ; '' si illisible */
	public static function normaliserLangue($langue) {
		$langue = strtolower(trim((string) $langue));
		if (preg_match('/^([a-z]{2,3})(?:[-_][a-z0-9]+)*$/', $langue, $m) !== 1) {
			return '';
		}
		return $m[1];
	}

	/** Langue écrite au début d'un flux RSS (balise language du canal) ; '' si absente */
	public static function langueDepuisTete($xml) {
		if (preg_match('#<language>\s*(?:<!\[CDATA\[)?\s*([A-Za-z0-9_-]{2,12})#', (string) $xml, $m) === 1) {
			return self::normaliserLangue($m[1]);
		}
		return '';
	}

	/** Durée d'un épisode en secondes : « 1:02:03 », « 45:10 » ou « 2750 » */
	public static function duree($texte) {
		$texte = trim((string) $texte);
		if (preg_match('/^[0-9]+$/', $texte) === 1) {
			return intval($texte);
		}
		if (preg_match('/^(?:([0-9]+):)?([0-9]{1,2}):([0-9]{1,2})$/', $texte, $m) === 1) {
			return intval($m[1]) * 3600 + intval($m[2]) * 60 + intval($m[3]);
		}
		return 0;
	}

	/** Durée en lettres pour la liste : « 2 min », « 1 h 05 » ; '' si inconnue */
	public static function dureeTexte($secondes) {
		$secondes = intval($secondes);
		if ($secondes <= 0) {
			return '';
		}
		if ($secondes < 3600) {
			return max(1, intval(round($secondes / 60))) . ' min';
		}
		return intval($secondes / 3600) . ' h ' . sprintf('%02d', intval(($secondes % 3600) / 60));
	}

	/** Texte brut : balises retirées, espaces réduits, longueur limitée */
	public static function texteBrut($texte, $longueur = 240) {
		$t = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $texte), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
		return mb_strlen($t) > $longueur ? rtrim(mb_substr($t, 0, $longueur - 1)) . '…' : $t;
	}

	/**
	 * Podcasts d'une réponse du lecteur (getTopPodcast, getSearchPodcasts, abonnements…) : champs utiles seulement.
	 * @return array de array(cle, feed, idApple, titre, auteur, description, pochette, abonne, date)
	 */
	public static function normaliserListe($brut) {
		// La liste est dans data, ou dans data.list / podcasts / items / records ; Abonnements, Récents et Historique n'ont
		// jamais été relevés (vides dans les captures) : champs alternatifs acceptés, un podcast n'est gardé qu'une fois
		$liste = array();
		if (is_array($brut) && isset($brut['data']) && is_array($brut['data'])) {
			$liste = $brut['data'];
			foreach (array('list', 'podcasts', 'items', 'records', 'rows') as $sous) {
				if (isset($liste[$sous]) && is_array($liste[$sous])) {
					$liste = $liste[$sous];
					break;
				}
			}
		}
		$premier = function (array $p, array $champs) {
			foreach ($champs as $champ) {
				if (isset($p[$champ]) && (is_string($p[$champ]) || is_numeric($p[$champ])) && trim((string) $p[$champ]) !== '') {
					return $p[$champ];
				}
			}
			return '';
		};
		$podcasts = array();
		$vus = array();
		foreach ($liste as $p) {
			if (!is_array($p)) {
				continue;
			}
			$feed = '';
			foreach (array('feedUrl', 'feed', 'rssUrl', 'podcastFeedUrl', 'feed_url') as $champ) {
				if (isset($p[$champ]) && self::adressePubliqueValide($p[$champ])) {
					$feed = (string) $p[$champ];
					break;
				}
			}
			$brutId = $premier($p, array('imId', 'collectionId', 'podcastId'));
			$idApple = is_numeric($brutId) ? (string) intval($brutId) : '';
			$cle = self::cle($feed, $idApple);
			$titre = self::texteBrut($premier($p, array('title', 'name', 'podcastTitle', 'podcastName', 'collectionName', 'trackName')), 160);
			if ($cle === '' || $titre === '' || isset($vus[$cle])) {
				continue;
			}
			$vus[$cle] = true;
			$pochette = '';
			foreach (array('artworkUrl', 'artworkUrl600', 'artworkUrl100', 'imageUrl', 'image', 'cover') as $champ) {
				if (isset($p[$champ]) && is_string($p[$champ]) && self::adressePubliqueValide($p[$champ])) {
					$pochette = (string) $p[$champ];
					break;
				}
			}
			$podcasts[] = array(
				'cle' => $cle, 'feed' => $feed, 'idApple' => $idApple, 'titre' => $titre,
				'auteur' => self::texteBrut($premier($p, array('subtitle', 'author', 'artistName')), 120),
				'description' => self::texteBrut($premier($p, array('description', 'summary')), 300),
				'pochette' => $pochette, 'abonne' => !empty($p['subscribed']),
				'date' => isset($p['createTime']) ? self::texteBrut($p['createTime'], 10) : '',
			);
		}
		return $podcasts;
	}

	/**
	 * Fiche d'un podcast (getTopPodcastInfo, annuaire Apple) : flux, genre, nombre d'épisodes, pochette.
	 * @return array|null null si le lecteur ne connaît pas ce podcast (réponse vide)
	 */
	public static function normaliserFiche($brut) {
		$r = (is_array($brut) && isset($brut['data']['results'][0]) && is_array($brut['data']['results'][0])) ? $brut['data']['results'][0] : null;
		if ($r === null) {
			return null;
		}
		$feed = (isset($r['feedUrl']) && self::adressePubliqueValide($r['feedUrl'])) ? (string) $r['feedUrl'] : '';
		$pochette = '';
		foreach (array('artworkUrl600', 'artworkUrl100', 'artworkUrl60') as $champ) {
			if (isset($r[$champ]) && self::adressePubliqueValide($r[$champ])) {
				$pochette = (string) $r[$champ];
				break;
			}
		}
		return array(
			'feed' => $feed, 'pochette' => $pochette,
			'titre' => self::texteBrut(isset($r['collectionName']) ? $r['collectionName'] : '', 160),
			'auteur' => self::texteBrut(isset($r['artistName']) ? $r['artistName'] : '', 120),
			'genre' => self::texteBrut(isset($r['primaryGenreName']) ? $r['primaryGenreName'] : '', 40),
			'nbEpisodes' => isset($r['trackCount']) && is_numeric($r['trackCount']) ? intval($r['trackCount']) : 0,
		);
	}

	/**
	 * Analyse un flux RSS de podcast : langue, titre, description, épisodes (titre, date, durée, adresse audio, identifiant).
	 * Refuse les déclarations d'entités (XML hostile) ; l'adresse audio doit être http(s).
	 * @return array langue, titre, description, episodes
	 * @throws Exception flux illisible
	 */
	public static function analyserFlux($xml) {
		$xml = (string) $xml;
		if (stripos($xml, '<!ENTITY') !== false || stripos($xml, '<!DOCTYPE') !== false && stripos($xml, 'SYSTEM') !== false) {
			throw new Exception('Flux refusé');
		}
		$ancien = libxml_use_internal_errors(true);
		$flux = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
		libxml_clear_errors();
		libxml_use_internal_errors($ancien);
		if ($flux === false || !isset($flux->channel)) {
			throw new Exception('Flux illisible');
		}
		$canal = $flux->channel;
		$episodes = array();
		foreach ($canal->item as $item) {
			if (count($episodes) >= self::EPISODES_MAX) {
				break;
			}
			$audio = isset($item->enclosure['url']) ? trim((string) $item->enclosure['url']) : '';
			if (!self::adressePubliqueValide($audio)) {
				continue;
			}
			$itunes = $item->children('http://www.itunes.com/dtds/podcast-1.0.dtd');
			$titre = self::texteBrut((string) $item->title, 200);
			if ($titre === '') {
				continue;
			}
			$date = strtotime((string) $item->pubDate);
			$episodes[] = array(
				'titre' => $titre, 'date' => $date === false ? 0 : $date, 'duree' => isset($itunes->duration) ? self::duree((string) $itunes->duration) : 0,
				'audio' => $audio, 'id' => sha1(isset($item->guid) && (string) $item->guid !== '' ? (string) $item->guid : $audio),
			);
		}
		return array(
			'langue' => self::normaliserLangue((string) $canal->language),
			'titre' => self::texteBrut((string) $canal->title, 160),
			'description' => self::texteBrut((string) $canal->description, 400),
			'episodes' => $episodes,
		);
	}

	/** Langue d'un flux : lit seulement ses premiers octets (la balise language est en tête du canal) */
	public static function langueDuFlux($feed) {
		$r = self::telecharger($feed, self::TETE_MAX, 4, true);
		return self::langueDepuisTete($r['corps']);
	}

	/**
	 * Flux analysé. Un flux très long (des milliers d'épisodes) n'est lu que sur ses FLUX_MAX premiers octets : les épisodes
	 * récents sont en tête. Le flux coupé est refermé après son dernier épisode complet.
	 */
	public static function lireFlux($feed) {
		$r = self::telecharger($feed, self::FLUX_MAX, self::DELAI_FLUX, true);
		return self::analyserFlux(self::refermerFlux($r['corps']));
	}

	/** Flux coupé à la taille maximum : conservé jusqu'au dernier épisode complet puis refermé (flux complet : inchangé) */
	public static function refermerFlux($xml) {
		$xml = (string) $xml;
		if (strlen($xml) < self::FLUX_MAX) {
			return $xml;
		}
		$fin = strripos($xml, '</item>');
		return $fin === false ? $xml : substr($xml, 0, $fin + 7) . '</channel></rss>';
	}

	/** Date d'un épisode en français court (« 13 déc. 2026 ») ; '' si inconnue */
	public static function dateTexte($horodatage) {
		$horodatage = intval($horodatage);
		if ($horodatage <= 0) {
			return '';
		}
		$mois = array('janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.');
		return intval(date('j', $horodatage)) . ' ' . $mois[intval(date('n', $horodatage)) - 1] . ' ' . date('Y', $horodatage);
	}
}
