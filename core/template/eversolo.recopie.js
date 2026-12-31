// Client de la recopie de l'écran du lecteur (corps d'une fonction (m, cfg) : m = contenu de la fenêtre, cfg = réglages).
// Le navigateur se connecte directement au lecteur (WebSocket sur le port 9599, vidéo H.264, images précédées d'un en-tête
// « WCH2 » de 21 octets) et décode avec jmuxer (MIT) par MediaSource. Ni l'adresse du lecteur ni son état ne sont journalisés.
var zone = m.querySelector('[data-evs-recopie]')
if (!zone) return
// Hors du réseau local (adresse publique vue par Jeedom, ou Jeedom ouvert en https par son adresse externe), le lecteur est injoignable :
// un message remplace la recopie et aucune connexion n'est tentée
var nomLocal = /^(localhost|127\.|10\.|192\.168\.|169\.254\.|172\.(1[6-9]|2[0-9]|3[01])\.|100\.(6[4-9]|[7-9][0-9]|1[01][0-9]|12[0-7])\.|\[|[^.]+$)|\.(local|lan|home|internal|localdomain|home\.arpa)$/i.test(location.hostname)
var avis = m.querySelector('[data-evs-rc-distant]')
if (avis && (cfg.distant || /\.jeedom\.link$/i.test(location.hostname) || (location.protocol === 'https:' && !nomLocal))) { avis.hidden = false; zone.style.display = 'none'; return }
var q = function (s) { return zone.querySelector(s) }
var ecran = q('.evs-rc-ecran'), video = q('.evs-rc-video'), doigt = q('.evs-rc-doigt'), voile = q('.evs-rc-voile')
var pastille = q('.evs-rc-etat'), boiteTexte = q('.evs-rc-texte')
var bloque = false
// Jeedom peut envoyer une politique de sécurité (CSP) qui interdit la connexion directe au lecteur : le navigateur le signale ici
document.addEventListener('securitypolicyviolation', function (e) {
  if (!document.body.contains(m) || !cfg.hote || String(e.blockedURI || '').indexOf(cfg.hote) < 0) return
  bloque = true
})
var ws = null, jm = null, relance = null, config = null, actif = false, voulu = true, essais = 0, minuterie = null
var dernierPts = null, imagesVues = 0, imagesSec = 0, cle = false, zeroImage = null, derniereMesure = Date.now(), pointeur = null
var ENTETE = 21
// Ligne de diagnostic (sans adresse) : étapes franchies, pour savoir où une recopie s'arrête
var diag = q('[data-evs-rc-diag]'), pas = { ws: 0, msg: 0, config: 0, binaires: 0, ignores: 0, decodees: 0, erreur: '' }
var majDiag = function () {
  if (!diag) return
  diag.textContent = 'Diagnostic : connexion ' + (ws && ws.readyState === 1 ? 'ouverte' : 'fermée') + ' · messages ' + pas.msg + ' · config ' + (pas.config ? 'reçue' : 'non reçue') + ' · images reçues ' + pas.binaires + ' · décodées ' + pas.decodees + (pas.ignores ? ' · ignorées ' + pas.ignores : '') + (pas.erreur ? ' · ' + pas.erreur : '')
}

var etat = function (genre, texte) {
  pastille.setAttribute('data-evs-rc-etat', genre)
  pastille.textContent = '● ' + texte
}
var montrerVoile = function (titre, detail, reessayer, allumer, ouvrir) {
  voile.hidden = false
  voile.querySelector('[data-evs-rc="ouvrir"]').hidden = !ouvrir
  voile.querySelector('[data-evs-rc-titre]').textContent = titre
  voile.querySelector('[data-evs-rc-detail]').textContent = detail || ''
  voile.querySelector('[data-evs-rc="reessayer"]').hidden = !reessayer
  voile.querySelector('[data-evs-rc="allumer"]').hidden = !allumer
}
var cacherVoile = function () { voile.hidden = true }
var envoyer = function (type, charge) {
  if (!ws || ws.readyState !== 1) return false
  ws.send(JSON.stringify({ type: type, ts: Date.now(), payload: charge || {} }))
  return true
}
var detruireVideo = function () {
  if (jm) { try { jm.destroy() } catch (e) {} jm = null }
  try { video.removeAttribute('src'); video.load() } catch (e) {}
}
// Arrêt propre : le lecteur cesse d'envoyer la vidéo
var arreter = function (raison) {
  clearTimeout(minuterie); clearTimeout(zeroImage); clearTimeout(relance)
  if (ws) {
    try { if (ws.readyState === 1) { envoyer('stop_screen', { reason: raison || 'close' }); envoyer('disconnect_device', {}) } } catch (e) {}
    ws.onopen = ws.onmessage = ws.onerror = ws.onclose = null
    try { ws.close() } catch (e) {}
    ws = null
  }
  actif = false; config = null; cle = false; dernierPts = null
  detruireVideo()
}
var echec = function (titre, detail, ouvrir) {
  arreter('error')
  etat('ko', 'Hors ligne')
  montrerVoile(titre, detail, true, false, ouvrir)
}
// Repères NAL : le décodeur a besoin des paramètres (SPS/PPS) devant chaque image clé
var typesNal = function (u) {
  var t = {}
  for (var i = 0; i + 4 < u.length && i < 400; i++) {
    if (u[i] === 0 && u[i + 1] === 0 && (u[i + 2] === 1 || (u[i + 2] === 0 && u[i + 3] === 1))) {
      var d = u[i + 2] === 1 ? i + 3 : i + 4
      t[u[d] & 31] = true
    }
  }
  return t
}
var base64 = function (s) {
  try { var b = atob(s), u = new Uint8Array(b.length); for (var i = 0; i < b.length; i++) u[i] = b.charCodeAt(i); return u } catch (e) { return null }
}
var concat = function (a, b) { var r = new Uint8Array(a.length + b.length); r.set(a, 0); r.set(b, a.length); return r }
var avecDepart = function (u8) {
  var sps = config && config.sps ? base64(config.sps) : null, pps = config && config.pps ? base64(config.pps) : null
  if (!sps || !pps) return u8
  // Le lecteur donne SPS et PPS déjà précédés de leur code de départ (00 00 00 01) ; sinon on l'ajoute
  var depart = function (x) { return x.length > 4 && x[0] === 0 && x[1] === 0 && (x[2] === 1 || (x[2] === 0 && x[3] === 1)) }
  var sc = new Uint8Array([0, 0, 0, 1]), a = depart(sps) ? sps : concat(sc, sps), b = depart(pps) ? pps : concat(sc, pps)
  return concat(concat(a, b), u8)
}
var demarrerDecodage = function () {
  if (jm || !window.JMuxer) return
  var fluide = cfg.qualite === 'fluide'
  jm = new window.JMuxer({ node: video, mode: 'video', flushingTime: fluide ? 150 : 0, fps: 30, clearBuffer: true, debug: false,
    onError: function () { pas.erreur = 'erreur de décodage'; if (actif) envoyer('request_keyframe', { reason: 'decoder' }) } })
}
var image = function (buf) {
  var u = new Uint8Array(buf)
  pas.binaires++
  if (u.length <= ENTETE || u[0] !== 87 || u[1] !== 67 || u[2] !== 72 || u[3] !== 50) { pas.ignores++; return }
  var drapeaux = u[4], dv = new DataView(buf)
  var pts = Number(dv.getBigInt64 ? dv.getBigInt64(5, false) : dv.getUint32(9, false)) / 1000
  var donnees = u.subarray(ENTETE), nal = typesNal(donnees), estCle = (drapeaux & 1) === 1 || !!nal[5]
  if (!cle && !estCle) { envoyer('request_keyframe', { reason: 'start' }); return }
  if (estCle && !(nal[7] && nal[8])) donnees = avecDepart(donnees)
  var duree = dernierPts === null ? 33 : Math.max(1, Math.min(100, Math.round(pts - dernierPts)))
  dernierPts = pts
  demarrerDecodage()
  if (!jm) { pas.erreur = window.JMuxer ? 'décodeur absent' : 'jmuxer non chargé'; return }
  if (!cle) { cle = true; clearTimeout(zeroImage); essais = 0; cacherVoile() }
  jm.feed({ video: donnees, duration: duree })
  imagesVues++; pas.decodees++
}
var configurer = function (c) {
  config = c || {}
  var l = Number(config.touchWidth || config.width) || 2160, h = Number(config.touchHeight || config.height) || 1080
  ecran.style.aspectRatio = l + ' / ' + h
  // Le toucher est exprimé dans le repère de l'écran du lecteur (touchWidth × touchHeight, 2160 × 1080), comme le fait la page du lecteur
  config.largeur = Number(config.touchWidth) || Number(config.width) || 2160; config.hauteur = Number(config.touchHeight) || Number(config.height) || 1080
  demarrerDecodage()
}
var traiter = function (msg) {
  var t = msg && msg.type
  pas.msg++; if (t === 'screen_h264_config') pas.config++; if (t === 'error') pas.erreur = 'erreur du lecteur'
  if (t === 'screen_h264_config') configurer(msg.payload)
  else if (t === 'error') {
    if (!cle) { arreter('error'); etat('att', 'Écran éteint'); montrerVoile('Pas d\'image du lecteur.', 'L\'écran du lecteur est peut-être éteint.', true, true) }
  }
}
// Une fois connecté : le lecteur annonce son état, puis on demande l'écran
var demanderEcran = function () {
  if (!actif || cle || !ws) return
  envoyer('start_screen', { restart: true, fallbackCodec: 'h264' })
  clearTimeout(zeroImage)
  clearTimeout(relance)
  relance = setTimeout(function () { if (actif && !cle) envoyer('request_keyframe', { reason: 'timeout' }) }, 4000)
  zeroImage = setTimeout(function () {
    if (actif && !cle) { arreter('timeout'); etat('att', 'Écran éteint'); montrerVoile('Pas d\'image du lecteur.', 'L\'écran du lecteur est peut-être éteint.', true, true) }
  }, 10000)
}
var connecter = function () {
  arreter('restart')
  cacherVoile(); etat('att', 'Connexion…')
  if (location.protocol === 'https:') { echec('Connexion impossible.', 'Jeedom est ouvert en https : le navigateur refuse la connexion au lecteur (ws://). Ouvrez Jeedom en http sur le réseau local, ou ouvrez la page du lecteur dans un nouvel onglet.', true); return }
  if (!cfg.hote || !window.WebSocket || !(window.MediaSource || window.ManagedMediaSource || window.WebKitMediaSource)) { echec('Navigateur non compatible.', 'La lecture vidéo (MediaSource) n\'est pas disponible. Sur iPhone, iOS 17.1 ou plus est nécessaire.'); return }
  actif = true
  var s
  try { s = new WebSocket('ws://' + cfg.hote + ':' + cfg.port + '/ws') } catch (e) { echec('Connexion impossible.', ''); return }
  s.binaryType = 'arraybuffer'
  ws = s
  var annonce = false
  s.onopen = function () {
    envoyer('connect_device', {})
    // Sans annonce du lecteur après 1,5 s, on demande l'écran quand même
    minuterie = setTimeout(function () { if (!annonce) { annonce = true; demanderEcran() } }, 1500)
  }
  s.onmessage = function (e) {
    if (typeof e.data === 'string') {
      var msg = null
      try { msg = JSON.parse(e.data) } catch (x) { return }
      if (!annonce && msg && (msg.type === 'service_status' || msg.type === 'device_status')) { annonce = true; clearTimeout(minuterie); demanderEcran() }
      traiter(msg)
    } else image(e.data)
  }
  var panne = function () {
    if (ws !== s) return
    var avait = cle
    arreter('close')
    if (!voulu) return
    essais++
    if (essais <= 3 && !bloque) {
      etat('att', 'Reconnexion…')
      minuterie = setTimeout(connecter, avait ? 1500 : 2000 * essais)
    } else {
      etat('ko', 'Hors ligne')
      if (bloque) montrerVoile('Jeedom bloque la connexion au lecteur.', 'La politique de sécurité (CSP) du serveur web de Jeedom interdit ws://' + cfg.hote + ':' + cfg.port + '. Autorisez cette adresse dans l\'en-tête Content-Security-Policy (directive connect-src) du serveur web, ou ouvrez la page du lecteur dans un nouvel onglet.', true, false, true)
      else montrerVoile('Le lecteur ne répond pas sur le port ' + cfg.port + '.', 'La recopie ne fonctionne qu\'en réseau local : le navigateur doit être sur le réseau du lecteur et Jeedom ouvert en http.', true, false, true)
    }
  }
  s.onerror = panne; s.onclose = panne
}
// Mesure : images par seconde, retard rattrapé (on saute à la fin du tampon quand la vidéo prend plus de 0,6 s de retard)
setInterval(function () {
  if (!document.body.contains(m)) { voulu = false; arreter('close'); return }
  majDiag()
  var maintenant = Date.now(), dt = (maintenant - derniereMesure) / 1000
  if (dt >= 1) { imagesSec = Math.round(imagesVues / dt); imagesVues = 0; derniereMesure = maintenant }
  if (cle) etat('ok', 'En direct' + (imagesSec > 0 ? ' · ' + imagesSec + ' i/s' : ''))
  try {
    if (video.buffered && video.buffered.length) {
      var fin = video.buffered.end(video.buffered.length - 1), limite = cfg.qualite === 'fluide' ? 2 : 0.6
      if (fin - video.currentTime > limite) video.currentTime = fin - 0.1
      if (video.paused && cle) { var p = video.play(); if (p && p.catch) p.catch(function () {}) }
    }
  } catch (e) {}
}, 1000)
document.addEventListener('visibilitychange', function () {
  if (!document.body.contains(m)) return
  if (document.hidden) { voulu = false; arreter('hidden') } else { voulu = true; essais = 0; connecter() }
})
window.addEventListener('pagehide', function () { arreter('close') })

// Touchers : coordonnées dans la zone affichée ; le lecteur les ramène à son écran
var coord = function (e) {
  var r = ecran.getBoundingClientRect()
  return { x: Math.max(0, Math.min(r.width, e.clientX - r.left)), y: Math.max(0, Math.min(r.height, e.clientY - r.top)), r: r }
}
var toucher = function (action, p, id) {
  envoyer('touch_event', { action: action, x: Math.round(p.x), y: Math.round(p.y), viewportWidth: Math.round(p.r.width), viewportHeight: Math.round(p.r.height),
    frameWidth: config ? config.largeur : 2160, frameHeight: config ? config.hauteur : 1080, allowOutsideClamp: true, pointerId: id || 0 })
}
var montrerDoigt = function (p) {
  doigt.hidden = false; doigt.style.opacity = '1'; doigt.style.left = p.x + 'px'; doigt.style.top = p.y + 'px'
}
var effacerDoigt = function () { doigt.style.opacity = '0'; setTimeout(function () { doigt.hidden = true }, 380) }
if (cfg.commandes) {
  var dernierMove = 0
  ecran.addEventListener('pointerdown', function (e) {
    if (!cle || pointeur !== null || !voile.hidden || e.target.closest('button')) return
    e.preventDefault(); pointeur = e.pointerId
    try { ecran.setPointerCapture(e.pointerId) } catch (x) {}
    var p = coord(e); montrerDoigt(p); toucher('DOWN', p, 1)
  })
  ecran.addEventListener('pointermove', function (e) {
    if (e.pointerId !== pointeur) return
    var maintenant = Date.now(); if (maintenant - dernierMove < 30) return
    dernierMove = maintenant
    var p = coord(e); montrerDoigt(p); toucher('MOVE', p, 1)
  })
  var fin = function (e) {
    if (e.pointerId !== pointeur) return
    pointeur = null; toucher('UP', coord(e), 1); effacerDoigt()
  }
  ecran.addEventListener('pointerup', fin); ecran.addEventListener('pointercancel', fin)
  // Molette : un petit glissement vertical au centre de l'image
  var roulette = false
  ecran.addEventListener('wheel', function (e) {
    if (!cle || roulette) return
    e.preventDefault(); roulette = true
    var r = ecran.getBoundingClientRect(), x = r.width / 2, y = r.height / 2, delta = Math.max(-r.height * 0.4, Math.min(r.height * 0.4, -e.deltaY))
    var pt = function (dy) { return { x: x, y: y + dy, r: r } }
    toucher('DOWN', pt(0), 2)
    var n = 0, pas = setInterval(function () {
      n++; toucher('MOVE', pt(delta * n / 4), 2)
      if (n >= 4) { clearInterval(pas); toucher('UP', pt(delta), 2); roulette = false }
    }, 20)
  }, { passive: false })
}
// Plein écran. La page y est déjà (tuile en plein écran) : l'image couvre seulement la page, car Safari refuse un second plein écran.
// Sinon le navigateur y passe avec l'image ; l'iPhone, qui ne le permet pas, garde l'image sur toute la page.
var enPlein = function () { return document.fullscreenElement || document.webkitFullscreenElement || null }
// Les cadres autour de l'image ne doivent pas la retenir : une fenêtre transformée ou isolée garderait l'image dans ses bords. Entrée : vrai pour les libérer
var libererCadres = function (oui) {
  document.querySelectorAll('.evs-rc-cadre').forEach(function (x) { x.classList.remove('evs-rc-cadre') })
  for (var x = ecran.parentElement; oui && x && x !== document.body; x = x.parentElement) x.classList.add('evs-rc-cadre')
}
// Entrée : vrai pour passer en plein écran, faux pour en sortir ; le plein écran de la tuile, dessous, reste
var mettrePlein = function (oui) {
  ecran.classList.toggle('evs-rc-plein', oui)
  libererCadres(oui)
  try {
    var p = null
    if (oui && !enPlein()) p = (ecran.requestFullscreen || ecran.webkitRequestFullscreen || function () {}).call(ecran)
    else if (!oui && enPlein() === ecran) p = (document.exitFullscreen || document.webkitExitFullscreen).call(document)
    if (p && p.catch) p.catch(function () {})
  } catch (e) {}
}
// Boutons
zone.addEventListener('click', function (e) {
  var b = e.target.closest('[data-evs-rc]')
  if (!b || !zone.contains(b)) return
  var a = b.getAttribute('data-evs-rc')
  var touche = function (k) { if (cfg.commandes && cle) envoyer('remote_key', { key: k }) }
  if (a === 'retour') touche('Key.Back')
  else if (a === 'accueil') touche('Key.Home')
  else if (a === 'vol-') touche('Key.VolumeDown')
  else if (a === 'vol+') touche('Key.VolumeUp')
  else if (a === 'texte') { if (boiteTexte) { boiteTexte.hidden = !boiteTexte.hidden; if (!boiteTexte.hidden) boiteTexte.querySelector('input').focus() } }
  else if (a === 'envoyer-texte' && boiteTexte) {
    var champ = boiteTexte.querySelector('input')
    if (champ.value && cfg.commandes && cle) { envoyer('text_input', { action: 'insert', text: champ.value }); champ.value = '' }
  } else if (a === 'effacer-texte') { if (cfg.commandes && cle) envoyer('text_input', { action: 'delete', text: '' }) }
  else if (a === 'ouvrir') { window.open('http://' + cfg.hote + ':' + cfg.port + '/', '_blank', 'noopener') }
  else if (a === 'relancer' || a === 'reessayer') { voulu = true; essais = 0; bloque = false; connecter() }
  else if (a === 'sortir-plein') { mettrePlein(false) }
  else if (a === 'plein') mettrePlein(!ecran.classList.contains('evs-rc-plein'))
  else if (a === 'allumer') {
    var corps = new URLSearchParams()
    corps.append('action', 'recopieAllumer'); corps.append('id', cfg.id)
    b.disabled = true
    fetch('plugins/eversolo/core/ajax/eversolo.ajax.php', { method: 'POST', credentials: 'same-origin', body: corps })
      .then(function (r) { return r.json() })
      .then(function () { setTimeout(function () { b.disabled = false; essais = 0; connecter() }, 2500) })
      .catch(function () { b.disabled = false })
  }
})
// Le navigateur a quitté le plein écran de l'image (Échap, geste) : elle reprend sa place
var natif = false
var suivrePlein = function () {
  if (enPlein() === ecran) natif = true
  else if (natif) { natif = false; mettrePlein(false) }
}
document.addEventListener('fullscreenchange', suivrePlein); document.addEventListener('webkitfullscreenchange', suivrePlein)

// jmuxer est inclus dans le script de la fenêtre
if (document.body.contains(m)) connecter()
