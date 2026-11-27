using Google.Apis.Auth;
using Google.Apis.Util;
using Microsoft.Extensions.Options;

namespace Flowlift.Api.Features.Auth.Google;

/// <summary>Section « Google » : identifiants client OAuth autorisés comme audience (Android, iOS, web).</summary>
public sealed class GoogleOptions
{
    public const string SectionName = "Google";

    public List<string> ClientIds { get; set; } = [];
}

/// <summary>Identité extraite d'un idToken Google valide.</summary>
public sealed record GoogleIdentity(string Subject, string Email, bool EmailVerified);

/// <summary>Vérifie un idToken Google. Remplacé par une fausse implémentation dans les tests.</summary>
public interface IGoogleTokenValidator
{
    /// <returns>L'identité, ou null si le jeton est invalide (signature, audience, expiration…).</returns>
    Task<GoogleIdentity?> ValidateAsync(string idToken, CancellationToken cancellationToken);
}

public sealed partial class GoogleTokenValidator(
    IOptionsMonitor<GoogleOptions> options,
    TimeProvider time,
    ILogger<GoogleTokenValidator> logger) : IGoogleTokenValidator
{
    public async Task<GoogleIdentity?> ValidateAsync(string idToken, CancellationToken cancellationToken)
    {
        var clientIds = options.CurrentValue.ClientIds.Where(id => !string.IsNullOrWhiteSpace(id)).ToList();
        if (clientIds.Count == 0)
        {
            // Sans audience, GoogleJsonWebSignature accepterait un jeton émis pour n'importe quelle application.
            LogNoClientIds();
            return null;
        }

        try
        {
            var payload = await GoogleJsonWebSignature.ValidateAsync(idToken, new GoogleJsonWebSignature.ValidationSettings
            {
                Audience = clientIds,
                Clock = new TimeProviderClock(time),
            });

            return string.IsNullOrEmpty(payload.Email)
                ? null
                : new GoogleIdentity(payload.Subject, payload.Email, payload.EmailVerified);
        }
        catch (InvalidJwtException exception)
        {
            LogInvalidToken(exception.Message);
            return null;
        }
    }

    [LoggerMessage(Level = LogLevel.Warning, Message = "Connexion Google refusée : Google:ClientIds est vide")]
    private partial void LogNoClientIds();

    [LoggerMessage(Level = LogLevel.Information, Message = "idToken Google invalide : {Reason}")]
    private partial void LogInvalidToken(string reason);

    /// <summary>Fait passer la vérification d'expiration de Google par le TimeProvider de l'application.</summary>
    private sealed class TimeProviderClock(TimeProvider time) : IClock
    {
        public DateTime Now => time.GetLocalNow().DateTime;

        public DateTime UtcNow => time.GetUtcNow().UtcDateTime;
    }
}
