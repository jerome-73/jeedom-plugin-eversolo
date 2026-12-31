// Test : le bouton du fondu de la tuile suit l'info « Fondu actif » (commandes « Activer le fondu » et « Couper le fondu »), sans recharger la page.
// Usage : php -S 127.0.0.1:8081 -t tests/tuile tests/tuile/serveur.php, puis node tests/tuile/fondu.js
const { chromium } = require('playwright')
let ok = 0, ko = 0
const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log('ÉCHEC : ' + nom + '\n  voulu  : ' + JSON.stringify(voulu) + '\n  obtenu : ' + JSON.stringify(obtenu)) } }
;(async () => {
  const nav = await chromium.launch()
  const essai = async (nom, suite, options, voulus) => {
    const p = await nav.newPage({ viewport: { width: 760, height: 700 } }); p.setDefaultTimeout(5000)
    const erreurs = []; p.on('pageerror', e => erreurs.push(e.message))
    await p.goto('http://127.0.0.1:8081/serveur.php?w=720' + options); await p.waitForTimeout(300)
    const lire = () => p.evaluate(() => { const b = document.querySelector('[data-evs-action="fondu"]'); return [b.hidden, b.classList.contains('evs-fondu-actif'), b.getAttribute('aria-pressed')] })
    const lus = [await lire()]
    for (const v of suite) {
      await p.evaluate(v => { const id = document.documentElement.innerHTML.match(/"fondu_actif":\{"id":(\d+)/)[1]; window.eversoloTuiles.parCmd[id].forEach(f => f(v)) }, v)
      lus.push(await lire())
    }
    verifier(nom, voulus, lus); verifier(nom + ' : aucune erreur', [], erreurs)
    await p.close()
  }
  const oui = [false, true, 'true'], non = [false, false, 'false'], cache = [true, false, 'false']
  await Promise.all(['studio', 'saphir'].flatMap(t => [
    essai(t + ' : coupé puis activé', [0, 1], '&t=' + t, [oui, non, oui]),
    essai(t + ' : bouton caché, il apparaît à l\'activation', [1, 0], '&sansfondu=1&fonduoff=1&t=' + t, [cache, oui, non]),
    essai(t + ' : sans droit de modifier, il reste caché', [1], '&sansfondu=1&fonduoff=1&fondudroit=1&t=' + t, [cache, [true, true, 'true']])
  ]))
  // Entrée externe : bouton caché, il revient avec le lecteur interne ; AirPlay : inchangé
  await Promise.all(['studio', 'saphir'].map(async t => {
    const p = await nav.newPage({ viewport: { width: 760, height: 700 } }); p.setDefaultTimeout(5000)
    const erreurs = []; p.on('pageerror', e => erreurs.push(e.message))
    await p.goto('http://127.0.0.1:8081/serveur.php?w=720&t=' + t + '&entree=' + encodeURIComponent('Entrée XLR')); await p.waitForTimeout(300)
    const lire = () => p.evaluate(() => document.querySelector('[data-evs-action="fondu"]').hidden)
    const maj = (n, v) => p.evaluate(([n, v]) => { const c = window.evsDonneesTest.commandes[n]; window.eversoloTuiles.parCmd[c.id].forEach(f => f(v)) }, [n, v])
    const lus = [await lire()]
    for (const s of ['Lecteur interne', 'Entrée Optique 1', 'Entrée Coaxiale 1', 'RCA 1 In', 'Entrée USB-B', 'Entrée Bluetooth', 'Lecteur interne']) { await maj('source', s); lus.push(await lire()) }
    verifier(t + ' : fondu caché pendant une entrée externe', [true, false, true, true, true, true, true, false], lus)
    await maj('source', 'Entrée XLR'); await maj('fondu_actif', '1'); verifier(t + ' : activé par une commande, il reste caché', true, await lire())
    verifier(t + ' : entrées, aucune erreur', [], erreurs); await p.close()
  }))
  await nav.close()
  console.log(ok + ' réussis, ' + ko + ' échec(s)')
  process.exit(ko ? 1 : 0)
})()
