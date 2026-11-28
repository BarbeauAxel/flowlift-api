<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Table « roles » : reproduction exacte de docs/sql/schema-csharp.sql (noms de contraintes et d'index compris).
| Les clés étrangères sont ajoutées par la dernière migration (références circulaires entre tables).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->uuid('id');
            $table->string('name', 32);
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
        });

        // Ce que le Schema Builder ne sait pas exprimer : index uniques (et non contraintes), index sur
        // expression ou descendant, NULLS NOT DISTINCT, contraintes CHECK.
        DB::statement('ALTER TABLE roles ADD CONSTRAINT pk_roles PRIMARY KEY (id)');
        DB::statement('CREATE UNIQUE INDEX ix_roles_name ON roles USING btree (name)');
    }

    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
