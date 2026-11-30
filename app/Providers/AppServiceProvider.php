<?php

namespace App\Providers;

use App\Actions\Me\CurrentAccount;
use App\Auth\Google\GoogleApiTokenVerifier;
use App\Auth\Google\GoogleTokenVerifier;
use App\Models\PersonalAccessToken;
use App\OpenApi\ContractTransformer;
use App\Support\Json;
use App\Support\ProductionConfiguration;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Seeders\DatabaseSeeder;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\RouteInfo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\NoPendingMigrations;
use Illuminate\Database\Schema\Builder;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Export du contrat (php artisan scramble:export) : sans base ni serveur. L'inférence de Scramble lit les
        // colonnes des modèles ; une base SQLite vide en mémoire la rend indépendante de l'état de PostgreSQL (le
        // contrat ne dépend que du code : #[ApiOperation] et App\OpenApi\Schemas).
        if ($this->app->runningConsoleCommand('scramble:export', 'scramble:analyze')) {
            config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        }

        // Documentation OpenAPI (Scramble) : routes déclarées en local uniquement. Ailleurs, /docs n'existe pas
        // (401 comme toute route inconnue, à l'image de Scalar dans la version C#).
        Scramble::ignoreDefaultRoutes();

        // Vérification des idTokens Google (simulée dans les tests), audiences dans config/google.php.
        $this->app->singleton(GoogleTokenVerifier::class, function (): GoogleTokenVerifier {
            /** @var list<string> $clientIds */
            $clientIds = config('google.client_ids', []);

            return new GoogleApiTokenVerifier($clientIds);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Production incomplète : aucune requête n'est servie (le conteneur, lui, ne démarre même pas :
        // flowlift:check-production dans l'entrypoint).
        if ($this->app->isProduction() && ! $this->app->runningInConsole()) {
            ProductionConfiguration::assertComplete();
        }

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

        // Jetons d'accès Sanctum : dates en UTC avec microsecondes, rôles en « abilities ».
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        // Jeton encore valide d'un compte disparu : refusé (401) sur TOUTE route, avec le code account_not_found
        // pour que l'appli déconnecte (ProblemRenderer). La suppression du compte supprime aussi ses jetons.
        Sanctum::authenticateAccessTokensUsing(function (PersonalAccessToken $token, bool $isValid): bool {
            if ($token->tokenable === null) {
                if ($token->expires_at === null || ! $token->expires_at->isPast()) {
                    request()->attributes->set(CurrentAccount::ACCOUNT_NOT_FOUND, true);
                }

                return false;
            }

            return $isValid;
        });

        $this->seedAfterMigrations();

        if ($this->app->environment('local')) {
            Scramble::registerUiRoute('docs/api');
            Scramble::registerJsonSpecificationRoute('docs/api.json');
        }

        // Contrat docs/openapi.json (php artisan scramble:export) : Scramble découvre les routes, #[ApiOperation] et
        // App\OpenApi\Schemas donnent les formes exactes (voir ContractTransformer).
        Scramble::configure()
            ->routes(fn (Route $route): bool => ! in_array($route->uri(), ['docs/api', 'docs/api.json'], true))
            ->withDocumentTransformers(fn (OpenApi $openApi) => app(ContractTransformer::class)->document($openApi))
            ->withOperationTransformers(fn (Operation $operation, RouteInfo $routeInfo) => app(ContractTransformer::class)->operation($operation, $routeInfo));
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
