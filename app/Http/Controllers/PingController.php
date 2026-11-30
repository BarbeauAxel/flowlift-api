<?php

namespace App\Http\Controllers;

use App\Actions\Ping\EchoMessage;
use App\Http\Requests\Ping\EchoRequest;
use App\Http\Resources\EchoResource;
use App\OpenApi\ApiOperation;
use App\Support\Json;
use Illuminate\Http\JsonResponse;

/**
 * Fonctionnalité d'exemple (présente dans le contrat docs/openapi.json de csharp-v1), qui illustre les
 * conventions : contrôleur fin, Form Request, Action, Resource. À supprimer avec la version C#.
 */
final class PingController extends Controller
{
    /**
     * Renvoie l'heure du serveur.
     */
    #[ApiOperation(id: 'GetPing', tag: 'Ping', summary: 'Renvoie l\'heure du serveur.', responses: [200 => 'PingResponse'])]
    public function show(): JsonResponse
    {
        return response()->json(['serverTime' => Json::date(now())]);
    }

    /**
     * Renvoie le message reçu (démonstration de la validation).
     */
    #[ApiOperation(id: 'Echo', tag: 'Ping', summary: 'Renvoie le message reçu (démonstration de la validation).', body: 'EchoRequest', responses: [200 => 'EchoResponse'])]
    public function echo(EchoRequest $request, EchoMessage $action): EchoResource
    {
        return new EchoResource($action->handle($request->message(), $request->repeat()));
    }
}
