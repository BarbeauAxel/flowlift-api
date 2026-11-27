using System.Threading.RateLimiting;
using Microsoft.AspNetCore.Mvc;
using Microsoft.AspNetCore.RateLimiting;
using Microsoft.Extensions.Options;

namespace Flowlift.Api.Common.Auth;

/// <summary>Section « RateLimiting » : limites par IP et par fenêtre fixe d'une minute.</summary>
public sealed class AuthRateLimitOptions
{
    public const string SectionName = "RateLimiting";

    /// <summary>Requêtes par minute et par IP sur /auth/* (connexion, inscription, refresh…).</summary>
    public int AuthPermitLimit { get; set; } = 10;

    /// <summary>Requêtes par minute et par IP sur /auth/username-available, appelée pendant la saisie.</summary>
    public int UsernameAvailabilityPermitLimit { get; set; } = 60;
}

public static class AuthRateLimiting
{
    public const string AuthPolicy = "auth";
    public const string UsernameAvailabilityPolicy = "auth-username-availability";

    private static readonly TimeSpan Window = TimeSpan.FromMinutes(1);

    public static IServiceCollection AddAuthRateLimiting(this IServiceCollection services)
    {
        services.AddOptions<AuthRateLimitOptions>().BindConfiguration(AuthRateLimitOptions.SectionName);

        return services.AddRateLimiter(options =>
        {
            options.RejectionStatusCode = StatusCodes.Status429TooManyRequests;
            options.AddPolicy(AuthPolicy, context => PerIp(context, limits => limits.AuthPermitLimit));
            options.AddPolicy(UsernameAvailabilityPolicy, context => PerIp(context, limits => limits.UsernameAvailabilityPermitLimit));
            options.OnRejected = WriteProblemAsync;
        });
    }

    private static RateLimitPartition<string> PerIp(HttpContext context, Func<AuthRateLimitOptions, int> permitLimit)
    {
        var limits = context.RequestServices.GetRequiredService<IOptionsMonitor<AuthRateLimitOptions>>().CurrentValue;
        var ip = context.Connection.RemoteIpAddress?.ToString() ?? "unknown";

        return RateLimitPartition.GetFixedWindowLimiter(ip, _ => new FixedWindowRateLimiterOptions
        {
            PermitLimit = permitLimit(limits),
            Window = Window,
            QueueLimit = 0,
        });
    }

    private static async ValueTask WriteProblemAsync(OnRejectedContext context, CancellationToken cancellationToken)
    {
        var http = context.HttpContext;
        if (context.Lease.TryGetMetadata(MetadataName.RetryAfter, out var retryAfter))
        {
            http.Response.Headers.RetryAfter = ((int)Math.Ceiling(retryAfter.TotalSeconds)).ToString(System.Globalization.CultureInfo.InvariantCulture);
        }

        var problem = new ProblemDetails
        {
            Status = StatusCodes.Status429TooManyRequests,
            Detail = "Trop de requêtes : réessayez dans une minute.",
            Extensions = { ["code"] = "rate_limited" },
        };

        await http.RequestServices.GetRequiredService<IProblemDetailsService>().WriteAsync(new ProblemDetailsContext
        {
            HttpContext = http,
            ProblemDetails = problem,
        });
    }
}
