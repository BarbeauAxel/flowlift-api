# PHP 8.4 de développement : mêmes extensions que la CI (pdo_pgsql, intl, imagick, zip), Composer, et le client
# PostgreSQL 17 (pg_dump, psql) pour le contrôle de parité du schéma (scripts/schema-diff.sh).
# Utilisée par le service « php » de docker-compose, pour ne dépendre d'aucune installation locale de PHP :
#   docker compose run --rm php composer install
#   docker compose run --rm php php artisan test
FROM php:8.4-cli-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends ca-certificates curl gnupg \
    && curl -fsSL https://www.postgresql.org/media/keys/ACCC4CF8.asc | gpg --dearmor -o /usr/share/keyrings/pgdg.gpg \
    && echo "deb [signed-by=/usr/share/keyrings/pgdg.gpg] https://apt.postgresql.org/pub/repos/apt bookworm-pgdg main" \
        > /etc/apt/sources.list.d/pgdg.list \
    && apt-get update \
    && apt-get install -y --no-install-recommends \
        git unzip libpq-dev libicu-dev libzip-dev libmagickwand-dev postgresql-client-17 \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql intl zip pcntl \
    && pecl install imagick \
    && docker-php-ext-enable imagick \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# memory_limit relevé pour Larastan ; dates en UTC comme en production ; envois d'image de 5 Mo (+ enveloppe).
RUN { echo 'memory_limit=1G'; echo 'date.timezone=UTC'; echo 'upload_max_filesize=6M'; echo 'post_max_size=6M'; } > /usr/local/etc/php/conf.d/flowlift.ini

ENV COMPOSER_HOME=/tmp/composer
WORKDIR /app
