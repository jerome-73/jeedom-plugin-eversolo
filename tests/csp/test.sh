#!/usr/bin/env bash
# Test de resources/autoriser_csp.sh sur des copies du fichier Apache (aucun Apache requis) : bash tests/csp/test.sh
cd "$(dirname "$0")/../.."
script=resources/autoriser_csp.sh
tmp=$(mktemp -d)
echecs=0
export EVS_CSP_SANS_APACHE=1
base="Header set Content-Security-Policy \"default-src 'self' file: data: blob: filesystem:;script-src 'self' *.google.com;worker-src blob:;frame-src 'self' *.jeedom.com data:;\""
verifie() {
  if [ "$2" != "$3" ]; then echo "ECHEC $1 : attendu [$3] obtenu [$2]"; echecs=$((echecs+1)); else echo "ok $1"; fi
}
lancer() { EVS_CSP_FICHIER="$1" bash "$script" "$2" "${3:-appliquer}" | cut -d' ' -f1; }

printf '%s\n' "$base" > "$tmp/a.conf"
verifie "verifier absent" "$(lancer "$tmp/a.conf" 192.168.1.20 verifier)" ABSENT
verifie "appliquer sans connect-src" "$(lancer "$tmp/a.conf" 192.168.1.20)" OK
verifie "connect-src avant frame-src" "$(grep -c "worker-src blob:;connect-src 'self' file: data: blob: filesystem: ws://192.168.1.20:9599;frame-src" "$tmp/a.conf")" 1
verifie "sauvegarde créée" "$(ls "$tmp"/a.conf.evs-* | wc -l | tr -d ' ')" 1
verifie "contenu sauvegarde intact" "$(cat "$tmp"/a.conf.evs-*)" "$base"
verifie "idempotent" "$(lancer "$tmp/a.conf" 192.168.1.20)" DEJA
verifie "verifier present" "$(lancer "$tmp/a.conf" 192.168.1.20 verifier)" DEJA
verifie "deuxième lecteur" "$(lancer "$tmp/a.conf" 192.168.1.21)" OK
verifie "deux adresses dans connect-src" "$(grep -o 'ws://192.168.1.2[01]:9599' "$tmp/a.conf" | wc -l | tr -d ' ')" 2
verifie "une seule directive connect-src" "$(grep -o 'connect-src' "$tmp/a.conf" | wc -l | tr -d ' ')" 1

printf '%s\n' "Header set Content-Security-Policy \"default-src 'self';connect-src 'self' blob:;frame-src 'self';\"" > "$tmp/b.conf"
verifie "connect-src existant" "$(lancer "$tmp/b.conf" 10.0.0.5)" OK
verifie "adresse ajoutée au connect-src existant" "$(grep -c "connect-src ws://10.0.0.5:9599 'self' blob:" "$tmp/b.conf")" 1

printf '%s\n' "Header set Content-Security-Policy \"default-src 'self';img-src *;\"" > "$tmp/c.conf"
verifie "sans frame-src" "$(lancer "$tmp/c.conf" 10.0.0.5)" OK
verifie "connect-src ajouté en fin" "$(grep -c "img-src \*;connect-src 'self' file: data: blob: filesystem: ws://10.0.0.5:9599;\"" "$tmp/c.conf")" 1

printf '%s\n' "Header set X-Frame-Options SAMEORIGIN" > "$tmp/d.conf"
verifie "sans en-tête CSP" "$(lancer "$tmp/d.conf" 10.0.0.5)" SANS_CSP
printf '%s\n' "Header set Content-Security-Policy default" > "$tmp/e.conf"
verifie "ligne non reconnue" "$(lancer "$tmp/e.conf" 10.0.0.5)" FORMAT
verifie "fichier restauré après FORMAT" "$(cat "$tmp/e.conf")" "Header set Content-Security-Policy default"
verifie "fichier absent" "$(lancer "$tmp/nexiste.conf" 10.0.0.5)" NON_APACHE
for mauvaise in "" "abc" "256.1.1.1" "1.2.3" "1.2.3.4.5" "1.2.3.4;rm" "1.2.3.4 5" '$(id)' "::1" "http://1.2.3.4"; do
  verifie "ip invalide [$mauvaise]" "$(lancer "$tmp/a.conf" "$mauvaise")" IP_INVALIDE
done
verifie "mode inconnu" "$(lancer "$tmp/a.conf" 10.0.0.9 detruire)" IP_INVALIDE
verifie "fichier a.conf sans l'adresse refusée" "$(grep -c '10.0.0.9' "$tmp/a.conf")" 0

# Retrait (resources/retirer_csp.sh) : le fichier redevient identique à l'original, les copies partent, les autres fichiers restent
retirer() { EVS_CSP_FICHIER="$1" bash resources/retirer_csp.sh | cut -d' ' -f1; }
cp "$tmp/a.conf" "$tmp/g.conf"; touch "$tmp/g.conf.evs-20261231000000"
un() { EVS_CSP_FICHIER="$tmp/g.conf" bash resources/retirer_csp.sh "$1" | cut -d' ' -f1; }
verifie "retrait d'un lecteur : absent" "$(un 192.168.1.2)" RIEN
verifie "retrait d'un lecteur" "$(un 192.168.1.20) $(grep -o 'ws://[0-9.]*' "$tmp/g.conf") $(ls "$tmp"/g.conf.evs-* | wc -l | tr -d ' ')" "OK ws://192.168.1.21 1"
verifie "retrait du dernier : ligne d'origine, copie partie" "$(un 192.168.1.21) $(cat "$tmp/g.conf") $(ls "$tmp" | grep -c g.conf.evs)" "OK $base 0"
for mauvaise in "" "abc" "1.2.3.4;rm" "1.2.3" ".*"; do verifie "retrait : ip invalide [$mauvaise]" "$(un "$mauvaise")" IP_INVALIDE; done
touch "$tmp/a.conf.evs-moi" "$tmp/axconf.evs-20261231000000"
verifie "retrait : deux lecteurs" "$(retirer "$tmp/a.conf")" OK
verifie "retrait : ligne d'origine" "$(cat "$tmp/a.conf")" "$base"
verifie "retrait : copies" "$(ls "$tmp" | grep evs- | grep '^a' | tr '\n' ' ')" "a.conf.evs-moi axconf.evs-20261231000000 "
verifie "retrait : encore" "$(retirer "$tmp/a.conf")" RIEN
retirer "$tmp/b.conf" >/dev/null; verifie "retrait : connect-src d'origine gardé" "$(cat "$tmp/b.conf")" "Header set Content-Security-Policy \"default-src 'self';connect-src 'self' blob:;frame-src 'self';\""
retirer "$tmp/c.conf" >/dev/null; verifie "retrait : sans frame-src" "$(cat "$tmp/c.conf")" "Header set Content-Security-Policy \"default-src 'self';img-src *;\""
verifie "retrait : fichier absent" "$(retirer "$tmp/nexiste.conf")" RIEN
unset EVS_CSP_SANS_APACHE
# Apache qui refuse la configuration, puis le rechargement : fichier remis comme avant
if [ "$(id -u)" = "0" ]; then
  mkdir "$tmp/bin"; printf '#!/bin/sh\nexit ${EVS_T:-0}\n' > "$tmp/bin/apache2ctl"; printf '#!/bin/sh\nexit ${EVS_R:-0}\n' > "$tmp/bin/systemctl"; chmod +x "$tmp"/bin/*
  printf '%s\n' "Header set Content-Security-Policy \"default-src 'self';connect-src ws://10.0.0.5:9599 'self';\"" > "$tmp/f.conf"; cp "$tmp/f.conf" "$tmp/f.avant"
  verifie "retrait : Apache refuse" "$(EVS_T=1 PATH="$tmp/bin:$PATH" retirer "$tmp/f.conf") $(cmp "$tmp/f.conf" "$tmp/f.avant" && echo intact)" "ECHEC_TEST intact"
  verifie "retrait : rechargement refusé" "$(EVS_R=1 PATH="$tmp/bin:$PATH" retirer "$tmp/f.conf") $(cmp "$tmp/f.conf" "$tmp/f.avant" && echo intact)" "ECHEC_RECHARGE intact"
  verifie "retrait : Apache d'accord" "$(PATH="$tmp/bin:$PATH" retirer "$tmp/f.conf") $(grep -c 9599 "$tmp/f.conf")" "OK 0"
fi
if [ "$(id -u)" != "0" ]; then
  verifie "sans droits root" "$(lancer "$tmp/a.conf" 10.0.0.9)" PAS_ROOT
fi
rm -rf "$tmp"
if [ "$echecs" = "0" ]; then echo "Tous les contrôles passés"; else echo "$echecs échec(s)"; exit 1; fi
