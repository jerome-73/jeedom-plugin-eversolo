// Contrôle : fenêtre Écran, aperçus des trois styles de la pochette ; thèmes de la molette : numéro (ou « Off ») en haut à gauche de chaque image, sans « Thème » ; nom gardé en info-bulle.
// Prérequis : banc 8082 (biblio.php) ; usage : node tests/lecteur/molette.js
const { chromium } = require('playwright')
let ok = 0, ko = 0
const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log('ÉCHEC : ' + nom + '\n  voulu  : ' + JSON.stringify(voulu) + '\n  obtenu : ' + JSON.stringify(obtenu)) } }
// Image du lecteur imitée : disque noir avec un arc
const IMAGE = '<svg xmlns="http://www.w3.org/2000/svg" width="120" height="120"><circle cx="60" cy="60" r="59" fill="#000"/><path d="M25 90A46 46 0 1 1 100 38" fill="none" stroke="#c98b2b" stroke-width="6"/><text x="60" y="70" fill="#fff" font-size="28" text-anchor="middle">-28</text></svg>'
;(async () => {
  const b = await chromium.launch()
  for (const [largeur, affichage] of [[1000, 'nuit'], [1000, 'studio'], [375, 'nuit'], [320, 'nuit']]) {
    const p = await b.newPage({ viewport: { width: largeur, height: 900 }, deviceScaleFactor: 2 }); p.setDefaultTimeout(6000)
    await p.route(/iconeReglage/, r => r.fulfill({ contentType: 'image/svg+xml', body: IMAGE }))
    await p.goto('http://127.0.0.1:8082/?type=ecran&themes=1&couleur=foret&affichage=' + affichage); await p.waitForSelector('.evs-themes button')
    const m = await p.$$eval('.evs-themes button', x => x.map(e => {
      const t = e.getBoundingClientRect(), c = e.querySelector('.evs-coin').getBoundingClientRect(), i = e.querySelector('img, svg, i').getBoundingClientRect(), rayon = i.width / 2
      // Distance du coin bas droit du texte au centre du disque : le numéro ne touche pas l'image
      const loin = Math.hypot(i.left + rayon - c.right, i.top + i.height / 2 - (c.bottom - 2)) > rayon
      return { texte: e.innerText.trim(), nom: e.title, aria: e.getAttribute('aria-label'), coin: c.left - t.left < 14 && c.top - t.top < 12, loin: loin, haut: Math.round(t.height), centre: Math.abs(i.left + rayon - t.left - t.width / 2) < 1.5 }
    }))
    const cas = largeur + '/' + affichage + ' '
    verifier(cas + 'repères', ['Off', '1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12'], m.map(x => x.texte))
    verifier(cas + 'nom complet en info-bulle et pour les lecteurs d\'écran', ['Off', 'Thème 1', 'Thème 7', 'Thème 7'], [m[0].nom, m[1].nom, m[7].nom, m[7].aria])
    verifier(cas + 'en haut à gauche, sans toucher l\'image centrée', [], m.filter(x => !x.coin || !x.loin || !x.centre).map(x => x.texte))
    verifier(cas + 'cases basses', [68], [...new Set(m.map(x => x.haut))])
    verifier(cas + 'quatre colonnes', [4, 4, 4, 1], await p.$$eval('.evs-themes button', x => Object.values(x.reduce((r, e) => { const y = Math.round(e.getBoundingClientRect().top); r[y] = (r[y] || 0) + 1; return r }, {}))))
    verifier(cas + 'rien ne dépasse', true, await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth))
    if (process.env.VUE) await p.screenshot({ path: process.env.VUE + largeur + affichage + '.png', fullPage: true })
    await p.close()
  }
  // Un thème sans numéro : tous les noms restent affichés
  const p = await b.newPage({ deviceScaleFactor: 2 }); await p.goto('http://127.0.0.1:8082/?type=ecran&themes=noms'); await p.waitForSelector('.evs-themes button')
  verifier('Nom sans numéro : noms sous les images', ['Off', 'Thème 1', 'Thème 2', 'Horloge'], (await p.$$eval('.evs-themes button', x => x.map(e => e.innerText.trim()))).slice(0, 4))
  // Styles de la pochette : une image dessinée par le plugin pour chacun, le nom en info-bulle, le troisième actif
  await p.route(/core\/template\/ecrans\//, r => r.fulfill({ path: require('path').join(__dirname, '../../core/template/ecrans', new URL(r.request().url()).pathname.split('/').pop()) }))
  for (const largeur of [1000, 375, 320]) {
    await p.setViewportSize({ width: largeur, height: 900 }); await p.goto('http://127.0.0.1:8082/?type=ecran&pochettes=1&couleur=foret&affichage=nuit'); await p.waitForSelector('[data-evs-styles="pochette"] img'); await p.waitForLoadState('networkidle')
    verifier(largeur + ' styles de la pochette', [['Thème 1', 'pochette-01.webp', 240, false], ['Thème 2', 'pochette-02.webp', 240, false], ['Thème 3', 'pochette-03.webp', 240, true]], await p.$$eval('[data-evs-styles="pochette"] button', x => x.map(e => [e.title || e.innerText.trim(), e.querySelector('img').src.split('/').pop().split('?')[0], e.querySelector('img').naturalWidth, e.getAttribute('aria-pressed') === 'true'])))
    verifier(largeur + ' styles de la pochette : rien ne dépasse', true, await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth))
    if (process.env.VUE) await p.screenshot({ path: process.env.VUE + 'pochette' + largeur + '.png' })
  }
  await b.close(); console.log(ok + ' réussis, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})().catch(e => { console.log('ARRÊT : ' + e.message.split('\n').slice(0, 4).join(' | ')); process.exit(1) })
