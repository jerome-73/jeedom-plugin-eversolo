<?php
/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Jeedom is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
 */

/**
 * Fenêtre « Albums de l'artiste » : albums de l'artiste en cours dans la bibliothèque et dans chaque service configuré, EP et singles, artistes proches.
 * L'artiste, ses albums, leur popularité et les artistes proches viennent du catalogue public de Deezer ; pour Apple Music, les albums viennent de la recherche publique d'Apple.
 * Rien n'est lu avant l'ouverture de la fenêtre ; chaque réponse est gardée 1 h (eversoloCatalogue::lire).
 */
class eversoloAlbums {
	/** Éléments montrés d'un coup, et artistes proches demandés */
	const PAGE = 24;
	const PROCHES = 24;
	/** Contenus d'un service, et contenus de SoundCloud (qui n'a pas d'albums) */
	const GENRES = array('albums', 'singles', 'proches');
	const GENRES_SOUNDCLOUD = array('titre', 'playlist');
	const TRIS = array('ecoutes', 'recents');
	/** Noms qui ne désignent pas un artiste (mots, voir cle) */
	const ANONYMES = array('', 'various artists', 'various', 'multi interpretes', 'artistes divers', 'divers', 'compilation', 'unknown artist', 'unknown', 'artiste inconnu', 'inconnu');

	/*     * ********************Artiste******************** */

	/** Nom d'artiste réduit à ses mots, sans « The » au début, pour comparer deux noms ; @return string */
	public static function cle($nom) {
		$mots = eversoloRecherche::mots($nom);
		$mots = $mots !== '' ? $mots : mb_strtolower(trim((string) $nom));
		return preg_replace('/^the (?=\S)/', '', $mots);
	}

	/** Nom sans les invités (« A feat. B » donne « A »), ni les suivants d'une liste séparée par « ; » ; @return string */
	public static function principal($artiste) {
		$nom = trim(preg_replace('/\s+/u', ' ', (string) $artiste));
		return trim(preg_split('~\s*;\s*|\s+/\s+|\s+[(\[]?(?:feat|ft|featuring)\b\.?(?=\s+\S)~iu', $nom, 2)[0]);
	}

	/** Noms à chercher pour l'artiste d'un titre : le nom sans invités (« Earth, Wind & Fire », « AC/DC »), puis le premier d'une liste (« A, B », « A & B », « A/B ») ; @return array vide si le nom ne désigne personne */
	public static function noms($artiste) {
		$principal = self::principal($artiste);
		$noms = array();
		foreach (array($principal, trim(preg_split('~\s*[,/]\s*|\s+[&+]\s+~u', $principal, 2)[0])) as $nom) {
			if (!in_array(self::cle($nom), self::ANONYMES, true)) {
				$noms[self::cle($nom)] = $nom;
			}
		}
		return array_values($noms);
	}

	/**
	 * Artiste dans le catalogue de Deezer : le premier des noms à chercher qui y a des albums (un duo y est souvent connu, mais sans album à ce nom).
	 * @param string $artiste nom donné par le lecteur ; string $titre titre en cours, ou '' ; @return array|null id, nom, image
	 */
	public static function artisteDeezer($artiste, $titre = '') {
		$titre = $titre !== '' ? eversoloRecherche::nomCourt($titre) : '';
		$sansAlbum = null;
		foreach (self::noms($artiste) as $nom) {
			$trouve = self::artisteNomme($nom, $titre);
			if ($trouve !== null && count(self::albumsDeezer($trouve['id'])) > 0) {
				return $trouve;
			}
			$sansAlbum = $sansAlbum ?? $trouve;
		}
		return $sansAlbum;
	}

	/** Artiste de Deezer portant ce nom : retrouvé par un de ses titres (deux artistes peuvent avoir le même nom), sinon le plus suivi ; @return array|null id, nom, image */
	private static function artisteNomme($nom, $titre) {
		if ($titre !== '') {
			$r = self::deezer('/search/track?limit=25&q=' . rawurlencode($nom . ' ' . $titre));
			$trouve = self::memeArtiste(array_column(is_array($r['data'] ?? null) ? $r['data'] : array(), 'artist'), $nom);
			if ($trouve !== null) {
				return $trouve;
			}
		}
		$r = self::deezer('/search/artist?limit=25&q=' . rawurlencode($nom));
		$liste = is_array($r['data'] ?? null) ? array_filter($r['data'], 'is_array') : array();
		usort($liste, function ($a, $b) { return intval($b['nb_fan'] ?? 0) <=> intval($a['nb_fan'] ?? 0); });
		return self::memeArtiste($liste, $nom);
	}

	/** Premier artiste d'une liste de Deezer qui porte ce nom ; @return array|null id, nom, image */
	private static function memeArtiste(array $artistes, $nom) {
		foreach ($artistes as $a) {
			if (is_array($a) && self::cle($a['name'] ?? '') === self::cle($nom)) {
				$e = self::artiste($a);
				if ($e !== null) {
					return $e;
				}
			}
		}
		return null;
	}

	/** Artiste de Deezer réduit à ce qui est montré ; @param array $a réponse brute ; @return array|null id, nom, image */
	private static function artiste(array $a) {
		$id = eversoloRecherche::identifiant($a['id'] ?? '');
		$nom = is_scalar($a['name'] ?? null) ? eversoloPodcast::texteBrut((string) $a['name'], 200) : '';
		$image = isset($a['picture_medium']) && is_string($a['picture_medium']) && eversoloApi::imageExterneAutorisee($a['picture_medium']) ? $a['picture_medium'] : '';
		return $id === '' || $nom === '' ? null : array('id' => $id, 'nom' => $nom, 'image' => $image);
	}

	/** Lit une page du catalogue de Deezer, gardée 1 h ; @param string $chemin à partir de « / » ; @return array */
	private static function deezer($chemin) {
		return eversoloCatalogue::lire(eversoloRecherche::DEEZER_API . $chemin, eversoloCatalogue::CACHE_LISTE);
	}

	/** Artiste choisi dans « Artistes proches » ; @param string $id identifiant de Deezer ; @return array|null id, nom, image */
	public static function artisteParId($id) {
		$id = eversoloRecherche::identifiant($id);
		return $id === '' ? null : self::artiste(self::deezer('/artist/' . $id));
	}

	/** Artistes proches ; @param string $id identifiant de Deezer ; @return array liste de array(id, nom, image) */
	public static function proches($id) {
		$r = self::deezer('/artist/' . eversoloRecherche::identifiant($id) . '/related?limit=' . self::PROCHES);
		return array_values(array_filter(array_map(function ($a) { return is_array($a) ? self::artiste($a) : null; }, is_array($r['data'] ?? null) ? $r['data'] : array())));
	}

	/*     * ********************Albums******************** */

	/** Tous les albums, EP et singles d'un artiste chez Deezer ; @param string $id ; @return array éléments (id, titre, artiste, date, annee, nombre, pochette) avec ecoutes (popularité) et genre (albums ou singles) */
	public static function albumsDeezer($id) {
		$brut = self::deezer('/artist/' . eversoloRecherche::identifiant($id) . '/albums?limit=300');
		$plus = array();
		foreach (is_array($brut['data'] ?? null) ? $brut['data'] : array() as $r) {
			if (is_array($r)) {
				$plus[eversoloRecherche::identifiant($r['id'] ?? '')] = array('ecoutes' => intval($r['fans'] ?? 0), 'genre' => in_array($r['record_type'] ?? '', array('single', 'ep'), true) ? 'singles' : 'albums');
			}
		}
		return array_map(function ($e) use ($plus) { return $e + $plus[$e['id']]; }, eversoloRecherche::normaliser($brut, 'albums'));
	}

	/**
	 * Albums, EP et singles d'un artiste sur Apple Music. Apple ne donne pas leur popularité : elle vient des albums du même nom chez Deezer.
	 * @param string $artiste nom ; string $titre titre en cours, ou '' ; string $pays ; array $deezer albumsDeezer (vide : popularité inconnue) ; @return array|null null si l'artiste n'est pas trouvé
	 */
	public static function albumsApple($artiste, $titre, $pays, array $deezer) {
		$id = self::artisteApple($artiste, $titre, $pays);
		if ($id === 0) {
			return null;
		}
		$ecoutes = array();
		foreach ($deezer as $e) {
			$cle = eversoloRecherche::nomCourt($e['titre']);
			$ecoutes[$cle] = max($e['ecoutes'], $ecoutes[$cle] ?? 0);
		}
		$albums = array();
		foreach (eversoloCatalogue::appleAlbumsArtiste($id, $pays) as $e) {
			// Apple nomme ses singles et ses EP « Titre - Single » et « Titre - EP »
			$court = preg_replace('/\s+-\s+(?:Single|EP)$/u', '', $e['titre']);
			$e['genre'] = $court !== $e['titre'] ? 'singles' : 'albums';
			$e['ecoutes'] = $ecoutes[eversoloRecherche::nomCourt($court)] ?? 0;
			$e['pochette'] = str_replace('/600x600bb.jpg', '/300x300bb.jpg', $e['pochette']);
			$albums[] = array('titre' => $court) + $e;
		}
		return $albums;
	}

	/** Identifiant d'un artiste chez Apple, par un de ses titres, sinon par son nom seul ; @return int 0 s'il est inconnu */
	private static function artisteApple($artiste, $titre, $pays) {
		$titre = $titre !== '' ? eversoloRecherche::nomCourt($titre) : '';
		foreach (self::noms($artiste) as $nom) {
			$demandes = array('entity=musicArtist&country=' . $pays . '&limit=25&term=' . rawurlencode($nom));
			if ($titre !== '') {
				array_unshift($demandes, 'entity=song&country=' . $pays . '&limit=25&term=' . rawurlencode($nom . ' ' . $titre));
			}
			foreach ($demandes as $demande) {
				$r = eversoloCatalogue::lire(eversoloCatalogue::APPLE_API . '/search?media=music&' . $demande, eversoloCatalogue::CACHE_LISTE);
				foreach (is_array($r['results'] ?? null) ? $r['results'] : array() as $x) {
					if (is_array($x) && intval($x['artistId'] ?? 0) > 0 && self::cle($x['artistName'] ?? '') === self::cle($nom)) {
						return intval($x['artistId']);
					}
				}
			}
		}
		return 0;
	}

	/**
	 * Albums d'un genre, triés, chaque nom une seule fois (la version la plus écoutée). @param array $albums albumsDeezer ou albumsApple ; string $genre albums ou singles ;
	 * string $tri ecoutes (les plus écoutés d'abord) ou recents ; @return array
	 */
	public static function choisir(array $albums, $genre, $tri) {
		$albums = array_values(array_filter($albums, function ($e) use ($genre) { return $e['genre'] === $genre; }));
		$parEcoutes = function ($a, $b) { return $b['ecoutes'] !== $a['ecoutes'] ? $b['ecoutes'] - $a['ecoutes'] : strcmp($b['date'], $a['date']); };
		usort($albums, $parEcoutes);
		$uniques = array();
		foreach ($albums as $e) {
			$uniques += array(' ' . eversoloRecherche::mots($e['titre']) => $e);
		}
		$albums = array_values($uniques);
		if ($tri === 'recents') {
			usort($albums, function ($a, $b) use ($parEcoutes) { return $a['date'] !== $b['date'] ? strcmp($b['date'], $a['date']) : $parEcoutes($a, $b); });
		}
		return $albums;
	}

	/** Deux noms désignent-ils le même album (éditions et remasters compris) ? ; @return bool */
	public static function memeAlbum($a, $b) {
		return trim((string) $a) !== '' && trim((string) $b) !== '' && eversoloRecherche::nomCourt($a) === eversoloRecherche::nomCourt($b);
	}

	/*     * ********************Fenêtre******************** */

	/**
	 * Vignettes d'albums ou d'artistes. @param array $elements albums (id, titre, annee, image) ou artistes (id, nom, image) ; string $genre proches : artistes ; string $enCours nom de l'album en cours, ou ''
	 * @return string HTML
	 */
	public static function vignettes(array $elements, $genre, $enCours = '') {
		$h = function ($t) { return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8'); };
		$html = '';
		foreach ($elements as $e) {
			$image = $e['image'] !== '' ? '<img src="' . $h($e['image']) . '" alt="" loading="lazy" onerror="this.remove()">' : '';
			if ($genre === 'proches') {
				$html .= '<div class="evs-aa-al evs-aa-ar" role="button" tabindex="0" data-evs-aa-artiste="' . $h($e['id']) . '" title="' . $h($e['nom']) . '"><span class="evs-aa-im" aria-hidden="true"><i class="fas fa-user"></i>' . $image . '</span><b>' . $h($e['nom']) . '</b></div>';
				continue;
			}
			$joue = self::memeAlbum($e['titre'], $enCours);
			$lire = $h(__('Lire l\'album', __FILE__));
			$html .= '<div class="evs-aa-al' . ($joue ? ' evs-aa-joue' : '') . '" role="button" tabindex="0" data-evs-aa-album="' . $h($e['id']) . '" title="' . $h($e['titre']) . '"><span class="evs-aa-im"><i class="fas fa-compact-disc" aria-hidden="true"></i>' . $image
				. '<span class="evs-rb-fav evs-am-lire" role="button" tabindex="0" data-evs-am-lire title="' . $lire . '" aria-label="' . $lire . '">▶</span></span><b>' . $h($e['titre']) . '</b>'
				. '<small><span class="evs-aa-an">' . $h($e['annee']) . '</span><span class="evs-aa-ec">▶ ' . $h(__('En cours', __FILE__)) . '</span></small></div>';
		}
		return $html;
	}

	/**
	 * Contenu de la fenêtre, rempli par script(). @param int $idEq ; array $services clé => array(nom, visuel : HTML de l'icône), dans l'ordre des onglets ; string $courant service de la lecture en cours, ou ''
	 * @return string HTML
	 */
	public static function panneau($idEq, array $services, $courant) {
		$h = function ($t) { return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8'); };
		$onglets = '';
		foreach ($services as $cle => $s) {
			$onglets .= '<button type="button" data-role="none" class="evs-rb-og evs-rb-choix" data-evs-aa-service="' . $h($cle) . '" aria-pressed="false" title="' . $h($s['nom']) . '" aria-label="' . $h($s['nom']) . '">' . $s['visuel'] . '<span class="evs-aa-svc">' . $h($s['nom']) . '</span></button>';
		}
		$puces = function ($attribut, array $choix) use ($h) {
			$html = '';
			foreach ($choix as $cle => $nom) {
				$html .= '<button type="button" data-role="none" class="evs-rb-pc" ' . $attribut . '="' . $cle . '" aria-pressed="false">' . $h($nom) . '</button>';
			}
			return $html;
		};
		return '<div class="evs-rb-onglets evs-aa-onglets">' . $onglets . '</div>'
			. '<div class="evs-rb evs-pc evs-am evs-aa" data-evs-rb-eq="' . intval($idEq) . '" data-evs-aa-courant="' . $h($courant) . '">'
			. '<div class="evs-pc-vue-liste"><div class="evs-aa-tete"><span class="evs-aa-photo" aria-hidden="true"><i class="fas fa-user"></i></span><span class="evs-aa-qui"><span class="evs-aa-nom"></span><span class="evs-rb-dt evs-aa-detail" aria-live="polite"></span></span>'
			. '<button type="button" data-role="none" class="evs-rb-pc evs-aa-revenir" hidden></button></div>'
			. '<div class="evs-aa-barre"><div class="evs-rb-puces">' . $puces('data-evs-aa-genre', array('albums' => __('Albums', __FILE__), 'singles' => __('EP et singles', __FILE__), 'proches' => __('Artistes proches', __FILE__), 'titre' => __('Titres', __FILE__), 'playlist' => __('Playlists', __FILE__))) . '</div>'
			. '<div class="evs-rb-puces evs-aa-tri">' . $puces('data-evs-aa-tri', array('ecoutes' => __('Les plus écoutés', __FILE__), 'recents' => __('Récents', __FILE__))) . '</div></div>'
			. '<p class="evs-am-avis evs-aa-avis" hidden></p><p class="evs-rb-info" aria-live="polite"></p><div class="evs-aa-grille"></div><div class="evs-rb-liste"></div>'
			. '<button type="button" data-role="none" class="evs-rb-plus" hidden>' . $h(__('Afficher la suite', __FILE__)) . '</button><p class="evs-rb-note"></p>'
			. '<div class="evs-aa-autres" hidden><div class="evs-rb-puces"><button type="button" data-role="none" class="evs-rb-pc evs-aa-voir" aria-expanded="false"></button>'
			. '<button type="button" data-role="none" class="evs-rb-pc evs-aa-chercher" title="' . $h(__('Une recherche Tavily par album, 10 au plus à la fois', __FILE__)) . '"></button></div><p class="evs-rb-dt evs-aa-bilan" aria-live="polite" hidden></p>'
			. '<div class="evs-aa-replie" hidden><p class="evs-rb-dt">' . $h(__('Qobuz ne connaît pas le code-barres de ces albums : c\'est courant pour ceux sortis depuis 2018. Certains y sont quand même, sous un autre numéro.', __FILE__)) . '</p><div class="evs-aa-grille"></div></div></div></div>'
			. '<div class="evs-pc-vue-fiche" hidden><button type="button" data-role="none" class="evs-rb-pc evs-pc-retour"></button><div class="evs-pc-entete"></div><p class="evs-rb-info" aria-live="polite"></p><div class="evs-rb-liste"></div>'
			. '<p class="evs-rb-note">' . $h(__('Toucher un titre lance l\'album à partir de ce titre.', __FILE__)) . '</p></div>' . eversolo::htmlVueAjout($h) . '</div>';
	}

	/** Script de la fenêtre, exécuté avec la variable m (la fenêtre) ; @return string JavaScript, sans « # » */
	public static function script() {
		$t = array(
			'chargement' => __('Chargement…', __FILE__), 'erreur' => __('Recherche impossible.', __FILE__), 'reessayer' => __('Réessayer', __FILE__), 'envoi' => __('Envoi au lecteur…', __FILE__), 'lance' => __('Lecture lancée sur le lecteur.', __FILE__),
			'lancement' => __('Lancement impossible.', __FILE__), 'lire' => __('Lire l\'album', __FILE__), 'enLecture' => __('Artiste en cours de lecture', __FILE__), 'unAutre' => __('1 autre, non trouvé sur Qobuz', __FILE__), 'autres' => __('autres, non trouvés sur Qobuz', __FILE__),
			'chercher' => __('Chercher avec Tavily', __FILE__), 'recherche' => __('Recherche…', __FILE__), 'unTrouve' => __('1 album trouvé sur Qobuz, ajouté à la liste', __FILE__), 'trouves' => __('albums trouvés sur Qobuz, ajoutés à la liste', __FILE__), 'rienTrouve' => __('Aucun de ces albums n\'a été trouvé sur Qobuz', __FILE__), 'procheDe' => __('Artiste proche de', __FILE__),
			'un' => array('albums' => __('1 album', __FILE__), 'singles' => __('1 EP ou single', __FILE__), 'proches' => __('1 artiste proche', __FILE__), 'titre' => __('1 titre', __FILE__), 'playlist' => __('1 playlist', __FILE__)),
			'plusieurs' => array('albums' => __('albums', __FILE__), 'singles' => __('EP et singles', __FILE__), 'proches' => __('artistes proches', __FILE__), 'titre' => __('titres', __FILE__), 'playlist' => __('playlists', __FILE__)),
			'aucun' => array('albums' => __('Aucun album de cet artiste ici.', __FILE__), 'singles' => __('Aucun EP ni single de cet artiste ici.', __FILE__), 'proches' => __('Aucun artiste proche connu.', __FILE__), 'titre' => __('Aucun titre trouvé.', __FILE__), 'playlist' => __('Aucune playlist trouvée.', __FILE__)),
		);
		return 'var T_AA = ' . json_encode($t, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . "\n" . <<<'JS'
;(function () {
  var aa = m.querySelector('.evs-aa'); if (!aa) return
  var T = T_AA, eq = aa.getAttribute('data-evs-rb-eq'), courant = aa.getAttribute('data-evs-aa-courant'), memoire = 'eversoloAlbums' + eq
  var liste = aa.querySelector('.evs-pc-vue-liste'), fiche = aa.querySelector('.evs-pc-vue-fiche'), ajout = aa.querySelector('.evs-am-vue-ajout')
  var grille = liste.querySelector('.evs-aa-grille'), lignes = liste.querySelector('.evs-rb-liste'), info = liste.querySelector('.evs-rb-info'), plus = liste.querySelector('.evs-rb-plus'), revenir = liste.querySelector('.evs-aa-revenir')
  var onglets = Array.prototype.slice.call(m.querySelectorAll('[data-evs-aa-service]')), cles = onglets.map(function (o) { return o.getAttribute('data-evs-aa-service') })
  // service ; genre par famille (services, SoundCloud) ; tri ; artistes : proches choisis l'un après l'autre (vide : l'artiste en cours)
  var etat = { service: '', genre: 'albums', genreSc: 'titre', tri: 'ecoutes' }, artistes = [], premier = '', numero = 0, debut = 0, album = '', trouves = 0, nonTrouves = 0, aChercher = [], idArtiste = ''
  var autres = liste.querySelector('.evs-aa-autres'), voir = autres.querySelector('.evs-aa-voir'), autresGrille = autres.querySelector('.evs-aa-grille'), chercher = autres.querySelector('.evs-aa-chercher'), bilan = autres.querySelector('.evs-aa-bilan')
  try { var garde = JSON.parse(localStorage.getItem(memoire) || 'null') || {}; for (var k in etat) if (typeof garde[k] === 'string') etat[k] = garde[k] } catch (e) {}
  if (etat.genre !== 'singles') etat.genre = 'albums'
  if (etat.genreSc !== 'playlist') etat.genreSc = 'titre'
  if (etat.tri !== 'recents') etat.tri = 'ecoutes'
  // Onglet de départ : le service qui joue, sinon le dernier choisi, sinon le premier service
  etat.service = cles.indexOf(courant) >= 0 ? courant : (cles.indexOf(etat.service) >= 0 ? etat.service : (cles.length > 1 && cles[0] === 'bibliotheque' ? cles[1] : cles[0]))
  var garder = function () { try { localStorage.setItem(memoire, JSON.stringify(etat)) } catch (e) {} }
  var genre = function () { return etat.service === 'soundcloud' ? etat.genreSc : (etat.service === 'bibliotheque' ? 'albums' : etat.genre) }
  var appel = function (donnees, ok, ko) {
    var corps = new URLSearchParams(); corps.append('id', eq); corps.append('service', etat.service)
    for (var k in donnees) corps.append(k, donnees[k])
    fetch('plugins/eversolo/core/ajax/eversolo.ajax.php', { method: 'POST', credentials: 'same-origin', body: corps })
      .then(function (r) { return r.json() })
      .then(function (r) { if (r && r.state == 'ok') ok(r.result); else ko(r && r.result ? String(r.result) : '') })
      .catch(function () { ko('') })
  }
  var echec = function (zone, msg, refaire) {
    zone.textContent = (msg || T.erreur) + ' '
    var b = document.createElement('button'); b.type = 'button'; b.className = 'evs-rb-reessayer'; b.textContent = T.reessayer
    b.addEventListener('click', refaire); zone.appendChild(b)
  }
  var sansRefus = function () { aa.querySelectorAll('.evs-am-refus').forEach(function (x) { x.remove() }) }
  // Onglets, contenus et tri proposés par le service affiché
  var marquer = function () {
    var g = genre(), sc = etat.service === 'soundcloud'
    onglets.forEach(function (o) { var on = o.getAttribute('data-evs-aa-service') === etat.service; o.classList.toggle('evs-rb-on', on); o.setAttribute('aria-pressed', on ? 'true' : 'false') })
    liste.querySelectorAll('[data-evs-aa-genre]').forEach(function (b) {
      var c = b.getAttribute('data-evs-aa-genre'); b.hidden = etat.service === 'bibliotheque' || (c === 'titre' || c === 'playlist') !== sc; b.setAttribute('aria-pressed', c === g ? 'true' : 'false')
    })
    liste.querySelector('.evs-aa-tri').hidden = sc || etat.service === 'bibliotheque' || g === 'proches'
    liste.querySelector('.evs-aa-barre').hidden = etat.service === 'bibliotheque'
    liste.querySelectorAll('[data-evs-aa-tri]').forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-evs-aa-tri') === etat.tri ? 'true' : 'false') })
    revenir.hidden = !artistes.length
    if (artistes.length) revenir.textContent = '← ' + (artistes.length > 1 ? artistes[artistes.length - 2].nom : premier)
  }
  // Photo et nom de l'artiste
  var poserArtiste = function (a, detail) {
    var photo = liste.querySelector('.evs-aa-photo'), img = photo.querySelector('img')
    liste.querySelector('.evs-aa-nom').textContent = a.nom || ''; liste.querySelector('.evs-aa-detail').textContent = detail
    if (img && img.getAttribute('src') !== a.image) { img.remove(); img = null }
    if (!img && a.image) { img = document.createElement('img'); img.alt = ''; img.onerror = function () { this.remove() }; img.src = a.image; photo.appendChild(img) }
  }
  // Albums non trouvés chez Qobuz : repliés sous un bouton qui dit leur nombre ; un autre les cherche avec Tavily, 10 au plus à la fois
  var deplier = function (oui) {
    voir.setAttribute('aria-expanded', oui ? 'true' : 'false'); autres.querySelector('.evs-aa-replie').hidden = !oui
    voir.textContent = (oui ? '▾ ' : '▸ ') + (nonTrouves > 1 ? nonTrouves + ' ' + T.autres : T.unAutre); voir.hidden = !nonTrouves
    chercher.hidden = !aChercher.length; chercher.textContent = T.chercher + ' (' + Math.min(10, aChercher.length) + ')'
  }
  voir.addEventListener('click', function () { deplier(voir.getAttribute('aria-expanded') !== 'true') })
  // Détail sous le nom de l'artiste : provenance et nombre
  var detail = function (total) {
    var a = artistes.length, g = genre()
    return (a ? T.procheDe + ' ' + (a > 1 ? artistes[a - 2].nom : premier) : T.enLecture) + (total ? ' · ' + (total > 1 ? total + ' ' + T.plusieurs[g] : T.un[g]) : '')
  }
  chercher.addEventListener('click', function () {
    if (chercher.classList.contains('evs-attente')) return
    var n = numero, lot = aChercher.slice(0, 10)
    var dire = function (texte) { chercher.classList.remove('evs-attente'); bilan.hidden = false; bilan.textContent = texte }
    chercher.classList.add('evs-attente'); chercher.textContent = T.recherche; bilan.hidden = true
    appel({ action: 'albumsArtisteChercher', artiste: idArtiste, albums: lot.join(',') }, function (r) {
      if (n !== numero) return
      aChercher = aChercher.filter(function (id) { return r.cherches.indexOf(id) < 0 })
      grille.insertAdjacentHTML('beforeend', r.html || ''); trouves += r.total; nonTrouves -= r.total
      grille.querySelectorAll('.evs-aa-al').forEach(function (x) { var y = autresGrille.querySelector('[data-evs-aa-album="' + x.getAttribute('data-evs-aa-album') + '"]'); if (y) y.remove() })
      if (trouves) info.textContent = ''
      liste.querySelector('.evs-aa-detail').textContent = detail(trouves)
      dire(r.total > 1 ? r.total + ' ' + T.trouves : (r.total ? T.unTrouve : T.rienTrouve)); deplier(voir.getAttribute('aria-expanded') === 'true')
    }, function (msg) { if (n === numero) { dire(msg || T.erreur); deplier(voir.getAttribute('aria-expanded') === 'true') } })
  })
  // Charge un lot ; suite : à la fin de la liste
  var charger = function (suite) {
    var n = ++numero, g = genre(), a = artistes[artistes.length - 1], avis = liste.querySelector('.evs-aa-avis')
    plus.hidden = true; sansRefus(); marquer()
    if (!suite) { grille.innerHTML = ''; lignes.innerHTML = autresGrille.innerHTML = ''; autres.hidden = bilan.hidden = true; chercher.classList.remove('evs-attente'); debut = trouves = nonTrouves = 0; aChercher = []; deplier(false); avis.hidden = true; info.textContent = T.chargement }
    appel({ action: 'albumsArtisteListe', genre: g, tri: etat.tri, artiste: a ? a.id : '', debut: debut }, function (r) {
      if (n !== numero) return
      if (!a) premier = r.artiste.nom
      ;(etat.service === 'soundcloud' ? lignes : grille).insertAdjacentHTML('beforeend', r.html || '')
      // Qobuz : chaque lot donne ses albums retrouvés, et à part ceux qui n'ont pas pu l'être
      var total = r.partiel ? (trouves += r.total) : r.total
      nonTrouves += r.nombreAutres || 0; aChercher = aChercher.concat(r.aChercher || []); idArtiste = r.idArtiste || ''; autres.hidden = !nonTrouves; autresGrille.insertAdjacentHTML('beforeend', r.autres || ''); deplier(voir.getAttribute('aria-expanded') === 'true')
      debut = r.debutSuivant; plus.hidden = !r.suite; info.textContent = r.message || (total ? '' : T.aucun[g])
      avis.innerHTML = r.avis || ''; avis.hidden = !r.avis; liste.querySelector('.evs-rb-note').textContent = r.note || ''
      poserArtiste(r.artiste, detail(total))
    }, function (msg) { if (n === numero) echec(info, msg, function () { charger(suite) }) })
  }
  var montrer = function (vue) { liste.hidden = vue !== liste; fiche.hidden = vue !== fiche; ajout.hidden = vue !== ajout }
  onglets.forEach(function (o) {
    o.addEventListener('click', function () { etat.service = o.getAttribute('data-evs-aa-service'); garder(); album = ''; montrer(liste); charger(false) })
  })
  liste.querySelectorAll('[data-evs-aa-genre]').forEach(function (b) {
    b.addEventListener('click', function () { etat[etat.service === 'soundcloud' ? 'genreSc' : 'genre'] = b.getAttribute('data-evs-aa-genre'); garder(); charger(false) })
  })
  liste.querySelectorAll('[data-evs-aa-tri]').forEach(function (b) { b.addEventListener('click', function () { etat.tri = b.getAttribute('data-evs-aa-tri'); garder(); charger(false) }) })
  revenir.addEventListener('click', function () { artistes.pop(); charger(false) })
  plus.addEventListener('click', function () { charger(true) })
  // Lecture : album entier (titre vide), à partir d'un titre, ou élément SoundCloud ; le refus s'écrit sous ce qui a été touché
  var lire = function (idAlbum, idTitre, touche, zone) {
    if (aa.querySelector('.evs-attente')) return
    sansRefus(); touche.classList.add('evs-attente'); zone.textContent = T.envoi
    appel({ action: 'albumsArtisteJouer', album: idAlbum, titre: idTitre }, function () {
      touche.classList.remove('evs-attente'); zone.textContent = T.lance
      liste.querySelectorAll('.evs-aa-al').forEach(function (x) { x.classList.toggle('evs-aa-joue', x.getAttribute('data-evs-aa-album') === idAlbum) })
      aa.querySelectorAll('.evs-rb-actif').forEach(function (x) { x.classList.remove('evs-rb-actif') })
      var ligne = touche.classList.contains('evs-rb-st') ? touche : (fiche.hidden ? null : fiche.querySelector('.evs-rb-st'))
      if (ligne) ligne.classList.add('evs-rb-actif')
    }, function (msg) {
      var p = document.createElement('p'); p.className = 'evs-am-avis evs-am-refus'; p.setAttribute('role', 'alert'); p.textContent = msg || T.lancement
      touche.classList.remove('evs-attente'); zone.textContent = ''
      if (touche.classList.contains('evs-rb-pc')) fiche.querySelector('.evs-pc-entete').insertAdjacentElement('afterend', p); else touche.insertAdjacentElement('afterend', p)
    })
  }
  // Album ouvert : pochette, titre, « Lire l'album », puis ses titres
  var ouvrir = function (id) {
    var entete = fiche.querySelector('.evs-pc-entete'), zone = fiche.querySelector('.evs-rb-info'), titres = fiche.querySelector('.evs-rb-liste')
    sansRefus(); album = id; entete.textContent = ''; titres.innerHTML = ''; zone.textContent = T.chargement; montrer(fiche)
    fiche.querySelector('.evs-pc-retour').textContent = '← ' + liste.querySelector('.evs-aa-nom').textContent
    appel({ action: 'albumsArtisteAlbum', album: id }, function (r) {
      if (id !== album) return
      var tx = document.createElement('div'); tx.className = 'evs-pc-fiche-tx'
      if (r.image) { var img = document.createElement('img'); img.className = 'evs-pc-couv'; img.alt = ''; img.onerror = function () { img.remove() }; img.src = r.image; entete.appendChild(img) }
      var t = document.createElement('div'); t.className = 'evs-pc-fiche-titre'; t.textContent = r.titre
      var d = document.createElement('div'); d.className = 'evs-rb-dt'; d.textContent = r.detail
      var b = document.createElement('button'); b.type = 'button'; b.className = 'evs-rb-pc'; b.textContent = '▶ ' + T.lire; b.setAttribute('aria-pressed', 'true')
      b.addEventListener('click', function () { lire(id, '', b, zone) })
      tx.appendChild(t); tx.appendChild(d); tx.appendChild(b); entete.appendChild(tx); titres.innerHTML = r.html || ''; zone.textContent = ''
    }, function (msg) { if (id === album) echec(zone, msg, function () { ouvrir(id) }) })
  }
  fiche.querySelector('.evs-pc-retour').addEventListener('click', function () { album = ''; montrer(liste) })
  var agir = function (e) {
    var x = e.target.closest('.evs-aa-al, .evs-rb-st'); if (!x || !aa.contains(x) || ajout.contains(x)) return
    e.preventDefault(); e.stopPropagation()
    if (x.hasAttribute('data-evs-aa-artiste')) { artistes.push({ id: x.getAttribute('data-evs-aa-artiste'), nom: x.title }); etat.genre = 'albums'; charger(false) }
    else if (x.hasAttribute('data-evs-aa-album')) { if (e.target.closest('[data-evs-am-lire]')) lire(x.getAttribute('data-evs-aa-album'), '', x, info); else ouvrir(x.getAttribute('data-evs-aa-album')) }
    // « + » d'un titre : choix d'une playlist (scriptTitres), puis retour à l'album
    else if (e.target.closest('[data-evs-am-ajout]')) { montrer(ajout); ouvrirAjout(etat.service, x, function () { montrer(fiche) }) }
    else if (x.hasAttribute('data-evs-am-titre')) lire(x.getAttribute('data-evs-am-de'), x.getAttribute('data-evs-am-titre'), x, fiche.querySelector('.evs-rb-info'))
    else if (x.hasAttribute('data-evs-ln-cle')) lire(x.getAttribute('data-evs-ln-cle'), '', x, info)
  }
  aa.addEventListener('click', agir)
  aa.addEventListener('keydown', function (e) { if ((e.key === 'Enter' || e.key === ' ') && e.target.closest('.evs-aa-al, .evs-rb-st')) agir(e) })
  charger(false)
})()

JS;
	}
}
