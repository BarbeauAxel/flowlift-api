using System.Linq.Expressions;
using Flowlift.Api.Common.Errors;
using Flowlift.Api.Data;
using Flowlift.Api.Features.Exercises;
using Microsoft.EntityFrameworkCore;

namespace Flowlift.Api.Features.Tags;

/// <summary>
/// LA règle de visibilité des libellés : globaux + les miens. S'applique partout où un contenu (exercice,
/// programme) expose ses libellés : mes libellés privés posés sur mon exercice public restent invisibles
/// pour les autres.
/// </summary>
public static class TagVisibility
{
    /// <summary>
    /// À utiliser dans une projection : calculer l'expression hors de la requête puis
    /// <c>content.Tags.AsQueryable().Where(visible)</c> (EF ne traduit pas un appel de méthode dans l'arbre).
    /// </summary>
    public static Expression<Func<Tag, bool>> IsVisibleTo(Guid userId) =>
        tag => tag.CreatedByUserId == null || tag.CreatedByUserId == userId;

    public static IQueryable<Tag> VisibleTo(this IQueryable<Tag> tags, Guid userId) => tags.Where(IsVisibleTo(userId));

    /// <summary>
    /// Libellés à poser sur un contenu : visibles par moi (globaux seulement pour un contenu global).
    /// Inconnu ou inaccessible → 400 invalid_tags.
    /// </summary>
    public static async Task<List<Tag>> ResolveAsync(
        FlowliftDbContext db, Guid userId, IEnumerable<Guid> ids, bool globalOnly, CancellationToken cancellationToken)
    {
        var distinct = ids.Distinct().ToList();
        if (distinct.Count == 0)
        {
            return [];
        }

        var tags = await db.Tags
            .VisibleTo(userId)
            .Where(tag => distinct.Contains(tag.Id) && (!globalOnly || tag.CreatedByUserId == null))
            .ToListAsync(cancellationToken);
        if (tags.Count != distinct.Count)
        {
            throw new BadRequestException(
                globalOnly ? "Un contenu global n'utilise que des libellés globaux." : "Libellé inconnu ou inaccessible.",
                "invalid_tags");
        }

        return tags;
    }
}
