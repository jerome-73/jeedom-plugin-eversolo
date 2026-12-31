// Test : bouton « liste » (ajout à une playlist) de la tuile : actif pour Qobuz et la bibliothèque, grisé avec la raison pour Amazon Music et SoundCloud, absent sinon.
// Usage : (serveur) php -S 127.0.0.1:8081 -t tests/tuile tests/tuile/serveur.php ; NODE_PATH=$(npm root -g) node tests/tuile/bouton-liste.js [dossier des captures]
const { chromium } = require('playwright')
;(async () => {
  let ok = 0, ko = 0
  const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log(`ÉCHEC : ${nom}\n  voulu  : ${JSON.stringify(voulu)}\n  obtenu : ${JSON.stringify(obtenu)}`) } }
  const nav = await chromium.launch(), AJOUT = "Ajouter à une playlist de l'appareil", REFUS = s => s + " : pas d'ajout à une playlist de l'appareil, comme dans l'application Eversolo. Le cœur garde ce titre dans vos favoris."
  const bouton = '[data-evs-action="playlist"]'
  /** Présent, grisé, texte de l'infobulle */
  const lire = p => p.$eval(bouton, b => b.offsetWidth > 0 ? [b.getAttribute('aria-disabled') === 'true', Math.round(getComputedStyle(b).opacity * 10) / 10, b.title, b.getAttribute('aria-label') === b.title] : null)
  const ACTIF = [false, 1, AJOUT, true], GRISE = s => [true, .4, REFUS(s), true]
  /** Valeurs reçues du démon, l'une après l'autre */
  const joue = (p, valeurs) => p.evaluate(v => { for (const n in v) window.eversoloTuiles.parCmd[window.evsDonneesTest.commandes[n].id].forEach(f => f(String(v[n]))) }, valeurs)
  await Promise.all([['saphir', 680], ['studio', 680], ['nuit', 390], ['atelier', 720]].map(async ([t, l]) => {
    const p = await nav.newPage({ viewport: { width: l + 20, height: 900 }, deviceScaleFactor: 2 }), erreurs = []; p.setDefaultTimeout(5000); p.on('pageerror', e => erreurs.push(e.message))
    await p.goto('http://127.0.0.1:8081/serveur.php?w=' + l + '&t=' + t + '&origine=Qobuz&playlist=2&favori=1')
    await p.evaluate(() => { window.avis = []; window.ouvertes = []; window.jQuery = window.jQuery || { fn: {} }; jQuery.fn.showAlert = o => window.avis.push(o); window.eversoloOuvrirListe = (id, type) => window.ouvertes.push(type) })
    verifier(t + ' : Qobuz, actif', ACTIF, await lire(p))
    // Passage à Amazon Music, dans l'ordre d'envoi des commandes ou à l'envers
    await joue(p, { origine: 'Amazon Music', playlist_ajout: 0, favori_local: 1 }); verifier(t + ' : Amazon Music, grisé avec la raison', GRISE('Amazon Music'), await lire(p))
    verifier(t + ' : le cœur reste actif', 'Ajouter ce titre aux favoris', await p.getAttribute('[data-evs-action="favori"]', 'title'))
    if (process.argv[2]) await p.screenshot({ path: `${process.argv[2]}/liste-${t}.png` })
    await p.click(bouton, { force: true }); verifier(t + ' : un clic dit la raison en orange, sans fenêtre', [[{ message: REFUS('Amazon Music'), level: 'warning' }], []], await p.evaluate(() => [avis, ouvertes]))
    await joue(p, { favori_local: 2, playlist_ajout: 2, origine: 'Qobuz' }); verifier(t + ' : retour à Qobuz', ACTIF, await lire(p))
    await p.click(bouton); verifier(t + ' : la fenêtre s\'ouvre', [1, ['playlistAjout']], await p.evaluate(() => [avis.length, ouvertes]))
    await joue(p, { favori_local: 1, playlist_ajout: 0, origine: 'SoundCloud' }); verifier(t + ' : SoundCloud', GRISE('SoundCloud'), await lire(p))
    // Infobulle de Jeedom déjà créée : elle reçoit le nouveau texte
    await p.evaluate(b => { const e = document.querySelector(b); e._tippy = { setProps: o => { window.bulle = o.content }, destroy () {} } }, bouton)
    await joue(p, { origine: 'Amazon Music' }); verifier(t + ' : infobulle de Jeedom à jour', REFUS('Amazon Music'), await p.evaluate(() => window.bulle)); await p.evaluate(b => { delete document.querySelector(b)._tippy }, bouton)
    await joue(p, { lecture_radio: 1 }); verifier(t + ' : radio, absent', null, await lire(p)); await joue(p, { lecture_radio: 0 })
    await joue(p, { recepteur: 'AirPlay' }); verifier(t + ' : AirPlay, absent', null, await lire(p)); await joue(p, { recepteur: '' })
    await joue(p, { favori_local: 0 }); verifier(t + ' : rien à ajouter (application), absent', null, await lire(p))
    await joue(p, { origine: 'Bibliothèque', playlist_ajout: 1, favori_local: 1 }); verifier(t + ' : bibliothèque', ACTIF, await lire(p))
    verifier(t + ' : aucune erreur', [], erreurs)
  }))
  const p = await nav.newPage({ viewport: { width: 700, height: 900 } }); await p.goto('http://127.0.0.1:8081/serveur.php?w=680&t=studio&origine=Amazon%20Music&favori=1&pllecture=1'); verifier('« Lecture seule » : absent', null, await lire(p))
  await p.goto('http://127.0.0.1:8081/serveur.php?w=680&t=studio&origine=Amazon%20Music&favori=1'); verifier('Dès l\'ouverture de la page', GRISE('Amazon Music'), await lire(p))
  await nav.close(); console.log(ok + ' réussis, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})()
