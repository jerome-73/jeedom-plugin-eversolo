// Contrôle de l'édition dans un navigateur : Modifier, interrupteur, liste, − / +, écart ; aucun élément hors écran à 1000, 390 et 320 px.
// Prérequis : simulateurs 9529 (normal) et 9532 (EVS_SIM_ID=ign EVS_SIM_IGNORE=setGallessnewPlay), puis php -S 127.0.0.1:8080 tests/reglages/serveur.php ; usage : node tests/reglages/edition.js
const { chromium } = require('playwright');
const BASE = 'http://127.0.0.1:8080/';
let echecs = 0;
function verifier(libelle, attendu, obtenu) { const ok = JSON.stringify(attendu) === JSON.stringify(obtenu); if (!ok) echecs++; console.log((ok ? 'OK    ' : 'ECHEC ') + libelle + (ok ? '' : ' : attendu ' + JSON.stringify(attendu) + ', obtenu ' + JSON.stringify(obtenu))); }
(async () => {
  await fetch('http://127.0.0.1:9529/__reset'); await fetch('http://127.0.0.1:9532/__reset');
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1000, height: 900 } }); p.setDefaultTimeout(8000);
  const err = []; p.on('pageerror', e => err.push(e.message));
  await p.goto(BASE + '?cas=std&mode=tpl');
  verifier('lecture seule : contrôles masqués', false, await p.locator('[data-evs-onglet="lecture"]').click().then(() => p.locator('[data-evs-panneau="lecture"] .evs-reg-inter').first().isVisible()));
  await p.click('.evs-reg-modifier');
  verifier('Modifier : contrôle visible', true, await p.locator('[data-evs-panneau="lecture"] .evs-reg-inter').first().isVisible());
  // interrupteur : Gapless (ligne) coupé, relu
  const ligne = p.locator('[data-evs-tag="SettingsItemTagGallessnewPlay"]');
  verifier('Gapless allumé au départ', 'true', await ligne.locator('.evs-reg-inter').getAttribute('aria-checked'));
  await ligne.locator('.evs-reg-inter').click();
  await p.waitForSelector('[data-evs-tag=\"SettingsItemTagGallessnewPlay\"][data-evs-etat=\"ok\"]');
  verifier('Gapless coupé et relu', 'false', await ligne.locator('.evs-reg-inter').getAttribute('aria-checked'));
  // liste : ReplayGain, choix du 2e
  const rg = p.locator('[data-evs-tag="SettingsItemTagReplaygain"]');
  await rg.locator('.evs-reg-sel').click();
  await p.waitForSelector('.evs-ls-menu');
  const n = await p.locator('.evs-ls-menu .evs-ls-rang').count();
  await p.locator('.evs-ls-menu [data-evs-ls="1"]').click();
  await p.waitForSelector('[data-evs-tag=\"SettingsItemTagReplaygain\"][data-evs-etat=\"ok\"]');
  verifier('Liste : choix proposés puis valeur relue', [3, true], [n, (await rg.locator('.evs-reg-sel span').textContent()).length > 0]);
  verifier('Liste fermée après le choix', 0, await p.locator('.evs-ls-menu').count());
  // DSP : interrupteur d'une entrée et profil, relus
  await p.click('[data-evs-onglet="dsp"]');
  const dsp1 = p.locator('[data-evs-edit="dsp"][data-evs-dsp="1"]').first();
  verifier('DSP : contrôles visibles en mode Modifier', true, await dsp1.locator('.evs-reg-inter').isVisible());
  verifier('DSP : entrée 1 coupée au départ', 'false', await dsp1.locator('.evs-reg-inter').getAttribute('aria-checked'));
  await dsp1.locator('.evs-reg-inter').click();
  await p.waitForSelector('[data-evs-edit="dsp"][data-evs-dsp="1"][data-evs-etat="ok"]');
  verifier('DSP : entrée 1 activée et relue', ['true', '1'], [await dsp1.locator('.evs-reg-inter').getAttribute('aria-checked'), await dsp1.getAttribute('data-evs-actif')]);
  await dsp1.locator('.evs-reg-sel').click();
  verifier('DSP : un profil proposé (Config 1)', 1, await p.locator('.evs-ls-menu .evs-ls-rang').count());
  await p.keyboard.press('Escape'); // referme
  // curseur du caisson
  await p.click('[data-evs-onglet="caisson"]');
  // le niveau n'est réglable que si le caisson est allumé : on l'allume d'abord
  await p.locator('[data-evs-tag="SettingsItemTagSubSwitchEnable"] .evs-reg-inter').click();
  await p.waitForSelector('[data-evs-tag="SettingsItemTagSubSwitchEnable"][data-evs-etat="ok"]');
  const niv = p.locator('[data-evs-tag="SettingsItemTagSubOutputVolumeOffset"]');
  await niv.locator('[data-evs-pas="1"]').click();
  await p.waitForSelector('[data-evs-tag=\"SettingsItemTagSubOutputVolumeOffset\"][data-evs-etat=\"ok\"]');
  verifier('Niveau +0,5 dB relu', ['0.5 dB', '31'], [await niv.locator('output').textContent(), await niv.getAttribute('data-evs-progress')]);
  await p.click('.evs-reg-modifier');
  await p.waitForTimeout(800);
  verifier('Terminer : l\'onglet actif (Caisson) reste ouvert', 'true', await p.locator('[data-evs-onglet="caisson"]').getAttribute('aria-selected'));
  verifier('Terminer : lecture seule de nouveau', false, await niv.locator('.evs-reg-ctl').isVisible());
  // Sortie analogique en mode « toutes les modifications » : tout réglage chiffré a sa barre, même les listes en dB
  const s = await b.newPage({ viewport: { width: 1000, height: 900 } }); s.setDefaultTimeout(8000); s.on('pageerror', e => err.push(e.message));
  const ecrits = []; s.on('request', q => { const c = new URLSearchParams(q.postData() || ''); if (c.get('action') === 'reglagesEcrire') ecrits.push(c.get('tag').replace('SettingsItemTag', '') + '=' + c.get('valeur')) });
  await s.goto(BASE + '?cas=std&mode=tpl&niveau=2'); await s.click('[data-evs-onglet="analogique"]'); await s.click('.evs-reg-modifier');
  const rang = t => s.locator('[data-evs-tag="SettingsItemTag' + t + '"]'), lu = async t => [await rang(t).locator('output').textContent(), await rang(t).locator('input').inputValue()];
  const glisser = (t, v, fin) => rang(t).locator('input').evaluate((r, [v, fin]) => { r.value = v; r.dispatchEvent(new Event('input', { bubbles: true })); if (fin) r.dispatchEvent(new Event('change', { bubbles: true })) }, [v, fin]);
  const relu = t => s.waitForSelector('[data-evs-tag="SettingsItemTag' + t + '"][data-evs-etat="ok"]');
  await s.waitForFunction(() => [...document.querySelectorAll('[data-evs-barre]')].every(l => !l.querySelector('input').disabled));
  verifier('Volume au démarrage : barre, de « Défaut » à −5 dB', [['-60 dB', '7'], '18', false], [await lu('XLROutputBootVolume'), await rang('XLROutputBootVolume').locator('input').getAttribute('max'), await rang('XLROutputBootVolume').locator('.evs-reg-sel').isVisible()]);
  verifier('Pas de volume : barre', ['1 dB', '1'], await lu('XLROutputStupVolume'));
  await rang('XLROutputBootVolume').locator('[data-evs-pas="1"]').click(); await relu('XLROutputBootVolume');
  verifier('Volume au démarrage : « + » donne -55 dB, relu', ['-55 dB', '8'], await lu('XLROutputBootVolume'));
  await glisser('XLROutputBootVolume', 0, false);
  verifier('Glissé tout à gauche : « Défaut »', ['Défaut', '0'], await lu('XLROutputBootVolume'));
  await glisser('XLROutputBootVolume', 5, true); await s.waitForTimeout(900);
  verifier('Équilibre au centre : 0 au milieu de la barre', ['0 dB', '0'], await lu('XlrRcaGlobalBalanceVolume'));
  for (let i = 0; i < 3; i++) await rang('XlrRcaGlobalBalanceVolume').locator('[data-evs-pas="1"]').click();
  verifier('Équilibre : valeur affichée tout de suite', ['0.3 dB', '3'], await lu('XlrRcaGlobalBalanceVolume'));
  await relu('XlrRcaGlobalBalanceVolume');
  verifier('Équilibre : valeur relue', ['0.3 dB', '3'], await lu('XlrRcaGlobalBalanceVolume'));
  verifier('Seuil de protection : grisé si la protection est coupée', true, await rang('XlrRcaVolumeSafe').locator('input').isDisabled());
  verifier('Limite de volume : position lue', ['-7 dB', '73'], await lu('XlrRcaVolumeLimit'));
  await glisser('XlrRcaVolumeLimit', 60, false); await s.waitForTimeout(600);
  verifier('Limite : le glissé change la valeur', ['-20 dB', '60'], await lu('XlrRcaVolumeLimit'));
  verifier('Rien n\'est envoyé pendant le glissé, un seul envoi par réglage', ['XLROutputBootVolume=11', 'XLROutputBootVolume=14', 'XlrRcaGlobalBalanceVolume=153'], ecrits);
  await glisser('XlrRcaVolumeLimit', 61, true); await relu('XlrRcaVolumeLimit');
  verifier('Limite : écrite quand on lâche, puis relue', [['-19 dB', '61'], 'XlrRcaVolumeLimit=61'], [await lu('XlrRcaVolumeLimit'), ecrits[3]]);
  await s.close();
  // écart : le lecteur « ignore » Gapless
  await p.goto(BASE + '?cas=ecart&mode=tpl'); await p.click('[data-evs-onglet="lecture"]'); await p.click('.evs-reg-modifier');
  await p.locator('[data-evs-tag="SettingsItemTagGallessnewPlay"] .evs-reg-inter').click();
  await p.waitForSelector('.evs-reg-ecart');
  verifier('Écart : encadré et valeur réelle conservée', ['true', true], [await p.locator('[data-evs-tag="SettingsItemTagGallessnewPlay"] .evs-reg-inter').getAttribute('aria-checked'), (await p.locator('.evs-reg-ecart').textContent()).includes('Valeur actuelle')]);
  // aucun débordement, modification activée, tous onglets, listes ouvertes
  for (const w of [1000, 500, 390, 320]) {
    const q = await b.newPage({ viewport: { width: w, height: 900 } });
    await q.goto(BASE + '?cas=ecart&mode=tpl&largeur=' + (w >= 500 ? 'ordi' : (w === 390 ? 'tel' : 'tel320')));
    await q.click('.evs-reg-modifier');
    for (const t of await q.$$eval('[data-evs-onglet]', e => e.map(x => x.getAttribute('data-evs-onglet')))) {
      await q.evaluate(() => window.eversoloMenuFermer()); await q.click('[data-evs-onglet="' + t + '"]');
      const sel = q.locator('[data-evs-panneau="' + t + '"]:visible .evs-reg-sel:visible:not([disabled])').first();
      if (await sel.count()) { await sel.click(); await q.waitForSelector('.evs-ls-menu', { timeout: 3000 }).catch(() => {}); }
      if (t === 'lecture') { await q.evaluate(() => window.eversoloMenuFermer()); await q.locator('[data-evs-tag="SettingsItemTagGallessnewPlay"] .evs-reg-inter').click(); await q.waitForSelector('.evs-reg-ecart', { timeout: 3000 }).catch(() => {}); }
      const hors = await q.evaluate(w => { const o = []; document.querySelectorAll('.evs-reg *').forEach(x => { const r = x.getBoundingClientRect(); if (r.width && x.offsetParent !== null && (r.right > w + .5 || r.left < -.5)) o.push(x.className + ':' + Math.round(r.right)); }); return o.slice(0, 4); }, w);
      verifier('Aucun débordement ' + w + ' px, onglet ' + t, [], hors);
      if (t === 'lecture' || t === 'numeriques' || t === 'caisson') await q.screenshot({ path: '/tmp/rg/ed-' + t + '-' + w + '.png', fullPage: true });
    }
    await q.close();
  }
  verifier('aucune erreur JavaScript', [], err);
  await b.close();
  console.log(echecs ? echecs + ' échec(s)' : 'Tout est bon');
  process.exit(echecs ? 1 : 0);
})();
