using Flowlift.Api.Common.Endpoints;
using Flowlift.Api.Common.Validation;
using FluentValidation;

namespace Flowlift.Api.Features.Ping;

/// <summary>
/// Fonctionnalité d'exemple qui démontre les conventions du socle. À supprimer plus tard.
/// </summary>
public sealed class PingEndpoints : IEndpointGroup
{
    public void Map(IEndpointRouteBuilder app)
    {
        var group = app.MapGroup("/ping").WithTags("Ping").AllowAnonymous();

        group.MapGet("/", GetPing)
            .WithName("GetPing")
            .WithSummary("Renvoie l'heure du serveur.");

        group.MapPost("/echo", Echo)
            .WithName("Echo")
            .WithSummary("Renvoie le message reçu (démonstration de la validation).")
            .WithValidation<EchoRequest>();
    }

    private static PingResponse GetPing(TimeProvider time) => new(time.GetUtcNow());

    private static EchoResponse Echo(EchoRequest request, TimeProvider time) =>
        new(request.Message, request.Repeat, time.GetUtcNow());
}

public sealed record PingResponse(DateTimeOffset ServerTime);

public sealed record EchoRequest(string Message, int Repeat);

public sealed record EchoResponse(string Message, int Repeat, DateTimeOffset ReceivedAt);

public sealed class EchoRequestValidator : AbstractValidator<EchoRequest>
{
    public EchoRequestValidator()
    {
        RuleFor(request => request.Message).NotEmpty().MaximumLength(200);
        RuleFor(request => request.Repeat).InclusiveBetween(1, 10);
    }
}
