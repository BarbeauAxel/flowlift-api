<?php

/*
| Connexion Google (section « Google » de la version C#).
*/

return [
    // Identifiants client OAuth acceptés comme audience du idToken (Android, iOS, web), séparés par des virgules.
    // Liste vide : TOUT jeton est refusé (sinon un jeton émis pour n'importe quelle application serait accepté).
    'client_ids' => array_values(array_filter(array_map('trim', explode(',', (string) env('GOOGLE_CLIENT_IDS', ''))))),
];
