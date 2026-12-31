# Plugin Eversolo pour Jeedom

Plugin Jeedom pour piloter les lecteurs réseau Eversolo (DMP-A6, DMP-A8, DMP-A10, Play...) en local, via l'API HTTP du lecteur.

- Compatibilité : Jeedom 4.6.2 et Debian 12. Le plugin devrait fonctionner avec des versions plus anciennes, à partir de Jeedom 4.4 et Debian 11. Ce n'est ni garanti ni pris en charge.
- Version stable : 0.2.13, en français uniquement ; voir la [documentation](docs/fr_FR/index.md), le [guide d'utilisation](docs/fr_FR/guide.md) et le [changelog](docs/fr_FR/changelog.md)
- Licence : AGPL v3 (comme le template officiel Jeedom)

## État du projet

La version 0.2.13 est stable, développée et essayée avec un DMP-A10 sous Jeedom 4.6.2. Le plugin n'est pas encore sur le Market.

| Étape | Contenu | État |
| --- | --- | --- |
| 0.1.x, 0.2.x | Fonctions du plugin | Terminées |
| 0.3.x | Revue du code et optimisation | Prochaine étape |
| 0.4.x | Tests de sécurité | À venir |
| 0.5.x | Plusieurs langues | À venir |
| 0.6.x, puis 1.0.0 | Version bêta, puis Market | À venir |

Les améliorations et les corrections continuent à chaque étape, en plus de son thème principal.

La suite et les idées sont dans la [Feuille de route](docs/fr_FR/feuille-de-route.md). Les services et fonctions essayés, ou pas encore, sont dans [Ce qui a été essayé](docs/fr_FR/essais.md).

## Organisation du dépôt

| Dossier | Contenu |
| --- | --- |
| `core/`, `desktop/`, `mobile/`, `resources/`, `plugin_info/` | le plugin Jeedom |
| `docs/` | documentation et changelog |

## Branches

- `main` : versions validées, uniquement les fichiers du plugin, la documentation et le changelog
- `develop` : intégration et développement (contient aussi les tests et les outils de construction)

## Aide et signalements

- [Questions fréquentes](docs/fr_FR/faq.md) et [Dépannage](docs/fr_FR/depannage.md)
- [Signaler un problème](docs/fr_FR/signaler-un-probleme.md), proposer une idée ou partager un essai

## Licences et marques

Le plugin est sous licence AGPL v3. Les polices, les icônes et la bibliothèque vidéo ont leurs propres licences libres, décrites dans [Licences et marques](docs/fr_FR/licences.md).

Eversolo et les noms de services cités sont des marques de leurs propriétaires. Ce plugin n'est ni affilié à ces sociétés, ni approuvé ou sponsorisé par elles. Jeedom n'intervient pas dans son développement ni dans ses choix techniques.
