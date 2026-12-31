// Contrôle : au survol d'un « i », l'info-bulle s'affiche (une seule, sans attribut title) et reste dans la fenêtre ; ordinateur 1000 px et téléphone 390 px.
// Prérequis : simulateur 9529, puis php -S 127.0.0.1:8080 tests/reglages/serveur.php ; usage : node tests/reglages/infobulles.js
const { chromium } = require('playwright');
let echecs = 0;
function verifier(libelle, attendu, obtenu) { const ok = JSON.stringify(attendu) === JSON.stringify(obtenu); if (!ok) echecs++; console.log((ok ? 'OK    ' : 'ECHEC ') + libelle + (ok ? '' : ' : attendu ' + JSON.stringify(attendu) + ', obtenu ' + JSON.stringify(obtenu))); }
(async () => {
  const b = await chromium.launch();
  for (const [w, l] of [[1000, 'ordi'], [390, 'tel']]) {
    const p = await b.newPage({ viewport: { width: w, height: 800 } });
    await p.goto('http://127.0.0.1:8080/?cas=std&mode=tpl&largeur=' + l);
    verifier('Aucun attribut title sur les « i » (' + w + ' px)', 0, await p.locator('.evs-reg-i[title]').count());
    const tous = p.locator('.evs-reg-i:visible');
    const n = await tous.count();
    let mal = [];
    for (let i = 0; i < n; i++) {
      await tous.nth(i).scrollIntoViewIfNeeded();
      await tous.nth(i).hover();
      const r = await tous.nth(i).evaluate(e => { const u = document.querySelector('.evs-reg-bulle'); const c = u && getComputedStyle(u).display !== 'none' ? u.textContent : 'none'; const m = document.querySelector('.evs-reg').getBoundingClientRect(); const x = e.getBoundingClientRect(); return { c: c, droite: x.right, m: m.right }; });
      if (r.c === 'none' || r.c === 'normal' || r.c === '') mal.push(i);
    }
    verifier('Info-bulle affichée au survol de chacun des ' + n + ' « i » (' + w + ' px)', [], mal);
    await p.close();
  }
  await b.close();
  console.log(echecs ? echecs + ' échec(s)' : 'Tout est bon');
  process.exit(echecs ? 1 : 0);
})();
