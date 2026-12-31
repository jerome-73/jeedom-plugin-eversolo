#!/usr/bin/env bash
# Autorise la connexion du navigateur vers un lecteur (recopie de l'écran) dans la politique de sécurité
# (en-tête Content-Security-Policy) du serveur web Apache de Jeedom : ajoute ws://IP:9599 à la directive connect-src.
# Usage : bash autoriser_csp.sh <IPv4 du lecteur> [appliquer|verifier]   (appliquer demande les droits root, verifier non)
# Sortie : une seule ligne, son premier mot dit le résultat : OK, DEJA, ABSENT (mode verifier), ou une erreur
#   IP_INVALIDE, NON_APACHE (fichier introuvable), SANS_CSP (pas d'en-tête dans le fichier), FORMAT (ligne non reconnue),
#   PAS_ROOT, ECHEC_TEST (configuration refusée par Apache : fichier restauré), ECHEC_RECHARGE (fichier restauré).
# Variables pour les tests : EVS_CSP_FICHIER (autre fichier), EVS_CSP_SANS_APACHE=1 (ni test ni rechargement, ni contrôle root).
# Ne touche à aucun autre fichier que celui-ci et sa sauvegarde ; l'adresse est contrôlée (IPv4 seulement) avant tout usage.
set -u
ip="${1:-}"
mode="${2:-appliquer}"
port=9599
fichier="${EVS_CSP_FICHIER:-/etc/apache2/conf-available/security.conf}"
sans_apache="${EVS_CSP_SANS_APACHE:-0}"

if ! printf '%s' "$ip" | grep -Eq '^((25[0-5]|2[0-4][0-9]|1[0-9][0-9]|[1-9]?[0-9])\.){3}(25[0-5]|2[0-4][0-9]|1[0-9][0-9]|[1-9]?[0-9])$'; then
  echo "IP_INVALIDE"; exit 2
fi
if [ "$mode" != "appliquer" ] && [ "$mode" != "verifier" ]; then
  echo "IP_INVALIDE mode inconnu"; exit 2
fi
if [ ! -f "$fichier" ]; then
  echo "NON_APACHE"; exit 3
fi
if ! grep -q "Content-Security-Policy" "$fichier"; then
  echo "SANS_CSP"; exit 4
fi
cible="ws://${ip}:${port}"
if grep "Content-Security-Policy" "$fichier" | grep -qF "$cible"; then
  echo "DEJA"; exit 0
fi
if [ "$mode" = "verifier" ]; then
  echo "ABSENT"; exit 0
fi
if [ "$sans_apache" != "1" ] && [ "$(id -u)" != "0" ]; then
  echo "PAS_ROOT"; exit 5
fi

sauvegarde="${fichier}.evs-$(date +%Y%m%d%H%M%S)"
cp -p "$fichier" "$sauvegarde" || { echo "FORMAT sauvegarde impossible"; exit 6; }
ligne="/Content-Security-Policy/"
if grep "Content-Security-Policy" "$fichier" | grep -q "connect-src "; then
  sed -i "${ligne} s|connect-src |connect-src ${cible} |" "$fichier"
elif grep "Content-Security-Policy" "$fichier" | grep -q ";frame-src "; then
  sed -i "${ligne} s|;frame-src |;connect-src 'self' file: data: blob: filesystem: ${cible};frame-src |" "$fichier"
else
  sed -i "${ligne} s|;\"\$|;connect-src 'self' file: data: blob: filesystem: ${cible};\"|" "$fichier"
fi
if ! grep "Content-Security-Policy" "$fichier" | grep -qF "$cible"; then
  cp -p "$sauvegarde" "$fichier"
  echo "FORMAT"; exit 7
fi

if [ "$sans_apache" != "1" ]; then
  if ! apache2ctl configtest >/dev/null 2>&1; then
    cp -p "$sauvegarde" "$fichier"
    echo "ECHEC_TEST"; exit 8
  fi
  if ! systemctl reload apache2 >/dev/null 2>&1; then
    cp -p "$sauvegarde" "$fichier"
    systemctl reload apache2 >/dev/null 2>&1
    echo "ECHEC_RECHARGE"; exit 9
  fi
fi
echo "OK"
exit 0
