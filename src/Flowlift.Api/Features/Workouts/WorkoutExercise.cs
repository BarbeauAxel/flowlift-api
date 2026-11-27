using Flowlift.Api.Data;
using Flowlift.Api.Features.Exercises;

namespace Flowlift.Api.Features.Workouts;

/// <summary>
/// Ligne d'un programme. A son propre Id : un même exercice peut apparaître plusieurs fois.
/// </summary>
public sealed class WorkoutExercise : Entity
{
    public Guid WorkoutId { get; set; }

    public Workout Workout { get; set; } = null!;

    public Guid ExerciseId { get; set; }

    public Exercise Exercise { get; set; } = null!;

    public int Order { get; set; }

    public int? TargetSets { get; set; }

    public int? TargetReps { get; set; }

    public int? RestTimeSeconds { get; set; }
}
