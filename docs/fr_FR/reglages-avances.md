# Réglages avancés

Le bouton **Réglages avancés** de la tuile montre les réglages audio du lecteur.

![Fenêtre Réglages avancés](images/reglages-dsp.jpg)

## Lire et modifier

Au départ, la fenêtre est en lecture. Pour modifier :

1. Page de l'équipement, [Accès aux réglages](equipement.md#accès-aux-réglages) : choisissez « Autoriser la modification (sécurisé) ».
2. Sauvegardez et rechargez le dashboard.
3. Dans la fenêtre, cliquez sur **Modifier**, puis sur **Terminer** à la fin.

Chaque changement est envoyé au lecteur, puis relu. **Relire** recharge tout. Les réglages à risque demandent le mode « dangereux » : ils peuvent modifier fortement le son ou le niveau.

La fenêtre demande un écran de 350 px de large au moins et, sur téléphone, iOS 16 ou Chrome 105. Voir [Navigateurs](installation.md#navigateurs).

## Les onglets

Un onglet n'apparaît que si votre modèle a la fonction.

| Onglet | Contenu |
| --- | --- |
| DSP | Entrées, sorties et profils DSP |
| Égaliseur | Profils et préréglages de l'égaliseur |
| Style sonore | Dix curseurs de couleur du son, par sortie |
| Caisson | Sortie du caisson de basses |
| Sortie analogique | Niveaux et options des sorties analogiques |
| Sorties numériques | USB, optique, coaxiale, HDMI |
| Entrées | Options des entrées, et entrées à afficher |
| Lecture | Options de lecture, dont la lecture sans interruption |
| Qualité | Qualité de chaque service de streaming |
| Réveil | [Réveil progressif](reveil.md), si l'option est activée |

Le « i » à côté d'un réglage explique à quoi il sert.

**Barres de réglage :** « − » et « + » avancent d'un pas. Gardez l'appui pour aller plus vite. La valeur est envoyée quand vous relâchez.

## Profils DSP et égaliseur

Un profil réunit des corrections du son. Une entrée peut utiliser un profil DSP.

- **Nouveau profil** en crée un.
- **Renommer** change son nom.
- **Régler…** ouvre ses réglages.
- **Supprimer** demande le mode « dangereux ». Le profil ne doit servir à aucune entrée, et vous retapez son nom. Le premier profil du lecteur ne se supprime jamais.

Avant chaque changement, le plugin garde une copie du profil (les 40 dernières).

### Régler un profil

![Réglage d'un profil](images/profil.jpg)

| Réglage | Plage |
| --- | --- |
| Gain global | −30 à +12 dB |
| Bandes paramétriques | Type de filtre, fréquence, gain de −15 à +15 dB, Q de 0,1 à 100 |
| Graphique (15 bandes) | −20 à +20 dB par bande |
| Balance G/D (profil DSP) | −6 à +6 dB |
| Distance gauche et droite (profil DSP) | 0 à 1 000 cm, ou 0 à 393 pouces |

Les bandes paramétriques et le graphique ont chacun un interrupteur « Actif ». Changer une valeur ne les active pas.

La distance retarde l'enceinte la plus proche, pour que les deux sons arrivent ensemble. Le délai calculé s'affiche.

### Essayer avant d'enregistrer

```mermaid
flowchart LR
  A["Régler les curseurs<br>(aperçu seulement)"] --> B["Essayer<br>le lecteur joue ce réglage"]
  B --> C["Garder<br>retenir cet essai"]
  B --> D["Revenir en arrière<br>réglage d'avant"]
  C --> E["Enregistrer<br>dans le profil"]
  B --> E
```

- La courbe grise en pointillés est le réglage à l'ouverture. La courbe de couleur est l'aperçu.
- La courbe est un calcul approché. Celle du lecteur apparaît après « Essayer ».
- Fermer la fenêtre sans enregistrer remet le lecteur comme avant.
- Un préréglage (Flat, Pop, Jazz, Rock…) s'applique aussitôt, comme un essai.

Les réglages séparés par canal restent dans l'application Eversolo.

## Style sonore

Choisissez une sortie, puis réglez l'interrupteur, le mode, la plage, le gain et les dix curseurs. Choisir une sortie ici ne change pas la sortie qui joue.

- Un petit bouton rond remet un seul curseur à sa valeur de départ.
- Une montée de gain de plus de 6 dB demande une confirmation.
- **Réinitialiser cette sortie** remet les curseurs à 0 et le gain à −10 dB.

## Entrées affichées

Dans l'onglet **Entrées**, un interrupteur affiche ou masque chaque entrée dans les listes du lecteur et sur la tuile. Une entrée masquée n'est pas désactivée.

## Qualité de streaming

Choisissez un service à gauche, puis sa qualité à droite. Les choix viennent du lecteur.
