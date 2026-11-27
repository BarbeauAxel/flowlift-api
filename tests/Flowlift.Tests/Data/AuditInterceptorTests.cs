using Microsoft.EntityFrameworkCore;
using Microsoft.Extensions.Time.Testing;

namespace Flowlift.Tests.Data;

[Collection(IntegrationCollection.Name)]
public sealed class AuditInterceptorTests(FlowliftApiFactory factory)
{
    [Fact]
    public async Task CreatedAt_and_UpdatedAt_come_from_TimeProvider_and_CreatedAt_never_changes()
    {
        var createdAt = new DateTimeOffset(2026, 3, 1, 8, 0, 0, TimeSpan.Zero);
        var clock = new FakeTimeProvider(createdAt);
        var user = TestData.User();

        await using (var db = factory.CreateDbContext(clock))
        {
            db.Users.Add(user);
            await db.SaveChangesAsync();
        }

        clock.Advance(TimeSpan.FromHours(2));
        await using (var db = factory.CreateDbContext(clock))
        {
            var tracked = await db.Users.SingleAsync(u => u.Id == user.Id);
            tracked.WeeklyGoal = 5;
            tracked.CreatedAt = DateTimeOffset.MinValue.ToUniversalTime(); // tentative d'écrasement ignorée
            await db.SaveChangesAsync();
        }

        await using (var db = factory.CreateDbContext())
        {
            var reloaded = await db.Users.AsNoTracking().SingleAsync(u => u.Id == user.Id);
            Assert.Equal(createdAt, reloaded.CreatedAt);
            Assert.Equal(createdAt.AddHours(2), reloaded.UpdatedAt);
            Assert.Equal(5, reloaded.WeeklyGoal);
        }
    }

    [Fact]
    public async Task DateTimeOffset_with_offset_is_normalized_to_utc_on_insert_and_update()
    {
        var paris = TimeSpan.FromHours(1);
        var user = TestData.User();
        var session = TestData.Session(user.Id, new DateTimeOffset(2026, 11, 27, 18, 0, 0, paris));

        await using (var db = factory.CreateDbContext())
        {
            db.AddRange(user, session);
            await db.SaveChangesAsync(); // Npgsql refuserait l'offset +01:00
            Assert.Equal(TimeSpan.Zero, session.StartedAt.Offset);

            session.EndedAt = new DateTimeOffset(2026, 11, 27, 19, 30, 0, paris); // propriété nullable, en modification
            await db.SaveChangesAsync();
        }

        await using (var db = factory.CreateDbContext())
        {
            var reloaded = await db.WorkoutSessions.AsNoTracking().SingleAsync(s => s.Id == session.Id);
            Assert.Equal(new DateTimeOffset(2026, 11, 27, 17, 0, 0, TimeSpan.Zero), reloaded.StartedAt);
            Assert.Equal(new DateTimeOffset(2026, 11, 27, 18, 30, 0, TimeSpan.Zero), reloaded.EndedAt);
        }
    }

    [Fact]
    public void New_entities_get_a_version_7_guid_generated_client_side()
    {
        var user = TestData.User();

        Assert.Equal(7, user.Id.Version);
    }
}
