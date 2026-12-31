// Vérifie que rien ne dépasse de la tuile ni de l'écran, pour les 10 templates, aux largeurs 1000/500/390/320 px, en sombre et clair, avec des noms longs ;
// Tuile complète puis tuile compacte (automatique sous 340 px de carte) aux largeurs 354/330/320 px.
// Avec tous les boutons (playlists, paroles, Apps, Connect, Cloud), et une lecture AirPlay en attente en clair.
// Usage : (serveur) php -S 127.0.0.1:8081 -t tests/tuile tests/tuile/serveur.php ; NODE_PATH=$(npm root -g) node tests/tuile/debordement.js
const { chromium } = require('playwright')
const ids = ['saphir', 'champagne', 'atelier', 'lampe', 'cadran', 'epure', 'regie', 'aurore', 'laiton', 'monolithe', 'studio', 'nuit']
;(async () => {
  const b = await chromium.launch(); let pb = 0
  const cas = [[1000, 'jamais'], [500, 'jamais'], [390, 'jamais'], [320, 'jamais'], [354, 'toujours'], [330, 'toujours'], [320, 'toujours']]
  // Les largeurs sont essayées ensemble, chacune dans sa page
  await Promise.all(cas.map(async ([w, cp]) => {
    const p = await b.newPage({ viewport: { width: cp === 'toujours' ? w : w + 32, height: 900 } })
    const erreurs = []; p.on('pageerror', e => erreurs.push(e.message))
    for (const id of ids) for (const v of ['sombre', 'clair']) {
      await p.goto(`http://127.0.0.1:8081/serveur.php?t=${id}&v=${v}&w=${cp === 'toujours' ? w - 24 : w}&theme=${v === 'clair' ? 'light' : 'dark'}&charge=1&par=2&listes=1&favori=1&playlist=1&cat=plusieurs${v === 'clair' ? '&rec=attente' : ''}&compact=${cp}`)
      await p.evaluate(() => document.fonts.ready.then(() => 1)); await p.waitForTimeout(250)
      const r = await p.evaluate(() => {
        const c = document.querySelector('.evs-carte').getBoundingClientRect(); const out = []
        document.querySelectorAll('.evs-carte *').forEach(e => {
          if (e.closest('[hidden]') || e.closest('svg') && e.tagName !== 'svg') return
          const r = e.getBoundingClientRect(); if (!r.width || !r.height) return
          const st = getComputedStyle(e); if (st.position === 'absolute' && r.width <= 1) return
          if (r.right > c.right + 1 || r.left < c.left - 1 || r.right > innerWidth + 1) out.push((e.className && e.className.baseVal === undefined ? e.className : e.tagName) + ' ' + Math.round(r.left) + '-' + Math.round(r.right) + ' / carte ' + Math.round(c.left) + '-' + Math.round(c.right))
        })
        // Bouton Paroles : ni sur le titre, ni sur l'artiste, ni plus à droite que le temps total
        const par = document.querySelector('.evs-paroles').getBoundingClientRect(), fin = document.querySelector('[data-evs="duree"]')
        if (par.width) {
          if (getComputedStyle(fin).visibility !== 'hidden' && par.right > fin.getBoundingClientRect().right + 1) out.push('Paroles plus loin que le temps total')
          document.querySelectorAll('[data-evs="titre"], [data-evs="artiste_album"]').forEach(e => { const t = e.getBoundingClientRect(); if (par.left < t.right && par.right > t.left && par.top < t.bottom - 1 && par.bottom > t.top + 1) out.push('Paroles sur ' + e.getAttribute('data-evs')) })
        }
        // Ordre des boutons, et une ligne par rangée sur une tuile large
        const ordre = ['playlists', 'favoris', 'bibliotheque', 'file', 'albums', 'services', 'radios', 'podcasts', 'connect', 'applis', 'cloud']
        const vus = [...document.querySelectorAll('.evs-rangee .evs-puce')].filter(e => e.getBoundingClientRect().width)
        const liste = vus.map(e => e.getAttribute('data-evs-liste'))
        if (liste.join() !== ordre.filter(x => liste.includes(x)).join()) out.push('ordre des boutons : ' + liste.join())
        if (innerWidth >= 1000 && new Set(vus.map(e => Math.round(e.getBoundingClientRect().top))).size > 2) out.push('boutons sur plus de deux lignes')
        return out.slice(0, 4)
      })
      if (cp === 'toujours' && !(await p.$('.evs-carte.evs-compact'))) { pb++; console.log(w, id, v, 'pas en compact') }
      if (r.length) { pb++; console.log(w, cp, id, v, r.join(' | ')) }
    }
    if (erreurs.length) { pb++; console.log(w, 'erreurs JS', erreurs[0]) }
    await p.close()
  }))
  await b.close(); console.log(pb ? pb + ' problème(s)' : 'Aucun dépassement'); process.exit(pb ? 1 : 0)
})()
