<?php

namespace App\Actions\Exercises;

use App\Auth\PermissionResolver;
use App\Models\Exercise;
use App\Models\User;
use App\Support\Visibility\TagVisibility;
use Database\Seeders\ReferenceData;
use Illuminate\Support\Facades\DB;

/**
 * POST /exercises. Contrôles, dans l'ordre : isGlobal sans exercises.manage_global → 403 global_forbidden ;
 * libellés visibles par moi (globaux seulement pour un exercice global), sinon 400 invalid_tags ; métriques
 * existantes, sinon 400 invalid_metrics. Un exercice global est toujours public et n'a pas de créateur.
 */
final class CreateExercise
{
    public function __construct(private readonly PermissionResolver $permissions) {}

    /**
     * @param  list<string>  $tagIds
     * @param  list<string>  $metricIds
     */
    public function handle(User $user, string $label, int $difficulty, array $tagIds, array $metricIds, bool $isPublic, bool $isGlobal): Exercise
    {
        if ($isGlobal && ! $this->permissions->allows($user, ReferenceData::SLUG_MANAGE_GLOBAL_EXERCISES)) {
            throw ExerciseErrors::globalForbidden();
        }

        $tagIds = TagVisibility::resolve($user->id, $tagIds, globalOnly: $isGlobal);
        $metricIds = ExerciseMetrics::resolve($metricIds);

        return DB::transaction(function () use ($user, $label, $difficulty, $tagIds, $metricIds, $isPublic, $isGlobal): Exercise {
            $exercise = new Exercise;
            $exercise->forceFill([
                'label' => $label,
                'difficulty' => $difficulty,
                'is_global' => $isGlobal,
                'is_public' => $isPublic || $isGlobal, // global ⇒ public (CHECK en base)
                'created_by_user_id' => $isGlobal ? null : $user->id,
            ])->save();
            $exercise->tags()->attach($tagIds);
            $exercise->metrics()->attach($metricIds);

            return $exercise;
        });
    }
}
