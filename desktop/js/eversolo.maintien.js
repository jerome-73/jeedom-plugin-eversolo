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

// Appui maintenu sur « + » ou « − » du volume (tuile et mode karaoké) ; et des barres de réglage des fenêtres. Recopié dans la tuile (eversolo::scriptOuvrirListe) : le caractère dièse y est donc interdit, même en commentaire.
/**
 * Répète un pas de volume tant que le bouton est maintenu (souris ou doigt). Un appui bref reste un clic ordinaire. Un pas n'est demandé qu'une fois le précédent exécuté : rien ne reste
 * en attente au relâchement, donc le volume ne continue pas de monter.
 * @param e événement pointerdown ; bouton élément ; sens 1 ou -1 ; pas valeur d'un pas (dB ou %) ; agir fonction(suite) : fait un pas, appelle suite() une fois exécuté, rend false à la limite ;
 * rythme (facultatif) : millisecondes entre deux appels, à la place du rythme du volume
 */
window.eversoloMaintien = function (e, bouton, sens, pas, agir, rythme) {
  if (e.button || e.isPrimary === false || bouton.disabled) return
  // En montant, 6 dB (ou 6 %) par seconde au plus, quel que soit le pas : un grand pas ne fait pas bondir le son
  var delai = rythme || Math.max(250, sens > 0 ? pas * 160 : 0), actif = true, maintenu = false, minuterie
  var avancer = function () {
    if (!actif || !document.body.contains(bouton)) { actif = false; return }
    var depart = Date.now()
    maintenu = true
    if (agir(function () { if (actif) minuterie = setTimeout(avancer, Math.max(0, depart + delai - Date.now())) }) === false) actif = false
  }
  // Le menu du navigateur (appui long) et le clic envoyé au relâchement ne doivent rien faire de plus
  var bloquer = function (x) { x.preventDefault(); x.stopImmediatePropagation() }
  var fins = [['pointerup', window], ['pointercancel', window], ['blur', window], ['visibilitychange', document]]
  var finir = function (x) {
    // Autre doigt, ou simple changement de champ actif dans la page (blur d'un élément)
    if ((x.pointerId !== undefined && x.pointerId !== e.pointerId) || (x.type === 'blur' && x.target !== window)) return
    actif = false; clearTimeout(minuterie)
    fins.forEach(function (f) { f[1].removeEventListener(f[0], finir, true) })
    if (maintenu) bouton.addEventListener('click', bloquer, true)
    setTimeout(function () { bouton.removeEventListener('click', bloquer, true); bouton.removeEventListener('contextmenu', bloquer, true) }, 300)
  }
  // Relâchement hors du bouton, ou même hors de la fenêtre du navigateur : le bouton le reçoit quand même
  try { bouton.setPointerCapture(e.pointerId) } catch (x) {}
  bouton.addEventListener('contextmenu', bloquer, true)
  fins.forEach(function (f) { f[1].addEventListener(f[0], finir, true) })
  minuterie = setTimeout(avancer, 450)
};

/**
 * Appui maintenu sur « − » ou « + » d'une barre de réglage : la valeur défile lentement d'abord, puis de plus en plus vite. La vitesse finale suit la
 * longueur de la barre, comptée en pas : 20 pas (de -10 à +10) défilent à vitesse constante ; de 20 Hz à 20 kHz (300 pas), la vitesse monte pendant 3 s, et toute la barre demande environ 9 s.
 * Chaque avance est un clic sur le bouton, qui porte le nombre de pas à faire dans evsFois. @param m fenêtre ; barre input range voisin du bouton, son attribut data-evs-saut : valeur d'un pas s'il diffère de step
 */
window.eversoloMaintienBarres = function (m) {
  // Secondes d'accélération, et secondes pour toute la barre à pleine vitesse
  var MONTEE = 3, TRAVERSEE = 7
  m.addEventListener('pointerdown', function (e) {
    var bouton = e.target.closest('.evs-reg-ed-v button'), barre = bouton && bouton.parentNode.querySelector('input[type=range]')
    if (!barre) return
    var pas = (barre.max - barre.min) / (parseFloat(barre.getAttribute('data-evs-saut')) || parseFloat(barre.step) || 1)
    // Pas par seconde : au départ (3 à 5, moins vite sur une barre très courte), puis à pleine vitesse
    var lent = Math.max(3, Math.min(5, pas / 4)), vite = Math.max(lent, pas / TRAVERSEE), debut = Date.now() + 450, vu = 0, reste = 1
    window.eversoloMaintien(e, bouton, 1, 0, function (suite) {
      var t = Date.now(), k = Math.max(0, Math.min(1, (t - debut) / 1000 / MONTEE))
      // Page ralentie : le retard n'est pas rattrapé d'un bond
      if (vu) reste += (lent + (vite - lent) * k * k) * Math.min(200, t - vu) / 1000
      vu = t
      var n = Math.floor(reste), avant = barre.value
      if (n > 0) {
        reste -= n; bouton.evsFois = n; bouton.click(); bouton.evsFois = 1
        // Bout de la barre
        if (barre.value === avant) return false
      }
      suite()
    }, 40)
  })
};

/**
 * Une seule commande à la fois vers Jeedom. Tant que la précédente n'a pas répondu (3 s au plus), les demandes suivantes se cumulent et partent ensemble : après un
 * ralentissement, le lecteur reçoit une commande à jour, et non toutes celles d'avant l'une après l'autre.
 * @param envoyer fonction(valeur, fini) : envoie, puis appelle fini() à la réponse ; cumuler fonction(en attente, nouvelle) : valeur à garder
 * @return fonction(valeur, suite) : demande ; suite (facultative) est appelée une fois cette demande exécutée
 */
window.eversoloUnParUn = function (envoyer, cumuler) {
  var enCours = false, attente = null, suites = []
  var partir = function () {
    if (enCours || attente === null) return
    var valeur = attente, aSuivre = suites, repondu = false, garde
    attente = null; suites = []; enCours = true
    var fini = function () {
      if (repondu) return
      repondu = true; clearTimeout(garde); enCours = false
      aSuivre.forEach(function (f) { f() })
      partir()
    }
    garde = setTimeout(fini, 3000)
    envoyer(valeur, fini)
  }
  return function (valeur, suite) {
    attente = attente === null ? valeur : cumuler(attente, valeur)
    if (suite) suites.push(suite)
    partir()
  }
};
