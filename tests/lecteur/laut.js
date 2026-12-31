// Laut.fm dans la fenêtre Radios : même fenêtre, même champ de recherche, listes propres (Favoris, Genres, Récentes).
// Usage (simulateur 9529 et banc 8082 lancés) : NODE_PATH=$(npm root -g) node tests/lecteur/laut.js [dossier des captures]
const { chromium } = require('playwright')
const dossier = process.argv[2] || ''
let echecs = 0
const verifier = (nom, attendu, obtenu) => {
  const ok = JSON.stringify(attendu) === JSON.stringify(obtenu)
  if (!ok) { echecs++; console.log('ÉCHEC ' + nom + ' : attendu ' + JSON.stringify(attendu) + ', obtenu ' + JSON.stringify(obtenu)) }
}
/** Parcours complet dans un affichage ; @param nav navigateur ; cas { nom, options d'adresse, largeur } */
const parcours = async (nav, cas) => {
  const page = await nav.newPage({ viewport: { width: cas.largeur, height: 800 }, deviceScaleFactor: 2 })
  const n = (t) => cas.nom + ' : ' + t
  const appels = [], erreurs = []
  page.on('pageerror', (e) => erreurs.push(e.message))
  page.on('request', (r) => { if (r.method() === 'POST') appels.push(Object.fromEntries(new URLSearchParams(r.postData() || ''))) })
  page.setDefaultTimeout(4000)
  await page.goto('http://127.0.0.1:8082/?type=radios' + cas.options)
  await page.evaluate(() => localStorage.clear()); await page.reload()
  const texte = (sel) => page.$eval(sel, (e) => e.textContent)
  const visibles = (sel) => page.$$eval(sel, (t) => t.filter((e) => e.offsetParent !== null).map((e) => e.textContent))
  const info = (motif) => page.waitForFunction((m) => new RegExp(m).test(document.querySelector('.evs-rb-info').textContent), motif)
  const photo = async (nom) => { if (dossier) await page.screenshot({ path: dossier + '/laut-' + cas.nom + '-' + nom + '.png' }) }
  const largeur = async (etape) => verifier(n('rien ne dépasse (' + etape + ')'), [], await page.$$eval('.evs-rb *, .evs-rb-onglets *', (t) => t.filter((e) => e.offsetParent !== null && e.getBoundingClientRect().right > window.innerWidth + 0.5).map((e) => e.className)))
  verifier(n('plus de bouton vers une autre fenêtre'), 0, await page.locator('[data-evs-ouvre="lautfm"]').count())
  await info('stations|station')
  verifier(n('Internet Radio : listes de Laut.fm cachées'), 0, (await visibles('[data-evs-rb-laut]')).length)
  await page.click('[data-evs-rb-service="lautfm"]')
  await info('Choisissez un genre')
  verifier(n('boutons de Laut.fm'), ['★ Favoris', 'Genres', 'Récentes'], await visibles('[data-evs-rb-laut]'))
  verifier(n('boutons d\'Internet Radio cachés'), 0, (await visibles('[data-evs-rb-mode]')).length)
  verifier(n('pays et style cachés'), 0, (await visibles('.evs-rb-filtres select')).length)
  verifier(n('champ de recherche visible'), true, await page.isVisible('[data-evs-rb-texte]'))
  verifier(n('lettres'), ['A', 'E', 'H', 'J', 'M', 'P', 'R', 'S'], await visibles('.evs-rb-lettres button'))
  await page.click('.evs-rb-lettres button:text-is("M")'); await largeur('nom de genre long')
  await page.click('.evs-rb-lettres button:text-is("R")'); await page.click('.evs-rb-noms button:text-is("Rock")')
  await info('^Rock : 30 stations')
  verifier(n('genre choisi marqué'), 'Rock', await texte('.evs-rb-noms [aria-pressed="true"]'))
  await photo('genre')
  await page.click('.evs-rb-plus'); await info('^Rock : 35 stations$')
  verifier(n('fin de liste'), false, await page.isVisible('.evs-rb-plus'))
  await page.fill('[data-evs-rb-texte]', 'jazz'); await info('« jazz » : 2 stations')
  verifier(n('genres trouvés'), ['Jazz'], await visibles('.evs-rb-genres button'))
  await page.waitForTimeout(200); await photo('recherche'); await largeur('recherche')
  verifier(n('étoile du favori connu'), ['1', '0'], await page.$$eval('[data-evs-rb-fav]', (t) => t.map((e) => e.getAttribute('data-evs-rb-fav'))))
  verifier(n('aucun flux dans la page'), false, (await page.content()).includes('stream.laut.fm'))
  await page.click('[data-evs-rb-id="jazz_test"]'); await page.waitForSelector('.evs-rb-actif')
  const joue = appels.filter((a) => a.action === 'radiosLautJouer')
  verifier(n('lecture par le nom court'), [{ id: '12', action: 'radiosLautJouer', station: 'jazz_test' }], joue)
  await page.click('.evs-rb-genres button:text-is("Jazz")'); await info('^Jazz : 12 stations')
  verifier(n('recherche effacée après le choix d\'un genre'), '', await page.inputValue('[data-evs-rb-texte]'))
  await page.click('[data-evs-rb-laut="favoris"]'); await info('^Favoris Laut.fm du lecteur : 1 station')
  verifier(n('genres cachés dans Favoris'), false, await page.isVisible('.evs-rb-genres')); await photo('favoris')
  await page.click('[data-evs-rb-laut="recents"]'); await info('^Écoutées récemment : 2 stations')
  await page.click('[data-evs-rb-id="jazz_test"] [data-evs-rb-fav]'); await page.waitForTimeout(300)
  verifier(n('favori : nouvel état donné par le lecteur'), '1', await page.getAttribute('[data-evs-rb-id="jazz_test"] [data-evs-rb-fav]', 'data-evs-rb-fav'))
  await page.reload(); await info('^Écoutées récemment')
  verifier(n('onglet et liste gardés'), 'Récentes', await texte('[data-evs-rb-laut][aria-pressed="true"]'))
  await page.click('[data-evs-rb-service=""]'); await info('stations|station')
  verifier(n('retour à Internet Radio'), true, await page.isVisible('[data-evs-rb-mode="locales"]'))
  verifier(n('erreurs JavaScript'), [], erreurs)
  await page.close()
}
;(async () => {
  const nav = await chromium.launch()
  await Promise.all([
    { nom: 'studio', options: '&affichage=studio', largeur: 720 }, { nom: 'nuit-mobile', options: '&affichage=nuit&sombre=1', largeur: 390 },
    { nom: 'standard', options: '&affichage=standard', largeur: 720 }, { nom: 'studio-320', options: '&affichage=studio', largeur: 320 }
  ].map((c) => parcours(nav, c).catch((e) => { echecs++; console.log('ÉCHEC ' + c.nom + ' : ' + e.message.split('\n')[0]) })))
  await nav.close()
  console.log(echecs ? echecs + ' échec(s)' : 'Aucun échec')
  process.exit(echecs ? 1 : 0)
})()
