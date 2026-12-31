# Signaler un problème

Un bon signalement donne les bonnes informations du premier coup. Cinq minutes suffisent.

## Avant de signaler

1. Cherchez dans le [Dépannage](depannage.md) et les [Questions fréquentes](faq.md).
2. Vérifiez que vous avez la dernière version du plugin.
3. Rechargez la page sans le cache : Option+Cmd+R dans Safari, Cmd+Maj+R dans Chrome ou Firefox sur Mac, Ctrl+F5 sur Windows.
4. Regardez si la même action marche dans l'application Eversolo. Si elle échoue aussi, le problème vient du lecteur ou du service.

## Ce qu'il faut donner

| Information | Où la trouver |
| --- | --- |
| Modèle et firmware du lecteur | Page de l'équipement, section « Informations » |
| Version du plugin | Configuration du plugin, section « Informations » |
| Version de Jeedom | **Réglages > Système > Configuration** |
| Appareil et navigateur | Par exemple : iPhone, Safari |
| Ce que vous avez fait, étape par étape | |
| Ce que vous attendiez, et ce que vous avez vu | Une capture aide beaucoup |
| Fichier de diagnostic | Voir ci-dessous |

## Joindre le diagnostic

1. Configuration du plugin, section **Diagnostic et maintenance**.
2. Cliquez sur **Exporter le diagnostic (JSON)**.
3. Joignez le fichier.

Il masque les adresses IP et MAC. Relisez-le tout de même avant de l'envoyer.

> **N'envoyez jamais** un mot de passe, votre clé Tavily ou un fichier de sauvegarde du plugin. Sur vos captures, cachez les adresses IP et MAC.

## Où l'envoyer

Dans les [signalements du dépôt GitHub](https://github.com/jerome-73/jeedom-plugin-eversolo/issues/new/choose), avec un des formulaires :

- **Signaler un problème** ;
- **Proposer une idée** ;
- **Partager un essai** : un modèle, un service ou un appareil que vous avez essayé.

**Problème de sécurité :** ne le décrivez pas dans un signalement public. Utilisez **Security > Report a vulnerability** dans le dépôt.
