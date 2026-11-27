using Flowlift.Api.Data;
using Flowlift.Api.Features.Exercises;

namespace Flowlift.Api.Features.Sessions;

/// <summary>
/// Exercice réalisé pendant une séance. <see cref="Exercise"/> peut être supprimé logiquement :
/// voir <see cref="QueryFilters.SoftDelete"/>.
/// </summary>
public sealed class SessionExercise : Entity
{
    public const int FeedbackMaxLength = 1000;

    public Guid WorkoutSessionId { get; set; }

    public WorkoutSession WorkoutSession { get; set; } = null!;

    public Guid ExerciseId { get; set; }

    public Exercise Exercise { get; set; } = null!;

    public int Order { get; set; }

    public decimal? Score { get; set; }

    public string? Feedback { get; set; }

    public List<Set> Sets { get; set; } = [];

    public List<Tag> Tags { get; set; } = [];
}
