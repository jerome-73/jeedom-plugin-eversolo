# Page de l'équipement

Ouvrez **Plugins > Multimédia > Eversolo**, puis votre lecteur. Cette page suit l'ordre de l'onglet **Équipement**. La valeur de départ est celle d'un nouvel équipement.

Cliquez sur **Sauvegarder** après un changement, puis rechargez le dashboard.

![Haut de la page](images/jeedom-equipement.jpg)

## Paramètres généraux

Nom, objet parent, catégorie, **Activer** et **Visible** : ce sont les options habituelles de Jeedom.

## Paramétrage IP

| Option | À quoi elle sert | Départ |
| --- | --- | --- |
| Adresse IP du lecteur | Adresse, ou nom réseau, du lecteur. Une adresse fixe est conseillée | Vide |
| Port | Port de l'interface du lecteur. À ne changer qu'en cas particulier | 9529 |
| Intervalle d'interrogation | Temps entre deux relevés, de 1 à 60 secondes | 1 s |

**Tester la connexion** contacte le lecteur et remplit la section « Informations ».

## Informations

Modèle, firmware et adresse MAC sont lus sur le lecteur. **Image de l'équipement** choisit l'image de la liste des équipements ; « Image par défaut » remet l'icône du plugin.

## Paramètres avancés

![Accès, réseau, affichage et mobile](images/equipement-affichage.jpg)

### Accès aux réglages

Section « Mode des réglages ».

Cette option décide de ce que le plugin peut modifier sur le lecteur. Départ : **Lecture seule**.

| Choix | Playlists, favoris et abonnements du lecteur | Écran et molette | Réglages avancés et paroles à enregistrer |
| --- | --- | --- | --- |
| Lecture seule | Non | Visibles, grisés | Non |
| Playlists et écran | Oui | Oui | Non |
| Autoriser la modification (sécurisé) | Oui | Oui | Oui, sauf les réglages à risque |
| Autorise toutes les modifications (dangereux) | Oui | Oui | Oui |

En « Lecture seule », l'écoute reste entière : lancer une musique, une radio ou un podcast, régler le volume, choisir l'entrée et la sortie. Les favoris de streaming restent possibles, car le plugin les garde lui-même. Les commandes de l'écran sont refusées, dans un scénario aussi ; le journal le dit.

### Réglages du lecteur et réseau

| Option | À quoi elle sert | Départ |
| --- | --- | --- |
| Liaison réseau | Automatique, Wi-Fi ou Câble. La détection marche seulement si Jeedom et le lecteur sont dans le même sous-réseau | Automatique |
| Allumage secondaire | En Wi-Fi seulement : commande Jeedom appelée par le bouton « Allumer » quand le lecteur est éteint | Vide |
| Fonctions détectées | **Redétecter les fonctions** relit ce que le modèle sait faire et ajuste les commandes. Utile après une mise à jour du lecteur | |

### Affichage de la tuile

| Option | Choix | Départ |
| --- | --- | --- |
| Affichage | Standard Jeedom, Template Studio, Template Nuit, Templates avancés | Standard Jeedom |
| Modèle de couleur | Ambre, Océan, Forêt, Framboise. Studio et Nuit seulement | Ambre |

Voir [Les templates](templates.md). Avec « Standard Jeedom », les options des templates sont cachées et gardent leur dernier choix.

#### Options tous templates

| Option | Choix | Départ |
| --- | --- | --- |
| Format des boutons | Arrondi, Rectangulaire. Fenêtres seulement : boutons, onglets et champs. Les boutons de la tuile gardent la forme de leur template | Arrondi |
| Format de la tuile | Complète ; mini-tuile pour tous, sur mobile, ou sur écran de 360 px ou moins | Complète |
| Afficher la pochette | Les choix dépendent du format, voir ci-dessous | Oui |
| Pochette et durée en Bluetooth | Non, Oui. Le titre et l'artiste sont envoyés à Deezer pour trouver l'image et la durée | Non |

| Format de la tuile | Choix de pochette |
| --- | --- |
| Tuile complète | Oui ; Non |
| Mini-tuile pour tous | Oui (mini) ; Non |
| Mini-tuile sur mobile seulement | Oui (normal) / Non (mobile) ; Oui (normal) / Mini (mobile) ; Non |
| Mini-tuile sur faible résolution | Oui (normal/mobile) / Non (faible résolution) ; Oui (normal/mobile) / Mini (faible résolution) ; Non |

#### Options templates avancés

| Option | Choix | Départ |
| --- | --- | --- |
| Template | Les 10 templates livrés et les vôtres | Saphir |
| Variante | Suit le thème Jeedom, toujours sombre, toujours clair | Suit le thème |
| Changement de template | Affiché : des flèches et un point clair / sombre sous le nom du lecteur. Masqué | Affiché |
| Texte des boutons du haut | Automatique selon la largeur, ou jamais | Automatique |
| Afficheur (mini vumètre) | Animé (décoratif), synchronisé sur la musique, fixe, caché | Animé |
| Animation | Normale, réduite, lente | Normale |

« Synchronisé » fait travailler davantage Jeedom et le lecteur : voir ci-dessous.

#### Vumètre synchronisé : ce que ça change

Avec « animé », le mouvement est dessiné par le navigateur : aucune demande en plus. Avec « synchronisé », l'afficheur suit les vrais niveaux de la musique. Il faut donc les lire sans arrêt.

| Où | Impact |
| --- | --- |
| Lecteur | Environ 3 petites demandes en plus par seconde : les niveaux ou le spectre, selon l'afficheur |
| Jeedom, démon | Un second démon fait ces lectures, à part. Il n'attend pas le démon principal et ne le retarde pas |
| Jeedom, serveur web | Environ 3 demandes par seconde **pour chaque écran** qui affiche la tuile |
| Base de données et historique | Aucun : les niveaux restent en mémoire quelques secondes |
| Téléphone ou tablette | Des échanges permanents : plus de batterie, et plus de données mobiles à distance |

**Quand les lectures s'arrêtent**

- La musique est en pause ou arrêtée.
- La tuile n'est plus visible : autre page, autre onglet, écran éteint. Le lecteur n'est plus interrogé après 5 secondes environ.
- Le navigateur demande de réduire les animations : rien n'est lu.

**Bon à savoir**

- Plusieurs écrans ouverts ne chargent pas plus le lecteur, seulement Jeedom.
- Exemple mesuré sur une machine virtuelle à 2 cœurs, avec un DMP-A10 et une seule page ouverte : environ 2 % d'un cœur de plus qu'avec « animé ». Chaque page ouverte en plus en ajoute.
- Plusieurs lecteurs synchronisés sont lus l'un après l'autre : le mouvement peut être moins fluide.
- L'aiguille a un léger retard sur le son. C'est un effet visuel, pas un instrument de mesure.

**Sur les petits appareils**

Chaque lecture est légère, mais elle se répète plusieurs fois par seconde. Sur un petit appareil (Raspberry Pi, ancienne tablette, ancien téléphone), cela peut prendre un peu de processeur et de réseau tant que la musique joue et que la tuile est visible. Préférez « animé » dans ces cas :

- un petit Jeedom qui fait déjà beaucoup de choses ;
- une tablette murale allumée en permanence ;
- un lecteur en Wi-Fi avec un signal faible.

**Si la tuile ou les commandes deviennent lentes**, revenez à « animé », puis sauvegardez.

**Ouvrir l'éditeur** ouvre l'[éditeur](editeur-de-templates.md).

### Mobile et plein écran

| Option | Choix | Départ |
| --- | --- | --- |
| Barres du navigateur | Cachées en plein écran sur tous les appareils, sur téléphone et tablette seulement, ou toujours visibles | Tous les appareils |
| Quand l'appareil pivote | Rester en plein écran, ou le quitter | Rester |
| Infobulles au doigt | Garder le doigt une demi-seconde sur un bouton montre son explication, sans lancer l'action | Désactivées |

« Infobulles au doigt » peut gêner les personnes qui appuient lentement. L'option vaut pour tous ceux qui utilisent la tuile.

### Commandes de la tuile

![Commandes, volume, services et paroles](images/equipement-tuile.jpg)

| Option | Choix | Départ |
| --- | --- | --- |
| Liste À suivre : action | Après un clic sur un titre : mettre à jour la liste, ou fermer la fenêtre | Mettre à jour |
| Titres affichés par liste | 10, 20, 30, 40 ou 50. Un bouton ajoute la suite | 20 |

### Volume

| Option | Choix | Départ |
| --- | --- | --- |
| Clic volume pour sourdine | Un clic au centre du bouton de volume coupe le son, ou ne fait rien | Coupe le son |
| Affichage du volume | Pourcentage ou décibels | Pourcentage |
| Pas du volume (dB) | 0,5 à 5 dB par appui | 1 dB |
| Pas du volume (%) | 1 à 5 % par appui | 2 % |

### Services et radios

| Option | À quoi elle sert | Départ |
| --- | --- | --- |
| Services affichés sur la tuile | **Choisir les services…** ouvre six listes : Streaming, Radios, Podcasts, Applications, Connect, Cloud. Chaque interrupteur est enregistré tout de suite | Ceux de l'application Eversolo, sauf Connect et Cloud |
| Radios à risque | Afficher (grisées) ou masquer les stations HLS, qui peuvent bloquer le lecteur | Afficher |

L'application Eversolo n'est jamais modifiée par ces choix. Le détail est dans [Activer les services](services.md).

### Paroles

| Option | Choix | Départ |
| --- | --- | --- |
| Paroles de secours (LRCLIB) | Chercher les paroles sur lrclib.net quand le lecteur ne les a pas | Non |
| Mode contrôle karaoké | Une ligne de commande au-dessus des paroles | Non |
| Police des paroles | Jeedom, Arial, Verdana, Trebuchet, Georgia, Courier | Jeedom |
| Taille des paroles | De 16 à 36 px | 22 px |

## Paramètres avancés expérimentaux

![Paramètres avancés expérimentaux](images/equipement-experimental.jpg)

### Fondu de volume

Le plugin baisse le volume à la fin d'un titre (*fade out*) et le remonte au début du suivant (*fade in*).

> **C'est une fonction du plugin, pas du lecteur Eversolo.** C'est pour cela qu'elle est dans les « Paramètres avancés expérimentaux ». Jeedom suit la position du titre et envoie des commandes de volume l'une après l'autre. Le son lui-même n'est pas traité, et deux titres ne se mélangent pas. Le résultat dépend du réseau et du démon : de petits paliers peuvent s'entendre.

| Option | Choix | Départ |
| --- | --- | --- |
| Fondu de volume | Caché, désactivé (icône barrée), activé | Caché |
| Type de fondu | Fin et début, fin seulement, début seulement | Fin et début |
| Durée du fondu de fin | 2 à 30 s | 8 s |
| Durée du fondu de début | 3 à 10 s | 4 s |

- Il marche pour une lecture titre par titre : ni radio, ni podcast, ni entrée externe.
- Une baisse de volume pendant un fondu est gardée et arrête le fondu.

> ⚠️ **Attention, usure possible pour certains lecteurs (comme le DMP-A10).** Le volume change à chaque palier, à la fin et au début de chaque titre.
>
> - **Modèles dont le volume est réglé par des relais, comme le DMP-A10** (on entend de petits clics) : un usage répété peut provoquer une usure ou une panne prématurée.
> - **Modèles dont le volume est purement électronique** : ils ne sont pas concernés.
>
> Voyez le fondu comme un gadget à utiliser de temps en temps, pas en permanence. Vous l'activez sous votre responsabilité : l'auteur du plugin ne peut pas être tenu responsable d'une panne éventuelle.

### Recopie de l'écran

| Option | Choix | Départ |
| --- | --- | --- |
| Recopie de l'écran en direct | Désactivée, activée | Désactivée |
| Serveur web : autorisation | Autoriser ou retirer l'adresse du lecteur dans Apache | |
| Recopie : qualité | Automatique, ou fluide avec un peu de retard | Automatique |
| Recopie : touches et toucher | Autorisés, ou image seule | Autorisés |

Voir [Recopie en direct](ecran.md#recopie-en-direct).

### Réveil progressif

Fonction du plugin, pas du lecteur : c'est Jeedom qui lance la musique et monte le volume. Désactivé au départ. Activé, il ajoute l'onglet « Réveil » dans « Réglages avancés ». Voir [Réveil progressif](reveil.md).

### Sauvegarde du plugin

**Gérer les sauvegardes** ouvre la fenêtre de sauvegarde. Voir [Sauvegarde et maintenance](sauvegarde.md).
