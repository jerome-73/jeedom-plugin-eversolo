// Test : cœur des favoris : sur la tuile (juste avant « Ajouter à une playlist »), puis fenêtre « Favoris » : un onglet par service, ses listes, « Bibliothèque », lecture et retrait.
// Prérequis : simulateur 9529, bancs 8081 (tests/tuile) et 8082 (biblio.php) ; usage : NODE_PATH=$(npm root -g) node tests/lecteur/favoris.js [dossier des captures]
// Écrit la liste du plugin du banc 8082 (un dossier par essai), /tmp/evs_sim_appareil.json (favoris de l'appareil du simulateur) et /tmp/evs_sim_ajouts.json (playlists) : pas en même temps que
// tests/test_favoris.php ni lecteur/playlist-ajout.js.
const { chromium } = require('playwright')
const fs = require('fs'), os = require('os'), path = require('path'), appareil = path.join(os.tmpdir(), 'evs_sim_appareil.json')
let ok = 0, ko = 0
const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log('ÉCHEC : ' + nom + '\n  voulu  : ' + JSON.stringify(voulu) + '\n  obtenu : ' + JSON.stringify(obtenu)) } }
const carre = '<svg xmlns="http://www.w3.org/2000/svg" width="72" height="72"><rect width="72" height="72" fill="teal"/><circle cx="36" cy="36" r="18" fill="white"/></svg>'
const titre = (service, id, titre, artiste, album) => ({ service, id, titre, artiste, album, duree: 215, pochette: 'https://static.qobuz.com/images/covers/ab/cd/essai_600.jpg', le: 1 })
const TITRES = [titre('qobuz', '900', 'Marée haute', 'Collectif Lagune', 'Les Heures claires'), titre('amazon', 'B0A', 'Rue des Lilas', 'Nina Orsel', 'Rivages'),
  titre('amazon', 'B0B', 'Un titre au nom vraiment très long pour vérifier qu\'il ne pousse rien hors de la fenêtre', 'Un artiste au nom aussi long que possible', ''), titre('soundcloud', '293', 'Flickermood', 'Forss', '')]
;(async () => {
  const nav = await chromium.launch(), erreurs = [], photo = async (p, nom) => { if (process.argv[2]) await p.screenshot({ path: process.argv[2] + '/' + nom + '.png' }) }

  // Tuile : place du cœur, états, envoi, refus, puce « Favoris » dès le premier favori
  const tuile = async (l, t, plus, suite) => {
    const p = await nav.newPage({ viewport: { width: l, height: 760 }, deviceScaleFactor: 2 }); p.setDefaultTimeout(6000); p.on('pageerror', e => erreurs.push(e.message))
    await p.addInitScript(() => { window.envois = []; window.jQuery = { fn: { showAlert: o => window.envois.push('alerte ' + o.message) }, post: (u, d, f) => { if (d.action === 'basculerFavori') { window.envois.push(d.action + ' ' + d.valeur); setTimeout(() => f(window.reponse), 40) } return { fail: () => {} } } }; window.jQuery.fn.showAlert.call = Function.prototype.call })
    await p.goto('http://127.0.0.1:8081/serveur.php?t=' + t + '&w=' + (l - 16) + '&marge=8&listes=1&streaming=Qobuz' + (l < 500 ? '&mobile=1' : '') + plus); await p.waitForTimeout(400)
    await suite(p); await p.close()
  }
  const etat = p => p.evaluate(() => {
    const c = document.querySelector('[data-evs-action="favori"]'), l = document.querySelector('[data-evs-action="playlist"]'), vu = x => x.offsetWidth > 0
    return { coeur: vu(c), plein: c.querySelector('i').className === 'fas fa-heart', avant: c.nextElementSibling === l && (!vu(l) || c.getBoundingClientRect().right <= l.getBoundingClientRect().left + 1), playlist: vu(l), puce: vu(document.querySelector('[data-evs-liste="favoris"]')) }
  })
  await Promise.all([[1000, 'nuit'], [1000, 'saphir'], [375, 'studio'], [375, 'laiton']].map(([l, t]) => tuile(l, t, '&favori=1&playlist=2&nbfavoris=0', async p => {
    const nom = t + ' ' + l
    verifier(nom + ' : cœur vide juste avant « Ajouter à une playlist », pas encore de puce « Favoris »', { coeur: true, plein: false, avant: true, playlist: true, puce: false }, await etat(p))
    await photo(p, 'coeur-' + t + '-' + l)
    await p.evaluate(() => { window.reponse = { state: 'error', result: 'Refus' } }); await p.click('[data-evs-action="favori"]')
    verifier(nom + ' : cœur plein tout de suite', true, (await etat(p)).plein)
    await p.waitForTimeout(120); verifier(nom + ' : refus du lecteur, cœur de nouveau vide', [false, false], [(await etat(p)).plein, (await etat(p)).puce])
    await p.evaluate(() => { window.reponse = { state: 'ok', result: { etat: 2, total: 1 } } }); await p.click('[data-evs-action="favori"]'); await p.waitForTimeout(120)
    verifier(nom + ' : favori accepté, la puce « Favoris » apparaît', [true, true], [(await etat(p)).plein, (await etat(p)).puce])
    verifier(nom + ' : envois', ['basculerFavori 1', 'alerte Refus', 'basculerFavori 1'], await p.evaluate(() => window.envois))
    verifier(nom + ' : rien ne dépasse', true, await p.evaluate(() => { const c = document.querySelector('.evs-carte').getBoundingClientRect(); return [...document.querySelectorAll('.evs-carac-ligne > *')].every(x => !x.offsetWidth || x.getBoundingClientRect().right <= c.right) }))
  })))
  await tuile(1000, 'nuit', '&favori=0&playlist=0', async p => verifier('Titre sans favori possible : pas de cœur', false, (await etat(p)).coeur))
  // Cœur de la bibliothèque figé alors que l'ajout à une playlist est permis (les deux droits sont lus séparément par la tuile)
  await tuile(1000, 'nuit', '&favori=2&playlist=1&favlecture=1', async p => {
    verifier('Cœur figé seul : cœur et bouton « liste »', [true, true], (e => [e.coeur, e.playlist])(await etat(p)))
    await p.click('[data-evs-action="favori"]'); verifier('Cœur figé seul : le cœur de la bibliothèque n\'envoie rien', [], await p.evaluate(() => window.envois))
  })
  await tuile(1000, 'nuit', '&favori=2&playlist=1&favlecture=1&pllecture=1', async p => {
    verifier('Bibliothèque en lecture seule : cœur montré, sans playlist', [true, true, false], (e => [e.coeur, e.plein, e.playlist])(await etat(p)))
    await p.click('[data-evs-action="favori"]'); verifier('Bibliothèque en lecture seule : rien n\'est envoyé', [], await p.evaluate(() => window.envois))
  })
  await tuile(1000, 'nuit', '&favori=1&playlist=2&favlecture=1', async p => {
    await p.click('[data-evs-action="favori"]'); verifier('Streaming : « Autoriser la modification » inutile', ['basculerFavori 1'], await p.evaluate(() => window.envois))
  })

  // Fenêtre « Favoris » : chaque essai a sa liste (cookie), les favoris de l'appareil sont communs
  const dossier = essai => path.join(os.tmpdir(), 'evs-biblio-banc', 'favoris-' + essai), garde = essai => JSON.parse(fs.readFileSync(dossier(essai) + '/12.json')).titres.map(t => t.id)
  const remplir = (essai, titres) => { fs.mkdirSync(dossier(essai), { recursive: true }); fs.writeFileSync(dossier(essai) + '/12.json', JSON.stringify({ version: 1, repris: true, titres })) }
  fs.copyFileSync(path.join(__dirname, '../fixtures/getDeviceFavorites_synthetique.json'), appareil)
  await (await nav.newPage()).goto('http://127.0.0.1:8082/?type=favoris') // première visite : le banc recopie les fichiers du plugin
  const ESSAIS = [[340, 'nuit', true, 'amazon'], [375, 'studio', true, ''], [900, 'standard', true, 'amazon'], [900, 'nuit', false, 'bibliotheque']]
  const vue = p => p.evaluate(() => {
    const z = document.querySelector('.evs-bi').getBoundingClientRect(), vu = x => x.offsetWidth > 0, t = s => [...document.querySelectorAll(s)]
    return { onglets: t('.evs-rb-og').map(b => b.getAttribute('data-evs-bi-onglet') + (b.classList.contains('evs-rb-on') ? '*' : '') + ':' + b.querySelector('.evs-bi-nombre').textContent).join(' '), noms: t('.evs-bi-nom').filter(x => x.closest('.evs-rb-og') && vu(x)).length,
      puces: t('[data-evs-bi-puce]').map(b => b.getAttribute('data-evs-bi-puce') + (b.getAttribute('aria-pressed') === 'true' ? '*' : '') + ':' + b.querySelector('.evs-bi-nombre').textContent).join(' '), lignes: t('.evs-bi-ligne').length, coeurs: t('.evs-bi-coeur').filter(b => b.offsetWidth && b.offsetWidth === b.offsetHeight).length,
      depasse: t('.evs-bi button, .evs-bi p').some(b => vu(b) && b.getBoundingClientRect().right > z.right + 1), etat: document.querySelector('.evs-lh-etat').textContent, icones: t('.evs-rb-og svg use').length }
  })
  const pret = (p, n) => p.waitForFunction(n => document.querySelectorAll('.evs-bi-ligne').length === n && !/Chargement/.test(document.querySelector('.evs-lh-etat').textContent), n)
  await Promise.all(ESSAIS.map(async ([l, affichage, modif, encours], i) => {
    const nom = l + ' ' + affichage, essai = 'fav' + i; remplir(essai, TITRES)
    const c = await nav.newContext({ viewport: { width: l, height: 700 }, deviceScaleFactor: 2 }), p = await c.newPage(); p.setDefaultTimeout(6000); p.on('pageerror', e => erreurs.push(e.message))
    await c.addCookies([['essai', essai], ['encours', encours], ...(modif ? [['modif', '1']] : [])].map(([name, value]) => ({ name, value, url: 'http://127.0.0.1:8082' })))
    await p.route(/action=imageExterne/, r => r.fulfill({ contentType: 'image/svg+xml', body: carre }))
    await p.goto('http://127.0.0.1:8082/?type=favoris&affichage=' + affichage); await p.waitForSelector('.evs-rb-og')
    const tel = l < 480
    if (encours === 'bibliotheque') { await pret(p, 0); const v = await vue(p); verifier(nom + ' : sans favori de la bibliothèque', ['bibliotheque*:0', 'titres*:0 albums:0 artistes:0 compositeurs:0', 'Rien à afficher.'], [v.onglets.split(' ').pop(), v.puces, v.etat]); return }
    if (!encours) { await pret(p, 1); verifier(nom + ' : rien en cours, premier onglet', 'qobuz*:1', (await vue(p)).onglets.split(' ')[0]); await p.click('[data-evs-bi-onglet="amazon"]') }
    await pret(p, 2)
    const attendu = { onglets: 'qobuz:1 applemusic:2 amazon*:6 soundcloud:1 nouveau:1 bibliotheque:0', noms: tel ? 1 : 6, puces: 'titres*:2 playlists:2 albums:1 artistes:1', lignes: 2, coeurs: 2, depasse: false, etat: 'Du plus récent au plus ancien', icones: 6 }
    verifier(nom + ' : Amazon Music, titres', attendu, await vue(p)); await p.waitForTimeout(200); await photo(p, 'favoris-' + essai + '-titres')
    await p.click('[data-evs-bi-puce="playlists"]'); await p.waitForSelector('.evs-bi-ligne:has-text("Rivages du soir")'); await pret(p, 2)
    verifier(nom + ' : playlists de l\'appareil, sans cœur', { ...attendu, puces: 'titres:2 playlists*:2 albums:1 artistes:1', coeurs: 0 }, await vue(p)); await photo(p, 'favoris-' + essai + '-playlists')
    // Toucher une playlist la lance ; un favori que le plugin ne sait pas lancer le dit, sans rien envoyer
    let envoi = p.waitForRequest(r => /biblioJouer/.test(r.postData() || '')); await p.click('.evs-bi-ligne:has-text("Rivages du soir") .evs-bi-principal')
    const quoi = JSON.parse(new URLSearchParams((await envoi).postData()).get('quoi')); verifier(nom + ' : lancement d\'une playlist', ['appareil', 'playlists', 40], [quoi.quoi, quoi.genre, quoi.ref.length])
    await p.waitForFunction(() => /Lecture lancée/.test(document.querySelector('.evs-lh-etat').textContent))
    const envois = []; p.on('request', r => { if (/biblioJouer/.test(r.postData() || '')) envois.push(1) })
    await p.click('[data-evs-bi-puce="artistes"]'); await pret(p, 1); await p.click('.evs-bi-principal', { force: true }); await p.waitForTimeout(150)
    verifier(nom + ' : artiste, à lancer sur l\'écran du lecteur', ['Ce favori se lance seulement sur l\'écran du lecteur.', 0], [(await vue(p)).etat, envois.length])
    // Retrait : question, Annuler, Retirer ; la liste « Titres » vidée disparaît
    await p.click('[data-evs-bi-puce="titres"]'); await pret(p, 2)
    await p.click('.evs-bi-coeur'); await p.waitForSelector('.evs-dlg'); await p.click('.evs-dlg button:has-text("Annuler")'); await p.waitForTimeout(100); verifier(nom + ' : Annuler ne retire rien', 4, garde(essai).length)
    await p.click('.evs-bi-coeur'); await p.click('.evs-dlg button:has-text("Retirer")'); await pret(p, 1)
    let v = await vue(p); verifier(nom + ' : un titre retiré', ['Titre retiré des favoris.', 'amazon*:5', 'titres*:1 playlists:2 albums:1 artistes:1', ['900', 'B0B', '293']], [v.etat, v.onglets.split(' ')[2], v.puces, garde(essai)])
    await p.click('.evs-bi-coeur'); await p.click('.evs-dlg button:has-text("Retirer")'); await p.waitForFunction(() => !document.querySelector('[data-evs-bi-puce="titres"]')); await pret(p, 2)
    v = await vue(p); verifier(nom + ' : liste vide, la suivante s\'ouvre', ['amazon*:4', 'playlists*:2 albums:1 artistes:1'], [v.onglets.split(' ')[2], v.puces])
    // Dernier favori d'un service : son onglet disparaît
    await p.click('[data-evs-bi-onglet="soundcloud"]'); await pret(p, 1); await p.click('.evs-bi-coeur'); await p.click('.evs-dlg button:has-text("Retirer")'); await p.waitForFunction(() => !document.querySelector('[data-evs-bi-onglet="soundcloud"]')); await pret(p, 1)
    verifier(nom + ' : service sans favori, retour au premier onglet', 'qobuz*:1 applemusic:2 amazon:4 nouveau:1 bibliotheque:0', (await vue(p)).onglets)
    await p.click('[data-evs-bi-onglet="bibliotheque"]'); await pret(p, 0); await photo(p, 'favoris-' + essai + '-bibliotheque')
    verifier(nom + ' : Bibliothèque, quatre listes', ['titres*:0 albums:0 artistes:0 compositeurs:0', false], (v => [v.puces, v.depasse])(await vue(p)))
  }))
  // Playlist Apple Music entière vers une playlist de l'appareil : choix, avancement, bilan, nouvelle playlist, playlist qui ne compte rien, retour
  const ajouts = path.join(os.tmpdir(), 'evs_sim_ajouts.json'), d = JSON.parse(fs.readFileSync(appareil)), apple = d.playlist.find(x => x.fromType === 31).rawJson.relationships.tracks.data
  while (apple.length < 12) { const t = JSON.parse(JSON.stringify(apple[0])); t.id = t.attributes.playParams.id = String(3000 + apple.length); apple.push(t) }
  fs.writeFileSync(appareil, JSON.stringify(d))
  for (const [l, affichage] of [[375, 'studio'], [900, 'nuit'], [900, 'standard']]) {
    const nom = 'Playlist entière, ' + l + ' ' + affichage, essai = 'ajout' + l + affichage; remplir(essai, TITRES); fs.writeFileSync(ajouts, JSON.stringify({ n: {}, listes: { 10: 'Playlist A', 11: 'Playlist B' }, pleines: [11] }))
    const c = await nav.newContext({ viewport: { width: l, height: 700 }, deviceScaleFactor: 2 }), p = await c.newPage(); p.setDefaultTimeout(6000); p.on('pageerror', e => erreurs.push(e.message))
    await c.addCookies([['essai', essai], ['encours', 'applemusic'], ['modif', '1']].map(([name, value]) => ({ name, value, url: 'http://127.0.0.1:8082' })))
    await p.route(/action=image/, r => r.fulfill({ contentType: 'image/svg+xml', body: carre }))
    await p.goto('http://127.0.0.1:8082/?type=favoris&affichage=' + affichage); await pret(p, 1); await photo(p, essai + '-bouton')
    verifier(nom + ' : bouton d\'ajout, sans cœur', [1, 0, false], [await p.locator('.evs-bi-act[title^="Ajouter la playlist entière"]').count(), (await vue(p)).coeurs, (await vue(p)).depasse])
    await p.click('.evs-bi-act'); await pret(p, 5)
    const choix = p => p.evaluate(() => [...document.querySelectorAll('.evs-bi-ligne')].map(x => x.querySelector('b').textContent + ' ' + x.querySelector('small').textContent + (x.querySelector('.evs-lh-lancer').classList.contains('fa-check') ? ' ✓' : '')))
    const bas = p => p.textContent('.evs-furtif span'), fini = p => p.waitForFunction(() => { const f = document.querySelector('.evs-furtif > div'); return /evs-furtif-vu/.test(f.className) && !/attente/.test(f.className) })
    verifier(nom + ' : choix de la playlist', [['Nouvelle playlist « Jazz du dimanche »', 'Essai 3 morceaux', 'Playlist A 0 morceau', 'Playlist B 0 morceau', 'Route 1 morceau'], 'Choisissez la playlist de l\'appareil où ajouter tous les titres.', 'Jazz du dimanche', true, false], [await choix(p), (await vue(p)).etat, await p.textContent('.evs-bi-chemin'), /restez sur cette page/.test(await p.textContent('.evs-lh-note')), (await vue(p)).depasse])
    // Avancement : trois demandes de cinq titres au plus
    const messages = []; await p.exposeFunction('noter', t => { if (messages[messages.length - 1] !== t) messages.push(t) })
    await p.evaluate(() => new MutationObserver(() => window.noter(document.querySelector('.evs-furtif').textContent)).observe(document.querySelector('.evs-furtif'), { childList: true, subtree: true, characterData: true }))
    await p.click('.evs-bi-principal:has-text("Route")'); await fini(p)
    verifier(nom + ' : avancement puis bilan', ['Ajout à « Route »… 0 / …', 'Ajout à « Route »… 5 / 12', 'Ajout à « Route »… 10 / 12', 'Ajouté à « Route » : 12 titres (13 morceaux)'], messages.filter(Boolean)); await photo(p, essai + '-fait')
    verifier(nom + ' : nombre à jour et coche', 'Route 13 morceaux ✓', (await choix(p))[4])
    await p.evaluate(() => { document.querySelector('.evs-furtif > div').className = '' })
    await p.click('.evs-bi-principal:has-text("Nouvelle playlist")'); await fini(p)
    verifier(nom + ' : nouvelle playlist', ['Ajouté à « Jazz du dimanche » : 12 titres (12 morceaux)', 'Jazz du dimanche 12 morceaux ✓'], [await bas(p), (await choix(p))[0]])
    await p.evaluate(() => { document.querySelector('.evs-furtif > div').className = '' })
    await p.click('.evs-bi-principal:has-text("Playlist B")'); await fini(p)
    verifier(nom + ' : le lecteur n\'a rien compté', ['« Playlist B » compte toujours 0 morceau : ces titres y sont peut-être déjà.', 'Playlist B 0 morceau'], [await bas(p), (await choix(p))[3]])
    await p.click('.evs-bi-retour'); await pret(p, 1); verifier(nom + ' : retour aux favoris', [1, '', true], [await p.locator('.evs-bi-act').count(), await p.textContent('.evs-bi-chemin'), /Favoris de l'appareil/.test(await p.textContent('.evs-lh-note'))]); await c.close()
  }
  fs.unlinkSync(ajouts)
  verifier('Aucune erreur dans la page', [], erreurs)
  fs.unlinkSync(appareil); await nav.close(); console.log(ok + ' réussis, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})().catch(e => { console.log('ARRÊT : ' + e.message.split('\n').slice(0, 3).join(' ')); process.exit(1) })
