using System.Linq.Expressions;
using Flowlift.Api.Common.Pagination;
using Flowlift.Api.Common.Validation;
using Flowlift.Api.Features.Exercises;
using Flowlift.Api.Features.Metrics;
using FluentValidation;

namespace Flowlift.Api.Features.Workouts;

/// <summary>
/// LA règle de visibilité et de modification des programmes (même règle que les exercices).
/// Invisible → 404, jamais 403.
/// </summary>
public static class WorkoutVisibility
{
    /// <summary>Non supprimé ET (global OU public OU à moi). Teste DeletedAt : utilisable avec IgnoreQueryFilters.</summary>
    public static Expression<Func<Workout, bool>> IsVisibleTo(Guid userId) =>
        workout => workout.DeletedAt == null && (workout.IsGlobal || workout.IsPublic || workout.CreatedByUserId == userId);

    public static IQueryable<Workout> VisibleTo(this IQueryable<Workout> workouts, Guid userId) =>
        workouts.Where(IsVisibleTo(userId));

    /// <summary>À moi, ou global avec « workouts.manage_global ». À n'appeler que sur un programme visible.</summary>
    public static bool CanEdit(Workout workout, Guid userId, bool canManageGlobal) =>
        workout.CreatedByUserId == userId || (workout.IsGlobal && canManageGlobal);
}

public enum WorkoutScope
{
    /// <summary>Mes programmes (défaut).</summary>
    Mine,

    /// <summary>Les programmes officiels.</summary>
    Global,

    /// <summary>Les programmes publics de la communauté (hors officiels).</summary>
    Public,
}

public enum WorkoutSort
{
    /// <summary>Plus récents d'abord (défaut).</summary>
    Recent,

    /// <summary>Likes décroissants.</summary>
    Popular,

    /// <summary>Ordre alphabétique.</summary>
    Alpha,
}

public static class EstimationSources
{
    /// <summary>Moyenne de mes 3 dernières séances terminées de ce programme.</summary>
    public const string History = "history";

    /// <summary>Calcul à partir des objectifs des exercices.</summary>
    public const string Targets = "targets";
}

public static class WorkoutRules
{
    public const int MinExercises = 1;
    public const int MaxExercises = 30;
    public const int MaxTags = 20;

    // Estimation sans historique : séries × (reps × 4 s + repos), avec ces valeurs pour un objectif vide.
    public const int DefaultTargetSets = 3;
    public const int DefaultTargetReps = 10;
    public const int DefaultRestSeconds = 90;
    public const int SecondsPerRep = 4;

    /// <summary>Nombre de séances terminées prises en compte pour l'estimation par l'historique.</summary>
    public const int HistorySessions = 3;
}

/// <param name="Scope">mine (défaut), global, public : insensible à la casse.</param>
/// <param name="Sort">recent (défaut), popular, alpha : insensible à la casse.</param>
public sealed record WorkoutListQuery(
    string? Search,
    Guid[]? TagIds,
    string? Scope,
    string? Sort,
    int Page = 1,
    int PageSize = PagedRequest.DefaultPageSize)
{
    public WorkoutScope ParsedScope => QueryEnums.Parse(Scope, WorkoutScope.Mine);

    public WorkoutSort ParsedSort => QueryEnums.Parse(Sort, WorkoutSort.Recent);

    public PagedRequest Paging => new(Page, PageSize);
}

/// <param name="Date">Date locale du téléphone (AAAA-MM-JJ).</param>
/// <param name="UtcOffsetMinutes">Décalage du téléphone par rapport à UTC (ex. 60 pour Paris en hiver), 0 par défaut.</param>
public sealed record NextWorkoutQuery(DateOnly? Date, int? UtcOffsetMinutes);

public sealed record WorkoutCreator(Guid Id, string Username);

public sealed record WorkoutOrigin(Guid Id, string Name);

public sealed record WorkoutResponse(
    Guid Id,
    string Name,
    DayOfWeek? ScheduledDay,
    IReadOnlyList<TagSummary> Tags,
    int ExercisesCount,
    int EstimatedDurationSeconds,
    string EstimationSource,
    int LikesCount,
    bool LikedByMe,
    bool IsGlobal,
    bool IsPublic,
    bool IsMine,
    WorkoutCreator? CreatedBy,
    WorkoutOrigin? ForkedFrom);

public sealed record WorkoutExerciseSummary(
    Guid Id,
    string Label,
    string? ImageUrl,
    IReadOnlyList<TagSummary> Tags,
    IReadOnlyList<MetricResponse> Metrics,
    bool IsDeleted);

/// <param name="Id">Id de la ligne (WorkoutExercise), à renvoyer dans un PUT pour la conserver.</param>
public sealed record WorkoutLineResponse(
    Guid Id,
    int Order,
    WorkoutExerciseSummary Exercise,
    int? TargetSets,
    int? TargetReps,
    int? RestTimeSeconds);

public sealed record LastSessionResponse(Guid Id, DateTimeOffset StartedAt, long DurationSeconds, decimal VolumeKg);

public sealed record WorkoutDetailResponse(
    Guid Id,
    string Name,
    DayOfWeek? ScheduledDay,
    IReadOnlyList<TagSummary> Tags,
    int ExercisesCount,
    int EstimatedDurationSeconds,
    string EstimationSource,
    int LikesCount,
    bool LikedByMe,
    bool IsGlobal,
    bool IsPublic,
    bool IsMine,
    WorkoutCreator? CreatedBy,
    WorkoutOrigin? ForkedFrom,
    IReadOnlyList<WorkoutLineResponse> Exercises,
    LastSessionResponse? LastSession);

/// <param name="Id">PUT uniquement : Id d'une ligne existante à conserver (ignoré à la création).</param>
public sealed record WorkoutLineRequest(Guid? Id, Guid ExerciseId, int? TargetSets, int? TargetReps, int? RestTimeSeconds);

/// <summary>Corps de POST (création) et de PUT (remplacement complet). L'ordre = la position dans le tableau.</summary>
/// <param name="IsGlobal">Création uniquement (permission workouts.manage_global) ; ignoré par PUT.</param>
public sealed record SaveWorkoutRequest(
    string Name,
    DayOfWeek? ScheduledDay,
    Guid[]? TagIds,
    bool IsPublic,
    WorkoutLineRequest[] Exercises,
    bool IsGlobal = false);

public sealed record BlockingWorkoutExercise(Guid Id, string Label);

public sealed class WorkoutListQueryValidator : AbstractValidator<WorkoutListQuery>
{
    public WorkoutListQueryValidator()
    {
        RuleFor(query => query.Search).MaximumLength(ExerciseRules.MaxSearchLength);
        RuleFor(query => query.TagIds).Must(ids => ids is null || ids.Length <= ExerciseRules.MaxTagFilters)
            .WithMessage($"{ExerciseRules.MaxTagFilters} libellés au maximum.");
        RuleFor(query => query.Scope).Must(QueryEnums.IsValid<WorkoutScope>)
            .WithMessage($"Valeurs possibles : {QueryEnums.Names<WorkoutScope>()}.");
        RuleFor(query => query.Sort).Must(QueryEnums.IsValid<WorkoutSort>)
            .WithMessage($"Valeurs possibles : {QueryEnums.Names<WorkoutSort>()}.");
        RuleFor(query => query.Page).GreaterThanOrEqualTo(1);
        RuleFor(query => query.PageSize).InclusiveBetween(1, PagedRequest.MaxPageSize);
    }
}

public sealed class NextWorkoutQueryValidator : AbstractValidator<NextWorkoutQuery>
{
    public NextWorkoutQueryValidator()
    {
        RuleFor(query => query.Date).NotNull().WithMessage("La date du téléphone (AAAA-MM-JJ) est obligatoire.");
        RuleFor(query => query.UtcOffsetMinutes).InclusiveBetween(-14 * 60, 14 * 60);
    }
}

public sealed class SaveWorkoutRequestValidator : AbstractValidator<SaveWorkoutRequest>
{
    public SaveWorkoutRequestValidator()
    {
        RuleFor(request => request.Name)
            .Must(name => !string.IsNullOrWhiteSpace(name)).WithMessage("Le nom du programme est obligatoire.")
            .Must(name => name is null || name.Trim().Length <= Workout.NameMaxLength)
            .WithMessage($"Le nom ne doit pas dépasser {Workout.NameMaxLength} caractères.");
        RuleFor(request => request.ScheduledDay).IsInEnum().When(request => request.ScheduledDay is not null);
        RuleFor(request => request.TagIds).Must(ids => ids is null || ids.Length <= WorkoutRules.MaxTags)
            .WithMessage($"{WorkoutRules.MaxTags} libellés au maximum.");
        RuleFor(request => request.Exercises)
            .NotNull()
            .Must(lines => lines is { Length: >= WorkoutRules.MinExercises and <= WorkoutRules.MaxExercises })
            .WithMessage($"Un programme contient de {WorkoutRules.MinExercises} à {WorkoutRules.MaxExercises} exercices.")
            .Must(lines => lines is null || lines.Where(line => line.Id is not null).GroupBy(line => line.Id).All(group => group.Count() == 1))
            .WithMessage("Une même ligne ne peut apparaître qu'une fois.");
        RuleForEach(request => request.Exercises).ChildRules(line =>
        {
            line.RuleFor(item => item.ExerciseId).NotEmpty();
            line.RuleFor(item => item.TargetSets).InclusiveBetween(1, 20).When(item => item.TargetSets is not null);
            line.RuleFor(item => item.TargetReps).InclusiveBetween(1, 100).When(item => item.TargetReps is not null);
            line.RuleFor(item => item.RestTimeSeconds).InclusiveBetween(0, 900).When(item => item.RestTimeSeconds is not null);
        });
    }
}
