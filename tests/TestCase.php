<?php

namespace Tests;

use App\Services\Storage\FileStorage;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Contract;

abstract class TestCase extends BaseTestCase
{
    /**
     * Horloge figée de tous les tests, comme FlowliftApiFactory.FixedNow dans la version C#.
     */
    public const FIXED_NOW = '2026-01-15T10:30:00+00:00';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse(self::FIXED_NOW));

        // Stockage des images dans un dossier temporaire, vidé à chaque test (FlowliftApiFactory.StoragePath).
        Storage::fake(FileStorage::DISK);
    }

    /** Vérification de chaque requête contre docs/openapi.json (tests/Support/Contract.php). */
    private bool $contractChecks = true;

    private bool $contractRequestChecks = true;

    /** Pour un test qui provoque volontairement une réponse hors contrat (panne simulée : 500). */
    protected function withoutContractChecks(): static
    {
        $this->contractChecks = false;

        return $this;
    }

    /**
     * Pour un test de tolérance : l'API accepte aussi des requêtes hors de la forme canonique du contrat (énumération
     * sans tenir compte de la casse ou en entier). Les réponses restent vérifiées.
     */
    protected function withoutContractRequestChecks(): static
    {
        $this->contractRequestChecks = false;

        return $this;
    }

    /**
     * @param  Response  $response
     * @param  Request  $request
     */
    protected function createTestResponse($response, $request)
    {
        if ($this->contractChecks) {
            Contract::check($request, $response, $this->contractRequestChecks);
        }

        return parent::createTestResponse($response, $request);
    }
}
