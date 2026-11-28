<?php

namespace Database\Seeders;

use App\Models\Entity;
use App\Models\Exercise;
use App\Models\Metric;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tag;
use App\Models\Workout;
use App\Models\WorkoutExercise;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Seed idempotent des données de référence (ReferenceData), comme DatabaseSeeder en C# :
 * - insertion ou mise à jour par identifiant (jamais de doublon), puis synchronisation des liens N-N et des
 *   lignes de programme ;
 * - une ligne n'est écrite que si elle change : un deuxième passage n'écrit rien ;
 * - deleted_at n'est jamais modifié : un exercice ou un programme global supprimé reste supprimé ;
 * - refus si des migrations sont en attente.
 */
final class ReferenceDataSeeder extends Seeder
{
    /** Nombre de lignes écrites (insertions, mises à jour, suppressions) par le dernier passage. */
    private int $writes = 0;

    public function __construct(private readonly Migrator $migrator) {}

    public function run(): void
    {
        $this->ensureNoPendingMigrations();
        $this->writes = 0;

        DB::transaction(function (): void {
            $this->upsert(Permission::query(), ReferenceData::permissions(), fn (array $seed): array => [
                'slug' => $seed['slug'],
            ]);

            $roles = $this->upsert(Role::query(), ReferenceData::roles(), fn (array $seed): array => [
                'name' => $seed['name'],
            ]);
            foreach (ReferenceData::roles() as $seed) {
                $this->sync($roles[$seed['id']]->permissions(), $seed['permissions']);
            }

            $this->upsert(Metric::query(), ReferenceData::metrics(), fn (array $seed): array => [
                'key' => $seed['key'],
                'label' => $seed['label'],
                'unit' => $seed['unit'],
            ]);

            $this->upsert(Tag::query(), ReferenceData::tags(), fn (array $seed): array => [
                'label' => $seed['label'],
                'type' => $seed['type'],
                'created_by_user_id' => null,
            ]);

            $exercises = $this->upsert(Exercise::withTrashed(), ReferenceData::exercises(), fn (array $seed): array => [
                'label' => $seed['label'],
                'difficulty' => $seed['difficulty'],
                'is_public' => true,
                'is_global' => true,
                'created_by_user_id' => null,
            ]);
            foreach (ReferenceData::exercises() as $seed) {
                $this->sync($exercises[$seed['id']]->metrics(), $seed['metrics']);
                $this->sync($exercises[$seed['id']]->tags(), $seed['tags']);
            }

            $workouts = $this->upsert(Workout::withTrashed()->with('exercises'), ReferenceData::workouts(), fn (array $seed): array => [
                'name' => $seed['name'],
                'is_public' => true,
                'is_global' => true,
                'created_by_user_id' => null,
            ]);
            foreach (ReferenceData::workouts() as $seed) {
                $this->sync($workouts[$seed['id']]->tags(), $seed['tags']);
                $this->syncLines($workouts[$seed['id']], $seed['lines']);
            }
        });

        Log::info("Seed terminé : {$this->writes} ligne(s) écrite(s)");
    }

    public function writes(): int
    {
        return $this->writes;
    }

    private function ensureNoPendingMigrations(): void
    {
        if (! $this->migrator->repositoryExists()) {
            throw new RuntimeException('Base non migrée : lancez « php artisan migrate » avant le seed.');
        }

        $files = $this->migrator->getMigrationFiles([database_path('migrations'), ...$this->migrator->paths()]);
        $pending = array_values(array_diff(array_keys($files), $this->migrator->getRepository()->getRan()));

        if ($pending !== []) {
            throw new RuntimeException(
                'Migrations en attente ('.implode(', ', $pending).') : lancez « php artisan migrate » avant le seed.',
            );
        }
    }

    /**
     * Insère ou met à jour chaque ligne de référence par identifiant ; n'écrit que ce qui change.
     *
     * @template TModel of Entity
     * @template TSeed of array{id: string}
     *
     * @param  Builder<TModel>  $query
     * @param  list<TSeed>  $seeds
     * @param  Closure(TSeed): array<string, mixed>  $attributes
     * @return array<string, TModel>
     */
    private function upsert(Builder $query, array $seeds, Closure $attributes): array
    {
        $existing = (clone $query)->whereKey(array_column($seeds, 'id'))->get()->keyBy('id');
        $models = [];

        foreach ($seeds as $seed) {
            $model = $existing->get($seed['id']) ?? $query->getModel()->newInstance()->forceFill(['id' => $seed['id']]);
            $model->forceFill($attributes($seed));

            if (! $model->exists || $model->isDirty()) {
                $model->save();
                $this->writes++;
            }

            $models[$seed['id']] = $model;
        }

        return $models;
    }

    /**
     * Liens N-N : ajoute les manquants, retire les autres, ne touche pas aux liens déjà présents.
     *
     * @param  BelongsToMany<*, *>  $relation
     * @param  list<string>  $ids
     */
    private function sync(BelongsToMany $relation, array $ids): void
    {
        $changes = $relation->sync($ids);
        $this->writes += count($changes['attached']) + count($changes['detached']) + count($changes['updated']);
    }

    /**
     * Lignes d'un programme : celles absentes de la référence sont supprimées, les autres insérées ou mises à
     * jour (rang = position dans la liste, à partir de 1).
     *
     * @param  list<array{id: string, exercise_id: string, target_sets: int, target_reps: int, rest_time_seconds: int}>  $lines
     */
    private function syncLines(Workout $workout, array $lines): void
    {
        $wanted = array_column($lines, 'id');
        $current = $workout->exercises->keyBy('id');

        foreach ($current as $id => $line) {
            if (! in_array($id, $wanted, true)) {
                $line->delete();
                $this->writes++;
            }
        }

        foreach ($lines as $index => $seed) {
            $line = $current->get($seed['id']) ?? (new WorkoutExercise)->forceFill(['id' => $seed['id'], 'workout_id' => $workout->id]);
            $line->forceFill([
                'exercise_id' => $seed['exercise_id'],
                'order' => $index + 1,
                'target_sets' => $seed['target_sets'],
                'target_reps' => $seed['target_reps'],
                'rest_time_seconds' => $seed['rest_time_seconds'],
            ]);

            if (! $line->exists || $line->isDirty()) {
                $line->save();
                $this->writes++;
            }
        }
    }
}
