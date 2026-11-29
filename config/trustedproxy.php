<?php

/*
| Proxys de confiance (section « ForwardedHeaders » de la version C#). Derrière un reverse proxy, X-Forwarded-For
| et X-Forwarded-Proto ne sont crus que s'ils viennent d'une adresse listée ici : sinon n'importe quel client
| choisirait son IP et contournerait le rate limiting. Liste vide (par défaut) : aucun proxy n'est cru.
| Adresses exactes ou réseaux CIDR, séparés par des virgules : TRUSTED_PROXIES=10.0.0.5,172.16.0.0/12
| Les en-têtes crus sont fixés dans bootstrap/app.php (X-Forwarded-For et X-Forwarded-Proto seulement).
*/

// Désactivé par défaut, comme ForwardedHeaders:Enabled en C# : FORWARDED_HEADERS_ENABLED=true active la lecture,
// et TRUSTED_PROXIES est alors obligatoire en production (flowlift:check-production).
$enabled = (bool) env('FORWARDED_HEADERS_ENABLED', false);
$proxies = array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', '')))));

return [
    'proxies' => ! $enabled || $proxies === [] ? null : $proxies,
];
