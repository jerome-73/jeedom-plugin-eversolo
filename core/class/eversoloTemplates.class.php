<?php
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
 */

/**
 * Templates de tuile : lecture, validation stricte, import ZIP et génération du CSS.
 * Les templates livrés sont dans core/templates/<id>.json (lecture seule, icônes tracées par le moteur).
 * Les templates importés sont dans data/eversolo/templates/<id>/ (template.json, icons/, fonts/, LICENSE) :
 * ils survivent aux mises à jour du plugin. Un template ne s'applique qu'à la tuile.
 */
class eversoloTemplates {
	/** Version du format de fichier template.json acceptée */
	const FORMAT = 1;
	/** Icônes obligatoires d'un template importé (un SVG 24×24 par icône, dans icons/) */
	const ICONES = array('input', 'output', 'advanced', 'dsp', 'equalizer', 'subwoofer', 'play_mode', 'services', 'radio', 'volume', 'power', 'screen');
	/** Types d'afficheur connus */
	const AFFICHEURS = array('vu', 'vu1', 'vu2', 'vfd', 'dig', 'dot', 'led', 'tube', 'dial', 'wave', 'barre');
	/** Limites de l'import (octets) */
	const MAX_ZIP = 3145728;
	const MAX_JSON = 20480;
	const MAX_SVG = 8192;
	const MAX_POLICE = 307200;
	const MAX_PNG = 204800;
	const MAX_PNG_DIM = 1200;
	const MAX_ENTREES = 40;
	/** Nombre maximal de templates personnels (importés ou créés dans l'éditeur) */
	const MAX_PERSO = 10;
	/** Paramètres obligatoires de l'afficheur selon son type (dans chaque variante) */
	const AFFICHEURS_REQUIS = array(
		'vu' => array('fond', 'echelle', 'aiguille', 'cadre', 'zoneRouge'),
		'vu1' => array('fond', 'echelle', 'aiguille', 'cadre', 'zoneRouge'),
		'vu2' => array('fond', 'echelle', 'aiguille', 'cadre', 'zoneRouge', 'lampe'),
		'vfd' => array('couleur', 'fond'),
		'dig' => array('couleur', 'fond'),
		'dot' => array(),
		'led' => array('fond'),
		'tube' => array('couleur', 'fond'),
		'dial' => array('fond', 'echelle', 'pointeur'),
		'wave' => array('couleurA', 'couleurB'),
		'barre' => array('fond', 'couleur', 'echelle'),
	);
	/** Cadres d'icône connus */
	const CADRES = array('none', 'ring', 'sq2', 'plate', 'arch', 'dial', 'rack', 'glass', 'deco', 'bar');

	/** Balises et attributs SVG autorisés (formes simples seulement) */
	const SVG_BALISES = array('svg', 'g', 'path', 'circle', 'rect', 'line', 'polyline', 'polygon', 'ellipse');
	const SVG_ATTRIBUTS = array('xmlns', 'viewBox', 'width', 'height', 'd', 'cx', 'cy', 'r', 'rx', 'ry', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'points', 'transform', 'fill', 'fill-rule', 'clip-rule', 'fill-opacity', 'opacity', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-opacity', 'stroke-miterlimit', 'id');

	/** Dossier d'import de remplacement (tests seulement) */
	public static $racineTest = null;

	/** Dossier des templates livrés */
	public static function dossierLivres() {
		return __DIR__ . '/../templates';
	}

	/** Dossier des templates importés (hors du plugin, conservé lors des mises à jour) */
	public static function dossierUtilisateur() {
		if (self::$racineTest !== null) {
			return self::$racineTest;
		}
		return __DIR__ . '/../../../../data/eversolo/templates';
	}

	/** Dossier des polices livrées avec le plugin */
	public static function dossierPolices() {
		return __DIR__ . '/../template/polices';
	}

	/** Identifiant valide d'un template : minuscules, chiffres, tiret et souligné, 3 à 32 caractères */
	public static function idValide($id) {
		return is_string($id) && preg_match('/^[a-z][a-z0-9_-]{2,31}$/', $id) === 1;
	}

	/** Entrée : rien. Sortie : liste des identifiants des templates livrés (triés). */
	public static function idsLivres() {
		$ids = array();
		foreach ((array) glob(self::dossierLivres() . '/*.json') as $f) {
			$id = basename($f, '.json');
			if (self::idValide($id)) {
				$ids[] = $id;
			}
		}
		sort($ids);
		return $ids;
	}

	/** Entrée : rien. Sortie : liste des identifiants des templates importés (triés). */
	public static function idsImportes() {
		$ids = array();
		foreach ((array) glob(self::dossierUtilisateur() . '/*', GLOB_ONLYDIR) as $d) {
			$id = basename($d);
			if (self::idValide($id) && is_file($d . '/template.json')) {
				$ids[] = $id;
			}
		}
		sort($ids);
		return $ids;
	}

	/** Réserve des tests : liste des templates désactivés quand Jeedom (config) n'est pas chargé */
	public static $desactivesTest = array();

	/** Entrée : rien. Sortie : identifiants des templates désactivés par l'utilisateur (config du plugin, liste vide par défaut). */
	public static function desactives() {
		if (!class_exists('config')) {
			return self::$desactivesTest;
		}
		// config::byKey décode lui-même un JSON enregistré : on accepte la liste déjà décodée ou son texte
		$l = config::byKey('templatesDesactives', 'eversolo', array());
		if (is_string($l)) {
			$l = json_decode($l, true);
		}
		return is_array($l) ? array_values(array_filter($l, 'is_string')) : array();
	}

	/** Entrée : identifiant. Sortie : true si le template est proposé (liste de l'équipement et flèches de la tuile). */
	public static function estActif($id) {
		return !in_array($id, self::desactives(), true);
	}

	/** Entrée : identifiant, état voulu. Sortie : rien ; enregistre la liste des templates désactivés. */
	public static function definirActif($id, $actif) {
		$l = array_diff(self::desactives(), array($id));
		if (!$actif) {
			$l[] = $id;
		}
		$l = array_values(array_intersect($l, self::ids()));
		if (class_exists('config')) {
			config::save('templatesDesactives', $l, 'eversolo');
		} else {
			self::$desactivesTest = $l;
		}
	}

	/** Entrée : rien. Sortie : tous les identifiants disponibles (livrés puis importés). */
	public static function ids() {
		return array_merge(self::idsLivres(), array_diff(self::idsImportes(), self::idsLivres()));
	}

	/** Entrée : rien. Sortie : vrai si la limite de templates personnels (MAX_PERSO) est atteinte. */
	public static function limiteAtteinte() {
		return count(array_diff(self::idsImportes(), self::idsLivres())) >= self::MAX_PERSO;
	}

	/** Entrée : identifiant. Sortie : vrai si le template est un template livré. */
	public static function estLivre($id) {
		return in_array($id, self::idsLivres(), true);
	}

	/**
	 * Entrée : identifiant. Sortie : le template (tableau) ou null s'il est absent ou invalide.
	 * Un template invalide est ignoré : la tuile retombe alors sur le style Studio.
	 */
	public static function lire($id) {
		if (!self::idValide($id)) {
			return null;
		}
		$livre = self::estLivre($id);
		$fichier = $livre ? self::dossierLivres() . '/' . $id . '.json' : self::dossierUtilisateur() . '/' . $id . '/template.json';
		if (!is_file($fichier) || filesize($fichier) > self::MAX_JSON) {
			return null;
		}
		$t = json_decode((string) file_get_contents($fichier), true);
		if (!is_array($t) || count(self::erreursConfig($t, $id, $livre)) > 0) {
			return null;
		}
		$t['livre'] = $livre;
		return $t;
	}

	/** Entrée : valeur. Sortie : vrai si c'est une couleur, un dégradé ou une ombre sans caractère dangereux. */
	public static function valeurCss($v) {
		if (!is_string($v) || $v === '' || strlen($v) > 400) {
			return false;
		}
		if (preg_match('/^[#a-zA-Z0-9(),.%\s\/-]+$/', $v) !== 1) {
			return false;
		}
		return preg_match('/url|expression|import|javascript|var\s*\(/i', $v) !== 1;
	}

	/** Entrée : valeur. Sortie : vrai si c'est une longueur CSS simple (px, em, rem, %). */
	public static function longueur($v) {
		return (is_string($v) || is_int($v) || is_float($v)) && preg_match('/^-?([0-9]{1,3}(\.[0-9]{1,3})?|\.[0-9]{1,3})(px|em|rem|%)?$/', (string) $v) === 1;
	}

	/**
	 * Entrée : le template décodé, son identifiant attendu.
	 * Sortie : liste des erreurs de configuration (vide si le template est complet et valide).
	 */
	public static function erreursConfig($t, $id, $livre = false) {
		$e = array();
		$exiger = function ($cond, $msg) use (&$e) {
			if (!$cond) {
				$e[] = $msg;
			}
		};
		$exiger(isset($t['format']) && intval($t['format']) === self::FORMAT, 'format : version ' . self::FORMAT . ' requise');
		$exiger(isset($t['id']) && $t['id'] === $id && self::idValide($id), 'id : identifiant absent, invalide ou différent du dossier');
		foreach (array('nom' => 60, 'famille' => 60, 'description' => 400, 'inspiration' => 300, 'licence' => 200) as $k => $max) {
			if ($k === 'licence' && $livre) {
				continue;
			}
			$exiger(isset($t[$k]) && is_string($t[$k]) && trim($t[$k]) !== '' && mb_strlen($t[$k]) <= $max && strpbrk($t[$k], '<>') === false, $k . ' : texte absent ou invalide');
		}
		foreach (array('titre', 'corps', 'nombres') as $r) {
			$f = isset($t['polices'][$r]['famille']) ? $t['polices'][$r]['famille'] : null;
			$exiger(is_string($f) && preg_match('/^[A-Za-z0-9 ]{2,40}$/', $f) === 1, 'polices.' . $r . '.famille : nom de police invalide');
		}
		$g = isset($t['polices']['titre']['graisse']) ? intval($t['polices']['titre']['graisse']) : 0;
		$exiger($g >= 100 && $g <= 900 && $g % 100 === 0, 'polices.titre.graisse : 100 à 900');
		$exiger(isset($t['polices']['titre']['taille']) && self::longueur($t['polices']['titre']['taille']), 'polices.titre.taille : longueur invalide');
		$exiger(isset($t['polices']['titre']['interlettrage']) && self::longueur($t['polices']['titre']['interlettrage']), 'polices.titre.interlettrage : longueur invalide');
		$exiger(isset($t['polices']['titre']['casse']) && in_array($t['polices']['titre']['casse'], array('none', 'uppercase', 'lowercase', 'capitalize'), true), 'polices.titre.casse : valeur inconnue');
		foreach (array('rayon', 'bouton', 'puce', 'transport', 'lecture', 'joue') as $k) {
			$exiger(isset($t['formes'][$k]) && self::longueur($t['formes'][$k]), 'formes.' . $k . ' : longueur invalide');
		}
		$ic = isset($t['icones']) && is_array($t['icones']) ? $t['icones'] : array();
		$exiger(isset($ic['trait']) && is_numeric($ic['trait']) && $ic['trait'] >= 0.8 && $ic['trait'] <= 3, 'icones.trait : de 0,8 à 3');
		$exiger(isset($ic['cap']) && in_array($ic['cap'], array('butt', 'round', 'square'), true), 'icones.cap : butt, round ou square');
		$exiger(isset($ic['cadre']) && in_array($ic['cadre'], self::CADRES, true), 'icones.cadre : cadre inconnu');
		$exiger(isset($ic['remplissage']) && is_numeric($ic['remplissage']) && $ic['remplissage'] >= 0 && $ic['remplissage'] <= 0.4, 'icones.remplissage : de 0 à 0,4');
		$exiger(isset($ic['halo']) && is_bool($ic['halo']) && isset($ic['traitAccent']) && is_bool($ic['traitAccent']), 'icones.halo et icones.traitAccent : vrai ou faux');
		foreach (array('sombre', 'clair') as $v) {
			if (!isset($t[$v]) || !is_array($t[$v])) {
				$e[] = $v . ' : variante absente';
				continue;
			}
			foreach (array('fond', 'relief', 'encre', 'doux', 'ligne', 'bouton', 'boutonBord', 'accent', 'surAccent', 'pochette', 'piste', 'puceActive', 'halo', 'joues') as $k) {
				$exiger(isset($t[$v][$k]) && self::valeurCss($t[$v][$k]), $v . '.' . $k . ' : valeur absente ou invalide');
			}
			foreach (array('haut', 'bas', 'bord', 'encre') as $k) {
				$exiger(isset($t[$v]['molette'][$k]) && self::valeurCss($t[$v]['molette'][$k]), $v . '.molette.' . $k . ' : valeur absente ou invalide');
			}
			$a = isset($t[$v]['afficheur']) ? $t[$v]['afficheur'] : null;
			$exiger(is_array($a) && isset($a['type']) && in_array($a['type'], self::AFFICHEURS, true), $v . '.afficheur.type : type inconnu');
			if (is_array($a) && isset($a['type']) && isset(self::AFFICHEURS_REQUIS[$a['type']])) {
				foreach (self::AFFICHEURS_REQUIS[$a['type']] as $req) {
					$exiger(isset($a[$req]), $v . '.afficheur.' . $req . ' : obligatoire pour l\'afficheur « ' . $a['type'] . ' »');
				}
			}
			if (is_array($a)) {
				foreach ($a as $k => $val) {
					if ($k !== 'type' && (!is_string($k) || preg_match('/^[a-zA-Z0-9]{1,24}$/', $k) !== 1 || !(self::valeurCss($val) || is_int($val) || is_float($val)))) {
						$e[] = $v . '.afficheur.' . $k . ' : valeur invalide';
					}
				}
			}
		}
		return $e;
	}

	/** Entrée : contenu SVG. Sortie : liste des erreurs (vide si le SVG est simple, carré 24×24 et sans élément actif). */
	public static function erreursSvg($contenu, $nom) {
		$e = array();
		if (strlen($contenu) > self::MAX_SVG) {
			return array($nom . ' : plus de ' . self::MAX_SVG . ' octets');
		}
		if (preg_match('/<!DOCTYPE|<!ENTITY|<\?(?!xml )|<script|javascript:|data:|href\s*=|on[a-z]+\s*=|<style|url\(/i', $contenu)) {
			return array($nom . ' : contenu actif ou externe interdit');
		}
		$prec = libxml_use_internal_errors(true);
		$doc = new DOMDocument();
		$ok = $doc->loadXML($contenu, LIBXML_NONET);
		libxml_clear_errors();
		libxml_use_internal_errors($prec);
		if (!$ok || !$doc->documentElement || $doc->documentElement->nodeName !== 'svg') {
			return array($nom . ' : SVG illisible (racine <svg> requise)');
		}
		$vb = preg_split('/[\s,]+/', trim((string) $doc->documentElement->getAttribute('viewBox')));
		if (count($vb) !== 4 || floatval($vb[0]) !== 0.0 || floatval($vb[1]) !== 0.0 || floatval($vb[2]) !== 24.0 || floatval($vb[3]) !== 24.0) {
			$e[] = $nom . ' : viewBox "0 0 24 24" requis';
		}
		$parcourir = function ($n) use (&$parcourir, &$e, $nom) {
			if ($n->nodeType !== XML_ELEMENT_NODE) {
				return;
			}
			if (!in_array($n->nodeName, self::SVG_BALISES, true)) {
				$e[] = $nom . ' : balise <' . $n->nodeName . '> interdite';
				return;
			}
			foreach ($n->attributes as $a) {
				if (!in_array($a->nodeName, self::SVG_ATTRIBUTS, true)) {
					$e[] = $nom . ' : attribut ' . $a->nodeName . ' interdit';
				}
			}
			foreach ($n->childNodes as $c) {
				$parcourir($c);
			}
		};
		$parcourir($doc->documentElement);
		return $e;
	}

	/** Entrée : octets d'une police. Sortie : vrai si c'est bien un fichier WOFF2 de taille raisonnable. */
	public static function policeValide($octets) {
		return strlen($octets) > 64 && strlen($octets) <= self::MAX_POLICE && substr($octets, 0, 4) === 'wOF2';
	}

	/** Entrée : octets d'un PNG. Sortie : liste d'erreurs (taille, format, dimensions). */
	public static function erreursPng($octets, $nom) {
		if (strlen($octets) > self::MAX_PNG) {
			return array($nom . ' : plus de ' . self::MAX_PNG . ' octets');
		}
		$i = @getimagesizefromstring($octets);
		if ($i === false || $i[2] !== IMAGETYPE_PNG) {
			return array($nom . ' : PNG illisible');
		}
		if ($i[0] > self::MAX_PNG_DIM || $i[1] > self::MAX_PNG_DIM || $i[0] < 64 || $i[1] < 64) {
			return array($nom . ' : dimensions de 64 à ' . self::MAX_PNG_DIM . ' px requises');
		}
		return array();
	}

	/**
	 * Entrée : chemin d'un ZIP. Sortie : tableau (ok, erreurs[], id).
	 * Contrôle tout le contenu avant d'écrire quoi que ce soit : au moindre défaut, rien n'est importé.
	 */
	public static function importerZip($chemin, $ecrire = true) {
		$err = array();
		$fin = function () use (&$err) {
			return array('ok' => false, 'erreurs' => $err, 'id' => null);
		};
		if (!class_exists('ZipArchive')) {
			$err[] = 'extension PHP zip absente';
			return $fin();
		}
		if (!is_file($chemin) || filesize($chemin) > self::MAX_ZIP) {
			$err[] = 'ZIP absent ou de plus de ' . self::MAX_ZIP . ' octets';
			return $fin();
		}
		$zip = new ZipArchive();
		if ($zip->open($chemin) !== true) {
			$err[] = 'ZIP illisible';
			return $fin();
		}
		if ($zip->numFiles > self::MAX_ENTREES) {
			$zip->close();
			$err[] = 'trop de fichiers (' . self::MAX_ENTREES . ' au plus)';
			return $fin();
		}
		$contenus = array();
		$total = 0;
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$st = $zip->statIndex($i);
			$nom = $st['name'];
			if (substr($nom, -1) === '/') {
				continue;
			}
			if (preg_match('#^(template\.json|LICENSE(\.txt|\.md)?|preview\.png|icons/[a-z_]+\.svg|fonts/[a-z0-9-]+\.woff2)$#', $nom) !== 1) {
				$err[] = $nom . ' : fichier non autorisé (attendus : template.json, LICENSE, preview.png, icons/*.svg, fonts/*.woff2)';
				continue;
			}
			$total += $st['size'];
			if ($total > 3 * self::MAX_ZIP) {
				$err[] = 'contenu décompressé trop volumineux';
				break;
			}
			$contenus[$nom] = (string) $zip->getFromIndex($i);
		}
		$zip->close();
		if (count($err) > 0) {
			return $fin();
		}
		if (!isset($contenus['template.json']) || strlen($contenus['template.json']) > self::MAX_JSON) {
			$err[] = 'template.json absent ou de plus de ' . self::MAX_JSON . ' octets';
			return $fin();
		}
		$t = json_decode($contenus['template.json'], true);
		if (!is_array($t) || !isset($t['id'])) {
			$err[] = 'template.json : JSON illisible ou sans id';
			return $fin();
		}
		$id = (string) $t['id'];
		if (!self::idValide($id)) {
			$err[] = 'id : identifiant invalide (minuscules, chiffres, - et _, 3 à 32 caractères)';
			return $fin();
		}
		if (self::estLivre($id)) {
			$err[] = 'id : « ' . $id . ' » est réservé à un template livré avec le plugin';
		}
		if (in_array($id, self::idsImportes(), true)) {
			$err[] = 'id : « ' . $id . ' » est déjà importé (supprimez-le d\'abord)';
		}
		if (self::limiteAtteinte()) {
			$err[] = 'limite : ' . self::MAX_PERSO . ' templates personnels au plus ; supprimez-en un avant d\'en importer un autre';
		}
		$err = array_merge($err, self::erreursConfig($t, $id, false));
		if (!isset($contenus['LICENSE']) && !isset($contenus['LICENSE.txt']) && !isset($contenus['LICENSE.md'])) {
			$err[] = 'LICENSE : fichier de licence obligatoire';
		}
		// Sans dossier icons/, le template utilise les icônes du plugin (trait et cadre réglés dans template.json) ; avec, les 12 sont exigées
		$avecIcones = count(preg_grep('#^icons/#', array_keys($contenus))) > 0;
		foreach ($avecIcones ? self::ICONES : array() as $ic) {
			if (!isset($contenus['icons/' . $ic . '.svg'])) {
				$err[] = 'icons/' . $ic . '.svg : icône manquante';
			} else {
				$err = array_merge($err, self::erreursSvg($contenus['icons/' . $ic . '.svg'], 'icons/' . $ic . '.svg'));
			}
		}
		foreach ($contenus as $nom => $c) {
			if (strpos($nom, 'icons/') === 0 && !in_array(basename($nom, '.svg'), self::ICONES, true)) {
				$err[] = $nom . ' : icône inconnue';
			}
			if (strpos($nom, 'fonts/') === 0 && !self::policeValide($c)) {
				$err[] = $nom . ' : police WOFF2 invalide ou de plus de ' . self::MAX_POLICE . ' octets';
			}
			if ($nom === 'preview.png') {
				$err = array_merge($err, self::erreursPng($c, $nom));
			}
		}
		// Chaque police demandée par le template doit être fournie (sauf police livrée avec le plugin)
		$fournies = array();
		foreach ($contenus as $nom => $c) {
			if (preg_match('#^fonts/([a-z0-9-]+)-([1-9]00)\.woff2$#', $nom, $m)) {
				$fournies[$m[1]][] = $m[2];
			}
		}
		foreach (self::famillesUtilisees($t) as $fam) {
			$slug = self::slug($fam);
			if (!isset($fournies[$slug]) && count(self::fichiersPoliceLivree($fam)) === 0) {
				$err[] = 'fonts/' . $slug . '-<graisse>.woff2 : police « ' . $fam . ' » non fournie';
			}
		}
		if (count($err) > 0) {
			return $fin();
		}
		// Contrôle seul : l'archive est valide, rien n'est écrit
		if (!$ecrire) {
			return array('ok' => true, 'erreurs' => array(), 'id' => $id, 'nom' => (string) ($t['nom'] ?? $id));
		}
		$dest = self::dossierUtilisateur() . '/' . $id;
		if (!@mkdir($dest . ($avecIcones ? '/icons' : ''), 0775, true) && !is_dir($dest)) {
			$err[] = 'écriture impossible dans data/eversolo/templates (droits du dossier)';
			return $fin();
		}
		@mkdir($dest . '/fonts', 0775, true);
		foreach ($contenus as $nom => $c) {
			if (@file_put_contents($dest . '/' . $nom, $c) === false) {
				$err[] = $nom . ' : écriture impossible';
				self::supprimer($id);
				return $fin();
			}
		}
		return array('ok' => true, 'erreurs' => array(), 'id' => $id);
	}

	/** Entrée : identifiant. Sortie : vrai si ce template possède ses propres icônes SVG (sinon : icônes du plugin) */
	public static function aIconesPerso($id) {
		return !self::estLivre($id) && self::idValide($id) && count((array) glob(self::dossierUtilisateur() . '/' . $id . '/icons/*.svg')) > 0;
	}

	/** Entrée : rien. Sortie : familles de polices livrées avec le plugin (celles que l'éditeur propose). */
	public static function famillesDisponibles() {
		$f = array();
		foreach ((array) glob(self::dossierPolices() . '/*-latin-400-normal.woff2') as $fichier) {
			$slug = preg_replace('/-latin-400-normal\.woff2$/', '', basename($fichier));
			$f[$slug] = ucwords(str_replace('-', ' ', $slug));
		}
		// Les graphies exactes viennent des templates livrés (« Barlow Condensed », « Michroma »…)
		foreach (self::idsLivres() as $id) {
			$t = self::lire($id);
			foreach ($t === null ? array() : self::famillesUtilisees($t) as $fam) {
				$f[self::slug($fam)] = $fam;
			}
		}
		$liste = array_values(array_filter($f, function ($nom) {
			return count(self::fichiersPoliceLivree($nom)) > 0;
		}));
		sort($liste);
		return $liste;
	}

	/** Entrée : rien. Sortie : un jeu de réglages d'afficheur (sombre et clair) pour chaque type, repris des templates livrés. */
	public static function afficheursDefauts() {
		$d = array();
		foreach (self::idsLivres() as $id) {
			$t = self::lire($id);
			if ($t !== null && !isset($d[$t['sombre']['afficheur']['type']])) {
				$d[$t['sombre']['afficheur']['type']] = array('sombre' => $t['sombre']['afficheur'], 'clair' => $t['clair']['afficheur']);
			}
		}
		// Types qu'aucun template livré n'utilise : réglages standard (couleur d'accent ambre)
		foreach (array('dig' => array('couleur' => '#7CFF6B', 'fond' => '#04120a'), 'vfd' => array('couleur' => '#7FE9FF', 'fond' => '#041418'), 'tube' => array('couleur' => '#FFB347', 'fond' => '#120a02')) as $type => $r) {
			if (!isset($d[$type])) {
				$d[$type] = array('sombre' => array_merge(array('type' => $type), $r), 'clair' => array_merge(array('type' => $type), $r));
			}
		}
		return $d;
	}

	/**
	 * Entrée : liste d'erreurs techniques (issues du contrôle). Sortie : même liste, en français courant :
	 * un constat, la cause et le geste à faire, sans nom de fichier ni vocabulaire technique.
	 */
	public static function erreursClaires($erreurs) {
		$noms = array('fond' => 'le fond de la tuile', 'encre' => 'la couleur du texte', 'accent' => 'la couleur d\'accent', 'bouton' => 'le fond des boutons', 'boutonBord' => 'le bord des boutons');
		$r = array();
		foreach ($erreurs as $e) {
			if (preg_match('/^(sombre|clair)\.([A-Za-z]+) : valeur absente ou invalide/', $e, $m)) {
				$qui = isset($noms[$m[2]]) ? $noms[$m[2]] : 'un réglage de couleur';
				$r[] = 'Variante ' . $m[1] . ' : ' . $qui . ' n\'est pas valable. Choisissez une couleur avec le sélecteur.';
			} elseif (strpos($e, 'afficheur') !== false) {
				$r[] = 'L\'afficheur est incomplet. Choisissez de nouveau son type pour reprendre les réglages standard.';
			} elseif (strpos($e, 'polices.') === 0) {
				$r[] = 'Une police n\'est pas valable. Choisissez-en une dans la liste proposée.';
			} elseif (strpos($e, 'formes.') === 0) {
				$r[] = 'La forme des coins n\'est pas valable. Choisissez carrés, arrondis ou très arrondis.';
			} elseif (strpos($e, 'icones.') === 0) {
				$r[] = 'Le réglage des icônes n\'est pas valable. Choisissez un cadre et une épaisseur dans les listes.';
			} elseif (strpos($e, 'limite :') === 0) {
				$r[] = 'Vous avez déjà ' . self::MAX_PERSO . ' templates personnels, le maximum. Supprimez-en un à l\'étape 1 avant d\'en créer un autre.';
			} elseif (strpos($e, 'id :') === 0) {
				$r[] = 'L\'identifiant n\'est pas valable : lettres minuscules, chiffres, - et _ (3 à 32 caractères, première lettre obligatoire), et pas déjà pris.';
			} elseif (strpos($e, 'nom :') === 0 || strpos($e, 'licence :') === 0) {
				$r[] = 'Le nom et la licence sont obligatoires (sans < ni >, 60 et 200 caractères au plus).';
			} elseif (strpos($e, 'famille :') === 0 || strpos($e, 'description :') === 0 || strpos($e, 'inspiration :') === 0) {
				$r[] = 'Un texte de présentation du template est vide ou trop long. Reprenez-le dans l\'étape précédente.';
			} else {
				$r[] = 'Un réglage n\'est pas valable (' . $e . '). Reprenez l\'étape « Personnaliser ».';
			}
		}
		return array_values(array_unique($r));
	}

	/**
	 * Entrée : template (tableau), mode « creer » ou « modifier », $ecrire false = contrôle seul. Sortie : array(ok, erreurs claires, id).
	 * Contrôle comme à l'import, puis écrit data/eversolo/templates/<id>/template.json (un template livré n'est jamais touché).
	 */
	public static function enregistrer($t, $mode, $ecrire = true) {
		$id = is_array($t) && isset($t['id']) ? (string) $t['id'] : '';
		$err = array();
		if (!self::idValide($id)) {
			return array('ok' => false, 'erreurs' => self::erreursClaires(array('id : invalide')), 'id' => null);
		}
		if (self::estLivre($id)) {
			$err[] = 'id : réservé à un template livré';
		}
		$existe = in_array($id, self::idsImportes(), true);
		if ($mode === 'creer' && $existe) {
			$err[] = 'id : déjà pris';
		}
		if ($mode === 'creer' && self::limiteAtteinte()) {
			$err[] = 'limite : templates personnels';
		}
		if ($mode === 'modifier' && !$existe) {
			$err[] = 'id : template à modifier introuvable';
		}
		unset($t['livre']);
		$t['format'] = self::FORMAT;
		$err = array_merge($err, self::erreursConfig($t, $id, false));
		// Polices : seulement celles livrées avec le plugin ou déjà fournies par ce template
		foreach (self::famillesUtilisees($t) as $fam) {
			if (count(self::fichiersPoliceLivree($fam)) === 0 && count((array) glob(self::dossierUtilisateur() . '/' . $id . '/fonts/' . self::slug($fam) . '-*.woff2')) === 0) {
				$err[] = 'polices.titre.famille : police non fournie';
			}
		}
		$json = json_encode($t, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		if (count($err) === 0 && strlen((string) $json) > self::MAX_JSON) {
			$err[] = 'nom : template trop volumineux';
		}
		if (count($err) > 0) {
			return array('ok' => false, 'erreurs' => self::erreursClaires($err), 'id' => null);
		}
		if (!$ecrire) {
			return array('ok' => true, 'erreurs' => array(), 'id' => $id);
		}
		$dest = self::dossierUtilisateur() . '/' . $id;
		if (!@mkdir($dest, 0775, true) && !is_dir($dest)) {
			return array('ok' => false, 'erreurs' => array('Le plugin ne peut pas écrire dans le dossier data/eversolo/templates de Jeedom. Vérifiez les droits de ce dossier.'), 'id' => null);
		}
		if (@file_put_contents($dest . '/template.json', $json) === false) {
			return array('ok' => false, 'erreurs' => array('L\'écriture du template a échoué. Vérifiez les droits du dossier data/eversolo/templates.'), 'id' => null);
		}
		@file_put_contents($dest . '/LICENSE.txt', (string) $t['licence'] . "\n");
		return array('ok' => true, 'erreurs' => array(), 'id' => $id);
	}

	/**
	 * Entrée : identifiant d'un template importé ou créé. Sortie : chemin d'un ZIP temporaire réimportable
	 * (template.json, LICENSE.txt, et ses icônes et polices propres s'il en a), ou null.
	 */
	public static function exporterZip($id) {
		if (!self::idValide($id) || self::estLivre($id) || !class_exists('ZipArchive')) {
			return null;
		}
		$d = self::dossierUtilisateur() . '/' . $id;
		if (!is_file($d . '/template.json')) {
			return null;
		}
		$chemin = tempnam(sys_get_temp_dir(), 'evs');
		$zip = new ZipArchive();
		if ($zip->open($chemin, ZipArchive::OVERWRITE) !== true) {
			return null;
		}
		foreach ((array) glob($d . '/{template.json,LICENSE*,preview.png,icons/*.svg,fonts/*.woff2}', GLOB_BRACE) as $f) {
			$zip->addFile($f, substr($f, strlen($d) + 1));
		}
		if (!is_file($d . '/LICENSE') && !is_file($d . '/LICENSE.txt') && !is_file($d . '/LICENSE.md')) {
			$zip->addFromString('LICENSE.txt', "Création personnelle\n");
		}
		$zip->close();
		return $chemin;
	}

	/** Entrée : identifiant. Sortie : vrai si le template importé a été supprimé (jamais un template livré). */
	public static function supprimer($id) {
		if (!self::idValide($id) || self::estLivre($id)) {
			return false;
		}
		$d = self::dossierUtilisateur() . '/' . $id;
		if (!is_dir($d)) {
			return false;
		}
		foreach ((array) glob($d . '/{*,*/*}', GLOB_BRACE) as $f) {
			if (is_file($f)) {
				@unlink($f);
			}
		}
		@rmdir($d . '/icons');
		@rmdir($d . '/fonts');
		return @rmdir($d);
	}

	/** Entrée : nom de famille. Sortie : identifiant de fichier (« Barlow Condensed » → « barlow-condensed »). */
	public static function slug($famille) {
		return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($famille)), '-');
	}

	/** Entrée : template. Sortie : familles de police distinctes qu'il utilise. */
	public static function famillesUtilisees($t) {
		$f = array();
		foreach (array('titre', 'corps', 'nombres') as $r) {
			if (isset($t['polices'][$r]['famille'])) {
				$f[$t['polices'][$r]['famille']] = true;
			}
		}
		return array_keys($f);
	}

	/** Entrée : famille. Sortie : graisse => fichier des polices livrées avec le plugin. */
	public static function fichiersPoliceLivree($famille) {
		$r = array();
		foreach ((array) glob(self::dossierPolices() . '/' . self::slug($famille) . '-latin-*-normal.woff2') as $f) {
			if (preg_match('/-latin-([1-9]00)-normal\.woff2$/', $f, $m)) {
				$r[$m[1]] = basename($f);
			}
		}
		return $r;
	}

	/** Entrée : chemin d'un fichier. Sortie : sa version (date et taille, en hexadécimal), à ajouter à son adresse pour le cache du navigateur. */
	public static function versionFichier($chemin) {
		return dechex(intval(@filemtime($chemin))) . '-' . dechex(intval(@filesize($chemin)));
	}

	/** Entrée : identifiant d'un template personnel. Sortie : version de ses icônes SVG, qui change dès qu'une icône est remplacée ; '' sans icône. */
	public static function versionIcones($id) {
		$v = '';
		foreach (self::aIconesPerso($id) ? (array) glob(self::dossierUtilisateur() . '/' . $id . '/icons/*.svg') : array() as $f) {
			$v .= basename($f) . self::versionFichier($f);
		}
		return $v === '' ? '' : substr(sha1($v), 0, 12);
	}

	/** Entrée : template. Sortie : règles @font-face des polices de ce template. */
	public static function cssPolices($t) {
		$css = '';
		foreach (self::famillesUtilisees($t) as $fam) {
			$slug = self::slug($fam);
			$liste = array();
			foreach (self::fichiersPoliceLivree($fam) as $g => $nom) {
				$liste[$g] = 'plugins/eversolo/core/template/polices/' . $nom . '?v=' . self::versionFichier(self::dossierPolices() . '/' . $nom);
			}
			if (count($liste) === 0 && empty($t['livre'])) {
				foreach ((array) glob(self::dossierUtilisateur() . '/' . $t['id'] . '/fonts/' . $slug . '-*.woff2') as $f) {
					if (preg_match('/-([1-9]00)\.woff2$/', $f, $m)) {
						$liste[$m[1]] = 'data/eversolo/templates/' . $t['id'] . '/fonts/' . basename($f) . '?v=' . self::versionFichier($f);
					}
				}
			}
			foreach ($liste as $g => $url) {
				$css .= "@font-face{font-family:'" . $fam . "';font-weight:" . $g . ';font-style:normal;font-display:swap;src:url(' . $url . ") format('woff2')}\n";
			}
		}
		return $css;
	}

	/** Contraste entre deux couleurs « #rgb » ou « #rrggbb » (1 à 21, règle WCAG) ; @return float|null null si l'une n'est pas de cette forme */
	private static function contraste($a, $b) {
		$l = array();
		foreach (array($a, $b) as $c) {
			if (!is_string($c) || preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', trim($c), $m) !== 1) {
				return null;
			}
			$x = strlen($m[1]) === 3 ? preg_replace('/(.)/', '$1$1', $m[1]) : $m[1];
			$v = array_map(function ($h) { $n = hexdec($h) / 255; return $n <= 0.03928 ? $n / 12.92 : pow(($n + 0.055) / 1.055, 2.4); }, str_split($x, 2));
			$l[] = 0.2126 * $v[0] + 0.7152 * $v[1] + 0.0722 * $v[2];
		}
		return (max($l) + 0.05) / (min($l) + 0.05);
	}

	/** Couleur de texte gardée si elle se lit sur ce fond (contraste de 4,5), sinon foncé ou blanc, le plus lisible ; @param string $texte, $fond couleurs CSS ; @return string */
	private static function texteLisible($texte, $fond) {
		$c = self::contraste($texte, $fond);
		return $c === null || $c >= 4.5 ? $texte : (self::contraste('#111111', $fond) >= self::contraste('#ffffff', $fond) ? '#111111' : '#ffffff');
	}

	/** Entrée : variante (tableau), préfixe. Sortie : déclarations de variables CSS d'une variante. */
	private static function variablesVariante($v) {
		$m = $v['molette'];
		$d = array(
			'--evs-carte' => $v['fond'], '--evs-fond' => self::fondEnCouches($v['fond']), '--evs-barre' => $v['bouton'], '--evs-ligne' => $v['ligne'], '--evs-encre' => $v['encre'], '--evs-doux' => $v['doux'],
			'--evs-accent' => $v['accent'], '--evs-accent-doux' => $v['pochette'], '--evs-sur-accent' => self::texteLisible($v['surAccent'], $v['accent']),
			'--evs-bouton-haut' => $m['haut'], '--evs-bouton-bas' => $m['bas'], '--evs-bouton-bord' => $m['bord'], '--evs-molette-encre' => $m['encre'],
			'--evs-relief' => $v['relief'], '--evs-bouton-ligne' => $v['boutonBord'], '--evs-piste' => $v['piste'], '--evs-puce-active' => $v['puceActive'],
			'--evs-halo' => $v['halo'], '--evs-joues' => $v['joues'],
		);
		// Pas de joues : un dégradé transparent valide pour la couche d'arrière-plan
		if (trim($d['--evs-joues']) === 'transparent') {
			$d['--evs-joues'] = 'linear-gradient(transparent,transparent)';
		}
		// Afficheur : une variable par paramètre (--evs-aff-fond, --evs-aff-couleur…)
		foreach ($v['afficheur'] as $k => $val) {
			if ($k !== 'type') {
				$d['--evs-aff-' . strtolower($k)] = (string) $val;
			}
		}
		$s = '';
		foreach ($d as $k => $val) {
			$s .= $k . ':' . $val . ';';
		}
		return $s;
	}

	/**
	 * Entrée : valeur CSS du fond (couleur, dégradés, ou dégradés terminés par une couleur). Sortie : liste de couches valide
	 * dans « background: <fond> padding-box, <joues> border-box » (une couleur n'est permise qu'en dernière couche : on l'enveloppe dans un dégradé).
	 */
	public static function fondEnCouches($fond) {
		$couches = array();
		$prof = 0;
		$cur = '';
		foreach (str_split((string) $fond) as $c) {
			if ($c === '(') {
				$prof++;
			} elseif ($c === ')') {
				$prof--;
			}
			if ($c === ',' && $prof === 0) {
				$couches[] = trim($cur);
				$cur = '';
			} else {
				$cur .= $c;
			}
		}
		$couches[] = trim($cur);
		foreach ($couches as $i => $c) {
			if ($c !== '' && !preg_match('/gradient\(|url\(/i', $c)) {
				$couches[$i] = 'linear-gradient(' . $c . ',' . $c . ')';
			}
		}
		return implode(',', $couches);
	}

	/**
	 * Entrée : template valide. Sortie : CSS complet du template (polices, formes, variantes).
	 * Variante claire par défaut, sombre avec .evs-v-sombre, ou automatique selon le thème Jeedom (.evs-v-auto).
	 */
	public static function css($t) {
		$c = '.evs-t-' . $t['id'];
		$p = $t['polices'];
		$f = $t['formes'];
		$css = self::cssPolices($t);
		$css .= $c . '{' . self::variablesVariante($t['clair'])
			. "--evs-police-titre:'" . $p['titre']['famille'] . "',sans-serif;--evs-police:'" . $p['corps']['famille'] . "',sans-serif;--evs-police-nombres:'" . $p['nombres']['famille'] . "',sans-serif;"
			. '--evs-titre-graisse:' . intval($p['titre']['graisse']) . ';--evs-titre-taille:' . $p['titre']['taille'] . ';--evs-titre-lettrage:' . $p['titre']['interlettrage'] . ';--evs-titre-casse:' . $p['titre']['casse'] . ';'
			. '--evs-rayon:' . $f['rayon'] . ';--evs-r-bouton:' . $f['bouton'] . ';--evs-r-puce:' . $f['puce'] . ';--evs-r-transport:' . $f['transport'] . ';--evs-r-lecture:' . $f['lecture'] . ';--evs-joue:' . $f['joue'] . "}\n";
		$sombre = self::variablesVariante($t['sombre']);
		$css .= $c . '.evs-v-sombre{' . $sombre . "}\n";
		$css .= '[data-theme*="Dark"] ' . $c . '.evs-v-auto,[data-theme*="dark"] ' . $c . '.evs-v-auto{' . $sombre . "}\n";
		return $css;
	}
}
