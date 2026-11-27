using Flowlift.Api.Data;
using Flowlift.Api.Features.Exercises;
using Flowlift.Api.Features.Workouts;

namespace Flowlift.Api.Features.Sessions;

/// <summary>
/// Séance réalisée (ou en cours si <see cref="EndedAt"/> est null). Créée hors ligne par l'appli,
/// qui fournit son Id.
/// <para>
/// Historique : le programme et les exercices d'une séance passée peuvent avoir été supprimés
/// logiquement depuis. Pour charger une séance complète, TOUJOURS utiliser
/// <c>IgnoreQueryFilters([QueryFilters.SoftDelete])</c>, sinon ses exercices supprimés disparaissent
/// et <see cref="Workout"/> vaut null.
/// </para>
/// </summary>
public sealed class WorkoutSession : Entity
{
    public const int NameMaxLength = 128;
    public const int FeedbackMaxLength = 1000;

    public Guid UserId { get; set; }

    /// <summary>Null pour une séance libre.</summary>
    public Guid? WorkoutId { get; set; }

    public Workout? Workout { get; set; }

    /// <summary>Copie du nom du programme au lancement (le programme peut être renommé ensuite).</summary>
    public string Name { get; set; } = string.Empty;

    public DateTimeOffset StartedAt { get; set; }

    public DateTimeOffset? EndedAt { get; set; }

    public string? Feedback { get; set; }

    /// <summary>Formule pas encore définie.</summary>
    public decimal? Score { get; set; }

    public List<SessionExercise> Exercises { get; set; } = [];

    public List<Tag> Tags { get; set; } = [];
}
