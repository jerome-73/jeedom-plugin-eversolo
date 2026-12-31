// Test : « + » et « − » de la tuile suivent l'info « Pas du volume » (commande « Régler le pas du volume »), sans recharger la page.
// Usage : php -S 127.0.0.1:8081 -t tests/tuile tests/tuile/serveur.php, puis node tests/tuile/pas-volume.js
const { chromium } = require('playwright')
let ok = 0, ko = 0
const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log('ÉCHEC : ' + nom + '\n  voulu  : ' + JSON.stringify(voulu) + '\n  obtenu : ' + JSON.stringify(obtenu)) } }
;(async () => {
  const nav = await chromium.launch()
  for (const t of ['studio', 'saphir']) {
    const p = await nav.newPage({ viewport: { width: 900, height: 700 } }), erreurs = []; p.setDefaultTimeout(5000); p.on('pageerror', e => erreurs.push(e.message))
    await p.goto('http://127.0.0.1:8081/serveur.php?w=860&t=' + t); await p.waitForTimeout(300)
    const lire = async () => parseInt(await p.textContent('[data-evs="volume"]'), 10)
    // Écart affiché par un clic sur « + », après l'arrivée d'une nouvelle valeur de l'info
    const ecart = async v => {
      if (v !== null) await p.evaluate(v => { const id = document.documentElement.innerHTML.match(/"volume_pas":\{"id":(\d+)/)[1]; window.eversoloTuiles.parCmd[id].forEach(f => f(v)) }, v)
      const avant = await lire(); await p.click('[data-evs-action="plus"]'); await p.waitForTimeout(150); return await lire() - avant
    }
    verifier(t + ' : pas d\'origine, puis 3 %, 5 %, et une valeur vide sans effet', [1, 3, 5, 5], [await ecart(null), await ecart('3 %'), await ecart('5 %'), await ecart('')])
    verifier(t + ' : aucune erreur', [], erreurs); await p.close()
  }
  await nav.close(); console.log(ok + ' réussis, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})()
