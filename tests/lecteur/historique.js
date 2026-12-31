// Filtres de l'historique du lecteur, fenêtre Streaming : un service absent des récents mais présent dans une file précédente
// (SoundCloud, Amazon Music) a son filtre tout seul ; il montre ses titres, relancés par leur file ; « Tous » revient aux récents.
// Prérequis : simulateur 9529 et banc 8082 (biblio.php) ; usage : node tests/lecteur/historique.js
const { chromium } = require('playwright')
let echecs = 0
/** Compare deux valeurs et compte les échecs */
function verifier(nom, attendu, obtenu) { const ok = JSON.stringify(attendu) === JSON.stringify(obtenu); if (!ok) echecs++; console.log((ok ? 'OK    ' : 'ECHEC ') + nom + (ok ? '' : ' : attendu ' + JSON.stringify(attendu) + ', obtenu ' + JSON.stringify(obtenu))) }
/** Services des lignes visibles dans l'onglet « Récemment écoutés », sans doublon */
const visibles = p => p.evaluate(() => [...new Set([...document.querySelectorAll('[data-evs-lh-panneau="recents"] .evs-lh-ligne')].filter(l => l.offsetParent).map(l => l.getAttribute('data-evs-service')))])
;(async () => {
  const b = await chromium.launch()
  for (const [affichage, largeur] of [['studio', 760], ['studio', 375], ['standard', 760]]) {
    const p = await b.newPage({ viewport: { width: largeur, height: 900 } }), envois = [], n = affichage + ' ' + largeur
    p.setDefaultTimeout(8000)
    const erreurs = []; p.on('pageerror', e => erreurs.push(e.message))
    p.on('request', r => { if (r.method() === 'POST') envois.push(r.postData() || '') })
    await p.goto('http://127.0.0.1:8082/?type=services&affichage=' + affichage)
    await p.waitForSelector('[data-evs-lh-filtre="SoundCloud"]')
    const filtres = await p.evaluate(() => [...document.querySelectorAll('[data-evs-lh-filtre]')].map(x => x.textContent))
    verifier(n + ' : un filtre par service écouté', ['Amazon Music', 'Apple Music', 'Qobuz', 'SoundCloud', 'Tous'], [...filtres].sort())
    verifier(n + ' : rangés comme les icônes', true, await p.evaluate(() => { const r = [...document.querySelectorAll('[data-evs-lh-rang]')].map(x => Number(x.getAttribute('data-evs-lh-rang'))); return r.every((x, i) => !i || r[i - 1] <= x) }))
    verifier(n + ' : au départ, les récents', ['Apple Music', 'Qobuz'], (await visibles(p)).sort())
    await p.click('[data-evs-lh-filtre="SoundCloud"]'); verifier(n + ' : SoundCloud seul', ['SoundCloud'], await visibles(p))
    await p.click('[data-evs-lh-filtre="Amazon Music"]'); verifier(n + ' : Amazon Music seul', ['Amazon Music'], await visibles(p))
    await p.click('[data-evs-lh-filtre="Qobuz"]'); verifier(n + ' : Qobuz seul', ['Qobuz'], await visibles(p))
    await p.click('[data-evs-lh-filtre="tous"]'); verifier(n + ' : retour aux récents', ['Apple Music', 'Qobuz'], (await visibles(p)).sort())
    await p.click('[data-evs-lh-filtre="SoundCloud"]'); envois.length = 0
    await p.click('[data-evs-lh-liste="service"] .evs-lh-ligne:visible')
    await p.waitForTimeout(300)
    verifier(n + ' : relancé par sa file', true, envois.some(e => /lecteurRelancer/.test(e) && /queue1797705104493/.test(e) && /501/.test(e)))
    verifier(n + ' : titre, artiste et album envoyés pour le retrouver', true, envois.some(e => /nom=Titre\+SoundCloud/.test(e) && /artiste=Artiste\+S/.test(e) && /album=/.test(e)))
    // Nom de la file au-dessus de ses titres ; onglet « Files de lecture » : boutons refaits après une relance, la liste affichée reste
    verifier(n + ' : origine des titres écrite', true, /^File du \d\d\/\d\d, \d\d h \d\d$/.test(await p.evaluate(() => document.querySelector('[data-evs-lh-service="SoundCloud"] .evs-lh-origine').textContent)))
    const puces = () => p.evaluate(() => [...document.querySelectorAll('[data-evs-lh-file]')].map(x => x.textContent + (x.getAttribute('aria-pressed') === 'true' ? '*' : '')).join(' '))
    await p.click('[data-evs-lh-onglet="files"]'); await p.waitForSelector('[data-evs-lh-liste="files"] .evs-lh-ligne'); const depart = await puces()
    verifier(n + ' : la file en cours ouverte d\'abord', 'En cours* File 1 File 2 File 3 File 4', depart)
    await p.click('[data-evs-lh-file="queue1797704240503"]'); await p.waitForFunction(() => { const l = document.querySelector('[data-evs-lh-liste="files"] .evs-lh-ligne'); return l && l.getAttribute('data-evs-file') === 'queue1797704240503' })
    const noms = () => p.evaluate(() => [...document.querySelectorAll('[data-evs-lh-liste="files"] .evs-lh-ligne b')].map(x => x.textContent).join('|')), avant = await noms()
    // Réponse du lecteur après la relance (captures) : la 2e file n'existe plus, une nouvelle est en tête
    await p.route('**/eversolo.ajax.php', r => /mode=files/.test(r.request().postData() || '') ? r.fulfill({ contentType: 'application/json', body: JSON.stringify({ state: 'ok', result: { files: [['En cours', ''], ['File 1', 'queue1797800000000'], ['File 2', 'queue1797705104493'], ['File 3', 'queue1797704196282']].map(f => ({ nom: f[0], fichier: f[1] })) } }) }) : r.continue())
    await p.click('[data-evs-lh-liste="files"] .evs-lh-ligne >> nth=1'); await p.waitForSelector('[data-evs-lh-file="queue1797800000000"]')
    verifier(n + ' : file relancée passée « En cours », liste inchangée', ['En cours* File 1 File 2 File 3', true], [await puces(), avant === await noms()])
    verifier(n + ' : aucun débordement, aucune erreur', [true, []], [await p.evaluate(() => { const z = document.querySelector('.evs-lh-puces'); return z.scrollWidth <= z.clientWidth + 1 || getComputedStyle(z).overflowX !== 'visible' }), erreurs])
    if (process.env.CAPTURE) await p.locator('.evs-lh-histo').screenshot({ path: process.env.CAPTURE + '-' + affichage + largeur + '.png' })
    await p.close()
  }
  await b.close(); console.log(echecs ? echecs + ' échec(s)' : 'Aucun échec'); process.exit(echecs ? 1 : 0)
})()
