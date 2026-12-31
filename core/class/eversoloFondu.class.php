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
 * Fondu de volume entre les pistes, fait par le plugin (le lecteur n'en a pas).
 * Aucune pause ni relance : le volume descend avant la fin de la piste, le lecteur enchaîne lui-même,
 * puis le volume remonte au début de la piste suivante. Logique pure (sans Jeedom) : decider() reçoit
 * l'état mémorisé, le relevé du lecteur et les réglages, et rend le nouvel état et le volume à envoyer.
 */
class eversoloFondu {
	/** Descente visée en dB quand l'échelle du lecteur est connue (le volume ne va jamais au minimum) */
	const DESCENTE_DB = 20;
	/** Descente visée en part du volume quand l'échelle en dB est inconnue */
	const DESCENTE_PART = 0.4;
	/** Écart (en pas du lecteur) au-delà duquel un volume relu compte comme un changement de l'utilisateur */
	const TOLERANCE = 1;
	/** Relevé resserré (s) pendant un fondu ou juste avant */
	const INTERVALLE_FONDU = 0.5;
	/** Un fondu plus vieux que ce délai (s) est abandonné et le volume rendu (démon arrêté en plein fondu…) */
	const DUREE_MAX = 60;
	/** Origines où le fondu ne s'applique jamais (pas de lecture piste par piste) */
	const ORIGINES_EXCLUES = array('', 'Flux externe', 'Bluetooth', 'DLNA', 'Internet Radio', 'Podcast', 'Spreaker');
	/** Durées permises (s) et par défaut */
	const FIN_MIN = 2;
	const FIN_MAX = 30;
	const FIN_DEFAUT = 8;
	const DEBUT_MIN = 3;
	const DEBUT_MAX = 10;
	const DEBUT_DEFAUT = 4;

	/** Durées proposées (s) dans les listes de l'équipement (fin : 2 à 30 s, début : 3 à 10 s) */
	const LISTE_FIN = array(2, 3, 4, 5, 6, 8, 10, 12, 15, 20, 25, 30);
	const LISTE_DEBUT = array(3, 4, 5, 6, 7, 8, 9, 10);

	/** Valeur de la liste la plus proche d'une durée (anciens réglages saisis librement). Entrée : valeur, liste, défaut. Sortie : entier */
	public static function plusProche($valeur, array $liste, $defaut) {
		if (!is_numeric($valeur)) {
			return $defaut;
		}
		$meilleur = $liste[0];
		foreach ($liste as $v) {
			if (abs($v - $valeur) < abs($meilleur - $valeur)) {
				$meilleur = $v;
			}
		}
		return $meilleur;
	}

	/** Ramène une durée de fondu dans ses bornes. Entrée : valeur saisie, bornes, défaut. Sortie : entier */
	public static function borner($valeur, $min, $max, $defaut) {
		if (!is_numeric($valeur)) {
			return $defaut;
		}
		return max($min, min($max, intval(round(floatval($valeur)))));
	}

	/**
	 * Le relevé permet-il un fondu ? Lecture en cours, piste avec durée (pas radio, podcast, entrée externe), non muet.
	 * Entrée : relevé (statut, radio, podcast, origine, duree, muet). Sortie : bool
	 */
	public static function eligible(array $m) {
		return ($m['statut'] ?? '') === 'Lecture' && empty($m['radio']) && empty($m['podcast']) && empty($m['muet'])
			&& !in_array((string) ($m['origine'] ?? ''), self::ORIGINES_EXCLUES, true) && intval($m['duree'] ?? 0) > 0;
	}

	/** Volume bas visé à partir du volume de référence. Entrée : volume (pas), dB par pas (0 si inconnu). Sortie : pas */
	public static function volumeBas($reference, $pasDb) {
		$descente = ($pasDb > 0) ? intval(round(self::DESCENTE_DB / $pasDb)) : intval(round($reference * self::DESCENTE_PART));
		return max(0, $reference - max(1, $descente));
	}

	/** Clé de piste : change quand le lecteur passe à une autre piste. Entrée : relevé. Sortie : texte */
	public static function clePiste(array $m) {
		return intval($m['indexPiste'] ?? -1) . '|' . (string) ($m['titre'] ?? '') . '|' . (string) ($m['artiste'] ?? '');
	}

	/**
	 * Une étape du fondu, à chaque relevé du démon.
	 * Entrée : $etat mémorisé (array vide au départ), $m relevé (statut, position, duree en s, volumeBrut, volumeMax,
	 * titre, artiste, indexPiste, origine, radio, podcast, muet, fileAttente), $r réglages (actif, fin, finDuree, debut,
	 * debutDuree, pasDb), $t heure (s). Sortie : array('etat' => nouvel état, 'volume' => pas à envoyer ou null,
	 * 'intervalle' => relevé souhaité (s) ou null, 'note' => texte pour le journal ou '').
	 */
	public static function decider(array $etat, array $m, array $r, $t) {
		$phase = $etat['phase'] ?? 'aucune';
		$cle = self::clePiste($m);
		$max = intval($m['volumeMax'] ?? 0);
		$lu = intval($m['volumeBrut'] ?? 0);
		$sortie = array('etat' => $etat, 'volume' => null, 'intervalle' => null, 'note' => '');
		$restaurer = function ($note) use ($etat, $cle, $m, &$sortie) {
			$sortie['volume'] = intval($etat['ref']);
			$sortie['etat'] = array('phase' => 'aucune', 'cle' => $cle, 'origine' => (string) ($m['origine'] ?? ''));
			$sortie['note'] = $note;
			return $sortie;
		};
		$repos = array('phase' => 'aucune', 'cle' => $cle, 'origine' => (string) ($m['origine'] ?? ''));

		// Fondu désactivé, ou fondu trop vieux : on rend le volume s'il était en cours, sinon rien
		if (empty($r['actif']) || ($phase !== 'aucune' && $t - floatval($etat['debut'] ?? 0) > self::DUREE_MAX)) {
			return ($phase !== 'aucune') ? $restaurer('fondu abandonné, volume rendu') : array_merge($sortie, array('etat' => $repos));
		}
		if ($max <= 0 || $lu > $max) {
			// Échelle du lecteur illisible : aucun fondu (et le volume est rendu si un fondu était en cours)
			return ($phase !== 'aucune') ? $restaurer('volume maximal illisible, volume rendu') : array_merge($sortie, array('etat' => $repos));
		}

		if ($phase === 'fin') {
			$memePiste = ($cle === $etat['cle']);
			if ($memePiste && ($m['statut'] ?? '') !== 'Lecture') {
				return $restaurer('lecture arrêtée pendant le fondu, volume rendu');
			}
			if ($memePiste && intval($m['duree']) - intval($m['position']) > intval($r['finDuree']) + 2) {
				return $restaurer('retour en arrière dans la piste, volume rendu');
			}
			if (!$memePiste) {
				// Piste suivante : changement de service hors liste de lecture = volume rendu d'un coup
				$serviceChange = (string) ($m['origine'] ?? '') !== (string) $etat['origine'];
				if (($serviceChange && empty($m['fileAttente'])) || empty($r['debut']) || !self::eligible($m)) {
					return $restaurer('piste suivante, volume rendu');
				}
				$depart = intval($etat['envoye']);
				$sortie['etat'] = array('phase' => 'debut', 'cle' => $cle, 'origine' => (string) $m['origine'], 'ref' => intval($etat['ref']),
					'depart' => $depart, 'debut' => $t, 'duree' => intval($r['debutDuree']), 'envoye' => $depart);
				$sortie['intervalle'] = self::INTERVALLE_FONDU;
				$sortie['note'] = 'piste suivante, fondu d\'entrée';
				return $sortie;
			}
			// Baisse de l'utilisateur sous le volume du fondu : on la garde et on arrête le fondu
			if ($lu < intval($etat['envoye']) - self::TOLERANCE) {
				$sortie['etat'] = $repos;
				$sortie['note'] = 'volume baissé par l\'utilisateur, fondu arrêté';
				return $sortie;
			}
			$avance = min(1, max(0, ($t - floatval($etat['debut'])) / max(0.5, floatval($etat['duree']))));
			$voulu = intval(round(intval($etat['ref']) - (intval($etat['ref']) - intval($etat['bas'])) * $avance));
			$sortie['etat']['envoye'] = $voulu;
			// Hausse de l'utilisateur ignorée : le volume du fondu est renvoyé
			if ($voulu !== $lu) {
				$sortie['volume'] = $voulu;
			}
			$sortie['intervalle'] = self::INTERVALLE_FONDU;
			return $sortie;
		}

		if ($phase === 'debut') {
			if (($m['statut'] ?? '') !== 'Lecture' || $cle !== $etat['cle']) {
				return $restaurer('lecture arrêtée ou piste changée pendant le fondu d\'entrée, volume rendu');
			}
			if ($lu < intval($etat['envoye']) - self::TOLERANCE) {
				$sortie['etat'] = $repos;
				$sortie['note'] = 'volume baissé par l\'utilisateur, fondu arrêté';
				return $sortie;
			}
			$avance = min(1, max(0, ($t - floatval($etat['debut'])) / max(0.5, floatval($etat['duree']))));
			$voulu = intval(round(intval($etat['depart']) + (intval($etat['ref']) - intval($etat['depart'])) * $avance));
			$voulu = min($voulu, intval($etat['ref']), $max);
			if ($avance >= 1) {
				$sortie['etat'] = $repos;
				$sortie['volume'] = ($lu !== intval($etat['ref'])) ? intval($etat['ref']) : null;
				$sortie['note'] = 'fondu d\'entrée terminé';
				return $sortie;
			}
			$sortie['etat']['envoye'] = $voulu;
			if ($voulu !== $lu) {
				$sortie['volume'] = $voulu;
			}
			$sortie['intervalle'] = self::INTERVALLE_FONDU;
			return $sortie;
		}

		// Aucun fondu en cours
		if (!self::eligible($m)) {
			return array_merge($sortie, array('etat' => $repos));
		}
		$reste = intval($m['duree']) - intval($m['position']);
		$ancienneCle = $etat['cle'] ?? null;
		// Fondu d'entrée seul (sans fondu de fin) : à la piste suivante, part du volume bas
		if (!empty($r['debut']) && $ancienneCle !== null && $ancienneCle !== $cle && intval($m['position']) <= 3) {
			$serviceChange = (string) ($m['origine'] ?? '') !== (string) ($etat['origine'] ?? '');
			if ((!$serviceChange || !empty($m['fileAttente'])) && $lu > 0) {
				$depart = self::volumeBas($lu, floatval($r['pasDb'] ?? 0));
				$sortie['etat'] = array('phase' => 'debut', 'cle' => $cle, 'origine' => (string) $m['origine'], 'ref' => $lu,
					'depart' => $depart, 'debut' => $t, 'duree' => intval($r['debutDuree']), 'envoye' => $depart);
				$sortie['volume'] = $depart;
				$sortie['intervalle'] = self::INTERVALLE_FONDU;
				$sortie['note'] = 'nouvelle piste, fondu d\'entrée';
				return $sortie;
			}
		}
		// Fondu de fin : la piste doit durer assez longtemps pour ne pas fondre en boucle sur des pistes très courtes
		if (!empty($r['fin']) && $reste > 0 && $reste <= intval($r['finDuree']) && intval($m['duree']) > intval($r['finDuree']) * 2 && $lu > 0) {
			$bas = self::volumeBas($lu, floatval($r['pasDb'] ?? 0));
			$sortie['etat'] = array('phase' => 'fin', 'cle' => $cle, 'origine' => (string) $m['origine'], 'ref' => $lu, 'bas' => $bas,
				'debut' => $t, 'duree' => $reste, 'envoye' => $lu);
			$sortie['intervalle'] = self::INTERVALLE_FONDU;
			$sortie['note'] = 'fin de piste, fondu de sortie sur ' . $reste . ' s';
			return $sortie;
		}
		$sortie['etat'] = $repos;
		// Juste avant la fenêtre du fondu de fin : relevé resserré pour ne pas la manquer
		if (!empty($r['fin']) && $reste > 0 && $reste <= intval($r['finDuree']) + 3) {
			$sortie['intervalle'] = self::INTERVALLE_FONDU;
		}
		return $sortie;
	}
}
