#!/bin/sh
# Lance N faux lecteurs sur 127.0.0.11 à 127.0.0.(10+N), port 9529 : sh tests/simulateur/lancer.sh 5
# Journaux et réglages dans tests/simulateur/etat/ (nom des lecteurs : lecteur11, lecteur12…).
N=${1:-3}
ICI=$(cd "$(dirname "$0")" && pwd)
mkdir -p "$ICI/etat"
i=1
while [ "$i" -le "$N" ]; do
  n=$((10 + i))
  PHP_CLI_SERVER_WORKERS=4 SIMU_NOM="lecteur$n" nohup php -S "127.0.0.$n:9529" "$ICI/routeur.php" > "$ICI/etat/serveur$n.txt" 2>&1 &
  echo $! > "$ICI/etat/serveur$n.pid"
  echo "lecteur$n : 127.0.0.$n:9529 (PID $!)"
  i=$((i + 1))
done
