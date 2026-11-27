namespace Flowlift.Api.Features.Exercises;

/// <summary>
/// LA règle de visibilité et de modification des exercices. Toute route qui lit, modifie ou like un exercice
/// passe par ici : un exercice invisible répond 404 (jamais 403, pour ne pas révéler son existence).
/// </summary>
public static class ExerciseVisibility
{
    /// <summary>Non supprimé ET (global OU public OU créé par <paramref name="userId"/>).</summary>
    public static IQueryable<Exercise> VisibleTo(this IQueryable<Exercise> exercises, Guid userId) =>
        exercises.Where(exercise => exercise.DeletedAt == null
            && (exercise.IsGlobal || exercise.IsPublic || exercise.CreatedByUserId == userId));

    /// <summary>
    /// Modifiable si je l'ai créé, ou s'il est global et que j'ai « exercises.manage_global ».
    /// À n'appeler que sur un exercice visible (sinon 404 d'abord).
    /// </summary>
    public static bool CanEdit(Exercise exercise, Guid userId, bool canManageGlobal) =>
        exercise.CreatedByUserId == userId || (exercise.IsGlobal && canManageGlobal);
}
