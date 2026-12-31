// Contrôle du DSP en cas chargé (8 profils, noms longs, 11 entrées) : activer une entrée, changer son profil, aucun débordement en mode Modifier
// à 1000, 500, 390 et 320 px, captures dans /tmp/rg. Prérequis : simulateur chargé sur 9530 (EVS_SIM_ID=chg EVS_SIM_PROFILS=8) et php -S 127.0.0.1:8080 tests/reglages/serveur.php ; usage : node tests/reglages/dsp.js
const { chromium } = require('playwright');
const BASE = 'http://127.0.0.1:8080/';
let echecs = 0;
function verifier(libelle, attendu, obtenu) { const ok = JSON.stringify(attendu) === JSON.stringify(obtenu); if (!ok) echecs++; console.log((ok ? 'OK    ' : 'ECHEC ') + libelle + (ok ? '' : ' : attendu ' + JSON.stringify(attendu) + ', obtenu ' + JSON.stringify(obtenu))); }
(async () => {
  await fetch('http://127.0.0.1:9530/__reset');
  const b = await chromium.launch();
  for (const w of [1000, 500, 390, 320]) {
    const q = await b.newPage({ viewport: { width: w, height: 900 } });
    const err = []; q.on('pageerror', e => err.push(e.message));
    await q.goto(BASE + '?cas=charge&mode=tpl&largeur=' + (w >= 500 ? 'ordi' : (w === 390 ? 'tel' : 'tel320')));
    await q.click('[data-evs-onglet="dsp"]');
    await q.click('.evs-reg-modifier');
    if (w < 500) await q.click('.evs-reg-sec:first-of-type .evs-reg-voir').catch(() => {});
    const l2 = q.locator('[data-evs-edit="dsp"][data-evs-dsp="2"]');
    if (w === 1000) {
      await l2.locator('.evs-reg-inter').click();
      await q.waitForSelector('[data-evs-dsp="2"][data-evs-etat="ok"]');
      verifier('Chargé : entrée 2 activée et relue', 'true', await l2.locator('.evs-reg-inter').getAttribute('aria-checked'));
      await l2.locator('.evs-reg-sel').click();
      verifier('Chargé : 8 profils proposés', 8, await q.locator('.evs-ls-menu .evs-ls-rang').count());
      await q.locator('.evs-ls-rang', { hasText: 'Classique' }).click();
      await q.waitForFunction(() => document.querySelector('[data-evs-dsp="2"]').getAttribute('data-evs-eq') === '13');
      verifier('Chargé : profil Classique relu', 'Classique', (await l2.locator('.evs-reg-sel span').textContent()).trim());
      verifier('Chargé : liste fermée', 0, await q.locator('.evs-ls-menu').count());
    }
    // liste de profils ouverte sur l'entrée la plus chargée
    await q.locator('[data-evs-edit="dsp"]:visible .evs-reg-sel').first().click();
    const hors = await q.evaluate(w => { const o = []; document.querySelectorAll('.evs-reg *').forEach(x => { const r = x.getBoundingClientRect(); if (r.width && x.offsetParent !== null && (r.right > w + .5 || r.left < -.5)) o.push(x.className + ':' + Math.round(r.right)); }); return o.slice(0, 4); }, w);
    verifier('Chargé : aucun débordement ' + w + ' px (liste de profils ouverte)', [], hors);
    await q.screenshot({ path: '/tmp/rg/dsp-' + w + '.png', fullPage: true });
    verifier('Chargé : aucune erreur JavaScript ' + w + ' px', [], err);
    await q.close();
  }
  await b.close();
  console.log(echecs ? echecs + ' échec(s)' : 'Tout est bon');
  process.exit(echecs ? 1 : 0);
})();
