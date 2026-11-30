<?php

namespace App\OpenApi;

/**
 * Paramètres de requête partagés, pour #[ApiOperation(query: ...)]. Noms en camelCase, sensibles à la casse
 * (« Page » est ignoré). Les tableaux se répètent sans crochets : « tagIds=a&tagIds=b » (style form, explode).
 */
final class Query
{
    public const PAGE = [
        'page' => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
        'pageSize' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20],
    ];

    public const SEARCH = [
        'search' => ['type' => 'string', 'maxLength' => 100, 'description' => 'Sans tenir compte de la casse ni des accents ; texte cherché littéralement.'],
    ];

    public const TAG_IDS = [
        'tagIds' => [
            'type' => 'array',
            'items' => ['type' => 'string', 'format' => 'uuid'],
            'maxItems' => 10,
            'description' => 'Répétable (tagIds=a&tagIds=b) : contenus qui ont tous ces libellés, parmi ceux que je vois.',
        ],
    ];

    public const EXERCISE_LIST = self::SEARCH + self::TAG_IDS + [
        'scope' => ['type' => 'string', 'enum' => ['all', 'mine', 'global', 'public'], 'default' => 'all', 'description' => 'Sans tenir compte de la casse.'],
        'sort' => ['type' => 'string', 'enum' => ['popular', 'alpha', 'recent'], 'default' => 'popular', 'description' => 'Sans tenir compte de la casse.'],
    ] + self::PAGE;

    public const WORKOUT_LIST = self::SEARCH + self::TAG_IDS + [
        'scope' => ['type' => 'string', 'enum' => ['mine', 'global', 'public'], 'default' => 'mine', 'description' => 'Sans tenir compte de la casse.'],
        'sort' => ['type' => 'string', 'enum' => ['recent', 'popular', 'alpha'], 'default' => 'recent', 'description' => 'Sans tenir compte de la casse.'],
    ] + self::PAGE;

    public const PERIOD = [
        'from' => ['type' => 'string', 'format' => 'date-time', 'description' => 'Inclus ; tout décalage (encoder « + » en %2B).'],
        'to' => ['type' => 'string', 'format' => 'date-time', 'description' => 'Inclus, ≥ from ; tout décalage (encoder « + » en %2B).'],
    ];

    public const SESSION_LIST = [
        'status' => ['type' => 'string', 'enum' => ['ended', 'inProgress', 'all'], 'default' => 'ended', 'description' => 'Sans tenir compte de la casse.'],
    ] + self::PERIOD + [
        'workoutId' => ['type' => 'string', 'format' => 'uuid'],
    ] + self::PAGE;

    public const MEASUREMENT_LIST = [
        'type' => ['$ref' => '#/components/schemas/MeasurementType', 'required' => true, 'description' => 'Nom exact, ou entier (0 = Weight).'],
    ] + self::PERIOD;

    public const TAG_LIST = [
        'type' => ['$ref' => '#/components/schemas/TagType', 'description' => 'Filtre sur ce type. Nom exact, ou entier (0 = Muscle).'],
    ];

    public const CALENDAR = [
        'month' => ['type' => 'string', 'pattern' => '^\d{4}-(0[1-9]|1[0-2])$', 'required' => true, 'description' => 'AAAA-MM, dans mon fuseau.'],
    ];

    public const USERNAME = [
        'username' => ['type' => 'string', 'pattern' => '^(?=.{3,32}$)[A-Za-z0-9](?:[A-Za-z0-9._]*[A-Za-z0-9])?$', 'required' => true],
    ];
}
