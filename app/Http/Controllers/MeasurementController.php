<?php

namespace App\Http\Controllers;

use App\Actions\Me\CurrentAccount;
use App\Actions\Me\Measurements;
use App\Http\Requests\Me\CreateMeasurementRequest;
use App\Http\Requests\Me\ListMeasurementsRequest;
use App\Http\Resources\MeasurementResource;
use App\Models\Measurement;
use App\OpenApi\ApiOperation;
use App\OpenApi\Query;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Mesures corporelles (/me/measurements), docs/spec/02-me.md. Contrairement à la version C#, le compte est
 * vérifié : le jeton d'un compte supprimé donne 401, jamais 500.
 */
final class MeasurementController extends Controller
{
    public function __construct(
        private readonly CurrentAccount $account,
        private readonly Measurements $measurements,
    ) {}

    /**
     * Ajoute une mesure (poids 20–400 kg, taille 50–260 cm).
     */
    #[ApiOperation(id: 'CreateMeasurement', tag: 'Me', summary: 'Ajoute une mesure (poids 20–400 kg, taille 50–260 cm).', body: 'CreateMeasurementRequest', responses: [201 => 'MeasurementResponse'], headers: [201 => ['Location' => '/me/measurements?type=<Type>']])]
    public function store(CreateMeasurementRequest $request): JsonResponse
    {
        $measurement = $this->measurements->create(
            $this->account->find($request->user()),
            $request->type(),
            $request->value(),
            $request->measuredAt(),
        );

        return (new MeasurementResource($measurement))->response()
            ->setStatusCode(201)
            ->header('Location', '/me/measurements?type='.$measurement->type->value);
    }

    /**
     * Mesures d'un type, par date croissante. Encoder « + » en %2B dans from/to.
     */
    #[ApiOperation(id: 'ListMeasurements', tag: 'Me', summary: 'Mesures d\'un type, par date croissante (non paginé).', query: Query::MEASUREMENT_LIST, responses: [200 => 'MeasurementResponse'], arrayOf: true)]
    public function index(ListMeasurementsRequest $request): JsonResponse
    {
        $list = $this->measurements->list($this->account->find($request->user()), $request->type(), $request->from(), $request->to());

        return response()->json($list->map(fn (Measurement $measurement): array => MeasurementResource::shape($measurement))->values()->all());
    }

    /**
     * Supprime une de mes mesures (404 si elle n'existe pas ou appartient à quelqu'un d'autre).
     */
    #[ApiOperation(id: 'DeleteMeasurement', tag: 'Me', summary: 'Supprime une de mes mesures.', responses: [204 => null], errors: [404 => ['measurement_not_found']])]
    public function destroy(Request $request, string $id): Response
    {
        $this->measurements->delete($this->account->find($request->user()), $id);

        return response()->noContent();
    }
}
