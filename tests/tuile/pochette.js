// Option « Afficher la pochette » selon le format de la tuile et l'appareil : tuile obtenue (normale, compacte, mini), taille de la pochette (0 : absente) et commandes à gauche.
// Appareils : ordinateur, mobile récent (390 px), mobile récent étroit (366 px), faible résolution (340 px) et ancien (414 px, navigateur sans container queries).
// Usage : (serveur) php -S 127.0.0.1:8081 -t tests/tuile tests/tuile/serveur.php ; NODE_PATH=$(npm root -g) node tests/tuile/pochette.js [dossier des captures]
const { chromium } = require('playwright')
const dossier = process.argv[2] || ''
const appareils = { ordinateur: [1000, 960, ''], mobile: [390, 374, '&mobile=1'], petit: [366, 350, '&mobile=1'], faible: [340, 324, '&mobile=1'], ancien: [414, 398, '&mobile=1&ancien=1'] }
// format => choix => appareil => [tuile attendue, largeur de pochette attendue]
const N = ['normale', 'grande'], M = ['normale', 96], P = ['normale', 64], C = ['compacte', 48], n0 = ['normale', 0], c0 = ['compacte', 0], m0 = ['mini', 0], m1 = ['mini', 48]
const attendus = {
  complete: { 1: { ordinateur: N, mobile: M, petit: P, faible: C, ancien: C }, 0: { ordinateur: n0, mobile: n0, petit: n0, faible: c0, ancien: c0 } },
  mini: { 2: { ordinateur: m1, mobile: m1, petit: m1, faible: m1, ancien: m1 }, 0: { ordinateur: m0, mobile: m0, petit: m0, faible: m0, ancien: m0 } },
  mini_mobile: { 1: { ordinateur: N, mobile: m0, petit: m0, faible: m0, ancien: m0 }, 2: { ordinateur: N, mobile: m1, petit: m1, faible: m1, ancien: m1 }, 0: { ordinateur: n0, mobile: m0, petit: m0, faible: m0, ancien: m0 } },
  mini_faible: { 1: { ordinateur: N, mobile: M, petit: P, faible: m0, ancien: m0 }, 2: { ordinateur: N, mobile: M, petit: P, faible: m1, ancien: m1 }, 0: { ordinateur: n0, mobile: n0, petit: n0, faible: m0, ancien: m0 } }
}
;(async () => {
  const b = await chromium.launch(); let pb = 0, nb = 0
  const essais = []
  for (const f in attendus) for (const c in attendus[f]) for (const a in attendus[f][c]) for (const t of ['nuit', 'saphir']) essais.push([f, c, a, t])
  const suite = async () => {
    for (let e; (e = essais.shift());) {
      const [f, c, a, t] = e, [ecran, largeur, plus] = appareils[a], [tuile, taille] = attendus[f][c][a]
      const p = await b.newPage({ viewport: { width: ecran, height: 760 }, screen: { width: ecran, height: 760 } })
      const erreurs = []; p.on('pageerror', x => erreurs.push(x.message))
      // Comme eversolo::toHtml : la mini-tuile est posée par Jeedom pour « mini » et pour « mini_mobile » sur mobile ; « mini_faible » est décidé par le script
      const mini = f === 'mini' || (f === 'mini_mobile' && a !== 'ordinateur')
      await p.goto(`http://127.0.0.1:8081/serveur.php?t=${t}&v=sombre&w=${mini && a === 'ordinateur' ? 380 : largeur}&marge=8&charge=1&listes=1&par=2&format=${f}&pochette=${c}${mini ? '&mini=1' : ''}${plus}`)
      await p.waitForTimeout(350)
      const r = await p.evaluate(() => {
        const k = document.querySelector('.evs-carte'), q = document.querySelector('.evs-pochette').getBoundingClientRect(), cc = k.getBoundingClientRect(), ti = document.querySelector('[data-evs="titre"]').getBoundingClientRect(), co = document.querySelector('.evs-transport').getBoundingClientRect()
        const vis = e => { const x = e.getBoundingClientRect(); return x.width && x.height }
        return { tuile: k.classList.contains('evs-mini') ? 'mini' : (k.classList.contains('evs-compact') ? 'compacte' : 'normale'), gauche: Math.round(co.left - cc.left), l: Math.round(q.width), h: Math.round(q.height), titre: Math.round(ti.width),
          chevauche: q.width && q.right > ti.left && q.bottom > ti.top && q.top < ti.bottom && q.left < ti.right || ti.right > co.left && ti.left < co.right && ti.bottom > co.top && ti.top < co.bottom,
          depasse: [...k.querySelectorAll('button, img, .evs-titre')].filter(x => vis(x) && !x.closest('[hidden]') && x.getBoundingClientRect().right > cc.right + 1).length }
      })
      nb++
      const ok = r.tuile === tuile && (taille === 'grande' ? r.l >= 200 : r.l === taille && r.h === taille) && (tuile !== 'mini' || a === 'ordinateur' || r.gauche <= 14) && !r.chevauche && !r.depasse && r.titre >= 110 && !erreurs.length
      if (!ok) { pb++; console.log('ECHEC', f, c, a, t, 'attendu', tuile, taille, 'obtenu', JSON.stringify(r), erreurs[0] || '') }
      if (dossier && t === 'nuit') await p.locator('.evs-carte').first().screenshot({ path: `${dossier}/po-${f}-${c}-${a}.png` })
      await p.close()
    }
  }
  await Promise.all([suite(), suite(), suite(), suite()])
  await b.close(); console.log(pb ? pb + ' problème(s) sur ' + nb : nb + ' cas vérifiés'); process.exit(pb ? 1 : 0)
})()
