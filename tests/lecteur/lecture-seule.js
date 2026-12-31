// Test : « Accès aux réglages » sur « Lecture seule » : écran et molette visibles mais grisés (sauf la recopie), étoiles des radios et des podcasts figées, ampoule de la tuile grisée ; « Playlists et écran » : tout est actif.
// Usage (simulateur 9529, tuile 8081 et banc 8082 lancés) : NODE_PATH=$(npm root -g) node tests/lecteur/lecture-seule.js [dossier des captures]
const { chromium } = require('playwright')
const dossier = process.argv[2] || ''
let ok = 0, ko = 0
const verifier = (nom, attendu, obtenu) => { if (JSON.stringify(attendu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log('ÉCHEC ' + nom + ' : attendu ' + JSON.stringify(attendu) + ', obtenu ' + JSON.stringify(obtenu)) } }
const NOTE = /^Lecture seule : rien ne se modifie sur le lecteur/
;(async () => {
  const nav = await chromium.launch()
  await (await nav.newPage()).goto('http://127.0.0.1:8082/?type=ecran') // première visite : le banc recopie les fichiers du plugin
  /** Ouvre une fenêtre du banc avec un accès donné ; essai(page, appels) */
  const fenetre = async (nom, type, acces, largeur, options, essai) => {
    const ctx = await nav.newContext({ viewport: { width: largeur, height: 900 }, deviceScaleFactor: 2 }), p = (await ctx.route(u => u.hostname !== '127.0.0.1', r => r.abort()), await ctx.newPage()), appels = [], erreurs = []
    p.setDefaultTimeout(4000); p.on('pageerror', e => erreurs.push(e.message))
    p.on('request', r => { if (r.method() === 'POST') appels.push(new URLSearchParams(r.postData() || '').get('action')) })
    await p.goto('http://127.0.0.1:8082/?type=' + type + '&acces=' + acces + options)
    try { await essai(p, appels) } catch (e) { verifier(nom + ' : ' + e.message.split('\n')[0], 1, 0) }
    verifier(nom + ' : aucune erreur de page', [], erreurs)
    if (dossier) await p.screenshot({ path: dossier + '/' + nom.replace(/[^a-z0-9]+/gi, '-') + '.png', fullPage: true })
    await ctx.close()
  }
  const etatEcran = p => p.evaluate(() => {
    const t = [...document.querySelectorAll('.evs-entrees button, .evs-entrees-std a')], gris = b => b.hasAttribute('disabled') && !b.hasAttribute('data-evs-cmd')
    const nom = b => b.textContent.trim(), op = e => parseFloat(getComputedStyle(e).opacity)
    return { gris: t.filter(gris).map(nom), actifs: t.filter(b => !gris(b)).map(nom), curseurs: [...document.querySelectorAll('.evs-curseur input, .evs-curseur button')].map(x => x.disabled), note: (document.querySelector('.evs-note-fige') || { textContent: '' }).textContent,
      pales: t.filter(gris).every(b => op(b) < 0.8), enCours: t.filter(b => b.getAttribute('aria-pressed') === 'true').map(nom), depasse: [...document.querySelectorAll('.evs-fen *')].filter(e => e.offsetParent && e.getBoundingClientRect().right > innerWidth + 1).length }
  })
  const travaux = []
  for (const [largeur, affichage] of [[1000, 'studio'], [375, 'nuit'], [1000, 'standard']]) {
    const n = 'Écran ' + affichage + ' ' + largeur
    travaux.push(fenetre(n + ' lecture seule', 'ecran', '0', largeur, '&affichage=' + affichage, async p => {
      const e = await etatEcran(p)
      verifier(n + ' : écran et affichage grisés', ['Allumé', 'Écran éteint', 'Tout éteint', 'Pochette', 'VU-mètres', 'Spectre', 'Accueil'], e.gris.slice(0, 7))
      verifier(n + ' : « Écran de veille » s\'ouvre toujours, le reste est figé', ['Écran de veille'], e.actifs)
      verifier(n + ' : luminosités grisées, choix en cours repérable, rien ne dépasse', [6, true, true, ['Allumé', 'Pochette'], 0], [e.curseurs.length, e.curseurs.every(Boolean), e.pales, e.enCours.slice(0, 2), e.depasse])
      verifier(n + ' : note', true, NOTE.test(e.note))
    }))
    travaux.push(fenetre(n + ' playlists et écran', 'ecran', 'playlists', largeur, '&affichage=' + affichage, async p => {
      const e = await etatEcran(p)
      verifier(n + ' : rien de grisé, pas de note', [0, false, ''], [e.gris.length, e.curseurs.some(Boolean), e.note])
    }))
  }
  for (const acces of ['0', 'playlists']) {
    const fige = acces === '0', suffixe = fige ? ' lecture seule' : ' playlists et écran'
    travaux.push(fenetre('Veille' + suffixe, 'veille', acces, 800, '', async p => {
      const e = await p.evaluate(() => Object.fromEntries([...document.querySelectorAll('[data-evs-veille]')].map(b => [b.getAttribute('data-evs-veille'), b.disabled])))
      verifier('Veille' + suffixe + ' : seul « Empêcher l\'écran de veille » (option du plugin) reste actif', { empecher: false, duree: fige, mode: fige, conseils: fige, album: fige, volume: fige }, e)
    }))
    travaux.push(fenetre('Radios' + suffixe, 'radios', acces, 800, '', async (p, appels) => {
      await p.waitForSelector('[data-evs-rb-fav]'); await p.waitForTimeout(300)
      await p.route('**/eversolo.ajax.php', r => r.fulfill({ contentType: 'application/json', body: '{"state":"ok","result":true}' })); appels.length = 0
      const avant = await p.getAttribute('[data-evs-rb-fav]', 'aria-pressed'); await p.click('[data-evs-rb-fav]'); await p.waitForTimeout(250)
      verifier('Radios' + suffixe + ' : étoile', [fige ? [] : ['radiosFavori'], fige], [appels, NOTE.test(await p.textContent('.evs-rb-info'))])
      verifier('Radios' + suffixe + ' : état de l\'étoile', fige, (await p.locator('[data-evs-rb-fav]').count()) > 0 && avant === await p.getAttribute('[data-evs-rb-fav]', 'aria-pressed'))
    }))
    travaux.push(fenetre('Podcasts' + suffixe, 'podcasts', acces, 800, '', async (p, appels) => {
      await p.waitForSelector('[data-evs-pc-abo]'); await p.waitForTimeout(300)
      await p.route('**/eversolo.ajax.php', r => r.fulfill({ contentType: 'application/json', body: new URLSearchParams(r.request().postData() || '').get('action') === 'podcastsFiche' ? JSON.stringify({ state: 'ok', result: { titre: 'Essai', auteur: '', genre: '', langue: '', total: 0, abonne: false, description: '', html: '', suite: false, debutSuivant: 0 } }) : '{"state":"ok","result":true}' })); appels.length = 0
      await p.click('[data-evs-pc-abo]'); await p.waitForTimeout(250)
      verifier('Podcasts' + suffixe + ' : étoile', fige ? 0 : 1, appels.filter(a => a === 'podcastsAbonner').length)
      await p.click('[data-evs-pc-cle] .evs-rb-nm'); await p.waitForSelector('.evs-pc-abo')
      verifier('Podcasts' + suffixe + ' : bouton « S\'abonner » de la fiche', fige, await p.$eval('.evs-pc-abo', b => b.disabled))
    }))
    travaux.push((async () => {
      const p = await nav.newPage({ viewport: { width: 900, height: 700 } }); p.setDefaultTimeout(4000)
      await p.goto('http://127.0.0.1:8081/?w=700&t=nuit' + (fige ? '&ecranfige=1' : '')); await p.waitForTimeout(500)
      const e = await p.$eval('[data-evs-action="ecran"]', b => ({ gris: b.disabled, titre: b.title || (b._tippy ? String(b._tippy.props.content) : ''), bulle: getComputedStyle(b).pointerEvents }))
      verifier('Tuile' + suffixe + ' : ampoule', [fige, fige, 'auto'], [e.gris, /lecture seule/.test(e.titre), e.bulle])
      verifier('Tuile' + suffixe + ' : la fenêtre « Écran », l\'entrée et la sortie s\'ouvrent toujours', [false, false, false], await p.$$eval('[data-evs-liste="ecran"], [data-evs-liste="entrees"], [data-evs-liste="sorties"]', t => t.map(b => b.disabled)))
      await p.close()
    })().catch(x => verifier('Tuile' + suffixe + ' : ' + x.message.split('\n')[0], 1, 0)))
  }
  await Promise.all(travaux)
  await nav.close()
  console.log(ok + ' réussis, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})()
