<?php

namespace App\Actions\Sessions;

use App\Models\Picture;
use App\Models\User;
use App\Services\Images\ImageProcessor;
use App\Services\Images\ImageUploads;
use App\Services\Storage\FileStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Suppression d'une séance et photo de fin de séance. Les fichiers partent après le commit (échec journalisé).
 */
final class SessionFiles
{
    public function __construct(
        private readonly ImageUploads $uploads,
        private readonly FileStorage $storage,
    ) {}

    /**
     * DELETE /sessions/{id} : suppression définitive. La base supprime en cascade lignes, séries, valeurs, liaisons
     * de libellés et photos ; les fichiers des photos sont supprimés après le commit.
     */
    public function delete(User $user, string $id): void
    {
        DB::transaction(function () use ($user, $id): void {
            $paths = Picture::query()->where('workout_session_id', $id)
                ->whereHas('workoutSession', fn ($session) => $session->where('user_id', $user->id))
                ->pluck('path')->all();

            if (DB::table('workout_sessions')->where('id', $id)->where('user_id', $user->id)->delete() === 0) {
                throw SessionErrors::notFound();
            }

            DB::afterCommit(function () use ($paths): void {
                foreach ($paths as $path) {
                    if (is_string($path)) {
                        $this->storage->deleteQuietly($path);
                    }
                }
            });
        });
    }

    /**
     * PUT /sessions/{id}/photo : la séance doit déjà être synchronisée et à moi (404 sinon). Photo traitée (WebP
     * 1024 px, sans métadonnées) ; elle remplace la précédente (lignes, puis fichiers après le commit).
     */
    public function setPhoto(User $user, string $id, UploadedFile $file): string
    {
        $this->ensureMine($user, $id);
        $key = $this->uploads->save($file, ImageProcessor::DEFAULT);

        try {
            DB::transaction(function () use ($user, $id, $key): void {
                $this->ensureMine($user, $id, lock: true);
                $previous = Picture::query()->where('workout_session_id', $id)->get();
                foreach ($previous as $picture) {
                    $picture->delete();
                }

                (new Picture)->forceFill(['path' => $key, 'workout_session_id' => $id, 'uploaded_by_user_id' => $user->id])->save();
                DB::afterCommit(fn () => $previous->each(fn (Picture $picture) => $this->storage->deleteQuietly($picture->path)));
            });
        } catch (Throwable $exception) {
            $this->storage->deleteQuietly($key); // pas de fichier orphelin
            throw $exception;
        }

        return $this->storage->publicUrl($key);
    }

    /** DELETE /sessions/{id}/photo : supprime la ligne, puis le fichier après le commit. Sans photo : rien. */
    public function deletePhoto(User $user, string $id): void
    {
        DB::transaction(function () use ($user, $id): void {
            $this->ensureMine($user, $id, lock: true);
            $pictures = Picture::query()->where('workout_session_id', $id)->get();
            foreach ($pictures as $picture) {
                $picture->delete();
            }

            DB::afterCommit(fn () => $pictures->each(fn (Picture $picture) => $this->storage->deleteQuietly($picture->path)));
        });
    }

    private function ensureMine(User $user, string $id, bool $lock = false): void
    {
        $exists = DB::table('workout_sessions')->where('id', $id)->where('user_id', $user->id)
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->exists();
        if (! $exists) {
            throw SessionErrors::notFound();
        }
    }
}
