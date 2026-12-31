// Test : le bandeau des réglages avancés suit les infos Jeedom (DSP, égaliseur, style sonore, caisson) fenêtre ouverte, comme les indicateurs du bas de la tuile.
// Usage : php -S 127.0.0.1:8092 tests/lecteur/style-sonore.php, php -S 127.0.0.1:8081 -t tests/tuile tests/tuile/serveur.php, simulateur 9529, puis node tests/lecteur/bandeau.js
const { chromium } = require('playwright')
let ok = 0, ko = 0
const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log('ÉCHEC : ' + nom + '\n  voulu  : ' + JSON.stringify(voulu) + '\n  obtenu : ' + JSON.stringify(obtenu)) } }
const INFOS = { dsp: 503, style: 504, egaliseur: 505, caisson: 506 }
;(async () => {
  const nav = await chromium.launch()
  const ouvrir = async (url, avant) => {
    const p = await nav.newPage({ viewport: { width: 820, height: 800 } }); p.setDefaultTimeout(5000); p.erreurs = []
    p.on('pageerror', e => p.erreurs.push(e.message))
    if (avant) await p.addInitScript(avant)
    await p.goto(url); await p.waitForTimeout(300)
    return p
  }
  const bandeau = p => p.evaluate(() => ['dsp', 'egaliseur', 'style', 'caisson'].map(k => document.querySelector('[data-evs-bandeau="' + k + '"]').textContent))
  await Promise.all([
    // Fenêtre ouverte depuis la tuile du plugin (son registre), puis depuis « Standard Jeedom » (widgets Jeedom, jamais remplacés)
    ...['nuit', 'standard'].map(async aff => {
      const p = await ouvrir('http://127.0.0.1:8092/?affichage=' + aff, aff === 'standard'
        ? () => { window.widget = []; window.jeedom = { cmd: { update: { 506: o => window.widget.push(o.value) } } } }
        : () => { window.eversoloTuiles = { parCmd: { 503: [], 504: [], 505: [], 506: [] } } })
      const envoyer = (id, v) => p.evaluate(([id, v]) => window.jeedom ? jeedom.cmd.update[id]({ cmd_id: id, value: v }) : eversoloTuiles.parCmd[id].forEach(f => f(v)), [id, v])
      verifier(aff + ' : au départ', ['Oui', 'Non', 'Non', 'Non'], await bandeau(p))
      await envoyer(INFOS.caisson, 1); verifier(aff + ' : caisson activé', ['Oui', 'Non', 'Non', 'Oui'], await bandeau(p))
      await envoyer(INFOS.dsp, 0); await envoyer(INFOS.egaliseur, '1'); await envoyer(INFOS.style, 1)
      verifier(aff + ' : DSP coupé, égaliseur et style activés', ['Non', 'Oui', 'Oui', 'Oui'], await bandeau(p))
      await envoyer(INFOS.caisson, '0'); verifier(aff + ' : caisson coupé', ['Non', 'Oui', 'Oui', 'Non'], await bandeau(p))
      if (aff === 'standard') verifier('standard : widget Jeedom toujours servi', [1, '0'], await p.evaluate(() => window.widget))
      verifier(aff + ' : aucune erreur', [], p.erreurs)
    }),
    // Tuile : l'indicateur « Caisson » du bas suit l'info, sans recharger la page
    ...['saphir', 'studio'].map(async t => {
      const p = await ouvrir('http://127.0.0.1:8081/serveur.php?w=720&indic=dsp&t=' + t)
      const lire = () => p.evaluate(() => { const e = document.querySelector('[data-evs="etat_caisson"]'); return [e.hidden, e.classList.contains('evs-actif')] })
      const lus = [await lire()]
      for (const v of [1, 0]) {
        await p.evaluate(v => { const id = document.documentElement.innerHTML.match(/"caisson":\{"id":(\d+)/)[1]; window.eversoloTuiles.parCmd[id].forEach(f => f(v)) }, v)
        lus.push(await lire())
      }
      verifier('tuile ' + t + ' : éteint, allumé, éteint', [[false, false], [false, true], [false, false]], lus)
      verifier('tuile ' + t + ' : aucune erreur', [], p.erreurs)
    })
  ])
  await nav.close()
  console.log(ok + ' réussis, ' + ko + ' échec(s)')
  process.exit(ko ? 1 : 0)
})()
