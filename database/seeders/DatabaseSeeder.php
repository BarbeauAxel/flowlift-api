<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Point d'entrée de « php artisan db:seed » : données de référence uniquement (aucune donnée de démonstration).
 * Semé automatiquement après « migrate » en local et en test ; en production : php artisan db:seed --force.
 */
final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ReferenceDataSeeder::class);
    }
}
