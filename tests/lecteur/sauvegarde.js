/* Page de l'équipement, « Sauvegarde du plugin » : fenêtre des sauvegardes (créer, télécharger, restaurer, supprimer, prendre un fichier). Réponses de Jeedom factices ; la classe PHP est essayée par test_sauvegarde.php.
 * Serveur : php -S 127.0.0.1:8082 tests/lecteur/biblio.php ; puis node tests/lecteur/sauvegarde.js [dossier des captures] */
const { chromium } = require('playwright'), dossier = process.argv[2]
let bons = 0, echecs = 0
// Compare deux valeurs (nom du contrôle, obtenu, attendu)
const ok = (nom, a, b) => { if (JSON.stringify(a) === JSON.stringify(b)) bons++; else { echecs++; console.log('ECHEC ' + nom + ' : attendu ' + JSON.stringify(b) + ', obtenu ' + JSON.stringify(a)) } }
const LISTE = [
  { nom: 'eversolo-20261230-164012-m-0a1b2c3d4e5f.json', le: '30/12/2026 à 16:40', taille: '412 Ko', motif: '', equipements: 'Eversolo Salon (DMP-A10), Eversolo Bureau (DMP-A6)' },
  { nom: 'eversolo-20261221-090500-r-0a1b2c3d4e5e.json', le: '21/12/2026 à 09:05', taille: '398 Ko', motif: 'avant une restauration' },
  { nom: 'eversolo-20261130-221000-s-0a1b2c3d4e5d.json', le: '30/11/2026 à 22:10', taille: '1,2 Mo', motif: 'avant la suppression d\'un équipement : Eversolo Bureau (DMP-A6)', equipements: 'Eversolo Salon (DMP-A10), Eversolo Bureau (DMP-A6)' }]
const PARTIES = [['options', 'Options de l\'équipement', 'Affichage, volume, fondu, paroles, taille de la tuile et services affichés', true], ['reveil', 'Réveil', '07:00, lun. mar. mer. jeu. ven. ; Playlist : Matin doux ; volume de −50 dB à −35 dB en 10 min ; scénario [Maison][Réveil][Allumer l’ampli], 60 s avant la musique', true],
  ['favoris', 'Favoris de streaming', '37 titres, ajoutés à ceux déjà présents', true], ['templates', 'Templates personnels', 'Aucun template dans cette sauvegarde', false], ['caches', 'Caches', 'Paroles : 120, pochettes : 8, numéros de titres et d\'albums : 340', true]]
  .map((p) => ({ cle: p[0], nom: p[1], detail: p[2], possible: p[3] }))
const RENDU = [{ genre: 'ok', texte: 'Options et services affichés remis' }, { genre: 'info', texte: 'Scénario du réveil à choisir de nouveau : il n\'existe plus dans Jeedom' }, { genre: 'ok', texte: 'Favoris ajoutés : 37' }]

;(async () => {
  const b = await chromium.launch()
  await Promise.all([[1280, 0], [1280, 1], [375, 0]].map(async ([l, sombre]) => {
    const q = l + (sombre ? ' sombre' : ''), c = await b.newContext({ viewport: { width: l, height: 860 }, deviceScaleFactor: dossier ? 2 : 1 }), p = await c.newPage(), erreurs = [], appels = []
    let liste = LISTE.slice(1), panne = ''
    p.setDefaultTimeout(5000); p.on('pageerror', (e) => erreurs.push(e.message))
    await p.route('**/eversolo.ajax.php**', async (r) => {
      const corps = r.request().postData() || '', fichier = /name="action"\r\n\r\n(\w+)/.exec(corps), d = new URLSearchParams(fichier ? '' : corps), action = fichier ? fichier[1] : d.get('action')
      appels.push(action + (d.get('parties') ? ' ' + d.get('parties') + ' rang ' + d.get('rang') : '') + (d.get('nom') ? ' ' + d.get('nom').slice(9, 17) : ''))
      if (panne === 500) return r.fulfill({ status: 500, body: '' })
      if (panne) return r.fulfill({ json: { state: 'error', result: panne } })
      if (action === 'sauvegardeCreer') liste = LISTE
      if (action === 'sauvegardeSupprimer') liste = liste.filter((s) => s.nom !== d.get('nom'))
      const reponses = { sauvegardeContenu: { date: '30/12/2026 à 16:40', plugin: '0.2.13', ip: '10.0.0.9', rang: Number(d.get('rang') || 0), lecteurs: ['Eversolo Salon (DMP-A10)', 'Eversolo Bureau (DMP-A6)'], parties: PARTIES }, sauvegardeRestaurer: RENDU, sauvegardeLecteur: { etat: d.get('ip') === '10.0.0.9' ? (d.get('rang') === '1' ? 'absent' : 'meme') : 'autre', modele: 'DMP-A10', nom: '' }, scanReseau: [{ ip: '10.0.0.20', modele: 'DMP-A10', deja: '' }, { ip: '10.0.0.30', modele: 'DMP-A6', deja: '[Salon][Autre]' }] }
      return r.fulfill({ json: { state: 'ok', result: reponses[action] || { nom: liste[0] ? liste[0].nom : '', liste } } })
    })
    await p.goto('http://127.0.0.1:8082/equipement' + (sombre ? '?sombre=1' : ''))
    await p.evaluate(() => { document.getElementById('sel_eversoloAffichage').value = 'template'; printEqLogic({ id: 12, configuration: { affichage: 'template', template: 'saphir', fonduEtat: 'cache', recopieEcran: 'non', reveilProgressif: 'oui' } }); return new Promise((f) => setTimeout(f, 60)) })
    // Règles de Bootstrap, présentes sur la vraie page de Jeedom : elles montraient le champ de fichier caché
    await p.addStyleTag({ content: process.env.BOOTSTRAP ? require('fs').readFileSync(process.env.BOOTSTRAP, 'utf8') : 'input[type=file]{display:block}label{display:inline-block;max-width:100%;margin-bottom:5px;font-weight:700}.info{color:#4a6ea9!important}.ok{color:#2e7d32!important}' })
    const vues = () => p.evaluate(() => Array.from(document.querySelectorAll('#evs-ed .evs-sg-ligne')).map((x) => x.querySelector('.evs-sg-nom').textContent + (x.classList.contains('neuve') ? ' *' : '')))
    const photo = async (nom) => { if (dossier) await p.screenshot({ path: dossier + '/sauvegarde-' + nom + '-' + l + (sombre ? '-sombre' : '') + '.png' }) }
    const deborde = () => p.evaluate(() => { const f = document.querySelector('#evs-ed .evs-ed-fen').getBoundingClientRect(); return Array.from(document.querySelectorAll('#evs-ed .evs-ed-fen *')).filter((x) => x.offsetWidth && (x.getBoundingClientRect().right > f.right + 1 || x.getBoundingClientRect().left < f.left - 1)).map((x) => x.className) })
    // Boutons de la page
    await p.locator('[data-evs-sauvegarde]').scrollIntoViewIfNeeded()
    ok(q + ' boutons', await p.locator('[data-evs-sauvegarde]').allInnerTexts().then((t) => t.map((x) => x.trim())), ['Gérer les sauvegardes'])
    await photo('page')
    // Équipement pas encore enregistré
    await p.evaluate(() => { $.fn.showAlert = function (o) { window.alerte = o.message }; document.querySelector('.eqLogicAttr[data-l1key=id]').value = '' })
    await p.click('[data-evs-sauvegarde="liste"]'); ok(q + ' sans équipement', [await p.evaluate(() => window.alerte), await p.locator('#evs-ed').count()], ['Enregistrez d\'abord l\'équipement.', 0])
    await p.evaluate(() => { document.querySelector('.eqLogicAttr[data-l1key=id]').value = '12' })
    // Liste, puis création
    await p.click('[data-evs-sauvegarde="liste"]'); await p.waitForSelector('.evs-sg-ligne'); ok(q + ' liste', await vues(), ['21/12/2026 à 09:05398 Ko · avant une restauration', '30/11/2026 à 22:10Eversolo Salon (DMP-A10), Eversolo Bureau (DMP-A6)1,2 Mo · avant la suppression d\'un équipement : Eversolo Bureau (DMP-A6)'])
    await p.keyboard.press('Escape'); ok(q + ' Échap ferme', await p.locator('#evs-ed').count(), 0); await p.click('[data-evs-sauvegarde]'); await p.waitForSelector('.evs-sg-ligne')
    await p.evaluate(() => { window.modifyWithoutSave = true }); await p.click('#evs-ed button:has-text("Créer une sauvegarde")'); await p.waitForSelector('.evs-sg-ligne.neuve')
    ok(q + ' création', [(await vues())[0], await p.textContent('.evs-sg-mot')], ['30/12/2026 à 16:40Eversolo Salon (DMP-A10), Eversolo Bureau (DMP-A6)412 Ko *', 'Sauvegarde faite. Les changements de cette page qui ne sont pas encore enregistrés n\'y sont pas.'])
    ok(q + ' liste sans débordement', await deborde(), []); await photo('liste')
    ok(q + ' champ de fichier caché', await p.isVisible('#evs-sg-fichier'), false)
    // Erreur du serveur : son numéro et où regarder, la liste reste
    panne = 500; await p.click('#evs-ed button:has-text("Créer une sauvegarde")'); await p.waitForSelector('.evs-sg-mot.ko'); ok(q + ' erreur du serveur', [await p.textContent('.evs-sg-mot'), (await vues()).length], ['Jeedom a renvoyé une erreur (500). Voir le menu Analyse, Logs, « http.error ».', 3]); panne = ''
    // Suppression : question du plugin, « Annuler » ne fait rien
    await p.click('.evs-sg-ligne:nth-child(3) [aria-label="Supprimer"]'); await p.click('.evs-dlg-non'); ok(q + ' suppression annulée', (await vues()).length, 3)
    await p.click('.evs-sg-ligne:nth-child(3) [aria-label="Supprimer"]'); await p.click('.evs-dlg-ok'); await p.waitForFunction(() => document.querySelectorAll('.evs-sg-ligne').length === 2); ok(q + ' supprimée', await p.textContent('.evs-sg-mot'), 'Sauvegarde supprimée.')
    // Téléchargement : adresse du fichier choisi
    const [demande] = await Promise.all([p.waitForRequest((r) => r.url().includes('sauvegardeTelecharger')), p.evaluate(() => { const f = document.createElement('iframe'); f.name = 'essai'; document.body.append(f); const h = window.location.href; void h; document.querySelector('.evs-sg-ligne [aria-label="Télécharger"]').click() })])
    ok(q + ' téléchargement', demande.url().split('?')[1], 'action=sauvegardeTelecharger&nom=' + LISTE[0].nom)
    await p.goto('http://127.0.0.1:8082/equipement' + (sombre ? '?sombre=1' : '')); await p.evaluate(() => { printEqLogic({ id: 12, configuration: { affichage: 'template' } }); document.querySelector('.eqLogicAttr[data-l1key=id]').value = '12' })
    // Fichier de l'ordinateur : refusé puis pris, et suite directe vers le choix
    await p.click('[data-evs-sauvegarde="liste"]'); await p.waitForSelector('.evs-sg-ligne'); panne = 'Ce fichier n\'est pas une sauvegarde du plugin Eversolo, ou il est abîmé.'
    await p.setInputFiles('#evs-sg-fichier', { name: 'essai.json', mimeType: 'application/json', buffer: Buffer.from('{}') }); await p.waitForSelector('.evs-sg-mot.ko')
    ok(q + ' fichier refusé', [await p.textContent('.evs-sg-mot'), (await vues()).length, await p.locator('#evs-ed button:disabled').count()], [panne, 2, 0]); panne = ''
    await p.setInputFiles('#evs-sg-fichier', { name: 'essai.json', mimeType: 'application/json', buffer: Buffer.from('{}') }); await p.waitForSelector('.evs-sg-parts .evs-sg-part')
    // Choix de ce que l'on remet
    ok(q + ' choix', await p.evaluate(() => Array.from(document.querySelectorAll('.evs-sg-parts input')).map((x) => x.value + (x.checked ? '+' : '') + (x.disabled ? '!' : ''))), ['options+', 'reveil+', 'favoris+', 'templates!', 'caches+'])
    await p.waitForSelector('.evs-sg-etat.bon'); ok(q + ' même lecteur', await p.isVisible('#evs-sg-forcer'), false); ok(q + ' choix sans débordement', await deborde(), []); await photo('choix')
    await p.click('.evs-ls:has(#evs-sg-lecteur)'); await p.click('.evs-ls-rang:has-text("Bureau")'); await p.waitForFunction(() => document.getElementById('evs-sg-lecteur').value === '1')
    const etat = (t) => p.waitForFunction((x) => document.querySelector('.evs-sg-etat').textContent.includes(x), t)
    await etat('Aucun lecteur ne répond'); await photo('absent'); await p.click('#evs-ed button:has-text("Chercher")'); await etat('Touchez'); ok(q + ' lecteurs trouvés', await p.locator('.evs-sg-trouves button').allInnerTexts(), ['DMP-A10 (10.0.0.20)'])
    await p.click('.evs-sg-trouves button'); await etat('pas le lecteur'); ok(q + ' autre appareil', [await p.inputValue('#evs-sg-ip'), await p.isVisible('#evs-sg-forcer'), await deborde()], ['10.0.0.20', true, []])
    for (const x of ['options', 'reveil', 'favoris', 'caches']) await p.uncheck('.evs-sg-part input[value="' + x + '"]')
    await p.click('#evs-ed button:has-text("Restaurer")'); ok(q + ' forcer demandé', await p.textContent('.evs-sg-mot.ko'), 'Ce lecteur n\'est pas celui de la sauvegarde\u00a0: cochez «\u00a0Forcer sur ce nouveau lecteur\u00a0».')
    await p.check('#evs-sg-forcer'); await p.click('#evs-ed button:has-text("Restaurer")'); ok(q + ' rien de choisi', await p.textContent('.evs-sg-mot.ko'), 'Choisissez au moins une partie à remettre.'); await p.uncheck('#evs-sg-forcer')
    ok(q + ' forcer à cocher', [await p.locator('#evs-sg-forcer').isChecked(), appels.filter((a) => a.startsWith('sauvegardeRestaurer')).length], [false, 0]); await p.check('#evs-sg-forcer')
    await p.check('.evs-sg-part input[value="options"]'); await p.check('.evs-sg-part input[value="favoris"]'); await photo('autre'); await p.click('#evs-ed button:has-text("Restaurer")'); await p.waitForSelector('.evs-sg-rendu')
    ok(q + ' demande envoyée', appels[appels.length - 1], 'sauvegardeRestaurer options,favoris rang 1 20261230')
    ok(q + ' compte rendu', await p.evaluate(() => Array.from(document.querySelectorAll('.evs-sg-rendu li')).map((x) => x.className + ' ' + x.textContent)), RENDU.map((r) => 'evs-sg-' + r.genre + ' ' + r.texte)); await photo('rendu')
    ok(q + ' rappel sous le premier bandeau', await p.locator('#evs-ed .evs-ed-aide').allInnerTexts().then((t) => [t.length, /objet parent.*Activer.*Visible/.test(t[1])]), [2, true]); ok(q + ' compte rendu sans débordement', await deborde(), [])
    // Jeedom colore les classes « info » et « ok » : le texte du compte rendu reste foncé
    ok(q + ' texte du compte rendu', await p.evaluate(() => [...new Set(Array.from(document.querySelectorAll('.evs-sg-rendu li')).map((x) => getComputedStyle(x).color))]), ['rgb(31, 41, 55)'])
    await Promise.all([p.waitForURL('**/index.php?v=d&m=eversolo&p=eversolo&id=12'), p.click('#evs-ed button:has-text("Fermer")')]); ok(q + ' page rechargée', true, true)
    ok(q + ' erreurs de script', erreurs, [])
    await c.close()
  }))
  await b.close()
  console.log(bons + ' contrôles réussis' + (echecs ? ', ' + echecs + ' échecs' : '')); process.exit(echecs ? 1 : 0)
})()
