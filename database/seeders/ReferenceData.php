<?php

namespace Database\Seeders;

use App\Enums\TagType;

/**
 * Données de référence de Flowlift, identiques à SeedData de la version C# (docs/sql/seed-csharp.sql).
 *
 * Les identifiants sont FIXES : ne jamais renuméroter ni réutiliser un numéro. Le seed insère ou met à jour
 * par identifiant ; changer un identifiant créerait un doublon (ou violerait une contrainte d'unicité).
 * Format : 00000000-0000-7000-8000-KKKKNNNNNNNN (KKKK = catégorie, NNNNNNNN = numéro).
 */
final class ReferenceData
{
    // Rôles (0001).
    public const ROLE_USER = '00000000-0000-7000-8000-000100000001';

    public const ROLE_ADMIN = '00000000-0000-7000-8000-000100000002';

    // Permissions (0002).
    public const PERMISSION_MANAGE_GLOBAL_EXERCISES = '00000000-0000-7000-8000-000200000001';

    public const PERMISSION_MANAGE_GLOBAL_WORKOUTS = '00000000-0000-7000-8000-000200000002';

    public const PERMISSION_MANAGE_GLOBAL_TAGS = '00000000-0000-7000-8000-000200000003';

    // Métriques (0003).
    public const METRIC_WEIGHT = '00000000-0000-7000-8000-000300000001';

    public const METRIC_DURATION = '00000000-0000-7000-8000-000300000002';

    public const METRIC_DISTANCE = '00000000-0000-7000-8000-000300000003';

    // Libellés globaux (0004).
    public const TAG_CHEST = '00000000-0000-7000-8000-000400000001';

    public const TAG_BACK = '00000000-0000-7000-8000-000400000002';

    public const TAG_SHOULDERS = '00000000-0000-7000-8000-000400000003';

    public const TAG_BICEPS = '00000000-0000-7000-8000-000400000004';

    public const TAG_TRICEPS = '00000000-0000-7000-8000-000400000005';

    public const TAG_FOREARMS = '00000000-0000-7000-8000-000400000006';

    public const TAG_ABS = '00000000-0000-7000-8000-000400000007';

    public const TAG_QUADRICEPS = '00000000-0000-7000-8000-000400000008';

    public const TAG_HAMSTRINGS = '00000000-0000-7000-8000-000400000009';

    public const TAG_GLUTES = '00000000-0000-7000-8000-000400000010';

    public const TAG_CALVES = '00000000-0000-7000-8000-000400000011';

    public const TAG_CARDIO = '00000000-0000-7000-8000-000400000012';

    // Exercices globaux (0005).
    public const EXERCISE_BENCH_PRESS = '00000000-0000-7000-8000-000500000001';

    public const EXERCISE_INCLINE_DUMBBELL_PRESS = '00000000-0000-7000-8000-000500000002';

    public const EXERCISE_CABLE_FLY = '00000000-0000-7000-8000-000500000003';

    public const EXERCISE_PUSH_UP = '00000000-0000-7000-8000-000500000004';

    public const EXERCISE_DIPS = '00000000-0000-7000-8000-000500000005';

    public const EXERCISE_SQUAT = '00000000-0000-7000-8000-000500000006';

    public const EXERCISE_DEADLIFT = '00000000-0000-7000-8000-000500000007';

    public const EXERCISE_ROMANIAN_DEADLIFT = '00000000-0000-7000-8000-000500000008';

    public const EXERCISE_LEG_PRESS = '00000000-0000-7000-8000-000500000009';

    public const EXERCISE_DUMBBELL_LUNGE = '00000000-0000-7000-8000-000500000010';

    public const EXERCISE_LEG_EXTENSION = '00000000-0000-7000-8000-000500000011';

    public const EXERCISE_LYING_LEG_CURL = '00000000-0000-7000-8000-000500000012';

    public const EXERCISE_HIP_THRUST = '00000000-0000-7000-8000-000500000013';

    public const EXERCISE_STANDING_CALF_RAISE = '00000000-0000-7000-8000-000500000014';

    public const EXERCISE_PULL_UP = '00000000-0000-7000-8000-000500000015';

    public const EXERCISE_LAT_PULLDOWN = '00000000-0000-7000-8000-000500000016';

    public const EXERCISE_BARBELL_ROW = '00000000-0000-7000-8000-000500000017';

    public const EXERCISE_ONE_ARM_DUMBBELL_ROW = '00000000-0000-7000-8000-000500000018';

    public const EXERCISE_SEATED_CABLE_ROW = '00000000-0000-7000-8000-000500000019';

    public const EXERCISE_OVERHEAD_PRESS = '00000000-0000-7000-8000-000500000020';

    public const EXERCISE_LATERAL_RAISE = '00000000-0000-7000-8000-000500000021';

    public const EXERCISE_REAR_DELT_FLY = '00000000-0000-7000-8000-000500000022';

    public const EXERCISE_BARBELL_CURL = '00000000-0000-7000-8000-000500000023';

    public const EXERCISE_HAMMER_CURL = '00000000-0000-7000-8000-000500000024';

    public const EXERCISE_TRICEPS_PUSHDOWN = '00000000-0000-7000-8000-000500000025';

    public const EXERCISE_SKULL_CRUSHER = '00000000-0000-7000-8000-000500000026';

    public const EXERCISE_PLANK = '00000000-0000-7000-8000-000500000027';

    public const EXERCISE_CRUNCH = '00000000-0000-7000-8000-000500000028';

    public const EXERCISE_HANGING_LEG_RAISE = '00000000-0000-7000-8000-000500000029';

    public const EXERCISE_WRIST_CURL = '00000000-0000-7000-8000-000500000030';

    public const EXERCISE_TREADMILL_RUN = '00000000-0000-7000-8000-000500000031';

    public const EXERCISE_ROWING = '00000000-0000-7000-8000-000500000032';

    // Programmes globaux (0006).
    public const WORKOUT_CHEST_TRICEPS = '00000000-0000-7000-8000-000600000001';

    public const WORKOUT_BACK_BICEPS = '00000000-0000-7000-8000-000600000002';

    public const WORKOUT_LEGS = '00000000-0000-7000-8000-000600000003';

    // Slugs des permissions (Permissions en C#).
    public const SLUG_MANAGE_GLOBAL_EXERCISES = 'exercises.manage_global';

    public const SLUG_MANAGE_GLOBAL_WORKOUTS = 'workouts.manage_global';

    public const SLUG_MANAGE_GLOBAL_TAGS = 'tags.manage_global';

    /** Ligne de programme : 0007 + numéro de programme (2 chiffres) + rang (2 chiffres). */
    public static function line(int $workout, int $rank): string
    {
        return sprintf('00000000-0000-7000-8000-0007%08d', $workout * 100 + $rank);
    }

    /** @return list<array{id: string, slug: string}> */
    public static function permissions(): array
    {
        return [
            ['id' => self::PERMISSION_MANAGE_GLOBAL_EXERCISES, 'slug' => self::SLUG_MANAGE_GLOBAL_EXERCISES],
            ['id' => self::PERMISSION_MANAGE_GLOBAL_WORKOUTS, 'slug' => self::SLUG_MANAGE_GLOBAL_WORKOUTS],
            ['id' => self::PERMISSION_MANAGE_GLOBAL_TAGS, 'slug' => self::SLUG_MANAGE_GLOBAL_TAGS],
        ];
    }

    /** @return list<array{id: string, name: string, permissions: list<string>}> */
    public static function roles(): array
    {
        return [
            ['id' => self::ROLE_USER, 'name' => 'user', 'permissions' => []],
            ['id' => self::ROLE_ADMIN, 'name' => 'admin', 'permissions' => [
                self::PERMISSION_MANAGE_GLOBAL_EXERCISES,
                self::PERMISSION_MANAGE_GLOBAL_WORKOUTS,
                self::PERMISSION_MANAGE_GLOBAL_TAGS,
            ]],
        ];
    }

    /** @return list<array{id: string, key: string, label: string, unit: string}> */
    public static function metrics(): array
    {
        return [
            ['id' => self::METRIC_WEIGHT, 'key' => 'weight', 'label' => 'Poids', 'unit' => 'kg'],
            ['id' => self::METRIC_DURATION, 'key' => 'duration', 'label' => 'Durée', 'unit' => 's'],
            ['id' => self::METRIC_DISTANCE, 'key' => 'distance', 'label' => 'Distance', 'unit' => 'm'],
        ];
    }

    /** @return list<array{id: string, label: string, type: TagType}> */
    public static function tags(): array
    {
        $muscle = fn (string $id, string $label): array => ['id' => $id, 'label' => $label, 'type' => TagType::Muscle];

        return [
            $muscle(self::TAG_CHEST, 'Pectoraux'),
            $muscle(self::TAG_BACK, 'Dos'),
            $muscle(self::TAG_SHOULDERS, 'Épaules'),
            $muscle(self::TAG_BICEPS, 'Biceps'),
            $muscle(self::TAG_TRICEPS, 'Triceps'),
            $muscle(self::TAG_FOREARMS, 'Avant-bras'),
            $muscle(self::TAG_ABS, 'Abdos'),
            $muscle(self::TAG_QUADRICEPS, 'Quadriceps'),
            $muscle(self::TAG_HAMSTRINGS, 'Ischios'),
            $muscle(self::TAG_GLUTES, 'Fessiers'),
            $muscle(self::TAG_CALVES, 'Mollets'),
            $muscle(self::TAG_CARDIO, 'Cardio'),
        ];
    }

    /** @return list<array{id: string, label: string, difficulty: int, tags: list<string>, metrics: list<string>}> */
    public static function exercises(): array
    {
        /** @var list<string> $weight */
        $weight = [self::METRIC_WEIGHT];
        /** @var list<string> $bodyWeight */
        $bodyWeight = [];

        return [
            self::exercise(self::EXERCISE_BENCH_PRESS, 'Développé couché', 2, [self::TAG_CHEST, self::TAG_TRICEPS, self::TAG_SHOULDERS], $weight),
            self::exercise(self::EXERCISE_INCLINE_DUMBBELL_PRESS, 'Développé incliné haltères', 2, [self::TAG_CHEST, self::TAG_SHOULDERS], $weight),
            self::exercise(self::EXERCISE_CABLE_FLY, 'Écarté à la poulie', 1, [self::TAG_CHEST], $weight),
            self::exercise(self::EXERCISE_PUSH_UP, 'Pompes', 1, [self::TAG_CHEST, self::TAG_TRICEPS], $bodyWeight),
            self::exercise(self::EXERCISE_DIPS, 'Dips', 3, [self::TAG_CHEST, self::TAG_TRICEPS], $bodyWeight),
            self::exercise(self::EXERCISE_SQUAT, 'Squat', 3, [self::TAG_QUADRICEPS, self::TAG_GLUTES], $weight),
            self::exercise(self::EXERCISE_DEADLIFT, 'Soulevé de terre', 4, [self::TAG_BACK, self::TAG_HAMSTRINGS, self::TAG_GLUTES], $weight),
            self::exercise(self::EXERCISE_ROMANIAN_DEADLIFT, 'Soulevé de terre jambes tendues', 3, [self::TAG_HAMSTRINGS, self::TAG_GLUTES], $weight),
            self::exercise(self::EXERCISE_LEG_PRESS, 'Presse à cuisses', 1, [self::TAG_QUADRICEPS, self::TAG_GLUTES], $weight),
            self::exercise(self::EXERCISE_DUMBBELL_LUNGE, 'Fentes haltères', 2, [self::TAG_QUADRICEPS, self::TAG_GLUTES], $weight),
            self::exercise(self::EXERCISE_LEG_EXTENSION, 'Leg extension', 1, [self::TAG_QUADRICEPS], $weight),
            self::exercise(self::EXERCISE_LYING_LEG_CURL, 'Leg curl allongé', 1, [self::TAG_HAMSTRINGS], $weight),
            self::exercise(self::EXERCISE_HIP_THRUST, 'Hip thrust', 2, [self::TAG_GLUTES], $weight),
            self::exercise(self::EXERCISE_STANDING_CALF_RAISE, 'Mollets debout à la machine', 1, [self::TAG_CALVES], $weight),
            self::exercise(self::EXERCISE_PULL_UP, 'Tractions', 3, [self::TAG_BACK, self::TAG_BICEPS], $bodyWeight),
            self::exercise(self::EXERCISE_LAT_PULLDOWN, 'Tirage vertical à la poulie', 1, [self::TAG_BACK, self::TAG_BICEPS], $weight),
            self::exercise(self::EXERCISE_BARBELL_ROW, 'Rowing barre', 3, [self::TAG_BACK], $weight),
            self::exercise(self::EXERCISE_ONE_ARM_DUMBBELL_ROW, 'Rowing haltère un bras', 2, [self::TAG_BACK], $weight),
            self::exercise(self::EXERCISE_SEATED_CABLE_ROW, 'Tirage horizontal à la poulie', 1, [self::TAG_BACK], $weight),
            self::exercise(self::EXERCISE_OVERHEAD_PRESS, 'Développé militaire', 3, [self::TAG_SHOULDERS, self::TAG_TRICEPS], $weight),
            self::exercise(self::EXERCISE_LATERAL_RAISE, 'Élévations latérales', 1, [self::TAG_SHOULDERS], $weight),
            self::exercise(self::EXERCISE_REAR_DELT_FLY, 'Oiseau haltères', 1, [self::TAG_SHOULDERS, self::TAG_BACK], $weight),
            self::exercise(self::EXERCISE_BARBELL_CURL, 'Curl biceps barre', 1, [self::TAG_BICEPS], $weight),
            self::exercise(self::EXERCISE_HAMMER_CURL, 'Curl marteau', 1, [self::TAG_BICEPS, self::TAG_FOREARMS], $weight),
            self::exercise(self::EXERCISE_TRICEPS_PUSHDOWN, 'Extension triceps à la poulie', 1, [self::TAG_TRICEPS], $weight),
            self::exercise(self::EXERCISE_SKULL_CRUSHER, 'Barre au front', 2, [self::TAG_TRICEPS], $weight),
            self::exercise(self::EXERCISE_PLANK, 'Gainage', 1, [self::TAG_ABS], [self::METRIC_DURATION]),
            self::exercise(self::EXERCISE_CRUNCH, 'Crunch', 1, [self::TAG_ABS], $bodyWeight),
            self::exercise(self::EXERCISE_HANGING_LEG_RAISE, 'Relevé de jambes suspendu', 3, [self::TAG_ABS], $bodyWeight),
            self::exercise(self::EXERCISE_WRIST_CURL, 'Curl poignets', 1, [self::TAG_FOREARMS], $weight),
            self::exercise(self::EXERCISE_TREADMILL_RUN, 'Course sur tapis', 1, [self::TAG_CARDIO], [self::METRIC_DURATION, self::METRIC_DISTANCE]),
            self::exercise(self::EXERCISE_ROWING, 'Rameur', 2, [self::TAG_CARDIO, self::TAG_BACK], [self::METRIC_DURATION, self::METRIC_DISTANCE]),
        ];
    }

    /**
     * @param  list<string>  $tags
     * @param  list<string>  $metrics
     * @return array{id: string, label: string, difficulty: int, tags: list<string>, metrics: list<string>}
     */
    private static function exercise(string $id, string $label, int $difficulty, array $tags, array $metrics): array
    {
        return ['id' => $id, 'label' => $label, 'difficulty' => $difficulty, 'tags' => $tags, 'metrics' => $metrics];
    }

    /**
     * Programmes ; le rang d'une ligne (« order ») est sa position dans la liste, à partir de 1.
     *
     * @return list<array{id: string, name: string, tags: list<string>, lines: list<array{id: string, exercise_id: string, target_sets: int, target_reps: int, rest_time_seconds: int}>}>
     */
    public static function workouts(): array
    {
        $line = fn (int $workout, int $rank, string $exercise, int $sets, int $reps, int $rest): array => [
            'id' => self::line($workout, $rank), 'exercise_id' => $exercise,
            'target_sets' => $sets, 'target_reps' => $reps, 'rest_time_seconds' => $rest,
        ];

        return [
            ['id' => self::WORKOUT_CHEST_TRICEPS, 'name' => 'Pecs - Triceps', 'tags' => [self::TAG_CHEST, self::TAG_TRICEPS], 'lines' => [
                $line(1, 1, self::EXERCISE_BENCH_PRESS, 4, 8, 120),
                $line(1, 2, self::EXERCISE_INCLINE_DUMBBELL_PRESS, 3, 10, 90),
                $line(1, 3, self::EXERCISE_CABLE_FLY, 3, 12, 60),
                $line(1, 4, self::EXERCISE_DIPS, 3, 10, 90),
                $line(1, 5, self::EXERCISE_SKULL_CRUSHER, 3, 10, 90),
                $line(1, 6, self::EXERCISE_TRICEPS_PUSHDOWN, 3, 12, 60),
            ]],
            ['id' => self::WORKOUT_BACK_BICEPS, 'name' => 'Dos - Biceps', 'tags' => [self::TAG_BACK, self::TAG_BICEPS], 'lines' => [
                $line(2, 1, self::EXERCISE_PULL_UP, 4, 8, 120),
                $line(2, 2, self::EXERCISE_BARBELL_ROW, 4, 8, 120),
                $line(2, 3, self::EXERCISE_LAT_PULLDOWN, 3, 10, 90),
                $line(2, 4, self::EXERCISE_ONE_ARM_DUMBBELL_ROW, 3, 10, 90),
                $line(2, 5, self::EXERCISE_BARBELL_CURL, 3, 10, 60),
                $line(2, 6, self::EXERCISE_HAMMER_CURL, 3, 12, 60),
            ]],
            ['id' => self::WORKOUT_LEGS, 'name' => 'Jambes', 'tags' => [self::TAG_QUADRICEPS, self::TAG_HAMSTRINGS, self::TAG_GLUTES, self::TAG_CALVES], 'lines' => [
                $line(3, 1, self::EXERCISE_SQUAT, 4, 6, 180),
                $line(3, 2, self::EXERCISE_LEG_PRESS, 3, 10, 120),
                $line(3, 3, self::EXERCISE_ROMANIAN_DEADLIFT, 3, 10, 120),
                $line(3, 4, self::EXERCISE_DUMBBELL_LUNGE, 3, 10, 90),
                $line(3, 5, self::EXERCISE_LYING_LEG_CURL, 3, 12, 60),
                $line(3, 6, self::EXERCISE_LEG_EXTENSION, 3, 12, 60),
                $line(3, 7, self::EXERCISE_STANDING_CALF_RAISE, 4, 15, 60),
            ]],
        ];
    }
}
