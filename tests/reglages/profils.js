// Contrôle de l'édition des profils : boutons visibles seulement en mode modification, création, renommage, préréglage, suppression, sans dépassement.
// Prérequis : simulateur 9529 et banc des fenêtres sur 8083 ; usage : node tests/reglages/profils.js
const { chromium } = require('playwright');
const BASE = 'http://127.0.0.1:8083/';
let echecs = 0;
function verifier(libelle, attendu, obtenu) { const ok = JSON.stringify(attendu) === JSON.stringify(obtenu); if (!ok) echecs++; console.log((ok ? 'OK    ' : 'ECHEC ') + libelle + (ok ? '' : ' : attendu ' + JSON.stringify(attendu) + ', obtenu ' + JSON.stringify(obtenu))); }
(async () => {
  require('fs').rmSync(require('os').tmpdir() + '/evs-sim-profils.json', { force: true });
  const b = await chromium.launch();
  for (const [largeur, niveau] of [[1000, '2'], [390, '2'], [320, '2'], [1000, '1']]) {
    const p = await b.newPage({ viewport: { width: largeur, height: 900 } });
    const err = []; p.on('pageerror', e => err.push(e.message));
    await p.goto(BASE + '?cas=std&mode=tpl&niveau=' + niveau + (largeur < 1000 ? '&largeur=' + (largeur === 320 ? 'tel320' : 'tel') : ''));
    await p.click('[data-evs-onglet="egaliseur"]');
    verifier(largeur + '/' + niveau + ' lecture : Nouveau profil masqué', false, await p.locator('[data-evs-panneau="egaliseur"] .evs-reg-pnouveau button').first().isVisible());
    await p.click('.evs-reg-modifier');
    verifier(largeur + '/' + niveau + ' modification : Nouveau profil visible', true, await p.locator('[data-evs-panneau="egaliseur"] .evs-reg-pnouveau button').first().isVisible());
    await p.locator('.evs-reg-profil-tete').first().click({ timeout: 500 }).catch(() => {});
    const sup = await p.locator('.evs-reg-psup').count();
    verifier(largeur + '/' + niveau + ' bouton Supprimer seulement au niveau 2', niveau === '2', sup > 0);
    const hors = await p.evaluate(() => { const l = window.innerWidth; return Array.from(document.querySelectorAll('.evs-reg button, .evs-reg select')).filter(e => e.offsetParent !== null && e.getBoundingClientRect().right > l + 1).length; });
    verifier(largeur + '/' + niveau + ' aucun bouton hors écran', 0, hors);
    verifier(largeur + '/' + niveau + ' aucune erreur de page', [], err);
    await p.close();
  }
  // Encart rouge entre le bandeau et les boutons, « Nouveau profil » sur la ligne du titre, trois boutons d'un profil sur une ligne
  for (const [largeur, mode] of [[1200, 'tpl'], [968, 'tpl'], [968, 'standard'], [950, 'tpl'], [728, 'tpl'], [319, 'tpl'], [264, 'tpl']]) {
    const tel = largeur < 400, cas = largeur + '/' + mode + ' ';
    const p = await b.newPage({ viewport: { width: tel ? largeur + 56 : largeur + 100, height: 900 } }); p.setDefaultTimeout(6000);
    await p.goto(BASE + '?cas=std&mode=' + mode + '&niveau=2' + (tel ? '&largeur=' + (largeur === 264 ? 'tel320' : 'tel') : ''));
    // Contenu du lecteur de référence : sept valeurs dans le bandeau et « Supprimer » sur chaque profil
    await p.evaluate(([l, tel]) => {
      let e = document.querySelector('.evs-reg');
      if (!tel) { e.style.width = l + 'px'; e.style.maxWidth = 'none'; for (e = e.parentElement; e && e !== document.body; e = e.parentElement) { e.style.maxWidth = 'none'; if (e.getBoundingClientRect().width < l + 32) e.style.width = (l + 32) + 'px'; } }
      const v = document.querySelectorAll('.evs-reg-bandeau b'); v[0].textContent = 'Entrée Bluetooth'; v[1].textContent = 'Sortie BAL-XLR';
      if (v.length < 7) document.querySelector('.evs-reg-bandeau').insertAdjacentHTML('beforeend', '<span><small>Style sonore</small><b>Oui</b></span>');
      document.querySelectorAll('.evs-reg-pacts').forEach(z => { if (z.children.length < 3) z.insertAdjacentHTML('beforeend', '<button type="button" data-role="none" class="evs-reg-psup">⛔ Supprimer</button>'); });
    }, [largeur, tel]);
    const mesure = () => p.evaluate(() => {
      const r = s => document.querySelector(s).getBoundingClientRect(), a = r('.evs-reg-alerte'), v = r('.evs-reg-haut .evs-reg-bandeau'), b = r('.evs-reg-actions'), h = r('.evs-reg-ptitre h4'), n = r('.evs-reg-pnouveau button');
      return { alerte: a.height > 0, entre: a.left >= v.right && a.right <= b.left, dessous: a.top >= v.bottom, haut: r('.evs-reg-haut').height, ligne: v.height < 60, encart: a.height, titre: h.top,
        nouveau: n.left >= h.right && n.top <= h.top && n.bottom >= h.bottom, hautBouton: n.height,
        trois: [...document.querySelectorAll('.evs-reg-pacts')].filter(z => z.offsetParent).every(z => { const c = [...z.children]; return c.length === 3 && new Set(c.map(x => Math.round(x.getBoundingClientRect().top))).size === 1 && c.every(x => x.scrollWidth <= x.clientWidth + 1) && c[2].getBoundingClientRect().right <= z.getBoundingClientRect().right + 1; }) };
    });
    const lu = await mesure(); await p.click('.evs-reg-modifier'); const m = await mesure();
    verifier(cas + 'encart rouge caché en lecture, visible en modification', [false, true], [lu.alerte, m.alerte]);
    if (largeur >= 950) verifier(cas + 'encart entre le bandeau et « Relire », bandeau sur une ligne, rien ne descend', [true, true, lu.haut, lu.titre], [m.entre, m.ligne, m.haut, m.titre]);
    else verifier(cas + 'encart sur une seule ligne sous le bandeau', [true, true], [m.dessous, m.encart <= 32]);
    verifier(cas + '« Nouveau profil » à droite du titre, bouton bas', [true, tel ? 30 : 28], [m.nouveau, m.hautBouton]);
    verifier(cas + '« Régler », « Renommer » et « Supprimer » sur une ligne', true, m.trois);
    await p.close();
  }
  // Création réelle (simulateur) puis renommage
  const p = await b.newPage({ viewport: { width: 1000, height: 900 } });
  const natifs = []; p.setDefaultTimeout(8000); p.on('dialog', d => { natifs.push(d.message()); d.dismiss(); });
  await p.goto(BASE + '?cas=std&mode=tpl&niveau=2');
  await p.click('[data-evs-onglet="egaliseur"]'); await p.click('.evs-reg-modifier');
  const avant = await p.locator('[data-evs-panneau="egaliseur"] .evs-reg-profil').count();
  await p.click('[data-evs-panneau="egaliseur"] [data-evs-pact="ajouter"]');
  verifier('nouveau profil : « Créer » attend un nom', [true, 'Créer'], [await p.isDisabled('.evs-dlg-ok'), await p.textContent('.evs-dlg-ok')]);
  await p.fill('.evs-dlg-champ', 'Salon test'); await p.click('.evs-dlg-ok');
  await p.waitForFunction(n => document.querySelectorAll('[data-evs-panneau="egaliseur"] .evs-reg-profil').length > n, avant, { timeout: 8000 }).catch(() => {});
  const apres = await p.locator('[data-evs-panneau="egaliseur"] .evs-reg-profil').count();
  verifier('profil créé puis fenêtre relue', avant + 1, apres);
  // Renommage, puis suppression : le nom doit être retapé
  const noms = () => p.$$eval('[data-evs-panneau="egaliseur"] [data-evs-pnom]', e => e.map(x => x.getAttribute('data-evs-pnom')));
  const ouvrir = async nom => { const z = p.locator('[data-evs-panneau="egaliseur"] [data-evs-pnom="' + nom + '"]').first(); if (!await z.locator('[data-evs-pact="renommer"]').first().isVisible()) await z.locator('.evs-reg-profil-tete').first().click(); return z; };
  const attendre = (nom, la) => p.waitForFunction(([n, la]) => !!document.querySelector('[data-evs-panneau="egaliseur"] [data-evs-pnom="' + n + '"]') === la, [nom, la]);
  await (await ouvrir('Salon test')).locator('[data-evs-pact="renommer"]').click();
  verifier('renommer : nom actuel proposé', 'Salon test', await p.inputValue('.evs-dlg-champ'));
  await p.fill('.evs-dlg-champ', 'Salon soir'); await p.keyboard.press('Enter'); await attendre('Salon soir', true);
  verifier('profil renommé', [true, false], [(await noms()).includes('Salon soir'), (await noms()).includes('Salon test')]);
  await p.click('.evs-reg-modifier:not([disabled])').catch(() => {}); if (await p.locator('.evs-reg:not(.evs-reg-edition)').count()) await p.click('.evs-reg-modifier');
  await (await ouvrir('Salon soir')).locator('[data-evs-pact="supprimer"]').click(); await p.fill('.evs-dlg-champ', 'Salon');
  const bloque = await p.isDisabled('.evs-dlg-ok'); await p.fill('.evs-dlg-champ', 'Salon soir');
  verifier('supprimer : bouton actif seulement avec le nom exact', [true, false], [bloque, await p.isDisabled('.evs-dlg-ok')]);
  await p.click('.evs-dlg-ok'); await attendre('Salon soir', false);
  verifier('profil supprimé', false, (await noms()).includes('Salon soir'));
  // Le premier profil du lecteur se renomme, mais ne se supprime pas (DSP et égaliseur)
  const boutons = o => p.$$eval('[data-evs-panneau="' + o + '"] [data-evs-pnom]', t => t.map(z => [...z.querySelectorAll('[data-evs-pact]')].map(b => b.getAttribute('data-evs-pact')).join(' ')))
  verifier('premier profil sans « Supprimer », les autres avec', [['regler renommer', 'regler renommer supprimer'], ['regler renommer']], [await boutons('egaliseur'), await boutons('dsp')]);
  verifier('aucun message natif du navigateur', [], natifs);
  await b.close(); require('fs').rmSync(require('os').tmpdir() + '/evs-sim-profils.json', { force: true });
  console.log(echecs === 0 ? 'Tous les contrôles passés' : echecs + ' échec(s)');
  process.exit(echecs === 0 ? 0 : 1);
})();
