using Flowlift.Api.Common.Auth;
using Flowlift.Api.Common.Endpoints;
using Flowlift.Api.Common.Validation;
using Flowlift.Api.Features.Auth.Google;
using Flowlift.Api.Features.Users;
using Microsoft.AspNetCore.Http.HttpResults;
using Microsoft.AspNetCore.Identity;

namespace Flowlift.Api.Features.Auth;

public sealed class AuthEndpoints : IEndpointGroup
{
    public void Map(IEndpointRouteBuilder app)
    {
        var group = app.MapGroup("/auth")
            .WithTags("Auth")
            .AllowAnonymous()
            .RequireRateLimiting(AuthRateLimiting.AuthPolicy)
            .ProducesProblem(StatusCodes.Status429TooManyRequests);

        group.MapPost("/register", Register)
            .WithName("Register")
            .WithSummary("Crée un compte (e-mail, pseudo, mot de passe) et renvoie les jetons.")
            .WithValidation<RegisterRequest>()
            .ProducesProblem(StatusCodes.Status409Conflict);

        group.MapGet("/username-available", IsUsernameAvailable)
            .WithName("IsUsernameAvailable")
            .WithSummary("Indique si un pseudo est libre (vérification pendant la saisie).")
            .WithValidation<UsernameAvailabilityRequest>()
            .RequireRateLimiting(AuthRateLimiting.UsernameAvailabilityPolicy);

        group.MapPost("/login", Login)
            .WithName("Login")
            .WithSummary("Connexion par e-mail et mot de passe.")
            .WithValidation<LoginRequest>()
            .ProducesProblem(StatusCodes.Status401Unauthorized);

        group.MapPost("/refresh", Refresh)
            .WithName("Refresh")
            .WithSummary("Échange un refresh token contre de nouveaux jetons (rotation).")
            .WithValidation<RefreshRequest>()
            .ProducesProblem(StatusCodes.Status401Unauthorized);

        group.MapPost("/logout", Logout)
            .WithName("Logout")
            .WithSummary("Révoque le refresh token.")
            .WithValidation<RefreshRequest>();

        group.MapPost("/google", Google)
            .WithName("GoogleLogin")
            .WithSummary("Connexion ou inscription avec un idToken Google.")
            .WithValidation<GoogleLoginRequest>()
            .ProducesProblem(StatusCodes.Status401Unauthorized)
            .ProducesProblem(StatusCodes.Status409Conflict);
    }

    private static async Task<Created<AuthResponse>> Register(RegisterRequest request, AuthService auth, CancellationToken cancellationToken) =>
        TypedResults.Created("/me", await auth.RegisterAsync(request, cancellationToken));

    private static async Task<Ok<UsernameAvailabilityResponse>> IsUsernameAvailable(
        [AsParameters] UsernameAvailabilityRequest request, AuthService auth, CancellationToken cancellationToken) =>
        TypedResults.Ok(new UsernameAvailabilityResponse(await auth.IsUsernameAvailableAsync(request.Username!, cancellationToken)));

    private static async Task<Ok<AuthResponse>> Login(LoginRequest request, AuthService auth, CancellationToken cancellationToken) =>
        TypedResults.Ok(await auth.LoginAsync(request, cancellationToken));

    private static async Task<Ok<AuthResponse>> Refresh(RefreshRequest request, AuthService auth, CancellationToken cancellationToken) =>
        TypedResults.Ok(await auth.RefreshAsync(request, cancellationToken));

    private static async Task<NoContent> Logout(RefreshRequest request, AuthService auth, CancellationToken cancellationToken)
    {
        await auth.LogoutAsync(request, cancellationToken);
        return TypedResults.NoContent();
    }

    private static async Task<Ok<AuthResponse>> Google(GoogleLoginRequest request, AuthService auth, CancellationToken cancellationToken) =>
        TypedResults.Ok(await auth.GoogleAsync(request, cancellationToken));
}

public static class AuthFeatureExtensions
{
    public static IServiceCollection AddAuthFeature(this IServiceCollection services)
    {
        services.AddSingleton<IPasswordHasher<User>, PasswordHasher<User>>();
        services.AddScoped<TokenService>();
        services.AddScoped<AuthService>();

        services.AddOptions<RefreshTokenPurgeOptions>().BindConfiguration(RefreshTokenPurgeOptions.SectionName);
        services.AddScoped<RefreshTokenPurger>();
        services.AddHostedService<RefreshTokenPurgeService>();

        services.AddOptions<GoogleOptions>().BindConfiguration(GoogleOptions.SectionName);
        services.AddSingleton<IGoogleTokenValidator, GoogleTokenValidator>();
        return services;
    }
}
