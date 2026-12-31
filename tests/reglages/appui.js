// Test : appui maintenu sur « − » et « + » des barres de réglage : lent d'abord, puis de plus en plus vite selon la longueur de la barre ; un seul envoi au relâchement ; un clic bref reste un pas.
// Prérequis : simulateur 9529, php -S 127.0.0.1:8083 tests/reglages/serveur.php, 8092 tests/lecteur/style-sonore.php, 8093 tests/lecteur/reveil.php, 8082 tests/lecteur/biblio.php ; usage : node tests/reglages/appui.js
const { chromium } = require('playwright')
let ok = 0, ko = 0
const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log('ÉCHEC : ' + nom + '\n  voulu  : ' + JSON.stringify(voulu) + '\n  obtenu : ' + JSON.stringify(obtenu)) } }
const entre = (nom, min, max, n) => verifier(nom + ' (' + n + ', entre ' + min + ' et ' + max + ')', true, n >= min && n <= max)
;(async () => {
  const nav = await chromium.launch(), erreurs = []
  const ouvrir = async (adresse, options) => {
    const p = await (await nav.newContext(Object.assign({ viewport: { width: 1000, height: 900 } }, options))).newPage(); p.setDefaultTimeout(8000); p.on('pageerror', e => erreurs.push(e.message)); p.envois = []
    p.on('request', r => { if (r.method() === 'POST') p.envois.push(r.postData() || '') })
    await p.goto(adresse)
    // Pose la barre sur une valeur (sans envoi) si « debut » est donné, maintient le bouton (sens 1 ou -1) et rend les valeurs à chaque demi-seconde, au relâchement et 0,3 s après
    p.tenir = async (sel, sens, ms, debut) => {
      const r = p.locator(sel).first(), b = r.locator('xpath=../button').nth(sens > 0 ? 1 : 0)
      if (debut !== undefined) await r.evaluate((x, v) => { x.value = v; x.dispatchEvent(new Event('input', { bubbles: true })) }, String(debut))
      await b.scrollIntoViewIfNeeded(); const c = await b.boundingBox(), h = await r.elementHandle(), v = []
      await p.mouse.move(c.x + c.width / 2, c.y + c.height / 2); await p.mouse.down()
      for (let t = 500; t <= ms; t += 500) { await p.waitForTimeout(500); v.push(parseFloat(await h.evaluate(x => x.value))) }
      await p.mouse.up(); const fin = parseFloat(await h.evaluate(x => x.value)); await p.waitForTimeout(300)
      return { v, fin, apres: parseFloat(await h.evaluate(x => x.value)) }
    }
    return p
  }
  const editeur = async options => {
    const p = await ouvrir('http://127.0.0.1:8083/?cas=std&mode=tpl&niveau=1', options)
    await p.click('[data-evs-onglet="dsp"]'); await p.click('.evs-reg-modifier'); await p.locator('[data-evs-panneau="dsp"] [data-evs-pact="regler"]').first().click(); await p.waitForSelector('.evs-reg-modale .evs-reg-ed svg.evs-reg-ed-svg'); return p
  }
  const FC = '.evs-reg-ed-pan:not([hidden]) [data-evs-champ="fc"]', GAIN = '.evs-reg-ed-pan:not([hidden]) [data-evs-champ="gain"]', hz = v => Math.round(Math.pow(10, v))
  await Promise.all([
    // Longue barre : 20 Hz à 20 kHz (échelle logarithmique), sens montant
    (async () => {
      const p = await editeur(), r = await p.tenir(FC, 1, 6500, 2.602)
      entre('400 Hz, après 2 s', 430, 750, hz(r.v[3])); entre('Après 4 s', 1000, 4500, hz(r.v[7])); entre('Après 6,5 s', 12000, 20000, hz(r.fin)); verifier('Arrêt au relâchement', r.fin, r.apres)
      const d = [r.v[1] - 2.602, r.v[3] - r.v[1], r.v[5] - r.v[3], r.v[7] - r.v[5]]; verifier('De plus en plus vite', true, d.every((x, i) => !i || x > d[i - 1]))
      const g = await p.tenir(FC, 1, 1000, 4.29); verifier('Bout de la barre', 4.301, g.apres)
    })(),
    // Descente, dixièmes de dB, clic bref, clic après un appui maintenu, bouton relâché ailleurs
    (async () => {
      const p = await editeur(), r = await p.tenir(GAIN, -1, 4000, 10), plus = p.locator(GAIN).first().locator('xpath=../button').nth(1)
      entre('Gain de +10 dB, 4 s de « − »', -3, 4, r.fin); verifier('Arrêt au relâchement', r.fin, r.apres)
      const lu = () => p.locator(GAIN).first().evaluate(x => Math.round(parseFloat(x.value) * 10)); const a = await lu()
      await plus.click(); verifier('Clic bref : un seul pas', a + 1, await lu())
      const c = await plus.boundingBox(); await p.mouse.move(c.x + 5, c.y + 5); await p.mouse.down(); await p.waitForTimeout(900); await p.mouse.move(c.x - 200, c.y + 200); await p.mouse.up(); const f = await lu(); await p.waitForTimeout(400)
      verifier('Relâché hors du bouton : arrêt', [true, f], [f > a + 1, await lu()])
      verifier('Éditeur : rien envoyé au lecteur', 0, p.envois.filter(e => /essayer|enregistrer/.test(e)).length)
    })(),
    // Barre courte (−20 à +20, pas de 1) : vitesse constante ; un seul envoi
    (async () => {
      const p = await ouvrir('http://127.0.0.1:8092/?affichage=nuit&sombre=1&couleur=ocean&l=760'); await p.click('[data-evs-onglet="style"]'); await p.click('.evs-reg-modifier'); await p.waitForFunction(() => !document.querySelector('.evs-st-attente') && document.querySelector('[data-evs-st-cle="0"][data-evs-v]'))
      const S = '[data-evs-st-cle="0"] input', max = await p.locator(S).evaluate(x => parseFloat(x.max)); const ici = await p.locator(S).evaluate(x => parseFloat(x.value)); p.envois.length = 0
      const r = await p.tenir(S, ici > 0 ? -1 : 1, 3500); const pas = r.v.map((x, i) => Math.abs(x - (i ? r.v[i - 1] : ici)))
      if (max <= 20) entre('Barre ±20 : 5 pas par seconde, sans accélération', 13, 17, Math.abs(r.fin - ici)); else entre('Barre ±' + max + ' : accélération mesurée', 14, 60, Math.abs(r.fin - ici))
      await p.waitForTimeout(600); verifier('Style sonore : un seul envoi, après le relâchement', 1, p.envois.filter(e => /styleSonoreEcrire/.test(e)).length)
    })(),
    // Réglage écrit sur le lecteur : une seule écriture
    (async () => {
      const p = await ouvrir('http://127.0.0.1:8083/?cas=std&mode=tpl&niveau=2'); await p.click('[data-evs-onglet="analogique"]'); await p.click('.evs-reg-modifier')
      const B = '[data-evs-tag="SettingsItemTagXlrRcaGlobalBalanceVolume"] input[type=range]'; await p.waitForSelector(B + ':not(:disabled)'); p.envois.length = 0
      const avant = await p.locator(B).evaluate(x => parseFloat(x.value)), r = await p.tenir(B, avant > 0 ? -1 : 1, 2000); entre('Équilibre : quelques pas', 4, 14, Math.abs(r.fin - avant))
      await p.waitForTimeout(900); verifier('Équilibre : une seule écriture', 1, p.envois.filter(e => /reglagesEcrire/.test(e)).length)
      await p.locator(B).evaluate((x, v) => { x.value = v; x.dispatchEvent(new Event('input', { bubbles: true })); x.dispatchEvent(new Event('change', { bubbles: true })) }, String(avant)); await p.waitForTimeout(900)
    })(),
    // Luminosité de l'écran : pas de 5 %, un seul envoi
    (async () => {
      const p = await ouvrir('http://127.0.0.1:8082/?type=ecran'); await p.evaluate(() => { window.envois = []; window.jeedom = { cmd: { execute: o => { envois.push(o.value.slider); if (o.complete) o.complete() } } } })
      const r = await p.tenir('.evs-curseur input', -1, 2000); entre('Luminosité, de 61 % : par pas de 5 %', 11, 31, r.fin); await p.waitForTimeout(500); verifier('Luminosité : un seul envoi', [String(r.fin)], await p.evaluate(() => envois))
    })(),
    // Réveil : l'heure défile et fait le tour de minuit, pas de volume de l'équipement
    (async () => {
      const c = { extraHTTPHeaders: { cookie: 'essai=appui' } }, p = await ouvrir('http://127.0.0.1:8093/?affichage=nuit&sombre=1&couleur=ocean&l=760&vide=1&db=1', c); await p.click('[data-evs-onglet="reveil"]'); await p.waitForSelector('.evs-rv', { state: 'visible' })
      const h = await p.tenir('[data-evs-rv="heure"] input', 1, 3000); entre('Heure : 07:00 avance de 2 à 6 h en 3 s', 540, 780, h.fin); verifier('Pas de 5 minutes', 0, h.fin % 5)
      const t = await p.tenir('[data-evs-rv="heure"] input', 1, 1000, 1430); entre('Heure : passage par minuit', 0, 30, t.fin)
      const d = await p.tenir('[data-evs-rv="depart"] input', 1, 1500); entre('Volume de départ, de −60 dB : par pas de 1 dB', -57, -50, d.fin)
    })(),
    // Doigt : l'appui maintenu défile, sans faire défiler la page ni ouvrir de bulle
    (async () => {
      const p = await editeur({ viewport: { width: 390, height: 800 }, hasTouch: true, isMobile: true }), b = p.locator(FC).first().locator('xpath=../button').nth(1); await b.scrollIntoViewIfNeeded()
      const c = await b.boundingBox(), s = await p.context().newCDPSession(p), lu = () => p.locator(FC).first().evaluate(x => parseFloat(x.value)), a = await lu(), pt = (x, y) => [{ x: c.x + x, y: c.y + y }]
      await s.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: pt(12, 12) }); await p.waitForTimeout(900); await s.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: pt(14, 40) }); await p.waitForTimeout(900)
      const m = await lu(); await s.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] }); const f = await lu(); await p.waitForTimeout(400)
      entre('Doigt, 1,8 s, même s\'il glisse un peu : pas faits', 5, 14, Math.round((m - a) * 100)); verifier('Doigt levé : arrêt, sans clic de plus', f, await lu())
    })()
  ])
  verifier('Aucune erreur JavaScript', [], erreurs)
  await nav.close(); console.log(ok + ' réussis, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})().catch(e => { console.log(e.message.slice(0, 600)); process.exit(1) })
