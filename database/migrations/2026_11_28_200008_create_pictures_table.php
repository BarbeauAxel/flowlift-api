<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Table « pictures » : reproduction exacte de docs/sql/schema-csharp.sql (noms de contraintes et d'index compris).
| Les clés étrangères sont ajoutées par la dernière migration (références circulaires entre tables).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pictures', function (Blueprint $table) {
            $table->uuid('id');
            $table->string('path', 512);
            $table->timestampTz('taken_at')->nullable();
            $table->uuid('uploaded_by_user_id')->nullable();
            $table->uuid('exercise_id')->nullable();
            $table->uuid('workout_session_id')->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->index('exercise_id', 'ix_pictures_exercise_id');
            $table->index('uploaded_by_user_id', 'ix_pictures_uploaded_by_user_id');
            $table->index('workout_session_id', 'ix_pictures_workout_session_id');
        });

        // Ce que le Schema Builder ne sait pas exprimer : index uniques (et non contraintes), index sur
        // expression ou descendant, NULLS NOT DISTINCT, contraintes CHECK.
        DB::statement('ALTER TABLE pictures ADD CONSTRAINT pk_pictures PRIMARY KEY (id)');
        // Une photo appartient au plus à un exercice OU à une séance (aucun des deux : avatar).
        DB::statement('ALTER TABLE pictures ADD CONSTRAINT ck_pictures_single_owner CHECK ((num_nonnulls(exercise_id, workout_session_id) <= 1))');
    }

    public function down(): void
    {
        Schema::dropIfExists('pictures');
    }
};
