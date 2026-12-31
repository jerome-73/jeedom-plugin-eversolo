#!/usr/bin/env bash
# Construit le ZIP du plugin : bash dev/construire-zip.sh [dossier de sortie, défaut /tmp]
# 1. écrit plugin_info/build.json : build = base (100, ou EVS_BUILD_BASE) + nombre de commits git (git rev-list --count HEAD), commit court (suivi de + si des fichiers
#    ne sont pas commités) et date de Paris ; ce fichier n'est pas versionné, il n'existe que dans le ZIP
# 2. zippe seulement les dossiers du plugin et la licence : tout autre dossier du dépôt reste dehors (le ZIP n'a pas de dossier racine)
# Entrée : version lue dans plugin_info/info.json. Sortie : <dossier>/eversolo-vX.Y.Z.zip et sa somme sha256.
set -euo pipefail
cd "$(dirname "$0")/.."
sortie="${1:-/tmp}"
version=$(python3 -c "import json;print(json.load(open('plugin_info/info.json'))['pluginVersion'])")
build=$((${EVS_BUILD_BASE:-100} + $(git rev-list --count HEAD)))
commit=$(git rev-parse --short HEAD)
# Fichiers modifiés ou non suivis (hors build.json lui-même) : le ZIP ne correspond pas exactement au commit
if [ -n "$(git status --porcelain | grep -v 'plugin_info/build.json' || true)" ]; then commit="$commit+"; fi
date_paris=$(TZ=Europe/Paris date +"%d/%m/%Y %H:%M")
printf '{\n\t"build": %s,\n\t"commit": "%s",\n\t"date": "%s"\n}\n' "$build" "$commit" "$date_paris" > plugin_info/build.json
tmp=$(mktemp -d)
git ls-files -co --exclude-standard -- core desktop docs mobile plugin_info resources LICENSE | xargs -I{} cp --parents {} "$tmp/"
# build.json est ignoré par git (non versionné) : on l'ajoute à la main
cp --parents plugin_info/build.json "$tmp/"
rm -f "$sortie/eversolo-v$version.zip"
(cd "$tmp" && zip -qr "$sortie/eversolo-v$version.zip" .)
rm -rf "$tmp"
echo "ZIP $sortie/eversolo-v$version.zip (build $build, commit $commit, $date_paris)"
sha256sum "$sortie/eversolo-v$version.zip"
