// Listes à choix des fenêtres (desktop/js/eversolo.menus.js) dessinées par le plugin, et champs de saisie aux couleurs de la fenêtre même si Jeedom impose les siennes.
// Prérequis : simulateur 9529, bancs 8082 (biblio.php) et 8083 (reglages/serveur.php) ; usage : node tests/lecteur/menus.js [dossier des captures]
const { chromium } = require('playwright'), dossier = process.argv[2] || ''
// Règles du thème sombre de Jeedom imitées, en plus fort : fond, texte, ombre et contour de tous les champs
const JEEDOM = 'html body#jd input:not([type=range]):not([type=checkbox]), html:root:root:root:root:root:root body input:not([type=range]):not([type=checkbox]), html:root:root:root:root:root:root body select{background-color:#333!important;color:#f0f!important;box-shadow:0 0 3px red!important;border-radius:0!important;border:none!important;outline:none!important}'
let echecs = 0
/** Compare deux valeurs et compte les échecs */
function verifier(nom, attendu, obtenu) { const ok = JSON.stringify(attendu) === JSON.stringify(obtenu); if (!ok) echecs++; console.log((ok ? 'OK    ' : 'ECHEC ') + nom + (ok ? '' : ' : attendu ' + JSON.stringify(attendu) + ', obtenu ' + JSON.stringify(obtenu))) }
;(async () => {
  const b = await chromium.launch(), erreurs = []
  /** Page neuve sous les règles de Jeedom ; @param url adresse, largeur en pixels, options du contexte */
  const page = async (url, largeur = 760, options = {}) => {
    const c = await b.newContext({ viewport: { width: largeur, height: 800 }, deviceScaleFactor: 2, ...options }); await c.addCookies([{ name: 'cle', value: '1', url: 'http://127.0.0.1:8082' }])
    const p = await c.newPage(); p.setDefaultTimeout(6000); p.on('pageerror', e => erreurs.push(e.message)); await p.goto(url); await p.addStyleTag({ content: JEEDOM }); return p
  }
  const lire = p => p.evaluate(() => { const l = document.querySelector('.evs-ls-menu'); return l && [...l.querySelectorAll('.evs-ls-rang')].filter(r => !r.hidden).map(r => (r.getAttribute('aria-selected') === 'true' ? '✓ ' : '') + r.textContent) })
  /** Liste entière dans l'écran, collée au champ, sans défilement en largeur */
  const place = p => p.evaluate(() => { const l = document.querySelector('.evs-ls-menu'), r = l.getBoundingClientRect(), c = document.querySelector('[data-evs-ls-ouvert]').closest('.evs-ls').getBoundingClientRect(), g = l.querySelector('.evs-ls-rangs'); return r.left >= 0 && r.top >= 0 && r.right <= innerWidth && r.bottom <= innerHeight && (Math.abs(r.top - c.bottom - 4) < 1.5 || Math.abs(c.top - r.bottom - 4) < 1.5) && g.scrollWidth <= g.clientWidth })
  const photo = async (p, nom) => { if (dossier) await p.screenshot({ path: dossier + '/' + nom + '.png' }) }

  // Champs de saisie : fond transparent, texte de la fenêtre, dans tous les affichages
  const champs = [['radios', ''], ['podcasts', ''], ['bibliotheque', ''], ['favoris', ''], ['applemusic', ''], ['qobuz', ''], ['deezer', ''], ['soundcloud', '&soundcloud=1'], ['playlistAjout', '&modif=1'], ['recopie', '']]
  await (await page('http://127.0.0.1:8082/?type=radios')).context().close() // le banc recopie le code du plugin au premier appel
  for (const affichage of ['studio', 'nuit&sombre=1', 'standard&sombre=1']) {
    // Pas de recopie de l'écran avec « Standard Jeedom »
    const lus = await Promise.all(champs.filter(c => c[0] !== 'recopie' || !affichage.startsWith('standard')).map(async ([type, plus]) => {
      const p = await page('http://127.0.0.1:8082/?type=' + type + '&affichage=' + affichage + plus)
      const r = await p.evaluate(() => { document.querySelectorAll('.evs-fen [hidden]').forEach(e => { e.hidden = false }); return [...document.querySelectorAll('.evs-fen :is(input[type=text], input[type=search], select)')].map(e => { const s = getComputedStyle(e), f = getComputedStyle(e.closest('.evs-fen')); const cadre = [e, e.parentElement].some(x => { const c = getComputedStyle(x); return parseFloat(c.borderTopWidth) >= 1 && c.borderTopStyle === 'solid' && !/, 0\)$/.test(c.borderTopColor) }); return cadre && s.backgroundColor === 'rgba(0, 0, 0, 0)' && s.boxShadow === 'none' && s.color !== 'rgb(255, 0, 255)' && getComputedStyle(e, '::placeholder').color !== 'rgb(255, 0, 255)' }) })
      await p.context().close(); return [type, r.length > 0, r.every(x => x)]
    }))
    verifier('champs aux couleurs de la fenêtre (' + affichage + ')', [], lus.filter(l => !l[1] || !l[2]))
  }

  // Podcasts : moteur de recherche (copie d'écran)
  for (const [nom, options, largeur, contexte] of [['studio', '&affichage=studio', 760, {}], ['nuit', '&affichage=nuit&sombre=1', 760, {}], ['standard', '&affichage=standard&sombre=1&format=rect', 760, {}], ['tel', '&affichage=studio', 390, { hasTouch: true, isMobile: true }], ['tel320', '&affichage=nuit', 320, { hasTouch: true, isMobile: true }]]) {
    const p = await page('http://127.0.0.1:8082/?type=podcasts' + options, largeur, contexte), appui = contexte.hasTouch ? 'tap' : 'click'
    const cadre = p.locator('.evs-ls:has([data-evs-pc-moteur])')
    await p.evaluate(() => { window.changes = []; document.querySelector('[data-evs-pc-moteur]').addEventListener('change', e => window.changes.push(e.target.value)) })
    await cadre[appui]()
    verifier(nom + ' : moteur, liste du plugin', ['✓ Moteur de podcasts', 'Apple Podcasts', 'Fyyd Podcasts'], await lire(p))
    verifier(nom + ' : liste entière, près du champ', true, await place(p)); await photo(p, 'podcasts-' + nom)
    await p.locator('.evs-ls-rang').nth(1)[appui]()
    verifier(nom + ' : choix rendu au champ', [null, 'apple', ['apple']], [await lire(p), await p.locator('[data-evs-pc-moteur]').inputValue(), await p.evaluate(() => window.changes)])
    await cadre[appui](); await p.locator('.evs-ls-rang').nth(1)[appui]()
    verifier(nom + ' : même choix, rien de relancé', [null, ['apple']], [await lire(p), await p.evaluate(() => window.changes)])
    await p.context().close()
  }

  // Radios : clavier, filtre des pays, appui à côté, Échap
  let p = await page('http://127.0.0.1:8082/?type=radios&affichage=studio'); await p.waitForSelector('.evs-rb-liste > *')
  await p.focus('[data-evs-rb-pays]'); await p.keyboard.press('Space')
  const pays = await lire(p)
  verifier('radios : espace ouvre la liste des pays', [true, '✓ Tous les pays', true], [pays.length > 15, pays[0], await place(p)]); await photo(p, 'radios-pays')
  await p.keyboard.type('bresil'); await p.waitForTimeout(100)
  const filtres = await lire(p)
  verifier('radios : filtre sans accent', true, filtres.length > 0 && filtres.length < 3 && /^Brésil/.test(filtres[0]))
  await p.keyboard.type('zzz'); verifier('radios : aucun pays', [[], false], [await lire(p), await p.locator('.evs-ls-vide').evaluate(e => e.hidden)])
  await p.keyboard.press('Escape'); verifier('radios : Échap ferme la liste, le champ garde le clavier', [null, true], [await lire(p), await p.evaluate(() => document.activeElement.hasAttribute('data-evs-rb-pays'))])
  await p.keyboard.press('ArrowDown'); await p.keyboard.type('france'); await p.keyboard.press('Enter'); await p.waitForTimeout(300)
  verifier('radios : Entrée choisit et lance la recherche par pays', ['FR', 'true'], [await p.locator('[data-evs-rb-pays]').inputValue(), await p.locator('[data-evs-rb-mode="filtre"]').getAttribute('aria-pressed')])
  await p.locator('.evs-ls:has([data-evs-rb-style])').click(); const styles = (await lire(p)).length
  await p.locator('[data-evs-rb-mode="top"]').click({ force: true })
  verifier('radios : appui à côté, la liste se ferme et rien d\'autre ne part', [true, null, 'false'], [styles > 1, await lire(p), await p.locator('[data-evs-rb-mode="top"]').getAttribute('aria-pressed')])
  await p.context().close()

  // Profil DSP : préréglage et type de filtre, dans la fenêtre d'édition
  for (const [nom, plus, largeur] of [['ordinateur', '', 1000], ['téléphone', '&largeur=tel', 390]]) {
    p = await page('http://127.0.0.1:8083/?cas=std&mode=tpl&niveau=1' + plus, largeur)
    await p.click('[data-evs-onglet="dsp"]'); await p.click('.evs-reg-modifier'); await p.locator('[data-evs-panneau="dsp"] [data-evs-pact="regler"]').first().click(); await p.waitForSelector('.evs-reg-ed-svg')
    await p.locator('.evs-reg-ed [data-evs-g="enableEQ"]').check()
    const type = p.locator('.evs-reg-ed-pan:not([hidden]) .evs-ls'); await type.scrollIntoViewIfNeeded(); await type.click()
    const filtresDsp = await lire(p); verifier(nom + ' : types de filtre', [14, 1, true], [filtresDsp.length, filtresDsp.filter(x => /^✓/.test(x)).length, await place(p)]); await photo(p, 'filtre-' + largeur)
    const avant = await p.locator('polyline.evs-reg-ed-ap').getAttribute('points')
    await p.locator('.evs-ls-rang', { hasText: 'LP' }).first().click(); await p.waitForTimeout(150)
    verifier(nom + ' : la courbe suit le filtre choisi', true, avant !== await p.locator('polyline.evs-reg-ed-ap').getAttribute('points'))
    await p.locator('.evs-reg-ed-preset .evs-ls').click(); verifier(nom + ' : préréglages du lecteur', [true, true], [(await lire(p)).length > 10, await place(p)]); await photo(p, 'preset-' + largeur)
    await p.context().close()
  }
  // Nouveau profil DSP et égaliseur : contour du champ net, même quand Jeedom retire celui des champs
  for (const onglet of ['dsp', 'egaliseur']) for (const mode of ['tpl', 'standard']) {
    p = await page('http://127.0.0.1:8083/?cas=std&niveau=2&mode=' + mode, 1000)
    await p.click('[data-evs-onglet="' + onglet + '"]'); await p.click('.evs-reg-modifier'); await p.locator('[data-evs-panneau="' + onglet + '"] .evs-reg-pnouveau button').first().click()
    const champ = p.locator('.evs-dlg-champ'); await champ.waitFor()
    verifier('nouveau profil (' + onglet + ', ' + mode + ') : contour du champ', ['2px', 'solid', true], await champ.evaluate(e => { const c = getComputedStyle(e); return [c.borderTopWidth, c.borderTopStyle, c.borderTopColor !== c.backgroundColor && !/, 0\)$/.test(c.borderTopColor)] }))
    await p.context().close()
  }
  verifier('aucune erreur de script', [], erreurs)
  await b.close(); console.log(echecs ? echecs + ' échec(s)' : 'Tous les contrôles passés'); process.exit(echecs ? 1 : 0)
})()
