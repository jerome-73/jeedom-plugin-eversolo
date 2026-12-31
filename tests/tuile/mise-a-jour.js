// Test : dashboard laissé ouvert pendant une mise à jour du plugin : la tuile redessinée par Jeedom prend les nouveaux styles, scripts et icônes, sans recharger la page.
// Usage : (serveur) php -S 127.0.0.1:8081 -t tests/tuile tests/tuile/serveur.php ; NODE_PATH=$(npm root -g) JQUERY=<dossier>/node_modules/jquery/dist/jquery.min.js node tests/tuile/mise-a-jour.js
const { chromium } = require('playwright')
let ok = 0, ko = 0
/** Compare deux valeurs et compte le résultat */
const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log('ÉCHEC : ' + nom + '\n  voulu  : ' + JSON.stringify(voulu) + '\n  obtenu : ' + JSON.stringify(obtenu)) } }
const URL_TUILE = 'http://127.0.0.1:8081/serveur.php?listes=1&t=saphir&v=sombre&w=900'
;(async () => {
  const nav = await chromium.launch(), p = await nav.newPage({ viewport: { width: 1000, height: 700 } }), erreurs = [], demandes = []
  p.setDefaultTimeout(5000); p.on('pageerror', (e) => erreurs.push(e.message))
  // Chaque version du style se reconnaît à une variable ; les demandes de fichiers sont notées
  await p.route(/action=commun|eversolo-icones\.svg/, async (r) => {
    const u = new URL(r.request().url()), v = u.searchParams.get('v') || 'essai'
    demandes.push((u.searchParams.get('partie') || 'icones') + ' ' + v)
    if (!u.searchParams.get('action')) return r.continue()
    const rep = await r.fetch(); await r.fulfill({ response: rep, body: (await rep.text()).replace('.evs-svg {', '.evs-carte { --version-lue: ' + v + '; }\\n.evs-svg {') })
  })
  await p.goto(URL_TUILE); await p.addScriptTag({ path: process.env.JQUERY })
  const etat = () => p.evaluate(() => ({ version: window.eversoloCommun.version, style: getComputedStyle(document.querySelector('.evs-carte')).getPropertyValue('--version-lue').trim(), cartes: document.querySelectorAll('.evs-carte').length, icone: document.querySelector('.evs-carte use').getAttribute('href').replace(/#.*/, '').replace(/^.*svg/, '') }))
  await p.waitForTimeout(900) // le style des fenêtres est demandé d'avance, 500 ms après la tuile
  verifier('Avant la mise à jour', { version: 'essai', style: 'essai', cartes: 1, icone: '' }, await etat())
  // Tuile renvoyée par le serveur ; @param string v version des fichiers ; la remplace comme le fait Jeedom
  const redessiner = (v) => p.evaluate(async ([u, v]) => {
    let t = await (await fetch(u)).text(); t = t.slice(t.indexOf('<div class="eqLogic'), t.lastIndexOf('</body>'))
    if (v) t = t.replace('"tuile", "essai"', '"tuile", "' + v + '"').replace('eversolo-icones.svg', 'eversolo-icones.svg&v=' + v)
    window.jQuery('.eqLogic').replaceWith(t); await new Promise((f) => setTimeout(f, 900))
  }, [URL_TUILE, v])
  demandes.length = 0; await redessiner('')
  verifier('Tuile redessinée sans mise à jour : aucun fichier commun redemandé', [], demandes.filter((d) => !/^icones/.test(d)))
  demandes.length = 0; await redessiner('suivante')
  verifier('Tuile redessinée après la mise à jour', { version: 'suivante', style: 'suivante', cartes: 1, icone: '&v=suivante' }, await etat())
  verifier('Une demande par fichier, avec la nouvelle version', ['fenetres suivante', 'icones suivante', 'tuile suivante'], demandes.slice().sort())
  verifier('Aucune erreur', [], erreurs)
  await nav.close(); console.log(ok + ' réussis, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})()
