// Bouton « Playlists » des fenêtres Qobuz, Apple Music et Deezer : recherche (Entrée seulement quand elle dépense le quota Tavily), lignes, note, lancement, refus, clé absente, largeur.
// Usage (simulateur 9529 et banc 8082 lancés ; pas en même temps que recherche.js) : NODE_PATH=$(npm root -g) node tests/lecteur/playlists-service.js [dossier des captures]
const { chromium } = require('playwright'), fs = require('fs')
const memoire = require('path').join(require('os').tmpdir(), 'evs-sim-qobuz.json'), dossier = process.argv[2] || '', URL_BANC = 'http://127.0.0.1:8082/?soundcloud=1&autres=1&type='
let echecs = 0, essais = 0
const verifier = (nom, attendu, obtenu) => { essais++; if (JSON.stringify(attendu) !== JSON.stringify(obtenu)) { echecs++; console.log('ÉCHEC ' + nom + ' : attendu ' + JSON.stringify(attendu) + ', obtenu ' + JSON.stringify(obtenu)) } }
const info = '.evs-pc-vue-liste > .evs-rb-info', lignes = '[data-evs-am-playlist]'
/** Page du banc avec ses cookies ; @param nav ; cookies noms à 1 ; largeur en pixels ; @return page, appels (demandes POST), erreurs */
const ouvrir = async (nav, cookies, largeur) => {
  const contexte = await nav.newContext({ viewport: { width: largeur, height: 760 }, deviceScaleFactor: 2 }), page = await contexte.newPage(), appels = [], erreurs = []
  await contexte.addCookies(cookies.map((name) => ({ name, value: '1', url: 'http://127.0.0.1:8082' })))
  page.on('pageerror', (e) => erreurs.push(e.message)); page.on('request', (r) => { if (r.method() === 'POST') appels.push(Object.fromEntries(new URLSearchParams(r.postData() || ''))) }); page.setDefaultTimeout(4000)
  return { contexte, page, appels, erreurs, etat: (motif) => page.waitForFunction(([s, m]) => new RegExp(m).test(document.querySelector(s).textContent), [info, motif]) }
}
/** Rien ne dépasse à droite, les quatre boutons sont entiers ; capture si un dossier est donné */
const photo = async (page, nom) => {
  await page.waitForTimeout(150)
  verifier(nom + ' : rien ne dépasse', [], await page.$$eval('.evs-rb *, .evs-rb-onglets *', (t) => t.filter((e) => e.offsetParent !== null && e.getBoundingClientRect().right > window.innerWidth + 0.5).map((e) => e.className)))
  if (dossier) await page.screenshot({ path: dossier + '/playlists-' + nom + '.png' })
}
/** Service cherché par Tavily ; @param s { cle, nom, action, premier : numéro de la première ligne, noms } */
const parWeb = async (nav, s, largeur) => {
  const { contexte, page, appels, erreurs, etat } = await ouvrir(nav, ['cle', 'qobuz'], largeur), n = (t) => s.nom + ' ' + largeur + ' : ' + t
  await page.goto(URL_BANC + s.cle + '&affichage=nuit&sombre=1&couleur=foret')
  verifier(n('quatre boutons'), ['Albums', 'Artistes', 'Titres', 'Playlists'], await page.$$eval('[data-evs-am-mode]', (t) => t.map((e) => e.textContent)))
  const avant = await page.textContent('.evs-pc-vue-liste .evs-rb-note'); await page.click('[data-evs-am-mode="playlists"]')
  verifier(n('note et consigne'), ['Toucher une playlist la lance en entier. Playlists trouvées par Tavily (une recherche de votre quota).', 'Tapez au moins 2 lettres pour chercher une playlist ' + s.nom + '.'], [await page.textContent('.evs-pc-vue-liste .evs-rb-note'), await page.textContent(info)])
  const demandes = appels.length; await page.fill('[data-evs-am-texte]', 'essai'); await page.waitForTimeout(850)
  verifier(n('rien n\'est demandé avant Entrée'), [demandes, 'Touche Entrée pour chercher.'], [appels.length, await page.textContent(info)])
  await page.press('[data-evs-am-texte]', 'Enter'); await etat('« essai » : ' + s.noms.length + ' playlists$')
  verifier(n('une seule demande'), [demandes + 1, 'playlists', s.action], [appels.length, appels[demandes].mode, appels[demandes].action])
  verifier(n('lignes, logo, ▶'), [s.noms, s.detail, s.noms.length, s.noms.length], [await page.$$eval(lignes + ' .evs-rb-nm', (t) => t.map((e) => e.textContent)), await page.textContent(lignes + ' .evs-rb-dt'), await page.locator(lignes + ' .evs-rb-lg svg').count(), await page.locator(lignes + ' .evs-am-lire').count()])
  const place = await page.$eval(lignes, (l) => { const a = l.querySelector('.evs-rb-lg').getBoundingClientRect(), b = l.querySelector('.evs-rb-lg svg').getBoundingClientRect(); return [Math.abs((a.left + a.right - b.left - b.right) / 2) < 2, b.width <= a.width] })
  verifier(n('logo au centre'), [true, true], place); await photo(page, s.cle + '-' + largeur)
  await page.fill('[data-evs-am-texte]', 'rien'); await page.press('[data-evs-am-texte]', 'Enter'); await etat('« rien » : aucune playlist$')
  await page.fill('[data-evs-am-texte]', ''); await etat('^Tapez au moins')
  await page.fill('[data-evs-am-texte]', 'essai'); await page.click('[data-evs-am-mode="albums"]'); await page.waitForSelector('[data-evs-am-album]')
  verifier(n('retour aux albums : note d\'origine'), [avant, 0], [await page.textContent('.evs-pc-vue-liste .evs-rb-note'), await page.locator(lignes).count()])
  await page.click('[data-evs-am-mode="playlists"]'); await page.waitForSelector(lignes)
  await page.reload(); verifier(n('choix gardé'), 'true', await page.getAttribute('[data-evs-am-mode="playlists"]', 'aria-pressed'))
  verifier(n('ni adresse ni clé dans la page'), false, /qobuz\.com\/|music\.apple\.com|tvly-dev/.test(await page.content())); verifier(n('erreurs JavaScript'), [], erreurs)
  await contexte.close()
}
/** Lancements, l'un après l'autre : la file du simulateur est commune */
const lancements = async (nav) => {
  for (const [cle, source, numero, touche] of [['qobuz', 10, '2100002', ' .evs-am-lire'], ['applemusic', 31, 'pl.u-EssaiAbc123', ''], ['deezer', 17, '4100000001', '']]) {
    const { contexte, page, appels, erreurs, etat } = await ouvrir(nav, ['cle', 'qobuz', 'autres'], 600)
    fs.writeFileSync(memoire, JSON.stringify({ service: cle, source, titre: { id: 5, trackId: '5', title: 'Ancien' }, file: [{ id: 5, sourceType: 22, title: 'Ancien' }] }))
    await page.goto(URL_BANC + cle + '&affichage=studio'); await page.click('[data-evs-am-mode="playlists"]'); await page.fill('[data-evs-am-texte]', 'essai')
    // Deezer cherche en cours de frappe, sans Entrée
    if (cle !== 'deezer') await page.press('[data-evs-am-texte]', 'Enter')
    const ligne = '[data-evs-am-playlist="' + numero + '"]'; await page.waitForSelector(ligne)
    if (cle === 'deezer') {
      // La pochette, sans réseau ici, est retirée : le logo du service reste dessous (adresse vérifiée par test_recherche.php)
      verifier('Deezer : note, nombre de titres, logo', ['Toucher une playlist la lance en entier. Recherche gratuite de Deezer, sans clé.', 'Playlist · 37 titres', 1], [await page.textContent('.evs-pc-vue-liste .evs-rb-note'), await page.textContent(ligne + ' .evs-rb-dt'), await page.locator(ligne + ' .evs-rb-lg svg').count()])
      await page.click('.evs-pc-vue-liste .evs-rb-plus'); await page.waitForFunction((s) => document.querySelectorAll(s).length === 26, lignes)
    }
    await page.click(ligne + touche); await etat('Lecture lancée')
    verifier(cle + ' : lancée, surlignée', [{ id: '12', service: cle, action: 'playlistJouer', playlist: numero }, [numero], 'Ouverture'], [appels[appels.length - 1], await page.$$eval('.evs-rb-actif', (t) => t.map((e) => e.getAttribute('data-evs-am-playlist'))), JSON.parse(fs.readFileSync(memoire)).titre.title])
    fs.unlinkSync(memoire); verifier(cle + ' : erreurs JavaScript', [], erreurs); await contexte.close()
  }
}
/** Sans clé : avis à la place de la recherche, en « Playlists » seulement ; TIDAL n'a pas ce bouton */
const sansCle = async (nav) => {
  const { contexte, page, appels, erreurs } = await ouvrir(nav, ['qobuz'], 390)
  for (const [cle, nom, avis] of [['qobuz', 'Qobuz', 1], ['applemusic', 'Apple Music', 0]]) {
    await page.goto(URL_BANC + cle + '&affichage=studio'); const visibles = () => page.$$eval('.evs-am-avis', (t) => t.filter((e) => e.offsetParent !== null).map((e) => e.textContent.split('.')[0]))
    verifier(nom + ' sans clé, albums : avis d\'origine seul', avis, (await visibles()).length); await page.click('[data-evs-am-mode="playlists"]')
    verifier(nom + ' sans clé, playlists', ['Chercher les playlists ' + nom + ' demande une clé de recherche gratuite'], await visibles()); const avant = appels.length
    await page.fill('[data-evs-am-texte]', 'essai'); await page.press('[data-evs-am-texte]', 'Enter'); await page.waitForTimeout(200)
    verifier(nom + ' sans clé : rien n\'est demandé', avant, appels.length); await photo(page, cle + '-sans-cle')
  }
  await page.goto(URL_BANC + 'tidal&affichage=studio'); verifier('TIDAL : pas de bouton « Playlists »', 3, await page.locator('[data-evs-am-mode]').count())
  verifier('sans clé : erreurs JavaScript', [], erreurs); await contexte.close()
}
;(async () => {
  const nav = await chromium.launch(), garder = (nom, p) => p.catch((e) => { echecs++; console.log('ÉCHEC ' + nom + ' : ' + e.message.split('\n').slice(0, 3).join(' ')) })
  const Q = { cle: 'qobuz', nom: 'Qobuz', action: 'catalogueListe', detail: 'Playlist', noms: ['Essai au piano : soirée calme', 'Essai refusé', 'Essai del mar'] }
  const A = { cle: 'applemusic', nom: 'Apple Music', action: 'appleListe', detail: 'Playlist · par Marée Haute', noms: ['Essai de soirée 🎷', 'Essais au bord de l’eau', 'Un essai par jour', 'Essai sans titre', 'Prova generale'] }
  await Promise.all([garder('Qobuz 600', parWeb(nav, Q, 600)), garder('Qobuz 320', parWeb(nav, Q, 320)), garder('Apple Music 375', parWeb(nav, A, 375)), garder('Apple Music 600', parWeb(nav, A, 600)), garder('sans clé', sansCle(nav)), garder('lancements', lancements(nav))])
  await nav.close(); console.log(echecs === 0 ? 'Aucun échec (' + essais + ' vérifications)' : echecs + ' échec(s)'); process.exit(echecs === 0 ? 0 : 1)
})()
