using System.Security.Claims;

namespace Flowlift.Api.Common.Auth;

/// <summary>Noms des claims du jeton d'accès (pas de mappage vers les types ClaimTypes.* de .NET).</summary>
public static class AuthClaims
{
    public const string Subject = "sub";
    public const string Role = "role";
}

/// <summary>Utilisateur de la requête courante, lu depuis les claims du jeton d'accès.</summary>
public interface ICurrentUser
{
    bool IsAuthenticated { get; }

    /// <summary>
    /// Id de l'utilisateur connecté. Lève une exception s'il n'y en a pas : à n'utiliser que sur une route
    /// protégée (le cas par défaut, voir la FallbackPolicy).
    /// </summary>
    Guid Id { get; }
}

public sealed class CurrentUser(IHttpContextAccessor accessor) : ICurrentUser
{
    private ClaimsPrincipal? Principal => accessor.HttpContext?.User;

    public bool IsAuthenticated => Principal?.Identity?.IsAuthenticated == true && TryGetId(out _);

    public Guid Id => TryGetId(out var id)
        ? id
        : throw new InvalidOperationException("Aucun utilisateur connecté : ICurrentUser.Id n'est utilisable que sur une route protégée.");

    private bool TryGetId(out Guid id) =>
        Guid.TryParse(Principal?.FindFirstValue(AuthClaims.Subject), out id);
}
