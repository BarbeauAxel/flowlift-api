# PHP 8.4 de développement : mêmes extensions que la CI et la production (pdo_pgsql, intl, imagick avec
# ImageMagick 7, zip, pcntl), Composer, et le client PostgreSQL 17 (pg_dump, psql) pour le contrôle de parité du
# schéma (scripts/schema-diff.sh). Alpine 3.24, comme l'image de production (ImageMagick 7.1).
# Utilisée par le service « php » de docker-compose, pour ne dépendre d'aucune installation locale de PHP :
#   docker compose run --rm php composer install
#   docker compose run --rm php php artisan test
FROM php:8.4-cli-alpine3.24

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/

RUN install-php-extensions pdo_pgsql intl imagick zip pcntl \
    && apk add --no-cache bash git unzip postgresql17-client imagemagick-jpeg imagemagick-webp \
    && php -r '$v = Imagick::getVersion()["versionString"]; echo $v, PHP_EOL; if (! str_contains($v, "ImageMagick 7.")) { exit(1); } foreach (["WEBP", "JPEG", "PNG"] as $f) { if (! in_array($f, Imagick::queryFormats(), true)) { fwrite(STDERR, "Imagick sans $f\n"); exit(1); } }'

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# memory_limit relevé pour Larastan ; dates en UTC comme en production ; envois d'image de 5 Mo (+ enveloppe).
RUN { echo 'memory_limit=1G'; echo 'date.timezone=UTC'; echo 'upload_max_filesize=6M'; echo 'post_max_size=6M'; } > /usr/local/etc/php/conf.d/flowlift.ini

ENV COMPOSER_HOME=/tmp/composer
WORKDIR /app
