<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Table « tags » : reproduction exacte de docs/sql/schema-csharp.sql (noms de contraintes et d'index compris).
| Les clés étrangères sont ajoutées par la dernière migration (références circulaires entre tables).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tags', function (Blueprint $table) {
            $table->uuid('id');
            $table->string('label', 64);
            $table->string('type', 32);
            $table->uuid('created_by_user_id')->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->index('created_by_user_id', 'ix_tags_created_by_user_id');
        });

        // Ce que le Schema Builder ne sait pas exprimer : index uniques (et non contraintes), index sur
        // expression ou descendant, NULLS NOT DISTINCT, contraintes CHECK.
        DB::statement('ALTER TABLE tags ADD CONSTRAINT pk_tags PRIMARY KEY (id)');
        // Unicité (propriétaire, libellé sans casse), NULLS NOT DISTINCT : deux libellés globaux ne peuvent pas porter le même nom.
        DB::statement('CREATE UNIQUE INDEX ix_tags_created_by_user_id_label_lower ON tags USING btree (created_by_user_id, lower((label)::text)) NULLS NOT DISTINCT');
    }

    public function down(): void
    {
        Schema::dropIfExists('tags');
    }
};
