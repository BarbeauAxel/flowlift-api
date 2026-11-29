<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Table « metrics » : reproduction exacte de docs/sql/schema-csharp.sql (noms de contraintes et d'index compris).
| Les clés étrangères sont ajoutées par la dernière migration (références circulaires entre tables).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('metrics', function (Blueprint $table) {
            $table->uuid('id');
            $table->string('key', 32);
            $table->string('label', 64);
            $table->string('unit', 16);
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
        });

        // Ce que le Schema Builder ne sait pas exprimer : index uniques (et non contraintes), index sur
        // expression ou descendant, NULLS NOT DISTINCT, contraintes CHECK.
        DB::statement('ALTER TABLE metrics ADD CONSTRAINT pk_metrics PRIMARY KEY (id)');
        DB::statement('CREATE UNIQUE INDEX ix_metrics_key ON metrics USING btree (key)');
    }

    public function down(): void
    {
        Schema::dropIfExists('metrics');
    }
};
