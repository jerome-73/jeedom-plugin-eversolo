// Test : la barre d'information du bas tient sur une seule ligne, sans dépassement ni texte coupé ; à gauche DSP, Equ, Style, Caisson,
// à droite répétition, format de sortie, réveil (collés au bord droit, quoi qui soit affiché), et l'afficheur toujours au milieu entre les deux
// (12 affichages, téléphone, tuile moyenne et large, formats court, long et inconnu, avec et sans réveil, répétition et indicateurs actifs). Usage : (serveur) php -S 127.0.0.1:8081 -t tests/tuile tests/tuile/serveur.php ; NODE_PATH=$(npm root -g) node tests/tuile/etats.js
const { chromium } = require('playwright')
const affichages = 'laiton atelier aurore cadran champagne epure lampe monolithe regie saphir studio nuit'.split(' ')
const ORDRE = ['etat_dsp', 'etat_egaliseur', 'etat_style', 'etat_caisson', 'afficheur', 'etat_mode', 'sortie_dac', 'etat_reveil']
// Indicateurs actifs, format de sortie, réveil, mode de lecture
const cas = [['', 'PCM 44,1 kHz', '07:00', '3'], ['dsp,eq,style,caisson', 'PCM 352,8 kHz', '10:15', '3'], ['eq', '', '07:00', '3'], ['style', '', '', '3'], ['eq,style', 'DSD 11,2 MHz', '', '3'], ['eq', 'PCM 192 kHz', '07:00', '3'], ['dsp', 'PCM 768 kHz', '10:15', '0'], ['caisson', '', '', '0']]
const texteMode = { 3: 'Répéter tout', 0: '0' }
// Mesure la barre : éléments visibles dans l'ordre, écarts, bords
const mesurer = () => {
  const barre = document.querySelector('.evs-etats'), cadre = barre.getBoundingClientRect(), st = getComputedStyle(barre), vus = [...barre.querySelectorAll('.evs-etat, .evs-afficheur')].filter(x => x.getBoundingClientRect().width)
  const r = vus.map(x => x.getBoundingClientRect()), noms = vus.map(x => x.getAttribute('data-evs') || 'afficheur'), v = noms.indexOf('afficheur'), dac = barre.querySelector('.evs-sortie-dac > span:last-child')
  const milieu = v < 0 ? 0 : ((r[v].left - (v ? r[v - 1].right : cadre.left + parseFloat(st.paddingLeft))) - ((r[v + 1] ? r[v + 1].left : cadre.right - parseFloat(st.paddingRight)) - r[v].right))
  return { noms, milieu: Math.round(milieu * 10) / 10, ligne: r.every(x => Math.abs((x.top + x.bottom) / 2 - (r[0].top + r[0].bottom) / 2) < 1.5), droite: Math.round(cadre.right - parseFloat(st.paddingRight) - r[r.length - 1].right), gauche: Math.round(r[0].left - cadre.left - parseFloat(st.paddingLeft)),
    suite: r.every((x, i) => !i || x.left >= r[i - 1].right + 1), entier: (() => { if (!dac.getClientRects().length) return true; const l = dac.getBoundingClientRect().width; dac.style.flex = 'none'; const vrai = dac.getBoundingClientRect().width; dac.style.flex = ''; return vrai <= l + 0.05 })(), dedans: barre.scrollWidth <= barre.clientWidth }
}
;(async () => {
  const nav = await chromium.launch(); let ko = 0, faits = 0
  const lots = [343, 371, 412, 640, 760, 1000].flatMap(l => affichages.map(t => [l, t]))
  await Promise.all([0, 1, 2, 3].map(async lot => {
    const p = await (await nav.newContext({ viewport: { width: 1010, height: 700 }, deviceScaleFactor: lot % 2 + 1 })).newPage(); p.setDefaultTimeout(8000)
    while (lots.length) {
      const [l, t] = lots.shift()
      for (const [k, [indic, dac, reveil, mode]] of cas.entries()) {
        if (k > 1 && k !== 5 && l > 412 && l !== 640) continue // les cas courts tiennent partout s'ils tiennent sur une tuile moyenne
        await p.setViewportSize({ width: l + 4, height: 700 })
        await p.goto(`http://127.0.0.1:8081/serveur.php?w=${l}&marge=2&charge=1&listes=1&cat=plusieurs&t=${t}&indic=${indic}&dac=${encodeURIComponent(dac)}&reveil=${reveil}&mode=${encodeURIComponent(texteMode[mode])}`); await p.evaluate(() => document.fonts.ready.then(() => 1)); await p.waitForTimeout(130)
        const r = await p.evaluate(mesurer), attendus = ORDRE.filter(x => !(x === 'sortie_dac' && !dac) && !(x === 'etat_reveil' && !reveil) && !(x === 'etat_mode' && mode === '0')), actifs = { dsp: 'etat_dsp', eq: 'etat_egaliseur', style: 'etat_style', caisson: 'etat_caisson' }
        // Au plus serré, les indicateurs éteints peuvent s'effacer ; les actifs et la droite restent toujours ; l'afficheur manque pour Studio, Nuit et les affichages en texte
        const manquants = attendus.filter(x => !r.noms.includes(x) && x !== 'afficheur' && !(ORDRE.indexOf(x) < 4 && l < 420 && !indic.split(',').some(i => actifs[i] === x)))
        const ordre = r.noms.join() === ORDRE.filter(x => r.noms.includes(x)).join(), bon = ordre && !manquants.length && Math.abs(r.milieu) <= 1 && r.ligne && r.suite && r.entier && r.dedans && Math.abs(r.gauche) <= 1 && (Math.abs(r.droite) <= 1 || (mode === '0' && !dac && !reveil))
        faits++; if (!bon) { ko++; console.log(`ÉCHEC : ${t} ${l} px, indicateurs « ${indic} », format « ${dac} », réveil « ${reveil} » : ` + JSON.stringify({ manquants, ...r })) }
      }
    }
  }))
  // Un indicateur n'est visible que si son réglage concerne la sortie en cours ; il suit un changement de sortie sans recharger la page
  for (const [t, l] of [['laiton', 1000], ['nuit', 640], ['saphir', 1000], ['saphir', 390]]) {
    const p = await nav.newPage({ viewport: { width: l + 4, height: 700 }, deviceScaleFactor: 2 }); await p.goto(`http://127.0.0.1:8081/serveur.php?w=${l}&marge=2&listes=1&t=${t}&indic=dsp,eq&sans=1&dac=PCM%2044,1%20kHz&reveil=18:45&mode=${encodeURIComponent('Répéter tout')}`); await p.waitForTimeout(300)
    const lire = () => p.evaluate(() => ['dsp', 'egaliseur', 'style', 'caisson'].filter(c => !document.querySelector('[data-evs="etat_' + c + '"]').hidden).map(c => c + (document.querySelector('[data-evs="etat_' + c + '"]').classList.contains('evs-actif') ? '+' : '')).join())
    const maj = (nom, valeur) => p.evaluate(([n, v]) => { const c = window.evsDonneesTest.commandes[n]; window.eversoloTuiles.parCmd[c.id].forEach(f => f(String(v))) }, [nom, valeur])
    const suite = [await lire()]
    for (const x of [['indicateurs', 'dsp,style,caisson'], ['dsp', 0], ['indicateurs', 'aucun'], ['indicateurs', 'dsp,egaliseur,style,caisson'], ['dsp', 1]]) { await maj(...x); suite.push(await lire()) }
    const voulu = JSON.stringify(['egaliseur+,style', 'dsp+,style,caisson', 'dsp,style,caisson', '', 'dsp,egaliseur+,style,caisson', 'dsp+,egaliseur+,style,caisson'])
    faits++; if (JSON.stringify(suite) !== voulu) { ko++; console.log('ÉCHEC : indicateurs selon la sortie, ' + t + '\n  voulu  : ' + voulu + '\n  obtenu : ' + JSON.stringify(suite)) }
    await p.close()
  }
  await nav.close(); console.log((faits - ko) + ' réussis, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})().catch(e => { console.log('ARRÊT : ' + e.message.split('\n')[0]); process.exit(1) })
