using Flowlift.Api.Data;

namespace Flowlift.Api.Features.Exercises;

/// <summary>Grandeur mesurée sur une série (poids, durée, distance). Le nombre de répétitions est porté par Set.Reps.</summary>
public sealed class Metric : Entity
{
    public const int KeyMaxLength = 32;
    public const int LabelMaxLength = 64;
    public const int UnitMaxLength = 16;

    /// <summary>Identifiant stable : "weight", "duration", "distance".</summary>
    public string Key { get; set; } = string.Empty;

    public string Label { get; set; } = string.Empty;

    public string Unit { get; set; } = string.Empty;
}
