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

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';
include_file('core', 'authentification', 'php');
if (!isConnect()) {
	include_file('desktop', '404', 'php');
	die();
}
?>
<form class="form-horizontal">
	<!-- Trois sections : informations, paramètres, diagnostic -->
	<fieldset>
		<legend><i class="fas fa-info-circle"></i> {{Informations}}</legend>
		<div class="form-group">
			<label class="col-md-4 control-label">{{Version du plugin}}</label>
			<div class="col-md-8">
				<span class="label label-info" style="font-size:1em;"><?php echo htmlspecialchars(eversolo::versionPlugin(), ENT_QUOTES, 'UTF-8'); ?></span>
				<?php $build = eversolo::infoBuild(); if ($build !== null) { ?>
				<!-- Build : nombre de commits git, commit court et date de construction du ZIP (heure de Paris) -->
				<span class="text-muted" style="margin-left:8px;">{{Build}} <?php echo intval($build['build']); ?><?php echo $build['commit'] !== '' ? ' (' . $build['commit'] . ')' : ''; ?> · <?php echo htmlspecialchars($build['date'], ENT_QUOTES, 'UTF-8'); ?></span>
				<?php } ?>
			</div>
		</div>
		<!-- Description de la version = une phrase, le détail (et les versions précédentes) est dans l'info-bulle à droite -->
		<?php
		$description = eversolo::descriptionVersion();
		$detail = implode('<br>', array_map(function ($puce) { return '• ' . htmlspecialchars($puce, ENT_QUOTES, 'UTF-8'); }, $description['puces']));
		// Puis une ligne par version précédente
		$detail .= '<br><br><b>{{Versions précédentes}}</b>';
		foreach ($description['versions'] as $numero => $resume) {
			$detail .= '<br>' . htmlspecialchars($numero . ' : ' . $resume, ENT_QUOTES, 'UTF-8');
		}
		?>
		<div class="form-group">
			<label class="col-md-4 control-label">{{Description de la version}}</label>
			<div class="col-md-8" style="padding-top:7px;line-height:1.6">
				<b><?php echo htmlspecialchars($description['titre'], ENT_QUOTES, 'UTF-8'); ?></b>
				<sup><i class="fas fa-question-circle tooltips" title="<?php echo htmlspecialchars($detail, ENT_QUOTES, 'UTF-8'); ?>"></i></sup>
			</div>
		</div>
		<!-- Modèles pris en charge, une ligne par groupe (même liste que la documentation) -->
		<div class="form-group">
			<label class="col-md-4 control-label">{{Modèles pris en charge}}
				<sup><i class="fas fa-question-circle tooltips" title="{{Les fonctions proposées sont détectées sur chaque lecteur à sa création : un modèle n'affiche que ce qu'il sait faire. Les DAC, amplificateurs et horloges Eversolo (DAC-R8, AMP-F8, AMP-F6, C10…) ne sont pas des lecteurs réseau. Vos retours sur un modèle non testé (log eversolo en debug) permettront de le passer en « testé ».}}"></i></sup>
			</label>
			<div class="col-md-8" style="padding-top:7px;line-height:1.7">
				<div><span class="label label-success">{{Testé}}</span> DMP-A10 (v1.6.15 {{et}} v1.6.40)</div>
				<div><span class="label label-info">{{Non testés}}</span> DMP-A6 (Gen 1, Gen 2, ME), DMP-A8, Play, T8, {{autres lecteurs réseau Eversolo}}</div>
				<div><span class="label label-default">{{Pas encore pris en charge}}</span> T10, DMP-A8 Gen 2, DMP-A8 ME Gen 2, SA200</div>
			</div>
		</div>
	</fieldset>
	<fieldset>
		<legend><i class="fas fa-wrench"></i> {{Paramètres}}</legend>
		<!-- Clé Tavily, pour chercher dans SoundCloud et lancer un album Qobuz, TIDAL ou HIGHRESAUDIO : essayée puis enregistrée chiffrée par Jeedom ; la page ne reçoit jamais la clé, seulement s'il y en a une -->
		<?php $cleRecherche = eversoloRecherche::cle() !== ''; ?>
		<div class="form-group">
			<label class="col-md-4 control-label" for="in_eversoloCle">{{Clé de recherche Tavily}}
				<sup><i class="fas fa-question-circle tooltips" title="{{Qobuz, TIDAL, HIGHRESAUDIO et SoundCloud n'ont pas de recherche ouverte aux plugins. Le moteur de recherche Tavily retrouve leurs albums, titres et playlists : il reçoit les mots cherchés, rien d'autre. Facultatif : sans clé, une partie seulement des albums Qobuz se lance, aucun de TIDAL ni de HIGHRESAUDIO, SoundCloud se limite aux liens collés, et les playlists de Qobuz et d'Apple Music ne se cherchent pas. Deezer n'en a pas besoin, ni les albums et titres d'Apple Music.}}"></i></sup>
			</label>
			<div class="col-md-8">
				<input type="password" class="form-control" id="in_eversoloCle" autocomplete="new-password" spellcheck="false" maxlength="200" style="display:inline-block;width:100%;max-width:320px" placeholder="<?php echo $cleRecherche ? '••••••••••••••••' : 'tvly-…'; ?>">
				<a class="btn btn-default btn-sm" id="bt_eversoloCle"><i class="fas fa-check"></i> {{Tester la clé}}</a>
				<a class="btn btn-default btn-sm" id="bt_eversoloCleRetirer"<?php echo $cleRecherche ? '' : ' style="display:none"'; ?>><i class="fas fa-times"></i> {{Retirer la clé}}</a>
				<div id="div_eversoloCle" role="status" style="padding-top:5px"></div>
				<!-- Les deux liens s'ouvrent dans un nouvel onglet ; les conditions sont dans l'info-bulle -->
				<div style="line-height:1.9"><a href="https://app.tavily.com" target="_blank" rel="noopener noreferrer"><i class="fas fa-key"></i> {{Créer une clé gratuite}}</a>
					<sup><i class="fas fa-question-circle tooltips" title="{{1 000 recherches par mois, sans carte bancaire. La clé testée est enregistrée chiffrée dans Jeedom et n'est plus jamais affichée.}}"></i></sup>
					<a href="https://www.tavily.com" target="_blank" rel="noopener noreferrer" style="margin-left:14px;white-space:nowrap"><i class="fas fa-external-link-alt"></i> {{Site de Tavily}}</a></div>
				<!-- Encart orange, sur une ligne, avec le détail en info-bulle ; le texte garde la couleur du thème de Jeedom, clair ou sombre -->
				<div style="display:inline-flex;gap:8px;align-items:center;box-sizing:border-box;max-width:100%;margin-top:6px;padding:4px 12px;border:1px solid #f08c00;border-radius:8px;background:rgba(240,140,0,.08);line-height:1.5">
					<i class="fas fa-exclamation-triangle" aria-hidden="true" style="color:#f08c00"></i>
					<b>{{Pensez à conserver votre clé.}}</b>
					<sup><i class="fas fa-question-circle tooltips" title="{{Par sécurité, elle ne figure pas dans les sauvegardes du plugin, et Jeedom l'efface si vous supprimez le plugin. Vous la retrouverez à tout moment dans votre compte Tavily.}}"></i></sup>
				</div>
			</div>
		</div>
	</fieldset>
	<fieldset>
		<legend><i class="fas fa-medkit"></i> {{Diagnostic et maintenance}}</legend>
		<!-- Diagnostic JSON à joindre à un signalement (aucune IP, MAC ni jeton) -->
		<div class="form-group">
			<label class="col-md-4 control-label">{{Fichier de diagnostic}}
				<sup><i class="fas fa-question-circle tooltips" title="{{Fichier JSON à joindre à un signalement : version du plugin et de Jeedom, état du démon, modèle, firmware et fonctions détectées de chaque lecteur, options utiles et dernières erreurs du journal. Les adresses IP, MAC, adresses web et jetons sont masqués.}}"></i></sup>
			</label>
			<div class="col-md-4">
				<a class="btn btn-default btn-sm" id="bt_eversoloDiagnostic" href="plugins/eversolo/core/ajax/eversolo.ajax.php?action=diagnostic" target="_blank" rel="noopener"><i class="fas fa-file-download"></i> {{Exporter le diagnostic (JSON)}}</a>
			</div>
		</div>
		<!-- Fichiers obsolètes ou orphelins, effacés seulement après confirmation -->
		<div class="form-group">
			<label class="col-md-4 control-label">{{Fichiers du plugin}}
				<sup><i class="fas fa-question-circle tooltips" title="{{Cherche les fichiers devenus inutiles : sauvegardes automatiques anciennes, favoris et sauvegardes d'équipements supprimés. Vous choisissez ce qui est effacé.}}"></i></sup>
			</label>
			<div class="col-md-4">
				<a class="btn btn-default btn-sm" id="bt_eversoloNettoyage" role="button" tabindex="0"><i class="fas fa-broom"></i> {{Nettoyer les fichiers}}</a>
			</div>
		</div>
	</fieldset>
</form>
<style><?php echo file_get_contents(__DIR__ . '/../core/template/eversolo.boutons.css'); // style des questions du plugin (evs-dlg) ?></style>
<?php
// Fenêtre de nettoyage : cadre, questions et touche Échap de la page de l'équipement
foreach (array('echap', 'question', 'editeur', 'sauvegarde') as $script) {
	include_file('desktop', 'eversolo.' . $script, 'js', 'eversolo');
}
?>
<script>
(function () {
	var champ = document.getElementById('in_eversoloCle'), tester = document.getElementById('bt_eversoloCle'), retirer = document.getElementById('bt_eversoloCleRetirer'), info = document.getElementById('div_eversoloCle')
	if (!champ || !tester) return
	var occupe = false
	/** Envoie une demande au plugin (POST) ; fin(erreur ou null, résultat) */
	var envoyer = function (donnees, fin) {
		if (occupe) return
		var corps = new URLSearchParams(); corps.append('action', 'cleRecherche')
		for (var k in donnees) corps.append(k, donnees[k])
		occupe = true; info.textContent = '{{Test en cours…}}'
		var rendre = function (erreur, resultat) { occupe = false; fin(erreur, resultat) }
		fetch('plugins/eversolo/core/ajax/eversolo.ajax.php', { method: 'POST', credentials: 'same-origin', body: corps })
			.then(function (r) { return r.json() })
			.then(function (r) { if (r && r.state == 'ok') rendre(null, r.result); else rendre(r && r.result ? String(r.result) : '{{Test impossible}}') })
			.catch(function () { rendre('{{Test impossible}}') })
	}
	var essayer = function () {
		var nouvelle = champ.value.trim() !== ''
		if (!nouvelle && retirer.style.display === 'none') { info.textContent = '{{Collez d\'abord votre clé.}}'; return }
		envoyer({ cle: champ.value.trim() }, function (erreur, r) {
			if (erreur !== null) { info.textContent = erreur + (nouvelle ? '. {{Clé non enregistrée.}}' : ''); return }
			champ.value = ''; champ.placeholder = '••••••••••••••••'; retirer.style.display = ''
			info.textContent = (nouvelle ? '{{Clé valable et enregistrée}}' : '{{Clé valable}}') + (r.limite > 0 ? ' : ' + r.utilisees + ' {{recherches utilisées sur}} ' + r.limite + ' {{ce mois-ci}}' : '') + '.'
		})
	}
	tester.addEventListener('click', essayer)
	champ.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); essayer() } })
	retirer.addEventListener('click', function () {
		envoyer({ retirer: '1' }, function (erreur) {
			if (erreur !== null) { info.textContent = erreur; return }
			champ.value = ''; champ.placeholder = 'tvly-…'; retirer.style.display = 'none'; info.textContent = '{{Clé retirée.}}'
		})
	})
	// Bouton « Sauvegarder » de Jeedom : une clé collée mais pas encore testée l'est à ce moment
	window.eversolo_postSaveConfiguration = function () { if (document.body.contains(champ) && champ.value.trim() !== '') essayer() }
})()
</script>
