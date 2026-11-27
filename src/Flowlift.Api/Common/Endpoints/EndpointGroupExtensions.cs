using System.Reflection;

namespace Flowlift.Api.Common.Endpoints;

public static class EndpointGroupExtensions
{
    /// <summary>
    /// Mappe toutes les implémentations concrètes de <see cref="IEndpointGroup"/> de l'assembly de l'API.
    /// </summary>
    public static IEndpointRouteBuilder MapEndpointGroups(this IEndpointRouteBuilder app)
    {
        var groups = typeof(IEndpointGroup).Assembly
            .GetTypes()
            .Where(type => type is { IsClass: true, IsAbstract: false } && type.IsAssignableTo(typeof(IEndpointGroup)))
            .OrderBy(type => type.FullName, StringComparer.Ordinal)
            .Select(type => (IEndpointGroup)Activator.CreateInstance(type)!);

        foreach (var group in groups)
        {
            group.Map(app);
        }

        return app;
    }
}
