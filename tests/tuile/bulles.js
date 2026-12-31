// Test : info-bulles au doigt (eversolo.bulle.js) sur la tuile et dans les fenêtres : appui maintenu, glissement, relâchement sans action, appui bref intact,
// simple appui sur un indicateur, exceptions (+ et −, volume, barre de temps, curseurs, saisie), défilement, bords de l'écran, option de l'équipement désactivée.
// Usage : (serveurs) php -S 127.0.0.1:8081 -t tests/tuile tests/tuile/serveur.php ; php -S 127.0.0.1:8082 tests/lecteur/biblio.php ; NODE_PATH=$(npm root -g) node tests/tuile/bulles.js
const { chromium } = require('playwright')
let ok = 0, ko = 0
const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log('ÉCHEC : ' + nom + '\n  voulu  : ' + JSON.stringify(voulu) + '\n  obtenu : ' + JSON.stringify(obtenu)) } }
;(async () => {
  const nav = await chromium.launch(), erreurs = []
  const ouvrir = async (adresse, l, h) => {
    const p = await (await nav.newContext({ viewport: { width: l || 390, height: h || 800 }, hasTouch: true, isMobile: true })).newPage(); p.setDefaultTimeout(5000); p.on('pageerror', e => erreurs.push(e.message))
    await p.goto(adresse); await p.waitForTimeout(250)
    await p.evaluate(() => { window.envois = []; window.clics = 0; window.jeedom = { cmd: { execute: q => { envois.push(q.id); if (q.success) q.success() } } }; document.addEventListener('click', () => { window.clics++ }) })
    const c = await p.context().newCDPSession(p), touche = (type, x, y) => c.send('Input.dispatchTouchEvent', { type, touchPoints: type === 'touchEnd' ? [] : [{ x, y }] })
    p.centre = async s => { const e = p.locator(s).first(); await e.scrollIntoViewIfNeeded(); const b = await e.boundingBox(); return [b.x + b.width / 2, b.y + b.height / 2] }
    p.poser = (x, y) => touche('touchStart', x, y); p.glisser = (x, y) => touche('touchMove', x, y); p.lever = () => touche('touchEnd')
    p.bulle = () => p.evaluate(() => { const b = document.querySelector('.evs-bulle-doigt'); if (!b || b.style.display === 'none') return null; const r = b.getBoundingClientRect(); return { t: b.textContent, h: r.top, b: r.bottom, dans: r.left >= 0 && r.right <= innerWidth && r.top >= 0 && r.bottom <= innerHeight } })
    p.texte = async () => { const b = await p.bulle(); return b && b.t }
    p.faits = () => p.evaluate(() => [envois.length, window.clics])
    return p
  }
  const T = 'http://127.0.0.1:8081/serveur.php?t=laiton&w=366&marge=12&listes=1&indic=dsp,eq,style,caisson&dac=PCM%20192%20kHz&mode=0&reveil=07:00&prochain=3600', SUIV = '[data-evs-action="suivant"]', PREC = '[data-evs-action="precedent"]'
  await Promise.all([
    // Appui maintenu, glissement, relâchement
    (async () => {
      const p = await ouvrir(T), [x, y] = await p.centre(SUIV), [x2, y2] = await p.centre(PREC)
      await p.poser(x, y); await p.waitForTimeout(250); verifier('Avant une demi-seconde : rien', null, await p.bulle())
      await p.waitForTimeout(350); const b = await p.bulle(); verifier('Maintenu : bulle dans l\'écran, au-dessus du doigt', ['Suivant', true, true], [b && b.t, b && b.dans, b && b.b <= y - 30])
      await p.glisser(x2, y2); verifier('Glissé vers « Précédent »', 'Précédent', await p.texte()); await p.glisser(x2, y2 - 300); const v = await p.texte(); verifier('Glissé ailleurs : la bulle suit ou se cache', true, v !== 'Précédent')
      await p.glisser(x, y); verifier('Revenu', 'Suivant', await p.texte()); await p.lever(); await p.waitForTimeout(150); verifier('Relâché : bulle partie, rien de lancé', [null, 0, 0], [await p.bulle(), ...await p.faits()])
      await p.waitForTimeout(500); await p.touchscreen.tap(x, y); await p.waitForTimeout(100); verifier('Appui bref : l\'action, sans bulle', [null, 1, 1], [await p.bulle(), ...await p.faits()]); await p.context().close()
    })(),
    // Indicateurs du bas : simple appui
    (async () => {
      const p = await ouvrir(T)
      for (const [s, voulu] of [['etat_dsp', /DSP/], ['etat_egaliseur', /galiseur/], ['etat_reveil', /28 décembre/], ['sortie_dac', /DAC/]]) {
        const [x, y] = await p.centre(`[data-evs="${s}"]`); await p.touchscreen.tap(x, y); await p.waitForTimeout(80); const b = await p.bulle(); verifier('Appui simple, ' + s, [true, true], [!!b && voulu.test(b.t), !!b && b.dans]); if (b && !voulu.test(b.t)) console.log('  ', b.t)
      }
      await p.touchscreen.tap(3, 3); await p.waitForTimeout(80); verifier('Appui ailleurs : bulle remplacée ou partie', true, !/DAC/.test(await p.texte() || ''))
      await p.touchscreen.tap(...await p.centre('[data-evs="etat_dsp"]')); await p.waitForTimeout(3200); verifier('Bulle partie d\'elle-même', null, await p.bulle()); await p.context().close()
    })(),
    // Exceptions et défilement
    (async () => {
      const p = await ouvrir(T)
      for (const s of ['[data-evs-action="plus"]', '[data-evs-action="moins"]', '.evs-bouton-volume', '.evs-barre']) { const c = await p.centre(s); await p.poser(...c); await p.waitForTimeout(600); verifier('Aucune bulle : ' + s, null, await p.bulle()); await p.lever(); await p.waitForTimeout(80) }
      const [x, y] = await p.centre(SUIV); await p.poser(x, y); await p.glisser(x, y - 30); await p.waitForTimeout(600); verifier('Défilement : aucune bulle', null, await p.bulle()); await p.lever(); await p.context().close()
    })(),
    // Jeedom retire « title » et garde le texte dans sa bulle ; texte tenu à jour par le plugin (evsBulle) d'abord
    (async () => {
      const p = await ouvrir(T); await p.evaluate(() => { const a = document.querySelector('[data-evs="etat_dsp"]'), b = document.querySelector('[data-evs="etat_reveil"]'); [a, b].forEach(x => { x.removeAttribute('title'); x._tippy = { props: { content: 'Texte de Jeedom' }, setProps() {}, setContent() {} } }); a.evsBulle = null; b.evsBulle = 'Texte du plugin' })
      const lus = []; for (const s of ['etat_dsp', 'etat_reveil']) { await p.touchscreen.tap(...await p.centre(`[data-evs="${s}"]`)); await p.waitForTimeout(80); lus.push(await p.texte()) } verifier('Texte gardé par Jeedom, puis par le plugin', ['Texte de Jeedom', 'Texte du plugin'], lus); await p.context().close()
    })(),
    // Option désactivée : comme avant, un appui lent lance l'action
    (async () => {
      const p = await ouvrir(T + '&sansbulle=1'), c = await p.centre(SUIV); await p.poser(...c); await p.waitForTimeout(700); verifier('Option désactivée : pas de bulle', null, await p.bulle()); await p.lever()
      await p.touchscreen.tap(...await p.centre('[data-evs="etat_dsp"]')); await p.waitForTimeout(80); verifier('Option désactivée : indicateur', null, await p.bulle()); await p.context().close()
    })(),
    // Plein écran et haut de l'écran : la bulle reste visible, devant la tuile
    (async () => {
      const p = await ouvrir(T); await p.touchscreen.tap(...await p.centre('[data-evs-action="plein"]')); await p.waitForTimeout(400); const [x, y] = await p.centre('[data-evs-action="plein"]'); await p.poser(x, y); await p.waitForTimeout(600); const b = await p.bulle()
      verifier('Plein écran, en haut : bulle visible, hors du doigt', [true, true], [!!b && b.dans, !!b && (b.b < y - 20 || b.h > y + 20)]); await p.lever(); await p.waitForTimeout(100); verifier('Toujours en plein écran', true, await p.evaluate(() => !!document.querySelector('.evs-plein'))); await p.context().close()
    })(),
    // 10 templates, Studio et Nuit, clair et sombre : contraste de la bulle
    ...['sombre', 'clair'].map(async v => {
      const p = await ouvrir(T)
      for (const t of ['laiton', 'saphir', 'champagne', 'regie', 'monolithe', 'lampe', 'epure', 'cadran', 'aurore', 'atelier', 'studio', 'nuit']) {
        await p.goto(T.replace('t=laiton', 't=' + t) + '&v=' + v + '&theme=' + (v === 'clair' ? 'light' : 'dark')); await p.waitForTimeout(150); const c = await p.centre('[data-evs="etat_dsp"]'); await p.touchscreen.tap(...c); await p.waitForTimeout(60)
        const r = await p.evaluate(() => { const b = document.querySelector('.evs-bulle-doigt'); if (!b) return null; const lum = s => { const n = s.match(/[\d.]+/g).map(Number); return 0.299 * n[0] + 0.587 * n[1] + 0.114 * n[2] }, cs = getComputedStyle(b); return Math.abs(lum(cs.color) - lum(cs.backgroundColor)) > 150 })
        verifier(`Bulle lisible, ${t} ${v}`, true, r)
      }
      await p.context().close()
    }),
    // Fenêtres du plugin
    (async () => {
      const W = 'http://127.0.0.1:8082/?type=paroles&karaoke=pourcent&doigt='
      const p = await ouvrir(W + '1'), c = await p.centre('[data-evs-kar="suivant"]'); await p.poser(...c); await p.waitForTimeout(600); verifier('Fenêtre : bulle', true, /uivant/.test(await p.texte() || '')); await p.lever(); await p.waitForTimeout(150); verifier('Fenêtre : rien de lancé', 0, (await p.faits())[0])
      const m = await p.centre('[data-evs-kar=volume_baisser]'); await p.poser(...m); await p.waitForTimeout(600); verifier('Fenêtre : « − » garde son maintien', [null, true], [await p.bulle(), (await p.faits())[0] > 0]); await p.lever(); await p.context().close()
      const q = await ouvrir(W + '0'); await q.poser(...await q.centre('[data-evs-kar="suivant"]')); await q.waitForTimeout(600); verifier('Fenêtre, option désactivée', null, await q.bulle()); await q.lever(); await q.context().close()
    })()
  ])
  verifier('Aucune erreur de script', undefined, erreurs[0])
  await nav.close(); console.log(ok + ' réussis, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})().catch(e => { console.log('ARRÊT : ' + e.message.split('\n')[0] + (e.stack.match(/bulles\.js:\d+/g) || []).join(' ')); process.exit(1) })
