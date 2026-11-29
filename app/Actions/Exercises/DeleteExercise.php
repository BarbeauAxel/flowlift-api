<?php

namespace App\Actions\Exercises;

use App\Models\User;

/**
 * DELETE /exercises/{id} : suppression logique (deleted_at), mêmes droits que la modification. L'exercice devient
 * invisible, même pour son créateur, mais les programmes et séances qui l'utilisent le chargent toujours.
 */
final class DeleteExercise
{
    public function __construct(private readonly EditableExercise $editable) {}

    public function handle(User $user, string $id): void
    {
        $this->editable->find($user, $id)->delete();
    }
}
