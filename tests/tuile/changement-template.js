// Test : flèches de template sur Jeedom mobile : la tuile est redessinée sur place, la page n'est jamais rechargée ; pareil sur ordinateur, où les autres tuiles se replacent.
// Usage : (serveur) php -S 127.0.0.1:8081 -t tests/tuile tests/tuile/serveur.php ; npm i jquery@3 packery@2 dans un dossier à part ;
//         NODE_PATH=$(npm root -g) JQUERY=<dossier>/node_modules/jquery/dist/jquery.min.js PACKERY=<dossier>/node_modules/packery/dist/packery.pkgd.min.js node tests/tuile/changement-template.js
const { chromium } = require('playwright')
let ok = 0, ko = 0
const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log('ÉCHEC : ' + nom + '\n  voulu  : ' + JSON.stringify(voulu) + '\n  obtenu : ' + JSON.stringify(obtenu)) } }
const B = 'http://127.0.0.1:8081/serveur.php?charge=1&listes=1&marge=12&cat=plusieurs&theme=dark'
;(async () => {
  const nav = await chromium.launch(), erreurs = []
  const page = async (l, w) => {
    const c = await nav.newContext({ viewport: { width: l, height: 740 }, hasTouch: l < 700 }), p = await c.newPage(); p.setDefaultTimeout(5000); p.on('pageerror', e => erreurs.push(e.message))
    p.demandes = []; p.charges = 0; p.on('load', () => p.charges++)
    // Réponse du serveur : le template voisin (laiton), ou la même tuile en clair
    await p.route('**/plugins/eversolo/core/ajax/**', async r => { if (/action=commun/.test(r.request().url())) return r.continue(); // styles et scripts communs
     
      const d = new URLSearchParams(r.request().postData()); if (d.get('action') !== 'reveilEtat') p.demandes.push([d.get('action'), d.get('tuile')].join(' '))
      let html = ''; if (d.get('tuile')) { const t = await (await fetch(B + '&w=' + w + (d.get('action') === 'templateVoisin' ? '&t=laiton&v=sombre' : '&t=laiton&v=clair'))).text(); html = t.slice(t.indexOf('<div class="eqLogic'), t.lastIndexOf('</body>')).replace(/uid1/g, 'uid' + (p.demandes.length + 1)) }
      if (p.panne) html = ''
      await r.fulfill({ contentType: 'text/html', body: JSON.stringify({ state: 'ok', result: { html } }) })
    })
    await p.goto(B + '&t=saphir&v=sombre&w=' + w); await p.addScriptTag({ path: process.env.JQUERY })
    // Page de Jeedom mobile : la tuile n'est pas au début, et Jeedom lui a donné sa taille et ses classes
    await p.evaluate(() => { const v = document.createElement('div'); v.style.height = '900px'; document.body.insertBefore(v, document.body.firstChild); document.body.insertAdjacentHTML('beforeend', '<div style="height:900px"></div>'); const q = document.querySelector('.eqLogic'); q.classList.add('col2', 'jeedom-pose'); q.style.width = '349px'; q.setAttribute('data-version', 'mobile'); window.__temoin = 1; window.scrollTo(0, 880) })
    await p.waitForTimeout(300); p.charges = 0; return p
  }
  const etat = p => p.evaluate(() => { const q = document.querySelectorAll('.eqLogic'), c = document.querySelectorAll('.evs-carte'); return { temoin: window.__temoin === 1, tuiles: q.length, cartes: c.length, racine: [...q[0].classList].filter(x => /^evs-t-/.test(x)).join(), carte: [...c[0].classList].filter(x => /^evs-t-/.test(x)).join(), jeedom: q[0].classList.contains('col2') && q[0].classList.contains('jeedom-pose') && q[0].style.width === '349px', plein: c[0].classList.contains('evs-plein'), haut: Math.round(window.scrollY) } })
  await Promise.all([
    (async () => {
      const p = await page(375, 351), a = { temoin: true, tuiles: 1, cartes: 1, racine: 'evs-t-laiton', carte: 'evs-t-laiton', jeedom: true, plein: false, haut: 880 }
      await p.click('[data-evs-action="tpl-suiv"]'); await p.waitForFunction(() => document.querySelector('.evs-carte.evs-t-laiton')); await p.waitForTimeout(200)
      verifier('Mobile : template suivant, même page, même endroit', a, await etat(p))
      verifier('Mobile : la nouvelle tuile répond', true, await p.evaluate(() => { window.__exec = []; document.querySelector('[data-evs-action="lecture"]').click(); return window.__exec.length === 1 }))
      await p.click('[data-evs-action="tpl-prec"]'); await p.waitForTimeout(400); verifier('Mobile : seconde fois', a, await etat(p))
      // Depuis le plein écran : la nouvelle tuile y reste, et rend sa place à la sortie
      await p.click('[data-evs-action="plein"]'); await p.waitForTimeout(300); await p.click('[data-evs-action="tpl-suiv"]'); await p.waitForTimeout(700)
      verifier('Mobile : plein écran gardé', [true, true, 1, 0], await p.evaluate(() => { const c = document.querySelectorAll('.evs-carte'); return [window.__temoin === 1, c[0].classList.contains('evs-plein-mobile'), c.length, document.querySelectorAll('.eqLogic .evs-carte').length] }))
      await p.click('[data-evs-action="plein"]'); await p.waitForTimeout(300); verifier('Mobile : sortie du plein écran', a, { ...await etat(p), haut: 880 })
      verifier('Mobile : demandes', ['templateVoisin mobile', 'templateVoisin mobile', 'templateVoisin mobile'], p.demandes); verifier('Mobile : aucun rechargement', 0, p.charges)
      // Ancien serveur ou tuile illisible : la page se recharge, comme avant
      p.panne = true; await p.click('[data-evs-action="tpl-suiv"]'); await p.waitForTimeout(900); verifier('Sans tuile rendue : page rechargée', 1, p.charges)
    })(),
    (async () => {
      const p = await page(375, 351), b = await p.$('[data-evs-action="tpl-var"]')
      if (b && await b.isVisible()) { await b.click(); await p.waitForTimeout(500); verifier('Mobile : clair ou sombre', ['templateVariante mobile', 0, true], [p.demandes.join(), p.charges, (await etat(p)).temoin]) }
    })(),
    // Plein écran gardé avec les flèches et le point clair / sombre, sans jamais montrer la page entre-temps (relevé à chaque image affichée)
    ...[[1280, 900], [375, 351]].map(async ([l, w]) => {
      const p = await page(l, w), qui = l > 700 ? 'Ordinateur' : 'Mobile'
      if (l > 700) await p.evaluate(() => document.querySelector('.eqLogic').setAttribute('data-version', 'dashboard'))
      await p.click('[data-evs-action="plein"]'); await p.waitForTimeout(400)
      await p.evaluate(() => { window.__images = 0; window.__perdu = 0; const voir = () => { window.__images++; const c = document.querySelectorAll('.evs-carte'), r = c[0].getBoundingClientRect(); if (c.length !== 1 || !c[0].classList.contains('evs-plein') || r.width < innerWidth - 2 || r.height < innerHeight - 2) window.__perdu++; requestAnimationFrame(voir) }; voir() })
      for (const [action, classe] of [['tpl-suiv', 'evs-t-laiton'], ['tpl-var', 'evs-v-clair'], ['tpl-prec', 'evs-t-laiton'], ['tpl-var', 'evs-v-clair']]) {
        const b = p.locator('[data-evs-action="' + action + '"]').first(); if (!await b.isVisible()) { verifier(qui + ', plein écran, ' + action + ' : bouton visible', true, false); continue }
        await b.click(); await p.waitForTimeout(600)
        verifier(qui + ', plein écran, ' + action, [true, true, 1, 0], await p.evaluate(k => { const c = document.querySelectorAll('.evs-carte'); return [c[0].classList.contains('evs-plein'), c[0].classList.contains(k), c.length, window.__perdu] }, classe))
      }
      verifier(qui + ', plein écran : aucun rechargement, images relevées', [0, true], [p.charges, await p.evaluate(() => window.__images > 20)])
    }),
    (async () => {
      // Dashboard sur ordinateur : vraie grille Packery, alignement de Jeedom imité (positionEqLogic, multiples de 10 px), bulles d'aide imitées
      const p = await page(1280, 900); await p.addScriptTag({ path: process.env.PACKERY })
      await p.evaluate(() => {
        document.body.firstChild.remove(); window.scrollTo(0, 0)
        const q = document.querySelector('.eqLogic'), g = document.createElement('div'); q.setAttribute('data-version', 'dashboard'); g.className = 'div_displayEquipement'; g.style.width = '1200px'
        q.parentNode.insertBefore(g, q); g.appendChild(q); g.insertAdjacentHTML('beforeend', '<div class="eqLogic-widget" id="voisine" style="width:900px;height:100px">Autre tuile</div>')
        const pas = v => Math.ceil(v / 10) * 10, aligner = x => { x.style.width = pas(x.offsetWidth) + 'px'; x.style.height = pas(x.offsetHeight) + 'px' }
        window.__aligne = []; window.jeedomUtils = { positionEqLogic: id => { window.__aligne.push(id); aligner(document.querySelector('.eqLogic')) }, initTooltips: el => { window.__bulles = el.querySelectorAll('[title]').length } }
        q.style.width = '900px'; q.style.height = 'auto'; aligner(q); q.style.height = '300px' // hauteur de l'ancien template, posée par Jeedom
        new Packery(g, { itemSelector: '.eqLogic-widget', transitionDuration: 0 })
        const b = document.createElement('div'); b.id = 'bulle'; document.body.appendChild(b); document.querySelector('[data-evs-action="tpl-suiv"]')._tippy = { destroy: () => b.remove() }
        window.__abonnes = 0; if (window.jeedom && jeedom.cmd) jeedom.cmd.addUpdateFunction = () => { window.__abonnes++ }
      })
      const lire = () => p.evaluate(() => { const q = document.querySelector('.eqLogic'), v = document.querySelector('#voisine'), c = document.querySelectorAll('.evs-carte'); return { temoin: window.__temoin === 1, cartes: c.length, racine: [...q.classList].filter(x => /^evs-t-/.test(x)).join(), jeedom: q.classList.contains('jeedom-pose'), entiere: q.offsetHeight >= c[0].scrollHeight, multiple: q.offsetHeight % 10, dessous: Math.round(v.getBoundingClientRect().top - q.getBoundingClientRect().bottom), bulle: !!document.querySelector('#bulle'), aligne: window.__aligne.length, bulles: window.__bulles > 5, abonnes: window.__abonnes } })
      const voulu = { temoin: true, cartes: 1, racine: 'evs-t-laiton', jeedom: true, entiere: true, multiple: 0, dessous: 0, bulle: false, aligne: 1, bulles: true, abonnes: 0 }
      await p.click('[data-evs-action="tpl-suiv"]'); await p.waitForFunction(() => document.querySelector('.evs-carte.evs-t-laiton')); await p.waitForTimeout(300)
      verifier('Ordinateur : tuile redessinée sur place, autres tuiles replacées', voulu, await lire())
      verifier('Ordinateur : la nouvelle tuile répond', true, await p.evaluate(() => { window.__exec = []; document.querySelector('[data-evs-action="lecture"]').click(); return window.__exec.length === 1 }))
      await p.click('[data-evs-action="plein"]'); await p.waitForTimeout(200); await p.click('[data-evs-action="tpl-prec"]'); await p.waitForTimeout(500)
      verifier('Ordinateur : plein écran gardé', [true, 1], await p.evaluate(() => { const c = document.querySelectorAll('.evs-carte'); return [c[0].classList.contains('evs-plein'), c.length] }))
      await p.keyboard.press('Escape'); await p.waitForTimeout(300); verifier('Ordinateur : Échap rend la tuile à sa place', { ...voulu, aligne: 2 }, await lire())
      await p.focus('[data-evs-action="tpl-suiv"]'); await p.keyboard.press('Enter'); await p.waitForTimeout(500)
      verifier('Ordinateur : au clavier, la flèche garde la main', 'tpl-suiv', await p.evaluate(() => document.activeElement.getAttribute('data-evs-action')))
      const v = 'templateVoisin dashboard'; verifier('Ordinateur : aucun rechargement', [[v, v, v], 0], [p.demandes, p.charges])
      p.panne = true; await p.click('[data-evs-action="tpl-suiv"]'); await p.waitForTimeout(900); verifier('Ordinateur, sans tuile rendue : page rechargée', 1, p.charges)
    })()
  ])
  verifier('Aucune erreur dans la page', [], erreurs)
  await nav.close(); console.log(ok + ' réussis, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})().catch(e => { console.log('ARRÊT : ' + e.message.split('\n')[0]); process.exit(1) })
