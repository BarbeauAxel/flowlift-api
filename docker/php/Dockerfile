# PHP 8.4 de développement : mêmes extensions que la CI (pdo_pgsql, intl, imagick, zip) et Composer.
# Utilisée par le service « php » de docker-compose, pour ne dépendre d'aucune installation locale de PHP :
#   docker compose run --rm php composer install
#   docker compose run --rm php php artisan test
FROM php:8.4-cli-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git unzip libpq-dev libicu-dev libzip-dev libmagickwand-dev \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql intl zip pcntl \
    && pecl install imagick \
    && docker-php-ext-enable imagick \
    && apt-get purge -y --auto-remove \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# memory_limit relevé pour Larastan ; dates en UTC comme en production.
RUN { echo 'memory_limit=1G'; echo 'date.timezone=UTC'; } > /usr/local/etc/php/conf.d/flowlift.ini

ENV COMPOSER_HOME=/tmp/composer
WORKDIR /app
