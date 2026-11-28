<?php

/*
| Réglages propres à Flowlift (docs/spec/00-conventions.md). Aucun secret ici.
*/

return [
    'limits' => [
        // Taille maximale d'un corps de requête (1 Mo) ; les routes d'envoi d'image la relèvent (5 Mo + 64 Ko).
        'max_request_body_bytes' => (int) env('LIMITS_MAX_REQUEST_BODY_BYTES', 1024 * 1024),
    ],
];
