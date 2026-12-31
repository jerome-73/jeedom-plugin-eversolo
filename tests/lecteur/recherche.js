// Fenêtres de recherche Qobuz et SoundCloud : résultats, album, lancement, refus écrit sous la ligne, clé absente, filtres, lien collé, derniers lancés.
// Usage (simulateur 9529 et banc 8082 lancés) : NODE_PATH=$(npm root -g) node tests/lecteur/recherche.js [dossier des captures]
const { chromium } = require('playwright')
const memoireQobuz = require('path').join(require('os').tmpdir(), 'evs-sim-qobuz.json')
const dossier = process.argv[2] || ''
let echecs = 0
const verifier = (nom, attendu, obtenu) => {
  const ok = JSON.stringify(attendu) === JSON.stringify(obtenu)
  if (!ok) { echecs++; console.log('ÉCHEC ' + nom + ' : attendu ' + JSON.stringify(attendu) + ', obtenu ' + JSON.stringify(obtenu)) }
}
/** Parcours des deux fenêtres dans un affichage ; @param nav navigateur ; cas { nom, options d'adresse, largeur } */
const parcours = async (nav, cas) => {
  const contexte = await nav.newContext({ viewport: { width: cas.largeur, height: 760 }, deviceScaleFactor: 2 })
  const cookie = (name, value) => contexte.addCookies([{ name, value, url: 'http://127.0.0.1:8082' }])
  await cookie('essai', 'r' + cas.nom.replace(/[^a-z0-9]/g, ''))
  const page = await contexte.newPage(), n = (t) => cas.nom + ' : ' + t, appels = [], erreurs = []
  page.on('pageerror', (e) => erreurs.push(e.message))
  page.on('request', (r) => { if (r.method() === 'POST') appels.push(Object.fromEntries(new URLSearchParams(r.postData() || ''))) })
  page.setDefaultTimeout(4000)
  const noms = (sel) => page.$$eval(sel + ' .evs-rb-nm', (t) => t.map((e) => e.textContent))
  const etat = (sel, motif) => page.waitForFunction(([s, m]) => new RegExp(m).test(document.querySelector(s).textContent), [sel, motif])
  const largeur = async (etape) => verifier(n('rien ne dépasse (' + etape + ')'), [], await page.$$eval('.evs-rb *, .evs-rb-onglets *', (t) => t.filter((e) => e.offsetParent !== null && e.getBoundingClientRect().right > window.innerWidth + 0.5).map((e) => e.className)))
  const photo = async (nom) => { await page.waitForTimeout(150); await largeur(nom); if (dossier) await page.screenshot({ path: dossier + '/recherche-' + cas.nom + '-' + nom + '.png' }) }

  // Qobuz : aucun titre encore joué, puis sans clé, puis avec clé
  const qobuz = 'http://127.0.0.1:8082/?type=qobuz&soundcloud=1' + cas.options, listeInfo = '.evs-pc-vue-liste > .evs-rb-info'
  await page.goto(qobuz)
  verifier(n('Qobuz : premier titre à lancer annoncé'), true, (await page.textContent('.evs-am-avis')).startsWith('Lancez d\'abord un titre Qobuz')); await photo('qobuz-premier')
  await cookie('qobuz', '1'); await page.goto(qobuz)
  verifier(n('Qobuz sans clé : avis et lien ou phrase'), true, (await page.textContent('.evs-am-avis')).includes('une partie seulement des albums'))
  await cookie('cle', '1'); await page.goto(qobuz)
  verifier(n('Qobuz avec clé : pas d\'avis, onglet et reprise'), [0, 'Qobuz', 1], [await page.locator('.evs-am-avis').count(), await page.textContent('.evs-rb-og.evs-rb-on'), await page.locator('[data-evs-rejouer="qobuz"]').count()])
  // « ← Streaming » : rouvre la fenêtre des services, avec son titre et son nombre de services (taille de la fenêtre)
  await page.evaluate(() => { window.ouvertes = []; window.eversoloOuvrirListe = (...a) => window.ouvertes.push(a) }); await page.click('.evs-rb-retour')
  verifier(n('retour vers Streaming'), ['← Streaming', ['services', 'Services de streaming', true]], [await page.textContent('.evs-rb-retour'), await page.evaluate(() => [window.ouvertes[0][1], window.ouvertes[0][2], window.ouvertes[0][3] > 0])])
  await page.fill('[data-evs-am-texte]', 'essai'); await page.waitForSelector('[data-evs-am-album="4305070002"]')
  verifier(n('albums : par lots de 20'), ['« essai » : 26 résultats', 20, 'Collectif Lagune · 2 titres'], [await page.textContent(listeInfo), await page.locator('[data-evs-am-album]').count(), await page.textContent('[data-evs-am-album="4305070002"] .evs-rb-dt')])
  await photo('qobuz-albums')
  await page.click('.evs-pc-vue-liste .evs-rb-plus'); await page.waitForFunction(() => document.querySelectorAll('[data-evs-am-album]').length === 26)
  await page.click('[data-evs-am-album="500"] [data-evs-am-lire]'); await page.waitForSelector('.evs-am-refus')
  verifier(n('album introuvable : écrit sous sa ligne'), ['Album introuvable sur Qobuz. Rien n\'a été changé sur le lecteur.', '500', ''],
    [...await page.$eval('.evs-am-refus', (p) => [p.textContent, p.previousElementSibling.getAttribute('data-evs-am-album')]), await page.textContent(listeInfo)]); await photo('qobuz-introuvable')
  await page.click('[data-evs-am-album="4305070002"]'); await page.waitForSelector('[data-evs-am-titre="3000000001"]')
  verifier(n('album : en-tête et titres'), ['Les heures claires', 'Collectif Lagune · 2024 · 2 titres', ['Ouverture', 'Suite']], [await page.textContent('.evs-pc-fiche-titre'), await page.textContent('.evs-pc-entete .evs-rb-dt'), await noms('.evs-pc-vue-fiche')])
  await photo('qobuz-album')
  // Lancement réel dans un seul affichage : la file du simulateur est commune
  if (cas.nom === 'studio') {
    require('fs').writeFileSync(memoireQobuz, JSON.stringify({ titre: { id: 5, trackId: '5', title: 'Ancien' }, file: [{ id: 5, sourceType: 22, title: 'Ancien' }] }))
    await page.click('[data-evs-am-titre="3000000002"]'); await etat('.evs-pc-vue-fiche .evs-rb-info', 'Lecture lancée')
    verifier(n('lancé à partir du titre touché'), [{ id: '12', service: 'qobuz', action: 'catalogueJouer', album: '4305070002', titre: '3000000002' }, ['Suite'], -12], [appels[appels.length - 1], await page.$$eval('.evs-pc-vue-fiche .evs-rb-actif', (t) => t.map((e) => e.title)), JSON.parse(require('fs').readFileSync(memoireQobuz)).titre.id])
    await photo('qobuz-lance'); require('fs').unlinkSync(memoireQobuz)
  }
  await page.click('.evs-pc-vue-fiche .evs-pc-retour')
  await page.click('[data-evs-am-mode="artistes"]'); await page.waitForSelector('[data-evs-am-artiste="90"]'); await photo('qobuz-artistes')
  await page.click('[data-evs-am-artiste="90"]'); await etat(listeInfo, 'Albums de Collectif Lagune : 3 résultats')
  verifier(n('albums d\'un artiste, récents d\'abord'), ['Les heures claires', 'Premier jour', 'Sans date'], await noms('.evs-pc-vue-liste'))
  await page.click('[data-evs-am-mode="titres"]'); await page.waitForSelector('[data-evs-am-titre="3000000009"]')
  verifier(n('titres : artiste, album, durée'), 'Marée Haute · Marée basse · 3:08', await page.textContent('[data-evs-am-titre="3000000009"] .evs-rb-dt')); await photo('qobuz-titres')

  // SoundCloud sans clé : lien collé seulement
  const sound = 'http://127.0.0.1:8082/?type=soundcloud&soundcloud=1' + cas.options, info = '.evs-sc-etat'
  await contexte.clearCookies({ name: 'cle' }); await page.goto(sound + '&vide=1')
  verifier(n('SoundCloud sans clé : avis, pas de filtre'), [true, 0, false], [(await page.textContent('.evs-am-avis')).startsWith('La recherche SoundCloud demande une clé gratuite.'), await page.locator('[data-evs-sc-filtre]').count(), await page.isVisible('.evs-sc-derniers')]); await photo('sc-sans-cle')
  await page.fill('[data-evs-sc-texte]', 'https://soundcloud.com/essai/titre?si=abc'); await etat(info, '^Lien reconnu$')
  verifier(n('lien collé reconnu sans clé'), ['Aube sur le port'], await noms('.evs-sc-trouves'))
  await cookie('cle', '1'); await page.goto(sound + '&vide=1'); const avant = appels.length
  await page.fill('[data-evs-sc-texte]', 'essai'); await page.waitForTimeout(900)
  verifier(n('rien n\'est demandé avant Entrée'), [avant, 'Touche Entrée pour chercher.'], [appels.length, await page.textContent(info)])
  await page.press('[data-evs-sc-texte]', 'Enter'); await etat(info, '« essai » : 4 résultats')
  verifier(n('résultats, dans l\'ordre'), [['Aube sur le port', 'Fin de soirée'], 'Titre · Collectif Lagune', 'Playlist · Marée Haute'], [(await noms('.evs-sc-trouves')).slice(0, 2), ...(await page.$$eval('.evs-sc-trouves .evs-rb-dt', (t) => t.slice(0, 2).map((e) => e.textContent)))]); await photo('sc-resultats')
  await page.click('.evs-sc-trouves [data-evs-ln-cle="soundcloud-titre-293"]'); await etat(info, 'Lecture lancée')
  verifier(n('lancé par sa clé, surligné'), [{ id: '12', action: 'lienJouer', cle: 'soundcloud-titre-293' }, 1], [appels[appels.length - 1], await page.locator('.evs-sc-trouves .evs-rb-actif').count()]); await photo('sc-lance')
  await page.click('[data-evs-ln-cle="soundcloud-titre-404"]'); await page.waitForSelector('.evs-am-refus')
  verifier(n('refus : sous la ligne'), 'soundcloud-titre-404', await page.$eval('.evs-am-refus', (p) => p.previousElementSibling.getAttribute('data-evs-ln-cle')))
  await page.click('[data-evs-sc-filtre="playlist"]'); await etat(info, '« essai » : 1 résultat$')
  verifier(n('filtre Playlists'), ['Fin de soirée'], await noms('.evs-sc-trouves')); await photo('sc-playlists')
  await page.fill('[data-evs-sc-texte]', 'rien'); await page.press('[data-evs-sc-texte]', 'Enter'); await etat(info, '« rien » : aucun résultat')
  await page.fill('[data-evs-sc-texte]', ''); await page.waitForSelector('.evs-sc-derniers:not([hidden])')
  verifier(n('champ vidé : derniers lancés'), [['Aube sur le port'], ''], [await noms('.evs-sc-derniers'), await page.textContent(info)])
  await page.goto(sound)
  verifier(n('derniers lancés gardés à la réouverture'), ['Aube sur le port'], await noms('.evs-sc-derniers')); await photo('sc-derniers')
  verifier(n('ni adresse, ni clé dans la page'), false, /soundcloud\.com\/essai|tvly-dev/.test(await page.content()))
  verifier(n('erreurs JavaScript'), [], erreurs)
  await contexte.close()
}
/** Services de la table (eversoloRecherche::SERVICES) : ouverts depuis Streaming s'ils sont configurés ; Deezer cherché et lancé sans clé (après les autres parcours : la file du simulateur est commune) */
const autres = async (nav) => {
  const contexte = await nav.newContext({ viewport: { width: 390, height: 760 }, deviceScaleFactor: 2 }), base = 'http://127.0.0.1:8082/?soundcloud=1&affichage=studio&autres=1&type='
  const page = await contexte.newPage(), erreurs = []; page.on('pageerror', (e) => erreurs.push(e.message)); page.setDefaultTimeout(4000)
  const photo = async (nom) => { await page.waitForTimeout(150); if (dossier) await page.screenshot({ path: dossier + '/recherche-autres-' + nom + '.png' }) }
  await page.goto(base + 'services')
  verifier('Streaming : services avec une fenêtre de recherche', ['qobuz', 'soundcloud', 'deezer'], await page.$$eval('[data-evs-ouvre]', (t) => t.map((e) => e.getAttribute('data-evs-ouvre')))); await photo('streaming')
  await page.evaluate(() => { window.ouvertes = []; window.eversoloOuvrirListe = (...a) => window.ouvertes.push(a) }); await page.click('[data-evs-ouvre="deezer"]')
  verifier('Streaming : Deezer ouvre sa fenêtre', ['12', 'deezer', 'Deezer', 0], await page.evaluate(() => window.ouvertes[0]))
  await page.goto(base + 'deezer')
  verifier('Deezer : premier titre à lancer annoncé', 'Lancez d\'abord un titre Deezer', (await page.textContent('.evs-am-avis')).slice(0, 30))
  await contexte.addCookies(['qobuz', 'autres'].map((name) => ({ name, value: '1', url: 'http://127.0.0.1:8082' }))); await page.goto(base + 'deezer')
  verifier('Deezer sans clé : aucun avis', [0, 'Deezer'], [await page.locator('.evs-am-avis').count(), await page.textContent('.evs-rb-og.evs-rb-on')])
  await page.fill('[data-evs-am-texte]', 'essai'); await page.waitForSelector('[data-evs-am-album="4305070002"]'); await photo('deezer')
  require('fs').writeFileSync(memoireQobuz, JSON.stringify({ service: 'deezer', source: 17, titre: { id: 5, trackId: '5', title: 'Ancien' }, file: [{ id: 5, sourceType: 22, title: 'Ancien' }] }))
  await page.click('[data-evs-am-album="4305070002"] [data-evs-am-lire]'); await page.waitForFunction(() => /Lecture lancée/.test(document.querySelector('.evs-pc-vue-liste > .evs-rb-info').textContent))
  verifier('Deezer : album lancé dès son premier titre', '3000000001', JSON.parse(require('fs').readFileSync(memoireQobuz)).titre.trackId); require('fs').unlinkSync(memoireQobuz)
  await page.goto(base + 'tidal'); verifier('TIDAL : premier titre à lancer annoncé', 'Lancez d\'abord un titre TIDAL', (await page.textContent('.evs-am-avis')).slice(0, 29))
  verifier('autres services : erreurs JavaScript', [], erreurs); await contexte.close()
}
;(async () => {
  const nav = await chromium.launch()
  await Promise.all([
    { nom: 'studio', options: '&affichage=studio', largeur: 600 }, { nom: 'nuit-mobile', options: '&affichage=nuit&sombre=1', largeur: 390 },
    { nom: 'standard', options: '&affichage=standard', largeur: 600 }, { nom: 'studio-320', options: '&affichage=studio', largeur: 320 }
  ].map((c) => parcours(nav, c).catch((e) => { echecs++; console.log('ÉCHEC ' + c.nom + ' : ' + e.message.split('\n').slice(0, 3).join(' ')) })))
  await autres(nav).catch((e) => { echecs++; console.log('ÉCHEC autres services : ' + e.message.split('\n').slice(0, 3).join(' ')) })
  await nav.close()
  console.log(echecs === 0 ? 'Aucun échec' : echecs + ' échec(s)')
  process.exit(echecs === 0 ? 0 : 1)
})()
