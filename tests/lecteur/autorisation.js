/* Page de l'équipement, « Serveur web : autorisation » : bouton « Retirer l'autorisation » présent seulement si elle est dans Apache, même recopie désactivée. Réponses de Jeedom factices ; le script est contrôlé par tests/csp/test.sh.
 * Serveur : php -S 127.0.0.1:8082 tests/lecteur/biblio.php ; puis node tests/lecteur/autorisation.js [dossier des captures] */
const { chromium } = require('playwright'), dossier = process.argv[2]
let bons = 0, echecs = 0
// Compare deux valeurs (nom du contrôle, obtenu, attendu)
const ok = (nom, a, b) => { if (JSON.stringify(a) === JSON.stringify(b)) bons++; else { echecs++; console.log('ECHEC ' + nom + ' : attendu ' + JSON.stringify(b) + ', obtenu ' + JSON.stringify(a)) } }
;(async () => {
  const b = await chromium.launch()
  await Promise.all([1280, 375].map(async (l) => {
    const c = await b.newContext({ viewport: { width: l, height: 860 }, deviceScaleFactor: 2 }), p = await c.newPage(), erreurs = [], appels = []
    let etat = 'oui', refus = false
    p.setDefaultTimeout(5000); p.on('pageerror', (e) => erreurs.push(e.message))
    await p.route('**/eversolo.ajax.php**', (r) => {
      const a = new URLSearchParams(r.request().postData() || '').get('action')
      if (a === 'etatCsp') return r.fulfill({ json: { state: 'ok', result: etat } })
      if (!/Csp$/.test(a)) return r.fulfill({ json: { state: 'ok', result: [] } })
      appels.push(a); if (refus) return r.fulfill({ json: { state: 'error', result: 'refus' } })
      etat = a === 'retirerCsp' ? 'non' : 'oui'; return r.fulfill({ json: { state: 'ok', result: 'fait' } })
    })
    await p.goto('http://127.0.0.1:8082/equipement')
    await p.evaluate(() => { document.getElementById('sel_eversoloAffichage').value = 'template'; window.jeedomUtils = { showAlert: (o) => { window.alerte = o.message + ' ' + o.level } }; printEqLogic({ id: 12, configuration: { affichage: 'template', recopieEcran: 'oui' } }) })
    // Recopie activée ou non, telle que la liste de la page la donne ; @return [ligne visible, étiquette, autoriser, retirer, qualité visible]
    const voir = async (active) => {
      await p.evaluate((v) => { document.querySelector('.eqLogicAttr[data-l1key=id]').value = '12'; $('.eqLogicAttr[data-l2key="recopieEcran"]').val(v).trigger('change') }, active ? 'oui' : 'non'); await p.waitForTimeout(150)
      return p.evaluate(() => { const v = (s) => { const x = document.querySelector(s); return !!x && x.getClientRects().length > 0 }; return [v('#evs-csp-ligne'), document.getElementById('evs-csp-etat').textContent, v('#bt_eversoloAutoriserCsp'), v('#bt_eversoloRetirerCsp'), v('[data-l2key="recopieQualite"]')] })
    }
    ok(l + ' activée, autorisée', await voir(true), [true, 'Autorisé', false, true, true])
    if (dossier) { await p.locator('#evs-csp-ligne').scrollIntoViewIfNeeded(); await p.screenshot({ path: dossier + '/autorisation-' + l + '.png' }) }
    ok(l + ' entouré de rouge', await p.$eval('#bt_eversoloRetirerCsp', (x) => getComputedStyle(x).borderTopColor), 'rgb(220, 38, 38)')
    ok(l + ' sans débordement', await p.$eval('#bt_eversoloRetirerCsp', (x) => x.getBoundingClientRect().right <= innerWidth), true)
    ok(l + ' désactivée, encore autorisée', await voir(false), [true, 'Encore autorisé, sans utilité', false, true, false])
    await p.click('#bt_eversoloRetirerCsp'); await p.click('.evs-dlg-non'); ok(l + ' annulé', appels, [])
    refus = true; await p.click('#bt_eversoloRetirerCsp'); await p.click('.evs-dlg-ok'); await p.waitForFunction(() => window.alerte === 'refus danger'); await p.waitForTimeout(100); ok(l + ' refus : bouton gardé', await p.isVisible('#bt_eversoloRetirerCsp'), true)
    refus = false; await p.click('#bt_eversoloRetirerCsp'); await p.click('.evs-dlg-ok'); await p.waitForFunction(() => window.alerte === 'fait success'); await p.waitForTimeout(150)
    ok(l + ' retirée : ligne partie', [appels, await p.isVisible('#evs-csp-ligne')], [['retirerCsp', 'retirerCsp'], false])
    ok(l + ' activée, pas autorisée', await voir(true), [true, 'Non autorisé : la recopie sera bloquée', true, false, true])
    etat = 'inconnu'; ok(l + ' autre serveur web', (await voir(true)).slice(2, 4), [true, false]); ok(l + ' ... désactivée', (await voir(false))[0], false)
    ok(l + ' aucune erreur', erreurs, []); await c.close()
  }))
  await b.close(); console.log(bons + ' réussis, ' + echecs + ' échec(s)'); process.exit(echecs ? 1 : 0)
})()
