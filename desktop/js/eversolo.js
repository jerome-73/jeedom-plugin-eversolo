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

/* Permet la réorganisation des commandes dans l'équipement */
$("#table_cmd").sortable({
  axis: "y",
  cursor: "move",
  items: ".cmd",
  placeholder: "ui-state-highlight",
  tolerance: "intersect",
  forcePlaceholderSize: true
})

/* Fonction permettant l'affichage des commandes dans l'équipement */
function addCmdToTable(_cmd) {
  if (!isset(_cmd)) {
    var _cmd = { configuration: {} }
  }
  if (!isset(_cmd.configuration)) {
    _cmd.configuration = {}
  }
  var tr = '<tr class="cmd" data-cmd_id="' + init(_cmd.id) + '">'
  tr += '<td class="hidden-xs">'
  tr += '<span class="cmdAttr" data-l1key="id"></span>'
  tr += '</td>'
  tr += '<td>'
  tr += '<div class="input-group">'
  tr += '<input class="cmdAttr form-control input-sm roundedLeft" data-l1key="name" placeholder="{{Nom de la commande}}">'
  tr += '<span class="input-group-btn"><a class="cmdAction btn btn-sm btn-default" data-l1key="chooseIcon" title="{{Choisir une icône}}"><i class="fas fa-icons"></i></a></span>'
  tr += '<span class="cmdAttr input-group-addon roundedRight" data-l1key="display" data-l2key="icon" style="font-size:19px;padding:0 5px 0 0!important;"></span>'
  tr += '</div>'
  tr += '<select class="cmdAttr form-control input-sm" data-l1key="value" style="display:none;margin-top:5px;" title="{{Commande info liée}}">'
  tr += '<option value="">{{Aucune}}</option>'
  tr += '</select>'
  tr += '</td>'
  tr += '<td>'
  tr += '<span class="type" type="' + init(_cmd.type) + '">' + jeedom.cmd.availableType() + '</span>'
  tr += '<span class="subType" subType="' + init(_cmd.subType) + '"></span>'
  tr += '</td>'
  tr += '<td>'
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isVisible" checked/>{{Afficher}}</label> '
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isHistorized" checked/>{{Historiser}}</label> '
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="display" data-l2key="invertBinary"/>{{Inverser}}</label> '
  tr += '<div style="margin-top:7px;">'
  tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="minValue" placeholder="{{Min}}" title="{{Min}}" style="width:30%;max-width:80px;display:inline-block;margin-right:2px;">'
  tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="maxValue" placeholder="{{Max}}" title="{{Max}}" style="width:30%;max-width:80px;display:inline-block;margin-right:2px;">'
  tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="unite" placeholder="Unité" title="{{Unité}}" style="width:30%;max-width:80px;display:inline-block;margin-right:2px;">'
  tr += '</div>'
  tr += '</td>'
  tr += '<td>';
  tr += '<span class="cmdAttr" data-l1key="htmlstate"></span>';
  tr += '</td>';
  tr += '<td>'
  if (is_numeric(_cmd.id)) {
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="configure"><i class="fas fa-cogs"></i></a> '
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="test"><i class="fas fa-rss"></i> {{Tester}}</a>'
  }
  tr += '<i class="fas fa-minus-circle pull-right cmdAction cursor" data-action="remove" title="{{Supprimer la commande}}"></i></td>'
  tr += '</tr>'
  $('#table_cmd tbody').append(tr)
  var tr = $('#table_cmd tbody tr').last()
  jeedom.eqLogic.buildSelectCmd({
    id: $('.eqLogicAttr[data-l1key=id]').value(),
    filter: { type: 'info' },
    error: function (error) {
      jeedomUtils.showAlert({ message: error.message, level: 'danger' })
    },
    success: function (result) {
      tr.find('.cmdAttr[data-l1key=value]').append(result)
      tr.setValues(_cmd, '.cmdAttr')
      jeedom.cmd.changeType(tr, init(_cmd.subType))
    }
  })
}

/* Test de connexion : lit le modèle, le firmware et l'adresse MAC du lecteur */
$('#bt_eversoloTesterConnexion').off('click').on('click', function () {
  var ip = $('.eqLogicAttr[data-l1key=configuration][data-l2key=ip]').value()
  var port = $('.eqLogicAttr[data-l1key=configuration][data-l2key=port]').value()
  if (ip == '') {
    jeedomUtils.showAlert({ message: '{{Renseignez d\'abord l\'adresse IP du lecteur}}', level: 'warning' })
    return
  }
  $.ajax({
    type: 'POST',
    url: 'plugins/eversolo/core/ajax/eversolo.ajax.php',
    data: { action: 'testerConnexion', ip: ip, port: port },
    dataType: 'json',
    global: false,
    error: function (request, status, error) {
      handleAjaxError(request, status, error)
    },
    success: function (data) {
      if (data.state != 'ok') {
        jeedomUtils.showAlert({ message: data.result, level: 'danger' })
        return
      }
      $('.eqLogicAttr[data-l1key=configuration][data-l2key=modele]').value(data.result.modele)
      $('.eqLogicAttr[data-l1key=configuration][data-l2key=firmware]').value(data.result.firmware)
      $('.eqLogicAttr[data-l1key=configuration][data-l2key=mac]').value(data.result.mac)
      $('.eqLogicAttr[data-l1key=configuration][data-l2key=allumageDistance]').value(data.result.allumageDistance)
      jeedomUtils.showAlert({ message: '{{Lecteur trouvé}} : ' + data.result.modele + ' (' + data.result.firmware + '). {{Pensez à sauvegarder.}}', level: 'success' })
    }
  })
})

/* Redétection des fonctions du lecteur (équipement sauvegardé) : commandes créées ou retirées, puis page rechargée */
$('#bt_eversoloDetecterFonctions').off('click').on('click', function () {
  var id = $('.eqLogicAttr[data-l1key=id]').value()
  if (id == '') {
    jeedomUtils.showAlert({ message: '{{Sauvegardez d\'abord l\'équipement}}', level: 'warning' })
    return
  }
  window.eversoloDemander({ titre: '{{Redétecter les fonctions}}', texte: '{{Les commandes des fonctions que ce lecteur ne propose pas seront supprimées : un scénario qui les utilise ne pourra plus les appeler.}}', ok: '{{Redétecter}}', icone: 'fas fa-sync-alt' }).then(function (ok) {
    if (!ok) return
    $.ajax({
      type: 'POST',
      url: 'plugins/eversolo/core/ajax/eversolo.ajax.php',
      data: { action: 'detecterFonctions', id: id },
      dataType: 'json',
      global: false,
      error: function (request, status, error) {
        handleAjaxError(request, status, error)
      },
      success: function (data) {
        if (data.state != 'ok') {
          jeedomUtils.showAlert({ message: data.result, level: 'danger' })
          return
        }
        var noms = { luminositeEcran: '{{luminosité de l\'écran}}', luminositeMolette: '{{luminosité de la molette}}', themeMolette: '{{thèmes de la molette}}', couleurMolette: '{{couleur de la molette}}', veille: '{{veille}}', styleVu: '{{styles des VU-mètres}}', styleSpectre: '{{styles du spectre}}', stylePochette: '{{styles de la pochette}}', reglagesAvances: '{{réglages avancés}}', styleSonore: '{{style sonore}}' }
        var trouvees = Object.keys(data.result).filter(function (c) { return data.result[c] }).map(function (c) { return noms[c] || c })
        jeedomUtils.showAlert({ message: '{{Fonctions détectées}} : ' + (trouvees.length ? trouvees.join(', ') : '{{aucune en option}}'), level: 'success' })
        $('.eqLogicDisplayCard[data-eqLogic_id=' + id + ']').click()
      }
    })
  })
})

/* Une catégorie d'options dont toutes les lignes sont masquées (selon l'affichage, le volume ou le fondu) est masquée avec son titre */
// Les paramètres expérimentaux n'ont pas d'objet avec « Standard Jeedom » : ces fonctions y sont inactives, leurs choix sont gardés
// Sauf « Sauvegarde du plugin » (evsCategorieFixe), utile aussi à un équipement recréé, qui commence en « Standard Jeedom »
function evsMajCategories() {
  var a = $('#sel_eversoloAffichage').value(), std = (a == 'standard' || a == '')
  $('.evsCategorie').each(function () {
    var visibles = $(this).children('.form-group').filter(function () { return this.style.display !== 'none' }).length
    $(this).toggle(visibles > 0 && !(std && $(this).closest('.evsColExper').length && !$(this).hasClass('evsCategorieFixe')))
  })
}

// Options selon l'affichage : le template de tuile a ses propres réglages, les couleurs ne concernent que Studio et Nuit
function evsMajAffichage() {
  var a = $('#sel_eversoloAffichage').value()
  var std = (a == 'standard' || a == '')
  $('.eversoloOptionTemplate').toggle(!std)
  $('.evsNoteStandard').toggle(std)
  $('.eversoloOptionCouleur').toggle(a == 'studio' || a == 'nuit')
  $('.eversoloOptionTpl').toggle(a == 'template')
  // L'animation n'a de sens que pour un afficheur animé (ni fixe, ni caché)
  if (a == 'template') { $('.eversoloOptionAnim').toggle($('#sel_eversoloAfficheur').value() == 'anime') }
  // Note d'impact de l'afficheur synchronisé
  $('.eversoloNoteSynchro').toggle(a == 'template' && $('#sel_eversoloAfficheur').value() == 'synchro')
  // Réglages du fondu visibles seulement quand le fondu est activé
  // Fondu : type (fin / début / les deux) puis seulement les durées utiles
  var fonduOn = ['actif', 'inactif'].indexOf($('#sel_eversoloFondu').value()) >= 0, fonduMode = $('#sel_eversoloFonduMode').value() || 'les2'
  $('.eversoloOptionFondu').toggle(fonduOn)
  $('.eversoloFonduFin').toggle(fonduOn && fonduMode != 'debut')
  $('.eversoloFonduDebut').toggle(fonduOn && fonduMode != 'fin')
  evsMajPasVolume()
  // Résumé à côté des boutons « Options… » (eversolo.options.js)
  if (window.evsOptionsResume) evsOptionsResume()
}

// Choix de « Afficher la pochette » selon le format de la tuile : 1 tuile normale seulement, 2 mini-tuile aussi, 0 jamais (mêmes règles que eversolo::choixPochette)
var EVS_POCHETTES = {
  complete: [['1', '{{Oui}}'], ['0', '{{Non}}']],
  mini: [['2', '{{Oui (mini)}}'], ['0', '{{Non}}']],
  mini_mobile: [['1', '{{Oui (normal) / Non (mobile)}}'], ['2', '{{Oui (normal) / Mini (mobile)}}'], ['0', '{{Non}}']],
  mini_faible: [['1', '{{Oui (normal/mobile) / Non (faible résolution)}}'], ['2', '{{Oui (normal/mobile) / Mini (faible résolution)}}'], ['0', '{{Non}}']]
}
// Réécrit la liste ; entrée : choix à garder (vide : oui) ; un choix absent du nouveau format devient son premier « Oui »
function evsMajPochette(_valeur) {
  var liste = document.getElementById('sel_eversoloPochette'), format = document.getElementById('sel_eversoloFormatTuile')
  if (!liste || !format) { return }
  var choix = EVS_POCHETTES[format.value] || EVS_POCHETTES.complete
  var garde = choix.some(function (c) { return c[0] === String(_valeur) }) ? String(_valeur) : choix[0][0]
  liste.textContent = ''
  choix.forEach(function (c) { liste.add(new Option(c[1], c[0])) })
  // Affectation native : pas de « change », donc pas de message « données modifiées » au chargement
  liste.value = garde
}
$('#sel_eversoloFormatTuile').off('change').on('change', function () { evsMajPochette($('#sel_eversoloPochette').value()) })

$('#sel_eversoloFondu, #sel_eversoloFonduMode').off('change').on('change', evsMajAffichage)
$('#sel_eversoloAffichage').off('change').on('change', evsMajAffichage)
$('#sel_eversoloAfficheur').off('change').on('change', evsMajAffichage)

// Pas du volume : seul le réglage de l'unité choisie (dB ou %) est affiché ; aucun avec « Standard Jeedom »
function evsMajPasVolume() {
  var a = $('#sel_eversoloAffichage').value(), std = (a == 'standard' || a == ''), unite = $('#sel_eversoloUniteVolume').value() || 'pourcent'
  $('.eversoloPasVolume').hide()
  if (!std) { $('.eversoloPasVolume[data-unite="' + unite + '"]').show() }
  evsMajCategories()
}
$('#sel_eversoloUniteVolume').off('change').on('change', evsMajPasVolume)

/* Image de l'équipement : choisie dans la bibliothèque d'images Jeedom (onglet « Images ») */
// Aperçu de l'image : chemin choisi (champ caché) ou icône du plugin par défaut
function eversoloMajApercuImage() {
  var apercu = document.getElementById('img_eversoloApercu')
  if (!apercu) return
  var chemin = $('#in_eversoloImage').value()
  apercu.src = (chemin && chemin != '') ? chemin : apercu.dataset.defaut
}

// Le champ d'allumage secondaire n'apparaît que pour un lecteur en Wi-Fi (choix manuel, sinon liaison détectée)
function eversoloMajAllumageSecondaire() {
  var choix = $('.eqLogicAttr[data-l2key="liaisonManuelle"]').value()
  var detectee = $('.eqLogicAttr[data-l2key="liaisonDetectee"]').text()
  var wifi = choix == 'wifi' || (choix != 'lan' && detectee == 'wifi')
  $('.evsAllumageSecondaire').toggle(wifi)
  // Autre sous-réseau que Jeedom et choix encore automatique : message pour choisir à la main
  $('#div_eversoloAutreReseau').toggle($('.eqLogicAttr[data-l2key="liaisonSousReseau"]').text() == 'different' && choix == 'auto')
}
$('.eqLogicAttr[data-l2key="liaisonManuelle"]').off('change').on('change', eversoloMajAllumageSecondaire)

// Choix d'une commande action Jeedom pour l'allumage secondaire (écrite en clair dans le champ)
$('#bt_eversoloChoisirAllumage').off('click').on('click', function () {
  jeedom.cmd.getSelectModal({ cmd: { type: 'action' } }, function (result) {
    $('#in_eversoloAllumageSecondaire').value(result.human)
  })
})

// Appelée par le core à l'affichage d'un équipement (_eqLogic : ses données) : rafraîchit l'aperçu
// Liste « Template » de l'équipement : les templates désactivés dans l'éditeur sont retirés, sauf celui de l'équipement
var evsToutesOptionsTpl = null
function evsMajListeTemplates(courant) {
  var sel = $('#sel_eversoloTemplate')
  if (!sel.length) return
  if (evsToutesOptionsTpl === null) { evsToutesOptionsTpl = sel.find('option').map(function () { return this }).get().map(function (o) { return o.cloneNode(true) }) }
  courant = courant || sel.value()
  sel.empty()
  evsToutesOptionsTpl.forEach(function (o) { if (o.getAttribute('data-actif') !== '0' || o.value === courant) sel.append(o.cloneNode(true)) })
  sel[0].value = courant
  if (window.evsOptionsResume) evsOptionsResume()
}
window.evsMajListeTemplates = evsMajListeTemplates
// Mises à jour de la liste par l'éditeur : ajout / renommage, retrait, activation d'un template (la liste complète est gardée en mémoire)
function evsTplDefinir(id, nom, actif) {
  var sel = $('#sel_eversoloTemplate'), courant = sel.value()
  if (evsToutesOptionsTpl === null) { evsMajListeTemplates(courant) }
  var o = evsToutesOptionsTpl.filter(function (x) { return x.value === id })[0]
  if (!o) { o = document.createElement('option'); o.value = id; o.setAttribute('data-livre', '0'); evsToutesOptionsTpl.push(o) }
  if (nom !== null) o.textContent = nom
  if (actif !== null) o.setAttribute('data-actif', actif ? '1' : '0')
  evsMajListeTemplates(courant)
}
function evsTplRetirer(id) {
  var courant = $('#sel_eversoloTemplate').value()
  if (evsToutesOptionsTpl === null) { evsMajListeTemplates(courant) }
  evsToutesOptionsTpl = evsToutesOptionsTpl.filter(function (x) { return x.value !== id })
  evsMajListeTemplates(courant === id ? '' : courant)
}
window.evsTplDefinir = evsTplDefinir
window.evsTplRetirer = evsTplRetirer

/* Autorisation du serveur web pour la recopie de l'écran : état affiché si la recopie est activée, ou si l'autorisation est restée dans Apache après sa désactivation */
function eversoloMajEtatCsp() {
  var id = $('.eqLogicAttr[data-l1key=id]').value()
  var active = $('.eqLogicAttr[data-l2key="recopieEcran"]').value() == 'oui'
  // Recopie désactivée : ses options (autorisation du serveur web, qualité, touches) sont masquées
  $('.evsRecopieOption').toggle(active)
  $('#bt_eversoloRetirerCsp').hide()
  if (id == '') { return }
  $.ajax({
    type: 'POST', url: 'plugins/eversolo/core/ajax/eversolo.ajax.php', data: { action: 'etatCsp', id: id }, dataType: 'json', global: false,
    error: function () { $('#evs-csp-etat').attr('class', 'label label-default').text('{{Inconnu}}') },
    success: function (data) {
      var etat = data.state == 'ok' ? data.result : 'inconnu'
      var libelle = { oui: ['success', '{{Autorisé}}'], non: ['danger', '{{Non autorisé : la recopie sera bloquée}}'], inconnu: ['default', '{{Inconnu (autre serveur web ou IP non enregistrée)}}'] }[etat] || ['default', '{{Inconnu}}']
      $('#evs-csp-etat').attr('class', 'label label-' + libelle[0]).text(libelle[1])
      $('#bt_eversoloAutoriserCsp').toggle(etat != 'oui')
      // Bouton de retrait, montré aussi quand la recopie vient d'être désactivée : rien ne reste dans Apache sans le dire
      $('#bt_eversoloRetirerCsp').toggle(etat == 'oui')
      if ($('.eqLogicAttr[data-l2key="recopieEcran"]').value() != 'oui') {
        $('#evs-csp-ligne').toggle(etat == 'oui')
        if (etat == 'oui') { $('#evs-csp-etat').attr('class', 'label label-warning').text('{{Encore autorisé, sans utilité}}') }
      }
    }
  })
}
$('.eqLogicAttr[data-l2key="recopieEcran"]').off('change.evsCsp').on('change.evsCsp', eversoloMajEtatCsp)
$('#bt_eversoloAutoriserCsp').off('click').on('click', function () {
  var id = $('.eqLogicAttr[data-l1key=id]').value()
  if (id == '') {
    jeedomUtils.showAlert({ message: '{{Sauvegardez d\'abord l\'équipement}}', level: 'warning' })
    return
  }
  window.eversoloDemander({ titre: '{{Autoriser le serveur web}}', texte: '{{Ajouter l\'adresse de ce lecteur (port 9599) à la politique de sécurité du serveur web Apache de Jeedom ?}}', note: '{{Le fichier /etc/apache2/conf-available/security.conf est sauvegardé, la configuration testée, puis Apache est rechargé. Rien d\'autre n\'est modifié.}}', ok: '{{Autoriser}}', icone: 'fas fa-shield-alt' }).then(function (ok) {
    if (!ok) { return }
    $.ajax({
      type: 'POST', url: 'plugins/eversolo/core/ajax/eversolo.ajax.php', data: { action: 'autoriserCsp', id: id }, dataType: 'json', global: false,
      error: function (request, status, error) { handleAjaxError(request, status, error) },
      success: function (data) {
        jeedomUtils.showAlert({ message: data.result, level: data.state == 'ok' ? 'success' : 'danger' })
        eversoloMajEtatCsp()
      }
    })
  })
})

// Retire d'Apache l'adresse de ce lecteur, après confirmation
$('#bt_eversoloRetirerCsp').off('click').on('click', function () {
  var id = $('.eqLogicAttr[data-l1key=id]').value()
  window.eversoloDemander({ titre: '{{Retirer l\'autorisation}}', texte: '{{Retirer l\'adresse de ce lecteur de la politique de sécurité du serveur web Apache de Jeedom ? La recopie de l\'écran ne fonctionnera plus pour ce lecteur.}}', note: '{{La configuration est testée, puis Apache est rechargé. « Autoriser le serveur web » la remettra si besoin.}}', ok: '{{Retirer}}', icone: 'fas fa-trash', danger: true }).then(function (ok) {
    if (!ok) { return }
    $.ajax({
      type: 'POST', url: 'plugins/eversolo/core/ajax/eversolo.ajax.php', data: { action: 'retirerCsp', id: id }, dataType: 'json', global: false,
      error: function (request, status, error) { handleAjaxError(request, status, error) },
      success: function (data) {
        jeedomUtils.showAlert({ message: data.result, level: data.state == 'ok' ? 'success' : 'danger' })
        eversoloMajEtatCsp()
      }
    })
  })
})

function printEqLogic(_eqLogic) {
  evsMajListeTemplates(_eqLogic && _eqLogic.configuration ? _eqLogic.configuration.template : '')
  // Équipement créé avant l'option (configuration vide) : la liste affiche « Lecture seule », valeur par défaut
  var modif = $('.eqLogicAttr[data-l2key="reglagesModifiables"]')
  if (modif.length && !modif.value()) { modif[0].value = '0' }
  // Équipement créé avant les options de template : valeurs par défaut
  // Anciennes valeurs de l'afficheur (1 / 0) et de l'animation (on / reduced / off / cacher) reprises dans les nouvelles listes
  var cfg = (_eqLogic && _eqLogic.configuration) || {}
  var aAnc = cfg.animation || 'on', fAnc = cfg.afficheurAnime || ''
  var aff = ['anime', 'synchro', 'fixe', 'non'].indexOf(fAnc) >= 0 ? fAnc : (aAnc == 'cacher' ? 'non' : ((fAnc == '0' || aAnc == 'off') ? 'fixe' : 'anime'))
  var ani = ['normal', 'reduite', 'lente'].indexOf(aAnc) >= 0 ? aAnc : (aAnc == 'reduced' ? 'reduite' : 'normal')
  ;[['afficheurAnime', aff], ['animation', ani]].forEach(function (d) { var c = $('.eqLogicAttr[data-l2key="' + d[0] + '"]'); if (c.length) c[0].value = d[1] })
  // Fondu : état d'un équipement d'avant « fonduEtat » (fondu = 1 : actif ; fondu = 0 avec icône : inactif ; sinon caché)
  var etatFondu = cfg.fonduEtat || (String(cfg.fondu) === '1' ? 'actif' : (String(cfg.fonduIcone) === '1' ? 'inactif' : 'cache'))
  var selFondu = $('#sel_eversoloFondu'); if (selFondu.length) selFondu[0].value = etatFondu
  // Défauts du format de tuile et du fondu (désactivé)
  ;[['template', 'saphir'], ['variante', 'auto'], ['libellesHaut', 'auto'], ['flechesTemplate', '1'], ['formatBoutons', 'arrondi'], ['barresNavigateur', 'cacher'], ['pleinEcranPivote', 'garder'], ['tailleListe', '20'], ['infobullesDoigt', '0'], ['afficherPochette', '1'], ['formatTuile', 'complete'], ['pochetteBluetooth', 'non'], ['parolesLrclib', 'non'], ['reveilProgressif', 'non'], ['modeKaraoke', 'non'], ['parolesPolice', 'theme'], ['parolesTaille', '22'], ['fonduMode', 'les2'], ['fonduFinDuree', '8'], ['fonduDebutDuree', '4']].forEach(function (d) {
    var c = $('.eqLogicAttr[data-l2key="' + d[0] + '"]')
    // Affectation native : ne déclenche pas « change », donc pas de message « données modifiées non sauvegardées » en quittant la page
    if (c.length && !c.value()) { c[0].value = d[1] }
  })
  evsMajPochette(cfg.afficherPochette)
  eversoloMajApercuImage()
  setTimeout(eversoloMajEtatCsp, 0)
  setTimeout(evsMajCategories, 0)
  setTimeout(eversoloMajAllumageSecondaire, 0)
  setTimeout(evsMajAffichage, 0)
  if (window.evsServicesResume) evsServicesResume(_eqLogic && _eqLogic.id ? _eqLogic.id : '')
}

$('#bt_eversoloChoisirImage').off('click').on('click', function () {
  jeedomUtils.chooseIcon(function (_icone) {
    var trouve = /src=['"]([^'"]+)['"]/.exec(_icone || '')
    if (!trouve) {
      jeedomUtils.showAlert({ message: '{{Choisissez une image dans l\'onglet « Images » (les icônes ne sont pas utilisables ici)}}', level: 'warning' })
      return
    }
    $('#in_eversoloImage').value(trouve[1])
    eversoloMajApercuImage()
    jeedomUtils.showAlert({ message: '{{Image choisie. Pensez à sauvegarder.}}', level: 'success' })
  }, { img: true })
})

$('#bt_eversoloImageDefaut').off('click').on('click', function () {
  $('#in_eversoloImage').value('')
  eversoloMajApercuImage()
})

/* Liste des équipements affichée en vignettes (icône + nom) par défaut.
   Le core applique le mode tableau juste après ce fichier, d'où le setTimeout.
   Le cookie global de Jeedom n'est pas modifié : le bouton reste utilisable. */
setTimeout(function () {
  var bouton = document.getElementById('bt_pluginDisplayAsTable')
  if (bouton) {
    bouton.classList.remove('active')
    bouton.dataset.state = '0'
  }
  document.querySelectorAll('.eqLogicDisplayCard').forEach(function (carte) {
    carte.classList.remove('displayAsTable')
  })
  document.querySelectorAll('.eqLogicDisplayCard .hiddenAsCard').forEach(function (el) {
    el.classList.add('hidden')
  })
  document.querySelectorAll('.eqLogicThumbnailContainer').forEach(function (bloc) {
    bloc.classList.remove('containerAsTable')
  })
}, 0)
