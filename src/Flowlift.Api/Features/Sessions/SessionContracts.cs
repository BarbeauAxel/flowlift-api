using Flowlift.Api.Common.Pagination;
using Flowlift.Api.Common.Validation;
using Flowlift.Api.Features.Exercises;
using Flowlift.Api.Features.Metrics;
using FluentValidation;

namespace Flowlift.Api.Features.Sessions;

// ----- Synchronisation (PUT /sessions/{id}) -----

/// <summary>
/// Séance complète saisie hors ligne : l'appli génère tous les Id. L'ordre des exercices et des séries est leur
/// position dans les tableaux. Un champ « score » éventuel est ignoré (formule à venir).
/// </summary>
public sealed record SyncSessionRequest(
    Guid? WorkoutId,
    string? Name,
    DateTimeOffset? StartedAt,
    DateTimeOffset? EndedAt,
    string? Feedback,
    Guid[]? TagIds,
    SyncSessionExercise[]? Exercises);

public sealed record SyncSessionExercise(Guid Id, Guid ExerciseId, string? Feedback, Guid[]? TagIds, SyncSet[]? Sets);

/// <param name="Type">Normal par défaut.</param>
public sealed record SyncSet(Guid Id, SetType? Type, int? Reps, SyncSetValue[]? Values);

public sealed record SyncSetValue(Guid MetricId, decimal Value);

// ----- Lecture -----

public enum SessionStatus
{
    /// <summary>Terminées (défaut).</summary>
    Ended,

    /// <summary>En cours (endedAt null).</summary>
    InProgress,

    All,
}

/// <param name="Status">ended (défaut), inProgress, all : insensible à la casse.</param>
/// <param name="From">Début (inclus) sur startedAt.</param>
/// <param name="To">Fin (incluse) sur startedAt.</param>
public sealed record SessionListQuery(
    string? Status,
    DateTimeOffset? From,
    DateTimeOffset? To,
    Guid? WorkoutId,
    int Page = 1,
    int PageSize = PagedRequest.DefaultPageSize)
{
    public SessionStatus ParsedStatus => QueryEnums.Parse(Status, SessionStatus.Ended);

    public PagedRequest Paging => new(Page, PageSize);
}

/// <param name="Month">AAAA-MM.</param>
public sealed record CalendarQuery(string? Month);

public sealed record SessionListItem(
    Guid Id,
    string Name,
    Guid? WorkoutId,
    DateTimeOffset StartedAt,
    DateTimeOffset? EndedAt,
    long? DurationSeconds,
    int ExercisesCount,
    int SetsCount,
    decimal VolumeKg,
    IReadOnlyList<TagSummary> Tags,
    string? PhotoUrl);

public sealed record SessionExerciseInfo(Guid Id, string Label, string? ImageUrl, IReadOnlyList<MetricResponse> Metrics, bool IsDeleted);

public sealed record SetValueResponse(Guid MetricId, decimal Value);

public sealed record SetResponse(Guid Id, int Order, SetType Type, int? Reps, IReadOnlyList<SetValueResponse> Values);

public sealed record SessionExerciseResponse(
    Guid Id,
    int Order,
    SessionExerciseInfo Exercise,
    string? Feedback,
    IReadOnlyList<TagSummary> Tags,
    decimal VolumeKg,
    IReadOnlyList<SetResponse> Sets);

public sealed record SessionDetailResponse(
    Guid Id,
    string Name,
    Guid? WorkoutId,
    DateTimeOffset StartedAt,
    DateTimeOffset? EndedAt,
    long? DurationSeconds,
    string? Feedback,
    decimal? Score,
    IReadOnlyList<TagSummary> Tags,
    string? PhotoUrl,
    decimal VolumeKg,
    IReadOnlyList<SessionExerciseResponse> Exercises);

public sealed record SessionPhotoResponse(string PhotoUrl);

public sealed record CalendarSession(Guid Id, string Name);

public sealed record CalendarDay(DateOnly Date, IReadOnlyList<CalendarSession> Sessions);

public sealed record WeekTotals(int SessionsCount, decimal VolumeKg, long DurationSeconds);

public sealed record WeekSummaryResponse(
    DateOnly WeekStart,
    int SessionsCount,
    int WeeklyGoal,
    decimal VolumeKg,
    long DurationSeconds,
    WeekTotals PreviousWeek);

public sealed record LastPerformanceSet(int Order, SetType Type, int? Reps, IReadOnlyList<SetValueResponse> Values);

public sealed record LastPerformanceResponse(Guid SessionId, DateTimeOffset StartedAt, IReadOnlyList<LastPerformanceSet> Sets);

// ----- Règles -----

public static class SessionRules
{
    public const int MaxExercises = 50;
    public const int MaxSetsPerExercise = 50;
    public const int MaxValuesPerSet = 10;
    public const int MaxTags = 20;
    public const int MaxReps = 1000;
    public const string FreeSessionName = "Séance libre";

    public static readonly TimeSpan MaxDuration = TimeSpan.FromHours(24);

    /// <summary>Tolérance pour l'horloge du téléphone, un peu en avance sur celle du serveur.</summary>
    public static readonly TimeSpan FutureTolerance = TimeSpan.FromMinutes(5);

    /// <summary>Bornes par clé de métrique (unités du seed : kg, s, m). Autres métriques : 0 à 1 000 000.</summary>
    public static (decimal Min, decimal Max) Bounds(string metricKey) => metricKey switch
    {
        "weight" => (0m, 1000m),
        "duration" => (0m, 86_400m),
        _ => (0m, 1_000_000m),
    };
}

public sealed class SyncSessionRequestValidator : AbstractValidator<SyncSessionRequest>
{
    public SyncSessionRequestValidator(TimeProvider time)
    {
        RuleFor(request => request.StartedAt)
            .NotNull()
            .Must(startedAt => startedAt <= time.GetUtcNow() + SessionRules.FutureTolerance)
            .WithMessage("Le début de la séance ne peut pas être dans le futur.");
        RuleFor(request => request.EndedAt)
            .Must(endedAt => endedAt <= time.GetUtcNow() + SessionRules.FutureTolerance)
            .WithMessage("La fin de la séance ne peut pas être dans le futur.")
            .Must((request, endedAt) => endedAt >= request.StartedAt)
            .WithMessage("La fin de la séance doit être postérieure à son début.")
            .Must((request, endedAt) => endedAt - request.StartedAt <= SessionRules.MaxDuration)
            .WithMessage("Une séance dure au plus 24 heures.")
            .When(request => request.EndedAt is not null && request.StartedAt is not null);
        RuleFor(request => request.Name).MaximumLength(WorkoutSession.NameMaxLength);
        RuleFor(request => request.Feedback).MaximumLength(WorkoutSession.FeedbackMaxLength);
        RuleFor(request => request.TagIds).Must(ids => ids is null || ids.Length <= SessionRules.MaxTags)
            .WithMessage($"{SessionRules.MaxTags} libellés au maximum.");
        RuleFor(request => request.Exercises)
            .Must(lines => lines is null || lines.Length <= SessionRules.MaxExercises)
            .WithMessage($"{SessionRules.MaxExercises} exercices au maximum.")
            .Must(HaveDistinctIds)
            .WithMessage("Chaque exercice de séance et chaque série doit avoir un id distinct.");

        RuleForEach(request => request.Exercises).ChildRules(line =>
        {
            line.RuleFor(item => item.Id).NotEmpty();
            line.RuleFor(item => item.ExerciseId).NotEmpty();
            line.RuleFor(item => item.Feedback).MaximumLength(SessionExercise.FeedbackMaxLength);
            line.RuleFor(item => item.TagIds).Must(ids => ids is null || ids.Length <= SessionRules.MaxTags)
                .WithMessage($"{SessionRules.MaxTags} libellés au maximum.");
            line.RuleFor(item => item.Sets).Must(sets => sets is null || sets.Length <= SessionRules.MaxSetsPerExercise)
                .WithMessage($"{SessionRules.MaxSetsPerExercise} séries au maximum par exercice.");
            line.RuleForEach(item => item.Sets).ChildRules(set =>
            {
                set.RuleFor(item => item.Id).NotEmpty();
                set.RuleFor(item => item.Type).IsInEnum().When(item => item.Type is not null);
                set.RuleFor(item => item.Reps).InclusiveBetween(0, SessionRules.MaxReps).When(item => item.Reps is not null);
                set.RuleFor(item => item.Values)
                    .Must(values => values is null || values.Length <= SessionRules.MaxValuesPerSet)
                    .WithMessage($"{SessionRules.MaxValuesPerSet} valeurs au maximum par série.")
                    .Must(values => values is null || values.Select(value => value.MetricId).Distinct().Count() == values.Length)
                    .WithMessage("Une seule valeur par métrique et par série.");
                set.RuleForEach(item => item.Values).ChildRules(value =>
                {
                    value.RuleFor(item => item.MetricId).NotEmpty();
                    value.RuleFor(item => item.Value).PrecisionScale(10, 3, ignoreTrailingZeros: true);
                });
            });
        });
    }

    private static bool HaveDistinctIds(SyncSessionExercise[]? lines)
    {
        if (lines is null)
        {
            return true;
        }

        var ids = lines.Select(line => line.Id)
            .Concat(lines.SelectMany(line => line.Sets ?? []).Select(set => set.Id))
            .ToList();
        return ids.Distinct().Count() == ids.Count;
    }
}

public sealed class SessionListQueryValidator : AbstractValidator<SessionListQuery>
{
    public SessionListQueryValidator()
    {
        RuleFor(query => query.Status).Must(QueryEnums.IsValid<SessionStatus>)
            .WithMessage("Valeurs possibles : ended, inProgress, all.");
        RuleFor(query => query.To).GreaterThanOrEqualTo(query => query.From).When(query => query.From is not null && query.To is not null);
        RuleFor(query => query.Page).GreaterThanOrEqualTo(1);
        RuleFor(query => query.PageSize).InclusiveBetween(1, PagedRequest.MaxPageSize);
    }
}

public sealed class CalendarQueryValidator : AbstractValidator<CalendarQuery>
{
    public CalendarQueryValidator() =>
        RuleFor(query => query.Month)
            .NotEmpty()
            .Must(month => TryParseMonth(month, out _))
            .WithMessage("Mois attendu au format AAAA-MM.");

    public static bool TryParseMonth(string? month, out DateOnly firstDay) =>
        DateOnly.TryParseExact($"{month}-01", "yyyy-MM-dd", System.Globalization.CultureInfo.InvariantCulture,
            System.Globalization.DateTimeStyles.None, out firstDay);
}
