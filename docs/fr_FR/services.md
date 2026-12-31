# Activer les services

Trois réglages décident de ce que montre la tuile. Ils se font dans cet ordre.

| Ordre | Où | Ce que vous y faites |
| --- | --- | --- |
| 1 | Application Eversolo ou écran du lecteur | Connecter vos comptes : Qobuz, Apple Music, Deezer… |
| 2 | Application Eversolo | Cocher les services à montrer sur le lecteur |
| 3 | Jeedom, page de l'équipement | Choisir ceux qui apparaissent sur la tuile |

Le plugin ne demande jamais vos mots de passe de streaming. Il ne change rien dans l'application Eversolo.

## Choisir les services de la tuile

1. Page de l'équipement, section **Services et radios**.
2. Cliquez sur **Choisir les services…**. Un nouvel équipement doit d'abord être enregistré.
3. Cliquez sur un service : la coche verte l'affiche, le rond rouge barré le cache.
4. Fermez la fenêtre. Chaque choix est déjà enregistré.

![Services affichés sur la tuile](images/services.jpg)

- **Tout** et **Aucun** changent une liste entière.
- **Relire** interroge le lecteur, par exemple après un changement dans l'application Eversolo.
- **Décochés dans l'appli Eversolo** : ces services ne peuvent pas être affichés. Cochez-les d'abord dans l'application, puis cliquez sur **Relire**.
- **Non installées sur le lecteur** : ces applications s'installent depuis le lecteur.

## Les six listes

| Liste | Bouton de la tuile | Contenu | Au départ |
| --- | --- | --- | --- |
| Streaming | Streaming | Qobuz, Apple Music, Deezer, SoundCloud… | Affiché |
| Radios | Radio | Internet Radio, Laut.fm, Radio Paradise, Hotmix… | Affiché |
| Podcasts | Podcasts | Podcast, Spreaker | Affiché |
| Applications | Apps | Applications Android du lecteur | Affiché |
| Connect | Connect | AirPlay, Spotify Connect, Qobuz Connect, TIDAL Connect, Roon Ready, DLNA, Squeezelite, NAA | Caché |
| Cloud | Cloud | UPnP, WebDAV, Dropbox, Emby, Jellyfin, Plex, JRiver, Navidrome | Caché |

Un bouton disparaît de la tuile quand sa liste n'a plus rien d'affiché. Quand il ne reste qu'un élément dans Apps, Connect ou Cloud, le bouton prend son nom.

## Ce que fait chaque type de service

| Type | Depuis Jeedom |
| --- | --- |
| Streaming | Chercher et lancer, selon le service. Voir [Ce que permet chaque service](musique.md#ce-que-permet-chaque-service) |
| Radios, podcasts | Parcourir, chercher, lancer, garder en favori |
| Applications | Ouvrir l'application sur l'écran du lecteur. La musique se choisit ensuite sur le lecteur |
| Connect | Voir les récepteurs. La musique part du téléphone ou de l'ordinateur |
| Cloud | Voir les serveurs. Le lecteur n'offre pas de moyen connu de les ouvrir à distance |

## Services qui demandent un réglage de plus

| Service | Réglage |
| --- | --- |
| Qobuz, Deezer, TIDAL, HIGHRESAUDIO | Lancer une fois un titre du service depuis l'application Eversolo |
| SoundCloud, certaines playlists | Une [clé de recherche Tavily](musique.md#clé-de-recherche-tavily) |
| Paroles de secours | Activer LRCLIB dans la [page de l'équipement](equipement.md#paroles) |
| Radios HLS | Choisir de les montrer ou non avec [Radios à risque](equipement.md#services-et-radios) |

## Un service manque ou reste gris

| Ce que vous voyez | Raison | Solution |
| --- | --- | --- |
| Service gris sur la tuile | Aucun compte sur le lecteur | Connectez le compte dans l'application Eversolo |
| Service absent de la fenêtre | Décoché dans l'application Eversolo | Cochez-le, puis **Relire** |
| « Lecteur injoignable : dernières listes connues. » | Lecteur éteint ou hors du réseau | Allumez-le, puis **Relire** |
| Bouton absent de la tuile | Toute la liste est cachée | Affichez au moins un élément |

Tous les services n'ont pas été essayés : voir [Ce qui a été essayé](essais.md).
