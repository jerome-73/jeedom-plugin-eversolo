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

// Listes à choix des fenêtres du plugin : la liste ouverte est dessinée par le plugin, à la place du menu du navigateur.
// Recopié dans les fenêtres de la tuile (eversoloReglages::scriptMenus). Styles : eversolo.boutons.css (evs-ls).
;(function () {
  if (window.eversoloMenuOuvrir) return
  var ouvert = null // liste affichée : { fermer, placer }
  var el = function (balise, classe, texte) { var x = document.createElement(balise); x.className = classe; if (texte) x.textContent = texte; return x }
  // Texte comparable : sans majuscules ni accents
  var simple = function (t) { return t.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '') }

  /**
   * Zone de l'écran où la liste peut s'afficher (écran sans le clavier du téléphone, réduit à la fenêtre si elle est assez haute).
   * @param m fenêtre du plugin
   * @return objet { l, t, r, b } en pixels
   */
  var zoneVisible = function (m) {
    var v = window.visualViewport, z = v ? { l: v.offsetLeft, t: v.offsetTop, r: v.offsetLeft + v.width, b: v.offsetTop + v.height } : { l: 0, t: 0, r: window.innerWidth, b: window.innerHeight }
    for (var e = m; e && e.nodeType === 1 && e !== document.body && e !== document.documentElement; e = e.parentNode) {
      if (!/(auto|scroll|hidden|clip)/.test(getComputedStyle(e).overflowY)) continue
      var q = e.getBoundingClientRect(), t = Math.max(z.t, q.top), b = Math.min(z.b, q.bottom)
      if (b - t >= 460) { z.t = t; z.b = b }
      z.l = Math.max(z.l, q.left); z.r = Math.min(z.r, q.right)
    }
    return z
  }

  /**
   * Ouvre une liste par-dessus la fenêtre, sous le champ ou le bouton (ou au-dessus s'il manque de place), sans rien décaler.
   * @param m fenêtre du plugin ; cadre élément sous lequel la liste s'affiche ; s champ ou bouton qui reprend le clavier à la fermeture
   * @param nom nom de la liste ; choix tableau de { texte, titre, inactif, cache } ; courant rang du choix en cours ; auChoix fonction(rang), appelée si le choix change
   */
  var ouvrir = function (m, cadre, s, nom, choix, courant, auChoix) {
    if (ouvert) ouvert.fermer()
    if (s.disabled) return
    var liste = el('div', 'evs-ls-menu'), rangs = el('div', 'evs-ls-rangs'), filtre = null, vise = null
    var theme = [document.documentElement, document.body].map(function (x) { return (x.getAttribute('data-theme') || '') + ' ' + x.className }).join(' ')
    if (m.classList.contains('evs-modale-std') && (/dark/i.test(theme) || m.classList.contains('evs-sombre'))) liste.classList.add('evs-ls-sombre')
    rangs.setAttribute('role', 'listbox'); rangs.tabIndex = -1
    rangs.setAttribute('aria-label', nom || '')
    choix.forEach(function (o, i) {
      if (o.cache) return
      var r = rangs.appendChild(el('div', 'evs-ls-rang')); r.id = 'evs-ls-' + i; r.setAttribute('data-evs-ls', i); r.setAttribute('role', 'option')
      r.setAttribute('aria-selected', i === courant ? 'true' : 'false'); if (o.inactif) r.setAttribute('aria-disabled', 'true')
      r.appendChild(el('span', '', o.texte)); if (o.titre) r.title = o.titre
    })
    // Longue liste (pays…) : champ pour la réduire en tapant quelques lettres
    if (rangs.children.length > 15) {
      filtre = liste.appendChild(el('input', 'evs-ls-filtre')); filtre.type = 'text'; filtre.placeholder = 'Filtrer la liste'; filtre.autocomplete = 'off'
      filtre.setAttribute('data-role', 'none'); filtre.setAttribute('aria-label', filtre.placeholder); filtre.setAttribute('autocapitalize', 'off'); filtre.spellcheck = false
    }
    liste.appendChild(rangs)
    var vide = liste.appendChild(el('p', 'evs-ls-vide', 'Aucun choix')); vide.hidden = true

    var possibles = function () { return Array.prototype.filter.call(rangs.children, function (r) { return !r.hidden && !r.hasAttribute('aria-disabled') }) }
    // Rang visé par les flèches du clavier, toujours ramené dans la partie visible de la liste
    var viser = function (r) {
      if (vise) vise.classList.remove('evs-ls-vise')
      vise = r || null
      rangs.removeAttribute('aria-activedescendant')
      if (!vise) return
      vise.classList.add('evs-ls-vise'); rangs.setAttribute('aria-activedescendant', vise.id)
      var haut = vise.offsetTop - rangs.offsetTop
      if (haut < rangs.scrollTop) rangs.scrollTop = haut
      else if (haut + vise.offsetHeight > rangs.scrollTop + rangs.clientHeight) rangs.scrollTop = haut + vise.offsetHeight - rangs.clientHeight
    }
    var placer = function () {
      if (!document.contains(s) || !cadre.getClientRects().length) return fermer()
      var z = zoneVisible(m), c = cadre.getBoundingClientRect(), dessous = z.b - c.bottom - 12, dessus = c.top - z.t - 12
      liste.style.maxHeight = 'none'; liste.style.left = '0px'; liste.style.top = '0px'
      liste.style.minWidth = Math.min(c.width, z.r - z.l - 16) + 'px'; liste.style.maxWidth = Math.min(Math.max(c.width, 340), z.r - z.l - 16) + 'px'
      var voulu = Math.min(liste.offsetHeight, 420), bas = voulu <= dessous || dessous >= dessus, h = Math.min(voulu, Math.max(120, bas ? dessous : dessus))
      liste.style.maxHeight = h + 'px'
      // L'origine d'un élément fixe n'est pas toujours le coin de l'écran (fenêtre déplacée par une transformation) : elle est mesurée
      var o = liste.getBoundingClientRect()
      liste.style.left = Math.max(z.l + 8, Math.min(c.left, z.r - 8 - o.width)) - o.left + 'px'
      liste.style.top = (bas ? c.bottom + 4 : c.top - 4 - o.height) - o.top + 'px'
    }
    var fermer = function (rendre) {
      liste.remove(); s.removeAttribute('data-evs-ls-ouvert'); ouvert = null
      if (s.hasAttribute('aria-expanded')) s.setAttribute('aria-expanded', 'false')
      window.removeEventListener('scroll', suivre, true); window.removeEventListener('resize', placer)
      if (window.visualViewport) window.visualViewport.removeEventListener('resize', placer)
      document.removeEventListener('click', dehors, true); document.removeEventListener('keydown', touche, true)
      if (rendre === true && document.contains(s)) s.focus({ preventScroll: true })
    }
    var suivre = function (e) { if (!liste.contains(e.target)) placer() }
    var choisir = function (r) {
      if (!r || r.hasAttribute('aria-disabled')) return
      var i = parseInt(r.getAttribute('data-evs-ls'), 10)
      fermer(true)
      if (i !== courant) auChoix(i)
    }
    // Un appui ailleurs dans la fenêtre ferme la liste, sans rien lancer d'autre
    var dehors = function (e) {
      if (liste.contains(e.target)) return
      if (m.contains(e.target)) { e.preventDefault(); e.stopPropagation() }
      fermer()
    }
    var tape = '', heure = 0
    var touche = function (e) {
      if (e.isComposing) return
      var l = possibles(), i = l.indexOf(vise), pas = { ArrowDown: 1, ArrowUp: -1, PageDown: 8, PageUp: -8 }[e.key]
      if (e.key === 'Escape') fermer(true)
      else if (e.key === 'Tab') { fermer(true); return }
      else if (e.key === 'Enter' || (e.key === ' ' && !filtre)) choisir(vise)
      else if (pas) viser(l[Math.max(0, Math.min(l.length - 1, i < 0 ? 0 : i + pas))])
      else if (!filtre && (e.key === 'Home' || e.key === 'End')) viser(l[e.key === 'Home' ? 0 : l.length - 1])
      else if (!filtre && e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
        // Premières lettres d'un choix : la liste y va
        tape = Date.now() - heure < 800 ? tape + e.key : e.key; heure = Date.now()
        viser(l.filter(function (r) { return simple(r.textContent).indexOf(simple(tape)) === 0 })[0] || vise)
      } else { if (filtre && e.target !== filtre && e.key.length === 1) filtre.focus(); e.stopPropagation(); return }
      e.preventDefault(); e.stopPropagation()
    }
    rangs.addEventListener('click', function (e) { e.stopPropagation(); choisir(e.target.closest('.evs-ls-rang')) })
    if (filtre) filtre.addEventListener('input', function (e) {
      e.stopPropagation()
      var t = simple(filtre.value.trim())
      Array.prototype.forEach.call(rangs.children, function (r) { r.hidden = t !== '' && simple(r.textContent).indexOf(t) < 0 })
      vide.hidden = possibles().length > 0; viser(possibles()[0]); placer()
    })

    m.appendChild(liste); s.setAttribute('data-evs-ls-ouvert', '')
    if (s.hasAttribute('aria-expanded')) s.setAttribute('aria-expanded', 'true')
    ouvert = { fermer: fermer }
    placer()
    window.addEventListener('scroll', suivre, true); window.addEventListener('resize', placer)
    if (window.visualViewport) window.visualViewport.addEventListener('resize', placer)
    document.addEventListener('click', dehors, true); document.addEventListener('keydown', touche, true)
    viser(rangs.querySelector('[aria-selected="true"]'));
    // Sur un écran tactile, le clavier ne s'ouvre que si on touche le champ de filtre
    (filtre && !window.matchMedia('(pointer: coarse)').matches ? filtre : rangs).focus({ preventScroll: true })
  }

  /**
   * Ouvre la liste d'un champ à choix ; le choix est rendu au champ, qui le signale comme d'habitude (input, change).
   * @param m fenêtre du plugin ; cadre élément evs-ls qui entoure le champ ; s champ à choix (select)
   */
  var ouvrirChamp = function (m, cadre, s) {
    var nom = cadre.querySelector('span')
    var choix = Array.prototype.map.call(s.options, function (o) { return { texte: o.textContent, titre: o.title, inactif: o.disabled, cache: o.hidden } })
    ouvrir(m, cadre, s, s.getAttribute('aria-label') || (nom ? nom.textContent : ''), choix, s.selectedIndex, function (i) {
      s.selectedIndex = i
      s.dispatchEvent(new Event('input', { bubbles: true })); s.dispatchEvent(new Event('change', { bubbles: true }))
    })
  }

  /**
   * Liste d'un bouton (réglages avancés) : même liste que les champs à choix ; un second appui sur le bouton la ferme.
   * @param m fenêtre du plugin ; bouton ; nom de la liste ; choix tableau de { texte } ; courant rang en cours (-1 : aucun) ; auChoix fonction(rang)
   */
  window.eversoloMenuOuvrir = function (m, bouton, nom, choix, courant, auChoix) { ouvrir(m, bouton, bouton, nom, choix, courant, auChoix) }

  /** Ferme la liste ouverte, s'il y en a une (touche Échap, voir eversolo.echap.js) ; @return vrai si une liste était ouverte */
  window.eversoloMenuFermer = function () { if (!ouvert) return false; ouvert.fermer(true); return true }

  /**
   * Remplace le menu du navigateur dans une fenêtre du plugin, pour tous les champs à choix placés dans un élément evs-ls.
   * @param m fenêtre du plugin (la classe evs-ls-js rend le champ insensible au pointeur : le clic arrive sur l'élément evs-ls)
   */
  window.eversoloMenus = function (m) {
    m.classList.add('evs-ls-js')
    var champ = function (cible) { var c = cible.closest && cible.closest('.evs-ls'); return c && m.contains(c) ? c : null }
    m.addEventListener('click', function (e) {
      var c = champ(e.target), s = c && c.querySelector('select')
      if (!s) return
      e.preventDefault(); e.stopPropagation(); ouvrirChamp(m, c, s)
    }, true)
    m.addEventListener('keydown', function (e) {
      if (e.target.tagName !== 'SELECT' || [' ', 'Enter', 'ArrowDown', 'ArrowUp'].indexOf(e.key) < 0 || !champ(e.target)) return
      e.preventDefault(); e.stopPropagation(); ouvrirChamp(m, champ(e.target), e.target)
    }, true)
  }
})()
