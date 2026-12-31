// Test : cœur et « + » des titres trouvés dans un service (Qobuz, Deezer, Apple Music, SoundCloud) et dans « Albums de l'artiste ».
// Prérequis : simulateur 9529, bancs 8082 (biblio.php) et 8094 (albums.php, SANS PHP_CLI_SERVER_WORKERS : il recopie le plugin à chaque page) ; usage : NODE_PATH=$(npm root -g) node tests/lecteur/coeurs.js [dossier des captures]
// Écrit puis efface /tmp/evs_sim_ajouts.json, efface /tmp/evs_sim_retraits.json (mémoires du simulateur) : pas en même temps que les tests qui comptent les playlists.
const { chromium } = require('playwright')
const fs = require('fs'), os = require('os'), path = require('path')
const ajouts = path.join(os.tmpdir(), 'evs_sim_ajouts.json'), retraits = path.join(os.tmpdir(), 'evs_sim_retraits.json'), dossier = process.argv[2] || '', suite = '[data-evs-am-titre="3000000002"]', cle = Date.now().toString(36)
let ok = 0, ko = 0
const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log('ÉCHEC : ' + nom + '\n  voulu  : ' + JSON.stringify(voulu) + '\n  obtenu : ' + JSON.stringify(obtenu)) } }
;(async () => {
  const nav = await chromium.launch(), erreurs = []
  /** Fenêtre d'un banc ; @param url adresse ; l largeur ; cookies du banc 8082 ; @return page avec ses envois (p.envois) */
  const ouvrir = async (url, l, cookies = {}) => {
    const c = await nav.newContext({ viewport: { width: l, height: 720 }, deviceScaleFactor: 2 }), p = await c.newPage(); p.setDefaultTimeout(5000); p.envois = []
    p.on('pageerror', e => erreurs.push(url + ' : ' + e.message)); p.on('request', r => { if (r.method() === 'POST') p.envois.push(Object.fromEntries(new URLSearchParams(r.postData()))) })
    await c.addCookies(Object.entries(cookies).map(([name, value]) => ({ name, value, url: 'http://127.0.0.1:8082' }))); p.cookie = (name, value) => c.addCookies([{ name, value, url: 'http://127.0.0.1:8082' }])
    await p.addInitScript(() => { window.totaux = []; window.evsFavoris = { 12: t => window.totaux.push(t) } })
    if (dossier) { // icônes du banc 8082, pour les captures seulement
      await p.route('**/webfonts/**', r => r.fulfill({ path: path.join(__dirname, '../tuile/fa/webfonts', path.basename(new URL(r.request().url()).pathname)) }))
      await p.route('**/css/all.min.css', r => r.fulfill({ path: path.join(__dirname, '../tuile/fa/css/all.min.css') }))
    }
    p.icones = () => dossier && !/8094/.test(url) ? p.addStyleTag({ url: '/css/all.min.css' }) : null
    await p.goto(url); await p.icones(); return p
  }
  /** Cœur d'une ligne : plein ou non, icône, aide */
  const coeur = (p, ligne) => p.$eval(ligne + ' .evs-am-coeur', b => [b.getAttribute('aria-pressed'), b.querySelector('i').className, b.getAttribute('aria-label')])
  const VIDE = ['false', 'far fa-heart', 'Ajouter aux favoris'], PLEIN = ['true', 'fas fa-heart', 'Retirer des favoris']
  const attendre = (p, texte) => p.waitForFunction(t => document.querySelector('.evs-furtif > div').textContent.includes(t), texte).catch(async () => { throw new Error('message attendu : ' + texte + ', affiché : ' + await p.textContent('.evs-furtif > div')) })
  const actions = p => p.envois.map(e => e.action).filter(a => !/Liste$|^soundcloudChercher$/.test(a))
  const vu = (p, s) => p.$eval(s, x => x.offsetWidth > 0)
  const debords = p => p.$$eval('.evs-rb *', t => t.filter(e => e.offsetParent !== null && e.getBoundingClientRect().right > innerWidth + .5).map(e => e.className))
  const photo = async (p, nom) => { verifier(nom + ' : rien ne dépasse', [], await debords(p)); if (dossier) { await p.mouse.move(0, 0); await p.waitForTimeout(250); await p.screenshot({ path: dossier + '/coeurs-' + nom + '.png' }) } }
  const titres = async (p, texte = 'essai') => { await p.click('[data-evs-am-mode="titres"]'); await p.fill('[data-evs-am-texte]', texte); await p.waitForSelector('.evs-pc-vue-liste [data-evs-am-titre]') }
  const base = { qobuz: '1', autres: '1', cle: '1' }

  const essais = [
    // Qobuz : cœur et « + » ; ajouté, message, tuile prévenue, retrouvé après rechargement et dans l'album, puis retiré
    ...[[900, 'studio', ''], [375, 'nuit', ''], [340, 'standard', '&format=rect']].map(([l, affichage, plus]) => async () => {
      const nom = 'qobuz-' + affichage + '-' + l, url = 'http://127.0.0.1:8082/?type=qobuz&affichage=' + affichage + plus, p = await ouvrir(url, l, { ...base, essai: 'c' + cle + l, modif: '1' }); await titres(p)
      verifier(nom + ' : cœurs vides, un « + » actif par titre', [VIDE, true, true], [await coeur(p, suite), await p.locator('.evs-am-plus[data-evs-am-ajout]').count() === await p.locator('.evs-am-coeur').count(), await p.locator('.evs-am-coeur').count() > 1])
      await p.click(suite + ' .evs-am-coeur'); await attendre(p, 'ajouté aux favoris')
      verifier(nom + ' : cœur plein, sans lancer le titre', [PLEIN, ['favoriChercher'], [1], '« Suite » ajouté aux favoris'], [await coeur(p, suite), actions(p), await p.evaluate(() => totaux), await p.textContent('.evs-furtif > div')])
      verifier(nom + ' : ce titre seulement', 1, await p.locator('.evs-am-coeur[aria-pressed="true"]').count()); await photo(p, nom)
      await p.reload(); await p.icones(); await titres(p); verifier(nom + ' : retrouvé après rechargement', PLEIN, await coeur(p, suite))
      await p.click('[data-evs-am-mode="albums"]'); await p.click('[data-evs-am-album="4305070002"]'); const fiche = '.evs-pc-vue-fiche ' + suite; await p.waitForSelector(fiche)
      verifier(nom + ' : plein aussi dans l\'album', PLEIN, await coeur(p, fiche)); await photo(p, nom + '-album')
      await p.focus(fiche + ' .evs-am-coeur'); await p.keyboard.press('Enter'); await attendre(p, 'retiré des favoris')
      verifier(nom + ' : retiré au clavier, sans lancer', [VIDE, ['type', 'streaming', 0]], [await coeur(p, fiche), await p.evaluate(() => ['type', 'streaming', totaux.pop()])])
      verifier(nom + ' : rien n\'est lancé', [], actions(p).filter(a => a === 'catalogueJouer')); await p.context().close()
    }),
    // Refus et attente : un seul envoi, message d'erreur, cœur inchangé
    async () => {
      const p = await ouvrir('http://127.0.0.1:8082/?type=qobuz&affichage=nuit', 640, { ...base, essai: 'd' + cle, refus: '1', lent: '300' }); await titres(p)
      await p.click(suite + ' .evs-am-coeur'); await p.click(suite + ' .evs-am-coeur'); await attendre(p, 'Refus d\'essai')
      verifier('Refus : dit en bas, cœur inchangé, un seul envoi', [true, VIDE, 1], [await p.$eval('.evs-furtif > div', b => b.classList.contains('evs-furtif-erreur')), await coeur(p, suite), actions(p).length])
      await p.waitForFunction(() => !document.querySelector('.evs-am-coeur[aria-busy]')); await p.context().close()
    },
    // SoundCloud : cœur sur les titres, pas sur les playlists
    async () => {
      const p = await ouvrir('http://127.0.0.1:8082/?type=soundcloud&affichage=studio', 375, { ...base, essai: 'e' + cle, modif: '1' }); await p.fill('[data-evs-sc-texte]', 'essai'); await p.press('[data-evs-sc-texte]', 'Enter')
      await p.waitForSelector('[data-evs-sc-genre="titre"]'); const l = '[data-evs-sc-genre="titre"]'
      verifier('SoundCloud : cœur et « + » grisé des titres seulement', [true, 0, 0, 0, true], [await p.locator(l + ' .evs-am-coeur').count() > 0, await p.locator('.evs-rb-st:not([data-evs-sc-genre="titre"]) .evs-am-coeur').count(), await p.locator('.evs-rb-st:not([data-evs-sc-genre="titre"]) .evs-am-plus').count(), await p.locator('.evs-am-plus[data-evs-am-ajout]').count(), await p.locator(l + ' .evs-am-plus[aria-disabled="true"]').count() > 0])
      await p.click(l + ' .evs-am-plus', { force: true }); await attendre(p, 'SoundCloud : pas d\'ajout'); verifier('SoundCloud : raison en orange, sans lancer', [true, []], [await p.$eval('.evs-furtif > div', b => b.classList.contains('evs-furtif-info')), actions(p)])
      await p.click(l + ' .evs-am-coeur'); await attendre(p, 'ajouté aux favoris'); verifier('SoundCloud : cœur plein, sans lancer', [PLEIN, ['favoriChercher']], [await coeur(p, l), actions(p)]); await photo(p, 'soundcloud-375'); await p.context().close()
    },
    // « Albums de l'artiste » : Qobuz, puis Deezer
    ...[900, 375].map(l => async () => {
      const p = await ouvrir('http://127.0.0.1:8094/?affichage=nuit&sombre=1&couleur=ocean&l=' + l + '&modif=1&essai=' + cle + l, l); await p.waitForSelector('.evs-aa-al')
      const ligne = '.evs-pc-vue-fiche .evs-rb-st'
      await p.click('.evs-aa-al'); await p.waitForSelector(ligne)
      verifier('Albums ' + l + ' : Qobuz, cœur et « + »', [VIDE, true], [await coeur(p, ligne), await p.locator(ligne + ' .evs-am-plus[data-evs-am-ajout]').count() > 0])
      await p.click(ligne + ' .evs-am-coeur'); await attendre(p, 'ajouté aux favoris'); verifier('Albums ' + l + ' : cœur plein, sans lancer', [PLEIN, []], [await coeur(p, ligne), actions(p).filter(a => /Jouer/.test(a))]); await photo(p, 'albums-' + l)
      await p.click('[data-evs-aa-service=deezer]'); await p.waitForFunction(() => document.querySelector('.evs-aa-al') && document.querySelector('.evs-aa .evs-rb-info').textContent.indexOf('Chargement') < 0); await p.click('.evs-aa-al'); await p.waitForSelector(ligne + ' .evs-am-plus')
      const nom = await p.textContent(ligne + ' .evs-rb-nm'); await p.click(ligne + ' .evs-am-plus'); await p.waitForSelector('.evs-am-vue-ajout [data-evs-am-playlist="1"]')
      verifier('Albums ' + l + ' : « + » ouvre le choix, sans lancer', [true, false, 'Choisissez la playlist de l\'appareil pour « ' + nom + ' »', []], [await vu(p, '.evs-am-vue-ajout'), await vu(p, '.evs-pc-vue-fiche'), await p.textContent('.evs-am-vue-ajout .evs-rb-info'), actions(p).filter(a => /Jouer/.test(a))])
      await p.click('.evs-am-vue-ajout .evs-pc-retour'); verifier('Albums ' + l + ' : retour à l\'album', [false, true], [await vu(p, '.evs-am-vue-ajout'), await vu(p, '.evs-pc-vue-fiche')]); await p.context().close()
    })
  ]
  await Promise.all(essais.map(f => f().catch(e => verifier('essai interrompu', '', (String(e.message) + (String(e.stack).match(/coeurs\.js:\d+/g) || []).join(' ')).slice(0, 400)))))

  // Qobuz, Deezer et Apple Music : cœur, puis « + » vers une playlist (l'un après l'autre : le simulateur n'a qu'un compteur)
  for (const [service, ligne, l] of [['qobuz', suite, 375], ['deezer', suite, 375], ['applemusic', '[data-evs-am-titre="2003"]', 640]]) {
    fs.writeFileSync(ajouts, JSON.stringify({ n: {}, listes: {}, pleines: [] })); fs.rmSync(retraits, { force: true })
    const p = await ouvrir('http://127.0.0.1:8082/?type=' + service + '&affichage=nuit', l, { ...base, essai: 'f' + cle + l, modif: '1' }); await titres(p)
    await p.click(ligne + ' .evs-am-coeur'); await attendre(p, 'ajouté aux favoris'); verifier(service + ' : cœur plein', PLEIN, await coeur(p, ligne)); await photo(p, service + '-' + l)
    await p.click(ligne + ' .evs-am-plus'); const pl = '[data-evs-am-playlist="1"]'; await p.waitForSelector(pl); const avant = await p.textContent(pl + ' .evs-rb-dt')
    await p.click(pl); await attendre(p, 'Ajouté à'); verifier(service + ' : ajouté, la vue reste ouverte', ['3 morceaux', '4 morceaux', true], [avant, await p.textContent(pl + ' .evs-rb-dt'), await vu(p, '.evs-am-vue-ajout')]); await photo(p, service + '-ajout-' + l)
    await p.click('.evs-am-vue-ajout .evs-pc-retour'); verifier(service + ' : retour à la liste, rien de lancé', [true, []], [await vu(p, '.evs-pc-vue-liste'), actions(p).filter(a => /Jouer/.test(a))]); await p.context().close()
  }
  // « Nouvelle playlist » : même première ligne dans chaque fenêtre qui a un « + » (recherche Deezer, « Albums de l'artiste »)
  const creer = async (p, qui, nom) => {
    const v = '.evs-am-vue-ajout '; await p.click('.evs-am-plus >> visible=true'); await p.waitForSelector(v + '[data-evs-am-playlist="1"]'); await p.click(v + '[data-evs-am-nouvelle]'); await p.fill(v + '.evs-pl-creer input', nom); await p.click(v + '[data-evs-am-creer]'); await attendre(p, 'Ajouté à')
    verifier(qui + ' : nouvelle playlist créée avec le titre, rien de lancé', [nom, '1 morceau', []], [await p.textContent(v + '.evs-pl-creer + .evs-rb-st .evs-rb-nm'), await p.textContent(v + '.evs-pl-creer + .evs-rb-st .evs-rb-dt'), actions(p).filter(a => /Jouer/.test(a))]); await p.context().close()
  }
  { const p = await ouvrir('http://127.0.0.1:8082/?type=deezer&affichage=nuit', 375, { ...base, essai: 'h' + cle, modif: '1' }); await titres(p); await creer(p, 'Recherche Deezer', 'Neuve Deezer') }
  for (const service of ['deezer', 'applemusic']) {
    const p = await ouvrir('http://127.0.0.1:8094/?affichage=nuit&sombre=1&couleur=ocean&l=375&modif=1&essai=h' + cle + service, 375); await p.waitForSelector('.evs-aa-al'); await p.click('[data-evs-aa-service=' + service + ']')
    await p.waitForFunction(() => document.querySelector('.evs-aa-al') && document.querySelector('.evs-aa .evs-rb-info').textContent.indexOf('Chargement') < 0); await p.click('.evs-aa-al'); await p.waitForSelector('.evs-pc-vue-fiche .evs-am-plus'); await creer(p, 'Albums de l\'artiste, ' + service, 'Neuve ' + service)
  }
  // « Autoriser la modification » décoché : cœur présent, pas de « + »
  const p = await ouvrir('http://127.0.0.1:8082/?type=deezer&affichage=studio', 640, { ...base, essai: 'g' + cle }); await titres(p); verifier('Sans modification permise : cœur, pas de « + »', [VIDE, 0], [await coeur(p, suite), await p.locator('.evs-am-plus').count()])
  fs.rmSync(ajouts, { force: true }); verifier('Aucune erreur dans la page', [], erreurs)
  await nav.close(); console.log(ok + ' réussis, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})()
