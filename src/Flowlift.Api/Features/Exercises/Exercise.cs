using Flowlift.Api.Data;
using Flowlift.Api.Features.Users;

namespace Flowlift.Api.Features.Exercises;

/// <summary>
/// Exercice du catalogue. Suppression LOGIQUE uniquement (<see cref="DeletedAt"/>) : un exercice utilisé
/// dans des séances ne doit jamais disparaître (FK Restrict depuis les séances et les programmes).
/// Filtré par <see cref="QueryFilters.SoftDelete"/> : voir le piège décrit sur ce filtre.
/// </summary>
public sealed class Exercise : Entity
{
    public const int LabelMaxLength = 128;

    public string Label { get; set; } = string.Empty;

    /// <summary>1 (débutant) à 5 (expert).</summary>
    public short Difficulty { get; set; } = 1;

    public bool IsPublic { get; set; }

    /// <summary>Exercice du catalogue officiel (implique <see cref="IsPublic"/>).</summary>
    public bool IsGlobal { get; set; }

    public int LikesCount { get; set; }

    /// <summary>Null pour un exercice global, ou si le créateur a supprimé son compte.</summary>
    public Guid? CreatedByUserId { get; set; }

    public DateTimeOffset? DeletedAt { get; set; }

    /// <summary>Image principale (une Picture rattachée à cet exercice), ou null.</summary>
    public Guid? ImagePictureId { get; set; }

    public Picture? ImagePicture { get; set; }

    public List<Metric> Metrics { get; set; } = [];

    public List<Tag> Tags { get; set; } = [];
}
