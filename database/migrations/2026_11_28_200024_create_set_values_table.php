<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Table « set_values » : reproduction exacte de docs/sql/schema-csharp.sql (noms de contraintes et d'index compris).
| Les clés étrangères sont ajoutées par la dernière migration (références circulaires entre tables).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('set_values', function (Blueprint $table) {
            $table->uuid('set_id');
            $table->uuid('metric_id');
            $table->decimal('value', 10, 3);
            $table->index('metric_id', 'ix_set_values_metric_id');
        });

        // Ce que le Schema Builder ne sait pas exprimer : index uniques (et non contraintes), index sur
        // expression ou descendant, NULLS NOT DISTINCT, contraintes CHECK.
        DB::statement('ALTER TABLE set_values ADD CONSTRAINT pk_set_values PRIMARY KEY (set_id, metric_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('set_values');
    }
};
