<?php

namespace App\Actions\Tags;

use App\Auth\PermissionResolver;
use App\Enums\TagType;
use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Models\Exercise;
use App\Models\Tag;
use App\Models\User;
use Database\Seeders\ReferenceData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Libellés (/tags), docs/spec/04-tags-metrics.md (TagService en C#). Un libellé est global (sans créateur) ou
 * personnel ; seuls les globaux et les miens sont visibles (Tag::visibleTo).
 */
final class Tags
{
    private const UNIQUE_INDEX = 'ix_tags_created_by_user_id_label_lower';

    public function __construct(private readonly PermissionResolver $permissions) {}

    /**
     * GET /tags : globaux et les miens, par type dans l'ordre de l'énumération (Muscle, Equipment, Other, et non
     * alphabétique : le type est stocké en texte), puis par libellé.
     *
     * @return Collection<int, Tag>
     */
    public function list(User $user, ?TagType $type): Collection
    {
        return Tag::query()
            ->visibleTo($user->id)
            ->when($type !== null, fn (Builder $query) => $query->where('type', $type))
            ->orderByRaw("case type when 'Muscle' then 0 when 'Equipment' then 1 else 2 end")
            ->orderBy('label')
            ->orderBy('id')
            ->get();
    }

    /**
     * POST /tags : isGlobal sans tags.manage_global → 403 global_forbidden ; doublon, sans tenir compte de la casse,
     * avec un libellé global ou un des miens (pour un libellé global : avec un autre libellé global) → 409
     * tag_exists, y compris en cas de course sur l'index unique.
     */
    public function create(User $user, string $label, TagType $type, bool $isGlobal): Tag
    {
        if ($isGlobal && ! $this->canManageGlobal($user)) {
            throw new ForbiddenException('Seul un administrateur peut créer un libellé global.', 'global_forbidden');
        }

        $owner = $isGlobal ? null : $user->id;
        $this->ensureAvailable($label, $owner, exceptId: null);

        $tag = new Tag;
        $tag->forceFill(['label' => $label, 'type' => $type, 'created_by_user_id' => $owner]);
        $this->save($tag);

        return $tag;
    }

    /** PATCH /tags/{id} : renomme (même règle de doublon, le libellé lui-même exclu) ou change le type. */
    public function update(User $user, string $id, ?string $label, ?TagType $type): Tag
    {
        $tag = $this->findEditable($user, $id);
        if ($label !== null) {
            $this->ensureAvailable($label, $tag->created_by_user_id, exceptId: $tag->id);
            $tag->label = $label;
        }

        if ($type !== null) {
            $tag->type = $type;
        }

        $this->save($tag);

        return $tag;
    }

    /**
     * DELETE /tags/{id} : refusé s'il est le dernier libellé d'un exercice non supprimé (409
     * tag_required_by_exercise, avec les exercices bloquants que je vois et le seul NOMBRE de ceux, privés, des
     * autres). Sinon le libellé est retiré des exercices, programmes, séances et exercices de séance (cascade des
     * tables de liaison), puis supprimé.
     */
    public function delete(User $user, string $id): void
    {
        $tag = $this->findEditable($user, $id);

        $blocking = fn (): Builder => Exercise::query()
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('exercise_tags as et')
                ->whereColumn('et.exercise_id', 'exercises.id')->where('et.tag_id', $tag->id))
            ->whereRaw('(select count(*) from exercise_tags et where et.exercise_id = exercises.id) = 1');

        $visible = $blocking()->visibleTo($user->id)->orderBy('label')->orderBy('id')->get(['id', 'label'])
            ->map(fn (Exercise $exercise): array => ['id' => $exercise->id, 'label' => $exercise->label])
            ->values()->all();
        $otherPrivateCount = $blocking()
            ->where('is_global', false)
            ->where('is_public', false)
            ->whereRaw('created_by_user_id is distinct from ?', [$user->id])
            ->count();

        if ($visible !== [] || $otherPrivateCount > 0) {
            throw (new ConflictException(
                'Ce libellé est le seul de certains exercices : ajoutez-leur un autre libellé avant de le supprimer.',
                'tag_required_by_exercise',
            ))->with('exercises', $visible)->with('otherPrivateCount', $otherPrivateCount);
        }

        Tag::query()->whereKey($tag->id)->delete();
    }

    /** Libellé ni global ni à moi → 404 tag_not_found ; global sans tags.manage_global → 403 global_forbidden. */
    private function findEditable(User $user, string $id): Tag
    {
        $tag = Tag::query()->visibleTo($user->id)->find($id)
            ?? throw new NotFoundException('Libellé introuvable.', 'tag_not_found');

        if ($tag->created_by_user_id === null && ! $this->canManageGlobal($user)) {
            throw new ForbiddenException('Seul un administrateur peut modifier un libellé global.', 'global_forbidden');
        }

        return $tag;
    }

    /**
     * Pas de doublon (sans tenir compte de la casse) avec un libellé global ni avec un libellé du même
     * propriétaire ; pour un libellé global, avec les seuls autres libellés globaux.
     */
    private function ensureAvailable(string $label, ?string $owner, ?string $exceptId): void
    {
        $exists = Tag::query()
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->where(fn (Builder $query) => $query->whereNull('created_by_user_id')
                ->when($owner !== null, fn (Builder $owned) => $owned->orWhere('created_by_user_id', $owner)))
            ->whereRaw('lower(label) = lower(?)', [$label])
            ->exists();

        if ($exists) {
            throw self::tagExists();
        }
    }

    private function save(Tag $tag): void
    {
        try {
            DB::transaction(fn () => $tag->save()); // point de sauvegarde : l'échec n'interrompt pas une transaction englobante
        } catch (UniqueConstraintViolationException $exception) {
            if (str_contains($exception->getMessage(), self::UNIQUE_INDEX)) {
                throw self::tagExists();
            }

            throw $exception;
        }
    }

    private function canManageGlobal(User $user): bool
    {
        return $this->permissions->allows($user, ReferenceData::SLUG_MANAGE_GLOBAL_TAGS);
    }

    private static function tagExists(): ConflictException
    {
        return new ConflictException('Ce libellé existe déjà.', 'tag_exists');
    }
}
