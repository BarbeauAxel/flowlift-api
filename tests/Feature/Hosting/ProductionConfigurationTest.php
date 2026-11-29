<?php

use App\Support\ProductionConfiguration;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Process\Process;

/*
| Configuration de production (ProductionConfigurationTests en C#) : l'API refuse de démarrer si une variable
| obligatoire manque, avec un message clair qui les liste toutes.
*/

/** @return array<string, string> réglages complets d'une production derrière un reverse proxy */
function completeProduction(): array
{
    return [
        'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
        'DB_HOST' => 'postgres', 'DB_DATABASE' => 'flowlift', 'DB_USERNAME' => 'flowlift', 'DB_PASSWORD' => 'secret',
        'FLOWLIFT_STORAGE_PATH' => '/var/lib/flowlift/files',
        'FORWARDED_HEADERS_ENABLED' => 'true', 'TRUSTED_PROXIES' => '10.0.0.0/8',
    ];
}

// Porté : Production_startup_is_refused_with_a_clear_message_when_secrets_are_missing
// La commande de l'entrypoint, dans un vrai processus en production : la base est fournie, la clé et le stockage non.
it('refuses to start in production with a clear message when secrets are missing', function () {
    $process = new Process([PHP_BINARY, 'artisan', 'flowlift:check-production'], base_path(), [
        'APP_ENV' => 'production',
        'APP_KEY' => ' ', // blanc : défini (le .env local ne l'écrase pas) mais vide
        'FLOWLIFT_STORAGE_PATH' => ' ',
        'DB_HOST' => 'db', 'DB_DATABASE' => 'flowlift', 'DB_USERNAME' => 'flowlift', 'DB_PASSWORD' => 'secret',
        'FORWARDED_HEADERS_ENABLED' => 'false',
        'APP_CONFIG_CACHE' => sys_get_temp_dir().'/flowlift-no-config-cache.php', // jamais de cache existant
    ]);
    $process->run();

    $output = $process->getOutput().$process->getErrorOutput();
    expect($process->getExitCode())->toBe(1)
        ->and($output)->toContain('Configuration de production incomplète', 'APP_KEY', 'FLOWLIFT_STORAGE_PATH')
        ->and($output)->not->toContain('DB_HOST')
        ->and($output)->not->toContain('DB_PASSWORD');
});

// Porté : Complete_configuration_has_nothing_missing
it('reports nothing missing for a complete configuration', function () {
    expect(ProductionConfiguration::missing(completeProduction()))->toBe([]);
});

// Porté : Enabling_forwarded_headers_without_trusted_proxies_is_reported
it('reports forwarded headers enabled without trusted proxies', function () {
    $settings = ['TRUSTED_PROXIES' => ''] + completeProduction();

    expect(ProductionConfiguration::missing($settings))->toBe(['TRUSTED_PROXIES (FORWARDED_HEADERS_ENABLED vaut true)'])
        ->and(ProductionConfiguration::missing(['FORWARDED_HEADERS_ENABLED' => 'false'] + $settings))->toBe([]);
});

// Ajouté : toutes les variables obligatoires sont listées, et un blanc vaut une absence.
it('lists every missing variable, blank ones included', function () {
    expect(ProductionConfiguration::missing(['DB_PASSWORD' => '   ']))->toBe(ProductionConfiguration::REQUIRED)
        ->and(ProductionConfiguration::missing(['APP_KEY' => '', 'FORWARDED_HEADERS_ENABLED' => '1', 'TRUSTED_PROXIES' => ''] + completeProduction()))
        ->toBe(['APP_KEY', 'TRUSTED_PROXIES (FORWARDED_HEADERS_ENABLED vaut true)']);
});

// Ajouté : la commande ne vérifie rien hors production, et réussit avec une production complète.
it('checks nothing outside production and accepts a complete production', function () {
    expect(Artisan::call('flowlift:check-production'))->toBe(0);

    $process = new Process([PHP_BINARY, 'artisan', 'flowlift:check-production'], base_path(), ['APP_ENV' => 'production', 'APP_CONFIG_CACHE' => sys_get_temp_dir().'/flowlift-no-config-cache.php'] + completeProduction());
    $process->run();

    expect($process->getExitCode())->toBe(0, $process->getOutput().$process->getErrorOutput())
        ->and($process->getOutput())->toContain('Configuration de production complète.');
});

// Ajouté : APP_DEBUG est ignoré en production (toujours false).
it('forces debug off in production', function () {
    $process = new Process([PHP_BINARY, 'artisan', 'tinker', '--execute=echo json_encode(config("app.debug"));'], base_path(), ['APP_ENV' => 'production', 'APP_DEBUG' => 'true', 'APP_CONFIG_CACHE' => sys_get_temp_dir().'/flowlift-no-config-cache.php'] + completeProduction());
    $process->run();

    expect(trim($process->getOutput()))->toEndWith('false');
});

// Ajouté : le planificateur purge chaque jour les jetons Sanctum expirés, en plus des refresh tokens.
it('schedules the daily pruning of expired access tokens', function () {
    Artisan::call('schedule:list'); // les tâches de withSchedule sont déclarées au démarrage d'Artisan
    $events = collect(app(Schedule::class)->events());
    $prune = $events->first(fn ($event): bool => str_contains((string) $event->command, 'sanctum:prune-expired'));

    expect($prune)->not->toBeNull()
        ->and($prune->command)->toContain('--hours=24')
        ->and($prune->expression)->toBe('30 3 * * *')
        ->and($prune->timezone)->toBe('UTC');
});
