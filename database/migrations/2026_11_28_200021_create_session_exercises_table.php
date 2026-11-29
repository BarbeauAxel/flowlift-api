<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Table « session_exercises » : reproduction exacte de docs/sql/schema-csharp.sql (noms de contraintes et d'index compris).
| Les clés étrangères sont ajoutées par la dernière migration (références circulaires entre tables).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('session_exercises', function (Blueprint $table) {
            $table->uuid('id');
            $table->uuid('workout_session_id');
            $table->uuid('exercise_id');
            $table->integer('order');
        });

        // « numeric » sans précision (score) : le Schema Builder impose (total, places), d'où le SQL brut,
        // placé avant les colonnes suivantes pour garder l'ordre exact du schéma C#.
        DB::statement('ALTER TABLE session_exercises ADD COLUMN score numeric');

        Schema::table('session_exercises', function (Blueprint $table) {
            $table->string('feedback', 1000)->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->index('exercise_id', 'ix_session_exercises_exercise_id');
            $table->index(['workout_session_id', 'order'], 'ix_session_exercises_workout_session_id_order');
        });

        // Ce que le Schema Builder ne sait pas exprimer : index uniques (et non contraintes), index sur
        // expression ou descendant, NULLS NOT DISTINCT, contraintes CHECK.
        DB::statement('ALTER TABLE session_exercises ADD CONSTRAINT pk_session_exercises PRIMARY KEY (id)');
        DB::statement('ALTER TABLE session_exercises ADD CONSTRAINT ck_session_exercises_order_positive CHECK (("order" >= 0))');
    }

    public function down(): void
    {
        Schema::dropIfExists('session_exercises');
    }
};
