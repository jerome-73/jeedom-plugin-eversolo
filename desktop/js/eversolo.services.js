/* Fenêtre « Services affichés sur la tuile », page de l'équipement : six listes de cartes à activer, au design de l'éditeur de templates.
 * Chaque changement est enregistré tout de suite, sans bouton ; la croix (ou Échap) ferme. Rien n'est modifié dans l'appli Eversolo. */
(function () {
  var AJAX = 'plugins/eversolo/core/ajax/eversolo.ajax.php'
  var F = null // fenêtre ouverte : id de l'équipement, données reçues, choix faits depuis l'ouverture (choix), en attente d'envoi (attente) et en cours d'envoi (envoi)

  // Appel ajax sans la roue de chargement de Jeedom (entrées : action, données ; ok(résultat), ko(message))
  function appel(action, donnees, ok, ko) {
    $.ajax({
      type: 'POST', url: AJAX, dataType: 'json', global: false, data: $.extend({ action: action }, donnees),
      success: function (r) { if (r.state == 'ok') { ok(r.result) } else { ko(r.result) } },
      error: function () { ko('Erreur du serveur') }
    })
  }
  function idEquipement() { return String($('.eqLogicAttr[data-l1key=id]').value() || '') }
  function tousElements(d) { return d.listes.reduce(function (t, l) { return t.concat(l.elements) }, []) }

  /* Résumé à côté du bouton : « 18 affichés sur 34 » (d : listes, null si inconnues) */
  function resume(d) {
    var t = d ? tousElements(d) : []
    $('#span_eversoloServices').text(t.length ? t.filter(function (e) { return e.affiche }).length + ' affichés sur ' + t.length : '')
  }
  // Appelé à l'ouverture d'un équipement (id, '' s'il est nouveau) : dernier relevé seulement, sans interroger le lecteur
  function chargerResume(id) {
    resume(null)
    $('#bt_eversoloServices').attr('disabled', id ? null : 'disabled')
    if (!id) return
    appel('servicesListes', { id: id }, function (d) { if (idEquipement() == String(id)) resume(d) }, function () {})
  }

  // Styles propres à cette fenêtre ; cadres, bandeaux jaunes, croix et repères vert / rouge sont ceux de l'éditeur de templates
  function css() {
    return '#evs-ed.evs-sv{overscroll-behavior:contain}#evs-ed.evs-sv .evs-ed-fen{max-width:860px;outline:none;box-sizing:border-box}#evs-ed.evs-sv h2{color:#1f2937}' +
      '#evs-ed .evs-sv-etat{font-size:13px;font-weight:600;color:#15803d;margin-left:8px;white-space:nowrap}#evs-ed .evs-sv-etat.ko{color:#b91c1c}' +
      '#evs-ed.evs-sv .evs-ed-aides{margin-top:0;grid-template-columns:repeat(3,minmax(0,1fr))}@media (max-width:700px){#evs-ed.evs-sv .evs-ed-aides{grid-template-columns:minmax(0,1fr)}}#evs-ed.evs-sv .evs-ed-aide{color:#1f2937}#evs-ed .evs-sv-lu{display:flex;align-items:center;gap:6px 10px;flex-wrap:wrap}#evs-ed .evs-sv-lu span{flex:1 1 150px}' +
      '#evs-ed .evs-sv-lien{border:1px solid #d1d5db;border-radius:9px;background:#fff;box-shadow:none;padding:3px 9px;margin:0;color:#1f2937;font-family:inherit;font-weight:400;font-size:12px;line-height:1.3;cursor:pointer;white-space:nowrap}#evs-ed .evs-sv-lien:hover{background:#f3f4f6}#evs-ed .evs-sv-lien:focus-visible,#evs-ed .evs-sv-ligne:focus-visible{outline:2px solid #1f2937;outline-offset:1px}#evs-ed .evs-sv-lien[disabled]{color:#6b7280;cursor:default}' +
      '#evs-ed .evs-sv-liste{margin-top:14px;display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px 10px;color:#1f2937}' +
      '#evs-ed .evs-sv-tete{grid-column:1/-1;display:flex;align-items:center;gap:6px;margin:0;font-size:15px;font-weight:700;color:#1f2937}#evs-ed .evs-sv-tete .evs-ed-compte{margin:0;white-space:nowrap}' +
      '#evs-ed .evs-sv-tout{margin-left:auto;display:inline-flex;gap:5px}#evs-ed .evs-sv-note{font-weight:400;color:#6b7280;font-size:12px}' +
      '#evs-ed .evs-sv-ligne{display:flex;align-items:center;gap:9px;width:100%;padding:7px 8px;margin:0;border:2px solid #e5e7eb;border-radius:12px;background:#fafafa;box-shadow:none;color:#1f2937;font-family:inherit;font-weight:600;font-size:13.5px;line-height:1.3;text-align:left;cursor:pointer}#evs-ed .evs-sv-ligne:hover{border-color:#9ca3af}' +
      '#evs-ed .evs-sv-logo{width:32px;height:32px;border-radius:8px;background:linear-gradient(#22262d,#101318);color:#fff;display:flex;align-items:center;justify-content:center;flex:none}#evs-ed .evs-sv-logo svg{width:20px;height:20px}' +
      '#evs-ed .evs-sv-nom{flex:1;min-width:0;overflow-wrap:anywhere}' +
      '#evs-ed .evs-sv-rond{flex:none;width:22px;height:22px;border-radius:50%;border:2px solid #16a34a;background:#fff;color:#15803d;font-size:13px;line-height:18px;font-weight:700;text-align:center;box-sizing:border-box}' +
      '#evs-ed .evs-sv-ligne[aria-checked=false] .evs-sv-rond{border-color:#dc2626;color:transparent;background:linear-gradient(to bottom right,#fff calc(50% - 1.5px),#dc2626 calc(50% - 1.5px) calc(50% + 1.5px),#fff calc(50% + 1.5px))}' +
      '#evs-ed .evs-sv-ligne[aria-checked=false] .evs-sv-nom,#evs-ed .evs-sv-ligne[aria-checked=false] .evs-sv-logo{opacity:.4}' +
      '#evs-ed .evs-sv-liste .evs-ed-vide{grid-column:1/-1}#evs-ed .evs-sv-pli{grid-column:1/-1;margin:0;padding:0 10px;background:#fff;font-size:12px;color:#6b7280}#evs-ed .evs-sv-pli summary{color:#4b5563;padding:7px 0}#evs-ed .evs-sv-pli p{margin:0 0 8px;color:#6b7280}' +
      '@media (max-width:860px){#evs-ed .evs-sv-liste{grid-template-columns:repeat(3,minmax(0,1fr))}}' +
      '@media (max-width:600px){#evs-ed.evs-sv{padding:8px}#evs-ed.evs-sv .evs-ed-fen{padding:12px}#evs-ed.evs-sv .evs-ed-pan{padding:10px}#evs-ed .evs-sv-liste{grid-template-columns:repeat(2,minmax(0,1fr))}#evs-ed .evs-sv-note{display:none}' +
      '#evs-ed .evs-sv-ligne{font-size:12.5px;gap:7px;padding:6px}#evs-ed .evs-sv-logo{width:28px;height:28px}' +
      '#evs-ed.evs-sv .evs-ed-info[data-tip]:hover::after,#evs-ed.evs-sv .evs-ed-info[data-tip]:focus::after{position:fixed;left:20px;right:20px;top:auto;margin-top:24px;transform:none;width:auto;max-width:none}}' +
      '@media (max-width:359px){#evs-ed .evs-sv-liste{grid-template-columns:minmax(0,1fr)}}'
  }

  function svg(icone) {
    return '<svg aria-hidden="true" focusable="false"><use href="' + evsFenetre.echapper(F.data.icones[icone.indexOf('evs-svc-') === 0 ? 1 : 0] + '#' + icone) + '"></use></svg>'
  }
  function bulle(detail) {
    return ' <span class="evs-ed-info" tabindex="0" data-tip="' + detail + '" aria-label="' + detail + '"><i class="fas fa-info-circle"></i></span>'
  }
  // Heure du relevé : « à 23:48 », avec le jour si ce n'est pas aujourd'hui ; '' si aucun relevé
  function heure(lu) {
    if (!lu) return ''
    var d = new Date(lu * 1000), deux = function (n) { return ('0' + n).slice(-2) }
    return (d.toDateString() == new Date().toDateString() ? '' : ' le ' + deux(d.getDate()) + '/' + deux(d.getMonth() + 1)) + ' à ' + deux(d.getHours()) + ':' + deux(d.getMinutes())
  }

  function ouvrir() {
    var id = idEquipement()
    if (!id) { $.fn.showAlert({ message: 'Enregistrez d\'abord l\'équipement.', level: 'warning' }); return }
    fermer()
    F = { id: id, data: null, choix: {}, attente: {}, envoi: null, lecture: false }
    $('#evs-ed, #evs-ed-style').remove()
    $('head').append('<style id="evs-ed-style">' + evsFenetre.css() + css() + '</style>')
    $('body').append('<div id="evs-ed" class="evs-sv"><div class="evs-ed-fen" role="dialog" aria-modal="true" aria-label="Services affichés sur la tuile" tabindex="-1">' + evsFenetre.croix +
      '<h2>Services affichés sur la tuile' + bulle('Activez ce que vous voulez voir dans Jeedom. Chaque catégorie a son bouton sur la tuile dès qu\'un élément est activé. L\'appli Eversolo n\'est jamais modifiée.') +
      '<span class="evs-sv-etat" role="status"></span></h2>' +
      '<div class="evs-ed-pan"><div class="evs-ed-aides"><p class="evs-ed-aide"><b>Bon à savoir</b> Chaque modification est enregistrée aussitôt.</p>' +
      '<p class="evs-ed-aide"><b>Service grisé</b> Un service activé ici apparaît grisé sur la tuile s\'il n\'est pas configuré (sans compte) sur le lecteur.</p>' +
      '<div class="evs-ed-aide evs-sv-lu"><span></span><button type="button" class="evs-sv-lien" id="evs-sv-relire">↻ Relire</button></div></div><div class="evs-sv-listes"></div></div></div></div>')
    $('#evs-ed-fermer').on('click', fermer)
    $('#evs-sv-relire').on('click', relire)
    $('#evs-ed').on('click', function (e) { if (e.target.id == 'evs-ed') fermer() })
    $('#evs-ed').on('click', '.evs-sv-ligne', function () { choisir([$(this).data('cle')], $(this).attr('aria-checked') != 'true') })
    $('#evs-ed').on('click', '[data-tout]', function () {
      choisir($(this).closest('.evs-sv-liste').find('.evs-sv-ligne').map(function () { return $(this).data('cle') }).get(), $(this).data('tout') == 1)
    })
    $('#evs-ed .evs-ed-fen').trigger('focus')
    bandeau('Lecture des listes…')
    // Dernier relevé affiché tout de suite, puis relecture sur le lecteur
    var f = F
    appel('servicesListes', { id: f.id }, function (d) { if (F === f && !f.data) dessiner(d); if (F === f) relire() }, function (m) { if (F === f) bandeau(m) })
  }
  // Ferme la fenêtre ; un choix encore en attente part quand même (voir envoyer)
  function fermer() {
    if (!F) return
    F = null
    $('#evs-ed, #evs-ed-style').remove()
    $('#bt_eversoloServices').trigger('focus')
  }

  function bandeau(texte) { $('#evs-ed .evs-sv-lu span').text(texte) }
  function relire() {
    var f = F
    if (!f || f.lecture) return
    f.lecture = true
    $('#evs-sv-relire').attr('disabled', 'disabled').text('↻ Lecture…')
    var fin = function (texte) { f.lecture = false; if (F !== f) return; $('#evs-sv-relire').removeAttr('disabled').text('↻ Relire'); if (texte) bandeau(texte) }
    appel('servicesListes', { id: f.id, relire: 1 }, function (d) { if (F === f) dessiner(d); fin(d.erreur) }, function (m) { fin(m) })
  }

  /* Dessine les listes reçues (d : réponse de servicesListes) ; les choix faits depuis l'ouverture priment, une relecture commencée avant eux ne les défait pas */
  function dessiner(d) {
    var e = evsFenetre.echapper
    tousElements(d).forEach(function (x) { if (x.cle in F.choix) x.affiche = F.choix[x.cle] == 1 })
    var ouverts = $('#evs-ed details[open]').map(function () { return $(this).data('pli') }).get(), actif = $(document.activeElement).data('cle')
    F.data = d
    $('#evs-ed .evs-sv-listes').html(d.listes.map(function (l) {
      return '<section class="evs-sv-liste" data-liste="' + l.cle + '"><h4 class="evs-sv-tete"><span>' + e(l.nom) + '</span><span class="evs-ed-compte"></span><span class="evs-sv-note">(' + e(l.aide) + ')</span>' +
        (l.elements.length ? '<span class="evs-sv-tout"><button type="button" class="evs-sv-lien" data-tout="1" aria-label="' + e(l.nom) + ' : tout afficher">Tout</button><button type="button" class="evs-sv-lien" data-tout="0" aria-label="' + e(l.nom) + ' : ne rien afficher">Aucun</button></span>' : '') +
        '</h4>' +
        (l.elements.length ? l.elements.map(function (x) {
          return '<button type="button" class="evs-sv-ligne" role="switch" aria-checked="' + (x.affiche ? 'true' : 'false') + '" data-cle="' + e(x.cle) + '"><span class="evs-sv-logo">' + svg(x.icone) + '</span><span class="evs-sv-nom">' + e(x.nom) + '</span><span class="evs-sv-rond" aria-hidden="true">✓</span></button>'
        }).join('') : '<div class="evs-ed-vide">Rien à afficher.</div>') +
        l.replies.map(function (r, i) {
          var pli = l.cle + i
          return '<details class="evs-sv-pli" data-pli="' + pli + '"' + (ouverts.indexOf(pli) >= 0 ? ' open' : '') + '><summary>' + e(r.titre) + ' (' + r.noms.length + ')</summary><p>' + e(r.noms.join(', ')) + '</p></details>'
        }).join('') + '</section>'
    }).join(''))
    if (actif) $('#evs-ed .evs-sv-ligne').filter(function () { return $(this).data('cle') == actif }).trigger('focus')
    bandeau(d.lu ? 'Services cochés dans l\'appli Eversolo, lus' + heure(d.lu) + '.' : 'Listes pas encore lues sur le lecteur.')
    compter()
  }
  function compter() {
    F.data.listes.forEach(function (l) {
      $('#evs-ed [data-liste="' + l.cle + '"] .evs-ed-compte').text(l.elements.filter(function (x) { return x.affiche }).length + ' / ' + l.elements.length)
    })
    resume(F.data)
  }

  /* Applique un choix à l'écran et l'enregistre (cles : « famille:clé »[], affiche : bool) */
  function choisir(cles, affiche) {
    tousElements(F.data).forEach(function (x) {
      if (cles.indexOf(x.cle) < 0 || x.affiche == affiche) return
      x.affiche = affiche
      F.choix[x.cle] = F.attente[x.cle] = affiche ? 1 : 0
    })
    $('#evs-ed .evs-sv-ligne').each(function () { if (cles.indexOf($(this).data('cle')) >= 0) $(this).attr('aria-checked', affiche ? 'true' : 'false') })
    compter()
    envoyer(F)
  }
  // Un seul enregistrement à la fois : les choix faits pendant l'envoi partent ensemble juste après
  function envoyer(f) {
    if (f.envoi || !Object.keys(f.attente).length) return
    f.envoi = f.attente
    f.attente = {}
    etat(f, 'Enregistrement…')
    appel('servicesAfficher', { id: f.id, choix: JSON.stringify(f.envoi) }, function () {
      f.envoi = null
      if (Object.keys(f.attente).length) { envoyer(f) } else { etat(f, '✓ Enregistré') }
    }, function (m) {
      // Refus : l'écran revient à ce qui est réellement enregistré
      Object.keys($.extend({}, f.envoi, f.attente)).forEach(function (c) { delete f.choix[c] })
      f.envoi = null
      f.attente = {}
      etat(f, 'Non enregistré', true)
      $.fn.showAlert({ message: evsFenetre.echapper(m), level: 'danger' })
      appel('servicesListes', { id: f.id }, function (d) { if (F === f) dessiner(d) }, function () {})
    })
  }
  function etat(f, texte, ko) { if (F === f) $('#evs-ed .evs-sv-etat').text(texte).toggleClass('ko', !!ko) }

  $(document).off('click.evsSv').on('click.evsSv', '#bt_eversoloServices', ouvrir)
  window.evsServicesResume = chargerResume
})()
