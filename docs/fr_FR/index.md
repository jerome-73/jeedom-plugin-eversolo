# Plugin Eversolo

Ce plugin pilote les lecteurs réseau Eversolo depuis Jeedom : lecture, volume, entrées, sorties, écran, services de streaming, radios, podcasts et réglages audio. Le pilotage se fait dans votre réseau local, sans compte Eversolo.

![Tuile du plugin](images/tuile-complete.jpg)

> **Version stable : 0.2.13**, en français, pour Jeedom 4.6.2 et Debian 12. Voir les [versions plus anciennes](installation.md#avant-de-commencer).

## Sommaire

| Page | Vous y trouverez |
| --- | --- |
| [Installation et premier lecteur](installation.md) | Installer le plugin, ajouter un lecteur, vérifier que tout marche |
| [Guide d'utilisation](guide.md) | **Pour commencer** : la tuile, écouter, chercher, favoris, entrées, écran, réglages |
| [Page de l'équipement](equipement.md) | Toutes les options, leurs choix et leur valeur de départ |
| [La tuile](tuile.md) | Chaque bouton, les tailles, la mini-tuile, le téléphone, le plein écran |
| [Les templates](templates.md) | Les apparences livrées |
| [Créer son template avec l'éditeur](editeur-de-templates.md) | Pas à pas, sans écrire de code |
| [Activer les services](services.md) | Choisir ce que montre la tuile : streaming, radios, Connect, applications |
| [La musique](musique.md) | Streaming, recherches, favoris, playlists, radios, podcasts, paroles |
| [L'écran du lecteur](ecran.md) | Affichages, molette, écran de veille, recopie en direct |
| [Réglages avancés](reglages-avances.md) | DSP, égaliseur, sorties, entrées, qualité, style sonore |
| [Réveil progressif](reveil.md) | Se réveiller en musique, avec un scénario |
| [Commandes et scénarios](commandes.md) | Les 100 commandes et des exemples |
| [Flux réseau et données](flux-reseau.md) | Qui parle à qui, ce qui part sur Internet, ce que Jeedom garde |
| [Sauvegarde et maintenance](sauvegarde.md) | Sauvegarder, restaurer, nettoyer, désinstaller |
| [Dépannage](depannage.md) | Problèmes courants, journaux, fichier de diagnostic |
| [Questions fréquentes](faq.md) | Les réponses courtes |
| [Signaler un problème](signaler-un-probleme.md) | Quoi vérifier, quoi envoyer, où l'envoyer |
| [Créer un template](creer-un-template.md) | Le format des fichiers, pour les créateurs |
| [Ce qui a été essayé](essais.md) | Services et fonctions essayés, en partie ou pas encore |
| [Feuille de route](feuille-de-route.md) | Où en est le plugin, la suite et les idées |
| [Lexique](lexique.md) | Les mots du plugin |
| [Licences et marques](licences.md) | L'origine de chaque élément du plugin |
| [Changelog](changelog.md) | Les nouveautés de chaque version |

## Modèles pris en charge

Le plugin utilise l'interface réseau commune aux lecteurs Eversolo. Il détecte ce que chaque modèle sait faire et n'affiche que cela.

| État | Modèles |
| --- | --- |
| Testé | DMP-A10 (firmwares 1.6.15 et 1.6.40) |
| Pris en charge, non testés | DMP-A6 (Gen 1, Gen 2, Master Edition), DMP-A8, Play, T8, autres lecteurs réseau Eversolo déjà vendus |
| Pas encore pris en charge | T10, DMP-A8 Gen 2, DMP-A8 Master Edition Gen 2, SA200 |

Les DAC, amplificateurs et horloges Eversolo (DAC-R8, AMP-F8, AMP-F6, C10…) ne sont pas des lecteurs réseau : le plugin ne les concerne pas.

Le détail des services et des fonctions est dans [Ce qui a été essayé](essais.md).

Vous avez un modèle non testé ? Votre retour aide à le passer en « testé ». Joignez le [fichier de diagnostic](depannage.md#fichier-de-diagnostic).

## Ce que le plugin ne fait jamais

- Remettre le lecteur à zéro d'usine.
- Lire ou afficher vos mots de passe, vos jetons de streaming ou les accès de votre NAS.
- Modifier les réglages du lecteur sans votre accord : un nouvel équipement est en [lecture seule](equipement.md#accès-aux-réglages).
