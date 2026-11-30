<?php

namespace App\Http\Controllers;

use App\Models\Metric;
use App\OpenApi\ApiOperation;
use Illuminate\Http\JsonResponse;

/**
 * Métriques (GET /metrics, tag « Metrics »), docs/spec/04-tags-metrics.md. Lecture seule.
 */
final class MetricController extends Controller
{
    /**
     * Métriques mesurables sur une série (poids, durée, distance), triées par clé.
     */
    #[ApiOperation(id: 'ListMetrics', tag: 'Metrics', summary: 'Métriques mesurables sur une série (poids, durée, distance), triées par key.', responses: [200 => 'MetricResponse'], arrayOf: true)]
    public function __invoke(): JsonResponse
    {
        return response()->json(Metric::query()->orderBy('key')->orderBy('id')->get()
            ->map(fn (Metric $metric): array => [
                'id' => $metric->id,
                'key' => $metric->key,
                'label' => $metric->label,
                'unit' => $metric->unit,
            ])->values()->all());
    }
}
