// Croix qui ferme une fenêtre : un seul dessin partout dans le plugin, aux couleurs et au format des boutons choisis pour la tuile, plus petite sur mobile.
// Seule exception : sur ordinateur, la barre de titre de Jeedom garde sa propre croix, assortie à son icône plein écran.
// Ce fichier est recopié dans la tuile (eversolo::scriptOuvrirListe) : jamais de dièse, réservé aux tags de Jeedom.

/**
 * Habille un bouton en croix. Les styles sont en ligne et prioritaires : ni Jeedom, ni son thème, ni un template ne peuvent changer sa taille ou son dessin.
 * Entrée : bouton (garde sa place et son action), modele (élément dont on prend les couleurs), carre (vrai : format rectangulaire), petite (vrai : mobile). Sortie : le bouton.
 */
window.eversoloCroix = function (bouton, modele, carre, petite) {
  var taille = petite ? 24 : 28, trait = petite ? 10 : 12, poser = function (el, regles) { Object.keys(regles).forEach(function (p) { el.style.setProperty(p, regles[p], 'important') }) }
  // Couleurs de la fenêtre : celles du template, sinon le texte et le premier fond plein trouvés autour
  var style = getComputedStyle(modele), lire = function (nom) { return (style.getPropertyValue(nom) || '').trim() }
  var encre = lire('--evs-encre') || style.color, fond = lire('--evs-carte'), ligne = lire('--evs-ligne') || 'rgba(128,128,128,.4)'
  for (var x = modele; !fond && x; x = x.parentElement) { var f = getComputedStyle(x).backgroundColor; if (f && !/^transparent$|,\s*0\)$/.test(f)) fond = f }
  bouton.innerHTML = '<svg viewBox="0 0 12 12" aria-hidden="true"><path d="M1.5 1.5l9 9M10.5 1.5l-9 9"/></svg><span></span>'
  poser(bouton, { 'box-sizing': 'border-box', width: taille + 'px', 'min-width': '0', 'max-width': 'none', height: taille + 'px', 'min-height': '0', padding: '0', 'border-radius': carre ? '4px' : '50%', 'box-shadow': 'none', 'text-shadow': 'none', 'font-size': '0', 'line-height': '0', 'text-indent': '0', opacity: '1', transform: 'none', overflow: 'visible', cursor: 'pointer', 'align-items': 'center', 'justify-content': 'center', '-webkit-tap-highlight-color': 'transparent' })
  poser(bouton.firstChild, { display: 'block', flex: 'none', width: trait + 'px', height: trait + 'px', margin: '0', fill: 'none', stroke: 'currentColor', 'stroke-width': '1.8', 'stroke-linecap': 'round' })
  // Le doigt a 44 px pour viser, quelle que soit la taille du dessin
  if (getComputedStyle(bouton).position === 'static') poser(bouton, { position: 'relative' })
  poser(bouton.lastChild, { display: 'block', position: 'absolute', inset: -(44 - taille) / 2 - 1 + 'px', background: 'none', border: '0' })
  // Souris ou clavier sur la croix : couleurs inversées
  var peindre = function (vif) { poser(bouton, { background: vif ? encre : (fond || 'rgba(128,128,128,.2)'), color: vif ? contraire(encre) : encre, border: '1px solid ' + ligne, outline: 'none' }) }
  // Noir ou blanc, selon la clarté de la couleur donnée
  var contraire = function (couleur) {
    var essai = document.createElement('i'); essai.style.color = couleur; essai.style.display = 'none'; bouton.appendChild(essai)
    var n = (getComputedStyle(essai).color.match(/[\d.]+/g) || [0, 0, 0]).map(Number); essai.remove()
    return n[0] * 0.3 + n[1] * 0.59 + n[2] * 0.11 > 140 ? 'rgb(0,0,0)' : 'rgb(255,255,255)'
  }
  bouton.addEventListener('pointerenter', function (e) { if (e.pointerType === 'mouse') peindre(true) })
  bouton.addEventListener('pointerleave', function () { peindre(false) })
  bouton.addEventListener('focus', function () { var clavier = false; try { clavier = bouton.matches(':focus-visible') } catch (e) {} if (clavier) peindre(true) })
  bouton.addEventListener('blur', function () { peindre(false) })
  peindre(false)
  bouton.evsCroix = true
  return bouton
}

/**
 * Ouverture d'une fenêtre du plugin sur Jeedom mobile : Jeedom montre sa barre de titre avant le contenu, donc sa croix avant celle du plugin. Elle reste cachée jusqu'à eversoloCroixPrete,
 * et revient seule au bout de 5 s si le contenu n'arrive pas, pour que la fenêtre puisse toujours être fermée.
 */
window.eversoloCroixAttendre = function () {
  var racine = document.documentElement
  if (!document.querySelector('style[data-evs-ouverture]')) {
    // Identifiant répété : passe devant les règles du thème de Jeedom, prioritaires elles aussi
    var id = String.fromCharCode(35) + 'popupDialog', css = document.createElement('style')
    css.setAttribute('data-evs-ouverture', '1')
    css.textContent = ['.btClose', '.ui-btn-right', '.ui-icon-delete', '[data-rel=back]', '[class*=close]', '[class*=Close]'].map(function (x) { return 'html.evs-ouverture ' + id + id + id + ' ' + x + ':not(.evs-fen-croix)' }).join(', ') + ' { visibility: hidden !important; }'
    document.head.appendChild(css)
  }
  racine.classList.add('evs-ouverture')
  clearTimeout(window.eversoloCroixAttente)
  window.eversoloCroixAttente = setTimeout(window.eversoloCroixPrete, 5000)
}

/** La croix du plugin est posée, ou la fenêtre est fermée : fin de l'attente. */
window.eversoloCroixPrete = function () {
  clearTimeout(window.eversoloCroixAttente)
  document.documentElement.classList.remove('evs-ouverture')
}
