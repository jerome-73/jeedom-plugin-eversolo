# Dépannage

## Le lecteur est « Hors ligne »

1. Vérifiez que le lecteur est allumé.
2. Page de l'équipement : cliquez sur **Tester la connexion**.
3. Si le test échoue, vérifiez l'adresse IP. Elle a peut-être changé : réservez-la sur votre routeur.
4. Si le test réussit, redémarrez le démon dans la configuration du plugin.

Un lecteur passe « Hors ligne » après trois relevés manqués. Il est ensuite réessayé toutes les 15 à 60 secondes.

## SCAN ne trouve pas mon lecteur

Jeedom et le lecteur doivent être sur le même réseau local. Avec un VLAN ou un réseau invité, ajoutez le lecteur à la main, par son adresse IP. Avec Docker, le réseau du conteneur peut bloquer la recherche.

## « Allumer » ne fait rien

- **En câble** : le lecteur doit accepter le réveil réseau, et son adresse MAC doit être affichée dans la page de l'équipement. Jeedom et le lecteur doivent être sur le même réseau.
- **En Wi-Fi** : le réveil réseau ne marche pas. Utilisez [Allumage secondaire](installation.md#allumer-le-lecteur-à-distance).

## Un bouton est grisé

| Bouton | Raison probable |
| --- | --- |
| Tous, sauf marche / arrêt | Le lecteur est éteint |
| Boutons de la fenêtre « Écran » | « Accès aux réglages » est sur « Lecture seule » |
| Mode de lecture | Radio, podcast ou lecture depuis un téléphone |
| + | Le lecteur n'accepte pas ce titre dans ses playlists (Amazon Music, SoundCloud) |
| Un service | Aucun compte réglé sur le lecteur |

## Le lecteur ne donne plus son état

Une station de radio HLS peut bloquer le lecteur. La tuile le signale.

1. Lancez une autre musique, ou **Stop**.
2. Si rien ne change, cliquez sur **Redémarrer**.
3. Pour ne plus voir ces stations, mettez [Radios à risque](equipement.md#services-et-radios) sur « Masquer ».

## Un album ou un titre ne se lance pas

- Qobuz, Deezer, TIDAL et HIGHRESAUDIO : lancez une fois un titre du service depuis l'application Eversolo.
- Qobuz : l'album n'est peut-être pas trouvé. Une [clé Tavily](musique.md#clé-de-recherche-tavily) aide.
- Vérifiez que votre abonnement est valable sur le lecteur.

## La recopie de l'écran ne s'affiche pas

- « Jeedom bloque la connexion au lecteur » : cliquez sur **Autoriser le serveur web**. Voir [Recopie en direct](ecran.md#recopie-en-direct).
- Jeedom est ouvert en https : ouvrez-le en http, sur votre réseau local.
- Vous êtes à distance : utilisez un VPN.

## La tuile a gardé son ancienne apparence

Après une mise à jour, les tuiles ouvertes prennent toutes seules le nouvel affichage. Si ce n'est pas le cas, rechargez la page sans le cache : Option+Cmd+R dans Safari, Cmd+Maj+R dans Chrome ou Firefox sur Mac, Ctrl+F5 sur Windows. Sur téléphone, fermez puis rouvrez la page.

## La tuile est lente

- Mettez l'afficheur sur « animé » au lieu de « synchronisé ». Voir les [impacts](equipement.md#vumètre-synchronisé--ce-que-ça-change).
- Augmentez l'intervalle d'interrogation, par exemple à 2 secondes.
- En Wi-Fi, le lecteur répond moins vite qu'en câble.

## Journaux

**Analyse > Logs** :

| Journal | Contenu |
| --- | --- |
| `eversolo` | Commandes, fenêtres et recherches |
| `eversolo_daemon` | Relevés du démon |

Pour plus de détails, passez le niveau à « Debug » dans la configuration du plugin, refaites l'action, puis revenez au niveau normal.

Les journaux ne contiennent ni jetons, ni adresses de lecture, ni clé.

## Fichier de diagnostic

Configuration du plugin, **Diagnostic et maintenance**, **Exporter le diagnostic (JSON)**. Il donne les versions, les options et les dernières erreurs. Les adresses IP et MAC y sont masquées. Joignez-le quand vous signalez un problème.

## Vous ne trouvez pas la réponse

Voir les [Questions fréquentes](faq.md), puis [Signaler un problème](signaler-un-probleme.md).
