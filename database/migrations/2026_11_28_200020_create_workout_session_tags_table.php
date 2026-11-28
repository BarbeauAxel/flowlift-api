<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Table « workout_session_tags » : reproduction exacte de docs/sql/schema-csharp.sql (noms de contraintes et d'index compris).
| Les clés étrangères sont ajoutées par la dernière migration (références circulaires entre tables).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workout_session_tags', function (Blueprint $table) {
            $table->uuid('workout_session_id');
            $table->uuid('tag_id');
            $table->index('tag_id', 'ix_workout_session_tags_tag_id');
        });

        // Ce que le Schema Builder ne sait pas exprimer : index uniques (et non contraintes), index sur
        // expression ou descendant, NULLS NOT DISTINCT, contraintes CHECK.
        DB::statement('ALTER TABLE workout_session_tags ADD CONSTRAINT pk_workout_session_tags PRIMARY KEY (workout_session_id, tag_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('workout_session_tags');
    }
};
