using System.Net.Http.Headers;
using Flowlift.Api.Data;
using Flowlift.Api.Features.Auth.Google;
using Microsoft.AspNetCore.Hosting;
using Microsoft.AspNetCore.Mvc.Testing;
using Microsoft.AspNetCore.TestHost;
using Microsoft.EntityFrameworkCore;
using Microsoft.Extensions.DependencyInjection;
using Microsoft.Extensions.DependencyInjection.Extensions;
using Microsoft.Extensions.Time.Testing;
using Testcontainers.PostgreSql;

namespace Flowlift.Tests;

/// <summary>
/// Démarre l'API en mémoire contre un PostgreSQL 17 jetable (Testcontainers),
/// avec une horloge figée pour des assertions déterministes.
/// </summary>
public sealed class FlowliftApiFactory : WebApplicationFactory<Program>, IAsyncLifetime
{
    public static readonly DateTimeOffset FixedNow = new(2026, 1, 15, 10, 30, 0, TimeSpan.Zero);

    private readonly PostgreSqlContainer _postgres = new PostgreSqlBuilder("postgres:17")
        .Build();

    /// <summary>Clé HS256 de test (64 octets) : la vraie clé vient des user-secrets.</summary>
    public static readonly string JwtKey = Convert.ToBase64String(Enumerable.Range(1, 64).Select(i => (byte)i).ToArray());

    public FakeTimeProvider Time { get; } = new(FixedNow);

    /// <summary>Validateur Google simulé : <see cref="FakeGoogleTokenValidator.Issue"/> fabrique un idToken accepté.</summary>
    public FakeGoogleTokenValidator Google { get; } = new();

    protected override void ConfigureWebHost(IWebHostBuilder builder)
    {
        builder.UseEnvironment("Testing");
        builder.UseSetting("ConnectionStrings:Flowlift", _postgres.GetConnectionString());
        builder.UseSetting("Jwt:Key", JwtKey);
        // Limites relevées en Testing : les tests qui les vérifient les rétablissent (voir WithAuthRateLimit).
        builder.UseSetting("RateLimiting:AuthPermitLimit", "100000");
        builder.UseSetting("RateLimiting:UsernameAvailabilityPermitLimit", "100000");

        builder.ConfigureTestServices(services =>
        {
            services.RemoveAll<TimeProvider>();
            services.AddSingleton<TimeProvider>(Time);
            services.AddSingleton<IStartupFilter, ThrowingEndpointsStartupFilter>();
            services.AddSingleton<IStartupFilter, AuthTestEndpointsStartupFilter>();
            services.RemoveAll<IGoogleTokenValidator>();
            services.AddSingleton<IGoogleTokenValidator>(Google);
        });
    }

    /// <summary>
    /// Démarre PostgreSQL puis applique les migrations, AVANT le démarrage de l'API
    /// (qui exécute le seed au démarrage en environnement Testing).
    /// </summary>
    public async Task InitializeAsync()
    {
        await _postgres.StartAsync();
        await using var db = CreateDbContext();
        await db.Database.MigrateAsync();
    }

    /// <summary>
    /// DbContext indépendant de l'hôte, configuré comme celui de l'API (snake_case, audit).
    /// <paramref name="time"/> permet de simuler une autre horloge pour l'audit.
    /// </summary>
    public FlowliftDbContext CreateDbContext(TimeProvider? time = null)
    {
        var options = new DbContextOptionsBuilder<FlowliftDbContext>();
        options.UseFlowliftPostgres(_postgres.GetConnectionString())
            .AddInterceptors(new AuditInterceptor(time ?? Time));
        return new FlowliftDbContext(options.Options);
    }

    /// <summary>
    /// Second hôte (même base) avec sa propre horloge, pour avancer le temps sans décaler les autres tests.
    /// À libérer après usage.
    /// </summary>
    public WebApplicationFactory<Program> WithClock(TimeProvider clock) =>
        WithWebHostBuilder(builder => builder.ConfigureTestServices(services =>
        {
            services.RemoveAll<TimeProvider>();
            services.AddSingleton(clock);
        }));

    /// <summary>Client authentifié par un utilisateur fraîchement inscrit (rôle « user »).</summary>
    public async Task<HttpClient> CreateAuthenticatedClientAsync()
    {
        var client = CreateClient();
        var auth = await client.RegisterAsync();
        client.DefaultRequestHeaders.Authorization = new AuthenticationHeaderValue("Bearer", auth.AccessToken);
        return client;
    }

    public new async Task DisposeAsync()
    {
        await base.DisposeAsync();
        await _postgres.DisposeAsync();
    }
}
