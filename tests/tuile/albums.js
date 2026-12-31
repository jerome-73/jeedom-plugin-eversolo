// Test : bouton « Albums » (bibliothèque et streaming) et heure du réveil sur la tuile.
// Usage : (serveur) php -S 127.0.0.1:8081 -t tests/tuile tests/tuile/serveur.php ; NODE_PATH=$(npm root -g) node tests/tuile/albums.js [dossier des captures]
const { chromium } = require('playwright')
const dossier = process.argv[2]
;(async () => {
  const nav = await chromium.launch(); let echecs = 0
  const verifier = (nom, voulu, obtenu) => { if (voulu !== obtenu) { echecs++; console.log('ÉCHEC : ' + nom + ' (voulu ' + voulu + ', obtenu ' + obtenu + ')') } }
  const cas = [['bibliothèque', '', true], ['Qobuz', '&streaming=Qobuz', true], ['Qobuz sans artiste', '&streaming=Qobuz&sansartiste=1', false], ['streaming sans service proposé', '&streaming=Qobuz&sansalbums=1', false], ['bibliothèque sans service proposé', '&sansalbums=1', true], ['radio', '&radio=rp', false], ['podcast', '&podcast=1', false], ['AirPlay', '&rec=titre', false]]
  await Promise.all(cas.map(async ([nom, plus, voulu], i) => {
    const p = await nav.newPage({ viewport: { width: 720, height: 620 } }); p.setDefaultTimeout(6000)
    await p.goto('http://127.0.0.1:8081/serveur.php?t=studio&w=680&listes=1&reveil=07:00' + plus, { waitUntil: 'load' }); await p.waitForTimeout(400)
    verifier('« Albums » : ' + nom, voulu, await p.$eval('[data-evs-liste="albums"]', x => x.offsetWidth > 0))
    verifier('heure du réveil : ' + nom, true, /07:00/.test(await p.$eval('[data-evs="etat_reveil"]', x => x.offsetWidth ? x.textContent : '')))
    if (dossier) await p.screenshot({ path: dossier + '/tuile-albums-' + i + '.png' })
  }))
  // Heure du réveil : simple information ; lecteur éteint : « Réglages avancés » reste actif seulement si le réveil est activé
  const p = await nav.newPage({ viewport: { width: 720, height: 620 } }); p.setDefaultTimeout(6000)
  const eteint = plus => p.goto('http://127.0.0.1:8081/serveur.php?t=studio&w=680&listes=1&reveil=07:00&eteint=1' + plus).then(() => p.waitForTimeout(400)).then(() => p.$eval('.evs-reglages-av', x => x.disabled))
  verifier('réglages, lecteur éteint, réveil désactivé', true, await eteint('&sansreveil=1')); verifier('réglages, lecteur éteint, réveil activé', false, await eteint(''))
  await p.evaluate(() => { window.ouvertes = 0; window.eversoloOuvrirListe = () => window.ouvertes++ }); await p.click('[data-evs="etat_reveil"]')
  verifier('heure du réveil non cliquable', '0 null auto', await p.$eval('[data-evs="etat_reveil"]', x => window.ouvertes + ' ' + x.getAttribute('role') + ' ' + getComputedStyle(x).cursor))
  // Info-bulle : date connue dès l'affichage, relue au survol et quand l'heure change ; bulle de Jeedom imitée : elle remet son texte à chaque
  // survol, gardé dans un attribut (copie) ou relu dans title ; sinon l'heure seule s'affiche
  const bulles = async (nom, plus, bulleJeedom, reponse, voulu, changer = 0) => {
    const p = await nav.newPage({ viewport: { width: 720, height: 620 } }); p.setDefaultTimeout(6000)
    await p.addInitScript(reponse => { window.lus = 0; window.jQuery = { post: (u, d, f) => { if (d.action !== 'reveilEtat') return; window.lus++; setTimeout(() => f(reponse), 80) } } }, reponse)
    await p.goto('http://127.0.0.1:8081/serveur.php?t=studio&w=680&listes=1&reveil=07:00' + plus); await p.waitForTimeout(400)
    const vus = await p.evaluate(async ([bulleJeedom, changer]) => {
      const x = document.querySelector('[data-evs="etat_reveil"]'), attendre = d => new Promise(r => setTimeout(r, d)), vus = [x.title]; let contenu = ''
      if (bulleJeedom) {
        // « props » : la copie n'est pas dans la page, la bulle la remet par ses propres réglages (onTrigger, onShow)
        const gardee = x.title, props = { onTrigger: i => i.setContent(gardee), onShow: i => i.setContent(gardee) }
        x._tippy = { setContent: t => { contenu = t } }
        if (bulleJeedom === 'props') { x.removeAttribute('title'); x._tippy.setProps = q => { Object.assign(props, q); if (q.content) contenu = q.content } }
        x.addEventListener('mouseenter', () => {
          if (bulleJeedom === 'props') { props.onTrigger(x._tippy); setTimeout(() => props.onShow(x._tippy), 100); return }
          if (bulleJeedom === 'copie' && x.hasAttribute('title')) { x.setAttribute('data-title', x.title); x.removeAttribute('title') }
          if (bulleJeedom === 'copie') x._tippy.setContent(x.getAttribute('data-title'))
          else if (x.title) { x._tippy.setContent(x.title); x.removeAttribute('title') }
        })
      }
      for (let i = 0; i < 2; i++) {
        x.dispatchEvent(new PointerEvent('pointerenter')); x.dispatchEvent(new MouseEvent('mouseenter')); await attendre(150)
        vus.push(bulleJeedom ? contenu : x.title)
      }
      // Heure changée dans la fenêtre des réglages : la bulle suit au survol suivant (Jeedom répond toujours la même date ici)
      if (changer) {
        window.jQuery.post = (u, d, f) => { window.lus++; setTimeout(() => f({ state: 'ok', result: { prochain: 'dimanche 27 décembre à 18:15', prochainA: Date.now() / 1000 + 300 } }), 80) }
        Object.keys(window.eversoloTuiles.parCmd).forEach(id => { if (id == window.evsDonneesTest.commandes[changer].id) window.eversoloTuiles.parCmd[id].forEach(f => f('18:15')) }); await attendre(150)
        x.dispatchEvent(new PointerEvent('pointerenter')); x.dispatchEvent(new MouseEvent('mouseenter')); await attendre(150)
        vus.push(bulleJeedom ? contenu : x.title)
      }
      return vus.concat(String(window.lus), x.getAttribute('aria-label') === vus[vus.length - 1] ? 'aria' : 'aria différent')
    }, [bulleJeedom, changer])
    verifier('info-bulle du réveil, ' + nom, voulu.join(' | '), vus.map(v => v.replace('Réveil progressif : ', '')).join(' | ')); await p.close()
  }
  const ok = { state: 'ok', result: { prochain: 'mardi 29 décembre à 07:00', prochainA: Date.now() / 1000 + 9e4 } }, refus = { state: 'error', result: 'Refus' }
  const lundi = 'lundi 28 décembre à 07:00', mardi = 'mardi 29 décembre à 07:00'
  await Promise.all([
    bulles('sans Jeedom', '&prochain=9000', '', ok, [lundi, mardi, mardi, '1', 'aria']),
    bulles('texte gardé par Jeedom', '&prochain=9000', 'copie', ok, [lundi, mardi, mardi, '1', 'aria']),
    bulles('texte gardé par la bulle', '&prochain=9000', 'props', ok, [lundi, mardi, mardi, '1', 'aria']),
    ...['copie', 'title', 'props', ''].map(j => bulles('heure changée, bulle ' + (j || 'du navigateur'), '&prochain=9000', j, ok, [lundi, mardi, mardi, 'dimanche 27 décembre à 18:15', '2', 'aria'], 'reveil_heure')),
    bulles('texte relu dans title', '&prochain=9000', 'title', ok, [lundi, mardi, mardi, '1', 'aria']),
    bulles('Jeedom muet : date de la tuile', '&prochain=9000', 'copie', refus, [lundi, lundi, lundi, '1', 'aria']),
    bulles('tuile ancienne, date relue aussitôt', '&prochain=-60', 'copie', ok, [mardi, mardi, mardi, '1', 'aria']),
    bulles('date inconnue et Jeedom muet : heure seule', '', 'copie', refus, ['07:00', '07:00', '07:00', '1', 'aria'])])
  await nav.close(); console.log(echecs ? echecs + ' échec(s)' : 'Aucun échec'); process.exit(echecs ? 1 : 0)
})()
