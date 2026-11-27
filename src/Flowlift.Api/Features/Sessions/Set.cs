using Flowlift.Api.Data;

namespace Flowlift.Api.Features.Sessions;

public sealed class Set : Entity
{
    public Guid SessionExerciseId { get; set; }

    public SessionExercise SessionExercise { get; set; } = null!;

    public int Order { get; set; }

    public SetType Type { get; set; } = SetType.Normal;

    /// <summary>Null pour une série sans répétitions (gainage, cardio…).</summary>
    public int? Reps { get; set; }

    public List<SetValue> Values { get; set; } = [];
}

/// <summary>
/// Normal est volontairement la valeur 0 : c'est aussi la valeur par défaut en base. EF n'envoie pas
/// une valeur égale à la valeur CLR par défaut quand la colonne a un DEFAULT ; si Warmup valait 0,
/// une série d'échauffement serait silencieusement enregistrée en Normal.
/// </summary>
public enum SetType
{
    Normal = 0,
    Warmup,
    Drop,
    Failure,
}
