using FluentValidation;

namespace Flowlift.Api.Common.Pagination;

/// <summary>
/// Paramètres de pagination lus depuis la query string. Utilisation :
/// <code>
/// group.MapGet("/", ([AsParameters] PagedRequest paging, ...) => ...).WithValidation&lt;PagedRequest&gt;();
/// </code>
/// </summary>
/// <param name="Page">Numéro de page, à partir de 1.</param>
/// <param name="PageSize">Taille de page, entre 1 et <see cref="MaxPageSize"/>.</param>
public sealed record PagedRequest(int Page = 1, int PageSize = PagedRequest.DefaultPageSize)
{
    public const int DefaultPageSize = 20;
    public const int MaxPageSize = 100;
}

public sealed class PagedRequestValidator : AbstractValidator<PagedRequest>
{
    public PagedRequestValidator()
    {
        RuleFor(request => request.Page).GreaterThanOrEqualTo(1);
        RuleFor(request => request.PageSize).InclusiveBetween(1, PagedRequest.MaxPageSize);
    }
}
