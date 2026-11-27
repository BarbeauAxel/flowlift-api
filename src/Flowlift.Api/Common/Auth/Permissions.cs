using Flowlift.Api.Data;
using Microsoft.AspNetCore.Authorization;
using Microsoft.EntityFrameworkCore;

namespace Flowlift.Api.Common.Auth;

/// <summary>Identifiants des permissions (table permissions, voir le seed).</summary>
public static class PermissionSlugs
{
    public const string ManageGlobalExercises = "exercises.manage_global";
    public const string ManageGlobalWorkouts = "workouts.manage_global";
    public const string ManageGlobalTags = "tags.manage_global";
}

/// <summary>Exige que l'un des rôles de l'utilisateur accorde la permission <see cref="Slug"/>.</summary>
public sealed record PermissionRequirement(string Slug) : IAuthorizationRequirement;

public static class PermissionEndpointExtensions
{
    /// <summary>Réserve la route aux utilisateurs dont un rôle accorde la permission (sinon 403).</summary>
    public static TBuilder RequirePermission<TBuilder>(this TBuilder builder, string slug)
        where TBuilder : IEndpointConventionBuilder =>
        builder.RequireAuthorization(policy => policy
            .RequireAuthenticatedUser()
            .AddRequirements(new PermissionRequirement(slug)));
}

/// <summary>
/// Résout les permissions à partir des rôles présents dans le jeton. Les permissions ne sont pas dans le
/// jeton : un changement de permission d'un rôle s'applique au plus tard à l'expiration du cache.
/// Un changement de rôle d'un utilisateur s'applique à son prochain jeton d'accès (15 min au plus).
/// </summary>
public sealed class PermissionAuthorizationHandler(RolePermissionCache cache) : AuthorizationHandler<PermissionRequirement>
{
    protected override async Task HandleRequirementAsync(AuthorizationHandlerContext context, PermissionRequirement requirement)
    {
        if (await cache.HasPermissionAsync(context.User, requirement.Slug))
        {
            context.Succeed(requirement);
        }
    }
}

/// <summary>
/// Table rôle → permissions, gardée en mémoire <see cref="Duration"/> (horloge : <see cref="TimeProvider"/>).
/// </summary>
public sealed class RolePermissionCache(IServiceScopeFactory scopeFactory, TimeProvider time) : IDisposable
{
    public static readonly TimeSpan Duration = TimeSpan.FromMinutes(5);

    private readonly SemaphoreSlim _lock = new(1, 1);
    private Snapshot? _snapshot;

    public async Task<IReadOnlyDictionary<string, HashSet<string>>> GetAsync(CancellationToken cancellationToken = default)
    {
        if (_snapshot is { } current && current.ExpiresAt > time.GetUtcNow())
        {
            return current.PermissionsByRole;
        }

        await _lock.WaitAsync(cancellationToken);
        try
        {
            if (_snapshot is { } fresh && fresh.ExpiresAt > time.GetUtcNow())
            {
                return fresh.PermissionsByRole;
            }

            await using var scope = scopeFactory.CreateAsyncScope();
            var db = scope.ServiceProvider.GetRequiredService<FlowliftDbContext>();
            var roles = await db.Roles
                .AsNoTracking()
                .Select(role => new { role.Name, Slugs = role.Permissions.Select(permission => permission.Slug).ToList() })
                .ToListAsync(cancellationToken);

            var map = roles.ToDictionary(role => role.Name, role => role.Slugs.ToHashSet(StringComparer.Ordinal), StringComparer.Ordinal);
            _snapshot = new Snapshot(map, time.GetUtcNow() + Duration);
            return map;
        }
        finally
        {
            _lock.Release();
        }
    }

    /// <summary>Vrai si l'un des rôles du jeton (claims « role ») accorde la permission.</summary>
    public async Task<bool> HasPermissionAsync(System.Security.Claims.ClaimsPrincipal user, string slug, CancellationToken cancellationToken = default)
    {
        var roles = user.FindAll(AuthClaims.Role).Select(claim => claim.Value).ToList();
        if (roles.Count == 0)
        {
            return false;
        }

        var permissionsByRole = await GetAsync(cancellationToken);
        return roles.Any(role => permissionsByRole.TryGetValue(role, out var slugs) && slugs.Contains(slug));
    }

    public void Dispose() => _lock.Dispose();

    private sealed record Snapshot(IReadOnlyDictionary<string, HashSet<string>> PermissionsByRole, DateTimeOffset ExpiresAt);
}
