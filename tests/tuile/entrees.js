// Test : une entrée externe (Bluetooth, optique, coaxiale…) montre l'image de sa prise sur la tuile, comme un récepteur, et la tuile suit un changement
// d'entrée sans recharger la page. Usage : (serveur) php -S 127.0.0.1:8081 -t tests/tuile tests/tuile/serveur.php ; node tests/tuile/entrees.js [dossier des captures]
const { chromium } = require('playwright')
;(async () => {
  let ok = 0, ko = 0
  const verifier = (nom, voulu, obtenu) => { if (JSON.stringify(voulu) === JSON.stringify(obtenu)) ok++; else { ko++; console.log(`ÉCHEC : ${nom}\n  voulu  : ${JSON.stringify(voulu)}\n  obtenu : ${JSON.stringify(obtenu)}`) } }
  const nav = await chromium.launch()
  const image = '&pochette=1', page = async (params, l = 680) => { const p = await nav.newPage({ viewport: { width: l + 20, height: 900 }, deviceScaleFactor: 2 }); p.erreurs = []; p.on('pageerror', e => p.erreurs.push(e.message)); await p.goto(`http://127.0.0.1:8081/serveur.php?w=${l}&marge=8&listes=1${image}&${params}`); await p.waitForTimeout(250); return p }
  const maj = (p, nom, valeur) => p.evaluate(([n, v]) => { const c = window.evsDonneesTest.commandes[n]; window.eversoloTuiles.parCmd[c.id].forEach(f => f(String(v))) }, [nom, valeur])
  const lire = p => p.evaluate(() => {
    const q = s => document.querySelector(s), d = q('[data-evs="pochette_recepteur"]')
    return { image: d.hidden ? '' : d.querySelector('text').textContent, icone: d.hidden ? '' : d.querySelector('use').getAttribute('href').split('#')[1], titre: q('[data-evs="titre"]').textContent, ligne: q('[data-evs="artiste_album"]').textContent,
      lecture: !q('[data-evs-action="lecture"]').disabled, badge: !q('[data-evs="badge_recepteur"]').hidden }
  })
  const branche = { ligne: "Son de l'appareil branché", lecture: false, badge: false }
  // Chaque entrée externe, sur un changement en direct, puis retour au lecteur interne
  for (const [t, l] of [['saphir', 680], ['studio', 680], ['nuit', 390]]) {
    const p = await page('t=' + t, l)
    const interne = await lire(p)
    verifier(t + ' : lecteur interne', ['', 'Blue in Green', true], [interne.image, interne.titre, interne.lecture])
    for (const [nom, icone] of [['Entrée Optique 1', 'evs-prise-optique'], ['Entrée Coaxiale 1', 'evs-prise-coaxiale'], ['Entrée USB-B', 'evs-prise-usb-b'], ['Entrée ARC', 'evs-prise-hdmi-arc'], ['RCA 1 In', 'evs-prise-rca'], ['Entrée XLR', 'evs-prise-xlr']]) {
      await maj(p, 'source', nom)
      verifier(t + ' : ' + nom, { image: nom, icone, titre: nom, ...branche }, await lire(p))
      if (process.argv[2]) await p.screenshot({ path: `${process.argv[2]}/entree-${t}-${icone}.png` })
    }
    await maj(p, 'source', 'Entrée Bluetooth')
    verifier(t + ' : Bluetooth en attente', { image: 'Entrée Bluetooth', icone: 'evs-bluetooth', titre: 'Entrée Bluetooth', ligne: "Lancer la musique sur le téléphone", lecture: false, badge: false }, await lire(p))
    if (process.argv[2]) await p.screenshot({ path: `${process.argv[2]}/entree-${t}-bluetooth.png` })
    // Un récepteur nommé par le lecteur passe devant ; il s'en va, l'entrée revient
    await maj(p, 'recepteur', 'AirPlay'); verifier(t + ' : AirPlay passe devant', 'AirPlay', (await lire(p)).image)
    await maj(p, 'recepteur', ''); verifier(t + ' : retour à l\'entrée', 'Entrée Bluetooth', (await lire(p)).image)
    await maj(p, 'source', 'Lecteur interne'); verifier(t + ' : retour au lecteur interne', interne, await lire(p))
    verifier(t + ' : aucune erreur', [], p.erreurs); await p.close()
  }
  // Bluetooth avec le titre du téléphone : titre et boutons de lecture gardés, image du Bluetooth
  const bt = await page('t=saphir&btitre=1&entree=' + encodeURIComponent('Entrée Bluetooth'))
  verifier('Bluetooth : titre du téléphone', { image: 'Entrée Bluetooth', icone: 'evs-bluetooth', titre: 'Blue in Green', ligne: 'Miles Davis · Kind of Blue', lecture: true, badge: false }, await lire(bt))
  if (process.argv[2]) await bt.screenshot({ path: process.argv[2] + '/entree-bluetooth-titre.png' })
  // Appareil connecté : icône devinée et nom à gauche de la pastille Bluetooth ; sans pochette, son nom sous le logo ; pochette trop petite : rien
  const COUV = 'data:image/svg+xml;utf8,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 400"><rect width="400" height="400" fill="#b5532f"/><circle cx="260" cy="150" r="84" fill="#f7e2b0"/></svg>')
  const appareil = async (nom, params = 't=saphir', l = 680, couverture = true) => {
    const p = await page(params + '&btitre=1&entree=' + encodeURIComponent('Entrée Bluetooth') + '&appareil=' + encodeURIComponent(nom), l)
    if (couverture) { await maj(p, 'pochette', COUV); await p.waitForTimeout(80) }
    return [p, await p.evaluate(() => {
      const q = s => document.querySelector(s), z = q('[data-evs="appareil_bluetooth"]'), c = z.firstElementChild, a = c.getBoundingClientRect(), cadre = z.getBoundingClientRect(), b = q('[data-evs="badge_recepteur"]').getBoundingClientRect(), t = q('.evs-pochette').getBoundingClientRect(), u = z.querySelector('.evs-ico-appareil use')
      const vu = !z.hidden && getComputedStyle(z).display !== 'none' && a.width > 0 && a.top < cadre.bottom - 1
      return { vu, nom: vu ? z.querySelector('b').textContent : '', icone: vu && !z.querySelector('.evs-ico-appareil').hidden && u ? u.getAttribute('href').split('#')[1] : '', place: !vu || (a.right <= b.left && b.left - a.right < 10 && a.left >= t.left + 7 && Math.abs(a.top - b.top) < 1 && Math.abs(a.bottom - b.bottom) < 1), dessous: q('[data-evs="pochette_recepteur"]').hidden ? '' : q('[data-evs="pochette_recepteur"] text').textContent, bulle: q('[data-evs="badge_recepteur"]').title }
    })]
  }
  for (const [nom, icone] of [['iPhone de Paul', 'evs-telephone'], ['iPad du salon', 'evs-tablette'], ['MacBook Pro', 'evs-ordinateur'], ['Salon', '']]) {
    const [p, vu] = await appareil(nom)
    verifier('Appareil : ' + nom, { vu: true, nom, icone, place: true, dessous: '', bulle: 'Entrée Bluetooth : ' + nom }, vu)
    if (process.argv[2]) await p.screenshot({ path: `${process.argv[2]}/appareil-${icone || 'sans'}.png` })
    if (nom === 'Salon') { await maj(p, 'appareil_bluetooth', 'Pixel 12'); verifier('Appareil : changement en direct', ['Pixel 12', false], await p.evaluate(() => { const z = document.querySelector('[data-evs="appareil_bluetooth"]'); return [z.querySelector('b').textContent, z.querySelector('.evs-ico-appareil').hidden] })); await maj(p, 'source', 'Lecteur interne'); verifier('Appareil : caché hors du Bluetooth', true, await p.evaluate(() => document.querySelector('[data-evs="appareil_bluetooth"]').hidden)) }
    verifier('Appareil : aucune erreur', [], p.erreurs); await p.close()
  }
  const [pLong, long] = await appareil('Téléphone au nom vraiment interminable de la maison'); verifier('Appareil : nom long coupé dans la pochette', [true, true], [long.vu, long.place]); await pLong.close()
  const [pPetit, petit] = await appareil('iPhone de Paul', 't=saphir&mobile=1', 359); verifier('Appareil : pochette trop petite, pastille seule', [false, 'Entrée Bluetooth : iPhone de Paul'], [petit.vu, petit.bulle]); await pPetit.close()
  const [pSans, sans] = await appareil('iPhone de Paul', 't=saphir', 680, false); verifier('Appareil : sans pochette, nom sous le logo', [false, 'iPhone de Paul'], [sans.vu, sans.dessous])
  if (process.argv[2]) await pSans.screenshot({ path: process.argv[2] + '/appareil-sans-pochette.png' })
  await maj(pSans, 'appareil_bluetooth', ''); verifier('Appareil : nom perdu', 'Entrée Bluetooth', await pSans.evaluate(() => document.querySelector('[data-evs="pochette_recepteur"] text').textContent)); await pSans.close()
  // Bouton « Paroles » pour un titre du téléphone (option LRCLIB : paroles_dispo vaut 1), jamais en attente, sans artiste, ni pour une autre source externe
  const paroles = async (nom, voulu, params) => { const p = await page('t=saphir&' + params); verifier('Paroles : ' + nom, voulu, await p.evaluate(() => { const b = document.querySelector('.evs-paroles').getBoundingClientRect(); return b.width > 0 })); return p }
  const entree = 'entree=' + encodeURIComponent('Entrée Bluetooth')
  // Info-bulle de la barre de temps : déplacement proposé seulement s'il est possible, et bulle de Jeedom tenue à jour
  const barre = async (nom, voulu, params) => { const p = await page('t=saphir&' + params); verifier('Barre : ' + nom, voulu, await p.evaluate(() => { const b = document.querySelector('.evs-barre'); return [b.title, b.classList.contains('evs-avance')] })); return p }
  const ALLER = 'Cliquer ou glisser pour se déplacer dans le morceau', TEL = 'En Bluetooth, le déplacement dans le morceau se fait sur le téléphone'
  await barre('Bluetooth', [TEL, false], 'btitre=1&btduree=215&' + entree)
  await barre('AirPlay', ["Le déplacement dans le morceau se fait sur l'appareil qui envoie la musique", false], 'rec=titre')
  await barre('application', [ALLER, true], 'rec=titre&nomrec=Spotify&avance=1')
  const pBarre = await barre('lecteur interne', [ALLER, true], 'avance=1')
  await pBarre.evaluate(() => { const b = document.querySelector('.evs-barre'); b.removeAttribute('title'); b._tippy = { setProps: o => { b.copie = o.content }, destroy () {} } })
  await maj(pBarre, 'avance_possible', 0); await pBarre.waitForTimeout(1200)
  verifier('Barre : morceau sans déplacement', 'Avancement du morceau, sans déplacement possible', await pBarre.evaluate(() => document.querySelector('.evs-barre').copie))
  await maj(pBarre, 'source', 'Entrée Bluetooth'); await maj(pBarre, 'origine', 'Bluetooth'); await pBarre.waitForTimeout(1200)
  verifier('Barre : la bulle de Jeedom suit le passage en Bluetooth', TEL, await pBarre.evaluate(() => document.querySelector('.evs-barre').copie))
  const pBt = await paroles('Bluetooth avec un titre', true, 'btitre=1&par=1&' + entree)
  if (process.argv[2]) await pBt.screenshot({ path: process.argv[2] + '/entree-bluetooth-paroles.png' })
  await maj(pBt, 'artiste', ''); await maj(pBt, 'titre', 'Autre'); await pBt.waitForTimeout(80)
  verifier('Paroles : artiste inconnu', true, await pBt.evaluate(() => document.querySelector('.evs-paroles').hidden))
  await paroles('Bluetooth, option LRCLIB sur Non', false, 'btitre=1&par=0&' + entree)
  await paroles('Bluetooth en attente', false, 'par=1&' + entree)
  await paroles('entrée optique', false, 'par=1&entree=' + encodeURIComponent('Entrée Optique 1'))
  await paroles('AirPlay', false, 'par=1&rec=titre')
  // Barre de temps cachée sans durée, visible sans déplacement possible quand Jeedom a trouvé la durée
  const temps = () => bt.evaluate(() => { const z = document.querySelector('[data-evs="progression"]'); return [getComputedStyle(z).visibility, document.querySelector('[data-evs="duree"]').textContent, z.querySelector('.evs-barre').classList.contains('evs-avance')] })
  verifier('Bluetooth : pas de barre de temps sans durée', 'hidden', (await temps())[0])
  await maj(bt, 'duree', 215); await bt.waitForTimeout(80); verifier('Bluetooth : barre de temps', ['visible', '3:35', false], await temps())
  // Pochette trouvée par Jeedom : image du titre et petit logo Bluetooth ; image illisible : retour à l'image de l'entrée
  const vue = () => bt.evaluate(() => { const v = n => { const e = document.querySelector('[data-evs="' + n + '"]'); return !!e && !e.hidden }; return [v('pochette'), v('badge_recepteur'), v('pochette_recepteur')] })
  await maj(bt, 'pochette', 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'); await bt.waitForTimeout(150)
  verifier('Bluetooth : pochette du titre et petit logo', [true, true, false], await vue())
  await maj(bt, 'pochette', 'data:image/png;base64,AAAA'); await bt.waitForTimeout(150)
  verifier('Bluetooth : image illisible, image de l\'entrée', [false, false, true], await vue())
  await maj(bt, 'pochette', ''); verifier('Bluetooth : titre suivant sans pochette', [false, false, true], await vue())
  await bt.close()
  // Entrée inconnue de la tuile (ajoutée ou renommée depuis) : la tuile reste sur le lecteur ; lecteur éteint : pas d'image d'entrée
  const x = await page('t=saphir&entree=Platine'); verifier('Entrée inconnue', '', (await lire(x)).image); await x.close()
  const e = await page('t=saphir&eteint=1&entree=' + encodeURIComponent('Entrée XLR')); verifier('Lecteur éteint', '', (await lire(e)).image); await e.close()
  // Application du lecteur (« Apps ») : lecture, précédent et suivant utilisables en lecture, en pause et avant le premier titre ; AirPlay : toujours grisés
  const boutons = p => p.evaluate(() => ['precedent', 'lecture', 'suivant'].map(a => { const b = document.querySelector('[data-evs-action="' + a + '"]'); return [b.disabled, b.title] }))
  const clics = p => p.evaluate(() => { const l = window.evsEnvois = []; const c = window.evsDonneesTest.commandes; jeedom.cmd.execute = o => l.push(Object.keys(c).find(n => String(c[n].id) === String(o.id))); ['precedent', 'lecture', 'suivant'].forEach(a => document.querySelector('[data-evs-action="' + a + '"]').click()); return l })
  for (const rec of ['titre', 'lecture', 'attente']) {
    const a = await page('t=saphir&nomrec=Spotify&rec=' + rec)
    verifier('Application, ' + rec + ' : boutons actifs', [[false, 'Précédent'], [false, rec === 'attente' ? 'Lecture' : 'Pause'], [false, 'Suivant']], await boutons(a))
    if (rec === 'titre') {
      await maj(a, 'statut', 'Pause'); verifier('Application en pause : bouton Lecture', [false, 'Lecture'], (await boutons(a))[1])
      await maj(a, 'statut', 'Lecture')
      if (process.argv[2]) await a.screenshot({ path: process.argv[2] + '/appli-boutons.png' })
      verifier('Application : chaque bouton envoie sa commande', ['precedent', 'pause', 'suivant'], await clics(a))
    }
    verifier('Application, ' + rec + ' : aucune erreur', [], a.erreurs); await a.close()
  }
  // « À suivre » et barre de temps : utilisables pendant une application qui annonce sa file, jamais pour AirPlay, ni avant le premier titre
  const suite = p => p.evaluate(() => [!document.querySelector('[data-evs-liste="file"]').hidden, !!document.querySelector('.evs-barre.evs-avance'), !document.querySelector('[data-evs-liste="albums"]').hidden])
  for (const [nom, params, voulu] of [['Application', 'nomrec=Spotify&rec=titre&fileattente=1', [true, true, false]], ['Application sans file', 'nomrec=Spotify&rec=titre', [false, true, false]],
    ['Application en attente', 'nomrec=Spotify&rec=attente&fileattente=1', [false, false, false]], ['AirPlay', 'nomrec=AirPlay&rec=titre&fileattente=1', [false, false, false]]]) {
    const f = await page('t=saphir&avance=1&' + params); verifier(nom + ' : « À suivre », barre de temps, « Albums »', voulu, await suite(f)); await f.close()
  }
  // Cœur et « + » : musique du lecteur seulement, même si les commandes les disaient possibles
  for (const [nom, q, attendu] of [['Qobuz', 'streaming=Qobuz', [true, true]], ['Application', 'nomrec=Apple%20Music&rec=titre', [false, false]], ['AirPlay', 'nomrec=AirPlay&rec=titre', [false, false]],
    ['Spotify Connect', 'nomrec=Spotify%20Connect&rec=titre', [false, false]], ['Bluetooth', 'entree=Entr%C3%A9e%20Bluetooth&btitre=1', [false, false]], ['Radio', 'radio=rp', [false, false]]]) {
    const f = await page('t=saphir&favori=1&playlist=1&' + q); verifier(nom + ' : cœur et « + » ' + (attendu[0] ? 'montrés' : 'absents'), attendu, await f.evaluate(() => ['favori', 'playlist'].map((a) => !document.querySelector('[data-evs-action="' + a + '"]').hidden))); await f.close()
  }
  const air = await page('t=saphir&nomrec=AirPlay&rec=titre'); verifier('AirPlay : boutons grisés', Array(3).fill([true, 'La lecture se commande depuis le téléphone']), await boutons(air)); await air.close()
  await nav.close(); console.log(ok + ' réussis, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})().catch(e => { console.log('ARRÊT : ' + e.message.split('\n')[0]); process.exit(1) })
