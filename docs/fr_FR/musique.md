# La musique

Chaque source a sa fenêtre, ouverte par un bouton de la tuile. Les gestes sont les mêmes partout :

| Geste | Effet |
| --- | --- |
| Toucher une ligne de titre | Lance le titre |
| ▶ sur un album ou une playlist | Lance l'ensemble |
| Cœur | Ajoute aux favoris, ou retire, sans lancer |
| + | Ajoute à une playlist de l'appareil, sans lancer |

Le « + » n'apparaît pas si « Accès aux réglages » est sur « Lecture seule ». Il est grisé pour Amazon Music et SoundCloud : le lecteur n'accepte pas ces titres dans ses playlists.

## Services de streaming

Le bouton **Streaming** montre les services du lecteur. Ceux qui n'ont pas de compte sont grisés : le compte se règle dans l'application Eversolo. Pour choisir ceux qui apparaissent, voir [Activer les services](services.md).

![Fenêtre Streaming](images/streaming.jpg)

Dessous, l'**historique du lecteur** a deux onglets : « Récemment écoutés » (200 titres au plus) et « Files de lecture ». Toucher un titre le relance.

### Ce que permet chaque service

| Service | Recherche | Lancer un album | Playlists du service | Condition |
| --- | --- | --- | --- | --- |
| Apple Music | Oui | Oui | Avec la clé Tavily | Compte sur le lecteur |
| Deezer | Oui | Oui | Oui | Un titre déjà joué une fois |
| Qobuz | Oui | En partie ; presque tous avec la clé | Avec la clé Tavily | Un titre déjà joué une fois |
| TIDAL, HIGHRESAUDIO | Oui | Avec la clé Tavily | Non | Un titre déjà joué une fois |
| SoundCloud | Avec la clé Tavily | Titres et playlists | Avec la clé Tavily | Compte sur le lecteur |
| Amazon Music | Non | Non | Non | Relance depuis l'historique et les favoris |

« Un titre déjà joué une fois » : lancez un titre du service depuis l'application Eversolo. Le plugin sait ensuite comment lancer les autres.

TIDAL et HIGHRESAUDIO n'ont pas été essayés avec un vrai compte. Voir [Ce qui a été essayé](essais.md).

### Chercher

1. Touchez le service dans la fenêtre « Streaming ».
2. Choisissez Albums, Artistes, Titres ou Playlists.
3. Tapez votre recherche. Pour SoundCloud et les playlists par Tavily, validez avec Entrée.

![Fenêtre de recherche](images/recherche.jpg)

- Toucher un artiste montre ses albums. Toucher un album montre ses titres.
- La recherche utilise les catalogues publics. Vos playlists et votre bibliothèque personnelles n'y sont pas.
- Pour Qobuz, le catalogue affiché est celui de Deezer. Si un album n'est pas trouvé sur Qobuz, la fenêtre le dit.
- Au lancement d'une playlist, un autre titre peut s'entendre un court instant.
- Pour SoundCloud, vous pouvez coller un lien public. Les liens privés sont refusés.

### Clé de recherche Tavily

Certains services n'ont pas de recherche ouverte aux plugins. Jeedom passe alors par le moteur de recherche Tavily, avec votre propre clé. Elle est facultative.

1. Créez un compte sur [app.tavily.com](https://app.tavily.com) et copiez la clé. Elle commence par `tvly-`. Vérifiez sur ce site le nombre de recherches gratuites.
2. Configuration du plugin, section **Paramètres** : collez la clé, puis cliquez sur **Tester la clé**.

Jeedom garde la clé chiffrée et ne l'affiche plus. **Retirer la clé** l'efface. Conservez-la ailleurs : elle n'est pas dans les sauvegardes du plugin.

La même recherche, refaite dans l'heure, ne compte pas deux fois.

## Albums de l'artiste

Le bouton **Albums** montre les albums de l'artiste en cours. Il y a un onglet pour la bibliothèque et un par service.

![Fenêtre Albums de l'artiste](images/albums.jpg)

- **Albums**, **EP et singles** : triés par « Les plus écoutés » ou « Récents ».
- **Artistes proches** : toucher un artiste montre ses albums.
- **Qobuz** : les albums non trouvés sont repliés en bas. Avec la clé, **Chercher avec Tavily** en cherche 10 au plus par appui.

La recherche se fait à l'ouverture de la fenêtre, jamais en tâche de fond.

## Ma musique

La bibliothèque du lecteur : disques et NAS.

| Onglet | Contenu |
| --- | --- |
| Recherche | Titres, albums, artistes, compositeurs. Deux caractères au moins |
| Dossiers | Les dossiers tels que le lecteur les voit |
| Ajoutés récemment | Les derniers ajouts |
| Historique | Les fichiers écoutés et les files de lecture |

Toucher un titre lance aussi la suite de son album ou de son dossier. Le plugin ne lit jamais les accès de votre NAS.

## À suivre

La file de lecture. Toucher un titre le lance. Un bouton en bas ajoute la suite de la liste.

![Fenêtre À suivre](images/a-suivre.jpg)

## Favoris

La fenêtre a un onglet par service, puis un onglet « Bibliothèque ».

| Origine | Où est gardé le favori |
| --- | --- |
| Titre d'un service de streaming | Dans Jeedom, 1 000 titres au plus par lecteur |
| Playlist, album ou artiste d'un service | Dans le lecteur, ajouté sur son écran |
| Titre de la bibliothèque | Dans le lecteur |
| Station de radio | Dans le lecteur, par l'étoile de la fenêtre « Radios » |
| Podcast | Dans le lecteur, par l'abonnement |

- Rien n'est ajouté à votre compte de streaming.
- Un favori plus pâle ne se lance que sur l'écran du lecteur.
- **Apple Music** : le bouton « liste » recopie une playlist ou un album entier dans une playlist de l'appareil. Restez sur la page jusqu'au message de fin.
- **Amazon Music** : un titre seul ne se lance pas. Mettez une playlist ou un album Amazon dans les favoris de l'appareil : il sert de point de départ. Un titre peut tout de même être refusé ; un message le dit.

## Playlists de l'appareil

Ce sont les playlists rangées dans le lecteur.

- Toucher une playlist la lance. Le bouton à sa droite montre ses titres.
- La corbeille retire un titre de la playlist, après une question. Le fichier reste dans la bibliothèque.
- « Nouvelle playlist de l'appareil… » en crée une avec le titre choisi.

Pour ajouter un titre Qobuz, TIDAL ou HIGHRESAUDIO trouvé par une recherche, le plugin crée quelques secondes une playlist « Jeedom (provisoire) », puis la supprime. Il ne supprime jamais une autre playlist.

## Radios

![Fenêtre Radios](images/radios.jpg)

| Service | Ce qu'il propose |
| --- | --- |
| Internet Radio | Favoris, Locales, Top, Récentes, filtres par pays et par style, recherche |
| Laut.fm | Favoris, Genres, Récentes, recherche |
| Radio Paradise, Hotmix, BBC Radio | Liste des stations et recherche |
| Calm Radio | Selon le compte réglé sur le lecteur |

- Toucher une station la lance. L'étoile l'ajoute aux favoris du lecteur.
- Une station grisée avec ⚠ utilise le format HLS. Sur le DMP-A10 (firmware 1.6.15), elle peut bloquer le lecteur. Voir [Dépannage](depannage.md#le-lecteur-ne-donne-plus-son-état).

## Podcasts

Onglets Top, Recherche, Abonnements, Récents et Historique, avec des filtres par langue et par catégorie. Toucher un podcast montre ses épisodes. L'étoile abonne le lecteur.

**Spreaker** a son propre choix en haut de la fenêtre, s'il est réglé sur le lecteur.

Jeedom lit la liste des épisodes : il doit avoir accès à Internet.

## Paroles et karaoké

Le bouton **Paroles** ouvre les paroles, qui défilent avec la musique. Le lecteur les fournit pour Qobuz, Apple Music et Amazon Music, quand le titre en a.

![Fenêtre Paroles](images/paroles.jpg)

- **Chercher les paroles** interroge le service d'Eversolo. **Enregistrer sur le lecteur** les garde, si « Accès aux réglages » autorise la modification.
- **Paroles de secours** : l'option LRCLIB cherche sur [lrclib.net](https://lrclib.net) quand le lecteur n'a rien. Elle marche aussi en Bluetooth. Si la version du titre n'est pas reconnue, les paroles restent en texte simple.
- **Mode contrôle karaoké** : une ligne de commande au-dessus des paroles.

Voir [les options des paroles](equipement.md#paroles).

## Connect et Apps

- **Connect** (AirPlay, Spotify Connect, Qobuz Connect, TIDAL Connect, Roon Ready, DLNA…) prépare le lecteur. Choisissez ensuite le lecteur dans votre téléphone, qui commande la musique. **Revenir au lecteur** quitte ce mode.
- **Apps** ouvre une application sur l'écran du lecteur. La tuile montre son titre et le commande. Le choix d'un album se fait sur l'écran du lecteur.

Une application ne reprend pas tout de suite après une pause : le plugin relance le titre, puis revient au même endroit.
