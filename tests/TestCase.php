<?php

namespace Tests;

use App\Services\Storage\FileStorage;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;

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
}
