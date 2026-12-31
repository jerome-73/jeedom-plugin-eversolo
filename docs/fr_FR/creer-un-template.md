# Créer un template de tuile (archive ZIP importable)

Ce document explique comment fabriquer une archive ZIP qui s'importe sans erreur dans le plugin Eversolo (format de template **1**). Un template ne change que l'apparence de la **tuile** du dashboard : les fenêtres (listes, réglages) gardent leur style.

> **Principe : tout ou rien.** À l'import, le plugin contrôle l'archive en entier **avant d'écrire quoi que ce soit**. Au moindre défaut (fichier en trop ou manquant, valeur invalide, image trop grande, SVG non conforme…), rien n'est importé et chaque défaut est nommé dans le message d'erreur. Corrigez, recréez le ZIP, réimportez.

> Pour changer seulement les couleurs, les polices et les formes, utilisez [l'éditeur](editeur-de-templates.md) : il ne demande aucun fichier. Ce guide sert à aller plus loin, par exemple avec vos propres icônes ou polices.

## 1. Démarrage rapide

1. Créez un template avec [l'éditeur](editeur-de-templates.md), exportez-le en ZIP, puis décompressez-le. Il sert de base.
2. Changez `id`, `nom`, `famille`, `description`, `inspiration`, `licence` dans `template.json`.
3. Modifiez couleurs, formes, polices, afficheur, puis ajoutez un dossier `icons` avec vos 12 icônes si vous le souhaitez.
4. Compressez le **contenu** du dossier (pas le dossier lui-même) : `template.json` doit être à la racine du ZIP.
5. Importez : Équipement > Affichage = « Templates avancés » > « Éditer et gérer les templates », puis glissez le ZIP sur la zone en pointillés de l'étape 1.
6. Rechargez la page : le template apparaît dans la liste, suivi de « - custom ».

## 2. Structure de l'archive

```
mon-template.zip
├── template.json        (obligatoire) configuration
├── LICENSE              (obligatoire) licence du template (LICENSE, LICENSE.txt ou LICENSE.md)
├── icons/               (facultatif, tout ou rien) 12 icônes SVG, exactement celles listées au §5 ; sans ce dossier, la tuile utilise les icônes du plugin (trait et cadre réglés par le bloc « icones »)
│   ├── input.svg
│   ├── output.svg
│   └── … (12 fichiers)
├── fonts/               (selon le besoin) polices .woff2, voir §6
│   └── <famille>-<graisse>.woff2
└── preview.png          (facultatif) aperçu PNG, voir §7
```

Règles de l'archive :

| Règle | Valeur |
|---|---|
| Fichiers autorisés (tout autre nom est refusé) | `template.json`, `LICENSE` / `LICENSE.txt` / `LICENSE.md`, `preview.png`, `icons/<nom>.svg`, `fonts/<nom>.woff2` |
| Taille du ZIP | 3 Mo au plus |
| Taille décompressée totale | 9 Mo au plus |
| Nombre de fichiers | 40 au plus |
| Sous-dossiers | uniquement `icons/` et `fonts/` ; aucun chemin avec `..` ou absolu |
| Noms de fichiers | minuscules, chiffres et tiret ; icônes en minuscules avec `_` (ex. `play_mode.svg`) |

## 3. Le fichier `template.json`

Encodage UTF-8, taille maximale **20 Ko**. Toutes les clés ci-dessous sont obligatoires, sauf mention contraire. Exemple complet (copie de Saphir) :

```json
{
 "format": 1,
 "id": "monmodele",
 "nom": "Mon modèle",
 "famille": "Classique",
 "inspiration": "Inspiration : …",
 "description": "Description courte du template.",
 "licence": "CC BY 4.0 – Prénom Nom",
 "polices": {
  "titre":   { "famille": "Michroma", "graisse": 400, "taille": "17px", "interlettrage": ".02em", "casse": "none" },
  "corps":   { "famille": "Barlow" },
  "nombres": { "famille": "Barlow Condensed" }
 },
 "formes": { "rayon": "14px", "bouton": "999px", "puce": "999px", "transport": "999px", "lecture": "999px", "joue": "14px" },
 "icones": { "trait": 1.6, "cap": "round", "cadre": "ring", "remplissage": 0, "halo": true, "traitAccent": true },
 "sombre": { … variante sombre, voir §4 … },
 "clair":  { … variante claire, voir §4 … }
}
```

### 3.1 Identité

| Clé | Contenu | Contrôle |
|---|---|---|
| `format` | version du format | doit valoir **1** |
| `id` | identifiant unique | minuscules, chiffres, `-` et `_`, commence par une lettre, 3 à 32 caractères ; **refusé s'il est celui d'un template livré** (saphir, champagne, atelier, lampe, cadran, epure, regie, aurore, laiton, monolithe) ou déjà importé |
| `nom` | nom affiché | texte, 60 caractères au plus, sans `<` ni `>` |
| `famille` | genre (ex. « Vintage ») | 60 caractères au plus |
| `description` | description | 400 caractères au plus |
| `inspiration` | source d'inspiration | 300 caractères au plus (aucun nom de marque protégé nécessaire) |
| `licence` | licence du template | 200 caractères au plus ; doit correspondre au fichier `LICENSE` |

### 3.2 Polices (`polices`)

| Clé | Contenu |
|---|---|
| `titre.famille` | police du titre du morceau ; lettres, chiffres et espaces, 2 à 40 caractères |
| `titre.graisse` | 100, 200, … 900 |
| `titre.taille` | longueur (ex. `17px`, `1.1em`) |
| `titre.interlettrage` | longueur (ex. `.02em`, `0`) |
| `titre.casse` | `none`, `uppercase`, `lowercase` ou `capitalize` |
| `corps.famille` | police du texte courant |
| `nombres.famille` | police des chiffres (temps, volume, caractéristiques) |

Voir §6 pour fournir les fichiers de police.

### 3.3 Formes (`formes`)

Toutes les valeurs sont des longueurs CSS simples : un nombre de 0 à 999 avec l'unité `px`, `em`, `rem` ou `%` (ex. `14px`, `999px` pour un rond parfait).

| Clé | Rôle |
|---|---|
| `rayon` | arrondi de la carte |
| `bouton` | boutons ronds de l'en-tête et du volume |
| `puce` | pastilles (À suivre, Albums, états…) |
| `transport` | barre Précédent / Lecture / Suivant |
| `lecture` | bouton Lecture |
| `joue` | largeur des « joues » (bords latéraux, bois ou métal) ; `0px` pour aucune. Réduite automatiquement à 6 px sur écran étroit |

### 3.4 Icônes (`icones`)

Réglages du dessin des icônes **non fournies** (et du cadre, toujours dessiné par le plugin).

| Clé | Valeurs |
|---|---|
| `trait` | épaisseur du trait, de 0,8 à 3 |
| `cap` | `butt`, `round` ou `square` (extrémités du trait) |
| `cadre` | forme autour des boutons du haut : `none`, `ring` (anneau), `sq2` (double filet), `plate` (plaque rivetée), `arch` (arche), `dial` (graduation), `rack` (étiquette de rack), `glass` (verre dépoli), `deco` (octogone Art déco), `bar` (barre sous l'icône) |
| `remplissage` | opacité du remplissage de la couleur d'accent dans l'icône, de 0 à 0,4 |
| `halo` | `true` ou `false` : lueur autour du trait |
| `traitAccent` | `true` : trait en couleur d'accent ; `false` : couleur du texte |

## 4. Les variantes `sombre` et `clair`

Les deux variantes sont **obligatoires** et ont les mêmes clés. La tuile choisit l'une ou l'autre selon le réglage « Variante » de l'équipement (« Options templates avancés ») (suit le thème Jeedom, toujours sombre ou toujours clair).

| Clé | Rôle | Exemple |
|---|---|---|
| `fond` | fond de la carte (couleur ou dégradé) | `linear-gradient(180deg,#171b21 0%,#000 100%)` |
| `relief` | ombre intérieure du bord haut | `inset 0 1px 0 rgba(255,255,255,.08)` ou `none` |
| `encre` | couleur du texte | `#EAF2FF` |
| `doux` | texte secondaire | `#97AAC3` |
| `ligne` | filets et séparateurs | `#1c2533` |
| `bouton` | fond des boutons et pastilles | `#10151d` |
| `boutonBord` | contour des boutons et cadres d'icônes | `#24304a` |
| `accent` | couleur d'accent (lecture, volume, actifs) | `#2E9BFF` |
| `surAccent` | texte sur l'accent | `#00172e` |
| `pochette` | fond de la zone pochette | `#071a30` |
| `piste` | rail de la barre de progression | `#1a2230` |
| `puceActive` | fond d'une pastille active | `rgba(46,155,255,.14)` |
| `halo` | lueur de la lecture | `0 0 18px rgba(46,155,255,.6)` ou `none` |
| `joues` | motif des joues | `linear-gradient(90deg,#7d838a,#eef0f2 30%,#5f656b)` ou `transparent` |
| `molette.haut`, `molette.bas` | dégradé du bouton de volume | `#5a6270`, `#0b0d10` |
| `molette.bord` | bord du bouton de volume | `#7a8494` |
| `molette.encre` | chiffre du volume | `#EAF2FF` |
| `afficheur` | afficheur de la barre du bas, voir §4.1 | |

**Valeurs de couleur et d'ombre acceptées** : uniquement les caractères `# a-z A-Z 0-9 ( ) , . % / - espace` (couleurs `#rgb`, `#rrggbb`, `rgba()`, dégradés `linear-gradient()`, `radial-gradient()`, `repeating-linear-gradient()`, ombres `inset 0 1px 0 …`), 400 caractères au plus. Sont **refusés** : `;`, `{`, `}`, `<`, `>`, `\`, `url`, `import`, `expression`, `javascript`, `var(`. Il n'y a pas de CSS libre : seules ces valeurs sont lues.

### 4.1 L'afficheur

`afficheur.type` choisit le dessin ; chaque type exige ses propres paramètres (valeurs de couleur, mêmes règles que ci-dessus). Les paramètres sont par variante.

| Type | Aspect | Paramètres obligatoires |
|---|---|---|
| `vu` | deux vumètres à aiguille | `fond`, `echelle`, `aiguille`, `cadre`, `zoneRouge` |
| `vu1` | un grand vumètre rond | `fond`, `echelle`, `aiguille`, `cadre`, `zoneRouge` |
| `vu2` | vumètre d'ampli à tubes, face éclairée et voyant | `fond`, `echelle`, `aiguille`, `cadre`, `zoneRouge`, `lampe` |
| `vfd` | le texte du DAC en afficheur fluorescent | `couleur`, `fond` |
| `dig` | le texte du DAC en chiffres | `couleur`, `fond` |
| `dot` | colonnes de points (couleur d'accent) | aucun |
| `led` | deux barres de LED | `fond` |
| `tube` | quatre tubes lumineux | `couleur`, `fond` |
| `dial` | cadran gradué en dB (−∞ à +3) | `fond`, `echelle`, `pointeur` |
| `wave` | barres d'onde dégradées | `couleurA`, `couleurB` |
| `barre` | deux barres fines graduées | `fond`, `couleur`, `echelle` |

Un paramètre en plus est accepté s'il a un nom alphanumérique (24 caractères au plus) et une valeur valide, mais il n'est utilisé que si le dessin le prévoit. L'afficheur s'anime seulement en lecture. L'option « Afficheur (mini vumètre) » de l'équipement choisit s'il est décoratif, synchronisé sur la musique, fixe ou caché : votre template n'a rien à prévoir.

## 5. Les 12 icônes SVG (`icons/`)

Fichiers obligatoires, ni plus ni moins (une icône inconnue est refusée) :

| Fichier | Où elle apparaît |
|---|---|
| `power.svg` | marche / arrêt |
| `advanced.svg` | réglages avancés |
| `screen.svg` | mode d'affichage de l'écran |
| `input.svg` | choix de l'entrée |
| `output.svg` | choix de la sortie |
| `radio.svg` | pastille Radio |
| `dsp.svg` | état DSP |
| `subwoofer.svg` | état Caisson |
| `equalizer.svg` | égaliseur (réservé) |
| `play_mode.svg` | mode de lecture (réservé) |
| `services.svg` | services de streaming (réservé) |
| `volume.svg` | volume (réservé) |

Les icônes marquées « réservé » doivent être fournies (l'archive est refusée sinon) même si la tuile ne les affiche pas encore. Les autres boutons (redémarrer, veille, ampoule, plein écran) utilisent le tracé du plugin, dans le style `icones` du template.

**Règles de chaque SVG** :

- fichier de **8 Ko au plus**, XML bien formé, racine `<svg>` ;
- `viewBox="0 0 24 24"` exactement (icône carrée) ;
- uniquement les balises `svg`, `g`, `path`, `circle`, `rect`, `line`, `polyline`, `polygon`, `ellipse` ;
- uniquement les attributs : `xmlns`, `viewBox`, `width`, `height`, `d`, `cx`, `cy`, `r`, `rx`, `ry`, `x`, `y`, `x1`, `y1`, `x2`, `y2`, `points`, `transform`, `fill`, `fill-rule`, `clip-rule`, `fill-opacity`, `opacity`, `stroke`, `stroke-width`, `stroke-linecap`, `stroke-linejoin`, `stroke-opacity`, `stroke-miterlimit`, `id` ;
- **interdits** : `<script>`, `<style>`, `<image>`, `<use>`, `<foreignObject>`, `<!DOCTYPE>`, `<!ENTITY>`, tout lien (`href`), `url(…)`, `data:`, gestionnaire d'événement (`onclick`…), `javascript:`.

Conseils de dessin : utilisez `stroke="currentColor"` et `fill="none"` pour que l'icône prenne la couleur du texte, ou une couleur du thème (l'icône est affichée dans un cadre dont la couleur est gérée par le plugin). Pour un trait cohérent avec le template, reprenez `stroke-width` de `icones.trait` et `stroke-linecap`/`stroke-linejoin` de `icones.cap`. Gardez une marge de 2 unités autour du dessin.

Exemple valide :

```svg
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M12 3v8M7 6.5a8 8 0 1010 0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
```

## 6. Polices (`fonts/`)

Trois polices sont désignées dans `template.json` (`titre`, `corps`, `nombres`, mêmes familles autorisées).

- **Police déjà livrée avec le plugin** : rien à fournir. Familles livrées : Michroma, Barlow, Barlow Condensed, Marcellus, Lato, Archivo Narrow, Archivo, Fraunces, Source Sans 3, Jost, Manrope, IBM Plex Sans Condensed, IBM Plex Sans, IBM Plex Mono, Sora, Poiret One, Josefin Sans, Red Hat Display, Red Hat Text, Red Hat Mono, Share Tech Mono (graisses disponibles : voir `core/template/polices/LICENCES.md`).
- **Autre police** : fournissez un fichier **WOFF2** par graisse utilisée, nommé `fonts/<famille>-<graisse>.woff2`, où `<famille>` est le nom en minuscules avec les groupes de caractères non alphanumériques remplacés par `-` (« Bebas Neue » donne `bebas-neue`) et `<graisse>` vaut 100 à 900 (ex. `fonts/bebas-neue-400.woff2`). Prévoyez au moins 400, et 600 ou 700 pour le texte en gras de la tuile.
- Chaque fichier : **300 Ko au plus**, signature WOFF2 vérifiée (`wOF2`). Un fichier qui n'est pas du WOFF2 est refusé.
- Une police demandée dans `template.json` et ni livrée ni fournie fait **refuser l'archive**.
- **Licence** : n'embarquez que des polices dont la licence autorise la redistribution (OFL, Apache 2.0…) et citez-les dans `LICENSE`. Pas de police commerciale sans droit de redistribution.

## 7. Aperçu (`preview.png`, facultatif)

PNG de 200 Ko au plus, largeur et hauteur de **64 à 1200 px**. Un aperçu absent n'est pas une erreur ; un aperçu présent mais invalide fait refuser l'archive. Il n'est pas affiché pour le moment (réservé à une évolution).

## 8. Le fichier de licence (`LICENSE`)

Obligatoire : il doit être présent, quel que soit le texte. Indiquez l'auteur, la licence du template (ex. CC BY 4.0, CC0, MIT) et celle des polices fournies. N'utilisez ni logo ni nom de marque déposée comme élément visuel ; une simple « inspiration » en texte est acceptable.

## 9. Liste de contrôle avant d'importer

- [ ] `template.json` à la racine du ZIP, `format` = 1, `id` libre et valide
- [ ] `nom`, `famille`, `description`, `inspiration`, `licence` renseignés
- [ ] variantes `sombre` **et** `clair` complètes, valeurs sans `;{}<>\` ni `url`
- [ ] afficheur avec les paramètres exigés par son type, dans les deux variantes
- [ ] soit aucun dossier `icons/` (icônes du plugin), soit les 12 icônes SVG dans `icons/`, `viewBox="0 0 24 24"`, 8 Ko au plus, sans script ni lien
- [ ] polices : familles livrées, ou fichiers `fonts/<famille>-<graisse>.woff2` (300 Ko au plus)
- [ ] `LICENSE` présent
- [ ] `preview.png` (si présent) : PNG de 64 à 1200 px, 200 Ko au plus
- [ ] aucun autre fichier, ZIP de 3 Mo au plus

## 10. Messages d'erreur fréquents

| Message | Cause |
|---|---|
| `<fichier> : fichier non autorisé` | nom ou dossier hors de la structure du §2 |
| `icons/<nom>.svg : icône manquante` | une des 12 icônes absente |
| `icons/<nom>.svg : viewBox "0 0 24 24" requis` | SVG non carré 24 × 24 |
| `icons/<nom>.svg : balise <…> interdite` / `contenu actif ou externe interdit` | élément ou lien non autorisé |
| `<variante>.<clé> : valeur absente ou invalide` | clé manquante ou caractère interdit dans une couleur |
| `<variante>.afficheur.<clé> : obligatoire pour l'afficheur « … »` | paramètre exigé par le type d'afficheur absent |
| `fonts/<famille>-<graisse>.woff2 : police « … » non fournie` | police ni livrée ni dans l'archive |
| `fonts/… : police WOFF2 invalide` | mauvais format ou fichier trop gros |
| `id : « … » est réservé à un template livré` | `id` identique à un des 10 templates livrés |
| `id : « … » est déjà importé` | supprimez d'abord le template existant (croix sur sa carte, à l'étape 1 de l'éditeur) |
| `limite : 10 templates personnels au plus …` | supprimez un de vos templates avant d'en importer un autre |
| `LICENSE : fichier de licence obligatoire` | licence absente |
| `preview.png : …` | PNG trop lourd, illisible ou de dimensions hors limites |

## 11. Où sont rangés les templates importés

Dans `data/eversolo/templates/<id>/` (à la racine de Jeedom, **hors du dossier du plugin**), ce qui les conserve lors des mises à jour du plugin et les inclut dans les sauvegardes Jeedom. Le dossier doit être inscriptible par l'utilisateur du serveur web (`www-data`). Un template devenu invalide (fichier modifié à la main) est ignoré : la tuile retombe sur le style Studio.

Seuls les administrateurs peuvent importer ou supprimer un template. Les 10 templates livrés (`core/templates/`) sont en lecture seule et ne se suppriment pas.

## 12. Vérifier un template hors Jeedom

Le dépôt contient un banc d'essai local qui affiche la tuile réelle avec un template :

```
php -S 127.0.0.1:8081 -t tests/tuile tests/tuile/serveur.php
# puis : http://127.0.0.1:8081/serveur.php?t=<id>&v=sombre|clair&w=680&etat=lecture
```

et `php tests/test_templates.php` exécute les contrôles d'import (cas valides et refusés). `python3 tests/templates/make_example.py <sortie.zip> [id]` fabrique le ZIP d'exemple.
