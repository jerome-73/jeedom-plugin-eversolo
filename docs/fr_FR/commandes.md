# Commandes et scénarios

> ⚠️ **Cette page va probablement évoluer.** Le système des commandes sera revu et modifié dans les prochaines versions, pour s'adapter à l'affichage choisi. Des commandes pourront changer ou être présentées autrement. Le projet est décrit dans la [refonte des commandes](feuille-de-route.md#refonte-des-commandes).
>
> Avant chaque mise à jour, lisez le [changelog](changelog.md) si vous utilisez ces commandes dans des scénarios.

Le plugin crée ses commandes avec l'équipement. Vous les trouvez dans l'onglet **Commandes**, et dans les scénarios.

- **Info** : le lecteur donne une valeur. **Action** : vous demandez quelque chose au lecteur.
- Beaucoup de commandes sont masquées sur la tuile, mais utilisables dans un scénario.
- **¹** Seulement si votre modèle a cette fonction.
- **²** En plus, « Accès aux réglages » doit autoriser la modification.
- Les commandes de l'écran et de la molette demandent « Playlists et écran » ou plus.

Une commande manque ? Cliquez sur **Redétecter les fonctions** dans la page de l'équipement.

Ces commandes sont les mêmes avec « Standard Jeedom » et avec un template.

## Lecture

| Commande | Type | À quoi elle sert |
| --- | --- | --- |
| Etat | Info, 0 ou 1 | 1 si le lecteur est allumé et répond |
| Statut lecture | Info, texte | `Lecture`, `Pause` ou `Arrêt` |
| Titre | Info, texte | Titre en cours |
| Artiste | Info, texte | Artiste en cours |
| Album | Info, texte | Album en cours |
| Pochette | Info, texte | Adresse de l'image |
| Caractéristiques | Info, texte | Format du titre : codec, fréquence, résolution |
| Origine | Info, texte | Service ou origine de la musique |
| Lecture locale | Info, 0 ou 1 | 1 si la musique vient de la bibliothèque |
| Position | Info, nombre (s) | Temps écoulé |
| Durée | Info, nombre (s) | Durée du titre |
| Déplacement possible | Info, 0 ou 1 | 1 si l'on peut se déplacer dans le titre |
| File d'attente | Info, 0 ou 1 | 1 si une file de lecture existe |
| Mode de lecture | Info, texte | Ordre de lecture en cours |
| Radio en cours | Info, 0 ou 1 | 1 pendant une radio |
| Podcast en cours | Info, 0 ou 1 | 1 pendant un podcast |
| Début d'écoute de la radio | Info, nombre (s) | Moment où la radio a commencé |
| Titre favori | Info, nombre | Sert au cœur de la tuile |
| Ajout à une playlist possible | Info, nombre | Sert au bouton « liste » de la tuile |
| Paroles disponibles | Info, nombre | Sert au bouton « Paroles » de la tuile |
| Lecture | Action, bouton | Lance ou reprend la lecture |
| Pause | Action, bouton | Met en pause |
| Suivant | Action, bouton | Titre suivant |
| Précédent | Action, bouton | Titre précédent |
| Aller à la position | Action, curseur | Va à une position, en secondes |
| Choisir le mode de lecture | Action, liste | Dans l'ordre, Répéter tout, Répéter 1, Aléatoire |
| Lire le morceau n° de la file | Action, curseur | Lit le titre qui a ce numéro dans la file |
| Lancer une playlist | Action, liste | Lance une playlist de l'appareil |

## Volume

| Commande | Type | À quoi elle sert |
| --- | --- | --- |
| Volume | Info, nombre (%) | Niveau, de 0 à 100 |
| Volume (dB) | Info, nombre (dB) | Niveau donné par le lecteur |
| Muet | Info, 0 ou 1 | 1 si le son est coupé |
| Pas du volume | Info, texte | Pas des boutons + et − |
| Régler le volume | Action, curseur | Règle le niveau, de 0 à 100 |
| Monter le volume | Action, bouton | Monte d'un pas |
| Baisser le volume | Action, bouton | Baisse d'un pas |
| Régler le pas du volume | Action, liste | Change le pas, par exemple `0,5 dB` ou `2 %` |
| Couper le son | Action, bouton | Coupe le son |
| Remettre le son | Action, bouton | Remet le son |
| Fondu actif | Info, 0 ou 1 | 1 si le fondu est activé |
| Activer le fondu | Action, bouton | Active le fondu, avec le type déjà réglé |
| Couper le fondu | Action, bouton | Coupe le fondu |

## Alimentation

| Commande | Type | À quoi elle sert |
| --- | --- | --- |
| Allumer | Action, bouton | Allume le lecteur par le réseau |
| Allumer (secondaire) | Action, bouton | Lance la commande choisie dans « Allumage secondaire » |
| Eteindre | Action, bouton | Éteint le lecteur |
| Redémarrer | Action, bouton | Redémarre le lecteur |
| Mettre en veille ¹ | Action, bouton | Met le lecteur en veille |
| État du lecteur indisponible | Info, 0 ou 1 | 1 si le lecteur ne donne plus son état |
| Rafraîchir | Action, bouton | Relit l'état tout de suite |

## Entrées, sorties et services

| Commande | Type | À quoi elle sert |
| --- | --- | --- |
| Source | Info, texte | Entrée en cours |
| Sortie | Info, texte | Sortie en cours |
| Sortie du DAC | Info, texte | Format qui sort du DAC |
| Récepteur en cours | Info, texte | AirPlay, Spotify Connect… en cours |
| Appareil Bluetooth | Info, texte | Nom de l'appareil connecté |
| Choisir la source | Action, liste | Change l'entrée |
| Choisir la sortie | Action, liste | Change la sortie |
| Ouvrir un service | Action, liste | Ouvre une application du lecteur |
| Basculer vers un récepteur | Action, liste | Prépare le lecteur pour AirPlay, Connect… |

## Écran et molette

| Commande | Type | À quoi elle sert |
| --- | --- | --- |
| Écran allumé | Info, 0 ou 1 | 1 si l'écran est allumé |
| Mode d'écran | Info, texte | Affichage en cours |
| Écran plein écran | Info, 0 ou 1 | 1 si l'affichage est en plein écran |
| Luminosité de l'écran ¹ | Info, nombre (%) | Niveau de l'écran |
| Luminosité de la molette ¹ | Info, nombre (%) | Niveau de la molette |
| Allumer l'écran | Action, bouton | Allume l'écran |
| Éteindre l'écran | Action, bouton | Éteint l'écran |
| Éteindre l'écran seul (molette allumée) ¹ | Action, bouton | Éteint l'écran, pas la molette |
| Afficher la pochette | Action, bouton | Montre la pochette |
| Afficher les VU-mètres | Action, bouton | Montre les VU-mètres |
| Afficher le spectre | Action, bouton | Montre le spectre |
| Afficher l'accueil | Action, bouton | Montre le menu du lecteur |
| Plein écran (bascule) | Action, bouton | Passe en plein écran, ou en revient |
| Choisir le style de la pochette ¹ | Action, liste | Change le style de la pochette |
| Choisir le style des VU-mètres ¹ | Action, liste | Change le style des VU-mètres |
| Choisir le style du spectre ¹ | Action, liste | Change le style du spectre |
| Régler la luminosité de l'écran ¹ | Action, curseur | Règle la luminosité de l'écran |
| Régler la luminosité de la molette ¹ | Action, curseur | Règle la luminosité de la molette |
| Choisir le thème de la molette ¹ | Action, liste | Change le thème de la molette |
| Choisir la couleur de la molette ¹ | Action, liste | Change la couleur de la molette |

## Son

| Commande | Type | À quoi elle sert |
| --- | --- | --- |
| DSP actif | Info, 0 ou 1 | 1 si le DSP agit |
| Caisson de basses actif | Info, 0 ou 1 | 1 si le caisson est actif |
| Égaliseur actif ¹ | Info, 0 ou 1 | 1 si l'égaliseur est actif |
| Profil d'égaliseur ¹ | Info, texte | Profil d'égaliseur en cours |
| Entrée du DSP ¹ | Info, texte | Entrée concernée par le DSP |
| Profil DSP de l'entrée ¹ | Info, texte | Profil DSP de l'entrée en cours |
| Lecture sans interruption ¹ | Info, 0 ou 1 | 1 si la lecture sans interruption est active |
| Style sonore ¹ | Info, 0 ou 1 | 1 si le style sonore est actif |
| Gain du style sonore ¹ | Info, nombre (dB) | Gain du style sonore |
| Indicateurs de la tuile | Info, texte | Sert à la ligne du bas de la tuile |
| Activer le DSP de l'entrée en cours ² | Action, bouton | Active le DSP de l'entrée en cours |
| Couper le DSP de l'entrée en cours ² | Action, bouton | Coupe le DSP de l'entrée en cours |
| Choisir le profil DSP de l'entrée en cours ² | Action, liste | Change le profil DSP de l'entrée en cours |
| Activer la lecture sans interruption ² | Action, bouton | Active la lecture sans interruption |
| Couper la lecture sans interruption ² | Action, bouton | Coupe la lecture sans interruption |
| Activer le style sonore ² | Action, bouton | Active le style sonore |
| Couper le style sonore ² | Action, bouton | Coupe le style sonore |
| Régler le gain du style sonore ² | Action, curseur | Règle le gain, de −30 à +12 dB |
| Réinitialiser le style sonore ² | Action, bouton | Remet les curseurs à 0 et le gain à −10 dB |

## Réveil

| Commande | Type | À quoi elle sert |
| --- | --- | --- |
| Heure du réveil | Info, texte | Heure du prochain réveil, vide s'il est coupé |
| Réveil actif | Info, 0 ou 1 | 1 si le réveil est activé |
| Activer le réveil | Action, bouton | Active le réveil, avec l'heure déjà réglée |
| Couper le réveil | Action, bouton | Coupe le réveil, sans perdre ses réglages |

## Exemples de scénarios

Remplacez `[Salon][Eversolo]` par le nom de votre objet et de votre équipement.

### Musique du matin

- **Déclencheur** : programmation, 7 h 30 en semaine.
- **Actions** :
  1. `#[Salon][Eversolo][Allumer]#`
  2. Attendre `#[Salon][Eversolo][Etat]# == 1`, 90 secondes au plus
  3. `#[Salon][Eversolo][Régler le volume]#` : 20
  4. `#[Salon][Eversolo][Lancer une playlist]#` : votre playlist

Pour une montée douce du volume, utilisez plutôt le [réveil progressif](reveil.md).

### Allumer l'amplificateur avec la musique

- **Déclencheur** : `#[Salon][Eversolo][Statut lecture]#`
- **Si** `#[Salon][Eversolo][Statut lecture]# == "Lecture"`
- **Alors** : allumer la prise de l'amplificateur.

### Baisser le son quand on sonne

- **Déclencheur** : la sonnette.
- **Si** `#[Salon][Eversolo][Statut lecture]# == "Lecture"`
- **Alors** : `#[Salon][Eversolo][Pause]#`, attendre 30 secondes, puis `#[Salon][Eversolo][Lecture]#`.

### Éteindre l'écran le soir

- **Déclencheur** : programmation, 22 h.
- **Actions** : `#[Salon][Eversolo][Éteindre l'écran]#`

« Accès aux réglages » doit être sur « Playlists et écran » ou plus.

### Couper le réveil pendant les vacances

- **Déclencheur** : votre mode « Vacances ».
- **Alors** : `#[Salon][Eversolo][Couper le réveil]#`
- **Sinon** : `#[Salon][Eversolo][Activer le réveil]#`

## Bon à savoir

- Si deux commandes arrivent en même temps, la seconde attend 5 secondes au plus. Ensuite, le message « Lecteur occupé » apparaît dans le journal.
- Après la suppression d'un équipement, ses commandes recréées ont un nouveau numéro : reliez-les dans vos scénarios.
