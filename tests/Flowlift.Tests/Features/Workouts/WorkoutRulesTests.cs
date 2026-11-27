using System.Net;
using System.Net.Http.Json;
using Flowlift.Api.Data.Seed;
using Flowlift.Tests.Data;
using Flowlift.Tests.Features.Exercises;
using Microsoft.EntityFrameworkCore;
using static Flowlift.Tests.Features.Workouts.WorkoutApi;

namespace Flowlift.Tests.Features.Workouts;

/// <summary>Visibilité, droits, contenu d'un programme public ou global, exercices supprimés.</summary>
[Collection(IntegrationCollection.Name)]
public sealed class WorkoutRulesTests(FlowliftApiFactory factory)
{
    [Fact]
    public async Task Someone_elses_private_workout_is_404_everywhere()
    {
        var (owner, _) = await factory.CreateUserAsync();
        var (stranger, _) = await factory.CreateUserAsync();
        var workout = await owner.CreateWorkoutAsync($"Privé {TestData.Unique()}");
        var url = $"/workouts/{workout.Id}";

        await (await stranger.GetAsync(url)).AssertProblemAsync(HttpStatusCode.NotFound, "workout_not_found");
        await (await stranger.PutWorkoutAsync(workout.Id, "Volé", DefaultLines)).AssertProblemAsync(HttpStatusCode.NotFound);
        await (await stranger.DeleteAsync(url)).AssertProblemAsync(HttpStatusCode.NotFound);
        await (await stranger.PutAsync($"{url}/like", null)).AssertProblemAsync(HttpStatusCode.NotFound);
        await (await stranger.PostAsync($"{url}/fork", null)).AssertProblemAsync(HttpStatusCode.NotFound);
    }

    [Fact]
    public async Task Global_and_public_workouts_are_visible_but_only_editable_with_rights()
    {
        var (owner, ownerAuth) = await factory.CreateUserAsync();
        var (reader, _) = await factory.CreateUserAsync();
        var (admin, _) = await factory.CreateAdminAsync();
        var shared = await owner.CreateWorkoutAsync($"Public {TestData.Unique()}", isPublic: true);

        var global = await reader.GetWorkoutAsync(SeedData.Workouts.Legs);
        var visible = await reader.GetWorkoutAsync(shared.Id);

        Assert.True(global.IsGlobal);
        Assert.Null(global.CreatedBy);
        Assert.Equal(ownerAuth.User.Id, visible.CreatedBy!.Id);
        await (await reader.PutWorkoutAsync(shared.Id, "Volé", DefaultLines, isPublic: true)).AssertProblemAsync(HttpStatusCode.Forbidden, "workout_forbidden");

        var globalLines = new[] { Line(SeedData.Exercises.Squat) };
        await (await reader.PutWorkoutAsync(SeedData.Workouts.Legs, "Volé", globalLines, isPublic: true)).AssertProblemAsync(HttpStatusCode.Forbidden);
        var created = await admin.CreateWorkoutAsync($"Officiel {TestData.Unique()}", globalLines, isGlobal: true, tagIds: [SeedData.Tags.Quadriceps]);
        Assert.Equal((true, true), (created.IsGlobal, created.IsPublic));
        Assert.Null(created.CreatedBy);
        Assert.Equal(HttpStatusCode.OK, (await admin.PutWorkoutAsync(created.Id, "Renommé", globalLines, isPublic: true)).StatusCode);
    }

    [Fact]
    public async Task Global_workout_requires_the_permission_global_exercises_and_global_tags()
    {
        var (user, _) = await factory.CreateUserAsync();
        var (admin, _) = await factory.CreateAdminAsync();
        var publicExercise = await admin.CreateExerciseAsync($"Public admin {TestData.Unique()}", isPublic: true);
        var privateTag = await ExerciseWriteTests.CreateTagAsync(admin, $"Perso {TestData.Unique()}");

        await (await user.PostWorkoutAsync("Officiel", isGlobal: true)).AssertProblemAsync(HttpStatusCode.Forbidden, "global_forbidden");
        await (await admin.PostWorkoutAsync("Officiel", [Line(publicExercise.Id)], isGlobal: true))
            .AssertProblemAsync(HttpStatusCode.Conflict, "workout_has_non_global_exercises");
        await (await admin.PostWorkoutAsync("Officiel", isGlobal: true, tagIds: [privateTag.Id]))
            .AssertProblemAsync(HttpStatusCode.BadRequest, "invalid_tags");
    }

    [Fact]
    public async Task Private_exercise_in_a_public_workout_returns_409_on_create_update_and_publish()
    {
        var (me, _) = await factory.CreateUserAsync();
        var privateExercise = await me.CreateExerciseAsync($"Privé {TestData.Unique()}");
        var withPrivate = new[] { Line(SeedData.Exercises.Squat), Line(privateExercise.Id) };

        var create = await me.PostWorkoutAsync("Public", withPrivate, isPublic: true);
        var problem = await create.AssertProblemAsync(HttpStatusCode.Conflict, "workout_has_private_exercises");
        Assert.Equal(privateExercise.Id, Assert.Single(problem.GetProperty("exercises").EnumerateArray()).GetProperty("id").GetGuid());

        var publicWorkout = await me.CreateWorkoutAsync($"Public {TestData.Unique()}", isPublic: true);
        await (await me.PutWorkoutAsync(publicWorkout.Id, "Public", withPrivate, isPublic: true))
            .AssertProblemAsync(HttpStatusCode.Conflict, "workout_has_private_exercises");

        var privateWorkout = await me.CreateWorkoutAsync($"Privé {TestData.Unique()}", withPrivate);
        var keepLines = privateWorkout.Exercises.Select(line => Line(line.Exercise.Id, id: line.Id)).ToArray();
        await (await me.PutWorkoutAsync(privateWorkout.Id, "Publié", keepLines, isPublic: true))
            .AssertProblemAsync(HttpStatusCode.Conflict, "workout_has_private_exercises");
    }

    [Fact]
    public async Task Deleted_exercise_cannot_be_added_but_is_kept_by_id_and_flagged()
    {
        var (me, _) = await factory.CreateUserAsync();
        var exercise = await me.CreateExerciseAsync($"Bientôt supprimé {TestData.Unique()}");
        var workout = await me.CreateWorkoutAsync($"Programme {TestData.Unique()}", [Line(SeedData.Exercises.Squat), Line(exercise.Id, 3, 12)]);
        await me.DeleteAsync($"/exercises/{exercise.Id}");

        var add = await me.PostWorkoutAsync("Nouveau", [Line(exercise.Id)]);
        await add.AssertProblemAsync(HttpStatusCode.BadRequest, "invalid_exercises");

        var detail = await me.GetWorkoutAsync(workout.Id);
        var deletedLine = detail.Exercises.Single(line => line.Exercise.Id == exercise.Id);
        Assert.True(deletedLine.Exercise.IsDeleted);
        Assert.Equal(2, detail.ExercisesCount);
        Assert.Equal(2, (await me.ListWorkoutsAsync($"search={Uri.EscapeDataString(workout.Name)}")).Items.Single().ExercisesCount);

        var recreate = await me.PutWorkoutAsync(workout.Id, workout.Name, [Line(SeedData.Exercises.Squat), Line(exercise.Id)]);
        await recreate.AssertProblemAsync(HttpStatusCode.BadRequest, "invalid_exercises");

        var keep = await me.PutWorkoutAsync(workout.Id, "Renommé", [Line(exercise.Id, 5, 5, id: deletedLine.Id), Line(SeedData.Exercises.Deadlift)]);
        var kept = await keep.ReadWorkoutAsync();
        Assert.Equal(deletedLine.Id, kept.Exercises[0].Id);
        Assert.True(kept.Exercises[0].Exercise.IsDeleted);
        Assert.Equal(5, kept.Exercises[0].TargetSets);
    }

    [Fact]
    public async Task Exercise_used_by_others_cannot_become_private_but_stays_loaded_if_data_says_so()
    {
        var (author, _) = await factory.CreateUserAsync();
        var (me, _) = await factory.CreateUserAsync();
        var exercise = await author.CreateExerciseAsync($"Partagé {TestData.Unique()}", isPublic: true);
        var workout = await me.CreateWorkoutAsync($"Avec partagé {TestData.Unique()}", [Line(exercise.Id)]);

        var response = await author.PatchAsJsonAsync($"/exercises/{exercise.Id}", new { isPublic = false });
        await response.AssertProblemAsync(HttpStatusCode.Conflict, "exercise_used_by_others");

        // Données antérieures à cette règle : l'exercice privé reste chargé dans le programme.
        await using (var db = factory.CreateDbContext())
        {
            await db.Exercises.Where(e => e.Id == exercise.Id).ExecuteUpdateAsync(s => s.SetProperty(e => e.IsPublic, false));
        }

        var line = Assert.Single((await me.GetWorkoutAsync(workout.Id)).Exercises);
        Assert.Equal(exercise.Label, line.Exercise.Label);
        Assert.False(line.Exercise.IsDeleted);
    }

    [Theory]
    [InlineData(0)]
    [InlineData(31)]
    public async Task Exercise_count_must_be_between_1_and_30(int count)
    {
        var (me, _) = await factory.CreateUserAsync();
        var lines = Enumerable.Range(0, count).Select(_ => Line(SeedData.Exercises.Squat)).ToArray();

        var response = await me.PostWorkoutAsync("Bornes", lines);

        await response.AssertProblemAsync(HttpStatusCode.BadRequest);
    }

    [Fact]
    public async Task Same_exercise_may_appear_twice_and_order_follows_the_array()
    {
        var (me, _) = await factory.CreateUserAsync();

        var workout = await me.CreateWorkoutAsync($"Doublon {TestData.Unique()}",
            [Line(SeedData.Exercises.Squat, 5, 5), Line(SeedData.Exercises.BenchPress), Line(SeedData.Exercises.Squat, 3, 12)]);

        Assert.Equal([1, 2, 3], workout.Exercises.Select(line => line.Order));
        Assert.Equal([SeedData.Exercises.Squat, SeedData.Exercises.BenchPress, SeedData.Exercises.Squat], workout.Exercises.Select(line => line.Exercise.Id));
    }

    [Theory]
    [InlineData(0, 10, 60)]
    [InlineData(21, 10, 60)]
    [InlineData(3, 0, 60)]
    [InlineData(3, 101, 60)]
    [InlineData(3, 10, -1)]
    [InlineData(3, 10, 901)]
    public async Task Target_bounds_are_enforced(int sets, int reps, int rest)
    {
        var (me, _) = await factory.CreateUserAsync();

        var response = await me.PostWorkoutAsync("Bornes", [Line(SeedData.Exercises.Squat, sets, reps, rest)]);

        await response.AssertProblemAsync(HttpStatusCode.BadRequest);
    }

    [Fact]
    public async Task Deleted_workout_is_invisible()
    {
        var (me, _) = await factory.CreateUserAsync();
        var workout = await me.CreateWorkoutAsync($"Supprimé {TestData.Unique()}");

        Assert.Equal(HttpStatusCode.NoContent, (await me.DeleteAsync($"/workouts/{workout.Id}")).StatusCode);

        await (await me.GetAsync($"/workouts/{workout.Id}")).AssertProblemAsync(HttpStatusCode.NotFound);
        Assert.Empty((await me.ListWorkoutsAsync($"search={Uri.EscapeDataString(workout.Name)}")).Items);
    }
}
