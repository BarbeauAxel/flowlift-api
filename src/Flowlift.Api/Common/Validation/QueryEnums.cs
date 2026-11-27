namespace Flowlift.Api.Common.Validation;

/// <summary>
/// Énumérations passées en query string sous forme de texte, insensible à la casse (« scope=mine »).
/// Le binding natif des énumérations est sensible à la casse : les paramètres sont donc déclarés en string.
/// </summary>
public static class QueryEnums
{
    public static TEnum Parse<TEnum>(string? value, TEnum fallback)
        where TEnum : struct, Enum =>
        string.IsNullOrEmpty(value) ? fallback : Enum.Parse<TEnum>(value, ignoreCase: true);

    /// <summary>Vide (valeur par défaut) ou nom d'une valeur de l'énumération ; les nombres sont refusés.</summary>
    public static bool IsValid<TEnum>(string? value)
        where TEnum : struct, Enum =>
        string.IsNullOrEmpty(value) || (!int.TryParse(value, out _)
            && Enum.TryParse<TEnum>(value, ignoreCase: true, out var parsed)
            && Enum.IsDefined(parsed));

    /// <summary>Liste des valeurs en minuscules, pour les messages d'erreur.</summary>
    public static string Names<TEnum>()
        where TEnum : struct, Enum =>
        string.Join(", ", Enum.GetNames<TEnum>().Select(name => name.ToLowerInvariant()));
}
