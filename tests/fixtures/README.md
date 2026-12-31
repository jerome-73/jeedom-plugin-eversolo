# Jeux de test

Réponses JSON **synthétiques**, construites à partir des champs lus par l'intégration Home Assistant hchris1/Eversolo. Elles seront remplacées par les réponses réelles du DMP-A10 relevées avec `curl` sur le réseau local.

`getState_dmpa10_qobuz_reel.json` est une réponse réelle du DMP-A10 (firmware v1.6.15, lecture Qobuz), relevée sur un vrai lecteur. L'adresse MAC et le jeton de flux sont masqués.
- `getStreamMediaAppList_dmpa10_reel.json` : liste réelle des services de streaming d'un DMP-A10 v1.6.15 (14 applis ; aucune donnée personnelle).
- `getApps_dmpa10_reel.json` : applis installées sur le même DMP-A10 (réponse de `/ZidooControlCenter/Apps/getApps`, 14 applis ; aucune donnée personnelle).
- `getPlayQueue_dmpa10_qobuz_reel.json` : file d'attente pendant une playlist Qobuz (3 premières pistes sur 61 ; `url`/`uri` vides d'origine).
- `getVUModeList.json` : exemple fabriqué au format décrit par l'intégration Home Assistant (data, currentIndex), à remplacer par une capture réelle.

- `getSearchMusicPlatformList_tous_dmpa10_reel.json` / `_configures_dmpa10_reel.json` : services intégrés du DMP-A10, `ignoreLogin=1` et `ignoreLogin=0`. Réponses réelles réunies en une seule (HighResAudio et SoundCloud venaient d'un second appel), adresse IP remplacée.
- `rb_*_dmpa10_reel.json` : réponses Internet Radio du DMP-A10 : pays (2 pages), stations de France, recherche « jazz », locales, top, favori, menu. Adresse des flux (`url`) masquée en « *** ».
- `getPowerOption_ecran_allume_dmpa10_reel.json` / `_ecran_eteint_dmpa10_reel.json` : menu d'alimentation du DMP-A10, écran allumé (« Ecran éteint » proposé) et éteint (« Ecran allumé »), libellés sans accent sur « Ecran ».
- `getState_dmpa10_radio_reel.json` : état pendant une radio Internet Radio (Jazz Radio Soul, en pause après redémarrage) : `sourceType` 19, `stationId`, `playType` 5. Adresse MAC remplacée par des zéros.
- `getState_airplay_dmpa10_reel.json`, `getState_airplay_pause_dmpa10_reel.json`, `getState_appli_apple_dmpa10_reel.json` et `getState_appli_amazon_dmpa10_reel.json` : états du DMP-A10 (firmware v1.6.40) en AirPlay, juste après une pause AirPlay, et avec Apple Music et Amazon Music ouverts par « Apps ». Titres, artistes, albums, identifiants, adresses des images et MAC remplacés.
- `getState_dmpa10_podcast_reel.json` : état pendant un podcast (Code source) : `sourceType` 30, `playType` 5, `isCanSeek`, `hasPlayQueue`. Champs inutiles retirés, adresses des images et MAC remplacées.
- `getTopPodcast_extrait_dmpa10_reel.json`, `getSearchPodcasts_science_extrait_dmpa10_reel.json`, `getTopPodcastInfo_dmpa10_reel.json`, `getPodcastSubscriptionStatus_dmpa10_reel.json` : réponses du lecteur pour le Top (200 podcasts réduits à 1), la recherche « science » (60 réduits à 3), la fiche de « Code source » et l'état d'abonnement. Les adresses de flux sont publiques ; les adresses d'images de la fiche et du Top sont raccourcies. Les listes d'abonnements, de récents et d'historique étaient vides : leur forme n'a pas été observée.
- `deezer_*_synthetique.json`, `tavily_synthetique.json` : catalogue de Deezer et résultats du moteur de recherche, inventés, pour les fenêtres Qobuz et SoundCloud.
