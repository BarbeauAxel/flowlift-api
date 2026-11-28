<?php

use App\Models\Exercise;
use App\Models\Metric;
use App\Models\Role;
use App\Models\Tag;
use App\Models\Workout;
use App\Models\WorkoutExercise;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ReferenceData;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Support\Facades\DB;

/*
| Données de référence (SeedTests en C#) : seed automatique en test, idempotence, parité avec
| docs/sql/seed-csharp.sql.
*/

/** Lance le seed complet et renvoie le nombre de requêtes d'écriture (INSERT, UPDATE, DELETE) exécutées. */
function runSeed(): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        app(DatabaseSeeder::class)->setContainer(app())->__invoke();

        return count(array_filter(
            DB::getQueryLog(),
            fn (array $query): bool => preg_match('/^\s*(insert|update|delete)\b/i', $query['query']) === 1,
        ));
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
}

/**
 * Photographie textuelle de toutes les données de référence (valeurs, liens N-N, horodatages, deleted_at).
 *
 * @return list<string>
 */
function seedSnapshot(): array
{
    $rows = [];
    foreach (['permissions', 'roles', 'metrics', 'tags', 'exercises', 'workouts', 'workout_exercises'] as $table) {
        foreach (DB::table($table)->orderBy('id')->get() as $row) {
            $rows[] = $table.'|'.json_encode($row);
        }
    }
    foreach (['role_permissions', 'exercise_metrics', 'exercise_tags', 'workout_tags'] as $table) {
        foreach (DB::table($table)->get() as $row) {
            $rows[] = $table.'|'.json_encode($row);
        }
    }
    sort($rows);

    return $rows;
}

// Porté : Seed_runs_at_startup_in_Testing_environment (ici : après les migrations de la base de test).
it('seeds the reference data automatically in the testing environment', function () {
    expect(Exercise::query()->where('is_global', true)->count())->toBe(count(ReferenceData::exercises()))
        ->and(Workout::query()->where('is_global', true)->count())->toBe(count(ReferenceData::workouts()))
        ->and(Role::query()->orderBy('name')->pluck('name')->all())->toBe(['admin', 'user'])
        ->and(Metric::query()->whereIn('key', ['weight', 'duration', 'distance'])->count())->toBe(3);
});

// Porté : Seed_is_idempotent_second_run_changes_nothing
it('is idempotent: a second run writes nothing', function () {
    runSeed();
    $before = seedSnapshot();

    // Horloge plus tardive : la moindre réécriture changerait updated_at.
    $this->travel(2)->days();
    $writes = runSeed();

    expect($writes)->toBe(0)
        ->and(seedSnapshot())->toBe($before);
});

// Porté : Seeded_exercises_have_expected_metrics
it('gives the seeded exercises their expected metrics', function () {
    $keys = fn (string $id): array => Exercise::query()->findOrFail($id)->metrics()->orderBy('key')->pluck('key')->all();

    expect($keys(ReferenceData::EXERCISE_BENCH_PRESS))->toBe(['weight'])
        ->and($keys(ReferenceData::EXERCISE_PLANK))->toBe(['duration'])
        ->and($keys(ReferenceData::EXERCISE_PULL_UP))->toBe([])
        ->and($keys(ReferenceData::EXERCISE_TREADMILL_RUN))->toBe(['distance', 'duration']);
});

// Ajouté : parité des données avec la version C# (docs/sql/seed-csharp.sql), horodatages exclus.
it('produces exactly the data of seed-csharp.sql, timestamps aside', function () {
    $sql = (string) file_get_contents(base_path('docs/sql/seed-csharp.sql'));
    preg_match_all('/^INSERT INTO public\.(\w+) .*;$/m', $sql, $inserts);
    $tables = array_values(array_unique($inserts[1]));
    expect($inserts[0])->toHaveCount(163)->and($tables)->toHaveCount(11);

    foreach ($tables as $table) {
        DB::statement("CREATE TEMP TABLE reference_{$table} (LIKE public.{$table}) ON COMMIT DROP");
    }
    foreach ($inserts[0] as $index => $insert) {
        $table = $inserts[1][$index];
        DB::unprepared(str_replace("INSERT INTO public.{$table} ", "INSERT INTO pg_temp.reference_{$table} ", $insert));
    }

    foreach ($tables as $table) {
        $columns = collect(DB::select('SELECT column_name FROM information_schema.columns WHERE table_schema = ? AND table_name = ? ORDER BY ordinal_position', ['public', $table]))
            ->pluck('column_name')
            ->reject(fn (string $column): bool => in_array($column, ['created_at', 'updated_at'], true))
            ->map(fn (string $column): string => '"'.$column.'"')
            ->implode(', ');

        $missing = DB::select("SELECT {$columns} FROM pg_temp.reference_{$table} EXCEPT SELECT {$columns} FROM public.{$table}");
        $extra = DB::select("SELECT {$columns} FROM public.{$table} EXCEPT SELECT {$columns} FROM pg_temp.reference_{$table}");

        expect($missing)->toBe([], "{$table} : lignes du seed C# absentes")
            ->and($extra)->toBe([], "{$table} : lignes en plus du seed C#");
    }
});

// Ajouté : le seed ne touche jamais deleted_at (un exercice ou programme global supprimé reste supprimé).
it('never touches deleted_at', function () {
    Exercise::query()->findOrFail(ReferenceData::EXERCISE_DIPS)->delete();
    Workout::query()->findOrFail(ReferenceData::WORKOUT_LEGS)->delete();
    $deletedAt = Exercise::withTrashed()->findOrFail(ReferenceData::EXERCISE_DIPS)->deleted_at;

    $this->travel(1)->day();
    expect(runSeed())->toBe(0);

    expect(Exercise::query()->find(ReferenceData::EXERCISE_DIPS))->toBeNull()
        ->and(Exercise::withTrashed()->findOrFail(ReferenceData::EXERCISE_DIPS)->deleted_at?->equalTo($deletedAt))->toBeTrue()
        ->and(Workout::withTrashed()->findOrFail(ReferenceData::WORKOUT_LEGS)->trashed())->toBeTrue();
});

// Ajouté : le seed remet les données de référence modifiées, les liens N-N et les lignes de programme.
it('restores modified reference rows, links and workout lines', function () {
    $bench = Exercise::query()->findOrFail(ReferenceData::EXERCISE_BENCH_PRESS);
    $bench->update(['label' => 'Renommé', 'difficulty' => 5]);
    $bench->tags()->sync([ReferenceData::TAG_CARDIO]);
    $bench->metrics()->detach();
    Tag::query()->findOrFail(ReferenceData::TAG_CHEST)->update(['label' => 'Torse']);
    Role::query()->findOrFail(ReferenceData::ROLE_ADMIN)->permissions()->detach(ReferenceData::PERMISSION_MANAGE_GLOBAL_TAGS);
    WorkoutExercise::query()->findOrFail(ReferenceData::line(1, 1))->update(['order' => 9, 'target_reps' => 20]);
    WorkoutExercise::query()->findOrFail(ReferenceData::line(1, 2))->delete();
    $extra = WorkoutExercise::factory()->create(['workout_id' => ReferenceData::WORKOUT_CHEST_TRICEPS, 'exercise_id' => ReferenceData::EXERCISE_PLANK]);

    expect(runSeed())->toBeGreaterThan(0);

    $bench = Exercise::query()->findOrFail(ReferenceData::EXERCISE_BENCH_PRESS);
    expect($bench->label)->toBe('Développé couché')
        ->and($bench->difficulty)->toBe(2)
        ->and($bench->tags()->pluck('tags.id')->sort()->values()->all())->toBe([ReferenceData::TAG_CHEST, ReferenceData::TAG_SHOULDERS, ReferenceData::TAG_TRICEPS])
        ->and($bench->metrics()->pluck('metrics.id')->all())->toBe([ReferenceData::METRIC_WEIGHT])
        ->and(Tag::query()->findOrFail(ReferenceData::TAG_CHEST)->label)->toBe('Pectoraux')
        ->and(Role::query()->findOrFail(ReferenceData::ROLE_ADMIN)->permissions()->count())->toBe(3)
        ->and(WorkoutExercise::query()->findOrFail(ReferenceData::line(1, 1))->only(['order', 'target_reps']))->toBe(['order' => 1, 'target_reps' => 8])
        ->and(WorkoutExercise::query()->find(ReferenceData::line(1, 2))?->order)->toBe(2)
        ->and(WorkoutExercise::query()->find($extra->id))->toBeNull()
        ->and(runSeed())->toBe(0);
});

// Ajouté : refus de semer si des migrations sont en attente (comme en C#).
it('refuses to seed while migrations are pending', function () {
    DB::table('migrations')->where('migration', '2026_11_28_200025_add_foreign_keys')->delete();

    expect(fn () => app(ReferenceDataSeeder::class)->setContainer(app())->__invoke())
        ->toThrow(RuntimeException::class, 'Migrations en attente (2026_11_28_200025_add_foreign_keys)');
});
