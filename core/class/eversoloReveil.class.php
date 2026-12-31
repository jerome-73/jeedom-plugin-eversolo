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
 * Réveil progressif. Une musique démarre à l'heure choisie, le volume monte doucement, et un scénario Jeedom peut être lancé avant ou après.
 * Calcul seul (sans lecteur ni base) : preparer() et jouer() reçoivent les réglages, l'état mémorisé et l'heure, et rendent le nouvel état et ce qu'il faut faire ;
 * eversolo::etapeReveil et eversolo::reveilRelever, appelées par le démon, l'exécutent. Contient aussi l'onglet « Réveil » des réglages avancés.
 */
class eversoloReveil {
	/** Pas de l'heure (min), durée de la montée (min) et délai du scénario (s, par pas de 10 s, une minute au départ) : bornes */
	const PAS_HEURE = 5;
	const MONTEE_MIN = 1;
	const MONTEE_MAX = 15;
	const DELAI_MIN = 0;
	const DELAI_MAX = 90;
	const DELAI_PAS = 10;
	const DELAI_DEFAUT = 60;
	/** Allumage du lecteur : avance sur l'heure (s), écart entre deux demandes (s), et attente après sa première réponse, le temps qu'il finisse de démarrer (s) */
	const AVANCE = 60;
	const RAPPEL_ALLUMAGE = 30;
	const DEMARRAGE = 8;
	/** Retard permis (s) : au-delà, le réveil est abandonné (lecteur resté muet, démon arrêté…) */
	const RETARD_MAX = 600;
	/** Lancement de la musique : essais, et attente entre deux (s) */
	const ESSAIS = 3;
	const ATTENTE_LECTURE = 12;
	/** Lecture perdue pendant la montée depuis N secondes : montée arrêtée (un changement de titre est plus court) */
	const SILENCE_MAX = 30;
	/** Écart (en pas du lecteur) au-delà duquel un volume relu est un choix de l'utilisateur */
	const TOLERANCE = 1;
	/** Relevé voulu (s) en attendant le lecteur, puis pendant la montée */
	const INTERVALLE_ATTENTE = 5;
	const INTERVALLE_MONTEE = 2;
	/** Essai : durée de la montée (s) */
	const MONTEE_ESSAI = 60;

	/** Réglages complets et contrôlés ; @param mixed $c configuration « reveil » de l'équipement (vide au départ) ; @return array */
	public static function normaliser($c) {
		$c = is_array($c) ? $c : array();
		$entier = function ($cle, $min, $max, $defaut) use ($c) { return isset($c[$cle]) && is_numeric($c[$cle]) ? max($min, min($max, intval($c[$cle]))) : $defaut; };
		$part = function ($cle, $defaut) use ($c) { return isset($c[$cle]) && is_numeric($c[$cle]) ? max(0.0, min(100.0, round(floatval($c[$cle]), 2))) : $defaut; };
		$jours = array_values(array_unique(array_filter(array_map('intval', is_array($c['jours'] ?? null) ? $c['jours'] : array(1, 2, 3, 4, 5)), function ($j) { return $j >= 1 && $j <= 7; })));
		sort($jours);
		// Délai du scénario en secondes ; une valeur de 1 à 9 vient d'une ancienne version, qui le gardait en minutes
		$delai = $entier('delai', 0, 3600, self::DELAI_DEFAUT);
		$delai = max(self::DELAI_MIN, min(self::DELAI_MAX, intval(round(($delai < 10 ? $delai * 60 : $delai) / self::DELAI_PAS)) * self::DELAI_PAS));
		$musique = isset($c['musique']) && self::musiqueValide($c['musique']) ? (string) $c['musique'] : 'reprendre';
		return array(
			'actif' => !empty($c['actif']),
			'heure' => intdiv($entier('heure', 0, 1439, 420), self::PAS_HEURE) * self::PAS_HEURE,
			'jours' => $jours,
			'musique' => $musique,
			'musiqueNom' => $musique !== 'reprendre' && is_string($c['musiqueNom'] ?? null) ? mb_substr($c['musiqueNom'], 0, 120) : '',
			'depart' => $part('depart', 40.0),
			'final' => $part('final', 55.0),
			'montee' => $entier('montee', self::MONTEE_MIN, self::MONTEE_MAX, 10),
			'scenario' => $entier('scenario', 0, PHP_INT_MAX, 0),
			'quand' => ($c['quand'] ?? '') === 'apres' ? 'apres' : 'avant',
			'delai' => $delai,
			// Heure du dernier changement : un réveil réglé sur une heure déjà passée attend le jour suivant
			'modifie' => $entier('modifie', 0, PHP_INT_MAX, 0),
		);
	}

	/** Forme d'un choix de musique : reprendre, playlist:<numéro> ou radio:<identifiant d'une station favorite> ; @return bool */
	public static function musiqueValide($m) {
		return is_string($m) && preg_match('/^(reprendre|playlist:[0-9]{1,9}|radio:[0-9A-Za-z-]{1,64})$/', $m) === 1;
	}

	/** Prochaine sonnerie après $apres (exclu) ; @param array $c réglages normalisés ; int $apres heure Unix ; @return int|null null si le réveil est coupé ou sans jour */
	public static function prochain(array $c, $apres) {
		if (!$c['actif'] || count($c['jours']) === 0) {
			return null;
		}
		for ($i = -1; $i <= 8; $i++) {
			$jour = mktime(12, 0, 0, intval(date('n', $apres)), intval(date('j', $apres)) + $i, intval(date('Y', $apres)));
			$t = mktime(intdiv($c['heure'], 60), $c['heure'] % 60, 0, intval(date('n', $jour)), intval(date('j', $jour)), intval(date('Y', $jour)));
			if ($t > $apres && in_array(intval(date('N', $jour)), $c['jours'], true)) {
				return $t;
			}
		}
		return null;
	}

	/** Le réveil agit-il sur le volume en ce moment ? (le fondu entre les pistes s'efface alors) ; @param mixed $etat état mémorisé ; @return bool */
	public static function enCours($etat) {
		return is_array($etat) && in_array($etat['phase'] ?? '', array('lance', 'montee'), true);
	}

	/**
	 * Une musique joue déjà : le réveil n'a rien à lancer, sauf pour un essai ou s'il vient lui-même d'allumer le lecteur (qui peut reprendre seul sa dernière lecture).
	 * @param array $etat état mémorisé ; bool $joue lecture en cours, son non coupé ; @return bool
	 */
	private static function dejaEnMusique(array $etat, $joue) {
		return $joue && empty($etat['essai']) && intval($etat['allumages'] ?? 0) === 0;
	}

	/**
	 * Suite du réveil qui ne demande rien au lecteur : heure atteinte, allumage, scénario, abandon. Appelée chaque seconde, lecteur allumé ou non.
	 * @param array $c réglages normalisés ; array $etat état mémorisé ([] : rien) ; int $t heure ; bool $allume le lecteur répond ; string $demande '', essai ou arret ; bool $joue musique en cours, son non coupé
	 * @return array etat, actions (allumer, scenario), note (journal), intervalle (relevé voulu en s, ou null)
	 */
	public static function preparer(array $c, array $etat, $t, $allume, $demande = '', $joue = false) {
		$r = array('etat' => $etat, 'actions' => array(), 'note' => '', 'intervalle' => null);
		$phase = $etat['phase'] ?? '';
		if ($demande === 'arret') {
			$r['etat'] = array('fait' => $phase !== '' && empty($etat['essai']) ? $etat['t'] : ($etat['fait'] ?? 0));
			$r['note'] = $phase !== '' ? 'arrêté à la demande' : '';
			return $r;
		}
		if ($demande === 'essai') {
			$etat = array('phase' => 'arme', 't' => $t, 'essai' => true, 'cree' => $t, 'scenario' => false, 'allumages' => 0, 'allumeA' => 0, 'fait' => $etat['fait'] ?? 0);
			$r['note'] = 'essai demandé';
		} elseif ($phase === '' || (empty($etat['essai']) && $phase === 'arme' && $c['modifie'] > $etat['cree'])) {
			// Rien en cours, ou réglages changés avant la sonnerie : l'heure est recalculée (la même heure garde ce qui est déjà fait)
			$prochain = self::prochain($c, max($c['modifie'], $t - self::RETARD_MAX, intval($etat['fait'] ?? 0)));
			$avance = max(self::AVANCE, $c['scenario'] > 0 && $c['quand'] === 'avant' ? $c['delai'] : 0);
			if ($prochain === null || $t < $prochain - $avance) {
				$r['etat'] = isset($etat['fait']) ? array('fait' => $etat['fait']) : array();
				return $r;
			}
			if ($phase === 'arme' && $etat['t'] === $prochain) {
				$etat['cree'] = $t;
			} else {
				$etat = array('phase' => 'arme', 't' => $prochain, 'essai' => false, 'cree' => $t, 'scenario' => false, 'allumages' => 0, 'allumeA' => 0, 'fait' => intval($etat['fait'] ?? 0));
				$r['note'] = 'réveil de ' . date('H:i', $prochain) . ' préparé';
			}
		} elseif (empty($etat['essai']) && !$c['actif']) {
			$r['etat'] = array('fait' => $etat['t']);
			$r['note'] = 'coupé pendant la sonnerie';
			return $r;
		}

		$delai = !empty($etat['essai']) ? 0 : $c['delai'];
		if ($etat['phase'] === 'arme') {
			// Jugé au premier départ prévu : le scénario « avant », sinon la musique
			$depart = $c['scenario'] > 0 && !$etat['scenario'] && $c['quand'] === 'avant' ? $etat['t'] - $delai : $etat['t'];
			if ($t >= $depart && self::dejaEnMusique($etat, $allume && $joue)) {
				$r['etat'] = array('fait' => $etat['t']);
				$r['note'] = 'rien à lancer : une musique joue déjà';
				return $r;
			}
			if ($c['scenario'] > 0 && !$etat['scenario'] && $c['quand'] === 'avant' && $t >= $etat['t'] - $delai) {
				$etat['scenario'] = true;
				$r['actions'][] = 'scenario';
			}
			if ($t >= $etat['t'] - self::AVANCE) {
				$r['intervalle'] = $allume ? self::INTERVALLE_MONTEE : self::INTERVALLE_ATTENTE;
				if (!$allume && $t - $etat['allumeA'] >= self::RAPPEL_ALLUMAGE) {
					$etat['allumages']++;
					$etat['allumeA'] = $t;
					unset($etat['vu']);
					$r['actions'][] = 'allumer';
				}
			}
			if ($t > $etat['t'] + self::RETARD_MAX) {
				$etat['phase'] = 'suite';
				$etat['debut'] = $etat['t'];
				$r['note'] = 'abandonné : le lecteur n\'a pas répondu à temps';
			}
		}
		// Lecteur éteint ou muet en pleine sonnerie : jouer() n'est plus appelée, la montée s'arrête ici
		if (self::enCours($etat) && (!$allume || $t > $etat['t'] + self::RETARD_MAX + self::MONTEE_MAX * 120)) {
			$etat = array('phase' => 'suite', 'debut' => $etat['debut'] ?? $t) + $etat;
			$r['note'] = 'montée arrêtée : le lecteur ne répond plus';
		}
		if (self::enCours($etat)) {
			$r['intervalle'] = self::INTERVALLE_MONTEE;
		}
		// Scénario « après » : compté depuis le vrai départ de la musique ; lancé aussi si elle n'a pas démarré (volets, lumière…)
		if ($c['scenario'] > 0 && !$etat['scenario'] && $c['quand'] === 'apres' && in_array($etat['phase'], array('montee', 'suite'), true) && $t >= $etat['debut'] + $delai) {
			$etat['scenario'] = true;
			$r['actions'][] = 'scenario';
		}
		if ($etat['phase'] === 'suite' && ($etat['scenario'] || $c['scenario'] === 0 || $c['quand'] === 'avant')) {
			$etat = array('fait' => !empty($etat['essai']) ? intval($etat['fait']) : $etat['t']);
		}
		$r['etat'] = $etat;
		return $r;
	}

	/**
	 * Suite du réveil avec le relevé du lecteur : lancement de la musique, puis montée du volume. Un volume changé, une pause ou le son coupé par l'utilisateur arrête la montée.
	 * @param array $c réglages normalisés ; array $etat état mémorisé ; array $m relevé (statut, volumeBrut, volumeMax, muet) ; int|float $t heure
	 * @return array etat, lancer (numéro de l'essai, 0 : rien), volume (pas du lecteur à envoyer, ou null), note
	 */
	public static function jouer(array $c, array $etat, array $m, $t) {
		$r = array('etat' => $etat, 'lancer' => 0, 'volume' => null, 'note' => '');
		$phase = $etat['phase'] ?? '';
		$max = intval($m['volumeMax'] ?? 0);
		if (!in_array($phase, array('arme', 'lance', 'montee'), true) || $max <= 0) {
			return $r;
		}
		$pas = function ($part) use ($max) { return intval(round($part * $max / 100)); };
		$fin = function ($note) use (&$r, $etat, $t) {
			$r['etat'] = array('phase' => 'suite', 'debut' => $etat['debut'] ?? $t) + $etat;
			$r['note'] = $note;
			return $r;
		};
		$lecture = ($m['statut'] ?? '') === 'Lecture';
		if ($phase === 'arme') {
			if (!isset($etat['vu'])) {
				$r['etat']['vu'] = $etat['vu'] = $t;
			}
			if ($t < $etat['t'] || ($etat['allumages'] > 0 && $t - $etat['vu'] < self::DEMARRAGE)) {
				return $r;
			}
			if (self::dejaEnMusique($etat, $lecture && empty($m['muet']))) {
				$r['etat'] = array('fait' => $etat['t']);
				$r['note'] = 'rien à lancer : une musique joue déjà';
				return $r;
			}
			$r['etat'] = array('phase' => 'lance', 'essais' => 1, 'lanceA' => $t) + $etat;
			$r['volume'] = $pas($c['depart']);
			$r['lancer'] = 1;
			$r['note'] = 'musique lancée';
			return $r;
		}
		if ($phase === 'lance') {
			if ($lecture) {
				$r['etat'] = array('phase' => 'montee', 'debut' => $t, 'envoye' => $pas($c['depart']), 'joue' => $t) + $etat;
				$r['volume'] = intval($m['volumeBrut']) !== $pas($c['depart']) ? $pas($c['depart']) : null;
			} elseif ($t - $etat['lanceA'] >= self::ATTENTE_LECTURE) {
				if ($etat['essais'] >= self::ESSAIS) {
					return $fin('la musique n\'a pas démarré après ' . self::ESSAIS . ' essais');
				}
				$r['etat'] = array('essais' => $etat['essais'] + 1, 'lanceA' => $t) + $etat;
				$r['lancer'] = $etat['essais'] + 1;
				$r['note'] = 'la musique ne démarre pas, nouvel essai';
			}
			return $r;
		}
		// Montée du volume
		if (!empty($m['muet']) || ($m['statut'] ?? '') === 'Pause') {
			return $fin('montée arrêtée : pause ou son coupé');
		}
		if (!$lecture) {
			return $t - $etat['joue'] >= self::SILENCE_MAX ? $fin('montée arrêtée : plus de lecture') : $r;
		}
		$r['etat']['joue'] = $t;
		if (abs(intval($m['volumeBrut']) - $etat['envoye']) > self::TOLERANCE) {
			return $fin('montée arrêtée : volume changé par l\'utilisateur');
		}
		$duree = !empty($etat['essai']) ? self::MONTEE_ESSAI : $c['montee'] * 60;
		$avance = min(1, max(0, ($t - $etat['debut']) / $duree));
		$voulu = intval(round($pas($c['depart']) + ($pas($c['final']) - $pas($c['depart'])) * $avance));
		$r['etat']['envoye'] = $voulu;
		$r['volume'] = $voulu !== intval($m['volumeBrut']) ? $voulu : null;
		if ($avance >= 1) {
			$etat = $r['etat'];
			return $fin('volume final atteint');
		}
		return $r;
	}

	/*     * ********************Onglet « Réveil » des réglages avancés******************** */

	/** Heure affichée (« 07:00 ») d'un nombre de minutes depuis minuit ; @return string */
	public static function heureTexte($minutes) {
		return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
	}

	/**
	 * Tous les réglages du réveil sur une ligne, pour la fenêtre des sauvegardes (« 07:00, lun. mar., Matin, volume de 40 % à 55 % en 10 min… »).
	 * @param array $c réglages normalisés ; string $depart, $final volumes en clair ; string $scenario nom, vide si aucun ; @return string
	 */
	public static function resume(array $c, $depart, $final, $scenario) {
		$noms = array(1 => __('lun.', __FILE__), __('mar.', __FILE__), __('mer.', __FILE__), __('jeu.', __FILE__), __('ven.', __FILE__), __('sam.', __FILE__), __('dim.', __FILE__));
		$jours = count($c['jours']) === 7 ? __('tous les jours', __FILE__) : (count($c['jours']) === 0 ? __('aucun jour', __FILE__) : implode(' ', array_map(function ($j) use ($noms) { return $noms[$j]; }, $c['jours'])));
		$quand = $c['delai'] === 0 ? __('avec la musique', __FILE__) : $c['delai'] . ' s ' . ($c['quand'] === 'apres' ? __('après la musique', __FILE__) : __('avant la musique', __FILE__));
		return self::heureTexte($c['heure']) . ($c['actif'] ? '' : ' (' . __('arrêté', __FILE__) . ')') . ', ' . $jours
			. ' ; ' . ($c['musique'] === 'reprendre' ? __('reprendre la dernière lecture', __FILE__) : $c['musiqueNom'])
			. ' ; ' . sprintf(__('volume de %1$s à %2$s en %3$s min', __FILE__), $depart, $final, $c['montee'])
			. ' ; ' . ($c['scenario'] === 0 ? __('sans scénario', __FILE__) : __('scénario', __FILE__) . ' ' . ($scenario !== '' ? $scenario : '?') . ', ' . $quand);
	}

	/** Date en clair d'une sonnerie (« lundi 28 décembre à 07:00 ») ; @param int $t heure Unix ; @return string */
	public static function dateTexte($t) {
		$jours = array(1 => __('lundi', __FILE__), __('mardi', __FILE__), __('mercredi', __FILE__), __('jeudi', __FILE__), __('vendredi', __FILE__), __('samedi', __FILE__), __('dimanche', __FILE__));
		$mois = array(1 => __('janvier', __FILE__), __('février', __FILE__), __('mars', __FILE__), __('avril', __FILE__), __('mai', __FILE__), __('juin', __FILE__), __('juillet', __FILE__), __('août', __FILE__), __('septembre', __FILE__), __('octobre', __FILE__), __('novembre', __FILE__), __('décembre', __FILE__));
		return sprintf(__('%1$s %2$d %3$s à %4$s', __FILE__), $jours[intval(date('N', $t))], intval(date('j', $t)), $mois[intval(date('n', $t))], date('H:i', $t));
	}

	/** Bouton « i » d'une ligne ; @return string HTML */
	private static function info($texte) {
		$t = htmlspecialchars($texte, ENT_QUOTES, 'UTF-8');
		return '<span class="evs-reg-i" tabindex="0" role="note" data-i="' . $t . '" aria-label="' . $t . '">i</span>';
	}

	/**
	 * Onglet « Réveil » : contrôles toujours affichés (réglages gardés par Jeedom, le lecteur peut être éteint). Les valeurs sont posées par script() à partir de eversolo::reveilEtat.
	 * @param array $etat résultat de eversolo::reveilEtat ; @return string HTML
	 */
	public static function panneau(array $etat) {
		$h = function ($t) { return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8'); };
		$ligne = function ($cle, $nom, $aide, $controle, $classe = '') use ($h) {
			return '<div class="evs-reg-l' . $classe . '" data-evs-rv="' . $cle . '"><span class="evs-reg-n"><span class="evs-reg-t">' . $h($nom) . '</span>' . ($aide === '' ? '' : self::info($aide)) . '</span><span class="evs-reg-ctl">' . $controle . '</span></div>';
		};
		$barre = function ($nom, $min, $max, $pas) use ($h) {
			$bouton = function ($sens, $signe, $aide) use ($h, $nom) { return '<button type="button" data-role="none" data-evs-rv-pas="' . $sens . '" aria-label="' . $h($aide . ' : ' . $nom) . '">' . $signe . '</button>'; };
			return '<div class="evs-reg-ed-v evs-reg-pas">' . $bouton('-1', '−', __('Diminuer', __FILE__)) . '<input type="range" class="dial" data-role="none" min="' . $min . '" max="' . $max . '" step="' . $pas . '" value="' . $min . '" aria-label="' . $h($nom) . '">' . $bouton('1', '+', __('Augmenter', __FILE__)) . '<output></output></div>';
		};
		$liste = function ($nom) use ($h) { return '<button type="button" data-role="none" class="evs-reg-sel" aria-haspopup="listbox" aria-expanded="false" aria-label="' . $h($nom) . '"><span></span></button>'; };
		// Scénario : champ de Jeedom (nom complet et bouton de choix), avec un bouton pour le retirer
		$champ = '<span class="evs-rv-champ"><input type="text" readonly data-role="none" placeholder="' . $h(__('Aucun', __FILE__)) . '" aria-label="' . $h(__('Scénario Jeedom', __FILE__)) . '">'
			. '<button type="button" data-role="none" class="evs-rv-sans" title="' . $h(__('Retirer le scénario', __FILE__)) . '" aria-label="' . $h(__('Retirer le scénario', __FILE__)) . '"><i class="fas fa-times" aria-hidden="true"></i></button>'
			. '<button type="button" data-role="none" class="evs-rv-choix" title="' . $h(__('Choisir un scénario', __FILE__)) . '" aria-label="' . $h(__('Choisir un scénario', __FILE__)) . '"><i class="fas fa-list-alt" aria-hidden="true"></i></button></span>';
		$jours = '';
		foreach (array(array('L', __('lundi', __FILE__)), array('M', __('mardi', __FILE__)), array('M', __('mercredi', __FILE__)), array('J', __('jeudi', __FILE__)), array('V', __('vendredi', __FILE__)), array('S', __('samedi', __FILE__)), array('D', __('dimanche', __FILE__))) as $i => $j) {
			$jours .= '<button type="button" data-role="none" class="evs-rb-pc" data-evs-rv-jour="' . ($i + 1) . '" aria-pressed="false" title="' . $h($j[1]) . '" aria-label="' . $h($j[1]) . '">' . $j[0] . '</button>';
		}
		$quand = '';
		foreach (array('avant' => __('Avant', __FILE__), 'apres' => __('Après', __FILE__)) as $cle => $nom) {
			$quand .= '<button type="button" data-role="none" class="evs-rb-pc" data-evs-rv-quand="' . $cle . '" aria-pressed="false">' . $h($nom) . '</button>';
		}
		// Première ligne : interrupteur, info-bulle et bouton « Limites »
		$l = $etat['limites'];
		$limites = '<button type="button" data-role="none" class="evs-rv-limites' . ($l['ok'] ? '' : ' evs-rv-alerte') . '" aria-expanded="false"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> ' . $h(__('Limites', __FILE__)) . '</button>';
		$bulle = '<div class="evs-rv-bulle" role="note" hidden><b>' . $h(__('Limites du réveil', __FILE__)) . '</b><p>' . $h(__('Si le lecteur est éteint à l\'heure du réveil, il doit pouvoir être allumé à distance :', __FILE__)) . '</p><ul>'
			. '<li><b>' . $h(__('en câble', __FILE__)) . '</b> : ' . $h(__('par le réseau (Wake-on-LAN) ;', __FILE__)) . '</li>'
			. '<li><b>' . $h(__('en Wi-Fi', __FILE__)) . '</b> : ' . $h(__('par un « Allumage secondaire », à définir dans la page de l\'équipement.', __FILE__)) . '</li></ul>'
			. '<p>' . $h(__('Sinon, le réveil ne marche que si le lecteur est déjà allumé.', __FILE__)) . '</p><p class="evs-rv-verdict' . ($l['ok'] ? '' : ' evs-rv-non') . '">' . ($l['ok'] ? '✓ ' : '✕ ') . $h(__('Votre lecteur', __FILE__) . ' : ' . $l['texte']) . '</p></div>';
		$premiere = '<div class="evs-reg-l evs-rv-tete" data-evs-rv="actif"><span class="evs-reg-n"><span class="evs-reg-t">' . $h(__('Réveil', __FILE__)) . '</span>'
			. self::info(__('À l\'heure choisie, la musique démarre au volume de départ, puis le volume monte doucement. Si une musique joue déjà à ce moment, rien n\'est lancé, ni musique ni scénario. Toucher au volume ou mettre en pause arrête la montée.', __FILE__)) . $limites . '</span>'
			. '<span class="evs-reg-ctl"><button type="button" data-role="none" class="evs-reg-inter" role="switch" aria-checked="false" aria-label="' . $h(__('Réveil', __FILE__)) . '"></button></span>' . $bulle . '</div>';
		$v = $etat['volume'];
		return ($etat['demon'] ? '' : '<p class="evs-rv-avis">' . $h(__('Le démon du plugin est arrêté : le réveil ne sonnera pas. Il se relance dans la configuration du plugin.', __FILE__)) . '</p>')
			. '<div class="evs-reg-lignes">' . $premiere
			. $ligne('heure', __('Heure', __FILE__), __('Par pas de 5 minutes. Un appui long sur − ou + fait défiler l\'heure.', __FILE__), $barre(__('Heure', __FILE__), 0, 1435, self::PAS_HEURE), ' evs-rv-barre')
			. $ligne('jours', __('Jours', __FILE__), '', '<span class="evs-rb evs-rv-puces">' . $jours . '</span>', ' evs-rv-jours')
			. $ligne('musique', __('Musique', __FILE__), __('Une playlist du lecteur, une radio favorite d\'Internet Radio, ou la dernière lecture. Si elle ne démarre pas, la dernière lecture est essayée.', __FILE__), $liste(__('Musique', __FILE__)))
			. $ligne('depart', __('Volume au départ', __FILE__), __('Volume réglé juste avant de lancer la musique.', __FILE__), $barre(__('Volume au départ', __FILE__), $v['min'], $v['max'], $v['pas']), ' evs-rv-barre')
			. $ligne('final', __('Volume final', __FILE__), __('Volume atteint à la fin de la montée. L\'unité et le pas sont ceux de l\'option « Affichage du volume » de l\'équipement.', __FILE__), $barre(__('Volume final', __FILE__), $v['min'], $v['max'], $v['pas']), ' evs-rv-barre')
			. $ligne('montee', __('Montée (1 à 15 min)', __FILE__), __('Durée pour passer du volume de départ au volume final : 1 à 15 minutes.', __FILE__), $barre(__('Montée', __FILE__), self::MONTEE_MIN, self::MONTEE_MAX, 1), ' evs-rv-barre')
			. $ligne('scenario', __('Scénario Jeedom', __FILE__), __('Scénario lancé avec le réveil, par exemple pour allumer un ampli.', __FILE__) . ($etat['admin'] ? '' : ' ' . __('Seul un administrateur de Jeedom peut le choisir.', __FILE__)), $champ, ' evs-rv-barre')
			. $ligne('quand', __('Le lancer', __FILE__), __('Avant ou après le démarrage de la musique.', __FILE__), '<span class="evs-rb evs-rv-puces">' . $quand . '</span>')
			. $ligne('delai', __('Délai', __FILE__), __('Temps entre le scénario et le démarrage de la musique : 0 à 90 secondes, par pas de 10 secondes. À 0, le scénario part avec la musique.', __FILE__), $barre(__('Délai', __FILE__), self::DELAI_MIN, self::DELAI_MAX, self::DELAI_PAS), ' evs-rv-barre')
			. '</div><div class="evs-rv-pied"><span class="evs-rv-prochain" aria-live="polite"></span><button type="button" data-role="none" class="evs-rb-og evs-rv-essai"></button></div>'
			. '<p class="evs-rv-note">' . $h(__('L\'essai lance tout de suite le scénario et la musique, avec une montée d\'une minute.', __FILE__)) . '</p>';
	}

	/**
	 * Script de l'onglet « Réveil », ajouté à celui des réglages avancés dont il reprend « m », evsPost et evsStDire. Chaque changement est enregistré aussitôt.
	 * @param array $etat résultat de eversolo::reveilEtat ; @return string JavaScript
	 */
	public static function script(array $etat) {
		$textes = array('enregistre' => __('enregistrement…', __FILE__), 'ok' => __('Enregistré', __FILE__), 'erreur' => __('Échec de l\'enregistrement.', __FILE__), 'min' => __('min', __FILE__),
			'avant' => __('Délai avant', __FILE__), 'apres' => __('Délai après', __FILE__), 'prochain' => __('Prochain réveil :', __FILE__), 'coupe' => __('Réveil coupé', __FILE__), 'sansJour' => __('Choisissez au moins un jour', __FILE__),
			'enCours' => __('Réveil en cours', __FILE__), 'essayer' => __('Essayer', __FILE__), 'arreter' => __('Arrêter', __FILE__), 'lecture' => __('lecture des choix…', __FILE__));
		return 'var RV = ' . json_encode(array('t' => $textes, 'etat' => $etat), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ";\n"
			. <<<'JS'
;(function () {
  var racine = m.querySelector('[data-evs-panneau="reveil"]'); if (!racine) return
  var T = RV.t, etat = RV.etat, attente = {}, enCours = false, minuterie = null, glisse = ''
  var ligne = function (cle) { return racine.querySelector('[data-evs-rv="' + cle + '"]') }
  var deux = function (n) { return ('0' + n).slice(-2) }
  var texte = function (cle, v) {
    if (cle === 'heure') return deux(Math.floor(v / 60)) + ':' + deux(v % 60)
    if (cle === 'montee') return v + ' ' + T.min
    if (cle === 'delai') return v + ' s'
    var x = Math.round(v * 10) / 10
    return (x < 0 ? '−' : '') + String(Math.abs(x)).replace('.', ',') + ' ' + (etat.volume.unite === 'db' ? 'dB' : '%')
  }
  var libre = function (cle) { return !(cle in attente) && glisse !== cle }
  var poserBarre = function (cle, v) {
    var l = ligne(cle), r = l.querySelector('input')
    r.value = v; r.setAttribute('aria-valuetext', texte(cle, v)); l.querySelector('output').textContent = texte(cle, v)
  }
  var champ = ligne('scenario').querySelector('.evs-rv-champ')
  // Nom du scénario dans son champ ('' : aucun)
  var poserScenario = function (nom) {
    var c = champ.querySelector('input'); c.value = nom; c.title = nom
    champ.querySelector('.evs-rv-sans').hidden = nom === ''
  }
  // Pose tout l'état rendu par Jeedom, sauf ce qui est en cours de réglage
  var afficher = function () {
    var b = ligne('actif').querySelector('.evs-reg-inter')
    if (libre('actif')) { b.classList.toggle('on', etat.actif); b.setAttribute('aria-checked', etat.actif ? 'true' : 'false') }
    ;['heure', 'depart', 'final', 'montee', 'delai'].forEach(function (cle) { if (libre(cle)) poserBarre(cle, etat[cle]) })
    ;['depart', 'final'].forEach(function (cle) { ligne(cle).querySelector('input').setAttribute('data-evs-saut', etat.volume.saut) })
    if (libre('jours')) racine.querySelectorAll('[data-evs-rv-jour]').forEach(function (x) { x.setAttribute('aria-pressed', etat.jours.indexOf(parseInt(x.getAttribute('data-evs-rv-jour'), 10)) >= 0 ? 'true' : 'false') })
    if (libre('quand')) racine.querySelectorAll('[data-evs-rv-quand]').forEach(function (x) { x.setAttribute('aria-pressed', x.getAttribute('data-evs-rv-quand') === etat.quand ? 'true' : 'false') })
    ligne('musique').querySelector('.evs-reg-sel span').textContent = etat.musiqueTexte
    if (libre('scenario')) poserScenario(etat.scenarioNom)
    champ.querySelectorAll('input, button').forEach(function (x) { x.disabled = !etat.admin })
    ligne('delai').querySelector('.evs-reg-t').textContent = etat.quand === 'apres' ? T.apres : T.avant
    ;['quand', 'delai'].forEach(function (cle) {
      ligne(cle).classList.toggle('evs-reg-inactif', !etat.scenario)
      ligne(cle).querySelectorAll('button, input').forEach(function (x) { x.disabled = !etat.scenario })
    })
    var p = racine.querySelector('.evs-rv-prochain'), gras = document.createElement('b')
    p.textContent = ''
    if (etat.enCours) p.textContent = T.enCours
    else if (!etat.actif) p.textContent = T.coupe
    else if (!etat.prochain) p.textContent = T.sansJour
    else { gras.textContent = etat.prochain; p.appendChild(document.createTextNode(T.prochain + ' ')); p.appendChild(gras) }
    racine.querySelector('.evs-rv-essai').textContent = etat.enCours ? '■ ' + T.arreter : '▶ ' + T.essayer
    suivre()
  }
  // Réveil ou essai en cours : l'état est relu toutes les 5 s tant que la fenêtre est ouverte
  var relire = null
  var suivre = function () {
    if (!etat.enCours || relire) return
    relire = setTimeout(function () { relire = null; if (document.contains(racine)) appeler('reveilEtat', {}, function () {}) }, 5000)
  }
  var appeler = function (action, params, fin) {
    return evsPost(action, params).then(function (r) {
      if (r && r.state === 'ok') { etat = r.result; fin(true) } else { evsStDire(r && r.result ? String(r.result) : T.erreur); fin(false) }
    }).catch(function () { evsStDire(T.erreur); fin(false) }).then(afficher)
  }
  // Un enregistrement à la fois ; un réglage changé plusieurs fois n'est envoyé qu'avec sa dernière valeur
  var vider = function () {
    var cle = Object.keys(attente)[0]; if (enCours || cle === undefined) return
    var v = attente[cle]; enCours = true; evsStDire(T.enregistre, 'at')
    appeler('reveilEcrire', { cle: cle, valeur: v, unite: etat.volume.unite }, function (ok) {
      enCours = false; if (attente[cle] === v) delete attente[cle]
      if (ok && !Object.keys(attente).length) evsStDire(T.ok, 'ok')
    }).then(vider)
  }
  var envoyer = function (cle, v, delai) { attente[cle] = String(v); clearTimeout(minuterie); minuterie = setTimeout(vider, delai || 0) }
  // Un appui sur « − » ou « + », ou plusieurs pas d'un coup s'il est maintenu (evsFois, eversolo.maintien.js) ; l'heure fait le tour de minuit
  var pas = function (b) {
    var l = b.closest('[data-evs-rv]'), cle = l.getAttribute('data-evs-rv'), r = l.querySelector('input'), sens = parseInt(b.getAttribute('data-evs-rv-pas'), 10)
    var saut = parseFloat(r.getAttribute('data-evs-saut') || r.step), bas = parseFloat(r.min), haut = parseFloat(r.max), v = parseFloat(r.value) + sens * saut * (b.evsFois || 1)
    if (cle === 'heure') v = v < bas ? haut : (v > haut ? bas : v)
    v = Math.max(bas, Math.min(haut, v)); poserBarre(cle, v); envoyer(cle, v, 500)
  }
  racine.addEventListener('input', function (e) {
    var l = e.target.closest('[data-evs-rv]'); if (!l) return
    glisse = l.getAttribute('data-evs-rv'); poserBarre(glisse, parseFloat(e.target.value))
  })
  racine.addEventListener('change', function (e) {
    var l = e.target.closest('[data-evs-rv]'); if (!l) return
    glisse = ''; envoyer(l.getAttribute('data-evs-rv'), parseFloat(e.target.value), 100)
  })
  // Liste des musiques ou des scénarios, lue par Jeedom à l'ouverture ; b : bouton appuyé, cadre : élément sous lequel elle s'affiche, poser(nom) : montre le choix
  var choisir = function (cle, b, cadre, poser) {
    evsStDire(T.lecture, 'at'); b.disabled = true
    evsPost('reveilChoix', { liste: cle }).then(function (r) {
      b.disabled = false
      if (!r || r.state !== 'ok') { evsStDire(r && r.result ? String(r.result) : T.erreur); return }
      evsStDire('')
      var rang = -1; r.result.forEach(function (c, i) { if (String(c.id) === String(etat[cle])) rang = i })
      if (document.contains(b)) window.eversoloMenuOuvrir(m, cadre, b.getAttribute('aria-label'), r.result.map(function (c) { return { texte: c.nom } }), rang, function (i) { poser(r.result[i].id ? r.result[i].nom : ''); envoyer(cle, r.result[i].id) })
    }).catch(function () { b.disabled = false; evsStDire(T.erreur) })
  }
  // Scénario : fenêtre de choix de Jeedom (objet, groupe, scénario) sur ordinateur ; sur téléphone, ou si elle ne s'ouvre pas, liste du plugin
  var choisirScenario = function () {
    var b = champ.querySelector('.evs-rv-choix'), n = 0
    var liste = function () { choisir('scenario', b, champ, poserScenario) }
    if (m.closest('[id=popupDialog]') || window.innerWidth < 700 || !window.jeedom || !jeedom.scenario || typeof jeedom.scenario.getSelectModal !== 'function') return liste()
    try {
      jeedom.scenario.getSelectModal({}, function (r) {
        var nom = String(r && r.human || '').replace(/^\x23|\x23$/g, '')
        if (nom !== '' && document.contains(champ)) { poserScenario(nom); envoyer('scenario', r.id || nom) }
      })
    } catch (e) { return liste() }
    // Elle doit s'ouvrir devant celle du plugin, quel que soit l'ordre choisi par Jeedom
    var devant = setInterval(function () {
      var d = document.getElementById('mod_insertScenarioValue'), boite = d && (d.closest('.jeeDialog, .ui-dialog') || d), nous = m.closest('.jeeDialog, .ui-dialog')
      if (boite && boite.getClientRects().length) {
        clearInterval(devant)
        var z = nous ? parseInt(getComputedStyle(nous).zIndex, 10) || 0 : 0
        if ((parseInt(getComputedStyle(boite).zIndex, 10) || 0) <= z) boite.style.zIndex = z + 5
      } else if (++n > 30) { clearInterval(devant); if (document.contains(champ)) liste() }
    }, 100)
  }
  var bulle = racine.querySelector('.evs-rv-bulle'), limites = racine.querySelector('.evs-rv-limites')
  var montrer = function (on) { bulle.hidden = !on; limites.setAttribute('aria-expanded', on ? 'true' : 'false') }
  m.addEventListener('click', function (e) { if (!bulle.hidden && !e.target.closest('.evs-rv-bulle, .evs-rv-limites')) montrer(false) })
  racine.addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b || b.disabled) return
    if (b === limites) return montrer(bulle.hidden)
    if (b.hasAttribute('data-evs-rv-pas')) { pas(b); return }
    if (b.classList.contains('evs-reg-inter')) {
      var on = b.getAttribute('aria-checked') !== 'true'; b.classList.toggle('on', on); b.setAttribute('aria-checked', on ? 'true' : 'false'); envoyer('actif', on ? 1 : 0); return
    }
    if (b.hasAttribute('data-evs-rv-jour')) {
      b.setAttribute('aria-pressed', b.getAttribute('aria-pressed') === 'true' ? 'false' : 'true')
      var jours = []; racine.querySelectorAll('[data-evs-rv-jour][aria-pressed="true"]').forEach(function (x) { jours.push(x.getAttribute('data-evs-rv-jour')) })
      envoyer('jours', jours.join(','), 400); return
    }
    if (b.hasAttribute('data-evs-rv-quand')) {
      racine.querySelectorAll('[data-evs-rv-quand]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false') })
      envoyer('quand', b.getAttribute('data-evs-rv-quand')); return
    }
    if (b.classList.contains('evs-reg-sel')) return choisir('musique', b, b, function (nom) { b.querySelector('span').textContent = nom })
    if (b.classList.contains('evs-rv-choix')) return choisirScenario()
    if (b.classList.contains('evs-rv-sans')) { poserScenario(''); envoyer('scenario', 0); return }
    if (b.classList.contains('evs-rv-essai')) { b.disabled = true; appeler('reveilAgir', { act: etat.enCours ? 'arret' : 'essai' }, function (ok) { b.disabled = false; if (ok) evsStDire('') }) }
  })
  champ.querySelector('input').addEventListener('click', choisirScenario)
  afficher()
})()

JS;
	}
}
