// Test : le nom du lecteur reste lisible au survol dans tous les cas, même si Jeedom impose aux liens survolés la couleur de son thème :
// tous les templates (clair, sombre, automatique), Studio et Nuit, Jeedom clair et sombre ; tuile normale, téléphone, mini-tuile et plein écran.
// Lisible : même couleur qu'avant le survol, et contraste d'au moins 4,5 avec le fond réellement affiché (couleur dominante de l'image).
// Usage : (serveur) php -S 127.0.0.1:8081 -t tests/tuile tests/tuile/serveur.php ; NODE_PATH=$(npm root -g) node tests/tuile/survol.js [dossier des captures]
const { chromium } = require('playwright'), fs = require('fs'), path = require('path')
let ok = 0, ko = 0, mini = [99, '']
const verifier = (nom, bon, detail) => { if (bon) ok++; else { ko++; console.log('ÉCHEC : ' + nom + ' : ' + JSON.stringify(detail)) } }
/** Contraste (norme WCAG) entre la couleur du nom et la couleur la plus fréquente d'une capture ; exécuté dans une page vide */
const mesurer = async ([image, texte]) => {
  const i = new Image(); i.src = 'data:image/png;base64,' + image; await i.decode()
  const c = document.createElement('canvas'); c.width = i.width; c.height = i.height; const x = c.getContext('2d'); x.drawImage(i, 0, 0)
  const d = x.getImageData(0, 0, c.width, c.height).data, n = {}
  for (let k = 0; k < d.length; k += 4) { const q = [d[k], d[k + 1], d[k + 2]].map(v => v >> 3).join(); n[q] = (n[q] || 0) + 1 }
  const fond = Object.keys(n).sort((a, b) => n[b] - n[a])[0].split(',').map(v => v * 8 + 4), encre = texte.match(/[\d.]+/g).slice(0, 3).map(Number)
  const l = r => { const [a, b, e] = r.map(v => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4) }); return 0.2126 * a + 0.7152 * b + 0.0722 * e }
  const a = l(fond), b = l(encre); return Math.round((Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05) * 10) / 10
}
const templates = fs.readdirSync(path.join(__dirname, '../../core/templates')).filter(f => f.endsWith('.json')).map(f => f.slice(0, -5))
const cas = []
for (const theme of ['dark', 'light']) {
  for (const t of templates) for (const v of ['clair', 'sombre', 'auto']) cas.push([t, v, theme, 'normale', '&w=900'])
  for (const t of ['studio', 'nuit']) cas.push([t, '', theme, 'normale', '&w=900'])
  for (const t of ['saphir', 'epure', 'atelier']) for (const v of ['clair', 'sombre']) cas.push([t, v, theme, 'téléphone', '&w=351&mobile=1'], [t, v, theme, 'mini', '&w=380&mini=1'], [t, v, theme, 'plein écran', '&w=900'], [t, v, theme, 'éteint', '&w=900&eteint=1'])
}
;(async () => {
  const nav = await chromium.launch(), calcul = await nav.newPage(), total = cas.length
  const ouvrier = async () => {
    const p = await nav.newPage({ viewport: { width: 1000, height: 700 } }); p.setDefaultTimeout(5000)
    for (let c; (c = cas.shift());) {
      const [t, v, theme, format, adresse] = c, nom = [t, v, format, 'Jeedom ' + theme].join(', ')
      await p.goto('http://127.0.0.1:8081/serveur.php?charge=1&theme=' + theme + '&t=' + t + (v ? '&v=' + v : '') + adresse)
      // Règle de Jeedom imitée : la couleur de son thème, plus forte que la feuille de style du plugin
      await p.addStyleTag({ content: 'body div.eqLogic.eqLogic-widget a:hover, body div a:hover, html body a:hover { color: ' + (theme === 'dark' ? 'rgb(225, 225, 225)' : 'rgb(20, 20, 20)') + ' !important }' })
      if (format === 'plein écran') await p.click('[data-evs-action="plein"]')
      const nomVu = p.locator('.evs-nom').first(), lire = () => nomVu.evaluate(n => getComputedStyle(n).color)
      if (!await nomVu.isVisible()) { verifier(nom + ' : nom absent de ce format', format === 'mini', 'nom invisible'); continue }
      const avant = await lire(); await nomVu.hover(); const apres = await lire(), survole = await nomVu.evaluate(n => n.matches(':hover'))
      const contraste = await calcul.evaluate(mesurer, [(await nomVu.screenshot()).toString('base64'), apres])
      if (contraste < mini[0]) mini = [contraste, nom]
      verifier(nom, survole && avant === apres && contraste >= 4.5, { avant, apres, survole, contraste })
      if (process.argv[2] && t === 'saphir' && format === 'normale') await p.screenshot({ path: process.argv[2] + '/survol-' + v + '-' + theme + '.png', clip: { x: 0, y: 0, width: 520, height: 110 } })
    }
    await p.close()
  }
  await Promise.all([1, 2, 3, 4, 5, 6].map(ouvrier))
  await nav.close(); console.log(ok + ' réussis sur ' + total + ', ' + ko + ' échec(s) ; contraste le plus faible : ' + mini[0] + ' (' + mini[1] + ')'); process.exit(ko ? 1 : 0)
})().catch(e => { console.log('ARRÊT : ' + e.message.split('\n')[0]); process.exit(1) })
