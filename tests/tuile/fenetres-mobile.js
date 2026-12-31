// Test : fenêtres de la tuile dans une page qui imite Jeedom mobile, où une fenêtre fermée reste dans la page, seulement cachée :
// ouvrir et fermer plusieurs fenêtres de suite, par la croix, par un appui à côté et par Échap, tuile en plein écran comprise.
// Usage : (serveur) php -S 127.0.0.1:8081 -t tests/tuile tests/tuile/serveur.php ; NODE_PATH=$(npm root -g) node tests/tuile/fenetres-mobile.js
const { chromium } = require('playwright'), chemin = require('path')
let ok = 0, ko = 0
const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log('ÉCHEC : ' + nom + '\n  voulu  : ' + JSON.stringify(voulu) + '\n  obtenu : ' + JSON.stringify(obtenu)) } }
// Fenêtre de Jeedom mobile (classes et règles relevées dans jQuery Mobile 1.4.5) : le cadre fermé garde son contenu, avec une taille et sans « display: none »
const imiter = () => {
  const css = document.createElement('style'); css.textContent = '.ui-popup-container{z-index:99999;display:inline-block;position:absolute;left:20px;top:150px;width:300px}.ui-popup{position:relative;background:#fff}.ui-popup-hidden{left:0;top:0;position:absolute!important;visibility:hidden}.ui-popup-truncate{height:1px;width:1px;margin:-1px;overflow:hidden;clip:rect(1px,1px,1px,1px)}.ui-popup-screen{position:fixed;inset:0;z-index:99998}.ui-screen-hidden{display:none!important}'
  document.head.appendChild(css)
  const boite = document.createElement('div'); boite.innerHTML = '<div class="ui-screen-hidden ui-popup-screen"></div><div class="ui-popup-container ui-popup-hidden ui-popup-truncate"><div id="popupDialog" class="ui-popup"><div class="ui-header"><h1 class="ui-title">Titre</h1><a class="ui-btn-right" data-rel="back">x</a></div><div class="content"></div></div></div>'
  while (boite.firstChild) document.body.appendChild(boite.firstChild)
  const fond = document.querySelector('.ui-popup-screen'), cadre = document.querySelector('.ui-popup-container'), suites = {}
  const ouvrir = () => { fond.classList.remove('ui-screen-hidden'); cadre.classList.remove('ui-popup-hidden', 'ui-popup-truncate'); cadre.classList.add('ui-popup-active') }
  const fermer = () => { if (!cadre.classList.contains('ui-popup-active')) return; cadre.classList.remove('ui-popup-active'); fond.classList.add('ui-screen-hidden'); cadre.classList.add('ui-popup-hidden', 'ui-popup-truncate'); Object.values(suites).forEach(f => f()) }
  cadre.querySelector('[data-rel=back]').addEventListener('click', fermer)
  // Jeedom mobile ferme au toucher du fond, avant le clic
  fond.addEventListener('touchend', () => setTimeout(fermer, 0))
  const objet = { popup: a => { if (a === 'close') fermer(); return objet }, off: n => { delete suites[n]; return objet }, on: (n, f) => { suites[n] = f; return objet } }
  window.jQuery = window.$ = () => objet
  window.ouvertes = []
  window.eversoloOuvrirListe = (id, type) => {
    window.ouvertes.push(type)
    window.eversoloCroixAttendre()
    document.querySelector('.content').innerHTML = '<div id="evs_mobile_liste"><div class="evs-modale evs-modale-mobile evs-fen evs-studio" style="height:200px">' + type + '</div></div>'
    ouvrir()
    window.eversoloTitreFenetre(document.querySelector('.content .evs-modale'))
  }
}
;(async () => {
  const nav = await chromium.launch(), erreurs = []
  await Promise.all([[390, 800, false], [375, 667, false], [390, 800, true]].map(async ([l, h, plein]) => {
    const c = await nav.newContext({ viewport: { width: l, height: h }, hasTouch: true, isMobile: true }), p = await c.newPage(), qui = l + ' × ' + h + (plein ? ' plein écran' : '')
    p.setDefaultTimeout(5000); p.on('pageerror', e => erreurs.push(e.message))
    await p.addInitScript(() => { Object.defineProperty(document, 'fullscreenEnabled', { value: false }); Object.defineProperty(document, 'webkitFullscreenEnabled', { value: false }) })
    await p.goto('http://127.0.0.1:8081/serveur.php?t=saphir&w=' + l + '&listes=1&cat=plusieurs'); await p.waitForTimeout(300)
    await p.addScriptTag({ path: chemin.join(__dirname, '../../desktop/js/eversolo.echap.js') }); await p.evaluate(imiter)
    if (plein) { await p.$eval('[data-evs-action="plein"]', x => x.click()); await p.waitForTimeout(300) }
    const milieu = s => p.evaluate(s => { const x = [...document.querySelectorAll(s)].find(x => x.offsetParent); x.scrollIntoView({ block: 'center' }); const r = x.getBoundingClientRect(); return [r.x + r.width / 2, r.y + r.height / 2] }, s)
    const toucher = async (x, y) => { await p.touchscreen.tap(x, y); await p.waitForTimeout(450) }
    const ouverte = () => p.evaluate(() => !!document.querySelector('.ui-popup-active'))
    const types = await p.evaluate(() => [...document.querySelectorAll('[data-evs-liste]')].filter(x => x.offsetParent).map(x => x.getAttribute('data-evs-liste')).slice(0, 6))
    const facons = ['croix', 'à côté', 'Échap', 'croix', 'à côté', 'Échap']
    verifier(qui + ' : assez de boutons', true, types.length > 3)
    for (let i = 0; i < types.length; i++) {
      await toucher(...await milieu('[data-evs-liste="' + types[i] + '"]'))
      verifier(qui + ' : « ' + types[i] + ' » s\'ouvre' + (i ? ' après une fermeture (' + facons[i - 1] + ')' : ''), true, await ouverte())
      if (facons[i] === 'croix') await toucher(...await milieu('.evs-fen-croix'))
      else if (facons[i] === 'Échap') { await p.keyboard.press('Escape'); await p.waitForTimeout(100) } else await toucher(l / 2, h - 30)
      verifier(qui + ' : « ' + types[i] + ' » se ferme (' + facons[i] + ')', false, await ouverte())
    }
    verifier(qui + ' : une seule ouverture par appui', types, await p.evaluate(() => window.ouvertes))
    if (plein) verifier(qui + ' : la tuile reste en plein écran', true, await p.evaluate(() => !!document.querySelector('.evs-plein')))
    await c.close()
  }))
  verifier('aucune erreur dans la page', [], erreurs)
  await nav.close(); console.log(ok + ' vérifications réussies, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})()
