<?php

namespace App\Providers;

use App\Support\Json;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Seeders\DatabaseSeeder;
use Dedoc\Scramble\Scramble;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\NoPendingMigrations;
use Illuminate\Database\Schema\Builder;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Documentation OpenAPI (Scramble) : routes déclarées en local uniquement. Ailleurs, /docs n'existe pas
        // (401 comme toute route inconnue, à l'image de Scalar dans la version C#).
        Scramble::ignoreDefaultRoutes();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Dates immuables partout : now() renvoie un CarbonImmutable.
        Date::use(CarbonImmutable::class);

        // Horodatages « timestamp with time zone » sans précision fixée, comme le schéma C# (et non timestamp(0)).
        Builder::defaultTimePrecision(null);

        // Dates JSON comme la version C# : ISO 8601 en UTC avec décalage (« 2026-01-15T10:30:00+00:00 »).
        Date::serializeUsing(fn (CarbonInterface $date): string => Json::date($date));

        // Ressources renvoyées telles quelles (pas d'enveloppe « data »), comme la version C#.
        JsonResource::withoutWrapping();

        // Hors production : chargement paresseux, attributs inconnus et affectation de masse interdits.
        Model::shouldBeStrict(! $this->app->isProduction());

        $this->seedAfterMigrations();

        if ($this->app->environment('local')) {
            Scramble::registerUiRoute('docs/api');
            Scramble::registerJsonSpecificationRoute('docs/api.json');
        }

        Scramble::configure()->routes(
            fn (Route $route): bool => ! in_array($route->uri(), ['health', 'docs/api', 'docs/api.json'], true),
        );
    }

    /**
     * En local et en test, les données de référence sont semées après chaque « migrate » (même sans migration
     * à appliquer), comme le seed de démarrage de la version C# en Development et Testing. Le seed est
     * idempotent ; en production, il se lance explicitement : php artisan db:seed --force.
     */
    private function seedAfterMigrations(): void
    {
        if (! $this->app->environment('local', 'testing') || ! config('flowlift.seed.automatic')) {
            return;
        }

        $seed = function (MigrationsEnded|NoPendingMigrations $event): void {
            if ($event->method === 'up') {
                $this->app->make(DatabaseSeeder::class)->setContainer($this->app)->__invoke();
            }
        };

        Event::listen(MigrationsEnded::class, $seed);
        Event::listen(NoPendingMigrations::class, $seed);
    }
}
