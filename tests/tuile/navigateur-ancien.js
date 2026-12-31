// Test : ordinateur au navigateur sans container queries (Firefox 109 et avant) : la tuile complète a exactement la même mise en page qu'avec un navigateur récent,
// à toutes les largeurs, aussi après un changement de largeur et avec deux tuiles ; un téléphone ancien garde la tuile compacte.
// Usage : (serveur) php -S 127.0.0.1:8081 -t tests/tuile tests/tuile/serveur.php ; NODE_PATH=$(npm root -g) node tests/tuile/navigateur-ancien.js
const { chromium } = require('playwright')
const B = 'http://127.0.0.1:8081/serveur.php?afficheur=fixe&etat=pause&', TPL = 'laiton atelier aurore cadran champagne epure lampe monolithe regie saphir studio nuit'.split(' ')
let ok = 0, ko = 0
const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log('ÉCHEC : ' + nom + '\n  voulu  : ' + JSON.stringify(voulu) + '\n  obtenu : ' + JSON.stringify(obtenu)) } }
/** Place, taille et style de chaque élément de la première tuile */
const relever = () => { const o = document.querySelector('.evs-tuile').getBoundingClientRect(); return [...document.querySelectorAll('.evs-tuile')][0].querySelectorAll('*:not(script):not(style)').length && [...document.querySelector('.evs-tuile').querySelectorAll('*:not(script):not(style)')].map(e => { const q = e.getBoundingClientRect(), s = getComputedStyle(e); return e.tagName + '.' + String(e.getAttribute('class')) + ' ' + [q.x - o.x, q.y - o.y, q.width, q.height].map(v => Math.round(v * 2) / 2) + ' ' + [s.display, s.fontSize, s.color, s.gridTemplateAreas, s.padding] }) }
const FIGER = '*,*::before,*::after{animation:none!important;transition:none!important}'
;(async () => {
  const nav = await chromium.launch(), erreurs = []
  const page = async (url, l) => { const p = await nav.newPage({ viewport: { width: l, height: 900 } }); p.setDefaultTimeout(5000); p.on('pageerror', e => erreurs.push(e.message)); await p.goto(B + url); await p.addStyleTag({ content: FIGER }); await p.waitForTimeout(350); return p }
  const ecart = (a, b) => { const i = a.findIndex((x, k) => x !== b[k]); return i < 0 && a.length === b.length ? 'pareil' : [a[i], b[i]] }
  const cas = []
  for (const t of TPL) for (const w of [600, 700, 750, 1000]) cas.push([t, w, ''])
  for (const w of [640, 730, 820, 950, 1150]) cas.push(['saphir', w, '&charge=1&indic=dsp,eq&reveil=07:00&streaming=Qobuz&par=2'])
  for (let i = 0; i < cas.length; i += 4) await Promise.all(cas.slice(i, i + 4).map(async ([t, w, q]) => {
    const u = 't=' + t + '&w=' + w + q, [a, b] = await Promise.all([page(u, w + 40), page(u + '&ancien=1', w + 40)])
    verifier(t + ' ' + w + q, 'pareil', ecart(await a.evaluate(relever), await b.evaluate(relever)))
    if (t === 'saphir' && !q) {
      // Aucune règle laissée au navigateur, puis largeur changée sans recharger
      verifier('règles toutes calculées', false, await b.evaluate(() => [...document.querySelectorAll('style')].some(s => /@container \w+ \(|\dcqw/.test(s.textContent))))
      for (const p of [a, b]) { await p.setViewportSize({ width: 1300, height: 900 }); await p.evaluate(() => { document.querySelector('.evs-tuile').style.width = '880px' }) }
      await b.waitForTimeout(500); verifier('largeur changée, depuis ' + w, 'pareil', ecart(await a.evaluate(relever), await b.evaluate(relever)))
    }
    await a.close(); await b.close()
  }))
  // Deux tuiles de largeurs différentes : la première garde sa mise en page
  const [seule, deux] = await Promise.all([page('t=saphir&w=640&ancien=1', 1300), page('t=saphir&w=640&ancien=1', 1300)])
  await deux.evaluate(async u => {
    const h = new DOMParser().parseFromString((await (await fetch(u)).text()).replace(/uid1/g, 'uid2'), 'text/html').querySelector('.evs-tuile'), z = document.createElement('div'); document.body.appendChild(z)
    z.appendChild(document.createRange().createContextualFragment(h.outerHTML))
  }, B + 't=saphir&w=1150&ancien=1'); await deux.waitForTimeout(400)
  verifier('deux tuiles', ['pareil', 2], [ecart(await seule.evaluate(relever), await deux.evaluate(relever)), await deux.evaluate(() => new Set([...document.querySelectorAll('.evs-carte')].map(c => c.clientWidth)).size)])
  const tel = await page('t=saphir&w=375&mobile=1&ancien=1', 391); verifier('téléphone ancien : tuile compacte', true, await tel.evaluate(() => document.querySelector('.evs-carte').classList.contains('evs-compact')))
  verifier('aucune erreur dans la page', [], erreurs)
  await nav.close(); console.log(ok + ' réussis, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})()
