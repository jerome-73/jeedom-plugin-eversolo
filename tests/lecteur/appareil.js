// Test : « Réglages avancés » sur un écran trop petit ou un navigateur trop ancien : un message à la place, dans Jeedom mobile comme sur ordinateur.
// Usage : (serveur) php -S 127.0.0.1:8082 tests/lecteur/biblio.php ; NODE_PATH=$(npm root -g) node tests/lecteur/appareil.js [dossier des captures]
const { chromium } = require('playwright')
const B = 'http://127.0.0.1:8082/?', dossier = process.argv[2]
let ok = 0, ko = 0
const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log('ÉCHEC : ' + nom + '\n  voulu  : ' + JSON.stringify(voulu) + '\n  obtenu : ' + JSON.stringify(obtenu)) } }
;(async () => {
  const nav = await chromium.launch()
  // Première visite seule : le banc recopie alors les fichiers du plugin
  await (await nav.newPage()).goto(B + 'script=1')
  // Largeur, hauteur, navigateur sans container queries, fenêtre attendue ; un autre type n'est jamais remplacé
  const cas = [[320, 568, false, 'appareil'], [568, 320, false, 'appareil'], [360, 640, false, 'reglages'], [375, 667, false, 'reglages'], [667, 375, false, 'reglages'], [390, 844, true, 'appareil'], [1280, 800, false, 'reglages'], [1280, 800, true, 'reglages']]
  await Promise.all(cas.map(async ([l, h, ancien, voulu]) => {
    const p = await (await nav.newContext({ viewport: { width: l, height: h } })).newPage(); p.setDefaultTimeout(5000); await p.goto(B + 'script=1')
    if (ancien) await p.evaluate(() => { const vrai = CSS.supports.bind(CSS); CSS.supports = (a, b) => a === 'container-type' ? false : vrai(a, b) })
    const r = await p.evaluate(() => {
      const vus = [], d = document.createElement('div'); d.id = 'popupDialog'; document.body.appendChild(d)
      window.jeedomUtils = { loadPage: (page, titre, o) => vus.push(o.type + ' ' + titre) }
      window.eversoloOuvrirListe(1, 'reglages', 'Réglages avancés', 0); window.eversoloOuvrirListe(1, 'ecran', 'Écran', 0)
      // Ordinateur : fenêtre de Jeedom
      d.remove(); window.jeeDialog = { dialog: o => vus.push(new URL(o.contentUrl, location.href).searchParams.get('type')) }; window.eversoloOuvrirListe(1, 'reglages', 'Réglages avancés', 0); return vus
    })
    verifier(l + ' × ' + h + (ancien ? ', navigateur ancien' : ''), [voulu + ' Réglages avancés', 'ecran Écran', voulu], r); await p.context().close()
  }))
  for (const a of ['nuit', 'standard']) {
    const p = await (await nav.newContext({ viewport: { width: 320, height: 400 } })).newPage(); await p.goto(B + 'type=appareil&affichage=' + a)
    verifier('Message, affichage ' + a, [true, true], await p.evaluate(() => [/^L'écran ou la version de cet appareil ne permet pas d'afficher ces réglages\. Ouvrez-les depuis un appareil plus récent ou un ordinateur\.$/.test((document.querySelector('.evs-message, .alert') || {}).textContent), document.documentElement.scrollWidth <= innerWidth]))
    if (dossier) await p.screenshot({ path: dossier + '/appareil-' + a + '.png' })
  }
  await nav.close(); console.log(ok + ' réussis, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})().catch(e => { console.log('ARRÊT : ' + e.message.split('\n')[0]); process.exit(1) })
