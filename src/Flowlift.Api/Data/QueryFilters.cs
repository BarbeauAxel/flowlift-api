namespace Flowlift.Api.Data;

/// <summary>
/// Noms des filtres globaux EF Core (filtres nommés, EF Core 10).
/// </summary>
public static class QueryFilters
{
    /// <summary>
    /// <c>DeletedAt == null</c> sur <c>Exercise</c> et <c>Workout</c>.
    /// <para>
    /// PIÈGE : les navigations obligatoires vers un exercice ou un programme (SessionExercise.Exercise,
    /// WorkoutExercise.Exercise…) sont jointes en INNER JOIN filtré. Sans précaution, une séance passée
    /// « perd » les exercices supprimés depuis, et <c>WorkoutSession.Workout</c> devient null.
    /// Pour l'historique (séances, programmes déjà enregistrés), désactiver ce filtre :
    /// <code>db.WorkoutSessions.IgnoreQueryFilters([QueryFilters.SoftDelete]).Include(s => s.Exercises).ThenInclude(e => e.Exercise)</code>
    /// </para>
    /// </summary>
    public const string SoftDelete = "SoftDelete";
}
