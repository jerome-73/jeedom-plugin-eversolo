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
*
* You should have received a copy of the GNU General Public License
* along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
*/

/**
 * Style et scripts communs aux tuiles et aux fenêtres : une seule copie, gardée par le navigateur, au lieu d'une copie dans chaque tuile et chaque fenêtre.
 * Chaque tuile ne porte plus que ses données, le style de son template et un petit chargeur.
 */
class eversoloCommun {
	/** Style de la tuile : avant, puis après celui du template */
	const STYLES_TUILE = array('tuile', 'tuile-tailles');
	/** Styles des fenêtres (core/template/eversolo.<nom>.css) */
	const STYLES_FENETRES = array('listes', 'reglages', 'playlists', 'recopie', 'lecteur', 'style', 'reveil', 'radios', 'albums', 'boutons');
	/** Scripts posés avec l'ouverture des fenêtres : Échap, taille, mobile, croix, appui maintenu, réveil, info-bulles au doigt */
	const SCRIPTS_LISTES = array('echap', 'taille', 'mobile', 'croix', 'maintien', 'reveil', 'bulle');
	/** Parties que le navigateur peut demander ; « tuile » contient « listes » */
	const PARTIES = array('tuile', 'listes', 'fenetres');

	/** Contenu d'un fichier du plugin, commentaires retirés ; @param string $chemin depuis la racine du plugin ; @return string '' si illisible */
	public static function fichier($chemin) {
		$contenu = @file_get_contents(__DIR__ . '/../../' . $chemin);
		return $contenu === false ? '' : self::sansCommentaires($contenu, substr($chemin, -4) === '.css');
	}

	/**
	 * Retire les commentaires d'un style ou d'un script, et les lignes vides.
	 * Script : seulement ceux qui occupent des lignes entières, pour ne jamais toucher à une adresse ou à un texte.
	 */
	public static function sansCommentaires($texte, $css) {
		$texte = $css ? preg_replace('#/\*.*?\*/#s', '', $texte) : preg_replace(array('#^[ \t]*/\*(?:(?!\*/).)*+\*/[ \t]*$#ms', '#^[ \t]*//.*$#m'), '', $texte);
		return trim(preg_replace('/\n\s*\n+/', "\n", $texte)) . "\n";
	}

	/** Script d'un fichier de desktop/js, sans ses commentaires ; @param string $nom sans « eversolo. » ni « .js » */
	public static function script($nom) {
		return self::fichier('desktop/js/eversolo.' . $nom . '.js');
	}

	/** Balise de style d'une fenêtre ou de la tuile, vide : le chargeur la remplit avec le fichier gardé par le navigateur */
	public static function baliseStyle($nom) {
		return '<style data-evs-style="' . $nom . '"></style>';
	}

	/**
	 * Version des fichiers communs : change à chaque mise à jour du plugin et selon la langue, pour que le navigateur ne garde jamais une ancienne copie.
	 * @return string douze caractères
	 */
	public static function version($langue = '') {
		$dates = $langue;
		$racine = __DIR__ . '/../../';
		foreach (array('core/template/eversolo.*.css', 'desktop/js/eversolo.*.js', 'core/class/eversolo*.php', 'plugin_info/*.json') as $motif) {
			foreach ((array) glob($racine . $motif) as $f) {
				$dates .= '|' . basename($f) . filemtime($f) . '-' . filesize($f);
			}
		}
		return substr(sha1($dates), 0, 12);
	}

	/**
	 * Fichier demandé par le navigateur : un script qui range les styles et les fonctions dans window.eversoloCommun.
	 * @param string $partie voir PARTIES ; string $ouvrir script d'ouverture des fenêtres ; callable $traduire (texte, chemin) => texte traduit
	 */
	public static function contenu($partie, $ouvrir, $traduire) {
		$styles = array();
		foreach ($partie === 'tuile' ? self::STYLES_TUILE : ($partie === 'fenetres' ? self::STYLES_FENETRES : array()) as $nom) {
			$styles[$nom] = self::fichier('core/template/eversolo.' . $nom . '.css');
		}
		$js = "/* eversolo " . $partie . " */\n";
		foreach ($styles as $nom => $css) {
			$js .= 'window.eversoloCommun.styles[' . json_encode($nom) . '] = ' . json_encode($css, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
		}
		$js .= self::script('commun');
		if ($partie !== 'fenetres') {
			$js .= self::sansCommentaires($ouvrir, false);
			foreach (self::SCRIPTS_LISTES as $nom) {
				$js .= ';' . self::script($nom);
			}
			$js .= "window.eversoloCommun.parties.listes = true\n";
		}
		if ($partie === 'tuile') {
			$chemin = 'desktop/js/eversolo.tuile.js';
			$js .= call_user_func($traduire, self::fichier($chemin), 'plugins/eversolo/' . $chemin);
		}
		// Styles des fenêtres demandés d'avance, sans bloquer la page
		return $js . 'window.eversoloCommun.parties.' . $partie . " = true\n" . ($partie !== 'fenetres' ? "window.eversoloCommun.prevoir('fenetres')\n" : '');
	}

	/**
	 * Petit script posé dans la tuile ou la fenêtre : charge une partie commune si la page ne l'a pas encore, puis remplit les balises de style.
	 * Lecture synchrone, comme jQuery le fait pour un script : la tuile se dessine en une fois, sans apparaître d'abord sans style.
	 * Ni « # » ni commentaire : le texte passe par les templates de Jeedom.
	 */
	public static function chargeur($partie, $version) {
		return ";(function (w, d, partie, version) {\n"
			. "  var C = w.eversoloCommun\n"
			. "  if (!C || C.version !== version) C = w.eversoloCommun = { version: version, styles: {}, parties: {} }\n"
			. "  if (!C.parties[partie]) {\n"
			. "    try {\n"
			. "      var x = new XMLHttpRequest()\n"
			. "      x.open('GET', 'plugins/eversolo/core/ajax/eversolo.ajax.php?action=commun&partie=' + partie + '&v=' + version, false)\n"
			. "      x.send()\n"
			. "      if (x.status !== 200 || x.responseText.indexOf('/* eversolo') !== 0) throw new Error('réponse ' + x.status)\n"
			. "      var s = d.createElement('script')\n"
			. "      s.text = x.responseText\n"
			. "      d.head.appendChild(s).remove()\n"
			. "    } catch (e) { if (w.console) console.warn('[eversolo] affichage non chargé (' + partie + ')', e) }\n"
			. "  }\n"
			. "  Array.prototype.forEach.call(d.querySelectorAll('style[data-evs-style]'), function (b) {\n"
			. "    var css = C.styles[b.getAttribute('data-evs-style')]\n"
			. "    if (css && !b.firstChild) { if (C.poser) C.poser(b, css); else b.textContent = css }\n"
			. "  })\n"
			. "})(window, document, " . json_encode($partie) . ", " . json_encode($version) . ");\n";
	}
}
