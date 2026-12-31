// Test : la croix du plugin (dessin, taille, couleurs de la fenêtre, format des boutons) : barre de titre sur mobile, recopie d'écran, plus petite sur mobile.
// Sur ordinateur, la barre de titre garde la croix de Jeedom, intacte, quels que soient le template, le mode et le format des boutons.
// Usage : (serveur) php -S 127.0.0.1:8082 tests/lecteur/biblio.php ; NODE_PATH=$(npm root -g) node tests/lecteur/croix.js [dossier des captures]
const { chromium } = require('playwright')
const B = 'http://127.0.0.1:8082/?', dossier = process.argv[2]
let ok = 0, ko = 0
const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log('ÉCHEC : ' + nom + '\n  voulu  : ' + JSON.stringify(voulu) + '\n  obtenu : ' + JSON.stringify(obtenu)) } }
;(async () => {
  const nav = await chromium.launch(), erreurs = []
  // Première visite seule : le banc recopie alors les fichiers du plugin
  await (await nav.newPage()).goto(B + 'script=1')
  const cas = [['nuit', false, 'recopie'], ['nuit&sombre=1', true, 'recopie'], ['studio&couleur=foret', false, 'services'], ['studio', true, 'fondu'], ['standard', false, 'services'], ['standard&sombre=1', false, 'services']]
  await Promise.all(cas.flatMap(([a, rect, type]) => [[1280, 700, 28], [390, 760, 24]].map(async ([l, h, taille]) => {
    const mobile = l < 700, qui = a + (rect ? ' rectangulaire' : '') + ', ' + type + ', ' + l
    const c = await nav.newContext({ viewport: { width: l, height: h }, deviceScaleFactor: dossier ? 2 : 1 }), p = await c.newPage(); p.setDefaultTimeout(5000); p.on('pageerror', e => erreurs.push(qui + ' : ' + e.message))
    await p.goto(B + 'script=1')
    const r = await p.evaluate(async ([url, mobile]) => {
      const sombre = /sombre=1/.test(url); if (sombre) document.body.setAttribute('data-theme', 'core2019_Dark')
      const html = new DOMParser().parseFromString(await (await fetch(url)).text(), 'text/html').body.innerHTML, d = document.createElement('div')
      document.body.style.cssText = 'margin:0;background:#8a8f98'
      if (mobile) { d.className = 'ui-popup-container'; d.style.cssText = 'position:absolute;top:20px;left:15px;width:360px;font:14px sans-serif'; d.innerHTML = '<div id="popupDialog" style="background:#fff;color:#222"><div class="ui-header" style="background:#eceeed;padding:8px"><h1 class="ui-title" style="margin:0 60px;font-weight:300">Fenêtre</h1><a class="ui-btn-right" data-rel="back" style="position:absolute;top:4px;right:4px;width:32px;height:32px;border-radius:50%;background:#555"></a></div><div class="content"></div></div>' }
      else { d.className = 'jeeDialog'; d.style.cssText = 'position:absolute;top:20px;left:40px;width:900px;font:14px sans-serif;background:#fff;color:#222'; d.innerHTML = '<div class="jeeDialogTitle" style="height:34px;background:#eceeed;padding:7px 10px;box-sizing:border-box"><span class="title">Fenêtre</span><button class="btClose" style="float:right;width:22px;height:20px">×</button><button class="btToggleMaximize" style="float:right;width:22px;height:20px;margin-right:12px">□</button></div><div class="jeeDialogContent"></div>' }
      document.body.appendChild(d); if (sombre) d.style.cssText += ';background:#1f2227;color:#ddd'; if (sombre && mobile) d.firstChild.style.cssText = 'background:#1f2227;color:#ddd'; if (sombre) d.querySelector('.ui-header, .jeeDialogTitle').style.background = '#2b2f36'
      // Aspect complet de la barre de Jeedom sur ordinateur : rien ne doit y changer
      const aspect = () => [...d.querySelectorAll('.jeeDialogTitle, .jeeDialogTitle *')].map(x => x.outerHTML.slice(0, 300) + JSON.stringify(x.getBoundingClientRect()) + [...getComputedStyle(x)].map(n => getComputedStyle(x).getPropertyValue(n)).join(';')).join('\n'), avant = aspect()
      let clics = 0; d.querySelector('.btClose, .ui-btn-right').addEventListener('click', () => clics++)
      const zone = d.querySelector('.content, .jeeDialogContent'); zone.appendChild(document.createRange().createContextualFragment(html))
      await new Promise(f => setTimeout(f, 600))
      const m = d.querySelector('.evs-fen'), croix = mobile ? [d.querySelector('.evs-fen-croix')] : [], intacte = aspect() === avant && !d.querySelector('.evs-fen-croix'), ecran = m.querySelector('.evs-rc-ecran')
      if (ecran) { croix.push(ecran.querySelector('.evs-rc-sortie')); ecran.classList.add('evs-rc-plein') }
      const allure = croix.map(x => { const s = getComputedStyle(x), t = x.getBoundingClientRect(), g = x.querySelector('svg').getBoundingClientRect(); return [t.width, t.height, s.color, s.backgroundColor + s.backgroundImage.slice(0, 20), s.borderColor, s.borderRadius, g.width].join(' ') })
      if (ecran) ecran.classList.remove('evs-rc-plein')
      if (!mobile) { d.querySelector('.btClose').click(); return { allure, intacte, clics } }
      const x = croix[0], t = x.getBoundingClientRect(), b = x.parentNode.getBoundingClientRect(), dessus = document.elementFromPoint(t.left + t.width / 2, t.top + t.height / 2)
      croix[0].click()
      return { allure, taille: t.width, rayon: getComputedStyle(x).borderRadius, encre: getComputedStyle(x).color === getComputedStyle(m).color, dessus: x.contains(dessus), clics, milieu: Math.abs(t.top + t.height / 2 - b.top - b.height / 2) <= 1 }
    }, [B + 'type=' + type + '&affichage=' + a + (rect ? '&format=rect' : ''), mobile])
    verifier(qui, mobile ? { taille, rayon: rect ? '4px' : '50%', encre: true, dessus: true, clics: 1, milieu: true } : { intacte: true, clics: 1 }, (({ allure, ...x }) => x)(r))
    if (type === 'recopie' && mobile) verifier(qui + ' : plein écran de la recopie, même croix', r.allure[0], r.allure[1])
    if (type === 'recopie' && !mobile) verifier(qui + ' : croix du plein écran de la recopie', '28 28', r.allure[0].split(' ').slice(0, 2).join(' '))
    if (dossier) await p.screenshot({ path: dossier + '/croix-' + a.replace(/\W/g, '-') + (rect ? '-rect' : '') + '-' + l + '.png', clip: mobile ? { x: 0, y: 0, width: 390, height: 160 } : { x: 520, y: 0, width: 440, height: 160 } })
    await c.close()
  })))
  // Ouverture sur mobile : Jeedom montre sa barre avant le contenu, et son thème impose son dessin ; sa croix n'est jamais visible, image par image. Le contenu peut aussi ne jamais arriver
  await Promise.all([['mobile', 390, false], ['barre refaite après le contenu', 390, true], ['ordinateur, croix de Jeedom gardée', 1280, false], ['contenu absent', 390, null]].map(async ([nom, l, refaite]) => {
    const p = await (await nav.newContext({ viewport: { width: l, height: 700 } })).newPage(); p.setDefaultTimeout(9000); p.on('pageerror', e => erreurs.push(nom + ' : ' + e.message)); await p.goto(B + 'script=1')
    const r = await p.evaluate(([mobile, refaite]) => new Promise(fini => {
      const st = document.createElement('style'); st.textContent = '#popupDialog .ui-header a.ui-btn-right, .jeeDialog#md_eversoloListes .btClose { visibility: visible !important; display: block !important; position: absolute; top: 4px; right: 4px; width: 36px !important; height: 36px !important; background: gray !important }'; document.head.appendChild(st)
      const d = document.createElement('div'), tete = '<h1 class="ui-title">Sorties</h1><a class="ui-btn-right" data-rel="back"></a>'
      if (mobile) { d.id = 'popupDialog'; d.style.cssText = 'display:none;position:absolute;top:40px;left:10px;width:360px;background:#fff'; d.innerHTML = '<div class="ui-header" style="position:relative;height:44px">' + tete + '</div><div class="content"></div>'; document.body.appendChild(d) }
      const suite = []; let debut = 0, fin = false
      const voir = () => { const a = d.querySelector('.ui-btn-right, .btClose'), n = d.querySelector('.evs-fen-croix'); if (a) suite.push((getComputedStyle(a).visibility === 'visible' && a.getBoundingClientRect().width ? 'jeedom' : '') + (n && n.getBoundingClientRect().width ? 'plugin' : '')); if (!fin) requestAnimationFrame(voir) }
      const ouvrir = () => {
        if (!mobile) { d.id = 'md_eversoloListes'; d.className = 'jeeDialog'; d.style.cssText = 'position:absolute;top:40px;left:40px;width:600px;background:#fff'; d.innerHTML = '<div class="jeeDialogTitle" style="position:relative;height:44px"><span class="title">Sorties</span><button class="btClose"></button></div><div class="content"></div>'; document.body.appendChild(d) }
        d.style.display = 'block'; debut = Date.now(); voir()
        if (refaite !== null) setTimeout(() => { const m = document.createElement('div'); m.className = 'evs-fen evs-f-rond'; m.textContent = 'Contenu'; d.querySelector('.content').appendChild(m); window.eversoloTitreFenetre(m); if (refaite) setTimeout(() => d.querySelector('.ui-header').insertAdjacentHTML('beforeend', '<a class="ui-btn-right" data-rel="back"></a>'), 60) }, 250)
      }
      window.jeedomUtils = { loadPage: ouvrir }; window.jeeDialog = { dialog: ouvrir }
      window.eversoloOuvrirListe(1, 'sorties', 'Sorties', 4)
      setTimeout(() => { fin = true; fini({ etapes: suite.filter((x, i) => i === 0 || x !== suite[i - 1]), attente: document.documentElement.classList.contains('evs-ouverture') }) }, refaite === null ? 5400 : 1000)
    }), [l < 700, refaite])
    verifier('Ouverture, ' + nom, { etapes: refaite === null ? ['', 'jeedom'] : l < 700 ? ['', 'plugin'] : ['jeedom'], attente: false }, r)
    await p.context().close()
  }))
  verifier('Aucune erreur dans la page', [], erreurs)
  await nav.close(); console.log(ok + ' réussis, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})().catch(e => { console.log('ARRÊT : ' + e.message.split('\n')[0]); process.exit(1) })
