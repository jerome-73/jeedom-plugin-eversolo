// Test : mode karaoké de la fenêtre Paroles : « À suivre » et « Playlists » montrent une petite pochette en début de ligne, ou une icône si l'image manque.
// Prérequis : simulateur 9529 et banc 8082 (biblio.php) ; usage : NODE_PATH=$(npm root -g) node tests/lecteur/karaoke-listes.js [dossier des captures]
const { chromium } = require('playwright')
let ok = 0, ko = 0
const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log('ÉCHEC : ' + nom + '\n  voulu  : ' + JSON.stringify(voulu) + '\n  obtenu : ' + JSON.stringify(obtenu)) } }
const carre = c => '<svg xmlns="http://www.w3.org/2000/svg" width="72" height="72"><rect width="72" height="72" fill="' + c + '"/><circle cx="36" cy="36" r="18" fill="white"/></svg>'
;(async () => {
  const nav = await chromium.launch(), erreurs = []
  await (await nav.newPage()).goto('http://127.0.0.1:8082/?type=paroles&karaoke=db') // première visite : le banc recopie les fichiers du plugin
  await Promise.all([['nuit', 375], ['studio', 375], ['standard', 760]].map(async ([affichage, l]) => {
    const p = await nav.newPage({ viewport: { width: l, height: 760 }, deviceScaleFactor: 2 }), images = []; p.setDefaultTimeout(6000); p.on('pageerror', e => erreurs.push(e.message))
    // Images imitées : la première de chaque liste est introuvable, les autres s'affichent
    let n = 0
    await p.route(/action=(imageBiblio|imageExterne)/, r => { const u = new URL(r.request().url()); images.push(u.searchParams.get('action') + ' ' + (u.searchParams.get('type') || '')); return n++ === 0 ? r.fulfill({ status: 404, body: '' }) : r.fulfill({ contentType: 'image/svg+xml', body: carre(n % 2 ? 'teal' : 'purple') }) })
    await p.goto('http://127.0.0.1:8082/?type=paroles&karaoke=db&affichage=' + affichage)
    await p.evaluate(() => { window.__exec = []; window.jeedom = window.jeedom || {}; jeedom.cmd = Object.assign(jeedom.cmd || {}, { execute: o => window.__exec.push(o) }) })
    for (const [bouton, icone, cmd] of [['file', 'fa-music', 43], ['playlist', 'fa-stream', 44]]) {
      n = 0; images.length = 0
      await p.click('[data-evs-kar="' + bouton + '"]'); await p.waitForSelector('[data-evs-kar-file] .evs-lh-ligne'); await p.waitForTimeout(500)
      const r = await p.evaluate(() => {
        const f = document.querySelector('[data-evs-kar-file]'), g = [...f.querySelectorAll('.evs-lh-ligne')]
        return { lignes: g.length, vignettes: g.filter(x => x.firstElementChild.className === 'evs-kar-vignette' && x.firstElementChild.offsetWidth === 36 && x.firstElementChild.offsetHeight === 36).length,
          icone: g[0].querySelector('i').className, images: g.filter(x => { const i = x.querySelector('img'); return i && i.naturalWidth > 0 }).length, rouge: g.filter(x => { const i = x.querySelector('img'); return i && i.complete && !i.naturalWidth }).length,
          deborde: g.some(x => x.scrollWidth > x.clientWidth + 1) || f.scrollWidth > f.clientWidth + 1, texte: g.every(x => x.querySelector('.evs-lh-texte').offsetWidth > 100) }
      })
      const nom = affichage + ', ' + bouton
      verifier(nom + ' : une vignette par ligne', [true, r.lignes], [r.lignes > 0, r.vignettes])
      verifier(nom + ' : icône si l\'image manque, sans image cassée', ['fas ' + icone, 0], [r.icone, r.rouge])
      verifier(nom + ' : images demandées à Jeedom', bouton === 'file' ? [3, 2, ['imageBiblio 4', 'imageExterne ']] : [r.lignes, r.lignes - 1, true], [images.length, r.images, bouton === 'file' ? [...new Set(images)].sort() : images.every(x => /^imageBiblio [48]$|^imageExterne /.test(x))])
      verifier(nom + ' : rien ne dépasse, le titre garde sa place', [false, true], [r.deborde, r.texte])
      if (process.argv[2]) await p.screenshot({ path: process.argv[2] + '/karaoke-' + bouton + '-' + affichage + '.png' })
      await p.click('[data-evs-kar-file] .evs-kar-vignette >> nth=1').catch(() => p.click('[data-evs-kar-file] .evs-kar-vignette')); verifier(nom + ' : un appui sur la vignette lance la ligne', [cmd, true], await p.evaluate(() => [window.__exec.pop().id, document.querySelector('[data-evs-kar-file]').hidden]))
    }
    await p.close()
  }))
  verifier('Aucune erreur dans la page', [], erreurs)
  await nav.close(); console.log(ok + ' réussis, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})().catch(e => { console.log('ARRÊT : ' + e.message.split('\n')[0]); process.exit(1) })
