// Touche Échap (desktop/js/eversolo.echap.js) : ferme la fenêtre du plugin au premier plan, et le navigateur ne reçoit pas la touche.
// Essayé dans la page de la tuile, avec une fausse fenêtre de Jeedom ; la recherche d'un lecteur est la vraie (desktop/js/eversolo.scan.js).
// Usage : (serveur) php -S 127.0.0.1:8081 -t tests/tuile tests/tuile/serveur.php ; NODE_PATH=$(npm root -g) node tests/tuile/echap.js
const { chromium } = require('playwright')
const js = f => ({ path: __dirname + '/../../desktop/js/' + f })
let pb = 0
const egal = (nom, voulu, lu) => { const ok = JSON.stringify(voulu) === JSON.stringify(lu); if (!ok) { pb++; console.log('ÉCHEC', nom, ': attendu', JSON.stringify(voulu), ', lu', JSON.stringify(lu)) } else console.log('OK   ', nom) }
;(async () => {
  const nav = await chromium.launch()
  const p = await nav.newPage({ viewport: { width: 1000, height: 800 } }); p.setDefaultTimeout(6000)
  const erreurs = []; p.on('pageerror', e => erreurs.push(e.message))
  // Écouteurs posés avant ceux de la page : gardent chaque Échap, relu après coup ; « jeedom » compte celles qui atteignent le document
  await p.addInitScript(() => { window.echaps = []; window.jeedom4 = 0; addEventListener('keydown', e => { if (e.key === 'Escape') window.echaps.push(e) }, true) })
  await p.goto('http://127.0.0.1:8081/serveur.php?t=saphir&v=sombre&w=900')
  await p.evaluate(() => { document.addEventListener('keydown', e => { if (e.key === 'Escape') window.jeedom4++ }); document.addEventListener('keyup', e => { if (e.key === 'Escape') window.jeedom4++ }) })
  await p.addScriptTag(js('eversolo.echap.js')); await p.addScriptTag(js('eversolo.echap.js'))
  // Échap, puis : touche gardée par la page ? combien d'événements ont atteint le document ?
  const echap = async () => { await p.evaluate(() => { window.echaps = []; window.jeedom4 = 0 }); await p.keyboard.press('Escape'); return p.evaluate(() => [window.echaps[0].defaultPrevented, window.jeedom4]) }
  const vu = s => p.evaluate(x => { const e = document.querySelector(x); return !!e && e.getClientRects().length > 0 }, s)
  const ouvrir = contenu => p.evaluate(c => {
    document.querySelectorAll('.jeeDialog').forEach(x => x.remove())
    const d = document.createElement('div'); d.id = 'md_eversoloListes'; d.className = 'jeeDialog'; d.style.cssText = 'position:fixed;top:50px;left:50px;width:500px;height:400px;z-index:1110;background:gray'
    d.innerHTML = '<div class="jeeDialogContent"><div class="evs-modale">' + c + '</div></div>'
    d._jeeDialog = { close: () => { d.style.display = 'none' } }
    document.body.appendChild(d)
  }, contenu)

  egal('sans fenêtre : la touche reste au navigateur et à Jeedom', [false, 2], await echap())
  await ouvrir('<input type="search" value="essai">'); await p.focus('.evs-modale input')
  egal('fenêtre : fermée depuis son champ de recherche, touche gardée', [[true, 0], false], [await echap(), await vu('#md_eversoloListes')])
  egal('fenêtre fermée : la touche est rendue', [false, 2], await echap())

  await p.click('[data-evs-action="plein"]'); await ouvrir('liste')
  egal('tuile en plein écran : la fenêtre se ferme, la tuile reste', [[true, 0], false, true], [await echap(), await vu('#md_eversoloListes'), await vu('.evs-carte.evs-plein')])
  egal('puis la tuile quitte le plein écran, touche gardée', [true, false], [(await echap())[0], await vu('.evs-carte.evs-plein')])

  await ouvrir('<label class="evs-ls"><select><option>Un</option><option>Deux</option></select></label>'); await p.addScriptTag(js('eversolo.menus.js'))
  await p.evaluate(() => { window.eversoloMenus(document.querySelector('.evs-modale')); document.querySelector('.evs-ls').click() })
  egal('liste à choix du plugin : fermée seule', [true, [true, 0], 0, true], [await vu('.evs-ls-menu'), await echap(), await p.locator('.evs-ls-menu').count(), await vu('#md_eversoloListes')])
  const boutonListe = () => p.evaluate(() => window.eversoloMenuOuvrir(document.querySelector('.evs-modale'), document.querySelector('.evs-reg-sel'), 'Choix', [{ texte: 'Un' }, { texte: 'Deux' }], 0, () => {}))
  await ouvrir('<button class="evs-reg-sel" aria-expanded="false">Choix</button>'); await boutonListe()
  egal('liste d\'un réglage : fermée seule', ['true', [true, 0], false, true, 'false'], [await p.getAttribute('.evs-reg-sel', 'aria-expanded'), await echap(), await vu('.evs-ls-menu'), await vu('#md_eversoloListes'), await p.getAttribute('.evs-reg-sel', 'aria-expanded')])
  await ouvrir('<div class="evs-reg-modale">Profil <button data-evs-ed="fermer" onclick="this.parentNode.remove()">x</button></div>')
  egal('édition d\'un profil : sa croix est touchée, la fenêtre reste', [[true, 0], false, true], [await echap(), await vu('.evs-reg-modale'), await vu('#md_eversoloListes')])

  await ouvrir('liste'); await p.evaluate(() => { const b = document.createElement('div'); b.className = 'bootbox'; b.textContent = 'Sûr ?'; document.body.appendChild(b) })
  egal('question de Jeedom par-dessus : à elle de se fermer, touche gardée', [[true, 2], true], [await echap(), await vu('#md_eversoloListes')])
  await p.evaluate(() => document.querySelector('.bootbox').remove())

  // Touche gardée enfoncée : une seule fermeture (la liste de choix, pas la fenêtre), rien pour le navigateur
  await ouvrir('<button class="evs-reg-sel" aria-expanded="false">Choix</button>'); await boutonListe(); await p.evaluate(() => { window.echaps = [] })
  for (let i = 0; i < 3; i++) await p.keyboard.down('Escape')
  await p.keyboard.up('Escape')
  egal('touche maintenue : une seule fermeture', [[true, true, true], true], [await p.evaluate(() => window.echaps.map(e => e.defaultPrevented)), await vu('#md_eversoloListes')])
  await p.evaluate(() => document.querySelector('#md_eversoloListes').remove())

  // Page de configuration : recherche d'un lecteur, puis fenêtre à croix (éditeur, services)
  await p.evaluate(() => { const b = document.createElement('button'); b.id = 'bt_eversoloScan'; document.body.appendChild(b); window.jQuery = f => typeof f === 'function' ? f() : { on: (n, g) => b.addEventListener(n, g) }; window.jQuery.ajax = () => {} })
  await p.addScriptTag(js('eversolo.scan.js')); await p.evaluate(() => document.getElementById('bt_eversoloScan').click())
  egal('recherche d\'un lecteur : ouverte', true, await vu('#evs-scan'))
  egal('recherche d\'un lecteur : fermée', [[true, 0], false], [await echap(), await vu('#evs-scan')])
  await p.evaluate(() => { const d = document.createElement('div'); d.id = 'evs-ed'; d.innerHTML = '<button class="evs-ed-x" onclick="this.parentNode.remove()">x</button>'; document.body.appendChild(d) })
  egal('éditeur et services affichés : fermés par leur croix', [[true, 0], false], [await echap(), await vu('#evs-ed')])

  // Un clic à côté ferme la fenêtre au premier plan, et rien ne part sur la page
  const clics = () => p.evaluate(() => { const n = window.dessous || 0; window.dessous = 0; return n })
  await p.evaluate(() => { document.addEventListener('click', e => { if (!e.target.closest('.jeeDialog, .evs-ls-menu')) window.dessous = (window.dessous || 0) + 1 }) })
  const fen = () => vu('#md_eversoloListes'), dehors = o => p.mouse.click(900, 700, o)
  await dehors(); egal('à côté, sans fenêtre : le clic reste à la page', 1, await clics())
  await ouvrir('<p style="font-size:20px">Texte à sélectionner</p>'); await p.mouse.click(200, 300); egal('dans la fenêtre : elle reste', true, await fen())
  await p.mouse.move(70, 90); await p.mouse.down(); await p.mouse.move(900, 700); await p.mouse.up(); egal('sélection commencée dans la fenêtre, finie à côté : elle reste', true, await fen()); await clics()
  await dehors(); egal('à côté : fermée, rien ne part dessous', [false, 0], [await fen(), await clics()])
  await ouvrir('liste'); await p.mouse.click(900, 700, { button: 'right' }); egal('clic droit à côté : elle reste', true, await fen())
  await p.evaluate(() => { document.querySelector('#md_eversoloListes').style.display = 'none' }); await p.evaluate(() => { const b = document.createElement('button'); b.id = 'ouvre'; b.textContent = 'Ouvrir'; b.style.cssText = 'position:fixed;left:860px;top:720px;z-index:5'; b.onclick = () => { document.querySelector('#md_eversoloListes').style.display = '' }; document.body.appendChild(b) })
  await p.dblclick('#ouvre'); egal('double-clic sur le bouton qui l\'ouvre : elle reste', true, await fen()); await p.evaluate(() => document.querySelector('#ouvre').remove()); await clics()
  await p.evaluate(() => { document.querySelector('#md_eversoloListes').remove() })
  await p.click('[data-evs-action="plein"]'); await clics(); await ouvrir('favoris'); await p.evaluate(() => { window.__exec = [] })
  await dehors(); egal('tuile en plein écran : la fenêtre se ferme, la tuile reste, rien ne part', [false, true, 0], [await fen(), await vu('.evs-carte.evs-plein'), await clics()]); await p.keyboard.press('Escape')
  await ouvrir('fond'); await p.evaluate(() => { const b = document.createElement('div'); b.id = 'jeeDialogBackdrop'; b.className = 'jeeDialog'; b.style.cssText = 'position:fixed;inset:0;z-index:1019'; document.body.appendChild(b) })
  await dehors(); egal('fond gris de Jeedom : fermée', false, await fen()); await p.evaluate(() => document.querySelector('#jeeDialogBackdrop').remove())
  await ouvrir('<div class="evs-reg-modale">Profil <button data-evs-ed="fermer" onclick="this.parentNode.remove()">x</button></div>'); await dehors()
  egal('édition d\'un profil : elle seule se ferme', [false, true], [await vu('.evs-reg-modale'), await fen()])
  await ouvrir('<button class="evs-reg-sel" aria-expanded="false">Choix</button>'); await boutonListe(); await dehors()
  egal('liste de choix ouverte : elle seule se ferme', [false, true], [await vu('.evs-ls-menu'), await fen()]); await clics()
  await p.evaluate(() => { const d = document.createElement('div'); d.className = 'jeeDialog'; d.id = 'autre'; d.style.cssText = 'position:fixed;left:700px;top:500px;width:280px;height:280px;z-index:1200;background:white'; document.body.appendChild(d) })
  await dehors(); egal('fenêtre de Jeedom par-dessus (choix d\'un scénario) : rien ne se ferme', true, await fen()); await p.evaluate(() => { document.querySelector('#autre').remove(); document.querySelector('#md_eversoloListes').remove() })
  await p.evaluate(() => document.getElementById('bt_eversoloScan').click()); await p.click('#evs-scan h3'); egal('recherche d\'un lecteur : un clic dedans la laisse', true, await vu('#evs-scan'))
  await p.mouse.click(20, 780); egal('recherche d\'un lecteur : un clic à côté la ferme', false, await vu('#evs-scan'))
  egal('aucune erreur de script', [], erreurs)
  await nav.close()
  console.log(pb ? pb + ' échec(s)' : 'Aucun échec')
  process.exit(pb ? 1 : 0)
})()
