# Ce qui a été essayé

Cette page dit sur quoi le plugin a été développé et essayé, et ce qui ne l'a pas été. Une fonction « non essayée » peut marcher : personne ne l'a encore vérifié sur un vrai lecteur.

## Matériel et logiciels des essais

| Élément | Essayé | Non essayé |
| --- | --- | --- |
| Lecteur | DMP-A10, firmwares 1.6.15 et 1.6.40 | Tous les autres [modèles](index.md#modèles-pris-en-charge) |
| Jeedom | 4.6.2, sur Debian 12 | Autres anciennes versions, ni garanties ni prises en charge |
| Ordinateur | Mac, avec Safari, Chrome et Firefox | Windows, Linux |
| Téléphone | iPhone | Android |

## Services de streaming

| Service | État | Détail |
| --- | --- | --- |
| Qobuz | Essayé | Recherche, albums, playlists. Quelques albums sont refusés par le lecteur |
| Apple Music | Essayé | Recherche, albums, playlists |
| Deezer | Essayé | Recherche, albums, playlists |
| SoundCloud | Essayé | Recherche avec la clé Tavily, titres et playlists |
| Amazon Music | En partie | Relance d'un titre déjà joué. Ni recherche, ni choix d'album |
| TIDAL, HIGHRESAUDIO | Non essayé | Écrits sans compte pour les vérifier |
| IDAGIO, KKBOX, Presto Music | Non essayé | Affichés seulement : ni recherche, ni lancement |

## Radios et podcasts

| Service | État | Détail |
| --- | --- | --- |
| Internet Radio, Laut.fm, Radio Paradise, Hotmix, BBC Radio | Essayé | Liste, lancement, favoris selon le service |
| Podcast, Spreaker | Essayé | Top, recherche, épisodes |
| Onglets Abonnements, Récents et Historique des podcasts | En partie | Essais incomplets |
| Calm Radio, TuneIn | Non essayé | Pas de compte |

## Connect, Bluetooth et applications

| Source | État | Détail |
| --- | --- | --- |
| Bluetooth | Essayé | Titre, artiste, album, format, boutons. Pochette et durée par Deezer |
| AirPlay | Essayé | Titre, artiste, pochette et temps. Pause, suivant et précédent se font sur le téléphone |
| Qobuz Connect | Test à venir | Le récepteur est affiché. Lecture, titre et pochette à vérifier |
| Spotify Connect, TIDAL Connect | Non essayé | Le récepteur est affiché. Titre et pochette non vérifiés |
| Roon Ready, DLNA, Squeezelite, NAA | Non essayé | Le récepteur est affiché, sans essai de lecture |
| Apps : Apple Music, Amazon Music | En partie | Ouverture, titre, pochette, boutons. « À suivre » d'Amazon Music est inexact |
| Autres applications Android | Non essayé | Spotify, Audials, Napster, BBC Sounds… L'ouverture utilise la même commande |
| Cloud : UPnP, WebDAV, Dropbox, Emby, Jellyfin, Plex, JRiver, Navidrome | Non essayé | Affichés seulement. Aucun moyen connu de les ouvrir à distance |

## Musique locale et entrées

| Fonction | État | Détail |
| --- | --- | --- |
| Bibliothèque du lecteur, dossiers d'un NAS | Essayé | Albums, artistes, dossiers, favoris, playlists de l'appareil |
| USB, optique, coaxiale, ARC, RCA, XLR | En partie | Choix de l'entrée, image et nom. Le lecteur ne donne pas le titre |
| Lecteur CD | Non essayé | Aucun lecteur branché pendant les essais |

## Réglages et fonctions

| Fonction | État | Détail |
| --- | --- | --- |
| Lecture, volume, sorties, écran, molette, écran de veille | Essayé | |
| Recopie de l'écran | Essayé | |
| DSP, égaliseur, style sonore | Essayé | |
| Cinq filtres de profil DSP : 1STLPF, 1STHPF, 1STSHL, 1STSHH, 1STAPF | Non essayé | Codes déduits des autres filtres |
| Réveil progressif, lecteur allumé | Essayé | Scénario, playlist, montée du volume |
| Réveil progressif, lecteur éteint | Non essayé | |
| Allumage secondaire en Wi-Fi | Non essayé | |
| Paroles du lecteur et LRCLIB, karaoké | Essayé | |
| Templates, éditeur, import et export | Essayé | |
| Sauvegarde, restauration, nettoyage | Essayé | |

## Vous pouvez aider

Vous avez un autre modèle, un compte TIDAL ou un téléphone Android ? Utilisez le formulaire « Partager un essai », voir [Signaler un problème](signaler-un-probleme.md#où-lenvoyer). Dites ce qui marche et ce qui ne marche pas. Joignez le [fichier de diagnostic](depannage.md#fichier-de-diagnostic), et indiquez le modèle, le firmware et la version de Jeedom.

La suite prévue est dans la [Feuille de route](feuille-de-route.md).
