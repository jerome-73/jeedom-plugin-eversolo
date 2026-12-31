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

/* Fenêtres « Options tous templates » et « Options templates avancés » de la page de l'équipement, au design de l'éditeur de templates.
 * Les champs restent dans la page, cachés (.evsOptions) : la fenêtre en montre une copie et leur rend chaque choix ; « Sauvegarder » les enregistre comme les autres. */
;(function () {
  var F = null // fenêtre ouverte : nom du groupe d'options (« tous » ou « avances »)

  function groupe(nom) { return $('.evsOptions[data-options="' + nom + '"]') }
  // Texte du choix en cours d'un champ de la page (cle : nom de l'option) ; '' si rien n'est choisi
  function texte(cle) {
    var s = document.querySelector('.evsOptions select[data-l2key="' + cle + '"]'), o = s && s.options[s.selectedIndex]
    return o ? o.textContent.trim() : ''
  }

  /* Résumé à côté des deux boutons : « Arrondi, tuile complète » et « Saphir, suit le thème Jeedom » */
  function resume() {
    var ecrire = function (nom, a, b) { $('.evsOptionsResume[data-pour="' + nom + '"]').text([a, b.charAt(0).toLowerCase() + b.slice(1)].filter(Boolean).join(', ')) }
    ecrire('tous', texte('formatBoutons'), texte('formatTuile'))
    // Nom du template sans sa famille : « Saphir (Classique américain) » devient « Saphir »
    ecrire('avances', texte('template').replace(/ \([^()]*\)(?= - custom$|$)/, ''), texte('variante'))
  }

  // Styles propres à ces fenêtres ; cadre, bandeau jaune et croix sont ceux de l'éditeur de templates, listes celles des fenêtres du plugin
  function css() {
    return '#evs-ed.evs-op{overscroll-behavior:contain;--evs-accent:#1f2937;--evs-accent-doux:rgba(31,41,55,.09);--evs-fond:#fff;--evs-encre:#1f2937;--evs-doux:#6b7280;--evs-ligne:#9ca3af;--b-champ:8px}' +
      '#evs-ed.evs-op .evs-ed-fen{max-width:720px;outline:none;box-sizing:border-box}#evs-ed.evs-op h2{color:#1f2937;font-weight:700}#evs-ed.evs-op .evs-ed-aide{color:#1f2937}' +
      '#evs-ed .evs-op-ligne{display:grid;grid-template-columns:230px minmax(0,1fr);align-items:center;gap:4px 12px;margin:0 0 10px}#evs-ed .evs-op-ligne:last-child{margin-bottom:0}' +
      '#evs-ed .evs-op-ligne label{margin:0;font-weight:400;color:#1f2937}#evs-ed .evs-op-ligne .evs-ed-info{font-size:14px}#evs-ed .evs-op-ligne select{width:100%;margin:0}' +
      '#evs-ed.evs-op .evs-op-ligne select:focus{outline:none!important;box-shadow:0 0 0 1px #1f2937!important}#evs-ed.evs-op .evs-ls-menu{--evs-ligne:#e5e7eb}#evs-ed.evs-op .evs-ed-info:hover,#evs-ed.evs-op .evs-ed-info:focus{color:#1f2937}' +
      '#evs-ed .evs-op-note{grid-column:2;margin:0;font-size:12px;line-height:1.4;color:#6b7280}' +
      '@media (max-width:600px){#evs-ed.evs-op{padding:8px}#evs-ed.evs-op .evs-ed-fen{padding:12px}#evs-ed.evs-op .evs-ed-pan{padding:12px}#evs-ed .evs-op-ligne{grid-template-columns:minmax(0,1fr);margin-bottom:14px}#evs-ed .evs-op-note{grid-column:1}' +
      '#evs-ed.evs-op .evs-ed-info[data-tip]:hover::after,#evs-ed.evs-op .evs-ed-info[data-tip]:focus::after{position:fixed;left:20px;right:20px;top:auto;margin-top:24px;transform:none;width:auto;max-width:none}}'
  }

  // Dessine les lignes de la fenêtre d'après les champs de la page ; une option sans objet (cachée dans la page) n'est pas montrée
  function dessiner() {
    var actif = document.activeElement && document.activeElement.getAttribute('data-op')
    var zone = $('#evs-ed .evs-op-lignes').empty()
    groupe(F).children('.evsOption').each(function () {
      if (this.style.display === 'none') return
      var page = this.querySelector('select'), cle = page.getAttribute('data-l2key'), note = this.querySelector('.eversoloNoteSynchro, .evsOptionNote'), aide = this.getAttribute('data-aide')
      var champ = $('<select>').attr({ id: 'evs-op-' + cle, 'data-op': cle, 'aria-label': this.getAttribute('data-nom') })
      Array.prototype.forEach.call(page.options, function (o) { champ[0].add(new Option(o.textContent, o.value)) })
      champ[0].value = page.value
      var ligne = $('<div class="evs-op-ligne">').append(
        $('<label>').attr('for', 'evs-op-' + cle).text(this.getAttribute('data-nom') + ' ').append($('<span class="evs-ed-info" tabindex="0"><i class="fas fa-info-circle"></i></span>').attr({ 'data-tip': aide, 'aria-label': aide })),
        $('<span class="evs-ls">').append(champ))
      if (note && note.style.display !== 'none') ligne.append($('<p class="evs-op-note">').text(note.textContent))
      zone.append(ligne)
    })
    if (actif) $('#evs-op-' + actif).trigger('focus')
  }

  // Rend un choix au champ de la page (cle, valeur), qui prévient le reste de la page et Jeedom comme un choix fait à la main
  function choisir(cle, valeur) {
    var page = document.querySelector('.evsOptions select[data-l2key="' + cle + '"]')
    if (!page) return
    page.value = valeur
    page.dispatchEvent(new Event('change', { bubbles: true }))
    // Jeedom ne surveille que les champs visibles : la page est marquée « modifiée » ici, pour son message en cas de départ sans sauvegarde
    window.modifyWithoutSave = true
    if (typeof jeeFrontEnd !== 'undefined') jeeFrontEnd.modifyWithoutSave = true
    resume()
    dessiner()
  }

  // Ouvre la fenêtre d'un groupe d'options (nom : « tous » ou « avances »)
  function ouvrir(nom) {
    var titre = groupe(nom).attr('data-titre')
    if (!titre) return
    F = nom
    $('#evs-ed, #evs-ed-style').remove()
    $('head').append('<style id="evs-ed-style">' + evsFenetre.css() + css() + '</style>')
    $('body').append($('<div id="evs-ed" class="evs-op evs-fen evs-f-rond">').append($('<div class="evs-ed-fen" role="dialog" aria-modal="true" tabindex="-1">').attr('aria-label', titre).append(
      evsFenetre.croix, $('<h2>').text(titre),
      '<div class="evs-ed-pan"><p class="evs-ed-aide">Ces choix sont enregistrés avec le bouton «\u00a0Sauvegarder\u00a0» de la page.</p><div class="evs-op-lignes"></div></div>')))
    dessiner()
    if (window.eversoloMenus) window.eversoloMenus(document.getElementById('evs-ed'))
    $('#evs-ed-fermer').on('click', fermer)
    $('#evs-ed').on('click', function (e) { if (e.target.id === 'evs-ed') fermer() })
    $('#evs-ed').on('change', 'select', function () { choisir(this.getAttribute('data-op'), this.value) })
    $('#evs-ed .evs-ed-fen').trigger('focus')
  }
  function fermer() {
    if (!F) return
    var nom = F
    F = null
    $('#evs-ed, #evs-ed-style').remove()
    $('[data-evs-options="' + nom + '"]').trigger('focus')
  }

  $(document).off('click.evsOp').on('click.evsOp', '[data-evs-options]', function (e) { e.preventDefault(); ouvrir(this.getAttribute('data-evs-options')) })
  // Le résumé suit aussi le chargement d'un équipement et l'éditeur de templates (eversolo.js)
  window.evsOptionsResume = resume
})()
