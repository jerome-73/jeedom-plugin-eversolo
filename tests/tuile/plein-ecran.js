// Test : le plein écran de la tuile demande aussi celui du navigateur (barres d'adresse, onglets, favoris) et le rend à la sortie : ordinateur, Android,
// iPad (place laissée à la croix de Safari), iPhone et page d'accueil (rien à demander), Échap avec une fenêtre ouverte, tuile redessinée, sortie très rapide.
// Options de l'équipement : « Barres du navigateur » (cacher, mobile, garder) et « Quand l'appareil pivote » (garder, quitter).
// Usage : (serveur) php -S 127.0.0.1:8081 -t tests/tuile tests/tuile/serveur.php ; NODE_PATH=$(npm root -g) node tests/tuile/plein-ecran.js
const { chromium } = require('playwright')
let ok = 0, ko = 0
const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log('ÉCHEC : ' + nom + '\n  voulu  : ' + JSON.stringify(voulu) + '\n  obtenu : ' + JSON.stringify(obtenu)) } }
// [navigateur en plein écran, tuile en plein écran]
const etat = p => p.evaluate(() => [!!document.fullscreenElement, !!document.querySelector('.evs-plein')])
const bouton = '[data-evs-action="plein"]'
;(async () => {
  const nav = await chromium.launch(), erreurs = []
  // Appareil imité : l, h, mobile ; init : script posé avant la page
  const ouvrir = async (l, h, mobile, init, options) => {
    const p = await (await nav.newContext({ viewport: { width: l, height: h }, hasTouch: !!mobile, isMobile: !!mobile })).newPage(); p.setDefaultTimeout(5000); p.on('pageerror', e => erreurs.push(e.message))
    if (init) await p.addInitScript(init)
    await p.goto(`http://127.0.0.1:8081/serveur.php?t=laiton&listes=1&marge=8&w=${mobile ? l - 16 : 900}${mobile ? '&mobile=1' : ''}${options || ''}`); await p.waitForTimeout(250); return p
  }
  // Appareil tourné : page et angle de l'écran, comme un vrai téléphone ; sans angle : seule la page change (clavier affiché)
  const pivoter = async (p, l, h, angle) => {
    const cdp = await p.context().newCDPSession(p), type = { 0: 'portraitPrimary', 90: 'landscapePrimary', 180: 'portraitSecondary', 270: 'landscapeSecondary' }[angle]
    await cdp.send('Emulation.setDeviceMetricsOverride', { width: l, height: h, deviceScaleFactor: 1, mobile: true, screenOrientation: { type, angle } }); await p.waitForTimeout(300)
  }
  const cliquer = async p => { await p.click(bouton); await p.waitForTimeout(350) }
  const ios = (points, permis, accueil) => `Object.defineProperty(navigator, 'standalone', { value: ${accueil} }); Object.defineProperty(navigator, 'maxTouchPoints', { value: ${points} }); Object.defineProperty(document, 'fullscreenEnabled', { value: ${permis} }); Object.defineProperty(document, 'webkitFullscreenEnabled', { value: ${permis} })`
  await Promise.all([
    ...[['Ordinateur', 1280, 800, false], ['Android', 390, 800, true], ['Android en paysage', 844, 390, true], ['Tablette Android', 1180, 820, true]].map(async ([nom, l, h, mobile]) => {
      const p = await ouvrir(l, h, mobile); await cliquer(p)
      verifier(nom + ' : barres du navigateur cachées', [true, true], await etat(p))
      if (mobile) { await pivoter(p, h, l, 90); verifier(nom + ' : pivoter garde le plein écran', [true, true], await etat(p)); await pivoter(p, l, h, 0) }
      await cliquer(p)
      verifier(nom + ' : bouton « réduire », tout revient', [false, false], await etat(p))
      await cliquer(p); await p.evaluate(() => document.exitFullscreen()); await p.waitForTimeout(350)
      verifier(nom + ' : sorti par le navigateur (Échap, geste), la tuile suit', [false, false], await etat(p))
      // Tuile redessinée (changement de template) : le navigateur garde son plein écran, la nouvelle tuile le reprend et sait en sortir
      await cliquer(p); await p.evaluate(b => { window.eversoloPleinGarde = true; document.querySelector(b).click(); document.querySelector(b).click(); window.eversoloPleinGarde = false }, bouton); await p.waitForTimeout(300)
      verifier(nom + ' : gardé quand la tuile est redessinée', [true, true], await etat(p))
      await cliquer(p); verifier(nom + ' : sortie après un redessin', [false, false], await etat(p))
      // Deux appuis de suite, plus vite que le navigateur
      await p.evaluate(b => { document.querySelector(b).click(); document.querySelector(b).click() }, bouton); await p.waitForTimeout(500)
      verifier(nom + ' : entrée puis sortie immédiate', [false, false], await etat(p))
      await p.context().close()
    }),
    // Option « Quand l'appareil pivote » : quitter
    (async () => {
      const p = await ouvrir(390, 800, true, null, '&pivote=quitter'); await pivoter(p, 390, 800, 0); await cliquer(p)
      await pivoter(p, 390, 420, 0); verifier('Quitter : le clavier affiché ne compte pas', [true, true], await etat(p))
      await pivoter(p, 800, 390, 90); verifier('Quitter : pivoter rend la page et les barres', [false, false], await etat(p))
      await cliquer(p); verifier('Quitter : plein écran repris en paysage', [true, true], await etat(p))
      await pivoter(p, 800, 390, 270); verifier('Quitter : paysage retourné, toujours en paysage', [true, true], await etat(p))
      await pivoter(p, 390, 800, 0); verifier('Quitter : retour en portrait', [false, false], await etat(p))
      await pivoter(p, 800, 390, 90); verifier('Quitter : hors plein écran, pivoter ne fait rien', [false, false], await etat(p))
      await p.context().close()
    })(),
    // Option « Barres du navigateur »
    ...[['garder', 1280, 800, false, false], ['garder', 390, 800, true, false], ['mobile', 1280, 800, false, false], ['mobile', 390, 800, true, true], ['mobile', 1180, 820, true, true]].map(async ([barres, l, h, mobile, voulu]) => {
      const p = await ouvrir(l, h, mobile, null, '&barres=' + barres), nom = 'Barres « ' + barres + ' », ' + l + ' px'
      await cliquer(p); verifier(nom, [voulu, true], await etat(p)); await cliquer(p); verifier(nom + ' : sortie', [false, false], await etat(p)); await p.context().close()
    }),
    (async () => {
      const p = await ouvrir(1280, 800, false); await cliquer(p); await p.evaluate(() => { window.eversoloFermerDevant = () => { window.fermee = true; return true }; document.exitFullscreen() }); await p.waitForTimeout(350)
      verifier('Échap avec une fenêtre ouverte : elle se ferme, la tuile reste', [false, true, true], [...await etat(p), await p.evaluate(() => window.fermee)]); await p.context().close()
    })(),
    ...[['iPhone', 390, 780, ios(5, false, false), [false, true, false]], ['iPhone, écran d\'accueil', 390, 780, ios(5, true, true), [false, true, false]], ['iPad', 1180, 820, ios(5, true, false), [true, true, true]]].map(async ([nom, l, h, init, voulu]) => {
      const p = await ouvrir(l, h, true, init); await cliquer(p)
      verifier(nom, voulu, [...await etat(p), await p.evaluate(() => parseFloat(getComputedStyle(document.querySelector('.evs-entete')).paddingLeft) >= 70)])
      await cliquer(p); verifier(nom + ' : sortie', [false, false, 0], [...await etat(p), await p.$$eval('.evs-plein-ipad', x => x.length)]); await p.context().close()
    })
  ])
  verifier('Aucune erreur de script', undefined, erreurs[0])
  await nav.close(); console.log(ok + ' réussis, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})().catch(e => { console.log('ARRÊT : ' + e.message.split('\n')[0]); process.exit(1) })
