<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Table « refresh_tokens » : reproduction exacte de docs/sql/schema-csharp.sql (noms de contraintes et d'index compris).
| Les clés étrangères sont ajoutées par la dernière migration (références circulaires entre tables).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refresh_tokens', function (Blueprint $table) {
            $table->uuid('id');
            $table->uuid('user_id');
            $table->string('token_hash', 128);
            $table->timestampTz('expires_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->uuid('replaced_by_token_id')->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->index('replaced_by_token_id', 'ix_refresh_tokens_replaced_by_token_id');
            $table->index('user_id', 'ix_refresh_tokens_user_id');
        });

        // Ce que le Schema Builder ne sait pas exprimer : index uniques (et non contraintes), index sur
        // expression ou descendant, NULLS NOT DISTINCT, contraintes CHECK.
        DB::statement('ALTER TABLE refresh_tokens ADD CONSTRAINT pk_refresh_tokens PRIMARY KEY (id)');
        DB::statement('CREATE UNIQUE INDEX ix_refresh_tokens_token_hash ON refresh_tokens USING btree (token_hash)');
    }

    public function down(): void
    {
        Schema::dropIfExists('refresh_tokens');
    }
};
