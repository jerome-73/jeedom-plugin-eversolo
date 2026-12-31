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

// Fenêtres de la tuile sur ordinateur, à la taille de ce qu'elles montrent : la hauteur suit le contenu, la largeur s'agrandit seulement si des onglets passeraient à la ligne.
// Recopié dans la tuile (eversolo::scriptOuvrirListe) : le caractère dièse y est donc interdit, même en commentaire.
/**
 * Suit une fenêtre qui vient d'être ouverte par jeeDialog. Une fenêtre agrandie, ou retaillée à la main, n'est plus touchée.
 * @param o { plafond : hauteur la plus grande pour ce type de fenêtre, largeur : largeur demandée, largeurMax : largeur permise si les onglets en ont besoin }
 */
window.eversoloTaille = function (o) {
  if (window.eversoloTailleFin) window.eversoloTailleFin()
  if (!window.ResizeObserver || !window.MutationObserver || window.innerWidth < 500) return
  var PETITE = 150, boite = null, contenu = null, m = null, posee = '', minuterie = 0, depuis = 0, tourne = 0, fini = false
  var px = function (e, nom) { return parseFloat(getComputedStyle(e)[nom]) || 0 }
  var hauteurMax = function () { return Math.max(PETITE, Math.min(o.plafond, window.innerHeight - 100)) }

  // Lignes occupées par les rangées d'onglets et de filtres ; @return nombre
  var lignes = function () {
    return Array.prototype.reduce.call(m.querySelectorAll('[class*=onglets], [class*=puces], .evs-rb-filtres'), function (total, r) {
      var hauts = []
      Array.prototype.forEach.call(r.children, function (x) { var c = x.getBoundingClientRect(), y = Math.round(c.top + c.height / 2); if (c.height && !hauts.some(function (h) { return Math.abs(h - y) < 8 })) hauts.push(y) })
      return total + hauts.length
    }, 0)
  }

  // Largeur : la plus petite qui garde les onglets sur autant de lignes que la plus grande ; la fenêtre reste centrée au même endroit
  var elargir = function () {
    var max = Math.min(o.largeurMax, window.innerWidth - 20), avant = boite.getBoundingClientRect(), centre = avant.left + avant.width / 2, l = o.largeur
    if (max <= l) return
    boite.style.width = max + 'px'
    var voulues = lignes()
    for (; l < max; l += 20) { boite.style.width = l + 'px'; if (lignes() <= voulues) break }
    boite.style.width = Math.min(l, max) + 'px'
    var apres = boite.getBoundingClientRect(), ecart = centre - apres.left - apres.width / 2
    if (Math.abs(ecart) > 1) boite.style.left = Math.round(boite.offsetLeft + ecart) + 'px'
  }

  // Hauteur de fenêtre qui montre tout le contenu, sans défilement ; @return pixels
  var voulue = function () {
    var haut = contenu.getBoundingClientRect(), pied = boite.querySelector(':scope > .jeeDialogFooter')
    var h = haut.top - boite.getBoundingClientRect().top + m.getBoundingClientRect().bottom - haut.top + contenu.scrollTop + px(contenu, 'paddingBottom') + px(m, 'marginBottom') + px(contenu, 'borderBottomWidth') + px(boite, 'borderBottomWidth') + (pied ? pied.offsetHeight : 0)
    // Réglage d'un profil ou question gardés dans la fenêtre, si Jeedom ne les laisse pas couvrir l'écran : la fenêtre leur laisse la place
    Array.prototype.forEach.call(boite.querySelectorAll('.evs-reg-modale-corps, .evs-dlg-corps'), function (x) {
      if (x.parentNode.getBoundingClientRect().height < window.innerHeight - 40) h = Math.max(h, x.scrollHeight + 60)
    })
    return Math.ceil(h)
  }

  // Une liste se charge : son texte d'attente finit par « … », ou la fenêtre est marquée occupée ; @return booléen
  var charge = function () {
    return Array.prototype.some.call(m.querySelectorAll('[aria-busy=true], [class*=info], [class*=etat], [class*=message], [class*=vide], [data-evs-lh-differe]'), function (x) {
      return x.getClientRects().length > 0 && (x.getAttribute('aria-busy') === 'true' || (x.children.length < 3 && /^[^…]{3,60}…$/.test(x.textContent.trim())))
    })
  }

  // Met la fenêtre à la hauteur de son contenu : tout de suite pour s'agrandir, une fois la liste chargée pour se réduire
  var ajuster = function () {
    tourne = 0; clearTimeout(minuterie)
    if (fini || !m || !m.isConnected || boite.style.height !== posee || (boite.offsetWidth >= window.innerWidth - 2 && boite.offsetHeight >= window.innerHeight - 2)) return
    var h = Math.max(PETITE, Math.min(hauteurMax(), voulue())), ecart = h - boite.offsetHeight
    if (Math.abs(ecart) < 2) { depuis = 0; return }
    if (ecart < 0 && charge() && (!depuis || Date.now() - depuis < 12000)) {
      depuis = depuis || Date.now()
      minuterie = setTimeout(ajuster, 300)
      return
    }
    depuis = 0
    var haut = boite.getBoundingClientRect().top
    boite.style.height = h + 'px'
    if (boite.offsetHeight !== h) boite.style.height = (h + h - boite.offsetHeight) + 'px'
    // Le haut ne bouge pas, sauf si le bas sortirait de l'écran
    var place = Math.max(Math.min(haut, 10), Math.min(haut, window.innerHeight - 10 - h)), r = boite.getBoundingClientRect()
    if (Math.abs(r.top - place) > 1) boite.style.top = Math.round(boite.offsetTop + place - r.top) + 'px'
    posee = boite.style.height
  }
  // Plusieurs changements à la suite : une seule mesure, avant l'affichage suivant
  var prevoir = function () { if (!tourne) tourne = requestAnimationFrame(ajuster) }

  var taille = new ResizeObserver(function () { ajuster() })
  /** Contenu arrivé, ou remplacé : la fenêtre du plugin est reprise sous sa nouvelle forme. */
  var suivre = function () {
    boite = boite && boite.isConnected ? boite : document.getElementById('md_eversoloListes')
    var x = boite && boite.querySelector('.evs-modale, .evs-modale-std, .evs-fen')
    if (!x || x === m) { if (m) prevoir(); return }
    var premiere = !m
    if (m) taille.unobserve(m)
    m = x; contenu = m.closest('.jeeDialogContent') || m.parentNode
    if (premiere) {
      if (boite.offsetWidth >= window.innerWidth - 2) { finir(); return }
      vue.disconnect(); vue.observe(boite, { childList: true, subtree: true })
      elargir()
    }
    m.classList.add('evs-ajuste')
    // Marges du premier et du dernier élément comptées dans la hauteur (« Standard Jeedom »)
    if (getComputedStyle(m).display === 'block') m.style.display = 'flow-root'
    // Le contenu occupe toute la fenêtre sous la barre de titre, quelle que soit sa taille
    contenu.style.boxSizing = 'border-box'
    contenu.style.height = 'calc(100% - ' + Math.round(contenu.getBoundingClientRect().top - boite.getBoundingClientRect().top - px(boite, 'borderTopWidth')) + 'px)'
    if (premiere) posee = boite.style.height
    taille.observe(m)
    ajuster()
  }
  var vue = new MutationObserver(suivre)
  var finir = function () { fini = true; clearTimeout(minuterie); vue.disconnect(); taille.disconnect(); window.removeEventListener('resize', prevoir); if (window.eversoloTailleFin === finir) window.eversoloTailleFin = null }
  window.eversoloTailleFin = finir
  window.addEventListener('resize', prevoir)
  vue.observe(document.body, { childList: true, subtree: true })
  setTimeout(function () { if (!m) finir() }, 20000)
  suivre()
}
