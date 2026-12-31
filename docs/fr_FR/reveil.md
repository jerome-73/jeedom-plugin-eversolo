# Réveil progressif

À l'heure choisie, le lecteur démarre en musique à bas volume, puis monte doucement.

> **C'est une fonction du plugin, pas du lecteur Eversolo.** C'est pour cela qu'elle est dans les « Paramètres avancés expérimentaux ». Jeedom surveille l'heure, lance la musique et monte le volume pas à pas. Le lecteur reçoit seulement des commandes ordinaires de lecture et de volume.
>
> - Jeedom et le démon du plugin doivent être en marche à l'heure du réveil.
> - Le réveil n'apparaît ni sur l'écran du lecteur, ni dans l'application Eversolo.
> - Gardez un autre réveil pour un rendez-vous important. 😉

## L'activer

1. Page de l'équipement, **Paramètres avancés expérimentaux**, **Réveil progressif** : choisissez « Activé », puis sauvegardez.
2. Sur la tuile, ouvrez **Réglages avancés**, onglet **Réveil**.

![Onglet Réveil](images/reveil.jpg)

Le démon du plugin doit être en marche. Avec « Standard Jeedom », le réveil ne sonne pas, sauf si vous l'activez par sa commande.

## Les réglages

| Réglage | Choix |
| --- | --- |
| Heure | Par pas de 5 minutes |
| Jours | Un ou plusieurs jours de la semaine |
| Musique | Une playlist du lecteur, une radio favorite d'Internet Radio, ou la dernière lecture |
| Volume au départ et volume final | Dans l'unité choisie, % ou dB |
| Montée | De 1 à 15 minutes |
| Scénario Jeedom | Facultatif, avant ou après la musique, avec 0 à 90 secondes de délai |

**Essayer** lance tout de suite le scénario et la musique, avec une montée d'une minute. Le même bouton arrête l'essai.

Seul un administrateur peut choisir le scénario. Il sert par exemple à allumer un amplificateur.

## Ce qui se passe à l'heure dite

```mermaid
flowchart TD
  A["Heure du réveil"] --> B{"Une musique<br>joue déjà ?"}
  B -->|Oui| C["Rien ne change"]
  B -->|Non| D["Allumage du lecteur<br>s'il est éteint"]
  D --> E["Scénario, avant ou après,<br>si vous en avez choisi un"]
  E --> F["Musique au volume<br>de départ"]
  F --> G["Montée progressive<br>jusqu'au volume final"]
  G -.-> H["Toucher au volume ou<br>mettre en pause arrête la montée"]
```

Si la musique choisie ne démarre pas, la dernière lecture est essayée.

## Limites

Un lecteur éteint doit pouvoir être allumé à distance : en câble par le réseau, en Wi-Fi par un [allumage secondaire](installation.md#allumer-le-lecteur-à-distance). Sinon, laissez le lecteur allumé. Le bouton **Limites** de l'onglet indique le cas de votre lecteur.

## Dans un scénario

Les commandes « Activer le réveil » et « Couper le réveil » gardent l'heure et les jours. Un scénario peut ainsi couper le réveil pendant les vacances. « Heure du réveil » et « Réveil actif » donnent son état.
