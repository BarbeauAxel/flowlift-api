using Flowlift.Api.Data;
using Flowlift.Api.Features.Exercises;

namespace Flowlift.Api.Features.Workouts;

/// <summary>
/// Programme d'entraînement. Suppression LOGIQUE uniquement (<see cref="DeletedAt"/>), filtré par
/// <see cref="QueryFilters.SoftDelete"/> : voir le piège décrit sur ce filtre.
/// </summary>
public sealed class Workout : Entity
{
    public const int NameMaxLength = 128;

    public string Name { get; set; } = string.Empty;

    public DayOfWeek? ScheduledDay { get; set; }

    public bool IsPublic { get; set; }

    /// <summary>Programme officiel (implique <see cref="IsPublic"/>).</summary>
    public bool IsGlobal { get; set; }

    public int LikesCount { get; set; }

    public Guid? CreatedByUserId { get; set; }

    /// <summary>Programme d'origine en cas de copie ; mis à null si l'original est supprimé physiquement.</summary>
    public Guid? ForkedFromWorkoutId { get; set; }

    public DateTimeOffset? DeletedAt { get; set; }

    public List<WorkoutExercise> Exercises { get; set; } = [];

    public List<Tag> Tags { get; set; } = [];
}
