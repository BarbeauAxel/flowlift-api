#!/usr/bin/env bash
# Test de bout en bout de l'image de production, par HTTP réel (docker-compose.prod.yml démarré, base migrée et
# semée). Couvre ce que Pest ne voit pas : FrankenPHP, en-têtes, multipart en PUT, fichiers servis sous /files.
#   scripts/e2e.sh [URL de base, défaut http://127.0.0.1:8080]
# Prérequis : bash, curl, jq. Code de sortie 1 au moindre écart.
set -euo pipefail

BASE="${1:-http://127.0.0.1:8080}"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
BENCH_PRESS=00000000-0000-7000-8000-000500000001
WEIGHT=00000000-0000-7000-8000-000300000001

fail() { echo "ÉCHEC : $*" >&2; [ -f "$WORK/body" ] && { echo "--- corps :" >&2; head -c 2000 "$WORK/body" >&2; echo >&2; }; exit 1; }
step() { echo "→ $*"; }

# call MÉTHODE CHEMIN [arguments curl…] : STATUS, corps dans $WORK/body, en-têtes dans $WORK/headers.
call() {
    local method=$1 path=$2
    shift 2
    STATUS=$(curl -sS -X "$method" -o "$WORK/body" -D "$WORK/headers" -w '%{http_code}' "$@" "$BASE$path") || fail "$method $path : pas de réponse"
}
expect_status() { [ "$STATUS" = "$1" ] || fail "statut $STATUS au lieu de $1"; }
header() { grep -i "^$1:" "$WORK/headers" | head -n1 | cut -d: -f2- | tr -d '\r' | sed 's/^ *//'; }
json() { jq -er "$1" "$WORK/body" || fail "champ $1 absent"; }
uuid() { cat /proc/sys/kernel/random/uuid; }
utc_ago() { date -u -d "@$(( $(date +%s) - $1 ))" +%Y-%m-%dT%H:%M:%SZ; }

step "GET /health et en-têtes de sécurité"
call GET /health
expect_status 200
[ "$(cat "$WORK/body")" = "Healthy" ] || fail "/health ne répond pas Healthy"
[ "$(header X-Content-Type-Options)" = "nosniff" ] || fail "X-Content-Type-Options absent"
[ "$(header X-Frame-Options)" = "DENY" ] || fail "X-Frame-Options absent"
[ "$(header Referrer-Policy)" = "no-referrer" ] || fail "Referrer-Policy absent"
[ -n "$(header X-Request-Id)" ] || fail "X-Request-Id absent"
[ -z "$(header Server)" ] || fail "en-tête Server présent : $(header Server)"
[ -z "$(header X-Powered-By)" ] || fail "en-tête X-Powered-By présent"

step "Pas de documentation ni de détail d'erreur en production"
call GET /docs/api
expect_status 401
[ "$(header Content-Type)" = "application/problem+json" ] || fail "401 sans ProblemDetails"

SUFFIX="$(date +%s)$RANDOM"
EMAIL="e2e-$SUFFIX@example.com"
PASSWORD="Motdepasse1"

step "POST /auth/register"
call POST /auth/register -H 'Content-Type: application/json' \
    -d "{\"email\":\"$EMAIL\",\"username\":\"e2e_$SUFFIX\",\"password\":\"$PASSWORD\"}"
expect_status 201
json .accessToken > /dev/null

step "POST /auth/login"
call POST /auth/login -H 'Content-Type: application/json' -d "{\"email\":\"$EMAIL\",\"password\":\"$PASSWORD\"}"
expect_status 200
TOKEN="$(json .accessToken)"
AUTH=(-H "Authorization: Bearer $TOKEN")

step "PUT /me/avatar en multipart (PNG 1×1)"
printf '%s' 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' | base64 -d > "$WORK/avatar.png"
call PUT /me/avatar "${AUTH[@]}" -F "file=@$WORK/avatar.png;type=image/png"
expect_status 200
AVATAR_URL="$(json .avatarUrl)"
[[ "$AVATAR_URL" =~ ^/files/[0-9]{4}/[0-9]{2}/[0-9a-f]{32}\.webp$ ]] || fail "avatarUrl inattendue : $AVATAR_URL"

step "GET $AVATAR_URL (WebP servi sous /files)"
call GET "$AVATAR_URL"
expect_status 200
[ "$(header Content-Type)" = "image/webp" ] || fail "Content-Type $(header Content-Type)"
[ "$(head -c 4 "$WORK/body")" = "RIFF" ] && [ "$(dd if="$WORK/body" bs=1 skip=8 count=4 2>/dev/null)" = "WEBP" ] || fail "le fichier n'est pas un WebP"
[[ "$(header Cache-Control)" == *immutable* ]] || fail "Cache-Control sans immutable"

step "GET /me renvoie l'avatar"
call GET /me "${AUTH[@]}"
expect_status 200
[ "$(json .avatarUrl)" = "$AVATAR_URL" ] || fail "avatarUrl différente dans /me"

SESSION_ID="$(uuid)"
SESSION="{\"startedAt\":\"$(utc_ago 7200)\",\"endedAt\":\"$(utc_ago 3600)\",\"score\":99,\"exercises\":[{\"id\":\"$(uuid)\",\"exerciseId\":\"$BENCH_PRESS\",\"sets\":[{\"id\":\"$(uuid)\",\"type\":\"Warmup\",\"reps\":10,\"values\":[{\"metricId\":\"$WEIGHT\",\"value\":40}]},{\"id\":\"$(uuid)\",\"reps\":10,\"values\":[{\"metricId\":\"$WEIGHT\",\"value\":100}]}]}]}"

step "PUT /sessions/$SESSION_ID (création)"
call PUT "/sessions/$SESSION_ID" "${AUTH[@]}" -H 'Content-Type: application/json' -d "$SESSION"
expect_status 201
[ "$(header Location)" = "/sessions/$SESSION_ID" ] || fail "Location $(header Location)"
[ "$(json .volumeKg)" = "1000" ] || fail "volumeKg $(json .volumeKg) au lieu de 1000"
[ "$(jq -r .score "$WORK/body")" = "null" ] || fail "score non ignoré"
cp "$WORK/body" "$WORK/created.json"

step "PUT /sessions/$SESSION_ID (renvoi identique : 200, même séance)"
call PUT "/sessions/$SESSION_ID" "${AUTH[@]}" -H 'Content-Type: application/json' -d "$SESSION"
expect_status 200
[ "$(jq -S . "$WORK/body")" = "$(jq -S . "$WORK/created.json")" ] || fail "le renvoi ne donne pas la même séance"

step "GET /sessions"
call GET /sessions "${AUTH[@]}"
expect_status 200
[ "$(json .totalCount)" = "1" ] || fail "totalCount $(json .totalCount)"
[ "$(json '.items[0].id')" = "$SESSION_ID" ] || fail "séance absente de la liste"
[ "$(json '.items[0].volumeKg')" = "1000" ] || fail "volumeKg de la liste"
[ "$(json '.items[0].durationSeconds')" = "3600" ] || fail "durationSeconds de la liste"

step "GET /me/stats"
call GET /me/stats "${AUTH[@]}"
expect_status 200
[ "$(jq -c . "$WORK/body")" = '{"sessionsCount":1,"totalDurationSeconds":3600,"totalVolumeKg":1000}' ] || fail "stats inattendues"

step "GET /health"
call GET /health
expect_status 200

echo "✓ Test de bout en bout réussi ($BASE)"
