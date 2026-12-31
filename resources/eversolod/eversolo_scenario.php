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
 * Lance un scénario Jeedom dans un processus à part, pour le réveil progressif : un scénario long (pauses, mode synchrone)
 * ne retarde ni le démon ni la musique. Usage : php eversolo_scenario.php --scenario <identifiant>
 */

if (php_sapi_name() != 'cli') {
	exit(1);
}

require_once __DIR__ . '/../../../../core/php/core.inc.php';

$options = getopt('', array('scenario:'));
$id = intval($options['scenario'] ?? 0);
try {
	$scenario = $id > 0 ? scenario::byId($id) : null;
	if (!is_object($scenario)) {
		log::add('eversolo', 'warning', __('Réveil : scénario introuvable', __FILE__) . ' (' . $id . ')');
		exit(1);
	}
	// launch() répond false si le scénario est désactivé
	if ($scenario->launch() === false) {
		log::add('eversolo', 'warning', __('Réveil : scénario non lancé, il est peut-être désactivé', __FILE__) . ' : ' . $scenario->getHumanName());
		exit(1);
	}
	log::add('eversolo', 'info', __('Réveil : scénario lancé', __FILE__) . ' : ' . $scenario->getHumanName());
} catch (Throwable $e) {
	log::add('eversolo', 'error', __('Réveil : échec du scénario', __FILE__) . ' : ' . $e->getMessage());
	exit(1);
}
