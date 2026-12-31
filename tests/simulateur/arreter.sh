#!/bin/sh
# Arrête les faux lecteurs lancés par lancer.sh (les journaux sont gardés)
ICI=$(cd "$(dirname "$0")" && pwd)
for f in "$ICI"/etat/serveur*.pid; do
  [ -f "$f" ] || continue
  kill "$(cat "$f")" 2>/dev/null && echo "arrêté : PID $(cat "$f")"
  rm -f "$f"
done
