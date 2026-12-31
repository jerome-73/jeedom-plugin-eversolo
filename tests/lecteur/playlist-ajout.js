// Test : ajout d'un titre à une playlist : le nombre de morceaux change tout de suite, un message bref reste en vue en bas de la fenêtre, et la fenêtre reste ouverte
// (« Ajouter à une playlist » depuis la tuile, puis Apple Music) ; retrait d'un titre dans « Playlists ».
// Prérequis : simulateur 9529 et banc 8082 (biblio.php) ; usage : NODE_PATH=$(npm root -g) node tests/lecteur/playlist-ajout.js [dossier des captures]
// Écrit puis efface /tmp/evs_sim_ajouts.json et /tmp/evs_sim_retraits.json (mémoires du simulateur) : pas en même temps que les tests qui comptent les playlists.
const { chromium } = require('playwright')
const fs = require('fs'), os = require('os'), path = require('path')
const ajouts = path.join(os.tmpdir(), 'evs_sim_ajouts.json'), retraits = path.join(os.tmpdir(), 'evs_sim_retraits.json')
let ok = 0, ko = 0
const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log('ÉCHEC : ' + nom + '\n  voulu  : ' + JSON.stringify(voulu) + '\n  obtenu : ' + JSON.stringify(obtenu)) } }
/** Playlists du simulateur : Essai (3 morceaux), Route (1), puis des playlists vides (numéros 10 et suivants), dont la 11 qui accepte sans rien compter */
const remplir = () => { const listes = {}; for (let i = 0; i < 14; i++) listes[10 + i] = 'Playlist ' + (i + 1); fs.writeFileSync(ajouts, JSON.stringify({ n: {}, listes, pleines: [11] })); fs.rmSync(retraits, { force: true }) }
;(async () => {
  const nav = await chromium.launch(), erreurs = [], photo = async (p, nom) => { if (process.argv[2]) await p.screenshot({ path: process.argv[2] + '/' + nom + '.png' }) }
  /** Fenêtre du plugin dans un cadre qui défile, comme celui de Jeedom */
  const ouvrir = async (l, h, type, affichage, cookies = {}, plus = '') => {
    const c = await nav.newContext({ viewport: { width: l, height: h }, deviceScaleFactor: 2 }), p = await c.newPage(); p.setDefaultTimeout(6000); p.on('pageerror', e => erreurs.push(type + ' : ' + e.message))
    await c.addCookies(Object.entries({ affichage, modif: '1', ...cookies }).map(([name, value]) => ({ name, value, url: 'http://127.0.0.1:8082' })))
    await p.goto('http://127.0.0.1:8082/?script=1')
    await p.evaluate(async ([url, sombre]) => {
      const html = new DOMParser().parseFromString(await (await fetch(url)).text(), 'text/html').body.innerHTML
      document.body.style.cssText = 'margin:0;font:14px sans-serif;background:#555'; if (sombre) document.body.setAttribute('data-theme', 'core2019_Dark')
      const cadre = document.body.appendChild(document.createElement('div')); cadre.id = 'cadre'; cadre.style.cssText = 'height:' + (innerHeight - 20) + 'px;margin:10px;overflow-y:auto;background:' + (sombre ? '#222;color:#eee' : '#fff')
      cadre.appendChild(document.createRange().createContextualFragment(html))
    }, ['http://127.0.0.1:8082/?type=' + type + '&affichage=' + affichage + plus, /sombre=1/.test(plus)])
    if (process.argv[2]) { // icônes pour les captures seulement
      await p.route('**/webfonts/**', r => r.fulfill({ path: path.join(__dirname, '../tuile/fa/webfonts', path.basename(new URL(r.request().url()).pathname)) }))
      await p.route('**/css/all.min.css', r => r.fulfill({ path: path.join(__dirname, '../tuile/fa/css/all.min.css') })); await p.addStyleTag({ url: '/css/all.min.css' })
    }
    await p.waitForSelector('.evs-furtif', { state: 'attached' }); return p
  }
  /** Message en bas : texte, genre, et sa place (entier dans le cadre, à moins de 25 px du bas) */
  const message = p => p.evaluate(() => {
    const b = document.querySelector('.evs-furtif > div'), c = document.getElementById('cadre').getBoundingClientRect(), r = b.getBoundingClientRect()
    return { texte: b.textContent, erreur: b.classList.contains('evs-furtif-erreur'), info: b.classList.contains('evs-furtif-info'), vu: b.classList.contains('evs-furtif-vu'), place: r.left >= c.left && r.right <= c.right && r.bottom <= c.bottom && c.bottom - r.bottom < 25 }
  })
  const lire = (p, id) => p.evaluate(id => { const l = document.querySelector('[data-evs-ajout-pl="' + id + '"]'); return [l.querySelector('small').textContent.replace(/[()]/g, ''), l.querySelector('.evs-liste-lancer').className.split(' ')[1]] }, id)
  const attendre = (p, texte) => p.waitForFunction(t => document.querySelector('.evs-furtif > div').textContent.includes(t), texte)

  // 1. Fenêtre « Ajouter à une playlist » de la tuile
  for (const [l, h, affichage, plus] of [[640, 560, 'nuit', ''], [375, 640, 'studio', ''], [340, 480, 'nuit', '&format=rect'], [640, 560, 'standard', '&sombre=1']]) {
    remplir(); const nom = affichage + ' ' + l, p = await ouvrir(l, h, 'playlistAjout', affichage, {}, plus)
    verifier(nom + ' : au départ', [['3 morceaux', 'fa-plus'], ['1 morceau', 'fa-plus'], ['0 morceau', 'fa-plus'], false], [await lire(p, 1), await lire(p, 2), await lire(p, 10), (await message(p)).vu])
    await p.click('[data-evs-ajout-pl="1"]'); await attendre(p, 'Ajouté à'); await p.waitForTimeout(350)
    verifier(nom + ' : ajout en haut de la liste, message en bas', { texte: 'Ajouté à « Essai » (4 morceaux)', erreur: false, info: false, vu: true, place: true }, await message(p))
    verifier(nom + ' : nombre et coche', ['4 morceaux', 'fa-check'], await lire(p, 1))
    await photo(p, 'ajout-' + affichage + '-' + l)
    // Une autre playlist, en bas de la liste défilée : la fenêtre est toujours là, le défilement ne bouge pas, le message ne cache pas la ligne
    await p.evaluate(() => { document.getElementById('cadre').scrollTop = 1e5 }); const avant = await p.evaluate(() => document.getElementById('cadre').scrollTop)
    if (affichage !== 'standard') verifier(nom + ' : la liste défile', true, avant > 50)
    await p.click('[data-evs-ajout-pl="2"]'); await attendre(p, 'Route » (2 morceaux)'); await p.waitForTimeout(350)
    verifier(nom + ' : dernière playlist (la liste est par ordre alphabétique)', [['2 morceaux', 'fa-check'], true, 0], [await lire(p, 2), (await message(p)).place, await p.evaluate(a => document.getElementById('cadre').scrollTop - a, avant)])
    verifier(nom + ' : le message ne cache pas la dernière ligne', true, await p.evaluate(() => document.querySelector('[data-evs-ajout-pl="2"]').getBoundingClientRect().bottom <= document.querySelector('.evs-furtif > div').getBoundingClientRect().top + 1))
    await photo(p, 'ajout-bas-' + affichage + '-' + l)
    verifier(nom + ' : rien ne dépasse', 0, await p.evaluate(() => { const c = document.getElementById('cadre'); return c.scrollWidth - c.clientWidth }))
    if (l === 640 && affichage === 'nuit') {
      await p.waitForFunction(() => !document.querySelector('.evs-furtif-vu') && !document.querySelector('.fa-check.evs-liste-lancer'))
      verifier('Message effacé, « + » revenu', [false, 'fa-plus'], [(await message(p)).vu, (await lire(p, 2))[1]])
      // Le lecteur accepte sans rien compter
      await p.click('[data-evs-ajout-pl="11"]'); await attendre(p, 'compte toujours')
      verifier('Rien de compté : dit clairement', ['« Playlist 2 » compte toujours 0 morceau : ce titre y est peut-être déjà.', true, 'fa-plus'], [(await message(p)).texte, (await message(p)).info && !(await message(p)).erreur, (await lire(p, 11))[1]])
      if (process.argv[2]) await p.screenshot({ path: process.argv[2] + '/deja-640.png' })
    }
    // Nouvelle playlist : elle arrive dans la liste, avec son titre
    await p.evaluate(() => { document.getElementById('cadre').scrollTop = 0 }); await p.click('[data-evs-ajout-nouveau]'); await p.fill('.evs-pl-creer input', 'Ma liste & moi'); await p.press('.evs-pl-creer input', 'Enter')
    await attendre(p, 'Ma liste & moi » (1'); await p.waitForTimeout(350)
    verifier(nom + ' : playlist créée, montrée en tête', ['Ma liste & moi', '1 morceau', true, true], await p.evaluate(() => { const l = document.querySelector('[data-evs-ajout-pl]'), f = document.querySelector('.evs-pl-creer'); return [l.querySelector('b').textContent, l.querySelector('small').textContent.replace(/[()]/g, ''), f.hidden, f.querySelector('input').value === ''] }))
    await photo(p, 'creation-' + affichage + '-' + l); await p.context().close()
  }

  // 2. Attente et refus : un seul envoi à la fois, message d'erreur en bas, nombre inchangé
  remplir()
  const lente = await ouvrir(375, 640, 'playlistAjout', 'nuit', { lent: '500' })
  await lente.evaluate(() => { const b = document.querySelector('[data-evs-ajout-pl="1"]'); b.click(); b.click(); document.querySelector('[data-evs-ajout-pl="2"]').click() }); await lente.waitForTimeout(200)
  verifier('Pendant l\'envoi', ['Ajout à « Essai »…', true], [(await message(lente)).texte, await lente.evaluate(() => document.querySelector('[data-evs-ajout-pl="1"]').classList.contains('evs-attente'))]); await photo(lente, 'attente')
  await attendre(lente, 'Ajouté à'); verifier('Trois appuis rapides : un seul ajout', [['4 morceaux', 'fa-check'], '1 morceau'], [await lire(lente, 1), (await lire(lente, 2))[0]]); await lente.context().close()
  const refus = await ouvrir(375, 640, 'playlistAjout', 'studio', { refus: '1' })
  await refus.click('[data-evs-ajout-pl="1"]'); await attendre(refus, 'Refus'); await refus.waitForTimeout(350)
  verifier('Refus', [{ texte: 'Refus d\'essai', erreur: true, info: false, vu: true, place: true }, false], [await message(refus), await refus.evaluate(() => !!document.querySelector('.evs-attente'))]); await photo(refus, 'refus'); await refus.context().close()

  // 3. Apple Music : « + » d'un titre, la liste des playlists reste ouverte
  for (const [l, h, affichage] of [[640, 660, 'nuit'], [375, 640, 'studio']]) {
    remplir(); const p = await ouvrir(l, h, 'applemusic', affichage)
    await p.click('[data-evs-am-mode="titres"]'); await p.fill('[data-evs-am-texte]', 'essai'); await p.waitForSelector('[data-evs-am-ajout]'); await p.click('[data-evs-am-ajout]'); await p.waitForSelector('[data-evs-am-playlist="2"]')
    const ligne = id => p.evaluate(id => { const x = document.querySelector('[data-evs-am-playlist="' + id + '"]'); return [x.querySelector('.evs-rb-dt').textContent, x.querySelector('.evs-am-signe').className.split(' ')[1]] }, id)
    verifier('Apple Music ' + l + ' : au départ', ['1 morceau', 'fa-plus'], await ligne(2))
    await p.click('[data-evs-am-playlist="2"]'); await attendre(p, 'Ajouté à'); await p.waitForTimeout(350)
    verifier('Apple Music ' + l + ' : nombre, coche, message, vue toujours ouverte', [['2 morceaux', 'fa-check'], { texte: 'Ajouté à « Route » (2 morceaux)', erreur: false, info: false, vu: true, place: true }, true], [await ligne(2), await message(p), await p.isVisible('.evs-am-vue-ajout')])
    await photo(p, 'apple-' + l)
    await p.click('[data-evs-am-playlist="1"]'); await attendre(p, 'Essai » (4'); verifier('Apple Music ' + l + ' : deuxième playlist', '4 morceaux', (await ligne(1))[0])
    // Nouvelle playlist : nom vide sans effet, nom refusé gardé dans le champ, puis créée, placée en tête et cochée ; elle reste ensuite dans la liste
    const vue = '.evs-am-vue-ajout ', champ = vue + '.evs-pl-creer input', n = await p.evaluate(() => document.querySelectorAll('[data-evs-am-playlist]').length)
    verifier('Nouvelle playlist ' + l + ' : première ligne, champ caché', ['Nouvelle playlist de l\'appareil…', false], [await p.textContent(vue + '.evs-rb-liste > :first-child'), await p.isVisible(champ)])
    await p.click(vue + '[data-evs-am-nouvelle]'); verifier('Nouvelle playlist ' + l + ' : champ ouvert, curseur dedans', true, await p.evaluate(s => document.activeElement === document.querySelector(s), champ)); await photo(p, 'nouvelle-champ-' + l)
    await p.click(vue + '[data-evs-am-creer]'); await p.fill(champ, 'a/b'); await p.press(champ, 'Enter'); await attendre(p, 'Nom de playlist refusé'); verifier('Nouvelle playlist ' + l + ' : nom refusé, champ gardé', 'a/b', await p.inputValue(champ))
    await p.fill(champ, 'Soirée d\'été'); if (l > 400) await p.click(vue + '[data-evs-am-creer]'); else await p.press(champ, 'Enter')
    await attendre(p, 'Ajouté à « Soirée d\'été » (1 morceau)'); await p.waitForTimeout(350)
    const neuve = await p.evaluate(() => { const x = document.querySelector('.evs-am-vue-ajout .evs-pl-creer + .evs-rb-st'); return [x.querySelector('.evs-rb-nm').textContent, x.querySelector('.evs-rb-dt').textContent, x.querySelector('.evs-am-signe').className.split(' ')[1], document.querySelectorAll('[data-evs-am-playlist]').length] })
    verifier('Nouvelle playlist ' + l + ' : en tête, cochée, champ refermé', [['Soirée d\'été', '1 morceau', 'fa-check', n + 1], false], [neuve, await p.isVisible(champ)]); await photo(p, 'nouvelle-' + l)
    await p.click(vue + '.evs-pc-retour'); await p.click('[data-evs-am-ajout]'); await p.waitForSelector('[data-evs-am-playlist="2"]'); verifier('Nouvelle playlist ' + l + ' : retrouvée à la réouverture', [1, false], [await p.locator('[data-evs-am-playlist]', { hasText: 'Soirée d\'été' }).count(), await p.isVisible(champ)])
    await p.click('.evs-am-vue-ajout .evs-pc-retour'); verifier('Apple Music ' + l + ' : retour aux titres', true, await p.isVisible('[data-evs-am-ajout]')); await p.context().close()
  }

  // 4. Fenêtre « Playlists » : retrait d'un titre
  remplir(); const pl = await ouvrir(375, 640, 'playlists', 'nuit')
  await pl.click('[data-evs-pl-voir="1"]'); await pl.waitForSelector('[data-evs-pl-retirer]'); await pl.click('[data-evs-pl-retirer]'); await pl.click('.evs-dlg-ok'); await attendre(pl, 'Retiré de'); await pl.waitForTimeout(350)
  verifier('Retrait : message en bas', { texte: 'Retiré de « Essai » (2 morceaux)', erreur: false, info: false, vu: true, place: true }, await message(pl)); await photo(pl, 'retrait')
  await pl.click('.evs-pl-retour'); verifier('Retrait : nombre à jour dans la liste', '2 morceaux', await pl.textContent('[data-evs-valeur="1"] small'))
  verifier('Aucune erreur JavaScript', [], erreurs)
  console.log(ok + ' vérifications bonnes, ' + ko + ' en échec'); await nav.close(); fs.rmSync(ajouts, { force: true }); fs.rmSync(retraits, { force: true }); process.exit(ko ? 1 : 0)
})().catch(e => { console.error(e.message.slice(0, 600)); fs.rmSync(ajouts, { force: true }); fs.rmSync(retraits, { force: true }); process.exit(1) })
