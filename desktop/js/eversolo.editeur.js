/* Éditeur de templates de tuile : 3 étapes (choisir, personnaliser, enregistrer), ordinateur seulement.
 * Les calculs et contrôles sont faits par le serveur (eversoloTemplates) ; ce fichier ne gère que l'écran. */
(function () {
  var AJAX = 'plugins/eversolo/core/ajax/eversolo.ajax.php'
  var LARGEUR_MIN = 1024
  var S = null // état de l'éditeur ouvert

  var AFFICHEURS = { vu: 'Vumètre', vu1: 'Vumètre rond', vu2: 'Vumètre à lampe', vfd: 'Afficheur VFD', dig: 'Chiffres', dot: 'Points', led: 'LED', tube: 'Tubes', dial: 'Cadran', wave: 'Ondes', barre: 'Barres' }
  var CADRES = { none: 'Aucun', ring: 'Anneau', sq2: 'Carré arrondi', plate: 'Plaque', arch: 'Arche', dial: 'Cadran', rack: 'Étiquette de rack', glass: 'Verre', deco: 'Déco', bar: 'Barre' }
  var COINS = { '4px': 'Carrés', '14px': 'Arrondis', '26px': 'Très arrondis' }
  var TRAITS = { 1.2: 'Fin', 1.6: 'Normal', 2.2: 'Épais' }

  function echapper(t) { return String(t).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c] }) }
  function appel(action, donnees, ok, ko) {
    donnees = $.extend({ action: action }, donnees || {})
    $.post(AJAX, donnees, function (r) {
      var j = typeof r == 'string' ? JSON.parse(r) : r
      if (j.state != 'ok') { (ko || function (m) { $.fn.showAlert({ message: String(m).replace(/\n/g, '<br>'), level: 'danger' }) })(j.result); return }
      ok(j.result)
    }, 'text').fail(function () { (ko || function (m) { $.fn.showAlert({ message: m, level: 'danger' }) })('Erreur du serveur') })
  }
  // Première couleur #rrggbb d'une valeur CSS (dégradé compris) ; null s'il n'y en a pas
  function hex(v) {
    var m = /#([0-9a-f]{6})\b/i.exec(v || '')
    if (m) return '#' + m[1].toLowerCase()
    m = /#([0-9a-f])([0-9a-f])([0-9a-f])\b/i.exec(v || '')
    return m ? ('#' + m[1] + m[1] + m[2] + m[2] + m[3] + m[3]).toLowerCase() : null
  }
  function rgb(h) { return [parseInt(h.substr(1, 2), 16), parseInt(h.substr(3, 2), 16), parseInt(h.substr(5, 2), 16)] }
  function slug(nom) { return nom.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').substr(0, 32) }

  // Bouton d'ouverture, ou message d'indisponibilité sur écran étroit
  function majDisponibilite() {
    var ok = window.innerWidth >= LARGEUR_MIN
    $('#bt_eversoloEditeur').toggle(ok)
    $('.eversoloEditeurIndispo').toggle(!ok)
  }

  function ouvrir() {
    if (window.innerWidth < LARGEUR_MIN) return
    appel('editeurDonnees', {}, function (d) {
      S = { data: d, etape: 1, choix: null, t: null, mode: 'creer', variante: 'sombre', touche: {}, controle: null, idInitial: null }
      construire()
      aller(1)
    })
  }

  // Bouton de fermeture en haut à droite des fenêtres (même dessin que eversolo.croix.js) : reste visible quand la fenêtre défile
  var CROIX = '<div class="evs-ed-coin"><button type="button" class="evs-ed-x" id="evs-ed-fermer" title="Fermer" aria-label="Fermer"><svg viewBox="0 0 12 12" aria-hidden="true"><path d="M1.5 1.5l9 9M10.5 1.5l-9 9"/></svg></button></div>'

  // Boutons ronds : !important, car Jeedom impose des angles droits et une ombre à tous les boutons
  function css() {
    return '#evs-ed .evs-ed-coin{position:sticky;top:0;height:0;z-index:6;text-align:right}#evs-ed .evs-ed-x{display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;margin:-4px -4px 0 0;padding:0;border:1px solid #d1d5db;border-radius:50%!important;box-shadow:none!important;background:#fff;color:#1f2937;cursor:pointer}' +
      '#evs-ed .evs-ed-x svg{width:12px;height:12px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round}#evs-ed .evs-ed-x:hover,#evs-ed .evs-ed-x:focus-visible{background:#1f2937;color:#fff;outline:none}' +
      '#evs-ed{position:fixed;inset:0;z-index:1200;background:rgba(15,23,42,.55);display:flex;align-items:flex-start;justify-content:center;overflow:auto;padding:20px}' +
      '#evs-ed .evs-ed-fen{background:#f8fafc;color:#1f2937;border-radius:14px;max-width:860px;width:100%;padding:16px;box-shadow:0 10px 40px #0006}' +
      '#evs-ed h2{font-size:20px;margin:0 0 8px;padding-right:36px}#evs-ed .evs-ed-sous{color:#6b7280;margin:0 0 12px}' +
      '#evs-ed .evs-ed-etapes{display:flex;gap:6px;margin-bottom:12px}#evs-ed .evs-ed-etapes button{flex:1;border:1px solid #d1d5db;background:#fff;border-radius:10px;padding:8px 10px;text-align:left;cursor:pointer}' +
      '#evs-ed .evs-ed-etapes button.on{border-color:#2563eb;background:#eff6ff}#evs-ed .evs-ed-etapes b{display:block}' +
      '#evs-ed .evs-ed-pan{background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:14px}' +
      '#evs-ed .evs-ed-aides{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin:0 0 12px}#evs-ed .evs-ed-aides .evs-ed-aide{margin:0;font-size:13px}@media (max-width:700px){#evs-ed .evs-ed-aides{grid-template-columns:1fr}}' +
      '#evs-ed .evs-ed-info{position:relative}#evs-ed .evs-ed-info[data-tip]:hover::after,#evs-ed .evs-ed-info[data-tip]:focus::after{content:attr(data-tip);position:absolute;z-index:100000;left:50%;top:calc(100% + 6px);transform:translateX(-50%);width:max-content;max-width:min(340px,80vw);padding:8px 10px;border-radius:6px;background:#1f2937;color:#fff;font:400 12px/1.4 sans-serif;text-align:left;white-space:normal;box-shadow:0 4px 14px rgba(0,0,0,.3);pointer-events:none}' +
      '#evs-ed .evs-ed-affx{display:inline-flex;align-items:center;justify-content:center;height:34px;min-width:96px;padding:0 8px;border-radius:6px;background:var(--evs-aff-fond,#000);border:2px solid var(--evs-aff-cadre,transparent);overflow:hidden;box-sizing:content-box}#evs-ed .evs-ed-affx svg{display:block;width:100%;height:100%}' +
      '#evs-ed .evs-ed-affx.t-vu{padding:0;width:120px;border-radius:4px}#evs-ed .evs-ed-affx.t-vu .aig{transform-origin:50% 100%;transform-box:fill-box}#evs-ed .evs-ed-affx.t-vu .aig.g{transform:rotate(-14deg)}#evs-ed .evs-ed-affx.t-vu .aig.d{transform:rotate(12deg)}' +
      '#evs-ed .evs-ed-affx.t-vu1{padding:0;width:132px;border-radius:12px/30px}#evs-ed .evs-ed-affx.t-vu1 .aig.g{transform-origin:30px 36px;transform:rotate(-12deg)}#evs-ed .evs-ed-affx.t-vu1 .aig.d{transform-origin:90px 36px;transform:rotate(16deg)}' +
      '#evs-ed .evs-ed-affx.t-vu2{padding:0;width:150px;height:36px;border-radius:6px;border-width:3px;box-shadow:inset 0 0 8px rgba(0,0,0,.6)}#evs-ed .evs-ed-affx.t-vu2 .aig.g{transform-origin:40px 38px;transform:rotate(-14deg)}#evs-ed .evs-ed-affx.t-vu2 .aig.d{transform-origin:120px 38px;transform:rotate(10deg)}#evs-ed .evs-ed-affx.t-vu2 .voy{filter:drop-shadow(0 0 2px var(--evs-aff-lampe));opacity:.8}' +
      '#evs-ed .evs-ed-affx.t-barre{flex-direction:column;gap:7px;width:120px;border-radius:3px}#evs-ed .evs-ed-affx.t-barre b{display:block;width:100%;height:5px;background:#2a2a2a;position:relative}#evs-ed .evs-ed-affx.t-barre b::after{content:"";position:absolute;inset:0;width:55%;background:var(--evs-aff-couleur);box-shadow:0 0 6px var(--evs-aff-couleur)}#evs-ed .evs-ed-affx.t-barre b+b::after{width:38%}' +
      '#evs-ed .evs-ed-affx.t-dial{width:130px;padding:0;box-shadow:inset 0 0 12px rgba(0,0,0,.5)}' +
      '#evs-ed .evs-ed-affx.t-dot,#evs-ed .evs-ed-affx.t-wave{gap:3px;background:transparent;border:0}#evs-ed .evs-ed-affx.t-dot i,#evs-ed .evs-ed-affx.t-wave i{display:block;border-radius:2px;transform-origin:50% 100%}#evs-ed .evs-ed-affx.t-dot i{width:5px;height:26px;background:radial-gradient(circle,var(--evs-accent) 55%,transparent 60%) 0 0/5px 5px;border-radius:0}#evs-ed .evs-ed-affx.t-wave i{width:3px;height:28px;background:linear-gradient(0deg,var(--evs-aff-couleura),var(--evs-aff-couleurb))}' +
      '#evs-ed .evs-ed-affx.t-led{flex-direction:column;gap:4px;width:120px}#evs-ed .evs-ed-affx.t-led b{display:block;width:100%;height:8px;background:repeating-linear-gradient(90deg,#1b2a20 0 6px,transparent 6px 8px);position:relative}#evs-ed .evs-ed-affx.t-led b::after{content:"";position:absolute;inset:0;width:55%;background:repeating-linear-gradient(90deg,#43d17a 0 6px,transparent 6px 8px)}' +
      '#evs-ed .evs-ed-affx.t-tube{gap:8px}#evs-ed .evs-ed-affx.t-tube i{display:block;width:10px;height:24px;border-radius:5px 5px 2px 2px;background:radial-gradient(ellipse at 50% 70%,var(--evs-aff-couleur),#5a2a00 70%);box-shadow:0 0 8px var(--evs-aff-couleur)}' +
      '#evs-ed .evs-ed-affx.t-texte{padding:0 10px;font:600 12px/1 monospace;letter-spacing:.08em;color:var(--evs-aff-couleur);background:var(--evs-aff-fond);border-color:var(--evs-aff-cadre)}' +
      '#evs-ed .evs-ed-aide{background:#fef9c3;border-left:4px solid #eab308;padding:8px 12px;border-radius:6px;margin:0 0 12px;font-size:14px}' +
      '#evs-ed .evs-ed-limite{background:#fee2e2;border-left:4px solid #dc2626;color:#7f1d1d;padding:8px 12px;border-radius:6px;margin:0 0 12px;font-size:14px}' +
      '#evs-ed .evs-ed-titre-liste{margin:14px 0 8px;font-size:15px;font-weight:700;color:#1f2937}#evs-ed .evs-ed-titre-liste small{font-weight:400;color:#6b7280}' +
      '#evs-ed .evs-ed-compte{font-size:12px;background:#e5e7eb;border-radius:99px;padding:2px 9px;margin-left:6px;font-weight:600}#evs-ed .evs-ed-compte.plein{background:#fee2e2;color:#b91c1c}' +
      '#evs-ed .evs-ed-vide{color:#6b7280;font-style:italic;padding:6px 0}' +
      '#evs-ed .evs-ed-actif{position:absolute;bottom:6px;right:6px;width:22px;height:22px;border-radius:50%!important;box-shadow:none!important;border:2px solid;padding:0;font-size:13px;line-height:16px;font-weight:700;cursor:pointer;z-index:1;background:#fff}#evs-ed .evs-ed-actif.oui{color:#15803d;border-color:#16a34a}#evs-ed .evs-ed-actif.oui:hover{background:#16a34a;color:#fff}#evs-ed .evs-ed-actif.non{border-color:#dc2626;background:linear-gradient(to bottom right,#fff calc(50% - 1.5px),#dc2626 calc(50% - 1.5px) calc(50% + 1.5px),#fff calc(50% + 1.5px))}#evs-ed .evs-ed-actif.non:hover{background:linear-gradient(to bottom right,#fee2e2 calc(50% - 1.5px),#dc2626 calc(50% - 1.5px) calc(50% + 1.5px),#fee2e2 calc(50% + 1.5px))}#evs-ed .evs-ed-carte.inactif i,#evs-ed .evs-ed-carte.inactif b,#evs-ed .evs-ed-carte.inactif small,#evs-ed .evs-ed-carte.inactif .evs-ed-badge{opacity:.4}' +
      '#evs-ed .evs-ed-actif[data-tip]:hover::after,#evs-ed .evs-ed-actif[data-tip]:focus::after{content:attr(data-tip);position:absolute;z-index:100000;right:-4px;bottom:calc(100% + 8px);width:max-content;max-width:230px;padding:8px 10px;border-radius:6px;background:#1f2937;color:#fff;font:400 12px/1.4 sans-serif;text-align:left;white-space:normal;box-shadow:0 4px 14px rgba(0,0,0,.3);pointer-events:none}' +
      '#evs-ed .evs-ed-carte{position:relative}#evs-ed .evs-ed-croix{position:absolute;top:4px;right:4px;width:22px;height:22px;border-radius:50%!important;box-shadow:none!important;border:1px solid #fca5a5;background:#fff;color:#b91c1c;font-size:15px;line-height:18px;padding:0;cursor:pointer;z-index:1}#evs-ed .evs-ed-croix:hover{background:#dc2626;color:#fff}' +
      '#evs-ed .btn[disabled],#evs-ed .btn-file[disabled]{opacity:.45;filter:grayscale(1);cursor:not-allowed;pointer-events:none;box-shadow:none}#evs-ed #evs-ed-zipx[disabled],#evs-ed #evs-ed-jsonx[disabled]{pointer-events:auto}' +
      '#evs-ed .evs-ed-info{font-size:16px;color:#6b7280;cursor:help;vertical-align:middle}#evs-ed .evs-ed-info:hover,#evs-ed .evs-ed-info:focus{color:#2563eb;outline:none}' +
      '#evs-ed .evs-ed-cartes{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:10px}@media (max-width:700px){#evs-ed .evs-ed-cartes{grid-template-columns:repeat(3,minmax(0,1fr))}}' +
      '#evs-ed .evs-ed-carte{border:2px solid #e5e7eb;border-radius:12px;padding:10px;cursor:pointer;background:#fafafa}#evs-ed .evs-ed-carte.on{border-color:#2563eb;background:#eff6ff}' +
      '#evs-ed .evs-ed-carte i{display:block;height:38px;border-radius:8px;margin-bottom:6px}#evs-ed .evs-ed-carte small{color:#6b7280;display:block}' +
      '#evs-ed .evs-ed-badge{font-size:10px;background:#e5e7eb;border-radius:99px;padding:1px 6px;margin-left:3px;white-space:nowrap;display:inline-block}' +
      '#evs-ed .evs-ed-barre{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px}' +
      '#evs-ed .evs-ed-grille{display:grid;grid-template-columns:minmax(0,1fr) 340px;gap:16px}' +
      '#evs-ed .evs-ed-onglets{display:flex;gap:6px;margin-bottom:10px}#evs-ed .evs-ed-onglets button{flex:1;border:1px solid #d1d5db;background:#fff;border-radius:9px;padding:7px;cursor:pointer}#evs-ed .evs-ed-onglets button.on{background:#1f2937;color:#fff;border-color:#1f2937}' +
      '#evs-ed details{border:1px solid #e5e7eb;border-radius:10px;margin-bottom:8px;padding:0 12px}#evs-ed summary{cursor:pointer;padding:9px 0;font-weight:600;list-style:none;display:flex;align-items:center;gap:8px}#evs-ed summary::-webkit-details-marker{display:none}#evs-ed summary::before{content:"\\25B8";display:inline-block;width:16px;height:16px;line-height:16px;text-align:center;border-radius:4px;background:#e5e7eb;color:#374151;font-size:12px}#evs-ed details[open]>summary::before{content:"\\25BE"}#evs-ed summary:hover{color:#2563eb}#evs-ed summary:hover::before{background:#dbeafe}' +
      '#evs-ed .evs-ed-champ{display:flex;align-items:center;gap:10px;margin:0 0 10px}#evs-ed .evs-ed-champ label{flex:1;margin:0;font-weight:400}#evs-ed .evs-ed-champ small{display:block;color:#6b7280}' +
      '#evs-ed .evs-ed-champ select,#evs-ed .evs-ed-champ input[type=text]{flex:1;min-width:0;padding:6px;border:1px solid #d1d5db;border-radius:8px}' +
      /* Thème sombre de Jeedom : listes et champs gardent leurs couleurs claires, lisibles sur la fenêtre blanche */
      '#evs-ed{color-scheme:light}#evs-ed option{background:#fff !important;color:#111827 !important}#evs-ed select,#evs-ed input[type=text]{background-color:#fff !important;color:#111827 !important;border:1px solid #6b7280 !important;border-radius:8px !important;box-shadow:inset 0 1px 2px #0000000d !important;height:36px !important;padding:4px 10px !important}#evs-ed select{-webkit-appearance:none !important;appearance:none !important;padding-right:32px !important;cursor:pointer;background-image:url(data:image/svg+xml,%3Csvg%20xmlns=%22http://www.w3.org/2000/svg%22%20width=%2214%22%20height=%2214%22%20viewBox=%220%200%2024%2024%22%20fill=%22none%22%20stroke=%22%23374151%22%20stroke-width=%223%22%20stroke-linecap=%22round%22%20stroke-linejoin=%22round%22%3E%3Cpath%20d=%22M6%209l6%206%206-6%22/%3E%3C/svg%3E) !important;background-repeat:no-repeat !important;background-position:right 10px center !important}#evs-ed select:hover{border-color:#2563eb !important;background-color:#f8fafc !important}#evs-ed select:focus,#evs-ed input[type=text]:focus{outline:2px solid #93c5fd !important;border-color:#2563eb !important}#evs-ed input[type=text]:disabled{background:#f3f4f6 !important;color:#6b7280 !important}#evs-ed .evs-ed-champ input[type=color]{width:46px;height:34px;border:1px solid #d1d5db;border-radius:8px;padding:2px;background:#fff}' +
      '#evs-ed .evs-ed-apercu{position:sticky;top:8px;align-self:start}#evs-ed .evs-ed-apercu h4{margin:0 0 8px;font-size:14px;color:#6b7280}' +
      '#evs-ed .evs-ed-tuile{overflow:hidden;box-shadow:0 2px 10px #0003}#evs-ed .evs-ed-haut{display:flex;align-items:center;gap:8px;padding:10px 12px;border-bottom:1px solid #ffffff22}' +
      '#evs-ed .evs-ed-btn{display:inline-flex;align-items:center;gap:4px;font-size:12px}#evs-ed .evs-ed-ico{width:36px;height:36px;flex:none}#evs-ed .evs-ed-reglages{gap:10px;flex-wrap:wrap}' +
      '#evs-ed .evs-ed-corps{padding:12px;display:flex;gap:10px;align-items:center}#evs-ed .evs-ed-poch{width:64px;height:64px;flex:none}' +
      '#evs-ed .evs-ed-bar{height:5px;border-radius:9px;margin:4px 12px 10px}#evs-ed .evs-ed-bar i{display:block;width:40%;height:100%;border-radius:9px}' +
      '#evs-ed .evs-ed-bas{display:flex;justify-content:center;padding:10px;background:rgba(0,0,0,.2)}#evs-ed .evs-ed-aff{padding:8px 16px;border-radius:6px;font-size:12px;letter-spacing:.1em;min-width:150px;text-align:center}' +
      '#evs-ed .evs-ed-ctl{list-style:none;padding:0;margin:10px 0}#evs-ed .evs-ed-ctl li{padding:5px 0;border-bottom:1px solid #f3f4f6}#evs-ed .ok{color:#15803d}#evs-ed .ko{color:#b91c1c}' +
      '#evs-ed .evs-ed-import{border:2px dashed #cbd5e1;border-radius:12px;padding:18px 12px;text-align:center;color:#64748b;margin-top:12px;transition:background .15s,border-color .15s}' +
      '#evs-ed .evs-ed-ou{margin:8px 0;display:flex;align-items:center;justify-content:center;gap:8px}#evs-ed .evs-ed-actions{display:flex;gap:14px;justify-content:center;flex-wrap:wrap;margin-top:4px}#evs-ed .evs-ed-actions a{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:8px;font-weight:600;cursor:pointer;text-decoration:none}#evs-ed .evs-ed-b-importer{background:#16a34a;color:#fff;border:2px solid #16a34a}#evs-ed .evs-ed-b-importer:hover{background:#15803d;color:#fff}#evs-ed .evs-ed-b-importer[disabled]{opacity:.45;pointer-events:none}#evs-ed .evs-ed-b-annuler{background:#fff;color:#b91c1c;border:2px solid #fca5a5}#evs-ed .evs-ed-b-annuler:hover{background:#fee2e2;color:#991b1b}#evs-ed .evs-ed-zipok{color:#15803d;margin-bottom:8px}#evs-ed .evs-ed-zipko{color:#b91c1c;text-align:left;margin:0 auto 8px;max-width:640px}#evs-ed .evs-ed-zipko ul{margin:6px 0 0;padding-left:20px}' +
      '#evs-ed .evs-ed-import.survol{border-color:#2563eb;background:#eff6ff;color:#1d4ed8}#evs-ed .evs-ed-import.off{opacity:.5}'
  }

  function construire() {
    $('#evs-ed, #evs-ed-style').remove()
    $('head').append('<style id="evs-ed-style">' + S.data.cssPolices + css() + '</style>')
    $('body').append('<div id="evs-ed"><div class="evs-ed-fen" role="dialog" aria-label="Éditer et gérer les templates">' + CROIX +
      '<h2>Éditer et gérer les templates <span class="evs-ed-info" tabindex="0" data-tip="Créez votre propre apparence de tuile en 3 étapes, sans écrire de code. Les templates livrés ne sont jamais modifiés : on les copie." aria-label="Créez votre propre apparence de tuile en 3 étapes, sans écrire de code. Les templates livrés ne sont jamais modifiés : on les copie."><i class="fas fa-info-circle"></i></span></h2>' +
      '<div class="evs-ed-etapes"><button data-e="1"><b>1. Choisir</b>un point de départ</button><button data-e="2"><b>2. Personnaliser</b>couleurs, polices, formes…</button><button data-e="3"><b>3. Enregistrer</b>vérifier, enregistrer, exporter</button></div>' +
      '<div class="evs-ed-limite" id="evs-ed-limite" hidden></div><div class="evs-ed-pan" id="evs-ed-pan"></div></div></div>')
    $('#evs-ed-fermer').on('click', fermer)
    $('#evs-ed').on('click', function (e) { if (e.target.id == 'evs-ed') fermer() })
    // Un fichier lâché hors de la zone de dépôt ne doit pas ouvrir le fichier dans le navigateur
    $('#evs-ed').on('dragover drop', function (e) { e.preventDefault() })
    $('#evs-ed .evs-ed-etapes button').on('click', function () { var e = +$(this).data('e'); if (e == 1 || S.t) aller(e) })
  }
  function fermer() { $('#evs-ed, #evs-ed-style').remove(); S = null }

  function aller(n) {
    S.etape = n
    $('#evs-ed .evs-ed-etapes button').each(function () { $(this).toggleClass('on', +$(this).data('e') == n) })
    alerteLimite()
    if (n == 1) etape1(); else if (n == 2) etape2(); else etape3()
    document.getElementById('evs-ed').scrollTop = 0
  }

  /* Bandeau jaune : une phrase courte + détail en info-bulle (entrées : texte HTML court, texte détaillé sans guillemets doubles) */
  function bulle(court, detail) {
    return '<p class="evs-ed-aide">' + court + ' <span class="evs-ed-info" tabindex="0" data-tip="' + detail + '" aria-label="' + detail + '"><i class="fas fa-info-circle"></i></span></p>'
  }

  /* ---------- Étape 1 : choisir ---------- */
  function etape1() {
    alerteLimite()
    var carte = function (t) {
      return '<div class="evs-ed-carte' + (S.choix == t.id ? ' on' : '') + (t.actif === false ? ' inactif' : '') + '" data-id="' + echapper(t.id) + '"><button type="button" class="evs-ed-actif ' + (t.actif === false ? 'non' : 'oui') + '" data-act="' + echapper(t.id) + '" data-tip="' + (t.actif === false ? 'Activer/désactiver ce template' : 'Activer/désactiver ce template') + '" aria-label="' + (t.actif === false ? 'Activer ce template' : 'Désactiver ce template') + '">' + (t.actif === false ? '' : '✓') + '</button>' + (t.livre ? '' : '<button type="button" class="evs-ed-croix" data-sup="' + echapper(t.id) + '" title="Supprimer ce template" aria-label="Supprimer ce template">×</button>') + '<i style="background:' + echapper(t.fond) + ';box-shadow:inset 0 -6px 0 ' + echapper(t.accent) + '"></i><b>' + echapper(t.nom) + '</b>' +
        (t.livre ? '<span class="evs-ed-badge">livré 🔒</span>' : '<span class="evs-ed-badge">custom</span>') + '<small>sombre + clair</small></div>'
    }
    var livres = S.data.templates.filter(function (t) { return t.livre }), perso = S.data.templates.filter(function (t) { return !t.livre })
    var h = '<div class="evs-ed-aides">' +
      bulle('<b>À quoi ça sert ?</b> Choisir un modèle de départ à copier.', 'Un template est l\'apparence de la tuile (couleurs, polices, icônes, afficheur). Choisissez-en un proche de ce que vous voulez, puis copiez-le avec « Dupliquer et modifier ». Les templates livrés ne sont jamais modifiés.') +
      bulle('<b>Bon à savoir</b> Appliqué à la tuile principale seulement.', 'Un template ne change que la tuile principale du tableau de bord. Les fenêtres de sélection et de configuration (entrées, sorties, radios, réglages…) gardent leur apparence habituelle. La coche verte / croix rouge en bas à droite de chaque carte active ou désactive un template : désactivé, il n\'apparaît plus dans la liste « Template » de l\'équipement ni dans les flèches de la tuile (un équipement qui l\'utilise déjà le garde). Ce réglage vaut pour tout le plugin.') + '</div>' +
      '<h4 class="evs-ed-titre-liste">Templates livrés avec le plugin <small>(non modifiables, à dupliquer)</small></h4><div class="evs-ed-cartes">' + livres.map(carte).join('') + '</div>' +
      '<h4 class="evs-ed-titre-liste">Mes templates (custom) <span class="evs-ed-compte' + (limite() ? ' plein' : '') + '">' + perso.length + ' / ' + maxPerso() + '</span></h4>' +
      (perso.length ? '<div class="evs-ed-cartes">' + perso.map(carte).join('') : '<div class="evs-ed-vide">Aucun template personnel pour l\'instant. Dupliquez un template livré ou importez un ZIP.')
    h += '</div><div class="evs-ed-barre"><a class="btn btn-primary" id="evs-ed-dup"' + (S.choix && !limite() ? '' : ' disabled') + '>Dupliquer et modifier</a>' +
      '<span class="evs-ed-info" tabindex="0" style="align-self:center" data-tip="Dupliquer et modifier crée votre propre copie du template choisi (livré ou custom) et l\'ouvre pour la personnaliser. L\'original n\'est jamais changé. Votre copie compte dans la limite de 10 templates custom." aria-label="Aide : Dupliquer et modifier"><i class="fas fa-info-circle"></i></span>' +
      '<a class="btn btn-default" id="evs-ed-mod"' + (S.choix && !choisi().livre ? '' : ' disabled') + '>Modifier (custom templates seulement)</a>' +
      '<span class="evs-ed-info" tabindex="0" style="align-self:center" data-tip="Modifier ouvre un de vos templates custom pour changer ses réglages. C\'est aussi là que se trouvent les exports : à l\'étape 3, « Exporter en ZIP » (template complet, réimportable) et « Exporter le détail (JSON) » (réglages seuls). Un template livré ne se modifie pas : dupliquez-le d\'abord." aria-label="Aide : Modifier et exports"><i class="fas fa-info-circle"></i></span></div>' +
      '<div class="evs-ed-import' + (limite() ? ' off' : '') + '" id="evs-ed-depot">' + zoneImport() + '</div>'
    $('#evs-ed-pan').html(h)
    $('.evs-ed-carte').on('click', function () { S.choix = $(this).data('id'); etape1() })
    $('#evs-ed-dup').on('click', function () { if (S.choix && !limite()) charger(S.choix, 'creer') })
    $('#evs-ed-mod').on('click', function () { if (S.choix && !choisi().livre) charger(S.choix, 'modifier') })
    // Croix d'une carte custom : supprime ce template (après confirmation), sans le sélectionner
    $('.evs-ed-croix').on('click', function (e) { e.stopPropagation(); supprimer($(this).data('sup')) })
    // Coche verte / croix rouge : active ou désactive le template (sans le sélectionner)
    $('.evs-ed-actif').on('click', function (e) { e.stopPropagation(); activer($(this).data('act')) })
    $('#evs-ed-zip').on('change', importer)
    $('#evs-ed-importer').on('click', envoyerZip)
    $('#evs-ed-annuler-zip').on('click', function () { S.zip = null; etape1() })
    // Glisser-déposer d'un ZIP sur la zone (inactif à la limite des templates personnels)
    var depot = $('#evs-ed-depot')
    depot.on('dragenter dragover', function (e) { e.preventDefault(); if (!limite()) depot.addClass('survol') })
    depot.on('dragleave', function (e) { if (!this.contains(e.relatedTarget)) depot.removeClass('survol') })
    depot.on('drop', function (e) {
      e.preventDefault(); depot.removeClass('survol')
      var fs = e.originalEvent.dataTransfer && e.originalEvent.dataTransfer.files
      if (fs && fs.length) controlerZip(fs[0])
    })
  }
  // Limite des templates personnels (10, donnée par le serveur) : compte, atteinte ou non
  function maxPerso() { return S.data.maxPerso || 10 }
  function nbPerso() { return S.data.templates.filter(function (t) { return !t.livre }).length }
  function limite() { return nbPerso() >= maxPerso() }
  // Message d'alerte en haut de la fenêtre quand la limite est atteinte (création et import bloqués)
  function alerteLimite() {
    $('#evs-ed-limite').prop('hidden', !limite()).html('<b>⚠ Limite atteinte : ' + nbPerso() + ' / ' + maxPerso() + ' templates personnels.</b> Pour en créer ou en importer un autre, supprimez d\'abord un de vos templates (étape 1, liste « Mes templates »). Vous pouvez toujours modifier ceux que vous avez.')
  }
  function choisi() { return S.data.templates.filter(function (t) { return t.id == S.choix })[0] }
  function charger(id, mode) {
    appel('lireTemplate', { id: id }, function (t) {
      delete t.livre
      S.mode = mode; S.touche = {}; S.variante = 'sombre'; S.idInitial = mode == 'modifier' ? id : null
      if (mode == 'creer') { t.id = ''; t.nom = t.nom + ' perso'; t.licence = 'Création personnelle'; t.famille = t.famille || 'Personnel' }
      S.t = t
      aller(2)
    })
  }
  // Active ou désactive un template : retiré (ou remis) dans la liste de l'équipement et les flèches de la tuile
  function activer(id) {
    var c = S.data.templates.filter(function (t) { return t.id == id })[0]
    if (!c) return
    var actif = c.actif === false
    appel('activerTemplate', { id: id, actif: actif ? 1 : 0 }, function () {
      c.actif = actif
      ;(window.evsTplDefinir || $.noop)(id, null, actif)
      etape1()
    })
  }
  // Supprime le template id (croix de sa carte), après confirmation ; un template livré ne se supprime jamais
  function supprimer(id) {
    var c = S.data.templates.filter(function (t) { return t.id == id })[0]
    if (!c || c.livre) return
    window.eversoloDemander({ titre: 'Supprimer le template', texte: 'Supprimer définitivement le template « ' + c.nom + ' » ?', note: 'Impossible à annuler. Les équipements qui l\'utilisent repasseront sur l\'affichage Studio.', ok: 'Supprimer', icone: 'fas fa-trash-alt', danger: true }).then(function (ok) {
      if (!ok) return
      appel('supprimerTemplate', { id: c.id }, function () {
        S.data.templates = S.data.templates.filter(function (t) { return t.id != c.id })
        ;(window.evsTplRetirer || $.noop)(c.id)
        if (S.choix == c.id) S.choix = null
        etape1()
      })
    })
  }
  // Contenu de la zone d'import selon l'état : en attente, ZIP contrôlé et valide (bouton « Importer »), ou erreurs du contrôle
  function zoneImport() {
    // « ou Choisir un ZIP » toujours sur sa propre ligne, avec son icône
    var choix = '<div class="evs-ed-ou">ou <span class="btn btn-default btn-file"' + (limite() ? ' disabled' : '') + '><i class="fas fa-file-import"></i> Choisir un ZIP<input type="file" id="evs-ed-zip" accept=".zip"' + (limite() ? ' disabled' : '') + '></span></div>'
    if (S.zip && S.zip.ok) {
      return '<div class="evs-ed-zipok">✓ <b>' + echapper(S.zip.fichier.name) + '</b> est valide : template « ' + echapper(S.zip.nom) + ' ». Il n\'est pas encore importé.</div>' +
        '<div class="evs-ed-actions"><a class="evs-ed-b-importer" id="evs-ed-importer"' + (limite() ? ' disabled' : '') + '><i class="fas fa-check"></i> Importer</a>' +
        '<a class="evs-ed-b-annuler" id="evs-ed-annuler-zip"><i class="fas fa-times"></i> Annuler</a></div>'
    }
    if (S.zip && !S.zip.ok) {
      return '<div class="evs-ed-zipko"><b>✗ ' + echapper(S.zip.fichier.name) + ' ne peut pas être importé :</b><ul>' + S.zip.erreurs.map(function (e) { return '<li>' + echapper(e) + '</li>' }).join('') + '</ul></div>' +
        '<div>Corrigez le ZIP, puis glissez-le de nouveau ici</div>' + choix
    }
    return '<div><b>Vous avez déjà un template en ZIP ?</b> Glissez-le ici</div>' + choix + '<small>Il est d\'abord contrôlé en entier, puis vous validez l\'import.</small>'
  }
  // Fichier choisi avec le bouton : même contrôle que le glisser-déposer
  function importer() {
    var f = this.files && this.files[0]
    this.value = ''
    if (f) controlerZip(f)
  }
  // Contrôle seul d'un ZIP (format, contenu, limite) : rien n'est importé, le résultat s'affiche dans la zone
  function controlerZip(f) {
    if (limite()) return
    if (!/\.zip$/i.test(f.name)) { S.zip = { ok: false, fichier: f, erreurs: ['Ce n\'est pas un fichier .zip.'] }; etape1(); return }
    var d = new FormData(); d.append('action', 'importerTemplate'); d.append('controle', '1'); d.append('file', f)
    $.ajax({ url: AJAX, type: 'POST', data: d, processData: false, contentType: false, dataType: 'json',
      success: function (r) {
        if (r.state != 'ok') S.zip = { ok: false, fichier: f, erreurs: String(r.result).split('\n').map(function (l) { return l.replace(/^- /, '') }).filter(function (l) { return l && !/^Import refus/.test(l) }) }
        else S.zip = { ok: true, fichier: f, id: r.result.id, nom: r.result.nom }
        etape1()
      },
      error: function () { S.zip = { ok: false, fichier: f, erreurs: ['Erreur du serveur pendant le contrôle.'] }; etape1() } })
  }
  // Import réel du ZIP déjà contrôlé (bouton « Importer ») ; le serveur recontrôle tout avant d'écrire
  function envoyerZip() {
    if (!S.zip || !S.zip.ok || limite()) return
    var f = S.zip.fichier
    var d = new FormData(); d.append('action', 'importerTemplate'); d.append('file', f)
    $.ajax({ url: AJAX, type: 'POST', data: d, processData: false, contentType: false, dataType: 'json',
      success: function (r) {
        if (r.state != 'ok') { S.zip = { ok: false, fichier: f, erreurs: String(r.result).split('\n').map(function (l) { return l.replace(/^- /, '') }).filter(function (l) { return l && !/^Import refus/.test(l) }) }; etape1(); return }
        S.zip = null
        $.fn.showAlert({ message: 'Template importé. Il apparaît dans la liste « Mes templates ».', level: 'success' })
        appel('editeurDonnees', {}, function (dd) {
          S.data = dd; S.choix = r.result.id
          // Page de l'équipement : le nouveau template rejoint la liste « Template »
          var t = dd.templates.filter(function (x) { return x.id == r.result.id })[0], nom = (t ? t.nom : r.result.id) + ' - custom'
          ;(window.evsTplDefinir || $.noop)(r.result.id, nom, null)
          etape1()
        })
      } })
  }

  /* ---------- Étape 2 : personnaliser ---------- */
  function champCouleur(cle, titre, aide) {
    var v = S.t[S.variante][cle], h = hex(v), grad = !S.touche[S.variante + cle] && v && !/^#[0-9a-f]{3,8}$/i.test(v)
    return '<div class="evs-ed-champ"><label>' + titre + '<small>' + aide + (grad ? ' (dégradé d\'origine : choisir une couleur le remplace)' : '') + '</small></label>' +
      '<input type="color" data-c="' + cle + '" value="' + (h || '#808080') + '"></div>'
  }
  // Épaisseurs proposées + celle du template de départ si elle n'est pas dans la liste (sinon la liste afficherait « Fin » à tort)
  function traitsAvec(courant) {
    var o = $.extend({}, TRAITS)
    if (!(String(courant) in o)) o[courant] = 'Celle du template (' + courant + ')'
    return o
  }
  function sel(id, options, courant) {
    var h = '<select data-s="' + id + '">'
    for (var k in options) h += '<option value="' + echapper(k) + '"' + (String(k) == String(courant) ? ' selected' : '') + '>' + echapper(options[k]) + '</option>'
    return h + '</select>'
  }
  function etape2() {
    var t = S.t, pol = {}
    S.data.polices.forEach(function (p) { pol[p] = p })
    var typeAff = t[S.variante].afficheur.type
    var h = bulle('<b>Comment faire ?</b> Changez une valeur, l\'aperçu suit.', 'L\'aperçu se met à jour tout de suite. Chaque template a une version sombre et une version claire : réglez les deux.') + '<div class="evs-ed-grille"><div>' +
      '<div class="evs-ed-onglets"><button data-v="sombre" class="' + (S.variante == 'sombre' ? 'on' : '') + '">☾ Variante sombre</button><button data-v="clair" class="' + (S.variante == 'clair' ? 'on' : '') + '">☀ Variante claire</button></div>' +
      '<details open><summary>🎨 Couleurs</summary>' + champCouleur('fond', 'Fond de la tuile', 'La couleur principale derrière tout.') + champCouleur('encre', 'Texte', 'Titres, noms, chiffres.') +
      champCouleur('accent', 'Couleur d\'accent', 'Boutons actifs, barre de progression.') + champCouleur('bouton', 'Fond des boutons', 'Boutons ronds et pastilles.') + '</details>' +
      '<details open><summary>🔤 Polices</summary>' +
      '<div class="evs-ed-champ"><label>Titre du morceau<small>Seules les polices fournies sont proposées.</small></label>' + sel('ptitre', pol, t.polices.titre.famille) + '</div>' +
      '<div class="evs-ed-champ"><label>Texte courant</label>' + sel('pcorps', pol, t.polices.corps.famille) + '</div>' +
      '<div class="evs-ed-champ"><label>Chiffres (fréquence, temps)</label>' + sel('pnombres', pol, t.polices.nombres.famille) + '</div></details>' +
      '<details><summary>⬭ Formes</summary><div class="evs-ed-champ"><label>Coins de la tuile</label>' + sel('coins', COINS, t.formes.rayon) + '</div></details>' +
      '<details><summary>◎ Icônes de la ligne du haut</summary>' +
      '<div class="evs-ed-champ"><label>Cadre autour de l\'icône</label>' + sel('cadre', CADRES, t.icones.cadre) + '</div>' +
      '<div class="evs-ed-champ"><label>Épaisseur du trait</label>' + sel('trait', traitsAvec(t.icones.trait), t.icones.trait) + '</div>' +
      '<p class="text-muted" style="margin:0 0 10px">Pour des icônes dessinées par vous (SVG 24 × 24), préparez un ZIP selon le guide, puis importez-le à l\'étape 1.</p></details>' +
      '<details><summary>📊 Afficheur (vumètre, tubes…)</summary><div class="evs-ed-champ"><label>Type d\'afficheur<small>Décoratif : animé seulement pendant la lecture.</small></label>' + sel('aff', AFFICHEURS, typeAff) + '</div></details>' +
      '</div><div class="evs-ed-apercu"><h4>Aperçu en direct</h4><div id="evs-ed-tuile"></div></div></div>' +
      '<div class="evs-ed-barre"><a class="btn btn-default" data-go="1">← Retour</a><a class="btn btn-primary" data-go="3">Suivant : vérifier →</a></div>'
    $('#evs-ed-pan').html(h)
    $('.evs-ed-onglets button').on('click', function () { S.variante = $(this).data('v'); etape2() })
    $('#evs-ed-pan [data-go]').on('click', function () { aller(+$(this).data('go')) })
    $('#evs-ed-pan input[type=color]').on('input', function () { couleur($(this).data('c'), this.value) })
    $('#evs-ed-pan select').on('change', function () { reglage($(this).data('s'), this.value) })
    apercu()
  }
  // Une couleur change : les teintes qui en dépendent (texte sur accent, fond de pastille active, halo) suivent
  function couleur(cle, val) {
    var v = S.t[S.variante]
    S.touche[S.variante + cle] = true
    v[cle] = val
    if (cle == 'accent') {
      var c = rgb(val), lum = 0.299 * c[0] + 0.587 * c[1] + 0.114 * c[2]
      v.surAccent = lum > 150 ? '#111111' : '#ffffff'
      v.puceActive = 'rgba(' + c.join(',') + ',.14)'
      if (v.halo && v.halo != 'none') v.halo = '0 0 18px rgba(' + c.join(',') + ',.6)'
    }
    apercu()
  }
  function reglage(id, val) {
    var t = S.t
    if (id == 'ptitre') t.polices.titre.famille = val
    else if (id == 'pcorps') t.polices.corps.famille = val
    else if (id == 'pnombres') t.polices.nombres.famille = val
    else if (id == 'coins') { t.formes.rayon = val; t.formes.joue = val }
    else if (id == 'cadre') t.icones.cadre = val
    else if (id == 'trait') t.icones.trait = parseFloat(val)
    else if (id == 'aff') {
      var d = S.data.afficheursDefauts[val]
      if (d) { t.sombre.afficheur = JSON.parse(JSON.stringify(d.sombre)); t.clair.afficheur = JSON.parse(JSON.stringify(d.clair)) }
    }
    apercu()
  }
  // Tracés et cadres repris de la tuile (core/template/dashboard/eversolo.html) pour un aperçu fidèle des icônes du haut
  var TRACES = {
    power: 'M12 3v8M7 6.5a8 8 0 1010 0', restart: 'M20 12a8 8 0 11-2.6-5.9M20 4v5h-5', advanced: 'M4 7h9M17 7h3M13 4.5v5M4 17h3M11 17h9M7 14.5v5',
    light: 'M9 18h6M10 21h4M12 3a6 6 0 00-3.5 10.9V16h7v-2.1A6 6 0 0012 3z', screen: 'M3 4h18v12H3zM8 20h8M12 16v4',
    input: 'M3 12h10M9 8l4 4-4 4M13 4h7v16h-7', output: 'M10 12h11M17 8l4 4-4 4M10 4H4v16h6'
  }
  // Cadre SVG (grille 48) aux couleurs de la variante : A accent, L bord des boutons, F fond des boutons
  function cadreSvg(nom, A, L, F) {
    if (nom == 'dial') { var d = ''; for (var i = 0; i < 15; i++) d += '<line x1="24" y1="2.5" x2="24" y2="' + (i % 3 ? 5 : 7) + '" stroke="' + A + '" stroke-width="1" transform="rotate(' + (i * 15 - 105) + ' 24 24)"/>'; return d }
    return ({
      none: '',
      ring: '<circle cx="24" cy="24" r="21" fill="none" stroke="' + A + '" stroke-width="1.2"/><circle cx="24" cy="24" r="18" fill="none" stroke="' + L + '"/>',
      sq2: '<rect x="3" y="3" width="42" height="42" rx="4" fill="none" stroke="' + A + '" stroke-width="1"/><rect x="6" y="6" width="36" height="36" rx="2" fill="none" stroke="' + A + '" stroke-width=".6" opacity=".6"/>',
      plate: '<rect x="2" y="2" width="44" height="44" rx="3" fill="' + F + '" stroke="' + L + '" stroke-width="1.5"/><circle cx="6" cy="6" r="1.2" fill="' + L + '"/><circle cx="42" cy="6" r="1.2" fill="' + L + '"/><circle cx="6" cy="42" r="1.2" fill="' + L + '"/><circle cx="42" cy="42" r="1.2" fill="' + L + '"/>',
      arch: '<path d="M7 41V25a17 17 0 0134 0v16a2.5 2.5 0 01-2.5 2.5h-29A2.5 2.5 0 017 41z" fill="' + A + '" fill-opacity=".1" stroke="' + A + '" stroke-width="1.4" stroke-linejoin="round"/>',
      rack: '<rect x="3" y="3" width="42" height="42" rx="3" fill="' + F + '" stroke="' + L + '" stroke-width="1.5"/><rect x="3" y="3" width="42" height="7" fill="' + L + '"/><circle cx="8" cy="6.5" r="1.4" fill="' + F + '"/><circle cx="40" cy="6.5" r="1.4" fill="' + F + '"/><rect x="14" y="5" width="20" height="3" rx="1" fill="' + A + '"/>',
      glass: '<circle cx="24" cy="24" r="21" fill="' + A + '" fill-opacity=".14"/><circle cx="24" cy="24" r="21" fill="none" stroke="' + A + '" stroke-opacity=".5"/>',
      deco: '<path d="M14 3h20l11 11v20L34 45H14L3 34V14z" fill="none" stroke="' + A + '" stroke-width="1"/><path d="M15.5 6.5h17l9 9v17l-9 9h-17l-9-9v-17z" fill="none" stroke="' + A + '" stroke-width=".5" opacity=".7"/>',
      bar: '<rect x="10" y="43" width="28" height="3" fill="' + A + '"/>'
    })[nom] || ''
  }
  // Icône du haut de l'aperçu : cadre + tracé, avec le trait, les extrémités, le remplissage et le halo du template
  function iconeHaut(slot, t, v) {
    var ic = t.icones, A = hex(v.accent) || v.accent, L = hex(v.boutonBord) || A, F = hex(v.bouton) || 'none'
    var trait = ic.traitAccent ? A : (hex(v.encre) || v.encre)
    var g = '<g transform="' + (ic.cadre == 'arch' ? 'translate(13 15) scale(.92)' : 'translate(12 12)') + '" stroke="' + trait + '" stroke-width="' + ic.trait + '" stroke-linecap="' + (ic.cap || 'round') + '" stroke-linejoin="' + (ic.cap == 'square' ? 'miter' : 'round') + '"' +
      ' fill="' + (ic.remplissage > 0 ? A : 'none') + '"' + (ic.remplissage > 0 ? ' fill-opacity="' + ic.remplissage + '"' : '') + (ic.halo ? ' style="filter:drop-shadow(0 0 2px ' + A + ')"' : '') + '><path d="' + TRACES[slot] + '"/></g>'
    return '<svg class="evs-ed-ico" viewBox="0 0 48 48" aria-hidden="true">' + cadreSvg(ic.cadre, A, L, F) + g + '</svg>'
  }
  function apercu() {
    var t = S.t, v = t[S.variante]
    var bouton = function (slot, lib) { return '<span class="evs-ed-btn">' + iconeHaut(slot, t, v) + (lib ? '<span>' + lib + '</span>' : '') + '</span>' }
    $('#evs-ed-tuile').attr('class', 'evs-ed-tuile').attr('style', 'background:' + v.fond + ';color:' + v.encre + ';border-radius:' + t.formes.rayon + ';font-family:\'' + t.polices.corps.famille + '\',sans-serif').html(
      '<div class="evs-ed-haut">' + bouton('power') + bouton('restart') + bouton('advanced') + '<span style="font-family:\'' + t.polices.titre.famille + '\';font-weight:700">DMP-A10<small style="display:block;font-weight:400;opacity:.7;font-family:\'' + t.polices.corps.famille + '\'">Salon</small></span></div>' +
      '<div class="evs-ed-haut evs-ed-reglages">' + bouton('light') + bouton('screen', 'Écran') + bouton('input', 'Entrée') + bouton('output', 'Sortie') + '</div>' +
      '<div class="evs-ed-corps"><div class="evs-ed-poch" style="border-radius:calc(' + t.formes.rayon + ' / 2);background:linear-gradient(135deg,' + v.accent + ',#0008)"></div><div><div style="font-family:\'' + t.polices.titre.famille + '\';font-weight:' + t.polices.titre.graisse + '">Les heures claires</div>' +
      '<div style="opacity:.7;font-size:13px">Collectif Lagune · Rivage nord</div><div style="font-family:\'' + t.polices.nombres.famille + '\';color:' + v.accent + ';font-size:14px">FLAC · 96 kHz · 24 bits</div></div></div>' +
      '<div class="evs-ed-bar" style="background:' + v.piste + '"><i style="background:' + v.accent + '"></i></div>' +
      '<div class="evs-ed-bas">' + afficheurStatique(v.afficheur.type) + '</div>')
    // Réglages de l'afficheur : mêmes variables que la tuile (--evs-aff-<réglage en minuscules>)
    var vars = '--evs-accent:' + v.accent + ';'
    Object.keys(v.afficheur).forEach(function (k) { if (k != 'type') vars += '--evs-aff-' + k.toLowerCase() + ':' + v.afficheur[k] + ';' })
    $('#evs-ed-tuile').attr('style', $('#evs-ed-tuile').attr('style') + ';' + vars)
  }


  /* Afficheur de l'aperçu : même dessin que la tuile, figé (pas d'animation). Entrée : type d'afficheur ; sortie : HTML */
  function afficheurStatique(type) {
    var n = function (k, f) { var b = ''; for (var i = 0; i < k; i++) b += '<i' + (f ? ' style="transform:scaleY(' + f(i) + ')"' : '') + '></i>'; return b }
    var P = function (x, y, a, r, e) { return (x + r * Math.sin(a)).toFixed(1) + '" ' + e + '="' + (y - r * Math.cos(a)).toFixed(1) }
    var h = ''
    if (type == 'vu') {
      var un = function (x, cl) {
        var t = ''
        for (var i = 0; i <= 8; i++) { var a = (-50 + i * 12.5) * Math.PI / 180; t += '<line x1="' + (x + 28 * Math.sin(a)).toFixed(1) + '" y1="' + (36 - 28 * Math.cos(a)).toFixed(1) + '" x2="' + (x + 24 * Math.sin(a)).toFixed(1) + '" y2="' + (36 - 24 * Math.cos(a)).toFixed(1) + '" stroke="var(--evs-aff-echelle)" stroke-width="1"/>' }
        t += '<path d="M' + (x + 28 * Math.sin(0.35)).toFixed(1) + ' ' + (36 - 28 * Math.cos(0.35)).toFixed(1) + ' A28 28 0 0 1 ' + (x + 28 * Math.sin(0.87)).toFixed(1) + ' ' + (36 - 28 * Math.cos(0.87)).toFixed(1) + '" fill="none" stroke="var(--evs-aff-zonerouge)" stroke-width="2.4"/>'
        return t + '<line class="aig ' + cl + '" x1="' + x + '" y1="36" x2="' + x + '" y2="10" stroke="var(--evs-aff-aiguille)" stroke-width="1.3"/>'
      }
      h = '<svg viewBox="0 0 120 40" preserveAspectRatio="none">' + un(30, 'g') + un(90, 'd') + '</svg>'
    } else if (type == 'vu1') {
      var rond = function (cx, cl) {
        var tv = ''
        for (var j = 0; j <= 10; j++) { var al = (-55 + j * 11) * Math.PI / 180; tv += '<line x1="' + (cx + 25 * Math.sin(al)).toFixed(1) + '" y1="' + (36 - 25 * Math.cos(al)).toFixed(1) + '" x2="' + (cx + (j % 5 ? 22 : 20) * Math.sin(al)).toFixed(1) + '" y2="' + (36 - (j % 5 ? 22 : 20) * Math.cos(al)).toFixed(1) + '" stroke="var(--evs-aff-echelle)" stroke-width="' + (j % 5 ? 0.8 : 1.4) + '"/>' }
        tv += '<path d="M' + (cx + 25 * Math.sin(0.5)).toFixed(1) + ' ' + (36 - 25 * Math.cos(0.5)).toFixed(1) + ' A25 25 0 0 1 ' + (cx + 25 * Math.sin(0.96)).toFixed(1) + ' ' + (36 - 25 * Math.cos(0.96)).toFixed(1) + '" fill="none" stroke="var(--evs-aff-zonerouge)" stroke-width="3"/>'
        return '<circle cx="' + cx + '" cy="36" r="3" fill="var(--evs-aff-aiguille)"/>' + tv + '<line class="aig ' + cl + '" x1="' + cx + '" y1="36" x2="' + cx + '" y2="12" stroke="var(--evs-aff-aiguille)" stroke-width="1.5"/>'
      }
      h = '<svg viewBox="0 0 120 40">' + rond(30, 'g') + rond(90, 'd') + '</svg>'
    } else if (type == 'vu2') {
      var lampe = function (cx, cl) {
        var t2 = ''
        for (var k = 0; k <= 10; k++) { var a2 = (-52 + k * 10.4) * Math.PI / 180; var l2 = (k % 5 ? 3 : 5); t2 += '<line x1="' + (cx + 27 * Math.sin(a2)).toFixed(1) + '" y1="' + (38 - 27 * Math.cos(a2)).toFixed(1) + '" x2="' + (cx + (27 - l2) * Math.sin(a2)).toFixed(1) + '" y2="' + (38 - (27 - l2) * Math.cos(a2)).toFixed(1) + '" stroke="' + (k >= 7 ? 'var(--evs-aff-zonerouge)' : 'var(--evs-aff-echelle)') + '" stroke-width="' + (k % 5 ? 0.8 : 1.4) + '"/>' }
        return t2 + '<text x="' + cx + '" y="22" text-anchor="middle" font-size="7" font-family="serif" font-style="italic" fill="var(--evs-aff-echelle)">VU</text><line class="aig ' + cl + '" x1="' + cx + '" y1="38" x2="' + cx + '" y2="9" stroke="var(--evs-aff-aiguille)" stroke-width="1.1"/><circle cx="' + cx + '" cy="38" r="3" fill="var(--evs-aff-aiguille)"/><circle class="voy" cx="' + (cx + 33) + '" cy="7" r="2.2" fill="var(--evs-aff-lampe)"/>'
      }
      h = '<svg viewBox="0 0 160 40" preserveAspectRatio="none"><defs><radialGradient id="evs-ed-vig" cx="50%" cy="100%" r="80%"><stop offset="60%" stop-color="#000" stop-opacity="0"/><stop offset="100%" stop-color="#000" stop-opacity=".55"/></radialGradient></defs><rect width="160" height="40" fill="url(#evs-ed-vig)"/>' + lampe(40, 'g') + lampe(120, 'd') + '</svg>'
    } else if (type == 'barre' || type == 'led') { h = '<b></b><b></b>'
    } else if (type == 'dot') { h = n(5, function (i) { return [.4, .8, .55, 1, .3][i] })
    } else if (type == 'wave') { h = n(10, function (i) { return [.3, .6, .9, .5, 1, .7, .4, .8, .55, .35][i] })
    } else if (type == 'tube') { h = n(4)
    } else if (type == 'dial') {
      var dB = [['−∞', 0], ['−20', .18], ['−10', .4], ['−7', .52], ['−5', .62], ['−3', .74], ['0', .88], ['+3', 1]], tk = ''
      dB.forEach(function (d) {
        var x = 12 + d[1] * 108, rouge = d[1] >= .88, c = rouge ? 'var(--evs-aff-pointeur)' : 'var(--evs-aff-echelle)'
        tk += '<line x1="' + x.toFixed(1) + '" y1="11" x2="' + x.toFixed(1) + '" y2="15" stroke="' + c + '"/><text x="' + x.toFixed(1) + '" y="8" fill="' + c + '" font-size="6.5" text-anchor="middle" font-family="sans-serif">' + d[0] + '</text>'
      })
      h = '<svg viewBox="0 0 128 36">' + tk + '<line x1="12" y1="21" x2="120" y2="21" stroke="var(--evs-aff-echelle)" opacity=".35"/><line x1="12" y1="30" x2="120" y2="30" stroke="var(--evs-aff-echelle)" opacity=".35"/>' +
        '<text x="3" y="23" fill="var(--evs-aff-echelle)" font-size="6" font-family="sans-serif">G</text><text x="3" y="32" fill="var(--evs-aff-echelle)" font-size="6" font-family="sans-serif">D</text>' +
        '<g transform="translate(54 0)"><line x1="0" y1="16.5" x2="0" y2="25.5" stroke="var(--evs-aff-pointeur)" stroke-width="1.6"/></g><g transform="translate(80 0)"><line x1="0" y1="25.5" x2="0" y2="34.5" stroke="var(--evs-aff-pointeur)" stroke-width="1.6"/></g></svg>'
    } else if (type == 'vfd' || type == 'dig') { h = 'FLAC 96 kHz 24 bits' }
    return '<div class="evs-ed-affx t-' + (type == 'vfd' || type == 'dig' ? 'texte' : type) + '">' + h + '</div>'
  }

  /* ---------- Étape 3 : enregistrer ---------- */
  function etape3() {
    var t = S.t
    var h = '<div class="evs-ed-aides">' +
      bulle('<b>Dernière étape.</b> Le template est contrôlé avant l\'enregistrement.', 'Le plugin contrôle votre template comme à l\'import d\'un ZIP. S\'il y a un problème, il vous dit en clair lequel et comment le corriger. Enregistrer n\'est possible que lorsque tout est au vert.') +
      bulle('<b>Exporter</b> Pour un template déjà enregistré.', 'Le ZIP contient tout le template (couleurs, polices, icônes) et se réimporte tel quel, ici ou sur un autre Jeedom. Le JSON ne contient que les réglages, pour les lire ou les partager. L\'export prend la version enregistrée : enregistrez d\'abord vos changements, puis rouvrez le template avec « Modifier ».') + '</div>' +
      '<div class="evs-ed-champ"><label>Nom affiché<small>Il apparaîtra dans la liste avec « - custom ».</small></label><input type="text" id="evs-ed-nom" maxlength="60" value="' + echapper(t.nom) + '"></div>' +
      '<div class="evs-ed-champ"><label>Identifiant<small>Lettres minuscules, chiffres, - et _ (3 à 32).</small></label><input type="text" id="evs-ed-id" maxlength="32" value="' + echapper(t.id) + '"' + (S.mode == 'modifier' ? ' disabled' : '') + '></div>' +
      '<div class="evs-ed-champ"><label>Licence<small>Texte libre, ex. « Création personnelle ».</small></label><input type="text" id="evs-ed-lic" maxlength="200" value="' + echapper(t.licence || '') + '"></div>' +
      '<ul class="evs-ed-ctl" id="evs-ed-ctl"><li>Contrôle en cours…</li></ul>' +
      '<div class="evs-ed-barre"><a class="btn btn-default" data-go="2">← Modifier</a><a class="btn btn-primary" id="evs-ed-enr" disabled>Enregistrer</a>' +
      '<a class="btn btn-default" id="evs-ed-zipx"' + (S.idInitial ? ' title="Télécharge le template enregistré (ZIP complet, réimportable)"' : ' disabled title="Disponible pour un template déjà enregistré"') + '>Exporter en ZIP</a><a class="btn btn-default" id="evs-ed-jsonx"' + (S.idInitial ? ' title="Télécharge le template enregistré (fichier JSON seul)"' : ' disabled title="Disponible pour un template déjà enregistré"') + '>Exporter le détail (JSON)</a></div>'
    $('#evs-ed-pan').html(h)
    $('#evs-ed-pan [data-go]').on('click', function () { aller(+$(this).data('go')) })
    $('#evs-ed-nom').on('input', function () { if (S.mode == 'creer') $('#evs-ed-id').val(slug(this.value)); lire(); controler() })
    $('#evs-ed-id, #evs-ed-lic').on('input', function () { lire(); controler() })
    $('#evs-ed-enr').on('click', enregistrer)
    $('#evs-ed-zipx').on('click', function () { if (S.idInitial) window.location = AJAX + '?action=exporterTemplate&format=zip&id=' + encodeURIComponent(S.idInitial) })
    $('#evs-ed-jsonx').on('click', function () { if (S.idInitial) window.location = AJAX + '?action=exporterTemplate&format=json&id=' + encodeURIComponent(S.idInitial) })
    if (S.mode == 'creer' && !t.id) { t.id = slug(t.nom); $('#evs-ed-id').val(t.id) }
    lire(); controler()
  }
  function lire() {
    S.t.nom = $('#evs-ed-nom').val().trim(); S.t.id = $('#evs-ed-id').val().trim(); S.t.licence = $('#evs-ed-lic').val().trim()
  }
  var minuteur = null
  function controler() {
    clearTimeout(minuteur)
    minuteur = setTimeout(function () {
      if (!S) return
      appel('enregistrerTemplate', { template: JSON.stringify(S.t), mode: S.mode, controle: 1 }, function (r) {
        var l = ''
        if (r.ok) {
          l = '<li class="ok">✓ Nom et identifiant valides</li><li class="ok">✓ Couleurs sombre et clair complètes</li><li class="ok">✓ Polices fournies avec leur licence</li><li class="ok">✓ Icônes du plugin (trait et cadre réglés)</li><li class="ok">✓ Afficheur : tous les réglages renseignés</li>'
        } else {
          r.erreurs.forEach(function (e) { l += '<li class="ko">✗ ' + echapper(e) + '</li>' })
        }
        $('#evs-ed-ctl').html(l)
        $('#evs-ed-enr').attr('disabled', !r.ok).attr('title', r.ok ? '' : 'Corrigez d\'abord le point en rouge')
        S.controle = r.ok
      })
    }, 250)
  }
  function enregistrer() {
    if (!S.controle) return
    lire()
    appel('enregistrerTemplate', { template: JSON.stringify(S.t), mode: S.mode }, function (r) {
      if (!r.ok) { $('#evs-ed-ctl').html(r.erreurs.map(function (e) { return '<li class="ko">✗ ' + echapper(e) + '</li>' }).join('')); return }
      var nom = S.t.nom + ' - custom', id = r.id
      ;(window.evsTplDefinir || $.noop)(id, nom, null)
      fermer()
      $.fn.showAlert({ message: 'Template « ' + echapper(nom) + ' » enregistré. Choisissez-le dans la liste « Template », puis enregistrez l\'équipement.', level: 'success' })
    })
  }

  $(document).off('click.evsEd').on('click.evsEd', '#bt_eversoloEditeur', ouvrir)
  $(window).off('resize.evsEd').on('resize.evsEd', majDisponibilite)
  majDisponibilite()
  window.evsMajEditeurDisponibilite = majDisponibilite
  // Habillage et croix repris par la fenêtre « Services affichés sur la tuile » (eversolo.services.js)
  window.evsFenetre = { css: css, croix: CROIX, echapper: echapper }
})()
