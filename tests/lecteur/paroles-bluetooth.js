// Test : fenêtre « Paroles » pour un titre envoyé par un téléphone en Bluetooth : texte seul si la version n'est pas reconnue, défilement quand la durée arrive, mode karaoké
// sans « À suivre », ni mode de lecture, ni déplacement. Paroles inventées, réponse de Jeedom interceptée.
// Prérequis : simulateur 9529 et banc 8082 (biblio.php) ; usage : NODE_PATH=$(npm root -g) node tests/lecteur/paroles-bluetooth.js [dossier des captures]
const { chromium } = require('playwright')
;(async () => {
  let ok = 0, ko = 0
  const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log(`ÉCHEC : ${nom}\n  voulu  : ${JSON.stringify(voulu)}\n  obtenu : ${JSON.stringify(obtenu)}`) } }
  const nav = await chromium.launch(), banc = 'http://127.0.0.1:8082/'
  await (await nav.newPage()).goto(banc) // première visite : le banc recopie les fichiers du plugin
  const texte = Array.from({ length: 40 }, (_, i) => [-1, i % 5 === 4 ? '' : 'Ligne inventée ' + (i + 1)]), temps = texte.map((l, i) => [i * 2000, l[1]])
  const NOTE = 'Les paroles ne défilent pas toutes seules : LRCLIB ne les a pas synchronisées pour la version jouée par le téléphone.'
  for (const [nom, l, karaoke] of [['ordinateur', 560, false], ['ordinateur', 560, true], ['iPhone', 375, false], ['iPhone', 375, true]]) {
    const titre = nom + (karaoke ? ', karaoké' : ''), p = await nav.newPage({ viewport: { width: l, height: 760 }, deviceScaleFactor: 2 })
    const erreurs = [], commandes = []; p.on('pageerror', e => erreurs.push(e.message))
    let demandes = 0
    await p.exposeFunction('noterCommande', id => commandes.push(id))
    await p.addInitScript(() => { window.jeedom = { cmd: { execute: q => window.noterCommande(q.id) } } })
    await p.route('**/eversolo.ajax.php', r => {
      if (!(r.request().postData() || '').includes('parolesLrclib')) return r.continue()
      demandes++
      const synchro = demandes > 1
      r.fulfill({ json: { state: 'ok', result: { etat: 'trouve', lignes: synchro ? temps : texte, synchro, mode: synchro ? 'ligne' : 'texte', detail: '', note: synchro ? '' : NOTE, attend: !synchro } } })
    })
    await p.goto(banc + '?type=paroles&bt=0' + (karaoke ? '&karaoke=db' : ''))
    await p.waitForSelector('[data-evs-par-lrclib-lignes] p')
    const lire = () => p.evaluate(() => {
      const z = document.querySelector('[data-evs-par-lrclib-lignes]'), notes = document.querySelector('[data-evs-notes]')
      return { lignes: z.children.length, synchro: z.querySelectorAll('[data-evs-t]').length, active: z.querySelectorAll('.evs-par-active').length, defile: z.scrollHeight > z.clientHeight, origine: document.querySelector('[data-evs-origine]').textContent, note: notes.textContent, deborde: document.documentElement.scrollWidth > innerWidth }
    })
    const avant = await lire()
    verifier(titre + ' : texte seul', [40, 0, 0, true, 'LRCLIB', false], [avant.lignes, avant.synchro, avant.active, avant.defile, avant.origine, avant.deborde])
    verifier(titre + ' : explication, sans parler du lecteur', [true, false], [avant.note.includes(NOTE), avant.note.includes('sur le lecteur')])
    if (process.argv[2]) await p.screenshot({ path: `${process.argv[2]}/paroles-bt-${l}${karaoke ? '-karaoke' : ''}-texte.png` })
    if (karaoke) {
      verifier(titre + ' : boutons', ['precedent', 'lecture', 'suivant', 'volume_baisser', 'volume_monter', 'playlist'], await p.$$eval('[data-evs-kar]', x => x.map(b => b.getAttribute('data-evs-kar'))))
    }
    // La durée arrive (Deezer) : paroles relues, une seule fois, et elles défilent
    await p.evaluate(() => { window.eversoloTuiles.parCmd[26].forEach(f => f('215')) })
    await p.waitForSelector('.evs-par-active')
    const apres = await lire()
    verifier(titre + ' : synchronisées quand la durée arrive', [40, 40, 1, false], [apres.lignes, apres.synchro, apres.active, apres.note.includes(NOTE)])
    if (karaoke) {
      await p.click('.evs-kar-barre')
      verifier(titre + ' : la barre ne se déplace pas', ['3:35', [], 'En Bluetooth, le déplacement dans le morceau se fait sur le téléphone'], [await p.textContent('[data-evs-kar-duree]'), commandes, await p.getAttribute('.evs-kar-barre', 'title')])
    }
    if (process.argv[2]) await p.screenshot({ path: `${process.argv[2]}/paroles-bt-${l}${karaoke ? '-karaoke' : ''}-synchro.png` })
    await p.evaluate(() => { window.eversoloTuiles.parCmd[26].forEach(f => f('216')) }); await p.waitForTimeout(150)
    verifier(titre + ' : pas d\'autre demande, aucune erreur', [2, []], [demandes, erreurs]); await p.close()
  }
  const non = await nav.newPage(); await non.goto(banc + '?type=paroles&bt=0&lrclib=non')
  verifier('Option LRCLIB sur Non', true, (await non.textContent('body')).includes('Aucun titre en cours.'))
  await nav.close(); console.log(`${ok} réussis, ${ko} échec(s)`); process.exit(ko ? 1 : 0)
})()
