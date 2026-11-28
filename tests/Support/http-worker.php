<?php

/*
| Processus de test indépendant : démarre l'application (environnement « testing », sa propre connexion à la base),
| écrit « ready », attend que le fichier $argv[4] existe (barrière : tous les processus partent ensemble), puis
| envoie UNE requête au vrai noyau HTTP (middlewares, Sanctum, routes) et écrit le statut de la réponse.
|
| Usage : php tests/Support/http-worker.php <MÉTHODE> <uri> <jeton d'accès> <fichier de départ>
*/

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

[, $method, $uri, $accessToken, $startFile] = $argv;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

fwrite(STDOUT, "ready\n");
fflush(STDOUT);

$deadline = hrtime(true) + 30_000_000_000;
while (! file_exists($startFile)) {
    if (hrtime(true) > $deadline) {
        fwrite(STDERR, "Pas de signal de départ.\n");
        exit(1);
    }
    usleep(500);
}

$request = Request::create($uri, $method, server: [
    'HTTP_AUTHORIZATION' => 'Bearer '.$accessToken,
    'HTTP_ACCEPT' => 'application/json',
]);
$response = $kernel->handle($request);
fwrite(STDOUT, 'status:'.$response->getStatusCode()."\n");
$kernel->terminate($request, $response);
