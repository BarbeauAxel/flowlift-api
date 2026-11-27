using Microsoft.EntityFrameworkCore;

namespace Flowlift.Api.Common.Pagination;

public static class PaginationExtensions
{
    /// <summary>
    /// Compte le total puis charge la page demandée (deux requêtes SQL).
    /// La requête doit être triée (OrderBy) pour que les pages soient stables.
    /// </summary>
    /// <exception cref="ArgumentOutOfRangeException">
    /// Page ou taille hors bornes : la requête n'a pas été validée (oubli de <c>WithValidation&lt;PagedRequest&gt;()</c>).
    /// </exception>
    public static async Task<PagedResponse<T>> ToPagedResponseAsync<T>(
        this IQueryable<T> query,
        PagedRequest request,
        CancellationToken cancellationToken = default)
    {
        ArgumentOutOfRangeException.ThrowIfLessThan(request.Page, 1);
        ArgumentOutOfRangeException.ThrowIfLessThan(request.PageSize, 1);
        ArgumentOutOfRangeException.ThrowIfGreaterThan(request.PageSize, PagedRequest.MaxPageSize);

        var totalCount = await query.CountAsync(cancellationToken);
        var items = await query
            .Skip((request.Page - 1) * request.PageSize)
            .Take(request.PageSize)
            .ToListAsync(cancellationToken);

        return new PagedResponse<T>(items, request.Page, request.PageSize, totalCount);
    }
}
