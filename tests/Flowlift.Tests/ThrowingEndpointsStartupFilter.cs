using Flowlift.Api.Common.Errors;
using Microsoft.AspNetCore.Builder;
using Microsoft.AspNetCore.Hosting;
using Microsoft.AspNetCore.Http;

namespace Flowlift.Tests;

/// <summary>
/// Ajoute, en fin de pipeline et uniquement dans les tests, des routes qui lèvent des exceptions,
/// pour vérifier leur conversion en ProblemDetails sans polluer l'API.
/// </summary>
internal sealed class ThrowingEndpointsStartupFilter : IStartupFilter
{
    public const string Prefix = "/_test/throw/";

    public Action<IApplicationBuilder> Configure(Action<IApplicationBuilder> next) => app =>
    {
        next(app);
        app.Use((HttpContext context, RequestDelegate nextMiddleware) =>
        {
            if (!context.Request.Path.StartsWithSegments("/_test/throw", out var rest))
            {
                return nextMiddleware(context);
            }

            throw rest.Value?.Trim('/') switch
            {
                "not-found" => new NotFoundException("Séance introuvable.", "workout_not_found"),
                "conflict" => new ConflictException("Ce pseudo est déjà pris."),
                "forbidden" => new ForbiddenException("Accès refusé à cette séance."),
                _ => new InvalidOperationException("Boom: secret interne"),
            };
        });
    };
}
