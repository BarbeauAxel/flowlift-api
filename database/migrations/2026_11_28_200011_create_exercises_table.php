<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Table « exercises » : reproduction exacte de docs/sql/schema-csharp.sql (noms de contraintes et d'index compris).
| Les clés étrangères sont ajoutées par la dernière migration (références circulaires entre tables).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exercises', function (Blueprint $table) {
            $table->uuid('id');
            $table->string('label', 128);
            $table->smallInteger('difficulty');
            $table->boolean('is_public');
            $table->boolean('is_global');
            $table->integer('likes_count')->default(0);
            $table->uuid('created_by_user_id')->nullable();
            $table->softDeletesTz();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->uuid('image_picture_id')->nullable();
            $table->index('created_by_user_id', 'ix_exercises_created_by_user_id');
        });

        // Ce que le Schema Builder ne sait pas exprimer : index uniques (et non contraintes), index sur
        // expression ou descendant, NULLS NOT DISTINCT, contraintes CHECK.
        DB::statement('ALTER TABLE exercises ADD CONSTRAINT pk_exercises PRIMARY KEY (id)');
        DB::statement('CREATE UNIQUE INDEX ix_exercises_image_picture_id ON exercises USING btree (image_picture_id)');
        DB::statement('ALTER TABLE exercises ADD CONSTRAINT ck_exercises_difficulty_range CHECK (((difficulty >= 1) AND (difficulty <= 5)))');
        DB::statement('ALTER TABLE exercises ADD CONSTRAINT ck_exercises_global_is_public CHECK (((NOT is_global) OR is_public))');
        DB::statement('ALTER TABLE exercises ADD CONSTRAINT ck_exercises_likes_count_positive CHECK ((likes_count >= 0))');
    }

    public function down(): void
    {
        Schema::dropIfExists('exercises');
    }
};
