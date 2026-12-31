// Test : pochette toujours entière : une tuile plus basse que la pochette réduit sa hauteur au lieu de couper le haut, le bas et le logo du récepteur ;
// 12 affichages, tuile à sa hauteur naturelle, basse, très basse, haute, puis de nouveau naturelle ; barre du bas cachée puis revenue ; plein écran.
// Usage : (serveur) php -S 127.0.0.1:8081 -t tests/tuile tests/tuile/serveur.php ; NODE_PATH=$(npm root -g) node tests/tuile/pochette-basse.js
const { chromium } = require('playwright')
const ids = ['saphir', 'champagne', 'atelier', 'lampe', 'cadran', 'epure', 'regie', 'aurore', 'laiton', 'monolithe', 'studio', 'nuit']
let ok = 0, ko = 0
const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log('ÉCHEC : ' + nom + '\n  voulu  : ' + JSON.stringify(voulu) + '\n  obtenu : ' + JSON.stringify(obtenu)) } }
/** Pose la hauteur de la tuile (0 : naturelle), laisse passer deux images, puis lit la place de la pochette et du logo */
const mesurer = (p, h) => p.evaluate(async h => {
  document.querySelector('.evs-carte').parentElement.style.height = h ? h + 'px' : ''
  await new Promise(f => requestAnimationFrame(() => requestAnimationFrame(() => requestAnimationFrame(f))))
  const c = document.querySelector('.evs-corps'), a = c.getBoundingClientRect(), q = document.querySelector('.evs-pochette'), b = q.getBoundingClientRect(), g = document.querySelector('.evs-poch-badge').getBoundingClientRect()
  return { entiere: b.top >= a.top - 1 && b.bottom <= a.bottom + 1, logo: g.height === 30 && g.top >= a.top && g.bottom <= a.bottom, basse: q.classList.contains('evs-poch-basse'), haut: Math.round(b.height), large: Math.round(b.width), corps: c.clientHeight, defile: c.scrollHeight - c.clientHeight > 1 }
}, h)
;(async () => {
  const nav = await chromium.launch(), erreurs = []
  await Promise.all([1020, 780, 620].map(async w => {
    const p = await nav.newPage({ viewport: { width: w + 32, height: 900 } }); p.setDefaultTimeout(6000); p.on('pageerror', e => erreurs.push(e.message))
    for (const id of ids) {
      await p.goto('http://127.0.0.1:8081/serveur.php?t=' + id + '&v=sombre&w=' + w + '&theme=dark&charge=1&par=2&listes=1&favori=1&playlist=1&cat=plusieurs&rec=titre&compact=jamais'); await p.waitForSelector('.evs-pochette')
      const nom = id + ' ' + w, n = await mesurer(p, 0), basse = await mesurer(p, 398), tresBasse = await mesurer(p, 330), haute = await mesurer(p, 700), retour = await mesurer(p, 0)
      verifier(nom + ' : entière, avec son logo, à toutes les hauteurs', Array(5).fill([true, true]), [n, basse, tresBasse, haute, retour].map(m => [m.entiere, m.logo]))
      verifier(nom + ' : hauteur naturelle inchangée avant et après', [false, n.haut, n.corps], [retour.basse, retour.haut, retour.corps])
      if (w > 760) verifier(nom + ' : carrée quand la place suffit', [n.large, haute.large], [n.haut, haute.haut])
      if (w === 1020) verifier(nom + ' : tuile basse, toute la hauteur est prise, sans défilement', [true, basse.corps, false], [basse.basse, basse.haut, basse.defile])
    }
    // La place change sans que la tuile change de taille : barre du bas cachée, puis revenue
    if (w === 1020) {
      await mesurer(p, 380); await p.evaluate(() => { document.querySelector('.evs-etats').style.display = 'none' }); const sans = await mesurer(p, 380)
      await p.evaluate(() => { document.querySelector('.evs-etats').style.display = '' }); const avec = await mesurer(p, 380)
      verifier('barre du bas cachée puis revenue : la pochette suit', [true, true, true], [sans.entiere && avec.entiere, sans.haut > avec.haut, avec.basse])
    }
    await p.close()
  }))
  // Récepteur en attente : son dessin reste entier (nom compris) dans une zone large ou haute
  const p = await nav.newPage({ viewport: { width: 1052, height: 700 } }); p.on('pageerror', e => erreurs.push(e.message))
  await p.goto('http://127.0.0.1:8081/serveur.php?t=regie&v=sombre&w=1020&theme=dark&charge=1&listes=1&rec=attente&compact=jamais'); await p.waitForSelector('.evs-poch-recepteur text')
  for (const h of [0, 398, 330]) { await mesurer(p, h); verifier('AirPlay en attente, hauteur ' + h + ' : nom visible', true, await p.evaluate(() => { const t = document.querySelector('.evs-poch-recepteur text').getBoundingClientRect(), a = document.querySelector('.evs-corps').getBoundingClientRect(); return t.height > 5 && t.top > a.top && t.bottom < a.bottom })) }
  verifier('aucune erreur de page', [], erreurs)
  await nav.close(); console.log(ok + ' réussis, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})()
