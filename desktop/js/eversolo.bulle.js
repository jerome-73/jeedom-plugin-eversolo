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

// Info-bulles au doigt, sur la tuile et dans les fenêtres du plugin (téléphone et tablette, où le survol n'existe pas).
// Doigt maintenu : la bulle s'affiche au-dessus du doigt, change quand il glisse vers un autre bouton, et s'en va quand il se lève, sans rien lancer.
// Élément sans action (indicateurs du bas de la tuile) : un simple appui l'affiche quelques secondes.
// Recopié dans la tuile (eversolo::scriptOuvrirListe) : le caractère dièse y est donc interdit, même en commentaire.
;(function () {
  if (window.eversoloBulles) return
  // Tuile et fenêtres du plugin ; la classe evs-sans-bulle (option de l'équipement, accessibilité) y coupe tout
  var ZONES = '.evs-carte, .evs-fen', COUPE = 'evs-sans-bulle'
  // Le doigt maintenu y a déjà un rôle (volume, curseurs, barre de temps, écran du lecteur, saisie), ou l'aide « i » s'ouvre déjà d'un appui
  var SANS = 'input, textarea, select, [contenteditable], .evs-bouton-volume, .evs-plusmoins, .evs-barre, .evs-rc-ecran, .evs-info, .evs-reg-i, [data-evs-kar^=volume]'
  var ATTENTE = 450, DUREE = 3000
  var bulle = null, geste = null, minuterie = null, fin = null, bloquerJusqua = 0

  // Texte de l'info-bulle d'un élément : Jeedom retire l'attribut title des tuiles et le garde dans sa propre bulle. Entrée : élément. Sortie : texte ou ''
  var texteDe = function (el) {
    var t = el.evsBulle || el.getAttribute('title') || el.getAttribute('data-title') || el.getAttribute('tooltip') || ''
    if (!t && el._tippy && el._tippy.props) t = el._tippy.props.content
    if (t && t.nodeType) t = t.textContent
    if (!t && el.matches('button, a, [role=button]')) t = el.getAttribute('aria-label')
    return typeof t === 'string' ? t.replace(/<br\s*\/?>/gi, '\n').trim() : ''
  }
  // Élément à expliquer sous un point : le plus proche qui a un texte, sans sortir de la zone. Entrée : élément touché, zone. Sortie : { el, texte } ou null
  var trouver = function (cible, zone) {
    if (!cible || !cible.closest || !zone.contains(cible) || cible.closest(SANS)) return null
    for (var e = cible; e && e !== zone; e = e.parentElement) {
      // « + » et « − » des réglages : maintenus, ils font défiler la valeur
      if (e.tagName === 'BUTTON' && /^[+−-]$/.test(e.textContent.trim())) return null
      var t = texteDe(e)
      if (t) return { el: e, texte: t }
    }
    return null
  }
  // L'élément réagit-il à un simple appui ? Entrée : élément. Sortie : booléen
  var actif = function (el) { return !!el.closest('button, a, label, summary, [role=button], [onclick]') || getComputedStyle(el).cursor === 'pointer' }

  var cacher = function () { clearTimeout(fin); if (bulle) bulle.style.display = 'none' }
  // Affiche la bulle au-dessus d'un point, dans l'écran, aux couleurs inversées de la zone. Entrée : texte, x et y (haut du doigt ou de l'élément), zone. Sortie : rien
  var montrer = function (texte, x, y, zone) {
    if (!bulle) {
      bulle = document.createElement('div')
      bulle.className = 'evs-bulle-doigt'
      bulle.setAttribute('role', 'tooltip')
      bulle.style.cssText = 'position: fixed; z-index: 2147483000; box-sizing: border-box; width: max-content; max-width: min(300px, 92vw); padding: 8px 12px; border-radius: 8px; font: 600 14px/1.35 system-ui, sans-serif; white-space: pre-line; text-align: center; pointer-events: none; box-shadow: 0 4px 16px rgba(0, 0, 0, .45)'
    }
    // Dans le body, devant tout : la fenêtre ou la tuile peut être rognée ou transformée
    if (bulle.parentNode !== document.body) document.body.appendChild(bulle)
    var encre = getComputedStyle(zone).color, c = (encre.match(/[\d.]+/g) || [255, 255, 255]).map(Number)
    var clair = 0.299 * c[0] + 0.587 * c[1] + 0.114 * c[2] > 140
    bulle.style.background = clair ? 'rgb(240, 240, 240)' : 'rgb(32, 34, 38)'
    bulle.style.color = clair ? 'rgb(24, 26, 30)' : 'rgb(245, 245, 245)'
    bulle.textContent = texte
    bulle.style.display = 'block'
    bulle.style.left = bulle.style.top = '0'
    var l = bulle.offsetWidth, h = bulle.offsetHeight, large = document.documentElement.clientWidth || window.innerWidth
    bulle.style.left = Math.round(Math.max(8, Math.min(large - l - 8, x - l / 2))) + 'px'
    // Pas la place au-dessus (haut de l'écran) : la bulle passe sous le doigt
    bulle.style.top = Math.round(y - h >= 8 ? y - h : y + 100) + 'px'
  }

  // Doigt posé ou glissé : explique ce qui est dessous. Entrée : x, y. Sortie : rien
  var suivre = function (x, y) {
    var r = trouver(document.elementFromPoint(x, y), geste.zone)
    if (r) montrer(r.texte, x, y - 44, geste.zone); else cacher()
  }
  var arreter = function () { clearTimeout(minuterie); minuterie = null; geste = null }

  // Pendant l'appui maintenu, la page ne défile pas sous le doigt : écouteur posé sur la zone, car celui du document freinerait tout le défilement
  var bouger = function (e) {
    if (!geste) return
    var d = e.touches[0]
    if (geste.long) { if (e.cancelable) e.preventDefault(); suivre(d.clientX, d.clientY); return }
    if (e.touches.length > 1 || Math.abs(d.clientX - geste.x) + Math.abs(d.clientY - geste.y) > 10) arreter()
  }
  /** Prépare une zone (tuile ou fenêtre) au geste ; appelée par la tuile, et au premier contact pour une fenêtre. Entrée : élément. Sortie : rien */
  window.eversoloBulles = function (zone) {
    if (zone.evsBulles) return
    zone.evsBulles = true
    zone.addEventListener('touchmove', bouger, { passive: false })
  }

  window.addEventListener('touchstart', function (e) {
    cacher(); arreter()
    var zone = e.touches.length === 1 && e.target.closest ? e.target.closest(ZONES) : null
    if (!zone || zone.classList.contains(COUPE)) return
    window.eversoloBulles(zone)
    var d = e.touches[0], r = trouver(e.target, zone)
    if (!r) return
    geste = { zone: zone, el: r.el, texte: r.texte, x: d.clientX, y: d.clientY, long: false }
    minuterie = setTimeout(function () { if (geste) { geste.long = true; suivre(geste.x, geste.y) } }, ATTENTE)
  }, { capture: true, passive: true })

  window.addEventListener('touchend', function (e) {
    var g = geste
    arreter()
    if (!g) return
    if (g.long) {
      // La bulle était affichée : relever le doigt ne lance rien (ni clic, ni « tap » de Jeedom mobile)
      cacher()
      bloquerJusqua = Date.now() + 500
      if (e.cancelable) e.preventDefault()
      e.stopPropagation()
    } else if (!actif(g.el) && texteDe(g.el)) {
      // Indicateur sans action : simple appui. La bulle de Jeedom ne vient pas en plus
      if (e.cancelable) e.preventDefault()
      var b = g.el.getBoundingClientRect()
      montrer(texteDe(g.el), b.left + b.width / 2, b.top - 8, g.zone)
      fin = setTimeout(cacher, DUREE)
    }
  }, { capture: true, passive: false })
  window.addEventListener('touchcancel', function () { arreter(); cacher() }, true)
  window.addEventListener('scroll', function () { if (!geste) cacher() }, true)
  window.addEventListener('click', function (e) { if (Date.now() < bloquerJusqua) { e.preventDefault(); e.stopImmediatePropagation() } }, true)
  // Menu du navigateur à l'appui long (Android) : il couperait le geste
  window.addEventListener('contextmenu', function (e) { if (geste) e.preventDefault() }, true)

  // Safari : ni loupe, ni sélection de texte, ni aperçu de lien pendant l'appui
  var css = document.createElement('style')
  var tuile = '.evs-carte:not(.' + COUPE + ')', fen = '.evs-fen:not(.' + COUPE + ') '
  css.textContent = '@media (pointer: coarse) { ' + tuile + ', ' + ['button', 'a', '[title]', '[data-title]'].map(function (x) { return fen + x }).join(', ')
    + ' { -webkit-touch-callout: none; -webkit-user-select: none; user-select: none; } ' + tuile + ' input { -webkit-user-select: text; user-select: text; } }'
  document.head.appendChild(css)
})()
