using Flowlift.Api.Data;

namespace Flowlift.Api.Features.Exercises;

/// <summary>
/// Libellé appliqué aux exercices, programmes et séances. <see cref="CreatedByUserId"/> null = libellé global.
/// Unicité : (created_by_user_id, lower(label)) avec NULLS NOT DISTINCT (index ajouté à la main dans la migration).
/// </summary>
public sealed class Tag : Entity
{
    public const int LabelMaxLength = 64;

    public string Label { get; set; } = string.Empty;

    public TagType Type { get; set; }

    public Guid? CreatedByUserId { get; set; }
}

public enum TagType
{
    Muscle,
    Equipment,
    Other,
}
