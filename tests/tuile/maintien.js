// Test : appui maintenu sur + et − du volume (tuile et mode karaoké) : pas répétés, arrêt au relâchement, Jeedom lent, limites, appui bref, doigt, relâchement hors du bouton.
// Usage : php -S 127.0.0.1:8081 -t tests/tuile tests/tuile/serveur.php et php -S 127.0.0.1:8082 tests/lecteur/biblio.php (simulateur sur 9529) ; NODE_PATH=$(npm root -g) node tests/tuile/maintien.js
const { chromium } = require('playwright')
let ok = 0, ko = 0
const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log('ÉCHEC : ' + nom + '\n  voulu  : ' + JSON.stringify(voulu) + '\n  obtenu : ' + JSON.stringify(obtenu)) } }
const entre = (nom, min, max, n) => verifier(nom + ' (' + n + ', entre ' + min + ' et ' + max + ')', true, n >= min && n <= max)
// Faux Jeedom : chaque commande répond après « retard » ms ; enCours et maxEnCours : commandes sans réponse
const fauxJeedom = retard => {
  window.envois = []; window.valeurs = []; window.enCours = 0; window.maxEnCours = 0
  window.fauxExecute = p => { envois.push(p.id); valeurs.push(p.value || null); enCours++; maxEnCours = Math.max(maxEnCours, enCours); setTimeout(() => { enCours--; if (p.success) p.success() }, retard) }
}
const PLUS = '[data-evs-action="plus"]', MOINS = '[data-evs-action="moins"]'
;(async () => {
  const nav = await chromium.launch(), erreurs = []
  const ouvrir = async (adresse, retard, tactile, vol) => {
    const p = await (await nav.newContext({ viewport: { width: tactile ? 390 : 900, height: 800 }, hasTouch: !!tactile, isMobile: !!tactile })).newPage(); p.setDefaultTimeout(5000); p.on('pageerror', e => erreurs.push(e.message))
    await p.addInitScript(fauxJeedom, retard)
    await p.goto(adresse); await p.evaluate(() => { window.jeedom = { cmd: { execute: fauxExecute } } }); await p.waitForTimeout(200)
    p.envois = () => p.evaluate(() => envois.length); p.max = () => p.evaluate(() => maxEnCours); p.lu = s => p.$eval(s, x => x.textContent.replace('−', '-'))
    p.centre = async s => { await p.locator(s).scrollIntoViewIfNeeded(); const b = await p.locator(s).boundingBox(); return [b.x + b.width / 2, b.y + b.height / 2] }
    p.tenir = async (s, ms, ailleurs) => { const [x, y] = await p.centre(s); await p.mouse.move(x, y); await p.mouse.down(); await p.waitForTimeout(ms); if (ailleurs) await p.mouse.move(x + 120, y + 90); await p.mouse.up() }
    return p
  }
  const tuile = 'http://127.0.0.1:8081/serveur.php?t=laiton&w=860', karaoke = 'http://127.0.0.1:8082/?type=paroles&karaoke='
  const VOL = '[data-evs="volume"]', KVOL = '[data-evs-kar-vol]', KPLUS = '[data-evs-kar=volume_monter]', KMOINS = '[data-evs-kar=volume_baisser]'
  await Promise.all([
    // Ordinateur : 450 ms avant le premier pas, puis un pas tous les 250 ms
    (async () => {
      const p = await ouvrir(tuile, 40)
      await p.click(PLUS); await p.waitForTimeout(500); verifier('Appui bref : un seul pas', [1, '43'], [await p.envois(), await p.lu(VOL)])
      await p.tenir(PLUS, 1600); const n = await p.envois(); entre('Maintien de 1,6 s', 4, 6, n - 1); verifier('Valeur affichée : un pas par envoi', String(42 + n), await p.lu(VOL))
      await p.waitForTimeout(900); verifier('Plus rien après le relâchement', n, await p.envois())
      await p.tenir(MOINS, 1000, true); const n2 = await p.envois(); entre('Baisse, relâchée hors du bouton', 2, 4, n2 - n); await p.waitForTimeout(600); verifier('Arrêt hors du bouton', n2, await p.envois())
      await p.click(PLUS); await p.waitForTimeout(100); verifier('Le clic suivant marche', n2 + 1, await p.envois())
      const [x, y] = await p.centre(PLUS); await p.mouse.move(x, y); await p.mouse.down(); await p.waitForTimeout(700); await p.evaluate(() => window.dispatchEvent(new Event('blur'))); const n3 = await p.envois(); await p.waitForTimeout(700); verifier('Arrêt si la page perd la main', n3, await p.envois()); await p.mouse.up()
    })(),
    // Jeedom lent : un pas à la fois, rien en attente au relâchement
    (async () => { const p = await ouvrir(tuile, 900); await p.tenir(PLUS, 2000); const n = await p.envois(); verifier('Jeedom lent : 2 pas en 2 s, un à la fois', [2, 1], [n, await p.max()]); await p.waitForTimeout(1500); verifier('Jeedom lent : rien après le relâchement', n, await p.envois()) })(),
    // Jeedom ou réseau ralenti, clics répétés ou bouton tourné : une commande à la fois, le reste part ensemble (rien ne s'exécute à la suite, plus tard)
    ...[[tuile, MOINS, PLUS, VOL, '35', 'Tuile'], [karaoke + 'pourcent', KMOINS, KPLUS, KVOL, '26 %', 'Karaoké']].map(async ([page, moins, plus, vol, fin, nom]) => {
      const p = await ouvrir(page, 900); const clics = suite => p.evaluate(l => l.forEach(s => document.querySelector(s).click()), suite); await clics([...Array(8).fill(moins), plus]); verifier(nom + ' ralentie : valeur voulue affichée', fin, await p.lu(vol))
      await p.waitForTimeout(1200); verifier(nom + ' ralentie : 2 commandes pour 9 clics', [2, 1, [null, { pas: 6 }]], [await p.envois(), await p.max(), await p.evaluate(() => valeurs)])
      await p.waitForTimeout(1000); verifier(nom + ' ralentie : rien de plus ensuite', [2, fin], [await p.envois(), await p.lu(vol)])
      await clics([moins, plus, moins]); await p.waitForTimeout(2100); verifier(nom + ' ralentie : + et − qui s\'annulent', 3, await p.envois())
    }),
    (async () => {
      const p = await ouvrir(tuile, 700), b = await p.locator('.evs-bouton-volume').boundingBox(), x = b.x + b.width / 2, y = b.y + b.height / 2, ou = v => [x + 38 * Math.cos((135 + 2.7 * v) * Math.PI / 180), y + 38 * Math.sin((135 + 2.7 * v) * Math.PI / 180)]
      const debut = Date.now(); await p.mouse.move(...ou(42)); await p.mouse.down(); for (let v = 42; v >= 12; v--) { await p.mouse.move(...ou(v)); await p.waitForTimeout(30) } await p.mouse.up(); await p.waitForTimeout(1700)
      const v = await p.evaluate(() => valeurs), dernier = v[v.length - 1].slider; entre('Bouton tourné, ralenti : peu de commandes', 2, Math.ceil((Date.now() - debut) / 700) + 1, v.length); verifier('Bouton tourné : une à la fois', 1, await p.max()); entre('Bouton tourné : la dernière valeur arrive', 11, 13, dernier)
    })(),
    // Sans réponse de Jeedom : la suite part au bout de 3 s
    (async () => { const p = await ouvrir(tuile, 20000); await p.click(MOINS); await p.click(MOINS); verifier('Sans réponse : une commande', 1, await p.envois()); await p.waitForTimeout(3200); verifier('Sans réponse : la suivante après 3 s', 2, await p.envois()) })(),
    // Grand pas : montée ralentie, baisse rapide
    (async () => { const p = await ouvrir(tuile + '&pas=5', 20); await p.tenir(PLUS, 1500); const n = await p.envois(); verifier('Pas de 5 : 2 montées en 1,5 s', 2, n); await p.waitForTimeout(400); await p.tenir(MOINS, 1500); entre('Pas de 5 : baisse rapide', 4, 5, await p.envois() - n) })(),
    // Limite : 42 à 0 par pas de 5
    (async () => { const p = await ouvrir(tuile + '&pas=5', 10); await p.tenir(MOINS, 3600); verifier('Limite basse : 9 pas, puis arrêt', [9, '0'], [await p.envois(), await p.lu(VOL)]) })(),
    // Doigt, sur la tuile de téléphone
    (async () => {
      const p = await ouvrir('http://127.0.0.1:8081/serveur.php?t=laiton&w=366&marge=12', 40, true), c = await p.context().newCDPSession(p), [x, y] = await p.centre(PLUS)
      await c.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x, y }] }); await p.waitForTimeout(700)
      await c.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [{ x: x + 4, y: y + 14 }] }); await p.waitForTimeout(800); await c.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] })
      const n = await p.envois(); entre('Doigt qui bouge un peu', 4, 6, n); await p.waitForTimeout(700); verifier('Doigt levé : arrêt', n, await p.envois())
      await p.locator(PLUS).tap(); await p.waitForTimeout(100); verifier('Toucher bref : un pas', n + 1, await p.envois())
    })(),
    // Karaoké, en % (pas de 2) puis en dB (pas de 1)
    (async () => {
      const p = await ouvrir(karaoke + 'pourcent', 40); verifier('Karaoké : volume du lecteur', '40 %', await p.lu(KVOL))
      await p.tenir(KPLUS, 1500); const n = await p.envois(); entre('Karaoké : montée maintenue', 3, 5, n); verifier('Karaoké : valeur qui suit', (40 + 2 * n) + ' %', await p.lu(KVOL))
      await p.waitForTimeout(500); verifier('Karaoké : arrêt', n, await p.envois()); await p.click(KMOINS); verifier('Karaoké : appui bref', [n + 1, (38 + 2 * n) + ' %'], [await p.envois(), await p.lu(KVOL)])
      await p.evaluate(() => eversoloTuiles.parCmd[31].forEach(f => f(55))); await p.waitForFunction(() => document.querySelector('[data-evs-kar-vol]').textContent === '55 %'); ok++
    })(),
    (async () => { const p = await ouvrir(karaoke + 'db', 40, true); verifier('Karaoké en dB', '-60 dB', await p.lu(KVOL)); await p.tenir(KMOINS, 1000); const n = await p.envois(); entre('Karaoké en dB : baisse', 2, 4, n); verifier('Karaoké en dB : valeur', (-60 - n) + ' dB', await p.lu(KVOL)) })()
  ])
  verifier('Aucune erreur dans la page', [], erreurs)
  await nav.close(); console.log(ok + ' réussis, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})().catch(e => { console.log('ARRÊT : ' + e.message.split('\n')[0] + '\n' + (e.stack.match(/maintien\.js:\d+/g) || []).join(' ')); process.exit(1) })
