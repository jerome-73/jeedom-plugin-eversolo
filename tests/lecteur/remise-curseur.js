// Onglet « Style sonore » : petit bouton à côté du « i » de chaque curseur et du gain, qui remet ce seul réglage à sa valeur de départ.
// Prérequis : simulateur 9529 et banc 8092 (style-sonore.php) ; à lancer seul (il écrit dans le simulateur) ; usage : node tests/lecteur/remise-curseur.js [dossier des captures]
const { chromium } = require('playwright'), dossier = process.argv[2] || ''
let echecs = 0
/** Affiche une vérification et compte les échecs */
const verifier = (nom, attendu, obtenu) => { const ok = JSON.stringify(attendu) === JSON.stringify(obtenu); if (!ok) echecs++; console.log((ok ? 'OK    ' : 'ECHEC ') + nom + (ok ? '' : ' : attendu ' + JSON.stringify(attendu) + ', obtenu ' + JSON.stringify(obtenu))) }
;(async () => {
  const b = await chromium.launch(), erreurs = []
  const ouvrir = async (affichage, largeur, options = {}) => {
    const p = await b.newPage({ viewport: { width: largeur, height: 900 }, deviceScaleFactor: 2, ...options }); p.setDefaultTimeout(6000); p.on('pageerror', e => erreurs.push(e.message))
    p.envois = []; p.on('request', q => { const c = q.postData() || ''; if (/styleSonore(Ecrire|Reinit)/.test(c)) p.envois.push(Object.fromEntries(new URLSearchParams(c))) })
    await p.goto('http://127.0.0.1:8092/?type=reglages&affichage=' + affichage + '&couleur=foret&sombre=1')
    await p.locator('[data-evs-onglet="style"]').click(); await p.waitForTimeout(500); return p
  }
  /** Réglages dont le bouton est actif, et valeur affichée de chacun */
  const actifs = p => p.evaluate(() => [...document.querySelectorAll('[data-evs-st-raz]')].filter(x => !x.disabled).map(x => x.getAttribute('data-evs-st-raz')))
  const valeur = (p, cle) => p.locator('[data-evs-st-cle="' + cle + '"] output').textContent()
  const p = await ouvrir('nuit', 1040)
  verifier('lecture : aucun bouton visible', 0, await p.locator('[data-evs-st-raz]:visible').count())
  await p.locator('.evs-reg-modifier').click(); await p.waitForTimeout(500)
  await p.locator('.evs-st-reinit').click(); await p.locator('.evs-dlg button', { hasText: 'Réinitialiser' }).click(); await p.waitForTimeout(500)
  verifier('modification : 11 boutons', 11, await p.locator('[data-evs-st-raz]:visible').count()); verifier('tout à la valeur de départ : tous grisés', [], await actifs(p))
  const tailles = await p.evaluate(() => [...document.querySelectorAll('[data-evs-st-raz]')].map(x => { const i = x.previousElementSibling.getBoundingClientRect(), r = x.getBoundingClientRect(); return [r.width === i.width && r.height === i.height, Math.abs(r.top - i.top) < 1, r.left > i.right].every(Boolean) }))
  verifier('même taille que le « i », sur sa ligne, à sa droite', true, tailles.every(Boolean))
  // Deux curseurs changés, un seul remis
  for (const cle of ['3', '5']) for (let i = 0; i < 3; i++) await p.locator('[data-evs-st-cle="' + cle + '"] [data-evs-st-pas="1"]').click()
  await p.waitForTimeout(1100); verifier('curseurs changés : leurs boutons s\'allument', ['5', '3'], await actifs(p)); if (dossier) await p.screenshot({ path: dossier + '/remise.png' })
  p.envois.length = 0; await p.locator('[data-evs-st-raz="3"]').click(); await p.waitForTimeout(500)
  verifier('remise : ce seul réglage est envoyé, à 0', [['values', '0', '3']], p.envois.map(e => [e.nom, e.valeur, e.index])); verifier('l\'autre curseur ne bouge pas', ['0', '+3', ['5']], [await valeur(p, 3), await valeur(p, 5), await actifs(p)])
  // Gain : plus haut que le départ, sans question ; bien plus bas, question d'abord
  const plus = p.locator('[data-evs-st-cle="gain"] [data-evs-st-pas="0.5"]'), moins = p.locator('[data-evs-st-cle="gain"] [data-evs-st-pas="-0.5"]')
  await plus.click(); await p.waitForTimeout(900); p.envois.length = 0; await p.locator('[data-evs-st-raz="gain"]').click(); await p.waitForTimeout(500)
  verifier('gain plus haut : remis à −10 dB sans question', ['−10,00 dB', ['-10']], [await valeur(p, 'gain'), p.envois.map(e => e.valeur)])
  for (let i = 0; i < 14; i++) await moins.click()
  await p.waitForTimeout(900); p.envois.length = 0; await p.locator('[data-evs-st-raz="gain"]').click(); await p.waitForTimeout(250)
  verifier('gain bien plus bas : question, rien d\'envoyé', [true, 0], [/plus fort de 7,0 dB/.test(await p.locator('.evs-dlg').textContent()), p.envois.length]); if (dossier) await p.screenshot({ path: dossier + '/remise-gain.png' })
  await p.locator('.evs-dlg button', { hasText: 'Remettre' }).last().click(); await p.waitForTimeout(500); verifier('réponse oui : −10 dB', '−10,00 dB', await valeur(p, 'gain'))
  await p.locator('[data-evs-st-raz="5"]').click(); await p.waitForTimeout(500); verifier('tout remis : tous grisés', [], await actifs(p)); await p.close()
  // Téléphone et autres affichages : rien ne dépasse, noms entiers
  // (une page après l'autre : le banc recopie le plugin à chaque page)
  for (const [a, l] of [['nuit', 375], ['studio', 1040], ['standard', 1040]]) {
    const q = await ouvrir(a, l, l < 500 ? { hasTouch: true, isMobile: true, viewport: { width: 375, height: 700 } } : {}); await q.locator('.evs-reg-modifier').click(); await q.waitForTimeout(500)
    const mal = await q.evaluate(() => [...document.querySelectorAll('[data-evs-st-raz]')].filter(x => { const c = x.closest('.evs-reg-ed-c2, .evs-reg-l').getBoundingClientRect(), r = x.getBoundingClientRect(); return !(r.width === 16 && r.height === 16 && r.right <= c.right && r.bottom <= c.bottom && r.top >= c.top) }).map(x => x.getAttribute('data-evs-st-raz') + ' ' + JSON.stringify(x.getBoundingClientRect())))
    verifier(a + ' ' + l + ' : boutons dans leur case, 16 px', [], mal); if (dossier) await q.screenshot({ path: dossier + '/remise-' + a + '-' + l + '.png', fullPage: true }); await q.close()
  }
  verifier('aucune erreur JavaScript', [], erreurs); await b.close(); console.log(echecs ? echecs + ' échec(s)' : 'Aucun échec'); process.exit(echecs ? 1 : 0)
})().catch(e => { console.error(e); process.exit(1) })
