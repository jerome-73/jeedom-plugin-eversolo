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

/* Fenêtre « Sauvegardes du plugin » de la page de l'équipement, au design des autres fenêtres de cette page.
 * Vue 1 : sauvegardes gardées sur Jeedom (télécharger, restaurer, supprimer). Vue 2 : ce que l'on remet. Vue 3 : compte rendu. */
;(function () {
  var AJAX = 'plugins/eversolo/core/ajax/eversolo.ajax.php'
  var F = null // fenêtre ouverte : id de l'équipement, bouton d'origine, nom de la sauvegarde neuve, travail en cours, page à recharger

  function idEquipement() { return String($('.eqLogicAttr[data-l1key=id]').val() || '') }

  // Appel du plugin (action, données ou FormData, suite en cas de réussite) ; un seul à la fois, l'erreur s'affiche dans la fenêtre
  function appel(action, donnees, suite) {
    var f = F, fichier = donnees instanceof FormData
    if (!f || f.travail) return
    f.travail = true
    $('#evs-ed button').prop('disabled', true)
    if (fichier) donnees.append('action', action); else donnees = $.extend({ action: action }, donnees)
    var fin = function (r, echec) {
      f.travail = false
      if (F !== f) return
      $('#evs-ed button').prop('disabled', false)
      if (r && r.state == 'ok') suite(r.result)
      else message(echec || String((r && r.result) || 'Jeedom ne répond pas. Réessayez.'), true)
    }
    $.ajax($.extend({ url: AJAX, type: 'POST', data: donnees, dataType: 'json', global: false, success: function (r) { fin(r) },
      error: function (x) { fin(null, x.status == 413 ? 'Fichier trop gros pour ce Jeedom.' : (x.status >= 400 ? 'Jeedom a renvoyé une erreur (' + x.status + '). Voir le menu Analyse, Logs, « http.error ».' : '')) } }, fichier ? { processData: false, contentType: false } : {}))
  }

  // Styles propres à cette fenêtre ; cadre, bandeau jaune et croix sont ceux de l'éditeur de templates
  function css() {
    return '#evs-ed.evs-sg{overscroll-behavior:contain;--evs-accent:#1f2937;--evs-accent-doux:rgba(31,41,55,.09);--evs-fond:#fff;--evs-encre:#1f2937;--evs-doux:#6b7280;--evs-ligne:#9ca3af;--b-champ:8px}' +
      '#evs-ed.evs-sg .evs-ed-fen{max-width:720px;outline:none;box-sizing:border-box}#evs-ed.evs-sg h2{color:#1f2937;font-weight:700}#evs-ed.evs-sg .evs-ed-aide{color:#1f2937}' +
      '#evs-ed .evs-sg-ligne{display:flex;align-items:center;gap:8px;margin:0 0 8px;padding:8px 10px;border:1px solid #e5e7eb;border-radius:12px;background:#fafafa;color:#1f2937}#evs-ed .evs-sg-ligne.neuve{border-color:#16a34a}' +
      '#evs-ed .evs-sg-nom{flex:1;min-width:0;font-weight:600;overflow-wrap:anywhere}#evs-ed .evs-sg-nom small,#evs-ed .evs-sg-part small{display:block;font-weight:400;font-size:12px;line-height:1.4;color:#6b7280}' +
      '#evs-ed .evs-sg-lecteur{margin:0 0 8px;padding:10px 12px;border:1px solid #e5e7eb;border-radius:12px;background:#fafafa}#evs-ed .evs-sg-lecteur .evs-sg-qui{margin:0}#evs-ed .evs-sg-adresse{display:flex;gap:8px}#evs-ed.evs-sg .evs-sg-adresse input{box-sizing:border-box;flex:1;min-width:0;height:34px;background:#fff;color:#1f2937;margin:0;padding:5px 10px;border:1px solid #9ca3af;border-radius:8px;font:inherit}' +
      '#evs-ed .evs-sg-etat{margin:6px 0 0;font-size:13px;line-height:1.4;color:#a34a00}#evs-ed .evs-sg-etat.bon{color:#15803d}#evs-ed .evs-sg-etat:empty{display:none}#evs-ed .evs-sg-trouves{display:flex;flex-wrap:wrap;gap:8px}#evs-ed .evs-sg-trouves:not(:empty){margin-top:8px}#evs-ed .evs-sg-autre[hidden]{display:none}#evs-ed .evs-sg-part.evs-sg-autre{padding:8px 0 0;border:0}#evs-ed .evs-sg-nom small.evs-sg-eq{font-size:13px;color:#1f2937}' +
      '#evs-ed.evs-sg button.evs-sg-b{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:34px;margin:0;padding:5px 14px;border:1px solid #9ca3af!important;border-radius:99px!important;box-shadow:none!important;background:#fff;color:#1f2937;font:inherit;font-size:13px;line-height:1.2;cursor:pointer}' +
      '#evs-ed.evs-sg button.evs-sg-b:hover:not(:disabled),#evs-ed.evs-sg button.evs-sg-b:focus-visible{background:rgba(31,41,55,.09);outline:none}#evs-ed.evs-sg button.evs-sg-b:disabled{opacity:.5;cursor:progress}#evs-ed.evs-sg button.evs-sg-b.fort{border-color:#1f2937!important;font-weight:600}#evs-ed.evs-sg button.evs-sg-b.danger{border:2px solid #dc2626!important;font-weight:600}#evs-ed.evs-sg button.evs-sg-b.danger:disabled{border-color:#9ca3af!important;cursor:not-allowed}#evs-ed.evs-sg-devant{z-index:10500}#evs-ed .evs-sg-tout{display:flex;flex-wrap:wrap;align-items:center;gap:10px 16px;margin-top:16px;padding-top:14px;border-top:1px solid #d1d5db;color:#1f2937}#evs-ed .evs-sg-tout div{flex:1 1 260px;min-width:0}#evs-ed .evs-sg-tout small{display:block;font-size:12px;line-height:1.4;color:#6b7280}@media (max-width:600px){#evs-ed .evs-sg-tout button{flex:1 1 100%}}@media (max-width:600px){#evs-ed .evs-sg-zip button{width:100%}}#evs-ed .evs-sg-fait,#evs-ed .evs-sg-apache p{margin:0 0 8px;color:#1f2937}#evs-ed .evs-sg-apache code{display:block;padding:8px 10px;border-radius:8px;background:#1f2937;color:#f8fafc;font-size:12px;line-height:1.5;white-space:pre-wrap;overflow-wrap:anywhere;user-select:all;-webkit-user-select:all}' +
      '#evs-ed.evs-sg button.evs-sg-b.rond{width:34px;min-width:34px;height:34px;padding:0;flex:none}#evs-ed .evs-sg-barre{display:flex;flex-wrap:wrap;gap:8px;margin-top:14px}#evs-ed.evs-sg .evs-sg-barre button.droite{margin-left:auto}' +
      '#evs-ed .evs-sg-part{display:flex;align-items:flex-start;gap:10px;margin:0;padding:8px 4px;border-top:1px solid #f0f1f3;font-weight:600;color:#1f2937;cursor:pointer}#evs-ed .evs-sg-part:first-child{border-top:0}#evs-ed .evs-sg-part.vide{opacity:.5;cursor:default}' +
      '#evs-ed .evs-sg-part input{flex:none;width:18px;height:18px;margin:1px 0 0;accent-color:#1f2937}#evs-ed .evs-sg-qui{display:grid;grid-template-columns:230px minmax(0,1fr);align-items:center;gap:4px 12px;margin:0 0 10px;color:#1f2937}#evs-ed .evs-sg-qui label{margin:0;font-weight:400}#evs-ed .evs-sg-qui select{width:100%;margin:0}' +
      '#evs-ed .evs-sg-rendu{list-style:none;margin:0;padding:0;color:#1f2937}#evs-ed .evs-sg-rendu li{display:flex;gap:9px;padding:5px 0}#evs-ed .evs-sg-rendu i{flex:none;width:16px;margin-top:3px;color:#15803d}#evs-ed .evs-sg-rendu .evs-sg-info i{color:#c2620a}#evs-ed .evs-sg-rendu .evs-sg-erreur i{color:#b91c1c}' +
      '#evs-ed .evs-sg-mot{min-height:20px;margin:10px 0 0;font-size:13px;line-height:20px;color:#15803d}#evs-ed .evs-sg-mot.ko{color:#b91c1c}#evs-ed .evs-sg-mot:empty,#evs-ed.evs-sg #evs-sg-fichier{display:none!important}' +
      '@media (max-width:600px){#evs-ed.evs-sg{padding:8px}#evs-ed.evs-sg .evs-ed-fen,#evs-ed.evs-sg .evs-ed-pan{padding:12px}#evs-ed .evs-sg-qui{grid-template-columns:minmax(0,1fr)}#evs-ed .evs-sg-barre button{flex:1 1 100%}#evs-ed.evs-sg .evs-sg-barre button.droite{margin-left:0}}'
  }

  // Bouton du plugin (icône, texte, classes) ; « rond » : icône seule, le texte est lu et montré au survol
  function bouton(icone, texte, classes, clic) {
    var rond = classes.indexOf('rond') >= 0
    return $('<button type="button">').addClass('evs-sg-b ' + classes).attr(rond ? { title: texte, 'aria-label': texte } : {}).append($('<i aria-hidden="true">').addClass(icone), rond ? '' : $('<span>').text(texte)).on('click', clic)
  }
  // Message sous la liste (ko : erreur, en rouge)
  function message(texte, ko) { $('#evs-ed .evs-sg-mot').text(texte).toggleClass('ko', !!ko) }
  // Vide le cadre et y pose une vue (bandeau, éléments)
  function vue(aide, elements) {
    $('#evs-ed .evs-ed-pan').empty().append($('<p class="evs-ed-aide">').text(aide), elements, '<p class="evs-sg-mot" role="status"></p>')
    if (window.eversoloMenus) window.eversoloMenus(document.getElementById('evs-ed'))
    $('#evs-ed .evs-ed-fen').trigger('focus')
  }

  /* Vue 1 : sauvegardes gardées sur Jeedom (d : nom de la sauvegarde neuve, liste) */
  function dessinerListe(d) {
    var lignes = d.liste.map(function (s) {
      return $('<div class="evs-sg-ligne">').toggleClass('neuve', s.nom === F.neuve).attr('data-nom', s.nom).append(
        $('<span class="evs-sg-nom">').text(s.le).append(s.equipements ? $('<small class="evs-sg-eq">').text(s.equipements) : '', $('<small>').text([s.taille, s.motif].filter(Boolean).join(' · '))),
        bouton('fas fa-download', 'Télécharger', 'rond', function () { window.location.href = AJAX + '?action=sauvegardeTelecharger&nom=' + encodeURIComponent(s.nom) }),
        bouton('fas fa-history', 'Restaurer', 'rond', function () { ouvrirContenu(s.nom) }),
        bouton('fas fa-trash', 'Supprimer', 'rond', function () { supprimer(s) }))
    })
    vue('Les sauvegardes restent 3 mois sur Jeedom\u00a0; la plus récente est toujours gardée. Téléchargez-en une pour la mettre à l\'abri. Elle contient l\'adresse de votre lecteur et vos favoris\u00a0: ne la partagez pas.', [
      $('<div class="evs-sg-liste">').append(lignes.length ? lignes : '<p class="evs-ed-vide">Aucune sauvegarde pour l\'instant.</p>'),
      $('<div class="evs-sg-barre">').append(
        bouton('fas fa-plus', 'Créer une sauvegarde', 'fort', creer),
        bouton('fas fa-upload', 'Prendre un fichier de l\'ordinateur', '', function () { $('#evs-sg-fichier').val('').trigger('click') }))])
  }
  function creer() {
    var modifiee = !!(window.modifyWithoutSave || (typeof jeeFrontEnd !== 'undefined' && jeeFrontEnd.modifyWithoutSave))
    appel('sauvegardeCreer', {}, function (d) {
      F.neuve = d.nom
      dessinerListe(d)
      message('Sauvegarde faite.' + (modifiee ? ' Les changements de cette page qui ne sont pas encore enregistrés n\'y sont pas.' : ''))
    })
  }
  function importer(fichier) {
    var d = new FormData()
    d.append('file', fichier)
    appel('sauvegardeImporter', d, function (r) { F.neuve = r.nom; ouvrirContenu(r.nom) })
  }
  function supprimer(s) {
    window.eversoloDemander({ titre: 'Supprimer la sauvegarde', texte: 'La sauvegarde du ' + s.le + ' sera effacée de Jeedom.', ok: 'Supprimer', icone: 'fas fa-trash', danger: true }).then(function (oui) {
      if (oui && F) appel('sauvegardeSupprimer', { nom: s.nom }, function (d) { dessinerListe(d); message('Sauvegarde supprimée.') })
    })
  }

  /* Vue 2 : choix de ce que l'on remet (nom de la sauvegarde ; rang : équipement choisi dans la sauvegarde, vide au départ) */
  function ouvrirContenu(nom, rang) { appel('sauvegardeContenu', { nom: nom, id: F.id, rang: rang === undefined ? '' : rang }, function (d) { dessinerContenu(nom, d) }) }
  function dessinerContenu(nom, d) {
    var parties = d.parties.map(function (p) {
      return $('<label class="evs-sg-part">').toggleClass('vide', !p.possible).append($('<input type="checkbox">').val(p.cle).prop({ checked: p.possible, disabled: !p.possible }), $('<span>').text(p.nom).append($('<small>').text(p.detail)))
    })
    var qui = ''
    if (d.lecteurs.length > 1) {
      var champ = $('<select id="evs-sg-lecteur">')
      d.lecteurs.forEach(function (n, i) { champ[0].add(new Option(n, i)) })
      champ.val(String(d.rang)).on('change', function () { ouvrirContenu(nom, this.value) })
      qui = $('<div class="evs-sg-qui">').append('<label for="evs-sg-lecteur">Équipement à reprendre</label>', $('<span class="evs-ls">').append(champ))
    }
    // Lecteur qui recevra les réglages : son adresse peut être changée (lecteur remplacé après une panne), et il est essayé aussitôt
    var ip = $('<input type="text" id="evs-sg-ip" autocomplete="off" spellcheck="false" placeholder="192.168.1.50">').val(d.ip).on('change', function () { essayer(nom, d.rang) })
    var lecteur = $('<div class="evs-sg-lecteur">').append(
      $('<div class="evs-sg-qui">').append('<label for="evs-sg-ip">Adresse IP du lecteur</label>', $('<span class="evs-sg-adresse">').append(ip, bouton('fas fa-search', 'Chercher', '', function () { chercher(nom, d.rang) }))),
      '<p class="evs-sg-etat" role="status"></p><div class="evs-sg-trouves"></div>',
      $('<label class="evs-sg-part evs-sg-autre" hidden>').append('<input type="checkbox" id="evs-sg-forcer">', $('<span>').text('Forcer sur ce nouveau lecteur').append($('<small>').text('À cocher si ce lecteur remplace l\'ancien, après une panne par exemple.'))))
    var remettre = bouton('fas fa-history', 'Restaurer', 'fort droite', function () {
      var forcer = !$('#evs-ed .evs-sg-autre').prop('hidden') && $('#evs-sg-forcer').prop('checked')
      if (!$('#evs-ed .evs-sg-autre').prop('hidden') && !forcer) { message('Ce lecteur n\'est pas celui de la sauvegarde\u00a0: cochez «\u00a0Forcer sur ce nouveau lecteur\u00a0».', true); return }
      var choix = $('#evs-ed .evs-sg-parts input:checked').map(function () { return this.value }).get()
      if (!choix.length) { message('Choisissez au moins une partie à remettre.', true); return }
      message('Restauration en cours…')
      appel('sauvegardeRestaurer', { nom: nom, id: F.id, rang: d.rang, parties: choix.join(','), ip: $.trim(ip.val()), forcer: forcer ? 1 : 0 }, dessinerRendu)
    })
    vue('Sauvegarde du ' + d.date + (d.plugin ? ', version ' + d.plugin + ' du plugin' : '') + '. Choisissez ce que vous remettez sur cet équipement. L\'état actuel est d\'abord sauvegardé, pour pouvoir y revenir.', [
      qui, lecteur,
      $('<div class="evs-sg-parts">').append(parties),
      $('<div class="evs-sg-barre">').append(bouton('fas fa-arrow-left', 'Retour', '', function () { appel('sauvegardeListe', {}, dessinerListe) }), remettre)])
    if (d.ip) essayer(nom, d.rang)
  }
  // Demande à Jeedom quel lecteur répond à l'adresse saisie, et si c'est celui de la sauvegarde
  function essayer(nom, rang) {
    var ip = $.trim($('#evs-sg-ip').val()), etat = $('#evs-ed .evs-sg-etat')
    $('#evs-ed .evs-sg-trouves').empty(); $('#evs-ed .evs-sg-autre').prop('hidden', true); $('#evs-sg-forcer').prop('checked', false); message('')
    if (!ip) { etat.removeClass('bon').text('Sans adresse, seuls les réglages sont remis.'); return }
    etat.removeClass('bon').text('Essai de cette adresse…')
    appel('sauvegardeLecteur', { nom: nom, id: F.id, rang: rang, ip: ip }, function (r) {
      var textes = { meme: r.modele + ' trouvé\u00a0: c\'est le lecteur de la sauvegarde.', autre: r.modele + ' trouvé, mais ce n\'est pas le lecteur de la sauvegarde.',
        absent: 'Aucun lecteur ne répond ici. S\'il est éteint, vous pouvez continuer. S\'il a été remplacé, saisissez la nouvelle adresse ou cliquez sur «\u00a0Chercher\u00a0».', pris: 'Adresse déjà utilisée par ' + r.nom + '\u00a0: elle ne sera pas remise.' }
      etat.toggleClass('bon', r.etat === 'meme').text(textes[r.etat] || '')
      $('#evs-ed .evs-sg-autre').prop('hidden', r.etat !== 'autre')
    })
  }
  // Cherche les lecteurs du réseau (comme le bouton SCAN) et propose ceux qui n'ont pas encore d'équipement
  function chercher(nom, rang) {
    var etat = $('#evs-ed .evs-sg-etat').removeClass('bon').text('Recherche sur le réseau, quelques secondes…'), zone = $('#evs-ed .evs-sg-trouves').empty()
    appel('scanReseau', {}, function (liste) {
      var libres = liste.filter(function (l) { return !l.deja })
      etat.text(libres.length ? 'Touchez le lecteur à utiliser\u00a0:' : 'Aucun lecteur sans équipement trouvé. S\'il est allumé mais sur un autre sous-réseau que Jeedom, saisissez son adresse ci-dessus.')
      zone.append(libres.map(function (l) { return bouton('fas fa-music', l.modele + ' (' + l.ip + ')', '', function () { $('#evs-sg-ip').val(l.ip); essayer(nom, rang) }) }))
    })
  }

  /* Vue 3 : compte rendu (lignes : genre, texte ; classes evs-sg-*, car Jeedom colore « info » et « ok ») ; la page est ensuite rechargée pour montrer les valeurs remises */
  function dessinerRendu(lignes) {
    F.recharger = true
    var icones = { ok: 'fas fa-check', info: 'fas fa-info-circle', erreur: 'fas fa-times' }
    vue('Restauration terminée. La page de l\'équipement se recharge à la fermeture de cette fenêtre.', [
      $('<p class="evs-ed-aide">').text('Dans la page, choisissez de nouveau l\'objet parent et les cases «\u00a0Activer\u00a0» et «\u00a0Visible\u00a0», puis sauvegardez\u00a0: ils ne sont pas dans la sauvegarde.'),
      $('<ul class="evs-sg-rendu">').append(lignes.map(function (l) { return $('<li>').addClass('evs-sg-' + l.genre).append($('<i aria-hidden="true">').addClass(icones[l.genre]), $('<span>').text(l.texte)) })),
      $('<div class="evs-sg-barre">').append(bouton('fas fa-check', 'Fermer', 'fort droite', fermer))])
  }

  /* Nettoyage (page de configuration du plugin) : fichiers inutiles par catégorie (d : liste, bilan du dernier effacement ou null) */
  var INUTILES = {
    anciennes: ['Sauvegardes automatiques anciennes', 'Les 3 plus récentes de chaque équipement sont gardées.'],
    favoris: ['Favoris d\'équipements supprimés', 'Équipements qui n\'existent plus dans Jeedom.'],
    restes: ['Restes d\'écritures interrompues', 'Fichiers incomplets, inutilisables.'],
    supprimes: ['Sauvegardes d\'équipements supprimés', 'C\'est peut-être la seule copie de leurs réglages.']
  }
  function fichiers(n) { return n + (n > 1 ? ' fichiers' : ' fichier') }
  function dessinerNettoyage(d) {
    var lignes = d.liste.map(function (x) {
      return $('<label class="evs-sg-part">').toggleClass('vide', !x.nombre).append(
        $('<input type="checkbox">').val(x.cle).prop({ checked: x.nombre > 0 && x.cle !== 'supprimes', disabled: !x.nombre }).on('change', compter),
        $('<span>').text(INUTILES[x.cle][0]).append($('<small>').text(x.nombre ? fichiers(x.nombre) + ', ' + x.taille + (x.noms ? '\u00a0: ' + x.noms : '') + '. ' + INUTILES[x.cle][1] : 'Aucun fichier')))
    })
    var effacer = bouton('fas fa-broom', '', 'danger droite', function () {
      var c = choisis()
      window.eversoloDemander({ titre: 'Effacer ces fichiers', texte: fichiers(c.nombre) + (c.nombre > 1 ? ' seront effacés' : ' sera effacé') + ' de Jeedom, sans retour possible.', ok: 'Effacer', icone: 'fas fa-broom', danger: true }).then(function (oui) {
        if (oui && F) appel('nettoyageEffacer', { parties: c.cles.join(',') }, dessinerNettoyage)
      })
    })
    // Catégories cochées ; @return objet cles, nombre, octets
    function choisis() {
      var cles = $('#evs-ed .evs-sg-parts input:checked').map(function () { return this.value }).get(), c = { cles: cles, nombre: 0, octets: 0 }
      d.liste.forEach(function (x) { if (cles.indexOf(x.cle) >= 0) { c.nombre += x.nombre; c.octets += x.octets } })
      return c
    }
    // Le bouton dit ce qu'il va effacer
    function compter() {
      var c = choisis(), taille = c.octets < 1048576 ? Math.max(1, Math.round(c.octets / 1024)) + ' Ko' : String(Math.round(c.octets / 104857.6) / 10).replace('.', ',') + ' Mo'
      effacer.prop('disabled', !c.nombre).find('span').text(c.nombre ? 'Effacer ' + fichiers(c.nombre) + ' (' + taille + ')' : 'Rien à effacer')
    }
    vue('Rien n\'est effacé avant votre confirmation. Vos sauvegardes faites à la main ne sont jamais dans cette liste.', [
      $('<div class="evs-sg-parts">').append(lignes), $('<div class="evs-sg-barre">').append(bouton('fas fa-times', 'Fermer', '', fermer), effacer),
      $('<div class="evs-sg-tout">').append($('<div>').append($('<b>').text('Vous allez supprimer le plugin\u00a0?'), $('<small>').text('Effacez d\'abord tout ce qu\'il a écrit dans Jeedom, pour ne rien laisser.')),
        bouton('fas fa-trash', 'Tout effacer', 'danger', function () { preparerTout(d) }))])
    compter()
    if (d.bilan) message(fichiers(d.bilan.effaces) + (d.bilan.effaces > 1 ? ' effacés.' : ' effacé.') + (d.bilan.refuses ? ' ' + fichiers(d.bilan.refuses) + ' n\'ont pas pu l\'être\u00a0: Jeedom n\'a pas les droits sur le dossier data/eversolo.' : ''), d.bilan.refuses > 0)
  }

  // Avant « Tout effacer » : avertissement, et téléchargement de toutes les sauvegardes en un ZIP ; d : réponse de nettoyageListe
  function preparerTout(d) {
    var n = d.sauvegardes.nombre
    vue(n ? 'Attention\u00a0: ' + (n > 1 ? 'vos ' + n + ' sauvegardes seront supprimées aussi, même celles faites à la main. Téléchargez\u2011les' : 'votre sauvegarde sera supprimée aussi. Téléchargez\u2011la') + ' d\'abord si vous voulez réinstaller le plugin un jour.' :
      'Il n\'y a aucune sauvegarde dans Jeedom\u00a0: vos réglages et vos favoris seront perdus. Pour les garder, faites-en une dans la page de l\'équipement, «\u00a0Gérer les sauvegardes\u00a0».', [
      n ? $('<div class="evs-sg-zip">').append(bouton('fas fa-download', 'Télécharger ' + (n > 1 ? 'les ' + n + ' sauvegardes' : 'la sauvegarde') + ' (' + d.sauvegardes.taille + ')', 'fort', function () {
        window.location.href = AJAX + '?action=nettoyageZip'
        message('Vérifiez que le fichier est bien arrivé sur votre appareil avant de tout effacer.')
      })) : '',
      $('<div class="evs-sg-barre">').append(bouton('fas fa-arrow-left', 'Retour', '', function () { appel('nettoyageListe', {}, dessinerNettoyage) }), bouton('fas fa-trash', 'Tout effacer', 'danger droite', toutEffacer))])
  }
  // « Tout effacer » : mot à taper, car les sauvegardes faites à la main partent aussi ; puis ce qui reste à faire
  function toutEffacer() {
    window.eversoloDemander({ titre: 'Tout effacer', texte: 'Favoris, templates personnels, paroles et toutes vos sauvegardes, même celles faites à la main, seront effacés de Jeedom. Rien ne pourra être récupéré.',
      note: 'Pour confirmer, tapez EFFACER.', saisie: '', attendu: 'EFFACER', max: 10, ok: 'Tout effacer', icone: 'fas fa-trash', danger: true }).then(function (oui) {
      if (oui && F) appel('nettoyageTout', {}, dessinerTout)
    })
  }
  function dessinerTout(r) {
    vue('Supprimez maintenant le plugin dans la page Plugins de Jeedom. Si vous le gardez, il réécrira ses fichiers au fur et à mesure.', [
      $('<p class="evs-sg-fait">').text(fichiers(r.effaces) + (r.effaces > 1 ? ' effacés' : ' effacé') + ', et le démon est arrêté.' + (r.apacheRetire ? ' L\'autorisation de la recopie d\'écran est retirée du serveur web.' : '')),
      r.apache ? $('<div class="evs-sg-apache">').append($('<p>').text('Jeedom n\'a pas pu retirer du serveur web l\'autorisation de la recopie d\'écran. Pour la retirer, copiez cette ligne dans un terminal de Jeedom\u00a0:'), $('<code>').text(r.apache)) : '',
      $('<div class="evs-sg-barre">').append(bouton('fas fa-check', 'Fermer', 'fort droite', fermer))])
    if (r.refuses) message(fichiers(r.refuses) + ' n\'ont pas pu être effacés\u00a0: Jeedom n\'a pas les droits sur le dossier data/eversolo.', true)
  }

  // Ouvre la fenêtre sur la liste des sauvegardes (origine : bouton de la page)
  function ouvrir(origine) {
    var id = idEquipement()
    if (!id) { $.fn.showAlert({ message: 'Enregistrez d\'abord l\'équipement.', level: 'warning' }); return }
    cadre(origine, id, 'Sauvegardes du plugin')
    $('#evs-ed .evs-ed-fen').append('<input type="file" id="evs-sg-fichier" accept=".json,application/json" hidden>')
    $('#evs-sg-fichier').on('change', function () { if (this.files[0]) importer(this.files[0]) })
    appel('sauvegardeListe', {}, dessinerListe)
  }
  // Ouvre la fenêtre de nettoyage (origine : bouton de la configuration du plugin)
  function ouvrirNettoyage(origine) {
    cadre(origine, '', 'Nettoyer les fichiers du plugin')
    $('#evs-ed').addClass('evs-sg-devant')
    appel('nettoyageListe', {}, dessinerNettoyage)
  }
  // Pose une fenêtre vide (bouton d'origine, id de l'équipement ou vide, titre)
  function cadre(origine, id, titre) {
    F = { id: id, origine: origine, neuve: '', travail: false, recharger: false }
    $('#evs-ed, #evs-ed-style').remove()
    $('head').append('<style id="evs-ed-style">' + evsFenetre.css() + css() + '</style>')
    $('body').append($('<div id="evs-ed" class="evs-sg evs-fen evs-f-rond">').append($('<div class="evs-ed-fen" role="dialog" aria-modal="true" tabindex="-1">').attr('aria-label', titre).append(
      evsFenetre.croix, $('<h2>').text(titre), '<div class="evs-ed-pan"><p class="evs-sg-mot" role="status">Lecture…</p></div>')))
    $('#evs-ed-fermer').on('click', fermer)
    $('#evs-ed').on('click', function (e) { if (e.target.id === 'evs-ed') fermer() })
    $('#evs-ed .evs-ed-fen').trigger('focus')
  }
  // Ferme la fenêtre ; pendant une restauration, elle attend la fin
  function fermer() {
    if (!F || F.travail) return
    var f = F
    F = null
    $('#evs-ed, #evs-ed-style').remove()
    if (!f.recharger) { $(f.origine).trigger('focus'); return }
    // Les champs de la page ont encore les anciennes valeurs : elle est rechargée sans demander de les enregistrer
    window.modifyWithoutSave = false
    if (typeof jeeFrontEnd !== 'undefined') jeeFrontEnd.modifyWithoutSave = false
    window.location.href = 'index.php?v=d&m=eversolo&p=eversolo&id=' + encodeURIComponent(f.id)
  }

  $(document).off('click.evsSg').on('click.evsSg', '[data-evs-sauvegarde]', function (e) { e.preventDefault(); ouvrir(this) })
    .on('click.evsSg', '#bt_eversoloNettoyage', function (e) { e.preventDefault(); ouvrirNettoyage(this) })
})()
