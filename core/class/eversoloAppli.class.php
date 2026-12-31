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
 * Apple Music, Amazon Music… ouvertes sur le lecteur par « Apps » (playType 8). playOrPause les met en pause, mais le lecteur continue
 * d'annoncer « Lecture » : seule la position, qui ne bouge plus, dit la vérité. Et comme il se croit en lecture, un second playOrPause ne les relance pas :
 * la musique repart en choisissant de nouveau son titre dans la file, puis en revenant à sa position.
 */
class eversoloAppli {
	/** Secondes sans mouvement de la position avant de dire « Pause » (le lecteur la met à jour en continu) */
	const IMMOBILE = 1.5;
	/** Après une commande, son résultat est affiché tout de suite et gardé pendant ces secondes, le temps que l'application obéisse */
	const ATTENTE = 3.0;
	/** Secondes entre deux lectures de l'état pendant une reprise (0 : essais), et lectures avant d'abandonner */
	public static $pause = 0.5;
	const ESSAIS = 8;
	/** Une reprise à moins de ces millisecondes de l'endroit de la pause n'est pas corrigée */
	const ECART = 5000;

	/**
	 * Vrai statut d'une application, d'après le mouvement de sa position.
	 * @param array $memoire résultat du relevé d'avant (array vide au départ) ; string $annonce statut donné par le lecteur ; string $titre titre et artiste ; int $ms position ; float $maintenant
	 * @return array statut, titre, ms, depuis (la position n'a pas bougé depuis), lu (heure du relevé), attendu (statut commandé), jusque (gardé jusqu'à)
	 */
	public static function statut(array $memoire, $annonce, $titre, $ms, $maintenant) {
		$m = $memoire + array('statut' => $annonce, 'titre' => $titre, 'ms' => -1, 'depuis' => $maintenant, 'lu' => $maintenant, 'attendu' => '', 'jusque' => 0);
		$ecart = $ms - $m['ms'];
		$suit = $titre === $m['titre'] && $m['ms'] >= 0;
		if ($annonce !== 'Lecture') {
			$m['statut'] = $annonce;
		} elseif ($suit && $ecart === 0) {
			$m['statut'] = $maintenant - $m['depuis'] >= self::IMMOBILE ? 'Pause' : $m['statut'];
		} elseif ($suit && $ecart > 0 && $ecart <= ($maintenant - $m['lu']) * 1000 + 1000) {
			$m['statut'] = 'Lecture';
		}
		// Sinon : titre changé ou saut dans le titre ; l'état d'avant reste, une application en pause peut changer de titre sans repartir
		if (!$suit || $ecart !== 0) {
			$m['depuis'] = $maintenant;
		}
		$m = array_merge($m, array('titre' => $titre, 'ms' => $ms, 'lu' => $maintenant));
		if ($m['attendu'] !== '' && ($maintenant >= $m['jusque'] || $m['statut'] === $m['attendu'])) {
			$m['attendu'] = '';
		}
		return $m;
	}

	/** Statut à montrer : celui qui vient d'être commandé, le temps que l'application obéisse, sinon celui du relevé ; @param array $m (statut) ; @return string */
	public static function affiche(array $m) {
		return $m['attendu'] !== '' ? $m['attendu'] : $m['statut'];
	}

	/** Titre, artiste, position et état d'une application dans une réponse de getState ; @return array titre, artiste, ms, joue (annoncé par le lecteur) */
	private static function lire(array $etat) {
		$info = isset($etat['everSoloPlayInfo']['everSoloPlayAudioInfo']) && is_array($etat['everSoloPlayInfo']['everSoloPlayAudioInfo']) ? $etat['everSoloPlayInfo']['everSoloPlayAudioInfo'] : array();
		return array('titre' => (string) ($info['songName'] ?? ''), 'artiste' => (string) ($info['artistName'] ?? ''), 'ms' => intval($etat['position'] ?? 0), 'joue' => intval($etat['state'] ?? -1) === eversoloApi::ETAT_LECTURE);
	}

	/** Attend que la musique avance vraiment ; @param string $titre titre voulu, '' : n'importe lequel ; @return int position en millisecondes, -1 si elle n'avance pas */
	private static function avance($api, $titre) {
		$avant = null;
		for ($essai = 0; $essai < self::ESSAIS; $essai++) {
			usleep(intval(self::$pause * 1000000));
			$vu = self::lire($api->getEtat());
			if ($avant !== null && $vu['titre'] === $avant['titre'] && ($titre === '' || $vu['titre'] === $titre) && $vu['ms'] > $avant['ms']) {
				return $vu['ms'];
			}
			$avant = $vu;
		}
		return -1;
	}

	/**
	 * Remet en lecture une application en pause : le même titre est choisi de nouveau dans sa file ; s'il ne repart pas, un autre titre est lancé un instant, puis le bon.
	 * Il reprend ensuite là où il s'était arrêté. @param eversoloApi $api ; array $etat réponse de getState ; @return bool vrai si la musique avance
	 */
	public static function reprendre($api, array $etat) {
		$t = self::lire($etat);
		if (!$t['joue']) {
			// Le lecteur sait que l'application est en pause : la bascule ordinaire peut suffire
			$api->lecturePause();
			if (self::avance($api, '') >= 0) {
				return true;
			}
		}
		$rang = $api->rangEnCours($t['titre'], $t['artiste']);
		if ($rang < 0) {
			return false;
		}
		$api->lirePisteFile($rang);
		$ms = self::avance($api, $t['titre']);
		if ($ms < 0) {
			try {
				$api->lirePisteFile($rang > 0 ? $rang - 1 : 1);
			} catch (Exception $e) {
				// Un seul titre dans la file : pas de détour possible
				return false;
			}
			self::avance($api, '');
			$api->lirePisteFile($rang);
			$ms = self::avance($api, $t['titre']);
		}
		if ($ms >= 0 && abs($ms - $t['ms']) > self::ECART) {
			$api->allerA(intval($t['ms'] / 1000));
		}
		return $ms >= 0;
	}
}
