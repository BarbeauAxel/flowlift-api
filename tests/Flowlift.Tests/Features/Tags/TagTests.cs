using System.Net;
using System.Net.Http.Json;
using Flowlift.Api.Data.Seed;
using Flowlift.Api.Features.Exercises;
using Flowlift.Api.Features.Metrics;
using Flowlift.Api.Features.Tags;
using Flowlift.Tests.Data;
using Flowlift.Tests.Features.Exercises;
using Microsoft.EntityFrameworkCore;

namespace Flowlift.Tests.Features.Tags;

[Collection(IntegrationCollection.Name)]
public sealed class TagTests(FlowliftApiFactory factory)
{
    [Fact]
    public async Task List_contains_global_and_my_tags_sorted_by_type_then_label()
    {
        var (me, _) = await factory.CreateUserAsync();
        var (other, _) = await factory.CreateUserAsync();
        var token = TestData.Unique();
        await CreateAsync(me, $"Zèbre {token}", "Equipment");
        await CreateAsync(me, $"Barre {token}", "Equipment");
        await CreateAsync(other, $"Secret {token}", "Other");

        var tags = (await me.GetFromJsonAsync<List<TagResponse>>("/tags", TestJson.Options))!;

        Assert.Contains(tags, tag => tag.Id == SeedData.Tags.Chest && tag.IsGlobal);
        Assert.DoesNotContain(tags, tag => tag.Label.StartsWith("Secret", StringComparison.Ordinal));
        var types = tags.Select(tag => tag.Type).ToList();
        Assert.Equal(types.Order(), types); // Muscle, Equipment, Other
        var equipment = tags.Where(tag => tag.Label.EndsWith(token, StringComparison.Ordinal)).Select(tag => tag.Label);
        Assert.Equal([$"Barre {token}", $"Zèbre {token}"], equipment);

        var filtered = (await me.GetFromJsonAsync<List<TagResponse>>("/tags?type=Equipment", TestJson.Options))!;
        Assert.All(filtered, tag => Assert.Equal(TagType.Equipment, tag.Type));
    }

    [Theory]
    [InlineData("PECTORAUX")] // global du seed
    [InlineData("pectoraux ")]
    public async Task Duplicate_of_a_global_tag_ignoring_case_returns_409(string label)
    {
        var (me, _) = await factory.CreateUserAsync();

        var response = await me.PostAsJsonAsync("/tags", new { label, type = "Muscle" });

        await response.AssertProblemAsync(HttpStatusCode.Conflict, "tag_exists");
    }

    [Fact]
    public async Task Duplicate_of_my_own_tag_returns_409_but_another_user_may_use_the_label()
    {
        var (me, _) = await factory.CreateUserAsync();
        var (other, _) = await factory.CreateUserAsync();
        var label = $"Kettlebell {TestData.Unique()}";
        await CreateAsync(me, label, "Equipment");

        var duplicate = await me.PostAsJsonAsync("/tags", new { label = label.ToUpperInvariant(), type = "Equipment" });
        var otherUser = await other.PostAsJsonAsync("/tags", new { label, type = "Equipment" });

        await duplicate.AssertProblemAsync(HttpStatusCode.Conflict, "tag_exists");
        Assert.Equal(HttpStatusCode.Created, otherUser.StatusCode);
    }

    [Fact]
    public async Task Global_tag_requires_the_permission()
    {
        var (user, _) = await factory.CreateUserAsync();
        var (admin, _) = await factory.CreateAdminAsync();
        var label = $"Officiel {TestData.Unique()}";

        var denied = await user.PostAsJsonAsync("/tags", new { label, type = "Other", isGlobal = true });
        var created = await admin.PostAsJsonAsync("/tags", new { label, type = "Other", isGlobal = true });

        await denied.AssertProblemAsync(HttpStatusCode.Forbidden);
        Assert.Equal(HttpStatusCode.Created, created.StatusCode);
        Assert.True((await created.Content.ReadFromJsonAsync<TagResponse>(TestJson.Options))!.IsGlobal);
        await (await user.PatchAsJsonAsync($"/tags/{SeedData.Tags.Chest}", new { label = "Torse" })).AssertProblemAsync(HttpStatusCode.Forbidden);
    }

    [Fact]
    public async Task Rename_and_retype_my_tag_but_not_someone_elses()
    {
        var (me, _) = await factory.CreateUserAsync();
        var (other, _) = await factory.CreateUserAsync();
        var tag = await CreateAsync(me, $"Avant {TestData.Unique()}", "Other");

        var response = await me.PatchAsJsonAsync($"/tags/{tag.Id}", new { label = $"Après {TestData.Unique()}", type = "Equipment" });
        var stranger = await other.PatchAsJsonAsync($"/tags/{tag.Id}", new { label = "Volé" });

        Assert.Equal(HttpStatusCode.OK, response.StatusCode);
        Assert.Equal(TagType.Equipment, (await response.Content.ReadFromJsonAsync<TagResponse>(TestJson.Options))!.Type);
        await stranger.AssertProblemAsync(HttpStatusCode.NotFound);
        await (await other.DeleteAsync($"/tags/{tag.Id}")).AssertProblemAsync(HttpStatusCode.NotFound);
    }

    [Fact]
    public async Task Deleting_the_only_tag_of_an_exercise_returns_409_with_the_exercises()
    {
        var (me, _) = await factory.CreateUserAsync();
        var tag = await CreateAsync(me, $"Unique {TestData.Unique()}", "Other");
        var exercise = await me.CreateExerciseAsync($"Seul libellé {TestData.Unique()}", [tag.Id]);

        var response = await me.DeleteAsync($"/tags/{tag.Id}");

        var problem = await response.AssertProblemAsync(HttpStatusCode.Conflict, "tag_required_by_exercise");
        var blocking = Assert.Single(problem.GetProperty("exercises").EnumerateArray());
        Assert.Equal(exercise.Id, blocking.GetProperty("id").GetGuid());
        Assert.Equal(exercise.Label, blocking.GetProperty("label").GetString());
    }

    [Fact]
    public async Task Deleting_a_tag_removes_it_from_exercises_and_sessions()
    {
        var (me, auth) = await factory.CreateUserAsync();
        var tag = await CreateAsync(me, $"Retiré {TestData.Unique()}", "Other");
        var exercise = await me.CreateExerciseAsync($"Deux libellés {TestData.Unique()}", [tag.Id, SeedData.Tags.Chest]);
        await using (var db = factory.CreateDbContext())
        {
            var session = TestData.Session(auth.User.Id, FlowliftApiFactory.FixedNow.AddHours(-1));
            session.Tags = [await db.Tags.SingleAsync(t => t.Id == tag.Id)];
            db.WorkoutSessions.Add(session);
            await db.SaveChangesAsync();
        }

        var response = await me.DeleteAsync($"/tags/{tag.Id}");

        Assert.Equal(HttpStatusCode.NoContent, response.StatusCode);
        Assert.Equal([SeedData.Tags.Chest], (await me.GetExerciseAsync(exercise.Id)).Tags.Select(t => t.Id));
        await using (var db = factory.CreateDbContext())
        {
            Assert.False(await db.Tags.AnyAsync(t => t.Id == tag.Id));
            Assert.False(await db.WorkoutSessions.AnyAsync(s => s.UserId == auth.User.Id && s.Tags.Any()));
        }
    }

    [Fact]
    public async Task Metrics_are_listed()
    {
        var (me, _) = await factory.CreateUserAsync();

        var metrics = (await me.GetFromJsonAsync<List<MetricResponse>>("/metrics"))!;

        // D'autres tests ajoutent leurs propres métriques : on vérifie celles du seed.
        Assert.Superset(new HashSet<string> { "distance", "duration", "weight" }, metrics.Select(metric => metric.Key).ToHashSet());
        Assert.Equal("kg", metrics.Single(metric => metric.Key == "weight").Unit);
    }

    private static async Task<TagResponse> CreateAsync(HttpClient client, string label, string type)
    {
        var response = await client.PostAsJsonAsync("/tags", new { label, type });
        Assert.Equal(HttpStatusCode.Created, response.StatusCode);
        return (await response.Content.ReadFromJsonAsync<TagResponse>(TestJson.Options))!;
    }
}
