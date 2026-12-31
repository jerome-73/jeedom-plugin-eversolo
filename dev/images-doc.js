// Refait les images de la documentation avec les bancs d'essai : titres, artistes, stations et pochettes inventés.
// Prérequis : simulateur 9529 et bancs 8080 à 8082, 8092 à 8095 (8095 : éditeur ; voir l'en-tête de chaque banc de tests/).
// Usage : NODE_PATH=$(npm root -g) node dev/images-doc.js [dossier de sortie] [nom de l'image, facultatif]
const { chromium } = require('playwright')
const fs = require('fs'), path = require('path')
const racine = path.join(__dirname, '..'), sortie = process.argv[2] || path.join(racine, 'docs/fr_FR/images'), seule = process.argv[3] || ''
// Boutons de Bootstrap, que Jeedom fournit et que le banc de l'éditeur n'a pas
const BOUTONS = async (p) => p.addStyleTag({ content: '#evs-ed .btn{display:inline-block;padding:6px 14px;border-radius:4px;border:1px solid #c5cad3;background:#eef0f3;color:#1f2937;cursor:pointer}#evs-ed .btn-primary{background:#2563eb;border-color:#2563eb;color:#fff}#evs-ed .btn[disabled]{opacity:.45}#evs-ed .btn-file input{display:none}' })
const B = 'http://127.0.0.1:', STYLE = '&affichage=nuit&sombre=1&couleur=foret'

/** Partie exécutée dans la page : remplace les textes et pose des pochettes dessinées ; @param o { textes, pochettes : sélecteurs, stations } */
const inventer = (o) => {
  const TITRES = ['Lumière d’automne', 'Rivage nord', 'Les heures claires', 'Petite ourse', 'Sous la verrière', 'Vent d’est', 'Carnet de route', 'Marée basse', 'Premier train', 'La cour intérieure', 'Nuit blanche', 'Le grand détour']
  const ARTISTES = ['Collectif Lagune', 'Trio Belvédère', 'Anna Morel', 'Quartet Horizon', 'Paul Verneuil', 'Les Marées']
  const STATIONS = ['Radio Belvédère', 'Onde Claire', 'Studio Lagune', 'Jazz Horizon', 'Radio Verrière', 'Fréquence Nord', 'Classique Rivage', 'Le Phare FM', 'Info Continue', 'Radio des Marées', 'Soul Avenue', 'Radio Canal Bleu']
  const pochette = (i) => {
    const t = (i * 67 + 200) % 360, F = ['<circle cx="190" cy="120" r="62" fill="hsl(' + (t + 160) % 360 + ',75%,68%)"/><path d="M0 210Q80 150 160 205T300 190V300H0z" fill="hsl(' + t + ',55%,18%)"/>', '<path d="M40 300V120h50v180zM120 300V60h50v240zM200 300V160h50v140z" fill="hsl(' + (t + 40) % 360 + ',80%,70%)"/>', '<circle cx="150" cy="150" r="100" fill="none" stroke="hsl(' + (t + 60) % 360 + ',80%,75%)" stroke-width="16"/><circle cx="150" cy="150" r="46" fill="hsl(' + (t + 60) % 360 + ',80%,75%)"/>']
    return 'data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 300 300" width="300" height="300"><defs><linearGradient id="g" x2="1" y2="1"><stop stop-color="hsl(' + t + ',50%,48%)"/><stop offset="1" stop-color="hsl(' + (t + 50) % 360 + ',55%,24%)"/></linearGradient></defs><rect width="300" height="300" fill="url(#g)"/>' + F[i % 3] + '</svg>')
  }
  const remplacer = (t) => { for (const [a, b] of o.textes || []) t = t.split(a).join(b); return t }
  const marche = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT)
  while (marche.nextNode()) { const n = marche.currentNode, v = remplacer(n.nodeValue); if (v !== n.nodeValue && !/SCRIPT|STYLE/.test(n.parentNode.tagName)) n.nodeValue = v }
  // Lignes de listes : titre, artiste ou station selon la fenêtre
  let i = 0
  for (const l of document.querySelectorAll(o.lignes || '.evs-aucune')) {
    const nom = l.querySelector('.evs-rb-nm, .evs-lh-texte b, .evs-liste-texte > :first-child, .evs-liste-texte'), dt = l.querySelector('.evs-rb-dt, .evs-lh-texte small, .evs-liste-texte > :nth-child(2)')
    if (nom) { const texte = o.stations ? STATIONS[i % 12] : TITRES[i % 12]; if (nom.firstChild && nom.firstChild.nodeType === 3) nom.firstChild.nodeValue = texte; else nom.textContent = texte }
    if (dt) { const reste = dt.textContent.includes(' · ') && !o.stations ? ' · ' + dt.textContent.split(' · ').pop() : ''; dt.textContent = o.stations ? ['Belgique · jazz', 'France · musique du monde', 'Suisse · classique', 'France · information'][i % 4] : ARTISTES[i % 6] + (o.sansReste ? '' : reste) }
    const im = l.querySelector('.evs-liste-image, .evs-rb-lg, .evs-lh-image'); if (im && !o.stations) { if (im.tagName === 'IMG') { im.src = pochette(i); im.style.visibility = 'visible' } else { im.innerHTML = '<img src="' + pochette(i) + '" alt="">' } }
    i++
  }
  for (const im of document.querySelectorAll(o.pochettes || '.evs-aucune')) { im.setAttribute('src', pochette(2)); im.hidden = false }
}
const TITRE = [['Blue in Green', 'Les heures claires'], ['Miles Davis', 'Collectif Lagune'], ['Kind of Blue', 'Rivage nord']]
/** Pose des repères numérotés sur la tuile, dans l'ordre de reperes ([sélecteur, position]) ; @param p page */
const reperer = (p, reperes) => p.evaluate((reperes) => {
  const carte = document.querySelector('.evs-carte'), c = carte.getBoundingClientRect()
  reperes.forEach(([s, ou], i) => {
    const e = [...document.querySelectorAll(s)].find((x) => x.offsetWidth || x.getBoundingClientRect().width); if (!e) return console.log('absent ' + s)
    const r = e.getBoundingClientRect(), b = document.createElement('div'), T = 19
    b.textContent = i + 1
    b.style.cssText = 'position:absolute;z-index:99;width:' + T + 'px;height:' + T + 'px;border-radius:50%;background:#ffd84d;color:#111;font:700 11px/' + T + 'px sans-serif;text-align:center;box-shadow:0 0 0 2px #111;'
      + 'left:' + ((ou === 'g' ? r.left - T - 5 : ou === 'd' ? r.right + 5 : ou === 'c' ? r.left + r.width / 2 - T / 2 : r.left - 6) - c.left) + 'px;top:' + ((ou === 'g' || ou === 'd' ? r.top + r.height / 2 - T / 2 : r.top - 7) - c.top) + 'px'
    carte.appendChild(b)
  })
  carte.style.position = 'relative'
}, reperes)
/** Montre un bouton de la tuile que le banc cache, puis laisse la tuile se replacer */
const montrer = async (p, listes) => { await p.evaluate((l) => l.forEach((n) => { document.querySelector('[data-evs-liste="' + n + '"]').hidden = false }), listes); await p.waitForTimeout(200) }
const REPERES = [['.evs-alim'], ['.evs-redemarrer:not(.evs-reglages-av)'], ['.evs-reglages-av'], ['[title^="Template suivant"]', 'd'], ['[data-evs-action="ecran"]'], ['[data-evs-liste="ecran"]'], ['[data-evs-liste="entrees"]'], ['[data-evs-liste="sorties"]'], ['[data-evs-action="plein"]'],
  ['.evs-pochette'], ['.evs-titre', 'g'], ['[data-evs-liste="paroles"]'], ['.evs-carac-ligne', 'g'], ['.evs-progression', 'c'], ['[data-evs-rangee="musique"]', 'g'], ['[data-evs-rangee="services"]', 'g'], ['.evs-puce-mode'], ['.evs-fondu'], ['.evs-transport'], ['.evs-bouton-volume'],
  ['[data-evs="etat_dsp"]'], ['.evs-afficheur'], ['.evs-etats-droite'], ['[data-evs="etat_reveil"]']]
const TUILE = { textes: TITRE, pochettes: 'img[data-evs="pochette"]' }
const tuile = (suite) => B + '8081/?t=saphir&etat=lecture&indic=dsp,eq&' + suite

// Une image : adresse, largeur et hauteur de la fenêtre, partie photographiée, remplacements, gestes à faire avant
/** Page de l'équipement prête, fenêtre des sauvegardes ouverte ; p : page */
const LISTE_SAUV = async (p) => { await p.evaluate(() => { document.getElementById('sel_eversoloAffichage').value = 'template'; printEqLogic({ id: 12, configuration: { affichage: 'template', template: 'saphir' } }); return new Promise((f) => setTimeout(f, 80)) }); await p.evaluate(() => { document.querySelector('.eqLogicAttr[data-l1key=id]').value = '12' }); await p.addStyleTag({ content: 'label{display:inline-block;font-weight:700}' }); await p.click('[data-evs-sauvegarde]'); await p.waitForSelector('.evs-sg-ligne') }
const LECTEURS = ['Eversolo Salon (DMP-A10)', 'Eversolo Bureau (DMP-A6)']
const SAUVEGARDES = [{ nom: 'a.json', le: '14/03/2026 à 18:20', taille: '412 Ko', motif: '', equipements: LECTEURS.join(', ') }, { nom: 'b.json', le: '02/03/2026 à 09:05', taille: '398 Ko', motif: 'avant une restauration', equipements: LECTEURS[0] }]
/** Réponses inventées de Jeedom pour les fenêtres de sauvegarde ; a : action, d : données envoyées */
const JEEDOM = (a, d) => ({
  sauvegardeContenu: { date: '14/03/2026 à 18:20', plugin: '0.2.13', ip: '192.168.1.50', rang: 0, lecteurs: LECTEURS, parties: [
    ['options', 'Options de l\'équipement', 'Affichage, volume, fondu, paroles, taille de la tuile et services affichés'], ['reveil', 'Réveil', '07:00, lun. mar. mer. jeu. ven. ; Playlist : Matin doux'], ['favoris', 'Favoris de streaming', '37 titres, ajoutés à ceux déjà présents'],
    ['templates', 'Templates personnels', 'Mon salon'], ['caches', 'Caches', 'Paroles : 120, pochettes : 8, numéros de titres et d\'albums : 45']].map((x) => ({ cle: x[0], nom: x[1], detail: x[2], possible: true })) },
  sauvegardeLecteur: d.get('ip') === '192.168.1.50' ? { etat: 'meme', modele: 'DMP-A10' } : { etat: 'autre', modele: 'DMP-A10' },
  sauvegardeRestaurer: [['ok', 'Lecteur trouvé : DMP-A10 (1.6.40)'], ['info', 'Ce n\'est pas le lecteur de la sauvegarde : ses réglages sont repris, et l\'équipement garde l\'adresse MAC du nouveau'], ['ok', 'Options et services affichés remis'], ['ok', 'Réveil remis : 07:00'],
    ['info', 'Playlist du réveil à choisir de nouveau : elle était dans l\'ancien lecteur'], ['ok', 'Favoris ajoutés : 37'], ['ok', 'Template « Mon salon » remis'], ['ok', 'Caches remis : paroles 120, pochettes 8, numéros 45']].map((x) => ({ genre: x[0], texte: x[1] })),
  nettoyageListe: { bilan: null, sauvegardes: { nombre: 5, taille: '2,1 Mo' }, liste: [['anciennes', 9, 1468006, '1,4 Mo', ''], ['favoris', 1, 6144, '6 Ko', ''], ['restes', 0, 0, '', ''], ['supprimes', 2, 317440, '310 Ko', 'Eversolo Bureau (DMP-A6)']].map((x) => ({ cle: x[0], nombre: x[1], octets: x[2], taille: x[3], noms: x[4] })) }
}[a] || { nom: 'x', liste: SAUVEGARDES })
/** Ouvre le choix de ce que l'on remet ; ip : nouvelle adresse à essayer, ou vide */
const CHOIX_SAUV = async (p, ip) => {
  await LISTE_SAUV(p); await p.click('.evs-sg-ligne:first-child [aria-label="Restaurer"]'); await p.waitForSelector('.evs-sg-etat.bon')
  if (ip) { await p.fill('#evs-sg-ip', ip); await p.press('#evs-sg-ip', 'Tab'); await p.waitForSelector('#evs-sg-forcer', { state: 'visible' }); await p.check('#evs-sg-forcer') }
}
/** Ouvre la fenêtre de nettoyage, depuis la configuration du plugin */
const NETTOYER = async (p) => { await p.evaluate(() => { document.body.innerHTML = '<button id="bt_eversoloNettoyage"></button>' }); await p.click('#bt_eversoloNettoyage'); await p.waitForSelector('.evs-sg-part') }
const FENETRE = { url: B + '8082/equipement', l: 900, h: 900, cible: '#evs-ed .evs-ed-fen', route: JEEDOM }
const IMAGES = {
  'tuile-complete': { url: tuile('w=940&marge=16&listes=1&favori=2&playlist=1&streaming=Qobuz&par=2&reveil=07:00'), l: 972, h: 700, cible: '.eqLogic', o: TUILE },
  'tuile-reperes': { url: tuile('w=940&marge=16&listes=1&favori=2&playlist=1&streaming=Qobuz&par=2&reveil=07:00'), l: 972, h: 700, cible: '.eqLogic', o: TUILE, avant: async (p) => { await montrer(p, ['file', 'paroles']); await reperer(p, REPERES) } },
  'tuile-mini': { url: tuile('w=420&mini=1&marge=16'), l: 452, h: 400, cible: '.eqLogic', o: TUILE },
  'tuile-compacte': { url: tuile('w=300&marge=16&mobile=1'), l: 332, h: 700, cible: '.eqLogic', o: TUILE },
  'tuile-telephone': { url: tuile('w=375&marge=8&mobile=1&listes=1&streaming=Qobuz&par=2&favori=1&playlist=1'), l: 391, h: 1000, cible: '.eqLogic', o: TUILE },
  'fenetre-ecran': { url: B + '8082/?type=ecran&themes=1' + STYLE, l: 900, h: 900, cible: '.evs-modale' },
  streaming: { url: B + '8082/?type=services' + STYLE, l: 860, h: 620, o: { lignes: '.evs-lh-ligne' } },
  favoris: { url: B + '8082/?type=favoris' + STYLE, l: 860, h: 400, cookies: { essai: 'imagesdoc', modif: '1' }, o: { lignes: '.evs-bi-ligne' }, avant: async (p) => { await p.waitForSelector('.evs-bi-ligne'); await p.waitForTimeout(600) } },
  playlists: { url: B + '8082/?type=playlists' + STYLE, l: 700, h: 130, cookies: ['modif'], o: { lignes: '.evs-aucune', textes: [['Essai', 'Soirée jazz'], ['Route', 'Sur la route']] } },
  entrees: { url: B + '8082/?type=entrees' + STYLE, l: 700, h: 265 },
  sorties: { url: B + '8082/?type=sorties' + STYLE, l: 700, h: 105 },
  recherche: { url: B + '8082/?type=qobuz&soundcloud=1' + STYLE, l: 860, h: 620, cookies: ['qobuz', 'cle'], o: { lignes: '[data-evs-am-album]', textes: [['« essai »', '« horizon »']] }, avant: async (p) => { await p.fill('[data-evs-am-texte]', 'essai'); await p.waitForSelector('[data-evs-am-album]'); await p.evaluate(() => { document.querySelector('[data-evs-am-texte]').value = 'horizon'; const i = document.querySelector('.evs-rb-info'); void i }) } },
  'a-suivre': { url: B + '8082/?type=file' + STYLE, l: 700, h: 620, cookies: ['longue', 'modif', 'qobuz'], o: { lignes: '.evs-liste-ligne' } },
  radios: { url: B + '8082/?type=radios' + STYLE, l: 860, h: 620, o: { lignes: '.evs-rb-st', stations: true } },
  paroles: { url: B + '8082/?type=paroles&karaoke=db' + STYLE, l: 700, h: 420, o: { textes: [['Première ligne de test', 'La lampe veille encore'], ['Deuxième ligne de test', 'La ville s’éteint doucement'], ['Refrain répété', 'Et la nuit nous emmène']] } },
  albums: { url: B + '8094/?l=858' + STYLE, l: 860, h: 700, o: { textes: [29, 28, 27, 26, 24, 23, 22, 21, 20, 19, 18, 16, 15, 14].map((n, i) => ['Album ' + n, ['Rivage nord', 'Petite ourse', 'Vent d’est', 'Marée basse', 'Premier train', 'Nuit blanche', 'Carnet de route', 'Le grand détour', 'Sous la verrière', 'Lumière d’automne', 'La cour intérieure', 'Phare', 'Archipel', 'Demain'][i]]) } },
  'reglages-dsp': { url: B + '8092/?type=reglages&l=858' + STYLE, l: 860, h: 700 },
  profil: { url: B + '8080/?cas=std&mode=tpl&niveau=1', l: 1000, h: 820, cible: '.evs-reg-modale-corps', avant: async (p) => { await p.click('[data-evs-onglet="dsp"]'); await p.click('.evs-reg-modifier'); await p.locator('[data-evs-panneau="dsp"] [data-evs-pact="regler"]').first().click(); await p.waitForSelector('.evs-reg-ed-svg'); await p.locator('.evs-reg-ed input[data-evs-g="global"]').evaluate((e) => { e.value = '3.5'; e.dispatchEvent(new Event('input', { bubbles: true })) }) } },
  reveil: { url: B + '8093/?l=858&db=1' + STYLE, l: 860, h: 720, avant: async (p) => { await p.click('[data-evs-onglet="reveil"]'); await p.waitForSelector('.evs-rv', { state: 'visible' }) } },
  'editeur-choisir': { url: B + '8095/serveur.php', l: 1120, h: 900, cible: '#evs-ed .evs-ed-fen', avant: async (p) => { await BOUTONS(p); await p.click('#bt_eversoloEditeur'); await p.click('.evs-ed-carte[data-id="saphir"]') } },
  'editeur-personnaliser': { url: B + '8095/serveur.php', l: 1120, h: 900, cible: '#evs-ed .evs-ed-fen', avant: async (p) => { await BOUTONS(p); await p.click('#bt_eversoloEditeur'); await p.click('.evs-ed-carte[data-id="saphir"]'); await p.click('#evs-ed-dup'); await p.waitForSelector('.evs-ed-grille'); await p.evaluate(() => { const i = document.querySelector('input[data-c="accent"]'); i.value = '#e8623a'; i.dispatchEvent(new Event('input', { bubbles: true })) }) } },
  'editeur-enregistrer': { url: B + '8095/serveur.php', l: 1120, h: 700, cible: '#evs-ed .evs-ed-fen', avant: async (p) => { await BOUTONS(p); await p.click('#bt_eversoloEditeur'); await p.click('.evs-ed-carte[data-id="saphir"]'); await p.click('#evs-ed-dup'); await p.click('[data-go="3"]'); await p.fill('#evs-ed-nom', 'Mon salon'); await p.waitForSelector('#evs-ed-ctl .ok'); await p.waitForTimeout(500) } },
  services: { url: B + '8082/parametres', l: 1120, h: 1500, cible: '#evs-ed .evs-ed-fen', avant: async (p) => { await p.click('#bt_eversoloServices'); await p.waitForSelector('.evs-sv-ligne'); await p.waitForTimeout(1500) } },
  sauvegardes: { ...FENETRE, avant: LISTE_SAUV },
  'restaurer-choisir': { ...FENETRE, avant: (p) => CHOIX_SAUV(p) },
  'restaurer-nouveau-lecteur': { ...FENETRE, avant: (p) => CHOIX_SAUV(p, '192.168.1.61') },
  'restaurer-bilan': { ...FENETRE, avant: async (p) => { await CHOIX_SAUV(p, '192.168.1.61'); await p.click('#evs-ed button:has-text("Restaurer")'); await p.waitForSelector('.evs-sg-rendu') } },
  nettoyer: { ...FENETRE, avant: NETTOYER },
  'tout-effacer': { ...FENETRE, avant: async (p) => { await NETTOYER(p); await p.click('.evs-sg-tout button') } },
  'tout-effacer-confirmer': { ...FENETRE, l: 620, h: 420, cible: '.evs-dlg-texte >> xpath=..', avant: async (p) => { await NETTOYER(p); await p.click('.evs-sg-tout button'); await p.click('.evs-sg-barre .danger'); await p.fill('.evs-dlg-champ', 'EFFACER') } }
}

// Favoris inventés du banc 8082, un par ligne : service, titre
const FAVORIS = ['qobuz', 'qobuz', 'qobuz', 'qobuz', 'qobuz', 'applemusic', 'applemusic', 'deezer', 'soundcloud'].map((service, i) => ({ service, id: String(900 + i), titre: 'Titre ' + i, artiste: 'Artiste', album: '', duree: 200 + i * 11, pochette: '', le: 1 }))
const dossierFavoris = path.join(require('os').tmpdir(), 'evs-biblio-banc', 'favoris-imagesdoc')

;(async () => {
  fs.mkdirSync(dossierFavoris, { recursive: true }); fs.writeFileSync(path.join(dossierFavoris, '12.json'), JSON.stringify({ version: 1, repris: true, titres: FAVORIS }))
  fs.mkdirSync(sortie, { recursive: true })
  const nav = await chromium.launch(), FA = path.join(racine, 'tests/tuile/fa')
  /** Ouvre une page prête à photographier ; @return la page */
  const ouvrir = async (x) => {
    const c = await nav.newContext({ viewport: { width: x.l, height: x.h }, deviceScaleFactor: 2 }), p = await c.newPage(); p.setDefaultTimeout(9000)
    await c.addCookies((Array.isArray(x.cookies || []) ? (x.cookies || []).map((n) => [n, '1']) : Object.entries(x.cookies)).map(([name, value]) => ({ name, value, url: 'http://127.0.0.1:8082' })))
    await p.route((u) => u.hostname !== '127.0.0.1', (r) => r.abort())
    await p.route('**/webfonts/**', (r) => r.fulfill({ path: path.join(FA, 'webfonts', path.basename(new URL(r.request().url()).pathname)) }))
    if (x.route) await p.route('**/eversolo.ajax.php**', (r) => { const d = new URLSearchParams(r.request().postData() || ''); return r.fulfill({ json: { state: 'ok', result: x.route(d.get('action'), d) } }) })
    await p.goto(x.url); await p.waitForTimeout(900)
    if (!await p.evaluate(() => [...document.styleSheets].some((s) => /\/fa\/|all\.min/.test(s.href || '')))) { await p.route('**/css/all.min.css', (r) => r.fulfill({ path: path.join(FA, 'css/all.min.css') })); await p.addStyleTag({ url: '/css/all.min.css' }) }
    if (x.avant) await x.avant(p)
    await p.evaluate(inventer, x.o || {}); await p.waitForTimeout(350)
    return p
  }
  const faits = Object.keys(IMAGES).filter((n) => !seule || seule.split(',').includes(n))
  await Promise.all(faits.map(async (nom) => {
    const x = IMAGES[nom]
    try { const p = await ouvrir(x), fichier = path.join(sortie, nom + '.jpg'); await (x.cible ? p.locator(x.cible).first().screenshot({ path: fichier, type: 'jpeg', quality: 86 }) : p.screenshot({ path: fichier, type: 'jpeg', quality: 86 })) } catch (e) { console.log('ÉCHEC ' + nom + ' : ' + e.message.split('\n')[0]); process.exitCode = 1 }
  }))
  // Planche des dix templates, variante sombre
  if (!seule || seule === 'templates') {
    const T = ['saphir', 'champagne', 'atelier', 'laiton', 'lampe', 'cadran', 'regie', 'monolithe', 'aurore', 'epure'], vues = {}
    await Promise.all(T.map(async (t) => { const p = await ouvrir({ url: B + '8081/?t=' + t + '&v=sombre&w=560&marge=10&listes=1&streaming=Qobuz', l: 580, h: 700, o: TUILE }); vues[t] = (await p.locator('.eqLogic').first().screenshot()).toString('base64') }))
    const p = await (await nav.newContext({ viewport: { width: 1180, height: 600 } })).newPage(), noms = { cadran: 'Cadran 75', regie: 'Régie', epure: 'Épure' }
    await p.setContent('<body style="margin:0;padding:16px;background:#f4f5f7;font:600 17px sans-serif;color:#222"><div style="display:grid;grid-template-columns:1fr 1fr;gap:18px">' + T.map((t) => '<figure style="margin:0">' + (noms[t] || t[0].toUpperCase() + t.slice(1)) + '<img style="display:block;width:100%;margin-top:6px" src="data:image/png;base64,' + vues[t] + '"></figure>').join('') + '</div>')
    await p.screenshot({ path: path.join(sortie, 'templates.jpg'), type: 'jpeg', quality: 86, fullPage: true })
  }
  // Planche des tailles : la même tuile à plusieurs largeurs et hauteurs
  if (!seule || seule === 'tuile-tailles') {
    const TAILLES = [[760, 380, 'Grande : toutes les zones sont là'], [760, 250, 'Moins haute : les commandes passent sur une ligne'], [760, 150, 'Très basse : l’essentiel reste'], [430, 560, 'Étroite et haute : les zones passent l’une sous l’autre'], [300, 260, 'Moins de 340 px : tuile compacte']], vues = []
    await Promise.all(TAILLES.map(async ([w, h], i) => {
      const p = await ouvrir({ url: tuile('w=' + w + '&marge=10&listes=1&favori=2&playlist=1&streaming=Qobuz&reveil=07:00'), l: w + 40, h: h + 80, o: TUILE })
      await p.evaluate(([w, h]) => { const r = document.querySelector('.evs-carte').parentElement; r.style.width = w + 'px'; r.style.height = h + 'px' }, [w, h]); await p.waitForTimeout(700)
      vues[i] = (await p.locator('.eqLogic').first().screenshot()).toString('base64')
    }))
    const p = await (await nav.newContext({ viewport: { width: 1230, height: 600 }, deviceScaleFactor: 1.5 })).newPage(), fig = (i) => '<figure style="margin:0 0 16px">' + TAILLES[i][2] + '<img style="display:block;width:' + TAILLES[i][0] + 'px;margin-top:6px" src="data:image/png;base64,' + vues[i] + '"></figure>'
    await p.setContent('<body style="margin:0;padding:16px;background:#f4f5f7;font:600 15px sans-serif;color:#222"><div style="display:flex;gap:22px"><div>' + [0, 1, 2].map(fig).join('') + '</div><div>' + [3, 4].map(fig).join('') + '</div></div>')
    await p.screenshot({ path: path.join(sortie, 'tuile-tailles.jpg'), type: 'jpeg', quality: 86, fullPage: true })
  }
  await nav.close()
})()
