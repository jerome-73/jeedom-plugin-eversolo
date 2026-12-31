// Test : vumètre synchronisé : les niveaux continuent d'être demandés en plein écran (iPhone, ordinateur), et s'arrêtent quand la tuile est cachée ou que rien ne joue.
// Usage : (serveur) php -S 127.0.0.1:8081 -t tests/tuile tests/tuile/serveur.php ; NODE_PATH=$(npm root -g) node tests/tuile/vumetre.js
const { chromium } = require('playwright')
let ok = 0, ko = 0
const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log('ÉCHEC : ' + nom + '\n  voulu  : ' + JSON.stringify(voulu) + '\n  obtenu : ' + JSON.stringify(obtenu)) } }
;(async () => {
  const nav = await chromium.launch(), erreurs = []
  await Promise.all([['iPhone', 390, 800, true], ['ordinateur', 1280, 800, false]].map(async ([nom, l, h, mobile]) => {
    const p = await (await nav.newContext({ viewport: { width: l, height: h }, hasTouch: mobile, isMobile: mobile })).newPage()
    p.setDefaultTimeout(5000); p.on('pageerror', e => erreurs.push(e.message))
    let demandes = 0
    await p.route('**/eversolo.ajax.php*', r => { if (/action=commun/.test(r.request().url())) return r.continue(); // styles et scripts communs
      if (String(r.request().postData()).indexOf('action=niveaux') >= 0) demandes++; return r.fulfill({ contentType: 'application/json', body: '{"state":"ok","result":{"g":0.5,"d":0.5,"spectre":[]}}' }) })
    await p.goto(`http://127.0.0.1:8081/serveur.php?t=laiton&afficheur=synchro&marge=8&w=${mobile ? l - 16 : 900}${mobile ? '&mobile=1' : ''}`)
    // Demandes de niveaux reçues en 1,8 s : plusieurs, ou aucune
    const compter = async () => { await p.waitForTimeout(450); demandes = 0; await p.waitForTimeout(1800); return demandes >= 3 ? 'anime' : demandes === 0 ? 'fige' : demandes }
    verifier(nom + ' : tuile dans la page', 'anime', await compter())
    await p.click('[data-evs-action="plein"]')
    verifier(nom + ' : tuile en plein écran', ['anime', true], [await compter(), await p.evaluate(() => !!document.querySelector('.evs-plein'))])
    await p.click('[data-evs-action="plein"]')
    verifier(nom + ' : retour dans la page', 'anime', await compter())
    await p.evaluate(() => { document.querySelector('.evs-carte').parentNode.style.display = 'none' })
    verifier(nom + ' : tuile cachée', 'fige', await compter())
  }))
  verifier('aucune erreur dans la page', [], erreurs)
  await nav.close()
  console.log(ok + ' réussis, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})()
