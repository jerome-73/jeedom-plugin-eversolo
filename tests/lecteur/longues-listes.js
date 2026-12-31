// Longues listes (« Titres affichés par liste ») : fenêtres « À suivre » et « Playlists », bouton « 20 suivants », pas de bouton quand tout est montré.
// Prérequis : simulateur 9529, banc 8082 (biblio.php) ; usage : node tests/lecteur/longues-listes.js [dossier des captures]
const { chromium } = require('playwright'), dossier = process.argv[2]
// Titres retirés pendant un passage précédent (mémoire du banc)
require('fs').rmSync(require('path').join(require('os').tmpdir(), 'evs-banc-longue-plstudio.json'), { force: true })
let echecs = 0, reussis = 0
/** Compare deux valeurs et compte les échecs */
function verifier(nom, attendu, obtenu) { const ok = JSON.stringify(attendu) === JSON.stringify(obtenu); if (ok) reussis++; else { echecs++; console.log('ECHEC ' + nom + ' : attendu ' + JSON.stringify(attendu) + ', obtenu ' + JSON.stringify(obtenu)) } }
;(async () => {
  const b = await chromium.launch(), erreurs = []
  /** Page de la fenêtre $type ; o : cookies (longue, file, taille, listes, affichage, modif) et largeur ; note les commandes envoyées */
  const ouvrir = async (type, o, nom) => {
    const c = await b.newContext({ viewport: { width: o.largeur || 900, height: 900 }, deviceScaleFactor: 2, isMobile: !!o.largeur })
    await c.addCookies(Object.entries(Object.assign({ essai: nom, longue: 1 }, o)).filter(x => x[0] !== 'largeur').map(x => ({ name: x[0], value: String(x[1]), url: 'http://127.0.0.1:8082' })))
    const p = await c.newPage(); p.setDefaultTimeout(5000); p.on('pageerror', e => erreurs.push(nom + ' ' + e.message))
    await p.addInitScript(() => { window.envois = []; window.jeedom = { cmd: { execute: (x) => { window.envois.push([x.id, x.value]); if (x.complete) x.complete() } } } })
    await p.goto('http://127.0.0.1:8082/?type=' + type + '&affichage=' + (o.affichage || 'studio') + (o.modif ? '&modif=1' : '')); return p
  }
  /** Titres montrés : nombre, premier, dernier, texte du bouton (null : pas de bouton), débordement à droite */
  const vue = (p, lignes) => p.evaluate((lignes) => {
    const l = [...document.querySelectorAll(lignes)].filter(x => x.offsetParent), t = x => x ? (x.querySelector('b') || x.children[1]).textContent : '', s = [...document.querySelectorAll('.evs-suite')].filter(x => x.offsetParent)[0]
    return [l.length, t(l[0]), t(l[l.length - 1]), s ? s.textContent : null, l.concat(s || []).some(x => x.getBoundingClientRect().right > innerWidth + 0.5)]
  }, lignes)
  const suite = async (p) => { await p.locator('.evs-suite:visible').click(); await p.waitForFunction(() => ![...document.querySelectorAll('.evs-suite')].some(x => x.disabled)) }
  const photo = async (p, nom) => { if (dossier) await p.screenshot({ path: dossier + '/' + nom + '.png' }) }

  // À suivre, sur ordinateur et téléphone, avec template et en « Standard Jeedom »
  for (const [nom, o, lignes] of [['studio', { affichage: 'studio' }, '.evs-liste-ligne'], ['nuitmobile', { affichage: 'nuit', largeur: 375 }, '.evs-liste-ligne'], ['standard', { affichage: 'standard' }, 'tbody tr']]) {
    const p = await ouvrir('file', o, nom)
    verifier(nom + ' : 20 titres à l\'ouverture', [20, 'Titre 2', 'Titre 21', '20 suivants', false], await vue(p, lignes))
    await p.locator('.evs-suite').scrollIntoViewIfNeeded(); await photo(p, 'suivre-' + nom)
    await suite(p); verifier(nom + ' : 20 de plus', [40, 'Titre 2', 'Titre 41', '20 suivants', false], await vue(p, lignes))
    if (nom === 'standard') verifier('standard : numéros à la suite', ['21', '40'], await p.$$eval('tbody tr', t => [t[20], t[39]].map(x => x.children[0].textContent)))
    else { await p.locator('.evs-liste-ligne').nth(39).click(); verifier(nom + ' : un titre ajouté se lance par son rang dans la file', [['43', { slider: '41' }]], await p.evaluate(() => window.envois)) }
    await p.context().close()
  }
  let p = await ouvrir('file', { longue: 222, taille: 30 }, 'fin')
  verifier('fin de file : 13 titres restants après les 30 premiers', [30, 'Titre 223', 'Titre 252', '13 suivants', false], await vue(p, '.evs-liste-ligne'))
  await suite(p); verifier('fin de file : tout est montré, plus de bouton', [43, 'Titre 223', 'Titre 265', null, false], await vue(p, '.evs-liste-ligne')); await p.context().close()
  p = await ouvrir('file', { file: 22 }, 'un'); verifier('un seul titre restant : singulier', '1 suivant', (await vue(p, '.evs-liste-ligne'))[3]); await p.context().close()
  p = await ouvrir('file', { file: 21 }, 'juste'); verifier('juste 20 titres à suivre : pas de bouton', [20, 'Titre 2', 'Titre 21', null, false], await vue(p, '.evs-liste-ligne')); await p.context().close()
  p = await ouvrir('file', {}, 'panne'); await p.context().addCookies([{ name: 'refus', value: '1', url: 'http://127.0.0.1:8082' }]); await suite(p)
  verifier('lecteur muet : le bouton propose de réessayer', [20, 'Lecture impossible. Réessayer'], (await vue(p, '.evs-liste-ligne')).filter((x, n) => n === 0 || n === 3))
  await p.context().clearCookies({ name: 'refus' }); await suite(p); verifier('puis la suite arrive', [40, 'Titre 2', 'Titre 41', '20 suivants', false], await vue(p, '.evs-liste-ligne')); await p.context().close()

  // Playlists : liste, puis titres d'une playlist
  for (const [nom, o] of [['plstudio', { modif: 1 }], ['plmobile', { modif: 1, largeur: 375, affichage: 'nuit' }], ['plstandard', { modif: 1, affichage: 'standard' }]]) {
    p = await ouvrir('playlists', o, nom)
    verifier(nom + ' : 20 playlists', [20, 'Playlist 01', 'Playlist 20', '17 suivantes', false], await vue(p, '.evs-pl-rang')); await p.locator('.evs-suite').scrollIntoViewIfNeeded(); await photo(p, nom)
    await suite(p); verifier(nom + ' : toutes, plus de bouton', [37, 'Playlist 01', 'Playlist 37', null, false], await vue(p, '.evs-pl-rang'))
    await p.locator('[data-evs-pl-voir]').first().click(); await p.waitForSelector('.evs-pl-titre')
    verifier(nom + ' : 20 titres d\'une playlist', [20, 'Morceau 1', 'Morceau 20', '20 suivants', false], await vue(p, '.evs-pl-titre'))
    await suite(p); verifier(nom + ' : 20 titres de plus', [40, 'Morceau 1', 'Morceau 40', '20 suivants', false], await vue(p, '.evs-pl-titre')); await photo(p, nom + '-titres')
    if (nom === 'plstudio') {
      await p.locator('[data-evs-pl-retirer]').first().click(); await p.click('.evs-dlg-ok'); await p.waitForFunction(() => document.querySelector('.evs-pl-titre b').textContent === 'Morceau 2')
      verifier('retrait d\'un titre : autant de titres montrés qu\'avant', [40, 'Morceau 2', 'Morceau 41', '20 suivants', false], await vue(p, '.evs-pl-titre'))
    }
    await p.click('.evs-pl-retour'); verifier(nom + ' : retour, la liste reste dépliée', [37, 'Playlist 01', 'Playlist 37', null, false], await vue(p, '.evs-pl-rang')); await p.context().close()
  }
  p = await ouvrir('playlists', { listes: 10, taille: 10 }, 'plpeu'); verifier('10 playlists pour un réglage à 10 : pas de bouton', [10, null], (await vue(p, '.evs-pl-rang')).filter((x, n) => n === 0 || n === 3)); await p.context().close()
  verifier('aucune erreur de page', [], erreurs)
  await b.close(); console.log(reussis + ' réussis, ' + echecs + ' échec(s)'); process.exit(echecs ? 1 : 0)
})()
