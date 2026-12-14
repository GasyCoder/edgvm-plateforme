#!/usr/bin/env bash
# Met en ligne la plateforme sur le serveur (o2switch) par SSH.
#
#   scripts/deployer.sh            # construit l'interface, envoie le code, migre, met en cache
#   scripts/deployer.sh --sans-construire
#
# Aucun secret ici : le .env de production n'existe que sur le serveur (~/edgvm-plateforme-app/.env, droits 600).
# Les fichiers déposés (photos, justificatifs, réglages) restent dans storage/ sur le serveur et ne sont jamais écrasés.
# L'APK (public/application/) s'envoie à part : scripts/publier-apk.sh.
set -euo pipefail

racine="$(cd "$(dirname "$0")/.." && pwd)"
hote="${HOTE_DEPLOIEMENT:-umg}"
dossier="${DOSSIER_DEPLOIEMENT:-edgvm-plateforme-app}"
adresse="${ADRESSE_PUBLIQUE:-https://plateforme-edgvm.mahajanga-univ.mg}"
options_ssh=(-o RemoteCommand=none -o RequestTTY=no -o ConnectTimeout=20 -o ServerAliveInterval=15 -o ServerAliveCountMax=4)
ssh_cmd=(ssh "${options_ssh[@]}" "$hote")

# La liaison avec le serveur se fige parfois : un envoi immobile 45 secondes est repris là où il en était, trois fois au plus.
envoyer() {
  local essai
  for essai in 1 2 3; do
    if rsync -az --timeout=45 --chmod=D755,F644 -e "ssh ${options_ssh[*]}" "$@"; then return 0; fi
    echo "Envoi interrompu (essai $essai sur 3)." >&2
  done
  return 1
}

if [ "${1:-}" != "--sans-construire" ]; then
  "$racine/scripts/construire.sh" --compresse
fi

# Les fichiers de la nouvelle version arrivent avant la page qui les demande, et ceux des versions précédentes restent 30 jours :
# une plateforme déjà ouverte, ou ouverte pendant l'envoi, trouve toujours ses fichiers (sinon : page blanche).
echo "Envoi de l'interface ..."
envoyer "$racine/backend/public/_nuxt/" "$hote:$dossier/public/_nuxt/"

echo "Envoi du code vers $hote:~/$dossier ..."
envoyer --delete \
  --exclude='.env' --exclude='.env.*' \
  --exclude='/storage/' --exclude='/vendor/' --exclude='/node_modules/' --exclude='/tests/' \
  --exclude='/bootstrap/cache/*.php' --exclude='/database/*.sqlite*' \
  --exclude='/public/_nuxt/' --exclude='/public/hot' --exclude='/public/storage' --exclude='/public/.well-known/' --exclude='/public/application/' \
  --exclude='.phpunit*' --exclude='phpunit.xml' --exclude='.git*' --exclude='.idea' --exclude='.vscode' \
  --exclude='AGENTS.md' --exclude='CLAUDE.md' --exclude='.claude' --exclude='.agents' --exclude='boost.json' --exclude='.mcp.json' \
  "$racine/backend/" "$hote:$dossier/"

# Ménage seulement après une construction : les fichiers de la version en ligne viennent d'être renouvelés.
if [ "${1:-}" != "--sans-construire" ]; then
  "${ssh_cmd[@]}" "find $dossier/public/_nuxt -type f -mtime +30 -delete"
fi

"${ssh_cmd[@]}" bash -s -- "$dossier" <<'DISTANT'
set -euo pipefail
chmod 711 "$HOME/$1"
cd "$HOME/$1"
chmod 755 artisan
mkdir -p storage/app/private storage/framework/{cache/data,sessions,views} storage/logs bootstrap/cache
chmod -R u+rwX,go-rwx storage bootstrap/cache
[ -f .env ] || { echo "Pas de .env sur le serveur : à créer avant le premier déploiement." >&2; exit 1; }
chmod 600 .env
composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet
php artisan migrate --force --no-interaction
php artisan optimize:clear --quiet
php artisan optimize --quiet
php artisan queue:restart --quiet
echo "Plateforme à jour : $(php artisan --version)"
DISTANT

# Cache de Cloudflare : un fichier absent du centre le plus proche (Johannesburg pour Madagascar) met 2 à 3 s à venir de France,
# contre 0,2 s quand il y est. On demande donc chaque fichier de la nouvelle version une fois, depuis ce poste, par l'adresse publique.
if [ "${1:-}" != "--sans-construire" ]; then
  echo "Préparation du cache de Cloudflare ..."
  agent='Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'
  grep -oE '"/(_nuxt|fonts)/[^"]+"' "$racine/backend/public/sw.js" | tr -d '"' | sort -u \
    | xargs -P 8 -I{} curl -s -o /dev/null --max-time 60 -A "$agent" -H 'Accept-Encoding: gzip, deflate, br, zstd' -w '%{http_code}\n' "$adresse{}" \
    | sort | uniq -c | sed 's/^/  /' || echo "Cache non préparé (sans effet sur la mise en ligne)." >&2
fi
