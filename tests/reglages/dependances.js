// Contrôle : un réglage qui dépend d'un interrupteur (caisson, protection du volume) est grisé tant que l'interrupteur est sur Non, et se dégrise quand il passe sur Oui.
// Prérequis : simulateur 9529, puis php -S 127.0.0.1:8080 tests/reglages/serveur.php ; usage : node tests/reglages/dependances.js
const { chromium } = require('playwright');
let echecs = 0;
function verifier(libelle, attendu, obtenu) { const ok = JSON.stringify(attendu) === JSON.stringify(obtenu); if (!ok) echecs++; console.log((ok ? 'OK    ' : 'ECHEC ') + libelle + (ok ? '' : ' : attendu ' + JSON.stringify(attendu) + ', obtenu ' + JSON.stringify(obtenu))); }
(async () => {
  await fetch('http://127.0.0.1:9529/__reset');
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1000, height: 900 } });
  const err = []; p.on('pageerror', e => err.push(e.message));
  await p.goto('http://127.0.0.1:8080/?cas=std&mode=tpl&niveau=2');
  await p.click('.evs-reg-modifier');
  const inactif = t => p.locator('[data-evs-tag="' + t + '"]').evaluate(e => e.classList.contains('evs-reg-inactif'));
  const cmd = t => p.locator('[data-evs-tag="' + t + '"] .evs-reg-inter').click();
  // Caisson : coupé au départ, ses réglages sont grisés
  await p.click('[data-evs-onglet="caisson"]');
  verifier('Caisson coupé : mode, niveau et phase grisés', [true, true, true], [await inactif('SettingsItemTagSubOutputMode'), await inactif('SettingsItemTagSubOutputVolumeOffset'), await inactif('SettingsItemTagSubOutputInvert')]);
  verifier('Caisson coupé : l\'interrupteur lui-même n\'est pas grisé', false, await inactif('SettingsItemTagSubSwitchEnable'));
  await cmd('SettingsItemTagSubSwitchEnable');
  await p.waitForSelector('[data-evs-tag="SettingsItemTagSubSwitchEnable"][data-evs-etat="ok"]');
  verifier('Caisson allumé : réglages dégrisés', [false, false, false], [await inactif('SettingsItemTagSubOutputMode'), await inactif('SettingsItemTagSubOutputVolumeOffset'), await inactif('SettingsItemTagSubOutputInvert')]);
  // Protection du volume (mode toutes modifications)
  await p.click('[data-evs-onglet="numeriques"]');
  const T = 'SettingsItemTagSPDIFVolumeSafe';
  verifier('Protection coupée : seuil grisé', true, await inactif(T));
  await cmd(T + 'Enable');
  await p.waitForSelector('[data-evs-tag="' + T + 'Enable"][data-evs-etat="ok"]');
  verifier('Protection active : seuil réglable', false, await inactif(T));
  verifier('aucune erreur JavaScript', [], err);
  await b.close();
  console.log(echecs ? echecs + ' échec(s)' : 'Tout est bon');
  process.exit(echecs ? 1 : 0);
})();
