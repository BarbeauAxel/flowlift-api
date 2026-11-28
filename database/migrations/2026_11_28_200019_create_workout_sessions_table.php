<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Table « workout_sessions » : reproduction exacte de docs/sql/schema-csharp.sql (noms de contraintes et d'index compris).
| Les clés étrangères sont ajoutées par la dernière migration (références circulaires entre tables).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workout_sessions', function (Blueprint $table) {
            $table->uuid('id');
            $table->uuid('user_id');
            $table->uuid('workout_id')->nullable();
            $table->string('name', 128);
            $table->timestampTz('started_at');
            $table->timestampTz('ended_at')->nullable();
            $table->string('feedback', 1000)->nullable();
        });

        // « numeric » sans précision (score) : le Schema Builder impose (total, places), d'où le SQL brut,
        // placé avant les colonnes suivantes pour garder l'ordre exact du schéma C#.
        DB::statement('ALTER TABLE workout_sessions ADD COLUMN score numeric');

        Schema::table('workout_sessions', function (Blueprint $table) {
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->index('workout_id', 'ix_workout_sessions_workout_id');
        });

        // Ce que le Schema Builder ne sait pas exprimer : index uniques (et non contraintes), index sur
        // expression ou descendant, NULLS NOT DISTINCT, contraintes CHECK.
        DB::statement('ALTER TABLE workout_sessions ADD CONSTRAINT pk_workout_sessions PRIMARY KEY (id)');
        // Historique d'un utilisateur, du plus récent au plus ancien (index descendant).
        DB::statement('CREATE INDEX ix_workout_sessions_user_id_started_at ON workout_sessions USING btree (user_id, started_at DESC)');
        DB::statement('ALTER TABLE workout_sessions ADD CONSTRAINT ck_workout_sessions_ended_after_started CHECK (((ended_at IS NULL) OR (ended_at >= started_at)))');
    }

    public function down(): void
    {
        Schema::dropIfExists('workout_sessions');
    }
};
