// Fenêtre des réglages : « Terminer » annule les listes ouvertes, boutons arrondis même sous un CSS qui impose des angles droits, « Relire » et « Modifier » dans le bandeau,
// pas de message « relu », libellés courts avec info-bulle, bandeau relu après « Terminer ». Prérequis : simulateurs 9529 et 9530 (EVS_SIM_ID=chg EVS_SIM_PROFILS=8), php -S 127.0.0.1:8080 tests/reglages/serveur.php
const { chromium } = require('playwright');
const BASE = 'http://127.0.0.1:8080/';
let echecs = 0;
function verifier(libelle, attendu, obtenu) { const ok = JSON.stringify(attendu) === JSON.stringify(obtenu); if (!ok) echecs++; console.log((ok ? 'OK    ' : 'ECHEC ') + libelle + (ok ? '' : ' : attendu ' + JSON.stringify(attendu) + ', obtenu ' + JSON.stringify(obtenu))); }
(async () => {
  await fetch('http://127.0.0.1:9529/__reset');
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1000, height: 900 } });
  const err = []; p.on('pageerror', e => err.push(e.message));
  // Simule le CSS de Jeedom : angles droits imposés à tous les boutons
  await p.addInitScript(() => { document.addEventListener('DOMContentLoaded', () => { const s = document.createElement('style'); s.textContent = 'button { border-radius: 0 !important; box-shadow: 0 0 3px red !important; }'; document.head.appendChild(s) }) });
  await p.goto(BASE + '?cas=std&mode=tpl');
  // Boutons du bandeau
  const pos = await p.evaluate(() => { const r = e => document.querySelector(e).getBoundingClientRect(); return { band: r('.evs-reg-bandeau'), rel: r('.evs-reg-relire'), mod: r('.evs-reg-modifier') } });
  verifier('Relire et Modifier à droite du bandeau', [true, true], [pos.rel.left >= pos.band.right - 1, pos.mod.left >= pos.band.right - 1]);
  verifier('Relire et Modifier sur une seule ligne', true, Math.abs(pos.rel.top - pos.mod.top) < 4);
  verifier('Bandeau resserré (une ligne sur ordinateur)', true, pos.band.height < 80);
  verifier('Plus de bouton Relire en bas', 0, await p.locator('.evs-reg-pied .evs-reg-relire').count());
  verifier('Info-bulles de Relire et de Modifier', 2, await p.locator('.evs-reg-act .evs-reg-i').count());
  verifier('Plus de phrase en bas de la fenêtre', 0, await p.locator('.evs-reg-pied').count());
  verifier('Info-bulle de Modifier : phrase en tête puis explication courte', true, (await p.locator('.evs-reg-modifier + .evs-reg-i').getAttribute('data-i')).startsWith('Modification possible après « Modifier » ; protection et limite de volume restent en lecture seule. Chaque changement'));
  verifier('Info-bulle de Relire : âge de la lecture en tête', true, /^Lu il y a \d+ s\. Relit/.test(await p.locator('.evs-reg-relire + .evs-reg-i').getAttribute('data-i')));
  verifier('Plus de barre « Lecture seule … Modifier »', 0, await p.locator('.evs-reg-mode').count());
  // Libellés courts et info-bulle obligatoire sur chaque ligne de réglage
  for (const t of ['analogique', 'caisson', 'numeriques', 'entrees', 'lecture']) {
    await p.click('[data-evs-onglet="' + t + '"]');
    const lignes = await p.$$eval('[data-evs-panneau="' + t + '"] .evs-reg-l', e => e.map(x => ({ nom: x.querySelector('.evs-reg-t').textContent, i: !!x.querySelector('.evs-reg-i[data-i]') && x.querySelector('.evs-reg-i').getAttribute('data-i').length > 5 })));
    verifier('Onglet ' + t + ' : chaque ligne a son info-bulle', [], lignes.filter(l => !l.i).map(l => l.nom));
    verifier('Onglet ' + t + ' : libellés de 32 caractères au plus', [], lignes.filter(l => l.nom.length > 32).map(l => l.nom));
  }
  await p.click('[data-evs-onglet="lecture"]');
  verifier('Libellé « Autoplay au démarrage »', 1, await p.locator('[data-evs-tag="SettingsItemTagBootPlayMode"] .evs-reg-t:text-is("Autoplay au démarrage")').count());
  // Mode Modifier : boutons arrondis malgré le CSS de Jeedom
  await p.click('.evs-reg-modifier');
  const rayons = await p.evaluate(() => { const f = s => getComputedStyle(document.querySelector(s)).borderTopLeftRadius; return { rel: f('.evs-reg-relire'), mod: f('.evs-reg-modifier'), onglet: f('.evs-reg-onglets button'), inter: f('[data-evs-panneau="lecture"] .evs-reg-inter'), sel: f('[data-evs-panneau="lecture"] .evs-reg-sel') } });
  verifier('Boutons arrondis malgré le CSS de Jeedom', [], Object.entries(rayons).filter(([k, v]) => parseFloat(v) < 8).map(([k, v]) => k + ':' + v));
  // Liste ouverte puis Terminer : liste fermée, lecture seule, aucun changement
  const rg = p.locator('[data-evs-tag="SettingsItemTagReplaygain"]');
  const avant = await rg.locator('.evs-reg-v').textContent();
  await rg.locator('.evs-reg-sel').click(); await p.waitForSelector('.evs-ls-menu');
  await p.click('.evs-reg-modifier');
  verifier('Appui à côté : la liste se ferme, rien d\'autre ne part', [0, true], [await p.locator('.evs-ls-menu').count(), await p.locator('.evs-reg').evaluate(e => e.classList.contains('evs-reg-edition'))]);
  await p.click('.evs-reg-modifier');
  verifier('Terminer : liste fermée et mode lecture', [0, false], [await p.locator('.evs-ls-menu').count(), await p.locator('.evs-reg').evaluate(e => e.classList.contains('evs-reg-edition'))]);
  verifier('Terminer : valeur inchangée', avant, await rg.locator('.evs-reg-v').textContent());
  // Pas de message « relu » après un changement ; le bandeau suit tout de suite, et reste juste après Terminer
  await p.click('.evs-reg-modifier');
  await p.click('[data-evs-onglet="caisson"]');
  verifier('Bandeau : caisson Non au départ', 'Non', await p.locator('.evs-reg-bandeau > span:has(small:text-is("Caisson")) b').textContent());
  await p.locator('[data-evs-tag="SettingsItemTagSubSwitchEnable"] .evs-reg-inter').click();
  await p.waitForSelector('[data-evs-tag="SettingsItemTagSubSwitchEnable"][data-evs-etat="ok"]');
  verifier('Aucun message d\'envoi à côté des options, un seul sous les boutons', [0, 1], [await p.locator('.evs-reg-l .evs-reg-stat').count(), await p.locator('.evs-reg-actions .evs-reg-stat').count()]);
  verifier('Bandeau : caisson Oui dès l\'activation, sans « Terminer »', 'Oui', await p.locator('.evs-reg-bandeau > span:has(small:text-is("Caisson")) b').textContent());
  await p.click('.evs-reg-modifier');
  await p.waitForFunction(() => [...document.querySelectorAll('.evs-reg-bandeau > span')].some(s => s.querySelector('small').textContent === 'Caisson' && s.querySelector('b').textContent === 'Oui'));
  verifier('Bandeau relu après Terminer : caisson Oui', 'Oui', await p.locator('.evs-reg-bandeau > span:has(small:text-is("Caisson")) b').textContent());
  // remise en l'état
  await fetch('http://127.0.0.1:9529/__reset');
  verifier('aucune erreur JavaScript', [], err);
  await b.close();
  // aucun débordement, en-tête compris, et captures
  // Bandeau : « Égaliseur » entre DSP et Caisson, « Oui » quand un profil est actif sur une sortie numérique
  await fetch('http://127.0.0.1:9529/__reset');
  const lib = async q => q.$$eval('.evs-reg-bandeau > span', e => e.map(x => x.querySelector('small').firstChild.textContent.trim() + '=' + x.querySelector('b').textContent));
  const b0 = await chromium.launch();
  const q0 = await b0.newPage({ viewport: { width: 1000, height: 900 } });
  await q0.goto(BASE + '?cas=std&mode=tpl');
  verifier('Bandeau : Égaliseur entre DSP et Caisson, sans profil actif', ['DSP=Non', 'Égaliseur=Non', 'Caisson=Non'], (await lib(q0)).filter(x => /^(DSP|Égaliseur|Caisson)=/.test(x)));
  verifier('Onglets : Caisson juste après Égaliseur', ['dsp', 'egaliseur', 'caisson'], (await q0.$$eval('[data-evs-onglet]', e => e.map(x => x.getAttribute('data-evs-onglet')))).slice(0, 3));
  await q0.click('.evs-reg-modifier'); await q0.click('[data-evs-onglet="egaliseur"]');
  const sortie = q0.locator('[data-evs-panneau="egaliseur"] [data-evs-edit="dsp"]').first();
  await sortie.locator('.evs-reg-inter').click();
  await q0.waitForSelector('[data-evs-panneau="egaliseur"] [data-evs-edit="dsp"][data-evs-etat="ok"]');
  await q0.click('.evs-reg-modifier'); await q0.waitForTimeout(800);
  verifier('Bandeau : Égaliseur Oui après activation d\'une sortie', 'Égaliseur=Oui', (await lib(q0)).find(x => x.startsWith('Égaliseur')));
  // Mode toutes modifications : réglages dangereux soulignés en rouge pendant la modification seulement
  const qd = await b0.newPage({ viewport: { width: 1000, height: 900 } });
  await qd.goto(BASE + '?cas=std&mode=tpl&niveau=2');
  const souligne = async tag => qd.$eval('[data-evs-tag="' + tag + '"] .evs-reg-t', e => getComputedStyle(e).borderBottomWidth);
  await qd.click('[data-evs-onglet="analogique"]');
  verifier('Dangereux : pas de soulignement avant « Modifier »', '0px', await souligne('SettingsItemTagXlrRcaVolumeSafe'));
  await qd.click('.evs-reg-modifier');
  verifier('Dangereux : protection du volume soulignée, filtre DAC non', ['2px', '0px'], [await souligne('SettingsItemTagXlrRcaVolumeSafe'), await souligne('SettingsItemTagXLROutputDacFilter')]);
  await qd.close();
  await q0.close(); await b0.close();
  await fetch('http://127.0.0.1:9529/__reset');
  const b2 = await chromium.launch();
  for (const w of [1000, 390, 320]) {
    const q = await b2.newPage({ viewport: { width: w, height: 900 } });
    await q.goto(BASE + '?cas=charge&mode=tpl&largeur=' + (w === 1000 ? 'ordi' : (w === 390 ? 'tel' : 'tel320')));
    await q.click('.evs-reg-modifier'); await q.click('[data-evs-onglet="dsp"]');
    const hors = await q.evaluate(w => { const o = []; document.querySelectorAll('.evs-reg *').forEach(x => { const r = x.getBoundingClientRect(); if (r.width && x.offsetParent !== null && (r.right > w + .5 || r.left < -.5)) o.push(x.className + ':' + Math.round(r.right)); }); return o.slice(0, 4); }, w);
    verifier('Aucun débordement ' + w + ' px (en-tête avec Relire et Modifier)', [], hors);
    await q.screenshot({ path: '/tmp/rg/retours-' + w + '.png', fullPage: true });
    await q.close();
  }
  await b2.close();
  console.log(echecs ? echecs + ' échec(s)' : 'Tout est bon');
  process.exit(echecs ? 1 : 0);
})();
