<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Table « users » : reproduction exacte de docs/sql/schema-csharp.sql (noms de contraintes et d'index compris).
| Les clés étrangères sont ajoutées par la dernière migration (références circulaires entre tables).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id');
            $table->string('username', 32);
            $table->string('email', 256);
            $table->string('password_hash', 256)->nullable();
            $table->string('google_id', 255)->nullable();
            $table->string('friend_code', 10);
            $table->date('birth_date')->nullable();
            $table->integer('weekly_goal')->default(3);
            $table->uuid('avatar_picture_id')->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->string('time_zone', 64)->default('Europe/Paris');
        });

        // Ce que le Schema Builder ne sait pas exprimer : index uniques (et non contraintes), index sur
        // expression ou descendant, NULLS NOT DISTINCT, contraintes CHECK.
        DB::statement('ALTER TABLE users ADD CONSTRAINT pk_users PRIMARY KEY (id)');
        DB::statement('CREATE UNIQUE INDEX ix_users_avatar_picture_id ON users USING btree (avatar_picture_id)');
        DB::statement('CREATE UNIQUE INDEX ix_users_email ON users USING btree (email)');
        DB::statement('CREATE UNIQUE INDEX ix_users_friend_code ON users USING btree (friend_code)');
        DB::statement('CREATE UNIQUE INDEX ix_users_google_id ON users USING btree (google_id)');
        // Unicité du pseudo sans tenir compte de la casse (index sur expression).
        DB::statement('CREATE UNIQUE INDEX ix_users_username_lower ON users USING btree (lower((username)::text))');
        DB::statement('ALTER TABLE users ADD CONSTRAINT ck_users_email_lowercase CHECK (((email)::text = lower((email)::text)))');
        DB::statement('ALTER TABLE users ADD CONSTRAINT ck_users_friend_code_length CHECK ((char_length((friend_code)::text) = 10))');
        DB::statement('ALTER TABLE users ADD CONSTRAINT ck_users_has_credential CHECK (((password_hash IS NOT NULL) OR (google_id IS NOT NULL)))');
        DB::statement('ALTER TABLE users ADD CONSTRAINT ck_users_weekly_goal_range CHECK (((weekly_goal >= 1) AND (weekly_goal <= 7)))');
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
