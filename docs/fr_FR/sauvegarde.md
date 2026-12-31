# Sauvegarde et maintenance

## Ce que contient une sauvegarde

| Dans le fichier | Pas dans le fichier |
| --- | --- |
| Options des équipements | Objet parent, « Activer » et « Visible » |
| Services affichés, taille de la tuile | Commandes Jeedom, recréées avec l'équipement |
| Réveil, avec tous ses réglages | Clé de recherche Tavily |
| Favoris de streaming | Playlists et réglages du lecteur |
| Templates personnels | Profils DSP |
| Paroles et adresses des pochettes déjà trouvées | |

Le fichier contient l'adresse de votre lecteur et vos favoris : ne le partagez pas.

## Créer une sauvegarde

1. Page de l'équipement, **Paramètres avancés expérimentaux**, **Gérer les sauvegardes**.
2. Cliquez sur **Créer une sauvegarde**.

![Fenêtre des sauvegardes](images/sauvegardes.jpg)

Chaque ligne montre la date, les équipements concernés et la raison d'une sauvegarde automatique.

| Bouton | Effet |
| --- | --- |
| Flèche vers le bas | Télécharge le fichier sur votre ordinateur |
| Horloge | Ouvre le choix de ce qu'il faut restaurer. Rien ne change encore |
| Poubelle | Supprime la sauvegarde, après une confirmation |

Une sauvegarde se fait aussi toute seule avant une restauration et avant la suppression d'un équipement. Les fichiers restent 3 mois sur Jeedom. Le plus récent n'est jamais effacé tout seul.

## Restaurer

> **Impact :** les réglages actuels de cet équipement sont remplacés par ceux de la sauvegarde, pour les parties cochées. L'état d'avant est sauvegardé tout seul : vous pouvez y revenir.

### 1. Choisir quoi remettre

1. Créez l'équipement, si besoin, et ouvrez **Gérer les sauvegardes**.
2. Cliquez sur l'horloge d'une ligne, ou sur **Prendre un fichier de l'ordinateur**.
3. **Équipement à reprendre** : si la sauvegarde contient plusieurs lecteurs, choisissez celui dont vous voulez les réglages.
4. Vérifiez l'adresse du lecteur. En vert, c'est bien celui de la sauvegarde.
5. Décochez ce que vous ne voulez pas changer, puis cliquez sur **Restaurer**.

![Choix des parties à restaurer](images/restaurer-choisir.jpg)

| Partie | Ce qui se passe |
| --- | --- |
| Options de l'équipement | Remplacées |
| Réveil | Remplacé, avec l'heure, les jours et la musique |
| Favoris de streaming | Ajoutés à ceux déjà présents, sans doublon |
| Templates personnels | Ajoutés. Un template déjà présent n'est pas remplacé |
| Caches | Paroles et pochettes déjà trouvées, pour ne pas les chercher de nouveau |

### 2. Si le lecteur a été remplacé

Le nouveau lecteur a une autre adresse. Saisissez-la, ou cliquez sur **Chercher**. Le plugin prévient que ce n'est pas le lecteur de la sauvegarde.

Cochez **Forcer sur ce nouveau lecteur** seulement s'il remplace l'ancien. Sinon, l'adresse est fausse : corrigez-la.

![Restauration sur un nouveau lecteur](images/restaurer-nouveau-lecteur.jpg)

### 3. Lire le compte rendu

Une coche verte : c'est remis. Un rond orange : il reste quelque chose à faire ou à savoir.

![Compte rendu de la restauration](images/restaurer-bilan.jpg)

### 4. Terminer à la main

- Choisissez de nouveau l'objet parent, « Activer » et « Visible », puis sauvegardez.
- **Scénarios :** si l'équipement a été recréé, ses commandes ont un nouveau numéro. Reliez-les dans vos scénarios.
- **Réveil :** sur un nouveau lecteur, choisissez de nouveau sa playlist.
- **Autre Jeedom :** les favoris Amazon Music sont laissés de côté, car leur adresse est chiffrée par le Jeedom d'origine.

## Nettoyer les fichiers

> **Impact :** les fichiers cochés sont effacés de Jeedom, sans retour possible. Vos réglages et vos sauvegardes faites à la main ne sont pas touchés.

1. Configuration du plugin, **Diagnostic et maintenance**, **Nettoyer les fichiers**.
2. Cochez ce qu'il faut effacer. Le bouton rouge dit combien de fichiers partiront.
3. Cliquez dessus, puis confirmez.

![Fenêtre de nettoyage](images/nettoyer.jpg)

| Ligne | Contenu | Au départ |
| --- | --- | --- |
| Sauvegardes automatiques anciennes | Les trois plus récentes de chaque équipement sont gardées | Cochée |
| Favoris d'équipements supprimés | Favoris que plus aucun équipement n'utilise | Cochée |
| Restes d'écritures interrompues | Fichiers incomplets, inutilisables | Cochée |
| Sauvegardes d'équipements supprimés | Peut-être la seule copie de leurs réglages | Décochée |

Une ligne grise n'a aucun fichier.

## Supprimer le plugin

Jeedom supprime le plugin et ses équipements, mais garde le dossier `data/eversolo` pour une réinstallation. Pour ne rien laisser, utilisez **Tout effacer** avant.

> ⚠️ **Attention, impact définitif :** « Tout effacer » supprime les favoris, les templates personnels, les paroles et **toutes** les sauvegardes, même celles faites à la main. Le contenu du lecteur n'est pas touché.

1. Configuration du plugin, **Nettoyer les fichiers**, puis **Tout effacer** en bas de la fenêtre.
2. Téléchargez vos sauvegardes si vous voulez réinstaller le plugin un jour. Vérifiez que le fichier ZIP est bien arrivé.

![Avant de tout effacer](images/tout-effacer.jpg)

3. Cliquez sur **Tout effacer**, tapez `EFFACER` et validez. Le bouton reste bloqué sans ce mot.

<img src="images/tout-effacer-confirmer.jpg" alt="Confirmation avec le mot EFFACER" width="420">

4. Supprimez le plugin dans la page des plugins de Jeedom. S'il reste installé, il réécrit ses fichiers.

« Tout effacer » arrête le démon et retire l'autorisation de la recopie dans Apache. Si Jeedom n'a pas les droits, la fenêtre donne la commande à taper.

Pour revenir plus tard : décompressez le ZIP, puis utilisez **Prendre un fichier de l'ordinateur**.
