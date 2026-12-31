// Recopie en plein écran depuis une tuile déjà en plein écran : NODE_PATH=$(npm root -g) node tests/recopie/plein-ecran.js
// Prérequis : banc d'essai sur 127.0.0.1:8084 (tests/recopie/serveur.php), sans lecteur. La fenêtre est mise dans un cadre qui retient ses éléments fixes, comme dans Safari.
const { chromium } = require('playwright')
let echecs = 0
const verifier = (nom, ok, detail) => { if (ok) console.log('OK    ' + nom); else { echecs++; console.log('ECHEC ' + nom + ' : ' + JSON.stringify(detail)) } }
// Cadre de l'image, éléments visibles aux quatre coins et au centre, plein écran du navigateur
const etat = (p) => p.evaluate(() => {
  const e = document.querySelector('.evs-rc-ecran'), r = e.getBoundingClientRect(), l = innerWidth, h = innerHeight, f = document.fullscreenElement
  return { r: [r.left, r.top, r.width, r.height].map(Math.round), page: [l, h], devant: [[4, 4], [l - 4, 4], [4, h - 4], [l - 4, h - 4], [l / 2, h / 2]].every(([x, y]) => e.contains(document.elementFromPoint(x, y))),
    natif: f === e ? 'image' : (f ? 'page' : 'non'), cadres: document.querySelectorAll('.evs-rc-cadre').length, appels: window.appels }
})
const couvre = (x) => x.devant && x.r[0] === 0 && x.r[1] === 0 && x.r[2] === x.page[0] && x.r[3] === x.page[1]
;(async () => {
  const nav = await chromium.launch()
  for (const cas of ['tuile', 'seule', 'refus']) {
    const page = await nav.newPage({ viewport: { width: 1200, height: 750 } })
    const erreurs = []; page.on('pageerror', (e) => erreurs.push(e.message))
    await page.goto('http://127.0.0.1:8084/?w=600')
    await page.evaluate((refus) => {
      const m = document.getElementById('m'), boite = document.createElement('div'), dedans = document.createElement('div')
      boite.style.cssText = 'position:fixed;left:280px;top:80px;width:640px;overflow:hidden;transform:translateY(5px);transition:transform .3s;z-index:1110;background:#fff'
      dedans.style.cssText = 'contain:layout paint;overflow:auto;max-height:600px;container-type:inline-size'
      boite.innerHTML = '<div style="height:30px;position:relative;z-index:2">Recopie</div>'
      document.body.appendChild(boite); boite.appendChild(dedans); dedans.appendChild(m)
      window.appels = 0
      const vrai = Element.prototype.requestFullscreen
      Element.prototype.requestFullscreen = function () { if (this.matches('.evs-rc-ecran')) { window.appels++; if (refus) return Promise.reject(new Error('refus')) } return vrai.apply(this, arguments) }
      const b = document.createElement('button'); b.id = 'tuile'; b.textContent = 'tuile'; b.onclick = () => document.documentElement.requestFullscreen(); document.body.appendChild(b)
    }, cas === 'refus')
    if (cas === 'tuile') { await page.click('#tuile'); await page.waitForFunction(() => document.fullscreenElement) }
    const avant = await etat(page)
    await page.click('[data-evs-rc="plein"]'); await page.waitForTimeout(400)
    const plein = await etat(page)
    verifier(cas + ' : l\'image couvre tout l\'écran', couvre(plein), plein)
    verifier(cas + ' : plein écran du navigateur', plein.natif === { tuile: 'page', seule: 'image', refus: 'non' }[cas] && plein.appels === (cas === 'tuile' ? 0 : 1), plein)
    await page.click('[data-evs-rc="sortir-plein"]'); await page.waitForTimeout(600)
    const apres = await etat(page)
    verifier(cas + ' : sortie, tout reprend sa place', apres.cadres === 0 && apres.r.join() === avant.r.join() && apres.natif === avant.natif, [avant, apres])
    if (cas === 'seule') {
      // Sortie par le navigateur (Échap, geste)
      await page.click('[data-evs-rc="plein"]'); await page.waitForTimeout(400)
      await page.evaluate(() => document.exitFullscreen()); await page.waitForTimeout(400)
      const seul = await etat(page)
      verifier('sortie par le navigateur', seul.cadres === 0 && seul.r.join() === avant.r.join(), seul)
    }
    verifier(cas + ' : aucune erreur', !erreurs.length, erreurs)
    await page.close()
  }
  await nav.close()
  console.log(echecs ? echecs + ' échec(s)' : 'Tous les contrôles passés'); process.exit(echecs ? 1 : 0)
})()
