<?php

namespace App\Actions\Me;

use App\Models\Picture;
use App\Models\User;
use App\Services\Images\ImageProcessor;
use App\Services\Images\ImageUploads;
use App\Services\Storage\FileStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * PUT /me/avatar : l'image est traitée (WebP 512 px au plus, sans métadonnées) et stockée, puis une Picture
 * (uploadedByUserId = moi, ni exercice ni séance) devient l'avatar. L'ancien avatar est supprimé : la ligne
 * dans la transaction, le fichier après le commit. Si l'enregistrement échoue, le fichier ajouté est supprimé.
 */
final class SetAvatar
{
    public function __construct(
        private readonly ImageUploads $uploads,
        private readonly FileStorage $storage,
    ) {}

    /** URL publique du nouvel avatar. */
    public function handle(User $user, UploadedFile $file): string
    {
        $key = $this->uploads->save($file, ImageProcessor::AVATAR);

        try {
            DB::transaction(function () use ($user, $key): void {
                $previous = $user->avatarPicture()->first();

                $picture = new Picture;
                $picture->forceFill(['path' => $key, 'uploaded_by_user_id' => $user->id])->save();
                $user->forceFill(['avatar_picture_id' => $picture->id])->save();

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
}
