<?php

namespace App\Actions\Me;

use App\Models\User;
use App\Services\Storage\FileStorage;
use Illuminate\Support\Facades\DB;

/**
 * DELETE /me/avatar : supprime la ligne Picture puis, après le commit, le fichier. Sans avatar : sans effet.
 */
final class DeleteAvatar
{
    public function __construct(private readonly FileStorage $storage) {}

    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $avatar = $user->avatarPicture()->first();
            if ($avatar === null) {
                return;
            }

            $user->forceFill(['avatar_picture_id' => null])->save();
            $avatar->delete();
            DB::afterCommit(fn () => $this->storage->deleteQuietly($avatar->path));
        });
    }
}
