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

// Touche Échap dans les fenêtres du plugin : elle ferme la fenêtre et le navigateur ne la reçoit pas (Safari quitterait le plein écran).
// Un clic à côté de la fenêtre la ferme aussi.
// Chargé par la page de configuration, et recopié dans la tuile (eversolo::scriptOuvrirListe) : le caractère dièse y est donc interdit, même en commentaire.
(function () {
  if (window.eversoloEchap) return
  // Élément affiché ? @param e élément ou null ; @return booléen. Jeedom mobile garde une fenêtre fermée dans la page, seulement cachée :
  // sans la marque « active » de son cadre, elle ne compte pas (sinon tout appui passait pour un clic à côté et plus rien ne s'ouvrait)
  var visible = function (e) {
    var cadre = e && e.closest('.ui-popup-container')
    return !!e && e.getClientRects().length > 0 && (!cadre || cadre.classList.contains('ui-popup-active'))
  }
  // Dernier élément visible d'une liste ; @param racine élément ou document ; sel sélecteur CSS ; @return élément ou null
  var dernier = function (racine, sel) { return Array.prototype.filter.call(racine.querySelectorAll(sel), visible).pop() || null }

  /**
   * Fenêtre du plugin affichée, avec la façon de fermer ce qu'elle montre au premier plan : question, liste de choix ouverte, édition d'un profil, puis la fenêtre.
   * @return objet { zone : élément, fermer : fonction } ou null si aucune fenêtre du plugin n'est ouverte
   */
  var fenetre = function () {
    // Question du plugin (eversolo.question.js), toujours au premier plan : Échap vaut « Annuler »
    var demande = dernier(document, '.evs-dlg')
    if (demande) return { zone: demande, fermer: function () { demande.querySelector('.evs-dlg-non').click() } }
    // Liste à choix ouverte (eversolo.menus.js) : seule la liste se ferme
    var menu = dernier(document, '.evs-ls-menu')
    if (menu) return { zone: menu, fermer: function () { window.eversoloMenuFermer() } }
    // Page de configuration : recherche d'un lecteur, éditeur de templates et services affichés (même croix pour les deux derniers)
    var zone = document.getElementById('evs-scan') || document.getElementById('evs-ed')
    if (visible(zone)) return { zone: zone, fermer: function () { zone.querySelector('.evs-ed-x, .evs-sc-fermer').click() } }
    // Fenêtres de la tuile : fenêtre de Jeedom, fenêtre des anciennes versions, ou version mobile
    var contenu = dernier(document, '.evs-modale, .evs-modale-std')
    var boite = document.getElementById('md_eversoloListes')
    var mobile = document.getElementById('evs_mobile_liste')
    if (visible(boite) && boite._jeeDialog) zone = boite
    else if (visible(mobile)) zone = mobile
    else zone = contenu ? contenu.closest('[id=md_modal]') : null
    if (!zone) return null
    return { zone: zone, fermer: function () {
      var plein = dernier(zone, '.evs-rc-plein'), profil = dernier(zone, '.evs-reg-modale')
      if (plein) {
        plein.classList.remove('evs-rc-plein')
        // Seulement le plein écran de la recopie : celui de la tuile, s'il est dessous, reste
        if (document.fullscreenElement === plein) document.exitFullscreen()
      } else if (profil) {
        var croix = profil.querySelector('[data-evs-ed="fermer"]')
        if (croix) croix.click()
      } else if (zone === boite) boite._jeeDialog.close()
      else if (zone === mobile) window.jQuery('[id=popupDialog]').popup('close')
      else window.jQuery(zone).dialog('close')
    } }
  }

  // Question de Jeedom posée par-dessus la fenêtre (confirmation) : elle se ferme elle-même, seul le navigateur est tenu à l'écart
  var question = function (zone) {
    var rang = function (x) { return parseInt(getComputedStyle(x).zIndex, 10) || 0 }
    return Array.prototype.some.call(document.querySelectorAll('.bootbox, .jeeDialog'), function (x) {
      return x !== zone && visible(x) && !x.contains(zone) && (x.classList.contains('bootbox') || rang(x) > rang(zone))
    })
  }

  /**
   * Échap gardée par le navigateur, qui a seulement quitté son plein écran : ferme la fenêtre du plugin au premier plan, comme si la touche était arrivée.
   * @return booléen : vrai si une fenêtre était ouverte (ou vient d'être fermée par la même touche)
   */
  window.eversoloFermerDevant = function () {
    if (Date.now() - (window.eversoloEchapA || 0) < 800) return true
    var f = fenetre()
    if (f && !question(f.zone)) f.fermer()
    return !!f
  }

  var prise = false
  // Phase de capture sur window : avant Jeedom et avant l'action du navigateur
  window.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape' || e.isComposing) return
    // Touche gardée enfoncée : une seule fermeture, sans rien laisser au navigateur
    if (prise && e.repeat) { e.preventDefault(); e.stopImmediatePropagation(); return }
    prise = false
    var f = fenetre()
    if (!f) return
    e.preventDefault()
    if (question(f.zone)) return
    prise = true
    window.eversoloEchapA = Date.now()
    e.stopImmediatePropagation()
    f.fermer()
  }, true)
  // Le relâchement de la même touche ne doit pas fermer autre chose
  window.addEventListener('keyup', function (e) {
    if (e.key !== 'Escape' || !prise) return
    prise = false
    e.preventDefault()
    e.stopImmediatePropagation()
  }, true)

  /**
   * La cible d'un clic est-elle à côté de la fenêtre au premier plan ? Une question, une liste de choix et les fenêtres « evs-ed » le gèrent déjà seules ;
   * les autres fenêtres de Jeedom, ses bulles d'aide et ses messages ne comptent pas. @param f résultat de fenetre() ; cible élément touché ; @return booléen
   */
  var aCote = function (f, cible) {
    if (!f || !cible || !cible.closest || f.zone.matches('.evs-dlg, .evs-ls-menu, [id=evs-ed]')) return false
    if (f.zone.id === 'evs-scan') return cible === f.zone
    if ((f.zone.closest('.ui-popup-container, .ui-dialog') || f.zone).contains(cible) || question(f.zone)) return false
    var autre = cible.closest('.jeeDialog, .bootbox, .ui-dialog, .ui-popup-container, .evs-dlg, [data-tippy-root], [class*=toast], [id*=alert]')
    return !autre || /backdrop/i.test(autre.id + ' ' + autre.getAttribute('class'))
  }
  // Un clic à côté ferme toute fenêtre du plugin, tuile en plein écran comprise (Jeedom ne le fait pas toujours), sans rien lancer dessous.
  // L'appui doit aussi commencer à côté : un texte sélectionné jusqu'au bord ne ferme rien ; le second clic d'un double-clic non plus
  var appui = false
  window.addEventListener('pointerdown', function (e) { appui = e.button === 0 && aCote(fenetre(), e.target) }, true)
  window.addEventListener('click', function (e) {
    var voulu = appui && e.detail < 2, f = voulu ? fenetre() : null
    appui = false
    if (!aCote(f, e.target)) return
    e.preventDefault()
    e.stopImmediatePropagation()
    if (!f.zone.closest('.ui-popup-container')) { f.fermer(); return }
    // Jeedom mobile ferme d'ordinaire la fenêtre lui-même : seulement si elle est restée
    setTimeout(function () { if (visible(f.zone)) f.fermer() }, 350)
  }, true)
  window.eversoloEchap = true
})()
