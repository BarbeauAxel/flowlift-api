using Flowlift.Api.Common.Auth;
using Flowlift.Api.Features.Exercises;

namespace Flowlift.Api.Data.Seed;

/// <summary>
/// Données de référence de Flowlift.
/// <para>
/// Les identifiants sont FIXES : ne jamais renuméroter ni réutiliser un numéro. Le seed insère ou met à
/// jour par Id ; changer un Id créerait un doublon (ou violerait une contrainte d'unicité).
/// Format : 00000000-0000-7000-8000-KKKKNNNNNNNN (KKKK = catégorie, NNNNNNNN = numéro).
/// </para>
/// </summary>
public static class SeedData
{
    private static Guid Id(int kind, int number) => Guid.Parse($"00000000-0000-7000-8000-{kind:D4}{number:D8}");

    public static class Roles
    {
        public static readonly Guid User = Id(1, 1);
        public static readonly Guid Admin = Id(1, 2);
    }

    public static class Permissions
    {
        public static readonly Guid ManageGlobalExercises = Id(2, 1);
        public static readonly Guid ManageGlobalWorkouts = Id(2, 2);
        public static readonly Guid ManageGlobalTags = Id(2, 3);
    }

    public static class Metrics
    {
        public static readonly Guid Weight = Id(3, 1);
        public static readonly Guid Duration = Id(3, 2);
        public static readonly Guid Distance = Id(3, 3);
    }

    public static class Tags
    {
        public static readonly Guid Chest = Id(4, 1);
        public static readonly Guid Back = Id(4, 2);
        public static readonly Guid Shoulders = Id(4, 3);
        public static readonly Guid Biceps = Id(4, 4);
        public static readonly Guid Triceps = Id(4, 5);
        public static readonly Guid Forearms = Id(4, 6);
        public static readonly Guid Abs = Id(4, 7);
        public static readonly Guid Quadriceps = Id(4, 8);
        public static readonly Guid Hamstrings = Id(4, 9);
        public static readonly Guid Glutes = Id(4, 10);
        public static readonly Guid Calves = Id(4, 11);
        public static readonly Guid Cardio = Id(4, 12);
    }

    public static class Exercises
    {
        public static readonly Guid BenchPress = Id(5, 1);
        public static readonly Guid InclineDumbbellPress = Id(5, 2);
        public static readonly Guid CableFly = Id(5, 3);
        public static readonly Guid PushUp = Id(5, 4);
        public static readonly Guid Dips = Id(5, 5);
        public static readonly Guid Squat = Id(5, 6);
        public static readonly Guid Deadlift = Id(5, 7);
        public static readonly Guid RomanianDeadlift = Id(5, 8);
        public static readonly Guid LegPress = Id(5, 9);
        public static readonly Guid DumbbellLunge = Id(5, 10);
        public static readonly Guid LegExtension = Id(5, 11);
        public static readonly Guid LyingLegCurl = Id(5, 12);
        public static readonly Guid HipThrust = Id(5, 13);
        public static readonly Guid StandingCalfRaise = Id(5, 14);
        public static readonly Guid PullUp = Id(5, 15);
        public static readonly Guid LatPulldown = Id(5, 16);
        public static readonly Guid BarbellRow = Id(5, 17);
        public static readonly Guid OneArmDumbbellRow = Id(5, 18);
        public static readonly Guid SeatedCableRow = Id(5, 19);
        public static readonly Guid OverheadPress = Id(5, 20);
        public static readonly Guid LateralRaise = Id(5, 21);
        public static readonly Guid RearDeltFly = Id(5, 22);
        public static readonly Guid BarbellCurl = Id(5, 23);
        public static readonly Guid HammerCurl = Id(5, 24);
        public static readonly Guid TricepsPushdown = Id(5, 25);
        public static readonly Guid SkullCrusher = Id(5, 26);
        public static readonly Guid Plank = Id(5, 27);
        public static readonly Guid Crunch = Id(5, 28);
        public static readonly Guid HangingLegRaise = Id(5, 29);
        public static readonly Guid WristCurl = Id(5, 30);
        public static readonly Guid TreadmillRun = Id(5, 31);
        public static readonly Guid Rowing = Id(5, 32);
    }

    public static class Workouts
    {
        public static readonly Guid ChestTriceps = Id(6, 1);
        public static readonly Guid BackBiceps = Id(6, 2);
        public static readonly Guid Legs = Id(6, 3);
    }

    // Lignes de programme : 0007 + numéro de programme (2 chiffres) + rang (2 chiffres).
    private static Guid Line(int workout, int rank) => Id(7, (workout * 100) + rank);

    public static readonly IReadOnlyList<PermissionSeed> PermissionList =
    [
        new(Permissions.ManageGlobalExercises, PermissionSlugs.ManageGlobalExercises),
        new(Permissions.ManageGlobalWorkouts, PermissionSlugs.ManageGlobalWorkouts),
        new(Permissions.ManageGlobalTags, PermissionSlugs.ManageGlobalTags),
    ];

    public static readonly IReadOnlyList<RoleSeed> RoleList =
    [
        new(Roles.User, "user", []),
        new(Roles.Admin, "admin", [Permissions.ManageGlobalExercises, Permissions.ManageGlobalWorkouts, Permissions.ManageGlobalTags]),
    ];

    public static readonly IReadOnlyList<MetricSeed> MetricList =
    [
        new(Metrics.Weight, "weight", "Poids", "kg"),
        new(Metrics.Duration, "duration", "Durée", "s"),
        new(Metrics.Distance, "distance", "Distance", "m"),
    ];

    public static readonly IReadOnlyList<TagSeed> TagList =
    [
        new(Tags.Chest, "Pectoraux", TagType.Muscle),
        new(Tags.Back, "Dos", TagType.Muscle),
        new(Tags.Shoulders, "Épaules", TagType.Muscle),
        new(Tags.Biceps, "Biceps", TagType.Muscle),
        new(Tags.Triceps, "Triceps", TagType.Muscle),
        new(Tags.Forearms, "Avant-bras", TagType.Muscle),
        new(Tags.Abs, "Abdos", TagType.Muscle),
        new(Tags.Quadriceps, "Quadriceps", TagType.Muscle),
        new(Tags.Hamstrings, "Ischios", TagType.Muscle),
        new(Tags.Glutes, "Fessiers", TagType.Muscle),
        new(Tags.Calves, "Mollets", TagType.Muscle),
        new(Tags.Cardio, "Cardio", TagType.Muscle),
    ];

    private static readonly Guid[] WeightOnly = [Metrics.Weight];
    private static readonly Guid[] BodyWeight = [];

    public static readonly IReadOnlyList<ExerciseSeed> ExerciseList =
    [
        new(Exercises.BenchPress, "Développé couché", 2, [Tags.Chest, Tags.Triceps, Tags.Shoulders], WeightOnly),
        new(Exercises.InclineDumbbellPress, "Développé incliné haltères", 2, [Tags.Chest, Tags.Shoulders], WeightOnly),
        new(Exercises.CableFly, "Écarté à la poulie", 1, [Tags.Chest], WeightOnly),
        new(Exercises.PushUp, "Pompes", 1, [Tags.Chest, Tags.Triceps], BodyWeight),
        new(Exercises.Dips, "Dips", 3, [Tags.Chest, Tags.Triceps], BodyWeight),
        new(Exercises.Squat, "Squat", 3, [Tags.Quadriceps, Tags.Glutes], WeightOnly),
        new(Exercises.Deadlift, "Soulevé de terre", 4, [Tags.Back, Tags.Hamstrings, Tags.Glutes], WeightOnly),
        new(Exercises.RomanianDeadlift, "Soulevé de terre jambes tendues", 3, [Tags.Hamstrings, Tags.Glutes], WeightOnly),
        new(Exercises.LegPress, "Presse à cuisses", 1, [Tags.Quadriceps, Tags.Glutes], WeightOnly),
        new(Exercises.DumbbellLunge, "Fentes haltères", 2, [Tags.Quadriceps, Tags.Glutes], WeightOnly),
        new(Exercises.LegExtension, "Leg extension", 1, [Tags.Quadriceps], WeightOnly),
        new(Exercises.LyingLegCurl, "Leg curl allongé", 1, [Tags.Hamstrings], WeightOnly),
        new(Exercises.HipThrust, "Hip thrust", 2, [Tags.Glutes], WeightOnly),
        new(Exercises.StandingCalfRaise, "Mollets debout à la machine", 1, [Tags.Calves], WeightOnly),
        new(Exercises.PullUp, "Tractions", 3, [Tags.Back, Tags.Biceps], BodyWeight),
        new(Exercises.LatPulldown, "Tirage vertical à la poulie", 1, [Tags.Back, Tags.Biceps], WeightOnly),
        new(Exercises.BarbellRow, "Rowing barre", 3, [Tags.Back], WeightOnly),
        new(Exercises.OneArmDumbbellRow, "Rowing haltère un bras", 2, [Tags.Back], WeightOnly),
        new(Exercises.SeatedCableRow, "Tirage horizontal à la poulie", 1, [Tags.Back], WeightOnly),
        new(Exercises.OverheadPress, "Développé militaire", 3, [Tags.Shoulders, Tags.Triceps], WeightOnly),
        new(Exercises.LateralRaise, "Élévations latérales", 1, [Tags.Shoulders], WeightOnly),
        new(Exercises.RearDeltFly, "Oiseau haltères", 1, [Tags.Shoulders, Tags.Back], WeightOnly),
        new(Exercises.BarbellCurl, "Curl biceps barre", 1, [Tags.Biceps], WeightOnly),
        new(Exercises.HammerCurl, "Curl marteau", 1, [Tags.Biceps, Tags.Forearms], WeightOnly),
        new(Exercises.TricepsPushdown, "Extension triceps à la poulie", 1, [Tags.Triceps], WeightOnly),
        new(Exercises.SkullCrusher, "Barre au front", 2, [Tags.Triceps], WeightOnly),
        new(Exercises.Plank, "Gainage", 1, [Tags.Abs], [Metrics.Duration]),
        new(Exercises.Crunch, "Crunch", 1, [Tags.Abs], BodyWeight),
        new(Exercises.HangingLegRaise, "Relevé de jambes suspendu", 3, [Tags.Abs], BodyWeight),
        new(Exercises.WristCurl, "Curl poignets", 1, [Tags.Forearms], WeightOnly),
        new(Exercises.TreadmillRun, "Course sur tapis", 1, [Tags.Cardio], [Metrics.Duration, Metrics.Distance]),
        new(Exercises.Rowing, "Rameur", 2, [Tags.Cardio, Tags.Back], [Metrics.Duration, Metrics.Distance]),
    ];

    public static readonly IReadOnlyList<WorkoutSeed> WorkoutList =
    [
        new(Workouts.ChestTriceps, "Pecs - Triceps", [Tags.Chest, Tags.Triceps],
        [
            new(Line(1, 1), Exercises.BenchPress, 4, 8, 120),
            new(Line(1, 2), Exercises.InclineDumbbellPress, 3, 10, 90),
            new(Line(1, 3), Exercises.CableFly, 3, 12, 60),
            new(Line(1, 4), Exercises.Dips, 3, 10, 90),
            new(Line(1, 5), Exercises.SkullCrusher, 3, 10, 90),
            new(Line(1, 6), Exercises.TricepsPushdown, 3, 12, 60),
        ]),
        new(Workouts.BackBiceps, "Dos - Biceps", [Tags.Back, Tags.Biceps],
        [
            new(Line(2, 1), Exercises.PullUp, 4, 8, 120),
            new(Line(2, 2), Exercises.BarbellRow, 4, 8, 120),
            new(Line(2, 3), Exercises.LatPulldown, 3, 10, 90),
            new(Line(2, 4), Exercises.OneArmDumbbellRow, 3, 10, 90),
            new(Line(2, 5), Exercises.BarbellCurl, 3, 10, 60),
            new(Line(2, 6), Exercises.HammerCurl, 3, 12, 60),
        ]),
        new(Workouts.Legs, "Jambes", [Tags.Quadriceps, Tags.Hamstrings, Tags.Glutes, Tags.Calves],
        [
            new(Line(3, 1), Exercises.Squat, 4, 6, 180),
            new(Line(3, 2), Exercises.LegPress, 3, 10, 120),
            new(Line(3, 3), Exercises.RomanianDeadlift, 3, 10, 120),
            new(Line(3, 4), Exercises.DumbbellLunge, 3, 10, 90),
            new(Line(3, 5), Exercises.LyingLegCurl, 3, 12, 60),
            new(Line(3, 6), Exercises.LegExtension, 3, 12, 60),
            new(Line(3, 7), Exercises.StandingCalfRaise, 4, 15, 60),
        ]),
    ];
}

public interface ISeed
{
    Guid Id { get; }
}

public sealed record PermissionSeed(Guid Id, string Slug) : ISeed;

public sealed record RoleSeed(Guid Id, string Name, Guid[] PermissionIds) : ISeed;

public sealed record MetricSeed(Guid Id, string Key, string Label, string Unit) : ISeed;

public sealed record TagSeed(Guid Id, string Label, TagType Type) : ISeed;

public sealed record ExerciseSeed(Guid Id, string Label, short Difficulty, Guid[] TagIds, Guid[] MetricIds) : ISeed;

public sealed record WorkoutSeed(Guid Id, string Name, Guid[] TagIds, WorkoutExerciseSeed[] Exercises) : ISeed;

public sealed record WorkoutExerciseSeed(Guid Id, Guid ExerciseId, int TargetSets, int TargetReps, int RestTimeSeconds);
