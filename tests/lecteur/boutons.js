// Contrôle du style commun des fenêtres : option « Format des boutons » (arrondi ou rectangulaire), curseurs « − barre + valeur » partout,
// luminosité envoyée une seule fois après plusieurs appuis, égaliseur graphique avec − et +. Les règles de Jeedom (angles droits) sont imitées.
// Prérequis : simulateur 9529, bancs 8082 (biblio.php), 8092 (style-sonore.php) et 8083 (reglages/serveur.php) ; usage : node tests/lecteur/boutons.js
const { chromium } = require('playwright')
// Jeedom retire aussi le dessin natif des curseurs : dans Safari, la barre disparaissait
const JEEDOM = 'input[type=range]{-webkit-appearance:none}button{border-radius:0!important;box-shadow:0 0 2px #000!important}input{border-radius:0!important;background:#dfe1e0!important}'
const PETITS = '.evs-rb-og, .evs-rb-pc, .evs-lh-onglets button, .evs-lh-puces button, .evs-reg-onglets button, .evs-st-sous button, .evs-reg-act button, .evs-reg-pacts button, .evs-reg-ed-v button, .evs-reg-pas button, .evs-reg-ed-actions button, .evs-reg-ed-chips button, .evs-am-lire, .evs-am-ouvrir, .evs-bi-recherche > button, .evs-pl-voir, .evs-st-pied button'
let echecs = 0
/** Compare deux valeurs et compte les échecs */
function verifier(nom, attendu, obtenu) { const ok = JSON.stringify(attendu) === JSON.stringify(obtenu); if (!ok) echecs++; console.log((ok ? 'OK    ' : 'ECHEC ') + nom + (ok ? '' : ' : attendu ' + JSON.stringify(attendu) + ', obtenu ' + JSON.stringify(obtenu))) }
/** Angles différents trouvés sur les petits boutons visibles, et curseurs sans « − », « + », valeur ou barre colorée jusqu'au bouton (depuis le 0 s'il est au milieu) */
const relever = p => p.evaluate(sel => {
  const vus = [...document.querySelectorAll(sel)].filter(e => e.offsetParent), angles = {}
  vus.forEach(e => { const s = getComputedStyle(e); angles[s.borderRadius + (s.boxShadow === 'none' ? '' : ' ombre')] = 1 })
  const seuls = [...document.querySelectorAll('.evs-fen input[type=range]')].filter(r => { const v = r.closest('.evs-reg-ed-v'); const place = x => (x - parseFloat(r.min)) / (parseFloat(r.max) - parseFloat(r.min)), part = place(parseFloat(r.value)), zero = r.min < 0 && r.max > 0 && !r.hasAttribute('data-evs-log'), lu = n => parseFloat(r.style.getPropertyValue(n)); return !v || v.querySelectorAll('button').length !== 2 || !v.querySelector('output') || getComputedStyle(r).appearance !== 'none' || r.hasAttribute('data-evs-zero') !== zero || Math.abs(lu('--b-f') - (zero ? Math.max(part, place(0)) : part)) > 0.001 || Math.abs(lu('--b-d') - (zero ? Math.min(part, place(0)) : -1)) > 0.001 }).length
  return { nombre: vus.length > 0, angles: Object.keys(angles), seuls }
}, PETITS)
;(async () => {
  const b = await chromium.launch(), c = await b.newContext({ viewport: { width: 760, height: 900 } })
  await c.addCookies([{ name: 'cle', value: '1', url: 'http://127.0.0.1:8082' }])
  for (const [format, angle] of [['rond', '999px'], ['rect', '4px']]) {
    for (const affichage of ['studio', 'standard']) {
      const voulu = affichage === 'standard' ? '999px' : angle // « Standard Jeedom » : option masquée, toujours arrondi
      for (const type of ['radios', 'services', 'podcasts', 'bibliotheque', 'favoris', 'playlists', 'applemusic', 'soundcloud', 'ecran', 'avances']) {
        const p = await c.newPage(); p.setDefaultTimeout(8000)
        await p.goto(type === 'avances' ? 'http://127.0.0.1:8092/?affichage=' + affichage + '&format=' + format : 'http://127.0.0.1:8082/?type=' + type + '&affichage=' + affichage + '&format=' + format + (type === 'soundcloud' ? '&soundcloud=1' : ''))
        await p.addStyleTag({ content: JEEDOM }); await p.waitForTimeout(150)
        if (type === 'avances') { await p.locator('.evs-reg-onglets button', { hasText: 'Style' }).click(); await p.waitForSelector('.evs-st input[type=range]') }
        const r = await relever(p)
        verifier([format, affichage, type].join(' ') + ' : un seul format, curseurs complets', [[voulu], 0], [r.nombre ? r.angles : [voulu], r.seuls])
        await p.close()
      }
    }
  }
  // Luminosité : trois appuis sur « + » puis un envoi unique ; « − » depuis 0 reste à 0
  const p = await c.newPage(); p.setDefaultTimeout(8000)
  await p.goto('http://127.0.0.1:8082/?type=ecran')
  await p.evaluate(() => { window.envois = []; window.jeedom = { cmd: { execute: o => { window.envois.push([o.id, o.value.slider]); o.complete && setTimeout(o.complete, 50) } } } })
  const ligne = p.locator('.evs-curseur').first()
  for (let i = 0; i < 3; i++) await ligne.locator('[data-evs-curseur-pas="5"]').click()
  verifier('luminosité : la barre suit le bouton', '0.7600', await ligne.locator('input[type=range]').evaluate(e => e.style.getPropertyValue('--b-f')))
  verifier('luminosité : valeur affichée tout de suite', '76 %', (await ligne.locator('output').textContent()).trim())
  await p.waitForTimeout(900)
  verifier('luminosité : un seul envoi', [['61', '76']], await p.evaluate(() => window.envois))
  await ligne.locator('input[type=range]').evaluate(e => { e.value = 2; e.dispatchEvent(new Event('input', { bubbles: true })) }); await ligne.locator('[data-evs-curseur-pas="-5"]').click()
  verifier('luminosité : jamais sous 0 %', '0 %', (await ligne.locator('output').textContent()).trim())
  // Égaliseur graphique : « + » monte la bande de 0,1 dB et la courbe suit
  const e = await c.newPage(); e.setDefaultTimeout(8000)
  await e.goto('http://127.0.0.1:8083/?cas=std&mode=tpl&niveau=1')
  const eq = await e.$$eval('[data-evs-onglet]', l => l.map(x => x.getAttribute('data-evs-onglet')).find(x => /eq|egal/.test(x)))
  await e.click('[data-evs-onglet="' + eq + '"]'); await e.click('.evs-reg-modifier'); await e.locator('[data-evs-panneau="' + eq + '"] [data-evs-pact="regler"]').first().click()
  const bande = e.locator('.evs-reg-ed-bande').nth(3); await bande.waitFor()
  const courbe = () => e.locator('polyline.evs-reg-ed-ap').getAttribute('points'), avant = [parseFloat(await bande.locator('input').inputValue()), await courbe()]
  for (let i = 0; i < 5; i++) await bande.locator('button').last().click()
  await e.waitForTimeout(200)
  verifier('15 bandes : « + » règle la bande', (avant[0] + 0.5).toFixed(1).replace('.', ',') + ' dB', (await bande.locator('output').textContent()).trim())
  verifier('15 bandes : la courbe suit', true, avant[1] !== await courbe())
  await b.close()
  console.log(echecs ? echecs + ' échec(s)' : 'Aucun échec'); process.exit(echecs ? 1 : 0)
})()
