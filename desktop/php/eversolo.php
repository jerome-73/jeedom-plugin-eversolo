<?php
if (!isConnect('admin')) {
	throw new Exception('{{401 - Accès non autorisé}}');
}
require_once __DIR__ . '/../../core/class/eversoloApi.class.php';
// Déclaration des variables obligatoires
$plugin = plugin::byId('eversolo');
sendVarToJS('eqType', $plugin->getId());
$eqLogics = eqLogic::byType($plugin->getId());
?>

<style>
	/* Page de l'équipement : sur ordinateur (>= 1200 px), deux rangées de deux colonnes (titres « Paramètres avancés » et « expérimentaux » alignés) ;
	   en dessous, une seule colonne dans l'ordre : généraux, avancés, informations, expérimentaux */
	.evsRangees { display: flex; flex-wrap: wrap; }
	.evsRangees > .evsCol { width: 100%; float: none; }
	.evsColGeneral { order: 1; } .evsColAvances { order: 2; } .evsColInfo { order: 3; } .evsColExper { order: 4; }
	@media (min-width: 1200px) {
		.evsRangees > .evsCol { width: 50%; }
		.evsColGeneral { order: 1; } .evsColInfo { order: 2; } .evsColAvances { order: 3; } .evsColExper { order: 4; }
	}
</style>
<div class="row row-overflow">
	<!-- Page d'accueil du plugin -->
	<div class="col-xs-12 eqLogicThumbnailDisplay">
		<legend><i class="fas fa-cog"></i> {{Gestion}}</legend>
		<!-- Boutons de gestion du plugin -->
		<div class="eqLogicThumbnailContainer">
			<div class="cursor eqLogicAction logoPrimary" data-action="add">
				<i class="fas fa-plus-circle"></i>
				<br>
				<span>{{Ajouter}}</span>
			</div>
			<div class="cursor logoSecondary" id="bt_eversoloScan" title="{{Chercher les lecteurs Eversolo du réseau local}}">
				<i class="fas fa-search"></i>
				<br>
				<span>{{SCAN}}</span>
			</div>
			<div class="cursor eqLogicAction logoSecondary" data-action="gotoPluginConf">
				<i class="fas fa-wrench"></i>
				<br>
				<span>{{Configuration}}</span>
			</div>
		</div>
		<legend><i class="fas fa-table"></i> {{Mes lecteurs Eversolo}}</legend>
		<?php
		if (count($eqLogics) == 0) {
			echo '<br><div class="text-center" style="font-size:1.2em;font-weight:bold;">{{Aucun lecteur Eversolo trouvé, cliquer sur "Ajouter" pour commencer}}</div>';
		} else {
			// Champ de recherche
			echo '<div class="input-group" style="margin:5px;">';
			echo '<input class="form-control roundedLeft" placeholder="{{Rechercher}}" id="in_searchEqlogic">';
			echo '<div class="input-group-btn">';
			echo '<a id="bt_resetSearch" class="btn" style="width:30px"><i class="fas fa-times"></i></a>';
			echo '<a class="btn roundedRight hidden" id="bt_pluginDisplayAsTable" data-coreSupport="1" data-state="0"><i class="fas fa-grip-lines"></i></a>';
			echo '</div>';
			echo '</div>';
			// Liste des équipements du plugin
			echo '<div class="eqLogicThumbnailContainer">';
			foreach ($eqLogics as $eqLogic) {
				$opacity = ($eqLogic->getIsEnable()) ? '' : 'disableCard';
				echo '<div class="eqLogicDisplayCard cursor ' . $opacity . '" data-eqLogic_id="' . $eqLogic->getId() . '">';
				echo '<img src="' . $eqLogic->getImage() . '"/>';
				echo '<br>';
				echo '<span class="name">' . $eqLogic->getHumanName(true, true) . '</span>';
				echo '<span class="hiddenAsCard displayTableRight hidden">';
				echo ($eqLogic->getIsVisible() == 1) ? '<i class="fas fa-eye" title="{{Equipement visible}}"></i>' : '<i class="fas fa-eye-slash" title="{{Equipement non visible}}"></i>';
				echo '</span>';
				echo '</div>';
			}
			echo '</div>';
		}
		?>
	</div> <!-- /.eqLogicThumbnailDisplay -->

	<!-- Page de présentation de l'équipement -->
	<div class="col-xs-12 eqLogic" style="display: none;">
		<!-- barre de gestion de l'équipement -->
		<div class="input-group pull-right" style="display:inline-flex;">
			<span class="input-group-btn">
				<!-- Les balises <a></a> sont volontairement fermées à la ligne suivante pour éviter les espaces entre les boutons. Ne pas modifier -->
				<a class="btn btn-sm btn-default eqLogicAction roundedLeft" data-action="configure"><i class="fas fa-cogs"></i><span class="hidden-xs"> {{Configuration avancée}}</span>
				</a><a class="btn btn-sm btn-default eqLogicAction" data-action="copy"><i class="fas fa-copy"></i><span class="hidden-xs"> {{Dupliquer}}</span>
				</a><a class="btn btn-sm btn-success eqLogicAction" data-action="save"><i class="fas fa-check-circle"></i> {{Sauvegarder}}
				</a><a class="btn btn-sm btn-danger eqLogicAction roundedRight" data-action="remove"><i class="fas fa-minus-circle"></i> {{Supprimer}}
				</a>
			</span>
		</div>
		<!-- Onglets -->
		<ul class="nav nav-tabs" role="tablist">
			<li role="presentation"><a href="#" class="eqLogicAction" aria-controls="home" role="tab" data-toggle="tab" data-action="returnToThumbnailDisplay"><i class="fas fa-arrow-circle-left"></i></a></li>
			<li role="presentation" class="active"><a href="#eqlogictab" aria-controls="home" role="tab" data-toggle="tab"><i class="fas fa-tachometer-alt"></i> {{Equipement}}</a></li>
			<li role="presentation"><a href="#commandtab" aria-controls="home" role="tab" data-toggle="tab"><i class="fas fa-list"></i> {{Commandes}}</a></li>
		</ul>
		<div class="tab-content">
			<!-- Onglet de configuration de l'équipement -->
			<div role="tabpanel" class="tab-pane active" id="eqlogictab">
				<!-- Partie gauche de l'onglet "Equipements" -->
				<!-- Paramètres généraux et spécifiques de l'équipement -->
				<form class="form-horizontal">
					<fieldset class="evsRangees">
						<div class="col-lg-6 evsCol evsColGeneral">
							<legend><i class="fas fa-wrench"></i> {{Paramètres généraux}}</legend>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Nom de l'équipement}}</label>
								<div class="col-sm-6">
									<input type="text" class="eqLogicAttr form-control" data-l1key="id" style="display:none;">
									<input type="text" class="eqLogicAttr form-control" data-l1key="name" placeholder="{{Nom de l'équipement}}">
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Objet parent}}</label>
								<div class="col-sm-6">
									<select id="sel_object" class="eqLogicAttr form-control" data-l1key="object_id">
										<option value="">{{Aucun}}</option>
										<?php
										$options = '';
										foreach ((jeeObject::buildTree(null, false)) as $object) {
											$options .= '<option value="' . $object->getId() . '">' . str_repeat('&nbsp;&nbsp;', $object->getConfiguration('parentNumber')) . $object->getName() . '</option>';
										}
										echo $options;
										?>
									</select>
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Catégorie}}</label>
								<div class="col-sm-6">
									<?php
									foreach (jeedom::getConfiguration('eqLogic:category') as $key => $value) {
										echo '<label class="checkbox-inline">';
										echo '<input type="checkbox" class="eqLogicAttr" data-l1key="category" data-l2key="' . $key . '" >' . $value['name'];
										echo '</label>';
									}
									?>
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Options}}</label>
								<div class="col-sm-6">
									<label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isEnable" checked>{{Activer}}</label>
									<label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isVisible" checked>{{Visible}}</label>
								</div>
							</div>

							<legend><i class="fas fa-network-wired"></i> {{Paramétrage IP}}</legend>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Adresse IP du lecteur}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Adresse IP (ou nom réseau) du lecteur Eversolo sur votre réseau local. Une adresse fixe est conseillée.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="ip" placeholder="192.168.1.50">
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Port}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Port de l'API du lecteur. Laisser 9529 sauf cas particulier.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<input type="number" min="1" max="65535" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="port" placeholder="9529">
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Intervalle d'interrogation (s)}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Fréquence à laquelle le démon interroge le lecteur, de 1 à 60 secondes. 1 seconde par défaut (une lecture dure environ 0,1 à 0,3 s).}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<input type="number" min="1" max="60" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="intervalle" placeholder="1">
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label"></label>
								<div class="col-sm-6">
									<a class="btn btn-default" id="bt_eversoloTesterConnexion"><i class="fas fa-plug"></i> {{Tester la connexion}}</a>
								</div>
							</div>

						</div>
						<!-- Partie droite de l'onglet "Équipement" -->
						<!-- Affiche un champ de commentaire par défaut mais vous pouvez y mettre ce que vous voulez -->
						<div class="col-lg-6 evsCol evsColInfo">
							<legend><i class="fas fa-info"></i> {{Informations}}</legend>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Modèle}}</label>
								<div class="col-sm-6">
									<input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="modele" readonly placeholder="{{Lu par « Tester la connexion »}}">
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Firmware}}</label>
								<div class="col-sm-6">
									<input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="firmware" readonly>
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Adresse MAC}}</label>
								<div class="col-sm-6">
									<input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="mac" readonly>
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Image de l'équipement}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Image affichée dans la liste des équipements du plugin. Choisissez-la dans l'onglet « Images » de la bibliothèque Jeedom.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<input type="hidden" class="eqLogicAttr" data-l1key="configuration" data-l2key="imageEquipement" id="in_eversoloImage">
									<img id="img_eversoloApercu" src="<?php echo $plugin->getPathImgIcon(); ?>" data-defaut="<?php echo $plugin->getPathImgIcon(); ?>" style="height:80px;max-width:120px;object-fit:contain;display:block;margin-bottom:6px;">
									<a class="btn btn-default btn-sm" id="bt_eversoloChoisirImage"><i class="far fa-images"></i> {{Choisir}}</a>
									<a class="btn btn-default btn-sm" id="bt_eversoloImageDefaut"><i class="fas fa-undo"></i> {{Image par défaut}}</a>
								</div>
							</div>
							<input type="hidden" class="eqLogicAttr" data-l1key="configuration" data-l2key="allumageDistance">
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Description}}</label>
								<div class="col-sm-6">
									<textarea class="form-control eqLogicAttr autogrow" data-l1key="comment"></textarea>
								</div>
							</div>
						</div>
						<!-- Deuxième rangée : paramètres avancés (gauche) et expérimentaux (droite), titres alignés -->
						<div class="col-lg-6 evsCol evsColAvances">
							<legend><i class="fas fa-cogs"></i> {{Paramètres avancés}}</legend>
							<div class="evsCategorie">
								<div class="evsCategorieTitre" style="margin:28px 0 12px 0;padding:4px 8px;border-left:4px solid currentColor;font-weight:700;opacity:.9"><i class="fas fa-lock"></i> {{Mode des réglages}}</div>
			<!-- Modification des réglages avancés depuis la fenêtre ; désactivée par défaut -->
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Accès aux réglages}}
									<sup><i class="fas fa-question-circle tooltips" title="{{<b>Lecture seule</b> : le plugin n'écrit et ne modifie rien dans le lecteur. Écouter reste possible : musique, playlists, favoris, services, volume, entrée et sortie. L'écran et la molette restent visibles mais grisés, sauf la recopie de l'écran ; les favoris du lecteur, les étoiles des radios et les abonnements aux podcasts sont figés.<br><b>Playlists et écran</b> : en plus, on peut modifier les listes du lecteur (playlists, favoris de la bibliothèque et des radios, abonnements aux podcasts), l'écran et la molette (allumage, affichage, styles, luminosité, écran de veille). Les réglages avancés restent en lecture seule.<br><b>Autoriser la modification (sécurisé)</b> : en plus, un bouton « Modifier » permet de changer les réglages avancés ; chaque changement est envoyé au lecteur puis relu. Protection, limite et volume restent en lecture seule.<br><b>Autorise toutes les modifications (dangereux)</b> : tous les réglages simples deviennent modifiables, y compris protection, limite et transfert du volume. Une mauvaise valeur peut abîmer le matériel ou l'audition. La remise à zéro et les suppressions restent bloquées.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="reglagesModifiables">
										<option value="0">{{Lecture seule}}</option>
										<option value="playlists">{{Playlists et écran}}</option>
										<option value="1">{{Autoriser la modification (sécurisé)}}</option>
										<option value="2">⛔ {{Autorise toutes les modifications (dangereux)}} ⛔</option>
									</select>
								</div>
							</div>
							</div>
							<div class="evsCategorie">
								<div class="evsCategorieTitre" style="margin:28px 0 12px 0;padding:4px 8px;border-left:4px solid currentColor;font-weight:700;opacity:.9"><i class="fas fa-shield-alt"></i> {{Réglages du lecteur et réseau}}</div>
							<!-- Allumage secondaire (lecteur en Wi-Fi, sans réveil réseau) par une commande Jeedom -->
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Liaison réseau}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Détection automatique : si Jeedom et le lecteur sont dans le même sous-réseau, Jeedom compare l'adresse MAC qui répond à l'IP du lecteur (table ARP) aux deux adresses du lecteur : carte câble ou carte Wi-Fi. Si le lecteur est dans un autre sous-réseau que Jeedom, la détection est impossible : choisissez Wi-Fi ou Câble à la main. En Wi-Fi, le réveil réseau (Wake-on-LAN) ne fonctionne pas : l'option « Allumage secondaire » devient disponible. Un choix manuel est toujours prioritaire.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="liaisonManuelle">
										<option value="auto">{{Automatique}}</option>
										<option value="wifi">{{Wi-Fi}}</option>
										<option value="lan">{{Câble (LAN)}}</option>
									</select>
									<span class="eqLogicAttr label label-info" data-l1key="configuration" data-l2key="liaisonDetectee" title="{{Dernière liaison détectée}}" style="margin-top:4px"></span>
									<span class="eqLogicAttr label label-default" data-l1key="configuration" data-l2key="liaisonSousReseau" style="display:none"></span>
									<div class="alert alert-warning" id="div_eversoloAutreReseau" style="display:none;margin:6px 0 0 0">{{Le lecteur n'est pas dans le même sous-réseau que Jeedom : la liaison ne peut pas être détectée. Choisissez Wi-Fi ou Câble.}}</div>
								</div>
							</div>
							<div class="form-group evsAllumageSecondaire">
								<label class="col-sm-4 control-label">{{Allumage secondaire}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Pour un lecteur en Wi-Fi : commande action Jeedom (prise connectée, par exemple) appelée par le bouton Allumer de la tuile en mode template, seulement si le lecteur est éteint. Elle ne sert pas à un scénario. Exemple : un plugin Logitech Harmony (ou similaire) possède un équipement pour ce streamer, avec une commande action « Power On » ou « Power Toggle » : choisissez-la ici. Si le champ est vide, la commande « Allumer (secondaire) » n'est pas créée et le bouton Allumer reste inactif quand le lecteur est éteint.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<div class="input-group">
										<input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="cmdAllumageSecondaire" id="in_eversoloAllumageSecondaire" placeholder="{{Commande action Jeedom}}">
										<span class="input-group-btn"><a class="btn btn-default" id="bt_eversoloChoisirAllumage" title="{{Choisir une commande}}"><i class="fas fa-list-alt"></i></a></span>
									</div>
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Fonctions détectées}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Relance la détection faite à la création : les commandes des fonctions que ce modèle propose sont créées, celles qu'il ne propose pas sont retirées}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<a class="btn btn-default" id="bt_eversoloDetecterFonctions"><i class="fas fa-sync-alt"></i> {{Redétecter les fonctions}}</a>
									<span class="eqLogicAttr label label-info" data-l1key="configuration" data-l2key="capacitesDetectees" title="{{Dernière détection}}" style="margin-left:6px"></span>
								</div>
							</div>
							</div>
							<div class="evsCategorie">
								<div class="evsCategorieTitre" style="margin:28px 0 12px 0;padding:4px 8px;border-left:4px solid currentColor;font-weight:700;opacity:.9"><i class="fas fa-desktop"></i> {{Affichage de la tuile}}</div>
							<!-- Sous-section des paramètres avancés -->
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Affichage}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Standard Jeedom : tuile classique, personnalisable comme toute tuile. Templates Studio (clair) et Nuit (suit le thème Jeedom) : pochette, caractéristiques du morceau, bouton de volume rotatif, plein écran, file d'attente, albums de l'artiste et entrées en icônes. Avec Standard Jeedom, seules les options utiles à cette tuile restent dans la page. Les autres sont cachées et gardent leur dernier choix.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="affichage" id="sel_eversoloAffichage">
										<option value="standard">{{Standard Jeedom}}</option>
										<option value="studio">{{Template Studio (clair)}}</option>
										<option value="nuit">{{Template Nuit (suit le thème Jeedom)}}</option>
										<option value="template">{{Templates avancés (Saphir, Champagne…)}}</option>
									</select>
									<!-- Fonctions sans objet avec la tuile standard (eversolo::tuileDuPlugin) -->
									<span class="help-block evsNoteStandard" style="display:none;"><i class="fas fa-info-circle"></i> {{Avec « Standard Jeedom », le fondu de volume, le réveil progressif, la recopie de l'écran et les paroles sont inactifs. Vos choix sont gardés et reviennent avec un template. Les commandes « Activer le fondu » et « Activer le réveil » (onglet Commandes) remettent ces deux-là en marche sans changer d'affichage. Le pas des commandes « Monter le volume » et « Baisser le volume » se choisit avec la commande « Régler le pas du volume ».}}</span>
								</div>
							</div>
							<!-- Options des templates rangées dans deux fenêtres (eversolo.options.js), pour alléger la page -->
							<div class="form-group eversoloOptionTemplate" style="display:none;">
								<label class="col-sm-4 control-label">{{Tous les templates}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Format des boutons, format de la tuile, pochette et pochette en Bluetooth. Ces options valent pour Studio, Nuit et les templates avancés.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<a class="btn btn-default" data-evs-options="tous"><i class="fas fa-sliders-h"></i> {{Options tous templates}}</a>
									<span class="evsOptionsResume" data-pour="tous" style="margin-left:10px;font-size:12px;opacity:.75"></span>
								</div>
							</div>
							<div class="form-group eversoloOptionTpl" style="display:none;">
								<label class="col-sm-4 control-label">{{Templates avancés}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Template, variante claire ou sombre, changement de template sur la tuile, texte des boutons du haut et afficheur. Ces options ne concernent que les templates avancés (Saphir, Champagne…).}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<a class="btn btn-default" data-evs-options="avances"><i class="fas fa-star"></i> {{Options templates avancés}}</a>
									<span class="evsOptionsResume" data-pour="avances" style="margin-left:10px;font-size:12px;opacity:.75"></span>
								</div>
							</div>
							<!-- Éditeur de templates, réservé aux navigateurs d'ordinateur (message explicatif sur écran étroit) -->
							<div class="form-group eversoloOptionTpl" style="display:none;">
								<label class="col-sm-4 control-label">{{Éditer et gérer les templates}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Créer, modifier, importer (ZIP), exporter et supprimer vos templates : choisir un point de départ, personnaliser (couleurs, polices, formes, icônes, afficheur) avec un aperçu en direct, puis enregistrer ou exporter. 10 templates personnels au plus.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<a class="btn btn-default" id="bt_eversoloEditeur"><i class="fas fa-palette"></i> {{Ouvrir l'éditeur}}</a>
									<div class="eversoloEditeurIndispo alert alert-info" style="display:none;margin:0;">
										<b>{{L'éditeur de templates n'est pas disponible sur mobile ni sur tablette.}}</b><br>
										{{Il demande un grand écran pour régler les couleurs et voir l'aperçu en direct, et un clavier et une souris pour choisir les fichiers (icônes, polices). Ouvrez cette page depuis un navigateur d'ordinateur. Vos templates restent utilisables partout.}}
									</div>
								</div>
							</div>
							<!-- Champs des deux fenêtres : ils restent dans la page, cachés, et sont enregistrés par « Sauvegarder » comme les autres -->
							<div class="evsOptions" data-options="tous" data-titre="{{Options tous templates}}" style="display:none;">
								<!-- Forme des boutons dans les fenêtres ouvertes depuis la tuile (sans effet en « Standard Jeedom ») -->
								<div class="evsOption" data-nom="{{Format des boutons}}" data-aide="{{Agit seulement dans les fenêtres ouvertes depuis la tuile (Radios, Streaming, Réglages avancés…) : boutons, filtres et champs. Les boutons de la tuile ne changent pas : leur forme est propre à chaque template. Dans les fenêtres, les gros boutons des entrées, des sorties, de l'écran et des services gardent aussi leur forme.}}">
									<select class="eqLogicAttr" data-l1key="configuration" data-l2key="formatBoutons">
										<option value="arrondi">{{Arrondi}}</option>
										<option value="rectangulaire">{{Rectangulaire}}</option>
									</select>
									<span class="evsOptionNote">{{Fenêtres seulement. Les boutons de la tuile gardent la forme de leur template.}}</span>
								</div>
								<!-- Mini-tuile (lecture/pause, précédent, suivant, volume) -->
								<div class="evsOption" data-nom="{{Format de la tuile}}" data-aide="{{Mini-tuile : nom du lecteur, morceau en cours, lecture/pause, précédent, suivant et volume seulement. Pratique pour un dashboard chargé. Choix : pour tous, seulement dans la version mobile de Jeedom, ou seulement sur une faible résolution (écran de 360 px ou moins, ou navigateur ancien). La tuile compacte, elle, est automatique selon la largeur disponible. Fonctionne avec Studio, Nuit et les templates avancés.}}">
									<select class="eqLogicAttr" data-l1key="configuration" data-l2key="formatTuile" id="sel_eversoloFormatTuile">
										<option value="complete">{{Tuile complète}}</option>
										<option value="mini">{{Mini-tuile pour tous}}</option>
										<option value="mini_mobile">{{Mini-tuile sur mobile seulement}}</option>
										<option value="mini_faible">{{Mini-tuile sur faible résolution (360 px ou moins)}}</option>
									</select>
								</div>
								<!-- Choix réécrits selon le format de la tuile (evsMajPochette) ; les trois valeurs restent ici pour le chargement de l'équipement -->
								<div class="evsOption" data-nom="{{Afficher la pochette}}" data-aide="{{Les choix suivent le format de la tuile. Oui : pochette de l'album sur la tuile normale. Mini : petite pochette à gauche du titre sur la mini-tuile. Non : aucune pochette, nulle part. « Faible résolution » : écran de 360 px ou moins, ou téléphone ancien (iOS 15, vieil Android).}}">
									<select class="eqLogicAttr" data-l1key="configuration" data-l2key="afficherPochette" id="sel_eversoloPochette">
										<option value="1">{{Oui}}</option>
										<option value="2">{{Oui (mini)}}</option>
										<option value="0">{{Non}}</option>
									</select>
								</div>
								<!-- Le lecteur ne donne ni la pochette ni la durée d'un titre reçu en Bluetooth : elles sont cherchées chez Deezer si l'utilisateur l'accepte -->
								<div class="evsOption" data-nom="{{Pochette et durée en Bluetooth}}" data-aide="{{En Bluetooth, le lecteur donne le titre et l'artiste, mais ni la pochette ni la durée. Oui : Jeedom les cherche sur Internet, dans le catalogue public de Deezer (gratuit, sans compte) ; la barre de temps apparaît quand la durée est trouvée. Il envoie seulement le titre, l'artiste et, si besoin, l'album, une fois par titre. Si rien ne correspond, la tuile garde l'image « Entrée Bluetooth », sans barre de temps. Non : rien n'est envoyé.}}">
									<select class="eqLogicAttr" data-l1key="configuration" data-l2key="pochetteBluetooth">
										<option value="non">{{Non}}</option>
										<option value="oui">{{Oui}}</option>
									</select>
								</div>
							</div>
							<div class="evsOptions" data-options="avances" data-titre="{{Options templates avancés}}" style="display:none;">
								<!-- Templates de tuile (livrés et importés) -->
								<div class="evsOption" data-nom="{{Template}}" data-aide="{{Apparence de la tuile : couleurs, polices, formes, icônes et afficheur. Ne concerne que la tuile (les fenêtres gardent leur style).}}">
									<select class="eqLogicAttr" data-l1key="configuration" data-l2key="template" id="sel_eversoloTemplate">
<?php
foreach (eversoloTemplates::ids() as $idTpl) {
	$tplLu = eversoloTemplates::lire($idTpl);
	if ($tplLu !== null) {
		echo '<option value="' . $idTpl . '" data-livre="' . ($tplLu['livre'] ? '1' : '0') . '" data-actif="' . (eversoloTemplates::estActif($idTpl) ? '1' : '0') . '">' . htmlspecialchars($tplLu['nom'] . ' (' . $tplLu['famille'] . ')' . ($tplLu['livre'] ? '' : ' - custom')) . '</option>';
	}
}
?>
									</select>
								</div>
								<div class="evsOption" data-nom="{{Variante}}" data-aide="{{Suit le thème Jeedom : le template est clair ou sombre, comme Jeedom. Toujours sombre ou toujours clair : il ne change pas avec le thème.}}">
									<select class="eqLogicAttr" data-l1key="configuration" data-l2key="variante">
										<option value="auto">{{Suit le thème Jeedom}}</option>
										<option value="sombre">{{Toujours sombre}}</option>
										<option value="clair">{{Toujours clair}}</option>
									</select>
								</div>
								<!-- Flèches « template précédent / suivant » et point clair / sombre, près du modèle sur la tuile -->
								<div class="evsOption" data-nom="{{Changement de template}}" data-aide="{{Petites flèches sous le nom du lecteur, qui passent au template précédent ou suivant, et point entre les deux qui bascule clair / sombre (si la variante ne suit pas le thème Jeedom). Masqué : le template et la variante se choisissent seulement ici.}}">
									<select class="eqLogicAttr" data-l1key="configuration" data-l2key="flechesTemplate">
										<option value="1">{{Affiché (flèches et point clair / sombre)}}</option>
										<option value="0">{{Masqué}}</option>
									</select>
								</div>
								<div class="evsOption" data-nom="{{Texte des boutons du haut}}" data-aide="{{Automatique : le texte (nom, entrée, sortie…) apparaît selon la largeur de la tuile. Jamais : icônes seules, sur toutes les largeurs. Ne concerne que les templates de tuile.}}">
									<select class="eqLogicAttr" data-l1key="configuration" data-l2key="libellesHaut">
										<option value="auto">{{Automatique (selon la largeur de la tuile)}}</option>
										<option value="jamais">{{Jamais (icônes seules)}}</option>
									</select>
								</div>
								<div class="evsOption" data-nom="{{Afficheur (mini vumètre)}}" data-aide="{{Mini vumètre, spectre, tubes… du template. « Oui, animé » : mouvement décoratif pendant la lecture, arrêté en pause. « Oui, synchronisé » : suit les vrais niveaux du lecteur (lus environ 3 fois par seconde par un démon à part, seulement quand la tuile est visible et que la musique joue) ; cela charge davantage Jeedom et le lecteur. « Oui, fixe » : affiché sans bouger. « Non » : caché.}}">
									<select class="eqLogicAttr" data-l1key="configuration" data-l2key="afficheurAnime" id="sel_eversoloAfficheur">
										<option value="anime">{{Oui, animé (décoratif)}}</option>
										<option value="synchro">{{Oui, synchronisé sur la musique}}</option>
										<option value="fixe">{{Oui, fixe}}</option>
										<option value="non">{{Non (caché)}}</option>
									</select>
									<span class="eversoloNoteSynchro" style="display:none;">{{Synchronisé : un démon à part interroge le lecteur environ 3 fois par seconde pendant la lecture, tant que la tuile est affichée. Jeedom et le lecteur travaillent davantage ; si les commandes deviennent lentes, revenez à « animé ».}}</span>
								</div>
								<div class="evsOption eversoloOptionAnim" data-nom="{{Animation (mini vumètre)}}" data-aide="{{Normale : aiguilles et barres bougent largement. Réduite : mouvements plus petits, autour du 0 et un peu en dessous, aussi rapides. Lente : même amplitude réduite, en plus lent. Le réglage d'accessibilité du navigateur (réduire les animations) est toujours respecté.}}">
									<select class="eqLogicAttr" data-l1key="configuration" data-l2key="animation" id="sel_eversoloAnimation">
										<option value="normal">{{Normale}}</option>
										<option value="reduite">{{Réduite}}</option>
										<option value="lente">{{Lente}}</option>
									</select>
								</div>
							</div>
							<div class="form-group eversoloOptionCouleur" style="display:none;">
								<label class="col-sm-4 control-label">{{Modèle de couleur}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Couleur des boutons, de l'anneau de volume et des éléments actifs du template.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="couleur">
										<option value="ambre">{{Ambre}}</option>
										<option value="ocean">{{Océan}}</option>
										<option value="foret">{{Forêt}}</option>
										<option value="framboise">{{Framboise}}</option>
									</select>
								</div>
							</div>
							</div>
							<!-- Plein écran de la tuile, au choix de l'utilisateur -->
							<div class="evsCategorie">
								<div class="evsCategorieTitre" style="margin:28px 0 12px 0;padding:4px 8px;border-left:4px solid currentColor;font-weight:700;opacity:.9"><i class="fas fa-mobile-alt"></i> {{Mobile et plein écran}}</div>
							<div class="form-group eversoloOptionTemplate" style="display:none;">
								<label class="col-sm-4 control-label">{{Barres du navigateur}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Quand la tuile passe en plein écran, le navigateur peut cacher sa barre d'adresse, ses onglets et ses favoris ; ils reviennent à la sortie. Fonctionne sur ordinateur, tablette et téléphone Android. Limite sur iPhone : aucun navigateur ne permet à une page de cacher ses barres, il faut lancer Jeedom par une icône sur l'écran d'accueil : dans Safari, ouvrir Jeedom, toucher Partager puis Sur l'écran d'accueil, et utiliser ensuite cette icône.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="barresNavigateur">
										<option value="cacher">{{Cachées en plein écran, sur tous les appareils}}</option>
										<option value="mobile">{{Cachées en plein écran, sur téléphone et tablette seulement}}</option>
										<option value="garder">{{Toujours visibles}}</option>
									</select>
								</div>
							</div>
							<div class="form-group eversoloOptionTemplate" style="display:none;">
								<label class="col-sm-4 control-label">{{Quand l'appareil pivote}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Téléphone ou tablette tourné pendant le plein écran : la tuile reste en plein écran et s'adapte au nouveau sens, ou elle revient à sa place dans Jeedom, avec les barres du navigateur.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="pleinEcranPivote">
										<option value="garder">{{Rester en plein écran}}</option>
										<option value="quitter">{{Quitter le plein écran}}</option>
									</select>
								</div>
							</div>
							<div class="form-group eversoloOptionTemplate" style="display:none;">
								<label class="col-sm-4 control-label">{{Infobulles au doigt}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Téléphone et tablette : garder le doigt une demi-seconde sur une icône ou un bouton affiche son explication au-dessus du doigt, sans lancer son action. Un simple appui suffit sur les indicateurs du bas de la tuile. À laisser désactivées si un appui lent est nécessaire, ou si cela gêne un réglage d'accessibilité du téléphone. Attention : le réglage vaut pour ce lecteur, donc pour tous ceux qui utilisent sa tuile, et pas pour un seul téléphone.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="infobullesDoigt">
										<option value="0">{{Désactivées}}</option>
										<option value="1">{{Activées}}</option>
									</select>
								</div>
							</div>
							</div>
							<div class="evsCategorie">
								<div class="evsCategorieTitre" style="margin:28px 0 12px 0;padding:4px 8px;border-left:4px solid currentColor;font-weight:700;opacity:.9"><i class="fas fa-hand-pointer"></i> {{Commandes de la tuile}}</div>
							<div class="form-group eversoloOptionTemplate" style="display:none;">
								<label class="col-sm-4 control-label">{{Liste À suivre : action}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Après un clic sur un morceau de la fenêtre « À suivre » (qui le fait jouer) : la liste se met à jour avec les morceaux qui suivent, ou la fenêtre se ferme.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="actionFile">
										<option value="rafraichir">{{Mettre à jour la liste}}</option>
										<option value="fermer">{{Fermer la fenêtre}}</option>
									</select>
								</div>
							</div>
							<div class="form-group eversoloOptionTemplate" style="display:none;">
								<label class="col-sm-4 control-label">{{Titres affichés par liste}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Nombre de lignes montrées à l'ouverture de « À suivre », de « Playlists » et des titres d'une playlist. S'il en reste, un bouton en bas de la liste ajoute les suivantes, par lots de la même taille.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="tailleListe">
										<option value="10">10</option>
										<option value="20">20</option>
										<option value="30">30</option>
										<option value="40">40</option>
										<option value="50">50</option>
									</select>
								</div>
							</div>
							</div>
							<div class="evsCategorie">
								<div class="evsCategorieTitre" style="margin:28px 0 12px 0;padding:4px 8px;border-left:4px solid currentColor;font-weight:700;opacity:.9"><i class="fas fa-volume-up"></i> {{Volume}}</div>
							<div class="form-group eversoloOptionTemplate" style="display:none;">
								<label class="col-sm-4 control-label">{{Clic volume pour sourdine}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Sur le template, un clic au centre du bouton de volume rotatif coupe ou remet le son, comme sur le lecteur. Un clic sur son contour va toujours droit à ce volume (montée à 75 % au plus), et maintenir puis glisser le règle. Activé, le bouton Couper le son disparaît de la tuile (il ferait doublon).}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="appuiMuet">
										<option value="1">{{Coupe ou remet le son}}</option>
										<option value="0">{{Ne fait rien}}</option>
									</select>
								</div>
							</div>
							<!-- Cachés avec « Standard Jeedom » : la commande « Régler le pas du volume » les remplace -->
							<div class="form-group eversoloOptionTemplate" style="display:none;">
								<label class="col-sm-4 control-label">{{Affichage du volume}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Unité du volume sur la tuile, propre à ce lecteur.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<select id="sel_eversoloUniteVolume" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="uniteVolume">
										<option value="pourcent">{{En pourcentage (%)}}</option>
										<option value="db">{{En décibels (dB)}}</option>
									</select>
								</div>
							</div>
							<!-- Pas des boutons + et − : un seul des deux réglages est affiché, selon l'unité du volume -->
							<div class="form-group eversoloPasVolume" data-unite="db" style="display:none;">
								<label class="col-sm-4 control-label">{{Pas du volume (dB)}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Écart de volume à chaque appui sur + ou − (tuile et commandes Monter/Baisser le volume). La commande « Régler le pas du volume » (onglet Commandes) change aussi ce choix.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="pasVolumeDb">
										<option value="0.5">0,5 dB</option>
										<option value="1">1 dB</option>
										<option value="2">2 dB</option>
										<option value="3">3 dB</option>
										<option value="4">4 dB</option>
										<option value="5">5 dB</option>
									</select>
								</div>
							</div>
							<div class="form-group eversoloPasVolume" data-unite="pourcent" style="display:none;">
								<label class="col-sm-4 control-label">{{Pas du volume (%)}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Écart de volume à chaque appui sur + ou − (tuile et commandes Monter/Baisser le volume). La commande « Régler le pas du volume » (onglet Commandes) change aussi ce choix.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="pasVolumePourcent">
										<option value="1">1 %</option>
										<option value="2">2 %</option>
										<option value="3">3 %</option>
										<option value="4">4 %</option>
										<option value="5">5 %</option>
									</select>
								</div>
							</div>
							</div>
							<div class="evsCategorie">
								<div class="evsCategorieTitre" style="margin:28px 0 12px 0;padding:4px 8px;border-left:4px solid currentColor;font-weight:700;opacity:.9"><i class="fas fa-broadcast-tower"></i> {{Services et radios}}</div>
							<!-- Services affichés sur la tuile : six listes dans une fenêtre (eversolo.services.js), enregistrées à chaque modification -->
							<div class="form-group eversoloOptionTemplate" style="display:none;">
								<label class="col-sm-4 control-label">{{Services affichés sur la tuile}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Choisissez les services de streaming, radios, podcasts, applications, récepteurs (Connect) et serveurs (Cloud) à montrer dans Jeedom. Les listes suivent les services cochés dans l'application Eversolo (« Choisir le service affiché ici »), qui n'est jamais modifiée. Chaque changement est enregistré tout de suite.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<a class="btn btn-default" id="bt_eversoloServices"><i class="fas fa-list-ul"></i> {{Choisir les services…}}</a>
									<span id="span_eversoloServices" style="margin-left:10px;font-size:12px;opacity:.75"></span>
								</div>
							</div>
							<!-- Radios à risque (flux HLS ou de format inconnu) grisées par défaut, ou masquées -->
							<div class="form-group eversoloOptionTemplate" style="display:none;">
								<label class="col-sm-4 control-label">{{Radios à risque}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Dans la fenêtre « Radios », les stations en HLS (m3u8), comme France Info, sont grisées avec une icône d'alerte : sur le DMP-A10 (firmware 1.6.15), leur lecture peut bloquer le lecteur, qui ne donne plus son état. Pour débloquer : lancer une autre source (Stop ou un autre flux), ou en dernier recours le bouton Redémarrer de la tuile. Choisissez « Masquer » pour ne plus les voir du tout.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="masquerRadiosRisque">
										<option value="0">{{Afficher (grisées)}}</option>
										<option value="1">{{Masquer}}</option>
									</select>
								</div>
							</div>
							</div>
							<div class="evsCategorie">
								<div class="evsCategorieTitre" style="margin:28px 0 12px 0;padding:4px 8px;border-left:4px solid currentColor;font-weight:700;opacity:.9"><i class="fas fa-closed-captioning"></i> {{Paroles}}</div>
							<!-- Paroles de secours LRCLIB (désactivées par défaut : le titre et l'artiste sont envoyés à lrclib.net) -->
							<div class="form-group eversoloOptionTemplate" style="display:none;">
								<label class="col-sm-4 control-label">{{Paroles de secours (LRCLIB)}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Quand le lecteur n'a pas les paroles d'un titre, la fenêtre « Paroles » les cherche sur LRCLIB (lrclib.net, service public et gratuit, sans compte). En Bluetooth aussi : elles défilent quand la version du titre est reconnue, sinon elles restent en texte simple ; « Pochette et durée en Bluetooth » (« Options tous templates ») aide à la reconnaître. Jeedom envoie alors le titre, l'artiste, l'album et la durée du morceau, rien d'autre. La recherche se fait seulement à l'ouverture de la fenêtre (jamais par le démon ni par la tuile) ; les réponses sont gardées dans un cache commun, nettoyé chaque jour.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="parolesLrclib">
										<option value="non">{{Non}}</option>
										<option value="oui">{{Oui}}</option>
									</select>
								</div>
							</div>
							<!-- Mode karaoké de la fenêtre Paroles (mini-contrôle sur une ligne) -->
			<div class="form-group eversoloOptionTemplate" style="display:none;">
				<label class="col-sm-4 control-label">{{Mode contrôle karaoké}}
					<sup><i class="fas fa-question-circle tooltips" title="{{Ajoute au-dessus des paroles une petite ligne de contrôle : pochette, précédent, lecture/pause, suivant, barre de durée et volume + / −.}}"></i></sup>
				</label>
				<div class="col-sm-6">
					<select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="modeKaraoke">
						<option value="non">{{Non}}</option>
						<option value="oui">{{Oui}}</option>
					</select>
				</div>
			</div>
			<!-- Police et taille des paroles -->
			<div class="form-group eversoloOptionTemplate" style="display:none;">
				<label class="col-sm-4 control-label">{{Police des paroles}}</label>
				<div class="col-sm-6">
					<select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="parolesPolice">
						<option value="theme">{{Celle de Jeedom (par défaut)}}</option>
						<option value="sans">{{Sans empattement (Arial)}}</option>
						<option value="lisible">{{Très lisible (Verdana)}}</option>
						<option value="arrondie">{{Arrondie (Trebuchet)}}</option>
						<option value="serif">{{Avec empattement (Georgia)}}</option>
						<option value="mono">{{Machine à écrire (Courier)}}</option>
					</select>
				</div>
			</div>
			<div class="form-group eversoloOptionTemplate" style="display:none;">
				<label class="col-sm-4 control-label">{{Taille des paroles}}</label>
				<div class="col-sm-6">
					<select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="parolesTaille">
						<option value="16">{{Petite (16 px)}}</option>
						<option value="18">{{Moyenne (18 px)}}</option>
						<option value="20">{{Confortable (20 px)}}</option>
						<option value="22">{{Grande (22 px, par défaut)}}</option>
						<option value="26">{{Très grande (26 px)}}</option>
						<option value="30">{{Karaoké (30 px)}}</option>
						<option value="36">{{Géante (36 px)}}</option>
					</select>
				</div>
			</div>
							</div>
						</div>
						<div class="col-lg-6 evsCol evsColExper">
							<!-- Paramètres avancés expérimentaux, colonne de droite -->
							<legend><i class="fas fa-flask"></i> {{Paramètres avancés expérimentaux}}
								<sup><i class="fas fa-question-circle tooltips" title="{{Fonctions en essai : leur fonctionnement n'est pas garanti sur tous les lecteurs ni avec tous les services. Désactivées par défaut.}}"></i></sup>
							</legend>
							<div class="evsCategorie">
								<div class="evsCategorieTitre" style="margin:28px 0 12px 0;padding:4px 8px;border-left:4px solid currentColor;font-weight:700;opacity:.9"><i class="fas fa-sliders-h"></i> {{Fondu de volume}}</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Fondu de volume}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Le plugin baisse le volume à la fin d'un titre et le remonte au début du suivant, par petits paliers. Lecture piste par piste seulement (ni radio, ni podcast), pas entre deux services sauf dans une playlist. Le lecteur enchaîne les titres lui-même : seul le volume change. ⚠ Cette option agit sur le volume du streamer lui-même (les changements de volume sont envoyés à chaque palier) : une usure prématurée des relais (cliquetis) peut en résulter. À activer en connaissance de cause.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="fonduEtat" id="sel_eversoloFondu">
										<option value="cache">{{Caché (fondu coupé, sans icône sur la tuile)}}</option>
										<option value="inactif">{{Désactivé (icône barrée sur la tuile)}}</option>
										<option value="actif">{{Activé (icône sur la tuile)}}</option>
									</select>
								</div>
							</div>
							<div class="form-group eversoloOptionFondu" style="display:none;">
								<label class="col-sm-4 control-label">{{Type de fondu}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Choisit quand le volume est modulé : à la fin de chaque titre (descente avant la piste suivante), au début de chaque titre (remontée), ou les deux. Le lecteur enchaîne lui-même les pistes, sans pause : seul le volume change. Les durées affichées dépendent du type choisi.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="fonduMode" id="sel_eversoloFonduMode">
										<option value="les2">{{Fin et début de titre}}</option>
										<option value="fin">{{Fin de titre seulement}}</option>
										<option value="debut">{{Début de titre seulement}}</option>
									</select>
								</div>
							</div>
							<div class="form-group eversoloOptionFondu eversoloFonduFin" style="display:none;">
								<label class="col-sm-4 control-label">{{Durée du fondu de fin}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Temps avant la fin du titre où le volume commence à descendre (2 à 30 s). Il baisse d'environ 20 dB (ou 40 % si l'échelle du lecteur est inconnue), jamais jusqu'au minimum, puis revient à son niveau sur la piste suivante. Sans effet sur une piste très courte (moins du double de cette durée).}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="fonduFinDuree"><option value="2">2 s</option><option value="3">3 s</option><option value="4">4 s</option><option value="5">5 s</option><option value="6">6 s</option><option value="8">8 s</option><option value="10">10 s</option><option value="12">12 s</option><option value="15">15 s</option><option value="20">20 s</option><option value="25">25 s</option><option value="30">30 s</option></select>
								</div>
							</div>
							<div class="form-group eversoloOptionFondu eversoloFonduDebut" style="display:none;">
								<label class="col-sm-4 control-label">{{Durée du fondu de début}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Temps mis par le volume pour remonter à son niveau au début du titre suivant (3 à 10 s). Une hausse du volume pendant un fondu est ignorée ; une baisse est conservée et arrête le fondu.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="fonduDebutDuree"><option value="3">3 s</option><option value="4">4 s</option><option value="5">5 s</option><option value="6">6 s</option><option value="7">7 s</option><option value="8">8 s</option><option value="9">9 s</option><option value="10">10 s</option></select>
								</div>
							</div>
							</div>
							<div class="evsCategorie">
								<div class="evsCategorieTitre" style="margin:28px 0 12px 0;padding:4px 8px;border-left:4px solid currentColor;font-weight:700;opacity:.9"><i class="fas fa-tv"></i> {{Recopie de l'écran}}</div>
							<!-- Recopie de l'écran du lecteur (expérimental) -->
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Recopie de l'écran en direct}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Ajoute « Recopie en direct » dans la fenêtre « Écran du lecteur » : l'écran du lecteur s'affiche en vidéo dans Jeedom (ordinateur, tablette ou téléphone). Conditions : le navigateur doit être sur le même réseau que le lecteur (ou en VPN) et Jeedom ouvert en http (en https, le navigateur refuse la connexion au lecteur). Le navigateur se connecte directement au lecteur (port 9599) : rien ne passe par Jeedom. IMPORTANT, une seule fois : le serveur web de Jeedom doit autoriser la connexion vers le lecteur, sinon le navigateur la bloque (erreur « Content Security Policy »). Une fois la recopie activée et l'équipement sauvegardé, utilisez le bouton « Autoriser le serveur web » (sinon, la commande à copier est dans la documentation du plugin). Désactivée par défaut.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="recopieEcran">
										<option value="non">{{Désactivée}}</option>
										<option value="oui">{{Activée}}</option>
									</select>
								</div>
							</div>
							<div class="form-group evsRecopieOption" id="evs-csp-ligne" style="display:none;">
								<label class="col-sm-4 control-label">{{Serveur web : autorisation}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Le navigateur ne peut se connecter au lecteur que si le serveur web de Jeedom l'autorise (politique de sécurité, directive connect-src). Le bouton ajoute seulement l'adresse de ce lecteur (port 9599) dans le fichier de sécurité d'Apache, avec sauvegarde, test de la configuration et retour en arrière en cas d'échec. Une mise à jour de Jeedom peut défaire cette modification : le bouton la remettra. « Retirer l'autorisation » enlève cette adresse du fichier, si vous n'utilisez plus la recopie. Administrateur seulement ; sinon suivez la documentation.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<span id="evs-csp-etat" class="label label-default">{{Vérification…}}</span>
									<a class="btn btn-default btn-sm" id="bt_eversoloAutoriserCsp" style="margin-left:6px;"><i class="fas fa-shield-alt"></i> {{Autoriser le serveur web}}</a>
									<a class="btn btn-default btn-sm" id="bt_eversoloRetirerCsp" style="display:none;margin-left:6px;border:2px solid #dc2626 !important;"><i class="fas fa-trash"></i> {{Retirer l'autorisation}}</a>
								</div>
							</div>
							<div class="form-group evsRecopieOption" style="display:none;">
								<label class="col-sm-4 control-label">{{Recopie : qualité}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Automatique : affichage au plus près du direct. Fluide : petite réserve d'images, plus régulier mais avec un peu de retard.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="recopieQualite">
										<option value="auto">{{Automatique}}</option>
										<option value="fluide">{{Fluide (un peu de retard)}}</option>
									</select>
								</div>
							</div>
							<div class="form-group evsRecopieOption" style="display:none;">
								<label class="col-sm-4 control-label">{{Recopie : touches et toucher}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Autorisés : on peut toucher l'image, faire défiler, utiliser Retour, Accueil, le volume et saisir du texte (droit d'exécution sur l'équipement requis). Image seule : l'écran est affiché sans aucune commande.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="recopieTouches">
										<option value="oui">{{Autorisés}}</option>
										<option value="non">{{Image seule}}</option>
									</select>
								</div>
							</div>
							</div>
							<div class="evsCategorie">
								<div class="evsCategorieTitre" style="margin:28px 0 12px 0;padding:4px 8px;border-left:4px solid currentColor;font-weight:700;opacity:.9"><i class="fas fa-bell"></i> {{Réveil}}</div>
							<!-- Réveil progressif (expérimental) -->
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Réveil progressif}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Ajoute l'onglet « Réveil » dans « Réglages avancés » : à l'heure choisie, une musique démarre à bas volume puis monte doucement, avec un scénario Jeedom avant ou après si besoin. Désactivé : l'onglet et l'heure sur la tuile disparaissent et le réveil ne sonne pas ; ses réglages sont gardés.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="reveilProgressif">
										<option value="non">{{Désactivé}}</option>
										<option value="oui">{{Activé}}</option>
									</select>
								</div>
							</div>
							</div>
							<div class="evsCategorie evsCategorieFixe">
								<div class="evsCategorieTitre" style="margin:28px 0 12px 0;padding:4px 8px;border-left:4px solid currentColor;font-weight:700;opacity:.9"><i class="fas fa-archive"></i> {{Sauvegarde du plugin}}</div>
							<!-- Sauvegarde et restauration du plugin (expérimental), visibles aussi avec « Standard Jeedom » : un équipement recréé commence ainsi -->
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Sauvegarder et restaurer}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Un seul fichier garde les options de vos équipements, les services affichés, le réveil (heure, jours, musique, volumes, montée et scénario), les favoris de streaming, vos templates personnels et les caches (paroles, pochettes). Il reste sur Jeedom 3 mois, même si vous supprimez le plugin, et vous pouvez le télécharger. Non sauvegardés : les commandes (recréées avec l'équipement), la clé Tavily et ce qui est dans le lecteur (playlists, profils DSP). Une sauvegarde se fait aussi toute seule avant la suppression d'un équipement et avant une restauration.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<a class="btn btn-default" data-evs-sauvegarde="liste"><i class="fas fa-archive"></i> {{Gérer les sauvegardes}}</a>
								</div>
							</div>
							</div>
						</div>
					</fieldset>
				</form>
			</div><!-- /.tabpanel #eqlogictab-->

			<!-- Onglet des commandes de l'équipement -->
			<div role="tabpanel" class="tab-pane" id="commandtab">
				<a class="btn btn-default btn-sm pull-right cmdAction" data-action="add" style="margin-top:5px;"><i class="fas fa-plus-circle"></i> {{Ajouter une commande}}</a>
				<br><br>
				<div class="table-responsive">
					<table id="table_cmd" class="table table-bordered table-condensed">
						<thead>
							<tr>
								<th class="hidden-xs" style="min-width:50px;width:70px;">ID</th>
								<th style="min-width:200px;width:350px;">{{Nom}}</th>
								<th>{{Type}}</th>
								<th style="min-width:260px;">{{Options}}</th>
								<th>{{Etat}}</th>
								<th style="min-width:80px;width:200px;">{{Actions}}</th>
							</tr>
						</thead>
						<tbody>
						</tbody>
					</table>
				</div>
			</div><!-- /.tabpanel #commandtab-->

		</div><!-- /.tab-content -->
	</div><!-- /.eqLogic -->
</div><!-- /.row row-overflow -->

<!-- Inclusion du fichier javascript du plugin (dossier, nom_du_fichier, extension_du_fichier, id_du_plugin) -->
<?php include_file('desktop', 'eversolo.echap', 'js', 'eversolo'); ?>
<style><?php echo file_get_contents(__DIR__ . '/../../core/template/eversolo.boutons.css'); // Style des questions du plugin (evs-dlg) ?></style>
<?php include_file('desktop', 'eversolo.question', 'js', 'eversolo'); ?>
<?php include_file('desktop', 'eversolo', 'js', 'eversolo'); ?>
<?php include_file('desktop', 'eversolo.editeur', 'js', 'eversolo'); ?>
<?php include_file('desktop', 'eversolo.services', 'js', 'eversolo'); ?>
<?php include_file('desktop', 'eversolo.menus', 'js', 'eversolo'); ?>
<?php include_file('desktop', 'eversolo.options', 'js', 'eversolo'); ?>
<?php include_file('desktop', 'eversolo.sauvegarde', 'js', 'eversolo'); ?>
<?php include_file('desktop', 'eversolo.scan', 'js', 'eversolo'); ?>
<!-- Inclusion du fichier javascript du core - NE PAS MODIFIER NI SUPPRIMER -->
<?php include_file('core', 'plugin.template', 'js'); ?>
