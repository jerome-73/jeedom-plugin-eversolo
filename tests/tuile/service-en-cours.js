// Le bouton de la tuile et l'icône de la fenêtre Streaming suivent le service en cours (commande info « origine »).
// Usage : serveurs tests/tuile/serveur.php (8081), tests/lecteur/biblio.php (8082) et simulateur (9529), puis NODE_PATH=$(npm root -g) node tests/tuile/service-en-cours.js [dossier des captures]
const { chromium } = require('playwright')
const dossier = process.argv[2] || ''
let echecs = 0
const verifier = (nom, attendu, obtenu) => { const ok = JSON.stringify(attendu) === JSON.stringify(obtenu); if (!ok) echecs++; console.log((ok ? 'OK    ' : 'ECHEC ') + nom + (ok ? '' : ' : attendu ' + JSON.stringify(attendu) + ', obtenu ' + JSON.stringify(obtenu))) }
// Boutons Streaming et Podcasts de la tuile : texte, icône, allumé
const boutons = p => p.evaluate(() => ['services', 'podcasts'].map(n => {
  const b = document.querySelector('.evs-puce[data-evs-liste="' + n + '"]'), svg = b.querySelector('.evs-svg')
  return [b.querySelector('span:last-child').textContent.trim(), svg.hidden ? '' : svg.getAttribute('data-evs-dessin'), b.classList.contains('evs-actif')]
}))
// Icônes choisies dans la fenêtre
const choisies = p => p.evaluate(() => [...document.querySelectorAll('[data-evs-suivi]')].filter(x => x.getAttribute('aria-pressed') === 'true' && (!x.classList.contains('btn') || x.classList.contains('btn-primary'))).map(x => x.textContent.trim()))
;(async () => {
  const nav = await chromium.launch()
  const page = async (w, init) => { const c = await nav.newContext({ viewport: { width: w, height: 760 }, deviceScaleFactor: 2 }); const p = await c.newPage(); p.setDefaultTimeout(4000); p.on('pageerror', e => verifier('erreur JS', '', e.message)); if (init) await p.addInitScript(init); return p }
  await Promise.all([
    ...['studio', 'nuit', 'saphir'].map(async t => {
      const p = await page(760)
      await p.goto('http://127.0.0.1:8081/serveur.php?t=' + t + '&w=720'); await p.waitForTimeout(300)
      // La commande « origine » reçoit une valeur, comme après un relevé du démon
      const jouer = nom => p.evaluate(v => { const id = Object.keys(window.eversoloTuiles.parCmd).find(k => window.idOrigine ? k == window.idOrigine : false); window.eversoloTuiles.parCmd[id].forEach(f => f(v)) }, nom)
      await p.evaluate(() => { window.idOrigine = (document.documentElement.innerHTML.match(/"origine":\{"id":(\d+)/) || [])[1] })
      await p.evaluate(() => { const id = (document.documentElement.innerHTML.match(/"lecture_locale":\{"id":(\d+)/) || [])[1]; if (id) window.eversoloTuiles.parCmd[id].forEach(f => f(0)) })
      await jouer('Qobuz'); verifier(t + ' : Qobuz', [['Qobuz', 'evs-svc-qobuz', true], ['Podcasts', 'evs-podcast', false]], await boutons(p))
      await jouer('Apple Music'); verifier(t + ' : Qobuz vers Apple Music', [['Apple Music', 'evs-svc-applemusic', true], ['Podcasts', 'evs-podcast', false]], await boutons(p))
      if (dossier) await p.screenshot({ path: dossier + '/tuile-' + t + '-apple.png' })
      await jouer('Spreaker'); const s = await boutons(p); verifier(t + ' : vers Spreaker', [['Streaming', false], ['Spreaker', 'evs-svc-spreaker', true]], [[s[0][0], s[0][2]], s[1]])
      if (dossier) await p.screenshot({ path: dossier + '/tuile-' + t + '-spreaker.png' })
      await jouer('Podcast'); verifier(t + ' : podcast', ['Podcasts', 'evs-podcast', true], (await boutons(p))[1])
      await jouer('Qobuz'); verifier(t + ' : retour à Qobuz', [['Qobuz', 'evs-svc-qobuz', true], ['Podcasts', 'evs-podcast', false]], await boutons(p))
    }),
    ...[['nuit', 640], ['studio', 390], ['standard', 700]].map(async ([aff, w]) => {
      // Affichage standard : la fonction du widget Jeedom doit rester appelée
      const p = await page(w, aff === 'standard' ? () => { window.widget = []; window.jeedom = { cmd: { update: { 5: o => window.widget.push(o.value) } } } } : () => { window.eversoloTuiles = { parCmd: { 5: [] } } })
      await p.goto('http://127.0.0.1:8082/?type=services&origine=Qobuz&affichage=' + aff); await p.waitForSelector('[data-evs-relancer]')
      const jouer = nom => p.evaluate(v => window.jeedom ? jeedom.cmd.update[5]({ cmd_id: 5, value: v }) : eversoloTuiles.parCmd[5].forEach(f => f(v)), nom)
      verifier(aff + ' : ouverture sur Qobuz', ['Qobuz'], await choisies(p))
      verifier(aff + ' : ni Podcast ni Spreaker', 0, await p.locator('[data-evs-suivi*="podcast"], [data-evs-suivi*="spreaker"]').count())
      await jouer('Apple Music'); verifier(aff + ' : suit Apple Music', ['Apple Music'], await choisies(p))
      if (dossier) await p.screenshot({ path: dossier + '/fenetre-' + aff + '-apple.png' })
      await jouer('Spreaker'); verifier(aff + ' : Spreaker, aucune icône', [], await choisies(p))
      await jouer('Amazon Music'); verifier(aff + ' : suit Amazon Music', ['Amazon Music'], await choisies(p))
      await p.click('[data-evs-lh-liste="recents"] [data-evs-relancer][data-evs-service="Qobuz"]'); await p.waitForTimeout(400)
      verifier(aff + ' : titre Qobuz relancé dans l\'historique', ['Qobuz'], await choisies(p))
      if (aff === 'standard') verifier('standard : widget Jeedom toujours servi', ['Apple Music', 'Spreaker', 'Amazon Music'], await p.evaluate(() => window.widget))
    }),
    (async () => {
      // Fenêtre Podcasts : ouverte sur Spreaker quand il joue
      const p = await page(640)
      await p.goto('http://127.0.0.1:8082/?type=podcasts&spreaker=1&origine=Spreaker&affichage=nuit'); await p.waitForTimeout(500)
      verifier('Podcasts : onglet Spreaker choisi quand il joue', 'Spreaker', (await p.textContent('.evs-rb-on')).trim())
      await p.goto('http://127.0.0.1:8082/?type=podcasts&spreaker=1&origine=Podcast&affichage=studio'); await p.evaluate(() => localStorage.clear()); await p.reload(); await p.waitForTimeout(400)
      verifier('Podcasts : onglet Podcast sinon', 'Podcast', (await p.textContent('.evs-rb-on')).trim())
    })()
  ])
  await nav.close()
  console.log(echecs ? echecs + ' échec(s)' : 'Aucun échec')
  process.exit(echecs ? 1 : 0)
})()
