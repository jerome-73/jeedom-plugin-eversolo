# Installation et premier lecteur

## Avant de commencer

- Jeedom 4.6.2, sur Debian 12. Le plugin devrait fonctionner avec des versions plus anciennes, à partir de Jeedom 4.4 et Debian 11. Ce n'est ni garanti ni pris en charge.
- Un lecteur Eversolo allumé, sur le même réseau local que Jeedom.
- Une adresse IP fixe pour le lecteur. Elle se règle sur votre box ou votre routeur (réservation DHCP).

### Navigateurs

| Navigateur | Conseillé | Au moins | En dessous de « conseillé » |
| --- | --- | --- | --- |
| Safari, sur Mac | 16 | 15 | Même tuile, tailles calculées par le plugin |
| Chrome et Edge | 105 | 88 | Même tuile, tailles calculées par le plugin |
| Firefox, sur ordinateur | 110 | 89 | Même tuile, tailles calculées par le plugin |
| iPhone et iPad | iOS 16 | iOS 15 | Tuile compacte sur iPhone, sans les réglages avancés |

Un navigateur plus ancien n'est pas pris en charge. La [recopie de l'écran](ecran.md#recopie-en-direct) a ses propres conditions.

## Installer le plugin

1. Installez le plugin, puis activez-le.
2. Ouvrez **Plugins > Gestion des plugins > Eversolo**.
3. Vérifiez que le démon est démarré. Le démon relève l'état du lecteur en continu.

Il n'y a aucune dépendance à installer.

La page de configuration du plugin a trois sections :

![Configuration du plugin](images/jeedom-configuration.jpg)

| Section | Contenu |
| --- | --- |
| Informations | Version du plugin et modèles pris en charge |
| Paramètres | [Clé de recherche Tavily](musique.md#clé-de-recherche-tavily), facultative |
| Diagnostic et maintenance | [Fichier de diagnostic](depannage.md#fichier-de-diagnostic) et [nettoyage des fichiers](sauvegarde.md#nettoyer-les-fichiers) |

## Ajouter un lecteur

Ouvrez **Plugins > Multimédia > Eversolo**.

![Page des lecteurs](images/jeedom-lecteurs.jpg)

**Avec SCAN**, le plus simple :

1. Cliquez sur **SCAN**. Jeedom cherche les lecteurs du réseau local.
2. Cliquez sur **Créer l'équipement** en face de votre lecteur. Sa page s'ouvre.

![Fenêtre SCAN](images/scan.jpg)

**À la main** :

1. Cliquez sur **Ajouter** et donnez un nom au lecteur.
2. Saisissez son adresse IP. Laissez le port et l'intervalle vides pour garder les valeurs de départ.
3. Cliquez sur **Tester la connexion** : le modèle, le firmware et l'adresse MAC s'affichent.

Dans les deux cas, choisissez l'objet parent, cochez **Activer** et **Visible**, puis cliquez sur **Sauvegarder**. La tuile apparaît sur le dashboard.

## Régler l'essentiel

1. **Affichage** : choisissez un [template](templates.md) pour profiter de toutes les fonctions. Avec « Standard Jeedom », le fondu, le réveil, la recopie de l'écran et les paroles sont inactifs.
2. **Accès aux réglages** : passez à « Playlists et écran » pour gérer les playlists et l'écran depuis Jeedom.
3. **Affichage du volume** : pourcentage ou décibels.

Toutes les options sont décrites dans [Page de l'équipement](equipement.md).

## Allumer le lecteur à distance

**En câble**, « Allumer » envoie un réveil réseau (Wake-on-LAN). Il faut que :

- le lecteur accepte le réveil réseau ;
- son adresse MAC soit connue : le plugin la lit dès que le lecteur est allumé ;
- Jeedom et le lecteur soient sur le même réseau local, car ce réveil ne traverse pas les routeurs.

**En Wi-Fi**, le réveil réseau ne marche pas. Choisissez une commande dans **Allumage secondaire** : une prise connectée ou une télécommande pilotée par Jeedom, par exemple.

## Plusieurs lecteurs

Créez un équipement par lecteur. Ils sont relevés en même temps : un lecteur lent ou éteint ne retarde pas les autres. Un même lecteur ne peut être déclaré qu'une fois.

## Application mobile Jeedom

Le plugin marche dans la version mobile web et dans l'application Jeedom. Pour voir vos lecteurs dans l'application, autorisez le plugin Eversolo dans la configuration du plugin officiel « Mobile ».
