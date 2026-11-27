namespace Flowlift.Api.Common.Logging;

/// <summary>
/// Renvoie l'identifiant de requête (<see cref="HttpContext.TraceIdentifier"/>) dans l'en-tête
/// <see cref="HeaderName"/>. C'est le même identifiant que le <c>RequestId</c> présent dans le scope
/// de chaque ligne de log de la requête et que l'extension <c>requestId</c> des ProblemDetails :
/// le front peut le remonter pour retrouver les logs correspondants.
/// </summary>
public sealed class RequestIdMiddleware(RequestDelegate next)
{
    public const string HeaderName = "X-Request-Id";

    public Task InvokeAsync(HttpContext context)
    {
        // OnStarting : l'en-tête survit au nettoyage de la réponse fait par le gestionnaire d'exceptions.
        context.Response.OnStarting(() =>
        {
            context.Response.Headers[HeaderName] = context.TraceIdentifier;
            return Task.CompletedTask;
        });

        return next(context);
    }
}
