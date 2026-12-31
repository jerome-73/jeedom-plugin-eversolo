// Test : onglet « Réveil » des réglages avancés : chaque réglage est enregistré, relu à la réouverture, et rien n'est envoyé au lecteur.
// Usage : php -S 127.0.0.1:8093 tests/lecteur/reveil.php (et le simulateur sur 9529), puis node tests/lecteur/reveil.js
const { chromium } = require('playwright')
const base = 'http://127.0.0.1:8093/?affichage=nuit&sombre=1&couleur=ocean&l=760'
let ok = 0, ko = 0
const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log('ÉCHEC : ' + nom + '\n  voulu  : ' + JSON.stringify(voulu) + '\n  obtenu : ' + JSON.stringify(obtenu)) } }
const ouvrir = async (nav, essai, plus, largeur) => {
  const c = await nav.newContext({ viewport: { width: largeur || 820, height: 900 } })
  await c.addCookies([{ name: 'essai', value: essai, url: 'http://127.0.0.1:8093' }])
  const p = await c.newPage(); p.setDefaultTimeout(5000); p.envois = []; p.erreurs = []
  p.on('pageerror', e => p.erreurs.push(e.message))
  p.on('request', r => { if (r.method() === 'POST') p.envois.push(Object.fromEntries(new URLSearchParams(r.postData()))) })
  p.aller = async url => { await p.goto(url); await p.click('[data-evs-onglet="reveil"]'); await p.waitForSelector('.evs-rv', { state: 'visible' }) }
  await p.aller(base + '&vide=1' + (plus || ''))
  p.valeur = cle => p.textContent('[data-evs-rv="' + cle + '"] output')
  p.pas = (cle, sens) => p.click('[data-evs-rv="' + cle + '"] [data-evs-rv-pas="' + sens + '"]')
  p.ecrits = () => p.envois.filter(e => e.action === 'reveilEcrire').map(e => e.cle + '=' + e.valeur)
  p.choisir = async (cle, rang) => { await p.click('[data-evs-rv="' + cle + '"] :is(.evs-reg-sel, .evs-rv-choix)'); await p.waitForSelector('[role=option]'); const t = await p.$$eval('[role=option]', x => x.map(o => o.textContent.trim())); await p.click('[role=option] >> nth=' + rang); return t }
  p.calme = () => p.waitForFunction(() => /Enregistré/.test(document.body.innerText))
  return p
}
;(async () => {
  const nav = await chromium.launch()
  await Promise.all([
    // Réglages un par un, puis réouverture
    (async () => {
      const p = await ouvrir(nav, 'reglages')
      verifier('Défauts', ['07:00', '40 %', '55 %', '10 min', '60 s'], [await p.valeur('heure'), await p.valeur('depart'), await p.valeur('final'), await p.valeur('montee'), await p.valeur('delai')])
      verifier('Réveil coupé', 'Réveil coupé', await p.textContent('.evs-rv-prochain'))
      // « Modifier » caché dans cet onglet seulement, sans déplacer le reste
      const bouton = () => p.evaluate(() => { const b = document.querySelector('.evs-reg-modifier'), r = document.querySelector('.evs-reg-relire').getBoundingClientRect(); return [getComputedStyle(b).visibility, Math.round(r.left), Math.round(r.top)] })
      const cache = await bouton(), autre = await p.$$eval('[data-evs-onglet]', x => x.map(o => o.getAttribute('data-evs-onglet')).filter(o => o !== 'reveil')[0])
      await p.click('[data-evs-onglet="' + autre + '"]'); const vu = await bouton(); await p.click('[data-evs-onglet="reveil"]')
      verifier('« Modifier » caché dans « Réveil », visible ailleurs, rien ne bouge', [['hidden', ...vu.slice(1)], 'visible', 'hidden'], [cache, vu[0], (await bouton())[0]])
      verifier('Sans scénario : champ vide, rien à retirer', ['', false], [await p.inputValue('.evs-rv-champ input'), await p.isVisible('.evs-rv-sans')])
      verifier('Sans scénario : avant/après et délai grisés', 5, await p.$$eval('[data-evs-rv="quand"] button:disabled, [data-evs-rv="delai"] :disabled', x => x.length))
      await p.click('[data-evs-rv="actif"] .evs-reg-inter'); await p.waitForFunction(() => /^Prochain réveil : \S+ \d+ \S+ à 07:00$/.test(document.querySelector('.evs-rv-prochain').textContent))
      for (let i = 0; i < 3; i++) await p.pas('heure', '-1')
      verifier('Heure par pas de 5 minutes', '06:45', await p.valeur('heure'))
      await p.waitForFunction(() => /06:45$/.test(document.querySelector('.evs-rv-prochain').textContent))
      verifier('Trois appuis, un seul envoi', ['actif=1', 'heure=405'], p.ecrits())
      await p.click('[data-evs-rv-jour="6"]'); await p.pas('montee', '1'); await p.pas('depart', '-1')
      const mus = await p.choisir('musique', 1)
      verifier('Première musique proposée', 'Reprendre la dernière lecture', mus[0]); verifier('Playlists puis radios', true, mus.some(x => /^Playlist : /.test(x)) && mus.some(x => /^Radio : /.test(x)))
      const sc = await p.choisir('scenario', 1)
      verifier('Scénarios par nom', ['Aucun', '[Aucun]Test', '[Salon]Allumer l\'ampli', '[Salon][Lumières]Éclairage doux du matin'], sc)
      await p.waitForFunction(() => !document.querySelector('[data-evs-rv="quand"] button').disabled)
      await p.click('[data-evs-rv-quand="apres"]'); await p.waitForFunction(() => document.querySelector('[data-evs-rv="delai"] .evs-reg-t').textContent === 'Délai après'); await p.pas('delai', '1'); verifier('Délai par pas de 10 s', '70 s', await p.valeur('delai')); for (let i = 0; i < 6; i++) await p.pas('delai', '1'); verifier('Délai : 90 secondes au plus', '90 s', await p.valeur('delai')); await p.pas('delai', '-1'); await p.waitForTimeout(1200)
      await p.aller(base)
      verifier('Réouverture', ['06:45', '38 %', '11 min', '80 s', mus[1], '[Aucun]Test', '1,2,3,4,5,6', 'apres'], [await p.valeur('heure'), await p.valeur('depart'), await p.valeur('montee'), await p.valeur('delai'), await p.textContent('[data-evs-rv="musique"] .evs-reg-sel'), await p.inputValue('.evs-rv-champ input'), await p.$$eval('[data-evs-rv-jour][aria-pressed=true]', x => x.map(b => b.getAttribute('data-evs-rv-jour')).join()), await p.getAttribute('[data-evs-rv-quand][aria-pressed=true]', 'data-evs-rv-quand')])
      // Délai jusqu'à 0, gardé après réouverture
      for (let i = 0; i < 9; i++) await p.pas('delai', '-1')
      verifier('Délai : 0 au moins', '0 s', await p.valeur('delai')); await p.waitForTimeout(1200); await p.aller(base); verifier('Délai 0 gardé', '0 s', await p.valeur('delai'))
      verifier('Aucune erreur JavaScript', [], p.erreurs)
    })(),
    // Fenêtre de choix de Jeedom : devant celle du plugin ; scénario choisi, puis retiré ; option désactivée : plus d'onglet
    (async () => {
      const p = await ouvrir(nav, 'jeedom', '&jeedom=1')
      await p.click('.evs-rv-choix'); await p.waitForSelector('#mod_insertScenarioValue'); await p.waitForTimeout(250)
      verifier('Fenêtre de Jeedom devant celle du plugin', '1115', await p.$eval('#mod_insertScenarioValue', x => getComputedStyle(x).zIndex))
      await p.click('#valider'); await p.waitForFunction(() => !document.querySelector('[data-evs-rv="quand"] button').disabled)
      verifier('Scénario choisi', ['[Salon]Allumer l\'ampli', true, 'scenario=7'], [await p.inputValue('.evs-rv-champ input'), await p.isVisible('.evs-rv-sans'), p.ecrits().join()])
      await p.click('.evs-rv-sans'); await p.waitForFunction(() => document.querySelector('[data-evs-rv="quand"] button').disabled)
      verifier('Scénario retiré', ['', false, true], [await p.inputValue('.evs-rv-champ input'), await p.isVisible('.evs-rv-sans'), p.ecrits().pop() === 'scenario=0'])
      await p.goto(base + '&option=0'); await p.waitForSelector('[data-evs-onglet]')
      verifier('Option désactivée : pas d\'onglet Réveil', 0, await p.$$eval('[data-evs-onglet="reveil"], .evs-rv', x => x.length))
      verifier('Aucune erreur JavaScript', [], p.erreurs)
    })(),
    // Volumes en dB, départ jamais au-dessus du final, bornes et appui long
    (async () => {
      const p = await ouvrir(nav, 'db', '&db=1')
      verifier('Volumes en dB', ['−60 dB', '−45 dB'], [await p.valeur('depart'), await p.valeur('final')])
      await p.pas('depart', '1'); await p.calme(); verifier('Pas du volume de l\'équipement', '−59 dB', await p.valeur('depart'))
      await p.$eval('[data-evs-rv="depart"] input', r => { r.value = -30; r.dispatchEvent(new Event('input', { bubbles: true })); r.dispatchEvent(new Event('change', { bubbles: true })) })
      await p.waitForFunction(() => document.querySelector('[data-evs-rv="final"] output').textContent === '−30 dB'); ok++
      for (let i = 0; i < 7; i++) await p.pas('montee', '1')
      verifier('Montée : 15 minutes au plus', '15 min', await p.valeur('montee'))
      const b = await (await p.$('[data-evs-rv="heure"] [data-evs-rv-pas="1"]')).boundingBox(); await p.mouse.move(b.x + 10, b.y + 10); await p.mouse.down(); await p.waitForTimeout(1500); await p.mouse.up()
      const h = await p.valeur('heure'); await p.waitForTimeout(200)
      verifier('Appui long : défile puis s\'arrête', true, h > '07:15' && h === await p.valeur('heure'))
      verifier('Aucune erreur JavaScript', [], p.erreurs)
    })(),
    // Grande fenêtre en deux colonnes, rien ne déborde ; une seule colonne dans une fenêtre réduite et sur téléphone
    (async () => {
      const p = await ouvrir(nav, 'colonnes', '', 1100)
      const plan = async l => { await p.aller(base.replace('l=760', 'l=' + l) + '&vide=1'); return p.evaluate(() => {
        const r = c => document.querySelector(c).getBoundingClientRect(), rv = c => r('[data-evs-rv="' + c + '"]'), z = r('.evs-rv')
        const face = (g, d) => Math.abs(rv(g).top - d.top) < 2 && rv(g).right < d.left
        const dehors = [...document.querySelectorAll('.evs-rv button, .evs-rv input, .evs-rv output')].filter(e => e.offsetParent && (e.getBoundingClientRect().right > z.right + 1 || e.getBoundingClientRect().left < z.left - 1)).length
        return { face: [face('heure', rv('depart')), face('jours', rv('final')), face('musique', rv('montee')), face('scenario', rv('quand')), face('delai', r('.evs-rv-pied'))], dehors, haut: z.height }
      }) }
      const grand = await plan(1000), juste = await plan(892), reduit = await plan(760), tel = await plan(375)
      verifier('Deux colonnes à 1000 et 892 px', [Array(5).fill(true), Array(5).fill(true)], [grand.face, juste.face])
      verifier('Une colonne en fenêtre réduite et sur téléphone', [Array(5).fill(false), Array(5).fill(false)], [reduit.face, tel.face])
      verifier('Rien ne dépasse', [0, 0, 0, 0], [grand.dehors, juste.dehors, reduit.dehors, tel.dehors])
      verifier('Au moins 180 px gagnés en hauteur', true, reduit.haut - grand.haut > 180)
    })(),
    // Limites, essai, lecteur éteint, démon arrêté, utilisateur sans droit d'administration
    (async () => {
      const p = await ouvrir(nav, 'essai', '', 390)
      await p.click('.evs-rv-limites'); verifier('Limites : câble', true, /✓ Votre lecteur : câble, allumage par le réseau/.test(await p.textContent('.evs-rv-bulle')))
      await p.click('.evs-rv-prochain'); verifier('Limites refermées au clic à côté', false, await p.isVisible('.evs-rv-bulle'))
      await p.click('.evs-rv-essai'); await p.waitForFunction(() => /Arrêter/.test(document.querySelector('.evs-rv-essai').textContent)); verifier('Essai demandé', 'Réveil en cours', await p.textContent('.evs-rv-prochain'))
      await p.click('.evs-rv-essai'); await p.waitForFunction(() => /Essayer/.test(document.querySelector('.evs-rv-essai').textContent)); ok++
    })(),
    (async () => {
      const p = await ouvrir(nav, 'eteint', '&eteint=1&wifi=1&demon=0&profane=1')
      verifier('Lecteur éteint : seul onglet', ['reveil'], await p.$$eval('[data-evs-onglet]', x => x.map(o => o.getAttribute('data-evs-onglet'))))
      verifier('Avertissements', [true, true], [await p.isVisible('.evs-rv-eteint'), await p.isVisible('.evs-rv-avis')])
      verifier('Scénario réservé', true, await p.isDisabled('.evs-rv-choix') && await p.isDisabled('.evs-rv-champ input'))
      await p.click('.evs-rv-limites'); verifier('Limites : Wi-Fi', true, /✕ Votre lecteur : Wi-Fi sans allumage secondaire/.test(await p.textContent('.evs-rv-bulle')))
      await p.click('.evs-rv-limites'); await p.click('.evs-rv-essai'); await p.waitForFunction(() => /démon du plugin est arrêté/.test(document.querySelector('.evs-reg').innerText)); ok++
      verifier('Aucune erreur JavaScript', [], p.erreurs)
    })()
  ])
  await nav.close(); console.log(ok + ' réussis, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})().catch(e => { console.log('ARRÊT : ' + e.message.split('\n').slice(0, 4).join(' | ')); process.exit(1) })
