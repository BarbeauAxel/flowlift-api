using Flowlift.Api.Data;

namespace Flowlift.Api.Features.Users;

public sealed class Measurement : Entity
{
    public Guid UserId { get; set; }

    public User User { get; set; } = null!;

    public MeasurementType Type { get; set; }

    /// <summary>numeric(6,2) : kg pour le poids, cm pour la taille.</summary>
    public decimal Value { get; set; }

    public DateTimeOffset MeasuredAt { get; set; }
}

public enum MeasurementType
{
    Weight,
    Height,
}
