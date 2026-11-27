using Flowlift.Api.Features.Exercises;

namespace Flowlift.Api.Features.Sessions;

/// <summary>Valeur d'une métrique pour une série. Clé composite (SetId, MetricId).</summary>
public sealed class SetValue
{
    public Guid SetId { get; set; }

    public Set Set { get; set; } = null!;

    public Guid MetricId { get; set; }

    public Metric Metric { get; set; } = null!;

    /// <summary>numeric(10,3), dans l'unité de la métrique.</summary>
    public decimal Value { get; set; }
}
