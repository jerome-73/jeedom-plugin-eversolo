<?php
/* Style sonore (« Mseb ») et qualité de streaming du lecteur Eversolo (firmware récent, captures).
 * Écritures permises : setMsebConfig, resetMsebConfig (jamais la réinitialisation usine), setAirAbleStreamQuality.
 * Les écritures du style sonore sont asynchrones : le lecteur répond 202 puis la confirmation se lit avec getMsebRequestResult. */
class eversoloStyle {
	/** Sorties du style sonore (étiquette du lecteur => nom affiché) */
	const SORTIES = array('XLR' => 'BAL-XLR', 'RCA' => 'RCA', 'XLRRCA' => 'XLR/RCA', 'SPDIF' => 'OPT/COAX', 'USB' => 'USB DAC');
	/** Noms français des 10 curseurs et texte d'aide, dans l'ordre des index du lecteur (déduit de la capture : gestes dans l'ordre des écrans d'aide de l'appli) */
	const CURSEURS = array(
		array('Chaleur du ton', 'Règle le caractère général, chaud ou brillant.'),
		array('Quantité de sub-basses', 'Règle les basses autour de 70 Hz et en dessous.'),
		array('Impact des basses', 'Règle l\'impact des basses autour de 100 Hz.'),
		array('Corps du son', 'Règle le corps du son autour de 200 Hz.'),
		array('Rondeur des voix', 'Règle le corps des voix autour de 650 Hz.'),
		array('Clarté des voix', 'Règle la présence et la clarté autour de 3 kHz.'),
		array('Intensité des sibilantes', 'Règle les sibilantes autour de 5,8 kHz.'),
		array('Brillance des aigus', 'Règle la brillance des aigus autour de 9,2 kHz.'),
		array('Mordant du son', 'Règle le mordant autour de 7,5 kHz.'),
		array('Aération', 'Règle l\'ouverture et l\'aération des hautes fréquences.'),
	);
	/** Ordre d'affichage des curseurs : deux colonnes comme dans l'appli (index du lecteur, ligne par ligne) */
	const ORDRE_CURSEURS = array(0, 5, 1, 2, 3, 4, 6, 7, 8, 9);
	/** Plage de réglage : code du lecteur => amplitude des curseurs */
	const PLAGES = array(1 => 20, 2 => 40, 3 => 100);
	const GAIN_MIN = -30;
	const GAIN_MAX = 12;

	/** Une sortie est-elle connue ? Entrée : étiquette ; sortie : booléen */
	public static function sortieValide($sortie) {
		return is_string($sortie) && isset(self::SORTIES[$sortie]);
	}

	/**
	 * Contrôle et normalise un changement de réglage (un seul paramètre à la fois), sans rien envoyer.
	 * @param string $nom enabled|mode|range|manualGainDb|values ; $valeur valeur brute (texte ou nombre) ; @param int $index curseur (pour values)
	 * @return array config à envoyer ; @throws Exception paramètre ou valeur refusés
	 */
	public static function configurer($nom, $valeur, $index = -1) {
		switch ($nom) {
			case 'enabled':
				return array('enabled' => ((string) $valeur === '1' || $valeur === true));
			case 'mode':
				if ((string) $valeur !== '0' && (string) $valeur !== '1') {
					throw new Exception('Mode inconnu');
				}
				return array('mode' => intval($valeur));
			case 'range':
				if (!isset(self::PLAGES[intval($valeur)])) {
					throw new Exception('Plage inconnue');
				}
				return array('range' => intval($valeur));
			case 'manualGainDb':
				if (!is_numeric($valeur) || $valeur < self::GAIN_MIN || $valeur > self::GAIN_MAX) {
					throw new Exception('Gain hors plage');
				}
				return array('manualGainDb' => round(floatval($valeur), 2));
			case 'values':
				if (intval($index) < 0 || intval($index) > 9 || !is_numeric($valeur) || $valeur < -100 || $valeur > 100) {
					throw new Exception('Curseur hors plage');
				}
				$v = array_fill(0, 10, null);
				$v[intval($index)] = intval($valeur);
				return array('values' => $v);
		}
		throw new Exception('Paramètre inconnu');
	}

	/** Identifiant de requête (UUID v4) demandé par l'écriture asynchrone */
	public static function idRequete() {
		$o = random_bytes(16);
		$o[6] = chr((ord($o[6]) & 0x0f) | 0x40);
		$o[8] = chr((ord($o[8]) & 0x3f) | 0x80);
		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($o), 4));
	}

	/**
	 * Réduit la réponse getMsebState à ce que la fenêtre affiche (rien d'identifiant du lecteur).
	 * @param array $reponse réponse brute du lecteur ; @return array sortie, actif, mode, plage, gain (manuel, défaut, effectif, min, max), valeurs, message, sorties
	 */
	public static function normaliser($reponse) {
		$d = (isset($reponse['data']) && is_array($reponse['data'])) ? $reponse['data'] : array();
		$c = isset($d['config']) && is_array($d['config']) ? $d['config'] : array();
		$g = isset($d['gain']) && is_array($d['gain']) ? $d['gain'] : array();
		$valeurs = array();
		for ($i = 0; $i < 10; $i++) {
			$valeurs[] = (isset($c['values'][$i]) && is_numeric($c['values'][$i])) ? intval($c['values'][$i]) : 0;
		}
		$plage = isset($c['range']) ? intval($c['range']) : 3;
		return array(
			'sortie' => isset($d['outputTag']) ? (string) $d['outputTag'] : '',
			'actif' => !empty($c['enabled']),
			'mode' => isset($c['mode']) ? intval($c['mode']) : 1,
			'plage' => isset(self::PLAGES[$plage]) ? $plage : 3,
			'amplitude' => isset(self::PLAGES[$plage]) ? self::PLAGES[$plage] : 100,
			'gain' => array(
				'manuel' => isset($g['manualDb']) ? floatval($g['manualDb']) : -10.0,
				'defaut' => isset($g['defaultDb']) ? floatval($g['defaultDb']) : -10.0,
				'effectif' => isset($g['effectiveDb']) ? floatval($g['effectiveDb']) : -10.0,
				'automatique' => isset($g['automaticDb']) ? floatval($g['automaticDb']) : 0.0,
				'min' => self::GAIN_MIN, 'max' => self::GAIN_MAX,
			),
			'valeurs' => $valeurs,
			'sortieActive' => isset($d['runtime']['activePhysicalOutputTag']) ? (string) $d['runtime']['activePhysicalOutputTag'] : '',
			'message' => (isset($d['runtime']['message']) ? (string) $d['runtime']['message'] : ''),
			'active' => !empty($d['runtime']['active']),
		);
	}

	/** Une qualité de streaming est-elle d'une forme acceptable ? (service et valeur du lecteur) */
	public static function formeQualite($texte) {
		return is_string($texte) && preg_match('/^[A-Za-z0-9_]{1,30}$/', $texte) === 1;
	}

	/**
	 * Réduit la réponse getMusicStreamQuality : liste de qualités (valeur, titre) et rang coché.
	 * @return array liste => array(array(qualite, titre)), choisi => int ; vide si le lecteur ne propose rien
	 */
	public static function normaliserQualites($reponse) {
		$liste = array();
		if (isset($reponse['data']) && is_array($reponse['data'])) {
			foreach ($reponse['data'] as $q) {
				if (is_array($q) && isset($q['quality']) && self::formeQualite((string) $q['quality']) && !empty($q['isSupport']) && empty($q['isTitle'])) {
					$liste[] = array('qualite' => (string) $q['quality'], 'titre' => mb_substr(trim((string) (isset($q['title']) ? $q['title'] : $q['quality'])), 0, 60));
				}
			}
		}
		return array('liste' => $liste, 'choisi' => isset($reponse['selectIndex']) ? intval($reponse['selectIndex']) : -1);
	}

	/** Textes traduits des onglets Style sonore et Qualité (HTML et script) */
	private static function textes() {
		return array(
			'envoi' => __('Envoi…', __FILE__), 'ok' => __('Enregistré', __FILE__), 'lecture' => __('Lecture…', __FILE__),
			'erreur' => __('Le lecteur a refusé ou ne répond pas.', __FILE__),
			'mode' => __('Mode', __FILE__),
			'independant' => __('Indépendant', __FILE__), 'compatible' => __('Compatible', __FILE__),
			'plage' => __('Plage de réglage', __FILE__), 'gain' => __('Gain', __FILE__),
			'reinit' => __('Réinitialiser cette sortie', __FILE__), 'oui' => __('Oui', __FILE__), 'non' => __('Non', __FILE__),
			'confirmer' => __('Remettre tous les curseurs et le gain de cette sortie à leur valeur de départ ?', __FILE__), 'reinitNote' => __('Ce n\'est pas la réinitialisation usine du lecteur.', __FILE__),
			'reinitOk' => __('Réinitialiser', __FILE__), 'gainPlus' => __('Remettre le gain à %v ? Le son sera plus fort de %n dB.', __FILE__), 'remettre' => __('Remettre', __FILE__),
			'aideReinit' => __('Remet à 0 les 10 curseurs et à −10 dB le gain de la sortie affichée. Ce n\'est pas la réinitialisation usine du lecteur.', __FILE__),
			'aideGeneral' => __('Réglé par sortie ; BAL-XLR, RCA et XLR/RCA partagent les mêmes valeurs. Choisir une sortie ici ne change pas la sortie réelle du lecteur. Désactiver le style rétablit les réglages audio d\'origine.', __FILE__),
			'aideGain' => __('Le gain affiché est le gain manuel du style sonore, sans la compensation automatique : le gain effectif peut varier quand on modifie les paramètres. Plage −30 à +12 dB, enregistré séparément pour chaque sortie, défaut et réinitialisation −10,00 dB. Distinct du volume du lecteur.', __FILE__),
			'aideMode' => __('Indépendant ou compatible : mode de fonctionnement du style sonore avec les réglages DSP d\'origine.', __FILE__),
			'aidePlage' => __('Amplitude des curseurs : ±20, ±40 ou ±100.', __FILE__),
			'qualiteVide' => __('Le lecteur ne propose pas de réglage de qualité pour ce service.', __FILE__),
			'qualiteAide' => __('Qualité de streaming de ce service, réglée sur le lecteur.', __FILE__),
		);
	}

	/** Info-bulle « i » des réglages avancés (texte affiché au survol, au toucher ou au clavier) ; @return string HTML */
	private static function info($texte) {
		$t = htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8');
		return '<span class="evs-reg-i" tabindex="0" role="note" data-i="' . $t . '" aria-label="' . $t . '">i</span>';
	}

	/** Petit bouton à côté du « i » : remet ce seul réglage à sa valeur de départ (voir le script) ; $cle voir reglette ; $depart texte de cette valeur ; @return string HTML */
	private static function remise($cle, $nom, $depart) {
		$t = htmlspecialchars(str_replace(array('%n', '%v'), array($nom, $depart), __('Remettre « %n » à %v', __FILE__)), ENT_QUOTES, 'UTF-8');
		return '<button type="button" data-role="none" class="evs-st-raz" data-evs-st-raz="' . $cle . '" title="' . $t . '" aria-label="' . $t . '" disabled><svg viewBox="0 0 16 16" width="10" height="10" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.4 5.2A5.4 5.4 0 1 1 2.6 8.6"/><path d="M3 1.6v3.8h3.8"/></svg></button>';
	}

	/** Curseur avec − et + autour, valeur à droite ; $cle repère du script (gain ou index du curseur) ; inactif hors du mode modification ; @return string HTML */
	private static function reglette($cle, $nom, $min, $max, $pas, $saut) {
		$n = htmlspecialchars($nom, ENT_QUOTES, 'UTF-8');
		$bouton = function ($sens, $signe, $aide) use ($n, $saut) {
			return '<button type="button" data-role="none" data-evs-st-pas="' . ($sens * $saut) . '" aria-label="' . htmlspecialchars($aide, ENT_QUOTES, 'UTF-8') . ' : ' . $n . '" disabled>' . $signe . '</button>';
		};
		return '<div class="evs-reg-ed-v" data-evs-st-cle="' . $cle . '">' . $bouton(-1, '−', __('Diminuer', __FILE__))
			. '<input type="range" class="dial" data-role="none" min="' . $min . '" max="' . $max . '" step="' . $pas . '" data-evs-saut="' . $saut . '" value="0" aria-label="' . $n . '" disabled>'
			. $bouton(1, '+', __('Augmenter', __FILE__)) . '<output>–</output></div>';
	}

	/**
	 * Onglet « Style sonore » des réglages avancés : sortie, réglages et gain à gauche, 10 curseurs à droite ; valeurs posées par le script, contrôles actifs en mode modification.
	 * @return string HTML (contenu du panneau, sans le panneau lui-même)
	 */
	public static function panneauStyle() {
		$h = function ($t) { return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8'); };
		$t = self::textes();
		// Ligne : libellé et info-bulle, valeur lue, puis contrôle affiché en mode modification ('' : valeur seule)
		$ligne = function ($nom, $aide, $cle, $controle) use ($h) {
			return '<div class="evs-reg-l' . ($controle === '' ? '' : ' evs-st-l') . '"><span class="evs-reg-n"><span class="evs-reg-t">' . $h($nom) . '</span>' . ($aide === '' ? '' : self::info($aide)) . '</span>'
				. '<span class="evs-reg-v" data-evs-st-val="' . $cle . '">–</span>' . ($controle === '' ? '' : '<span class="evs-reg-ctl">' . $controle . '</span>') . '</div>';
		};
		$liste = function ($cle, $nom) use ($h) {
			return '<button type="button" data-role="none" class="evs-reg-sel" data-evs-st-liste="' . $cle . '" aria-haspopup="listbox" aria-expanded="false" aria-label="' . $h($nom) . '" disabled><span>–</span></button>';
		};
		$style = __('Style sonore', __FILE__);
		$sorties = '';
		foreach (self::SORTIES as $tag => $nom) {
			$sorties .= '<button type="button" data-role="none" role="tab" aria-selected="false" data-evs-st-sortie="' . $h($tag) . '">' . $h($nom) . '</button>';
		}
		$curseurs = '';
		foreach (self::ORDRE_CURSEURS as $i) {
			$nom = __(self::CURSEURS[$i][0], __FILE__);
			$curseurs .= '<div class="evs-reg-ed-c2"><small>' . $h($nom) . self::info(__(self::CURSEURS[$i][1], __FILE__)) . self::remise($i, $nom, '0') . '</small>' . self::reglette($i, $nom, -100, 100, 1, 1) . '</div>';
		}
		return '<div class="evs-st-gauche"><section class="evs-reg-sec"><h4>' . $h(__('Sortie', __FILE__)) . self::info($t['aideGeneral']) . '</h4><div class="evs-st-sous" role="tablist">' . $sorties . '</div></section>'
			. '<div class="evs-st-corps"><section class="evs-reg-sec"><h4>' . $h(__('Réglages', __FILE__)) . '</h4>'
			. $ligne($style, '', 'actif', '<button type="button" data-role="none" class="evs-reg-inter" role="switch" aria-checked="false" aria-label="' . $h($style) . '" disabled></button>')
			. $ligne($t['mode'], $t['aideMode'], 'mode', $liste('mode', $t['mode'])) . $ligne($t['plage'], $t['aidePlage'], 'range', $liste('range', $t['plage']))
			. '</section><section class="evs-reg-sec"><h4>' . $h($t['gain']) . '</h4><div class="evs-reg-l evs-st-gain"><span class="evs-reg-n"><span class="evs-reg-t">' . $h(__('Gain manuel', __FILE__)) . '</span>' . self::info($t['aideGain']) . self::remise('gain', __('Gain manuel', __FILE__), '−10 dB') . '</span>'
			. self::reglette('gain', __('Gain manuel', __FILE__), self::GAIN_MIN, self::GAIN_MAX, 0.1, 0.5) . '</div>'
			. $ligne(__('Compensation auto', __FILE__), __('Compensation automatique calculée par le lecteur d\'après les curseurs.', __FILE__), 'automatique', '') . $ligne(__('Gain effectif', __FILE__), '', 'effectif', '') . '</section>'
			. '<div class="evs-st-pied"><button type="button" data-role="none" class="evs-st-reinit" disabled>' . $h($t['reinit']) . '</button>' . self::info($t['aideReinit']) . '</div></div></div>'
			. '<section class="evs-reg-sec evs-reg-droite evs-st-corps evs-st-curseurs"><h4>' . $h(__('Curseurs', __FILE__)) . '</h4><div class="evs-reg-ed-2">' . $curseurs . '</div></section>';
	}

	/** Services dont la qualité de streaming est réglable (identifiant du lecteur => nom) */
	const SERVICES_QUALITE = array('qobuz' => 'Qobuz', 'amazon' => 'Amazon Music', 'applemusic' => 'Apple Music', 'tidal' => 'TIDAL', 'deezer' => 'Deezer', 'radioparadise' => 'Radio Paradise');

	/**
	 * Onglet « Qualité » des réglages avancés : services et leur qualité actuelle à gauche, qualités du service choisi à droite ; listes lues chez le lecteur par le script.
	 * @param string $actuel service présélectionné (identifiant) ; @return string HTML (contenu du panneau)
	 */
	public static function panneauQualite($actuel) {
		$h = function ($t) { return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8'); };
		$actuel = isset(self::SERVICES_QUALITE[$actuel]) ? $actuel : 'qobuz';
		$services = '';
		foreach (self::SERVICES_QUALITE as $id => $nom) {
			$services .= '<button type="button" data-role="none" class="evs-reg-l evs-qu-serv" aria-pressed="' . ($id === $actuel ? 'true' : 'false') . '" data-evs-qu-service="' . $h($id) . '"><span class="evs-reg-t">' . $h($nom) . '</span><span class="evs-reg-v"><small>…</small></span></button>';
		}
		return '<section class="evs-reg-sec"><h4>' . $h(__('Services', __FILE__)) . '</h4><div class="evs-qu-services">' . $services . '</div></section>'
			. '<section class="evs-reg-sec evs-reg-droite"><h4>' . $h(__('Qualité de streaming', __FILE__)) . self::info(self::textes()['qualiteAide']) . '</h4><div class="evs-qu-choix"></div></section>';
	}

	/**
	 * Script des onglets Style sonore et Qualité, ajouté à celui des réglages avancés dont il reprend « m », T et evsPost ; chaque onglet est lu à sa première ouverture.
	 * @return string JavaScript
	 */
	public static function script() {
		return 'var ST = ' . json_encode(array('t' => self::textes(), 'sorties' => self::SORTIES,
			'listes' => array('mode' => array(array(0, __('Indépendant', __FILE__)), array(1, __('Compatible', __FILE__))), 'range' => array(array(1, '±20'), array(2, '±40'), array(3, '±100')))),
			JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ";\n"
			. <<<'JS'
// Appel de l'ajax pour les onglets Style sonore et Qualité ; ok(résultat) ou ko(message)
function evsStAppel(action, extra, ok, ko) {
  evsPost(action, extra).then(function (r) { if (r && r.state == 'ok') ok(r.result); else ko(r && r.result ? String(r.result) : ST.t.erreur) }).catch(function () { ko(ST.t.erreur) })
}
// Message commun de la fenêtre, sous « Modifier » (c : at pendant un envoi, ok après)
function evsStDire(t, c) { var s = m.querySelector('.evs-reg-stat'); if (s) { s.textContent = t || ''; s.className = 'evs-reg-stat' + (c ? ' ' + c : '') } }
function evsStEdition() { var r = m.querySelector('.evs-reg'); return !!r && r.classList.contains('evs-reg-edition') }
// Appelle lire() à la première ouverture d'un onglet et suivre() à chaque passage en modification ou en lecture
function evsStOnglet(nom, lire, suivre) {
  var lu = false
  m.addEventListener('click', function (e) {
    var o = e.target.closest('[data-evs-onglet]')
    if (o && !lu && o.getAttribute('data-evs-onglet') === nom) { lu = true; lire() }
    if (e.target.closest('.evs-reg-modifier')) suivre()
  })
  suivre()
}
// Onglet Style sonore
;(function () {
  var racine = m.querySelector('[data-evs-panneau="style"]'); if (!racine) return
  // attente : écritures pas encore envoyées ; glisse : curseur tenu par le doigt (jamais déplacé par une réponse du lecteur)
  var sortie = '', etat = null, attente = {}, enCours = false, minuterie = null, glisse = ''
  var fmt = function (v, d) { return (v > 0 ? '+' : v < 0 ? '−' : '') + Math.abs(v).toFixed(d || 0).replace('.', ',') }
  var texte = function (cle, v) { return cle === 'gain' ? fmt(v, 2) + ' dB' : fmt(v) }
  var val = function (cle, t) { racine.querySelectorAll('[data-evs-st-val="' + cle + '"]').forEach(function (e) { e.textContent = t }) }
  var corps = function (gris) { racine.querySelectorAll('.evs-st-corps').forEach(function (c) { c.classList.toggle('evs-st-attente', gris) }) }
  // Oui ou Non en pastille, comme les autres onglets ; le bandeau suit la sortie en cours du lecteur
  var actif = function (on) {
    var v = racine.querySelector('[data-evs-st-val="actif"]'), p = document.createElement('span')
    p.className = 'evs-reg-pastille evs-reg-' + (on ? 'oui' : 'non'); p.textContent = on ? ST.t.oui : ST.t.non; v.textContent = ''; v.appendChild(p)
    var b = m.querySelector('[data-evs-bandeau="style"]'); if (b && etat && sortie === etat.sortieActive) b.textContent = on ? ST.t.oui : ST.t.non
  }
  // Valeur de départ d'un réglage : 0 pour un curseur, celle donnée par le lecteur pour le gain (comme « Réinitialiser cette sortie ») ; ses boutons sont grisés quand elle est déjà en place
  var depart = function (cle) { return cle === 'gain' ? etat.gain.defaut : 0 }
  var remises = function () {
    racine.querySelectorAll('[data-evs-st-raz]').forEach(function (b) {
      var cle = b.getAttribute('data-evs-st-raz'), r = racine.querySelector('[data-evs-st-cle="' + cle + '"] input')
      b.disabled = !etat || !evsStEdition() || Math.abs(parseFloat(r.value) - depart(cle)) < 0.005
    })
  }
  // Pose l'état lu dans l'onglet, sauf les réglages en attente d'envoi ou en cours de glissement
  var afficher = function () {
    if (!etat) return
    corps(false)
    val('effectif', fmt(etat.gain.effectif, 2) + ' dB'); val('automatique', fmt(etat.gain.automatique, 2) + ' dB')
    var libre = function (cle) { return !attente[sortie + ':' + cle] && glisse !== cle }
    var it = racine.querySelector('.evs-reg-inter')
    if (libre('enabled')) { it.classList.toggle('on', etat.actif); it.setAttribute('aria-checked', etat.actif ? 'true' : 'false'); actif(etat.actif) }
    ;['mode', 'range'].forEach(function (cle) {
      var b = racine.querySelector('[data-evs-st-liste="' + cle + '"]'), v = cle === 'mode' ? etat.mode : etat.plage
      if (!libre(cle)) return
      b.setAttribute('data-evs-courant', v); ST.listes[cle].forEach(function (c) { if (c[0] === v) { b.querySelector('span').textContent = c[1]; val(cle, c[1]) } })
    })
    racine.querySelectorAll('[data-evs-st-cle]').forEach(function (z) {
      var cle = z.getAttribute('data-evs-st-cle'), r = z.querySelector('input'), v = cle === 'gain' ? etat.gain.manuel : etat.valeurs[cle]
      if (cle !== 'gain') { r.min = -etat.amplitude; r.max = etat.amplitude }
      if (!libre(cle)) return
      r.value = v; z.setAttribute('data-evs-v', v); z.querySelector('output').textContent = texte(cle, v)
    })
    remises()
  }
  // Écritures une par une (le lecteur les traite en différé) ; un même réglage changé plusieurs fois n'est envoyé qu'avec sa dernière valeur
  var vider = function () {
    var cles = Object.keys(attente); if (enCours || !cles.length) return
    var c = attente[cles[0]]; delete attente[cles[0]]; enCours = true; evsStDire(ST.t.envoi, 'at')
    evsStAppel('styleSonoreEcrire', c, function (r) {
      enCours = false; if (c.sortie === sortie) { etat = r; afficher() }
      if (Object.keys(attente).length) vider(); else evsStDire(ST.t.ok, 'ok')
    }, function (t) { enCours = false; attente = {}; charger(sortie, t) })
  }
  var poser = function (cle, nom, valeur, index, delai) {
    attente[sortie + ':' + cle] = { sortie: sortie, nom: nom, valeur: valeur, index: index }
    clearTimeout(minuterie); minuterie = setTimeout(vider, delai)
  }
  var poserCurseur = function (z, v, delai) {
    var cle = z.getAttribute('data-evs-st-cle')
    z.setAttribute('data-evs-v', v); z.querySelector('output').textContent = texte(cle, v)
    if (cle === 'gain') poser('gain', 'manualGainDb', v, -1, delai); else poser(cle, 'values', v, cle, delai)
    remises()
  }
  // Lecture de l'état d'une sortie ('' : la sortie en cours) ; erreur : message à garder après une écriture refusée
  var charger = function (s, erreur) {
    sortie = s; window.eversoloMenuFermer(); if (!erreur) { evsStDire(ST.t.lecture, 'at'); corps(true) }
    var choisir = function () { racine.querySelectorAll('[data-evs-st-sortie]').forEach(function (b) { b.setAttribute('aria-selected', b.getAttribute('data-evs-st-sortie') === sortie ? 'true' : 'false') }) }
    if (s) choisir()
    evsStAppel('styleSonoreEtat', { sortie: s }, function (r) {
      if (sortie !== s) return
      if (!s) { sortie = ST.sorties[r.sortieActive] ? r.sortieActive : 'XLR'; choisir() }
      etat = r; evsStDire(erreur || ''); afficher()
    }, function (t) { if (sortie === s) evsStDire(t) })
  }
  racine.addEventListener('input', function (e) {
    var z = e.target.closest('[data-evs-st-cle]'); if (!z) return
    glisse = z.getAttribute('data-evs-st-cle'); z.querySelector('output').textContent = texte(glisse, parseFloat(e.target.value)); remises()
  })
  racine.addEventListener('change', function (e) {
    var z = e.target.closest('[data-evs-st-cle]'); if (!z) return
    glisse = ''; poserCurseur(z, parseFloat(e.target.value), 150)
  })
  racine.addEventListener('click', function (e) {
    var b = e.target.closest('button')
    if (!b || b.disabled) return
    if (b.hasAttribute('data-evs-st-sortie')) { charger(b.getAttribute('data-evs-st-sortie')); return }
    if (!etat || !evsStEdition() || racine.querySelector('.evs-st-attente')) return
    if (b.classList.contains('evs-reg-inter')) {
      var on = !b.classList.contains('on'); b.classList.toggle('on', on); b.setAttribute('aria-checked', on ? 'true' : 'false'); poser('enabled', 'enabled', on ? 1 : 0, -1, 0)
    } else if (b.hasAttribute('data-evs-st-pas')) {
      var z = b.closest('[data-evs-st-cle]'), r = z.querySelector('input')
      var v = Math.round((parseFloat(z.getAttribute('data-evs-v')) + parseFloat(b.getAttribute('data-evs-st-pas')) * (b.evsFois || 1)) * 100) / 100
      v = Math.max(parseFloat(r.min), Math.min(parseFloat(r.max), v)); r.value = v; poserCurseur(z, v, 500)
    } else if (b.hasAttribute('data-evs-st-raz')) {
      var quoi = b.getAttribute('data-evs-st-raz'), zone = racine.querySelector('[data-evs-st-cle="' + quoi + '"]'), voulu = depart(quoi), ici = sortie
      var hausse = quoi === 'gain' ? voulu - parseFloat(zone.getAttribute('data-evs-v')) : 0
      var remettre = function (oui) { if (oui && ici === sortie) { zone.querySelector('input').value = voulu; poserCurseur(zone, voulu, 0) } }
      // Gain bien plus bas que sa valeur de départ : le son monterait d'un coup, question d'abord
      if (hausse <= 6) return remettre(true)
      window.eversoloDemander({ dans: evsZoneDlg(), titre: b.getAttribute('aria-label'), texte: ST.t.gainPlus.replace('%v', texte('gain', voulu)).replace('%n', Math.abs(hausse).toFixed(1).replace('.', ',')), ok: ST.t.remettre, icone: 'fas fa-undo' }).then(remettre)
    } else if (b.classList.contains('evs-reg-sel')) {
      // Liste ouverte par-dessus la fenêtre (eversolo.menus.js)
      var cle = b.getAttribute('data-evs-st-liste'), choix = ST.listes[cle], rang = -1
      choix.forEach(function (c, i) { if (String(c[0]) === b.getAttribute('data-evs-courant')) rang = i })
      window.eversoloMenuOuvrir(m, b, b.getAttribute('aria-label'), choix.map(function (c) { return { texte: c[1] } }), rang, function (i) {
        b.querySelector('span').textContent = choix[i][1]; poser(cle, cle, String(choix[i][0]), -1, 0)
      })
    } else if (b.classList.contains('evs-st-reinit')) {
      window.eversoloDemander({ dans: evsZoneDlg(), titre: ST.t.reinit, texte: ST.t.confirmer, note: ST.t.reinitNote, ok: ST.t.reinitOk, icone: 'fas fa-undo' }).then(function (oui) {
        if (!oui) return
        var s = sortie; attente = {}; evsStDire(ST.t.envoi, 'at')
        evsStAppel('styleSonoreReinit', { sortie: s }, function (r) { if (s === sortie) { etat = r; afficher() } evsStDire(ST.t.ok, 'ok') }, function (t) { evsStDire(t) })
      })
    }
  })
  // Hors du mode modification, seuls les boutons de sortie répondent
  evsStOnglet('style', function () { charger('') }, function () {
    var on = evsStEdition()
    racine.querySelectorAll('button:not([data-evs-st-sortie]), input').forEach(function (x) { x.disabled = !on })
    remises()
  })
})()
// Onglet Qualité
;(function () {
  var racine = m.querySelector('[data-evs-panneau="qualite"]'); if (!racine) return
  var zone = racine.querySelector('.evs-qu-choix'), boutons = racine.querySelectorAll('[data-evs-qu-service]'), etats = {}, service = ''
  // Qualité actuelle écrite à côté du nom du service
  var etiquette = function (s) {
    var r = etats[s], c = r && r.liste && r.liste[r.choisi]
    racine.querySelector('[data-evs-qu-service="' + s + '"] small').textContent = c ? c.titre : '–'
  }
  var rendre = function () {
    var s = service, r = etats[s]; zone.textContent = ''; if (!r) return
    if (r.erreur || !r.liste.length) { var v = document.createElement('div'); v.className = 'evs-reg-vide'; v.textContent = r.erreur || ST.t.qualiteVide; zone.appendChild(v); return }
    r.liste.forEach(function (q, i) {
      var b = document.createElement('button'); b.type = 'button'; b.setAttribute('data-role', 'none'); b.disabled = !evsStEdition()
      b.className = 'evs-st-choix' + (i === r.choisi ? ' evs-st-actif' : ''); b.setAttribute('aria-pressed', i === r.choisi ? 'true' : 'false')
      var n = document.createElement('span'), c = document.createElement('span'); n.textContent = q.titre; c.className = 'evs-st-coche'; c.textContent = i === r.choisi ? '✓' : ''
      b.appendChild(n); b.appendChild(c)
      b.addEventListener('click', function () {
        if (i === r.choisi) return
        evsStDire(ST.t.envoi, 'at')
        evsStAppel('qualiteChoix', { service: s, qualite: q.qualite }, function () { r.choisi = i; evsStDire(ST.t.ok, 'ok'); etiquette(s); rendre() }, function (t) { evsStDire(t) })
      })
      zone.appendChild(b)
    })
  }
  // Lit la liste d'un service une seule fois, puis fin()
  var lire = function (s, fin) {
    if (etats[s]) { fin(); return }
    evsStAppel('qualiteEtat', { service: s }, function (r) { etats[s] = r; etiquette(s); fin() }, function (t) { etats[s] = { erreur: t, liste: [], choisi: -1 }; etiquette(s); fin() })
  }
  var choisir = function (s, fin) {
    service = s; boutons.forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-evs-qu-service') === s ? 'true' : 'false') })
    zone.textContent = ''; if (!etats[s]) evsStDire(ST.t.lecture, 'at')
    lire(s, function () { evsStDire(''); if (service === s) rendre(); if (fin) fin() })
  }
  boutons.forEach(function (b) { b.addEventListener('click', function () { choisir(b.getAttribute('data-evs-qu-service')) }) })
  evsStOnglet('qualite', function () {
    // Service en cours d'abord, puis les autres un par un (une seule demande à la fois au lecteur)
    var autres = []; boutons.forEach(function (b) { if (b.getAttribute('aria-pressed') !== 'true') autres.push(b.getAttribute('data-evs-qu-service')) })
    var suivant = function () { var s = autres.shift(); if (s && m.isConnected !== false) lire(s, suivant) }
    choisir(racine.querySelector('[aria-pressed="true"]').getAttribute('data-evs-qu-service'), suivant)
  }, function () { zone.querySelectorAll('button').forEach(function (x) { x.disabled = !evsStEdition() }) })
})()

JS;
	}
}
