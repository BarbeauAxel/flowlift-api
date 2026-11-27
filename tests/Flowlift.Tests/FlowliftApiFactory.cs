using System.Net.Http.Headers;
using System.Data.Common;
using Flowlift.Api.Data;
using Flowlift.Api.Data.Seed;
using Flowlift.Api.Features.Auth;
using Flowlift.Api.Features.Auth.Google;
using Microsoft.AspNetCore.Hosting;
using Microsoft.AspNetCore.Mvc.Testing;
using Microsoft.AspNetCore.TestHost;
using Microsoft.EntityFrameworkCore;
using Microsoft.EntityFrameworkCore.Diagnostics;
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

    /// <summary>Dossier du stockage local de fichiers, propre à cette exécution des tests.</summary>
    public string StoragePath { get; } = Path.Combine(Path.GetTempPath(), "flowlift-tests", Guid.NewGuid().ToString("N"));

    /// <summary>Validateur Google simulé : <see cref="FakeGoogleTokenValidator.Issue"/> fabrique un idToken accepté.</summary>
    public FakeGoogleTokenValidator Google { get; } = new();

    protected override void ConfigureWebHost(IWebHostBuilder builder)
    {
        builder.UseEnvironment("Testing");
        builder.UseSetting("ConnectionStrings:Flowlift", _postgres.GetConnectionString());
        builder.UseSetting("Jwt:Key", JwtKey);
        builder.UseSetting("Storage:LocalPath", StoragePath);
        // Purge nocturne désactivée : une horloge de test avancée de plusieurs jours la déclencherait en arrière-plan.
        builder.UseSetting("RefreshTokenPurge:Enabled", "false");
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
    public async Task<HttpClient> CreateAuthenticatedClientAsync() => (await CreateUserAsync()).Client;

    /// <summary>Inscrit un utilisateur et renvoie un client authentifié avec ses jetons.</summary>
    public async Task<(HttpClient Client, AuthResponse Auth)> CreateUserAsync()
    {
        var client = CreateClient();
        var auth = await client.RegisterAsync();
        client.DefaultRequestHeaders.Authorization = new AuthenticationHeaderValue("Bearer", auth.AccessToken);
        return (client, auth);
    }

    /// <summary>Utilisateur avec le rôle admin (toutes les permissions du seed), connecté après l'ajout du rôle.</summary>
    public async Task<(HttpClient Client, AuthResponse Auth)> CreateAdminAsync()
    {
        var (client, registered) = await CreateUserAsync();
        await using (var db = CreateDbContext())
        {
            var user = await db.Users.Include(u => u.Roles).SingleAsync(u => u.Id == registered.User.Id);
            user.Roles.Add(await db.Roles.SingleAsync(r => r.Id == SeedData.Roles.Admin));
            await db.SaveChangesAsync();
        }

        // Les rôles sont dans le jeton : nouvelle connexion.
        var auth = await (await client.PostLoginAsync(registered.User.Email)).ReadAuthAsync();
        client.DefaultRequestHeaders.Authorization = new AuthenticationHeaderValue("Bearer", auth.AccessToken);
        return (client, auth);
    }

    /// <summary>Second hôte (même base) qui compte les commandes SQL exécutées par l'API.</summary>
    public WebApplicationFactory<Program> WithSqlCounter(SqlCommandCounter counter) =>
        WithWebHostBuilder(builder => builder.ConfigureTestServices(services =>
            services.AddSingleton<IInterceptor>(counter)));

    /// <summary>Chemin sur disque d'un fichier du stockage local.</summary>
    public string StoredFile(string relativePath) => Path.Combine(StoragePath, relativePath);

    public new async Task DisposeAsync()
    {
        await base.DisposeAsync();
        await _postgres.DisposeAsync();
        if (Directory.Exists(StoragePath))
        {
            Directory.Delete(StoragePath, recursive: true);
        }
    }
}

/// <summary>Compte les commandes SQL (détection des N+1) et, parmi elles, les écritures (INSERT, UPDATE, DELETE).</summary>
public sealed class SqlCommandCounter : DbCommandInterceptor
{
    private static readonly System.Text.RegularExpressions.Regex WriteStatement = new(
        @"^\s*(INSERT|UPDATE|DELETE|MERGE)\b",
        System.Text.RegularExpressions.RegexOptions.IgnoreCase | System.Text.RegularExpressions.RegexOptions.Multiline);

    private int _count;
    private int _writes;

    public int Count => _count;

    public int Writes => _writes;

    public void Reset()
    {
        Interlocked.Exchange(ref _count, 0);
        Interlocked.Exchange(ref _writes, 0);
    }

    public override ValueTask<InterceptionResult<DbDataReader>> ReaderExecutingAsync(
        DbCommand command, CommandEventData eventData, InterceptionResult<DbDataReader> result, CancellationToken cancellationToken = default)
    {
        Track(command);
        return base.ReaderExecutingAsync(command, eventData, result, cancellationToken);
    }

    public override ValueTask<InterceptionResult<object>> ScalarExecutingAsync(
        DbCommand command, CommandEventData eventData, InterceptionResult<object> result, CancellationToken cancellationToken = default)
    {
        Track(command);
        return base.ScalarExecutingAsync(command, eventData, result, cancellationToken);
    }

    public override ValueTask<InterceptionResult<int>> NonQueryExecutingAsync(
        DbCommand command, CommandEventData eventData, InterceptionResult<int> result, CancellationToken cancellationToken = default)
    {
        Track(command);
        return base.NonQueryExecutingAsync(command, eventData, result, cancellationToken);
    }

    private void Track(DbCommand command)
    {
        Interlocked.Increment(ref _count);
        // Une commande EF peut regrouper plusieurs instructions, une par ligne.
        if (WriteStatement.IsMatch(command.CommandText))
        {
            Interlocked.Increment(ref _writes);
        }
    }
}
