using Flowlift.Api.Data;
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

    public FakeTimeProvider Time { get; } = new(FixedNow);

    protected override void ConfigureWebHost(IWebHostBuilder builder)
    {
        builder.UseEnvironment("Testing");
        builder.UseSetting("ConnectionStrings:Flowlift", _postgres.GetConnectionString());

        builder.ConfigureTestServices(services =>
        {
            services.RemoveAll<TimeProvider>();
            services.AddSingleton<TimeProvider>(Time);
            services.AddSingleton<IStartupFilter, ThrowingEndpointsStartupFilter>();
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

    public new async Task DisposeAsync()
    {
        await base.DisposeAsync();
        await _postgres.DisposeAsync();
    }
}
