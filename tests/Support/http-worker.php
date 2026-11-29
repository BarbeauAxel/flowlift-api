<?php

/*
| Processus de test indépendant : démarre l'application (environnement « testing », sa propre connexion à la base),
| écrit « ready », attend que le fichier $argv[4] existe (barrière : tous les processus partent ensemble), puis
| envoie UNE requête au vrai noyau HTTP (middlewares, Sanctum, routes) et écrit le statut de la réponse.
|
| Usage : php tests/Support/http-worker.php <MÉTHODE> <uri> <jeton d'accès> <fichier de départ> [corps JSON]
*/

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

[, $method, $uri, $accessToken, $startFile] = $argv;
$body = $argv[5] ?? null; // corps JSON facultatif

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

$server = ['HTTP_AUTHORIZATION' => 'Bearer '.$accessToken, 'HTTP_ACCEPT' => 'application/json'];
if ($body !== null) {
    $server['CONTENT_TYPE'] = 'application/json';
}
$request = Request::create($uri, $method, server: $server, content: $body);
$response = $kernel->handle($request);
fwrite(STDOUT, 'status:'.$response->getStatusCode()."\n");
fwrite(STDOUT, 'body:'.base64_encode((string) $response->getContent())."\n");
$kernel->terminate($request, $response);
