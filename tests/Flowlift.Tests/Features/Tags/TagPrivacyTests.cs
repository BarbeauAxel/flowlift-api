using System.Net;
using System.Net.Http.Json;
using Flowlift.Api.Data.Seed;
using Flowlift.Api.Features.Tags;
using Flowlift.Tests.Data;
using Flowlift.Tests.Features.Exercises;

namespace Flowlift.Tests.Features.Tags;

[Collection(IntegrationCollection.Name)]
public sealed class TagPrivacyTests(FlowliftApiFactory factory)
{
    [Fact]
    public async Task My_private_tag_on_my_public_exercise_is_invisible_to_others()
    {
        var (me, _) = await factory.CreateUserAsync();
        var (other, _) = await factory.CreateUserAsync();
        var privateTag = await ExerciseWriteTests.CreateTagAsync(me, $"Mon secret {TestData.Unique()}");
        var exercise = await me.CreateExerciseAsync($"Public {TestData.Unique()}", [SeedData.Tags.Chest, privateTag.Id], isPublic: true);

        var mine = await me.GetExerciseAsync(exercise.Id);
        var theirs = await other.GetExerciseAsync(exercise.Id);
        var theirList = Assert.Single((await other.ListExercisesAsync($"search={Uri.EscapeDataString(exercise.Label)}&scope=public")).Items);
        var filteredByHiddenTag = await other.ListExercisesAsync($"search={Uri.EscapeDataString(exercise.Label)}&scope=public&tagIds={privateTag.Id}");

        Assert.Equal(2, mine.Tags.Count);
        Assert.Equal([SeedData.Tags.Chest], theirs.Tags.Select(tag => tag.Id));
        Assert.Equal([SeedData.Tags.Chest], theirList.Tags.Select(tag => tag.Id));
        Assert.Empty(filteredByHiddenTag.Items); // le filtre ne voit pas non plus le libellé caché
    }

    [Fact]
    public async Task Blocked_global_tag_deletion_never_names_other_users_private_exercises()
    {
        var (admin, _) = await factory.CreateAdminAsync();
        var (alice, _) = await factory.CreateUserAsync();
        var (bob, _) = await factory.CreateUserAsync();
        var created = await admin.PostAsJsonAsync("/tags", new { label = $"Global {TestData.Unique()}", type = "Other", isGlobal = true });
        var tag = (await created.Content.ReadFromJsonAsync<TagResponse>(TestJson.Options))!;
        var secret = $"Secret Alice {TestData.Unique()}"; // sans caractère échappé en JSON
        await alice.CreateExerciseAsync(secret, [tag.Id]);
        var bobsPublic = await bob.CreateExerciseAsync($"Public de Bob {TestData.Unique()}", [tag.Id], isPublic: true);
        var adminsOwn = await admin.CreateExerciseAsync($"Privé admin {TestData.Unique()}", [tag.Id]);

        var response = await admin.DeleteAsync($"/tags/{tag.Id}");

        var problem = await response.AssertProblemAsync(HttpStatusCode.Conflict, "tag_required_by_exercise");
        Assert.Equal(
            new[] { bobsPublic.Id, adminsOwn.Id }.Order(),
            problem.GetProperty("exercises").EnumerateArray().Select(item => item.GetProperty("id").GetGuid()).Order());
        Assert.Equal(1, problem.GetProperty("otherPrivateCount").GetInt32());
        Assert.DoesNotContain(secret, problem.GetRawText());
    }
}
