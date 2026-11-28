<?php

namespace App\Providers;

use App\Support\Json;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Dedoc\Scramble\Scramble;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Date;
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

        // Dates JSON comme la version C# : ISO 8601 en UTC avec décalage (« 2026-01-15T10:30:00+00:00 »).
        Date::serializeUsing(fn (CarbonInterface $date): string => Json::date($date));

        // Ressources renvoyées telles quelles (pas d'enveloppe « data »), comme la version C#.
        JsonResource::withoutWrapping();

        // Hors production : chargement paresseux, attributs inconnus et affectation de masse interdits.
        Model::shouldBeStrict(! $this->app->isProduction());

        if ($this->app->environment('local')) {
            Scramble::registerUiRoute('docs/api');
            Scramble::registerJsonSpecificationRoute('docs/api.json');
        }

        Scramble::configure()->routes(
            fn (Route $route): bool => ! in_array($route->uri(), ['health', 'docs/api', 'docs/api.json'], true),
        );

    }
}
