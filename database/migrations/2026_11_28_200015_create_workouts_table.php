<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Table « workouts » : reproduction exacte de docs/sql/schema-csharp.sql (noms de contraintes et d'index compris).
| Les clés étrangères sont ajoutées par la dernière migration (références circulaires entre tables).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workouts', function (Blueprint $table) {
            $table->uuid('id');
            $table->string('name', 128);
            $table->string('scheduled_day', 32)->nullable();
            $table->boolean('is_public');
            $table->boolean('is_global');
            $table->integer('likes_count')->default(0);
            $table->uuid('created_by_user_id')->nullable();
            $table->uuid('forked_from_workout_id')->nullable();
            $table->softDeletesTz();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->index('created_by_user_id', 'ix_workouts_created_by_user_id');
            $table->index('forked_from_workout_id', 'ix_workouts_forked_from_workout_id');
        });

        // Ce que le Schema Builder ne sait pas exprimer : index uniques (et non contraintes), index sur
        // expression ou descendant, NULLS NOT DISTINCT, contraintes CHECK.
        DB::statement('ALTER TABLE workouts ADD CONSTRAINT pk_workouts PRIMARY KEY (id)');
        DB::statement('ALTER TABLE workouts ADD CONSTRAINT ck_workouts_global_is_public CHECK (((NOT is_global) OR is_public))');
        DB::statement('ALTER TABLE workouts ADD CONSTRAINT ck_workouts_likes_count_positive CHECK ((likes_count >= 0))');
        DB::statement('ALTER TABLE workouts ADD CONSTRAINT ck_workouts_not_forked_from_itself CHECK ((forked_from_workout_id <> id))');
    }

    public function down(): void
    {
        Schema::dropIfExists('workouts');
    }
};
