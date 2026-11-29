<?php

namespace App\Actions\Me;

use App\Auth\AuthErrors;
use App\Auth\PasswordHasher;
use App\Models\Exercise;
use App\Models\Picture;
use App\Models\User;
use App\Models\Workout;
use App\Services\Storage\FileStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * DELETE /me (exigée par les stores). Compte avec mot de passe : password obligatoire et vérifié (sinon 401
 * invalid_credentials, rien n'est supprimé). Compte Google seul : l'appli redemande une connexion Google juste
 * avant. En une transaction :
 * 1. suppression logique de mes exercices et programmes privés ;
 * 2. suppression des photos de mes exercices privés, y compris ceux déjà supprimés logiquement (ils ne sont
 *    supprimés que logiquement : leurs photos ne suivraient pas la cascade) ;
 * 3. suppression de tous mes jetons d'accès Sanctum (personal_access_tokens n'a pas de clé étrangère) ;
 * 4. suppression de l'utilisateur : la base fait le reste (cascade sur mes données personnelles, SET NULL sur le
 *    contenu public et l'auteur des photos qui restent) ;
 * 5. suppression de la ligne de l'avatar (rattachée à rien d'autre).
 * Après le commit : suppression des fichiers (avatar, photos de séance et des exercices privés) ; un échec est
 * journalisé, jamais remonté.
 */
final class DeleteAccount
{
    public function __construct(
        private readonly PasswordHasher $passwords,
        private readonly FileStorage $storage,
    ) {}

    public function handle(User $user, ?string $password): void
    {
        if ($user->password_hash !== null && ! $this->passwords->verify($user, $password ?? '')) {
            throw AuthErrors::invalidCredentials();
        }

        $privateExercises = Exercise::withTrashed()
            ->where('created_by_user_id', $user->id)
            ->where('is_public', false)
            ->select('id');

        $paths = DB::transaction(function () use ($user, $privateExercises): array {
            $avatarId = $user->avatar_picture_id;
            $paths = Picture::query()
                ->where(fn ($query) => $query
                    ->whereKey($avatarId)
                    ->orWhereIn('workout_session_id', DB::table('workout_sessions')->where('user_id', $user->id)->select('id'))
                    ->orWhereIn('exercise_id', $privateExercises))
                ->pluck('path')
                ->map(fn (mixed $path): string => is_string($path) ? $path : '')
                ->all();

            Exercise::query()->where('created_by_user_id', $user->id)->where('is_public', false)
                ->update(['deleted_at' => $user->fromDateTime(now())]);
            Workout::query()->where('created_by_user_id', $user->id)->where('is_public', false)
                ->update(['deleted_at' => $user->fromDateTime(now())]);

            // Avant la suppression de l'utilisateur : ensuite, ces exercices n'ont plus de créateur.
            Picture::query()->whereIn('exercise_id', $privateExercises)->delete();

            // Photos de séance supprimées explicitement (la cascade le ferait aussi) : sinon, pour une photo que
            // j'ai envoyée, PostgreSQL appliquerait d'abord le SET NULL de l'auteur sur une ligne dont la séance
            // part en cascade dans la même instruction.
            Picture::query()->whereIn('workout_session_id', DB::table('workout_sessions')->where('user_id', $user->id)->select('id'))->delete();

            $user->tokens()->delete();
            User::query()->whereKey($user->id)->delete();

            if ($avatarId !== null) {
                Picture::query()->whereKey($avatarId)->delete();
            }

            // Fichiers supprimés seulement si la transaction est validée (annulés avec elle sinon).
            DB::afterCommit(function () use ($paths): void {
                foreach ($paths as $path) {
                    $this->storage->deleteQuietly($path);
                }
            });

            return $paths;
        });

        Log::info('Compte '.$user->id.' supprimé ('.count($paths).' fichier(s) à supprimer)');
    }
}
