<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Table « exercise_tags » : reproduction exacte de docs/sql/schema-csharp.sql (noms de contraintes et d'index compris).
| Les clés étrangères sont ajoutées par la dernière migration (références circulaires entre tables).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exercise_tags', function (Blueprint $table) {
            $table->uuid('exercise_id');
            $table->uuid('tag_id');
            $table->index('tag_id', 'ix_exercise_tags_tag_id');
        });

        // Ce que le Schema Builder ne sait pas exprimer : index uniques (et non contraintes), index sur
        // expression ou descendant, NULLS NOT DISTINCT, contraintes CHECK.
        DB::statement('ALTER TABLE exercise_tags ADD CONSTRAINT pk_exercise_tags PRIMARY KEY (exercise_id, tag_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('exercise_tags');
    }
};
