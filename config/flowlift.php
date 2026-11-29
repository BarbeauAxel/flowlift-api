<?php

/*
| Réglages propres à Flowlift (docs/spec/00-conventions.md, 01-auth.md). Aucun secret ici.
*/

return [
    'limits' => [
        // Taille maximale d'un corps de requête (1 Mo) ; les routes d'envoi d'image la relèvent (5 Mo + 64 Ko).
        'max_request_body_bytes' => (int) env('LIMITS_MAX_REQUEST_BODY_BYTES', 1024 * 1024),
    ],

    'seed' => [
        // Données de référence semées automatiquement après « migrate » en local et en test (au démarrage en
        // C#) ; en production : « php artisan db:seed --force ». FLOWLIFT_SKIP_AUTO_SEED=1 désactive ce seed
        // automatique (contrôle de parité du schéma).
        'automatic' => ! (bool) env('FLOWLIFT_SKIP_AUTO_SEED', false),
    ],

    // Jetons (section « Jwt » de la version C#).
    'tokens' => [
        // Durée du jeton d'accès (Jwt:AccessTokenMinutes), portée par le jeton Sanctum lui-même (expires_at).
        'access_token_minutes' => (int) env('AUTH_ACCESS_TOKEN_MINUTES', 15),
        // Durée de chaque refresh token, renouvelée à chaque rotation (Jwt:RefreshTokenDays).
        'refresh_token_days' => (int) env('AUTH_REFRESH_TOKEN_DAYS', 30),
        // Délai pendant lequel un refresh token déjà remplacé donne 409 refresh_in_progress au lieu d'une
        // détection de vol (Jwt:RefreshReuseGraceSeconds).
        'refresh_reuse_grace_seconds' => (int) env('AUTH_REFRESH_REUSE_GRACE_SECONDS', 30),
    ],

    // Table rôle → permissions gardée en cache (RolePermissionCache.Duration en C#).
    'permission_cache_seconds' => 300,

    // Limites par IP et par fenêtre d'une minute (section « RateLimiting »).
    'rate_limiting' => [
        'auth' => (int) env('RATE_LIMIT_AUTH_PER_MINUTE', 10),
        'username_availability' => (int) env('RATE_LIMIT_USERNAME_AVAILABILITY_PER_MINUTE', 60),
    ],

    // Fichiers envoyés (disque « pictures » de config/filesystems.php) : préfixe des URL publiques, relatif
    // (« /files ») ou absolu (« https://api.flowlift.app/files »).
    'storage' => [
        'public_base_url' => env('FLOWLIFT_STORAGE_PUBLIC_BASE_URL') ?: '/files',
        // Dossier des fichiers tel que configuré (obligatoire en production : volume persistant), sans repli.
        'path' => env('FLOWLIFT_STORAGE_PATH'),
    ],

    // Reverse proxy (section « ForwardedHeaders » de la version C#) : X-Forwarded-For et X-Forwarded-Proto ne sont
    // lus que si FORWARDED_HEADERS_ENABLED vaut true, et seulement depuis TRUSTED_PROXIES (obligatoire alors).
    'forwarded_headers' => [
        'enabled' => (bool) env('FORWARDED_HEADERS_ENABLED', false),
    ],

    // Purge nocturne des refresh tokens (3 h UTC), section « RefreshTokenPurge ».
    'refresh_token_purge' => [
        'enabled' => (bool) env('REFRESH_TOKEN_PURGE_ENABLED', true),
    ],
];
