/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Jeedom is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
 */

/* Bouton SCAN de la page du plugin. Cherche les lecteurs Eversolo du réseau local
   (lecture seule) et propose de créer l'équipement de ceux qui ne sont pas encore déclarés. */
(function () {
  'use strict'

  var URL_AJAX = 'plugins/eversolo/core/ajax/eversolo.ajax.php'

  // Styles de la fenêtre (une seule fois), lisibles en thème clair et sombre
  var injecterStyles = function () {
    if (document.getElementById('evs-scan-style')) return
    var st = document.createElement('style')
    st.id = 'evs-scan-style'
    st.textContent = '#evs-scan{position:fixed;inset:0;z-index:1050;background:rgba(0,0,0,.55);display:flex;align-items:flex-start;justify-content:center;padding:60px 12px}' +
      '#evs-scan .evs-sc-boite{width:min(560px,100%);max-height:calc(100vh - 120px);overflow:auto;box-sizing:border-box;background:#1f2937;color:#f3f4f6;border-radius:12px;padding:18px 20px;font:400 13px/1.45 sans-serif;box-shadow:0 14px 40px rgba(0,0,0,.5)}' +
      '#evs-scan h3{margin:0 0 6px;font:700 16px/1.3 sans-serif;color:#fff}' +
      '#evs-scan .evs-sc-aide{margin:0 0 12px;color:#9ca3af}' +
      '#evs-scan ul{list-style:none;margin:0;padding:0}' +
      '#evs-scan li{display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px;padding:9px 0;border-top:1px solid #374151}' +
      '#evs-scan li .evs-sc-txt{flex:1 1 200px;min-width:0;overflow-wrap:anywhere}' +
      '#evs-scan li small{display:block;color:#9ca3af}' +
      '#evs-scan .evs-sc-pied{display:flex;flex-wrap:wrap;justify-content:flex-end;gap:8px;margin-top:14px}' +
      '#evs-scan button{border:0;border-radius:8px;padding:6px 12px;font:600 13px/1.3 sans-serif;cursor:pointer}' +
      '#evs-scan .evs-sc-creer{background:#2563eb;color:#fff}#evs-scan .evs-sc-creer[disabled]{opacity:.5;cursor:progress}' +
      '#evs-scan .evs-sc-sec{background:#374151;color:#f3f4f6}'
    document.head.appendChild(st)
  }

  // Ferme la fenêtre
  var fermer = function () { var o = document.getElementById('evs-scan'); if (o) o.remove() }

  // Crée un élément avec un texte (jamais de HTML venant du réseau)
  var el = function (tag, cls, texte) { var e = document.createElement(tag); if (cls) e.className = cls; if (texte !== undefined) e.textContent = texte; return e }

  // Affiche le résultat du scan : liste des lecteurs trouvés, bouton « Créer l'équipement » pour les nouveaux
  var afficher = function (boite, liste) {
    var zone = boite.querySelector('.evs-sc-zone')
    zone.textContent = ''
    if (!liste.length) {
      zone.appendChild(el('p', 'evs-sc-aide', 'Aucun lecteur Eversolo trouvé. Vérifiez qu\'il est allumé et sur le même réseau que Jeedom (une VM ou un VLAN séparé peut bloquer la recherche). Vous pouvez toujours l\'ajouter à la main avec « Ajouter ».'))
      return
    }
    var ul = el('ul')
    liste.forEach(function (l) {
      var li = el('li')
      var txt = el('div', 'evs-sc-txt')
      txt.appendChild(el('strong', '', l.modele))
      txt.appendChild(el('small', '', l.ip + (l.deja ? ' · déjà déclaré : ' + l.deja : '')))
      li.appendChild(txt)
      if (!l.deja) {
        var b = el('button', 'evs-sc-creer', 'Créer l\'équipement')
        b.type = 'button'
        b.addEventListener('click', function () {
          b.disabled = true; b.textContent = 'Création…'
          jQuery.ajax({ type: 'POST', url: URL_AJAX, data: { action: 'scanCreer', ip: l.ip }, dataType: 'json', global: false,
            success: function (r) {
              if (r.state != 'ok') { b.disabled = false; b.textContent = 'Créer l\'équipement'; jQuery.fn.showAlert && jQuery.fn.showAlert({ message: r.result, level: 'danger' }); return }
              window.location.href = 'index.php?v=d&m=eversolo&p=eversolo&id=' + encodeURIComponent(r.result.id)
            },
            error: function () { b.disabled = false; b.textContent = 'Créer l\'équipement' }
          })
        })
        li.appendChild(b)
      }
      ul.appendChild(li)
    })
    zone.appendChild(ul)
  }

  // Ouvre la fenêtre et lance la recherche (quelques secondes)
  var ouvrir = function () {
    injecterStyles()
    fermer()
    var o = el('div'); o.id = 'evs-scan'
    var boite = el('div', 'evs-sc-boite')
    boite.setAttribute('role', 'dialog'); boite.setAttribute('aria-label', 'Chercher les lecteurs Eversolo')
    boite.appendChild(el('h3', '', 'Chercher les lecteurs Eversolo'))
    boite.appendChild(el('p', 'evs-sc-aide', 'Recherche sur le réseau local de Jeedom (UPnP puis adresses du sous-réseau). Rien n\'est modifié sur les lecteurs.'))
    var zone = el('div', 'evs-sc-zone'); zone.appendChild(el('p', 'evs-sc-aide', 'Recherche en cours…'))
    boite.appendChild(zone)
    var pied = el('div', 'evs-sc-pied')
    var bRelancer = el('button', 'evs-sc-sec', 'Relancer'); bRelancer.type = 'button'
    var bFermer = el('button', 'evs-sc-sec evs-sc-fermer', 'Fermer'); bFermer.type = 'button'
    pied.appendChild(bRelancer); pied.appendChild(bFermer)
    boite.appendChild(pied)
    o.appendChild(boite)
    o.addEventListener('click', function (e) { if (e.target === o) fermer() })
    bFermer.addEventListener('click', fermer)
    bRelancer.addEventListener('click', function () { lancer(boite, bRelancer) })
    document.body.appendChild(o)
    lancer(boite, bRelancer)
  }

  // Envoie la recherche au serveur et affiche le résultat
  var lancer = function (boite, bRelancer) {
    var zone = boite.querySelector('.evs-sc-zone')
    zone.textContent = ''; zone.appendChild(el('p', 'evs-sc-aide', 'Recherche en cours…'))
    bRelancer.disabled = true
    jQuery.ajax({ type: 'POST', url: URL_AJAX, data: { action: 'scanReseau' }, dataType: 'json', global: false, timeout: 60000,
      success: function (r) {
        bRelancer.disabled = false
        if (r.state != 'ok') { zone.textContent = ''; zone.appendChild(el('p', 'evs-sc-aide', r.result)); return }
        afficher(boite, r.result || [])
      },
      error: function () { bRelancer.disabled = false; zone.textContent = ''; zone.appendChild(el('p', 'evs-sc-aide', 'La recherche a échoué.')) }
    })
  }

  jQuery(function () { jQuery('#bt_eversoloScan').on('click', ouvrir) })
})()
