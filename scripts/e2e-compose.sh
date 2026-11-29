#!/usr/bin/env bash
# Bout en bout sur la VRAIE image de production, en local comme en CI :
# 1. fichier d'environnement jetable (secrets aléatoires), projet compose isolé « flowlift-e2e », base vide ;
# 2. construction de l'image, PostgreSQL, puis migrate --force et db:seed --force (commandes documentées) ;
# 3. API démarrée et attendue « healthy » (healthcheck Docker sur /health) ;
# 4. scripts/e2e.sh, lancé dans un conteneur du réseau compose (bash, curl, jq) ;
# 5. tout est supprimé à la fin (volumes compris), journaux affichés en cas d'échec.
#   scripts/e2e-compose.sh            Code de sortie 1 au moindre écart.
set -euo pipefail

cd "$(dirname "$0")/.."
export MSYS_NO_PATHCONV=1 # Git Bash sous Windows : chemins des conteneurs laissés tels quels

PROJECT=flowlift-e2e
ENV_FILE=.env.e2e # relatif au projet : compris par Docker sous Linux comme sous Windows (ignoré par git)
COMPOSE=(docker compose -p "$PROJECT" -f docker-compose.prod.yml --env-file "$ENV_FILE")

cleanup() {
    status=$?
    if [ "$status" -ne 0 ]; then
        echo "--- journaux (échec) :" >&2
        "${COMPOSE[@]}" logs --no-color --tail 200 >&2 || true
    fi
    "${COMPOSE[@]}" down -v --remove-orphans > /dev/null 2>&1 || true
    rm -f "$ENV_FILE"
    exit "$status"
}
trap cleanup EXIT

random() { head -c 32 /dev/urandom | base64 | tr -d '/+=\n' | head -c 32; }

sed -e "s#^APP_KEY=.*#APP_KEY=base64:$(head -c 32 /dev/urandom | base64)#" \
    -e "s#^DB_PASSWORD=.*#DB_PASSWORD=$(random)#" \
    -e "s#^APP_URL=.*#APP_URL=http://localhost:18080#" \
    -e "s#^API_PORT=.*#API_PORT=18080#" \
    .env.production.example > "$ENV_FILE"
export FLOWLIFT_ENV_FILE="$ENV_FILE" FLOWLIFT_IMAGE="${FLOWLIFT_IMAGE:-flowlift-api:e2e}"

echo "→ Image de production"
"${COMPOSE[@]}" build api
docker run --rm --entrypoint php "$FLOWLIFT_IMAGE" -r 'echo Imagick::getVersion()["versionString"], PHP_EOL;'
[ "$(docker run --rm --entrypoint id "$FLOWLIFT_IMAGE" -u)" != "0" ] || { echo "L'image tourne en root" >&2; exit 1; }

echo "→ Refus de démarrer sans APP_KEY"
if docker run --rm --env-file "$ENV_FILE" -e APP_KEY= "$FLOWLIFT_IMAGE" true > "$ENV_FILE.refus" 2>&1; then
    echo "L'image a démarré sans APP_KEY" >&2; exit 1
fi
grep -q "Configuration de production incomplète" "$ENV_FILE.refus" || { cat "$ENV_FILE.refus" >&2; exit 1; }
rm -f "$ENV_FILE.refus"

echo "→ PostgreSQL, migrations et données de référence"
"${COMPOSE[@]}" up -d --wait postgres
"${COMPOSE[@]}" run --rm api php artisan migrate --force
"${COMPOSE[@]}" run --rm api php artisan db:seed --force

echo "→ API et planificateur"
"${COMPOSE[@]}" up -d --wait api scheduler
"${COMPOSE[@]}" exec -T scheduler php artisan schedule:list

echo "→ Scénario HTTP"
docker run --rm -i --network "${PROJECT}_default" alpine:3.24 \
    sh -c 'apk add --no-cache -q bash curl jq coreutils > /dev/null && bash -s -- http://api:8080' < scripts/e2e.sh
