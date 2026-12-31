# L'écran du lecteur

Le bouton **Écran** de la tuile ouvre la fenêtre « Écran du lecteur ».

![Fenêtre Écran du lecteur](images/fenetre-ecran.jpg)

« Accès aux réglages » doit être sur « Playlists et écran » ou plus. En « Lecture seule », les boutons sont visibles mais grisés. La recopie reste possible.

## Écran

| Bouton | Effet |
| --- | --- |
| Allumé | Rallume l'écran, et la molette si elle a son propre écran |
| Écran éteint | Éteint l'écran principal seulement |
| Tout éteint | Éteint aussi l'écran de la molette |

## Affichage

| Bouton | Ce que montre le lecteur |
| --- | --- |
| Pochette | Le titre en cours |
| VU-mètres | Les aiguilles |
| Spectre | Les barres de fréquences |
| Accueil | Le menu du lecteur |

- Un second clic sur « VU-mètres » ou « Spectre » passe en plein écran, ou en revient.
- Passer des VU-mètres au spectre prend quelques secondes : le plugin avance cran par cran, comme la télécommande.
- Les **styles** de l'affichage choisi sont dessous, avec un aperçu.

## Luminosité et molette

La luminosité se règle avec la barre, « − » et « + ». Le thème ou la couleur de la molette apparaît si votre modèle le permet.

## Écran de veille

Le bouton **Écran de veille** ouvre les réglages de l'économiseur : durée, mode et interrupteurs.

**Empêcher l'écran de veille** est une option du plugin. Elle remet le compte à rebours du lecteur à zéro une minute avant la veille. Un écran que vous avez éteint n'est pas rallumé.

## Recopie en direct

La recopie montre l'écran du lecteur en vidéo dans Jeedom. Vous pouvez le toucher à distance.

### Conditions

- Le navigateur et le lecteur sont sur le même réseau, ou reliés par VPN.
- Jeedom est ouvert en **http**. En https, le navigateur refuse la connexion au lecteur.
- Sur iPhone, iOS 17.1 ou plus.
- Dans Firefox, une version à jour. Après une mise à jour, quittez Firefox puis rouvrez-le.

La vidéo va directement du lecteur au navigateur. Elle ne ralentit pas Jeedom.

### Activer la recopie

1. Page de l'équipement, **Paramètres avancés expérimentaux**, **Recopie de l'écran en direct** : choisissez « Activée », puis sauvegardez.
2. Faites une sauvegarde de Jeedom, ou un snapshot si Jeedom est dans une machine virtuelle.
3. Ligne **Serveur web : autorisation** : cliquez sur **Autoriser le serveur web**. Il faut être administrateur.
4. Rechargez la page, puis ouvrez la fenêtre « Écran du lecteur » et cliquez sur **Recopie en direct**.

L'étape 3 sert une seule fois. Le serveur web de Jeedom bloque les connexions vers d'autres adresses : le bouton y ajoute celle du lecteur. La configuration est sauvegardée, testée, et remise comme avant en cas d'erreur. Une mise à jour de Jeedom peut la défaire : cliquez de nouveau. **Retirer l'autorisation** enlève l'adresse.

### Utiliser la recopie

![Fenêtre de recopie de l'écran](images/recopie.jpg)

*Vraie fenêtre de recopie d'un DMP-A10. La pochette et le titre ont été remplacés par un exemple inventé.*

- **Clic** : touche l'écran. **Glisser** ou **molette** : fait défiler.
- **Retour** et **Accueil** : les touches du lecteur.
- **Vol −** et **Vol +** : le volume.
- **Texte** : écrit dans un champ de recherche du lecteur, avec votre clavier.
- **Relancer** : reprend l'image si elle se fige.
- **Plein écran** : agrandit l'image.
- La pastille en haut dit si l'image est en direct.
- Plusieurs navigateurs peuvent l'afficher en même temps. Si l'image saccade, fermez ceux qui ne servent pas.

### Autoriser à la main (utilisateurs avancés)

> ⚠️ **Réservé aux personnes à l'aise avec la ligne de commande (SSH, `sudo`, Apache).** Une erreur dans ce fichier peut rendre Jeedom inaccessible. Si ce n'est pas votre cas, utilisez seulement le bouton **Autoriser le serveur web**, ou demandez de l'aide. Le reste du plugin marche sans la recopie.

**À n'utiliser que si l'autorisation ne marche pas depuis les paramètres du plugin.** Essayez toujours d'abord le bouton **Autoriser le serveur web** (page de l'équipement, **Paramètres avancés expérimentaux**). Cette méthode sert seulement s'il répond par une erreur, par exemple « sudo refusé ».

Avant de commencer :

- **Jeedom dans une machine virtuelle (Proxmox, VMware, Synology…)** : faites un **snapshot** de la VM.
- **Jeedom sur une box ou un Raspberry Pi** : pas de snapshot possible. Faites une sauvegarde de Jeedom (**Réglages > Système > Sauvegardes**) et téléchargez-la.

Remplacez `IP_DU_LECTEUR` par l'adresse du lecteur.

1. `sudo cp /etc/apache2/conf-available/security.conf /etc/apache2/conf-available/security.conf.bak`
2. `sudo sed -i "s|;frame-src|;connect-src 'self' file: data: blob: filesystem: ws://IP_DU_LECTEUR:9599;frame-src|" /etc/apache2/conf-available/security.conf`
3. `sudo apache2ctl configtest && sudo systemctl reload apache2`
4. `curl -sI "http://localhost/index.php?v=d&p=dashboard" | grep -i content-security | grep -c 9599` doit afficher 1.

**Pour revenir en arrière :** `sudo cp /etc/apache2/conf-available/security.conf.bak /etc/apache2/conf-available/security.conf && sudo systemctl reload apache2`

Avec plusieurs lecteurs, ajoutez chaque adresse, séparée par une espace.

Le décodage de la vidéo utilise jmuxer, sous licence MIT.
