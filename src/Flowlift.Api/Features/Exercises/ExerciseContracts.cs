using Flowlift.Api.Common.Pagination;
using Flowlift.Api.Features.Metrics;
using FluentValidation;

namespace Flowlift.Api.Features.Exercises;

public enum ExerciseScope
{
    /// <summary>Tout ce que je peux voir.</summary>
    All,

    /// <summary>Ceux que j'ai créés.</summary>
    Mine,

    /// <summary>Le catalogue officiel.</summary>
    Global,

    /// <summary>Les exercices publics de la communauté (hors catalogue officiel).</summary>
    Public,
}

public enum ExerciseSort
{
    /// <summary>Likes décroissants.</summary>
    Popular,

    /// <summary>Ordre alphabétique.</summary>
    Alpha,

    /// <summary>Plus récents d'abord.</summary>
    Recent,
}

/// <param name="TagIds">Exercices qui ont TOUS ces libellés (<c>?tagIds=…&amp;tagIds=…</c>).</param>
/// <param name="Scope">all (défaut), mine, global, public : insensible à la casse.</param>
/// <param name="Sort">popular (défaut), alpha, recent : insensible à la casse.</param>
public sealed record ExerciseListQuery(
    string? Search,
    Guid[]? TagIds,
    string? Scope,
    string? Sort,
    int Page = 1,
    int PageSize = PagedRequest.DefaultPageSize)
{
    // Texte et non énumération : le binding des énumérations est sensible à la casse (« mine » refusé).
    public ExerciseScope ParsedScope => ExerciseRules.Parse(Scope, ExerciseScope.All);

    public ExerciseSort ParsedSort => ExerciseRules.Parse(Sort, ExerciseSort.Popular);

    public PagedRequest Paging => new(Page, PageSize);
}

public sealed record TagSummary(Guid Id, string Label, TagType Type);

public sealed record ExerciseResponse(
    Guid Id,
    string Label,
    short Difficulty,
    IReadOnlyList<TagSummary> Tags,
    IReadOnlyList<MetricResponse> Metrics,
    string? ImageUrl,
    int LikesCount,
    bool LikedByMe,
    bool IsGlobal,
    bool IsPublic,
    bool IsMine);

public sealed record PictureResponse(Guid Id, string Url);

/// <summary>Null pour un exercice global, ou si le créateur a supprimé son compte.</summary>
public sealed record ExerciseCreator(Guid Id, string Username);

public sealed record ExerciseDetailResponse(
    Guid Id,
    string Label,
    short Difficulty,
    IReadOnlyList<TagSummary> Tags,
    IReadOnlyList<MetricResponse> Metrics,
    string? ImageUrl,
    int LikesCount,
    bool LikedByMe,
    bool IsGlobal,
    bool IsPublic,
    bool IsMine,
    IReadOnlyList<PictureResponse> Pictures,
    ExerciseCreator? CreatedBy);

public sealed record ExerciseImageResponse(string ImageUrl);

/// <param name="IsGlobal">Catalogue officiel : permission « exercises.manage_global » exigée (sinon 403).</param>
public sealed record CreateExerciseRequest(
    string Label,
    short Difficulty,
    Guid[] TagIds,
    Guid[]? MetricIds,
    bool IsPublic,
    bool IsGlobal = false);

/// <summary>Champs absents ou null : inchangés.</summary>
public sealed record UpdateExerciseRequest(
    string? Label,
    short? Difficulty,
    Guid[]? TagIds,
    Guid[]? MetricIds,
    bool? IsPublic);

public static class ExerciseRules
{
    public const int MaxTags = 20;
    public const int MaxMetrics = 10;
    public const int MaxSearchLength = 100;
    public const int MaxTagFilters = 10;

    public static TEnum Parse<TEnum>(string? value, TEnum fallback)
        where TEnum : struct, Enum =>
        string.IsNullOrEmpty(value) ? fallback : Enum.Parse<TEnum>(value, ignoreCase: true);

    public static bool IsValid<TEnum>(string? value)
        where TEnum : struct, Enum =>
        string.IsNullOrEmpty(value) || (Enum.TryParse<TEnum>(value, ignoreCase: true, out var parsed)
            && Enum.IsDefined(parsed) && !int.TryParse(value, out _));

    public static IRuleBuilderOptions<T, string?> ValidLabel<T>(this IRuleBuilder<T, string?> rule) =>
        rule
            .Must(label => !string.IsNullOrWhiteSpace(label)).WithMessage("Le nom de l'exercice est obligatoire.")
            .Must(label => label is null || label.Trim().Length <= Exercise.LabelMaxLength)
            .WithMessage($"Le nom de l'exercice ne doit pas dépasser {Exercise.LabelMaxLength} caractères.");
}

public sealed class ExerciseListQueryValidator : AbstractValidator<ExerciseListQuery>
{
    public ExerciseListQueryValidator()
    {
        RuleFor(query => query.Search).MaximumLength(ExerciseRules.MaxSearchLength);
        RuleFor(query => query.TagIds).Must(ids => ids is null || ids.Length <= ExerciseRules.MaxTagFilters)
            .WithMessage($"{ExerciseRules.MaxTagFilters} libellés au maximum.");
        RuleFor(query => query.Scope).Must(ExerciseRules.IsValid<ExerciseScope>)
            .WithMessage("Valeurs possibles : all, mine, global, public.");
        RuleFor(query => query.Sort).Must(ExerciseRules.IsValid<ExerciseSort>)
            .WithMessage("Valeurs possibles : popular, alpha, recent.");
        RuleFor(query => query.Page).GreaterThanOrEqualTo(1);
        RuleFor(query => query.PageSize).InclusiveBetween(1, PagedRequest.MaxPageSize);
    }
}

public sealed class CreateExerciseRequestValidator : AbstractValidator<CreateExerciseRequest>
{
    public CreateExerciseRequestValidator()
    {
        RuleFor(request => request.Label).ValidLabel();
        RuleFor(request => request.Difficulty).InclusiveBetween((short)1, (short)5);
        RuleFor(request => request.TagIds)
            .NotEmpty().WithMessage("Au moins un libellé est obligatoire.")
            .Must(ids => ids.Length <= ExerciseRules.MaxTags).WithMessage($"{ExerciseRules.MaxTags} libellés au maximum.");
        RuleFor(request => request.MetricIds)
            .Must(ids => ids is null || ids.Length <= ExerciseRules.MaxMetrics)
            .WithMessage($"{ExerciseRules.MaxMetrics} métriques au maximum.");
    }
}

public sealed class UpdateExerciseRequestValidator : AbstractValidator<UpdateExerciseRequest>
{
    public UpdateExerciseRequestValidator()
    {
        RuleFor(request => request.Label).ValidLabel().When(request => request.Label is not null);
        RuleFor(request => request.Difficulty).InclusiveBetween((short)1, (short)5).When(request => request.Difficulty is not null);
        RuleFor(request => request.TagIds)
            .Must(ids => ids!.Length is > 0 and <= ExerciseRules.MaxTags)
            .WithMessage($"Entre 1 et {ExerciseRules.MaxTags} libellés.")
            .When(request => request.TagIds is not null);
        RuleFor(request => request.MetricIds)
            .Must(ids => ids!.Length <= ExerciseRules.MaxMetrics)
            .WithMessage($"{ExerciseRules.MaxMetrics} métriques au maximum.")
            .When(request => request.MetricIds is not null);
    }
}
