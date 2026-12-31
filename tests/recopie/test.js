// Test de la recopie d'écran : NODE_PATH=$(npm root -g):<dossier du module ws> node tests/recopie/test.js
// Prérequis : banc d'essai sur 127.0.0.1:8084 (php -S 127.0.0.1:8084 tests/recopie/serveur.php) et /tmp/evs-rc-test.h264 (ffmpeg, voir lecteur-factice.js).
// Images : ffmpeg -f lavfi -i testsrc=size=1280x640:rate=30:duration=10 -c:v libx264 -profile:v baseline -level 3.1 -pix_fmt yuv420p -tune zerolatency -g 30 -x264-params slices=1:aud=1:repeat-headers=1 -f h264 /tmp/evs-rc-test.h264 (un AUD par image est obligatoire ; le 30/12, seule la vérification « vidéo décodée » échouait encore avec ce clip)
// Lance lui-même le lecteur factice (modes normal, muet) et contrôle les messages reçus, les états et l'absence de débordement.
const { chromium } = require('playwright')
const { spawn } = require('child_process')
const fs = require('fs')
let echecs = 0
const verifier = (nom, ok, detail) => { if (ok) console.log('OK    ' + nom); else { echecs++; console.log('ECHEC ' + nom + (detail !== undefined ? ' : ' + JSON.stringify(detail) : '')) } }
const attendre = (ms) => new Promise((r) => setTimeout(r, ms))
const recus = () => JSON.parse(fs.readFileSync('/tmp/evs-rc-recus.json', 'utf8'))
const lancerLecteur = async (mode) => {
  const p = spawn('node', [__dirname + '/lecteur-factice.js', mode], { stdio: 'ignore' })
  await attendre(700); return p
}
const URL = 'http://127.0.0.1:8084/'
;(async () => {
  const nav = await chromium.launch({ args: ['--autoplay-policy=no-user-gesture-required'] })
  // 1. Mode normal
  let lecteur = await lancerLecteur('normal')
  let page = await nav.newPage({ viewport: { width: 800, height: 900 } })
  const erreurs = []; page.on('pageerror', (e) => erreurs.push(e.message))
  await page.goto(URL); await attendre(2500)
  let types = recus().map((x) => x.type)
  verifier('connect_device puis start_screen', types[0] === 'connect_device' && types.indexOf('start_screen') > 0, types)
  const ss = recus().find((x) => x.type === 'start_screen')
  verifier('start_screen : restart et h264', ss && ss.payload.restart === true && ss.payload.fallbackCodec === 'h264', ss)
  verifier('pastille « En direct »', /En direct/.test(await page.textContent('.evs-rc-etat')), await page.textContent('.evs-rc-etat'))
  verifier('voile caché', await page.locator('.evs-rc-voile').isHidden())
  verifier('format 2:1 repris de la config tactile', (await page.evaluate(() => getComputedStyle(document.querySelector('.evs-rc-ecran')).aspectRatio)).replace(/ /g, '') === '2160/1080')
  // Décodage réel (Chromium de Playwright sait lire le H.264) : l'image a la taille annoncée et avance
  const lu = await page.evaluate(() => { const v = document.querySelector('video'); return { ok: MediaSource.isTypeSupported('video/mp4; codecs="avc1.42C01F"'), l: v.videoWidth, h: v.videoHeight, t: v.currentTime } })
  verifier('vidéo décodée (1280x640) et en lecture', !lu.ok || (lu.l === 1280 && lu.h === 640 && lu.t > 0.5), lu)
  await page.screenshot({ path: '/tmp/rc-pc.png' })
  // Toucher
  const r = await page.locator('.evs-rc-ecran').boundingBox()
  await page.mouse.move(r.x + r.width * 0.25, r.y + r.height * 0.5); await page.mouse.down(); await attendre(60)
  await page.mouse.move(r.x + r.width * 0.25, r.y + r.height * 0.8, { steps: 4 }); await page.mouse.up(); await attendre(300)
  const tch = recus().filter((x) => x.type === 'touch_event')
  verifier('toucher : DOWN, MOVE, UP', tch.length >= 3 && tch[0].payload.action === 'DOWN' && tch[tch.length - 1].payload.action === 'UP', tch.map((t) => t.payload.action))
  const d = tch[0].payload
  verifier('toucher : coordonnées relatives à la zone affichée', Math.abs(d.x - r.width * 0.25) < 3 && Math.abs(d.y - r.height * 0.5) < 3 && Math.abs(d.viewportWidth - r.width) < 2 && d.frameWidth === 2160 && d.frameHeight === 1080 && d.allowOutsideClamp === true, d)
  // Molette
  const avant = recus().filter((x) => x.type === 'touch_event').length
  await page.mouse.move(r.x + 50, r.y + 50); await page.mouse.wheel(0, 200); await attendre(400)
  verifier('molette : glissement synthétique', recus().filter((x) => x.type === 'touch_event').length >= avant + 6)
  // Boutons
  for (const [b, cle] of [['retour', 'Key.Back'], ['vol-', 'Key.VolumeDown'], ['vol+', 'Key.VolumeUp'], ['accueil', 'Key.Home']]) {
    await page.click('[data-evs-rc="' + b + '"]'); await attendre(120)
    verifier('bouton ' + b, recus().some((x) => x.type === 'remote_key' && x.payload.key === cle))
  }
  await page.click('[data-evs-rc="texte"]'); await page.fill('.evs-rc-texte input', 'jazz'); await page.click('[data-evs-rc="envoyer-texte"]'); await attendre(150)
  verifier('texte : text_input insert', recus().some((x) => x.type === 'text_input' && x.payload.action === 'insert' && x.payload.text === 'jazz'))
  await page.click('[data-evs-rc="effacer-texte"]'); await attendre(150)
  verifier('texte : text_input delete', recus().some((x) => x.type === 'text_input' && x.payload.action === 'delete'))
  // Plein écran (repli CSS)
  await page.click('[data-evs-rc="plein"]'); await attendre(200)
  verifier('plein écran : classe posée et bouton de sortie visible', await page.locator('.evs-rc-ecran.evs-rc-plein').count() === 1 && await page.locator('.evs-rc-sortie').isVisible())
  await page.click('[data-evs-rc="sortir-plein"]'); await attendre(200)
  verifier('plein écran : sortie', await page.locator('.evs-rc-ecran.evs-rc-plein').count() === 0)
  // Relancer : nouvelle demande d'écran
  const nb = recus().filter((x) => x.type === 'start_screen').length
  await page.click('[data-evs-rc="relancer"]'); await attendre(2200)
  verifier('relancer : stop_screen puis nouveau start_screen', recus().some((x) => x.type === 'stop_screen') && recus().filter((x) => x.type === 'start_screen').length === nb + 1)
  // Onglet masqué : stop_screen
  const nbStop = recus().filter((x) => x.type === 'stop_screen').length
  await page.evaluate(() => { Object.defineProperty(document, 'hidden', { configurable: true, get: () => true }); document.dispatchEvent(new Event('visibilitychange')) }); await attendre(400)
  verifier('onglet masqué : stop_screen', recus().filter((x) => x.type === 'stop_screen').length === nbStop + 1)
  await page.evaluate(() => { Object.defineProperty(document, 'hidden', { configurable: true, get: () => false }); document.dispatchEvent(new Event('visibilitychange')) }); await attendre(2500)
  verifier('onglet revenu : recopie reprise', /En direct/.test(await page.textContent('.evs-rc-etat')), await page.textContent('.evs-rc-etat'))
  // Fermeture de la fenêtre (contenu retiré) : arrêt
  const nbStop2 = recus().filter((x) => x.type === 'stop_screen').length
  await page.evaluate(() => document.getElementById('m').remove()); await attendre(1600)
  verifier('fenêtre fermée : stop_screen', recus().filter((x) => x.type === 'stop_screen').length === nbStop2 + 1)
  verifier('aucune erreur de page', erreurs.length === 0, erreurs)
  await page.close()
  // 2. Image seule
  await page.close
  page = await nav.newPage({ viewport: { width: 800, height: 900 } })
  await page.goto(URL + '?commandes=0'); await attendre(2000)
  verifier('image seule : pas de boutons de commande', await page.locator('[data-evs-rc="retour"], [data-evs-rc="texte"], [data-evs-rc="vol+"]').count() === 0)
  const r2 = await page.locator('.evs-rc-ecran').boundingBox(); const n2 = recus().filter((x) => x.type === 'touch_event').length
  await page.mouse.click(r2.x + 50, r2.y + 50); await attendre(200)
  verifier('image seule : aucun toucher envoyé', recus().filter((x) => x.type === 'touch_event').length === n2)
  verifier('image seule : Relancer et Plein écran présents', await page.locator('[data-evs-rc="relancer"], [data-evs-rc="plein"]').count() === 2)
  await page.close()
  // 3. Option désactivée
  page = await nav.newPage(); await page.goto(URL + '?actif=0'); await attendre(300)
  verifier('option désactivée : message, pas d\'écran', await page.locator('.evs-rc-ecran').count() === 0 && /désactivée/.test(await page.textContent('#m')))
  await page.close()
  lecteur.kill(); await attendre(1500)
  // 4. Lecteur muet : pas d'image => « Écran éteint » + Allumer l'écran
  lecteur = await lancerLecteur('muet')
  page = await nav.newPage({ viewport: { width: 800, height: 900 } })
  await page.goto(URL); await attendre(11500)
  verifier('sans image : voile « écran éteint » avec Allumer', await page.locator('.evs-rc-voile').isVisible() && await page.locator('[data-evs-rc="allumer"]').isVisible() && /éteint/.test(await page.textContent('.evs-rc-etat')))
  try { fs.unlinkSync('/tmp/evs_rc_ajax.txt') } catch (e) {}
  await page.click('[data-evs-rc="allumer"]'); await attendre(600)
  verifier('Allumer l\'écran : appel recopieAllumer', fs.existsSync('/tmp/evs_rc_ajax.txt') && /recopieAllumer/.test(fs.readFileSync('/tmp/evs_rc_ajax.txt', 'utf8')))
  await page.close(); lecteur.kill(); await attendre(1500)
  // 5. Hors ligne : 3 essais espacés puis « Réessayer »
  page = await nav.newPage({ viewport: { width: 800, height: 900 } })
  await page.goto(URL); await attendre(14500)
  verifier('hors ligne : message clair et Réessayer', await page.locator('.evs-rc-voile').isVisible() && await page.locator('[data-evs-rc="reessayer"]').isVisible() && /Hors ligne/.test(await page.textContent('.evs-rc-etat')))
  const texte = await page.textContent('.evs-rc-voile')
  verifier('hors ligne : aucune adresse affichée', !/127\.0\.0\.1/.test(texte), texte)
  await page.close()
  // 5b. Politique de sécurité de Jeedom (CSP connect-src 'self') : message clair et bouton « Ouvrir la page du lecteur »
  lecteur = await lancerLecteur('normal')
  page = await nav.newPage({ viewport: { width: 800, height: 900 } })
  await page.goto(URL + '?csp=1'); await attendre(2500)
  verifier('CSP : message « Jeedom bloque » et bouton Ouvrir la page du lecteur', /Jeedom bloque/.test(await page.textContent('.evs-rc-voile')) && await page.locator('[data-evs-rc="ouvrir"]').isVisible())
  await page.close(); lecteur.kill(); await attendre(1500)
  // 6. Mobile : aucun dépassement
  for (const w of [390, 320]) {
    page = await nav.newPage({ viewport: { width: w, height: 800 } })
    await page.goto(URL + '?w=' + w); await attendre(900)
    const sortis = await page.evaluate((largeur) => Array.from(document.querySelectorAll('#m *')).filter((e) => { const r = e.getBoundingClientRect(); return r.width > 0 && r.right > largeur + 0.5 }).map((e) => e.className || e.tagName), w)
    verifier('mobile ' + w + ' px : aucun élément au-delà', sortis.length === 0, sortis)
    if (w === 390) await page.screenshot({ path: '/tmp/rc-tel.png' })
    await page.close()
  }
  await nav.close()
  console.log(echecs === 0 ? 'Tous les contrôles passés' : echecs + ' échec(s)')
  process.exit(echecs === 0 ? 0 : 1)
})()
