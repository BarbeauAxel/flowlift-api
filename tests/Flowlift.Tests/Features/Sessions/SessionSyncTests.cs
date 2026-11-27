using System.Net;
using System.Net.Http.Json;
using Flowlift.Api.Data.Seed;
using Flowlift.Api.Features.Sessions;
using Flowlift.Tests.Data;
using Flowlift.Tests.Features.Exercises;
using Flowlift.Tests.Features.Workouts;
using Microsoft.AspNetCore.TestHost;
using Microsoft.EntityFrameworkCore;
using Microsoft.EntityFrameworkCore.Diagnostics;
using Microsoft.Extensions.DependencyInjection;
using Microsoft.Extensions.DependencyInjection.Extensions;
using Microsoft.Extensions.Time.Testing;
using static Flowlift.Tests.Features.Sessions.SessionApi;

namespace Flowlift.Tests.Features.Sessions;

[Collection(IntegrationCollection.Name)]
public sealed class SessionSyncTests(FlowliftApiFactory factory)
{
    private static readonly DateTimeOffset Start = FlowliftApiFactory.FixedNow.AddHours(-2);

    [Fact]
    public async Task Create_returns_201_with_the_full_session()
    {
        var (me, _) = await factory.CreateUserAsync();
        var id = Guid.NewGuid();
        var (bench, plank) = (Guid.NewGuid(), Guid.NewGuid());
        var (s1, s2, s3) = (Guid.NewGuid(), Guid.NewGuid(), Guid.NewGuid());

        var response = await me.PutSessionAsync(id, Body(Start, Start.AddMinutes(75),
        [
            Line(bench, SeedData.Exercises.BenchPress, Set(s1, "Warmup", 10, Kg(40)), Set(s2, 8, Kg(90))),
            Line(plank, SeedData.Exercises.Plank, Set(s3, null, Value(SeedData.Metrics.Duration, 60))),
        ], feedback: "  Bonne séance  "));

        var session = await response.ReadSessionAsync(HttpStatusCode.Created);
        Assert.Equal($"/sessions/{id}", response.Headers.Location?.OriginalString);
        Assert.Equal((id, "Séance libre", (Guid?)null), (session.Id, session.Name, session.WorkoutId));
        Assert.Equal((4500L, "Bonne séance", (decimal?)null), (session.DurationSeconds!.Value, session.Feedback, session.Score));
        Assert.Equal([bench, plank], session.Exercises.Select(line => line.Id));
        Assert.Equal([1, 2], session.Exercises.Select(line => line.Order));
        Assert.Equal([s1, s2], session.Exercises[0].Sets.Select(set => set.Id));
        Assert.Equal(SetType.Warmup, session.Exercises[0].Sets[0].Type);
        Assert.Equal(720m, session.Exercises[0].VolumeKg); // 8 × 90, échauffement exclu
        Assert.Equal(0m, session.Exercises[1].VolumeKg);
        Assert.Equal(720m, session.VolumeKg);
        Assert.Equal(60m, session.Exercises[1].Sets[0].Values.Single().Value);
        Assert.Equal("duration", session.Exercises[1].Exercise.Metrics.Single().Key);
    }

    [Fact]
    public async Task Resending_the_same_body_writes_nothing()
    {
        var clock = new FakeTimeProvider(FlowliftApiFactory.FixedNow);
        var counter = new SqlCommandCounter();
        await using var host = factory.WithWebHostBuilder(builder => builder.ConfigureTestServices(services =>
        {
            services.RemoveAll<TimeProvider>();
            services.AddSingleton<TimeProvider>(clock);
            services.AddSingleton<IInterceptor>(counter);
        }));
        using var me = await host.RegisteredClientAsync();
        var tag = await ExerciseWriteTests.CreateTagAsync(me, $"Perso {TestData.Unique()}");
        var id = Guid.NewGuid();
        var body = Body(Start, Start.AddHours(1),
        [
            Line(Guid.NewGuid(), SeedData.Exercises.BenchPress, [tag.Id], Set(Guid.NewGuid(), 10, Kg(80.5m)), Set(Guid.NewGuid(), "Drop", 6, Kg(60))),
            Line(Guid.NewGuid(), SeedData.Exercises.PullUp, Set(Guid.NewGuid(), 12)),
        ], tagIds: [SeedData.Tags.Back, tag.Id], feedback: "RAS");
        await me.SyncAsync(body, id);
        var before = await SnapshotAsync(id);

        clock.Advance(TimeSpan.FromMinutes(10)); // une réécriture changerait UpdatedAt (jeton encore valide)
        counter.Reset();
        var again = await me.PutSessionAsync(id, body);

        Assert.Equal(HttpStatusCode.OK, again.StatusCode);
        Assert.Equal(0, counter.Writes);
        Assert.Equal(before, await SnapshotAsync(id));
    }

    [Fact]
    public async Task Replace_adds_removes_reorders_and_moves_lines_and_sets()
    {
        var (me, _) = await factory.CreateUserAsync();
        var id = Guid.NewGuid();
        var (bench, squat, deadlift) = (Guid.NewGuid(), Guid.NewGuid(), Guid.NewGuid());
        var (b1, b2, s1, s2) = (Guid.NewGuid(), Guid.NewGuid(), Guid.NewGuid(), Guid.NewGuid());
        await me.SyncAsync(Body(Start, null,
        [
            Line(bench, SeedData.Exercises.BenchPress, Set(b1, 10, Kg(80)), Set(b2, 8, Kg(85))),
            Line(squat, SeedData.Exercises.Squat, Set(s1, 5, Kg(120)), Set(s2, 5, Kg(120))),
        ]), id);

        // Squat devient premier, sa 2e série disparaît, b2 passe sur le squat, le bench disparaît, soulevé de terre ajouté.
        var newSet = Guid.NewGuid();
        var replaced = await (await me.PutSessionAsync(id, Body(Start, Start.AddMinutes(50),
        [
            Line(squat, SeedData.Exercises.Squat, Set(b2, 5, Kg(130)), Set(s1, 5, Kg(125))),
            Line(deadlift, SeedData.Exercises.Deadlift, Set(newSet, 3, Kg(180))),
        ]))).ReadSessionAsync();

        Assert.Equal([squat, deadlift], replaced.Exercises.Select(line => line.Id));
        Assert.Equal([b2, s1], replaced.Exercises[0].Sets.Select(set => set.Id));
        Assert.Equal([1, 2], replaced.Exercises[0].Sets.Select(set => set.Order));
        Assert.Equal(130m, replaced.Exercises[0].Sets[0].Values.Single().Value);
        Assert.Equal(newSet, replaced.Exercises[1].Sets.Single().Id);
        Assert.Equal(650m + 625m + 540m, replaced.VolumeKg);

        await using var db = factory.CreateDbContext();
        Assert.False(await db.SessionExercises.AnyAsync(line => line.Id == bench));
        Assert.False(await db.Sets.AnyAsync(set => set.Id == b1 || set.Id == s2));
        Assert.Equal(3, await db.Sets.CountAsync(set => set.SessionExercise.WorkoutSessionId == id));
    }

    [Fact]
    public async Task Session_of_another_user_is_404()
    {
        var (owner, _) = await factory.CreateUserAsync();
        var (stranger, _) = await factory.CreateUserAsync();
        var id = Guid.NewGuid();
        await owner.SyncAsync(BenchSession(Start), id);

        await (await stranger.PutSessionAsync(id, BenchSession(Start))).AssertProblemAsync(HttpStatusCode.NotFound, "session_not_found");
        await (await stranger.GetAsync($"/sessions/{id}")).AssertProblemAsync(HttpStatusCode.NotFound);
        await (await stranger.DeleteAsync($"/sessions/{id}")).AssertProblemAsync(HttpStatusCode.NotFound);
    }

    [Fact]
    public async Task Line_or_set_id_used_by_another_session_returns_409()
    {
        var (me, _) = await factory.CreateUserAsync();
        var (other, _) = await factory.CreateUserAsync();
        var (lineId, setId) = (Guid.NewGuid(), Guid.NewGuid());
        await other.SyncAsync(Body(Start, null, [Line(lineId, SeedData.Exercises.BenchPress, Set(setId, 5, Kg(50)))]));

        var sameLine = await me.PutSessionAsync(Guid.NewGuid(), Body(Start, null, [Line(lineId, SeedData.Exercises.BenchPress)]));
        var sameSet = await me.PutSessionAsync(Guid.NewGuid(), Body(Start, null, [Line(Guid.NewGuid(), SeedData.Exercises.BenchPress, Set(setId, 5, Kg(50)))]));

        await sameLine.AssertProblemAsync(HttpStatusCode.Conflict, "id_conflict");
        await sameSet.AssertProblemAsync(HttpStatusCode.Conflict, "id_conflict");
    }

    [Fact]
    public async Task Session_in_progress_then_finished_with_workout_name_by_default()
    {
        var (me, _) = await factory.CreateUserAsync();
        var workout = await me.CreateWorkoutAsync($"Push {TestData.Unique()}");
        var id = Guid.NewGuid();
        var lines = new[] { Line(Guid.NewGuid(), SeedData.Exercises.BenchPress, Set(Guid.NewGuid(), 10, Kg(70))) };

        var inProgress = await me.SyncAsync(Body(Start, null, lines, workoutId: workout.Id), id);
        Assert.Equal((workout.Name, workout.Id, (long?)null), (inProgress.Name, inProgress.WorkoutId, inProgress.DurationSeconds));
        Assert.Contains((await me.ListSessionsAsync("status=inProgress")).Items, item => item.Id == id);
        Assert.DoesNotContain((await me.ListSessionsAsync("")).Items, item => item.Id == id);

        var finished = await (await me.PutSessionAsync(id, Body(Start, Start.AddMinutes(45), lines, workoutId: workout.Id))).ReadSessionAsync();
        Assert.Equal(2700, finished.DurationSeconds);
        Assert.Contains((await me.ListSessionsAsync("")).Items, item => item.Id == id);
    }

    [Fact]
    public async Task Offset_dates_are_stored_in_utc_and_score_is_ignored()
    {
        var (me, _) = await factory.CreateUserAsync();
        var id = Guid.NewGuid();

        var response = await me.PutAsJsonAsync($"/sessions/{id}", new
        {
            startedAt = "2026-01-14T18:00:00+01:00",
            endedAt = "2026-01-14T19:10:00+01:00",
            score = 99.5,
            exercises = Array.Empty<object>(),
        });

        var session = await response.ReadSessionAsync(HttpStatusCode.Created);
        Assert.Equal(new DateTimeOffset(2026, 1, 14, 17, 0, 0, TimeSpan.Zero), session.StartedAt);
        Assert.Equal(TimeSpan.Zero, session.StartedAt.Offset);
        Assert.Null(session.Score);
        await using var db = factory.CreateDbContext();
        var stored = await db.WorkoutSessions.SingleAsync(s => s.Id == id);
        Assert.Equal(new DateTimeOffset(2026, 1, 14, 18, 10, 0, TimeSpan.Zero), stored.EndedAt); // 19 h 10 à Paris
        Assert.Equal(TimeSpan.Zero, stored.EndedAt!.Value.Offset);
        Assert.Null(stored.Score);
    }

    [Fact]
    public async Task Value_with_a_metric_the_exercise_does_not_measure_returns_400()
    {
        var (me, _) = await factory.CreateUserAsync();

        var response = await me.PutSessionAsync(Guid.NewGuid(), Body(Start, null,
            [Line(Guid.NewGuid(), SeedData.Exercises.Plank, Set(Guid.NewGuid(), null, Kg(20)))]));

        await response.AssertProblemAsync(HttpStatusCode.BadRequest, "invalid_metric");
    }

    [Theory]
    [InlineData("weight", 1000.5)]
    [InlineData("weight", -1)]
    [InlineData("duration", 86401)]
    public async Task Value_out_of_bounds_returns_400(string metric, double value)
    {
        var (me, _) = await factory.CreateUserAsync();
        var (exerciseId, metricId) = metric == "weight"
            ? (SeedData.Exercises.BenchPress, SeedData.Metrics.Weight)
            : (SeedData.Exercises.Plank, SeedData.Metrics.Duration);

        var response = await me.PutSessionAsync(Guid.NewGuid(), Body(Start, null,
            [Line(Guid.NewGuid(), exerciseId, Set(Guid.NewGuid(), 1, Value(metricId, (decimal)value)))]));

        await response.AssertProblemAsync(HttpStatusCode.BadRequest, "value_out_of_range");
    }

    [Fact]
    public async Task Invalid_dates_reps_and_duplicate_metrics_return_400()
    {
        var (me, _) = await factory.CreateUserAsync();
        var now = FlowliftApiFactory.FixedNow;
        object Bench(params object[] sets) => Line(Guid.NewGuid(), SeedData.Exercises.BenchPress, sets);

        var bodies = new[]
        {
            Body(now.AddHours(1), null, []),                                  // début dans le futur
            Body(Start, Start.AddMinutes(-1), []),                            // fin avant le début
            Body(now.AddHours(-30), now.AddHours(-5), []),                    // plus de 24 h
            Body(Start, null, [Bench(Set(Guid.NewGuid(), 1001, Kg(10)))]),    // reps hors bornes
            Body(Start, null, [Bench(Set(Guid.NewGuid(), 5, Kg(10), Kg(20)))]), // deux valeurs pour une métrique
            Body(Start, null, Enumerable.Range(0, 51).Select(_ => Bench()).ToArray()), // plus de 50 exercices
        };

        foreach (var body in bodies)
        {
            await (await me.PutSessionAsync(Guid.NewGuid(), body)).AssertProblemAsync(HttpStatusCode.BadRequest);
        }
    }

    [Fact]
    public async Task Deleted_exercise_is_refused_in_a_new_session_but_kept_in_an_existing_one()
    {
        var (me, _) = await factory.CreateUserAsync();
        var exercise = await me.CreateExerciseAsync($"Bientôt supprimé {TestData.Unique()}");
        var id = Guid.NewGuid();
        var lineId = Guid.NewGuid();
        await me.SyncAsync(Body(Start, null, [Line(lineId, exercise.Id, Set(Guid.NewGuid(), 10, Kg(30)))]), id);
        await me.DeleteAsync($"/exercises/{exercise.Id}");

        var fresh = await me.PutSessionAsync(Guid.NewGuid(), Body(Start, null, [Line(Guid.NewGuid(), exercise.Id)]));
        var correction = await me.PutSessionAsync(id, Body(Start, Start.AddMinutes(30), [Line(lineId, exercise.Id, Set(Guid.NewGuid(), 12, Kg(32.5m)))]));

        await fresh.AssertProblemAsync(HttpStatusCode.BadRequest, "invalid_exercises");
        var corrected = await correction.ReadSessionAsync();
        Assert.True(corrected.Exercises.Single().Exercise.IsDeleted);
        Assert.Equal(390m, corrected.VolumeKg);
    }

    [Fact]
    public async Task Tags_must_be_visible_and_deleted_workout_is_kept_only_if_already_set()
    {
        var (me, _) = await factory.CreateUserAsync();
        var (other, _) = await factory.CreateUserAsync();
        var foreignTag = await ExerciseWriteTests.CreateTagAsync(other, $"Autre {TestData.Unique()}");
        var workout = await me.CreateWorkoutAsync($"Programme {TestData.Unique()}");
        var id = Guid.NewGuid();
        await me.SyncAsync(Body(Start, null, [], workoutId: workout.Id), id);
        await me.DeleteAsync($"/workouts/{workout.Id}");

        var withForeignTag = await me.PutSessionAsync(Guid.NewGuid(), Body(Start, null, [], tagIds: [foreignTag.Id]));
        var newWithDeletedWorkout = await me.PutSessionAsync(Guid.NewGuid(), Body(Start, null, [], workoutId: workout.Id));
        var existingWithDeletedWorkout = await me.PutSessionAsync(id, Body(Start, Start.AddMinutes(20), [], workoutId: workout.Id));

        await withForeignTag.AssertProblemAsync(HttpStatusCode.BadRequest, "invalid_tags");
        await newWithDeletedWorkout.AssertProblemAsync(HttpStatusCode.BadRequest, "invalid_workout");
        Assert.Equal(workout.Name, (await existingWithDeletedWorkout.ReadSessionAsync()).Name);
    }

    [Fact]
    public async Task Synced_session_feeds_me_stats_and_workout_last_session()
    {
        var (me, _) = await factory.CreateUserAsync();
        var workout = await me.CreateWorkoutAsync($"Cohérence {TestData.Unique()}");

        var session = await me.SyncAsync(BenchSession(Start, workout.Id));

        var stats = await me.GetFromJsonAsync<Flowlift.Api.Features.Users.MeStatsResponse>("/me/stats");
        var detail = await me.GetWorkoutAsync(workout.Id);
        Assert.Equal(new Flowlift.Api.Features.Users.MeStatsResponse(1, 3600, 1640m), stats);
        Assert.Equal((session.Id, 1640m, 3600L), (detail.LastSession!.Id, detail.LastSession.VolumeKg, detail.LastSession.DurationSeconds));
        Assert.Equal(session.VolumeKg, detail.LastSession.VolumeKg);
    }

    /// <summary>Photographie de la séance et de ses lignes, horodatages compris.</summary>
    private async Task<List<string>> SnapshotAsync(Guid id)
    {
        await using var db = factory.CreateDbContext();
        var rows = new List<string>();
        rows.AddRange(await db.WorkoutSessions.Where(s => s.Id == id)
            .Select(s => $"session|{s.Name}|{s.StartedAt:O}|{s.EndedAt:O}|{s.Feedback}|{s.UpdatedAt:O}|{string.Join(",", s.Tags.OrderBy(t => t.Id).Select(t => t.Id))}")
            .ToListAsync());
        rows.AddRange(await db.SessionExercises.Where(l => l.WorkoutSessionId == id)
            .Select(l => $"line|{l.Id}|{l.Order}|{l.ExerciseId}|{l.UpdatedAt:O}|{string.Join(",", l.Tags.OrderBy(t => t.Id).Select(t => t.Id))}")
            .ToListAsync());
        rows.AddRange(await db.Sets.Where(s => s.SessionExercise.WorkoutSessionId == id)
            .Select(s => $"set|{s.Id}|{s.Order}|{s.Type}|{s.Reps}|{s.UpdatedAt:O}|{string.Join(",", s.Values.OrderBy(v => v.MetricId).Select(v => v.Value))}")
            .ToListAsync());
        rows.Sort(StringComparer.Ordinal);
        return rows;
    }
}
