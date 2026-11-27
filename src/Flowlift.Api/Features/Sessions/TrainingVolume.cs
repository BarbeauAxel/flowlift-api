using System.Linq.Expressions;

namespace Flowlift.Api.Features.Sessions;

/// <summary>
/// LE calcul du volume soulevé : Σ reps × poids des séries qui ont une valeur pour la métrique « weight »,
/// échauffements et séries sans répétitions exclus. Utilisé par /me/stats et par les séances des programmes.
/// <para>
/// Dans une requête : <c>db.SetValues.Where(TrainingVolume.Counted).Where(…).Sum(TrainingVolume.Kilograms)</c>.
/// Les deux expressions sont des champs statiques : EF les intègre à la requête SQL (rien en mémoire).
/// </para>
/// </summary>
public static class TrainingVolume
{
    /// <summary>Clé de la métrique de poids (seed), en kg.</summary>
    public const string WeightMetricKey = "weight";

    /// <summary>Valeurs de série qui comptent dans le volume.</summary>
    public static readonly Expression<Func<SetValue, bool>> Counted = value =>
        value.Metric.Key == WeightMetricKey
        && value.Set.Type != SetType.Warmup
        && value.Set.Reps != null;

    /// <summary>Contribution d'une valeur comptée (nullable pour que Sum renvoie null sur un ensemble vide).</summary>
    public static readonly Expression<Func<SetValue, decimal?>> Kilograms = value =>
        (decimal?)(value.Set.Reps!.Value * value.Value);
}
