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

// Question posée dans une petite fenêtre du plugin (gros boutons, comme « Redémarrer le lecteur »), à la place des messages du navigateur et de Jeedom.
// Chargé par la page de configuration, et recopié dans les fenêtres de la tuile (eversoloReglages::scriptQuestion). Styles : eversolo.boutons.css (evs-dlg).
;(function () {
  if (window.eversoloDemander) return
  /**
   * Pose une question (ou montre un message) et attend la réponse.
   * @param o objet : dans (fenêtre du plugin, sinon toute la page), titre, texte, note, ok (nom du bouton), icone, danger (bouton rouge),
   *          info (message seul, bouton « Fermer »), saisie (texte de départ du champ), max (longueur du champ), attendu (texte exact à taper)
   * @return promesse : true, ou le texte saisi, si la personne valide ; null si elle annule
   */
  window.eversoloDemander = function (o) {
    return new Promise(function (fin) {
      var el = function (balise, classe, texte) { var x = document.createElement(balise); x.className = classe; if (texte) x.textContent = texte; return x }
      var avant = document.activeElement, enveloppe = o.dans ? null : document.body.appendChild(el('div', 'evs-modale-std evs-fen evs-f-rond'))
      var fond = el('div', 'evs-dlg' + (o.danger ? ' evs-dlg-danger' : '')), corps = fond.appendChild(el('div', 'evs-dlg-corps')), champ = null, ok = null
      // Affichage standard ou page de configuration sous un thème sombre de Jeedom (les templates ont leurs propres couleurs)
      var fenetre = o.dans ? o.dans.closest('.evs-modale-std, .evs-modale') : enveloppe
      var theme = [document.documentElement, document.body].map(function (x) { return (x.getAttribute('data-theme') || '') + ' ' + x.className }).join(' ')
      if (fenetre && fenetre.classList.contains('evs-modale-std') && (/dark/i.test(theme) || fenetre.classList.contains('evs-sombre'))) fond.classList.add('evs-dlg-sombre')
      corps.setAttribute('role', 'alertdialog'); corps.setAttribute('aria-modal', 'true'); corps.setAttribute('aria-label', o.titre || o.texte)
      if (o.titre) corps.appendChild(el('b', 'evs-dlg-titre', o.titre))
      corps.appendChild(el('p', 'evs-dlg-texte', o.texte))
      if (o.note) corps.appendChild(el('p', 'evs-dlg-note', o.note))
      if (o.saisie !== undefined) {
        champ = corps.appendChild(el('input', 'evs-dlg-champ')); champ.type = 'text'; champ.value = o.saisie; champ.autocomplete = 'off'
        champ.setAttribute('data-role', 'none'); champ.setAttribute('aria-label', o.texte); if (o.max) champ.maxLength = o.max
      }
      var choix = corps.appendChild(el('div', 'evs-dlg-choix' + (o.info ? ' evs-dlg-seul' : '')))
      var bouton = function (classe, icone, nom) {
        var b = choix.appendChild(el('button', classe)); b.type = 'button'; b.setAttribute('data-role', 'none')
        b.appendChild(el('i', icone)).setAttribute('aria-hidden', 'true'); b.appendChild(el('span', '', nom)); return b
      }
      if (!o.info) ok = bouton('evs-dlg-ok', o.icone || 'fas fa-check', o.ok || 'Continuer')
      var non = bouton('evs-dlg-non', o.info ? 'fas fa-check' : 'fas fa-times', o.info ? 'Fermer' : 'Annuler')
      // Champ : bouton actif seulement si un texte est saisi (le texte attendu, s'il y en a un)
      var verifier = function () { if (champ) ok.disabled = o.attendu !== undefined ? champ.value.trim() !== o.attendu : !champ.value.trim() }
      var finir = function (reponse) {
        (enveloppe || fond).remove()
        if (avant && document.contains(avant)) avant.focus({ preventScroll: true })
        fin(reponse)
      }
      var valider = function () { if (!ok.disabled) finir(champ ? champ.value.trim() : true) }
      // Rien ne passe à la fenêtre du dessous ; un appui à côté annule
      fond.addEventListener('click', function (e) {
        e.stopPropagation()
        var b = e.target.closest('button')
        if (b === non || e.target === fond) finir(null)
        else if (b && b === ok) valider()
      })
      fond.addEventListener('input', function (e) { e.stopPropagation(); verifier() })
      fond.addEventListener('keydown', function (e) {
        e.stopPropagation()
        if (e.key === 'Escape') { e.preventDefault(); finir(null) }
        else if (e.key === 'Enter' && e.target === champ) { e.preventDefault(); if (!e.isComposing) valider() }
        else if (e.key === 'Tab') {
          // La touche Tab reste dans la question
          var liste = Array.prototype.filter.call(corps.querySelectorAll('input, button'), function (x) { return !x.disabled }), i = liste.indexOf(document.activeElement)
          e.preventDefault(); liste[(i + (e.shiftKey ? liste.length - 1 : 1)) % liste.length].focus()
        }
      })
      verifier();
      (o.dans || enveloppe).appendChild(fond)
      if (champ) { champ.focus(); champ.select() } else non.focus({ preventScroll: true })
    })
  }
})()
