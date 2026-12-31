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


/**
 * Info-bulle de l'heure du réveil sur la tuile : date de la prochaine sonnerie, connue à l'affichage de la tuile, relue
 * quand l'heure change et au survol (les jours ont pu changer, ou le réveil sonner). Fichier recopié dans la tuile : jamais de dièse.
 * Entrée : puce (élément qui montre l'heure), id de l'équipement, texte (nom de la fonction), heure, prochain ({texte, a : heure Unix} ou null).
 */
window.eversoloReveilBulle = function (puce, id, texte, heure, prochain) {
  // Jeedom garde sa propre copie du texte et la remet à chaque survol (heure ancienne vue) : les copies en attribut sont changées,
  // et sa bulle relit le texte à jour chaque fois qu'elle s'ouvre
  var relire = function (bulle) { bulle.setContent(puce.evsReveilBulle) }
  var appliquer = function () {
    var bulle = puce.evsReveilBulle
    puce.setAttribute('aria-label', bulle)
    if (!puce._tippy) { puce.title = bulle; return }
    if (puce._tippy.setProps) {
      puce.removeAttribute('title')
      puce._tippy.setProps({ content: bulle, onTrigger: relire, onShow: relire })
    }
    puce._tippy.setContent(bulle)
  }
  var poser = function (suite) {
    var bulle = suite ? texte + ' : ' + suite : texte, avant = puce.evsReveilBulle || texte
    Array.prototype.slice.call(puce.attributes).forEach(function (a) { if (a.value === avant) puce.setAttribute(a.name, bulle) })
    puce.evsReveilBulle = bulle
    appliquer()
  }
  // Date inconnue ou passée : l'heure seule, en attendant la réponse de Jeedom
  var montrer = function (p) {
    var bon = p && p.texte && p.a * 1000 > Date.now()
    puce.evsReveilA = bon ? p.a * 1000 : 0
    poser(bon ? p.texte : puce.evsReveilHeure)
    return bon
  }
  var lire = function () {
    if (!window.jQuery || !puce.evsReveilHeure) return
    puce.evsReveilLu = Date.now()
    window.jQuery.post('plugins/eversolo/core/ajax/eversolo.ajax.php', { action: 'reveilEtat', id: id }, function (r) {
      if (r && r.state == 'ok' && r.result && r.result.prochain) montrer({ texte: r.result.prochain, a: r.result.prochainA })
    }, 'json')
  }
  puce.evsReveilHeure = heure
  if (!montrer(prochain)) lire()
  if (puce.evsReveil) return
  puce.evsReveil = true
  puce.addEventListener('pointerenter', function () {
    // Bulle créée par Jeedom après la tuile : elle est réglée au premier survol
    appliquer()
    if (puce.evsReveilA && puce.evsReveilA <= Date.now()) montrer(null)
    if (Date.now() - (puce.evsReveilLu || 0) > 10000) lire()
  })
}
