namespace Flowlift.Api.Features.Exercises;

/// <summary>Clé composite (UserId, ExerciseId) : un like par utilisateur et par exercice.</summary>
public sealed class ExerciseLike
{
    public Guid UserId { get; set; }

    public Guid ExerciseId { get; set; }

    public Exercise Exercise { get; set; } = null!;

    public DateTimeOffset LikedAt { get; set; }
}
