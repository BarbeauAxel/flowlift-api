<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Recherche insensible aux accents (docs/spec/03-exercises.md) : extension unaccent et enveloppe IMMUTABLE
| f_unaccent, utilisable dans un index (unaccent() n'est que STABLE). Identique à la version C#.
*/
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS unaccent WITH SCHEMA public');
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.f_unaccent(text) RETURNS text
            LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE
            AS $_$ SELECT public.unaccent('public.unaccent'::regdictionary, $1) $_$
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS public.f_unaccent(text)');
        DB::statement('DROP EXTENSION IF EXISTS unaccent');
    }
};
