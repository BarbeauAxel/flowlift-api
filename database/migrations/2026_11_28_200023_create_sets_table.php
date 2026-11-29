<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Table « sets » : reproduction exacte de docs/sql/schema-csharp.sql (noms de contraintes et d'index compris).
| Les clés étrangères sont ajoutées par la dernière migration (références circulaires entre tables).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sets', function (Blueprint $table) {
            $table->uuid('id');
            $table->uuid('session_exercise_id');
            $table->integer('order');
            $table->string('type', 32)->default('Normal');
            $table->integer('reps')->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->index(['session_exercise_id', 'order'], 'ix_sets_session_exercise_id_order');
        });

        // Ce que le Schema Builder ne sait pas exprimer : index uniques (et non contraintes), index sur
        // expression ou descendant, NULLS NOT DISTINCT, contraintes CHECK.
        DB::statement('ALTER TABLE sets ADD CONSTRAINT pk_sets PRIMARY KEY (id)');
        DB::statement('ALTER TABLE sets ADD CONSTRAINT ck_sets_order_positive CHECK (("order" >= 0))');
        DB::statement('ALTER TABLE sets ADD CONSTRAINT ck_sets_reps_positive CHECK ((reps >= 0))');
    }

    public function down(): void
    {
        Schema::dropIfExists('sets');
    }
};
