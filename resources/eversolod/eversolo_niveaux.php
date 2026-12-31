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
 * Démon fils des niveaux audio (afficheur « synchronisé » des templates).
 *
 * Lancé par le démon principal seulement si un lecteur a l'option ; s'arrête seul quand le démon principal disparaît.
 * Pour chaque lecteur concerné dont une tuile a demandé les niveaux depuis moins de NIVEAUX_DEMANDE_MAX secondes
 * (tuile visible, lecture en cours), lit getVuData et getSpectrumData environ 3 fois par seconde et les garde dans
 * le cache de Jeedom (rien en base, aucun événement). Il ne prend pas le verrou du lecteur : les relevés et les
 * commandes du démon principal ne l'attendent jamais.
 * Usage : php eversolo_niveaux.php --pid <fichier> --parent <pid du démon principal>
 */

if (php_sapi_name() != 'cli') {
	exit(1);
}

require_once __DIR__ . '/../../../../core/php/core.inc.php';
require_once __DIR__ . '/../../core/class/eversolo.class.php';

/** Pause entre deux lectures quand une tuile regarde (s), et quand personne ne regarde */
const PAUSE_ACTIVE = 0.33;
const PAUSE_REPOS = 1.0;
/** Relecture de la liste des lecteurs concernés (s) */
const RELECTURE = 10;
/** Délai d'une lecture de niveaux (s) : court, une réponse en retard n'a plus d'intérêt */
const DELAI_LECTURE = 1.0;

$options = getopt('', array('pid:', 'parent:'));
$fichierPid = isset($options['pid']) ? $options['pid'] : eversolo::fichierPidNiveaux();
$parent = isset($options['parent']) ? intval($options['parent']) : 0;
file_put_contents($fichierPid, getmypid());

$continuer = true;
if (function_exists('pcntl_async_signals')) {
	pcntl_async_signals(true);
	$arret = function () use (&$continuer) {
		$continuer = false;
	};
	pcntl_signal(SIGTERM, $arret);
	pcntl_signal(SIGINT, $arret);
}
log::add('eversolo', 'info', 'Démon des niveaux démarré (PID ' . getmypid() . ')');

$lecteurs = array();
// Ce que l'afficheur de chaque lecteur montre : niveaux ('vu') ou spectre ('sp')
$utiles = array();
$relecture = 0;
$echecs = array();
while ($continuer) {
	try {
		// Démon principal arrêté : on s'arrête aussi
		if ($parent > 0 && !file_exists('/proc/' . $parent)) {
			break;
		}
		if (microtime(true) >= $relecture) {
			$lecteurs = array();
			foreach (eqLogic::byType('eversolo', true) as $eq) {
				if ($eq->getConfiguration('ip', '') !== '' && $eq->getConfiguration('affichage', 'standard') === 'template' && $eq->modeAfficheur() === 'synchro') {
					$lecteurs[$eq->getId()] = $eq;
					$utiles[$eq->getId()] = $eq->niveauxUtiles();
				}
			}
			$relecture = microtime(true) + RELECTURE;
			if (count($lecteurs) === 0) {
				break;
			}
		}
		$actif = false;
		foreach ($lecteurs as $id => $eq) {
			$demande = intval(cache::byKey('eversolo::niveauxDemande::' . $id)->getValue(0));
			if (time() - $demande > eversolo::NIVEAUX_DEMANDE_MAX) {
				continue;
			}
			// Lecteur qui ne répond pas : essais espacés (5 s) pour ne pas encombrer le réseau
			if (isset($echecs[$id]) && microtime(true) < $echecs[$id]) {
				continue;
			}
			$actif = true;
			try {
				$n = $eq->getApi(DELAI_LECTURE)->niveaux($utiles[$id]);
				$n['t'] = microtime(true);
				cache::set('eversolo::niveaux::' . $id, $n, 10);
				unset($echecs[$id]);
			} catch (Throwable $e) {
				$echecs[$id] = microtime(true) + 5;
				log::add('eversolo', 'debug', 'Démon des niveaux : ' . $eq->getHumanName() . ' : ' . $e->getMessage());
			}
		}
	} catch (Throwable $e) {
		log::add('eversolo', 'error', 'Démon des niveaux : erreur inattendue : ' . $e->getMessage());
		$actif = false;
	}
	usleep(intval(($actif ? PAUSE_ACTIVE : PAUSE_REPOS) * 1000000));
}

log::add('eversolo', 'info', 'Démon des niveaux arrêté');
@unlink($fichierPid);
exit(0);
