<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Table « role_permissions » : reproduction exacte de docs/sql/schema-csharp.sql (noms de contraintes et d'index compris).
| Les clés étrangères sont ajoutées par la dernière migration (références circulaires entre tables).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_permissions', function (Blueprint $table) {
            $table->uuid('role_id');
            $table->uuid('permission_id');
            $table->index('permission_id', 'ix_role_permissions_permission_id');
        });

        // Ce que le Schema Builder ne sait pas exprimer : index uniques (et non contraintes), index sur
        // expression ou descendant, NULLS NOT DISTINCT, contraintes CHECK.
        DB::statement('ALTER TABLE role_permissions ADD CONSTRAINT pk_role_permissions PRIMARY KEY (role_id, permission_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('role_permissions');
    }
};
