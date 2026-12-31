# Créer son template avec l'éditeur

L'éditeur crée votre propre apparence de tuile, sans écrire de code. Vous partez d'un template livré, vous changez ce que vous voulez, puis vous l'enregistrez.

Il faut un **ordinateur** : l'éditeur ne s'ouvre ni sur téléphone, ni sur tablette. Le template créé, lui, s'affiche partout.

## Ouvrir l'éditeur

1. Ouvrez la page de l'équipement.
2. Section **Affichage de la tuile**, choisissez l'affichage **Templates avancés**.
3. Ligne « Éditer et gérer les templates », cliquez sur **Ouvrir l'éditeur**.

## Étape 1 : choisir un point de départ

![Étape 1 de l'éditeur](images/editeur-choisir.jpg)

1. Cliquez sur la carte du template le plus proche de ce que vous voulez.
2. Cliquez sur **Dupliquer et modifier**. Vous travaillez sur une copie : l'original ne change jamais.

Pour reprendre un de vos templates, cliquez sur sa carte, puis sur **Modifier**.

| Sur une carte | Effet |
| --- | --- |
| Coche verte ou croix rouge | Active ou désactive le template pour tout le plugin. Désactivé, il quitte la liste « Template » et les flèches de la tuile. Un équipement qui l'utilise déjà le garde |
| Croix **×**, sur vos templates seulement | Supprime le template, après confirmation. Les équipements qui l'utilisent repassent à l'affichage Studio |

Vous pouvez garder dix templates personnels. À la limite, supprimez-en un avant d'en créer un autre.

## Étape 2 : personnaliser

![Étape 2 de l'éditeur](images/editeur-personnaliser.jpg)

L'aperçu, à droite, suit chaque changement.

| Section | Réglages |
| --- | --- |
| Couleurs | Fond de la tuile, texte, couleur d'accent, fond des boutons |
| Polices | Titre du morceau, texte courant, chiffres. Seules les polices fournies sont proposées |
| Formes | Coins de la tuile : carrés, arrondis ou très arrondis |
| Icônes de la ligne du haut | Cadre autour de l'icône (anneau, plaque, verre…) et épaisseur du trait |
| Afficheur | Vumètre, tubes, LED, cadran, ondes… Il ne bouge que pendant la lecture |

- Un template a **deux variantes**, sombre et claire. Réglez les couleurs des deux avec les boutons au-dessus des sections.
- Un fond en dégradé est remplacé dès que vous choisissez une couleur.
- Gardez un bon contraste entre le texte et le fond.

Cliquez ensuite sur **Suivant : vérifier**.

## Étape 3 : enregistrer

![Étape 3 de l'éditeur](images/editeur-enregistrer.jpg)

| Champ | À écrire |
| --- | --- |
| Nom affiché | Le nom de la liste, 60 caractères au plus. « - custom » est ajouté |
| Identifiant | Rempli tout seul d'après le nom. 3 à 32 caractères : minuscules, chiffres, `-` et `_`. Il ne change plus ensuite |
| Licence | Texte libre, par exemple « Création personnelle » |

Le plugin contrôle le template. Un point en rouge dit ce qu'il faut corriger. Quand tout est vert, cliquez sur **Enregistrer**.

## Utiliser votre template

1. Page de l'équipement, liste **Template** : choisissez-le. Son nom finit par « - custom ».
2. Cliquez sur **Sauvegarder**, le bouton de Jeedom en haut de la page.
3. Rechargez le dashboard.

Il est commun à tous vos lecteurs. Il change la tuile, pas les fenêtres.

## Partager ou importer

**Exporter** : ouvrez votre template avec **Modifier**, puis allez à l'étape 3.

- **Exporter en ZIP** : le template complet, à importer dans un autre Jeedom.
- **Exporter le détail (JSON)** : les réglages seuls, pour les lire.

L'export prend la version enregistrée. Enregistrez d'abord vos derniers changements.

**Importer** : à l'étape 1, glissez le ZIP sur la zone en pointillés, ou cliquez sur **Choisir un ZIP**. Le fichier est contrôlé en entier. S'il est bon, cliquez sur **Importer**. Sinon, rien n'est écrit et chaque défaut est nommé.

## Aller plus loin

L'éditeur ne change ni le dessin des icônes, ni les couleurs fines (halo, bouton de volume, zone de la pochette). Pour cela, exportez votre template en ZIP, changez ses fichiers ou ajoutez vos icônes, donnez-lui un autre identifiant, puis importez-le. Le format est décrit dans [Créer un template](creer-un-template.md).
