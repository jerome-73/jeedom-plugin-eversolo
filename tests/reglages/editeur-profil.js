// Contrôle de la fenêtre d'édition d'un profil (refonte) : voyant, graphique (axes, 0 dB), aperçu sans toucher le lecteur,
// Essayer / Garder / Revenir en arrière / Restaurer dernier essai, Enregistrer, fermeture, sans dépassement.
// Prérequis : simulateur 9529 et banc des fenêtres sur 8083 ; usage : node tests/reglages/editeur-profil.js
const { chromium } = require('playwright');
const BASE = 'http://127.0.0.1:8083/';
let echecs = 0;
function verifier(libelle, attendu, obtenu) { const ok = JSON.stringify(attendu) === JSON.stringify(obtenu); if (!ok) echecs++; console.log((ok ? 'OK    ' : 'ECHEC ') + libelle + (ok ? '' : ' : attendu ' + JSON.stringify(attendu) + ', obtenu ' + JSON.stringify(obtenu))); }
(async () => {
  const fs = require('fs'), tmp = require('os').tmpdir();
  fs.rmSync(tmp + '/evs-sim-profils.json', { force: true });
  const b = await chromium.launch();
  for (const largeur of [1000, 390, 320]) {
    const p = await b.newPage({ viewport: { width: largeur, height: 800 } });
    const err = []; p.on('pageerror', e => err.push(e.message)); p.on('dialog', d => { err.push('message natif : ' + d.message()); d.dismiss(); });
    await p.goto(BASE + '?cas=std&mode=tpl&niveau=1' + (largeur < 1000 ? '&largeur=' + (largeur === 320 ? 'tel320' : 'tel') : ''));
    await p.click('[data-evs-onglet="dsp"]'); await p.click('.evs-reg-modifier');
    await p.locator('[data-evs-panneau="dsp"] [data-evs-pact="regler"]').first().click();
    await p.waitForSelector('.evs-reg-modale .evs-reg-ed svg.evs-reg-ed-svg', { timeout: 8000 });
    verifier(largeur + ' graphique : ligne 0 dB, échelle dB et fréquences', true, await p.evaluate(() => document.querySelectorAll('.evs-reg-ed-zero').length === 1 && document.querySelectorAll('.evs-reg-ed-txt').length >= 10));
    verifier(largeur + ' boutons : Garder, Revenir, Restaurer grisés au départ', [true, true, true], await p.evaluate(() => ['garder', 'revenir', 'restaurer'].map(a => document.querySelector('[data-evs-ed="' + a + '"]').disabled)));
    verifier(largeur + ' info-bulles Filtre, Fréquence, Gain, Q', true, (await p.locator('.evs-reg-ed-pan:not([hidden]) .evs-reg-i').count()) === 4);
    const hors = await p.evaluate(() => { const l = window.innerWidth; return Array.from(document.querySelectorAll('.evs-reg-modale *')).filter(e => e.offsetParent !== null && e.getBoundingClientRect().right > l + 1 && getComputedStyle(e.closest('.evs-reg-modale-corps')).overflowX !== 'auto').length; });
    verifier(largeur + ' aucun élément hors écran', 0, hors);
    if (largeur === 1000) {
      const pts = () => p.locator('polyline.evs-reg-ed-ap').getAttribute('points');
      const avant = await pts(), ref0 = await p.locator('polyline.evs-reg-ed-ref').getAttribute('points');
      let appels = 0; p.on('request', r => { if (/profilEditeur/.test(r.url() + (r.postData() || ''))) appels++; });
      await p.locator('.evs-reg-ed input[data-evs-g="global"]').evaluate(e => { e.value = '3.5'; e.dispatchEvent(new Event('input', { bubbles: true })); });
      await p.waitForTimeout(150);
      verifier('sortie du gain global', '3,5 dB', (await p.locator('.evs-reg-ed-c2:has(input[data-evs-g="global"]) output').textContent()).trim());
      verifier('aperçu : la courbe change sans appel au lecteur', [true, 0], [avant !== await pts(), appels]);
      verifier('la référence grise ne bouge pas', ref0, await p.locator('polyline.evs-reg-ed-ref').getAttribute('points'));
      const etat0 = await p.locator('input[data-evs-g="enableEQ"]').isChecked();
      await p.locator('input[data-evs-g="enableEQ"]').setChecked(!etat0);
      verifier('interrupteur paramétrique : section grisée selon l\'état', !etat0, !(await p.locator('[data-evs-corps="enableEQ"]').evaluate(e => e.classList.contains('evs-reg-ed-eteint'))));
      // L'égaliseur graphique n'existe que pour les 2 sorties numériques
      verifier('profil DSP : pas de graphique 15 bandes', 0, await p.locator('input[data-evs-g="enableGeq"], input[data-evs-g="geq"]').count());
      await p.locator('.evs-reg-ed input[data-evs-g="balance"]').evaluate(e => { e.value = '-2'; e.dispatchEvent(new Event('input', { bubbles: true })); });
      verifier('balance : sortie −2,0 dB', '−2,0 dB'.replace('−', '-'), (await p.locator('.evs-reg-ed-c2:has(input[data-evs-g="balance"]) output').textContent()).trim());
      await p.locator('.evs-reg-ed input[data-evs-g="delaiG"]').evaluate(e => { e.value = '250'; e.dispatchEvent(new Event('input', { bubbles: true })); });
      verifier('distance gauche : sortie « 250 cm »', '250 cm', (await p.locator('.evs-reg-ed-c2:has(input[data-evs-g="delaiG"]) output').textContent()).trim());
      await p.click('[data-evs-ed="essayer"]');
      await p.waitForFunction(() => !document.querySelector('[data-evs-ed="garder"]').disabled, null, { timeout: 8000 });
      verifier('Essayer : Garder et Revenir actifs', [false, false, true], await p.evaluate(() => ['garder', 'revenir', 'restaurer'].map(a => document.querySelector('[data-evs-ed="' + a + '"]').disabled)));
      await p.click('[data-evs-ed="garder"]');
      verifier('Garder : Restaurer actif', false, await p.locator('[data-evs-ed="restaurer"]').isDisabled());
      await p.locator('.evs-reg-ed input[data-evs-g="global"]').evaluate(e => { e.value = '-2'; e.dispatchEvent(new Event('input', { bubbles: true })); });
      await p.click('[data-evs-ed="revenir"]');
      await p.waitForFunction(() => document.querySelector('[data-evs-ed="revenir"]').disabled, null, { timeout: 8000 });
      verifier('Revenir en arrière : champ remis à l\'ouverture', true, parseFloat(await p.locator('.evs-reg-ed input[data-evs-g="global"]').inputValue()) !== -2 && parseFloat(await p.locator('.evs-reg-ed input[data-evs-g="global"]').inputValue()) !== 3.5);
      verifier('la référence grise est toujours celle de l\'ouverture', ref0, await p.locator('polyline.evs-reg-ed-ref').getAttribute('points'));
      await p.click('[data-evs-ed="restaurer"]');
      await p.waitForFunction(() => !document.querySelector('[data-evs-ed="revenir"]').disabled, null, { timeout: 8000 });
      verifier('Restaurer dernier essai : gain gardé', '3.5', await p.locator('.evs-reg-ed input[data-evs-g="global"]').inputValue());
      await p.locator('.evs-reg-ed-pan:not([hidden]) select[data-evs-champ="type"]').selectOption('8');
      await p.click('[data-evs-ed="enregistrer"]');
      await p.waitForFunction(() => document.querySelector('.evs-reg-ed-stat') && document.querySelector('.evs-reg-ed-stat').textContent.indexOf('enregistrés') > 0, null, { timeout: 8000 });
      verifier('Enregistrer : fenêtre ouverte, retour désactivé, graphique tracé', [true, 1], [await p.locator('[data-evs-ed="revenir"]').isDisabled(), await p.locator('polyline.evs-reg-ed-ref').count()]);
      await p.click('[data-evs-ed="fermer"]');
      verifier('fenêtre fermée', 0, await p.locator('.evs-reg-modale').count());
      await p.waitForTimeout(2500);
      verifier('mode modification conservé après relecture', true, await p.locator('.evs-reg.evs-reg-edition').count() > 0);
    }
    verifier(largeur + ' aucune erreur de page', [], err);
    await p.close();
  }
  // Nom du profil et croix toujours en vue pendant le défilement, graphique aussi si l'écran a au moins 500 px de haut : fenêtre de Jeedom mobile (iPhone : la barre « Réglages avancés » passait devant), téléphone couché, ordinateur peu haut
  await Promise.all([[375, 667, true], [667, 375, true], [1000, 420, false], [1280, 700, false]].map(async ([l, h, popup]) => {
    const p = await b.newPage({ viewport: { width: l, height: h } }); p.setDefaultTimeout(8000);
    await p.goto(BASE + '?cas=std&mode=tpl&niveau=1' + (popup ? '&largeur=tel' : ''));
    if (popup) {
      await p.addScriptTag({ content: fs.readFileSync(__dirname + '/../../desktop/js/eversolo.mobile.js', 'utf8') });
      await p.evaluate(() => {
        const m = document.getElementById('m'), c = document.createElement('div'); c.className = 'ui-popup-container'; c.style.cssText = 'position:absolute;top:60px;left:15px;z-index:1100;overflow:hidden';
        // « z-index:0 » : le contenu de Jeedom forme son propre plan, sous la barre de titre
        c.innerHTML = '<div id="popupDialog"><div class="ui-header" style="background:#eee"><h1 class="ui-title">Réglages avancés</h1><a class="ui-btn-right" data-rel="back"></a></div><div class="ui-content" style="position:relative;z-index:0"><div id="evs_mobile_liste" style="max-height:70vh;overflow-y:auto"></div></div></div>';
        document.body.appendChild(c); m.style.maxHeight = 'none'; m.classList.add('evs-modale-mobile'); c.querySelector('[id=evs_mobile_liste]').appendChild(m); window.eversoloTitreFenetre(m);
      });
    }
    await p.click('[data-evs-onglet="dsp"]'); await p.click('.evs-reg-modifier');
    await p.locator('[data-evs-panneau="dsp"] [data-evs-pact="regler"]').first().click(); await p.waitForSelector('.evs-reg-ed-svg');
    const vus = await p.evaluate(() => [0, 300].map(y => {
      const corps = document.querySelector('.evs-reg-modale-corps'); corps.scrollTop = y;
      return [corps.scrollTop > 0].concat(['.evs-reg-ed-nom b', '.evs-reg-ed-x'].map(s => { const r = document.querySelector(s).getBoundingClientRect(), e = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2); return !!e && !!e.closest(s); }));
    }));
    verifier(l + ' × ' + h + ' graphique ' + (h >= 500 ? 'figé sous le nom' : 'qui défile'), h >= 500, await p.evaluate(() => {
      const c = document.querySelector('.evs-reg-modale-corps'), g = document.querySelector('.evs-reg-ed-gw').getBoundingClientRect(), t = document.querySelector('.evs-reg-ed-tete').getBoundingClientRect(), e = document.elementFromPoint(g.left + g.width / 2, g.top + g.height / 2);
      // Rien ne passe au-dessus du nom
      return c.scrollTop > 0 && t.top - c.getBoundingClientRect().top <= 1.5 && Math.abs(g.top - t.bottom) <= 1 && !!e && !!e.closest('.evs-reg-ed-gw');
    }));
    verifier(l + ' × ' + h + ' nom du profil et croix en vue, avant et après défilement', [[false, true, true], [true, true, true]], vus);
    // La ligne « Essayer … Enregistrer » reste en place, juste sous le graphique (sous le nom si l'écran est bas) ; rien ne passe devant
    verifier(l + ' × ' + h + ' boutons fixes', [true, true, 5], await p.evaluate(() => {
      const c = document.querySelector('.evs-reg-modale-corps'), r = (s) => document.querySelector(s).getBoundingClientRect(), a = r('.evs-reg-ed-actions'), haut = r(window.innerHeight >= 500 ? '.evs-reg-ed-gw' : '.evs-reg-ed-tete').bottom;
      return [c.scrollTop > 0, a.top >= haut - 1 && a.top - haut <= 12, Array.from(document.querySelectorAll('.evs-reg-ed-actions button')).filter((x) => { const b = x.getBoundingClientRect(), e = document.elementFromPoint(b.left + b.width / 2, b.top + b.height / 2); return !!e && e.closest('button') === x; }).length];
    }));
    // Texte lisible sur la couleur d'accent (contraste de 4,5 au moins), pour les 4 couleurs, thème clair et sombre
    if (l === 1280) verifier('« Terminer » et « Enregistrer » lisibles sur la couleur', [], await p.evaluate(() => {
      const m = document.querySelector('.evs-modale'), avant = m.className, base = avant.split(' ').filter((c) => !/^evs-(c-|nuit|studio|sombre)/.test(c)).join(' '), pales = []
      const lum = (c) => { const v = c.match(/[\d.]+/g).slice(0, 3).map((x) => { x /= 255; return x <= 0.03928 ? x / 12.92 : Math.pow((x + 0.055) / 1.055, 2.4) }); return 0.2126 * v[0] + 0.7152 * v[1] + 0.0722 * v[2] }
      for (const t of [' evs-studio', ' evs-nuit evs-sombre']) for (const c of ['ambre', 'ocean', 'foret', 'framboise']) {
        m.className = base + t + ' evs-c-' + c
        for (const x of ['.evs-reg-modifier', '.evs-reg-ed-enr']) { const s = getComputedStyle(document.querySelector(x)), a = lum(s.color), b = lum(s.backgroundColor); if ((Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05) < 4.5) pales.push(c + t + ' ' + x) }
      }
      m.className = avant; return pales
    }))
    await p.click('.evs-reg-ed-x');
    verifier(l + ' × ' + h + ' la croix ferme le profil, la fenêtre et sa barre restent', [0, true], [await p.locator('.evs-reg-modale').count(), await p.locator(popup ? '.evs-fen-croix' : '.evs-reg').first().isVisible()]);
    await p.close();
  }));
  await b.close(); fs.rmSync(tmp + '/evs-sim-profils.json', { force: true });
  console.log(echecs === 0 ? 'Tous les contrôles passés' : echecs + ' échec(s)');
  process.exit(echecs === 0 ? 0 : 1);
})();
