using Microsoft.EntityFrameworkCore;
using Microsoft.EntityFrameworkCore.ChangeTracking;
using Microsoft.EntityFrameworkCore.Diagnostics;

namespace Flowlift.Api.Data;

/// <summary>
/// Avant chaque SaveChanges :
/// <list type="bullet">
/// <item>renseigne <see cref="Entity.CreatedAt"/> et <see cref="Entity.UpdatedAt"/> à partir de <see cref="TimeProvider"/> ;</item>
/// <item>
/// ramène en UTC toutes les <see cref="DateTimeOffset"/> ajoutées ou modifiées : Npgsql refuse d'écrire un
/// décalage non nul dans un timestamptz, et l'appli envoie l'heure locale (ex. « 2026-11-27T18:00:00+01:00 »).
/// </item>
/// </list>
/// <para>
/// Limites : ne s'applique qu'à SaveChanges (pas à ExecuteUpdate/ExecuteDelete, ni aux paramètres d'une requête
/// LINQ, ni au SQL brut : y passer des valeurs déjà en UTC), et une entité dont seule une collection N-N change
/// (ex. ses libellés) reste « Unchanged » : UpdatedAt n'est pas modifié.
/// </para>
/// </summary>
public sealed class AuditInterceptor(TimeProvider time) : SaveChangesInterceptor
{
    public override InterceptionResult<int> SavingChanges(DbContextEventData eventData, InterceptionResult<int> result)
    {
        Stamp(eventData.Context);
        return result;
    }

    public override ValueTask<InterceptionResult<int>> SavingChangesAsync(
        DbContextEventData eventData,
        InterceptionResult<int> result,
        CancellationToken cancellationToken = default)
    {
        Stamp(eventData.Context);
        return ValueTask.FromResult(result);
    }

    private void Stamp(DbContext? context)
    {
        if (context is null)
        {
            return;
        }

        var now = time.GetUtcNow();
        foreach (var entry in context.ChangeTracker.Entries())
        {
            if (entry.State is not (EntityState.Added or EntityState.Modified))
            {
                continue;
            }

            NormalizeToUtc(entry);

            if (entry.Entity is not Entity entity)
            {
                continue;
            }

            if (entry.State == EntityState.Added)
            {
                entity.CreatedAt = now;
                entity.UpdatedAt = now;
            }
            else
            {
                entity.UpdatedAt = now;
                entry.Property(nameof(Entity.CreatedAt)).IsModified = false;
            }
        }
    }

    /// <summary>Même instant, décalage ramené à zéro (ne marque pas la propriété modifiée si elle l'était déjà en UTC).</summary>
    private static void NormalizeToUtc(EntityEntry entry)
    {
        foreach (var property in entry.Properties)
        {
            if (property.CurrentValue is DateTimeOffset { Offset.Ticks: not 0 } value)
            {
                property.CurrentValue = value.ToUniversalTime();
            }
        }
    }
}
