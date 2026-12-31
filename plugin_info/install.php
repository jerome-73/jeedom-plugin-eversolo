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

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';

// Fonction exécutée automatiquement après l'installation du plugin
function eversolo_install() {
}

// Fonction exécutée automatiquement après la mise à jour du plugin
function eversolo_update() {
    // Ajoute aux lecteurs existants les commandes apparues dans la nouvelle version
    foreach (eqLogic::byType('eversolo') as $eqLogic) {
        // L'unité du volume se règle seulement par lecteur ; un lecteur sans unité
        // reprend celle de l'ancienne option du plugin, qui est ensuite supprimée
        if ($eqLogic->getConfiguration('uniteVolume', '') === '') {
            $eqLogic->setConfiguration('uniteVolume', eversolo::uniteVolumeParDefaut());
            $eqLogic->save(true);
        }
        $eqLogic->creerCommandes();
        $eqLogic->noterOptions();
        config::remove('lienCle::' . intval($eqLogic->getId()), 'eversolo');
    }
    eversolo_supprimerAdresseLien();
    config::remove('uniteVolume', 'eversolo');
    // L'historique d'écoute du plugin est remplacé par celui du lecteur : ses fichiers sont effacés
    eversolo_supprimerHistoriquePlugin();
    eversolo_relancerDemon();
    eversolo_rafraichirTuiles();
}

/**
 * Vide les tuiles gardées par Jeedom et prévient les pages déjà ouvertes, qui redemandent la leur : elles reçoivent le style, les scripts
 * et les icônes de la nouvelle version. Appelé en dernier, une fois la nouvelle version en place et le démon relancé.
 */
function eversolo_rafraichirTuiles() {
    try {
        eversolo::rafraichirTuiles();
    } catch (Throwable $e) {
        log::add('eversolo', 'warning', __('Mise à jour : tuiles non rafraîchies, rechargez la page du dashboard', __FILE__) . ' : ' . $e->getMessage());
    }
}

/**
 * Efface le dossier data/eversolo/historique (fichiers JSON <id>.json de l'historique d'écoute de la 0.2.3).
 * Seuls les fichiers .json de ce dossier sont supprimés, puis le dossier s'il est vide.
 */
function eversolo_supprimerHistoriquePlugin() {
    $dossier = __DIR__ . '/../../../data/eversolo/historique';
    if (!is_dir($dossier)) {
        return;
    }
    foreach (glob($dossier . '/*.json') ?: array() as $fichier) {
        @unlink($fichier);
    }
    @rmdir($dossier);
}

/**
 * Efface core/api/lien.php, adresse du raccourci « Lire un lien partagé » de la 0.2.9, retiré
 * (une mise à jour par ZIP peut laisser l'ancien fichier en place).
 */
function eversolo_supprimerAdresseLien() {
    $fichier = __DIR__ . '/../core/api/lien.php';
    if (is_file($fichier)) {
        @unlink($fichier);
        @rmdir(dirname($fichier));
    }
}

/**
 * Relance le démon tout de suite après une mise à jour (le core l'arrête avant d'appeler
 * eversolo_update et n'attend sinon que sa vérification périodique). Seulement si le plugin est actif.
 */
function eversolo_relancerDemon() {
    try {
        if (config::byKey('active', 'eversolo', 0) != 1) {
            return;
        }
        $plugin = plugin::byId('eversolo');
        log::add('eversolo', 'info', __('Mise à jour : relance du démon', __FILE__));
        $plugin->deamon_start(true);
    } catch (Throwable $e) {
        log::add('eversolo', 'warning', __('Mise à jour : relance du démon impossible, le core le relancera', __FILE__) . ' : ' . $e->getMessage());
    }
}

/**
 * Fonction exécutée automatiquement après la suppression du plugin.
 * La clé Tavily saisie par l'utilisateur ne reste pas dans Jeedom. Les sauvegardes du plugin (data/eversolo) sont gardées, pour une réinstallation ; elles ne contiennent pas la clé.
 */
function eversolo_remove() {
    config::remove('cleRecherche', 'eversolo');
}
