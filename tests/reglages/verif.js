// Contrôle : aucun élément ne dépasse la fenêtre à 1000, 500, 390 et 320 px (tous onglets, « Voir les N » ouverts) ; repli mobile du DSP.
// Usage : php tests/reglages/rendu.php /tmp/rg && node tests/reglages/verif.js /tmp/rg
const { chromium } = require('playwright');
const DOSSIER = process.argv[2] || '/tmp/rg';
(async () => {
  const b = await chromium.launch();
  let bad = 0;
  for (const fic of ['std-tpl','charge-tpl','charge-clair','std-standard','charge-standard']) {
    for (const w of [1000, 500, 390, 320]) {
      const p = await b.newPage({ viewport: { width: w, height: 800 }, deviceScaleFactor: 1 });
      await p.goto('file://' + DOSSIER + '/' + fic + '.html');
      const tabs = await p.$$eval('[data-evs-onglet]', e => e.map(x => x.getAttribute('data-evs-onglet')));
      for (const t of tabs) {
        await p.click('[data-evs-onglet="' + t + '"]');
        // ouvre tous les « Voir les N » du panneau pour tester le pire cas
        for (const v of await p.$$('[data-evs-panneau="' + t + '"] .evs-reg-voir')) { if (await v.isVisible()) await v.click() }
        const r = await p.evaluate((w) => {
          const out = [];
          document.querySelectorAll('.evs-reg *').forEach(e => {
            const r = e.getBoundingClientRect();
            if (r.width && r.height && e.offsetParent !== null && (r.right > w + 0.5 || r.left < -0.5)) out.push(e.className + ':' + Math.round(r.right));
          });
          return { out: out.slice(0, 5), sw: document.documentElement.scrollWidth, ws: document.documentElement.clientWidth };
        }, w);
        if (r.out.length || r.sw > w) { bad++; console.log('DEPASSE', fic, w, t, JSON.stringify(r)); }
      }
      if (fic === 'charge-tpl' || fic === 'std-tpl') {
        await p.click('[data-evs-onglet="dsp"]');
        await p.screenshot({ path: DOSSIER + '/' + fic + '-' + w + '.png', fullPage: true });
      }
      await p.close();
    }
  }
  // comportement : repli mobile
  const p = await b.newPage({ viewport: { width: 390, height: 800 } });
  await p.goto('file://' + DOSSIER + '/charge-tpl.html'); await p.click('[data-evs-onglet="dsp"]');
  const vis = await p.$$eval('[data-evs-panneau="dsp"] .evs-reg-profil', e => e.filter(x => x.offsetParent).length);
  const visE = await p.$$eval('[data-evs-panneau="dsp"] .evs-reg-sec:first-child .evs-reg-l', e => e.filter(x => x.offsetParent).length);
  console.log('mobile profils visibles', vis, '(attendu 1) ; entrées visibles', visE);
  await p.click('.evs-reg-profils .evs-reg-voir');
  console.log('après Voir :', await p.$$eval('.evs-reg-profil', e => e.filter(x => x.offsetParent).length), 'profils');
  await p.click('.evs-reg-profil:nth-child(3) .evs-reg-profil-tete');
  console.log('ouverts après clic :', await p.$$eval('.evs-reg-profil-corps:not([hidden])', e => e.length));
  const pd = await b.newPage({ viewport: { width: 1000, height: 800 } });
  await pd.goto('file://' + DOSSIER + '/charge-tpl.html'); await pd.click('[data-evs-onglet="dsp"]');
  console.log('desktop profils visibles', await pd.$$eval('.evs-reg-profil', e => e.filter(x => x.offsetParent).length), 'voir visible:', await pd.$$eval('.evs-reg-voir', e => e.filter(x => x.offsetParent).length));
  await b.close();
  console.log(bad ? bad + ' dépassements' : 'Aucun dépassement');
})();
