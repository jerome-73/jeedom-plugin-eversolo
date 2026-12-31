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
 * Tuile du plugin : boutons, affichage des valeurs, plein écran et tuile compacte. Chargé une fois par page (eversoloCommun), appelé par chaque tuile.
 * @param uid identifiant de la tuile posé par Jeedom ; D données du lecteur (eversolo::toHtml)
 */
window.eversoloCommun.dessiner = function (uid, D) {
  var racine = document.querySelector('.eqLogic[data-eqLogic_uid="' + uid + '"]')
  if (!racine) return
  var T = {
    lecture: '{{Lecture}}', pause: '{{Pause}}',
    couper: '{{Couper le son}}', remettre: '{{Remettre le son}}',
    tempsBascule: '{{Temps écoulé / temps restant (clic pour changer)}}',
    fonduTitre: '{{Fondu de volume entre les pistes}}', redemarrerTitre: '{{Redémarrer le lecteur}}', playlistAjoutTitre: '{{Ajouter à une playlist de l\'appareil}}', playlistRefus: '{{%s : pas d\'ajout à une playlist de l\'appareil, comme dans l\'application Eversolo. Le cœur garde ce titre dans vos favoris.}}', fonduOn: '{{Fondu de volume entre les pistes : activé (clic : choisir)}}', fonduOff: '{{Fondu de volume entre les pistes : désactivé (clic : choisir)}}',
    plein: '{{Afficher en plein écran}}', quitter: '{{Quitter le plein écran}}',
    eteindre: '{{Éteindre le lecteur}}', allumer: '{{Allumer le lecteur}}',
    ecranOff: '{{Éteindre l\'écran du lecteur}}', ecranOn: '{{Allumer l\'écran du lecteur}}', ecranFige: '{{Écran du lecteur (lecture seule : voir « Accès aux réglages » dans la page de l\'équipement)}}', ecranEteint: '{{Écran éteint}}', pleinEcran: '{{plein écran}}',
    dspOn: '{{DSP actif}}', dspOff: '{{DSP désactivé}}', caissonOn: '{{Caisson de basses actif}}', caissonOff: '{{Caisson de basses désactivé}}', eqOn: '{{Égaliseur actif}}', eqOff: '{{Égaliseur désactivé}}', styleOn: '{{Style sonore actif}}', styleOff: '{{Style sonore désactivé}}',
    services: '{{Streaming}}', categories: { applis: '{{Applications du lecteur}}', connect: '{{Lecture depuis le téléphone}}', cloud: '{{Serveurs de musique}}' },
    paroles: '{{Paroles du titre en cours}}', parolesChercher: '{{Chercher les paroles du titre en cours}}',
    recepteurLecture: '{{Lecture depuis le téléphone}}', recepteurAttente: '{{Choisir « %s » sur le téléphone}}', recepteurCloud: '{{Lancer la musique dans l\'appli Eversolo}}', recepteurTransport: '{{La lecture se commande depuis le téléphone}}', recepteurTransportCloud: '{{La lecture se lance dans l\'appli Eversolo}}',
    entreeLecture: '{{Son de l\'appareil branché}}', entreeBluetooth: '{{Lancer la musique sur le téléphone}}', entreeTransport: '{{La lecture se commande sur l\'appareil branché}}',
    appliOuverte: '{{Application ouverte sur l\'écran du lecteur}}', appliLecture: '{{Lecture depuis l\'application}}',
    modeSansEffet: '{{Mode de lecture : sans effet pendant une radio, un podcast, une application ou une lecture depuis le téléphone}}',
    precedent: '{{Précédent}}', suivant: '{{Suivant}}', radiosTitre: '{{Radios}}', podcastsTitre: '{{Podcasts}}', volumeAppui: '{{Contour : cliquer pour aller à ce volume (montée à 75 % au plus), maintenir et glisser pour le régler. Centre : couper ou remettre le son}}', sonCoupe: '{{Son coupé}}', volumeSeul: '{{Contour : cliquer pour aller à ce volume (montée à 75 % au plus), maintenir et glisser pour le régler}}', servicesTitre: '{{Services de streaming}}',
    ecranTitre: '{{Mode d\'affichage de l\'écran}}', entreeTitre: '{{Choisir l\'entrée}}', sortieTitre: '{{Choisir la sortie}}',
    actuelle: '{{actuellement}}', enCours: '{{en cours}}',
    redemarrer: '{{Redémarrer le lecteur ? La lecture s\'arrête pendant environ une minute.}}', modeTitre: '{{Mode de lecture}}', reveil: '{{Réveil progressif}}',
    sansAllumage: '{{Allumage à distance impossible : utilisez « Tester la connexion » quand le lecteur est allumé}}',
    sansAllumageWifi: '{{Lecteur en Wi-Fi : saisissez une commande d\'allumage secondaire dans les paramètres de l\'équipement}}',
    // Radio et lecteur bloqué
    eteintCourt: '{{Éteint}}',
    favoriAjouter: '{{Ajouter ce titre aux favoris}}', favoriRetirer: '{{Retirer ce titre des favoris}}', favoriLecture: '{{Favori du lecteur (lecture seule : voir « Accès aux réglages » dans la page de l\'équipement)}}',
    progression: '{{Cliquer ou glisser pour se déplacer dans le morceau}}', progressionBluetooth: '{{En Bluetooth, le déplacement dans le morceau se fait sur le téléphone}}',
    progressionAilleurs: '{{Le déplacement dans le morceau se fait sur l\'appareil qui envoie la musique}}', progressionFixe: '{{Avancement du morceau, sans déplacement possible}}', progressionDirect: '{{Radio en direct, sans déplacement possible}}', direct: '{{Direct}}', ecoute: '{{Temps d\'écoute de la station}}', stop: '{{Stop}}',
    bloqueAide: '{{Certains flux (HLS, m3u8, ex. France Info) bloquent le lecteur : le son continue, mais il ne donne plus son état. Pour débloquer : Stop, Suivant ou une autre source. En dernier recours, bouton Redémarrer.}}'
  }

  /* ---------- Outils ---------- */
  var carte = racine.querySelector('.evs-carte')
  // Ce que la tuile surveille hors d'elle-même (page, fenêtre, taille), à arrêter quand elle est redessinée sur place
  var surveillances = []
  var ecouter = function (cible, type, f) { cible.addEventListener(type, f); surveillances.push(function () { cible.removeEventListener(type, f) }) }
  var surveillerTaille = function (el, f) { if (window.ResizeObserver) { try { var o = new ResizeObserver(f); o.observe(el); surveillances.push(function () { o.disconnect() }) } catch (e) {} } }
  // La carte porte aussi les classes du style pour garder ses couleurs en plein écran
  carte.classList.add('evs-tuile', 'evs-' + D.style, 'evs-c-' + D.couleur)
  // La carte reprend les classes du template (variables CSS, variante) pour les garder en plein écran
  Array.prototype.forEach.call(racine.classList, function (c) { if (/^evs-((t|v)-[a-z0-9_-]+|tpl|mini)$/.test(c)) carte.classList.add(c) })
  // Option d'équipement « Afficher la pochette » : 0 jamais (mini-tuile et tuile compacte comprises), 1 tuile normale seulement, 2 aussi en petit sur la mini-tuile
  if (D.pochette === 0) carte.classList.add('evs-sans-pochette-tuile')
  if (D.pochette === 2) carte.classList.add('evs-mini-poch')
  var $ = function (sel) { return carte.querySelector(sel) }
  // Icône du sprite du plugin (evs-…), dessinée dans un élément [data-evs-ico]
  /* ---------- Icônes du template (tracé au trait + cadre propres à chaque template) ---------- */
  var TPL = D.template && D.template.icones ? D.template : null
  // Texte des boutons du haut (Écran, Entrée, Sortie) : retiré dès qu'il serait coupé, comme sur une seule ligne
  var ajustLib = 0
  function ajusterLibelles () {
    ajustLib = 0
    carte.classList.remove('evs-lib-auto-off')
    if (carte.clientWidth >= 740) return
    var coupe = false
    Array.prototype.forEach.call(carte.querySelectorAll('.evs-reglage small'), function (e) { if (e.offsetParent && e.textContent && e.scrollWidth > e.clientWidth + 1) coupe = true })
    var rg = carte.querySelector('.evs-reglages')
    if (rg && rg.scrollWidth > rg.clientWidth + 1) coupe = true
    if (coupe) carte.classList.add('evs-lib-auto-off')
  }
  // Barre d'information sur une seule ligne (téléphone ; partout) : resserrée par étapes tant qu'elle ne tient pas, l'afficheur gardant sa taille
  function ajusterEtats () {
    var barre = carte.querySelector('.evs-etats'), droite = barre && barre.querySelector('.evs-etats-droite')
    // Mesure sans rien comprimer (evs-etats-mesure) : trop long dès que le groupe de droite sort de la marge, même d'une fraction de pixel (le format perdrait une lettre)
    var trop = function () { return droite.getBoundingClientRect().right > barre.getBoundingClientRect().right - parseFloat(getComputedStyle(barre).paddingRight) + 0.1 }
    ;[1, 2, 3, 4].forEach(function (n) { carte.classList.remove('evs-etats-' + n) })
    if (!barre || !barre.getClientRects().length) return
    carte.classList.add('evs-etats-mesure')
    for (var n = 1; n <= 4 && trop(); n++) carte.classList.add('evs-etats-' + n)
    carte.classList.remove('evs-etats-mesure')
  }
  // Pochette jamais plus haute que la place laissée par la tuile, sinon son haut, son bas et le logo du récepteur seraient coupés
  function ajusterPochette () {
    var corps = carte.querySelector('.evs-corps'), poch = corps && corps.querySelector('.evs-pochette')
    if (!poch) return
    poch.classList.remove('evs-poch-basse', 'evs-poch-haut'); poch.style.height = ''
    var haut = poch.offsetHeight
    if (!haut || carte.classList.contains('evs-plein')) return
    // Commandes sur une ligne (evs-r-rang, tuile large et basse) : pochette carrée, de la hauteur libre
    if (carte.classList.contains('evs-r-rang') && carte.clientWidth >= 600) {
      carte.style.setProperty('--evs-cote', Math.round(Math.max(40, Math.min(corps.clientHeight - 12, carte.clientWidth * (carte.clientWidth < 760 ? 0.17 : 0.32), 380))) + 'px')
      return
    }
    var st = getComputedStyle(corps), marge = getComputedStyle(poch), libre = Math.floor(corps.clientHeight - parseFloat(st.paddingTop) - parseFloat(st.paddingBottom))
    if (haut + parseFloat(marge.marginTop) + parseFloat(marge.marginBottom) <= libre + 1) return
    // Marges du template d'abord retirées en haut et en bas, puis hauteur réduite
    poch.style.height = Math.min(haut, Math.max(96, libre)) + 'px'; poch.classList.add('evs-poch-basse')
    if (corps.scrollHeight > corps.clientHeight + 1) poch.classList.add('evs-poch-haut')
  }
  // Tuile plus basse que son contenu : les éléments s'effacent un par un, du moins utile au plus utile, jamais lecture, volume ni titre. D'abord les commandes
  // sur une ligne, puis icônes du haut, barre d'information, boutons Playlists et services, caractéristiques, en-tête en colonne, tout sur une ligne, enfin le temps.
  // Ce qui tient encore à la fin revient. Aucun effet en plein écran, sur la mini-tuile, la tuile compacte ou une tuile à sa hauteur naturelle. Entrée et sortie : rien.
  var RETRAITS = ['rang', 'haut', 'bas', 'puces', 'carac', 'cote', 'ligne', 'temps']
  function ajusterHauteur () {
    var corps = carte.querySelector('.evs-corps'), poser = function (c, oui) { carte.classList.toggle('evs-r-' + c, oui) }
    RETRAITS.concat('seul').forEach(function (c) { poser(c, false) })
    if (!corps || !carte.clientHeight || ['evs-plein', 'evs-mini', 'evs-compact'].some(function (c) { return carte.classList.contains(c) })) return
    ajusterPochette()
    var trop = function () { return corps.scrollHeight > corps.clientHeight + 1 }
    if (!trop()) return
    carte.classList.add('evs-mesure')
    for (var n = 0; n < RETRAITS.length && trop(); n++) {
      poser(RETRAITS[n], true)
      // Commandes sur une ligne : la colonne du titre change de largeur, donc ses boutons aussi
      if (!n) { ajusterPochette(); ajusterPuces() }
    }
    ;['temps', 'carac', 'puces', 'bas', 'haut'].forEach(function (c) {
      if (RETRAITS.indexOf(c) >= n || (n > 5 && (c === 'bas' || c === 'haut' || c === 'puces'))) return
      poser(c, false)
      if (trop()) poser(c, true)
    })
    var tete = carte.querySelector('.evs-entete')
    if (n > 5) poser('seul', tete.scrollHeight > carte.clientHeight + 1)
    carte.classList.remove('evs-mesure')
    // Pochette et boutons à leur taille finale : un dernier retrait si une ligne s'est pliée
    ajusterPochette(); ajusterPuces()
    RETRAITS.forEach(function (c) {
      if (carte.classList.contains('evs-r-' + c) || !trop()) return
      poser(c, true); ajusterPochette(); ajusterPuces()
    })
  }
  function planifierLibelles () { if (!ajustLib) ajustLib = requestAnimationFrame(function () { ajusterLibelles(); ajusterEtats(); ajusterHauteur() }) }
  // Boutons sous la barre de temps : texte normal, puis resserré, puis icônes seules, dès qu'une rangée ne tient pas sur une ligne ;
  // bouton Paroles à droite du titre : texte et icône, icône seule si les noms seraient coupés, puis en plus petit sur la ligne des caractéristiques
  var ajustPuces = 0
  function ajusterPuces () {
    ajustPuces = 0
    if (carte.classList.contains('evs-compact') || carte.classList.contains('evs-mini')) return
    var rangees = Array.prototype.slice.call(carte.querySelectorAll('.evs-rangee:not([hidden])'))
    // Une rangée est trop large si son dernier bouton n'est pas sur la même ligne que le premier
    var deborde = function () {
      return rangees.some(function (r) {
        var b = r.querySelectorAll('.evs-puce:not([hidden])')
        return b.length > 1 && b[b.length - 1].offsetTop > b[0].offsetTop + 8
      })
    }
    carte.classList.remove('evs-puces-serre', 'evs-puces-ico', 'evs-puces-suite')
    // Sous 600 px, la feuille de style passe déjà aux icônes seules, sans rangées
    if (carte.clientWidth >= 600 && deborde()) {
      carte.classList.add('evs-puces-serre')
      if (deborde()) { carte.classList.remove('evs-puces-serre'); carte.classList.add('evs-puces-ico') }
      if (deborde()) carte.classList.add('evs-puces-suite')
    }
    var par = $('[data-evs-liste="paroles"]'), tp = $('.evs-tp'), ligne = $('.evs-carac-ligne')
    if (!par || !tp || !ligne) return
    var place = tp.clientWidth
    ligne.classList.toggle('evs-carac-serre', place < 190)
    if (par.hidden) return
    var coupe = function () {
      return Array.prototype.some.call(tp.querySelectorAll('.evs-titre, .evs-artiste'), function (e) { return e.scrollWidth > e.clientWidth + 1 })
    }
    var forme = function (classe, parent) {
      if (par.parentNode !== parent) parent.appendChild(par)
      par.classList.remove('evs-par-ico', 'evs-par-mini')
      if (classe) par.classList.add(classe)
    }
    if (place < 190) return forme('evs-par-mini', ligne)
    forme('', tp)
    if (carte.clientWidth < 600 || place < 300 || (place < 420 && coupe())) forme('evs-par-ico', tp)
  }
  function planifierPuces () { if (!ajustPuces) ajustPuces = requestAnimationFrame(function () { ajusterPuces(); ajusterHauteur() }) }
  if (window.ResizeObserver) new ResizeObserver(function () { ajusterPochette(); planifierLibelles(); planifierPuces() }).observe(carte)
  // La place change aussi sans que la tuile change de taille : barre du bas, en-tête sur une ou deux lignes
  surveillerTaille(carte.querySelector('.evs-corps'), ajusterPochette)
  if (window.MutationObserver) { var rgl = carte.querySelector('.evs-reglages'); if (rgl) new MutationObserver(planifierLibelles).observe(rgl, { childList: true, subtree: true, characterData: true }) }
  if (window.MutationObserver) new MutationObserver(planifierLibelles).observe(carte.querySelector('.evs-etats'), { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['hidden'] })
  planifierLibelles()
  // Les polices du template arrivent parfois après le premier calcul, et un texte plus large serait coupé
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(planifierLibelles)
  // Option « Texte des boutons du haut » (template seulement) : auto = selon la largeur de la tuile, jamais = icônes seules
  if (TPL && D.template.libelles === 'jamais') carte.classList.add('evs-sans-lib')
  var TRACES = {
    input: 'M3 12h10M9 8l4 4-4 4M13 4h7v16h-7', output: 'M10 12h11M17 8l4 4-4 4M10 4H4v16h6',
    advanced: 'M4 7h9M17 7h3M13 4.5v5M4 17h3M11 17h9M7 14.5v5', dsp: 'M4 10v4M7.5 7v10M12 4v16M16.5 7v10M20 10v4',
    subwoofer: 'M5 3h14v18H5zM12 15m-3.6 0a3.6 3.6 0 107.2 0a3.6 3.6 0 10-7.2 0M12 7.2m-1.1 0a1.1 1.1 0 102.2 0a1.1 1.1 0 10-2.2 0',
    radio: 'M3 9h18v11H3zM7 9l11-5M8 14.5m-1.6 0a1.6 1.6 0 103.2 0a1.6 1.6 0 10-3.2 0M13 13h5M13 16h5',
    volume: 'M4 9h4l5-4v14l-5-4H4zM16 9a4 4 0 010 6M18.5 6.5a8 8 0 010 11',
    mute: 'M4 9h4l5-4v14l-5-4H4zM16.5 9.5l5 5M21.5 9.5l-5 5',
    fade_out: 'M3 6h6l6 12h6', fade_in: 'M3 18h6l6-12h6', fade_both: 'M2 7h4l3 10h6l3-10h4',
    fade_out_off: 'M3 6h6l6 12h6M4 4l16 16', fade_in_off: 'M3 18h6l6-12h6M4 4l16 16', fade_both_off: 'M2 7h4l3 10h6l3-10h4M4 4l16 16',
    restart: 'M20 12a8 8 0 11-2.6-5.9M20 4v5h-5', standby: 'M20 14.5A8 8 0 019.5 4a8 8 0 1010.5 10.5z',
    light: 'M9 18h6M10 21h4M12 3a6 6 0 00-3.5 10.9V16h7v-2.1A6 6 0 0012 3z', fullscreen: 'M4 9V4h5M15 4h5v5M20 15v5h-5M9 20H4v-5',
    fullscreen_exit: 'M9 4v5H4M20 9h-5V4M15 20v-5h5M4 15h5v5',
    equalizer: 'M5 20v-8M12 20V4M19 20V9', sound_style: 'M2 12c2.5-8 5-8 7.5 0s5 8 7.5 0c1.2-3.8 2.6-5 5-5',
    power: 'M12 3v8M7 6.5a8 8 0 1010 0', screen: 'M3 4h18v12H3zM8 20h8M12 16v4'
  }
  // Cadres (grille 48) ; couleurs par variables CSS du template pour suivre la variante claire/sombre
  var A = 'var(--evs-accent)', L = 'var(--evs-bouton-ligne)', F = 'var(--evs-barre)'
  var CADRES = {
    none: '',
    ring: '<circle cx="24" cy="24" r="21" fill="none" stroke="' + A + '" stroke-width="1.2"/><circle cx="24" cy="24" r="18" fill="none" stroke="' + L + '"/>',
    sq2: '<rect x="3" y="3" width="42" height="42" rx="4" fill="none" stroke="' + A + '" stroke-width="1"/><rect x="6" y="6" width="36" height="36" rx="2" fill="none" stroke="' + A + '" stroke-width=".6" opacity=".6"/>',
    plate: '<rect x="2" y="2" width="44" height="44" rx="3" fill="' + F + '" stroke="' + L + '" stroke-width="1.5"/><circle cx="6" cy="6" r="1.2" fill="' + L + '"/><circle cx="42" cy="6" r="1.2" fill="' + L + '"/><circle cx="6" cy="42" r="1.2" fill="' + L + '"/><circle cx="42" cy="42" r="1.2" fill="' + L + '"/>',
    arch: '<path d="M7 41V25a17 17 0 0134 0v16a2.5 2.5 0 01-2.5 2.5h-29A2.5 2.5 0 017 41z" fill="' + A + '" fill-opacity=".1" stroke="' + A + '" stroke-width="1.4" stroke-linejoin="round"/>',
    dial: (function () { var t = ''; for (var i = 0; i < 15; i++) t += '<line x1="24" y1="2.5" x2="24" y2="' + (i % 3 ? 5 : 7) + '" stroke="' + A + '" stroke-width="1" transform="rotate(' + (i * 15 - 105) + ' 24 24)"/>'; return t })(),
    rack: '<rect x="3" y="3" width="42" height="42" rx="3" fill="' + F + '" stroke="' + L + '" stroke-width="1.5"/><rect x="3" y="3" width="42" height="7" fill="' + L + '"/><circle cx="8" cy="6.5" r="1.4" fill="' + F + '"/><circle cx="40" cy="6.5" r="1.4" fill="' + F + '"/><rect x="14" y="5" width="20" height="3" rx="1" fill="' + A + '"/>',
    glass: '<circle cx="24" cy="24" r="21" fill="' + A + '" fill-opacity=".14"/><circle cx="24" cy="24" r="21" fill="none" stroke="' + A + '" stroke-opacity=".5"/>',
    deco: '<path d="M14 3h20l11 11v20L34 45H14L3 34V14z" fill="none" stroke="' + A + '" stroke-width="1"/><path d="M15.5 6.5h17l9 9v17l-9 9h-17l-9-9v-17z" fill="none" stroke="' + A + '" stroke-width=".5" opacity=".7"/>',
    bar: '<rect x="10" y="43" width="28" height="3" fill="' + A + '"/>'
  }
  // Icônes fournies par un template importé (les autres emplacements gardent le tracé du moteur, dans le style du template)
  var IMPORTES = ['input', 'output', 'advanced', 'dsp', 'equalizer', 'subwoofer', 'play_mode', 'services', 'radio', 'volume', 'power', 'screen']
  var cacheSvgPerso = {}
  // Dessin d'une icône du template dans el (.evs-svg) ; avecCadre : cadre du template (boutons de l'en-tête), sinon glyphe seul
  var tplDessiner = function (el, slot, avecCadre) {
    var st = TPL.icones
    var cle = slot + (avecCadre ? '+' : '')
    if (el.getAttribute('data-evs-tpl') === cle) return
    el.setAttribute('data-evs-tpl', cle)
    el.classList.add('evs-tplico')
    el.classList.toggle('evs-cadre', !!avecCadre)
    var bouton = el.closest('button')
    if (bouton && avecCadre) bouton.classList.add('evs-tpl-cadre')
    var vb = avecCadre ? '0 0 48 48' : '0 0 24 24'
    var NS = 'http://www.w3.org/2000/svg'
    var svg = document.createElementNS(NS, 'svg')
    svg.setAttribute('viewBox', vb); svg.setAttribute('aria-hidden', 'true'); svg.setAttribute('focusable', 'false')
    if (avecCadre && CADRES[st.cadre]) svg.innerHTML = CADRES[st.cadre]
    var g = document.createElementNS(NS, 'g')
    if (avecCadre) g.setAttribute('transform', st.cadre === 'arch' ? 'translate(13 15) scale(.92)' : 'translate(12 12)')
    g.setAttribute('stroke', st.traitAccent ? 'var(--evs-accent)' : 'currentColor')
    g.setAttribute('stroke-width', st.trait); g.setAttribute('stroke-linecap', st.cap); g.setAttribute('stroke-linejoin', st.cap === 'round' ? 'round' : 'miter')
    g.setAttribute('fill', st.remplissage > 0 ? 'var(--evs-accent)' : 'none'); if (st.remplissage > 0) g.setAttribute('fill-opacity', st.remplissage)
    if (st.halo) g.setAttribute('style', 'filter:drop-shadow(0 0 2px var(--evs-accent))')
    svg.appendChild(g)
    el.textContent = ''
    el.appendChild(svg)
    if (D.template.iconesPerso && IMPORTES.indexOf(slot) >= 0) {
      // Template importé : ses propres SVG (déjà contrôlés à l'import), chargés une fois
      var url = D.template.iconesPerso + slot + '.svg' + (D.template.iconesVersion ? '?v=' + D.template.iconesVersion : '')
      cacheSvgPerso[url] = cacheSvgPerso[url] || fetch(url).then(function (r) { return r.text() })
      cacheSvgPerso[url].then(function (txt) {
        var doc = new DOMParser().parseFromString(txt, 'image/svg+xml')
        var racineSvg = doc.documentElement
        if (!racineSvg || racineSvg.nodeName !== 'svg') return
        while (g.firstChild) g.removeChild(g.firstChild)
        Array.prototype.forEach.call(racineSvg.childNodes, function (n) { g.appendChild(document.importNode(n, true)) })
      })
    } else {
      var p = document.createElementNS(NS, 'path')
      p.setAttribute('d', TRACES[slot])
      g.appendChild(p)
    }
  }
  // Emplacement du template (et cadre ou non) pour le bouton qui contient l'élément, ou null si l'icône reste celle du plugin
  var tplEmplacement = function (el) {
    var b = el.closest ? el.closest('button, .evs-etat') : null
    if (!b) return null
    if (b.classList.contains('evs-reglages-av')) return ['advanced', true]
    var act = b.getAttribute('data-evs-action')
    if (act === 'redemarrer') return ['restart', true]
    if (act === 'veille') return ['standby', true]
    var l = b.getAttribute('data-evs-liste')
    if (l === 'ecran') return ['screen', true]
    if (l === 'entrees') return ['input', true]
    if (l === 'sorties') return ['output', true]
    if (l === 'radios') return ['radio', false]
    var etat = b.getAttribute('data-evs')
    if (etat === 'etat_egaliseur') return ['equalizer', false]
    if (etat === 'etat_style') return ['sound_style', false]
    return null
  }
  // Bouton « Couper le son » et bouton du fondu : dessinés dans le style du template (cadre et trait des icônes du haut) ; slot = nom de la trace
  var tplBouton = function (bouton, slot) {
    if (!TPL || !bouton) return
    var sp = bouton.querySelector('span.evs-svg')
    if (!sp) {
      sp = document.createElement('span'); sp.className = 'evs-svg'
      Array.prototype.forEach.call(bouton.children, function (c) { c.hidden = true; c.style.display = 'none' })
      bouton.appendChild(sp)
    }
    tplDessiner(sp, slot, true)
  }
  var icone = function (el, nom) {
    if (!el || !/^evs-[a-z0-9-]+$/.test(nom) || el.getAttribute('data-evs-dessin') === nom) return
    if (TPL) {
      var emp = tplEmplacement(el)
      if (emp) { el.setAttribute('data-evs-dessin', nom); tplDessiner(el, emp[0], emp[1]); el.classList.toggle('evs-tpl-eteint', nom === 'evs-ecran-eteint'); return }
    }
    el.setAttribute('data-evs-dessin', nom)
    // Les services de streaming (evs-svc-…) ont leur propre sprite
    var sprite = nom.indexOf('evs-svc-') === 0 ? D.iconesServices : D.icones
    el.innerHTML = '<svg aria-hidden="true" focusable="false"><use href="' + sprite + '#' + nom + '"></use></svg>'
  }
  carte.querySelectorAll('[data-evs-ico]').forEach(function (el) { icone(el, el.getAttribute('data-evs-ico')) })
  // Icônes Font Awesome fixes remplacées par celles du template : marche/arrêt (cadre), volume, DSP et caisson (glyphe seul)
  if (TPL) {
    ;[['.evs-alim', 'power', true], ['.evs-reglages-av', 'advanced', true], ['[data-evs-action="ecran"]', 'light', true], ['[data-evs-action="plein"]', 'fullscreen', true], ['[data-evs="etat_dsp"]', 'dsp', false], ['[data-evs="etat_caisson"]', 'subwoofer', false]].forEach(function (d) {
      var el = $(d[0]); if (!el) return
      var fa = el.querySelector('i.fas, i.far'); if (!fa) return
      // L'ancienne icône reste en place, masquée : le code de la tuile continue d'y lire et d'y écrire l'état (ampoule, plein écran)
      var sp = document.createElement('span'); sp.className = 'evs-svg'
      fa.hidden = true
      fa.insertAdjacentElement('afterend', sp)
      tplDessiner(sp, d[1], d[2])
      if (d[1] === 'light') {
        var majAmpoule = function () { sp.classList.toggle('evs-tpl-eteint', fa.classList.contains('far')) }
        new MutationObserver(majAmpoule).observe(fa, { attributes: true, attributeFilter: ['class'] }); majAmpoule()
      }
      // En plein écran, le bouton du template montre « réduire », comme celui du plugin
      if (d[1] === 'fullscreen') new MutationObserver(function () { tplDessiner(sp, fa.classList.contains('fa-compress') ? 'fullscreen_exit' : 'fullscreen', true) }).observe(fa, { attributes: true, attributeFilter: ['class'] })
    })
  }
  // Icône de la prise d'après le nom de l'entrée ou de la sortie (mêmes règles que les fenêtres)
  var iconePrise = function (texte, defaut) {
    var t = String(texte || '').toLowerCase()
    var regles = D.reglesPrises || {}
    for (var nom in regles) {
      for (var i = 0; i < regles[nom].length; i++) {
        var mot = regles[nom][i].replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
        if (new RegExp('(^|[^a-z])' + mot).test(t)) return nom
      }
    }
    return defaut
  }
  // La carte porte aussi la classe mobile : la disposition tablette en dépend, même en plein écran
  if (D.mobile) carte.classList.add('evs-mobile')
  // Outils : commande par logicalId (null si absente), sa valeur ('' si vide), exécution via jeedom.cmd.execute
  var cmd = function (logicalId) { return D.commandes[logicalId] || null }
  // Bouton Veille : seulement si le lecteur propose la mise en veille (commande créée selon ses capacités)
  if (cmd('veille')) carte.querySelector('[data-evs-action="veille"]').hidden = false
  var valeur = function (logicalId) { var c = cmd(logicalId); return c && c.valeur !== undefined && c.valeur !== null ? c.valeur : '' }
  var executer = function (logicalId, options, suite) {
    var c = cmd(logicalId)
    if (!c) return
    var params = { id: c.id }
    if (options) params.value = options
    if (suite) params.success = suite
    jeedom.cmd.execute(params)
  }
  // Secondes vers « m:ss » ou « h:mm:ss »
  var duree = function (s) {
    s = parseInt(s, 10) || 0
    var h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), r = s % 60
    return (h > 0 ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(r).padStart(2, '0')
  }
  // Petits outils DOM : texte sûr (textContent), vider un élément, créer un élément avec classe et texte
  var texte = function (el, t) { if (el) el.textContent = (t === undefined || t === null) ? '' : String(t) }
  var vide = function (el) { while (el.firstChild) el.removeChild(el.firstChild) }
  var element = function (tag, classe, contenu) { var e = document.createElement(tag); if (classe) e.className = classe; if (contenu !== undefined) e.textContent = contenu; return e }

  /* ---------- Thème Nuit : suit le thème Jeedom (dashboard ou mobile) ---------- */
  var majTheme = function () {
    var themes = [document.body.getAttribute('data-theme') || '', document.documentElement.getAttribute('data-theme') || '', document.body.className || '']
    var sombre = themes.join(' ').toLowerCase().indexOf('dark') >= 0
    racine.classList.toggle('evs-sombre', sombre)
    carte.classList.toggle('evs-sombre', sombre)
  }
  majTheme()

  /* ---------- Infobulles (attribut title, comme le bouton lecture) ---------- */
  // « Choisir l'entrée (actuelle : XMOS) » : la valeur reste lisible quand le bouton n'affiche que son icône
  var titreAvecValeur = function (sel, libelle, v, mot) {
    var b = $(sel)
    if (!b) return
    b.title = (v !== undefined && v !== null && String(v) !== '') ? libelle + ' (' + (mot || T.actuelle) + ' : ' + v + ')' : libelle
    if (b.hasAttribute('aria-label')) b.setAttribute('aria-label', b.title)
  }

  /* ---------- Bouton de volume rotatif ---------- */
  var etat = { volume: parseInt(valeur('volume'), 10) || 0, muet: valeur('muet') == 1, saisieJusqua: 0, envoi: null, position: parseInt(valeur('position'), 10) || 0 }
  // Coordonnées d'un point (deg, rayon) sur le bouton de 88 px, et chemin SVG d'un arc de « de » à « a » degrés
  var point = function (deg, r) { var a = deg * Math.PI / 180; return [(44 + r * Math.cos(a)).toFixed(2), (44 + r * Math.sin(a)).toFixed(2)] }
  var arc = function (de, a, r) {
    if (a - de < 0.5) return ''
    var p1 = point(de, r), p2 = point(a, r)
    return 'M' + p1[0] + ' ' + p1[1] + ' A' + r + ' ' + r + ' 0 ' + (a - de > 180 ? 1 : 0) + ' 1 ' + p2[0] + ' ' + p2[1]
  }
  $('[data-evs="arc_fond"]').setAttribute('d', arc(135, 405, 38))
  // Redessine l'arc, le repère et la valeur du volume d'après etat.volume et etat.muet
  // Écrit la valeur du volume ; le signe − (dB négatifs) est posé à gauche des chiffres sans les décaler, pour que les chiffres restent au centre du bouton. Entrée : texte. Sortie : rien.
  var afficherVolume = function (t) {
    var el = $('[data-evs="volume"]')
    if (!el) return
    t = String(t)
    var m = /^([-−])(.+)$/.exec(t)
    if (!m) { el.removeAttribute('data-evs-txt'); if (el.textContent !== t || el.firstElementChild) el.textContent = t; return }
    if (el.getAttribute('data-evs-txt') === t) return
    el.setAttribute('data-evs-txt', t)
    el.textContent = ''
    var g = document.createElement('b'); g.className = 'evs-vol-nb'
    var moins = document.createElement('i'); moins.className = 'evs-vol-moins'; moins.textContent = m[1]
    g.appendChild(moins); g.appendChild(document.createTextNode(m[2]))
    el.appendChild(g)
  }
  // Centre l'encre de la valeur du volume au milieu du bouton, quelle que soit la police du template (dB ou %). Entrée : rien. Sortie : rien.
  var centrerVolume = function () {
    var sp = $('[data-evs="volume"]')
    if (!sp || !sp.offsetWidth) return
    try {
      var cs = getComputedStyle(sp)
      var cv = centrerVolume.cv || (centrerVolume.cv = document.createElement('canvas').getContext('2d'))
      cv.font = cs.fontWeight + ' ' + cs.fontSize + ' ' + cs.fontFamily
      var m = cv.measureText((sp.textContent || '0').replace(/^[-−]/, '') || '0')
      if (!m.fontBoundingBoxAscent || !m.actualBoundingBoxAscent) return
      var dy = (m.fontBoundingBoxAscent - m.fontBoundingBoxDescent) / 2 - (m.actualBoundingBoxAscent - m.actualBoundingBoxDescent) / 2
      sp.style.setProperty('--evs-vol-dy', (-Math.round(dy * 10) / 10) + 'px')
    } catch (e) { /* navigateur sans mesure de police : centrage CSS seul */ }
  }
  // Police du template arrivée après l'affichage : les textes n'ont plus la même largeur, les boutons et libellés sont mesurés de nouveau
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(function () { centrerVolume(); planifierLibelles(); planifierPuces() })
  // Son coupé ou volume à zéro : la plus basse valeur du lecteur, « -100 » en dB (-100 dB sur un DMP-A10) ou « 0 » en %
  var volumeAffiche = function () {
    if (!etat.muet && etat.volume > 0) return volumeTexte(etat.volume)
    if (!enDb()) return '0'
    return D.echelleDb && D.echelleDb.max > 0 ? dbTexte(-D.echelleDb.max * D.echelleDb.pas) : '-100'
  }
  icone($('[data-evs="volume_muet"]'), 'evs-muet')
  var dessinerVolume = function () {
    var angle = 135 + 270 * (etat.muet ? 0 : etat.volume) / 100
    $('[data-evs="arc_valeur"]').setAttribute('d', arc(135, angle, 38))
    $('[data-evs="volume_muet"]').hidden = !etat.muet
    var p = point(angle, 22)
    var repere = $('[data-evs="repere"]')
    repere.setAttribute('cx', p[0]); repere.setAttribute('cy', p[1])
    afficherVolume(volumeAffiche())
    centrerVolume()
    texte($('[data-evs="unite_volume"]'), enDb() ? 'dB' : '')
    texte($('[data-evs-cp="volume"]'), volumeAffiche() + (enDb() ? ' dB' : ''))
    $('[data-evs-action="volume"]').setAttribute('aria-valuenow', etat.volume)
    $('[data-evs-action="volume"]').setAttribute('aria-valuetext', etat.muet ? T.sonCoupe : volumeAffiche() + (enDb() ? ' dB' : ' %'))
    var bMuet = $('[data-evs-action="muet"]')
    bMuet.classList.toggle('evs-muet-actif', etat.muet)
    bMuet.querySelector('i').className = etat.muet ? 'fas fa-volume-mute' : 'fas fa-volume-up'
    tplBouton(bMuet, etat.muet ? 'mute' : 'volume')
    bMuet.title = etat.muet ? T.remettre : T.couper
    bMuet.setAttribute('aria-label', bMuet.title)
  }
  // Une commande de volume à la fois (eversolo.maintien.js) : si Jeedom ou le réseau ralentit, les demandes se cumulent au lieu de s'exécuter l'une après l'autre
  // plus tard. Le volume affiché reste celui demandé tant que la réponse n'est pas là. Entrée : commande, options, fini. Sortie : rien.
  var commanderVolume = function (nom, options, fini) {
    etat.saisieJusqua = Date.now() + 3500
    executer(nom, options, function () { etat.saisieJusqua = Date.now() + 2500; fini() })
  }
  var envoyerNiveau = window.eversoloUnParUn(function (v, fini) { commanderVolume('volume_regler', { slider: v }, fini) }, function (avant, v) { return v })
  // Pas en attente : leur somme (« + » compte 1, « − » compte -1) ; plusieurs pas partent en une commande
  var envoyerPas = window.eversoloUnParUn(function (n, fini) {
    if (n) commanderVolume(n > 0 ? 'volume_monter' : 'volume_baisser', Math.abs(n) > 1 ? { pas: Math.abs(n) } : null, fini); else fini()
  }, function (avant, n) { return avant + n })
  // Volume voulu (0-100) : affichage immédiat, envoi au lecteur pendant le mouvement (au plus toutes les
  // 250 ms, la dernière valeur partant toujours), sans attendre qu'on lâche le bouton
  var reglerVolume = function (v) {
    etat.volume = Math.max(0, Math.min(100, Math.round(v)))
    etat.saisieJusqua = Date.now() + 2500
    dessinerVolume()
    if (etat.envoi) return
    var envoyer = function () {
      if (etat.volume === etat.volumeEnvoye) { etat.envoi = null; etat.volumeEnvoye = null; return }
      etat.volumeEnvoye = etat.volume
      envoyerNiveau(etat.volume)
      etat.envoi = setTimeout(envoyer, 250)
    }
    envoyer()
  }
  // Coupe ou remet le son : la tuile le montre tout de suite, puis suit de nouveau le lecteur (commande refusée comprise). Entrée : oui (son coupé), avant
  // (volume à régler d'abord, pour que le son revienne à ce niveau)
  var minuterieMuet = null
  var couperSon = function (oui, avant) {
    etat.muet = oui
    if (avant !== undefined) { etat.volume = Math.round(avant); etat.saisieJusqua = Date.now() + 2500 }
    dessinerVolume()
    var envoyer = function () { executer(oui ? 'muet_on' : 'muet_off') }
    if (avant === undefined) envoyer(); else executer('volume_regler', { slider: etat.volume }, envoyer)
    clearTimeout(minuterieMuet)
    minuterieMuet = setTimeout(function () { etat.muet = valeur('muet') == 1; dessinerVolume() }, 5000)
  }
  // Boutons + et − : un pas réglé sur l'équipement (dB ou %), calculé par Jeedom en pas du lecteur ;
  // la tuile affiche tout de suite le volume attendu. sens : 1 ou -1 ; suite (appui maintenu) : appelée une fois le pas exécuté ; rend false si le volume est déjà à sa limite
  var pasVolume = function (sens, suite) {
    if (suite && (sens > 0 ? etat.volume >= 100 : etat.volume <= 0)) return false
    var max = (D.echelleDb && D.echelleDb.max > 0) ? D.echelleDb.max : 100
    var brut = D.uniteVolume == 'db'
      ? Math.max(1, Math.round(D.pasVolume / ((D.echelleDb && D.echelleDb.pas > 0) ? D.echelleDb.pas : 0.5)))
      : Math.max(1, Math.round(D.pasVolume * max / 100))
    if (!cmd('volume_monter')) { reglerVolume(etat.volume + sens * brut * 100 / max); if (suite) suite(); return }
    etat.volume = Math.max(0, Math.min(100, etat.volume + sens * brut * 100 / max))
    etat.saisieJusqua = Date.now() + 2500
    dessinerVolume()
    envoyerPas(sens, suite)
  }
  // Appui maintenu sur + ou − : un pas après l'autre jusqu'au relâchement (eversolo.maintien.js)
  carte.addEventListener('pointerdown', function (e) {
    var b = e.target.closest('[data-evs-action="plus"], [data-evs-action="moins"]')
    if (!b || !window.eversoloMaintien) return
    var sens = b.getAttribute('data-evs-action') == 'plus' ? 1 : -1
    window.eversoloMaintien(e, b, sens, D.pasVolume, function (suite) { return pasVolume(sens, suite) })
  })
  var bVolume = $('[data-evs-action="volume"]')
  bVolume.title = D.appuiMuet ? T.volumeAppui : T.volumeSeul
  // Clic sur le bouton de volume pour la sourdine : le bouton Couper le son fait doublon, on le masque
  // (le bloc bouton rotatif + « + / − » est alors centré sous précédent / lecture / suivant : classe evs-sans-muet)
  if (D.appuiMuet) { var bm = $('[data-evs-action="muet"]'); bm.disabled = true; bm.setAttribute('aria-hidden', 'true'); carte.classList.add('evs-sans-muet') }
  // Pas de réglage à la molette ni au pincement du trackpad (événements « wheel ») : un défilement de
  // la page au-dessus du bouton changeait le volume par mégarde. Glisser, flèches et boutons + − restent
  bVolume.addEventListener('keydown', function (e) {
    if (e.key == 'ArrowUp' || e.key == 'ArrowRight') { e.preventDefault(); reglerVolume(etat.volume + 2) }
    if (e.key == 'ArrowDown' || e.key == 'ArrowLeft') { e.preventDefault(); reglerVolume(etat.volume - 2) }
  })
  // Glisser autour du bouton : l'angle donne le volume (de 7 h 30 à 4 h 30). un clic sur le contour va droit à ce niveau, sans jamais monter
  // d'un coup au-delà de 75 % ; en gardant l'appui on peut aller plus haut, peu à peu si le doigt part de loin. Le centre garde le muet.
  var glisse = false, VOLUME_CLIC_MAX = 75, geste = { contour: false, cible: null, minuterie: null }
  // Position du pointeur sur le bouton, ramené à 88 px : volume 0-100 (null dans l'ouverture du bas) et distance au centre
  var lirePointeur = function (e) {
    var b = bVolume.getBoundingClientRect(), dx = e.clientX - (b.left + b.width / 2), dy = e.clientY - (b.top + b.height / 2)
    var rel = (Math.atan2(dy, dx) * 180 / Math.PI + 360 - 135) % 360
    // Quelques degrés de tolérance à chaque bout de l'arc
    return { volume: rel <= 270 ? rel / 2.7 : (rel < 280 ? 100 : (rel > 350 ? 0 : null)), rayon: Math.sqrt(dx * dx + dy * dy) * 88 / (b.width || 88), taille: b.width || 88 }
  }
  // Le pointeur est-il sur le contour ? À la souris : autour du disque ; au doigt : une bande d'au moins 13 px, même sur un petit bouton
  var surContour = function (e) {
    var p = lirePointeur(e)
    return p.rayon > (e.pointerType === 'mouse' ? 32 : Math.min(32, 44 - 13 * 88 / p.taille))
  }
  // Montée vers le niveau du doigt : 1 % toutes les 150 ms, comme « + » maintenu, jusqu'au niveau ou au relâchement
  var rejoindre = function () {
    geste.minuterie = null
    if (geste.cible === null) return
    reglerVolume(Math.min(geste.cible, etat.volume + 1))
    if (etat.volume < Math.round(geste.cible)) geste.minuterie = setTimeout(rejoindre, 150); else geste.cible = null
  }
  // Appui maintenu : le volume suit le pointeur ; un saut au-delà de 75 % s'arrête à 75 %, puis monte peu à peu
  var volumeDepuisPointeur = function (e) {
    var v = lirePointeur(e).volume
    // Ouverture du bas : le volume reste au bout où il était, sans sauter de 0 à 100
    if (v === null) v = etat.volume < 50 ? 0 : 100
    // Son coupé : il revient au niveau du doigt (75 % au plus), puis le volume le suit
    if (etat.muet) { couperSon(false, Math.min(v, VOLUME_CLIC_MAX)); return }
    if (v <= VOLUME_CLIC_MAX || v <= etat.volume + 10) { geste.cible = null; reglerVolume(v); return }
    if (etat.volume < VOLUME_CLIC_MAX) reglerVolume(VOLUME_CLIC_MAX)
    geste.cible = v
    if (!geste.minuterie) geste.minuterie = setTimeout(rejoindre, 150)
  }
  // Clic sur le contour : volume de l'endroit touché ; une montée s'arrête à 75 % (un volume déjà plus haut ne bouge pas). Son coupé : il revient à ce niveau
  var clicContour = function (e) {
    var v = lirePointeur(e).volume
    if (v === null) return
    if (v > etat.volume) v = Math.min(v, Math.max(VOLUME_CLIC_MAX, etat.volume))
    if (etat.muet) couperSon(false, v); else reglerVolume(v)
  }
  bVolume.addEventListener('pointerdown', function (e) {
    glisse = false; bVolume.setPointerCapture(e.pointerId); bVolume._depart = [e.clientX, e.clientY]
    geste.contour = surContour(e)
    clearTimeout(geste.minuterie)
    // Contour maintenu sans bouger : même chose que glisser
    geste.minuterie = geste.contour ? setTimeout(function () { geste.minuterie = null; glisse = true; volumeDepuisPointeur(e) }, 450) : null
  })
  bVolume.addEventListener('pointermove', function (e) {
    if (!bVolume.hasPointerCapture(e.pointerId)) return
    if (!glisse && Math.abs(e.clientX - bVolume._depart[0]) + Math.abs(e.clientY - bVolume._depart[1]) > 6) { glisse = true; clearTimeout(geste.minuterie); geste.minuterie = null }
    if (glisse) volumeDepuisPointeur(e)
  })
  // Doigt levé ou geste interrompu : plus aucune montée en attente
  bVolume.addEventListener('lostpointercapture', function () { clearTimeout(geste.minuterie); geste.minuterie = geste.cible = null })
  bVolume.addEventListener('pointerup', function (e) {
    if (bVolume.hasPointerCapture(e.pointerId)) bVolume.releasePointerCapture(e.pointerId)
    clearTimeout(geste.minuterie); geste.minuterie = geste.cible = null
    if (glisse) return
    // Un simple appui : le contour règle le volume, le centre coupe ou remet le son, comme sur le lecteur
    if (geste.contour) clicContour(e)
    else if (D.appuiMuet) couperSon(!etat.muet)
  })

  /* ---------- Barre de temps : clic pour se placer, ou appui maintenu et glisser ---------- */
  var zoneBarre = carte.querySelector('.evs-barre')
  var barre = { glisse: null, attenteJusqua: 0 }
  // Événement pointeur vers position en secondes dans le morceau
  var secondesDepuisPointeur = function (e) {
    var d = parseInt(valeur('duree'), 10) || 0
    var b = zoneBarre.getBoundingClientRect()
    var ratio = Math.max(0, Math.min(1, (e.clientX - b.left) / (b.width || 1)))
    return Math.min(Math.max(0, d - 1), Math.round(ratio * d))
  }
  zoneBarre.addEventListener('pointerdown', function (e) {
    if (!zoneBarre.classList.contains('evs-avance')) return
    e.preventDefault(); e.stopPropagation()
    zoneBarre.setPointerCapture(e.pointerId)
    zoneBarre.classList.add('evs-glisse')
    barre.glisse = secondesDepuisPointeur(e)
    majProgression()
  })
  zoneBarre.addEventListener('pointermove', function (e) {
    if (barre.glisse === null || !zoneBarre.hasPointerCapture(e.pointerId)) return
    barre.glisse = secondesDepuisPointeur(e)
    majProgression()
  })
  // Fin du glisser sur la barre : envoie la position si « envoyer », sinon annule
  var finGlisse = function (e, envoyer) {
    if (barre.glisse === null) return
    if (zoneBarre.hasPointerCapture(e.pointerId)) zoneBarre.releasePointerCapture(e.pointerId)
    zoneBarre.classList.remove('evs-glisse')
    if (envoyer) {
      etat.position = barre.glisse
      // Le temps que le lecteur se place, on ignore les anciennes positions du démon
      barre.attenteJusqua = Date.now() + 3000
      executer('position_regler', { slider: barre.glisse })
    }
    barre.glisse = null
    majProgression()
  }
  zoneBarre.addEventListener('pointerup', function (e) { finGlisse(e, true) })
  zoneBarre.addEventListener('pointercancel', function (e) { finGlisse(e, false) })

  /* ---------- Affichage des informations ---------- */
  var majLecture = function () {
    var enLecture = valeur('statut') == 'Lecture'
    var b = $('[data-evs-action="lecture"]')
    b.querySelector('i').className = enLecture ? 'fas fa-pause' : 'fas fa-play'
    b.title = enLecture ? T.pause : T.lecture
    // Lecteur bloqué : l'état est inconnu, le bouton envoie Pause (arrêt du flux)
    if (typeof estBloque == 'function' && estBloque()) { b.querySelector('i').className = 'fas fa-stop'; b.title = T.stop }
    b.setAttribute('aria-label', b.title)
  }
  /* ---------- Récepteur (AirPlay, Spotify Connect…) ou serveur choisi : la lecture se commande depuis le téléphone ; ou application ouverte sur le lecteur ---------- */
  // Récepteur en cours : son nom, sa famille, son icône et ses couleurs ; null si le lecteur joue sa propre musique ou s'il est éteint
  var recepteur = function () {
    var n = String(valeur('recepteur'))
    if (valeur('etat') != 1) return null
    // Entrée externe (Bluetooth, optique…) : même affichage que pour un récepteur, avec l'image de sa prise
    if (n === '') {
      var s = String(valeur('source')), e = (D.entreesExternes || {})[s]
      return e ? { nom: s, famille: 'entrees', icone: e.icone, haut: e.haut, bas: e.bas, paquet: '' } : null
    }
    var p = (D.recepteurs || {})[n] || { famille: 'connect', icone: 'evs-svc-connect', haut: '#4a5768', bas: '#151a21' }
    return { nom: n, famille: p.famille, icone: p.icone, haut: p.haut, bas: p.bas, paquet: p.paquet || '' }
  }
  // En attente : récepteur choisi mais rien ne joue encore depuis le téléphone
  // (entrée externe : le lecteur ne connaît pas ce qui joue, sauf le titre envoyé en Bluetooth)
  var recepteurAttend = function () {
    var r = recepteur()
    if (r && r.famille === 'entrees') return !(r.icone === 'evs-bluetooth' && ['Bluetooth', 'Flux externe'].indexOf(String(valeur('origine'))) >= 0 && ['Lecture', 'Pause'].indexOf(String(valeur('statut'))) >= 0 && String(valeur('titre')) !== '')
    return ['Flux externe', 'DLNA'].indexOf(String(valeur('origine'))) < 0 || ['Lecture', 'Pause'].indexOf(String(valeur('statut'))) < 0
  }
  // Lecture, titre précédent et suivant restent utilisables pour un titre envoyé en Bluetooth et avec une application du lecteur (« Apps »),
  // même avant qu'elle joue : le bouton Lecture peut relancer son dernier titre
  var transportLibre = function (r) { return !!r && (r.famille === 'applis' || (r.famille === 'entrees' && !recepteurAttend())) }
  // Une application du lecteur joue ou est en pause : sa file d'attente et sa barre de temps sont utilisables
  var appliJoue = function () { var r = recepteur(); return !!r && r.famille === 'applis' && !recepteurAttend() }
  // Mode de lecture sans effet : radio, podcast ou récepteur (bouton grisé, jamais masqué)
  var modeSansEffet = function () { return estRadio() || estPodcast() || !!recepteur() }
  // Titre et ligne « artiste · album » ; en attente d'un récepteur : son nom et la consigne
  var majTextes = function () {
    var r = recepteur()
    var titre = String(valeur('titre')), ligne = [valeur('artiste'), valeur('album')].filter(function (x) { return x !== '' }).join(' · ')
    if (r && recepteurAttend()) {
      titre = r.nom
      ligne = r.famille === 'entrees' ? (r.icone === 'evs-bluetooth' ? T.entreeBluetooth : T.entreeLecture) : r.famille === 'applis' ? T.appliOuverte : (r.famille === 'cloud' ? T.recepteurCloud : T.recepteurAttente.replace('%s', D.modele || D.nom))
    } else if (r && titre === '') {
      titre = r.nom
      ligne = ligne || (r.famille === 'applis' ? T.appliLecture : T.recepteurLecture)
    }
    texte($('[data-evs="titre"]'), titre)
    texte($('[data-evs="artiste_album"]'), ligne)
    planifierPuces() // Un titre long réduit le bouton Paroles à son icône
  }
  // Nom de l'appareil connecté en Bluetooth, '' pour une autre source ; le lecteur ne donne que ce nom, pas le modèle
  var appareilBt = function (r) { return r && r.famille === 'entrees' && r.icone === 'evs-bluetooth' ? String(valeur('appareil_bluetooth') || '').trim() : '' }
  // Icône devinée d'après le nom de l'appareil : tablette, ordinateur ou téléphone ; '' si le nom ne le dit pas
  var iconeAppareil = function (nom) {
    if (/ipad|tablet|galaxy tab|\btab\b/i.test(nom)) return 'evs-tablette'
    if (/\bi?mac\b|macbook|\bpc\b|laptop|desktop|ordinateur|windows|thinkpad|surface/i.test(nom)) return 'evs-ordinateur'
    return /i?phone|smartphone|t[ée]l[ée]phone|galaxy|pixel|xiaomi|redmi|oneplus|huawei|honor|oppo|xperia|nokia|motorola|\bmoto\b|android/i.test(nom) ? 'evs-telephone' : ''
  }
  // Appareil Bluetooth à gauche de la pastille, quand la pochette du titre est affichée
  var majAppareil = function (r, visible) {
    var zone = $('[data-evs="appareil_bluetooth"]'), nom = appareilBt(r), dessin = iconeAppareil(nom), ico = zone.querySelector('.evs-ico-appareil')
    zone.hidden = !visible || nom === ''
    if (zone.hidden) return
    zone.querySelector('b').textContent = nom
    ico.hidden = dessin === ''
    if (dessin !== '') icone(ico, dessin)
  }
  // Pochette du récepteur : dégradé, ondes, pictogramme et nom, dessinés dans un seul SVG pour suivre toutes les tailles de la tuile
  var dessinerRecepteur = function (r) {
    var zone = $('[data-evs="pochette_recepteur"]')
    // Entrée Bluetooth : nom de l'appareil connecté sous le logo, à la place de « Entrée Bluetooth »
    var nom = appareilBt(r) || r.nom
    if (nom.length > 24) nom = nom.slice(0, 23) + '…'
    if (zone.getAttribute('data-evs-dessin') === r.nom + '|' + nom) return
    zone.setAttribute('data-evs-dessin', r.nom + '|' + nom)
    var sprite = (r.icone.indexOf('evs-svc-') === 0 ? D.iconesServices : D.icones) + '#' + r.icone
    var g = 'evs-rec-' + uid
    var ondes = [118, 152, 188, 226].map(function (rayon, i) { return '<circle cx="200" cy="178" r="' + rayon + '" fill="none" stroke="#fff" stroke-width="2" opacity="' + (0.2 - i * 0.045).toFixed(3) + '"/>' }).join('')
    // Dessin toujours entier (meet), ses couleurs se prolongent quand la zone n'est pas carrée
    zone.innerHTML = '<svg viewBox="0 0 400 400" preserveAspectRatio="xMidYMid meet" aria-hidden="true" focusable="false"><defs><linearGradient id="' + g + '" gradientUnits="userSpaceOnUse" x1="0" y1="0" x2="400" y2="400"><stop offset="0" stop-color="' + r.haut + '"/><stop offset="1" stop-color="' + r.bas + '"/></linearGradient>'
      + '<radialGradient id="' + g + 'h" gradientUnits="userSpaceOnUse" cx="200" cy="168" r="240"><stop offset="0" stop-color="#fff" stop-opacity=".22"/><stop offset="1" stop-color="#fff" stop-opacity="0"/></radialGradient></defs>'
      + '<rect x="-800" y="-800" width="2000" height="2000" fill="url(#' + g + ')"/><rect x="-800" y="-800" width="2000" height="2000" fill="url(#' + g + 'h)"/>' + ondes
      // Application sans icône dans le plugin : son logo, relayé par Jeedom
      + (r.paquet ? '<image href="' + D.iconeAppliRelais + encodeURIComponent(r.paquet) + '" x="130" y="108" width="140" height="140"/>' : '<use href="' + sprite + '" x="112" y="90" width="176" height="176" style="color:#fff" fill="#fff"/>')
      + '<text x="200" y="336" fill="#fff" text-anchor="middle" font-size="' + (nom.length > 20 ? 25 : (nom.length > 12 ? 30 : 36)) + '" font-weight="600"></text></svg>'
    zone.querySelector('text').textContent = nom
  }
  // Tout ce qui change quand un récepteur commence ou s'arrête
  var majRecepteur = function () {
    carte.classList.toggle('evs-recepteur', !!recepteur())
    majTextes(); majPochette(); majCarac(); majPuces(); majProgression(); majAlimentation(); majService(); majFavori(); majPlaylistBouton()
    if (majFondu) majFondu() // pas encore défini au premier dessin
    var r = recepteur(), motif = r && !transportLibre(r) ? (r.famille === 'entrees' ? T.entreeTransport : (r.famille === 'cloud' ? T.recepteurTransportCloud : T.recepteurTransport)) : ''
    ;['precedent', 'suivant'].forEach(function (a) { var b = $('[data-evs-action="' + a + '"]'); b.title = motif || T[a] })
    if (motif) $('[data-evs-action="lecture"]').title = motif
    else majLecture()
  }
  // Unité du volume : en dB, la valeur affichée par le lecteur (commande « Volume (dB) ») ; pendant qu'on
  // tourne le bouton, une estimation d'après l'échelle du lecteur (dB par pas), sinon le pourcentage
  var enDb = function () { return D.uniteVolume == 'db' && (valeur('volume_db') !== '' || (D.echelleDb && D.echelleDb.max > 0)) }
  // Texte d'un volume en dB arrondi au demi-décibel (« -44 », « +2,5 ») ; volumeTexte : valeur affichée selon l'unité
  var dbTexte = function (db) {
    db = Math.round(db * 2) / 2
    return (db > 0 ? '+' : '') + String(db).replace('.', ',')
  }
  var volumeTexte = function (v) {
    if (D.uniteVolume != 'db') return Math.round(v)
    if (Date.now() <= etat.saisieJusqua && D.echelleDb && D.echelleDb.max > 0) {
      return dbTexte((Math.round(v * D.echelleDb.max / 100) - D.echelleDb.max) * D.echelleDb.pas)
    }
    var db = parseFloat(valeur('volume_db'))
    return isNaN(db) ? v : dbTexte(db)
  }
  // Pochette servie par le lecteur : chargée à travers Jeedom (le paramètre v change avec l'image)
  var adressePochette = function (url) {
    if (url === '' || !D.pochetteLecteur || url.indexOf(D.pochetteLecteur) !== 0) return url
    var h = 0
    for (var i = 0; i < url.length; i++) { h = ((h << 5) - h + url.charCodeAt(i)) | 0 }
    return D.pochetteRelais + '&v=' + (h >>> 0).toString(36)
  }
  // Lecteur allumé ou éteint : bouton marche/arrêt, et boutons d'action inactifs à l'arrêt
  var majAlimentation = function () {
    var allume = valeur('etat') == 1
    var b = $('[data-evs-action="alimentation"]')
    b.classList.toggle('evs-allume', allume)
    // En Wi-Fi le réveil réseau ne marche pas : l'allumage passe par la commande secondaire, sinon le bouton est inactif
    var peutAllumer = D.liaisonWifi ? (D.allumageSecondaire && !!cmd('allumer_secondaire')) : D.allumageDistance
    b.disabled = !allume && !peutAllumer
    b.title = allume ? T.eteindre : (peutAllumer ? T.allumer : (D.liaisonWifi ? T.sansAllumageWifi : T.sansAllumage))
    b.setAttribute('aria-label', b.title)
    // Lecteur éteint : tous les boutons d'action sont atténués et inactifs, sauf marche/arrêt et plein écran
    carte.classList.toggle('evs-eteint', !allume)
    carte.querySelectorAll('button[data-evs-action]').forEach(function (x) {
      var action = x.getAttribute('data-evs-action')
      // Réglages avancés : le réveil, s'il est activé, se règle aussi quand le lecteur est éteint
      if (action == 'alimentation' || action == 'plein' || (!allume && D.reveil && x.getAttribute('data-evs-liste') == 'reglages')) { if (action == 'liste') x.disabled = false; return }
      x.disabled = !allume || ((action == 'redemarrer' || action == 'veille') && !cmd(action)) || (action == 'ecran' && !D.ecranModifiable)
        // Radio : pas de station précédente ; lecteur bloqué : seuls Redémarrer, Stop et Suivant restent actifs
        || (action == 'precedent' && estRadio())
        // Récepteur : la lecture se commande depuis le téléphone (sauf une application du lecteur) ; mode de lecture grisé quand il est sans effet
        || (recepteur() && !transportLibre(recepteur()) && ['precedent', 'lecture', 'suivant'].indexOf(action) >= 0 && !estBloque())
        || (x.getAttribute('data-evs-liste') == 'modes' && modeSansEffet())
        || (estBloque() && ['redemarrer', 'lecture', 'suivant'].indexOf(action) < 0)
    })
  }
  // Pochette relayée par Jeedom, sinon icône de disque ; le fond flouté reprend la même image
  var fondPochette = carte.querySelector('.evs-pochette-fond')
  // Image d'un titre reçu par un récepteur qui ne s'est pas chargée (la pochette du récepteur la remplace)
  var recSansImage = null
  var majPochette = function () {
    var img = $('[data-evs="pochette"]')
    var url = adressePochette(String(valeur('pochette')))
    // Récepteur : sa pochette en attente ou si le titre n'a pas d'image, sinon l'image du titre avec la pastille du récepteur
    var r = recepteur(), dessin = $('[data-evs="pochette_recepteur"]'), badge = $('[data-evs="badge_recepteur"]')
    if (r && (recepteurAttend() || url === '' || recSansImage === url)) {
      dessinerRecepteur(r)
      majAppareil(r, false)
      dessin.hidden = false; badge.hidden = true; img.hidden = true; img.removeAttribute('src'); fondPochette.hidden = true; carte.querySelector('.evs-sans-pochette').hidden = true
      return
    }
    dessin.hidden = true
    badge.hidden = !r
    if (r) { badge.style.background = 'linear-gradient(135deg, ' + r.haut + ', ' + r.bas + ')'; poserBulle(badge, r.nom + (appareilBt(r) !== '' ? ' : ' + appareilBt(r) : '')); icone(badge, r.icone) }
    majAppareil(r, true)
    // Radio sans image : pochette Radio du plugin
    if (url === '' && estRadio() && D.pochetteRadio) url = D.pochetteRadio
    if (url === '') { img.hidden = true; img.removeAttribute('src'); fondPochette.hidden = true; carte.querySelector('.evs-sans-pochette').hidden = false; return }
    if (img.getAttribute('src') !== url) img.setAttribute('src', url)
  }
  // Fond flouté posé seulement une fois l'image chargée (guillemets et parenthèses échappés dans url())
  $('[data-evs="pochette"]').addEventListener('load', function () {
    this.hidden = false; carte.querySelector('.evs-sans-pochette').hidden = true
    fondPochette.style.backgroundImage = 'url("' + this.src.replace(/["()\\]/g, encodeURIComponent) + '")'
    fondPochette.hidden = false
  })
  // Image qui ne se charge pas : pochette Radio pour une radio, sinon icône de disque
  $('[data-evs="pochette"]').addEventListener('error', function () {
    if (!this.getAttribute('src')) return
    if (recepteur()) { recSansImage = this.getAttribute('src'); majPochette(); return }
    if (estRadio() && D.pochetteRadio && this.getAttribute('src') !== D.pochetteRadio) { this.setAttribute('src', D.pochetteRadio); return }
    this.hidden = true; fondPochette.hidden = true; carte.querySelector('.evs-sans-pochette').hidden = false
  })
  // Mode radio (Précédent inactif) et bandeau du lecteur bloqué (Stop à la place de Lecture/Pause)
  var majRadio = function () {
    carte.classList.toggle('evs-radio', estRadio())
    majAlimentation()
  }
  var majBloque = function () {
    var bloque = estBloque()
    carte.classList.toggle('evs-etat-bloque', bloque)
    $('[data-evs="bloque"]').hidden = !bloque
    $('[data-evs="bloque_aide"]').title = T.bloqueAide
    majLecture()
  }
  // Format (badge) et caractéristiques du flux (bits, fréquence, débit)
  var majCarac = function () {
    // « FLAC · 24 bits · 44,1 kHz · 1,53 Mb/s » : format en pastille, qualité en clair, débit en discret
    var conteneur = $('[data-evs="caracteristiques"]')
    vide(conteneur)
    var parties = (recepteur() && recepteurAttend()) ? [] : String(valeur('caracteristiques')).split(' · ').filter(function (p) { return p !== '' })
    // Bouton de la fiche technique, seulement quand le morceau a des caractéristiques
    var bFt = $('[data-evs-action="fiche-piste"]')
    if (bFt) bFt.hidden = parties.length == 0
    if (parties.length == 0) return
    var debit = /\/s$/.test(parties[parties.length - 1]) ? parties.pop() : ''
    var format = (parties.length > 0 && !/\d/.test(parties[0])) ? parties.shift() : ''
    if (format !== '') conteneur.appendChild(element('span', 'evs-format', format))
    if (parties.length > 0) conteneur.appendChild(element('span', 'evs-qualite', parties.join(' · ')))
    if (debit !== '') conteneur.appendChild(element('span', '', debit))
  }
  // Radio en cours (info du plugin) ; lecteur qui ne donne plus son état (405)
  var estRadio = function () { return valeur('lecture_radio') == 1 }
  // Podcast en cours (info du plugin) : durée connue, barre déplaçable ; ni À suivre, ni Albums, ni Mode de lecture
  var estPodcast = function () { return valeur('lecture_podcast') == 1 }
  var estBloque = function () { return valeur('etat_bloque') == 1 && valeur('etat') == 1 }
  // Un clic sur le temps à gauche de la barre alterne temps écoulé et temps restant (choix gardé dans le navigateur)
  var tempsRestant = false
  try { tempsRestant = window.localStorage.getItem('eversolo_temps_restant') === '1' } catch (e) {}
  var posTemps = $('[data-evs="position"]')
  posTemps.style.cursor = 'pointer'
  posTemps.title = T.tempsBascule
  ;['click', 'pointerdown', 'mousedown', 'touchstart'].forEach(function (nom) { posTemps.addEventListener(nom, function (e) { e.stopPropagation() }) })
  posTemps.addEventListener('click', function () {
    if (estDirect()) return
    tempsRestant = !tempsRestant
    try { window.localStorage.setItem('eversolo_temps_restant', tempsRestant ? '1' : '0') } catch (e) {}
    majProgression()
  })
  // Barre de temps : position, durée, et déplacement possible ou non
  // Radio : barre pleine, temps d'écoute depuis le début de la station et « Direct », sans déplacement
  // Radio qui donne la durée de la chanson (Radio Paradise) : vraie barre de temps, toujours sans déplacement
  var estDirect = function () { return estRadio() && !recepteur() && !((parseInt(valeur('duree'), 10) || 0) > 0) }
  // Info-bulle de la barre : elle ne propose de se déplacer que si c'est possible
  var bulleBarre = function (bulle) { if (zoneBarre.evsBulle !== bulle) poserBulle(zoneBarre, bulle) }
  var majProgression = function () {
    if (estDirect()) {
      var debutEcoute = parseInt(valeur('debut_ecoute'), 10) || 0
      $('[data-evs="progression"]').style.visibility = 'visible'
      // Une seule info-bulle à la fois : celle du compteur sur le compteur, celle de la barre sur la barre
      posTemps.title = T.ecoute
      bulleBarre(T.progressionDirect)
      texte($('[data-evs="position"]'), debutEcoute > 0 ? duree(Math.max(0, Math.floor(Date.now() / 1000) - debutEcoute)) : '')
      var direct = $('[data-evs="duree"]')
      vide(direct); direct.appendChild(element('span', 'evs-direct', T.direct))
      $('[data-evs="barre"]').style.width = '100%'
      zoneBarre.style.setProperty('--evs-pos', '100%')
      zoneBarre.classList.remove('evs-avance')
      return
    }
    posTemps.title = T.tempsBascule
    // Récepteur en attente : le temps du dernier titre du lecteur n'a plus de sens
    var d = (recepteur() && recepteurAttend()) ? 0 : parseInt(valeur('duree'), 10) || 0
    $('[data-evs="progression"]').style.visibility = d > 0 ? 'visible' : 'hidden'
    var p = (barre.glisse !== null) ? barre.glisse : etat.position
    texte($('[data-evs="position"]'), (tempsRestant && d > 0) ? '-' + duree(Math.max(0, d - p)) : duree(p))
    texte($('[data-evs="duree"]'), duree(d))
    var pct = (d > 0 ? Math.min(100, p * 100 / d) : 0) + '%'
    $('[data-evs="barre"]').style.width = pct
    zoneBarre.style.setProperty('--evs-pos', pct)
    var source = appliJoue() ? null : recepteur(), avance = d > 0 && valeur('avance_possible') == 1 && !source
    zoneBarre.classList.toggle('evs-avance', avance)
    bulleBarre(avance ? T.progression : source ? (source.icone === 'evs-bluetooth' ? T.progressionBluetooth : T.progressionAilleurs) : T.progressionFixe)
  }
  // Puces sous la barre (À suivre, Albums, Source), bouton Mode de lecture et puce d'état du mode
  // Pendant une radio, ni « À suivre », ni « Albums » (liste des radios : bouton Radio) ; pareil avec un récepteur,
  // et le bouton « Mode de lecture » reste toujours visible, grisé quand il est sans effet
  var majPuces = function () {
    var local = valeur('lecture_locale') == 1
    var radio = modeSansEffet()
    // Pendant une application (« Apps »), « À suivre » montre ses titres
    $('[data-evs-liste="file"]').hidden = appliJoue() ? valeur('file_attente') != 1 : radio || !(local || valeur('file_attente') == 1)
    // « Albums de l'artiste » aussi pendant le streaming, dès qu'un artiste est connu
    $('[data-evs-liste="albums"]').hidden = radio || !(local || (D.albumsStreaming && String(valeur('artiste')).trim() !== ''))
    // Playlists de l'appareil : seulement s'il en a (liste de la commande « Lancer une playlist »)
    $('[data-evs-liste="playlists"]').hidden = !(cmd('playlist_lancer') && String(cmd('playlist_lancer').liste || '') !== '')
    // Paroles seulement si le lecteur en annonce pour ce titre ; favoris seulement si sa bibliothèque en a
    // 0 : source sans paroles (cachée) ; 1 : pas de paroles pour ce titre (la fenêtre propose de les chercher) ; 2 : paroles présentes
    var paroles = parseInt(valeur('paroles_dispo'), 10) || 0
    var bParoles = $('[data-evs-liste="paroles"]')
    // Aussi pour un titre envoyé en Bluetooth (paroles cherchées par Jeedom d'après le titre et l'artiste)
    var r = recepteur(), titreBluetooth = !!r && r.famille === 'entrees' && !recepteurAttend() && String(valeur('artiste')).trim() !== ''
    bParoles.hidden = (radio && !titreBluetooth) || paroles < 1
    bParoles.classList.toggle('evs-par-connues', paroles === 2)
    bParoles.title = paroles === 2 ? T.paroles : T.parolesChercher
    bParoles.setAttribute('aria-label', bParoles.title)
    $('[data-evs-liste="favoris"]').hidden = !(D.nombres && D.nombres.favoris > 0)
    // « Ma musique » seulement si la bibliothèque du lecteur contient des titres
    $('[data-evs-liste="bibliotheque"]').hidden = !(D.nombres && D.nombres.bibliotheque > 0)
    var mode = String(valeur('mode_lecture'))
    var bMode = $('[data-evs-liste="modes"]')
    bMode.hidden = !cmd('mode_lecture_choisir')
    bMode.disabled = radio || valeur('etat') != 1 || estBloque()
    texte($('[data-evs="mode_lecture"]'), mode !== '' ? mode : T.modeTitre)
    titreAvecValeur('[data-evs-liste="modes"]', T.modeTitre, mode)
    if (radio) bMode.title = T.modeSansEffet
    bMode.setAttribute('aria-label', radio ? T.modeSansEffet : T.modeTitre + (mode !== '' ? ' : ' + mode : ''))
    var icones = { 0: 'evs-repeter-off', 1: 'evs-repeter-un', 2: 'evs-aleatoire', 3: 'evs-repeter-tout' }
    var liste = String((cmd('mode_lecture_choisir') || {}).liste || '').split(';')
    var cle = ''
    liste.forEach(function (p) { var m = p.split('|'); if (m.length == 2 && m[1] === mode) cle = m[0] })
    icone($('[data-evs="ico_mode"]'), icones[cle] || 'evs-repeter-off')
    // Ligne d'états : mode de lecture à côté du caisson, mis en avant s'il n'est pas « Dans l'ordre »
    var puceMode = $('[data-evs="etat_mode"]')
    puceMode.hidden = radio || mode === ''
    texte(puceMode.querySelector('span:last-child'), mode)
    icone(puceMode.querySelector('[data-evs-ico]'), icones[cle] || 'evs-repeter-off')
    puceMode.classList.toggle('evs-actif', mode !== '' && cle !== '' && cle !== '0')
    puceMode.title = mode !== '' ? T.modeTitre + ' : ' + mode : T.modeTitre
    majRangees()
  }
  // Une rangée sans bouton affiché disparaît (services tous masqués, par exemple), et le bloc entier si les deux sont vides
  function majRangees () {
    var vide = true
    Array.prototype.forEach.call(carte.querySelectorAll('.evs-rangee'), function (r) { r.hidden = !r.querySelector('.evs-puce:not([hidden])'); vide = vide && r.hidden })
    $('.evs-puces').hidden = vide
    planifierPuces()
  }
  // Écran du lecteur : bouton d'allumage et mode affiché sur le bouton Écran du bandeau (plus de puce d'état)
  var majEcran = function () {
    var allume = valeur('ecran') !== '' ? valeur('ecran') == 1 : true
    var b = $('[data-evs-action="ecran"]')
    b.classList.toggle('evs-allume', allume)
    b.querySelector('i').className = allume ? 'fas fa-lightbulb' : 'far fa-lightbulb'
    // « Lecture seule » : l'ampoule montre l'état, grisée
    b.title = !D.ecranModifiable ? T.ecranFige : (allume ? T.ecranOff : T.ecranOn)
    b.setAttribute('aria-label', b.title)
    var mode = String(valeur('mode_ecran'))
    // Visualisation seule (zoom), quand le lecteur la signale : « VU-mètres · plein écran »
    var detail = (valeur('ecran_zoom') == 1 && /vu|spect/i.test(mode)) ? mode + ' · ' + T.pleinEcran : mode
    texte($('[data-evs="mode_ecran"]'), allume ? detail : T.ecranEteint)
    titreAvecValeur('[data-evs-liste="ecran"]', T.ecranTitre, allume ? detail : T.ecranEteint)
    // Icône du bouton Écran selon le mode (le texte est masqué quand le bandeau est étroit)
    var icoMode = /vu/i.test(mode) ? 'evs-mode-vu' : (/spect/i.test(mode) ? 'evs-mode-spectre' : (/accueil/i.test(mode) ? 'evs-mode-accueil' : (/pochette/i.test(mode) ? 'evs-mode-pochette' : 'evs-ecran-allume')))
    icone($('[data-evs-liste="ecran"] .evs-svg'), allume ? icoMode : 'evs-ecran-eteint')
  }
  // Infobulle qui change : Jeedom garde le premier texte de sa bulle et le remet à chaque survol, elle relit donc le texte à jour en s'ouvrant
  var poserBulle = function (el, bulle) {
    el.evsBulle = bulle
    el.setAttribute('aria-label', bulle)
    if (el._tippy && el._tippy.setProps) {
      el.removeAttribute('title')
      el._tippy.setProps({ content: bulle, onTrigger: function (b) { b.setContent(el.evsBulle) }, onShow: function (b) { b.setContent(el.evsBulle) } })
    } else el.title = bulle
  }
  // Puce d'état DSP, égaliseur, style ou caisson : visible seulement si le réglage concerne la sortie en cours (info « indicateurs »), mise en avant si actif
  var majReglage = function (cle, actif, titreOn, titreOff) {
    var puce = $('[data-evs="etat_' + cle + '"]')
    puce.hidden = String(valeur('indicateurs') || D.indicateurs || '').split(',').indexOf(cle) < 0
    puce.classList.toggle('evs-actif', actif)
    poserBulle(puce, actif ? titreOn : titreOff)
  }
  // Heure du réveil progressif, affichée quand il est actif : simple information
  var majReveil = function () {
    var puce = $('[data-evs="etat_reveil"]'), heure = String(valeur('reveil_heure'))
    puce.hidden = heure === ''
    texte(puce.querySelector('span'), heure)
    // La date vient avec la tuile ; ensuite (heure changée), elle est relue
    window.eversoloReveilBulle(puce, D.id, T.reveil, heure, D.reveilProchain)
    D.reveilProchain = null
  }
  // Icône du plugin pour le service en cours (mêmes mots-clés que eversoloApi::symboleService), sinon vide
  var symboleService = function (nom) {
    var t = String(nom || '').toLowerCase()
    var regles = D.reglesServices || {}
    for (var ico in regles) {
      for (var i = 0; i < regles[ico].length; i++) if (t.indexOf(regles[ico][i]) >= 0) return ico
    }
    return ''
  }
  // Service en cours : icône du plugin si le service en a une, sinon logo servi par le lecteur
  // (relayé par Jeedom), et nom ; sans service, bouton « Services »
  var majService = function () {
    var nom = String(valeur('origine'))
    var rec = recepteur()
    if (rec) nom = '' // Le nom du récepteur est sur la tuile et sur son propre bouton
    var service = valeur('lecture_locale') != 1 && valeur('etat') == 1 && ['', 'Bluetooth', 'DLNA', 'Flux externe'].indexOf(nom) < 0
    // Une radio intégrée qui joue allume le bouton Radio ; le bouton des services reprend alors « Services »
    // Une radio en cours (Radio Paradise, Hotmix, BBC comprises) l'allume même si la liste des services n'est pas relue
    var radio = service && (estRadio() || (D.radios || []).some(function (r) { var n = nom.toLowerCase(); return n !== '' && (n.indexOf(r) >= 0 || r.indexOf(n) >= 0) }))
    // Un podcast qui joue allume le bouton Podcasts (et non Services)
    // Spreaker aussi ; le bouton prend alors son nom et son icône
    var podcast = ['Podcast', 'Spreaker'].indexOf(nom) >= 0 && valeur('etat') == 1
    if (podcast) service = false
    if (radio) service = false
    // Un fichier de la bibliothèque ne renomme pas le bouton (il a sa puce « Ma musique »)
    var local = valeur('lecture_locale') == 1 || nom === 'Bibliothèque'
    texte($('[data-evs="service"]'), nom !== '' && !radio && !podcast && !local ? nom : T.services)
    var img = $('[data-evs="icone_service"]')
    var svg = $('[data-evs="ico_service"]')
    var symbole = service ? symboleService(nom) : ''
    if (symbole !== '') icone(svg, symbole)
    svg.hidden = symbole === ''
    img.nextElementSibling.style.display = symbole !== '' ? 'none' : (img.hidden ? '' : 'none')
    var url = (service && symbole === '') ? D.iconeServiceRelais + '&v=' + encodeURIComponent(nom) : ''
    if (url === '') { img.hidden = true; img.removeAttribute('src') } else if (img.getAttribute('src') !== url) img.setAttribute('src', url)
    $('[data-evs-liste="services"]').classList.toggle('evs-actif', service)
    titreAvecValeur('[data-evs-liste="services"]', T.servicesTitre, service ? nom : '', T.enCours)
    majCompactEtat()
    // Bouton des réglages avancés, seulement si le lecteur les annonce
    $('[data-evs-liste="reglages"]').hidden = !(D.nombres && D.nombres.reglages > 0)
    var boutonRadio = $('[data-evs-liste="radios"]')
    boutonRadio.hidden = !(D.nombres && D.nombres.radios > 0)
    boutonRadio.classList.toggle('evs-actif', radio)
    titreAvecValeur('[data-evs-liste="radios"]', T.radiosTitre, radio ? nom : '', T.enCours)
    var boutonPodcast = $('[data-evs-liste="podcasts"]')
    boutonPodcast.hidden = !(D.nombres && D.nombres.podcasts > 0)
    boutonPodcast.classList.toggle('evs-actif', podcast)
    var nomPodcast = podcast && nom !== 'Podcast' ? nom : ''
    icone(boutonPodcast.querySelector('.evs-svg'), nomPodcast ? symboleService(nomPodcast) : 'evs-podcast')
    texte(boutonPodcast.querySelector('span:last-child'), nomPodcast || T.podcastsTitre)
    titreAvecValeur('[data-evs-liste="podcasts"]', T.podcastsTitre, podcast ? valeur('titre') : '', T.enCours)
    // Boutons Applications, Connect et Cloud : nom et icône de l'élément s'il est seul ; allumé pendant un récepteur de sa famille
    // Tous les services de streaming masqués : plus de bouton (il reste tant que la liste n'est pas lue, ou si l'un d'eux joue)
    $('[data-evs-liste="services"]').hidden = !!D.streamingVide && !service
    ;['applis', 'connect', 'cloud'].forEach(function (c) {
      var b = $('[data-evs-liste="' + c + '"]'), seul = (D.categories || {})[c], actif = !!rec && rec.famille === c
      b.hidden = !(D.nombres && D.nombres[c] > 0)
      if (seul) { icone(b.querySelector('.evs-svg'), seul.icone); texte(b.querySelector('span:last-child'), seul.nom) }
      b.classList.toggle('evs-actif', actif)
      titreAvecValeur('[data-evs-liste="' + c + '"]', T.categories[c], actif ? rec.nom : '', T.enCours)
    })
    majRangees()
  }
  $('[data-evs="icone_service"]').addEventListener('load', function () { this.hidden = false; this.nextElementSibling.style.display = 'none' })
  $('[data-evs="icone_service"]').addEventListener('error', function () { this.hidden = true; this.nextElementSibling.style.display = '' })
  // Met à jour la partie de la tuile liée à une info (logicalId) après un changement de valeur
  var maj = function (logicalId) {
    switch (logicalId) {
      case 'artiste': majPuces() // puis les textes
      case 'titre': case 'album': majTextes(); break
      case 'statut': majLecture(); majAnimation(); if (recepteur()) majRecepteur(); break
      case 'origine': majPlaylistBouton(); if (recepteur()) majRecepteur(); else majService(); break
      case 'recepteur': majRecepteur(); break
      case 'pochette': case 'appareil_bluetooth': majPochette(); break
      case 'caracteristiques': majCarac(); break
      case 'volume': if (Date.now() > etat.saisieJusqua) { etat.volume = parseInt(valeur('volume'), 10) || 0; dessinerVolume() } break
      case 'volume_db': if (Date.now() > etat.saisieJusqua) dessinerVolume(); break
      // Pas changé par la commande « Régler le pas du volume » : « 0,5 dB » ou « 2 % »
      case 'volume_pas': var pv = parseFloat(String(valeur('volume_pas')).replace(',', '.')); if (pv > 0) D.pasVolume = pv; break
      case 'ecran': case 'mode_ecran': case 'ecran_zoom': majEcran(); break
      case 'indicateurs': ['dsp', 'egaliseur', 'style_sonore', 'caisson'].forEach(maj); break
      case 'dsp': majReglage('dsp', valeur('dsp') == 1, T.dspOn, T.dspOff); break
      case 'egaliseur': case 'egaliseur_profil': majReglage('egaliseur', valeur('egaliseur') == 1, T.eqOn + (valeur('egaliseur_profil') !== '' ? ' : ' + valeur('egaliseur_profil') : ''), T.eqOff); break
      case 'style_sonore': majReglage('style', valeur('style_sonore') == 1, T.styleOn, T.styleOff); break
      case 'caisson': majReglage('caisson', valeur('caisson') == 1, T.caissonOn, T.caissonOff); break
      case 'sortie_dac': texte($('[data-evs="sortie_dac"] > span:last-child'), valeur('sortie_dac')); $('[data-evs="sortie_dac"]').hidden = valeur('sortie_dac') === ''; majAfficheur(); break
      case 'source': majCompactEtat(); icone($('[data-evs="ico_source"]'), iconePrise(valeur('source'), 'evs-streamer')); texte($('[data-evs="source"]'), valeur('source')); titreAvecValeur('[data-evs-liste="entrees"]', T.entreeTitre, valeur('source')); majRecepteur(); break
      case 'sortie': icone($('[data-evs="ico_sortie"]'), iconePrise(valeur('sortie'), 'evs-prise-rca')); texte($('[data-evs="sortie"]'), valeur('sortie')); titreAvecValeur('[data-evs-liste="sorties"]', T.sortieTitre, valeur('sortie')); break
      case 'file_attente': case 'mode_lecture': case 'paroles_dispo': majPuces(); break
      case 'avance_possible': majProgression(); break
      case 'reveil_heure': majReveil(); break
      case 'fondu_actif': if (D.fondu) { D.fondu.actif = valeur('fondu_actif') == 1; D.fondu.visible = D.fondu.visible || (D.fondu.actif && D.fondu.droit); majFondu() } break
      case 'muet': etat.muet = valeur('muet') == 1; dessinerVolume(); break
      case 'favori_local': majFavori(); majPlaylistBouton(); break
      case 'playlist_ajout': majPlaylistBouton(); majFavori(); break
      case 'position': if (Date.now() > barre.attenteJusqua) etat.position = parseInt(valeur('position'), 10) || 0; majProgression(); break
      case 'duree': majProgression(); break
      case 'lecture_locale': majPuces(); majService(); break
      case 'etat': majAlimentation(); majRecepteur(); majBloque(); majAnimation(); break
      // Radio, début d'écoute et lecteur bloqué
      case 'lecture_radio': majRadio(); majFavori(); majPlaylistBouton(); majPuces(); majProgression(); majPochette(); break
      // Podcast : puces masquées ou revenues
      case 'lecture_podcast': majPuces(); majService(); majAlimentation(); break
      case 'debut_ecoute': majProgression(); break
      case 'etat_bloque': majBloque(); majAlimentation(); break
    }
  }

  /* ---------- Plein écran : la carte passe dans le body le temps de l'affichage ---------- */
  var repere = document.createComment('eversolo')
  // Entre ou sort du plein écran (la carte passe dans le body, un repère garde sa place)
  // Sur mobile, les bandeaux de Jeedom sont cachés pour que le bouton de sortie, en haut, reste toujours visible (eversolo.mobile.js)
  var retablirPage = null, arreterPivot = null
  // Info-bulles au doigt (eversolo.bulle.js)
  if (!D.bulles) carte.classList.add('evs-sans-bulle')
  else if (window.eversoloBulles) window.eversoloBulles(carte)
  var basculerPlein = function () {
    var b = carte.querySelector('[data-evs-action="plein"]')
    if (!carte.classList.contains('evs-plein')) {
      carte.parentNode.insertBefore(repere, carte)
      document.body.appendChild(carte)
      carte.classList.add('evs-plein')
      if ((D.mobile || window.innerWidth < 700) && window.eversoloPleinMobile) {
        carte.classList.add('evs-plein-mobile')
        retablirPage = window.eversoloPleinMobile(carte, function () { if (carte.classList.contains('evs-plein')) basculerPlein() }, D.pleinBarres)
      } else if (window.eversoloPleinNavigateur) {
        // Ordinateur et grande tablette : le navigateur cache aussi ses barres ; Échap avec une fenêtre ouverte ne ferme qu'elle
        retablirPage = window.eversoloPleinNavigateur(carte, function () {}, function () {
          if (carte.classList.contains('evs-plein') && !(window.eversoloFermerDevant && window.eversoloFermerDevant())) basculerPlein()
        }, D.pleinBarres)
      }
      // Option de l'équipement « Quand l'appareil pivote » : quitter le plein écran
      if (D.pleinPivote === 'quitter' && window.eversoloPivote) arreterPivot = window.eversoloPivote(function () { if (carte.classList.contains('evs-plein')) basculerPlein() })
      b.querySelector('i').className = 'fas fa-compress'
      b.title = T.quitter
    } else {
      carte.classList.remove('evs-plein', 'evs-plein-mobile')
      if (retablirPage) { retablirPage(); retablirPage = null }
      if (arreterPivot) { arreterPivot(); arreterPivot = null }
      if (repere.parentNode) repere.parentNode.replaceChild(carte, repere)
      // Tuile redessinée par Jeedom entre-temps : sa place est prise, l'ancienne carte s'en va
      else carte.remove()
      b.querySelector('i').className = 'fas fa-expand'
      b.title = T.plein
      // Fenêtre de liste ouverte pendant le plein écran : fermée avec lui
      var fenetre = document.getElementById('md_eversoloListes')
      if (fenetre && fenetre._jeeDialog) fenetre._jeeDialog.close()
    }
    b.setAttribute('aria-label', b.title)
    majTheme()
  }
  // Échap : le navigateur ne la reçoit pas (Safari quitterait son propre plein écran) ; pour les fenêtres, voir desktop/js/eversolo.echap.js
  ecouter(document, 'keydown', function (e) { if (e.key == 'Escape' && carte.classList.contains('evs-plein')) { e.preventDefault(); basculerPlein() } })

  /* ---------- Fondu de volume (expérimental) : petit bouton activer / désactiver ---------- */
  var bFondu = $('[data-evs-action="fondu"]')
  var majFondu = function () {
    if (!bFondu || !D.fondu) return
    // Caché pendant une entrée externe : le lecteur ne sait pas quand une piste commence et finit
    var rf = recepteur()
    bFondu.hidden = !D.fondu.visible || (!!rf && rf.famille === 'entrees')
    // Icône selon les fondus actifs : sortie seule (descente), entrée seule (montée), les deux (creux)
    var ligne = bFondu.querySelector('.evs-fondu-ligne')
    if (ligne) ligne.setAttribute('d', D.fondu.fin && D.fondu.debut ? 'M1 7 L6 7 L9 17 L15 17 L18 7 L23 7' : (D.fondu.fin ? 'M2 6 L9 6 L15 18 L22 18' : 'M2 18 L9 18 L15 6 L22 6'))
    var famille = D.fondu.fin && D.fondu.debut ? 'fade_both' : (D.fondu.fin ? 'fade_out' : 'fade_in')
    tplBouton(bFondu, famille + (D.fondu.actif ? '' : '_off'))
    bFondu.classList.toggle('evs-fondu-actif', !!D.fondu.actif)
    bFondu.setAttribute('aria-pressed', D.fondu.actif ? 'true' : 'false')
    bFondu.title = D.fondu.actif ? T.fonduOn : T.fonduOff
    bFondu.setAttribute('aria-label', bFondu.title)
  }
  /* Un clic sur le bouton du fondu ouvre la fenêtre « Fondu de volume » (même présentation que le mode de lecture) ; la fenêtre
     prévient la tuile du choix par window.evsFondu[id] (choix : fin, debut, les2 ou off) ; les durées se règlent dans la page de l'équipement */
  window.evsFondu = window.evsFondu || {}
  // Favori ajouté ou retiré dans une fenêtre : la puce « Favoris » apparaît ou disparaît sans attendre
  window.evsFavoris = window.evsFavoris || {}
  window.evsFavoris[D.id] = function (total) { if (D.nombres) { D.nombres.favoris = total; majPuces() } }
  if (D.fondu) window.evsFondu[D.id] = function (k) {
    D.fondu.actif = k != 'off'
    if (k != 'off') { D.fondu.fin = k != 'debut'; D.fondu.debut = k != 'fin' }
    majFondu()
  }
  var ouvrirFondu = function () {
    if (D.fondu && window.eversoloOuvrirListe) window.eversoloOuvrirListe(D.id, 'fondu', T.fonduTitre, 4)
  }
  majFondu()

  /* ---------- Cœur des favoris du lecteur ; aussi pour le streaming, dans la liste du plugin (favori_local : 0 pas de favori possible, 1 pas favori, 2 favori) ---------- */
  var bCoeur = $('[data-evs-action="favori"]')
  // Fichier de la bibliothèque (playlist_ajout à 1) : figé avec « Lecture seule » ; streaming : le droit de commander suffit
  var coeurModifiable = function () { return parseInt(valeur('playlist_ajout'), 10) === 1 ? D.favoriModifiable : D.favoriStreaming }
  var majFavori = function () {
    if (!bCoeur) return
    var v = parseInt(valeur('favori_local'), 10) || 0
    bCoeur.hidden = v < 1 || estRadio() || !!recepteur()
    var fav = v === 2
    bCoeur.classList.toggle('evs-coeur-actif', fav)
    bCoeur.setAttribute('aria-pressed', fav ? 'true' : 'false')
    bCoeur.querySelector('i').className = (fav ? 'fas' : 'far') + ' fa-heart'
    var modifiable = coeurModifiable()
    poserBulle(bCoeur, modifiable ? (fav ? T.favoriRetirer : T.favoriAjouter) : T.favoriLecture)
    bCoeur.setAttribute('data-evs-lecture-seule', modifiable ? '0' : '1')
  }
  // Ajoute ou retire le titre en cours des favoris du lecteur : affichage tout de suite, retour en arrière si le lecteur refuse
  var basculerFavori = function () {
    if (!coeurModifiable() || !window.jQuery) return
    var avant = parseInt(valeur('favori_local'), 10) === 2
    bCoeur.classList.toggle('evs-coeur-actif', !avant)
    bCoeur.querySelector('i').className = (avant ? 'far' : 'fas') + ' fa-heart'
    var retour = function (message) {
      majFavori()
      if (message && jQuery.fn.showAlert) jQuery.fn.showAlert({ message: message, level: 'danger' })
    }
    jQuery.post('plugins/eversolo/core/ajax/eversolo.ajax.php', { action: 'basculerFavori', id: D.id, valeur: avant ? 0 : 1 }, function (r) {
      var j = typeof r == 'string' ? JSON.parse(r) : r
      if (j.state != 'ok') return retour(j.result)
      // La puce « Favoris » apparaît dès le premier favori
      if (j.result) window.evsFavoris[D.id](j.result.total)
    }, 'text').fail(function () { retour('') })
  }

  /* ---------- Ajout du titre en cours à une playlist de l'appareil (valeur de playlist_ajout : 0 non, 1 bibliothèque, 2 streaming) ----------
     Le bouton ouvre la fenêtre « Ajouter à une playlist de l'appareil » (même présentation que la liste des playlists) */
  var bPl = carte.querySelector('[data-evs-action="playlist"]'), plRefus = ''
  var majPlaylistBouton = function () {
    if (!bPl) return
    var v = parseInt(valeur('playlist_ajout'), 10) || 0, service = String(valeur('origine'))
    // Service sans ajout possible (Amazon Music, SoundCloud), quand un de ses titres joue : bouton grisé, la raison dans l'infobulle et au clic
    plRefus = v < 1 && parseInt(valeur('favori_local'), 10) > 0 && (D.sansPlaylist || []).indexOf(service) >= 0 ? T.playlistRefus.replace('%s', service) : ''
    bPl.hidden = (v < 1 && !plRefus) || estRadio() || !!recepteur() || !D.playlistModifiable
    bPl.setAttribute('aria-disabled', plRefus ? 'true' : 'false')
    poserBulle(bPl, plRefus || T.playlistAjoutTitre)
  }
  if (bPl) bPl.addEventListener('click', function (e) {
    e.preventDefault(); e.stopPropagation()
    if (plRefus) { if (window.jQuery && jQuery.fn.showAlert) jQuery.fn.showAlert({ message: plRefus, level: 'warning' }); return }
    if (window.eversoloOuvrirListe) window.eversoloOuvrirListe(D.id, 'playlistAjout', T.playlistAjoutTitre, 0)
  })

  /* ---------- Boutons ---------- */
  carte.addEventListener('click', function (e) {
    var b = e.target.closest('[data-evs-action]')
    if (!b || !carte.contains(b) || b.disabled) return
    switch (b.getAttribute('data-evs-action')) {
      case 'precedent': executer('precedent'); break
      case 'suivant': executer('suivant'); break
      case 'lecture': executer(estBloque() || valeur('statut') == 'Lecture' ? 'pause' : 'lecture'); break
      case 'muet': couperSon(!etat.muet); break
      case 'fondu': ouvrirFondu(); break
      case 'favori': basculerFavori(); break
      case 'plus': pasVolume(1); break
      case 'moins': pasVolume(-1); break
      case 'liste':
        var type = b.getAttribute('data-evs-liste')
        window.eversoloOuvrirListe(D.id, type, D.titresListes[type] || '', (D.nombres && D.nombres[type]) || 0)
        break
      case 'ecran': executer(valeur('ecran') == 0 && valeur('ecran') !== '' ? 'ecran_on' : 'ecran_off'); break
      case 'plein': basculerPlein(); break
      case 'alimentation': executer(valeur('etat') == 1 ? 'eteindre' : (D.liaisonWifi ? 'allumer_secondaire' : 'allumer')); break
      case 'redemarrer': if (window.eversoloOuvrirListe) window.eversoloOuvrirListe(D.id, 'redemarrer', T.redemarrerTitre, 2); break
      case 'veille': executer('veille'); break
    }
  })

  /* ---------- Mises à jour en direct ---------- */
  // Une seule fonction par commande, partagée par toutes les tuiles du lecteur (dashboard, vues, plein écran)
  window.eversoloTuiles = window.eversoloTuiles || { parCmd: {}, recevoir: function (_options) {
    var lien = window.eversoloTuiles.parCmd[_options.cmd_id]
    if (!lien) return
    var v = (_options.value !== undefined) ? _options.value : _options.display_value
    lien.forEach(function (l) { l(v) })
  } }
  // Fonction appelée par Jeedom à chaque nouvelle valeur d'une info : mémorise puis met à jour la tuile
  var appliquer = function (logicalId) {
    return function (v) {
      if (!document.body.contains(carte)) return
      D.commandes[logicalId].valeur = v
      maj(logicalId)
    }
  }
  // Point d'entrée des mises à jour Jeedom (jeedom.cmd.update), relayé au registre partagé des tuiles
  var recevoir = function (_options) { window.eversoloTuiles.recevoir(_options) }
  Object.keys(D.commandes).forEach(function (logicalId) {
    var c = D.commandes[logicalId]
    if (c.type != 'info') return
    var liens = (window.eversoloTuiles.parCmd[c.id] || []).filter(function (l) { return l.carte && document.body.contains(l.carte) })
    var l = appliquer(logicalId); l.carte = carte
    liens.push(l)
    window.eversoloTuiles.parCmd[c.id] = liens
    // Tuile redessinée sur place : Jeedom appelle déjà le registre partagé pour cette commande
    if (window.eversoloTuiles.redessin === D.id) return
    if (typeof jeedom.cmd.addUpdateFunction == 'function') {
      jeedom.cmd.addUpdateFunction(c.id, recevoir)
    } else {
      jeedom.cmd.update[c.id] = recevoir
    }
  })
  // « i » à côté du modèle : ouvre la fiche résumée du modèle (texte construit sans HTML, lien officiel dans une nouvelle fenêtre)
  var bFiche = carte.querySelector('[data-evs-action="fiche-modele"]'), boiteFiche = carte.querySelector('.evs-fiche-modele')
  if (bFiche && boiteFiche && D.ficheModele) {
    bFiche.hidden = false
    var fermerFiche = function () { boiteFiche.hidden = true; bFiche.setAttribute('aria-expanded', 'false') }
    var construireFiche = function () {
      var F = D.ficheModele
      boiteFiche.textContent = ''
      var bx = document.createElement('button'); bx.type = 'button'; bx.className = 'evs-fm-fermer'; bx.setAttribute('data-role', 'none'); bx.setAttribute('aria-label', 'Fermer'); window.eversoloCroix(bx, carte, D.boutonsCarres, D.mobile || window.innerWidth < 700)
      bx.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); fermerFiche(); bFiche.focus() })
      boiteFiche.appendChild(bx)
      var h = document.createElement('h4'); h.textContent = F.titre || ''; boiteFiche.appendChild(h)
      if (F.lignes && F.lignes.length) {
        var dl = document.createElement('dl')
        F.lignes.forEach(function (l) {
          var dt = document.createElement('dt'); dt.textContent = l[0]; dl.appendChild(dt)
          var dd = document.createElement('dd'); dd.textContent = l[1]; dl.appendChild(dd)
        })
        boiteFiche.appendChild(dl)
      } else {
        var p0 = document.createElement('p'); p0.className = 'evs-fm-note'; p0.textContent = 'Pas encore de fiche pour ce modèle.'; boiteFiche.appendChild(p0)
      }
      if (F.note) { var pn = document.createElement('p'); pn.className = 'evs-fm-note'; pn.textContent = F.note; boiteFiche.appendChild(pn) }
      if (F.lien && /^https:\/\//.test(F.lien)) {
        var a = document.createElement('a'); a.className = 'evs-fm-lien'; a.style.setProperty('color', 'rgb(147, 197, 253)', 'important'); a.href = F.lien; a.target = '_blank'; a.rel = 'noopener noreferrer'; a.textContent = 'Documentation officielle ↗'
        a.addEventListener('click', function (e) { e.stopPropagation() })
        boiteFiche.appendChild(a)
      }
    }
    bFiche.addEventListener('click', function (e) {
      e.preventDefault(); e.stopPropagation()
      if (!boiteFiche.hidden) { fermerFiche(); return }
      construireFiche(); boiteFiche.hidden = false; bFiche.setAttribute('aria-expanded', 'true')
    })
    boiteFiche.addEventListener('click', function (e) { e.stopPropagation() })
    ecouter(document, 'click', function () { if (!boiteFiche.hidden) fermerFiche() })
    ecouter(document, 'keydown', function (e) { if (e.key == 'Escape' && !boiteFiche.hidden) { e.preventDefault(); fermerFiche() } })
  }
  // Bouton à droite des caractéristiques : fiche technique du morceau, lue en direct sur le lecteur (infos du lecteur seulement)
  var bPiste = carte.querySelector('[data-evs-action="fiche-piste"]'), boitePiste = carte.querySelector('.evs-fiche-piste')
  if (bPiste && boitePiste) {
    var fermerPiste = function () { boitePiste.hidden = true; bPiste.setAttribute('aria-expanded', 'false') }
    var remplirPiste = function (lignes, message) {
      boitePiste.textContent = ''
      var bx = document.createElement('button'); bx.type = 'button'; bx.className = 'evs-fm-fermer'; bx.setAttribute('data-role', 'none'); bx.setAttribute('aria-label', 'Fermer'); window.eversoloCroix(bx, carte, D.boutonsCarres, D.mobile || window.innerWidth < 700)
      bx.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); fermerPiste(); bPiste.focus() })
      boitePiste.appendChild(bx)
      var h = document.createElement('h4'); h.textContent = 'Fiche technique du morceau'; boitePiste.appendChild(h)
      if (lignes && lignes.length) {
        var dl = document.createElement('dl')
        lignes.forEach(function (l) {
          var dt = document.createElement('dt'); dt.textContent = l[0]; dl.appendChild(dt)
          var dd = document.createElement('dd'); dd.textContent = l[1]; dl.appendChild(dd)
        })
        boitePiste.appendChild(dl)
      } else {
        var p0 = document.createElement('p'); p0.className = 'evs-fm-note'; p0.textContent = message || 'Aucune information.'; boitePiste.appendChild(p0)
      }
    }
    bPiste.addEventListener('click', function (e) {
      e.preventDefault(); e.stopPropagation()
      if (!boitePiste.hidden) { fermerPiste(); return }
      remplirPiste(null, 'Lecture des informations…'); boitePiste.hidden = false; bPiste.setAttribute('aria-expanded', 'true')
      jQuery.post('plugins/eversolo/core/ajax/eversolo.ajax.php', { action: 'ficheTechnique', id: D.id }, function (r) {
        var j = typeof r == 'string' ? JSON.parse(r) : r
        if (boitePiste.hidden) return
        if (j.state != 'ok') { remplirPiste(null, j.result); return }
        remplirPiste(j.result, 'Aucune information pour ce morceau.')
      }, 'text').fail(function () { if (!boitePiste.hidden) remplirPiste(null, 'Lecteur injoignable.') })
    })
    boitePiste.addEventListener('click', function (e) { e.stopPropagation() })
    ecouter(document, 'click', function () { if (!boitePiste.hidden) fermerPiste() })
    ecouter(document, 'keydown', function (e) { if (e.key == 'Escape' && !boitePiste.hidden) { e.preventDefault(); fermerPiste() } })
  }
  // Boutons « template précédent / suivant » (affichage template, droit de modification) : le serveur passe au template voisin et rend la tuile,
  // redessinée sur place sans recharger la page (mobile ; ordinateur aussi, avec le plein écran gardé). Sans tuile rendue, la page se recharge
  // Bouton actionné au clavier : la nouvelle tuile lui rend la main (lu avant de le griser, ce qui lui retire la main)
  var clavier = null
  var retenirClavier = function (b) { try { clavier = !D.mobile && b.matches(':focus-visible') ? b.getAttribute('data-evs-action') : null } catch (e) { clavier = null } }
  var redessiner = function (html) {
    var neuve = html && !racine.classList.contains('editingMode') ? jQuery(jQuery.parseHTML(html, document, true)).filter('.eqLogic')[0] : null
    if (!neuve) { window.location.reload(); return }
    var plein = carte.classList.contains('evs-plein')
    // Le navigateur garde son plein écran pendant l'échange : il refuserait d'y revenir sans un nouvel appui
    window.eversoloPleinGarde = plein
    if (plein) basculerPlein()
    surveillances.forEach(function (f) { f() })
    // Une bulle d'aide affichée resterait seule à l'écran : elles partent avec l'ancienne tuile
    Array.prototype.forEach.call(racine.querySelectorAll('*'), function (el) { if (el._tippy) el._tippy.destroy() })
    // Taille et classes posées par Jeedom gardées, celles du plugin remplacées ; l'identifiant change avant le contenu, car le script de la tuile le cherche
    var gardees = Array.prototype.filter.call(racine.classList, function (c) { return !/^evs-/.test(c) }), avant = [racine.offsetWidth, racine.offsetHeight]
    racine.className = neuve.className
    gardees.forEach(function (c) { racine.classList.add(c) })
    racine.setAttribute('data-eqLogic_uid', neuve.getAttribute('data-eqLogic_uid'))
    window.eversoloTuiles.redessin = D.id
    try { jQuery(racine).html(neuve.innerHTML) } finally { window.eversoloTuiles.redessin = null }
    if (!D.mobile) replacer(neuve, avant)
    var b = plein && racine.querySelector('[data-evs-action="plein"]')
    if (b) b.click()
    window.eversoloPleinGarde = false
    var c = clavier && document.querySelector('[data-eqLogic_uid="' + racine.getAttribute('data-eqLogic_uid') + '"] [data-evs-action="' + clavier + '"]')
    if (c) c.focus({ preventScroll: true })
  }
  // Ordinateur : la nouvelle tuile prend la hauteur de son template, puis Jeedom l'aligne et replace les autres tuiles (un design garde ses tailles)
  // Entrées : la tuile rendue par le serveur, [largeur, hauteur] avant le changement
  var replacer = function (neuve, avant) {
    var U = window.jeedomUtils || {}, grille = racine.parentNode
    try { if (U.initTooltips) U.initTooltips(racine) } catch (e) {}
    if (racine.getAttribute('data-version') === 'dplan') return
    racine.style.width = neuve.style.width
    racine.style.height = neuve.style.height
    try { if (U.positionEqLogic) U.positionEqLogic(D.id, false) } catch (e) {}
    if (racine.offsetWidth === avant[0] && racine.offsetHeight === avant[1]) return
    try {
      var p = window.Packery && window.Packery.data ? window.Packery.data(grille) : jQuery(grille).data('packery')
      if (p) p.layout()
    } catch (e) {}
  }
  var navTpl = carte.querySelector('.evs-tpl-nav')
  if (navTpl && D.navTemplates && D.navTemplates.length > 1) {
    navTpl.hidden = false
    var posTpl = -1
    D.navTemplates.forEach(function (t, i) { if (D.template && t.id === D.template.id) posTpl = i })
    var voisinTpl = function (sens) { var n = D.navTemplates.length; return D.navTemplates[posTpl < 0 ? (sens > 0 ? 0 : n - 1) : (posTpl + sens + n) % n] }
    var bPrec = navTpl.querySelector('[data-evs-action="tpl-prec"]'), bSuiv = navTpl.querySelector('[data-evs-action="tpl-suiv"]')
    bPrec.title = bPrec.getAttribute('aria-label') + ' : ' + voisinTpl(-1).nom
    bSuiv.title = bSuiv.getAttribute('aria-label') + ' : ' + voisinTpl(1).nom
    // Point entre les flèches : bascule clair / sombre (absent quand la variante suit le thème Jeedom)
    var bVar = navTpl.querySelector('[data-evs-action="tpl-var"]')
    var varTpl = D.varianteTpl
    if (bVar && (varTpl === 'clair' || varTpl === 'sombre')) {
      bVar.hidden = false
      bVar.title = bVar.getAttribute('aria-label') + ' : ' + (varTpl === 'clair' ? 'passer en sombre' : 'passer en clair')
      bVar.addEventListener('click', function (e) {
        e.preventDefault(); e.stopPropagation()
        retenirClavier(bVar)
        bPrec.disabled = bSuiv.disabled = bVar.disabled = true
        jQuery.post('plugins/eversolo/core/ajax/eversolo.ajax.php', { action: 'templateVariante', id: D.id, tuile: racine.getAttribute('data-version') }, function (r) {
          var j = typeof r == 'string' ? JSON.parse(r) : r
          if (j.state != 'ok') { bPrec.disabled = bSuiv.disabled = bVar.disabled = false; if (jQuery.fn.showAlert) jQuery.fn.showAlert({ message: j.result, level: 'danger' }); return }
          redessiner(j.result && j.result.html)
        }, 'text').fail(function () { bPrec.disabled = bSuiv.disabled = bVar.disabled = false })
      })
    }
    ;[[bPrec, -1], [bSuiv, 1]].forEach(function (d) {
      d[0].addEventListener('click', function (e) {
        e.preventDefault(); e.stopPropagation()
        retenirClavier(d[0])
        bPrec.disabled = bSuiv.disabled = true
        jQuery.post('plugins/eversolo/core/ajax/eversolo.ajax.php', { action: 'templateVoisin', id: D.id, sens: d[1], tuile: racine.getAttribute('data-version') }, function (r) {
          var j = typeof r == 'string' ? JSON.parse(r) : r
          if (j.state != 'ok') { bPrec.disabled = bSuiv.disabled = false; if (jQuery.fn.showAlert) jQuery.fn.showAlert({ message: j.result, level: 'danger' }); return }
          redessiner(j.result && j.result.html)
        }, 'text').fail(function () { bPrec.disabled = bSuiv.disabled = false })
      })
    })
  }
  // Avance de la barre de progression entre deux relevés du démon
  var minuterie = setInterval(function () {
    if (!document.body.contains(carte)) { clearInterval(minuterie); return }
    if (estDirect()) {
      majProgression()
    } else if (valeur('statut') == 'Lecture') {
      etat.position++
      majProgression()
    }
  }, 1000)


  /* ---------- Afficheur du template (décoratif, animé seulement en lecture) ---------- */
  var majAfficheur = function () {}
  if (TPL && D.template.type && D.template.mode !== 'non') {
    var type = D.template.type
    var zone = $('.evs-etats')
    var dac = $('[data-evs="sortie_dac"]')
    if (type === 'vfd' || type === 'dig') {
      carte.classList.add('evs-aff-texte')
    } else if (zone) {
      var aff = document.createElement('span')
      aff.className = 'evs-afficheur evs-aff-' + type
      aff.setAttribute('aria-hidden', 'true')
      var NS = 'http://www.w3.org/2000/svg'
      var n = function (k) { var b = ''; for (var i = 0; i < k; i++) b += '<i></i>'; return b }
      if (type === 'vu') {
        var un = function (x, cl) {
          var t = ''
          for (var i = 0; i <= 8; i++) { var a = (-50 + i * 12.5) * Math.PI / 180; t += '<line x1="' + (x + 28 * Math.sin(a)).toFixed(1) + '" y1="' + (36 - 28 * Math.cos(a)).toFixed(1) + '" x2="' + (x + 24 * Math.sin(a)).toFixed(1) + '" y2="' + (36 - 24 * Math.cos(a)).toFixed(1) + '" stroke="var(--evs-aff-echelle)" stroke-width="1"/>' }
          t += '<path d="M' + (x + 28 * Math.sin(0.35)).toFixed(1) + ' ' + (36 - 28 * Math.cos(0.35)).toFixed(1) + ' A28 28 0 0 1 ' + (x + 28 * Math.sin(0.87)).toFixed(1) + ' ' + (36 - 28 * Math.cos(0.87)).toFixed(1) + '" fill="none" stroke="var(--evs-aff-zonerouge)" stroke-width="2.4"/>'
          return t + '<line class="aig ' + cl + '" x1="' + x + '" y1="36" x2="' + x + '" y2="10" stroke="var(--evs-aff-aiguille)" stroke-width="1.3"/>'
        }
        aff.innerHTML = '<svg viewBox="0 0 120 40" preserveAspectRatio="none">' + un(30, 'g') + un(90, 'd') + '</svg>'
      } else if (type === 'vu1') {
        // Deux vumètres ronds, gauche et droite (Laiton)
        var rond = function (cx, cl) {
          var tv = ''
          for (var j = 0; j <= 10; j++) { var al = (-55 + j * 11) * Math.PI / 180; tv += '<line x1="' + (cx + 25 * Math.sin(al)).toFixed(1) + '" y1="' + (36 - 25 * Math.cos(al)).toFixed(1) + '" x2="' + (cx + (j % 5 ? 22 : 20) * Math.sin(al)).toFixed(1) + '" y2="' + (36 - (j % 5 ? 22 : 20) * Math.cos(al)).toFixed(1) + '" stroke="var(--evs-aff-echelle)" stroke-width="' + (j % 5 ? 0.8 : 1.4) + '"/>' }
          tv += '<path d="M' + (cx + 25 * Math.sin(0.5)).toFixed(1) + ' ' + (36 - 25 * Math.cos(0.5)).toFixed(1) + ' A25 25 0 0 1 ' + (cx + 25 * Math.sin(0.96)).toFixed(1) + ' ' + (36 - 25 * Math.cos(0.96)).toFixed(1) + '" fill="none" stroke="var(--evs-aff-zonerouge)" stroke-width="3"/>'
          return '<circle cx="' + cx + '" cy="36" r="3" fill="var(--evs-aff-aiguille)"/>' + tv + '<line class="aig ' + cl + '" x1="' + cx + '" y1="36" x2="' + cx + '" y2="12" stroke="var(--evs-aff-aiguille)" stroke-width="1.5"/>'
        }
        aff.innerHTML = '<svg viewBox="0 0 120 40">' + rond(30, 'g') + rond(90, 'd') + '</svg>'
      } else if (type === 'vu2') {
        // Deux vumètres d'ampli à tubes (gauche, droite) : face ambrée éclairée, bords assombris, aiguilles fines, voyant orangé
        var lampe = function (cx, cl) {
          var t2 = ''
          for (var k = 0; k <= 10; k++) { var a2 = (-52 + k * 10.4) * Math.PI / 180; var l2 = (k % 5 ? 3 : 5); t2 += '<line x1="' + (cx + 27 * Math.sin(a2)).toFixed(1) + '" y1="' + (38 - 27 * Math.cos(a2)).toFixed(1) + '" x2="' + (cx + (27 - l2) * Math.sin(a2)).toFixed(1) + '" y2="' + (38 - (27 - l2) * Math.cos(a2)).toFixed(1) + '" stroke="' + (k >= 7 ? 'var(--evs-aff-zonerouge)' : 'var(--evs-aff-echelle)') + '" stroke-width="' + (k % 5 ? 0.8 : 1.4) + '"/>' }
          return t2 + '<text x="' + cx + '" y="22" text-anchor="middle" font-size="7" font-family="serif" font-style="italic" fill="var(--evs-aff-echelle)">VU</text><line class="aig ' + cl + '" x1="' + cx + '" y1="38" x2="' + cx + '" y2="9" stroke="var(--evs-aff-aiguille)" stroke-width="1.1"/><circle cx="' + cx + '" cy="38" r="3" fill="var(--evs-aff-aiguille)"/><circle class="voy" cx="' + (cx + 33) + '" cy="7" r="2.2" fill="var(--evs-aff-lampe)"/>'
        }
        aff.innerHTML = '<svg viewBox="0 0 160 40" preserveAspectRatio="none"><defs><radialGradient id="evs-vig-' + D.id + '" cx="50%" cy="100%" r="80%"><stop offset="60%" stop-color="#000" stop-opacity="0"/><stop offset="100%" stop-color="#000" stop-opacity=".55"/></radialGradient></defs><rect width="160" height="40" fill="url(#evs-vig-' + D.id + ')"/>' + lampe(40, 'v2 g') + lampe(120, 'v2 d') + '</svg>'
      } else if (type === 'barre') { aff.innerHTML = '<b></b><b></b>'
      } else if (type === 'dot') { aff.innerHTML = n(5)
      } else if (type === 'wave') { aff.innerHTML = n(10)
      } else if (type === 'tube') { aff.innerHTML = n(4)
      } else if (type === 'led') { aff.innerHTML = '<b></b><b></b>'
      } else if (type === 'dial') {
        // Échelle de vumètre en dB (−∞ à +3) commune, deux voies (G et D) aux aiguilles décoratives indépendantes, qui reviennent à −∞ à l'arrêt
        var dB = [['−∞', 0], ['−20', .18], ['−10', .4], ['−7', .52], ['−5', .62], ['−3', .74], ['0', .88], ['+3', 1]]
        var tk = ''
        dB.forEach(function (d) {
          var x = 12 + d[1] * 108, rouge = d[1] >= .88, c = rouge ? 'var(--evs-aff-pointeur)' : 'var(--evs-aff-echelle)'
          tk += '<line x1="' + x.toFixed(1) + '" y1="11" x2="' + x.toFixed(1) + '" y2="15" stroke="' + c + '"/><text x="' + x.toFixed(1) + '" y="8" fill="' + c + '" font-size="6.5" text-anchor="middle" font-family="sans-serif">' + d[0] + '</text>'
        })
        aff.innerHTML = '<svg viewBox="0 0 128 36">' + tk + '<line x1="12" y1="21" x2="120" y2="21" stroke="var(--evs-aff-echelle)" opacity=".35"/><line x1="12" y1="30" x2="120" y2="30" stroke="var(--evs-aff-echelle)" opacity=".35"/>' +
          '<text x="3" y="23" fill="var(--evs-aff-echelle)" font-size="6" font-family="sans-serif">G</text><text x="3" y="32" fill="var(--evs-aff-echelle)" font-size="6" font-family="sans-serif">D</text>' +
          '<g class="ptr" transform="translate(12 0)"><line class="osc" x1="0" y1="16.5" x2="0" y2="25.5" stroke="var(--evs-aff-pointeur)" stroke-width="1.6"/></g><g class="ptr" transform="translate(12 0)"><line class="osc osc2" x1="0" y1="25.5" x2="0" y2="34.5" stroke="var(--evs-aff-pointeur)" stroke-width="1.6"/></g></svg>'
      }
      // L'afficheur est centré dans l'espace libre de la barre du bas, entre les indicateurs de gauche et ceux de droite
      zone.querySelector('.evs-aff-zone').appendChild(aff)
    }
    // Animation (normale, réduite, lente) : amplitude réduite pour « réduite » et « lente », vitesse plus lente pour « lente »
    // Afficheur fixe : posé en début de course réduite (aiguille calme près du 0 dB)
    var appliquerAnim = function () {
      carte.classList.toggle('evs-amp-reduite', D.template.mode === 'fixe' || D.template.animation === 'reduite' || D.template.animation === 'lente')
      carte.classList.toggle('evs-anim-lente', D.template.animation === 'lente')
      carte.classList.toggle('evs-aff-fixe', D.template.mode === 'fixe')
    }
    appliquerAnim()
    // Clic sur l'afficheur animé : normale, puis réduite, puis lente, en boucle (appliqué tout de suite, puis enregistré dans l'équipement)
    var affClic = carte.querySelector('.evs-aff-zone .evs-afficheur')
    if (affClic && D.template.mode === 'anime' && D.template.peutModifier) {
      var nomsAnim = { normal: 'normale', reduite: 'réduite', lente: 'lente' }
      var titreAnim = function () { affClic.title = 'Animation ' + nomsAnim[D.template.animation] + ' (clic : changer)' }
      affClic.style.cursor = 'pointer'
      titreAnim()
      affClic.addEventListener('click', function (e) {
        e.preventDefault(); e.stopPropagation()
        var ordre = ['normal', 'reduite', 'lente']
        var avant = D.template.animation
        D.template.animation = ordre[(ordre.indexOf(avant) + 1) % 3]
        appliquerAnim(); titreAnim()
        jQuery.post('plugins/eversolo/core/ajax/eversolo.ajax.php', { action: 'templateAnimation', id: D.id, valeur: D.template.animation }, function (r) {
          var j = typeof r == 'string' ? JSON.parse(r) : r
          if (j.state != 'ok') { D.template.animation = avant; appliquerAnim(); titreAnim(); if (jQuery.fn.showAlert) jQuery.fn.showAlert({ message: j.result, level: 'danger' }) }
        }, 'text').fail(function () { D.template.animation = avant; appliquerAnim(); titreAnim() })
      })
    }
    // Afficheur synchronisé : niveaux réels du lecteur (vumètre gauche/droite, spectre), lus environ 3 fois par seconde
    // par un démon à part, demandés seulement pendant la lecture et quand la tuile est visible ; réglage d'accessibilité respecté
    var affS = carte.querySelector('.evs-aff-zone .evs-afficheur')
    if (affS && D.template.mode === 'synchro' && !(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches)) {
      carte.classList.add('evs-aff-synchro')
      var bornes = { vu: 50, vu1: 55, vu2: 44 }
      var moyenne = function (t, a, b) { var s = 0, k = 0; for (var i = a; i < b && i < t.length; i++) { s += t[i]; k++ } return k ? s / k : 0 }
      var appliquerNiveaux = function (n) {
        var vu = (n && n.vu) || [0, 0], sp = (n && n.sp) || [], g = +vu[0] || 0, d = +vu[1] || 0
        if (bornes[type]) {
          var aigs = affS.querySelectorAll('.aig')
          if (aigs[0]) aigs[0].style.transform = 'rotate(' + (-bornes[type] + 2 * bornes[type] * g).toFixed(1) + 'deg)'
          if (aigs[1]) aigs[1].style.transform = 'rotate(' + (-bornes[type] + 2 * bornes[type] * d).toFixed(1) + 'deg)'
        } else if (type === 'barre' || type === 'led') {
          var bs = affS.querySelectorAll('b')
          if (bs[0]) bs[0].style.setProperty('--evs-niv', g.toFixed(2))
          if (bs[1]) bs[1].style.setProperty('--evs-niv', d.toFixed(2))
        } else if (type === 'dial') {
          var os = affS.querySelectorAll('.osc')
          if (os[0]) os[0].style.transform = 'translateX(' + (g * 108).toFixed(1) + 'px)'
          if (os[1]) os[1].style.transform = 'translateX(' + (d * 108).toFixed(1) + 'px)'
        } else {
          var is = affS.querySelectorAll('i'), k = is.length
          is.forEach(function (el, j) {
            var v = sp.length ? moyenne(sp, Math.floor(j * sp.length / k), Math.floor((j + 1) * sp.length / k)) : (g + d) / 2
            if (type === 'tube') el.style.opacity = (0.35 + 0.65 * v).toFixed(2)
            else el.style.transform = 'scaleY(' + (0.12 + 0.88 * Math.min(1, v)).toFixed(2) + ')'
          })
        }
      }
      var lectureN = false
      var minuterieN = setInterval(function () {
        if (!document.body.contains(carte)) { clearInterval(minuterieN); return }
        var joueN = valeur('statut') == 'Lecture' && valeur('etat') == 1
        if (!joueN) { appliquerNiveaux(null); return }
        // Tuile cachée : rien à demander (« offsetParent » est toujours vide en plein écran, le vumètre s'y figeait)
        if (lectureN || document.hidden || !carte.getClientRects().length) return
        lectureN = true
        var corpsN = new URLSearchParams(); corpsN.append('action', 'niveaux'); corpsN.append('id', D.id)
        fetch('plugins/eversolo/core/ajax/eversolo.ajax.php', { method: 'POST', credentials: 'same-origin', body: corpsN })
          .then(function (r) { return r.json() })
          .then(function (r) { if (r && r.state == 'ok') appliquerNiveaux(r.result) })
          .catch(function () {})
          .then(function () { lectureN = false })
      }, 340)
      appliquerNiveaux(null)
    }
  }
  // Affichage animé seulement quand le lecteur joue
  var majAnimation = function () {
    if (!TPL) return
    var joue = valeur('statut') == 'Lecture' && valeur('etat') == 1
    carte.classList.toggle('evs-aff-anim', !!(D.template.afficheur && joue))
    majAfficheur()
  }

  /* ---------- Tuile compacte (anciens et petits téléphones) ---------- */
  // Texte à droite du nom en compact : « Éteint », le service qui joue (Qobuz…) ou l'entrée en cours. Entrée : rien. Sortie : rien.
  function majCompactEtat () {
    var el = $('[data-evs-cp="etat"]')
    if (!el) return
    var rec = recepteur()
    var nom = rec ? rec.nom : String(valeur('origine'))
    var local = !rec && (valeur('lecture_locale') == 1 || nom === 'Bibliothèque')
    var t = valeur('etat') != 1 ? T.eteintCourt : ((nom !== '' && !local && (rec || ['Bluetooth', 'DLNA'].indexOf(nom) < 0)) ? nom : valeur('source'))
    texte(el, t)
    carte.classList.toggle('evs-cp-eteint', valeur('etat') != 1)
  }
  // Éléments de la tuile déplacés dans la zone compacte (sélecteur, place) ; un repère garde leur place d'origine
  var CP_ELEMENTS = [['.evs-alim', 'alim'], ['.evs-nom', 'nom'], ['.evs-pochette', 'pochette'], ['[data-evs="titre"]', 'titre'], ['[data-evs="artiste_album"]', 'artiste'],
    ['.evs-transport', 'transport'], ['.evs-progression', 'progression'], ['[data-evs-action="muet"]', 'muet'], ['.evs-plusmoins', 'plusmoins'], ['[data-evs-liste="entrees"]', 'entrees'], ['[data-evs-liste="sorties"]', 'sorties']]
  var cpReperes = []
  // Téléphone ou tablette au navigateur ancien (sans container queries) : tuile compacte. Sur ordinateur, eversolo.commun.js calcule ces tailles. Sortie : booléen.
  function mobileAncien () { return !window.eversoloCommun.conteneurs() && (D.mobile || (window.innerWidth || 9999) < 560) }
  // Faut-il la tuile compacte ? Automatique : selon la largeur réellement disponible pour la tuile, ou téléphone ancien.
  // Compacte sous 340 px de large, complète dès 360 px (marge pour ne pas basculer sans cesse). Jamais pour la mini-tuile. Sortie : booléen.
  function compactVoulu () {
    if (carte.classList.contains('evs-mini')) return false
    if (mobileAncien()) return true
    var largeur = (racine.getBoundingClientRect && racine.getBoundingClientRect().width) || 0
    if (largeur <= 0) largeur = Math.min(window.innerWidth || 9999, (window.screen && screen.width) || 9999) - 24
    return carte.classList.contains('evs-compact') ? largeur < 360 : largeur < 340
  }
  // Format « mini-tuile sur faible résolution » : la mini-tuile remplace la tuile quand l'écran fait 360 px ou moins (ou navigateur ancien)
  if (D.formatTuile === 'mini_faible' && !carte.classList.contains('evs-mini') && (Math.min(window.innerWidth || 9999, (window.screen && screen.width) || 9999) <= 360 || mobileAncien())) {
    racine.classList.add('evs-mini'); carte.classList.add('evs-mini')
    racine.style.height = 'auto'
    if (!D.mobile) racine.style.width = '380px'
  }
  // Mini-tuile : titre au-dessus des commandes sous 460 px, boutons plus petits sous 300 px (mesuré ici pour les navigateurs sans container queries)
  function ajusterMini () {
    if (!carte.classList.contains('evs-mini')) return
    var largeur = carte.clientWidth || Math.min(window.innerWidth || 9999, (window.screen && screen.width) || 9999) - 24
    carte.classList.toggle('evs-mini-etroite', largeur < 460)
    carte.classList.toggle('evs-mini-serre', largeur <= 300)
  }
  // Tuile compacte : resserre les commandes selon la largeur, puis, si le dashboard lui donne une hauteur, resserre les marges puis efface entrée et sortie, en-tête et temps
  // quand elle est trop basse, ou agrandit la pochette quand il reste de la place. Entrée et sortie : rien.
  function ajusterCompact () {
    var formes = ['serre', 'etage', 'tasse', 'sans-es', 'sans-tete', 'sans-temps', 'sans-image', 'sans-artiste', 'grande'], zone = $('.evs-cp-allume'), cmde = $('.evs-cp-cmd'), poser = function (c, oui) { carte.classList.toggle('evs-cp-' + c, oui) }
    formes.forEach(function (c) { poser(c, false) })
    if (!carte.classList.contains('evs-compact')) return
    var fixe = !D.mobile && /px$/.test(racine.style.height)
    racine.classList.toggle('evs-cp-haut', fixe)
    if (!zone.clientHeight) return
    var large = function () { return cmde.scrollWidth > cmde.clientWidth + 1 }
    if (large()) { poser('serre', true); if (large()) { poser('serre', false); poser('etage', true) } }
    if (!fixe) return
    var st = getComputedStyle(zone), contenu = function () {
      return Array.prototype.reduce.call(zone.children, function (t, e) { return e.offsetHeight ? t + e.offsetHeight + parseFloat(getComputedStyle(e).marginTop) : t }, parseFloat(st.paddingTop) + parseFloat(st.paddingBottom))
    }
    var trop = function () { return contenu() > zone.clientHeight + 1 }
    ;['tasse', 'sans-es', 'sans-tete', 'sans-temps', 'sans-image', 'sans-artiste'].forEach(function (c) { if (trop()) poser(c, true) })
    var reste = zone.clientHeight - contenu()
    if (reste >= 90 && D.pochette !== 0) {
      carte.style.setProperty('--evs-cp-poch', Math.floor(Math.min(zone.clientWidth - parseFloat(st.paddingLeft) - parseFloat(st.paddingRight), reste)) + 'px')
      poser('grande', true)
    }
  }
  surveillerTaille(carte, ajusterCompact)
  surveillerTaille(racine, ajusterMini)
  ecouter(window, 'resize', ajusterMini)
  ajusterMini()
  // Passe la tuile en compact (on = true) ou la remet complète : déplace les éléments et garde leur place avec un repère. Entrée : booléen.
  function appliquerCompact (on) {
    var zone = $('.evs-cp')
    if (!zone || on === carte.classList.contains('evs-compact')) return
    if (on && carte.classList.contains('evs-plein')) basculerPlein()
    if (on) {
      CP_ELEMENTS.forEach(function (d) {
        var el = carte.querySelector(d[0]), place = zone.querySelector('[data-evs-cp-place="' + d[1] + '"]')
        if (!el || !place) return
        var rep = document.createComment('evs-cp')
        el.parentNode.insertBefore(rep, el)
        place.appendChild(el)
        cpReperes.push([el, rep])
      })
    } else {
      cpReperes.forEach(function (r) { if (r[1].parentNode) r[1].parentNode.replaceChild(r[0], r[1]) })
      cpReperes = []
    }
    zone.hidden = !on
    carte.classList.toggle('evs-compact', on)
    racine.classList.toggle('evs-compact', on)
    if (!on) racine.classList.remove('evs-cp-haut')
    // Bouton « Couper le son » : seul moyen de couper le son sans le bouton rotatif, donc toujours actif ici
    var bm = $('[data-evs-action="muet"]')
    bm.disabled = on ? valeur('etat') != 1 : !!D.appuiMuet
    if (D.appuiMuet) { if (on) bm.removeAttribute('aria-hidden'); else bm.setAttribute('aria-hidden', 'true') }
    majCompactEtat()
    ajusterCompact()
    if (!on) { ajusterLibelles(); ajusterEtats(); ajusterPuces(); ajusterHauteur(); centrerVolume() }
  }
  var cpMinuterie = 0
  // La largeur de la carte peut changer sans que la fenêtre change (dashboard redimensionné) : on surveille aussi la carte
  surveillerTaille(racine, function () { clearTimeout(cpMinuterie); cpMinuterie = setTimeout(function () { if (document.body.contains(carte)) appliquerCompact(compactVoulu()) }, 200) })
  ecouter(window, 'resize', function () {
    clearTimeout(cpMinuterie)
    cpMinuterie = setTimeout(function () { if (document.body.contains(carte)) appliquerCompact(compactVoulu()) }, 200)
  })

  /* ---------- Premier affichage ---------- */
  ;['lecture_radio', 'lecture_podcast', 'titre', 'artiste', 'statut', 'origine', 'pochette', 'caracteristiques', 'position', 'lecture_locale', 'etat', 'ecran', 'dsp', 'egaliseur', 'style_sonore', 'caisson', 'sortie_dac', 'source', 'sortie', 'avance_possible', 'mode_lecture', 'etat_bloque', 'favori_local', 'playlist_ajout', 'recepteur', 'reveil_heure'].forEach(maj)
  dessinerVolume()
  appliquerCompact(compactVoulu())
}
