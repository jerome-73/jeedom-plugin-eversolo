// Test : tuile et fenêtres dans une page qui imite Jeedom mobile : plein écran devant les bandeaux, sortie toujours possible, barre de titre des fenêtres.
// Usage : (serveur) php -S 127.0.0.1:8081 -t tests/tuile tests/tuile/serveur.php ; NODE_PATH=$(npm root -g) node tests/tuile/mobile.js [dossier des captures]
const { chromium } = require('playwright')
const dossier = process.argv[2]
let ok = 0, ko = 0
const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log('ÉCHEC : ' + nom + '\n  voulu  : ' + JSON.stringify(voulu) + '\n  obtenu : ' + JSON.stringify(obtenu)) } }
// Bandeaux de Jeedom, page transformée, page entière devant la tuile
const bandeaux = z => { const b = (t, c) => { const d = document.createElement('div'); d.className = 'faux-bandeau'; d.style.cssText = 'position:fixed;left:0;right:0;height:46px;background:#94ca02;z-index:' + z + ';' + c; d.innerHTML = '<a href="#">' + t + '</a>'; document.body.appendChild(d) }; b('Jeedom', 'top:0'); b('Pied', 'bottom:0') }
const cas = {
  bandeaux: p => p.evaluate(bandeaux, 5000),
  transformee: p => p.evaluate(() => { document.body.style.transform = 'translateZ(0)'; const v = document.createElement('div'); v.style.height = '2500px'; document.body.appendChild(v); document.body.insertBefore(v.cloneNode(), document.body.firstChild).style.height = '700px'; window.scrollTo(0, 650) }),
  page_devant: p => p.evaluate(() => { const d = document.createElement('div'); d.style.cssText = 'position:absolute;inset:0;height:3000px;z-index:3000;background:#234'; document.body.appendChild(d); document.querySelector('.eqLogic').style.cssText += ';position:relative;z-index:3001' }),
  simple: async () => {}
}
const etat = p => p.evaluate(() => {
  const c = document.querySelector('.evs-carte'), r = c.getBoundingClientRect(), vu = s => { const b = c.querySelector(s).getBoundingClientRect(), e = document.elementFromPoint(b.left + b.width / 2, b.top + b.height / 2); return !!e && c.querySelector(s).contains(e) }
  return { cadre: [r.left, r.top, r.width, r.height].map(Math.round).join(), haut: vu('[data-evs-action="plein"]'), message: /Quitter/.test(c.textContent) }
})
;(async () => {
  const nav = await chromium.launch(), erreurs = []
  const page = async (l, h, plus, iphone) => {
    const c = await nav.newContext({ viewport: { width: l, height: h }, hasTouch: true }); const p = await c.newPage(); p.setDefaultTimeout(5000); p.on('pageerror', e => erreurs.push(e.message))
    // iPhone : le navigateur ne permet pas le vrai plein écran à une page
    if (iphone) await p.addInitScript(() => { Object.defineProperty(navigator, 'standalone', { value: false }); Object.defineProperty(document, 'fullscreenEnabled', { value: false }); Object.defineProperty(document, 'webkitFullscreenEnabled', { value: false }) })
    await p.goto('http://127.0.0.1:8081/serveur.php?t=' + (plus || 'laiton') + '&w=' + (l - 24) + '&marge=12&theme=dark&charge=1&listes=1&cat=plusieurs'); await p.waitForTimeout(300); return p
  }
  await Promise.all(Object.keys(cas).flatMap(nom => [[390, 760], [372, 600], [760, 390]].map(async ([l, h]) => {
    const p = await page(l, h, nom === 'simple' ? 'epure' : (l === 372 ? 'studio' : 'laiton'), true), qui = nom + ' ' + l + ' × ' + h
    await cas[nom](p); const b = await p.$('[data-evs-action="plein"]'); if (!(await b.isVisible())) { if (l >= 390) { ko++; console.log('ÉCHEC : ' + qui + ' : bouton plein écran absent') } return p.context().close() }
    await b.evaluate(x => x.click()); await p.waitForTimeout(500)
    if (l >= 700) return p.context().close() // au-delà de 700 px, réservé à la version mobile de Jeedom
    verifier(qui + ' : tout l\'écran, bouton de sortie visible en haut, aucun message en bas', { cadre: '0,0,' + l + ',' + h, haut: true, message: false }, await etat(p))
    verifier(qui + ' : rien ne dépasse', true, await p.$eval('.evs-carte', x => x.scrollWidth <= x.clientWidth + 1))
    if (dossier) await p.screenshot({ path: dossier + '/mobile-' + nom + '-' + l + '.png' })
    await p.click('[data-evs-action="plein"]'); await p.waitForTimeout(100)
    verifier(qui + ' : sortie, tout est remis', [false, true, nom === 'bandeaux' ? 2 : 0], await p.evaluate(() => [!!document.querySelector('.evs-plein, .evs-plein-mobile'), !!document.querySelector('.eqLogic .evs-carte'), [...document.querySelectorAll('.faux-bandeau')].filter(x => getComputedStyle(x).visibility === 'visible').length]))
    if (nom === 'transformee') verifier(qui + ' : page rendue telle quelle', 'translateZ(0px)', await p.evaluate(() => document.body.style.transform))
    await p.context().close()
  })))
  // Android : vrai plein écran, quitté aussi par le geste du téléphone ; tuile redessinée par Jeedom pendant le plein écran
  const a = await page(390, 760); await a.click('[data-evs-action="plein"]'); await a.waitForTimeout(500)
  verifier('Android : vrai plein écran', true, await a.evaluate(() => !!document.fullscreenElement)); await a.evaluate(() => document.exitFullscreen()); await a.waitForTimeout(400)
  verifier('Android : sortie par le téléphone', 0, await a.$$eval('.evs-plein', x => x.length))
  await a.click('[data-evs-action="plein"]'); await a.waitForTimeout(300); await a.evaluate(() => { document.querySelector('.eqLogic').innerHTML = '' ; document.querySelector('[data-evs-action="plein"]').click() }); await a.waitForTimeout(300)
  verifier('Tuile redessinée : l\'ancienne carte s\'en va', 0, await a.$$eval('.evs-carte', x => x.length))
  // Ordinateur : voir aussi plein-ecran.js
  const o = await page(1280, 800); await o.click('[data-evs-action="plein"]'); await o.waitForTimeout(300)
  verifier('Ordinateur : plein écran du navigateur aussi', true, await o.evaluate(() => !!document.fullscreenElement))
  // Icône du bouton avec un template : « réduire » en plein écran, « agrandir » après
  const icone = () => o.$eval('[data-evs-action="plein"] .evs-tplico', x => x.getAttribute('data-evs-tpl')); const pendant = await icone(); await o.click('[data-evs-action="plein"]'); await o.waitForTimeout(100)
  verifier('Icône du bouton plein écran', ['fullscreen_exit+', 'fullscreen+'], [pendant, await icone()])
  // Rangée écran, affichage, entrée, sortie : écarts égaux, et dans un template les mêmes colonnes que les boutons du haut ; aussi quand les noms ne tiennent pas
  await Promise.all(['studio', 'nuit', 'laiton', 'epure', 'saphir', 'atelier'].flatMap(t => [false, true, 'seul'].filter(x => x !== 'seul' || !/studio|nuit/.test(t)).map(async long => {
    // « seul » : option « Texte des boutons du haut » sur « jamais »
    const p = await page(375, 700, t + (long === 'seul' ? '&libelles=jamais' : ''))
    if (long === true) { await p.evaluate(() => { document.querySelectorAll('.evs-reglages small').forEach(x => { x.textContent = 'Un nom vraiment beaucoup trop long' }); document.querySelector('.evs-carte').style.width = '350px'; window.dispatchEvent(new Event('resize')) }); await p.waitForTimeout(300) }
    const r = await p.evaluate(() => { const f = s => [...document.querySelectorAll(s)].map(x => x.getBoundingClientRect()).filter(x => x.width), b = f('.evs-reglages > button'), h = f('.evs-ident > button'); return { ecarts: b.slice(1).map((x, i) => Math.round(x.left - b[i].right)), ligne: new Set(b.map(x => Math.round(x.top))).size, colonnes: h.map((x, i) => Math.round(b[i].left - x.left)), tailles: b.map(x => Math.round(x.height)), icones: b.every(x => Math.round(x.width) === Math.round(x.height)), bord: Math.round(document.querySelector('.evs-reglages').getBoundingClientRect().right - b[3].right) } })
    verifier('Rangée des réglages ' + t + (long ? ', ' + (long === 'seul' ? 'boutons seuls' : 'noms trop longs') : ''), [[8, 8, 8], 1, [0, 0, 0], 1, !!long], [r.ecarts, r.ligne, r.colonnes, new Set(r.tailles).size, r.icones])
    if (!long && /studio|nuit/.test(t)) verifier('Rangée des réglages ' + t + ' : toute la largeur', 0, r.bord)
    if (dossier) await p.screenshot({ path: dossier + '/mobile-rangee-' + t + (long ? '-' + long : '') + '.png', clip: { x: 0, y: 0, width: 375, height: 130 } })
    await p.context().close()
  })))
  // Barre de titre : la croix de Jeedom, quel que soit son dessin, est remplacée par celle du plugin
  const croix = { jquery: '<div class="ui-header" style="border:1px solid"><h1 class="ui-title title" style="text-align:center;margin:0 30%;padding:.7em 0">Albums de l\'artiste</h1><a class="ui-btn-right" style="position:absolute;top:.24em;right:.4em;font-size:44px">Fermer</a></div>', icone: '<div class="ui-header"><span class="title" style="margin-left:120px">Écran</span><a data-rel="back" style="float:right"><i class="fas fa-times" style="font-size:46px"></i></a></div>',
    // La règle de Jeedom passe devant une feuille de style, le rond gris de 36 px restait
    theme: '<style>#popupDialog .ui-header a.ui-btn-right.ui-btn { background: gray !important; width: 36px !important; height: 36px !important; border-radius: 50% !important; display: block !important } #popupDialog .ui-header button { width: 60px !important; background: red !important }</style><div class="ui-header"><h1 class="ui-title">Sorties</h1><a class="ui-btn ui-btn-right ui-icon-delete" data-rel="back" style="position:absolute;top:4px;right:6px"></a></div>',
    sans_nom: '<div style="position:relative"><h1 style="margin:0">Podcasts</h1><b onclick="0" style="position:absolute;top:4px;right:6px;width:40px;height:40px;background:gray"></b><span style="position:absolute;top:4px;right:6px;width:40px;height:40px">x</span></div>',
    coin: '<a class="ui-btn-right close" style="position:absolute;top:-9px;right:-9px;width:60px;height:60px">x</a><div class="ui-header"><h1 class="ui-title">Radios</h1></div>' }
  await Promise.all(Object.keys(croix).map(async nom => {
    const p = await page(390, 760)
    const r = await p.evaluate(html => {
      const d = document.createElement('div'); d.id = 'popupDialog'; d.style.cssText = 'position:fixed;top:60px;left:16px;width:350px;background:#fff;color:#222;z-index:9000'; d.innerHTML = html + '<div class="contenu"><div class="evs-modale" style="height:200px"><h3 class="title">Contenu</h3></div></div>'; document.body.appendChild(d)
      let clics = 0; d.querySelectorAll('.ui-btn-right, [data-rel=back], .btClose, span[style]').forEach(x => x.addEventListener('click', () => clics++))
      window.eversoloTitreFenetre(d.querySelector('.evs-modale')); window.eversoloTitreFenetre(d.querySelector('.evs-modale'))
      const anciennes = [...d.querySelectorAll('.ui-btn-right, [data-rel=back], .btClose, span[style*="40px"]')].filter(x => x.getBoundingClientRect().width).length, nb = d.querySelectorAll('.evs-fen-croix').length; d.querySelector('.evs-fen-croix').click()
      const b = d.querySelector('.evs-fen-barre').getBoundingClientRect(), t = d.querySelector('.evs-fen-titre'), rg = document.createRange(); rg.selectNodeContents(t); const tr = rg.getBoundingClientRect(), x = d.querySelector('.evs-fen-croix').getBoundingClientRect(), m = r => r.top + r.height / 2
      return { gauche: Math.round(tr.left - b.left) <= 17, croix: Math.round(x.width) + ' × ' + Math.round(x.height), centree: Math.abs(m(x) - m(b)) <= 1.5 && Math.abs(m(tr) - m(b)) <= 1.5, droite: Math.round(b.right - x.right) <= 12, contenu: !d.querySelector('.evs-modale .evs-fen-titre'), anciennes, nb, clics }
    }, croix[nom])
    verifier('Barre de titre « ' + nom + ' »', { gauche: true, croix: '24 × 24', centree: true, droite: true, contenu: true, anciennes: 0, nb: 1, clics: 1 }, r)
    if (dossier) await p.screenshot({ path: dossier + '/mobile-titre-' + nom + '.png', clip: { x: 0, y: 40, width: 390, height: 120 } })
  }))
  // Largeur des fenêtres : cadre de Jeedom à largeur fixe (iPhone : contenu réduit à 24 px) ou à la largeur du contenu
  const css = ['listes', 'reglages', 'boutons'].map(x => require('fs').readFileSync(__dirname + '/../../core/template/eversolo.' + x + '.css', 'utf8')).join('\n')
  await Promise.all([['fixe', 335], ['libre', 335]].map(async ([genre, voulu]) => {
    const p = await page(375, 760)
    verifier('Largeur de fenêtre, cadre ' + genre, [voulu, voulu - 24, 104 * 2 - 8 + 24 < voulu], await p.evaluate(([css, genre]) => {
      const st = document.createElement('style'); st.textContent = css; document.head.appendChild(st)
      const ouvrir = html => {
        const c = document.createElement('div'); c.style.cssText = 'position:absolute;top:0;left:15px;display:inline-block;max-width:345px'
        c.innerHTML = '<div id="popupDialog"' + (genre === 'fixe' ? ' style="width:335px"' : '') + '><div class="ui-header"><h1 class="ui-title">Titre</h1></div><div class="evs-modale evs-modale-mobile evs-fen evs-studio">' + html + '</div></div>'
        document.body.appendChild(c); const m = c.querySelector('.evs-fen'); window.eversoloTitreFenetre(m); return m
      }
      const m = ouvrir('<div class="evs-rb"><p>Stations</p></div>'), l = [Math.round(m.getBoundingClientRect().width), Math.round(m.firstChild.getBoundingClientRect().width)]
      m.closest('[id=popupDialog]').parentNode.remove()
      const g = ouvrir('<div class="evs-entrees evs-cols-2"><button>A</button><button>B</button></div>').getBoundingClientRect().width
      return l.concat(genre === 'fixe' ? Math.round(g) === 335 : g < 335)
    }, [css, genre]))
  }))
  // Réglages avancés sur téléphone : tout l'écran devant les bandeaux de Jeedom, barre et croix en vue pendant le défilement ; la fenêtre suivante retrouve son cadre
  const cadres = { barre: '<div class="ui-header"><h1 class="ui-title">Titre</h1><a class="ui-btn-right" data-rel="back"></a></div>', croix_dehors: '<a class="ui-btn-right" data-rel="back" style="position:absolute;top:-9px;right:-9px"></a><div><div class="ui-header"><h1 class="ui-title">Titre</h1></div></div>' }
  await Promise.all(Object.keys(cadres).flatMap(nom => [[375, 667], [360, 640], [667, 375], [1024, 768]].map(async ([l, h]) => {
    const p = await page(l, h), tel = Math.min(l, h) < 600
    await p.evaluate(bandeaux, 5000)
    verifier('Réglages avancés ' + nom + ' ' + l + ' × ' + h, { cadre: tel ? '0,0,' + l + ',' + h : false, reg: tel ? l - (l < 500 ? 24 : 32) : true, croix: true, defile: tel, apres: [false, false, false] }, await p.evaluate(([css, tete, tel]) => {
      const st = document.createElement('style'); st.textContent = css; document.head.appendChild(st)
      const c = document.createElement('div'); c.className = 'ui-popup-container'; c.style.cssText = 'position:absolute;top:60px;left:15px;display:inline-block;max-width:900px;overflow:hidden;z-index:1100;transform:translateX(0)'
      c.innerHTML = '<div id="popupDialog" style="overflow:hidden">' + tete + '<div class="content"><div id="evs_mobile_liste" style="max-height:70vh;overflow-y:auto"></div></div></div>'; document.body.appendChild(c)
      const zone = c.querySelector('[id=evs_mobile_liste]'), d = c.firstChild
      const remplir = html => { zone.innerHTML = '<div class="evs-modale evs-modale-mobile evs-fen">' + html + '</div>'; window.eversoloTitreFenetre(zone.firstChild) }
      remplir('<div class="evs-reg"><div class="evs-reg-bandeau"><span>Entrée</span></div><div style="height:1500px"></div></div>'); d.scrollTop = 500
      const r = c.getBoundingClientRect(), x = c.querySelector('.evs-fen-croix').getBoundingClientRect(), vu = document.elementFromPoint(x.left + x.width / 2, x.top + x.height / 2), g = zone.querySelector('.evs-reg').getBoundingClientRect().width
      const res = { cadre: d.classList.contains('evs-pleine') ? [r.left, r.top, r.width, r.height].map(Math.round).join() : false, reg: tel ? Math.round(g) : g > 600, croix: !tel || (!!vu && !!vu.closest('.evs-fen-croix') && x.right > innerWidth - 24), defile: d.scrollTop === 500 }
      remplir('<div class="evs-rb"><p>Stations</p></div>'); const e = [!!document.querySelector('.evs-pleine, .evs-pleine-cadre'), getComputedStyle(c).position === 'fixed']
      remplir('<div class="evs-reg"><p>Entrée</p></div>'); window.eversoloFenetrePleine(null, d); res.apres = e.concat(!!document.querySelector('.evs-pleine, .evs-pleine-cadre')); return res
    }, [css, cadres[nom], tel]))
    await p.context().close()
  })))
  verifier('Aucune erreur dans la page', [], erreurs)
  await nav.close(); console.log(ok + ' réussis, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})().catch(e => { console.log('ARRÊT : ' + e.message.split('\n')[0] + ' ' + ((e.stack || '').match(/mobile\.js:\d+/g) || []).join(' ')); process.exit(1) })
