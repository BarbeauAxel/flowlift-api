using System.Net;
using System.Net.Http.Json;
using Flowlift.Api.Data.Seed;
using Flowlift.Tests.Data;

namespace Flowlift.Tests.Features.Exercises;

[Collection(IntegrationCollection.Name)]
public sealed class ExerciseVisibilityTests(FlowliftApiFactory factory)
{
    [Fact]
    public async Task Someone_elses_private_exercise_is_404_for_read_update_delete_like_and_image()
    {
        var (owner, _) = await factory.CreateUserAsync();
        var (stranger, _) = await factory.CreateUserAsync();
        var exercise = await owner.CreateExerciseAsync($"Privé {TestData.Unique()}");

        var url = $"/exercises/{exercise.Id}";
        await (await stranger.GetAsync(url)).AssertProblemAsync(HttpStatusCode.NotFound, "exercise_not_found");
        await (await stranger.PatchAsJsonAsync(url, new { label = "Volé" })).AssertProblemAsync(HttpStatusCode.NotFound);
        await (await stranger.DeleteAsync(url)).AssertProblemAsync(HttpStatusCode.NotFound);
        await (await stranger.PutAsync($"{url}/like", null)).AssertProblemAsync(HttpStatusCode.NotFound);
        await (await stranger.DeleteAsync($"{url}/like")).AssertProblemAsync(HttpStatusCode.NotFound);
        await (await TestImages.UploadAsync(stranger, $"{url}/image", TestImages.Png(), "a.png", "image/png"))
            .AssertProblemAsync(HttpStatusCode.NotFound);

        var search = await stranger.ListExercisesAsync($"search={Uri.EscapeDataString(exercise.Label)}");
        Assert.Empty(search.Items);
    }

    [Fact]
    public async Task Global_and_public_exercises_are_visible_to_everyone()
    {
        var (owner, ownerAuth) = await factory.CreateUserAsync();
        var (reader, _) = await factory.CreateUserAsync();
        var shared = await owner.CreateExerciseAsync($"Public {TestData.Unique()}", isPublic: true);

        var global = await reader.GetExerciseAsync(SeedData.Exercises.BenchPress);
        var visible = await reader.GetExerciseAsync(shared.Id);

        Assert.True(global.IsGlobal);
        Assert.Null(global.CreatedBy);
        Assert.False(visible.IsMine);
        Assert.Equal(ownerAuth.User.Id, visible.CreatedBy!.Id);
        Assert.Equal(ownerAuth.User.Username, visible.CreatedBy.Username);
    }

    [Fact]
    public async Task Deleted_exercise_is_invisible_even_to_its_owner()
    {
        var (owner, _) = await factory.CreateUserAsync();
        var exercise = await owner.CreateExerciseAsync($"Supprimé {TestData.Unique()}", isPublic: true);

        var delete = await owner.DeleteAsync($"/exercises/{exercise.Id}");

        Assert.Equal(HttpStatusCode.NoContent, delete.StatusCode);
        await (await owner.GetAsync($"/exercises/{exercise.Id}")).AssertProblemAsync(HttpStatusCode.NotFound);
        Assert.Empty((await owner.ListExercisesAsync($"search={Uri.EscapeDataString(exercise.Label)}")).Items);
    }

    [Fact]
    public async Task Public_exercise_of_someone_else_is_visible_but_not_editable()
    {
        var (owner, _) = await factory.CreateUserAsync();
        var (stranger, _) = await factory.CreateUserAsync();
        var exercise = await owner.CreateExerciseAsync($"Public {TestData.Unique()}", isPublic: true);

        var response = await stranger.PatchAsJsonAsync($"/exercises/{exercise.Id}", new { label = "Volé" });

        await response.AssertProblemAsync(HttpStatusCode.Forbidden, "exercise_forbidden");
    }

    [Fact]
    public async Task Global_exercise_needs_the_permission_to_be_edited()
    {
        var (user, _) = await factory.CreateUserAsync();
        var (admin, _) = await factory.CreateAdminAsync();
        var global = await admin.CreateExerciseAsync($"Global {TestData.Unique()}", isGlobal: true);

        var denied = await user.PatchAsJsonAsync($"/exercises/{global.Id}", new { difficulty = 4 });
        var allowed = await admin.PatchAsJsonAsync($"/exercises/{global.Id}", new { difficulty = 4 });

        await denied.AssertProblemAsync(HttpStatusCode.Forbidden);
        Assert.Equal(HttpStatusCode.OK, allowed.StatusCode);
    }

    [Fact]
    public async Task Making_a_public_exercise_private_again_is_allowed()
    {
        var (owner, _) = await factory.CreateUserAsync();
        var (reader, _) = await factory.CreateUserAsync();
        var exercise = await owner.CreateExerciseAsync($"Bascule {TestData.Unique()}", isPublic: true);

        var response = await owner.PatchAsJsonAsync($"/exercises/{exercise.Id}", new { isPublic = false });

        Assert.Equal(HttpStatusCode.OK, response.StatusCode);
        await (await reader.GetAsync($"/exercises/{exercise.Id}")).AssertProblemAsync(HttpStatusCode.NotFound);
    }
}
