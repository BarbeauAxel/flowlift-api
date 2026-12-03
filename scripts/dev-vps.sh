#!/usr/bin/env bash
# API de développement sur le VPS (docs/infra/vps.md, « Dev sur le VPS ») : docker-compose.yml + compose.vps.yml,
# ports liés à l'IP Tailscale, un projet compose par développeur.
#
#   scripts/dev-vps.sh up        démarre PostgreSQL, Adminer et l'API (composer install au premier lancement)
#   scripts/dev-vps.sh down      arrête et supprime les conteneurs (la base est conservée dans son volume)
#   scripts/dev-vps.sh status    conteneurs, mémoire et /health
#   scripts/dev-vps.sh migrate   migrations (et seed des données de référence, automatique en local)
#   scripts/dev-vps.sh seed      relance le seed (idempotent)
#   scripts/dev-vps.sh logs      journaux de l'API (suivi)
#   scripts/dev-vps.sh php …     commande dans le conteneur d'outils, ex. : php artisan test
#
# Variables : FLOWLIFT_DEV_IP (défaut : tailscale ip -4), FLOWLIFT_API_PORT (8000), FLOWLIFT_DB_PORT (5433),
# FLOWLIFT_ADMINER_PORT (8082), COMPOSE_PROJECT_NAME (défaut : flowlift-dev-$USER). Elles peuvent aussi être
# écrites dans le .env (jamais commité).
set -euo pipefail

cd "$(dirname "$0")/.."

if [ -z "${FLOWLIFT_DEV_IP:-}" ] && [ -f .env ]; then
    FLOWLIFT_DEV_IP="$(sed -n 's/^FLOWLIFT_DEV_IP=//p' .env | tail -n1)"
fi
FLOWLIFT_DEV_IP="${FLOWLIFT_DEV_IP:-$(tailscale ip -4 2>/dev/null | head -n1)}"
if [ -z "$FLOWLIFT_DEV_IP" ]; then
    echo "IP Tailscale introuvable : Tailscale est-il connecté (tailscale status) ?" >&2
    exit 1
fi
export FLOWLIFT_DEV_IP

API_PORT="$(sed -n 's/^FLOWLIFT_API_PORT=//p' .env 2>/dev/null | tail -n1)"
API_URL="http://${FLOWLIFT_DEV_IP}:${FLOWLIFT_API_PORT:-${API_PORT:-8000}}"

compose() {
    docker compose -f docker-compose.yml -f compose.vps.yml --profile dev "$@"
}

health() {
    if curl -fsS --max-time 5 "$API_URL/health"; then
        echo "  ($API_URL/health)"
    else
        echo "/health ne répond pas ($API_URL/health)" >&2
        return 1
    fi
}

case "${1:-}" in
    up)
        compose up -d --wait postgres adminer
        if [ ! -f vendor/autoload.php ]; then
            compose run --rm php composer install --no-interaction
        fi
        compose up -d --wait api
        health
        ;;
    down)
        compose down
        ;;
    status)
        compose ps
        docker stats --no-stream --format '{{.Name}}: {{.MemUsage}}' $(compose ps -q) 2>/dev/null || true
        health
        ;;
    migrate)
        compose run --rm php php artisan migrate
        ;;
    seed)
        compose run --rm php php artisan db:seed
        ;;
    logs)
        compose logs -f api
        ;;
    php)
        shift
        compose run --rm php "$@"
        ;;
    *)
        sed -n '2,17p' "$0" | sed 's/^# \{0,1\}//'
        exit 1
        ;;
esac
