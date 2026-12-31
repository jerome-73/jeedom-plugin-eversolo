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
 * Cherche la pochette d'un titre reçu en Bluetooth (catalogue public de Deezer) dans un processus à part : une connexion Internet lente
 * ne retarde ni le démon ni les commandes. Usage : php eversolo_pochette.php --equipement <identifiant> --titre <empreinte>
 */

if (php_sapi_name() != 'cli') {
	exit(1);
}

require_once __DIR__ . '/../../../../core/php/core.inc.php';

$options = getopt('', array('equipement:', 'titre:'));
$eqLogic = eqLogic::byId(intval($options['equipement'] ?? 0));
$empreinte = (string) ($options['titre'] ?? '');
if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || preg_match('/^[0-9a-f]{40}$/', $empreinte) !== 1) {
	exit(1);
}
try {
	$eqLogic->chercherPochetteBluetooth($empreinte);
} catch (Throwable $e) {
	log::add('eversolo', 'error', __('Pochette Bluetooth', __FILE__) . ' : ' . $e->getMessage());
	exit(1);
}
