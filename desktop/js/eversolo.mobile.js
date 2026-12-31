// Jeedom sur téléphone et tablette : plein écran de la tuile et barre de titre des fenêtres.
// Ce fichier est recopié dans la tuile (eversolo::scriptOuvrirListe) : jamais de dièse, réservé aux tags de Jeedom.

/**
 * Téléphone ou tablette ? Le doigt est le pointeur principal (iPad compris, même avec un clavier). Sortie : booléen.
 */
window.eversoloTactile = function () {
  if (navigator.standalone !== undefined && navigator.maxTouchPoints > 1) return true
  return !!(window.matchMedia && window.matchMedia('(hover: none) and (pointer: coarse)').matches)
}

/**
 * Prévient quand le téléphone ou la tablette passe de portrait à paysage, ou l'inverse. Le clavier affiché, qui réduit la page, ne compte pas.
 * Entrée : faire (appelée à chaque changement de sens) ; sortie : fonction qui arrête la surveillance.
 */
window.eversoloPivote = function (faire) {
  var ecran = window.screen && window.screen.orientation, cible = ecran && ecran.addEventListener ? ecran : window, nom = cible === window ? 'orientationchange' : 'change'
  // 0 : sens habituel de l'appareil (ou tête en bas), 90 : couché d'un côté ou de l'autre
  var sens = function () { return Math.abs((cible === window ? window.orientation : ecran.angle) || 0) % 180 }
  var avant = sens()
  var tourne = function () { var s = sens(); if (s !== avant) { avant = s; faire() } }
  cible.addEventListener(nom, tourne)
  return function () { cible.removeEventListener(nom, tourne) }
}

/**
 * Plein écran du navigateur avec celui de la tuile (ordinateur, Android, iPad) : barre d'adresse, onglets et favoris disparaissent, et reviennent à la sortie.
 * L'iPhone ne le permet qu'aux vidéos, dans tous ses navigateurs : rien n'y change (sauf page ajoutée à l'écran d'accueil, déjà sans barres). La demande part de l'appui sur le bouton.
 * Entrée : carte, entre (le navigateur est passé en plein écran), sorti (il en est sorti seul : Échap, geste), barres (option de l'équipement : cacher, mobile ou
 * garder) ; sortie : fonction qui rend ses barres au navigateur.
 */
window.eversoloPleinNavigateur = function (carte, entre, sorti, barres) {
  var doc = document, racine = doc.documentElement, fini = false
  var affiche = function () { return doc.fullscreenElement || doc.webkitFullscreenElement || null }
  var quitter = function () { try { var q = (doc.exitFullscreen || doc.webkitExitFullscreen).call(doc); if (q && q.catch) q.catch(function () {}) } catch (e) {} }
  // iPad : Safari pose sa croix en haut à gauche, la tuile lui laisse la place
  var ipad = navigator.standalone !== undefined && navigator.maxTouchPoints > 1
  // Tuile redessinée pendant le plein écran (changement de template) : il est déjà là, il suffit de le reprendre
  var natif = affiche() === racine
  var place = function () { carte.classList.toggle('evs-plein-ipad', ipad && natif) }
  var clavier = function (action) { try { var k = navigator.keyboard[action](['Escape']); if (k && k.catch) k.catch(function () {}) } catch (e) {} }
  var change = function () {
    if (affiche() === racine) { if (!natif) { natif = true; place(); entre() } }
    else if (!affiche() && natif) { natif = false; place(); sorti() }
  }
  ;['fullscreenchange', 'webkitfullscreenchange'].forEach(function (n) { doc.addEventListener(n, change) })
  var demander = racine.requestFullscreen || racine.webkitRequestFullscreen
  var voulu = barres !== 'garder' && (barres !== 'mobile' || window.eversoloTactile())
  if (voulu && !affiche() && demander && (doc.fullscreenEnabled || doc.webkitFullscreenEnabled) && navigator.standalone !== true) {
    // Ressorti avant la réponse du navigateur : ses barres reviennent aussitôt
    try { var essai = demander.call(racine, { navigationUI: 'hide' }); if (essai && essai.then) essai.then(function () { if (fini && affiche() === racine) quitter() }, function () {}) } catch (e) {}
  }
  place()
  // Chrome et Edge en https : Échap reste à la tuile, qui ferme d'abord sa fenêtre ouverte
  if (voulu && navigator.keyboard && navigator.keyboard.lock) clavier('lock')
  return function () {
    fini = true
    ;['fullscreenchange', 'webkitfullscreenchange'].forEach(function (n) { doc.removeEventListener(n, change) })
    carte.classList.remove('evs-plein-ipad')
    if (window.eversoloPleinGarde) return
    if (navigator.keyboard && navigator.keyboard.unlock) clavier('unlock')
    if (natif && affiche()) quitter()
  }
}

/**
 * Plein écran de la tuile sur mobile : rien de Jeedom ne reste devant la carte, et le navigateur passe en plein écran s'il le permet.
 * Entrée : carte (déjà dans le body, position fixed), quitter (appelée si le navigateur sort seul du plein écran), barres (option de l'équipement) ;
 * sortie : fonction qui remet tout en place.
 */
window.eversoloPleinMobile = function (carte, quitter, barres) {
  var changes = [], racine = document.documentElement
  var poser = function (el, prop, valeur) {
    changes.push([el, prop, el.style.getPropertyValue(prop), el.style.getPropertyPriority(prop)])
    el.style.setProperty(prop, valeur, 'important')
  }
  // Une page transformée ou filtrée garde la carte dans son cadre, au lieu de tout l'écran
  ;[document.body, racine].forEach(function (el) {
    var style = getComputedStyle(el)
    ;[['transform', 'none'], ['perspective', 'none'], ['filter', 'none'], ['backdrop-filter', 'none'], ['will-change', 'auto'], ['contain', 'none'], ['container-type', 'normal']].forEach(function (p) {
      var valeur = style.getPropertyValue(p[0])
      if (valeur && valeur !== p[1]) poser(el, p[0], p[1])
    })
  })
  // Bandeaux de Jeedom posés devant la carte, en haut ou en bas : cachés jusqu'à la sortie
  var degager = function () {
    if (!carte.classList.contains('evs-plein') || document.querySelector('.ui-popup-active')) return
    var l = window.innerWidth, h = window.innerHeight
    ;[3, 24, 46, h - 46, h - 24, h - 3].forEach(function (y) {
      [0.06, 0.5, 0.94].forEach(function (x) {
        for (var tour = 0; tour < 6; tour++) {
          var el = document.elementFromPoint(l * x, y), barre = el
          if (!el || el === document.body || el === racine || carte.contains(el)) return
          while (barre && barre !== document.body && !/fixed|sticky/.test(getComputedStyle(barre).position)) barre = barre.parentElement
          if (barre && barre !== document.body && getComputedStyle(barre).visibility !== 'hidden') poser(barre, 'visibility', 'hidden')
          else if (barre && barre !== document.body) poser(el, 'visibility', 'hidden')
          else {
            // Toute la page passe devant : la carte monte juste au-dessus d'elle
            var z = parseInt(getComputedStyle(carte).zIndex, 10) || 1040
            for (barre = el; barre && barre !== document.body; barre = barre.parentElement) z = Math.max(z, parseInt(getComputedStyle(barre).zIndex, 10) || 0)
            poser(carte, 'z-index', String(z + 1))
          }
        }
      })
    })
  }
  degager()
  var seconde = setTimeout(degager, 400)
  var rendre = window.eversoloPleinNavigateur(carte, degager, quitter, barres)
  return function () {
    clearTimeout(seconde)
    while (changes.length) {
      var c = changes.pop()
      if (c[2]) c[0].style.setProperty(c[1], c[2], c[3]); else c[0].style.removeProperty(c[1])
    }
    rendre()
  }
}

/**
 * Largeur d'une fenêtre du plugin sur mobile : toute la place du cadre de Jeedom. Un contenu qui s'adapte à sa propre largeur (Réglages avancés) n'en donne aucune
 * à la fenêtre et se réduirait à une colonne vide. Dans un cadre sans largeur propre, une simple grille de choix garde celle de ses cases. Entrée : contenu, popup.
 */
window.eversoloLargeurFenetre = function (contenu, popup) {
  var mesurer = function () {
    if (!popup.contains(contenu)) return window.removeEventListener('resize', mesurer)
    var ecran = document.documentElement.clientWidth || window.innerWidth
    // Largeur du cadre sans l'aide du contenu ; trop petite, c'est qu'il attend celle du contenu
    contenu.style.setProperty('display', 'none', 'important')
    var libre = popup.clientWidth, propre = libre >= ecran * 0.8
    contenu.style.removeProperty('display')
    var large = propre || !contenu.querySelector('.evs-entrees') || !!contenu.querySelector('.evs-reg, .evs-rb')
    contenu.classList.toggle('evs-mob-large', large)
    if (large) contenu.style.width = Math.round(propre ? libre : Math.min(760, ecran - 40)) + 'px'
    else contenu.style.removeProperty('width')
  }
  mesurer()
  window.addEventListener('resize', mesurer)
}

/**
 * Les réglages avancés tiennent-ils sur cet appareil ? Non sous 350 px de large, ou sur un petit écran avec un navigateur sans « container queries » (avant iOS 16 et Chrome 105).
 * Sortie : booléen.
 */
window.eversoloReglagesLisibles = function () {
  var ecran = window.screen || {}, large = Math.min(window.innerWidth || 9999, ecran.width || 9999, ecran.height || 9999)
  try { return large >= (window.CSS && CSS.supports && CSS.supports('container-type', 'inline-size') ? 350 : 700) } catch (e) { return false }
}

/**
 * Réglages avancés sur téléphone : le cadre de Jeedom mobile prend tout l'écran, devant ses bandeaux, et défile sous la barre de titre.
 * Les autres contenus rendent au cadre sa forme. Entrée : contenu (vide : fermeture), popup.
 */
window.eversoloFenetrePleine = function (contenu, popup) {
  var cadre = popup.closest('.ui-popup-container') || popup
  var pleine = !!contenu && !!contenu.querySelector('.evs-reg') && !contenu.querySelector('.evs-veille') && Math.min(window.innerWidth, window.innerHeight) < 600
  if (pleine && !document.querySelector('style[data-evs-pleine]')) {
    var css = document.createElement('style')
    css.setAttribute('data-evs-pleine', '1')
    css.textContent = '.evs-pleine-cadre { position: fixed !important; top: 0 !important; right: 0 !important; bottom: 0 !important; left: 0 !important; z-index: 99990 !important; width: auto !important; max-width: none !important; height: auto !important; max-height: none !important; margin: 0 !important; padding: 0 !important; border: 0 !important; border-radius: 0 !important; transform: none !important; animation: none !important; }'
      + '.evs-pleine { box-sizing: border-box !important; width: 100% !important; max-width: none !important; height: 100% !important; max-height: none !important; margin: 0 !important; border: 0 !important; border-radius: 0 !important; box-shadow: none !important; overflow-x: hidden !important; overflow-y: auto !important; overscroll-behavior: contain; padding-bottom: env(safe-area-inset-bottom) !important; }'
      + '.evs-pleine [id=evs_mobile_liste] { max-height: none !important; overflow: visible !important; }'
      // Barre de titre et croix toujours en vue pendant le défilement
      + '.evs-pleine .evs-fen-haut { position: sticky !important; top: 0 !important; z-index: 7; }'
      // Édition d'un profil : elle couvre tout, mais Jeedom peut la garder sous cette barre, qui cacherait alors le nom du profil et sa croix
      + '.evs-pleine:has(.evs-reg-modale) .evs-fen-haut { visibility: hidden !important; }'
      + '.evs-pleine .evs-fen-barre { min-height: 40px !important; padding-top: max(2px, env(safe-area-inset-top)) !important; padding-bottom: 2px !important; border-radius: 0 !important; }'
    document.head.appendChild(css)
  }
  cadre.classList.toggle('evs-pleine-cadre', pleine)
  popup.classList.toggle('evs-pleine', pleine)
}

/**
 * Barre de titre d'une fenêtre du plugin sur Jeedom mobile : la croix du plugin (eversolo.croix.js) à la place de celle de Jeedom, et le titre à gauche.
 * Tout est remis en place à la fermeture, car Jeedom mobile se sert de la même fenêtre pour ses propres pages. Entrée : contenu, un élément de la fenêtre.
 * Ordinateur : rien n'est changé, la croix de Jeedom est assortie à l'icône plein écran d'à côté et suit son mode clair ou sombre.
 */
window.eversoloTitreFenetre = function (contenu) {
  var popup = contenu.closest('[id=popupDialog]'), prete = window.eversoloCroixPrete
  if (!popup) return prete()
  if (popup.evsTitre) popup.evsTitre()
  window.eversoloFenetrePleine(contenu, popup); window.eversoloLargeurFenetre(contenu, popup)
  var tout = popup.closest('.ui-popup-container') || popup
  // Éléments du cadre qui répondent au sélecteur, hors du contenu de la fenêtre
  var trouver = function (selecteur) {
    return Array.prototype.filter.call(tout.querySelectorAll(selecteur), function (x) { return !contenu.contains(x) && !x.contains(contenu) && !x.closest('.evs-fen-croix') })
  }
  var titre = null
  ;['.ui-header .ui-title', '.ui-header h1', '.ui-title', '.title', 'h1', 'h2', 'h3'].forEach(function (s) { titre = titre || trouver(s)[0] || null })
  var barre = titre && (titre.closest('.ui-header') || titre.parentElement)
  if (barre && barre.contains(contenu)) barre = titre = null
  var haut = null, origines = []
  if (!document.querySelector('style[data-evs-fenetre]')) {
    var css = document.createElement('style')
    css.setAttribute('data-evs-fenetre', '1')
    css.textContent = '.evs-fen-barre { display: flex !important; align-items: center !important; box-sizing: border-box !important; min-height: 40px !important; height: auto !important; padding: 4px 44px 4px 14px !important; }'
      + '.evs-fen-titre { flex: 1 1 auto !important; float: none !important; width: auto !important; min-width: 0 !important; max-width: calc(92vw - 60px) !important; min-height: 0 !important; margin: 0 !important; padding: 0 !important; overflow: hidden !important; font-size: 16px !important; line-height: 1.3 !important; text-align: left !important; text-indent: 0 !important; text-overflow: ellipsis !important; white-space: nowrap !important; }'
    document.head.appendChild(css)
  }
  if (barre) {
    barre.classList.add('evs-fen-barre')
    titre.classList.add('evs-fen-titre')
    // Bloc de la barre posé directement dans le cadre : celui qui reste en haut quand la fenêtre défile
    haut = barre
    while (haut.parentElement && haut.parentElement !== popup && !haut.parentElement.contains(contenu)) haut = haut.parentElement
    haut.classList.add('evs-fen-haut')
  }
  // Cache toute croix de Jeedom : reconnue à son nom, sinon à sa place (petit élément dans le coin en haut à droite du cadre).
  var cacher = function () {
    if (!tout.contains(contenu)) return
    var c = tout.getBoundingClientRect(), utile = function (x) { return origines.indexOf(x) < 0 && x !== barre && x !== haut && !(titre && (x.contains(titre) || titre.contains(x))) }
    var liste = trouver('.btClose, .ui-btn-right, .ui-icon-delete, [data-rel=back], [class*=close], [class*=Close]').filter(utile)
    if (!liste.length && !origines.length && c.width) {
      liste = trouver('a, button, i, span, div, img').filter(function (x) {
        var r = x.getBoundingClientRect()
        return utile(x) && r.width >= 10 && r.width <= 90 && r.height >= 10 && r.height <= 90 && Math.abs(r.right - c.right) <= 40 && Math.abs(r.top - c.top) <= 40
      })
    }
    liste.forEach(function (x) {
      origines.push(x); x.evsAvant = [x.style.getPropertyValue('display'), x.style.getPropertyPriority('display')]; x.style.setProperty('display', 'none', 'important')
    })
  }
  cacher()
  var support = barre || popup, pose = getComputedStyle(support).position === 'static', croix = document.createElement('button')
  if (pose) support.style.setProperty('position', 'relative', 'important')
  croix.type = 'button'
  croix.className = 'evs-fen-croix'
  croix.setAttribute('data-role', 'none')
  croix.setAttribute('aria-label', 'Fermer')
  croix.title = 'Fermer'
  croix.addEventListener('click', function (e) {
    e.preventDefault(); e.stopPropagation()
    if (origines.length) origines[0].click()
    else if (window.jQuery && window.jQuery(popup).popup) window.jQuery(popup).popup('close')
  })
  // La barre de Jeedom déplace la fenêtre : pas depuis la croix
  ;['pointerdown', 'mousedown', 'touchstart'].forEach(function (n) { croix.addEventListener(n, function (e) { e.stopPropagation() }, { passive: true }) })
  window.eversoloCroix(croix, contenu, contenu.classList.contains('evs-f-rect'), true)
  support.appendChild(croix)
  // Place de la croix : au milieu de la hauteur de la barre
  var placer = function () {
    var regles = { display: 'flex', position: !barre && popup.classList.contains('evs-pleine') ? 'fixed' : 'absolute', top: barre ? '50%' : '10px', right: '10px', bottom: 'auto', left: 'auto', margin: barre ? '-' + (croix.offsetWidth || 24) / 2 + 'px 0 0' : '0', float: 'none', 'z-index': '8' }
    Object.keys(regles).forEach(function (p) { croix.style.setProperty(p, regles[p], 'important') })
  }
  placer()
  // Fenêtre encore cachée ou retouchée par Jeedom à l'ouverture : second passage
  var second = setTimeout(function () { cacher(); placer(); prete() }, 400)
  popup.evsTitre = function () {
    clearTimeout(second)
    popup.evsTitre = null
    croix.remove()
    if (pose) support.style.removeProperty('position')
    ;[barre, titre, haut].forEach(function (x) { if (x) x.classList.remove('evs-fen-haut', 'evs-fen-barre', 'evs-fen-titre') })
    origines.forEach(function (x) { var a = x.evsAvant; if (a[0]) x.style.setProperty('display', a[0], a[1]); else x.style.removeProperty('display') })
  }
  if (window.jQuery) {
    window.jQuery(popup).off('popupafterclose.evsTitre').on('popupafterclose.evsTitre', function () {
      window.jQuery(popup).off('popupafterclose.evsTitre')
      if (popup.evsTitre) popup.evsTitre()
      prete()
      window.eversoloFenetrePleine(null, popup)
    })
  }
}
