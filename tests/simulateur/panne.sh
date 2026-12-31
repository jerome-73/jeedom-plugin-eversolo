#!/bin/sh
# Change la panne d'un faux lecteur en cours de test : sh tests/simulateur/panne.sh lecteur12 lent
# Modes : normal, lent, muet, erreur, json_invalide, types_inattendus, mac_change
ICI=$(cd "$(dirname "$0")" && pwd)
printf '{"mode": "%s", "latenceMs": 50, "gigueMs": 20, "mediaPlayIgnore": true}\n' "${2:-normal}" > "$ICI/etat/$1.reglages.json"
echo "$1 : mode ${2:-normal}"
