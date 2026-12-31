// Dessine les aperçus des trois styles de la pochette (core/template/ecrans/pochette-01 à 03.webp, 240 x 120), d'après les écrans réels du DMP-A10.
// Aucune image d'Eversolo ni pochette d'album : tout est dessiné ici. Usage : node dev/apercus-pochette.js <dossier de sortie PNG>, puis conversion en webp (Pillow).
const { chromium } = require('playwright')
// Pochette neutre : coucher de soleil sur des collines ; $id distingue les dégradés d'une même page
const pochette = (id, cadre) => `<svg viewBox="0 0 400 ${cadre}" preserveAspectRatio="xMidYMid slice" width="100%" height="100%"><defs><linearGradient id="c${id}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#5b2a4e"/><stop offset=".55" stop-color="#d9603b"/><stop offset="1" stop-color="#f3b562"/></linearGradient></defs>
<rect width="400" height="${cadre}" fill="url(#c${id})"/><circle cx="235" cy="${cadre * .5}" r="${cadre * .2}" fill="#ffe2a6"/><path d="M0 ${cadre * .72}Q90 ${cadre * .5} 190 ${cadre * .7}T400 ${cadre * .62}V${cadre}H0Z" fill="#8c3340"/><path d="M0 ${cadre * .86}Q130 ${cadre * .68} 250 ${cadre * .84}T400 ${cadre * .8}V${cadre}H0Z" fill="#43203a"/></svg>`
// Barres du spectre en fond : n colonnes de traits, hauteur en vague
const spectre = (n, l, h, pas) => { let s = ''; for (let i = 0; i < n; i++) { const haut = Math.round((.45 + .3 * Math.sin(i * .55 + 1) + .15 * Math.sin(i * 1.7)) * h / pas); for (let k = 0; k < haut; k++) s += `<rect x="${i * l / n}" y="${h - k * pas - 8}" width="${l / n * .74}" height="7" rx="3"/>`; s += `<rect x="${i * l / n}" y="${h - (haut + 2) * pas}" width="${l / n * .74}" height="7" rx="3"/>` } return `<svg width="${l}" height="${h}" fill="#fff" opacity=".2">${s}</svg>` }
const boutons = (t) => `<svg viewBox="0 0 220 80" height="${t}" fill="#fff"><path d="M14 22h6v36h-6zM52 22v36L22 40z"/><circle cx="110" cy="40" r="38" opacity=".92"/><path d="M96 23h10v34H96zM114 23h10v34h-10z" fill="#b3482c"/><path d="M200 22h6v36h-6zM168 22v36l30-18z"/></svg>`
const barre = (p) => `<div style="height:9px;border-radius:5px;background:#ffffff55"><div style="height:9px;width:${p}%;border-radius:5px;background:#fff"></div></div>`
const pos = (g, h, l, r, plus = '') => `position:absolute;left:${g}px;top:${h}px;width:${l}px;${r ? 'height:' + r + 'px;' : ''}${plus}`
const styles = [
  // Thème 1 : pochette à gauche, titre et commandes à droite
  `<div style="${pos(505, 200, 415, 250)}">${spectre(14, 415, 250, 17)}</div><div style="${pos(36, 48, 384, 384, 'border-radius:14px;overflow:hidden')}">${pochette(1, 400)}</div>
   <div style="${pos(462, 36, 460, 0, 'font-size:80px;font-weight:600')}">Titre</div><div style="${pos(462, 140, 460, 0, 'font-size:50px;opacity:.9')}">Artiste</div><div style="${pos(462, 204, 460, 0, 'font-size:50px;opacity:.75')}">Album</div>
   <div style="${pos(462, 296, 458)}">${barre(38)}</div><div style="${pos(462, 328, 458, 0, 'text-align:center')}">${boutons(112)}</div>`,
  // Thème 2 : pas de pochette, grand titre
  `<div style="${pos(48, 130, 864, 320)}">${spectre(20, 864, 320, 17)}</div><div style="${pos(48, 18, 864, 0, 'font-size:136px;font-weight:600')}">Titre</div><div style="${pos(48, 190, 560, 0, 'font-size:66px')}">Artiste</div><div style="${pos(48, 274, 560, 0, 'font-size:66px;opacity:.85')}">Album</div>
   <div style="${pos(592, 274, 320, 0, 'text-align:right')}">${boutons(116)}</div><div style="${pos(48, 422, 864)}">${barre(64)}</div>`,
  // Thème 3 : pochette sur tout l'écran, titre par-dessus
  `<div style="${pos(0, 0, 960, 480)}">${pochette(3, 200)}</div><div style="${pos(0, 0, 960, 480, 'background:linear-gradient(180deg,#0000 25%,#000000a8)')}"></div><div style="${pos(48, 260, 864, 190)}">${spectre(20, 864, 190, 17)}</div>
   <div style="${pos(48, 176, 560, 0, 'font-size:80px;font-weight:600')}">Titre</div><div style="${pos(48, 274, 560, 0, 'font-size:50px')}">Artiste</div><div style="${pos(48, 336, 560, 0, 'font-size:50px;opacity:.9')}">Album</div>
   <div style="${pos(592, 286, 320, 0, 'text-align:right')}">${boutons(112)}</div><div style="${pos(48, 426, 864)}">${barre(78)}</div>`
]
;(async () => {
  const b = await chromium.launch(), p = await b.newPage({ viewport: { width: 960, height: 480 } })
  for (let i = 0; i < styles.length; i++) {
    await p.setContent(`<body style="margin:0;width:960px;height:480px;position:relative;overflow:hidden;background:#b3482c;color:#fff;font-family:'Open Sans','DejaVu Sans',sans-serif;line-height:1.25">${styles[i]}</body>`)
    await p.screenshot({ path: `${process.argv[2]}/pochette-0${i + 1}.png` })
  }
  await b.close()
})()
