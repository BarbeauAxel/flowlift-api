namespace Flowlift.Api.Features.Workouts;

/// <summary>Clé composite (UserId, WorkoutId) : un like par utilisateur et par programme.</summary>
public sealed class WorkoutLike
{
    public Guid UserId { get; set; }

    public Guid WorkoutId { get; set; }

    public Workout Workout { get; set; } = null!;

    public DateTimeOffset LikedAt { get; set; }
}
