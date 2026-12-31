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

try {
    require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
    include_file('core', 'authentification', 'php');
    // Toutes les classes du plugin : Jeedom ne charge tout seul que « eversolo », et seulement quand elle est utilisée (les sauvegardes ne répondaient pas)
    require_once __DIR__ . '/../class/eversolo.class.php';

    // Tout utilisateur connecté peut lire les listes de la tuile ; le reste est réservé aux administrateurs
    if (!isConnect()) {
        throw new Exception(__('401 - Accès non autorisé', __FILE__));
    }

  /* Fonction permettant l'envoi de l'entête 'Content-Type: application/json'
    En V3 : indiquer l'argument 'true' pour contrôler le token d'accès Jeedom
    En V4 : autoriser l'exécution d'une méthode 'action' en GET en indiquant le(s) nom(s) de(s) action(s) dans un tableau en argument
  */
    ajax::init(array('pochette', 'iconeService', 'iconeReglage', 'iconeAppli', 'imageExterne', 'exporterTemplate', 'diagnostic', 'sauvegardeTelecharger', 'nettoyageZip', 'imagePodcast', 'imageBiblio', 'commun'));

    // Styles et scripts communs des tuiles et des fenêtres : gardés un an par le navigateur, l'adresse change avec la version du plugin et la langue
    if (init('action') == 'commun') {
        $partie = (string) init('partie');
        if (!in_array($partie, eversoloCommun::PARTIES, true)) {
            throw new Exception(__('Demande inconnue', __FILE__));
        }
        header('Content-Type: application/javascript; charset=utf-8');
        // Tuile encore en mémoire après une mise à jour : elle demande une ancienne version, la copie n'est alors pas gardée
        header('Cache-Control: ' . (init('v') === eversolo::versionCommun() ? 'private, max-age=31536000, immutable' : 'no-store'));
        header('X-Content-Type-Options: nosniff');
        echo eversolo::contenuCommun($partie);
        die();
    }

    // Envoie une image au navigateur (en-têtes de cache et de sécurité communs)
    $envoyerImage = function (array $image, $cache = 86400) {
        header('Content-Type: ' . $image['type']);
        header('Content-Length: ' . strlen($image['donnees']));
        header('Cache-Control: private, max-age=' . intval($cache));
        header('X-Content-Type-Options: nosniff');
        echo $image['donnees'];
        die();
    };

    // Pochette servie par le lecteur, relayée par Jeedom : visible hors du réseau local et sans contenu mixte en https.
    // Seule l'adresse enregistrée dans la commande « Pochette » du lecteur est lue, jamais une adresse fournie par la requête.
    if (init('action') == 'pochette') {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight('r')) {
            throw new Exception(__('Lecteur introuvable', __FILE__));
        }
        $cmd = $eqLogic->getCmd('info', 'pochette');
        $url = is_object($cmd) ? (string) $cmd->execCmd() : '';
        // Plusieurs fenêtres ouvertes : la pochette n'est demandée au lecteur qu'une fois (copie gardée 10 min, une par lecteur) ;
        // le verrou de ce fichier fait attendre la 2e fenêtre au lieu de redemander l'image au lecteur en même temps
        $dossier = jeedom::getTmpFolder('eversolo');
        $copie = $dossier . '/pochette_' . intval($eqLogic->getId()) . '_' . sha1($url) . '.bin';
        $poignee = @fopen($dossier . '/pochette_' . intval($eqLogic->getId()) . '.lock', 'c');
        if ($poignee !== false) {
            flock($poignee, LOCK_EX);
        }
        try {
            if (is_file($copie) && time() - filemtime($copie) < 600 && ($brut = @file_get_contents($copie)) !== false && strpos($brut, "\n") !== false) {
                list($type, $donnees) = explode("\n", $brut, 2);
                $image = array('type' => $type, 'donnees' => $donnees);
            } else {
                $image = $eqLogic->getApi()->lireImage($url);
                foreach ((array) glob($dossier . '/pochette_' . intval($eqLogic->getId()) . '_*.bin') as $ancienne) {
                    @unlink($ancienne);
                }
                @file_put_contents($copie, $image['type'] . "\n" . $image['donnees']);
            }
        } finally {
            if ($poignee !== false) {
                flock($poignee, LOCK_UN);
                fclose($poignee);
            }
        }
        $envoyerImage($image);
    }

    // Logo du service en cours (Qobuz, TIDAL...), servi par le lecteur : adresse lue dans getState, jamais dans la requête
    if (init('action') == 'iconeService') {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight('r')) {
            throw new Exception(__('Lecteur introuvable', __FILE__));
        }
        $envoyerImage($eqLogic->getApi()->lireImage((string) $eqLogic->getCache('iconeService', '')));
    }

    // Image d'un réglage servie par le lecteur (vignette d'un thème de la molette) : seul un nom annoncé par le lecteur
    // et gardé dans le cache de l'équipement est lu, jamais une adresse fournie par la requête
    if (init('action') == 'iconeReglage') {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight('r')) {
            throw new Exception(__('Lecteur introuvable', __FILE__));
        }
        $nom = (string) init('nom');
        $connus = array();
        foreach ((array) $eqLogic->getCache('themesMolette', array()) as $theme) {
            if (is_array($theme) && !empty($theme['icone'])) {
                $connus[] = (string) $theme['icone'];
            }
        }
        // Icônes des services intégrés (fenêtres Services et Radios)
        foreach ((array) $eqLogic->getCache('iconesPlateformes', array()) as $icone) {
            $connus[] = (string) $icone;
        }
        if (!in_array($nom, $connus, true)) {
            throw new Exception(__('Image refusée', __FILE__));
        }
        $envoyerImage($eqLogic->getApi()->lireIconeReglage($nom), 7 * 86400);
    }

    // Icône d'un service de la fenêtre « Services » : celle servie par le lecteur (getAppIcon), sinon le logo du
    // catalogue Eversolo (hôte autorisé). Seules les applications gardées en cache par la fenêtre sont acceptées.
    if (init('action') == 'iconeAppli') {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight('r')) {
            throw new Exception(__('Lecteur introuvable', __FILE__));
        }
        $paquet = (string) init('paquet');
        $connus = $eqLogic->getCache('iconesApplis', array());
        if (!is_array($connus) || !array_key_exists($paquet, $connus) || !eversoloApi::paquetValide($paquet)) {
            throw new Exception(__('Image refusée', __FILE__));
        }
        try {
            $image = $eqLogic->getApi()->lireIconeAppli($paquet);
        } catch (Exception $e) {
            if ((string) $connus[$paquet] === '') {
                throw $e;
            }
            $image = eversoloApi::lireImageExterne((string) $connus[$paquet]);
        }
        $envoyerImage($image, 86400);
    }

    // Image Internet d'un hôte autorisé (pochettes Qobuz de la file d'attente, logos du catalogue Eversolo),
    // gardée en cache 7 jours sur Jeedom pour ne pas la retélécharger à chaque affichage
    // Image gardée 7 jours sur Jeedom ($cle : identifiant du fichier de cache, $charger : lecture de l'image Internet) ;
    // au-delà de 500 images, les plus anciennes sont effacées
    $imageEnCache = function ($cle, $charger, $duree = 604800) {
        $dossier = jeedom::getTmpFolder('eversolo') . '/images';
        if (!is_dir($dossier)) {
            @mkdir($dossier, 0775, true);
        }
        $fichier = $dossier . '/' . sha1($cle);
        if (is_file($fichier) && (time() - filemtime($fichier)) < $duree) {
            $donnees = json_decode((string) @file_get_contents($fichier . '.json'), true);
            $contenu = @file_get_contents($fichier);
            if (is_array($donnees) && isset($donnees['type']) && $contenu !== false) {
                return array('type' => (string) $donnees['type'], 'donnees' => $contenu);
            }
        }
        $image = $charger();
        $existants = glob($dossier . '/*.json');
        if (is_array($existants) && count($existants) > 500) {
            usort($existants, function ($a, $b) {
                return filemtime($a) - filemtime($b);
            });
            foreach (array_slice($existants, 0, count($existants) - 400) as $ancien) {
                @unlink($ancien);
                @unlink(substr($ancien, 0, -5));
            }
        }
        @file_put_contents($fichier, $image['donnees']);
        @file_put_contents($fichier . '.json', json_encode(array('type' => $image['type'])));
        return $image;
    };

    if (init('action') == 'imageExterne') {
        require_once __DIR__ . '/../class/eversoloApi.class.php';
        // Hôte et chemin reçus à part ; l'adresse recomposée doit être celle d'un hôte autorisé
        $url = eversoloApi::recomposerImage((string) init('hote'), (string) init('chemin'), init('http') == 1);
        if ($url === '') {
            throw new Exception(__('Image refusée', __FILE__));
        }
        // Vignette pour les listes (l'image réduite est gardée à part) ; un échec est noté dans le journal (mode debug), avec l'hôte seul
        $vignette = init('vignette') == 1;
        // Images de SoundCloud : gardées une heure seulement (ses conditions n'admettent pas de copie durable)
        $garde = preg_match('/\.sndcdn\.com$/i', (string) parse_url($url, PHP_URL_HOST)) === 1 ? 3600 : 7 * 86400;
        try {
            $image = $imageEnCache($url . ($vignette ? '|vignette' : ''), function () use ($url, $vignette) {
                $lue = eversoloApi::lireImageExterne($url);
                return $vignette ? eversoloApi::reduireImage($lue) : $lue;
            }, $garde);
        } catch (Exception $e) {
            log::add('eversolo', 'debug', __('image non affichée', __FILE__) . ' (' . parse_url($url, PHP_URL_HOST) . ') : ' . $e->getMessage());
            throw $e;
        }
        $envoyerImage($image, $garde);
    }

    // Pochette d'un podcast, lue sur Internet par Jeedom (le navigateur ne contacte aucun site de podcast).
    // La clé du podcast, connue de ce lecteur, désigne l'image : jamais d'adresse reçue du navigateur.
    if (init('action') == 'imagePodcast') {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight('r')) {
            throw new Exception(__('Lecteur introuvable', __FILE__));
        }
        require_once __DIR__ . '/../class/eversoloApi.class.php';
        $url = $eqLogic->podcastPochette((string) init('cle'));
        if ($url === '') {
            log::add('eversolo', 'debug', $eqLogic->getHumanName() . ' ' . __('pochette de podcast : podcast inconnu du plugin (clé absente de la mémoire)', __FILE__));
            throw new Exception(__('Image refusée', __FILE__));
        }
        // Un échec est noté dans le journal (mode debug) sans l'adresse de l'image
        try {
            $image = $imageEnCache($url, function () use ($url) {
                return eversoloPodcast::lireImage($url);
            });
        } catch (Exception $e) {
            log::add('eversolo', 'debug', $eqLogic->getHumanName() . ' ' . __('pochette de podcast illisible', __FILE__) . ' : ' . $e->getMessage());
            throw $e;
        }
        $envoyerImage($image, 7 * 86400);
    }

    // Contenu d'une liste (à suivre, albums, entrées, sorties, écran, services) pour la fenêtre de la version mobile
    if (init('action') == 'listeHtml') {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight('r')) {
            throw new Exception(__('Lecteur introuvable', __FILE__));
        }
        ajax::success($eqLogic->htmlListe(init('type'), init('relire') == '1'));
    }

    // Choix d'une liste de réglages (lecture) et écriture d'un réglage avancé (droit d'exécution ET option d'équipement,
    // contrôlés par reglagesModifiables) ; le tag est vérifié contre la liste fermée du plugin
    if (in_array(init('action'), array('reglagesChoix', 'reglagesEcrire', 'dspEcrire', 'veilleEcrire', 'profilEcrire', 'profilEditeur'), true)) {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight('x')) {
            throw new Exception(__('Lecteur introuvable', __FILE__));
        }
        if (init('action') == 'veilleEcrire') {
            // Écran de veille (économiseur) : durée, mode ou interrupteur, relu sur le lecteur
            ajax::success($eqLogic->veilleEcrire(init('cle'), init('valeur')));
        }
        if (init('action') == 'profilEcrire') {
            // Créer, renommer, préréglage, supprimer un profil (liste blanche et niveau contrôlés côté serveur)
            ajax::success($eqLogic->profilEcrire(init('act'), init('dsp'), init('profil'), init('nom'), init('preset'), init('confirmation')));
        }
        if (init('action') == 'profilEditeur') {
            // Fenêtre d'édition d'un profil (ouvrir, essayer, préréglage, enregistrer, annuler)
            ajax::success($eqLogic->profilEditeur(init('act'), init('dsp'), init('profil'), init('donnees'), init('preset'), init('fichier')));
        }
        if (init('action') == 'reglagesChoix') {
            ajax::success($eqLogic->reglagesChoix(init('tag')));
        }
        if (init('action') == 'dspEcrire') {
            // marche/arrêt du DSP et profil d'une entrée (setDSPSource seulement) ; type de source et profil vérifiés côté serveur
            ajax::success($eqLogic->dspEcrire(init('dsp'), init('source'), isset($_POST['enable']) ? init('enable') : null, isset($_POST['eqId']) ? init('eqId') : null));
        }
        ajax::success($eqLogic->reglagesEcrire(init('tag'), init('valeur')));
    }

    // Réveil progressif, gardé par Jeedom (droit d'exécution ; le scénario est réservé aux administrateurs, voir reveilEcrire et reveilChoix)
    if (in_array(init('action'), array('reveilEtat', 'reveilEcrire', 'reveilChoix', 'reveilAgir'), true)) {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight('x')) {
            throw new Exception(__('Lecteur introuvable', __FILE__));
        }
        if (init('action') == 'reveilEcrire') {
            ajax::success($eqLogic->reveilEcrire(init('cle'), init('valeur'), init('unite')));
        }
        if (init('action') == 'reveilChoix') {
            ajax::success($eqLogic->reveilChoix(init('liste')));
        }
        ajax::success(init('action') == 'reveilAgir' ? $eqLogic->reveilAgir(init('act')) : $eqLogic->reveilEtat());
    }

    // Historique tenu par le lecteur et paroles. Lecture (historique, aperçu) : droit de lecture ;
    // relance, recherche et enregistrement : droit d'exécution (l'enregistrement exige aussi « Autoriser la modification »)
    // Onglet Historique de la fenêtre Ma musique (lecture seule)
    if (init('action') == 'historiqueHtml') {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight('r')) {
            throw new Exception(__('Lecteur introuvable', __FILE__));
        }
        $ordre = json_decode((string) init('ordre', '[]'), true);
        $ordre = is_array($ordre) ? array_slice(array_filter($ordre, 'is_string'), 0, 60) : array();
        ajax::success($eqLogic->historiqueHtml(init('perimetre') === 'streaming' ? 'streaming' : 'local', $ordre));
    }
    if (in_array(init('action'), array('lecteurHistorique', 'lecteurRelancer', 'parolesChercher', 'parolesApercu', 'parolesEnregistrer', 'parolesLrclib', 'fileKaraoke', 'playlistsKaraoke'), true)) {
        $eqLogic = eversolo::byId(intval(init('id')));
        $droit = in_array(init('action'), array('lecteurHistorique', 'parolesApercu', 'parolesLrclib', 'fileKaraoke', 'playlistsKaraoke'), true) ? 'r' : 'x';
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight($droit)) {
            throw new Exception(__('Lecteur introuvable', __FILE__));
        }
        $mode = init('mode') === 'file' ? 'file' : 'recents';
        // Services présents seulement dans les files précédentes (filtres de la fenêtre Streaming)
        if (init('action') == 'lecteurHistorique' && init('mode') === 'services') {
            $ordre = json_decode((string) init('ordre', '[]'), true);
            ajax::success(array('services' => $eqLogic->servicesDesFiles(is_array($ordre) ? array_slice(array_filter($ordre, 'is_string'), 0, 60) : array())));
        }
        // Files de lecture (en cours, puis précédentes), relues après une relance
        if (init('action') == 'lecteurHistorique' && init('mode') === 'files') {
            ajax::success(array('files' => $eqLogic->filesDeLecture(init('perimetre') === 'local' ? 'local' : 'streaming')));
        }
        if (init('action') == 'lecteurHistorique') {
            ajax::success($eqLogic->historiqueLecteur((string) init('fichier'), init('perimetre') === 'local' ? 'local' : 'streaming'));
        }
        if (init('action') == 'lecteurRelancer') {
            ajax::success($eqLogic->relancerHistorique($mode, intval(init('titre')), (string) init('piste'), (string) init('fichier'),
                array('titre' => mb_substr((string) init('nom'), 0, 300), 'artiste' => mb_substr((string) init('artiste'), 0, 300), 'album' => mb_substr((string) init('album'), 0, 300))));
        }
        if (init('action') == 'playlistsKaraoke') {
            ajax::success($eqLogic->playlistsKaraoke());
        }
        if (init('action') == 'fileKaraoke') {
            ajax::success($eqLogic->fileKaraoke());
        }
        if (init('action') == 'parolesLrclib') {
            ajax::success($eqLogic->parolesLrclib());
        }
        if (init('action') == 'parolesChercher') {
            ajax::success($eqLogic->parolesChercher());
        }
        if (init('action') == 'parolesApercu') {
            ajax::success($eqLogic->parolesApercu(intval(init('index'))));
        }
        ajax::success($eqLogic->parolesEnregistrer(intval(init('index'))));
    }

    // Niveaux audio pour l'afficheur synchronisé (lus par le démon fils, gardés en cache) ; droit de lecture
    if (init('action') == 'niveaux') {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight('r')) {
            throw new Exception(__('Lecteur introuvable', __FILE__));
        }
        ajax::success($eqLogic->niveauxTuile());
    }

    // Bibliothèque et favoris. Listes : droit de lecture ; lancer, ajouter à la file : droit d'exécution.
    // Les paramètres (JSON) sont contrôlés par eversoloBiblio ; l'adresse SMB du NAS (getFolders.url) n'est jamais lue.
    if (in_array(init('action'), array('biblio', 'biblioJouer'), true)) {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight(init('action') == 'biblio' ? 'r' : 'x')) {
            throw new Exception(__('Lecteur introuvable', __FILE__));
        }
        if (init('action') == 'biblio') {
            $d = array();
            foreach (array('vue', 'cat', 'texte', 'source', 'uri', 'id', 'debut', 'service', 'genre', 'ref') as $cle) {
                $d[$cle] = (string) init($cle);
            }
            ajax::success($eqLogic->biblioVue($d));
        }
        $quoi = json_decode((string) init('quoi'), true);
        if (!is_array($quoi)) {
            throw new Exception(__('Demande invalide', __FILE__));
        }
        ajax::success($eqLogic->biblioJouer($quoi));
    }

    // Image de la bibliothèque (album, artiste, titre, compositeur) servie par le lecteur et relayée par Jeedom ;
    // seuls un type connu et un identifiant numérique sont reçus, l'adresse est construite ici
    if (init('action') == 'imageBiblio') {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight('r')) {
            throw new Exception(__('Lecteur introuvable', __FILE__));
        }
        $type = intval(init('type'));
        $n = intval(init('n'));
        // Type 8 = couverture d'une playlist de l'appareil (cible 112), qui change quand on y ajoute un titre : copie gardée 60 s seulement
        if ((!in_array($type, eversoloBiblio::IMAGES, true) && $type !== 8) || $n <= 0) {
            throw new Exception(__('Image refusée', __FILE__));
        }
        $api = $eqLogic->getApi();
        $url = $api->getUrlBase() . '/ZidooMusicControl/v2/getImage?' . http_build_query(array('id' => $n, 'type' => $type, 'target' => $type == 8 ? 112 : ($type == 2 ? 32 : 16)));
        $envoyerImage($imageEnCache($url, function () use ($api, $url, $type, $eqLogic) {
            try {
                return $api->lireImage($url);
            } catch (Exception $e) {
                // Cause d'une image de playlist absente (sans adresse du lecteur)
                if ($type == 8) {
                    log::add('eversolo', 'debug', $eqLogic->getHumanName() . ' image de playlist illisible : ' . $e->getMessage());
                }
                throw $e;
            }
        }, $type == 8 ? 60 : 604800), $type == 8 ? 60 : 7 * 86400);
    }

    // Navigation Internet Radio de la fenêtre Radios. Lecture des listes : droit de lecture sur le lecteur ;
    // lancer une station ou changer un favori : droit d'exécution. L'adresse des flux n'est jamais renvoyée.
    if (in_array(init('action'), array('radiosListe', 'radiosJouer', 'radiosFavori'), true)) {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight(init('action') == 'radiosListe' ? 'r' : 'x')) {
            throw new Exception(__('Lecteur introuvable', __FILE__));
        }
        if (init('action') == 'radiosListe') {
            // Lots de « nombre » stations (petit premier lot, suite chargée en arrière-plan par la fenêtre)
            $page = $eqLogic->radiosStations((string) init('mode'), (string) init('pays'), (string) init('style'), (string) init('texte'), intval(init('debut')), intval(init('nombre', eversoloApi::RB_PAGE)));
            ajax::success(array('html' => eversolo::htmlStationsRadio($page['stations']), 'suite' => $page['suite'],
                'debutSuivant' => intval($page['debutSuivant']), 'filtre' => !empty($page['filtre']), 'contexte' => $page['contexte'],
                // Flux à risque de la page (ou du filtre), et combien sont masqués par l'option de l'équipement
                'risques' => isset($page['risques']) ? intval($page['risques']) : 0, 'masques' => isset($page['masques']) ? intval($page['masques']) : 0));
        }
        if (!eversoloApi::idStationValide((string) init('station'))) {
            throw new Exception(__('Station invalide', __FILE__));
        }
        if (init('action') == 'radiosJouer') {
            $eqLogic->radiosJouer((string) init('station'), intval(init('type')), intval(init('index')), (string) init('requete'), init('recherche') == 1);
        } else {
            $eqLogic->radiosFavori((string) init('station'), init('favori') == 1);
        }
        ajax::success();
    }

    // Stations de Radio Paradise, Hotmix et BBC dans la fenêtre Radios. Liste : droit de lecture ; lecture : droit d'exécution.
    // Le service est contrôlé par la liste fermée du plugin et par ce que le lecteur annonce ; l'adresse des flux n'est jamais lue.
    if (in_array(init('action'), array('radiosServiceListe', 'radiosServiceJouer'), true)) {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight(init('action') == 'radiosServiceListe' ? 'r' : 'x')) {
            throw new Exception(__('Lecteur introuvable', __FILE__));
        }
        if (init('action') == 'radiosServiceListe') {
            ajax::success(array('html' => eversolo::htmlStationsRadio($eqLogic->radiosService((string) init('service')))));
        }
        $eqLogic->radiosServiceJouer((string) init('service'), (string) init('station'));
        ajax::success();
    }

    // Laut.fm dans la fenêtre Radios. Listes : droit de lecture ; lecture et favori : droit d'exécution.
    // Le navigateur n'envoie que le nom court d'une station déjà listée ; l'adresse des flux n'est jamais renvoyée.
    if (in_array(init('action'), array('radiosLautGenres', 'radiosLautListe', 'radiosLautJouer', 'radiosLautFavori'), true)) {
        $lecture = in_array(init('action'), array('radiosLautGenres', 'radiosLautListe'), true);
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight($lecture ? 'r' : 'x')) {
            throw new Exception(__('Lecteur introuvable', __FILE__));
        }
        if (init('action') == 'radiosLautGenres') {
            ajax::success(eversoloBiblio::genresLaut());
        }
        if (init('action') == 'radiosLautListe') {
            $page = $eqLogic->lautStations((string) init('mode'), (string) init('texte'), intval(init('debut')));
            $page['html'] = eversolo::htmlStationsRadio($page['stations']);
            unset($page['stations']);
            ajax::success($page);
        }
        if (init('action') == 'radiosLautFavori') {
            ajax::success($eqLogic->lautFavori((string) init('station')));
        }
        $eqLogic->lautJouer((string) init('station'));
        ajax::success();
    }

    // Relance du dernier titre gardé d'un service de streaming (droit d'exécution). Le navigateur n'envoie que le nom du service.
    if (init('action') == 'streamingRejouer') {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight('x')) {
            throw new Exception(__('Lecteur introuvable', __FILE__));
        }
        require_once __DIR__ . '/../class/eversoloApi.class.php';
        $service = (string) init('service');
        if (!isset(eversoloApi::SERVICES_MEMOIRE[$service])) {
            throw new Exception(__('Service invalide', __FILE__));
        }
        $eqLogic->streamingRejouer($service);
        ajax::success();
    }

    // Fenêtre Apple Music : recherche et album (lecture), lancement (exécution).
    // Le navigateur n'envoie que des mots et des identifiants numériques, relus dans le catalogue d'Apple par Jeedom.
    if (in_array(init('action'), array('appleListe', 'appleAlbum', 'appleJouer'), true)) {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight(init('action') == 'appleJouer' ? 'x' : 'r')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        require_once __DIR__ . '/../class/eversoloApi.class.php';
        if (init('action') == 'appleListe') {
            ajax::success($eqLogic->appleListe((string) init('mode'), (string) init('texte'), intval(init('artiste')), intval(init('debut'))));
        }
        if (init('action') == 'appleAlbum') {
            ajax::success($eqLogic->appleAlbum(intval(init('album'))));
        }
        $eqLogic->appleJouer(intval(init('album')), intval(init('titre')));
        ajax::success();
    }

    // Titre trouvé dans une recherche : cœur (favoris gardés par le plugin) ou « + » (playlist de l'appareil ; modification autorisée requise), en exécution.
    // Le navigateur n'envoie que des numéros, ou la clé d'un élément SoundCloud déjà reconnu : le titre est relu par Jeedom.
    if (in_array(init('action'), array('favoriChercher', 'titreAjouter'), true)) {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight('x')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        if (init('action') == 'favoriChercher') {
            ajax::success($eqLogic->favoriChercher((string) init('service'), (string) init('album'), (string) init('titre')));
        }
        ajax::success($eqLogic->titreAjouter((string) init('service'), (string) init('album'), (string) init('titre'), intval(init('playlist')), trim((string) init('nouveau'))));
    }

    // Fenêtre SoundCloud : lancement d'un résultat (exécution). Seuls des éléments déjà reconnus par Jeedom sont lancés :
    // le navigateur n'envoie que leur clé (service-genre-numéro).
    if (init('action') == 'lienJouer') {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight('x')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        require_once __DIR__ . '/../class/eversoloApi.class.php';
        ajax::success($eqLogic->lienJouer((string) init('cle')));
    }

    // Fenêtres de recherche des services (service : clé de eversoloRecherche::SERVICES) et de SoundCloud : recherche et album (lecture), lancement (exécution). Le navigateur n'envoie que des mots et des identifiants du
    // catalogue, relus par Jeedom ; un résultat SoundCloud se lance par sa clé (lienJouer).
    if (in_array(init('action'), array('catalogueListe', 'catalogueAlbum', 'catalogueJouer', 'soundcloudChercher'), true)) {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight(init('action') == 'catalogueJouer' ? 'x' : 'r')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        require_once __DIR__ . '/../class/eversoloApi.class.php';
        if (init('action') == 'catalogueListe') {
            ajax::success($eqLogic->catalogueListe((string) init('service'), (string) init('mode'), (string) init('texte'), (string) init('artiste'), intval(init('debut'))));
        }
        if (init('action') == 'catalogueAlbum') {
            ajax::success($eqLogic->catalogueAlbum((string) init('service'), (string) init('album')));
        }
        if (init('action') == 'soundcloudChercher') {
            ajax::success($eqLogic->soundcloudChercher((string) init('texte'), (string) init('genre')));
        }
        $eqLogic->catalogueJouer((string) init('service'), (string) init('album'), (string) init('titre'));
        ajax::success();
    }

    // Playlist publique trouvée dans la recherche d'un service (service : clé de eversoloRecherche::PLAYLISTS), lancée en entier (exécution). Le navigateur n'envoie que son numéro public, dont la forme est vérifiée.
    if (init('action') == 'playlistJouer') {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight('x')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        require_once __DIR__ . '/../class/eversoloApi.class.php';
        $eqLogic->playlistJouer((string) init('service'), (string) init('playlist'));
        ajax::success();
    }

    // Fenêtre « Albums de l'artiste » : listes et album (lecture), recherche Tavily et lancement (exécution). Le navigateur n'envoie que des clés et des identifiants, relus par Jeedom.
    if (in_array(init('action'), array('albumsArtisteListe', 'albumsArtisteAlbum', 'albumsArtisteChercher', 'albumsArtisteJouer'), true)) {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight(in_array(init('action'), array('albumsArtisteChercher', 'albumsArtisteJouer'), true) ? 'x' : 'r')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        require_once __DIR__ . '/../class/eversoloApi.class.php';
        if (init('action') == 'albumsArtisteListe') {
            ajax::success($eqLogic->albumsArtisteListe((string) init('service'), (string) init('genre'), (string) init('tri'), (string) init('artiste'), intval(init('debut'))));
        }
        if (init('action') == 'albumsArtisteAlbum') {
            ajax::success($eqLogic->albumsArtisteAlbum((string) init('service'), (string) init('album')));
        }
        if (init('action') == 'albumsArtisteChercher') {
            ajax::success($eqLogic->albumsArtisteChercher((string) init('artiste'), explode(',', (string) init('albums'))));
        }
        $eqLogic->albumsArtisteJouer((string) init('service'), (string) init('album'), (string) init('titre'));
        ajax::success();
    }

    // Clé du moteur de recherche (administrateur) : essayée puis enregistrée chiffrée, ou retirée ; elle ne revient jamais au navigateur
    if (init('action') == 'cleRecherche') {
        if (!isConnect('admin')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        require_once __DIR__ . '/../class/eversoloApi.class.php';
        if (init('retirer') == '1') {
            eversoloRecherche::garderCle('');
            ajax::success();
        }
        $cle = trim((string) init('cle'));
        $compteur = eversoloRecherche::essayerCle($cle !== '' ? $cle : eversoloRecherche::cle());
        if ($cle !== '') {
            eversoloRecherche::garderCle($cle);
        }
        ajax::success($compteur);
    }

    // Fenêtre Podcasts. Lecture des listes : droit de lecture sur le lecteur ; lecture d'un épisode et abonnement :
    // droit d'exécution. Le navigateur n'envoie et ne reçoit que des clés : jamais l'adresse d'un flux ou d'un fichier audio.
    if (in_array(init('action'), array('podcastsListe', 'podcastsDetails', 'podcastsFiche', 'podcastsJouer', 'podcastsAbonner'), true)) {
        $eqLogic = eversolo::byId(intval(init('id')));
        $ecriture = in_array(init('action'), array('podcastsJouer', 'podcastsAbonner'), true);
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight($ecriture ? 'x' : 'r')) {
            throw new Exception(__('Lecteur introuvable', __FILE__));
        }
        require_once __DIR__ . '/../class/eversoloApi.class.php';
        if (init('action') == 'podcastsListe') {
            // Émissions de Spreaker (catégories, recherche, historique), au même format que les podcasts
            if ((string) init('service') === 'spreaker') {
                $page = $eqLogic->spreakerListe((string) init('mode'), (string) init('texte'), intval(init('categorie')), intval(init('debut')));
                $page['html'] = eversolo::htmlPodcasts($page['podcasts'], $eqLogic->getId());
                unset($page['podcasts']);
                ajax::success($page);
            }
            // Lots de la liste (comme les radios) : debut et nombre ; suite : d'autres podcasts restent à demander
            $page = $eqLogic->podcastsListe((string) init('mode'), (string) init('texte'), intval(init('debut')), intval(init('nombre', eversolo::PODCASTS_PAGE)), (string) init('moteur', 'standard'));
            ajax::success(array('html' => eversolo::htmlPodcasts($page['podcasts'], $eqLogic->getId()), 'suite' => $page['suite'],
                'debutSuivant' => intval($page['debutSuivant']), 'total' => intval($page['total'])));
        }
        if (init('action') == 'podcastsDetails') {
            $cles = array_values(array_filter(explode(',', (string) init('cles')), function ($c) {
                return eversoloPodcast::cleValide($c);
            }));
            ajax::success($eqLogic->podcastsDetails($cles));
        }
        $cle = (string) init('cle');
        if (!eversoloPodcast::cleValide($cle)) {
            throw new Exception(__('Podcast invalide', __FILE__));
        }
        if (init('action') == 'podcastsFiche') {
            $fiche = $eqLogic->podcastFiche($cle, intval(init('debut')), intval(init('nombre', eversoloPodcast::PAGE_EPISODES)));
            $fiche['html'] = eversolo::htmlEpisodes($fiche['episodes']);
            unset($fiche['episodes']);
            ajax::success($fiche);
        }
        if (init('action') == 'podcastsJouer') {
            $eqLogic->podcastJouer($cle, intval(init('index')));
        } else {
            $eqLogic->podcastAbonner($cle, init('abonne') == 1);
        }
        ajax::success();
    }

    if (!isConnect('admin')) {
        throw new Exception(__('401 - Accès non autorisé', __FILE__));
    }

    // Test de connexion depuis la page équipement : lit l'identité du lecteur
    if (init('action') == 'testerConnexion') {
        require_once __DIR__ . '/../class/eversoloApi.class.php';
        $ip = trim(init('ip'));
        $port = trim(init('port'));
        if ($port === '') {
            $port = eversoloApi::PORT_DEFAUT;
        }
        $api = new eversoloApi($ip, $port);
        $donnees = $api->getModele();
        ajax::success(array(
            'modele' => isset($donnees['model']) ? (string) $donnees['model'] : '',
            'firmware' => isset($donnees['firmware']) ? (string) $donnees['firmware'] : '',
            'mac' => isset($donnees['net_mac']) ? (string) $donnees['net_mac'] : '',
            'allumageDistance' => !empty($donnees['ableRemoteBoot']) ? 1 : 0,
        ));
    }

    // Détection des fonctions du lecteur, comme à sa création : commandes créées ou retirées selon le modèle
    if (init('action') == 'detecterFonctions') {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo') {
            throw new Exception(__('Lecteur introuvable', __FILE__));
        }
        ajax::success($eqLogic->detecterCapacites());
    }

    // Fenêtre « Services affichés sur la tuile » (administrateur) : servicesListes donne les six listes (relire=1 : relues sur le
    // lecteur), servicesAfficher enregistre des choix (choix : JSON « famille:clé » => 0|1) ; rien n'est jamais écrit sur le lecteur
    if (init('action') == 'servicesListes' || init('action') == 'servicesAfficher') {
        if (!isConnect('admin')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo') {
            throw new Exception(__('Lecteur introuvable', __FILE__));
        }
        if (init('action') == 'servicesListes') {
            ajax::success($eqLogic->listesServices(init('relire') == '1'));
        }
        unautorizedInDemo();
        $choix = json_decode((string) init('choix'), true);
        if (!is_array($choix) || count($choix) == 0) {
            throw new Exception(__('Aucun choix reçu', __FILE__));
        }
        $eqLogic->enregistrerServicesAffiches($choix);
        ajax::success();
    }

    // Liste des templates de tuile (livrés et importés)
    if (init('action') == 'listeTemplates') {
        $liste = array();
        foreach (eversoloTemplates::ids() as $id) {
            $t = eversoloTemplates::lire($id);
            if ($t !== null) {
                $liste[] = array('id' => $id, 'nom' => $t['nom'] . ($t['livre'] ? '' : ' - custom'), 'famille' => $t['famille'], 'description' => $t['description'], 'livre' => $t['livre']);
            }
        }
        ajax::success($liste);
    }

    // Import d'un template (ZIP) ; réservé aux administrateurs, tout est contrôlé avant la moindre écriture
    if (init('action') == 'importerTemplate') {
        unautorizedInDemo();
        if (!isConnect('admin')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        if (!isset($_FILES['file']) || !is_uploaded_file($_FILES['file']['tmp_name'])) {
            throw new Exception(__('Aucun fichier reçu', __FILE__));
        }
        // controle=1 : vérification seule (format, contenu, limite), rien n'est écrit ; l'import se fait à l'appel suivant
        $controle = init('controle') == '1';
        $r = eversoloTemplates::importerZip($_FILES['file']['tmp_name'], !$controle);
        if (!$r['ok']) {
            throw new Exception(__('Import refusé, rien n\'a été importé :', __FILE__) . "\n- " . implode("\n- ", $r['erreurs']));
        }
        if (!$controle) {
            eversolo::rafraichirTuiles();
        }
        ajax::success(array('id' => $r['id'], 'nom' => $r['nom'] ?? $r['id']));
    }

    // Suppression d'un template importé (jamais d'un template livré)
    if (init('action') == 'supprimerTemplate') {
        unautorizedInDemo();
        if (!isConnect('admin')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        if (!eversoloTemplates::supprimer((string) init('id'))) {
            throw new Exception(__('Suppression impossible (template livré ou introuvable)', __FILE__));
        }
        eversolo::rafraichirTuiles();
        ajax::success();
    }

    // Boutons « template précédent / suivant » de la tuile : passe l'équipement au template voisin (sens +1 ou -1, en boucle)
    if (init('action') == 'templateVoisin') {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight('w')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        if ($eqLogic->getConfiguration('affichage', 'standard') !== 'template') {
            throw new Exception(__('Cet équipement n\'utilise pas un template de tuile', __FILE__));
        }
        $liste = eversolo::listeNavTemplates();
        if (count($liste) < 2) {
            ajax::success(array('id' => $eqLogic->getConfiguration('template', ''), 'nom' => ''));
        }
        $ids = array_column($liste, 'id');
        $pos = array_search((string) $eqLogic->getConfiguration('template', ''), $ids, true);
        $sens = init('sens') == '-1' ? -1 : 1;
        // Template actuel désactivé (absent de la liste) : suivant = premier de la liste, précédent = dernier
        $pos = ($pos === false) ? ($sens > 0 ? 0 : count($ids) - 1) : (($pos + $sens + count($ids)) % count($ids));
        $eqLogic->setConfiguration('template', $ids[$pos]);
        $eqLogic->save(true);
        ajax::success(array('id' => $ids[$pos], 'nom' => $liste[$pos]['nom'], 'html' => $eqLogic->tuileRedessinee(init('tuile'))));
    }

    // Diagnostic JSON du plugin (administrateur) : sans IP, MAC ni jeton
    if (init('action') == 'diagnostic') {
        if (!isConnect('admin')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        // Téléchargement direct (GET) : le fichier JSON est envoyé avec son nom, sans passer par un lien blob (Safari et l'appli le bloquent)
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="eversolo-diagnostic-' . date('Y-m-d') . '.json"');
        header('X-Content-Type-Options: nosniff');
        echo json_encode(eversolo::diagnostic(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // Cœur de la tuile : met ou retire des favoris le titre en cours (bibliothèque du lecteur : modification autorisée requise ; streaming, liste du plugin)
    if (init('action') == 'basculerFavori') {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight('x')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        ajax::success($eqLogic->basculerFavori(init('valeur') == '1'));
    }

    // Cœur d'une ligne de la fenêtre « Favoris » : retire le titre (exécution ; bibliothèque du lecteur : modification autorisée requise)
    if (init('action') == 'favoriRetirer') {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight('x')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        ajax::success($eqLogic->retirerFavori((string) init('type'), (string) init('titre')));
    }

    // Fenêtre « Favoris » : ajoute une playlist ou un album Apple Music entier à une playlist de l'appareil, par lots (exécution ; modification autorisée requise)
    if (init('action') == 'favoriAjouter') {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight('x')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        ajax::success($eqLogic->ajouterFavoriPlaylist((string) init('genre'), (string) init('ref'), intval(init('playlist')), intval(init('debut'))));
    }

    // Bouton « playlist » de la tuile : liste des playlists de l'appareil (lecture) puis ajout du titre en cours,
    // éventuellement dans une nouvelle playlist (exécution ; modification autorisée requise)
    if (in_array(init('action'), array('playlistsAjout', 'ajouterPlaylist'), true)) {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight(init('action') == 'playlistsAjout' ? 'r' : 'x')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        if (init('action') == 'playlistsAjout') {
            ajax::success($eqLogic->playlistsAjout());
        }
        ajax::success($eqLogic->ajouterPlaylistFenetre(intval(init('playlist')), (string) init('nouveau')));
    }

    // Fenêtre « À suivre » : page suivante (lecture)
    if (init('action') == 'fileSuite') {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight('r')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        ajax::success($eqLogic->fileSuite(intval(init('debut')), intval(init('premier'))));
    }

    // Fenêtre « Playlists » : titres d'une playlist (lecture) et retrait d'un titre (exécution ; modification autorisée requise)
    if (in_array(init('action'), array('playlistTitres', 'playlistRetirer'), true)) {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight(init('action') == 'playlistTitres' ? 'r' : 'x')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        if (init('action') == 'playlistTitres') {
            ajax::success($eqLogic->titresPlaylist(intval(init('playlist'))));
        }
        ajax::success($eqLogic->retirerPlaylist(intval(init('playlist')), intval(init('titre'))));
    }

    // Recopie de l'écran : rallumer l'écran du lecteur (droit d'exécution)
    if (init('action') == 'recopieAllumer') {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight('x')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        $eqLogic->recopieAllumer();
        ajax::success(true);
    }

    // Recopie de l'écran : état de l'autorisation du serveur web (lecture) ajout ou retrait de l'autorisation (administrateur)
    if (init('action') == 'etatCsp' || init('action') == 'autoriserCsp' || init('action') == 'retirerCsp') {
        unautorizedInDemo();
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!isConnect('admin') || !is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo') {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        if (init('action') == 'etatCsp') {
            ajax::success($eqLogic->etatCsp());
        }
        ajax::success(init('action') == 'retirerCsp' ? $eqLogic->retirerCsp() : $eqLogic->autoriserCsp());
    }

    // Petit bouton du fondu de volume de la tuile : active (1) ou suspend (0) le fondu de l'équipement
    if (init('action') == 'basculerFondu') {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight('w')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        $valeur = init('valeur') == '1' ? 1 : 0;
        // Même réglage que le menu « Fondu de volume » de l'équipement (actif ou inactif) ; l'icône reste affichée
        if ($eqLogic->etatFondu() === 'cache') {
            throw new Exception(__('Le fondu est caché : réglez-le dans la page de l\'équipement', __FILE__));
        }
        $eqLogic->setConfiguration('fonduEtat', $valeur == 1 ? 'actif' : 'inactif');
        $eqLogic->setConfiguration('fondu', (string) $valeur);
        $eqLogic->save(true);
        eversolo::signalerChangementEquipements();
        $eqLogic->noterOptions();
        ajax::success(array('actif' => $valeur));
    }

    // Fenêtre du fondu de la tuile : enregistre le choix (fin, début, les deux, ou désactivé) sur l'équipement ; les durées restent dans la page de l'équipement
    if (init('action') == 'fonduChoix') {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight('w')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        $choix = (string) init('valeur');
        if (!in_array($choix, array('fin', 'debut', 'les2', 'off'), true)) {
            throw new Exception(__('Choix de fondu inconnu', __FILE__));
        }
        if ($eqLogic->etatFondu() === 'cache') {
            throw new Exception(__('Le fondu est caché : réglez-le dans la page de l\'équipement', __FILE__));
        }
        $eqLogic->choisirFondu($choix);
        ajax::success(array('choix' => $choix));
    }

    // Style sonore (par sortie) et qualité de streaming (par service) : lecture (droit de voir), écriture (droit d'exécution et modification autorisée)
    if (in_array(init('action'), array('styleSonoreEtat', 'styleSonoreEcrire', 'styleSonoreReinit', 'qualiteEtat', 'qualiteChoix'), true)) {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight('r')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        switch (init('action')) {
            case 'styleSonoreEtat':
                ajax::success($eqLogic->styleSonoreEtat((string) init('sortie')));
                break;
            case 'styleSonoreEcrire':
                ajax::success($eqLogic->styleSonoreEcrire((string) init('sortie'), (string) init('nom'), init('valeur'), intval(init('index', -1))));
                break;
            case 'styleSonoreReinit':
                ajax::success($eqLogic->styleSonoreReinit((string) init('sortie')));
                break;
            case 'qualiteEtat':
                ajax::success($eqLogic->qualiteEtat((string) init('service')));
                break;
            case 'qualiteChoix':
                $eqLogic->qualiteChoix((string) init('service'), (string) init('qualite'));
                ajax::success(true);
                break;
        }
    }

    // Clic sur l'afficheur de la tuile : enregistre l'animation (normale, réduite, lente) choisie
    if (init('action') == 'templateAnimation') {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight('w')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        $valeur = (string) init('valeur');
        if (!in_array($valeur, eversolo::ANIMATIONS, true)) {
            throw new Exception(__('Animation inconnue', __FILE__));
        }
        $eqLogic->setConfiguration('animation', $valeur);
        $eqLogic->save(true);
        ajax::success(array('animation' => $valeur));
    }

    // Point de la tuile entre les flèches : bascule la variante clair / sombre (sans effet si la variante suit le thème Jeedom)
    if (init('action') == 'templateVariante') {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight('w')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        $actuelle = $eqLogic->getConfiguration('variante', 'auto');
        if ($actuelle !== 'clair' && $actuelle !== 'sombre') {
            throw new Exception(__('La variante suit le thème Jeedom : rien à basculer', __FILE__));
        }
        $nouvelle = $actuelle === 'clair' ? 'sombre' : 'clair';
        $eqLogic->setConfiguration('variante', $nouvelle);
        $eqLogic->save(true);
        ajax::success(array('variante' => $nouvelle, 'html' => $eqLogic->tuileRedessinee(init('tuile'))));
    }

    // Éditeur de templates (administrateurs, ordinateur) : données de départ
    if (init('action') == 'editeurDonnees') {
        if (!isConnect('admin')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        $liste = array();
        foreach (eversoloTemplates::ids() as $idTpl) {
            $t = eversoloTemplates::lire($idTpl);
            if ($t !== null) {
                $liste[] = array('id' => $idTpl, 'nom' => $t['nom'], 'livre' => $t['livre'], 'famille' => $t['famille'], 'fond' => $t['sombre']['fond'], 'accent' => $t['sombre']['accent'], 'actif' => eversoloTemplates::estActif($idTpl));
            }
        }
        ajax::success(array('templates' => $liste, 'maxPerso' => eversoloTemplates::MAX_PERSO, 'polices' => eversoloTemplates::famillesDisponibles(), 'cadres' => eversoloTemplates::CADRES, 'afficheurs' => eversoloTemplates::AFFICHEURS, 'afficheursDefauts' => eversoloTemplates::afficheursDefauts(), 'cssPolices' => (function () {
            // @font-face de toutes les polices proposées : l'aperçu de l'éditeur les affiche pour de vrai
            $css = '';
            foreach (eversoloTemplates::famillesDisponibles() as $fam) {
                $css .= eversoloTemplates::cssPolices(array('id' => 'x', 'livre' => true, 'polices' => array('titre' => array('famille' => $fam))));
            }
            return $css;
        })()));
    }

    // Coche verte / croix rouge d'une carte de l'éditeur : propose ou retire le template (liste de l'équipement, flèches de la tuile)
    // Fiche technique de la piste en cours (bouton à droite des caractéristiques), lue en direct sur le lecteur
    if (init('action') == 'ficheTechnique') {
        $eqLogic = eversolo::byId(intval(init('id')));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo' || !$eqLogic->hasRight('r')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        $etat = $eqLogic->getApi()->getEtat();
        ajax::success(eversoloApi::ficheTechnique(is_array($etat) ? $etat : array()));
    }

    // Bouton SCAN de la page du plugin (lecture seule sur le réseau), puis création d'un équipement trouvé
    if (init('action') == 'scanReseau') {
        if (!isConnect('admin')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        @set_time_limit(60);
        ajax::success(eversolo::scannerReseau());
    }

    if (init('action') == 'scanCreer') {
        if (!isConnect('admin')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        ajax::success(array('id' => eversolo::creerDepuisScan(init('ip'))));
    }

    if (init('action') == 'activerTemplate') {
        if (!isConnect('admin')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        $idTpl = (string) init('id');
        if (!in_array($idTpl, eversoloTemplates::ids(), true)) {
            throw new Exception(__('Template introuvable', __FILE__));
        }
        $actif = init('actif') == '1';
        eversoloTemplates::definirActif($idTpl, $actif);
        eversolo::rafraichirTuiles();
        ajax::success(array('id' => $idTpl, 'actif' => $actif));
    }

    // Contenu d'un template (pour le dupliquer ou le modifier)
    if (init('action') == 'lireTemplate') {
        if (!isConnect('admin')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        $t = eversoloTemplates::lire((string) init('id'));
        if ($t === null) {
            throw new Exception(__('Template introuvable ou invalide', __FILE__));
        }
        ajax::success($t);
    }

    // Contrôle seul (controle=1) ou enregistrement d'un template créé dans l'éditeur ; mode creer ou modifier
    if (init('action') == 'enregistrerTemplate') {
        unautorizedInDemo();
        if (!isConnect('admin')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        $t = json_decode((string) init('template'), true);
        if (!is_array($t)) {
            throw new Exception(__('Template illisible', __FILE__));
        }
        $mode = init('mode') == 'modifier' ? 'modifier' : 'creer';
        $r = eversoloTemplates::enregistrer($t, $mode, init('controle') != '1');
        if (init('controle') != '1') {
            eversolo::rafraichirTuiles();
        }
        ajax::success($r);
    }

    // Téléchargement d'un template créé ou importé (zip réimportable, ou json)
    if (init('action') == 'exporterTemplate') {
        if (!isConnect('admin')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        $idTpl = (string) init('id');
        if (init('format') == 'json') {
            $t = eversoloTemplates::lire($idTpl);
            if ($t === null) {
                throw new Exception(__('Template introuvable', __FILE__));
            }
            unset($t['livre']);
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $idTpl . '.json"');
            echo json_encode($t, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        $zip = eversoloTemplates::exporterZip($idTpl);
        if ($zip === null) {
            throw new Exception(__('Export impossible (template livré ou introuvable)', __FILE__));
        }
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $idTpl . '.zip"');
        header('Content-Length: ' . filesize($zip));
        readfile($zip);
        @unlink($zip);
        exit;
    }

    // Fichiers du plugin devenus inutiles : ce qu'il y en a, leur effacement (parties : catégories choisies), ou tout ce que le plugin a écrit avant de le supprimer
    if (in_array(init('action'), array('nettoyageListe', 'nettoyageEffacer', 'nettoyageZip', 'nettoyageTout'), true)) {
        if (!isConnect('admin')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        $bilan = null;
        if (init('action') == 'nettoyageZip') {
            // Toutes les sauvegardes en un fichier, proposées avant « Tout effacer »
            $fichier = eversoloSauvegarde::zipper();
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="sauvegardes-eversolo-' . date('Ymd-Hi') . '.zip"');
            header('Content-Length: ' . filesize($fichier));
            header('X-Content-Type-Options: nosniff');
            readfile($fichier);
            unlink($fichier);
            exit;
        }
        if (init('action') == 'nettoyageTout') {
            unautorizedInDemo();
            ajax::success(eversoloSauvegarde::toutEffacer());
        }
        if (init('action') == 'nettoyageEffacer') {
            unautorizedInDemo();
            $bilan = eversoloSauvegarde::nettoyerFichiers(array_filter(explode(',', (string) init('parties'))));
        }
        ajax::success(array('bilan' => $bilan, 'liste' => eversoloSauvegarde::aNettoyer(), 'sauvegardes' => eversoloSauvegarde::bilan()));
    }

    // Sauvegardes du plugin, gardées sur Jeedom (data/eversolo) : réservées aux administrateurs
    if (in_array(init('action'), array('sauvegardeListe', 'sauvegardeCreer', 'sauvegardeImporter', 'sauvegardeContenu', 'sauvegardeLecteur', 'sauvegardeRestaurer', 'sauvegardeSupprimer', 'sauvegardeTelecharger'), true)) {
        if (!isConnect('admin')) {
            throw new Exception(__('401 - Accès non autorisé', __FILE__));
        }
        $nom = (string) init('nom');
        if (init('action') == 'sauvegardeTelecharger') {
            $fichier = eversoloSauvegarde::chemin($nom);
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $nom . '"');
            header('Content-Length: ' . filesize($fichier));
            header('X-Content-Type-Options: nosniff');
            readfile($fichier);
            exit;
        }
        if (!in_array(init('action'), array('sauvegardeListe', 'sauvegardeContenu', 'sauvegardeLecteur'), true)) {
            unautorizedInDemo();
        }
        if (init('action') == 'sauvegardeCreer') {
            $nom = eversoloSauvegarde::creer();
        } elseif (init('action') == 'sauvegardeImporter') {
            if (!isset($_FILES['file']) || !is_uploaded_file($_FILES['file']['tmp_name'])) {
                throw new Exception(__('Aucun fichier reçu : il est peut-être trop gros pour ce Jeedom.', __FILE__));
            }
            $nom = eversoloSauvegarde::importer($_FILES['file']['tmp_name']);
        } elseif (init('action') == 'sauvegardeSupprimer') {
            eversoloSauvegarde::supprimer($nom);
        }
        if (in_array(init('action'), array('sauvegardeContenu', 'sauvegardeLecteur', 'sauvegardeRestaurer'), true)) {
            // L'équipement de la page, à qui les réglages sont remis
            $eqLogic = eversolo::byId(intval(init('id')));
            if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'eversolo') {
                throw new Exception(__('Enregistrez d\'abord l\'équipement', __FILE__));
            }
            $sauvegarde = eversoloSauvegarde::lire(eversoloSauvegarde::chemin($nom));
            if (init('action') == 'sauvegardeContenu') {
                ajax::success(eversoloSauvegarde::contenu($sauvegarde, $eqLogic, init('rang') === '' ? null : intval(init('rang'))));
            }
            if (init('action') == 'sauvegardeLecteur') {
                ajax::success(eversoloSauvegarde::lecteurA($sauvegarde, $eqLogic, intval(init('rang')), (string) init('ip')));
            }
            ajax::success(eversoloSauvegarde::restaurer($sauvegarde, $eqLogic, intval(init('rang')), array_filter(explode(',', (string) init('parties'))), (string) init('ip'), init('forcer') === '1'));
        }
        ajax::success(array('nom' => $nom, 'liste' => eversoloSauvegarde::listeDetaillee()));
    }

    throw new Exception(__('Aucune méthode correspondante à', __FILE__) . ' : ' . init('action'));
    /*     * *********Catch exeption*************** */
}
catch (Exception $e) {
    // Message seul : displayException l'entoure de balises, que les fenêtres du plugin affichaient telles quelles
    ajax::error($e->getMessage(), $e->getCode());
}
catch (Error $e) {
    // Erreur de programme : une réponse lisible au lieu d'une page vide, et le détail dans le journal du plugin
    log::add('eversolo', 'error', get_class($e) . ' : ' . $e->getMessage() . ' (' . basename($e->getFile()) . ', ' . __('ligne', __FILE__) . ' ' . $e->getLine() . ')');
    ajax::error(__('Erreur du plugin : le détail est dans son journal (Analyse, Logs, eversolo).', __FILE__));
}
