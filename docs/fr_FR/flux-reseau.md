# Flux réseau et données

Cette page dit avec qui le plugin communique, quand, et ce qu'il envoie. Le pilotage du lecteur reste dans votre réseau local. Internet ne sert qu'aux recherches, aux pochettes, aux podcasts et aux paroles.

## Vue d'ensemble

```mermaid
flowchart LR
  subgraph N["Votre réseau local"]
    U["Navigateur, téléphone<br>ou application Jeedom"]
    J["Jeedom<br>et le plugin"]
    L["Lecteur Eversolo"]
    X["NAS"]
  end
  W[("Catalogues, paroles<br>et images")]
  S[("Services de streaming,<br>radios, podcasts")]
  U -->|"pages, tuile et boutons"| J
  J -->|"état du lecteur, chaque seconde<br>TCP 9529"| L
  J -->|"commandes<br>TCP 9529"| L
  J -->|"allumage par réveil réseau<br>UDP 9 et 7"| L
  J -->|"SCAN du réseau<br>UDP 1900, TCP 9529"| L
  U -.->|"recopie de l'écran, si activée<br>TCP 9599"| L
  J -->|"HTTPS, voir le schéma suivant"| W
  X -->|"musique"| L
  S -->|"musique"| L
  classDef jeedom fill:#e3f2e6,stroke:#3b7d4f,color:#173a22
  classDef lecteur fill:#dfeaf7,stroke:#3a6ea5,color:#12304f
  classDef autre fill:#ffffff,stroke:#555555,color:#222222
  class J jeedom
  class L lecteur
  class U,X,W,S autre
```

La musique ne passe jamais par Jeedom : le lecteur la reçoit directement du service, de la radio ou du NAS.

## Dans votre réseau

| De | Vers | Port | Quand | À quoi ça sert |
| --- | --- | --- | --- | --- |
| Jeedom (démon) | Lecteur | 9529, TCP | À chaque relevé : toutes les secondes par défaut, toutes les 3 secondes quand la lecture est arrêtée depuis 5 minutes | Lire l'état : titre, volume, entrée, sortie, écran |
| Jeedom (démon des niveaux) | Lecteur | 9529, TCP | Environ 3 fois par seconde, si le vumètre est « synchronisé », pendant la musique et tuile visible | Lire les niveaux ou le spectre |
| Jeedom | Lecteur | 9529, TCP | Quand vous touchez un bouton ou qu'un scénario agit | Envoyer une commande |
| Jeedom | Tout le réseau | 9 et 7, UDP | Commande « Allumer » | Réveil réseau, avec l'adresse MAC du lecteur |
| Jeedom | Tout le réseau | 1900, UDP | Bouton « SCAN » | Chercher les lecteurs |
| Jeedom | Chaque adresse du sous-réseau | 9529, TCP | Bouton « SCAN » | Reconnaître un lecteur Eversolo |
| Navigateur | Lecteur | 9599, TCP | Recopie de l'écran ouverte | Recevoir l'image et envoyer le toucher |

La recopie de l'écran est le seul échange direct entre votre navigateur et le lecteur. Elle ne marche donc pas à distance.

## Vers Internet

Ces demandes partent de Jeedom, sauf deux images que votre navigateur lit directement : la pochette du titre de streaming en cours, et les logos des stations dans la fenêtre « Radios ». Aucune ne contient l'identifiant ou le mot de passe d'un service de streaming.

Le schéma montre chaque appel : à gauche ce qui le déclenche, au milieu ce qui est envoyé, à droite le site joint.

- **Vert** : sans clé ni option, quand vous ouvrez la fenêtre ou quand une image s'affiche.
- **Orange** : seulement avec votre clé Tavily.
- **Violet** : seulement si vous activez l'option.

```mermaid
flowchart LR
  subgraph F1["Vous ouvrez une fenêtre ou lancez une recherche"]
    A["Recherche Deezer, Qobuz,<br>TIDAL, HIGHRESAUDIO"]
    B["Albums de l'artiste"]
    C["Recherche Apple Music"]
    D["Podcasts, onglet Spreaker"]
    E["Radios, onglet Laut.fm"]
    F["Épisodes d'un podcast"]
  end
  subgraph F2["Avec votre clé Tavily"]
    G["Recherche SoundCloud"]
    H["Playlists Qobuz<br>et Apple Music"]
    I["Albums Qobuz, TIDAL<br>et HIGHRESAUDIO à retrouver"]
  end
  subgraph F3["Option à activer, sur Non au départ"]
    J["Pochette et durée<br>en Bluetooth"]
    K["Paroles de secours"]
  end
  subgraph F4["Affichage"]
    L["Pochettes et logos des listes"]
    M["Pochette du titre en cours,<br>logos des stations de radio"]
  end
  A -->|mots cherchés| DZ[("Deezer<br>api.deezer.com")]
  B -->|nom de l'artiste| DZ
  B -->|nom de l'artiste| AP[("Apple<br>itunes.apple.com")]
  C -->|mots cherchés| AP
  D -->|mots cherchés, catégorie| SP[("Spreaker<br>api.spreaker.com")]
  E -->|genre, mots cherchés| LF[("Laut.fm<br>api.laut.fm")]
  F -->|adresse du flux public| PO[("Site du podcast")]
  G -->|mots cherchés, clé| TV[("Tavily<br>api.tavily.com")]
  G -->|adresse publique du titre| SC[("SoundCloud<br>soundcloud.com/oembed")]
  H -->|mots cherchés, clé| TV
  I -->|album et artiste, clé| TV
  J -->|titre et artiste| DZ
  K -->|titre, artiste, album, durée| LR[("LRCLIB<br>lrclib.net")]
  L -->|adresse de l'image| IM[("Sites d'images : Qobuz, Apple, Deezer,<br>Amazon, TIDAL, SoundCloud, Eversolo,<br>Laut.fm, Radio Paradise, TuneIn")]
  M -.->|"image demandée par<br>votre navigateur"| RA[("Site du service<br>ou de la radio")]
  classDef libre fill:#e3f2e6,stroke:#3b7d4f,color:#173a22
  classDef cle fill:#fdebd3,stroke:#b8741a,color:#4a2d05
  classDef option fill:#ece4f7,stroke:#7351a8,color:#2f1c50
  classDef site fill:#ffffff,stroke:#555555,color:#222222
  class A,B,C,D,E,F,L,M libre
  class G,H,I cle
  class J,K option
  class DZ,AP,SP,LF,PO,TV,SC,LR,IM,RA site
```

| Site | Quand | Ce qui est envoyé |
| --- | --- | --- |
| api.deezer.com | Recherches, « Albums de l'artiste », ajouts depuis ces fenêtres | Les mots cherchés ou l'artiste en cours |
| api.deezer.com | Titre en Bluetooth, si l'option est activée | Le titre et l'artiste reçus du téléphone |
| itunes.apple.com | Recherche et albums Apple Music | Les mots cherchés ou le numéro de l'album |
| api.tavily.com | Recherche SoundCloud, playlists Qobuz et Apple Music, albums sans numéro connu | Les mots cherchés et votre clé |
| soundcloud.com | Résultats SoundCloud | L'adresse publique du titre |
| api.spreaker.com | Onglet Spreaker | Les mots cherchés ou l'émission choisie |
| api.laut.fm | Laut.fm dans « Radios » | Le genre ou les mots cherchés |
| lrclib.net | Fenêtre « Paroles », si l'option est activée | Le titre, l'artiste, l'album et la durée |
| Site du podcast | Ouverture d'un podcast | Rien de personnel : le flux public est lu |
| Site du service ou de la radio | Titre de streaming en cours, liste des stations | L'adresse de l'image, demandée par votre navigateur |
| Sites d'images des services | Affichage d'une pochette ou d'un logo | L'adresse de l'image |

Sans clé Tavily et avec les options Bluetooth et LRCLIB sur « Non », il ne reste que les recherches que vous lancez, les podcasts et les images.

## Ce que Jeedom garde

| Donnée | Où | Combien de temps |
| --- | --- | --- |
| Options de l'équipement | Base de Jeedom | Jusqu'à la suppression de l'équipement |
| Clé Tavily | Base de Jeedom, chiffrée | Jusqu'au retrait de la clé ou à la suppression du plugin |
| Favoris de streaming | `data/eversolo` | Jusqu'à la suppression de l'équipement ou au nettoyage |
| Templates personnels | `data/eversolo` | Jusqu'à la suppression du dernier équipement |
| Sauvegardes du plugin | `data/eversolo` | 3 mois |
| Pochettes et résultats de recherche | Cache de Jeedom | De quelques minutes à 30 jours |

« Tout effacer », dans la configuration du plugin, enlève l'ensemble avant une désinstallation.

## Ce qui n'est jamais noté dans les journaux

Les adresses de lecture, les jetons des services, les chemins du NAS, la clé Tavily et le nom du téléphone connecté en Bluetooth. Le fichier de diagnostic masque aussi les adresses IP et MAC.
