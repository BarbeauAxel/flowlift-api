<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Table « workout_exercises » : reproduction exacte de docs/sql/schema-csharp.sql (noms de contraintes et d'index compris).
| Les clés étrangères sont ajoutées par la dernière migration (références circulaires entre tables).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workout_exercises', function (Blueprint $table) {
            $table->uuid('id');
            $table->uuid('workout_id');
            $table->uuid('exercise_id');
            $table->integer('order');
            $table->integer('target_sets')->nullable();
            $table->integer('target_reps')->nullable();
            $table->integer('rest_time_seconds')->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->index('exercise_id', 'ix_workout_exercises_exercise_id');
            // Non unique : un réordonnancement passe par des états intermédiaires en doublon.
            $table->index(['workout_id', 'order'], 'ix_workout_exercises_workout_id_order');
        });

        // Ce que le Schema Builder ne sait pas exprimer : index uniques (et non contraintes), index sur
        // expression ou descendant, NULLS NOT DISTINCT, contraintes CHECK.
        DB::statement('ALTER TABLE workout_exercises ADD CONSTRAINT pk_workout_exercises PRIMARY KEY (id)');
        DB::statement('ALTER TABLE workout_exercises ADD CONSTRAINT ck_workout_exercises_order_positive CHECK (("order" >= 0))');
        DB::statement('ALTER TABLE workout_exercises ADD CONSTRAINT ck_workout_exercises_rest_time_positive CHECK ((rest_time_seconds >= 0))');
        DB::statement('ALTER TABLE workout_exercises ADD CONSTRAINT ck_workout_exercises_target_reps_positive CHECK ((target_reps > 0))');
        DB::statement('ALTER TABLE workout_exercises ADD CONSTRAINT ck_workout_exercises_target_sets_positive CHECK ((target_sets > 0))');
    }

    public function down(): void
    {
        Schema::dropIfExists('workout_exercises');
    }
};
