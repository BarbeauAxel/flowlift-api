#!/usr/bin/env bash
# Contrôle de parité du schéma : le schéma produit par les migrations Laravel doit être IDENTIQUE à celui de la
# version C# (docs/sql/schema-csharp.sql), noms de contraintes et d'index compris.
#
# 1. charge docs/sql/schema-csharp.sql dans une base temporaire ;
# 2. applique les migrations Laravel dans une autre base temporaire (sans seed) ;
# 3. exporte les deux schémas (pg_dump --schema-only --no-owner --no-privileges), les normalise et les compare.
# Seules différences tolérées : les tables propres à Laravel autorisées (migrations, personal_access_tokens,
# cache, cache_locks) et __EFMigrationsHistory (propre à EF Core).
#
# Prérequis : PHP 8.4, psql / pg_dump / createdb / dropdb 17. Connexion : DB_HOST, DB_PORT, DB_USERNAME,
# DB_PASSWORD (comme Laravel). En local : docker compose run --rm php scripts/schema-diff.sh
# Code de sortie : 0 si identiques, 1 au moindre écart (le diff est affiché).
set -euo pipefail

cd "$(dirname "$0")/.."

export PGHOST="${DB_HOST:-127.0.0.1}"
export PGPORT="${DB_PORT:-5433}"
export PGUSER="${DB_USERNAME:-flowlift}"
export PGPASSWORD="${DB_PASSWORD:-flowlift}"

IGNORED_TABLES=(__EFMigrationsHistory migrations personal_access_tokens cache cache_locks)
REFERENCE_DB="flowlift_schema_csharp"
LARAVEL_DB="flowlift_schema_laravel"
WORK="$(mktemp -d)"

cleanup() {
    dropdb --if-exists "$REFERENCE_DB" >/dev/null 2>&1 || true
    dropdb --if-exists "$LARAVEL_DB" >/dev/null 2>&1 || true
    rm -rf "$WORK"
}
trap cleanup EXIT

dropdb --if-exists "$REFERENCE_DB"
dropdb --if-exists "$LARAVEL_DB"
createdb "$REFERENCE_DB"
createdb "$LARAVEL_DB"

echo "→ Schéma de référence (docs/sql/schema-csharp.sql)"
psql --quiet --no-psqlrc -v ON_ERROR_STOP=1 -d "$REFERENCE_DB" -f docs/sql/schema-csharp.sql >/dev/null

echo "→ Migrations Laravel"
DB_DATABASE="$LARAVEL_DB" FLOWLIFT_SKIP_AUTO_SEED=1 php artisan migrate --force --no-interaction >/dev/null

dump() {
    pg_dump --schema-only --no-owner --no-privileges -d "$1" > "$WORK/$1.sql"
    php scripts/normalize-schema.php "$WORK/$1.sql" "${IGNORED_TABLES[@]}" > "$WORK/$1.normalized.sql"
}
dump "$REFERENCE_DB"
dump "$LARAVEL_DB"

echo "→ Comparaison (ignorées : ${IGNORED_TABLES[*]})"
if diff -u --label "csharp-v1 (docs/sql/schema-csharp.sql)" --label "laravel (migrations)" \
    "$WORK/$REFERENCE_DB.normalized.sql" "$WORK/$LARAVEL_DB.normalized.sql"; then
    echo "✓ Schémas identiques ($(grep -c '^CREATE TABLE' "$WORK/$LARAVEL_DB.normalized.sql") tables)."
else
    echo "✗ Le schéma Laravel diffère du schéma C# (voir le diff ci-dessus)." >&2
    exit 1
fi
