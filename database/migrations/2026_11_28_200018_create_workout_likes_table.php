<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Table « workout_likes » : reproduction exacte de docs/sql/schema-csharp.sql (noms de contraintes et d'index compris).
| Les clés étrangères sont ajoutées par la dernière migration (références circulaires entre tables).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workout_likes', function (Blueprint $table) {
            $table->uuid('user_id');
            $table->uuid('workout_id');
            $table->timestampTz('liked_at');
            $table->index('workout_id', 'ix_workout_likes_workout_id');
        });

        // Ce que le Schema Builder ne sait pas exprimer : index uniques (et non contraintes), index sur
        // expression ou descendant, NULLS NOT DISTINCT, contraintes CHECK.
        DB::statement('ALTER TABLE workout_likes ADD CONSTRAINT pk_workout_likes PRIMARY KEY (user_id, workout_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('workout_likes');
    }
};
