<?php

namespace App\Http\Controllers;

use App\OpenApi\ApiOperation;
use App\OpenApi\ContractTransformer;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * GET /health (anonyme) : « Healthy » (200, text/plain) si PostgreSQL répond, « Unhealthy » (503) sinon,
 * comme le health check de la version C#.
 */
final class HealthController extends Controller
{
    #[ApiOperation(id: 'GetHealth', tag: 'Health', summary: '« Healthy » si PostgreSQL répond, « Unhealthy » (503) sinon.', responses: [200 => ContractTransformer::TEXT, 503 => ContractTransformer::TEXT])]
    public function __invoke(): Response
    {
        try {
            DB::select('select 1');
        } catch (Throwable $exception) {
            Log::warning('Health check : base de données injoignable', ['exception' => $exception->getMessage()]);

            return response('Unhealthy', 503, ['Content-Type' => 'text/plain']);
        }

        return response('Healthy', 200, ['Content-Type' => 'text/plain']);
    }
}
