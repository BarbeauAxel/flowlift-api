# syntax=docker/dockerfile:1
#
# Image de production de l'API Flowlift : FrankenPHP (Caddy + PHP 8.4) en mode CLASSIQUE, sans Octane.
#   docker build -f docker/production/Dockerfile -t flowlift-api .
# Utilisée par docker-compose.prod.yml (services api et scheduler). Voir la section « Production » du README.

# ----- Base : PHP 8.4, extensions et ImageMagick 7 (même version majeure que la CI) -----
FROM dunglas/frankenphp:1-php8.4-alpine AS base

RUN install-php-extensions pdo_pgsql intl imagick opcache pcntl \
    # Coders d'ImageMagick nécessaires au traitement des images (JPEG, WebP ; PNG est dans le paquet principal).
    && apk add --no-cache imagemagick-jpeg imagemagick-webp \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    # Refus du build si Imagick n'est pas en version 7 ou s'il lui manque un format.
    && php -r '$v = Imagick::getVersion()["versionString"]; echo $v, PHP_EOL; if (! str_contains($v, "ImageMagick 7.")) { exit(1); } foreach (["WEBP", "JPEG", "PNG"] as $f) { if (! in_array($f, Imagick::queryFormats(), true)) { fwrite(STDERR, "Imagick sans $f\n"); exit(1); } }'

COPY docker/production/php.ini "$PHP_INI_DIR/conf.d/zz-flowlift.ini"

# ----- Build : dépendances Composer sans dev, caches des routes et des événements -----
FROM base AS build

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /app
ENV COMPOSER_HOME=/tmp/composer APP_ENV=production

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

COPY . .
# config:cache n'est PAS fait ici : il figerait les variables du build (vides). L'entrypoint le fait au démarrage.
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative --no-interaction \
    && php artisan package:discover --ansi \
    && php artisan route:cache \
    && php artisan event:cache \
    && rm -rf /tmp/composer

# ----- Image finale -----
FROM base

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr_json \
    FLOWLIFT_STORAGE_PATH=/var/lib/flowlift/files

WORKDIR /app

# Utilisateur non root : il possède seulement ce qui doit être écrit (storage, caches, fichiers, Caddy).
RUN addgroup -S -g 1000 flowlift && adduser -S -D -H -u 1000 -G flowlift flowlift

COPY --from=build --chown=root:root /app /app
COPY docker/production/Caddyfile /etc/frankenphp/Caddyfile
COPY --chmod=755 docker/production/entrypoint.sh /usr/local/bin/flowlift-entrypoint

RUN mkdir -p /var/lib/flowlift/files /app/storage/framework/cache /app/storage/framework/views /app/storage/logs \
    && chown -R flowlift:flowlift /app/storage /app/bootstrap/cache /var/lib/flowlift /data /config

USER flowlift

EXPOSE 8080
VOLUME ["/var/lib/flowlift/files"]

HEALTHCHECK --interval=10s --timeout=5s --start-period=20s --retries=3 \
    CMD wget -qO- http://127.0.0.1:8080/health | grep -q Healthy || exit 1

ENTRYPOINT ["flowlift-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile", "--adapter", "caddyfile"]
