<?php

/*
| Réglages propres à Flowlift (docs/spec/00-conventions.md). Aucun secret ici.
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
];
