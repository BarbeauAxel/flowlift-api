using System.Net;
using Flowlift.Api.Data.Seed;
using Flowlift.Api.Features.Sessions;
using Flowlift.Api.Features.Workouts;
using Flowlift.Tests.Data;
using Flowlift.Tests.Features.Exercises;
using Microsoft.EntityFrameworkCore;
using static Flowlift.Tests.Features.Workouts.WorkoutApi;

namespace Flowlift.Tests.Features.Workouts;

/// <summary>PUT (lignes), durée estimée, dernière séance, fork, likes.</summary>
[Collection(IntegrationCollection.Name)]
public sealed class WorkoutContentTests(FlowliftApiFactory factory)
{
    [Fact]
    public async Task Put_keeps_removes_creates_and_reorders_lines()
    {
        var (me, _) = await factory.CreateUserAsync();
        var workout = await me.CreateWorkoutAsync($"Lignes {TestData.Unique()}",
            [Line(SeedData.Exercises.BenchPress, 4, 8), Line(SeedData.Exercises.Squat, 5, 5), Line(SeedData.Exercises.Deadlift, 3, 3)]);
        var bench = workout.Exercises[0];
        var deadlift = workout.Exercises[2];

        var response = await me.PutWorkoutAsync(workout.Id, "Lignes v2",
            [Line(SeedData.Exercises.Deadlift, 2, 2, id: deadlift.Id), Line(SeedData.Exercises.LegPress, 3, 15), Line(SeedData.Exercises.BenchPress, 4, 8, id: bench.Id)]);

        var updated = await response.ReadWorkoutAsync();
        Assert.Equal("Lignes v2", updated.Name);
        Assert.Equal([1, 2, 3], updated.Exercises.Select(line => line.Order));
        Assert.Equal(deadlift.Id, updated.Exercises[0].Id);
        Assert.Equal(2, updated.Exercises[0].TargetSets);
        Assert.Equal(SeedData.Exercises.LegPress, updated.Exercises[1].Exercise.Id);
        Assert.DoesNotContain(updated.Exercises[1].Id, workout.Exercises.Select(line => line.Id));
        Assert.Equal(bench.Id, updated.Exercises[2].Id);

        await using var db = factory.CreateDbContext();
        Assert.Equal(3, await db.WorkoutExercises.CountAsync(line => line.WorkoutId == workout.Id));
        Assert.False(await db.WorkoutExercises.AnyAsync(line => line.Id == workout.Exercises[1].Id)); // squat supprimé
    }

    [Fact]
    public async Task Put_with_a_line_of_another_workout_returns_400()
    {
        var (me, _) = await factory.CreateUserAsync();
        var first = await me.CreateWorkoutAsync($"A {TestData.Unique()}");
        var second = await me.CreateWorkoutAsync($"B {TestData.Unique()}");

        var response = await me.PutWorkoutAsync(second.Id, "B", [Line(SeedData.Exercises.Squat, id: first.Exercises[0].Id)]);

        await response.AssertProblemAsync(HttpStatusCode.BadRequest, "invalid_workout_line");
    }

    [Fact]
    public async Task Estimated_duration_from_targets_uses_defaults_and_rounds_to_the_minute()
    {
        var (me, _) = await factory.CreateUserAsync();

        // 4 × (8 × 4 s + 120 s) = 608 s ; défauts 3 × (10 × 4 s + 90 s) = 390 s ; 998 s → 17 min.
        var workout = await me.CreateWorkoutAsync($"Estimation {TestData.Unique()}",
            [Line(SeedData.Exercises.BenchPress, 4, 8, 120), Line(SeedData.Exercises.Squat)]);

        Assert.Equal((1020, EstimationSources.Targets), (workout.EstimatedDurationSeconds, workout.EstimationSource));
        var item = Assert.Single((await me.ListWorkoutsAsync($"search={Uri.EscapeDataString(workout.Name)}")).Items);
        Assert.Equal((1020, EstimationSources.Targets, 2), (item.EstimatedDurationSeconds, item.EstimationSource, item.ExercisesCount));
    }

    [Fact]
    public async Task Estimated_duration_from_history_averages_my_last_3_finished_sessions_and_last_session_has_its_volume()
    {
        var (me, auth) = await factory.CreateUserAsync();
        var (other, otherAuth) = await factory.CreateUserAsync();
        var workout = await me.CreateWorkoutAsync($"Historique {TestData.Unique()}", isPublic: true);
        var now = FlowliftApiFactory.FixedNow;

        await using (var db = factory.CreateDbContext())
        {
            db.WorkoutSessions.AddRange(
                Session(auth.User.Id, workout.Id, now.AddDays(-10), TimeSpan.FromMinutes(120)), // trop ancienne
                Session(auth.User.Id, workout.Id, now.AddDays(-3), TimeSpan.FromMinutes(40)),
                Session(auth.User.Id, workout.Id, now.AddDays(-2), TimeSpan.FromMinutes(50)),
                Session(auth.User.Id, workout.Id, now.AddDays(-1), TimeSpan.FromMinutes(60),
                    (SetType.Warmup, 10, 50m), (SetType.Normal, 10, 100m), (SetType.Drop, 5, 60m)),
                Session(auth.User.Id, workout.Id, now.AddHours(-1), duration: null),                    // en cours
                Session(otherAuth.User.Id, workout.Id, now.AddHours(-5), TimeSpan.FromMinutes(5)));      // un autre
            await db.SaveChangesAsync();
        }

        var detail = await me.GetWorkoutAsync(workout.Id);
        var forOther = await other.GetWorkoutAsync(workout.Id);

        Assert.Equal((3000, EstimationSources.History), (detail.EstimatedDurationSeconds, detail.EstimationSource)); // (40+50+60)/3 min
        Assert.Equal(now.AddDays(-1), detail.LastSession!.StartedAt);
        Assert.Equal(3600, detail.LastSession.DurationSeconds);
        Assert.Equal(1300m, detail.LastSession.VolumeKg); // 10×100 + 5×60, échauffement exclu
        Assert.Equal((300, EstimationSources.History), (forOther.EstimatedDurationSeconds, forOther.EstimationSource));
        Assert.Equal(0m, forOther.LastSession!.VolumeKg);
    }

    [Fact]
    public async Task Last_session_is_null_without_finished_session()
    {
        var (me, _) = await factory.CreateUserAsync();

        var workout = await me.CreateWorkoutAsync($"Jamais fait {TestData.Unique()}");

        Assert.Null(workout.LastSession);
    }

    [Fact]
    public async Task Fork_of_a_global_workout_is_a_private_copy_with_origin()
    {
        var (me, auth) = await factory.CreateUserAsync();
        var source = await me.GetWorkoutAsync(SeedData.Workouts.ChestTriceps);

        var copy = await (await me.PostAsync($"/workouts/{source.Id}/fork", null)).ReadWorkoutAsync(HttpStatusCode.Created);

        Assert.NotEqual(source.Id, copy.Id);
        Assert.Equal(source.Name, copy.Name);
        Assert.Equal((false, false, true), (copy.IsPublic, copy.IsGlobal, copy.IsMine));
        Assert.Equal(auth.User.Id, copy.CreatedBy!.Id);
        Assert.Equal(new WorkoutOrigin(source.Id, source.Name), copy.ForkedFrom);
        Assert.Equal(
            source.Exercises.Select(line => (line.Exercise.Id, line.TargetSets, line.TargetReps, line.RestTimeSeconds)),
            copy.Exercises.Select(line => (line.Exercise.Id, line.TargetSets, line.TargetReps, line.RestTimeSeconds)));
        Assert.Equal(source.Tags.Select(tag => tag.Id), copy.Tags.Select(tag => tag.Id));
    }

    [Fact]
    public async Task Fork_of_a_public_workout_drops_hidden_tags_and_deleted_exercises()
    {
        var (author, _) = await factory.CreateUserAsync();
        var (me, _) = await factory.CreateUserAsync();
        var authorTag = await ExerciseWriteTests.CreateTagAsync(author, $"Perso auteur {TestData.Unique()}");
        var doomed = await author.CreateExerciseAsync($"Supprimé {TestData.Unique()}", isPublic: true);
        var source = await author.CreateWorkoutAsync($"Public {TestData.Unique()}",
            [Line(SeedData.Exercises.Squat, 5, 5), Line(doomed.Id), Line(SeedData.Exercises.Deadlift, 3, 3)],
            isPublic: true, tagIds: [SeedData.Tags.Quadriceps, authorTag.Id]);
        await author.DeleteAsync($"/exercises/{doomed.Id}");

        var copy = await (await me.PostAsync($"/workouts/{source.Id}/fork", null)).ReadWorkoutAsync(HttpStatusCode.Created);

        Assert.Equal([SeedData.Tags.Quadriceps], copy.Tags.Select(tag => tag.Id));
        Assert.Equal([SeedData.Exercises.Squat, SeedData.Exercises.Deadlift], copy.Exercises.Select(line => line.Exercise.Id));
        Assert.Equal([1, 2], copy.Exercises.Select(line => line.Order));
        Assert.DoesNotContain(authorTag.Id, (await me.GetWorkoutAsync(source.Id)).Tags.Select(tag => tag.Id)); // jamais visible
    }

    [Fact]
    public async Task Twenty_parallel_likes_count_exactly_twenty()
    {
        var (owner, _) = await factory.CreateUserAsync();
        var workout = await owner.CreateWorkoutAsync($"Populaire {TestData.Unique()}", isPublic: true);
        var likers = new List<HttpClient>();
        for (var i = 0; i < 20; i++)
        {
            likers.Add(await factory.CreateAuthenticatedClientAsync());
        }

        var responses = await Task.WhenAll(likers.Concat(likers).Select(client => client.PutAsync($"/workouts/{workout.Id}/like", null)));

        Assert.All(responses, response => Assert.Equal(HttpStatusCode.NoContent, response.StatusCode));
        var liked = await likers[0].GetWorkoutAsync(workout.Id);
        Assert.Equal((20, true), (liked.LikesCount, liked.LikedByMe));

        await Task.WhenAll(likers.Select(client => client.DeleteAsync($"/workouts/{workout.Id}/like")));
        Assert.Equal(HttpStatusCode.NoContent, (await likers[0].DeleteAsync($"/workouts/{workout.Id}/like")).StatusCode);
        Assert.Equal(0, (await owner.GetWorkoutAsync(workout.Id)).LikesCount);
    }
}
