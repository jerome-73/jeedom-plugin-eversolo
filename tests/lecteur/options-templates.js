/* Page de l'équipement, boutons « Options tous templates » et « Options templates avancés » et leurs fenêtres.
 * Serveur : php -S 127.0.0.1:8082 tests/lecteur/biblio.php ; puis node tests/lecteur/options-templates.js [dossier des captures] */
const { chromium } = require('playwright'), dossier = process.argv[2]
let bons = 0, echecs = 0
// Compare deux valeurs (nom du contrôle, obtenu, attendu)
const ok = (nom, a, b) => { if (JSON.stringify(a) === JSON.stringify(b)) bons++; else { echecs++; console.log('ECHEC ' + nom + ' : attendu ' + JSON.stringify(b) + ', obtenu ' + JSON.stringify(a)) } }
const CONFIG = { affichage: 'template', template: 'saphir', variante: 'auto', flechesTemplate: '1', formatBoutons: 'arrondi', formatTuile: 'complete', afficherPochette: '1', libellesHaut: 'jamais', afficheurAnime: 'synchro', animation: 'normal' }
// Charge un équipement comme Jeedom : valeurs des champs, puis printEqLogic
const charger = (p, cfg) => p.evaluate((c) => { Object.keys(c).forEach((k) => { const s = document.querySelector('.eqLogicAttr[data-l2key="' + k + '"]'); if (s) s.value = c[k] }); printEqLogic({ id: 12, configuration: c }); return new Promise((f) => setTimeout(f, 30)) }, cfg)
// Lignes visibles de la page : nom, bouton et résumé
const lignes = (p) => p.evaluate(() => Array.from(document.querySelectorAll('.form-group')).filter((g) => g.offsetHeight).map((g) => g.querySelector('label').textContent.trim()))
const titres = (p) => p.evaluate(() => Array.from(document.querySelectorAll('legend, .evsCategorieTitre')).filter((g) => g.offsetHeight).map((g) => g.textContent.trim()))
const resume = (p, n) => p.textContent('.evsOptionsResume[data-pour="' + n + '"]')
// Lignes de la fenêtre : nom et choix en cours
const fenetre = (p) => p.evaluate(() => Array.from(document.querySelectorAll('#evs-ed .evs-op-ligne')).map((l) => l.querySelector('label').textContent.trim() + ' : ' + l.querySelector('select').selectedOptions[0].textContent))
// Choisit une valeur dans la liste du plugin (champ, texte du choix)
const choisir = async (p, champ, choix) => { await p.click('.evs-ls:has([data-op="' + champ + '"])'); await p.click('.evs-ls-rang:has-text("' + choix + '")') }
const page = (p, k) => p.evaluate((c) => document.querySelector('.eqLogicAttr[data-l2key="' + c + '"]').value, k)

;(async () => {
  const b = await chromium.launch()
  await Promise.all([[1200, 0], [1200, 1], [375, 0]].map(async ([l, sombre]) => {
    const q = l + (sombre ? ' sombre' : ''), c = await b.newContext({ viewport: { width: l, height: 800 }, deviceScaleFactor: dossier ? 2 : 1 }), p = await c.newPage(), erreurs = []
    p.setDefaultTimeout(5000); p.on('pageerror', (e) => erreurs.push(e.message))
    await p.goto('http://127.0.0.1:8082/equipement' + (sombre ? '?sombre=1' : ''))
    // Page : options selon l'affichage ; avec « Standard Jeedom », rien de la tuile, des paroles ni des paramètres expérimentaux (sauf la sauvegarde du plugin), ni du volume (commande « Régler le pas du volume »)
    const BASE = ['Accès aux réglages', 'Liaison réseau', 'Fonctions détectées', 'Affichage', 'Sauvegarder et restaurer'], TOUT = Object.assign({}, CONFIG, { fonduEtat: 'actif', recopieEcran: 'oui', reveilProgressif: 'oui', uniteVolume: 'db' })
    await charger(p, Object.assign({}, TOUT, { affichage: 'standard' })); await p.evaluate(() => document.getElementById('sel_eversoloUniteVolume').dispatchEvent(new Event('change', { bubbles: true })))
    ok(q + ' standard', [await lignes(p), await titres(p)], [BASE, ['Paramètres avancés', 'Mode des réglages', 'Réglages du lecteur et réseau', 'Affichage de la tuile', 'Paramètres avancés expérimentaux', 'Sauvegarde du plugin']])
    ok(q + ' standard : note visible', await p.isVisible('.evsNoteStandard'), true)
    for (const x of ['uniteVolume', 'recopieEcran', 'fonduEtat']) await p.evaluate((k) => document.querySelector('[data-l2key="' + k + '"]').dispatchEvent(new Event('change', { bubbles: true })), x)
    ok(q + ' standard : un champ caché ne fait rien revenir', await lignes(p), BASE)
    await charger(p, Object.assign({}, TOUT, { affichage: 'nuit' })); ok(q + ' nuit', (await lignes(p)).slice(3, 7), ['Affichage', 'Tous les templates', 'Modèle de couleur', 'Barres du navigateur'])
    await charger(p, TOUT); const l1 = await lignes(p); ok(q + ' avancés', l1.slice(3, 8), ['Affichage', 'Tous les templates', 'Templates avancés', 'Éditer et gérer les templates', 'Barres du navigateur'])
    ok(q + ' options revenues, un seul pas de volume', ['Infobulles au doigt', 'Titres affichés par liste', 'Affichage du volume', 'Pas du volume (dB)', 'Pas du volume (%)', 'Paroles de secours (LRCLIB)', 'Mode contrôle karaoké', 'Police des paroles', 'Taille des paroles', 'Fondu de volume', 'Durée du fondu de fin', 'Recopie de l\'écran en direct', 'Recopie : qualité', 'Réveil progressif'].map((x) => l1.indexOf(x) >= 0), [true, true, true, true, false, true, true, true, true, true, true, true, true, true])
    // Passage par la liste « Affichage », sans recharger
    const changer = (v) => p.evaluate((x) => { const s = document.getElementById('sel_eversoloAffichage'); s.value = x; s.dispatchEvent(new Event('change', { bubbles: true })) }, v)
    await changer('standard'); ok(q + ' passage à standard', await lignes(p), BASE)
    if (dossier) await p.screenshot({ path: dossier + '/options-standard-' + l + sombre + '.png' })
    await changer('template'); ok(q + ' retour au template', [await lignes(p), await p.isVisible('.evsNoteStandard')], [l1, false])
    ok(q + ' résumés', [await resume(p, 'tous'), await resume(p, 'avances')], ['Arrondi, tuile complète', 'Saphir, suit le thème Jeedom'])
    ok(q + ' champs tous présents, une seule fois', await p.evaluate((k) => k.map((x) => document.querySelectorAll('.eqLogic .eqLogicAttr[data-l2key="' + x + '"]').length), Object.keys(CONFIG)), Object.keys(CONFIG).map(() => 1))
    ok(q + ' chargement seul : page non marquée modifiée', await p.evaluate(() => !!jeeFrontEnd.modifyWithoutSave), false)
    if (dossier) await p.screenshot({ path: dossier + '/options-page-' + l + sombre + '.png' })
    // Fenêtre « avancés »
    await p.click('[data-evs-options="avances"]')
    ok(q + ' fenêtre avancés, animation cachée si synchronisé', await fenetre(p), ['Template : Saphir (Classique américain)', 'Variante : Suit le thème Jeedom', 'Changement de template : Affiché (flèches et point clair / sombre)', 'Texte des boutons du haut : Jamais (icônes seules)', 'Afficheur (mini vumètre) : Oui, synchronisé sur la musique'])
    ok(q + ' note de l\'afficheur synchronisé', await p.locator('.evs-op-note').count(), 1)
    ok(q + ' ouverture seule : rien de modifié', await p.evaluate(() => !!jeeFrontEnd.modifyWithoutSave), false)
    if (dossier) await p.screenshot({ path: dossier + '/options-avances-' + l + sombre + '.png' })
    await p.click('.evs-ls:has([data-op="template"])')
    if (dossier) await p.screenshot({ path: dossier + '/options-liste-' + l + sombre + '.png' })
    await p.keyboard.press('Escape'); ok(q + ' Échap ferme la liste, pas la fenêtre', [await p.locator('.evs-ls-menu').count(), await p.locator('#evs-ed').count()], [0, 1])
    await choisir(p, 'template', 'Champagne'); await choisir(p, 'variante', 'Toujours clair'); await choisir(p, 'afficheurAnime', 'Oui, animé')
    ok(q + ' animation montrée, note retirée', [(await fenetre(p)).slice(4), await p.locator('.evs-op-note').count()], [['Afficheur (mini vumètre) : Oui, animé (décoratif)', 'Animation (mini vumètre) : Normale'], 0])
    await choisir(p, 'animation', 'Lente')
    ok(q + ' choix rendus à la page', [await page(p, 'template'), await page(p, 'variante'), await page(p, 'afficheurAnime'), await page(p, 'animation')], ['champagne', 'clair', 'anime', 'lente'])
    ok(q + ' page marquée modifiée', await p.evaluate(() => jeeFrontEnd.modifyWithoutSave), true)
    ok(q + ' rien ne dépasse', await p.evaluate(() => { const f = document.querySelector('.evs-ed-pan').getBoundingClientRect(); return Array.from(document.querySelectorAll('.evs-ed-pan *')).filter((x) => { const r = x.getBoundingClientRect(); return r.width && (r.right > f.right || r.left < f.left) }).length + (document.documentElement.scrollWidth > innerWidth ? 100 : 0) }), 0)
    await p.keyboard.press('Escape'); ok(q + ' Échap ferme la fenêtre', await p.locator('#evs-ed').count(), 0)
    ok(q + ' résumé à jour', await resume(p, 'avances'), 'Champagne, toujours clair')
    // Fenêtre « tous » : les choix de pochette suivent le format
    await p.click('[data-evs-options="tous"]'); ok(q + ' fenêtre tous', await fenetre(p), ['Format des boutons : Arrondi', 'Format de la tuile : Tuile complète', 'Afficher la pochette : Oui', 'Pochette et durée en Bluetooth : Non'])
    ok(q + ' format des boutons : note « fenêtres seulement »', await p.locator('.evs-op-note').allTextContents(), ['Fenêtres seulement. Les boutons de la tuile gardent la forme de leur template.'])
    ok(q + ' Bluetooth : « i » complet', await p.evaluate(() => /Deezer.*Entrée Bluetooth/.test(document.querySelector('.evs-op-ligne:has([data-op="pochetteBluetooth"]) .evs-ed-info').getAttribute('data-tip'))), true)
    await choisir(p, 'pochetteBluetooth', 'Oui'); ok(q + ' Bluetooth : choix rendu à la page', await page(p, 'pochetteBluetooth'), 'oui'); await p.keyboard.press('Tab')
    await choisir(p, 'formatTuile', 'Mini-tuile sur mobile'); ok(q + ' pochette selon le format', (await fenetre(p))[2], 'Afficher la pochette : Oui (normal) / Non (mobile)')
    await choisir(p, 'afficherPochette', 'Mini (mobile)'); await choisir(p, 'formatBoutons', 'Rectangulaire')
    ok(q + ' tous : page', [await page(p, 'formatTuile'), await page(p, 'afficherPochette'), await page(p, 'formatBoutons'), await resume(p, 'tous')], ['mini_mobile', '2', 'rectangulaire', 'Rectangulaire, mini-tuile sur mobile seulement'])
    if (dossier) await p.screenshot({ path: dossier + '/options-tous-' + l + sombre + '.png' })
    await p.mouse.click(3, 700); ok(q + ' clic à côté', await p.locator('#evs-ed').count(), 0)
    await p.click('[data-evs-options="tous"]'); await p.click('#evs-ed-fermer'); ok(q + ' croix', await p.locator('#evs-ed').count(), 0)
    // Template supprimé ou renommé dans l'éditeur : liste et résumé suivent
    await p.evaluate(() => { evsTplDefinir('perso', 'Mon essai (à moi) - custom', true); document.querySelector('[data-l2key="template"]').value = 'perso'; evsOptionsResume() })
    ok(q + ' template personnel', await resume(p, 'avances'), 'Mon essai - custom, toujours clair')
    ok(q + ' erreurs', erreurs, []); await c.close()
  }))
  await b.close(); console.log(bons + ' réussis, ' + echecs + ' échec(s)'); process.exit(echecs ? 1 : 0)
})()
