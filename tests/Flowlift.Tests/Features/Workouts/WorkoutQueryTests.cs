using System.Net;
using System.Net.Http.Headers;
using System.Net.Http.Json;
using System.Text.Json;
using Flowlift.Api.Data.Seed;
using Flowlift.Api.Features.Workouts;
using Flowlift.Tests.Data;
using Microsoft.EntityFrameworkCore;
using static Flowlift.Tests.Features.Workouts.WorkoutApi;

namespace Flowlift.Tests.Features.Workouts;

/// <summary>Liste (scopes, tris, filtres, N+1) et prochain programme.</summary>
[Collection(IntegrationCollection.Name)]
public sealed class WorkoutQueryTests(FlowliftApiFactory factory)
{
    [Fact]
    public async Task Scopes_search_and_tags()
    {
        var (me, _) = await factory.CreateUserAsync();
        var (other, _) = await factory.CreateUserAsync();
        var token = TestData.Unique();
        var mine = await me.CreateWorkoutAsync($"Épaules {token}", tagIds: [SeedData.Tags.Shoulders, SeedData.Tags.Triceps]);
        var mineOnlyShoulders = await me.CreateWorkoutAsync($"Haut {token}", tagIds: [SeedData.Tags.Shoulders]);
        var othersPublic = await other.CreateWorkoutAsync($"Public {token}", isPublic: true);
        await other.CreateWorkoutAsync($"Privé {token}");

        async Task<Guid[]> Ids(string query) => [.. (await me.ListWorkoutsAsync(query)).Items.Select(item => item.Id).Order()];

        Assert.Equal(new[] { mine.Id, mineOnlyShoulders.Id }.Order(), await Ids($"search={token}")); // mine par défaut
        Assert.Equal([othersPublic.Id], await Ids($"search={token}&scope=PUBLIC"));
        Assert.Empty(await Ids($"search={token}&scope=global"));
        Assert.Equal([mine.Id], await Ids($"search={Uri.EscapeDataString($"EPAULES {token}")}"));
        Assert.Equal([mine.Id], await Ids($"search={token}&tagIds={SeedData.Tags.Shoulders}&tagIds={SeedData.Tags.Triceps}"));

        var global = await me.ListWorkoutsAsync("scope=global&pageSize=100");
        Assert.Contains(global.Items, item => item.Id == SeedData.Workouts.Legs && item.IsGlobal && item.CreatedBy is null);
        Assert.DoesNotContain(global.Items, item => !item.IsGlobal);
    }

    [Fact]
    public async Task Sorts_recent_popular_alpha()
    {
        var (me, _) = await factory.CreateUserAsync();
        var token = TestData.Unique();
        var banana = await me.CreateWorkoutAsync($"Banane {token}", isPublic: true);
        var apple = await me.CreateWorkoutAsync($"Abricot {token}", isPublic: true);
        var cherry = await me.CreateWorkoutAsync($"Cerise {token}", isPublic: true);
        foreach (var liker in new[] { (await factory.CreateUserAsync()).Client, (await factory.CreateUserAsync()).Client })
        {
            await liker.PutAsync($"/workouts/{cherry.Id}/like", null);
        }

        await me.PutAsync($"/workouts/{apple.Id}/like", null);
        await using (var db = factory.CreateDbContext())
        {
            foreach (var (id, days) in new[] { (apple.Id, 3), (banana.Id, 1), (cherry.Id, 2) })
            {
                var createdAt = FlowliftApiFactory.FixedNow.AddDays(-days);
                await db.Workouts.Where(w => w.Id == id).ExecuteUpdateAsync(s => s.SetProperty(w => w.CreatedAt, createdAt));
            }
        }

        async Task<Guid[]> Sort(string? sort) =>
            [.. (await me.ListWorkoutsAsync($"search={token}" + (sort is null ? string.Empty : $"&sort={sort}"))).Items.Select(item => item.Id)];

        Assert.Equal([banana.Id, cherry.Id, apple.Id], await Sort(null)); // recent par défaut
        Assert.Equal([cherry.Id, apple.Id, banana.Id], await Sort("popular"));
        Assert.Equal([apple.Id, banana.Id, cherry.Id], await Sort("alpha"));
    }

    [Fact]
    public async Task List_item_has_the_expected_shape()
    {
        var (me, auth) = await factory.CreateUserAsync();
        var token = TestData.Unique();
        var source = await me.CreateWorkoutAsync($"Origine {token}", scheduledDay: "Tuesday");
        var fork = await (await me.PostAsync($"/workouts/{source.Id}/fork", null)).ReadWorkoutAsync(HttpStatusCode.Created);

        var response = await me.GetAsync($"/workouts?search={token}&sort=alpha");
        var body = await response.Content.ReadFromJsonAsync<System.Text.Json.JsonElement>();
        var first = body.GetProperty("items")[0];

        Assert.Equal(
            ["id", "name", "scheduledDay", "tags", "exercisesCount", "estimatedDurationSeconds", "estimationSource",
             "likesCount", "likedByMe", "isGlobal", "isPublic", "isMine", "createdBy", "forkedFrom"],
            first.EnumerateObject().Select(property => property.Name));
        Assert.Equal("Tuesday", first.GetProperty("scheduledDay").GetString());
        var items = body.GetProperty("items").Deserialize<List<WorkoutResponse>>(TestJson.Options)!;
        Assert.Equal(new WorkoutOrigin(source.Id, source.Name), items.Single(item => item.Id == fork.Id).ForkedFrom);
        Assert.Equal(auth.User.Username, items[0].CreatedBy!.Username);
    }

    [Fact]
    public async Task List_and_detail_run_a_constant_number_of_sql_queries()
    {
        var counter = new SqlCommandCounter();
        await using var host = factory.WithSqlCounter(counter);
        using var client = host.CreateClient();
        var auth = await client.RegisterAsync();
        client.DefaultRequestHeaders.Authorization = new AuthenticationHeaderValue("Bearer", auth.AccessToken);
        var token = TestData.Unique();
        var lines = Enumerable.Range(0, 15).Select(i => Line(i % 2 == 0 ? SeedData.Exercises.Squat : SeedData.Exercises.BenchPress, 3, 10)).ToArray();
        var big = await client.CreateWorkoutAsync($"Gros {token}", lines, tagIds: [SeedData.Tags.Chest, SeedData.Tags.Back]);
        var small = await client.CreateWorkoutAsync($"Petit {token}", [Line(SeedData.Exercises.Squat)]);
        for (var i = 0; i < 8; i++)
        {
            await client.CreateWorkoutAsync($"Liste {i} {token}", tagIds: [SeedData.Tags.Chest]);
        }

        counter.Reset();
        var page = await client.ListWorkoutsAsync($"search={token}&pageSize=50");
        var listQueries = counter.Count;

        counter.Reset();
        await client.GetWorkoutAsync(small.Id);
        var smallDetailQueries = counter.Count;
        counter.Reset();
        var detail = await client.GetWorkoutAsync(big.Id);
        var bigDetailQueries = counter.Count;

        Assert.Equal(10, page.Items.Count);
        Assert.Equal(2, listQueries); // COUNT(*) + la page
        Assert.Equal(15, detail.Exercises.Count);
        Assert.Equal(smallDetailQueries, bigDetailQueries);
        Assert.Equal(3, bigDetailQueries); // programme + lignes + dernière séance
    }

    [Theory]
    [InlineData("2026-01-15", "Thursday")]  // même jour (jeudi)
    [InlineData("2026-01-14", "Thursday")]  // le lendemain
    [InlineData("2026-01-17", "Monday")]    // samedi → lundi : semaine suivante
    public async Task Next_returns_the_closest_scheduled_workout(string date, string expectedDay)
    {
        var (me, _) = await factory.CreateUserAsync();
        await me.CreateWorkoutAsync("Lundi", scheduledDay: "Monday");
        await me.CreateWorkoutAsync("Jeudi", scheduledDay: "Thursday");
        await me.CreateWorkoutAsync("Sans jour");

        var next = await me.GetFromJsonAsync<WorkoutResponse>($"/workouts/next?date={date}", TestJson.Options);

        Assert.Equal(Enum.Parse<DayOfWeek>(expectedDay), next!.ScheduledDay);
    }

    [Fact]
    public async Task Next_skips_a_workout_already_done_today()
    {
        var (me, auth) = await factory.CreateUserAsync();
        var thursday = await me.CreateWorkoutAsync("Jeudi", scheduledDay: "Thursday");
        await me.CreateWorkoutAsync("Samedi", scheduledDay: "Saturday");
        await using (var db = factory.CreateDbContext())
        {
            // Jeudi 15/01 à 19 h, heure de Paris (UTC+1) : fait aujourd'hui.
            db.WorkoutSessions.Add(Session(auth.User.Id, thursday.Id, new DateTimeOffset(2026, 1, 15, 17, 0, 0, TimeSpan.Zero), TimeSpan.FromHours(1)));
            await db.SaveChangesAsync();
        }

        var next = await me.GetFromJsonAsync<WorkoutResponse>("/workouts/next?date=2026-01-15&utcOffsetMinutes=60", TestJson.Options);

        Assert.Equal(DayOfWeek.Saturday, next!.ScheduledDay);
    }

    [Fact]
    public async Task Next_comes_back_to_the_same_workout_a_week_later_when_it_is_the_only_one()
    {
        var (me, auth) = await factory.CreateUserAsync();
        var thursday = await me.CreateWorkoutAsync("Jeudi", scheduledDay: "Thursday");
        await using (var db = factory.CreateDbContext())
        {
            db.WorkoutSessions.Add(Session(auth.User.Id, thursday.Id, new DateTimeOffset(2026, 1, 15, 8, 0, 0, TimeSpan.Zero), TimeSpan.FromHours(1)));
            await db.SaveChangesAsync();
        }

        var next = await me.GetFromJsonAsync<WorkoutResponse>("/workouts/next?date=2026-01-15", TestJson.Options);

        Assert.Equal(thursday.Id, next!.Id);
    }

    [Fact]
    public async Task Next_returns_204_without_scheduled_workout()
    {
        var (me, _) = await factory.CreateUserAsync();
        await me.CreateWorkoutAsync("Sans jour");

        var response = await me.GetAsync("/workouts/next?date=2026-01-15");

        Assert.Equal(HttpStatusCode.NoContent, response.StatusCode);
    }

    [Theory]
    [InlineData("/workouts/next")]
    [InlineData("/workouts/next?date=15-01-2026")]
    [InlineData("/workouts?scope=all")]
    public async Task Invalid_queries_return_400(string url)
    {
        var (me, _) = await factory.CreateUserAsync();

        var response = await me.GetAsync(url);

        await response.AssertProblemAsync(HttpStatusCode.BadRequest);
    }
}
