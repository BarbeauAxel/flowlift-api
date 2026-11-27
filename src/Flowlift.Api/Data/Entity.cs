namespace Flowlift.Api.Data;

/// <summary>
/// Base des entités principales : identifiant Guid v7 et horodatage d'audit.
/// </summary>
public abstract class Entity
{
    /// <summary>
    /// Généré côté C# (jamais par la base). Peut être fourni par le client :
    /// les séances sont créées hors ligne par l'appli, qui choisit leurs identifiants.
    /// </summary>
    public Guid Id { get; set; } = Guid.CreateVersion7();

    /// <summary>Renseigné par <see cref="AuditInterceptor"/> à l'insertion.</summary>
    public DateTimeOffset CreatedAt { get; set; }

    /// <summary>Renseigné par <see cref="AuditInterceptor"/> à l'insertion et à chaque modification.</summary>
    public DateTimeOffset UpdatedAt { get; set; }
}
