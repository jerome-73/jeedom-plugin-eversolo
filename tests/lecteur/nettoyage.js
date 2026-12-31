/* Configuration du plugin, « Nettoyer les fichiers » : catégories, bouton rouge qui dit ce qu'il efface, confirmation, bilan. Réponses de Jeedom factices ; le PHP est contrôlé par tests/test_sauvegarde.php.
 * Serveur : php -S 127.0.0.1:8082 tests/lecteur/biblio.php ; puis node tests/lecteur/nettoyage.js [dossier des captures] */
const { chromium } = require('playwright'), fs = require('fs'), dossier = process.argv[2]
let bons = 0, echecs = 0
// Compare deux valeurs (nom du contrôle, obtenu, attendu)
const ok = (nom, a, b) => { if (JSON.stringify(a) === JSON.stringify(b)) bons++; else { echecs++; console.log('ECHEC ' + nom + ' : attendu ' + JSON.stringify(b) + ', obtenu ' + JSON.stringify(a)) } }
// Section de la vraie page de configuration
const page = fs.readFileSync(__dirname + '/../../plugin_info/configuration.php', 'utf8'), section = /<fieldset>\s*<legend><i class="fas fa-medkit">[\s\S]*?<\/fieldset>/.exec(page)[0].replace(/<\?php[\s\S]*?\?>/g, '').replace(/{{|}}/g, '')
const ligne = (cle, nombre, octets, taille, noms) => ({ cle, nombre, octets, taille, noms: noms || '' })
const PLEIN = [ligne('anciennes', 9, 1468006, '1,4 Mo'), ligne('favoris', 1, 6144, '6 Ko'), ligne('restes', 0, 0, '1 Ko'), ligne('supprimes', 2, 317440, '310 Ko', 'Eversolo Bureau (DMP-A6)')]
;(async () => {
  const b = await chromium.launch()
  await Promise.all([[1280, 0], [1280, 1], [375, 0]].map(async ([l, sombre]) => {
    const q = l + (sombre ? ' sombre' : ''), c = await b.newContext({ viewport: { width: l, height: 860 }, deviceScaleFactor: 2 }), p = await c.newPage(), erreurs = [], appels = []
    let liste = PLEIN, refuses = 0, nombre = 5, retire = false
    p.setDefaultTimeout(5000); p.on('pageerror', (e) => erreurs.push(e.message))
    await p.route('**/eversolo.ajax.php**', (r) => {
      if (r.request().url().includes('nettoyageZip')) return r.fulfill({ status: 204, body: '' })
      const d = new URLSearchParams(r.request().postData() || ''), cles = (d.get('parties') || '').split(','); let bilan = null
      appels.push(d.get('action') + ' ' + cles.join(','))
      if (d.get('action') === 'nettoyageEffacer') {
        bilan = { effaces: liste.filter((x) => cles.includes(x.cle)).reduce((n, x) => n + x.nombre, 0) - refuses, refuses }
        liste = liste.map((x) => cles.includes(x.cle) ? ligne(x.cle, 0, 0, '1 Ko') : x)
      }
      if (d.get('action') === 'nettoyageTout') return r.fulfill({ json: { state: 'ok', result: { effaces: 42, refuses: 0, apacheRetire: retire, apache: retire ? '' : 'sudo sed -i -E \'s| ws://[0-9.]+:9599||g\' /etc/apache2/conf-available/security.conf && sudo apache2ctl configtest && sudo systemctl reload apache2' } } })
      return r.fulfill({ json: { state: 'ok', result: { bilan, liste, sauvegardes: { nombre, taille: '2,1 Mo' } } } })
    })
    await p.goto('http://127.0.0.1:8082/equipement' + (sombre ? '?sombre=1' : ''))
    await p.evaluate((h) => { document.body.innerHTML = '<form>' + h + '</form>' }, section)
    const photo = async (nom) => { if (dossier) await p.screenshot({ path: dossier + '/nettoyage-' + nom + '-' + l + (sombre ? '-sombre' : '') + '.png' }) }
    const cases = () => p.$$eval('#evs-ed .evs-sg-part input', (x) => x.map((i) => (i.checked ? 1 : 0) + (i.disabled ? ' gris' : '')))
    const bouton = () => p.textContent('#evs-ed .evs-sg-barre .danger')
    ok(q + ' bouton de la page', (await p.textContent('#bt_eversoloNettoyage')).trim(), 'Nettoyer les fichiers')
    await p.click('#bt_eversoloNettoyage'); await p.waitForSelector('.evs-sg-part'); await photo('fenetre')
    ok(q + ' titre', await p.textContent('#evs-ed h2'), 'Nettoyer les fichiers du plugin')
    ok(q + ' cases', await cases(), [1, 1, '0 gris', 0].map(String))
    ok(q + ' textes', await p.$$eval('#evs-ed .evs-sg-part small', (x) => x.map((i) => i.textContent)), ['9 fichiers, 1,4 Mo. Les 3 plus récentes de chaque équipement sont gardées.', '1 fichier, 6 Ko. Équipements qui n\'existent plus dans Jeedom.', 'Aucun fichier', '2 fichiers, 310 Ko\u00a0: Eversolo Bureau (DMP-A6). C\'est peut-être la seule copie de leurs réglages.'])
    ok(q + ' bouton', await bouton(), 'Effacer 10 fichiers (1,4 Mo)')
    ok(q + ' bouton entouré de rouge', await p.$eval('#evs-ed .evs-sg-barre .danger', (x) => { const s = getComputedStyle(x); return [s.borderTopColor, s.borderTopWidth, s.borderLeftColor] }), ['rgb(220, 38, 38)', '2px', 'rgb(220, 38, 38)'])
    ok(q + ' sans débordement', await p.evaluate(() => { const f = document.querySelector('#evs-ed .evs-ed-fen').getBoundingClientRect(); return [document.documentElement.scrollWidth <= innerWidth, Array.from(document.querySelectorAll('#evs-ed .evs-ed-fen *')).filter((x) => { const r = x.getBoundingClientRect(); return r.width && (r.right > f.right + 1 || r.left < f.left - 1) }).length] }), [true, 0])
    await p.check('#evs-ed input[value=supprimes]'); ok(q + ' tout coché', await bouton(), 'Effacer 12 fichiers (1,7 Mo)')
    for (const v of ['supprimes', 'anciennes', 'favoris']) await p.uncheck('#evs-ed input[value=' + v + ']')
    ok(q + ' rien de coché', [await bouton(), await p.isDisabled('#evs-ed .evs-sg-barre .danger')], ['Rien à effacer', true])
    await p.check('#evs-ed input[value=favoris]'); ok(q + ' un seul', await bouton(), 'Effacer 1 fichier (6 Ko)')
    // La question, puis « Annuler » : rien n'est demandé à Jeedom
    await p.click('#evs-ed .evs-sg-barre .danger'); ok(q + ' question', await p.textContent('.evs-dlg-texte'), '1 fichier sera effacé de Jeedom, sans retour possible.'); await photo('question')
    await p.keyboard.press('Escape'); ok(q + ' annulé', [appels, await p.locator('#evs-ed').count()], [['nettoyageListe '], 1])
    await p.click('#evs-ed .evs-sg-barre .danger'); await p.click('.evs-dlg-ok'); await p.waitForFunction(() => /effacé/.test(document.querySelector('#evs-ed .evs-sg-mot').textContent))
    ok(q + ' effacé', [appels[1], await p.textContent('#evs-ed .evs-sg-mot'), await cases(), await bouton()], ['nettoyageEffacer favoris', '1 fichier effacé.', ['1', '0 gris', '0 gris', '0'], 'Effacer 9 fichiers (1,4 Mo)'])
    // Fichier que Jeedom ne peut pas effacer : dit en rouge
    refuses = 2; await p.click('#evs-ed .evs-sg-barre .danger'); await p.click('.evs-dlg-ok'); await p.waitForSelector('#evs-ed .evs-sg-mot.ko')
    ok(q + ' refus', await p.textContent('#evs-ed .evs-sg-mot'), '7 fichiers effacés. 2 fichiers n\'ont pas pu l\'être\u00a0: Jeedom n\'a pas les droits sur le dossier data/eversolo.')
    // Fermetures : Échap, à côté, « Fermer », croix
    await p.keyboard.press('Escape'); ok(q + ' Échap', await p.locator('#evs-ed').count(), 0)
    for (const f of [() => p.mouse.click(3, 850), () => p.click('#evs-ed button:has-text("Fermer")'), () => p.click('#evs-ed-fermer')]) { await p.click('#bt_eversoloNettoyage'); await p.waitForSelector('.evs-sg-part'); await f(); ok(q + ' fermée', await p.locator('#evs-ed').count(), 0) }
    // Tout effacer : le mot exact est demandé
    await p.click('#bt_eversoloNettoyage'); await p.click('.evs-sg-tout button'); await photo('avant')
    ok(q + ' avertissement', [await p.textContent('.evs-ed-aide'), await p.textContent('.evs-sg-zip button')], ['Attention\u00a0: vos 5 sauvegardes seront supprimées aussi, même celles faites à la main. Téléchargez\u2011les d\'abord si vous voulez réinstaller le plugin un jour.', 'Télécharger les 5 sauvegardes (2,1 Mo)'])
    ok(q + ' avertissement sans débordement', await p.evaluate(() => { const f = document.querySelector('#evs-ed .evs-ed-pan').getBoundingClientRect(); return Array.from(document.querySelectorAll('#evs-ed .evs-ed-pan *')).filter((x) => x.getBoundingClientRect().right > f.right + 1).length }), 0)
    await p.click('#evs-ed button:has-text("Retour")'); await p.waitForSelector('.evs-sg-tout'); nombre = 0; await p.click('#evs-ed-fermer'); await p.click('#bt_eversoloNettoyage'); await p.click('.evs-sg-tout button')
    ok(q + ' aucune sauvegarde', [await p.locator('.evs-sg-zip').count(), /aucune sauvegarde/.test(await p.textContent('.evs-ed-aide'))], [0, true])
    nombre = 5; await p.click('#evs-ed button:has-text("Retour")'); await p.waitForSelector('.evs-sg-tout'); await p.waitForTimeout(100); await p.click('.evs-sg-tout button')
    const [zip] = await Promise.all([p.waitForRequest((r) => r.url().includes('action=nettoyageZip')), p.evaluate(() => { document.querySelector('.evs-sg-zip button').click() })]); ok(q + ' ZIP', zip.method(), 'GET')
    await p.click('.evs-sg-barre .danger'); ok(q + ' tout : bouton bloqué', await p.isDisabled('.evs-dlg-ok'), true); await p.fill('.evs-dlg-champ', 'effacer'); ok(q + ' tout : autre mot', await p.isDisabled('.evs-dlg-ok'), true)
    await p.fill('.evs-dlg-champ', 'EFFACER'); await photo('tout'); await p.click('.evs-dlg-ok'); await p.waitForSelector('.evs-sg-fait'); await photo('fait')
    ok(q + ' tout effacé', [appels[appels.length - 1], await p.textContent('.evs-sg-fait'), await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth)], ['nettoyageTout ', '42 fichiers effacés, et le démon est arrêté.', true])
    ok(q + ' commande Apache', await p.locator('.evs-sg-apache code').count(), 1)
    retire = true; await p.click('#evs-ed-fermer'); await p.click('#bt_eversoloNettoyage'); await p.click('.evs-sg-tout button'); await p.click('.evs-sg-barre .danger'); await p.fill('.evs-dlg-champ', 'EFFACER'); await p.click('.evs-dlg-ok'); await p.waitForSelector('.evs-sg-fait')
    ok(q + ' Apache retiré', [await p.textContent('.evs-sg-fait'), await p.locator('.evs-sg-apache').count()], ['42 fichiers effacés, et le démon est arrêté. L\'autorisation de la recopie d\'écran est retirée du serveur web.', 0])
    ok(q + ' aucune erreur', erreurs, []); await c.close()
  }))
  await b.close(); console.log(bons + ' réussis, ' + echecs + ' échec(s)'); process.exit(echecs ? 1 : 0)
})()
