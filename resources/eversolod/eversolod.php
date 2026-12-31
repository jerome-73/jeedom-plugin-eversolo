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
 * Démon du plugin Eversolo.
 *
 * Interroge chaque lecteur actif à son intervalle (1 s par défaut) et met à jour
 * ses commandes info. Les lecteurs dus au même moment sont lus en parallèle (curl_multi). Lancé et arrêté par le core via eversolo::deamon_start()
 * et eversolo::deamon_stop(). Usage : php eversolod.php --pid <fichier>
 */

if (php_sapi_name() != 'cli') {
	exit(1);
}

require_once __DIR__ . '/../../../../core/php/core.inc.php';
require_once __DIR__ . '/../../core/class/eversolo.class.php';

/** Relecture de sécurité de la liste des équipements, en secondes (une sauvegarde la déclenche aussitôt) */
const RELECTURE_EQUIPEMENTS = 60;
/** Lectures secondaires régulières (écran, réglages, listes) : demandées au plus une fois toutes les N secondes ; chacune a ensuite son propre délai */
const DELAI_ENTREES_SORTIES = 10;
/** Temps donné aux lectures secondaires (s), par lecteur et pour un tour du démon : les états passent toujours à l'heure */
const BUDGET_LECTEUR = 0.3;
const BUDGET_TOUR = 0.6;
/** Lecteur occupé par une commande : nouvel essai après ce délai, en secondes */
const DELAI_SI_OCCUPE = 0.2;
/** Relevés reportés de suite avant de le signaler dans le journal (un report isolé est normal) */
const REPORTS_AVANT_SIGNAL = 3;
/** Relevé plus long que ce seuil (secondes) : il retarde les autres lecteurs, on le signale */
const SEUIL_RELEVE_LENT = 2.0;

$options = getopt('', array('pid:'));
$fichierPid = isset($options['pid']) ? $options['pid'] : eversolo::fichierPid();

if (file_put_contents($fichierPid, getmypid()) === false) {
	log::add('eversolo', 'error', 'Démon : impossible d\'écrire le fichier PID ' . $fichierPid);
	exit(1);
}

$continuer = true;
if (function_exists('pcntl_async_signals')) {
	pcntl_async_signals(true);
	$arret = function () use (&$continuer) {
		$continuer = false;
	};
	pcntl_signal(SIGTERM, $arret);
	pcntl_signal(SIGINT, $arret);
}

log::add('eversolo', 'info', 'Démon démarré (PID ' . getmypid() . ')');

/*
 * $equipements : lecteurs suivis, par id.
 * $planning[id] : prochain relevé (timestamp), compteur de relevés, échecs de suite (gardés ici,
 * pas dans le cache partagé : seul le démon décide « Hors ligne ») et dernier avertissement de lenteur.
 */
$equipements = array();
$planning = array();
$prochaineRelecture = 0;
$versionVue = null;
$prochaineVerifVersion = 0;

while ($continuer) {
	try {
		$maintenant = microtime(true);

		// Liste des lecteurs : relue quand un équipement est sauvegardé ou supprimé, et toutes les minutes
		$version = $versionVue;
		if ($maintenant >= $prochaineVerifVersion) {
			$version = eversolo::versionEquipements();
			$prochaineVerifVersion = $maintenant + 1;
		}
		if ($maintenant >= $prochaineRelecture || $version !== $versionVue) {
			$equipements = array();
			foreach (eqLogic::byType('eversolo', true) as $eqLogic) {
				if ($eqLogic->getConfiguration('ip', '') !== '' && !$eqLogic->enSuppression()) {
					$equipements[$eqLogic->getId()] = $eqLogic;
				}
			}
			// Lecteurs supprimés ou désactivés : on oublie leur planning
			$planning = array_intersect_key($planning, $equipements);
			// Démon fils des niveaux audio, seulement si un lecteur a l'afficheur « synchronisé » (template)
			$synchro = false;
			foreach ($equipements as $eqLogic) {
				$synchro = $synchro || ($eqLogic->getConfiguration('affichage', 'standard') === 'template' && $eqLogic->modeAfficheur() === 'synchro');
			}
			if ($synchro) {
				eversolo::lancerDemonNiveaux(getmypid());
			} elseif (eversolo::demonNiveauxActif()) {
				eversolo::arreterDemonNiveaux();
			}
			$prochaineRelecture = $maintenant + RELECTURE_EQUIPEMENTS;
			$versionVue = $version;
			log::add('eversolo', 'debug', 'Démon : ' . count($equipements) . ' lecteur(s) suivi(s)');
		}

		// 1. Lecteurs dont le relevé est dû, verrouillés (une commande Jeedom en cours : on repasse plus tard)
		$dus = array();
		$verrous = array();
		$rang = 0;
		foreach ($equipements as $id => $eqLogic) {
			$rang++;
			if (!isset($planning[$id])) {
				// Premiers relevés étalés de 0,3 s, et listes d'entrées/sorties décalées d'un lecteur à l'autre
				$planning[$id] = array('prochain' => $maintenant + 0.3 * ($rang - 1), 'compteur' => $rang - 1, 'echecs' => 0, 'avertiLent' => 0, 'reports' => 0, 'listes' => 0, 'reveil' => 0, 'lectures' => 0);
			}
			// Réveil progressif : heure, allumage et scénario, chaque seconde, sans interroger le lecteur ; relevés resserrés quand il sonne
			if ($maintenant >= $planning[$id]['reveil']) {
				$planning[$id]['reveil'] = $maintenant + 1;
				$attente = $eqLogic->etapeReveil(intval($maintenant));
				if ($attente !== null) {
					$planning[$id]['prochain'] = min($planning[$id]['prochain'], $maintenant + $attente);
				}
			}
			// Au repos, les relevés sont espacés : une commande de Jeedom ramène aussitôt le rythme normal
			if ($eqLogic->auRepos() && strpos(eversoloApi::quiTientLeVerrou($eqLogic->fichierVerrou()), 'commande') === 0) {
				$eqLogic->noterLecture(true);
				$planning[$id]['prochain'] = $maintenant;
			}
			if ($maintenant < $planning[$id]['prochain']) {
				continue;
			}
			$verrou = $eqLogic->prendreVerrou(0, 'démon pid ' . getmypid());
			if ($verrou === null) {
				$planning[$id]['prochain'] = microtime(true) + DELAI_SI_OCCUPE;
				// Un report isolé (commande en cours, quelques ms) est normal : on ne le signale qu'à partir de REPORTS_AVANT_SIGNAL de suite
				$planning[$id]['reports']++;
				if ($planning[$id]['reports'] == REPORTS_AVANT_SIGNAL) {
					log::add('eversolo', 'debug', 'Démon : ' . $eqLogic->getHumanName() . ' occupé depuis plus de ' . round(REPORTS_AVANT_SIGNAL * DELAI_SI_OCCUPE, 1) . ' s, relevé reporté (verrou tenu par : ' . eversoloApi::quiTientLeVerrou($eqLogic->fichierVerrou()) . ')');
				}
				continue;
			}
			$planning[$id]['reports'] = 0;
			$dus[$id] = $eqLogic;
			$verrous[$id] = $verrou;
		}

		// 2. Tous les getState en parallèle : un lecteur lent ne retarde plus les autres
		$etats = array();
		$apis = array();
		foreach ($dus as $id => $eqLogic) {
			try {
				$apis[$id] = $eqLogic->getApi(eversolo::DELAI_RELEVE_DEMON);
			} catch (Throwable $e) {
				$etats[$id] = $e;
			}
		}
		$debutGroupe = microtime(true);
		if (count($apis) > 0) {
			try {
				$etats += eversoloApi::etatsEnParallele($apis);
			} catch (Throwable $e) {
				// Échec global (curl indisponible…) : chaque lecteur sera relu seul dans rafraichir
				log::add('eversolo', 'warning', 'Démon : relevé groupé impossible : ' . $e->getMessage());
			}
		}
		$dureeGroupe = microtime(true) - $debutGroupe;

		// 3. Mise à jour de chaque lecteur avec sa réponse, puis planification du relevé suivant
		foreach ($dus as $id => $eqLogic) {
			// Les lectures secondaires alourdissent le relevé : demandées toutes les DELAI_ENTREES_SORTIES s, pas à chaque relevé
			$avecEntreesSorties = (microtime(true) - $planning[$id]['listes']) >= DELAI_ENTREES_SORTIES;
			if ($avecEntreesSorties) {
				$planning[$id]['listes'] = microtime(true);
			}
			$debut = microtime(true);
			$raison = '';
			try {
				$joignable = $eqLogic->rafraichir($avecEntreesSorties, true, isset($etats[$id]) ? $etats[$id] : null);
				$raison = $eqLogic->derniereErreur;
			} catch (Throwable $e) {
				$joignable = false;
				$raison = $e->getMessage();
				log::add('eversolo', 'error', 'Démon : ' . $eqLogic->getHumanName() . ' : ' . $raison);
			} finally {
				eversoloApi::deverrouiller($verrous[$id]);
			}
			// Durée vue par ce lecteur : sa part du relevé groupé + sa mise à jour (entrées/sorties comprises)
			$duree = $dureeGroupe + microtime(true) - $debut;
			log::add('eversolo', 'debug', 'Démon : ' . $eqLogic->getHumanName() . ' relevé en ' . round($duree * 1000) . ' ms');
			if ($duree > SEUIL_RELEVE_LENT && microtime(true) - $planning[$id]['avertiLent'] > 300) {
				$planning[$id]['avertiLent'] = microtime(true);
				log::add('eversolo', 'warning', 'Démon : ' . $eqLogic->getHumanName() . ' a mis ' . round($duree, 1) . ' s à répondre');
			}

			$planning[$id]['compteur']++;
			if ($joignable) {
				$planning[$id]['echecs'] = 0;
				$intervalle = $eqLogic->intervalleReleve();
			} else {
				// Hors ligne après ECHECS_HORS_LIGNE relevés manqués de suite, puis essais espacés 15/30/60 s
				$planning[$id]['echecs']++;
				$horsLigne = $planning[$id]['echecs'] - eversolo::ECHECS_HORS_LIGNE;
				if ($horsLigne >= 0) {
					$eqLogic->declarerHorsLigne($raison);
					$intervalle = eversoloApi::intervalleHorsLigne($horsLigne);
				} else {
					$intervalle = $eqLogic->intervalleReleve();
				}
			}
			// Cadence régulière : le prochain relevé part de l'heure prévue du précédent, pas de sa fin
			// (sinon la durée de la boucle s'ajoute à l'intervalle) ; jamais moins de 0,5 s après la fin
			$intervalle = max(eversolo::INTERVALLE_MIN, $intervalle);
			$fin = microtime(true);
			// Fondu de volume en cours ou imminent : relevé resserré (0,5 s) le temps du fondu
			if ($joignable && $eqLogic->intervalleFondu !== null) {
				$planning[$id]['prochain'] = $fin + floatval($eqLogic->intervalleFondu);
				continue;
			}
			$planning[$id]['prochain'] = $joignable ? max($planning[$id]['prochain'] + $intervalle, $fin + 0.5) : $fin + $intervalle;
		}

		// 4. Lectures secondaires (entrées, écran, listes, favoris) : un peu à chaque tour, après les états ; le lecteur servi il y a le plus longtemps d'abord
		$aLire = array();
		foreach ($equipements as $id => $eqLogic) {
			if (isset($planning[$id]) && $planning[$id]['echecs'] == 0 && $eqLogic->lecturesEnAttente()) {
				$aLire[$id] = $planning[$id]['lectures'];
			}
		}
		asort($aLire);
		$finTour = microtime(true) + BUDGET_TOUR;
		foreach (array_keys($aLire) as $id) {
			$reste = $finTour - microtime(true);
			if ($reste <= 0) {
				break;
			}
			$verrou = $equipements[$id]->prendreVerrou(0, 'démon pid ' . getmypid());
			if ($verrou === null) {
				continue;
			}
			try {
				$equipements[$id]->lireSecondaires(min(BUDGET_LECTEUR, $reste));
			} finally {
				$planning[$id]['lectures'] = microtime(true);
				eversoloApi::deverrouiller($verrou);
			}
		}
	} catch (Throwable $e) {
		// Aucune erreur ne doit arrêter le démon : on la journalise et on continue
		log::add('eversolo', 'error', 'Démon : erreur inattendue : ' . $e->getMessage());
		sleep(1);
	}

	usleep(200000);
}

eversolo::arreterDemonNiveaux();
log::add('eversolo', 'info', 'Démon arrêté');
@unlink($fichierPid);
exit(0);
