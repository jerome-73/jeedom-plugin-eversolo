// Recopie de l'écran hors du réseau local : un message seul, aucune connexion au lecteur ; en local, la recopie essaie toujours.
// Prérequis : simulateur 9529 et banc 8082 (biblio.php) ; usage : node tests/lecteur/recopie-distance.js [dossier des captures]
const { chromium } = require('playwright'), dossier = process.argv[2] || '', BANC = 'http://127.0.0.1:8082'
let echecs = 0
/** Compare deux valeurs et compte les échecs */
function verifier(nom, attendu, obtenu) { const ok = JSON.stringify(attendu) === JSON.stringify(obtenu); if (!ok) echecs++; console.log((ok ? 'OK    ' : 'ECHEC ') + nom + (ok ? '' : ' : attendu ' + JSON.stringify(attendu) + ', obtenu ' + JSON.stringify(obtenu))) }
;(async () => {
  const b = await chromium.launch()
  // nom, adresse de Jeedom, adresse du navigateur vue par un relais ('' : aucune), à distance ?
  const cas = [['local', BANC, '', false], ['VPN', BANC, '100.101.5.6', false], ['5G en http', BANC, '8.8.4.4', true], ['adresse externe en https', 'https://maison.exemple.org', '', true], ['https en local', 'https://192.168.1.10', '', false]]
  for (const affichage of ['studio', 'nuit']) {
    for (const [nom, base, relais, distant] of cas) {
      const c = await b.newContext({ viewport: { width: 375, height: 700 }, ignoreHTTPSErrors: true }), p = await c.newPage(), sockets = [], erreurs = []
      p.setDefaultTimeout(8000); p.on('websocket', w => sockets.push(w.url())); p.on('pageerror', e => erreurs.push(e.message))
      await p.addInitScript(() => { const V = window.WebSocket; window.essais = 0; window.WebSocket = function (u) { window.essais++; return new V(u) } })
      // Toute adresse est servie par le banc, avec l'en-tête d'un relais si besoin
      await p.route('**/*', async r => { const u = new URL(r.request().url()), h = Object.assign({}, r.request().headers()); if (relais) h['x-forwarded-for'] = relais
        try { const x = await c.request.fetch(BANC + u.pathname + u.search, { method: r.request().method(), headers: h, data: r.request().postDataBuffer() || undefined }); await r.fulfill({ response: x }) } catch (e) { await r.abort() } })
      await p.goto(base + '/?type=recopie&affichage=' + affichage); await p.waitForTimeout(400)
      const r = await p.evaluate(() => { const v = s => { const e = document.querySelector(s); return !!(e && e.offsetParent) }; return { message: v('[data-evs-rc-distant]'), recopie: v('[data-evs-recopie]'), essais: window.essais, texte: document.querySelector('[data-evs-rc-distant]').textContent, large: document.documentElement.scrollWidth <= 375, etat: document.querySelector('.evs-rc-voile-bt').offsetParent ? document.querySelector('[data-evs-rc-detail]').textContent : '' } })
      const n = affichage + ', ' + nom
      verifier(n + ' : message seul', [distant, !distant], [r.message, r.recopie])
      verifier(n + ' : connexion au lecteur', !distant && !base.startsWith('https'), r.essais > 0)
      if (distant) verifier(n + ' : texte', true, /réseau local/.test(r.texte) && /VPN/.test(r.texte))
      if (nom === 'https en local') verifier(n + ' : explication du https gardée', true, /https/.test(r.etat))
      verifier(n + ' : rien ne dépasse, aucune erreur', [true, []], [r.large, erreurs])
      if (dossier && nom === '5G en http') await p.screenshot({ path: dossier + '/recopie-' + affichage + '.png' })
      await c.close()
    }
  }
  await b.close(); console.log(echecs ? echecs + ' échec(s)' : 'Aucun échec'); process.exit(echecs ? 1 : 0)
})()
