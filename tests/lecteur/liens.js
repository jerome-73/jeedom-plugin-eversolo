// Liens SoundCloud collés dans la fenêtre SoundCloud (sans clé) : titre, playlist, titre ouvert depuis une playlist, lien court, refus ; icônes de la fenêtre Streaming.
// Usage (simulateur 9529 et banc 8082 lancés) : NODE_PATH=$(npm root -g) node tests/lecteur/liens.js [dossier des captures]
const { chromium } = require('playwright')
const dossier = process.argv[2] || ''
let echecs = 0
const verifier = (nom, attendu, obtenu) => {
  const ok = JSON.stringify(attendu) === JSON.stringify(obtenu)
  if (!ok) { echecs++; console.log('ÉCHEC ' + nom + ' : attendu ' + JSON.stringify(attendu) + ', obtenu ' + JSON.stringify(obtenu)) }
}
/** Parcours complet dans un affichage ; @param nav navigateur ; cas { nom, options d'adresse, largeur } */
const parcours = async (nav, cas) => {
  const contexte = await nav.newContext({ viewport: { width: cas.largeur, height: 760 }, deviceScaleFactor: 2 })
  await contexte.addCookies([{ name: 'essai', value: cas.nom.replace(/[^a-z0-9]/g, ''), url: 'http://127.0.0.1:8082' }])
  const page = await contexte.newPage(), n = (t) => cas.nom + ' : ' + t, appels = [], erreurs = []
  page.on('pageerror', (e) => erreurs.push(e.message))
  page.on('request', (r) => { if (r.method() === 'POST') appels.push(Object.fromEntries(new URLSearchParams(r.postData() || ''))) })
  page.setDefaultTimeout(4000)
  const textes = (sel) => page.$$eval(sel, (t) => t.map((e) => e.textContent))
  const etat = (motif) => page.waitForFunction((m) => new RegExp(m).test(document.querySelector('.evs-sc-etat').textContent), motif)
  // Champ vidé d'abord : l'état du lien précédent s'efface
  const coller = async (texte, motif = '^Lien reconnu$') => { await page.fill('[data-evs-sc-texte]', ''); await page.fill('[data-evs-sc-texte]', texte); await etat(motif) }
  // Lance la première ligne trouvée ; attend la confirmation, ou un refus écrit sous la ligne
  const lancer = async (sel = '.evs-sc-trouves .evs-rb-st') => { await page.click(sel); await etat('Lecture lancée') }
  const refus = async (sel, motif) => { await page.click(sel); await page.waitForFunction((m) => new RegExp(m).test((document.querySelector('.evs-am-refus') || {}).textContent || ''), motif) }
  const photo = async (nom) => {
    await page.waitForTimeout(150)
    verifier(n('rien ne dépasse (' + nom + ')'), [], await page.$$eval('.evs-rb *, .evs-rb-onglets *', (t) => t.filter((e) => e.offsetParent !== null && e.getBoundingClientRect().right > window.innerWidth + 0.5).map((e) => e.className)))
    if (dossier) await page.screenshot({ path: dossier + '/liens-' + cas.nom + '-' + nom + '.png' })
  }
  await page.goto('http://127.0.0.1:8082/?type=soundcloud&soundcloud=1&vide=1' + cas.options)
  await coller('soundcloud.com/essai/sets/playlist')
  verifier(n('playlist reconnue'), ['Playlist · Marée Haute'], await textes('.evs-sc-trouves .evs-rb-dt'))
  // Playlist que le lecteur ne charge pas (le simulateur garde sa file) : message après 6 s d'attente
  page.setDefaultTimeout(15000)
  if (cas.nom === 'standard') await refus('.evs-sc-trouves .evs-rb-st', 'n\'a pas pu lancer cette playlist')
  page.setDefaultTimeout(4000)
  await coller('https://soundcloud.com/essai/titre?in=essai/sets/playlist')
  verifier(n('titre et sa playlist'), ['Titre · Collectif Lagune', 'Playlist · Marée Haute · à partir de « Aube sur le port »'], await textes('.evs-sc-trouves .evs-rb-dt')); await photo('depuis-playlist')
  await lancer('.evs-sc-trouves [data-evs-ln-cle="soundcloud-playlist-18"]')
  verifier(n('playlist lancée par sa clé'), { id: '12', action: 'lienJouer', cle: 'soundcloud-playlist-18' }, appels[appels.length - 1])
  await coller('https://soundcloud.com/essai/long'); await lancer(); await photo('long')
  await coller('Écoute « Aube sur le port » sur #SoundCloud https://on.soundcloud.com/court'); await lancer()
  await coller('https://soundcloud.com/essai/artiste', 'celui d\'un artiste')
  verifier(n('erreur : bouton Réessayer, rien à lancer'), ['Réessayer', 0], [await page.textContent('.evs-sc-etat button'), await page.locator('.evs-sc-trouves .evs-rb-st').count()]); await photo('erreur')
  await coller('https://soundcloud.com/essai/prive', 'Ce lien est privé')
  await coller('https://soundcloud.com/a/b/s-AbCdEf123', 'Ce lien est privé')
  await coller('https://soundcloud.com/essai/refuse'); await refus('.evs-sc-trouves .evs-rb-st', 'a refusé de lancer')
  await page.fill('[data-evs-sc-texte]', ''); await page.waitForSelector('.evs-sc-derniers:not([hidden])')
  verifier(n('derniers lancés, sans doublon ni refus'), ['Aube sur le port', 'Une très longue session enregistrée en public avec un titre qui ne tient pas sur une ligne de téléphone & "co"', 'Fin de soirée'], await textes('.evs-sc-derniers .evs-rb-nm')); await photo('derniers')
  verifier(n('ni lien ni jeton dans la page'), false, /secret_token|jetonEssai/.test(await page.content()))
  // Fenêtre Streaming : seuls les services du lecteur ouvrent une recherche ; l'ancienne fenêtre « Liens partagés » n'existe plus
  for (const [configure, attendus] of [['1', ['qobuz', 'soundcloud']], ['0', ['qobuz']]]) {
    await page.goto('http://127.0.0.1:8082/?type=services&soundcloud=' + configure + cas.options)
    verifier(n('Streaming, SoundCloud configuré = ' + configure), attendus, await page.$$eval('[data-evs-ouvre]', (t) => t.map((e) => e.getAttribute('data-evs-ouvre')).filter((x) => x)))
    if (configure === '1') await photo('streaming')
  }
  verifier(n('erreurs JavaScript'), [], erreurs)
  await contexte.close()
}
;(async () => {
  const nav = await chromium.launch()
  await Promise.all([
    { nom: 'studio', options: '&affichage=studio', largeur: 600 }, { nom: 'nuit-mobile', options: '&affichage=nuit&sombre=1', largeur: 390 },
    { nom: 'standard', options: '&affichage=standard', largeur: 600 }, { nom: 'studio-320', options: '&affichage=studio', largeur: 320 }
  ].map((c) => parcours(nav, c).catch((e) => { echecs++; console.log('ÉCHEC ' + c.nom + ' : ' + e.message.split('\n')[0]) })))
  await nav.close()
  console.log(echecs === 0 ? 'Aucun échec' : echecs + ' échec(s)')
  process.exit(echecs === 0 ? 0 : 1)
})()
