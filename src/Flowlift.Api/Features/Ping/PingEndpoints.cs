using Flowlift.Api.Common.Endpoints;

namespace Flowlift.Api.Features.Ping;

/// <summary>
/// Fonctionnalité d'exemple qui démontre les conventions du socle. À supprimer plus tard.
/// </summary>
public sealed class PingEndpoints : IEndpointGroup
{
    public void Map(IEndpointRouteBuilder app)
    {
        var group = app.MapGroup("/ping").WithTags("Ping");

        group.MapGet("/", GetPing)
            .WithName("GetPing")
            .WithSummary("Renvoie l'heure du serveur.");
    }

    private static PingResponse GetPing(TimeProvider time) => new(time.GetUtcNow());
}

public sealed record PingResponse(DateTimeOffset ServerTime);
