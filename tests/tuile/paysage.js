// Test : version mobile à partir de 600 px (téléphone en paysage, tablette) : même ordre qu'en portrait (titre, temps, commandes, boutons),
// commandes et barre d'information sur une seule ligne, mêmes bords gauche et droit partout, rien qui dépasse ; tous les templates, avec et sans pochette, sourdine visible ou non, plein écran.
// Usage : (serveur) php -S 127.0.0.1:8081 -t tests/tuile tests/tuile/serveur.php ; NODE_PATH=$(npm root -g) node tests/tuile/paysage.js [dossier des captures]
const { chromium } = require('playwright')
const dossier = process.argv[2]
const ids = ['studio', 'nuit', 'saphir', 'champagne', 'atelier', 'lampe', 'cadran', 'epure', 'regie', 'aurore', 'laiton', 'monolithe']
// Écrans : petite tablette en portrait, iPhone en paysage (SE, 13 mini, 15, Pro Max), iPad en portrait et en paysage
const ecrans = [[616, 960], [667, 375], [736, 414], [812, 375], [844, 390], [932, 430], [768, 1024], [1024, 768], [1180, 820]]
const variantes = { complet: '&playlist=2&listes=1&par=2&cat=plusieurs&charge=1', sourdine: '&playlist=2&listes=1&muetvisible=1', sans_pochette: '&playlist=2&listes=1&pochette=0&muetvisible=1', plein: '&playlist=2&listes=1&par=2&cat=plusieurs' }
let ok = 0, ko = 0
const verifier = (nom, bon, detail) => { if (bon) ok++; else { ko++; console.log('ÉCHEC : ' + nom + ' : ' + detail) } }
// Positions relevées dans la page : bords et milieux des blocs visibles
const relever = () => {
  const c = document.querySelector('.evs-carte'), r = s => { const e = c.querySelector(s); if (!e) return null; const b = e.getBoundingClientRect(); return b.width ? { g: b.left, d: b.right, h: b.top, b: b.bottom, m: (b.top + b.bottom) / 2 } : null }
  const cadre = c.getBoundingClientRect(), hors = []
  c.querySelectorAll('.evs-corps *, .evs-entete *, .evs-etats *').forEach(e => { if (e.closest('[hidden]') || e.closest('svg')) return; const b = e.getBoundingClientRect(); if (b.width > 1 && (b.right > cadre.right + 1 || b.left < cadre.left - 1)) hors.push(e.className) })
  return { mode: r('.evs-puce-mode'), transport: r('.evs-transport'), fondu: r('.evs-fondu'), muet: r('[data-evs-action="muet"]'), volume: r('.evs-bouton-volume'), pm: r('.evs-plusmoins'), titre: r('.evs-texte'), temps: r('.evs-progression'), puces: r('.evs-puces'), puce: r('.evs-rangee .evs-puce:not([hidden])'), pochette: r('.evs-pochette'), commandes: r('.evs-commandes'), etats: new Set([...c.querySelectorAll('.evs-etats > *')].map(e => e.getBoundingClientRect()).filter(b => b.width).map(b => Math.round((b.top + b.bottom) / 2))).size, haut: c.scrollHeight - c.clientHeight, hors: hors.slice(0, 3), defile: c.scrollWidth - c.clientWidth }
}
;(async () => {
  const nav = await chromium.launch(), erreurs = []
  const faire = async ([l, h]) => {
    const p = await nav.newPage({ viewport: { width: l, height: h } }); p.setDefaultTimeout(5000); p.on('pageerror', e => erreurs.push(e.message))
    for (const id of ids) for (const v of Object.keys(variantes)) {
      await p.goto(`http://127.0.0.1:8081/serveur.php?t=${id}&v=clair&w=${l - 16}&marge=8&mobile=1&streaming=Qobuz&favori=1&reveil=07:00${variantes[v]}`); await p.evaluate(() => document.fonts.ready.then(() => 1)); await p.waitForTimeout(120)
      if (v === 'plein') { await p.evaluate(() => document.querySelector('[data-evs-action="plein"]').click()); await p.waitForTimeout(350) }
      const r = await p.evaluate(relever), qui = `${id} ${l} × ${h} ${v}`, x = [r.mode, r.transport, r.fondu, r.muet, r.volume, r.pm].filter(Boolean)
      if (dossier) await p.screenshot({ path: `${dossier}/paysage-${id}-${l}-${v}.png`, fullPage: true })
      if (!r.mode || !r.transport || !r.volume || !r.puces) { verifier(qui, false, 'élément absent'); continue }
      verifier(qui + ' : ordre', r.titre.b <= r.temps.h + 1 && r.temps.b <= r.commandes.h + 1 && r.commandes.b <= r.puces.h + 1, JSON.stringify([r.titre.b, r.temps.h, r.temps.b, r.commandes.h, r.commandes.b, r.puces.h].map(Math.round)))
      verifier(qui + ' : commandes sur une ligne', x.every(e => Math.abs(e.m - r.transport.m) <= 1.5), x.map(e => Math.round(e.m)).join())
      verifier(qui + ' : commandes sans chevauchement', x.slice(1).every((e, i) => e.g >= x[i].d + 2), x.map(e => Math.round(e.g) + '-' + Math.round(e.d)).join(' '))
      verifier(qui + ' : bords alignés', [r.temps, r.mode, r.puce].every(e => Math.abs(e.g - r.titre.g) <= 1) && Math.abs(r.pm.d - r.temps.d) <= 1, [r.titre.g, r.temps.g, r.mode.g, r.puce.g, r.temps.d, r.pm.d].map(Math.round).join())
      verifier(qui + ' : pochette', v === 'sans_pochette' ? !r.pochette : !!r.pochette && r.pochette.d < r.titre.g && Math.abs((r.pochette.d - r.pochette.g) - (r.pochette.b - r.pochette.h)) <= 1, JSON.stringify(r.pochette))
      verifier(qui + ' : barre d\'information sur une ligne', r.etats === 1, r.etats + ' lignes')
      if (v === 'plein') verifier(qui + ' : plein écran entier, sans défilement', r.haut <= 1, r.haut + ' px de trop')
      verifier(qui + ' : rien ne dépasse', !r.hors.length && r.defile <= 1, r.hors.join(' | ') + ' ' + r.defile)
    }
    await p.close()
  }
  const file = ecrans.slice(); await Promise.all([1, 2, 3, 4].map(async () => { while (file.length) await faire(file.shift()) }))
  verifier('Aucune erreur de script', !erreurs.length, erreurs[0])
  await nav.close(); console.log(ok + ' vérifications, ' + ko + ' échec(s)'); process.exit(ko ? 1 : 0)
})()
