using System.Net;
using System.Net.Http.Json;
using Flowlift.Api.Data.Seed;
using Flowlift.Api.Features.Sessions;
using Flowlift.Api.Features.Users;
using Flowlift.Tests.Features.Workouts;
using Microsoft.EntityFrameworkCore;
using Microsoft.Extensions.Time.Testing;
using static Flowlift.Tests.Features.Sessions.SessionApi;

namespace Flowlift.Tests.Features.Sessions;

[Collection(IntegrationCollection.Name)]
public sealed class SessionReadTests(FlowliftApiFactory factory)
{
    private static readonly DateTimeOffset Now = FlowliftApiFactory.FixedNow;

    [Fact]
    public async Task List_filters_by_status_dates_and_workout_with_correct_volume()
    {
        var (me, _) = await factory.CreateUserAsync();
        var workout = await me.CreateWorkoutAsync("Programme");
        var old = await me.SyncAsync(BenchSession(Now.AddDays(-10)));
        var recent = await me.SyncAsync(BenchSession(Now.AddDays(-2), workout.Id));
        var running = await me.SyncAsync(Body(Now.AddMinutes(-20), null, [Line(Guid.NewGuid(), SeedData.Exercises.Squat, Set(Guid.NewGuid(), 5, Kg(100)))]));

        var ended = await me.ListSessionsAsync("");
        var all = await me.ListSessionsAsync("status=all");
        var inProgress = await me.ListSessionsAsync("status=INPROGRESS");
        var from = Uri.EscapeDataString(Now.AddDays(-5).ToOffset(TimeSpan.FromHours(1)).ToString("O")); // décalage accepté
        var lastFiveDays = await me.ListSessionsAsync($"from={from}&status=all");
        var byWorkout = await me.ListSessionsAsync($"workoutId={workout.Id}");

        Assert.Equal([recent.Id, old.Id], ended.Items.Select(item => item.Id)); // startedAt décroissant
        Assert.Equal([running.Id, recent.Id, old.Id], all.Items.Select(item => item.Id));
        Assert.Equal([running.Id], inProgress.Items.Select(item => item.Id));
        Assert.Equal([running.Id, recent.Id], lastFiveDays.Items.Select(item => item.Id));
        Assert.Equal([recent.Id], byWorkout.Items.Select(item => item.Id));

        var item = ended.Items[0];
        Assert.Equal((1, 2, 1640m, 3600L), (item.ExercisesCount, item.SetsCount, item.VolumeKg, item.DurationSeconds!.Value));
        Assert.Null(inProgress.Items[0].DurationSeconds);
        Assert.Equal(500m, inProgress.Items[0].VolumeKg);
    }

    [Fact]
    public async Task List_and_detail_run_a_constant_number_of_sql_queries()
    {
        var counter = new SqlCommandCounter();
        await using var host = factory.WithSqlCounter(counter);
        using var me = await host.RegisteredClientAsync();
        for (var i = 0; i < 6; i++)
        {
            await me.SyncAsync(BenchSession(Now.AddDays(-i - 1)));
        }

        var lines = Enumerable.Range(0, 12).Select(_ => Line(Guid.NewGuid(), SeedData.Exercises.BenchPress,
            Set(Guid.NewGuid(), 10, Kg(50)), Set(Guid.NewGuid(), 10, Kg(55)), Set(Guid.NewGuid(), 8, Kg(60)))).ToArray();
        var big = await me.SyncAsync(Body(Now.AddHours(-3), Now.AddHours(-2), lines));
        var small = await me.SyncAsync(BenchSession(Now.AddHours(-5)));

        counter.Reset();
        var page = await me.ListSessionsAsync("pageSize=50");
        var listQueries = counter.Count;
        counter.Reset();
        await me.GetFromJsonAsync<SessionDetailResponse>($"/sessions/{small.Id}", TestJson.Options);
        var smallQueries = counter.Count;
        counter.Reset();
        var detail = await me.GetFromJsonAsync<SessionDetailResponse>($"/sessions/{big.Id}", TestJson.Options);
        var bigQueries = counter.Count;

        Assert.Equal(8, page.Items.Count);
        Assert.Equal(2, listQueries);
        Assert.Equal(36, detail!.Exercises.Sum(line => line.Sets.Count));
        Assert.Equal(smallQueries, bigQueries);
        Assert.Equal(2, bigQueries); // séance + exercices (séries et valeurs comprises)
    }

    [Fact]
    public async Task Calendar_and_week_summary_follow_the_user_time_zone_across_the_october_clock_change()
    {
        // Mercredi 28/10/2026. Passage à l'heure d'hiver à Paris le dimanche 25/10 à 3 h (UTC+2 → UTC+1).
        var clock = new FakeTimeProvider(new DateTimeOffset(2026, 10, 28, 10, 0, 0, TimeSpan.Zero));
        await using var host = factory.WithClock(clock);
        using var me = await host.RegisteredClientAsync();
        var summer = TimeSpan.FromHours(2);
        var winter = TimeSpan.FromHours(1);
        // Dimanche 18/10 23 h 30 (semaine d'avant), lundi 19/10 0 h 30, dimanche 25/10 23 h 30, lundi 26/10 0 h 30 (cette semaine).
        var sundayBefore = await me.SyncAsync(BenchSession(new DateTimeOffset(2026, 10, 18, 23, 30, 0, summer)));
        var mondayPrevious = await me.SyncAsync(BenchSession(new DateTimeOffset(2026, 10, 19, 0, 30, 0, summer)));
        var sundayAfterChange = await me.SyncAsync(BenchSession(new DateTimeOffset(2026, 10, 25, 23, 30, 0, winter)));
        var mondayCurrent = await me.SyncAsync(BenchSession(new DateTimeOffset(2026, 10, 26, 0, 30, 0, winter))); // 25/10 23 h 30 UTC
        await me.SyncAsync(Body(new DateTimeOffset(2026, 10, 27, 18, 0, 0, winter), null, [])); // en cours : ignorée

        var days = (await me.GetFromJsonAsync<List<CalendarDay>>("/sessions/calendar?month=2026-10", TestJson.Options))!;
        var week = (await me.GetFromJsonAsync<WeekSummaryResponse>("/sessions/week-summary", TestJson.Options))!;

        Assert.Equal(
            [(new DateOnly(2026, 10, 18), sundayBefore.Id), (new DateOnly(2026, 10, 19), mondayPrevious.Id),
             (new DateOnly(2026, 10, 25), sundayAfterChange.Id), (new DateOnly(2026, 10, 26), mondayCurrent.Id)],
            days.Select(day => (day.Date, day.Sessions.Single().Id)));
        Assert.Equal(new DateOnly(2026, 10, 26), week.WeekStart);
        Assert.Equal((1, 1640m, 3600L, 3), (week.SessionsCount, week.VolumeKg, week.DurationSeconds, week.WeeklyGoal));
        Assert.Equal(new WeekTotals(2, 3280m, 7200), week.PreviousWeek);
    }

    [Fact]
    public async Task Calendar_month_format_is_validated()
    {
        var (me, _) = await factory.CreateUserAsync();

        await (await me.GetAsync("/sessions/calendar")).AssertProblemAsync(HttpStatusCode.BadRequest);
        await (await me.GetAsync("/sessions/calendar?month=2026-13")).AssertProblemAsync(HttpStatusCode.BadRequest);
        Assert.Equal(HttpStatusCode.OK, (await me.GetAsync("/sessions/calendar?month=2026-01")).StatusCode);
    }

    [Fact]
    public async Task Last_performance_returns_the_most_recent_finished_session_with_the_exercise()
    {
        var (me, _) = await factory.CreateUserAsync();
        await me.SyncAsync(BenchSession(Now.AddDays(-7)));
        var latest = await me.SyncAsync(Body(Now.AddDays(-2), Now.AddDays(-2).AddHours(1),
        [
            Line(Guid.NewGuid(), SeedData.Exercises.BenchPress, Set(Guid.NewGuid(), "Warmup", 12, Kg(40)), Set(Guid.NewGuid(), 6, Kg(95))),
            Line(Guid.NewGuid(), SeedData.Exercises.Squat, Set(Guid.NewGuid(), 5, Kg(120))),
        ]));
        await me.SyncAsync(Body(Now.AddMinutes(-30), null, [Line(Guid.NewGuid(), SeedData.Exercises.BenchPress, Set(Guid.NewGuid(), 1, Kg(200)))]));

        var response = await me.GetAsync($"/exercises/{SeedData.Exercises.BenchPress}/last-performance");
        var never = await me.GetAsync($"/exercises/{SeedData.Exercises.Deadlift}/last-performance");

        var last = (await response.Content.ReadFromJsonAsync<LastPerformanceResponse>(TestJson.Options))!;
        Assert.Equal((latest.Id, latest.StartedAt), (last.SessionId, last.StartedAt));
        Assert.Equal([(1, SetType.Warmup, 12, 40m), (2, SetType.Normal, 6, 95m)],
            last.Sets.Select(set => (set.Order, set.Type, set.Reps!.Value, set.Values.Single().Value)));
        Assert.Equal(HttpStatusCode.NoContent, never.StatusCode);
    }

    [Fact]
    public async Task Photo_is_replaced_and_deleting_the_session_cascades_and_removes_the_file()
    {
        var (me, _) = await factory.CreateUserAsync();
        var session = await me.SyncAsync(BenchSession(Now.AddHours(-3)));

        var first = await TestImages.UploadAsync(me, $"/sessions/{session.Id}/photo", TestImages.JpegWithExif(6, 3000, 2000), "fin.jpg", "image/jpeg");
        Assert.Equal(HttpStatusCode.OK, first.StatusCode);
        var firstPath = await PhotoPathAsync(session.Id);
        await TestImages.UploadAsync(me, $"/sessions/{session.Id}/photo", TestImages.Png(), "fin.png", "image/png");
        var secondPath = await PhotoPathAsync(session.Id);
        Assert.False(File.Exists(factory.StoredFile(firstPath)));
        Assert.EndsWith(secondPath, (await me.GetFromJsonAsync<SessionDetailResponse>($"/sessions/{session.Id}", TestJson.Options))!.PhotoUrl);

        var deleted = await me.DeleteAsync($"/sessions/{session.Id}");

        Assert.Equal(HttpStatusCode.NoContent, deleted.StatusCode);
        Assert.False(File.Exists(factory.StoredFile(secondPath)));
        await using var db = factory.CreateDbContext();
        Assert.False(await db.WorkoutSessions.AnyAsync(s => s.Id == session.Id));
        Assert.False(await db.SessionExercises.AnyAsync(line => line.WorkoutSessionId == session.Id));
        Assert.False(await db.Sets.AnyAsync(set => set.SessionExercise.WorkoutSessionId == session.Id));
        Assert.False(await db.Pictures.AnyAsync(picture => picture.WorkoutSessionId == session.Id));
        await (await me.GetAsync($"/sessions/{session.Id}")).AssertProblemAsync(HttpStatusCode.NotFound);
    }

    [Fact]
    public async Task Photo_of_someone_elses_session_is_404()
    {
        var (owner, _) = await factory.CreateUserAsync();
        var (stranger, _) = await factory.CreateUserAsync();
        var session = await owner.SyncAsync(BenchSession(Now.AddHours(-3)));

        var response = await TestImages.UploadAsync(stranger, $"/sessions/{session.Id}/photo", TestImages.Png(), "a.png", "image/png");

        await response.AssertProblemAsync(HttpStatusCode.NotFound);
    }

    [Theory]
    [InlineData("America/New_York", HttpStatusCode.OK)]
    [InlineData("UTC", HttpStatusCode.OK)]
    [InlineData("Mars/Olympus_Mons", HttpStatusCode.BadRequest)]
    [InlineData("Romance Standard Time", HttpStatusCode.BadRequest)] // identifiant Windows, pas IANA
    public async Task Time_zone_is_validated_and_returned_by_get_me(string timeZone, HttpStatusCode expected)
    {
        var (me, _) = await factory.CreateUserAsync();
        Assert.Equal("Europe/Paris", (await me.GetFromJsonAsync<MeResponse>("/me", TestJson.Options))!.TimeZone);

        var response = await me.PatchAsJsonAsync("/me", new { timeZone });

        if (expected == HttpStatusCode.OK)
        {
            Assert.Equal(timeZone, (await response.Content.ReadFromJsonAsync<MeResponse>(TestJson.Options))!.TimeZone);
        }
        else
        {
            await response.AssertProblemAsync(HttpStatusCode.BadRequest, "invalid_time_zone");
        }
    }

    private async Task<string> PhotoPathAsync(Guid sessionId)
    {
        await using var db = factory.CreateDbContext();
        return await db.Pictures.Where(picture => picture.WorkoutSessionId == sessionId).Select(picture => picture.Path).SingleAsync();
    }
}
