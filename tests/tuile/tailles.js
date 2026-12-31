// Test : la tuile s'adapte à la largeur ET à la hauteur choisies sur le dashboard : lecture, précédent, suivant, volume, sourdine et titre toujours là, entiers et sans
// superposition ; rien ne défile ni ne dépasse ; ce qui compte le moins s'efface d'abord ; tout revient quand la tuile est agrandie.
// Usage : (serveur) PHP_CLI_SERVER_WORKERS=6 php -S 127.0.0.1:8081 -t tests/tuile tests/tuile/serveur.php ; NODE_PATH=$(npm root -g) node tests/tuile/tailles.js [affichages séparés par des virgules]
const { chromium } = require('playwright')
const ids = (process.argv[2] || 'saphir,champagne,atelier,lampe,cadran,epure,regie,aurore,laiton,monolithe,studio,nuit').split(',')
const LARGEURS = [200, 230, 262, 290, 330, 345, 400, 453, 520, 595, 605, 700, 765, 900, 1100], HAUTEURS = [130, 150, 185, 220, 260, 310, 380, 460, 640]
let ok = 0, ko = 0
const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; if (ko < 40) console.log('ÉCHEC : ' + nom + '\n  voulu  : ' + JSON.stringify(voulu) + '\n  obtenu : ' + JSON.stringify(obtenu)) } }
/** Dans la page : pose la taille, attend le calcul, rend les défauts trouvés et les classes de la carte */
const mesurer = async ([w, h]) => {
  const r = document.querySelector('.evs-carte').parentElement, c = document.querySelector('.evs-carte'), image = () => new Promise(f => requestAnimationFrame(f))
  r.style.width = w + 'px'; r.style.height = h ? h + 'px' : 'auto'
  for (let i = 0; i < 4; i++) await image()
  if (c.classList.contains('evs-compact') !== w < 340) { await new Promise(f => setTimeout(f, 260)); for (let i = 0; i < 4; i++) await image() }
  const defauts = [], q = s => c.querySelector(s), a = (s) => '[data-evs-action="' + s + '"]', t = c.getBoundingClientRect()
  const vu = e => { if (!e || !e.getClientRects().length) return null; const b = e.getBoundingClientRect(); return b.width && b.height ? b : null }
  const dedans = b => b.left >= t.left - 1 && b.right <= t.right + 1 && b.top >= t.top - 1 && b.bottom <= t.bottom + 1
  const cles = { precedent: a('precedent'), lecture: a('lecture'), suivant: a('suivant'), titre: '[data-evs="titre"]' }
  for (const n in cles) { const b = vu(q(cles[n])); if (!b) defauts.push(n + ' absent'); else if (!dedans(b)) defauts.push(n + ' coupé') }
  if (vu(q('[data-evs="titre"]')) && vu(q('[data-evs="titre"]')).width < 50) defauts.push('titre illisible')
  const molette = vu(q(a('volume'))), plus = vu(q(a('plus'))), muet = vu(q(a('muet')))
  if (!molette && !plus) defauts.push('volume absent')
  if (!muet && !molette) defauts.push('sourdine absente')
  // Éléments visibles : entiers dans la tuile, et sans superposition
  const el = ['.evs-pochette', '.evs-titre', '.evs-artiste', '.evs-carac-ligne', '.evs-progression', '.evs-transport', a('volume'), a('plus'), a('moins'), a('muet'), '.evs-puce-mode', '.evs-fondu', '.evs-puces', '.evs-etats', '.evs-paroles', '.evs-alim', a('plein'), '.evs-reglages', '.evs-nom', '[data-evs-cp="volume"]', '.evs-cp-es']
    .map(s => [s, vu(q(s))]).filter(x => x[1])
  el.forEach(([s, b]) => { if (!dedans(b)) defauts.push(s + ' dépasse') })
  for (let i = 0; i < el.length; i++) for (let j = i + 1; j < el.length; j++) {
    const [x, y] = [el[i][1], el[j][1]]; if (el[i][0] === '.evs-carac-ligne' && el[j][0] === '.evs-paroles') continue
    if (Math.min(x.right, y.right) - Math.max(x.left, y.left) > 1.5 && Math.min(x.bottom, y.bottom) - Math.max(x.top, y.top) > 1.5) defauts.push(el[i][0] + ' sur ' + el[j][0])
  }
  const corps = q('.evs-corps')
  if (corps.clientHeight && corps.scrollHeight > corps.clientHeight + 1) defauts.push('défile de ' + (corps.scrollHeight - corps.clientHeight))
  const classes = () => Array.from(c.classList).filter(x => /^evs-(r|cp)-/.test(x)).sort().join(' '), avant = classes()
  for (let i = 0; i < 3; i++) await image()
  if (classes() !== avant) defauts.push('instable : ' + avant + ' puis ' + classes())
  return { defauts, classes: avant }
}
;(async () => {
  const b = await chromium.launch()
  await Promise.all(ids.map(async (id, k) => {
    const p = await b.newPage({ viewport: { width: 1200, height: 800 } })
    p.on('pageerror', e => { ko++; console.log(id, 'ERREUR', e.message.slice(0, 200)) })
    for (const [variante, q] of [['complète', '&cat=plusieurs&par=2'], [k % 2 ? 'sans pochette' : 'service seul', k % 2 ? '&pochette=0' : '&muetvisible=1']]) {
      await p.goto(`http://127.0.0.1:8081/serveur.php?t=${id}&v=sombre&w=800&theme=dark&charge=1&listes=1&favori=1&playlist=1&streaming=Qobuz&vol=0${q}`)
      await p.evaluate(() => document.fonts.ready.then(() => {})); await p.waitForTimeout(100)
      for (const w of variante === 'complète' ? LARGEURS : [230, 290, 453, 700, 1100]) for (const h of variante === 'complète' ? HAUTEURS : [150, 220, 310, 460]) {
        const r = await p.evaluate(mesurer, [w, h]); verifier(`${id} ${variante} ${w} x ${h} (${r.classes})`, [], r.defauts)
      }
      const r = await p.evaluate(mesurer, [900, 0]); verifier(id + ' ' + variante + ' : hauteur naturelle, tout est revenu', [[], ''], [r.defauts, r.classes])
    }
    // Bouton « Couper le son » de la tuile étroite : actif, annoncé, et il envoie la commande ; tuile large : de nouveau caché quand le bouton rotatif coupe le son
    await p.goto(`http://127.0.0.1:8081/serveur.php?t=${id}&v=sombre&w=800&theme=dark&charge=1&streaming=Qobuz`); await p.evaluate(mesurer, [290, 0])
    const sourdine = () => p.evaluate(() => { const m = document.querySelector('[data-evs-action="muet"]'); return [m.disabled, m.getAttribute('aria-hidden'), m.getClientRects().length > 0] })
    verifier(id + ' : sourdine de la tuile étroite', [false, null, true], await sourdine())
    await p.evaluate(() => { window.__exec = [] }); await p.click('[data-evs-action="muet"]'); verifier(id + ' : son coupé d\'un clic', [1, 'Remettre le son'], await p.evaluate(() => [window.__exec.length, document.querySelector('[data-evs-action="muet"]').title]))
    await p.evaluate(mesurer, [900, 0]); verifier(id + ' : sourdine de la tuile large', [true, 'true', false], await sourdine())
    // Lecteur éteint : le message tient dans la tuile
    await p.goto(`http://127.0.0.1:8081/serveur.php?t=${id}&v=sombre&w=800&theme=dark&eteint=1`)
    verifier(id + ' : éteint, tuile étroite et basse', [true, true], await p.evaluate(async () => {
      const r = document.querySelector('.evs-carte').parentElement; r.style.width = '260px'; r.style.height = '150px'; await new Promise(f => setTimeout(f, 400))
      const t = r.getBoundingClientRect(), o = document.querySelector('.evs-cp-off').getBoundingClientRect(), a = document.querySelector('.evs-alim').getBoundingClientRect(); return [o.height > 0 && o.bottom <= t.bottom, a.width > 0 && a.top >= t.top] }))
    await p.close()
  }))
  console.log(ok + ' réussis, ' + ko + ' échec(s)'); await b.close(); process.exit(ko ? 1 : 0)
})()
