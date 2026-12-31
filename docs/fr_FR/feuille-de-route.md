# Feuille de route

Où en est le plugin, ce qui vient ensuite, et les idées gardées pour plus tard. L'ordre et le contenu peuvent changer.

## Où en est le plugin

La version **0.2.13** est stable et complète pour un usage quotidien avec un DMP-A10. Le plugin n'est pas encore sur le Market de Jeedom.

| Étape | Contenu | État |
| --- | --- | --- |
| 0.1.x | Piloter le lecteur : lecture, volume, entrées, sorties, écran, radios, podcasts | Terminée |
| 0.2.x | Réglages audio, templates, streaming, paroles, réveil, sauvegarde | Terminée |
| 0.3.x | Revue complète du code et optimisation | En cours |
| 0.4.x | Tests de sécurité | À venir |
| 0.5.x | Plugin et documentation en plusieurs langues | À venir |
| 0.6.x | Préparation du Market, version bêta | À venir |
| 1.0.0 | Première version publique sur le Market | À venir |

Chaque étape a son thème principal. **Les améliorations et les corrections continuent en plus**, dans toutes les versions à partir de la 0.3.x.

Le détail des versions passées est dans le [changelog](changelog.md).

## Étape en cours : 0.3.x

- 0.3.0 : moins de demandes au lecteur, volume plus réactif, démarrage plus rapide avec plusieurs lecteurs. Terminée.
- 0.3.1 : tuile et fenêtres plus légères, « Suivant » plus rapide. Terminée.
- 0.3.2 : fenêtre Paroles améliorée, template propre à chaque navigateur, rangement du code. En cours.

Ensuite, dans une version suivante :

- Pochettes de streaming et logos des radios lus par Jeedom, plus par le navigateur.
- Taille minimale de la tuile, et quelques cas de largeur et de hauteur à mieux disposer.
- Tuile compacte un peu plus complète sur les anciens téléphones.

## Essais qui manquent

- Autres modèles Eversolo, anciennes versions de Jeedom, téléphones Android.
- TIDAL et HIGHRESAUDIO, avec un compte.
- Lecteur CD.
- Réveil avec le lecteur éteint, et allumage secondaire en Wi-Fi.
- Qobuz Connect : test à venir.
- Lecture par Spotify Connect et TIDAL Connect.

La liste complète est dans [Ce qui a été essayé](essais.md).

**Tous les tests sont les bienvenus**, même sur une fonction déjà essayée. Dites ce qui marche et ce qui ne marche pas, avec votre modèle, son firmware et votre version de Jeedom. En cas de problème, joignez le [fichier de diagnostic](depannage.md#fichier-de-diagnostic).

## Idées pour plus tard

Ces idées n'ont pas de version prévue. Certaines dépendent de ce que le lecteur permet.

| Sujet | Idée |
| --- | --- |
| Templates | Reprendre le dessin des dix templates |
| Commandes | Adapter les commandes à l'affichage choisi, voir ci-dessous |
| Connect | Titre et pochette avec Spotify, Qobuz et TIDAL Connect |
| AirPlay | Boutons de lecture depuis Jeedom |
| Paroles | Paroles avec AirPlay et Connect, et décalage réglable |
| Amazon Music | Une autre façon de chercher et de lancer, et « À suivre » exact |
| Qobuz | Comprendre pourquoi le lecteur refuse certains albums |
| Écran | Écran de veille à la demande, et recopie du second écran « Écran étendu sur appareil » |
| Lecteur CD | Titres et pochette du disque |

## Refonte des commandes

Aujourd'hui, le plugin crée toutes les commandes que le modèle permet, quel que soit l'affichage. Cette refonte adaptera les commandes de l'équipement à votre usage. Elle n'a pas encore de version prévue.

**Selon l'affichage**

| Affichage | Commandes proposées |
| --- | --- |
| Standard Jeedom | Les commandes essentielles, bien présentées dans la tuile de Jeedom |
| Template du plugin | Les commandes dont la tuile a besoin, et celles de ses options |

**Plusieurs configurations au choix**

Vous choisirez les commandes à mettre à disposition, pour les **actions** comme pour les **infos**. Voici les possibilités étudiées :

| Configuration | Pour quel usage |
| --- | --- |
| Essentielle | Lecture, volume, alimentation, entrées et sorties |
| Complète | Toutes les commandes du modèle, comme aujourd'hui |
| Personnalisée | Vous cochez les commandes, par groupe : lecture, volume, écran, son, réveil |

**Ce qui sera protégé**

- Une commande utilisée ailleurs dans Jeedom, par exemple dans un scénario, sera signalée avant tout retrait.
- Vous pourrez revenir à la configuration complète.

Le contenu exact dépend de ce que Jeedom permet. Il sera précisé avant le développement. La liste actuelle est dans [Commandes et scénarios](commandes.md).

## Proposer une idée

Utilisez le formulaire « Proposer une idée », voir [Signaler un problème](signaler-un-probleme.md#où-lenvoyer). Décrivez ce que vous voulez faire, votre modèle et votre version de Jeedom. Un exemple concret aide plus qu'une longue liste.
