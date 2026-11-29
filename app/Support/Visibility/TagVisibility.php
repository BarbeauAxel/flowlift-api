<?php

namespace App\Support\Visibility;

use App\Exceptions\BadRequestException;
use App\Models\Tag;

/**
 * LA règle de visibilité des libellés (TagVisibility en C#) : un libellé est visible par moi s'il est global ou
 * à moi. Elle s'applique partout où un contenu expose ses libellés (listes, détails) et dans les filtres tagIds :
 * mes libellés privés posés sur mon exercice public restent invisibles pour les autres, et un libellé caché ne
 * filtre rien.
 *
 * - Eloquent : Tag::query()->visibleTo($userId) ;
 * - SQL brut (projections, sous-requêtes) : TagVisibility::sql('t'), avec $userId en paramètre.
 */
final class TagVisibility
{
    /**
     * Condition SQL sur l'alias $alias de la table tags ; un paramètre : l'Id du lecteur.
     *
     * @param  literal-string  $alias
     * @return literal-string
     */
    public static function sql(string $alias): string
    {
        return "({$alias}.created_by_user_id is null or {$alias}.created_by_user_id = ?)";
    }

    /**
     * Libellés à poser sur un contenu : visibles par moi, et globaux seulement pour un contenu global. Les doublons
     * sont ignorés. Inconnu ou inaccessible → 400 invalid_tags.
     *
     * @param  list<string>  $ids
     * @return list<string> Id distincts
     */
    public static function resolve(string $userId, array $ids, bool $globalOnly): array
    {
        $distinct = array_values(array_unique(array_map('strtolower', $ids)));
        if ($distinct === []) {
            return [];
        }

        $found = Tag::query()
            ->visibleTo($userId)
            ->whereIn('id', $distinct)
            ->when($globalOnly, fn ($query) => $query->whereNull('created_by_user_id'))
            ->count();

        if ($found !== count($distinct)) {
            throw new BadRequestException(
                $globalOnly ? "Un contenu global n'utilise que des libellés globaux." : 'Libellé inconnu ou inaccessible.',
                'invalid_tags',
            );
        }

        return $distinct;
    }
}
