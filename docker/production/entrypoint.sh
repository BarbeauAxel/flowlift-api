#!/bin/sh
# Entrypoint de l'image de production, pour TOUTE commande (API, planificateur, migrate…) :
# 1. refuse de démarrer si une variable obligatoire manque (message clair, code 1) ;
# 2. met la configuration en cache à partir des variables d'environnement du CONTENEUR (pas celles du build :
#    un config:cache au build figerait des valeurs vides et ignorerait celles du serveur) ;
# 3. lance la commande demandée.
set -e

php artisan flowlift:check-production
php artisan config:cache --no-interaction > /dev/null

exec "$@"
