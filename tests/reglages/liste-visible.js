// Chaque liste des réglages avancés, du style sonore et de l'écran de veille s'ouvre par-dessus la fenêtre : rien n'est décalé, elle reste à l'écran, un appui à côté ou sur son bouton la ferme.
// Prérequis : simulateur 9529, php -S 127.0.0.1:8080 tests/reglages/serveur.php, bancs 8082 (biblio.php) et 8092 (style-sonore.php) ; à lancer seul (lecteur simulé partagé) ; usage : node tests/reglages/liste-visible.js [dossier des captures]
const { chromium } = require('playwright'), dossier = process.argv[2] || '';
let echecs = 0;
/** Compare deux valeurs et compte les échecs */
function verifier(nom, attendu, obtenu) { const ok = JSON.stringify(attendu) === JSON.stringify(obtenu); if (!ok) echecs++; console.log((ok ? 'OK    ' : 'ECHEC ') + nom + (ok ? '' : ' : attendu ' + JSON.stringify(attendu) + ', obtenu ' + JSON.stringify(obtenu))); }
/** Position de toutes les lignes visibles, pour voir si l'une d'elles bouge */
const places = p => p.evaluate(() => [...document.querySelectorAll('.evs-reg-l, .evs-reg-profil, h4')].filter(e => e.offsetParent).map(e => Math.round(e.getBoundingClientRect().top)).join());
const nombre = p => p.locator('.evs-ls-menu').count();
/** Ouvre puis ferme la liste d'un bouton ; retourne ce qui ne va pas (tableau vide si tout est bon) */
async function essayer(p, bouton) {
  const mal = [];
  await bouton.click({ trial: true }); // amène le bouton à l'écran, hors du bandeau, sans l'appuyer
  const avant = await places(p), texte = await bouton.textContent();
  await bouton.click(); await p.waitForSelector('.evs-ls-menu');
  if (await places(p) !== avant) mal.push('la fenêtre a bougé');
  const r = await p.evaluate(() => { const c = document.querySelector('.evs-ls-menu'), q = c.getBoundingClientRect(), x = document.elementFromPoint(q.left + q.width / 2, q.top + 20); return { ecran: q.left >= 0 && q.top >= 0 && q.right <= innerWidth && q.bottom <= innerHeight, dessus: c.contains(x), choix: c.querySelectorAll('.evs-ls-rang').length, coche: c.querySelectorAll('[aria-selected="true"]').length }; });
  if (!r.ecran) mal.push('hors de l\'écran');
  if (!r.dessus) mal.push('pas au premier plan');
  if (!r.choix || r.coche > 1) mal.push(r.choix + ' choix, ' + r.coche + ' coché');
  if (await bouton.getAttribute('aria-expanded') !== 'true') mal.push('bouton non signalé ouvert');
  await p.mouse.click(4, 4); // à côté
  if (await nombre(p)) mal.push('appui à côté sans effet');
  await bouton.click(); await p.waitForSelector('.evs-ls-menu'); await bouton.click({ force: true }); await p.waitForTimeout(120);
  if (await nombre(p)) mal.push('second appui sans effet');
  if (await bouton.textContent() !== texte || await places(p) !== avant || await bouton.getAttribute('aria-expanded') !== 'false') mal.push('état non rendu');
  return mal;
}
(async () => {
  await fetch('http://127.0.0.1:9529/__reset');
  const b = await chromium.launch(), erreurs = [];
  const page = async (url, w, h) => { const p = await b.newPage({ viewport: { width: w, height: h } }); p.setDefaultTimeout(6000); p.on('pageerror', e => erreurs.push(e.message)); await p.goto(url); return p; };
  for (const [nom, plus, w, h] of [['ordinateur', '', 1000, 700], ['fenêtre basse', '', 1000, 420], ['téléphone', '&largeur=tel', 390, 800]]) {
    const p = await page('http://127.0.0.1:8080/?cas=std&mode=tpl' + plus, w, h);
    await p.click('.evs-reg-modifier');
    for (const t of ['dsp', 'egaliseur', 'analogique', 'numeriques', 'entrees', 'lecture']) {
      if (!await p.locator('[data-evs-onglet="' + t + '"]').count()) continue;
      await p.click('[data-evs-onglet="' + t + '"]');
      const l = p.locator('[data-evs-panneau="' + t + '"] .evs-reg-sel:visible:not([disabled])'), n = await l.count(), mal = [];
      for (let i = 0; i < Math.min(n, nom === 'ordinateur' ? 20 : 3); i++) mal.push(...(await essayer(p, l.nth(i))).map(x => (i + 1) + ' : ' + x));
      if (n) verifier(nom + ', onglet ' + t + ' (' + n + ' listes)', [], mal);
      if (dossier && n) { await l.first().click(); await p.waitForSelector('.evs-ls-menu'); await p.screenshot({ path: dossier + '/liste-' + t + '-' + w + '.png' }); await p.keyboard.press('Escape'); }
    }
    await p.close();
  }
  // Écran de veille : liste, choix envoyé et relu
  let p = await page('http://127.0.0.1:8082/?type=veille&modif=1', 760, 700);
  const duree = p.locator('[data-evs-veille="duree"]'); verifier('écran de veille : durée', [], await essayer(p, duree));
  verifier('écran de veille : mode', [], await essayer(p, p.locator('.evs-reg-sel[data-evs-veille="mode"]')));
  const envois = []; await p.route('**/eversolo.ajax.php', r => { envois.push(r.request().postData()); r.fulfill({ json: { state: 'error', result: 'essai' } }); });
  await duree.click(); const cible = p.locator('.evs-ls-rang[aria-selected="false"]').first(), rang = await cible.getAttribute('data-evs-ls');
  const index = await duree.evaluate((e, i) => String(JSON.parse(e.getAttribute('data-evs-choix'))[i].index), rang); await cible.click(); await p.waitForTimeout(200);
  verifier('écran de veille : le choix part au lecteur', [true, 1], [envois.length === 1 && envois[0].includes('cle=duree') && new URLSearchParams(envois[0]).get('valeur') === index, envois.length]);
  await p.close();
  // Style sonore : liste, choix affiché tout de suite sur le bouton
  p = await page('http://127.0.0.1:8092/', 1000, 760); await p.click('.evs-reg-modifier'); await p.click('[data-evs-onglet="style"]');
  const styles = p.locator('[data-evs-st-liste]:visible:not([disabled])'); await styles.first().waitFor(); const mauvais = [];
  for (let i = 0; i < await styles.count(); i++) mauvais.push(...await essayer(p, styles.nth(i)));
  verifier('style sonore (' + await styles.count() + ' listes)', [], mauvais);
  await styles.first().click(); const autre = p.locator('.evs-ls-rang[aria-selected="false"]').first(), choisi = await autre.textContent(); await autre.click();
  verifier('style sonore : choix affiché, liste fermée', [choisi, 0], [await styles.first().textContent(), await nombre(p)]);
  if (dossier) { await styles.first().click(); await p.screenshot({ path: dossier + '/liste-style.png' }); }
  await p.close();
  verifier('aucune erreur de script', [], erreurs);
  await b.close();
  console.log(echecs ? echecs + ' échec(s)' : 'Tout est bon');
  process.exit(echecs ? 1 : 0);
})();
