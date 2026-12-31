// Test : cœur et « + » sur chaque titre de « À suivre » (bibliothèque, Qobuz, Apple Music, Amazon Music, SoundCloud).
// Prérequis : simulateur 9529, banc 8082 (biblio.php) ; usage : NODE_PATH=$(npm root -g) node tests/lecteur/a-suivre.js [dossier des captures]
// Écrit puis efface /tmp/evs_sim_ajouts.json, efface /tmp/evs_sim_retraits.json (mémoires du simulateur) : pas en même temps que les tests qui comptent les playlists.
const { chromium } = require('playwright')
const fs = require('fs'), os = require('os'), path = require('path')
const tmp = n => path.join(os.tmpdir(), n), ajouts = tmp('evs_sim_ajouts.json'), journal = tmp('evs_sim_journal.txt'), dossier = process.argv[2] || '', cle = Date.now().toString(36)
let ok = 0, ko = 0
const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log('ÉCHEC : ' + nom + '\n  voulu  : ' + JSON.stringify(voulu) + '\n  obtenu : ' + JSON.stringify(obtenu)) } }
;(async () => {
  const nav = await chromium.launch(), erreurs = []
  /** Fenêtre dans un cadre qui défile, comme celui de Jeedom ; @param type fenêtre ; l largeur ; affichage ; cookies ; plus : suite de l'adresse */
  const ouvrir = async (type, l, affichage, cookies = {}, plus = '') => {
    const c = await nav.newContext({ viewport: { width: l, height: 720 }, deviceScaleFactor: 2 }), p = await c.newPage(); p.setDefaultTimeout(6000); p.envois = []
    p.on('pageerror', e => erreurs.push(type + ' ' + l + ' : ' + e.message)); p.on('request', r => { if (r.method() === 'POST') p.envois.push(Object.fromEntries(new URLSearchParams(r.postData()))) })
    p.cookie = (name, value) => c.addCookies([{ name, value, url: 'http://127.0.0.1:8082' }])
    for (const [n, v] of Object.entries({ affichage, longue: '1', melee: '1', modif: '1', qobuz: '1', ...cookies })) if (v !== null) await p.cookie(n, v)
    await p.addInitScript(() => { window.lances = []; window.totaux = []; window.evsFavoris = { 12: t => window.totaux.push(t) }; window.jeedom = { cmd: { execute: x => { window.lances.push([x.id, x.value]); if (x.complete) x.complete() } } } })
    await p.goto('http://127.0.0.1:8082/?script=1')
    await p.evaluate(async ([url, sombre]) => {
      const html = new DOMParser().parseFromString(await (await fetch(url)).text(), 'text/html').body.innerHTML
      document.body.style.cssText = 'margin:0;font:14px sans-serif;background:#555'; if (sombre) document.body.setAttribute('data-theme', 'core2019_Dark')
      const cadre = document.body.appendChild(document.createElement('div')); cadre.id = 'cadre'; cadre.style.cssText = 'height:' + (innerHeight - 20) + 'px;margin:10px 0;overflow-y:auto;background:' + (sombre ? '#222;color:#eee' : '#fff')
      cadre.appendChild(document.createRange().createContextualFragment(html))
    }, ['http://127.0.0.1:8082/?type=' + type + '&affichage=' + affichage + plus, /sombre=1/.test(plus)])
    if (dossier) {
      await p.route('**/webfonts/**', r => r.fulfill({ path: path.join(__dirname, '../tuile/fa/webfonts', path.basename(new URL(r.request().url()).pathname)) }))
      await p.route('**/css/all.min.css', r => r.fulfill({ path: path.join(__dirname, '../tuile/fa/css/all.min.css') })); await p.addStyleTag({ url: '/css/all.min.css' })
    }
    return p
  }
  const rang = n => '.evs-file-rang[data-evs-am-de="' + n + '"]'
  const coeur = (p, n) => p.$eval(rang(n) + ' .evs-am-coeur', b => [b.getAttribute('aria-pressed') === 'true', b.querySelector('i').className, b.getAttribute('aria-label')])
  const VIDE = [false, 'far fa-heart', 'Ajouter aux favoris'], PLEIN = [true, 'fas fa-heart', 'Retirer des favoris']
  const attendre = (p, texte) => p.waitForFunction(t => document.querySelector('.evs-furtif > div').textContent.includes(t), texte).catch(async () => { throw new Error('message attendu : ' + texte + ', affiché : ' + await p.textContent('.evs-furtif > div')) })
  const genre = p => p.$eval('.evs-furtif > div', b => (b.className.match(/evs-furtif-(info|erreur|attente)/) || ['', ''])[1])
  const vu = (p, s) => p.$eval(s, x => x.offsetWidth > 0), actions = p => p.envois.map(e => e.action)
  const debords = p => p.$$eval('.evs-file *', t => t.filter(e => e.offsetParent !== null && (e.getBoundingClientRect().right > innerWidth + .5 || e.getBoundingClientRect().left < 0)).map(e => e.className))
  const photo = async (p, nom) => { verifier(nom + ' : rien ne dépasse', [], await debords(p)); if (dossier) { await p.mouse.move(0, 0); await p.waitForTimeout(250); await p.screenshot({ path: dossier + '/suivre-' + nom + '.png' }) } }
  const noter = () => fs.existsSync(journal) ? fs.readFileSync(journal, 'utf8') : ''

  const essais = [
    // Toutes les sources, sur ordinateur, iPhone et petit téléphone
    ...[[560, 'studio', ''], [375, 'nuit', '&sombre=1&couleur=foret'], [320, 'nuit', '&sombre=1&format=rect']].map(([l, affichage, plus]) => async () => {
      const nom = affichage + '-' + l, p = await ouvrir('file', l, affichage, { essai: 'f' + cle + l }, plus)
      verifier(nom + ' : favori de la bibliothèque plein, les autres vides', [PLEIN, VIDE, VIDE, VIDE, VIDE, VIDE, VIDE], await Promise.all([1, 2, 3, 4, 5, 6, 7].map(n => coeur(p, n))))
      verifier(nom + ' : « + » actif, ou grisé pour Amazon Music et SoundCloud', [true, true, true, true, true, false, false], await Promise.all([1, 2, 3, 4, 5, 6, 7].map(n => p.$eval(rang(n) + ' .evs-am-plus', b => b.hasAttribute('data-evs-am-ajout')))))
      verifier(nom + ' : podcast sans cœur ni « + »', [20, 19, 19], [await p.locator('.evs-file-rang').count(), await p.locator('.evs-am-coeur').count(), await p.locator('.evs-am-plus').count()])
      verifier(nom + ' : lignes de même hauteur, place pour le titre', [true, true], await p.$$eval('.evs-file-rang', t => [t.every(x => Math.abs(x.offsetHeight - t[0].offsetHeight) <= 1), Math.min(...t.map(x => x.querySelector('.evs-liste-texte').offsetWidth)) >= 100])); await photo(p, nom)
      // Qobuz : ajouté, le même titre plus loin dans la file suit, puis retrouvé après réouverture
      await p.click(rang(3) + ' .evs-am-coeur'); await attendre(p, 'ajouté aux favoris')
      verifier(nom + ' : Qobuz ajouté, sans le lancer', [PLEIN, PLEIN, VIDE, '« Ouverture » ajouté aux favoris', [1], []], [await coeur(p, 3), await coeur(p, 12), await coeur(p, 4), await p.textContent('.evs-furtif > div'), await p.evaluate(() => totaux), await p.evaluate(() => lances)])
      // Bibliothèque : favori du lecteur, retiré puis ajouté au clavier
      await p.click(rang(1) + ' .evs-am-coeur'); await attendre(p, '« Fichier 70 » retiré'); await p.focus(rang(2) + ' .evs-am-coeur'); await p.keyboard.press('Enter'); await attendre(p, '« Fichier 71 » ajouté')
      verifier(nom + ' : fichier retiré, autre ajouté', [VIDE, PLEIN, ['favoriRetirer', 'biblio', '70'], []], [await coeur(p, 1), await coeur(p, 2), p.envois.filter(e => e.action === 'favoriRetirer').map(e => [e.action, e.type, e.titre])[0], await p.evaluate(() => lances)])
      for (const n of [5, 6, 7]) { await p.click(rang(n) + ' .evs-am-coeur'); await p.waitForSelector(rang(n) + ' .evs-am-coeur[aria-pressed="true"]') }
      const q = await ouvrir('file', l, affichage, { essai: 'f' + cle + l }, plus); verifier(nom + ' : retrouvés à la réouverture', [VIDE, PLEIN, PLEIN, VIDE, PLEIN, PLEIN, PLEIN, PLEIN], await Promise.all([1, 2, 3, 4, 5, 6, 7, 12].map(n => coeur(q, n))))
      // Page suivante : mêmes boutons, et la ligne se lance toujours en la touchant
      await q.click('.evs-suite'); await q.waitForSelector(rang(25)); await q.click(rang(25) + ' .evs-am-coeur'); await attendre(q, '« Piste 25 » ajouté')
      verifier(nom + ' : cœur d\'un titre de la page suivante', [PLEIN, []], [await coeur(q, 25), await q.evaluate(() => lances)]); await q.click(rang(25) + ' .evs-liste-ligne'); verifier(nom + ' : toucher la ligne la lance', [[43, { slider: '26' }].map(x => typeof x === 'number' ? String(x) : x)], await q.evaluate(() => lances))
      await p.context().close(); await q.context().close()
    }),
    // Favori mis depuis la recherche Qobuz (numéro encore inconnu) : reconnu ici par son nom, et retiré d'ici
    async () => {
      const cookies = { essai: 'g' + cle, autres: '1', cle: '1' }; let p = await ouvrir('qobuz', 560, 'studio', cookies); await p.click('[data-evs-am-mode="titres"]'); await p.fill('[data-evs-am-texte]', 'essai')
      await p.waitForSelector('[data-evs-am-titre="3000000002"]'); await p.click('[data-evs-am-titre="3000000002"] .evs-am-coeur'); await attendre(p, 'ajouté aux favoris'); await p.context().close()
      p = await ouvrir('file', 560, 'studio', cookies); verifier('Favori mis depuis la recherche : plein dans « À suivre »', [VIDE, PLEIN], [await coeur(p, 3), await coeur(p, 4)])
      await p.click(rang(4) + ' .evs-am-coeur'); await attendre(p, 'retiré des favoris'); verifier('puis retiré', VIDE, await coeur(p, 4)); await p.context().close()
    },
    // « + » : choix de la playlist, retour à la même hauteur, ajout de chaque sorte de titre
    ...[[560, 'studio', ''], [375, 'nuit', '&sombre=1&couleur=foret']].map(([l, affichage, plus]) => async () => {
      const nom = 'plus-' + affichage + '-' + l, p = await ouvrir('file', l, affichage, { essai: 'h' + cle + l }, plus)
      await p.evaluate(() => { document.getElementById('cadre').scrollTop = 200 }); await p.click(rang(12) + ' .evs-am-plus'); await p.waitForSelector('[data-evs-am-playlist="1"]')
      verifier(nom + ' : la liste laisse la place au choix', [false, true, 'Choisissez la playlist de l\'appareil pour « Ouverture »', 0, true], [await vu(p, '.evs-file-vue'), await vu(p, '.evs-am-vue-ajout'), await p.textContent('.evs-am-vue-ajout .evs-rb-info'), await p.$eval('#cadre', c => c.scrollTop), await vu(p, '[data-evs-am-nouvelle]')]); await photo(p, nom)
      await p.click('.evs-am-vue-ajout .evs-pc-retour'); verifier(nom + ' : retour au même endroit', [true, false, 200], [await vu(p, '.evs-file-vue'), await vu(p, '.evs-am-vue-ajout'), await p.$eval('#cadre', c => c.scrollTop)])
      if (l === 560) for (const [n, titre, appel] of [[2, 'Fichier 71', 'playlist addAudioToSongList 1'], [3, 'Ouverture', 'playlist addAirAbleMusicListToPlayQueue 1'], [5, 'Un titre Apple', 'playlist playAppleMusicSongs 1 2001']]) {
        const avant = noter().length; await p.click(rang(n) + ' .evs-am-plus'); await p.click('[data-evs-am-playlist="1"]'); await attendre(p, 'Ajouté à'); verifier(nom + ' : ' + titre + ' ajouté', true, noter().slice(avant).includes(appel))
        await p.click('.evs-am-vue-ajout .evs-pc-retour')
      }
      if (l === 560) {
        await p.click(rang(3) + ' .evs-am-plus'); await p.click('[data-evs-am-nouvelle]'); await p.fill('.evs-pl-creer input', 'Du soir'); await p.click('[data-evs-am-creer]'); await attendre(p, 'Ajouté à « Du soir »')
        verifier(nom + ' : nouvelle playlist en tête de la liste', 'Du soir', await p.textContent('[data-evs-am-playlist] .evs-rb-nm')); await p.click('.evs-am-vue-ajout .evs-pc-retour')
      }
      // « + » grisé : raison en orange, rien n'est envoyé
      const avant = p.envois.length; await p.click(rang(6) + ' .evs-am-plus', { force: true }); await attendre(p, 'ne peut pas être ajouté'); const amazon = await genre(p); await p.click(rang(7) + ' .evs-am-plus', { force: true }); await attendre(p, 'SoundCloud : pas d\'ajout')
      verifier(nom + ' : Amazon et SoundCloud, raison en orange', ['info', 'info', avant, true, []], [amazon, await genre(p), p.envois.length, await vu(p, '.evs-file-vue'), await p.evaluate(() => lances)]); await p.context().close()
    }),
    // File changée pendant que la fenêtre est ouverte : le titre est suivi à son nouveau rang, sinon refusé
    async () => {
      const p = await ouvrir('file', 560, 'nuit', { essai: 'i' + cle }); await p.cookie('bouge', '2'); await p.click(rang(5) + ' .evs-am-coeur'); await attendre(p, '« Un titre Apple')
      await p.cookie('bouge', '20'); await p.click(rang(4) + ' .evs-am-coeur'); await attendre(p, 'La file de lecture a changé'); verifier('Titre sorti de la file : refusé, cœur inchangé', ['erreur', VIDE, PLEIN], [await genre(p), await coeur(p, 4), await coeur(p, 5)])
      await p.click(rang(3) + ' .evs-am-plus'); await p.click('[data-evs-am-playlist="1"]'); await attendre(p, 'La file de lecture a changé'); await p.context().close()
    },
    // « Lecture seule » : cœur des fichiers grisé avec sa raison, streaming permis, pas de « + »
    async () => {
      const p = await ouvrir('file', 375, 'nuit', { essai: 'j' + cle, modif: null, acces: '0' }, '&acces=0'); verifier('Lecture seule : pas de « + »', [0, 19], [await p.locator('.evs-am-plus').count(), await p.locator('.evs-am-coeur').count()])
      await p.click(rang(1) + ' .evs-am-coeur', { force: true }); await attendre(p, 'Lecture seule'); verifier('Lecture seule : fichier non modifié, raison en orange', ['info', [true, 'fas fa-heart'], []], [await genre(p), (await coeur(p, 1)).slice(0, 2), actions(p)])
      await p.click(rang(3) + ' .evs-am-coeur'); await attendre(p, 'ajouté aux favoris'); verifier('Lecture seule : favori de streaming permis', PLEIN, await coeur(p, 3)); await photo(p, 'lecture-seule'); await p.context().close()
    },
    // « Standard Jeedom » : le tableau reste sans bouton
    async () => { const p = await ouvrir('file', 560, 'standard', { essai: 'k' + cle }); verifier('Standard Jeedom : tableau sans bouton', [20, 0], [await p.locator('tbody tr').count(), await p.locator('.evs-am-coeur, .evs-am-plus').count()]); await p.context().close() }
  ]
  fs.writeFileSync(ajouts, JSON.stringify({ n: {}, listes: { 10: 'Soirée' }, pleines: [] })); fs.rmSync(tmp('evs_sim_retraits.json'), { force: true })
  // Le banc recopie le plugin à la première page
  await fetch('http://127.0.0.1:8082/?type=file').catch(() => {})
  for (let i = 0; i < essais.length; i += 3) await Promise.all(essais.slice(i, i + 3).map(f => f().catch(e => { ko++; console.log('ÉCHEC : ' + e.message.split('\n')[0] + ' ' + (e.stack.match(/a-suivre\.js:\d+/) || [''])[0]) })))
  verifier('aucune erreur de page', [], erreurs); fs.rmSync(ajouts, { force: true }); fs.rmSync(tmp('evs_sim_retraits.json'), { force: true })
  await nav.close(); console.log(ok + ' réussis, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})()
