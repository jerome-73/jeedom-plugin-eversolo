// Test : fenêtre Réglages avancés dans un navigateur sans container queries (Firefox 109 et avant) : même mise en page qu'avec un navigateur récent, onglet par onglet ;
// et style des fenêtres chargé d'avance : l'ouverture d'une fenêtre ne demande plus rien.
// Usage : (serveurs) php -S 127.0.0.1:8092 tests/lecteur/style-sonore.php ; php -S 127.0.0.1:8082 tests/lecteur/biblio.php ; NODE_PATH=$(npm root -g) JQUERY=<jquery.min.js> node tests/lecteur/navigateur-ancien.js
const { chromium } = require('playwright')
let ok = 0, ko = 0
const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log('ÉCHEC : ' + nom + '\n  voulu  : ' + JSON.stringify(voulu) + '\n  obtenu : ' + JSON.stringify(obtenu)) } }
;(async () => {
  const nav = await chromium.launch()
  /** Place et taille de chaque élément, pour chaque onglet ; @param w largeur de l'écran, ancien navigateur sans container queries */
  const relever = async (w, ancien) => {
    const p = await nav.newPage({ viewport: { width: w, height: 900 } }), vues = []
    if (ancien) {
      await p.addInitScript(() => { const vrai = CSS.supports.bind(CSS); CSS.supports = (a, b) => a === 'container-type' ? false : vrai(a, b) })
      await p.route('**/*action=commun*', async r => { const x = await r.fetch(); r.fulfill({ response: x, body: (await x.text()).replace(/container-type:/g, 'inconnu-type:') }) })
    }
    await p.goto('http://127.0.0.1:8092/'); await p.addStyleTag({ content: '*,*::before,*::after{animation:none!important;transition:none!important}' }); await p.waitForTimeout(400)
    const onglets = p.locator('.evs-reg-onglets button')
    for (let i = 0; i < await onglets.count(); i++) {
      await onglets.nth(i).click(); await p.waitForTimeout(80)
      vues.push(await p.evaluate(() => [...document.querySelectorAll('.evs-fen *:not(script):not(style)')].map(e => { const q = e.getBoundingClientRect(); return e.tagName + '.' + e.className + ' ' + [q.x, q.y, q.width, q.height].map(z => Math.round(z)) })))
    }
    await p.close(); return vues
  }
  for (const w of [500, 700, 900, 1000, 1200]) {
    const recent = await relever(w, false), ancien = await relever(w, true)
    recent.forEach((x, i) => { const k = x.findIndex((y, j) => y !== ancien[i][j]); verifier(w + ' px, onglet ' + (i + 1), 'pareil', k < 0 && x.length === ancien[i].length ? 'pareil' : [x[k], ancien[i][k]]) })
  }
  const p = await nav.newPage(), demandes = []
  p.on('request', r => { const m = r.url().match(/partie=(\w+)/); if (m) demandes.push(m[1]) })
  await p.goto('http://127.0.0.1:8082/?script=1'); await p.addScriptTag({ path: process.env.JQUERY }); await p.waitForFunction(() => window.eversoloCommun.parties.fenetres, null, { timeout: 5000 })
  const avant = demandes.join()
  await p.evaluate(async () => { const h = await (await fetch('/?type=entrees')).text(), d = document.createElement('div'); document.body.appendChild(d); jQuery(d).html(h.replace(/^[\s\S]*?<body[^>]*>/, '')) })
  verifier('style des fenêtres chargé d\'avance, rien à l\'ouverture', ['listes,fenetres', 'listes,fenetres', true], [avant, demandes.join(), await p.evaluate(() => [...document.querySelectorAll('style[data-evs-style]')].every(s => s.textContent.length > 500))])
  await nav.close(); console.log(ok + ' réussis, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})()
