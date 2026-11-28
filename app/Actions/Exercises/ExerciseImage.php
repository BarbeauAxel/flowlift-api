<?php

namespace App\Actions\Exercises;

use App\Models\Picture;
use App\Models\User;
use App\Services\Images\ImageProcessor;
use App\Services\Images\ImageUploads;
use App\Services\Storage\FileStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Image principale d'un exercice (droits de la modification : 404 si invisible, 403 si non modifiable).
 */
final class ExerciseImage
{
    public function __construct(
        private readonly EditableExercise $editable,
        private readonly ImageUploads $uploads,
        private readonly FileStorage $storage,
    ) {}

    /**
     * PUT /exercises/{id}/image : l'image est traitée (WebP 1024 px au plus, sans métadonnées) et stockée, puis
     * une Picture (exerciseId, uploadedByUserId = moi) devient l'image principale (exercises.image_picture_id).
     * L'ancienne est supprimée : la ligne dans la transaction, le fichier après le commit. Si l'enregistrement
     * échoue, le fichier ajouté est supprimé. Renvoie l'URL publique de la nouvelle image.
     */
    public function set(User $user, string $id, UploadedFile $file): string
    {
        $this->editable->find($user, $id); // 404 ou 403 avant tout traitement

        $key = $this->uploads->save($file, ImageProcessor::DEFAULT);

        try {
            DB::transaction(function () use ($user, $id, $key): void {
                $exercise = $this->editable->find($user, $id, lock: true);
                $previous = $exercise->imagePicture()->first();

                $picture = new Picture;
                $picture->forceFill(['path' => $key, 'exercise_id' => $exercise->id, 'uploaded_by_user_id' => $user->id])->save();
                $exercise->forceFill(['image_picture_id' => $picture->id])->save();

                if ($previous !== null) {
                    $previous->delete();
                    DB::afterCommit(fn () => $this->storage->deleteQuietly($previous->path));
                }
            });
        } catch (Throwable $exception) {
            $this->storage->deleteQuietly($key); // pas de fichier orphelin
            throw $exception;
        }

        return $this->storage->publicUrl($key);
    }

    /** DELETE /exercises/{id}/image : supprime l'image principale (la ligne, puis le fichier après le commit). Sans image : rien. */
    public function delete(User $user, string $id): void
    {
        DB::transaction(function () use ($user, $id): void {
            $exercise = $this->editable->find($user, $id, lock: true);
            $image = $exercise->imagePicture()->first();
            if ($image === null) {
                return;
            }

            $exercise->forceFill(['image_picture_id' => null])->save();
            $image->delete();
            DB::afterCommit(fn () => $this->storage->deleteQuietly($image->path));
        });
    }
}
