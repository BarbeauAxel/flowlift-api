<?php

namespace App\Support;

use RuntimeException;

/**
 * En production, l'API refuse de démarrer si une variable d'environnement obligatoire manque (ProductionConfiguration
 * en C#). Aucun secret n'est dans le dépôt : tout vient de l'environnement (.env.production.example les liste).
 *
 * Vérifié par « php artisan flowlift:check-production » au démarrage du conteneur (avant config:cache et avant
 * toute commande), et à chaque requête HTTP en production en filet de sécurité.
 */
final class ProductionConfiguration
{
    public const MESSAGE = 'Configuration de production incomplète : l\'API ne démarre pas. Variables d\'environnement manquantes : ';

    /** Variables obligatoires, toujours. */
    public const REQUIRED = ['APP_KEY', 'DB_HOST', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'FLOWLIFT_STORAGE_PATH'];

    /**
     * Variables obligatoires manquantes (ou incohérentes) pour ces réglages, par nom de variable d'environnement.
     *
     * @param  array<string, mixed>  $settings  nom de variable → valeur
     * @return list<string>
     */
    public static function missing(array $settings): array
    {
        $blank = fn (string $name): bool => ! is_scalar($settings[$name] ?? null) || trim((string) $settings[$name]) === '';
        $missing = array_values(array_filter(self::REQUIRED, $blank));

        if (filter_var($settings['FORWARDED_HEADERS_ENABLED'] ?? false, FILTER_VALIDATE_BOOL) && $blank('TRUSTED_PROXIES')) {
            $missing[] = 'TRUSTED_PROXIES (FORWARDED_HEADERS_ENABLED vaut true)';
        }

        return $missing;
    }

    /**
     * Réglages de l'application courante (configuration chargée, éventuellement mise en cache).
     *
     * @return array<string, mixed>
     */
    public static function current(): array
    {
        $proxies = config('trustedproxy.proxies');

        return [
            'APP_KEY' => config('app.key'),
            'DB_HOST' => config('database.connections.pgsql.host'),
            'DB_DATABASE' => config('database.connections.pgsql.database'),
            'DB_USERNAME' => config('database.connections.pgsql.username'),
            'DB_PASSWORD' => config('database.connections.pgsql.password'),
            'FLOWLIFT_STORAGE_PATH' => config('flowlift.storage.path'),
            'FORWARDED_HEADERS_ENABLED' => config('flowlift.forwarded_headers.enabled'),
            'TRUSTED_PROXIES' => is_array($proxies) ? implode(',', array_filter($proxies, 'is_string')) : null,
        ];
    }

    /** Message de refus, null si la configuration est complète. */
    public static function failure(): ?string
    {
        $missing = self::missing(self::current());

        return $missing === [] ? null : self::MESSAGE.implode(', ', $missing).'. Voir la section « Production » du README.';
    }

    public static function assertComplete(): void
    {
        $failure = self::failure();
        if ($failure !== null) {
            throw new RuntimeException($failure);
        }
    }
}
