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
 * Relance d'un titre Amazon Music. Amazon ne donne au lecteur que des adresses de lecture temporaires : un titre d'une file précédente
 * repart quelques minutes après son écoute (capture), puis plus du tout (constat). Quatre voies sont essayées, et chacune ne compte
 * que si le titre joue vraiment (sa position avance) : la file en cours, une playlist ou un album favori de l'appareil (adresses à jour, essai),
 * la liste favorite d'où vient le titre une fois chargée par le lecteur, puis la file précédente.
 * Les adresses, liées au compte, ne sont ni gardées, ni journalisées, ni envoyées au navigateur.
 */
class eversoloAmazon {
	/** Numéro d'Amazon Music dans les files du lecteur (sourceType) */
	const SOURCE = 11;
	/** Secondes entre deux lectures de l'état (0 : essais) */
	public static $pause = 0.5;
	/** Lectures de l'état avant d'abandonner une voie (8 s), et de la file pendant qu'une liste se charge (20 s) */
	const ESSAIS_LECTURE = 16;
	const ESSAIS_FILE = 20;
	/** Une file remplacée depuis moins longtemps (secondes) est essayée avant de recharger toute la liste */
	const FILE_RECENTE = 600;

	/**
	 * Relance un titre et vérifie qu'il joue.
	 * @param eversoloApi $api ; array $t id (numéro Amazon), titre, artiste, album (dans une file : nom de la playlist ou de l'album d'où vient le titre), pochette ;
	 * string $adresse adresse de lecture connue ou '' ; string $fichier, int $idFile file précédente et identifiant du titre dans cette file ('' et 0 : à chercher) ;
	 * callable|null $noter reçoit le résultat de chaque voie, sans adresse
	 * @return string 'joue' ; 'liste' : sa playlist est lancée mais il n'y est plus ; '' : rien n'a marché
	 */
	public static function relancer($api, array $t, $adresse = '', $fichier = '', $idFile = 0, $noter = null) {
		$listes = array();
		foreach (array('playlists', 'albums') as $genre) {
			try {
				$listes = array_merge($listes, eversoloFavoris::appareil($api, $genre));
			} catch (Exception $e) {
				// Sans favoris de l'appareil, il reste les files du lecteur
			}
		}
		// Le nom d'une file porte l'heure, en millisecondes, où elle a été remplacée
		$recente = preg_match('/^queue([0-9]{13})$/', (string) $fichier, $r) === 1 && time() - intval($r[1] / 1000) < self::FILE_RECENTE;
		foreach ($recente ? array('en cours', 'favori', 'précédente', 'liste') : array('en cours', 'favori', 'liste', 'précédente') as $voie) {
			try {
				if ($voie === 'en cours') {
					$bon = self::parFile($api, $t);
				} elseif ($voie === 'favori') {
					$commande = eversoloFavoris::commandeAmazon($t, $listes, $adresse);
					$bon = $commande === null ? null : self::envoyer($api, $commande, $t);
				} elseif ($voie === 'liste') {
					$bon = self::parListe($api, $t, $listes);
				} else {
					$bon = self::parFilePrecedente($api, $t, (string) $fichier, intval($idFile));
				}
			} catch (Exception $e) {
				$bon = 'refusée par le lecteur';
			}
			if ($noter !== null && $bon !== null) {
				$noter($voie . ' : ' . ($bon === true ? 'joue' : ($bon === false ? 'ne joue pas' : $bon)));
			}
			if ($bon === true) {
				return 'joue';
			}
			if ($bon === self::ABSENT) {
				return 'liste';
			}
		}
		return '';
	}

	/** Résultat de parListe : la liste joue, mais le titre n'y est plus */
	const ABSENT = 'titre absent de la liste';

	/** Envoie une commande de lecture et attend le titre ; @param eversoloApi $api ; array $commande chemin et paramètres ; array $t titre attendu ; @return bool le titre joue */
	private static function envoyer($api, array $commande, array $t) {
		$api->jouerCommande($commande);
		return self::joue($api, $t);
	}

	/**
	 * Le titre voulu joue-t-il vraiment ? Le lecteur annonce un titre avant de le lire, même s'il n'y arrive pas : seule une position qui avance le prouve.
	 * @param eversoloApi $api ; array $t id, titre ; @return bool faux après ESSAIS_LECTURE lectures
	 */
	private static function joue($api, array $t) {
		for ($essai = 0; $essai < self::ESSAIS_LECTURE; $essai++) {
			usleep(intval(self::$pause * 1000000));
			try {
				$e = $api->getEtat();
			} catch (Exception $x) {
				continue;
			}
			$m = eversoloApi::memoireStreaming($e);
			$meme = $m !== null && $m['service'] === 'amazon' && (($m['id'] !== '' && $m['id'] === (string) $t['id']) || self::pareil($m['titre'], $t['titre']));
			$position = intval($e['position'] ?? 0);
			// Au début d'un lancement, la position peut encore être celle du titre d'avant : le titre voulu vient de commencer
			if ($meme && intval($e['state'] ?? -1) === eversoloApi::ETAT_LECTURE && $position > 0 && $position < 30000) {
				return true;
			}
		}
		return false;
	}

	/** Titre d'une liste du lecteur (normaliserMorceaux) : celui-là ? Par son numéro Amazon, sinon par le titre et l'artiste ; @return bool */
	private static function estLui(array $m, array $t) {
		return $m['source'] === self::SOURCE && (((string) $t['id'] !== '' && $m['piste'] === (string) $t['id']) || (self::pareil($m['titre'], $t['titre']) && self::pareil($m['artiste'], $t['artiste'])));
	}

	/** Deux textes égaux, sans tenir compte des majuscules ni des espaces autour ; vides : non */
	private static function pareil($a, $b) {
		$a = mb_strtolower(trim((string) $a));
		return $a !== '' && $a === mb_strtolower(trim((string) $b));
	}

	/** Cherche un titre dans la file en cours, par pages ; @param int $debut premier rang lu ; @return array|null titre (normaliserMorceaux), null s'il n'y est pas (encore) ; int $total reçoit la longueur de la file */
	private static function dansFile($api, array $t, $debut = 0, &$total = 0) {
		do {
			$page = eversoloApi::normaliserMorceaux($api->getFileAttente(eversoloApi::PAGE_FILE, $debut));
			$total = $page['total'];
			foreach ($page['titres'] as $m) {
				if (self::estLui($m, $t)) {
					return $m;
				}
			}
			$debut += eversoloApi::PAGE_FILE;
		} while (count($page['titres']) > 0 && $debut < $total);
		return null;
	}

	/** Voie 1 : le titre est dans la file en cours ; @return bool|null null s'il n'y est pas */
	private static function parFile($api, array $t) {
		$m = self::dansFile($api, $t);
		return $m === null ? null : self::envoyer($api, eversoloApi::commandeTitreFile($m['id'], $m['piste']), $t);
	}

	/**
	 * Voie 3 : la playlist ou l'album d'où vient le titre est dans les favoris de l'appareil, mais le titre n'est pas parmi les 20 premiers, seuls connus :
	 * la liste est lancée (son premier titre s'entend), puis le titre est choisi dès que le lecteur l'a chargé dans sa file.
	 * @return bool|string|null null sans cette liste en favori ; ABSENT si elle joue sans contenir le titre
	 */
	private static function parListe($api, array $t, array $listes) {
		foreach ($listes as $f) {
			if ($f['service'] !== 'amazon' || $f['adresse'] === '' || count($f['titres']) === 0 || !self::pareil($f['nom'], $t['album'] ?? '')) {
				continue;
			}
			$premier = array('id' => (string) $f['titres'][0]['id'][2], 'titre' => (string) ($f['titres'][0]['title'] ?? ''));
			if (!self::envoyer($api, eversoloFavoris::commandeListe($f, $f['titres'][0]), $premier)) {
				return false;
			}
			$debut = 0;
			for ($essai = 0; $essai < self::ESSAIS_FILE; $essai++) {
				$m = self::dansFile($api, $t, $debut, $total);
				if ($m !== null) {
					return self::envoyer($api, eversoloApi::commandeTitreFile($m['id'], $m['piste']), $t);
				}
				if ($f['nombre'] > 0 && $total >= $f['nombre']) {
					break;
				}
				// La suite se charge : la page suivante commence où la file s'arrêtait
				$debut = max(0, $total - 1);
				usleep(intval(self::$pause * 2000000));
			}
			return self::ABSENT;
		}
		return null;
	}

	/** Voie 4 : file précédente (connue, sinon la plus récente qui contient le titre) ; @return bool|null null si aucune ne le contient */
	private static function parFilePrecedente($api, array $t, $fichier, $idFile) {
		if ($fichier === '') {
			foreach ($api->filesPrecedentes() as $f) {
				foreach ($api->titresFilePrecedente($f['fichier'], 0, 200)['titres'] as $m) {
					if (self::estLui($m, $t)) {
						list($fichier, $idFile) = array($f['fichier'], $m['id']);
						break 2;
					}
				}
			}
		}
		if ($fichier === '') {
			return null;
		}
		$api->relancerFile($fichier, $idFile);
		return self::joue($api, $t);
	}
}
