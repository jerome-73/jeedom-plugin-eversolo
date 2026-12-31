# Questions fréquentes

## Avant d'installer

**Mon lecteur est-il compatible ?** Le DMP-A10 est essayé. Les DMP-A6, DMP-A8, Play et T8 utilisent la même interface, mais n'ont pas été essayés. Quelques modèles récents ne sont pas encore pris en charge. Voir [Modèles pris en charge](index.md#modèles-pris-en-charge).

**Quelle version de Jeedom faut-il ?** Jeedom 4.6.2 et Debian 12. Le plugin devrait fonctionner à partir de Jeedom 4.4 et Debian 11, mais ce n'est ni garanti ni pris en charge.

**Faut-il un compte Eversolo ?** Non. Jeedom parle au lecteur dans votre réseau local.

**Le plugin a-t-il besoin d'Internet ?** Non pour piloter le lecteur. Oui pour les recherches, les podcasts, les pochettes et les paroles. Voir [Flux réseau et données](flux-reseau.md).

**Puis-je avoir plusieurs lecteurs ?** Oui. Chaque lecteur est un équipement, avec sa tuile, ses réglages et ses favoris. Vos templates personnels sont communs à tous.

**Puis-je garder l'application Eversolo ?** Oui, et il la faut pour connecter vos comptes de streaming. La tuile suit les changements faits ailleurs.

## Streaming et musique

**Mes mots de passe de streaming sont-ils lus par Jeedom ?** Non. Vos comptes restent dans le lecteur.

**Pourquoi un service est-il gris ?** Aucun compte n'est connecté sur le lecteur. Connectez-le dans l'application Eversolo. Voir [Activer les services](services.md#un-service-manque-ou-reste-gris).

**Pourquoi un titre trouvé ne se lance-t-il pas ?** Pour Qobuz, Deezer, TIDAL et HIGHRESAUDIO, lancez une première fois un titre du service depuis l'application Eversolo. Le plugin sait ensuite lancer les autres.

**Pourquoi Amazon Music est-il si limité ?** Son application parle directement au service, sans passer par le lecteur. Le plugin ne peut donc ni chercher ni choisir un album. Voir [Limites de chaque service](guide.md#limites-de-chaque-service).

**Où sont mes playlists Qobuz ou Apple Music ?** Le lecteur ne les donne pas au plugin. Ajoutez-les aux favoris sur l'écran du lecteur : elles apparaissent alors dans la fenêtre [Favoris](musique.md#favoris).

**Le cœur ajoute-t-il le titre à mon compte de streaming ?** Non. Le favori est gardé dans Jeedom.

**À quoi sert la clé Tavily ? Est-elle obligatoire ?** Elle ajoute la recherche SoundCloud, celle des playlists Qobuz et Apple Music, et retrouve plus d'albums. Elle est facultative. Voir [Clé de recherche Tavily](musique.md#clé-de-recherche-tavily).

## Tuile et téléphone

**Pourquoi un bouton manque-t-il ?** Il n'apparaît que s'il sert : fonction absente du modèle, service caché, aucun favori, ou tuile trop petite. Voir [Taille et placement automatiques](tuile.md#taille-et-placement-automatiques).

**Pourquoi le plein écran garde-t-il les barres sur iPhone ?** Aucun navigateur n'y cache ses barres. Ajoutez Jeedom à l'écran d'accueil, puis ouvrez-le par cette icône. Voir [Sur téléphone et tablette](tuile.md#sur-téléphone-et-tablette).

**Qui peut commander le lecteur depuis la tuile ?** Le plugin suit les droits de Jeedom : une personne sans droit d'exécution sur l'équipement ne peut pas le commander.

**Les aiguilles du vumètre suivent-elles la musique ?** Au départ, l'animation est décorative. Choisissez « synchronisé » pour suivre la musique. Jeedom et le lecteur travaillent alors davantage : voir les [impacts](equipement.md#vumètre-synchronisé--ce-que-ça-change).

## Hors de chez moi

**Est-ce que ça marche à distance ?** Oui, si votre Jeedom est accessible à distance. La tuile, la recherche et les réglages passent par Jeedom. Seule la [recopie de l'écran](ecran.md#recopie-en-direct) demande d'être chez vous ou en VPN.

**Dois-je ouvrir un port vers le lecteur ?** Non, jamais. N'exposez pas le lecteur sur Internet.

**Puis-je entendre la musique sur mon téléphone ?** Non. Le plugin commande le lecteur, il ne transmet pas le son.

## Réglages et sécurité

**Le plugin peut-il dérégler mon lecteur ?** Au départ, il ne modifie aucun réglage : il est en lecture seule. Vous choisissez son [niveau d'accès](guide.md#niveaux-daccès).

**Puis-je remettre le lecteur à zéro depuis Jeedom ?** Non, le plugin ne le permet jamais.

**« Allumer » ne marche pas, pourquoi ?** En Wi-Fi, le réveil réseau ne marche pas : utilisez l'[allumage secondaire](installation.md#allumer-le-lecteur-à-distance). En câble, voir [Dépannage](depannage.md#-allumer--ne-fait-rien).

**Le réveil progressif et le fondu viennent-ils du lecteur ?** Non, ce sont des fonctions du plugin. C'est pour cela qu'elles sont dans les « Paramètres avancés expérimentaux ». Jeedom envoie des commandes de volume au bon moment. Ils s'arrêtent donc si Jeedom ou le démon s'arrête. Voir [Réveil progressif](reveil.md) et [Fondu de volume](equipement.md#fondu-de-volume).

**Le fondu peut-il abîmer mon lecteur ?** Oui, pour certains lecteurs. Si le volume est réglé par des relais, comme sur le DMP-A10, un usage permanent peut les user avant l'heure. Utilisez-le de temps en temps. Avec un volume purement électronique, il n'y a pas ce risque. Voir [Fondu de volume](equipement.md#fondu-de-volume).

**Que se passe-t-il si je supprime le plugin ?** Ses fichiers restent, pour une réinstallation. « Tout effacer » ne laisse rien. Voir [Supprimer le plugin](sauvegarde.md#supprimer-le-plugin).

## Le projet

**Le plugin est-il officiel ?** Non, c'est un projet indépendant.

- **Eversolo** ne l'a ni fait ni approuvé.
- **Jeedom** n'intervient pas dans le développement ni dans les choix techniques. L'équipe de Jeedom valide les plugins proposés sur son Market.

Voir [Licences et marques](licences.md#un-projet-indépendant).

**Existe-t-il en anglais ?** Pas encore. C'est prévu dans la [feuille de route](feuille-de-route.md).

**Comment signaler un problème ou proposer une idée ?** Voir [Signaler un problème](signaler-un-probleme.md).
