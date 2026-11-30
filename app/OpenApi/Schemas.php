<?php

namespace App\OpenApi;

use App\Auth\AuthRules;
use App\Enums\DayOfWeek;
use App\Enums\MeasurementType;
use App\Enums\SetType;
use App\Enums\TagType;
use App\Http\Resources\WorkoutResource;

/**
 * Schémas du contrat (components/schemas de docs/openapi.json), noms repris du contrat de la version C# pour que le
 * client généré par le front garde ses types.
 *
 * Scramble ne sait pas inférer les réponses (projections SQL en json_agg) ni les règles écrites en closures : les
 * formes exactes sont donc déclarées ici, d'après les Resources (réponses) et les Form Requests (corps).
 * Chaque réponse JSON des tests est validée contre ces schémas, en mode strict (tests/Support/Contract).
 *
 * Conventions :
 * - réponses : tous les champs sont toujours présents (un champ facultatif vaut null, il n'est jamais omis) ;
 * - corps : « required » liste les champs obligatoires ; un champ « string|null » accepte null ;
 * - énumérations : valeurs telles que l'API les écrit. En lecture, un corps JSON accepte aussi le nom sans tenir
 *   compte de la casse ou l\'entier (docs/spec/00-conventions.md) : le contrat décrit la forme canonique.
 */
final class Schemas
{
    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        $schemas = [
            ...self::enums(),
            ...self::errors(),
            ...self::auth(),
            ...self::me(),
            ...self::exercises(),
            ...self::tagsAndMetrics(),
            ...self::workouts(),
            ...self::sessions(),
            ...self::ping(),
        ];
        ksort($schemas);

        return $schemas;
    }

    /** @return array<string, array<string, mixed>> */
    private static function enums(): array
    {
        return [
            'MeasurementType' => ['type' => 'string', 'enum' => self::cases(MeasurementType::cases()), 'description' => 'Weight (kg) ou Height (cm). En lecture, le nom sans tenir compte de la casse ou l\'entier (0 = Weight) est aussi accepté.'],
            'TagType' => ['type' => 'string', 'enum' => self::cases(TagType::cases()), 'description' => 'En lecture, le nom sans tenir compte de la casse ou l\'entier (0 = Muscle) est aussi accepté.'],
            'SetType' => ['type' => 'string', 'enum' => self::cases(SetType::cases()), 'description' => 'En lecture, le nom sans tenir compte de la casse ou l\'entier (0 = Normal) est aussi accepté.'],
            'DayOfWeek' => ['type' => 'string', 'enum' => self::cases(DayOfWeek::cases()), 'description' => 'En lecture, le nom sans tenir compte de la casse ou l\'entier (0 = Sunday) est aussi accepté.'],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function errors(): array
    {
        return [
            'ProblemDetails' => self::object([
                'type' => ['type' => 'string', 'description' => 'Lien RFC 9110 du statut (absent pour 429).'],
                'title' => ['type' => 'string', 'description' => 'Phrase du statut, en anglais.'],
                'status' => ['type' => 'integer'],
                'detail' => ['type' => 'string', 'description' => 'Message en français, affichable (erreurs métier).'],
                'instance' => ['type' => 'string', 'description' => '« <MÉTHODE> <chemin> », sans la query string.'],
                'code' => ['type' => 'string', 'description' => 'Identifiant stable de l\'erreur métier, en snake_case.'],
                'errors' => [
                    'type' => 'object',
                    'description' => 'Validation (400) : messages en français par chemin camelCase du champ (« exercises[0].sets[1].reps », « » pour le corps).',
                    'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']],
                ],
                'exercises' => [
                    'type' => 'array',
                    'description' => 'tag_required_by_exercise, workout_has_private_exercises, workout_has_non_global_exercises : exercices en cause.',
                    'items' => self::ref('ExerciseReference'),
                ],
                'otherPrivateCount' => ['type' => 'integer', 'description' => 'tag_required_by_exercise : exercices privés d\'autres utilisateurs en cause.'],
                'exerciseIds' => ['type' => 'array', 'items' => self::uuid(), 'description' => 'invalid_exercises : Id refusés.'],
                'sessionExerciseId' => self::uuid('invalid_metric, value_out_of_range : ligne de séance en cause.'),
                'metricId' => self::uuid('invalid_metric, value_out_of_range : métrique en cause.'),
                'requestId' => ['type' => 'string', 'description' => 'Identique à l\'en-tête X-Request-Id.'],
                'traceId' => ['type' => 'string', 'description' => 'Trace W3C.'],
            ], required: ['title', 'status', 'instance', 'requestId', 'traceId'], description: 'Erreur RFC 9457 (application/problem+json).'),
            'ExerciseReference' => self::object(['id' => self::uuid(), 'label' => ['type' => 'string']]),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function auth(): array
    {
        $username = ['type' => 'string', 'minLength' => AuthRules::USERNAME_MIN_LENGTH, 'maxLength' => 32, 'pattern' => '^(?=.{3,32}$)[A-Za-z0-9](?:[A-Za-z0-9._]*[A-Za-z0-9])?$'];
        $password = ['type' => 'string', 'minLength' => AuthRules::PASSWORD_MIN_LENGTH, 'maxLength' => AuthRules::PASSWORD_MAX_LENGTH, 'description' => 'Au moins une lettre et un chiffre.'];

        return [
            'AuthResponse' => self::object([
                'accessToken' => ['type' => 'string'],
                'accessTokenExpiresAt' => self::dateTime(),
                'refreshToken' => ['type' => 'string'],
                'refreshTokenExpiresAt' => self::dateTime(),
                'user' => self::ref('AuthUserResponse'),
            ]),
            'AuthUserResponse' => self::object(['id' => self::uuid(), 'username' => ['type' => 'string'], 'email' => ['type' => 'string']]),
            'RegisterRequest' => self::object([
                'email' => ['type' => 'string', 'maxLength' => 256],
                'username' => $username,
                'password' => $password,
            ]),
            'LoginRequest' => self::object([
                'email' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 256],
                'password' => ['type' => 'string', 'minLength' => 1, 'maxLength' => AuthRules::PASSWORD_MAX_LENGTH],
            ]),
            'RefreshRequest' => self::object(['refreshToken' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 256]]),
            'GoogleLoginRequest' => self::object([
                'idToken' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 4096],
                'username' => self::nullable($username + ['description' => 'Obligatoire pour créer un compte (400 username_required sinon).']),
            ], required: ['idToken']),
            'UsernameAvailabilityResponse' => self::object(['available' => ['type' => 'boolean']]),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function me(): array
    {
        return [
            'MeResponse' => self::object([
                'id' => self::uuid(),
                'username' => ['type' => 'string'],
                'email' => ['type' => 'string'],
                'birthDate' => self::nullable(self::date()),
                'weeklyGoal' => ['type' => 'integer'],
                'timeZone' => ['type' => 'string', 'description' => 'Identifiant IANA.'],
                'friendCode' => ['type' => 'string'],
                'avatarUrl' => self::nullable(['type' => 'string']),
                'hasPassword' => ['type' => 'boolean'],
                'googleLinked' => ['type' => 'boolean'],
                'roles' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Triés par ordre alphabétique.'],
                'createdAt' => self::dateTime(),
                'latestWeight' => self::nullable(self::ref('MeasurementResponse')),
                'latestHeight' => self::nullable(self::ref('MeasurementResponse')),
            ]),
            'UpdateMeRequest' => self::object([
                'username' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 32, 'pattern' => '^(?=.{3,32}$)[A-Za-z0-9](?:[A-Za-z0-9._]*[A-Za-z0-9])?$'],
                'birthDate' => self::nullable(self::date('Entre 1900-01-01 et aujourd\'hui ; null efface la date.')),
                'weeklyGoal' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 7],
                'timeZone' => ['type' => 'string', 'maxLength' => 64, 'description' => 'Identifiant IANA (400 invalid_time_zone sinon).'],
            ], required: [], description: 'Seuls les champs présents sont modifiés.'),
            'ChangePasswordRequest' => self::object([
                'currentPassword' => self::nullable(['type' => 'string', 'maxLength' => AuthRules::PASSWORD_MAX_LENGTH, 'description' => 'Obligatoire si le compte a un mot de passe.']),
                'newPassword' => ['type' => 'string', 'minLength' => AuthRules::PASSWORD_MIN_LENGTH, 'maxLength' => AuthRules::PASSWORD_MAX_LENGTH, 'description' => 'Au moins une lettre et un chiffre.'],
            ], required: ['newPassword']),
            'DeleteAccountRequest' => self::object([
                'password' => self::nullable(['type' => 'string', 'description' => 'Obligatoire si le compte a un mot de passe.']),
            ], required: []),
            'MeStatsResponse' => self::object([
                'sessionsCount' => ['type' => 'integer'],
                'totalDurationSeconds' => ['type' => 'integer'],
                'totalVolumeKg' => ['type' => 'number'],
            ]),
            'AvatarResponse' => self::object(['avatarUrl' => ['type' => 'string']]),
            'ImageUploadRequest' => self::object([
                'file' => ['type' => 'string', 'format' => 'binary', 'description' => 'JPEG, PNG ou WebP (reconnu par sa signature), 5 Mo et 40 mégapixels au plus.'],
            ], description: 'multipart/form-data, un seul champ « file ».'),
            'MeasurementResponse' => self::object([
                'id' => self::uuid(),
                'type' => self::ref('MeasurementType'),
                'value' => ['type' => 'number'],
                'measuredAt' => self::dateTime(),
            ]),
            'CreateMeasurementRequest' => self::object([
                'type' => self::ref('MeasurementType'),
                'value' => ['type' => 'number', 'description' => '2 décimales au plus ; poids de 20 à 400 kg, taille de 50 à 260 cm (bornes incluses).'],
                'measuredAt' => self::nullable(self::dateTime('Pas dans le futur (5 minutes de tolérance). Défaut : maintenant.')),
            ], required: ['type', 'value']),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function exercises(): array
    {
        $item = [
            'id' => self::uuid(),
            'label' => ['type' => 'string'],
            'difficulty' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5],
            'tags' => ['type' => 'array', 'items' => self::ref('TagSummary'), 'description' => 'Ceux que je vois, triés par libellé.'],
            'metrics' => ['type' => 'array', 'items' => self::ref('MetricResponse'), 'description' => 'Triées par key.'],
            'imageUrl' => self::nullable(['type' => 'string']),
            'likesCount' => ['type' => 'integer'],
            'likedByMe' => ['type' => 'boolean'],
            'isGlobal' => ['type' => 'boolean'],
            'isPublic' => ['type' => 'boolean'],
            'isMine' => ['type' => 'boolean'],
        ];
        $uuids = fn (int $min, int $max): array => ['type' => 'array', 'items' => self::uuid(), 'minItems' => $min, 'maxItems' => $max];

        return [
            'ExerciseResponse' => self::object($item),
            'ExerciseDetailResponse' => self::object($item + [
                'pictures' => ['type' => 'array', 'items' => self::ref('PictureResponse')],
                'createdBy' => self::nullable(self::ref('ExerciseCreator')),
            ]),
            'ExerciseCreator' => self::object(['id' => self::uuid(), 'username' => ['type' => 'string']]),
            'PictureResponse' => self::object(['id' => self::uuid(), 'url' => ['type' => 'string']]),
            'PagedResponseOfExerciseResponse' => self::page('ExerciseResponse'),
            'CreateExerciseRequest' => self::object([
                'label' => ['type' => 'string', 'minLength' => 1, 'description' => 'Une fois les espaces de début et de fin retirés (enregistré sans eux) : 1 à 128 caractères.'],
                'difficulty' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5],
                'tagIds' => $uuids(1, 20),
                'metricIds' => self::nullable($uuids(0, 10)),
                'isPublic' => ['type' => 'boolean', 'description' => 'false par défaut.'],
                'isGlobal' => ['type' => 'boolean', 'description' => 'false par défaut ; permission exercises.manage_global.'],
            ], required: ['label', 'difficulty', 'tagIds']),
            'UpdateExerciseRequest' => self::object([
                'label' => self::nullable(['type' => 'string', 'minLength' => 1, 'description' => 'Une fois les espaces de début et de fin retirés (enregistré sans eux) : 1 à 128 caractères.']),
                'difficulty' => self::nullable(['type' => 'integer', 'minimum' => 1, 'maximum' => 5]),
                'tagIds' => self::nullable($uuids(1, 20)),
                'metricIds' => self::nullable($uuids(0, 10)),
                'isPublic' => self::nullable(['type' => 'boolean']),
            ], required: [], description: 'Un champ absent ou null ne change rien.'),
            'ExerciseImageResponse' => self::object(['imageUrl' => ['type' => 'string']]),
            'LastPerformanceResponse' => self::object([
                'sessionId' => self::uuid(),
                'startedAt' => self::dateTime(),
                'sets' => ['type' => 'array', 'items' => self::ref('LastPerformanceSet')],
            ]),
            'LastPerformanceSet' => self::object([
                'order' => ['type' => 'integer'],
                'type' => self::ref('SetType'),
                'reps' => self::nullable(['type' => 'integer']),
                'values' => ['type' => 'array', 'items' => self::ref('SetValueResponse')],
            ]),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function tagsAndMetrics(): array
    {
        return [
            'TagSummary' => self::object(['id' => self::uuid(), 'label' => ['type' => 'string'], 'type' => self::ref('TagType')]),
            'TagResponse' => self::object(['id' => self::uuid(), 'label' => ['type' => 'string'], 'type' => self::ref('TagType'), 'isGlobal' => ['type' => 'boolean']]),
            'CreateTagRequest' => self::object([
                'label' => ['type' => 'string', 'minLength' => 1, 'description' => 'Une fois les espaces de début et de fin retirés (enregistré sans eux) : 1 à 64 caractères.'],
                'type' => self::ref('TagType'),
                'isGlobal' => ['type' => 'boolean', 'description' => 'false par défaut ; permission tags.manage_global.'],
            ], required: ['label', 'type']),
            'UpdateTagRequest' => self::object([
                'label' => self::nullable(['type' => 'string', 'minLength' => 1, 'description' => 'Une fois les espaces de début et de fin retirés (enregistré sans eux) : 1 à 64 caractères.']),
                'type' => self::nullable(self::ref('TagType')),
            ], required: [], description: 'Un champ absent ou null ne change rien.'),
            'MetricResponse' => self::object(['id' => self::uuid(), 'key' => ['type' => 'string'], 'label' => ['type' => 'string'], 'unit' => ['type' => 'string']]),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function workouts(): array
    {
        $item = [
            'id' => self::uuid(),
            'name' => ['type' => 'string'],
            'scheduledDay' => self::nullable(self::ref('DayOfWeek')),
            'tags' => ['type' => 'array', 'items' => self::ref('TagSummary')],
            'exercisesCount' => ['type' => 'integer'],
            'estimatedDurationSeconds' => ['type' => 'integer'],
            'estimationSource' => ['type' => 'string', 'enum' => [WorkoutResource::HISTORY, WorkoutResource::TARGETS]],
            'likesCount' => ['type' => 'integer'],
            'likedByMe' => ['type' => 'boolean'],
            'isGlobal' => ['type' => 'boolean'],
            'isPublic' => ['type' => 'boolean'],
            'isMine' => ['type' => 'boolean'],
            'createdBy' => self::nullable(self::ref('WorkoutCreator')),
            'forkedFrom' => self::nullable(self::ref('WorkoutOrigin')),
        ];

        return [
            'WorkoutResponse' => self::object($item),
            'WorkoutDetailResponse' => self::object($item + [
                'exercises' => ['type' => 'array', 'items' => self::ref('WorkoutLineResponse')],
                'lastSession' => self::nullable(self::ref('LastSessionResponse')),
            ]),
            'WorkoutCreator' => self::object(['id' => self::uuid(), 'username' => ['type' => 'string']]),
            'WorkoutOrigin' => self::object(['id' => self::uuid(), 'name' => ['type' => 'string']]),
            'WorkoutLineResponse' => self::object([
                'id' => self::uuid(),
                'order' => ['type' => 'integer'],
                'exercise' => self::ref('WorkoutExerciseSummary'),
                'targetSets' => self::nullable(['type' => 'integer']),
                'targetReps' => self::nullable(['type' => 'integer']),
                'restTimeSeconds' => self::nullable(['type' => 'integer']),
            ]),
            'WorkoutExerciseSummary' => self::object([
                'id' => self::uuid(),
                'label' => ['type' => 'string'],
                'imageUrl' => self::nullable(['type' => 'string']),
                'tags' => ['type' => 'array', 'items' => self::ref('TagSummary')],
                'metrics' => ['type' => 'array', 'items' => self::ref('MetricResponse')],
                'isDeleted' => ['type' => 'boolean'],
            ]),
            'LastSessionResponse' => self::object([
                'id' => self::uuid(),
                'startedAt' => self::dateTime(),
                'durationSeconds' => ['type' => 'integer'],
                'volumeKg' => ['type' => 'number'],
            ]),
            'PagedResponseOfWorkoutResponse' => self::page('WorkoutResponse'),
            'SaveWorkoutRequest' => self::object([
                'name' => ['type' => 'string', 'minLength' => 1, 'description' => 'Une fois les espaces de début et de fin retirés (enregistré sans eux) : 1 à 128 caractères.'],
                'scheduledDay' => self::nullable(self::ref('DayOfWeek')),
                'tagIds' => self::nullable(['type' => 'array', 'items' => self::uuid(), 'maxItems' => 20]),
                'isPublic' => ['type' => 'boolean', 'description' => 'false par défaut.'],
                'isGlobal' => ['type' => 'boolean', 'description' => 'Création seulement (ignoré par PUT) ; permission workouts.manage_global.'],
                'exercises' => ['type' => 'array', 'items' => self::ref('WorkoutLineRequest'), 'minItems' => 1, 'maxItems' => 30],
            ], required: ['name', 'exercises']),
            'WorkoutLineRequest' => self::object([
                'id' => self::nullable(self::uuid('PUT : ligne à conserver. Ignoré à la création.')),
                'exerciseId' => self::uuid(),
                'targetSets' => self::nullable(['type' => 'integer', 'minimum' => 1, 'maximum' => 20]),
                'targetReps' => self::nullable(['type' => 'integer', 'minimum' => 1, 'maximum' => 100]),
                'restTimeSeconds' => self::nullable(['type' => 'integer', 'minimum' => 0, 'maximum' => 900]),
            ], required: ['exerciseId']),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function sessions(): array
    {
        $tagIds = self::nullable(['type' => 'array', 'items' => self::uuid(), 'maxItems' => 20]);
        $common = [
            'id' => self::uuid(),
            'name' => ['type' => 'string'],
            'workoutId' => self::nullable(self::uuid()),
            'startedAt' => self::dateTime(),
            'endedAt' => self::nullable(self::dateTime()),
            'durationSeconds' => self::nullable(['type' => 'integer', 'description' => 'null pour une séance en cours.']),
        ];

        return [
            'SessionListItem' => self::object($common + [
                'exercisesCount' => ['type' => 'integer'],
                'setsCount' => ['type' => 'integer'],
                'volumeKg' => ['type' => 'number'],
                'tags' => ['type' => 'array', 'items' => self::ref('TagSummary')],
                'photoUrl' => self::nullable(['type' => 'string']),
            ]),
            'PagedResponseOfSessionListItem' => self::page('SessionListItem'),
            'SessionDetailResponse' => self::object($common + [
                'feedback' => self::nullable(['type' => 'string']),
                'score' => self::nullable(['type' => 'number', 'description' => 'Toujours null.']),
                'tags' => ['type' => 'array', 'items' => self::ref('TagSummary')],
                'photoUrl' => self::nullable(['type' => 'string']),
                'volumeKg' => ['type' => 'number'],
                'exercises' => ['type' => 'array', 'items' => self::ref('SessionExerciseResponse')],
            ]),
            'SessionExerciseResponse' => self::object([
                'id' => self::uuid(),
                'order' => ['type' => 'integer'],
                'exercise' => self::ref('SessionExerciseInfo'),
                'feedback' => self::nullable(['type' => 'string']),
                'tags' => ['type' => 'array', 'items' => self::ref('TagSummary')],
                'volumeKg' => ['type' => 'number'],
                'sets' => ['type' => 'array', 'items' => self::ref('SetResponse')],
            ]),
            'SessionExerciseInfo' => self::object([
                'id' => self::uuid(),
                'label' => ['type' => 'string'],
                'imageUrl' => self::nullable(['type' => 'string']),
                'metrics' => ['type' => 'array', 'items' => self::ref('MetricResponse')],
                'isDeleted' => ['type' => 'boolean'],
            ]),
            'SetResponse' => self::object([
                'id' => self::uuid(),
                'order' => ['type' => 'integer'],
                'type' => self::ref('SetType'),
                'reps' => self::nullable(['type' => 'integer']),
                'values' => ['type' => 'array', 'items' => self::ref('SetValueResponse')],
            ]),
            'SetValueResponse' => self::object(['metricId' => self::uuid(), 'value' => ['type' => 'number']]),
            'SessionPhotoResponse' => self::object(['photoUrl' => ['type' => 'string']]),
            'CalendarDay' => self::object(['date' => self::date(), 'sessions' => ['type' => 'array', 'items' => self::ref('CalendarSession')]]),
            'CalendarSession' => self::object(['id' => self::uuid(), 'name' => ['type' => 'string']]),
            'WeekSummaryResponse' => self::object([
                'weekStart' => self::date('Lundi de la semaine en cours, dans mon fuseau.'),
                'sessionsCount' => ['type' => 'integer'],
                'weeklyGoal' => ['type' => 'integer'],
                'volumeKg' => ['type' => 'number'],
                'durationSeconds' => ['type' => 'integer'],
                'previousWeek' => self::ref('WeekTotals'),
            ]),
            'WeekTotals' => self::object(['sessionsCount' => ['type' => 'integer'], 'volumeKg' => ['type' => 'number'], 'durationSeconds' => ['type' => 'integer']]),
            'SyncSessionRequest' => self::object([
                'workoutId' => self::nullable(self::uuid()),
                'name' => self::nullable(['type' => 'string', 'maxLength' => 128, 'description' => 'Défaut : nom du programme, sinon « Séance libre ».']),
                'startedAt' => self::dateTime('Pas dans le futur (5 minutes de tolérance).'),
                'endedAt' => self::nullable(self::dateTime('≥ startedAt, 24 h de séance au plus, pas dans le futur. null : séance en cours.')),
                'feedback' => self::nullable(['type' => 'string', 'maxLength' => 1000]),
                'tagIds' => $tagIds,
                'exercises' => self::nullable(['type' => 'array', 'items' => self::ref('SyncSessionExercise'), 'maxItems' => 50, 'description' => 'Ordre des exercices = position dans le tableau.']),
            ], required: ['startedAt'], description: 'Séance complète saisie hors ligne. Tous les Id (lignes, séries) sont fournis par l\'appli et distincts.'),
            'SyncSessionExercise' => self::object([
                'id' => self::uuid(),
                'exerciseId' => self::uuid(),
                'feedback' => self::nullable(['type' => 'string', 'maxLength' => 1000]),
                'tagIds' => $tagIds,
                'sets' => self::nullable(['type' => 'array', 'items' => self::ref('SyncSet'), 'maxItems' => 50, 'description' => 'Ordre des séries = position dans le tableau.']),
            ], required: ['id', 'exerciseId']),
            'SyncSet' => self::object([
                'id' => self::uuid(),
                'type' => self::nullable(self::ref('SetType')),
                'reps' => self::nullable(['type' => 'integer', 'minimum' => 0, 'maximum' => 1000]),
                'values' => self::nullable(['type' => 'array', 'items' => self::ref('SyncSetValue'), 'maxItems' => 10, 'description' => 'Une seule valeur par métrique.']),
            ], required: ['id']),
            'SyncSetValue' => self::object([
                'metricId' => self::uuid(),
                'value' => ['type' => 'number', 'description' => '3 décimales au plus, dans les bornes de la métrique.'],
            ]),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function ping(): array
    {
        return [
            'PingResponse' => self::object(['serverTime' => self::dateTime()]),
            'EchoRequest' => self::object([
                'message' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200],
                'repeat' => ['type' => ['integer', 'string'], 'minimum' => 1, 'maximum' => 10, 'pattern' => '^\d+$', 'description' => 'Entier de 1 à 10 ; un texte numérique est accepté ("3").'],
            ]),
            'EchoResponse' => self::object(['message' => ['type' => 'string'], 'repeat' => ['type' => 'integer'], 'receivedAt' => self::dateTime()]),
        ];
    }

    /** @return array{'$ref': string} */
    public static function ref(string $name): array
    {
        return ['$ref' => '#/components/schemas/'.$name];
    }

    /**
     * @param  array<string, array<string, mixed>>  $properties
     * @param  list<string>|null  $required  null : tous les champs (forme d'une réponse)
     * @return array<string, mixed>
     */
    private static function object(array $properties, ?array $required = null, string $description = ''): array
    {
        return array_filter([
            'type' => 'object',
            'description' => $description,
            'properties' => $properties,
            'required' => $required ?? array_keys($properties),
        ], fn (mixed $value): bool => $value !== '' && $value !== []);
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private static function nullable(array $schema): array
    {
        if (isset($schema['$ref'])) {
            return ['oneOf' => [['type' => 'null'], $schema]];
        }

        $type = $schema['type'];

        return ['type' => [$type, 'null']] + $schema;
    }

    /** @return array<string, mixed> */
    private static function page(string $item): array
    {
        return self::object([
            'items' => ['type' => 'array', 'items' => self::ref($item)],
            'page' => ['type' => 'integer'],
            'pageSize' => ['type' => 'integer'],
            'totalCount' => ['type' => 'integer'],
        ]);
    }

    /** @return array<string, string> */
    private static function uuid(string $description = ''): array
    {
        return array_filter(['type' => 'string', 'format' => 'uuid', 'description' => $description]);
    }

    /** @return array<string, string> */
    private static function dateTime(string $description = ''): array
    {
        return array_filter(['type' => 'string', 'format' => 'date-time', 'description' => $description]);
    }

    /** @return array<string, string> */
    private static function date(string $description = ''): array
    {
        return array_filter(['type' => 'string', 'format' => 'date', 'description' => $description]);
    }

    /**
     * @param  list<\BackedEnum>  $cases
     * @return list<string>
     */
    private static function cases(array $cases): array
    {
        return array_map(fn (\BackedEnum $case): string => (string) $case->value, $cases);
    }
}
