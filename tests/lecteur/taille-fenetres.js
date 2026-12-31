// Fenêtres de la tuile à la taille de leur contenu sur ordinateur (desktop/js/eversolo.taille.js), avec le vrai script d'ouverture et une fausse fenêtre jeeDialog.
// Prérequis : bancs 8082 (biblio.php), 8083 (reglages/serveur.php), 8092 (style-sonore.php) et 8094 (albums.php), simulateur 9529 ; usage : node tests/lecteur/taille-fenetres.js [dossier des captures]
const { chromium } = require('playwright'), dossier = process.argv[2] || '', BANCS = { reglages: 8092, albums: 8094 }
let echecs = 0
/** Affiche une vérification et compte les échecs ; @param detail montré seulement en cas d'échec */
const verifier = (nom, bon, detail) => { if (!bon) echecs++; console.log((bon ? 'OK    ' : 'ECHEC ') + nom + (bon ? '' : ' : ' + JSON.stringify(detail))) }
/** Fausse fenêtre de Jeedom : barre de titre et contenu lu par fetch (fonction exécutée dans la page) */
const imiter = () => {
  const css = document.createElement('style')
  css.textContent = '.jeeDialog{position:fixed;z-index:1110;background:#444;overflow:hidden}.jeeDialogTitle{height:26px;background:#ccc}.jeeDialogContent{height:calc(100% - 26px);overflow:auto;box-sizing:border-box}'
  document.head.appendChild(css)
  window.jeeDialog = { dialog: o => {
    const d = document.createElement('div'); d.id = o.id; d.className = 'jeeDialog jeeDialogMain'
    Object.assign(d.style, o.fullScreen ? { width: '100%', height: '100%', left: 0, top: 0 } : { width: o.width, height: o.height, left: (innerWidth - parseFloat(o.width)) / 2 + 'px', top: '60px' })
    d.innerHTML = '<div class="jeeDialogTitle"><span class="title"></span></div><div class="jeeDialogContent"></div>'
    d._jeeDialog = { options: o, destroy: () => d.remove(), close: () => d.remove() }; document.body.appendChild(d)
    fetch(o.contentUrl).then(r => r.text()).then(t => { const x = new DOMParser().parseFromString(t, 'text/html'); d.querySelector('.jeeDialogContent').appendChild(document.createRange().createContextualFragment(x.body.innerHTML)) })
  } }
}
/** Mesures de la fenêtre ouverte (fonction exécutée dans la page) : L et H sa taille, vide sous le contenu, reste à faire défiler, débordement en largeur, écart au centre */
const mesurer = () => {
  const d = document.getElementById('md_eversoloListes'), z = d.querySelector('.jeeDialogContent'), m = d.querySelector('.evs-modale, .evs-modale-std, .evs-fen'), c = d.getBoundingClientRect()
  return { L: d.offsetWidth, H: d.offsetHeight, haut: Math.round(c.top), vide: Math.round(c.bottom - m.getBoundingClientRect().bottom), reste: z.scrollHeight - z.clientHeight, large: z.scrollWidth - z.clientWidth, centre: Math.round(Math.abs(c.left + c.width / 2 - innerWidth / 2)) }
}
;(async () => {
  let script = ''
  // Le banc recopie le code du plugin au premier appel : réponse incomplète possible
  for (let i = 0; i < 8 && !script; i++) script = ((await (await fetch('http://127.0.0.1:8082/?script=1')).text()).match(/<script>([\s\S]*)<\/script>/) || [])[1] || ''
  const b = await chromium.launch()
  /** Ouvre une fenêtre du plugin ; @param type, nombre voir eversoloOuvrirListe ; o { l, h, a, suite } écran, affichage, paramètres du banc */
  const ouvrir = async (type, nombre, o = {}) => {
    const h = 'http://127.0.0.1:' + (BANCS[type] || 8082), p = await b.newPage({ viewport: { width: o.l || 1440, height: o.h || 900 } }); p.setDefaultTimeout(8000); p.erreurs = []; p.on('pageerror', e => p.erreurs.push(e.message))
    await p.route(u => !/^127\.0\.0\.1$/.test(u.hostname), r => r.abort())
    await p.route('**/index.php?*modal=listes*', async r => {
      let corps = ''
      for (let i = 0; i < 6 && !corps.includes('evs-fen'); i++) corps = await (await fetch(h + '/?type=' + type + '&affichage=' + (o.a || 'nuit') + '&couleur=foret&sombre=1' + (o.suite || ''))).text()
      r.fulfill({ status: 200, contentType: 'text/html', body: corps })
    })
    await p.route(h + '/vide', r => r.fulfill({ status: 200, contentType: 'text/html', body: '<!DOCTYPE html><html><body data-theme="core2019_Dark" style="margin:0;background:#1d1f22;color:#eee;font:14px sans-serif"></body></html>' }))
    await p.goto(h + '/vide'); await p.addScriptTag({ content: script }); await p.evaluate(imiter)
    await p.evaluate(([t, n]) => window.eversoloOuvrirListe(12, t, t, n), [type, nombre]); await p.waitForSelector('#md_eversoloListes :is(.evs-modale, .evs-modale-std, .evs-fen)', { state: 'attached' }); await p.waitForTimeout(700)
    return p
  }
  const clore = async (p, nom) => { if (dossier) await p.screenshot({ path: dossier + '/' + nom + '.png' }); verifier(nom + ' : aucune erreur JavaScript', !p.erreurs.length, p.erreurs); await p.close() }
  /** Fenêtre juste : ni vide sous le contenu (sauf à la hauteur la plus petite), ni liste coupée sans raison, ni débordement en largeur */
  const juste = (r, plafond) => r.large <= 0 && r.centre <= 2 && r.H <= plafond && (r.reste > 0 ? r.H === plafond : r.vide <= 2 || r.H === 150)

  // Toutes les fenêtres, à l'ouverture ; dernier nombre : hauteur au plus
  const TOUTES = [['veille', 0, 800], ['ecran', 1, 800], ['connect', 3, 800], ['applis', 6, 800], ['playlists', 0, 560], ['playlistAjout', 0, 560], ['bibliotheque', 0, 560], ['favoris', 0, 640], ['radios', 0, 680], ['podcasts', 0, 680], ['applemusic', 0, 680], ['qobuz', 0, 680], ['soundcloud', 0, 680], ['paroles', 0, 560], ['recopie', 0, 800], ['albums', 0, 720], ['file', 0, 560]]
  for (const [ecran, affichage] of [[[1440, 900], 'nuit'], [[1024, 600], 'studio'], [[1440, 900], 'standard']]) {
    for (let i = 0; i < TOUTES.length; i += 6) await Promise.all(TOUTES.slice(i, i + 6).map(async ([type, nombre, plafond]) => {
      const p = await ouvrir(type, nombre, { l: ecran[0], h: ecran[1], a: affichage, suite: ['connect', 'applis'].includes(type) ? '&coche=connect:airplay,connect:spotify' : '' }), r = await p.evaluate(mesurer)
      verifier(type + ' (' + ecran.join('×') + ', ' + affichage + ') : à la taille du contenu', juste(r, Math.min(plafond, ecran[1] - 100)), r); await clore(p, type + '-' + ecran[0] + '-' + affichage)
    }))
  }

  // Réglages avancés : la hauteur suit l'onglet, la largeur ne bouge pas, en lecture comme en modification
  await Promise.all([[1440, 900], [1100, 640]].map(async ([l, h]) => {
    const p = await ouvrir('reglages', 0, { l, h }), faux = [], coupees = [], hauteurs = new Set()
    for (const mode of ['lecture', 'modification']) {
      if (mode === 'modification') { await p.locator('.evs-reg-act button', { hasText: 'Modifier' }).first().click(); await p.waitForTimeout(700) }
      for (let i = 0; i < await p.locator('.evs-reg-onglets button').count(); i++) {
        const o = p.locator('.evs-reg-onglets button').nth(i); await o.click(); await p.waitForTimeout(100)
        const r = await p.evaluate(mesurer); hauteurs.add(r.H); if (!juste(r, h - 100) || r.L !== 1000 || r.haut !== 60) faux.push([mode, await o.textContent(), r])
        // Info-bulles entières dans la fenêtre, même courte
        coupees.push(...await p.evaluate(() => { const f = document.getElementById('md_eversoloListes').getBoundingClientRect(); return [...document.querySelectorAll('.evs-reg-i')].filter(i => { const q = i.getBoundingClientRect(); return i.offsetParent && q.top >= f.top && q.bottom <= f.bottom }).filter(i => {
          i.dispatchEvent(new MouseEvent('mouseover', { bubbles: true })); const q = document.querySelector('.evs-reg-bulle').getBoundingClientRect(); i.dispatchEvent(new MouseEvent('mouseout', { bubbles: true })); return q.top < f.top || q.bottom > f.bottom + 1 || q.left < f.left || q.right > f.right + 1 }).map(i => i.getAttribute('data-i').slice(0, 60)) }))
      }
    }
    verifier('réglages avancés (' + l + '×' + h + ') : chaque onglet à sa hauteur, ' + hauteurs.size + ' hauteurs, largeur de 1000', !faux.length && hauteurs.size > 3, faux)
    verifier('info-bulles entières dans la fenêtre (' + l + '×' + h + ')', !coupees.length, coupees)
    if (l === 1440) {
      // Liste ouverte dans un onglet court : entière, par-dessus la fenêtre
      await p.route(u => /ajax/.test(u.href), async r => { if (/action=commun/.test(r.request().url())) return r.continue(); // styles et scripts communs
     
        const corps = r.request().postData() || ''; if (!corps.includes('reglagesChoix')) return r.continue()
        r.fulfill({ status: 200, contentType: 'application/json', body: await (await fetch('http://127.0.0.1:8083/?ajax=1&cas=std', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: corps })).text() })
      })
      for (const onglet of ['Lecture']) {
        await p.locator('.evs-reg-onglets button', { hasText: onglet }).click(); await p.waitForTimeout(150); await p.locator('.evs-reg-sel:visible:not([disabled])').last().click(); await p.waitForTimeout(250)
        const m = await p.evaluate(() => { const l = document.querySelector('.evs-ls-menu'), r = l && l.getBoundingClientRect(), g = l && (l.querySelector('.evs-ls-rangs') || l); return l && { haut: r.top, bas: r.bottom, H: r.height, cache: g.scrollHeight - g.clientHeight } })
        verifier(onglet + ' : liste à choix utilisable dans une fenêtre courte', m && m.haut >= 0 && m.bas <= 900 && (m.cache <= 1 || m.H > 250), m)
        if (dossier) await p.screenshot({ path: dossier + '/liste-' + onglet + '.png' })
        await p.keyboard.press('Escape'); await p.waitForTimeout(150)
      }
      // Retaillée à la main : plus touchée
      await p.evaluate(() => { document.getElementById('md_eversoloListes').style.height = '733px' }); await p.locator('.evs-reg-onglets button', { hasText: 'DSP' }).click(); await p.waitForTimeout(250)
      verifier('fenêtre retaillée à la main : laissée telle quelle', (await p.evaluate(mesurer)).H === 733, await p.evaluate(mesurer))
    }
    await clore(p, 'reglages-' + l)
  }))

  // Pendant un chargement : pas de fenêtre qui se referme puis se rouvre
  {
    const p = await ouvrir('radios', 0), avant = (await p.evaluate(mesurer)).H
    await p.evaluate(() => { const m = document.querySelector('.evs-fen'), g = document.createElement('div'); g.className = 'evs-message essai-charge'; g.textContent = 'Lecture des stations…'; m.dataset.garde = 1; window.enfants = [...m.children]; window.enfants.slice(1).forEach(e => { e.style.display = 'none' }); m.appendChild(g) }); await p.waitForTimeout(500)
    const pendant = (await p.evaluate(mesurer)).H; await p.evaluate(() => document.querySelector('.essai-charge').remove()); await p.waitForTimeout(700)
    const apres = (await p.evaluate(mesurer)).H
    verifier('chargement : la fenêtre garde sa hauteur, puis se réduit', pendant === avant && apres < avant, [avant, pendant, apres]); await clore(p, 'chargement')
  }
  // Téléphone : fenêtre de Jeedom laissée en plein écran
  { const p = await ouvrir('playlists', 0, { l: 375, h: 700 }), r = await p.evaluate(mesurer); verifier('petit écran : plein écran inchangé', r.L === 375 && r.H === 700, r); await clore(p, 'telephone') }
  await b.close(); console.log(echecs ? echecs + ' échec(s)' : 'Aucun échec'); process.exit(echecs ? 1 : 0)
})().catch(e => { console.error(e); process.exit(1) })
