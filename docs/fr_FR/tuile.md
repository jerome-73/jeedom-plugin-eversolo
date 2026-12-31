# La tuile

Cette page décrit la tuile d'un [template](templates.md). « Standard Jeedom » montre les commandes habituelles de Jeedom et quelques boutons qui ouvrent les mêmes fenêtres.

Pour apprendre à s'en servir, commencez par le [Guide d'utilisation](guide.md).

![La tuile et ses repères](images/tuile-reperes.jpg)

## La barre du haut

Elle sert à régler le lecteur.

| Repère | Bouton | Ce qu'il fait |
| --- | --- | --- |
| 1 | Marche / arrêt | Allume ou éteint le lecteur |
| 2 | Redémarrer | Redémarre le lecteur, après une confirmation |
| 3 | Réglages avancés | Ouvre les [réglages audio](reglages-avances.md) |
| 4 | Nom du lecteur | Le premier « i » montre la pièce et la version du plugin, le second la fiche du modèle. Avec un template avancé, des flèches changent de template et un point bascule clair / sombre |
| 5 | Ampoule | Allume ou éteint l'écran du lecteur |
| 6 | Écran | Ouvre la fenêtre [Écran du lecteur](ecran.md) |
| 7 | Entrée | Choisit l'entrée. L'icône dessine la prise active |
| 8 | Sortie | Choisit la sortie. L'icône dessine la prise active |
| 9 | Plein écran | Agrandit la tuile sur tout l'écran, ou la réduit |

Selon la largeur, « Écran », « Entrée » et « Sortie » montrent l'icône seule, l'icône et la valeur, ou aussi le libellé. Lecteur éteint, seuls marche / arrêt et plein écran restent actifs.

## Le milieu : le titre en cours

| Repère | Élément | Ce qu'il fait |
| --- | --- | --- |
| 10 | Pochette | L'image du titre, ou celle de l'entrée choisie |
| 11 | Titre, artiste, album | Le morceau en cours |
| 12 | Paroles | Ouvre les paroles. Les lèvres sont rouges quand le titre en a |
| 13 | Caractéristiques | Format du fichier. Le « i » ouvre la fiche technique, le **cœur** met le titre en favori, le bouton **liste** l'ajoute à une playlist de l'appareil |
| 14 | Barre de temps | Se clique pour changer de position. Gardez l'appui pour glisser. Un clic sur le temps, à gauche, passe du temps écoulé au temps restant |

La barre de temps réagit seulement si le lecteur accepte le déplacement.

## Le milieu : les listes et les services

La première rangée (repère 15) concerne la musique de l'appareil :

| Bouton | Ce qu'il ouvre |
| --- | --- |
| Playlists | Les playlists de l'appareil |
| Favoris | Les favoris, dès qu'il y en a un |
| Ma musique | La bibliothèque du lecteur, si elle contient des titres |
| À suivre | Les titres suivants de la file |
| Albums | Les albums de l'artiste en cours |

La seconde rangée (repère 16) montre les services : Streaming, Radio, Podcasts, Connect, Apps et Cloud, selon les [services choisis](services.md). « Streaming » prend le nom et l'icône du service en cours. Quand la place manque, les boutons deviennent des icônes. Voir [La musique](musique.md).

## Le milieu : la lecture et le volume

| Repère | Bouton | Ce qu'il fait |
| --- | --- | --- |
| 17 | Mode de lecture | Dans l'ordre, répéter tout, répéter le titre, aléatoire |
| 18 | Fondu de volume | Règle le fondu entre les titres. Présent si l'option est activée. Lisez d'abord l'[avertissement](equipement.md#fondu-de-volume) |
| 19 | Lecture | Précédent, lecture ou pause, suivant |
| 20 | Volume | Voir ci-dessous |

- **− et +** changent le volume d'un pas. Gardez l'appui pour continuer : la montée est limitée à environ 6 dB ou 6 % par seconde.
- **Bouton rotatif** : un clic sur le contour va droit à ce niveau. Par sécurité, une montée d'un clic s'arrête à 75 %. En gardant l'appui et en glissant, vous pouvez aller plus haut.
- **Centre du bouton** : coupe ou remet le son.

## La barre du bas

Elle informe : elle dit ce qui agit sur le son en ce moment.

| Repère | Élément | Ce qu'il montre |
| --- | --- | --- |
| 21 | DSP, Equ (égaliseur), Style (style sonore), Caisson | Coloré : actif. Éteint : inactif. Présent seulement si le réglage concerne l'entrée et la sortie en cours |
| 22 | Afficheur | Le petit vumètre ou spectre du template. Un clic change la vitesse de l'animation |
| 23 | Mode de lecture et format | Le mode en cours, puis le format qui sort réellement du DAC |
| 24 | Réveil | L'heure du prochain [réveil](reveil.md) |

## Les fenêtres

- Un clic à côté d'une fenêtre la ferme. La touche Échap aussi.
- Sur ordinateur, la fenêtre prend la taille de son contenu. Si vous la redimensionnez, elle garde votre taille jusqu'à sa fermeture.
- Sur téléphone, elle remplit l'écran.

## Les trois formats

| Format | Quand |
| --- | --- |
| Tuile complète | Le choix de départ |
| Mini-tuile | Si vous la choisissez dans [Format de la tuile](equipement.md#options-tous-templates) |
| Tuile compacte | Toute seule, sous 340 px de large ou sur un téléphone au [navigateur trop ancien](installation.md#navigateurs) |

![Mini-tuile](images/tuile-mini.jpg) ![Tuile compacte](images/tuile-compacte.jpg)

### Taille et placement automatiques

La tuile complète suit la taille choisie dans le mode édition du dashboard.

![La même tuile à plusieurs tailles](images/tuile-tailles.jpg)

| Quand la place manque | Ce qui change |
| --- | --- |
| En largeur | Les boutons perdent leur texte et gardent leur icône. Sous 600 px, les zones passent l'une sous l'autre. Sous 340 px, la tuile compacte remplace la tuile complète |
| En hauteur | Les commandes passent sur une ligne. Puis s'effacent, dans cet ordre : icônes du haut, barre du bas, boutons des listes, caractéristiques, nom, barre de temps |

Lecture, volume et titre restent toujours visibles. Si le bouton rotatif disparaît, un petit bouton « Couper le son » le remplace. Tout revient quand la tuile grandit. Le plein écran montre toujours tout.

## Sur téléphone et tablette

![Tuile sur téléphone](images/tuile-telephone.jpg)

- En portrait, tout est sur une colonne. En paysage, la pochette passe à gauche.
- « Infobulles au doigt » montre l'explication d'un bouton en gardant le doigt dessus. L'option est à activer.
- **Plein écran sur iPhone :** aucun navigateur n'y cache ses barres. Dans Safari, ouvrez Jeedom, touchez **Partager**, puis **Sur l'écran d'accueil**. Lancez ensuite Jeedom par cette icône.

### Appareils compatibles

| Appareil | Tuile complète | Tuile compacte |
| --- | --- | --- |
| iPhone et iPad, iOS 16 et plus | Oui | Oui |
| iPhone et iPad, iOS 15 | Non | Oui, choisie toute seule |
| iOS 14 et moins | Non | Non |
| Android 8 et plus, Chrome à jour | Oui | Oui |
| Android 7 | Probable | Oui |
| Android 5 et 6 | Non | Probable |
| Android 4.4 et moins | Non | Non |

Les lignes Android viennent des versions de Chrome disponibles, sans essai sur un vrai appareil.

## Quand la musique ne vient pas du lecteur

| Origine | Ce que montre la tuile | Ce qui se commande |
| --- | --- | --- |
| Bluetooth | Titre, artiste, album et format envoyés par le téléphone. Nom de l'appareil en bas de la pochette | Lecture, pause, précédent, suivant agissent sur le téléphone |
| USB, optique, coaxiale, ARC, RCA, XLR | L'image et le nom de la prise | Rien : la musique se commande sur l'appareil branché |
| AirPlay et services Connect | Le logo du récepteur, ou l'image du titre si le lecteur la donne | Le téléphone commande la lecture |
| Application ouverte par « Apps » | L'application, puis son titre et sa pochette | Lecture, pause, précédent, suivant et barre de temps |

Le volume, les entrées, les sorties et les réglages restent actifs dans tous les cas.

En Bluetooth, le lecteur ne donne ni la pochette ni la durée. L'option [Pochette et durée en Bluetooth](equipement.md#options-tous-templates) les cherche chez Deezer.
