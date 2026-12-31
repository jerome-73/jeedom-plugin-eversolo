// Test : fenêtre « Albums de l'artiste » : onglet de départ, lecture, album ouvert, artistes proches, tri, suite de liste, refus, téléphone.
// Usage : php -S 127.0.0.1:8094 tests/lecteur/albums.php (et le simulateur sur 9529), puis node tests/lecteur/albums.js
const { chromium } = require('playwright')
let ok = 0, ko = 0
const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log('ÉCHEC : ' + nom + '\n  voulu  : ' + JSON.stringify(voulu) + '\n  obtenu : ' + JSON.stringify(obtenu)) } }
const ouvrir = async (nav, plus, largeur) => {
  const p = await (await nav.newContext({ viewport: { width: largeur || 900, height: 900 } })).newPage(); p.setDefaultTimeout(6000); p.envois = []; p.erreurs = []
  p.on('pageerror', e => p.erreurs.push(e.message)); p.on('console', m => { if (m.type() === 'error') p.erreurs.push(m.text()) })
  p.on('request', r => { if (r.method() === 'POST') p.envois.push(Object.fromEntries(new URLSearchParams(r.postData()))) })
  p.nomArtiste = () => p.textContent('.evs-aa-nom'); p.detail = () => p.textContent('.evs-aa-detail'); p.vu = s => p.$eval(s, x => x.offsetWidth > 0)
  p.actif = () => p.getAttribute('[data-evs-aa-service][aria-pressed=true]', 'data-evs-aa-service'); p.nombre = s => p.$$eval(s, x => x.length)
  p.titres = n => p.$$eval('.evs-aa-al b', (x, n) => x.slice(0, n).map(b => b.textContent), n)
  p.pret = () => p.waitForFunction(() => document.querySelector('.evs-aa-detail').textContent && document.querySelector('.evs-aa .evs-rb-info').textContent.indexOf('Chargement') < 0)
  p.joues = () => p.envois.filter(e => e.action === 'albumsArtisteJouer').map(e => [e.service, e.album, e.titre].join(' '))
  p.service = async s => { await p.click('[data-evs-aa-service=' + s + ']'); await p.pret(); await p.waitForTimeout(60) }
  await p.goto('http://127.0.0.1:8094/?affichage=nuit&sombre=1&couleur=ocean&l=' + (largeur || 860) + (plus || '')); await p.pret()
  return p
}
;(async () => {
  const nav = await chromium.launch(), pages = []
  const essai = async (plus, largeur, f) => { const p = await ouvrir(nav, plus, largeur); pages.push(p); await f(p) }
  await Promise.all([
    // Qobuz en cours : grille, suite, tri, lecture d'un album
    essai('', 0, async p => {
      verifier('Onglet du service qui joue', 'qobuz', await p.actif())
      verifier('Une seule recherche à l\'ouverture', 1, p.envois.length)
      verifier('Artiste sans l\'invité', ['Collectif Lagune', 'Artiste en cours de lecture · 17 albums'], [await p.nomArtiste(), await p.detail()])
      verifier('Album en cours marqué', ['Les heures claires (Remastered 2009)'], await p.$$eval('.evs-aa-joue b', x => x.map(b => b.textContent)))
      const g = '.evs-pc-vue-liste > .evs-aa-grille .evs-aa-al', bouton = () => p.textContent('.evs-aa-voir')
      verifier('Albums retrouvés sur Qobuz, les autres repliés', [17, '▸ 3 autres, non trouvés sur Qobuz', false], [await p.nombre(g), await bouton(), await p.vu('.evs-aa-autres .evs-aa-al')])
      await p.click('.evs-rb-plus'); await p.waitForFunction(() => document.querySelectorAll('.evs-aa-al').length === 29)
      verifier('Suite et fin', [24, 'Artiste en cours de lecture · 24 albums', '▸ 5 autres, non trouvés sur Qobuz', false], [await p.nombre(g), await p.detail(), await bouton(), await p.vu('.evs-rb-plus')])
      await p.click('.evs-aa-voir'); verifier('Albums non trouvés montrés sur demande', ['▾ 5 autres, non trouvés sur Qobuz', true, 'Album 25'], [await bouton(), await p.vu('.evs-aa-autres .evs-aa-al'), await p.textContent('.evs-aa-autres .evs-aa-al b')])
      await p.click('.evs-aa-autres [data-evs-am-lire] >> nth=0'); await p.waitForFunction(() => /Lecture lancée/.test(document.querySelector('.evs-aa .evs-rb-info').textContent)); verifier('Album non trouvé lancé quand même', ['qobuz 9025 '], p.joues())
      verifier('Recherche Tavily : seulement sur demande', ['Chercher avec Tavily (5)', 0], [await p.textContent('.evs-aa-chercher'), p.envois.filter(e => e.action === 'albumsArtisteChercher').length])
      await p.click('.evs-aa-chercher'); await p.waitForFunction(() => /trouvé/.test(document.querySelector('.evs-aa-bilan').textContent))
      verifier('Recherche Tavily : albums trouvés ajoutés, déjà cherchés non reproposés', ['2 albums trouvés sur Qobuz, ajoutés à la liste', 26, 3, 'Artiste en cours de lecture · 26 albums', '▾ 3 autres, non trouvés sur Qobuz', false], [await p.textContent('.evs-aa-bilan'), await p.nombre(g), await p.nombre('.evs-aa-autres .evs-aa-al'), await p.detail(), await bouton(), await p.vu('.evs-aa-chercher')])
      p.envois.length = 0
      await p.click('[data-evs-aa-tri=recents]'); await p.pret(); verifier('Récents d\'abord', ['Album 29', 'Album 28'], await p.titres(2))
      await p.click('[data-evs-aa-genre=singles]'); await p.pret(); verifier('EP et singles', 'Artiste en cours de lecture · 5 EP et singles', await p.detail()); verifier('Tous vérifiés : pas de bouton', false, await p.vu('.evs-aa-voir'))
      await p.click('[data-evs-aa-genre=albums]'); await p.pret()
      await p.click('.evs-aa-al >> nth=1 >> [data-evs-am-lire]'); await p.waitForFunction(() => /Lecture lancée/.test(document.querySelector('.evs-aa .evs-rb-info').textContent))
      verifier('▶ lance l\'album sans l\'ouvrir', [['qobuz 9028 '], false], [p.joues(), await p.vu('.evs-pc-vue-fiche')]); verifier('Album lancé marqué', ['Album 28'], await p.$$eval('.evs-aa-joue b', x => x.map(b => b.textContent)))
      await p.click('.evs-aa-al >> nth=0 >> [data-evs-am-lire]'); await p.waitForSelector('.evs-am-refus'); verifier('Refus écrit sous l\'album', true, /n'a pas pu lancer/.test(await p.textContent('.evs-am-refus')))
    }),
    // Album ouvert
    essai('', 0, async p => {
      await p.service('deezer'); await p.click('.evs-aa-al >> nth=0 >> b'); await p.waitForSelector('.evs-pc-fiche-titre')
      verifier('Album ouvert', ['Les heures claires (Remastered 2009)', '← Collectif Lagune', 2], [await p.textContent('.evs-pc-fiche-titre'), await p.textContent('.evs-pc-retour'), await p.nombre('.evs-pc-vue-fiche .evs-rb-st')])
      await p.click('.evs-pc-entete .evs-rb-pc'); await p.waitForFunction(() => /Lecture lancée/.test(document.querySelector('.evs-pc-vue-fiche .evs-rb-info').textContent))
      await p.click('.evs-pc-vue-fiche .evs-rb-st >> nth=1'); await p.waitForFunction(() => document.querySelector('.evs-pc-vue-fiche .evs-rb-st:nth-child(2)').classList.contains('evs-rb-actif'))
      verifier('Album entier, puis à partir du 2e titre', ['deezer 9000 ', 'deezer 9000 '], p.joues().map(x => x.replace(/ \d+$/, ' '))); verifier('Le 2e titre est nommé', true, / \d+$/.test(p.joues()[1]))
      await p.click('.evs-pc-retour'); verifier('Retour à la liste', [true, 24], [await p.vu('.evs-pc-vue-liste'), await p.nombre('.evs-aa-al')])
    }),
    // Artistes proches, en chaîne
    essai('', 0, async p => {
      await p.click('[data-evs-aa-genre=proches]'); await p.pret(); verifier('Artistes proches', [20, false], [await p.nombre('.evs-aa-ar'), await p.vu('.evs-aa-tri')])
      await p.click('.evs-aa-ar >> nth=2'); await p.waitForSelector('[data-evs-aa-album]')
      verifier('Artiste proche ouvert', ['Un orchestre au nom vraiment très long', 'Artiste proche de Collectif Lagune · 17 albums', '← Collectif Lagune'], [await p.nomArtiste(), await p.detail(), await p.textContent('.evs-aa-revenir')])
      verifier('Aucun album marqué en cours', 0, await p.nombre('.evs-aa-joue'))
      await p.click('[data-evs-aa-genre=proches]'); await p.waitForSelector('.evs-aa-ar'); await p.click('.evs-aa-ar >> nth=0'); await p.waitForSelector('[data-evs-aa-album]')
      verifier('Deuxième artiste proche', ['Proche 101', '← Un orchestre au nom vraiment très long'], [await p.nomArtiste(), await p.textContent('.evs-aa-revenir')])
      await p.click('.evs-aa-revenir'); await p.pret(); await p.waitForFunction(() => /orchestre/.test(document.querySelector('.evs-aa-nom').textContent)); await p.click('.evs-aa-revenir'); await p.waitForFunction(() => document.querySelector('.evs-aa-nom').textContent === 'Collectif Lagune')
      verifier('Retour à l\'artiste en cours', false, await p.vu('.evs-aa-revenir'))
    }),
    // Apple Music et SoundCloud
    essai('&origine=Apple%20Music', 0, async p => {
      verifier('Apple Music au départ', ['applemusic', 'Artiste en cours de lecture · 6 albums'], [await p.actif(), await p.detail()]); verifier('Apple : ordre des plus écoutés', ['Les heures claires', 'Album 29', 'Album 12'], await p.titres(3))
      await p.click('.evs-aa-al >> nth=0 >> b'); await p.waitForSelector('.evs-pc-vue-fiche .evs-rb-st'); await p.click('.evs-pc-retour')
      await p.service('soundcloud'); await p.waitForSelector('.evs-pc-vue-liste .evs-rb-st')
      verifier('SoundCloud : titres et playlists', [true, true, false, false], [await p.vu('[data-evs-aa-genre=titre]'), await p.vu('[data-evs-aa-genre=playlist]'), await p.vu('[data-evs-aa-genre=albums]'), await p.vu('.evs-aa-tri')])
      await p.click('.evs-pc-vue-liste .evs-rb-st >> nth=0'); await p.waitForFunction(() => /Lecture lancée/.test(document.querySelector('.evs-aa .evs-rb-info').textContent)); verifier('SoundCloud : lancé par sa clé', true, /^soundcloud soundcloud-/.test(p.joues()[0]))
      await p.click('[data-evs-aa-genre=playlist]'); await p.pret(); await p.service('qobuz'); verifier('Retour à Qobuz : ses albums', 'Artiste en cours de lecture · 17 albums', await p.detail())
      await p.reload(); await p.pret(); verifier('Service qui joue prioritaire à la réouverture', 'applemusic', await p.actif())
    }),
    // Bibliothèque, sans contenu ni tri
    essai('&origine=' + encodeURIComponent('Bibliothèque'), 0, async p => {
      verifier('Bibliothèque au départ', ['bibliotheque', 'Artiste interne', 'Artiste en cours de lecture · 3 albums', false], [await p.actif(), await p.nomArtiste(), await p.detail(), await p.vu('.evs-aa-barre')])
      await p.click('.evs-aa-al >> nth=0 >> b'); await p.waitForSelector('.evs-pc-vue-fiche .evs-rb-st'); await p.click('.evs-pc-vue-fiche .evs-rb-st >> nth=0'); await p.waitForFunction(() => document.querySelector('.evs-pc-vue-fiche .evs-rb-actif')); verifier('Titre de la bibliothèque lancé', true, /^bibliotheque 3 \d+$/.test(p.joues()[0]))
    }),
    // Rien de vérifié (Deezer ou Qobuz muet) : liste entière, sans bouton
    essai('&sansreponse=1', 0, async p => { verifier('Qobuz muet : tous les albums', ['Artiste en cours de lecture · 29 albums', 24, false], [await p.detail(), await p.nombre('.evs-aa-al'), await p.vu('.evs-aa-voir')]) }),
    // Sans clé, sans artiste, clavier
    essai('&sanscle=1&sansqobuz=1', 0, async p => {
      verifier('Sans clé : ni TIDAL ni SoundCloud', ['bibliotheque', 'qobuz', 'applemusic', 'deezer'], await p.$$eval('[data-evs-aa-service]', x => x.map(o => o.getAttribute('data-evs-aa-service')))); verifier('Qobuz sans clé : avertissement, pas de recherche Tavily', [true, true, false], [await p.vu('.evs-aa-avis'), await p.vu('.evs-aa-voir'), await p.vu('.evs-aa-chercher')])
      await p.service('applemusic'); verifier('Apple : pas d\'avertissement', false, await p.vu('.evs-aa-avis'))
      await p.focus('.evs-aa-al >> nth=0'); await p.keyboard.press('Enter'); await p.waitForSelector('.evs-pc-fiche-titre'); ok++
    }),
    essai('&artiste=Various%20Artists', 0, async p => { verifier('Pas d\'artiste : message', [true, 0], [/ne donne pas d'artiste/.test(await p.textContent('.evs-aa .evs-rb-info')), await p.nombre('.evs-aa-al')]) }),
    // Téléphones : rien ne dépasse, deux colonnes, seul l'onglet affiché garde son nom
    ...[390, 320].map(l => essai('', l, async p => {
      verifier('Téléphone ' + l + ' : un seul nom d\'onglet', 1, await p.$$eval('.evs-aa-svc', x => x.filter(o => o.offsetWidth).length)); verifier('Téléphone ' + l + ' : deux colonnes', 2, await p.$eval('.evs-aa-grille', x => getComputedStyle(x).gridTemplateColumns.split(' ').length))
      for (const s of ['qobuz', 'soundcloud', 'deezer']) {
        if (s === 'qobuz') await p.click('.evs-aa-voir')
        await p.service(s); if (s === 'deezer') { await p.click('.evs-aa-al >> nth=2 >> b').catch(() => {}); await p.waitForTimeout(300) }
        verifier('Téléphone ' + l + ', ' + s + ' : rien ne dépasse', [], await p.evaluate(() => { const w = document.querySelector('.cadre').getBoundingClientRect(); return [...document.querySelectorAll('.evs-aa *, .evs-aa-onglets *')].filter(x => x.offsetWidth && x.getBoundingClientRect().right > w.right + 1).map(x => x.className) }))
      }
    }))
  ])
  verifier('Aucune erreur dans la page', [], pages.reduce((a, p) => a.concat(p.erreurs), []))
  await nav.close(); console.log(ok + ' réussis, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})().catch(e => { console.log('ARRÊT : ' + e.message.split('\n')[0] + '\n' + (e.stack.match(/albums\.js:\d+/g) || []).join(' ')); process.exit(1) })
