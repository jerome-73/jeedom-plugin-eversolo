// Test : bouton de volume rotatif : clic sur le contour (droit au niveau, montée à 75 % au plus), centre pour le muet (ou rien, option de l'équipement),
// appui maintenu et glisser au-delà de 75 % (peu à peu si le doigt part de loin), ouverture du bas, son coupé, petits boutons au doigt, mini-tuile.
// Affichage du muet et du minimum : « -100 » dB ou « 0 », petite icône au-dessus de la valeur en muet seulement, sans la toucher, sur chaque template et chaque taille.
// Usage : (serveur) php -S 127.0.0.1:8081 -t tests/tuile tests/tuile/serveur.php ; NODE_PATH=$(npm root -g) node tests/tuile/volume.js
const { chromium } = require('playwright')
let ok = 0, ko = 0
const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log('ÉCHEC : ' + nom + '\n  voulu  : ' + JSON.stringify(voulu) + '\n  obtenu : ' + JSON.stringify(obtenu)) } }
const entre = (nom, min, max, v) => { if (v >= min && v <= max) ok++; else { ko++; console.log(`ÉCHEC : ${nom} : ${v}, attendu entre ${min} et ${max}`) } }
const B = '.evs-bouton-volume'
;(async () => {
  const nav = await chromium.launch(), erreurs = []
  const ouvrir = async (options, tactile) => {
    const p = await (await nav.newContext({ viewport: { width: tactile ? 390 : 1000, height: 800 }, hasTouch: !!tactile, isMobile: !!tactile })).newPage(); p.setDefaultTimeout(5000); p.on('pageerror', e => erreurs.push(e.message))
    await p.goto(`http://127.0.0.1:8081/serveur.php?t=laiton&w=${tactile ? 366 : 860}&marge=12${options || ''}`)
    // Commandes envoyées : [commande, valeur]
    await p.evaluate(() => { window.envois = []; window.jeedom = { cmd: { execute: q => { envois.push([q.id, q.value ? q.value.slider : null]); setTimeout(() => { if (q.success) q.success() }, 20) } } } })
    p.ids = await p.evaluate(() => { const D = window.evsDonneesTest; return D ? Object.fromEntries(Object.keys(D.commandes).map(k => [D.commandes[k].id, k])) : {} })
    await p.waitForTimeout(200); await p.locator(B).scrollIntoViewIfNeeded()
    // Point du bouton : volume visé (0 à 100) sur l'arc, ou angle ; rayon en parts du bouton de 88 px
    p.place = async (v, r) => { const b = await p.locator(B).boundingBox(), a = (135 + 2.7 * v) * Math.PI / 180, k = b.width / 88; return [b.x + b.width / 2 + r * k * Math.cos(a), b.y + b.height / 2 + r * k * Math.sin(a)] }
    p.clic = async (v, r) => { const c = await p.place(v, r === undefined ? 38 : r); if (tactile) await p.touchscreen.tap(...c); else await p.mouse.click(...c); await p.waitForTimeout(120) }
    p.lu = async () => parseInt(await p.getAttribute(B, 'aria-valuenow'), 10)
    p.envois = async () => (await p.evaluate(() => window.envois)).map(x => [p.ids[x[0]] || x[0], x[1]])
    p.arc = () => p.$eval('[data-evs="arc_valeur"]', x => !!x.getAttribute('d'))
    return p
  }
  await Promise.all([
    // Clic sur le contour, à la souris
    (async () => {
      const p = await ouvrir('&vol=50'); await p.clic(25); entre('50 vers 25', 24, 26, await p.lu()); verifier('Un seul envoi, le volume', 1, (await p.envois()).length)
      await p.waitForTimeout(300); await p.clic(60); entre('25 vers 60', 59, 61, await p.lu())
      await p.waitForTimeout(300); await p.clic(92); verifier('Au-delà de 75 : 75', 75, await p.lu())
      await p.waitForTimeout(300); await p.clic(100); verifier('Tout en haut : 75', 75, await p.lu())
      await p.waitForTimeout(300); await p.clic(0); entre('Tout en bas : 0', 0, 1, await p.lu())
      const n = (await p.envois()).length; await p.waitForTimeout(300); await p.clic(116); verifier('Ouverture du bas : rien', [n, true], [(await p.envois()).length, (await p.lu()) <= 1])
      await p.context().close()
    })(),
    (async () => {
      const p = await ouvrir('&vol=90'); await p.clic(96); verifier('Déjà à 90, clic plus haut : ne bouge pas', 90, await p.lu()); await p.waitForTimeout(300); await p.clic(82); entre('90 vers 82 : baisse permise', 81, 83, await p.lu()); await p.context().close()
    })(),
    // Centre : muet ; contour : jamais le muet
    (async () => {
      const p = await ouvrir('&vol=50'); await p.clic(30, 10); const e = await p.envois(); verifier('Centre : le muet, volume inchangé', [1, null, 50], [e.length, (e[0] || [])[1], await p.lu()])
      await p.clic(30, 29); const e2 = await p.envois(); verifier('Bord du disque : encore le muet', [2, null], [e2.length, (e2[1] || [])[1]]); await p.context().close()
      const q = await ouvrir('&vol=50&muetvisible=1'); await q.clic(30, 10); verifier('Option « Ne fait rien » : centre sans effet', [], await q.envois()); await q.clic(30); entre('Option « Ne fait rien » : contour actif', 29, 31, await q.lu())
      verifier('Info-bulle sans le muet', [true, false], await q.$eval(B, b => [/^Contour/.test(b.title), /son/.test(b.title.split('Centre')[1] || '')])); await q.context().close()
    })(),
    // Son coupé : le contour règle puis remet le son
    (async () => {
      const p = await ouvrir('&vol=50&muet=1'); await p.clic(20); const e = await p.envois(); verifier('Son coupé : volume, puis son remis', [2, true, null], [e.length, (e[0] || [])[1] >= 19 && (e[0] || [])[1] <= 21, (e[1] || [])[1]]); await p.context().close()
    })(),
    // Son coupé, affichage : [valeur, unité, icône, arc] ; réponse immédiate au clic, puis retour à l'état du lecteur si la commande est refusée
    ...[['&unite=db', '-100', 'dB', '-28'], ['&unite=db&echelle=1', '-100', 'dB', '-28'], ['', '0', '', '42']].map(async ([o, bas, unite, normal]) => {
      const p = await ouvrir('&vol=42' + o), nom = o || '%', vu = () => p.evaluate(b => { const x = document.querySelector(b), q = s => x.querySelector('[data-evs="' + s + '"]'); return [q('volume').textContent, q('unite_volume').textContent, getComputedStyle(q('volume_muet')).display !== 'none', !!q('arc_valeur').getAttribute('d')] }, B)
      verifier(nom + ' : normal', [normal, unite, false, true], await vu())
      const c = await p.place(42, 8); await p.mouse.click(...c); verifier(nom + ' : muet tout de suite', [bas, unite, true, false], await vu()); verifier(nom + ' : commande envoyée', ['muet_on'], (await p.envois()).map(x => x[0]))
      await p.mouse.click(...c); verifier(nom + ' : son remis tout de suite', [normal, unite, false, true], await vu()); await p.waitForTimeout(250)
      await p.clic(0); verifier(nom + ' : minimum sans muet', [bas, unite, false, false], await vu()); await p.context().close()
      const q = await ouvrir('&vol=42&muet=1' + o); await q.mouse.move(...await q.place(20, 38)); await q.mouse.down(); for (let v = 20; v <= 34; v += 2) await q.mouse.move(...await q.place(v, 38)); await q.mouse.up()
      await q.waitForTimeout(100); entre(nom + ' : glisser en muet remet le son au niveau du doigt', 33, 35, await q.lu()); verifier(nom + ' : son remis', true, (await q.envois()).some(x => x[0] === 'muet_off')); await q.context().close()
    }),
    // L'icône ne touche ni la valeur ni le bord du disque : 10 templates, Studio et Nuit, trois tailles
    ...[[860, 1000, ''], [366, 390, '&marge=12'], [330, 390, '&mini=1']].map(async ([w, vue, o]) => {
      const p = await (await nav.newContext({ viewport: { width: vue, height: 800 } })).newPage(); p.on('pageerror', e => erreurs.push(e.message))
      for (const t of ['laiton', 'saphir', 'champagne', 'regie', 'monolithe', 'lampe', 'epure', 'cadran', 'aurore', 'atelier', 'studio', 'nuit']) {
        await p.goto(`http://127.0.0.1:8081/serveur.php?t=${t}&w=${w}${o}&muet=1&unite=db&echelle=1`); await p.evaluate(() => document.fonts.ready.then(() => 1)); await p.waitForTimeout(60)
        const m = await p.evaluate(b => {
          const x = document.querySelector(b), r = x.getBoundingClientRect(), i = x.querySelector('.evs-vol-muet'), k = i.getBoundingClientRect(), s = x.querySelector('[data-evs="volume"]'), cs = getComputedStyle(s), cv = document.createElement('canvas').getContext('2d')
          cv.font = cs.fontWeight + ' ' + cs.fontSize + ' ' + cs.fontFamily; const h = cv.measureText('100').actualBoundingBoxAscent, disque = r.width * 30 / 88, cy = r.top + r.height / 2
          return { valeur: cy - h / 2 - k.bottom, bord: disque - Math.hypot(k.width / 2, cy - k.top), couleur: getComputedStyle(i).color === cs.color, svg: !!i.querySelector('svg'), taille: k.width }
        }, B)
        verifier(`Icône, ${t}, ${w} px`, [true, true, true, true, true], [m.valeur >= 0, m.bord >= -0.5, m.couleur, m.svg, m.taille >= 10]); if (m.valeur < 0 || m.bord < -0.5) console.log('  ', JSON.stringify(m))
      }
      await p.context().close()
    }),
    // Glisser : au-delà de 75 % d'un mouvement continu
    (async () => {
      const p = await ouvrir('&vol=50'); await p.mouse.move(...await p.place(50, 38)); await p.mouse.down()
      for (let v = 52; v <= 90; v += 2) { await p.mouse.move(...await p.place(v, 38)); await p.waitForTimeout(15) }
      entre('Glisser jusqu\'à 90', 89, 91, await p.lu()); for (let v = 88; v >= 40; v -= 4) await p.mouse.move(...await p.place(v, 38)); entre('Puis redescendre à 40', 39, 41, await p.lu())
      // Ouverture du bas : pas de saut de 0 à 100
      for (let v = 36; v >= -14; v -= 4) await p.mouse.move(...await p.place(v, 38)); verifier('Glissé dans l\'ouverture du bas : 0', 0, await p.lu())
      await p.mouse.up(); await p.waitForTimeout(500); verifier('Relâché : ne bouge plus', 0, await p.lu()); await p.context().close()
    })(),
    // Contour maintenu loin du niveau : 75, puis montée peu à peu, arrêtée au relâchement
    (async () => {
      const p = await ouvrir('&vol=40'); await p.mouse.move(...await p.place(95, 38)); await p.mouse.down(); await p.waitForTimeout(300); verifier('Maintenu 0,3 s : rien encore', 40, await p.lu())
      await p.waitForTimeout(250); entre('Maintenu : 75 d\'abord', 75, 77, await p.lu()); await p.waitForTimeout(900); const v = await p.lu(); entre('Puis monte peu à peu', 78, 84, v); await p.mouse.up()
      const fin = await p.lu(); await p.waitForTimeout(600); verifier('Relâché : la montée s\'arrête', fin, await p.lu())
      await p.mouse.move(...await p.place(85, 38)); await p.mouse.down(); await p.waitForTimeout(1200); entre('Maintenu près du niveau : atteint et arrêté', 84, 86, await p.lu()); await p.mouse.up(); await p.context().close()
    })(),
    // Au doigt : tuile de téléphone et mini-tuile, boutons plus petits
    ...['&vol=50', '&vol=50&mini=1'].map(async o => {
      const p = await ouvrir(o, true), nom = o.includes('mini') ? 'Mini-tuile' : 'Téléphone'; await p.clic(25, 37); entre(nom + ', doigt : 50 vers 25', 24, 26, await p.lu())
      await p.waitForTimeout(300); await p.clic(95, 37); verifier(nom + ', doigt : 75 au plus', 75, await p.lu()); const n = (await p.envois()).length
      await p.waitForTimeout(300); await p.clic(30, 4); const e = await p.envois(); verifier(nom + ', doigt : centre = muet', [n + 1, null, 75], [e.length, e[n] && e[n][1], await p.lu()])
      const c = await p.context().newCDPSession(p), geste = async (type, v) => { const [x, y] = v === null ? [0, 0] : await p.place(v, 37); await c.send('Input.dispatchTouchEvent', { type, touchPoints: v === null ? [] : [{ x, y }] }) }
      await geste('touchStart', 75); for (let v = 78; v <= 92; v += 2) { await geste('touchMove', v); await p.waitForTimeout(20) } entre(nom + ', doigt : glisser à 92', 90, 93, await p.lu()); await geste('touchEnd', null); await p.context().close()
    })
  ])
  verifier('Aucune erreur de script', undefined, erreurs[0])
  await nav.close(); console.log(ok + ' réussis, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})().catch(e => { console.log('ARRÊT : ' + e.message.split('\n')[0]); process.exit(1) })
