# Guide d'utilisation

Ce guide montre comment se servir du plugin au quotidien. Chaque partie est courte et renvoie vers la page qui donne tous les détails. Pour ajouter votre lecteur, commencez par [Installation et premier lecteur](installation.md).

| Je veux… | Partie |
| --- | --- |
| Comprendre la tuile | [La tuile en un coup d'œil](#la-tuile-en-un-coup-dœil) |
| Changer sa taille | [Taille de la tuile et mini-tuile](#taille-de-la-tuile-et-mini-tuile) |
| Lancer de la musique | [Écouter](#écouter) |
| Trouver un album ou un titre | [Chercher](#chercher) |
| Retrouver mes titres | [Favoris](#favoris) et [Playlists du lecteur](#playlists-du-lecteur) |
| Savoir ce qui n'est pas possible | [Limites de chaque service](#limites-de-chaque-service) |
| Changer d'entrée ou de sortie | [Entrées et sorties](#entrées-et-sorties) |
| Régler l'écran | [Écran du lecteur](#écran-du-lecteur) |
| Régler le son | [Réglages audio](#réglages-audio) |
| Changer l'apparence | [Templates](#templates) |

## La tuile en un coup d'œil

![La tuile et ses repères](images/tuile-reperes.jpg)

| Zone | Repères | À quoi elle sert |
| --- | --- | --- |
| Barre du haut | 1 à 9 | **Régler le lecteur** : marche, réglages, écran, entrée, sortie |
| Milieu | 10 à 20 | **Écouter** : titre, lecture, volume, listes et services |
| Barre du bas | 21 à 24 | **S'informer** : traitements du son, format de sortie, réveil |

Chaque repère est expliqué dans [La tuile](tuile.md#la-barre-du-haut).

Sur ordinateur, laissez la souris sur un bouton pour lire ce qu'il fait. Sur téléphone, activez [Infobulles au doigt](equipement.md#mobile-et-plein-écran).

Cette description vaut pour les [templates](templates.md). L'affichage « Standard Jeedom » montre les commandes habituelles de Jeedom, avec des boutons qui ouvrent les mêmes fenêtres.

## Taille de la tuile et mini-tuile

Pour changer la taille, passez le dashboard en mode édition, puis tirez le coin de la tuile. Elle se réorganise toute seule :

![La même tuile à plusieurs tailles](images/tuile-tailles.jpg)

- **Moins large** : les textes des boutons disparaissent, il reste les icônes. Puis les zones passent l'une sous l'autre.
- **Moins haute** : les commandes passent sur une ligne, puis les éléments s'effacent un par un.
- **Toujours visibles** : le titre, la lecture et le volume.
- **Agrandie** : tout revient.

La **mini-tuile** ne garde que l'essentiel. Vous la choisissez dans la page de l'équipement, **Format de la tuile** : pour tous les écrans, sur téléphone, ou sur les petits écrans.

![Mini-tuile](images/tuile-mini.jpg)

Le bouton plein écran (repère 9) montre toujours la tuile entière.

## Écouter

| Je veux écouter… | Bouton | Ensuite |
| --- | --- | --- |
| Un titre écouté récemment | Streaming | Touchez-le dans l'historique |
| Qobuz, Apple Music, Deezer, SoundCloud… | Streaming | Touchez le service, puis [cherchez](#chercher) |
| Mes fichiers, un NAS | Ma musique | Cherchez, ou ouvrez un dossier |
| D'autres albums du même artiste | Albums | Choisissez un album |
| Une radio | Radio | Touchez une station |
| Un podcast | Podcasts | Touchez le podcast, puis un épisode |
| La musique de mon téléphone | Connect, ou l'entrée Bluetooth | Lancez la musique sur le téléphone |
| Une application du lecteur | Apps | Choisissez la musique sur l'écran du lecteur |

Un bouton absent ? Son service est peut-être caché : voir [Activer les services](services.md).

**Pendant l'écoute**

- **À suivre** montre les titres suivants. Touchez-en un pour y aller.
- La **barre de temps** se clique, ou se glisse en gardant l'appui.
- Le **mode de lecture** (repère 17) répète tout, répète le titre ou joue dans le désordre.
- **Paroles** (repère 12) les fait défiler, quand le titre en a.
- Un clic au centre du **bouton de volume** coupe le son. Un clic sur son contour va à ce niveau, 75 % au plus.

## Chercher

1. Touchez **Streaming**, puis le service.
2. Choisissez **Albums**, **Artistes**, **Titres** ou **Playlists**.
3. Tapez votre recherche. Pour SoundCloud et les playlists de Qobuz et d'Apple Music, validez avec Entrée.
4. Touchez un artiste pour voir ses albums, un album pour voir ses titres, un titre ou une playlist pour les lancer.

![Fenêtre de recherche](images/recherche.jpg)

Au bout d'un titre, le **cœur** le met en favori et le **+** l'ajoute à une playlist du lecteur, sans le lancer.

**À savoir**

- La première fois, lancez un titre du service depuis l'application Eversolo. Le plugin sait ensuite lancer les autres. C'est nécessaire pour Qobuz, Deezer, TIDAL et HIGHRESAUDIO.
- La recherche porte sur les catalogues publics, pas sur les playlists de votre compte.
- SoundCloud et certaines playlists demandent une [clé Tavily](musique.md#clé-de-recherche-tavily), facultative.

Pour vos fichiers, la recherche est dans **Ma musique** : titres, albums, artistes, compositeurs. Les radios et les podcasts ont la leur dans leur fenêtre.

## Favoris

Touchez le **cœur** à côté du titre en cours. Retouchez-le pour l'enlever. Le bouton **Favoris** ouvre la liste, avec un onglet par service.

![Fenêtre Favoris](images/favoris.jpg)

Il y a deux sortes de favoris :

| Sorte | Quoi | Où c'est gardé |
| --- | --- | --- |
| Favoris du plugin | Les titres de streaming | Dans Jeedom, 1 000 titres au plus par lecteur |
| Favoris du lecteur | Les titres de vos fichiers, les stations de radio, les podcasts, et les albums, artistes ou playlists ajoutés sur son écran | Dans le lecteur |

- Les favoris du plugin **ne changent rien** sur votre compte Qobuz, Apple Music ou autre. L'application Eversolo ne les voit pas.
- Ils sont dans la [sauvegarde du plugin](sauvegarde.md).
- Modifier les favoris du lecteur demande l'accès « Playlists et écran », voir [Niveaux d'accès](#niveaux-daccès).
- Une station se met en favori avec l'**étoile** de la fenêtre Radios. Une playlist ou un album de streaming s'ajoute sur l'écran du lecteur.

Tous les détails : [Favoris](musique.md#favoris).

## Playlists du lecteur

Ce sont les playlists rangées dans le lecteur, les mêmes que dans l'application Eversolo.

![Fenêtre Playlists](images/playlists.jpg)

| Je veux… | Comment |
| --- | --- |
| Lancer une playlist | Bouton **Playlists**, puis touchez son nom |
| Voir ses titres | Touchez le bouton rond, à droite de la playlist |
| Ajouter le titre en cours | Bouton **liste**, à côté du cœur |
| Ajouter un titre trouvé, ou de « À suivre » | **+** au bout du titre |
| Créer une playlist | Dans la même fenêtre, **Nouvelle playlist de l'appareil…** |
| Retirer un titre | Ouvrez la playlist, puis touchez la corbeille du titre. Le fichier n'est pas effacé |
| Renommer ou supprimer une playlist | Dans l'application Eversolo |

Il faut l'accès « Playlists et écran » pour les modifier. Les titres d'Amazon Music et de SoundCloud ne peuvent pas y entrer : le lecteur les refuse.

## Limites de chaque service

| Service | Ce qui marche | Ce qui ne marche pas |
| --- | --- | --- |
| Qobuz | Recherche, albums, titres, playlists | Quelques albums sont refusés par le lecteur. Playlists : avec la clé Tavily |
| Apple Music | Recherche, albums, titres, playlists | Playlists : avec la clé Tavily |
| Deezer | Recherche, albums, titres, playlists | |
| SoundCloud | Recherche, titres et playlists, avec la clé Tavily | Ajout à une playlist du lecteur. Liens privés |
| **Amazon Music** | Relancer un titre de l'historique ou des favoris. Lancer une playlist ou un album mis en favori sur l'écran du lecteur | Recherche, choix d'un album, ajout à une playlist du lecteur |
| TIDAL, HIGHRESAUDIO | Recherche, titres. Albums avec la clé Tavily | Playlists. Jamais essayés avec un compte |
| Autres services de streaming | Rien de plus que leur nom | Recherche et lancement |
| Connect et AirPlay | Titre en cours quand le lecteur le donne, volume | Lecture, pause et choix du titre : sur le téléphone |
| Apps | Ouvrir l'application, lecture, pause, suivant | Choix de la musique : sur l'écran du lecteur |
| Entrées optique, coaxiale, USB… | Volume et réglages | Titre et commandes de lecture : sur l'appareil branché |

**Pourquoi Amazon Music est-il si limité ?** Son application parle directement au service, sans passer par le lecteur. Chaque titre demande une autorisation que le plugin ne peut pas créer. Deux solutions :

- ouvrez Amazon Music par le bouton **Apps** et choisissez la musique sur l'écran du lecteur, ou avec la [recopie](#écran-du-lecteur) ;
- mettez vos albums et playlists Amazon en favoris sur l'écran du lecteur : vous les lancerez ensuite depuis la fenêtre **Favoris**.

Voir aussi [Ce qui a été essayé](essais.md).

## Entrées et sorties

Touchez **Entrée** (repère 7) ou **Sortie** (repère 8), puis la prise voulue. Le changement est immédiat, et l'icône de la tuile prend le dessin de la prise.

![Choix de l'entrée](images/entrees.jpg)

![Choix de la sortie](images/sorties.jpg)

- La liste vient de votre lecteur : elle change d'un modèle à l'autre.
- Pour revenir au streaming ou à vos fichiers, choisissez **Lecteur interne**.
- Pour cacher une entrée qui ne sert pas : **Réglages avancés**, onglet **Entrées**.
- Avant de changer de sortie, baissez le volume : le niveau peut être différent d'une sortie à l'autre.
- Dans un scénario, utilisez les commandes « Choisir la source » et « Choisir la sortie », voir [Commandes](commandes.md).

## Écran du lecteur

L'**ampoule** (repère 5) allume ou éteint l'écran. Le bouton **Écran** (repère 6) ouvre tous les réglages :

![Fenêtre Écran du lecteur](images/fenetre-ecran.jpg)

- choisir ce qu'il montre : pochette, VU-mètres, spectre ou accueil, et le style ;
- régler la luminosité, et la couleur ou le thème de la molette ;
- régler l'écran de veille ;
- voir l'écran en direct dans Jeedom et le toucher à distance. La recopie est à [activer une fois](ecran.md#activer-la-recopie).

Il faut l'accès « Playlists et écran ». Tous les détails : [L'écran du lecteur](ecran.md).

## Réglages audio

Le bouton **Réglages avancés** (repère 3) ouvre le DSP, l'égaliseur, le style sonore, le caisson, les sorties, les entrées et la qualité de streaming.

![Fenêtre Réglages avancés](images/reglages-dsp.jpg)

### Niveaux d'accès

Au départ, le plugin lit les réglages sans rien changer. Vous choisissez jusqu'où il peut aller : page de l'équipement, **Accès aux réglages**, puis **Sauvegarder**.

| Niveau | Pour qui | Ce qui devient possible |
| --- | --- | --- |
| 1. Lecture seule | Écouter | Musique, volume, entrée, sortie, favoris du plugin |
| 2. Playlists et écran | Tous les jours | + playlists et favoris du lecteur, écran et molette |
| 3. Autoriser la modification (sécurisé) | Mode avancé | + DSP, égaliseur, style sonore, options des entrées et des sorties |
| 4. Autorise toutes les modifications (dangereux) | Mode expert | + protection, limite et transfert du volume, suppression d'un profil |

> ⚠️ **Attention au niveau 4.** Une mauvaise valeur peut abîmer vos enceintes ou votre audition. Baissez le volume, changez un réglage à la fois, puis revenez au niveau 3.

À tous les niveaux, le plugin ne remet jamais le lecteur à zéro d'usine.

### Changer un réglage

1. Ouvrez **Réglages avancés**, puis l'onglet voulu.
2. Cliquez sur **Modifier**.
3. Changez la valeur. Elle part tout de suite vers le lecteur, puis elle est relue.
4. Cliquez sur **Terminer**. Il n'y a rien d'autre à valider.

### Régler un profil sans risque

Pour un profil DSP ou d'égaliseur, **Régler…** ouvre les courbes. Le son ne change pas encore.

1. Bougez les curseurs : seule la courbe d'aperçu bouge.
2. **Essayer** : le lecteur joue votre réglage.
3. **Garder** ou **Revenir en arrière**.
4. **Enregistrer** écrit le réglage dans le profil.

Fermer la fenêtre sans enregistrer remet le son d'avant. Tous les détails : [Réglages avancés](reglages-avances.md).

### Lire la barre du bas

La barre du bas dit ce qui agit sur le son en ce moment. **DSP**, **Equ**, **Style** et **Caisson** sont colorés quand ils sont actifs, éteints sinon. À droite, le format indiqué est celui qui sort vraiment du lecteur : il peut être différent du format du titre.

## Templates

Page de l'équipement, **Affichage de la tuile**, choisissez **Templates avancés**, puis un des dix templates.

![Les dix templates](images/templates.jpg)

- Sur la tuile, les **flèches** à côté du nom (repère 4) passent d'un template à l'autre, sans recharger la page.
- Le **point** entre les flèches bascule entre clair et sombre.
- L'**afficheur** (repère 22) est décoratif, ou synchronisé sur la musique, selon votre choix.
- Vos propres couleurs : [Créer son template avec l'éditeur](editeur-de-templates.md).

## Et aussi

| Sujet | Page |
| --- | --- |
| Se réveiller en musique | [Réveil progressif](reveil.md) |
| Fondu entre les titres | [Fondu de volume](equipement.md#fondu-de-volume) |
| Automatiser | [Commandes et scénarios](commandes.md) |
| Sauvegarder ses réglages | [Sauvegarde et maintenance](sauvegarde.md) |
| Un problème | [Dépannage](depannage.md) |
