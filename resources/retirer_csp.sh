#!/usr/bin/env bash
# Retire de la politique de sécurité d'Apache ce que autoriser_csp.sh y a ajouté, puis ses copies security.conf.evs-<date> quand plus aucun lecteur n'y est.
# Lancé (root) par « Tout effacer », ou par « Retirer l'autorisation » d'un équipement. Usage : bash retirer_csp.sh [IPv4 du lecteur]   (sans adresse : tous les lecteurs)
# Sortie : une ligne, premier mot : OK, RIEN (rien à retirer), PAS_ROOT, IP_INVALIDE, FORMAT, ECHEC_TEST ou ECHEC_RECHARGE (fichier remis comme avant).
# Variables pour les tests : EVS_CSP_FICHIER, EVS_CSP_SANS_APACHE=1 (ni test, ni rechargement, ni contrôle root), comme autoriser_csp.sh.
set -u
fichier="${EVS_CSP_FICHIER:-/etc/apache2/conf-available/security.conf}"
sans_apache="${EVS_CSP_SANS_APACHE:-0}"
toutes='ws://[0-9.]+:9599'
adresse="$toutes"
if [ "$#" -gt 0 ]; then
  if ! printf '%s' "$1" | grep -Eq '^([0-9]{1,3}\.){3}[0-9]{1,3}$' || [ "$(printf '%s' "$1" | wc -l)" != "0" ]; then
    echo "IP_INVALIDE"; exit 2
  fi
  adresse="ws://$(printf '%s' "$1" | sed 's/\./\\./g'):9599"
fi

# Copies laissées par autoriser_csp.sh : seulement son nom exact, suivi de 14 chiffres
copies() { find "$(dirname "$fichier")" -maxdepth 1 -type f -regextype posix-extended -regex ".*/$(basename "$fichier" | sed 's/\./\\./g')\.evs-[0-9]{14}" "$@" 2>/dev/null; }
present() { [ -f "$fichier" ] && grep "Content-Security-Policy" "$fichier" | grep -Eq " ${1:-$adresse}"; }

if ! present && { present "$toutes" || [ -z "$(copies)" ]; }; then
  echo "RIEN"; exit 0
fi
if [ "$sans_apache" != "1" ] && [ "$(id -u)" != "0" ]; then
  echo "PAS_ROOT"; exit 5
fi
if present; then
  avant="$(mktemp)" && cp -p "$fichier" "$avant" || { echo "FORMAT copie impossible"; exit 6; }
  # La directive entière si elle a été ajoutée par le plugin (adresse à la fin, ou au début quand elle ne dit rien de plus que default-src), sinon seulement les adresses
  sed -i -E "/Content-Security-Policy/ { s~connect-src( ${adresse})* 'self' file: data: blob: filesystem:( ${adresse})+;~~g; /default-src 'self' file: data: blob: filesystem:;/ s~connect-src( ${adresse})+ 'self' file: data: blob: filesystem:;~~g; s~ ${adresse}~~g }" "$fichier"
  if present; then
    cat "$avant" > "$fichier"; rm -f "$avant"; echo "FORMAT"; exit 7
  fi
  if [ "$sans_apache" != "1" ]; then
    if ! apache2ctl configtest >/dev/null 2>&1; then
      cat "$avant" > "$fichier"; rm -f "$avant"; echo "ECHEC_TEST"; exit 8
    fi
    if ! systemctl reload apache2 >/dev/null 2>&1; then
      cat "$avant" > "$fichier"; rm -f "$avant"; systemctl reload apache2 >/dev/null 2>&1; echo "ECHEC_RECHARGE"; exit 9
    fi
  fi
  rm -f "$avant"
fi
# Un autre lecteur est encore autorisé : les copies restent
present "$toutes" || copies -delete
echo "OK"
exit 0
