<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Table « measurements » : reproduction exacte de docs/sql/schema-csharp.sql (noms de contraintes et d'index compris).
| Les clés étrangères sont ajoutées par la dernière migration (références circulaires entre tables).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('measurements', function (Blueprint $table) {
            $table->uuid('id');
            $table->uuid('user_id');
            $table->string('type', 32);
            $table->decimal('value', 6, 2);
            $table->timestampTz('measured_at');
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->index(['user_id', 'type', 'measured_at'], 'ix_measurements_user_id_type_measured_at');
        });

        // Ce que le Schema Builder ne sait pas exprimer : index uniques (et non contraintes), index sur
        // expression ou descendant, NULLS NOT DISTINCT, contraintes CHECK.
        DB::statement('ALTER TABLE measurements ADD CONSTRAINT pk_measurements PRIMARY KEY (id)');
        DB::statement('ALTER TABLE measurements ADD CONSTRAINT ck_measurements_value_positive CHECK ((value > (0)::numeric))');
    }

    public function down(): void
    {
        Schema::dropIfExists('measurements');
    }
};
