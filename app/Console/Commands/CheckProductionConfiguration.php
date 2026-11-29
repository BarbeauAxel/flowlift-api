<?php

namespace App\Console\Commands;

use App\Support\ProductionConfiguration;
use Illuminate\Console\Command;

/**
 * Lancée par l'entrypoint de l'image de production avant tout le reste : code de sortie 1, et le conteneur ne
 * démarre pas, si une variable obligatoire manque (hors production : rien à vérifier).
 */
final class CheckProductionConfiguration extends Command
{
    protected $signature = 'flowlift:check-production';

    protected $description = 'Refuse de démarrer en production si une variable d\'environnement obligatoire manque.';

    public function handle(): int
    {
        if (! app()->isProduction()) {
            $this->line('Environnement '.app()->environment().' : aucune vérification.');

            return self::SUCCESS;
        }

        $failure = ProductionConfiguration::failure();
        if ($failure !== null) {
            $this->error($failure);

            return self::FAILURE;
        }

        $this->info('Configuration de production complète.');

        return self::SUCCESS;
    }
}
