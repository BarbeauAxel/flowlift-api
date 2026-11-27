using Flowlift.Api.Features.Auth;
using Flowlift.Api.Features.Users;
using Flowlift.Tests.Data;
using Microsoft.EntityFrameworkCore;
using Microsoft.Extensions.DependencyInjection;
using Microsoft.Extensions.Logging.Abstractions;
using Microsoft.Extensions.Options;
using Microsoft.Extensions.Time.Testing;

namespace Flowlift.Tests.Hosting;

[Collection(IntegrationCollection.Name)]
public sealed class RefreshTokenPurgeTests(FlowliftApiFactory factory)
{
    // Dates antérieures à l'horloge des tests (15/01/2026) : la purge ne touche pas les tokens des autres tests.
    private static readonly DateTimeOffset Now = FlowliftApiFactory.FixedNow;

    [Fact]
    public async Task Purge_deletes_tokens_expired_or_revoked_more_than_7_days_ago()
    {
        var user = TestData.User();
        var expiredLongAgo = Token(user, expiresAt: Now.AddDays(-8));
        var expiredRecently = Token(user, expiresAt: Now.AddDays(-2));
        var revokedLongAgo = Token(user, expiresAt: Now.AddDays(20), revokedAt: Now.AddDays(-8));
        var revokedRecently = Token(user, expiresAt: Now.AddDays(20), revokedAt: Now.AddDays(-2));
        var active = Token(user, expiresAt: Now.AddDays(10));
        await using (var db = factory.CreateDbContext())
        {
            db.AddRange(user, expiredLongAgo, expiredRecently, revokedLongAgo, revokedRecently, active);
            await db.SaveChangesAsync();
        }

        await using (var db = factory.CreateDbContext())
        {
            Assert.True(await new RefreshTokenPurger(db).PurgeAsync(Now) >= 2);
        }

        await using (var db = factory.CreateDbContext())
        {
            var remaining = await db.RefreshTokens.Where(t => t.UserId == user.Id).Select(t => t.Id).ToListAsync();
            Assert.Equal(new[] { expiredRecently.Id, revokedRecently.Id, active.Id }.Order(), remaining.Order());
        }
    }

    [Theory]
    [InlineData("2026-01-16T02:59:00Z", 60)]          // une minute avant 3 h UTC
    [InlineData("2026-01-16T03:00:00Z", 86_400)]      // pile 3 h : la nuit suivante
    [InlineData("2026-01-16T10:00:00+01:00", 64_800)] // 9 h UTC : 18 h plus tard
    public void Next_run_is_at_3_am_utc(string now, int expectedSeconds) =>
        Assert.Equal(
            TimeSpan.FromSeconds(expectedSeconds),
            RefreshTokenPurgeService.DelayUntilNextRun(DateTimeOffset.Parse(now, System.Globalization.CultureInfo.InvariantCulture)));

    [Fact]
    public async Task Background_service_purges_at_3_am_using_the_time_provider()
    {
        var clock = new FakeTimeProvider(new DateTimeOffset(2026, 1, 16, 2, 59, 0, TimeSpan.Zero));
        var user = TestData.User();
        var stale = Token(user, expiresAt: Now.AddDays(20), revokedAt: new DateTimeOffset(2026, 1, 1, 0, 0, 0, TimeSpan.Zero));
        await using (var db = factory.CreateDbContext())
        {
            db.AddRange(user, stale);
            await db.SaveChangesAsync();
        }

        using var service = new RefreshTokenPurgeService(
            factory.Services.GetRequiredService<IServiceScopeFactory>(),
            clock,
            Options.Create(new RefreshTokenPurgeOptions()),
            NullLogger<RefreshTokenPurgeService>.Instance);
        await service.StartAsync(CancellationToken.None);
        try
        {
            Assert.True(await ExistsAsync(stale.Id)); // 2 h 59 : rien

            clock.Advance(TimeSpan.FromMinutes(2)); // 3 h 01

            var deadline = DateTime.UtcNow.AddSeconds(15);
            while (await ExistsAsync(stale.Id) && DateTime.UtcNow < deadline)
            {
                await Task.Delay(100);
            }

            Assert.False(await ExistsAsync(stale.Id));
        }
        finally
        {
            await service.StopAsync(CancellationToken.None);
        }
    }

    private async Task<bool> ExistsAsync(Guid tokenId)
    {
        await using var db = factory.CreateDbContext();
        return await db.RefreshTokens.AnyAsync(t => t.Id == tokenId);
    }

    private static RefreshToken Token(User user, DateTimeOffset expiresAt, DateTimeOffset? revokedAt = null) => new()
    {
        UserId = user.Id,
        TokenHash = TestData.Unique() + TestData.Unique(),
        ExpiresAt = expiresAt,
        RevokedAt = revokedAt,
    };
}
