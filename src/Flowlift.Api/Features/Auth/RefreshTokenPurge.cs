using Flowlift.Api.Data;
using Microsoft.EntityFrameworkCore;

namespace Flowlift.Api.Features.Auth;

/// <summary>Section « RefreshTokenPurge ».</summary>
public sealed class RefreshTokenPurgeOptions
{
    public const string SectionName = "RefreshTokenPurge";

    public bool Enabled { get; set; } = true;
}

/// <summary>Supprime les refresh tokens expirés ou révoqués depuis plus de <see cref="Retention"/>.</summary>
/// <remarks>
/// Un token remplacé par rotation est conservé 7 jours : la détection de vol (token_reused) reste active pendant
/// ce délai ; au-delà, le présenter donne simplement invalid_refresh_token.
/// </remarks>
public sealed class RefreshTokenPurger(FlowliftDbContext db)
{
    public static readonly TimeSpan Retention = TimeSpan.FromDays(7);

    /// <returns>Nombre de tokens supprimés.</returns>
    public Task<int> PurgeAsync(DateTimeOffset now, CancellationToken cancellationToken = default)
    {
        var limit = now - Retention;
        return db.RefreshTokens
            .Where(token => token.ExpiresAt < limit || (token.RevokedAt != null && token.RevokedAt < limit))
            .ExecuteDeleteAsync(cancellationToken);
    }
}

/// <summary>Lance <see cref="RefreshTokenPurger"/> chaque nuit à 3 h UTC (horloge : <see cref="TimeProvider"/>).</summary>
public sealed partial class RefreshTokenPurgeService(
    IServiceScopeFactory scopeFactory,
    TimeProvider time,
    Microsoft.Extensions.Options.IOptions<RefreshTokenPurgeOptions> options,
    ILogger<RefreshTokenPurgeService> logger) : BackgroundService
{
    public static readonly TimeOnly RunAtUtc = new(3, 0);

    public static TimeSpan DelayUntilNextRun(DateTimeOffset now)
    {
        var utc = now.ToUniversalTime();
        var next = new DateTimeOffset(utc.Date, TimeSpan.Zero) + RunAtUtc.ToTimeSpan();
        return (next > utc ? next : next.AddDays(1)) - utc;
    }

    protected override async Task ExecuteAsync(CancellationToken stoppingToken)
    {
        if (!options.Value.Enabled)
        {
            return; // désactivée dans les tests (une horloge avancée de plusieurs jours la déclencherait)
        }

        while (!stoppingToken.IsCancellationRequested)
        {
            try
            {
                await Task.Delay(DelayUntilNextRun(time.GetUtcNow()), time, stoppingToken);
                await using var scope = scopeFactory.CreateAsyncScope();
                var purger = scope.ServiceProvider.GetRequiredService<RefreshTokenPurger>();
                LogPurged(await purger.PurgeAsync(time.GetUtcNow(), stoppingToken));
            }
            catch (OperationCanceledException) when (stoppingToken.IsCancellationRequested)
            {
                return;
            }
            catch (Exception exception)
            {
                LogFailed(exception); // nouvel essai la nuit suivante
            }
        }
    }

    [LoggerMessage(Level = LogLevel.Information, Message = "Purge des refresh tokens : {Count} supprimé(s)")]
    private partial void LogPurged(int count);

    [LoggerMessage(Level = LogLevel.Error, Message = "Échec de la purge des refresh tokens")]
    private partial void LogFailed(Exception exception);
}
