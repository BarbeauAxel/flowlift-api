using Microsoft.AspNetCore.Authentication.JwtBearer;
using Microsoft.AspNetCore.Authorization;
using Microsoft.Extensions.Options;
using Microsoft.IdentityModel.Tokens;

namespace Flowlift.Api.Common.Auth;

public static class AuthServiceCollectionExtensions
{
    /// <summary>
    /// JWT Bearer + autorisation : toute route exige un utilisateur connecté (FallbackPolicy) sauf AllowAnonymous.
    /// </summary>
    public static IServiceCollection AddFlowliftAuth(this IServiceCollection services)
    {
        services.AddOptions<JwtOptions>()
            .BindConfiguration(JwtOptions.SectionName)
            .ValidateDataAnnotations()
            .ValidateOnStart();
        services.AddSingleton<IValidateOptions<JwtOptions>, JwtOptionsValidator>();

        services.AddAuthentication(JwtBearerDefaults.AuthenticationScheme).AddJwtBearer();
        services.AddOptions<JwtBearerOptions>(JwtBearerDefaults.AuthenticationScheme)
            .Configure<IOptions<JwtOptions>, TimeProvider>((options, jwtOptions, time) =>
            {
                var jwt = jwtOptions.Value;
                options.TimeProvider = time;
                options.MapInboundClaims = false; // garder « sub » et « role » tels quels
                options.TokenValidationParameters = new TokenValidationParameters
                {
                    ValidIssuer = jwt.Issuer,
                    ValidAudience = jwt.Audience,
                    IssuerSigningKey = jwt.GetSigningKey(),
                    ValidAlgorithms = [SecurityAlgorithms.HmacSha256],
                    ClockSkew = TimeSpan.FromSeconds(30),
                    NameClaimType = AuthClaims.Subject,
                    RoleClaimType = AuthClaims.Role,
                    // JwtBearerOptions.TimeProvider ne suffit pas : Microsoft.IdentityModel valide nbf/exp avec
                    // l'horloge système. Ce validateur fait passer l'expiration par le TimeProvider (testable).
                    RequireExpirationTime = true,
                    LifetimeValidator = (notBefore, expires, _, parameters) =>
                        IsWithinLifetime(time.GetUtcNow().UtcDateTime, notBefore, expires, parameters.ClockSkew),
                };
            });

        services.AddAuthorizationBuilder()
            .SetFallbackPolicy(new AuthorizationPolicyBuilder().RequireAuthenticatedUser().Build());
        services.AddSingleton<RolePermissionCache>();
        services.AddSingleton<IAuthorizationHandler, PermissionAuthorizationHandler>();

        services.AddHttpContextAccessor();
        services.AddScoped<ICurrentUser, CurrentUser>();

        services.AddAuthRateLimiting();
        return services;
    }

    private static bool IsWithinLifetime(DateTime now, DateTime? notBefore, DateTime? expires, TimeSpan clockSkew) =>
        expires is { } expiresAt
        && expiresAt.ToUniversalTime() > now - clockSkew
        && (notBefore is not { } notBeforeAt || notBeforeAt.ToUniversalTime() <= now + clockSkew);
}
