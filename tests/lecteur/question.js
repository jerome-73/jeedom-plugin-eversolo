// Questions du plugin (desktop/js/eversolo.question.js) à la place des messages du navigateur : style sonore, retrait d'un titre de playlist, flux à risque, page de configuration.
// Prérequis : simulateur 9529, bancs 8082 (biblio.php) et 8092 (style-sonore.php) ; usage : node tests/lecteur/question.js
const { chromium } = require('playwright'), fs = require('fs'), R = __dirname + '/../../'
let echecs = 0
/** Compare deux valeurs et compte les échecs */
function verifier(nom, attendu, obtenu) { const ok = JSON.stringify(attendu) === JSON.stringify(obtenu); if (!ok) echecs++; console.log((ok ? 'OK    ' : 'ECHEC ') + nom + (ok ? '' : ' : attendu ' + JSON.stringify(attendu) + ', obtenu ' + JSON.stringify(obtenu))) }
;(async () => {
  const b = await chromium.launch(), c = await b.newContext({ viewport: { width: 760, height: 900 } }), natifs = [], erreurs = []
  await c.addCookies([{ name: 'cle', value: '1', url: 'http://127.0.0.1:8082' }])
  /** Page neuve : note les messages natifs du navigateur, les erreurs et les actions envoyées au plugin */
  const page = async url => {
    const p = await c.newPage(); p.setDefaultTimeout(8000); p.actions = []
    p.on('dialog', d => { natifs.push(d.message()); d.dismiss() }); p.on('pageerror', e => erreurs.push(e.message))
    p.on('request', q => { const a = new URLSearchParams(q.postData() || '').get('action'); if (a) p.actions.push(a) })
    if (url) await p.goto(url)
    return p
  }
  /** Texte et boutons de la question affichée ; null s'il n'y en a pas */
  const lire = p => p.evaluate(() => { const d = document.querySelector('.evs-dlg'); return d && [d.querySelector('.evs-dlg-titre').textContent, [...d.querySelectorAll('.evs-dlg-choix button')].map(x => x.textContent)] })
  const nombre = (p, action) => p.actions.filter(a => a === action).length

  // Style sonore : « Réinitialiser cette sortie »
  let p = await page('http://127.0.0.1:8092/?affichage=studio&couleur=foret&l=760')
  await p.click('[data-evs-onglet="style"]'); await p.click('.evs-reg-modifier'); await p.waitForFunction(() => !document.querySelector('.evs-st-reinit').disabled)
  await p.click('.evs-st-reinit')
  verifier('style sonore : question et gros boutons', ['Réinitialiser cette sortie', ['Réinitialiser', 'Annuler']], await lire(p))
  verifier('gros boutons : 72 px de haut, angles de 12 px, même largeur', true, await p.evaluate(() => { const [x, y] = [...document.querySelectorAll('.evs-dlg-choix button')], t = e => [e.offsetHeight, e.offsetWidth, getComputedStyle(e).borderRadius].join(); return t(x) === t(y) && x.offsetHeight === 72 && getComputedStyle(x).borderRadius === '12px' }))
  await p.click('.evs-dlg-non'); await p.waitForTimeout(200)
  verifier('style sonore : Annuler n\'envoie rien', [null, 0], [await lire(p), nombre(p, 'styleSonoreReinit')])
  await p.click('.evs-st-reinit'); await p.click('.evs-dlg-ok'); await p.waitForTimeout(400)
  verifier('style sonore : Réinitialiser envoie une fois', [null, 1], [await lire(p), nombre(p, 'styleSonoreReinit')])
  await p.close()

  // Playlists : retrait d'un titre
  p = await page('http://127.0.0.1:8082/?type=playlists&modif=1'); await p.click('[data-evs-pl-voir]'); await p.waitForSelector('[data-evs-pl-retirer]')
  await p.locator('[data-evs-pl-retirer]').first().click()
  const texte = await p.textContent('.evs-dlg-texte')
  verifier('playlist : question avec le nom du titre et de la playlist', [['Retirer de la playlist', ['Retirer', 'Annuler']], true, false], [await lire(p), /^Retirer « .+ » de la playlist « .+ » \?$/.test(texte), /%/.test(texte)])
  await p.mouse.click(5, 5); await p.waitForTimeout(200)
  verifier('playlist : un appui à côté annule', [null, 0], [await lire(p), nombre(p, 'playlistRetirer')])
  await p.locator('[data-evs-pl-retirer]').first().click(); await p.click('.evs-dlg-ok'); await p.waitForTimeout(400)
  verifier('playlist : Retirer envoie une fois', 1, nombre(p, 'playlistRetirer'))
  await p.close()

  // Radios : flux à risque
  p = await page('http://127.0.0.1:8082/?type=radios'); await p.waitForSelector('.evs-rb-st[data-evs-rb-id]')
  const ligne = await p.evaluate(() => { const l = document.querySelector('.evs-rb-st[data-evs-rb-id]'); l.setAttribute('data-evs-rb-risque', '1'); l.id = 'essaiRisque'; return l.className })
  verifier('radios : une station affichée', true, ligne !== '')
  if (ligne !== '') {
    await p.click('#essaiRisque'); await p.waitForTimeout(150)
    verifier('radios : question avant un flux à risque', ['Flux à risque', ['Lire quand même', 'Annuler']], await lire(p))
    await p.click('.evs-dlg-non').catch(() => {})
  }
  await p.close()

  // Page de configuration : question seule, clavier, champ et texte attendu
  p = await page(); await p.setContent('<!DOCTYPE html><html><body data-theme="core2019_Dark"><button id="d">Départ</button></body></html>')
  await p.addStyleTag({ content: fs.readFileSync(R + 'core/template/eversolo.boutons.css', 'utf8') }); await p.addScriptTag({ path: R + 'desktop/js/eversolo.echap.js' }); await p.addScriptTag({ path: R + 'desktop/js/eversolo.question.js' })
  const demander = o => p.evaluate(o => { window.reponse = 'attente'; document.getElementById('d').focus(); window.eversoloDemander(o).then(r => { window.reponse = r }) }, o)
  const reponse = async () => { await p.waitForTimeout(50); return p.evaluate(() => [window.reponse, document.querySelectorAll('.evs-dlg, .evs-modale-std').length, document.activeElement.id]) }
  await demander({ titre: 'T', texte: '<b>brut</b>' })
  verifier('page de configuration : texte brut, thème sombre, Annuler prêt', ['<b>brut</b>', true, 'Annuler'], await p.evaluate(() => [document.querySelector('.evs-dlg-texte').textContent, document.querySelector('.evs-dlg').classList.contains('evs-dlg-sombre'), document.activeElement.textContent]))
  await p.keyboard.press('Escape'); verifier('Échap : annule, rend la main au bouton de départ', [null, 0, 'd'], await reponse())
  await demander({ texte: 'Q' }); await p.keyboard.press('Tab'); await p.keyboard.press('Enter'); verifier('Tab puis Entrée : valide', [true, 0, 'd'], await reponse())
  await demander({ texte: 'Nom', saisie: '', attendu: 'Salon' }); await p.keyboard.type('Salo')
  const avant = await p.isDisabled('.evs-dlg-ok'); await p.keyboard.press('Enter'); const encore = (await reponse())[0]; await p.keyboard.type('n')
  verifier('nom à retaper : bouton actif seulement quand il est exact', [true, 'attente', false], [avant, encore, await p.isDisabled('.evs-dlg-ok')])
  await p.keyboard.press('Enter'); verifier('nom exact : Entrée valide', ['Salon', 0, 'd'], await reponse())
  await demander({ titre: 'Info', texte: 'Message', info: true }); verifier('message seul : un bouton « Fermer »', ['Info', ['Fermer']], await lire(p))
  for (const w of [390, 320]) { await p.setViewportSize({ width: w, height: 600 }); verifier('question : tient dans ' + w + ' px', true, await p.evaluate(() => [...document.querySelectorAll('.evs-dlg *')].every(e => { const r = e.getBoundingClientRect(); return r.left >= 0 && r.right <= innerWidth }))) }
  verifier('aucun message natif du navigateur', [], natifs); verifier('aucune erreur de page', [], erreurs)
  await b.close(); console.log(echecs ? echecs + ' échec(s)' : 'Aucun échec'); process.exit(echecs ? 1 : 0)
})()
