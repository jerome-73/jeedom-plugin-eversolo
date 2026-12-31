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


// Outils des styles et scripts communs (eversoloCommun) : préchargement, et tailles de la tuile dans un navigateur ancien.
;(function () {
  var C = window.eversoloCommun
  if (!C || C.prevoir) return

  /** Charge une partie commune sans attendre, peu après l'affichage : la première fenêtre s'ouvre alors sans délai ; @param partie voir eversoloCommun::PARTIES */
  C.prevoir = function (partie) {
    setTimeout(function () {
      if (C.parties[partie]) return
      var x = new XMLHttpRequest()
      x.open('GET', 'plugins/eversolo/core/ajax/eversolo.ajax.php?action=commun&partie=' + partie + '&v=' + C.version)
      x.onload = function () {
        if (C.parties[partie] || window.eversoloCommun !== C || x.status !== 200 || x.responseText.indexOf('/* eversolo') !== 0) return
        var s = document.createElement('script')
        s.text = x.responseText
        document.head.appendChild(s).remove()
      }
      x.send()
    }, 500)
  }

  /** Vrai si le navigateur connaît les container queries (Chrome 105, Safari 16, Firefox 110) */
  C.conteneurs = function () {
    try { return !!(window.CSS && CSS.supports && CSS.supports('container-type', 'inline-size')) } catch (e) { return false }
  }
  if (C.conteneurs()) return

  /**
   * Plusieurs tuiles de largeurs différentes : les règles « @container » d'une tuile ne valent que pour elle, sans changer leur priorité (:where).
   * Entrées : le style, l'identifiant de la tuile. Sortie : le style.
   */
  var reserver = function (css, uid) {
    var pour = ':where([data-eqLogic_uid="' + uid + '"], [data-eqLogic_uid="' + uid + '"] *)', sortie = '', reste = css.replace(/\/\*[\s\S]*?\*\//g, ''), debut
    while ((debut = reste.indexOf('@container')) >= 0) {
      var i = reste.indexOf('{', debut) + 1, fin = i
      for (var ouvertes = 1; ouvertes && fin < reste.length; fin++) ouvertes += reste[fin] === '{' ? 1 : reste[fin] === '}' ? -1 : 0
      sortie += reste.slice(0, i) + reste.slice(i, fin).replace(/[^{}]+\{/g, function (choix) {
        return choix.split(',').map(function (c) { return c.replace(/\.evs-[\w-]+/, function (classe) { return classe + pour }) }).join(',')
      })
      reste = reste.slice(fin)
    }
    return sortie + reste
  }

  /**
   * Navigateur sans container queries : les règles « @container » suivent la largeur mesurée ici, recalculées quand elle change.
   * @param balise balise de style de la tuile ou de la fenêtre ; css son contenu
   */
  C.poser = function (balise, css) {
    if (!/@container|cqw/.test(css)) { balise.textContent = css; return }
    var hote = balise.parentNode, tuile = hote.closest && hote.closest('.evs-tuile'), avant = null, observe = null
    if (tuile) css = reserver(css, tuile.getAttribute('data-eqLogic_uid'))
    var ecrire = function () {
      var boite = tuile ? hote.querySelector('.evs-carte') : hote.querySelector('.evs-reg:not(.evs-reg-hors)'), largeur = 0
      if (boite) { var st = getComputedStyle(boite); largeur = boite.clientWidth - (parseFloat(st.paddingLeft) || 0) - (parseFloat(st.paddingRight) || 0) }
      if (largeur !== avant) {
        avant = largeur
        balise.textContent = css.replace(/@container \w+ ([^{]+)\{/g, function (_, condition) {
          var vrai = largeur > 0
          condition.replace(/(min|max)-width:\s*([\d.]+)px/g, function (_, sens, seuil) { if (sens === 'min' ? largeur < seuil : largeur > seuil) vrai = false })
          return vrai ? '@media all {' : '@media not all {'
        }).replace(/([\d.]+)cqw/g, function (_, n) { return (n * largeur / 100).toFixed(2) + 'px' })
      }
      return boite
    }
    ecrire()
    var boite = ecrire()
    if (!boite || !window.ResizeObserver) return
    observe = new ResizeObserver(function () { if (document.body.contains(balise)) ecrire(); else observe.disconnect() })
    observe.observe(boite)
  }
})()
