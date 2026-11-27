using System.Net;
using Flowlift.Api.Data.Seed;
using Flowlift.Api.Features.Exercises;
using Flowlift.Tests.Data;
using Microsoft.EntityFrameworkCore;

namespace Flowlift.Tests.Features.Exercises;

/// <summary>Chaque test isole ses exercices par un mot unique dans leur nom, utilisé comme recherche.</summary>
[Collection(IntegrationCollection.Name)]
public sealed class ExerciseListTests(FlowliftApiFactory factory)
{
    [Theory]
    [InlineData("developpe")]
    [InlineData("DÉVELOPPÉ")]
    [InlineData("dEvElOpPe")]
    public async Task Search_ignores_case_and_accents(string term)
    {
        var (client, _) = await factory.CreateUserAsync();
        var token = TestData.Unique();
        await client.CreateExerciseAsync($"Développé {token} spécial");

        var mine = await client.ListExercisesAsync($"search={Uri.EscapeDataString($"{term} {token}")}");
        var catalog = await client.ListExercisesAsync($"search={Uri.EscapeDataString(term)}&scope=global&pageSize=100");

        Assert.Equal($"Développé {token} spécial", Assert.Single(mine.Items).Label);
        Assert.Contains(catalog.Items, item => item.Label == "Développé couché");
    }

    [Fact]
    public async Task Search_treats_like_wildcards_literally()
    {
        var (client, _) = await factory.CreateUserAsync();
        var token = TestData.Unique();
        await client.CreateExerciseAsync($"Tirage {token}");

        var result = await client.ListExercisesAsync($"search={Uri.EscapeDataString($"%{token}_")}");

        Assert.Empty(result.Items);
    }

    [Fact]
    public async Task Tag_filter_requires_all_tags()
    {
        var (client, _) = await factory.CreateUserAsync();
        var token = TestData.Unique();
        var both = await client.CreateExerciseAsync($"A {token}", [SeedData.Tags.Chest, SeedData.Tags.Triceps]);
        await client.CreateExerciseAsync($"B {token}", [SeedData.Tags.Chest]);
        await client.CreateExerciseAsync($"C {token}", [SeedData.Tags.Triceps, SeedData.Tags.Shoulders]);

        var result = await client.ListExercisesAsync($"search={token}&tagIds={SeedData.Tags.Chest}&tagIds={SeedData.Tags.Triceps}");

        Assert.Equal([both.Id], result.Items.Select(item => item.Id));
    }

    [Fact]
    public async Task Each_scope_returns_the_expected_exercises()
    {
        var (me, _) = await factory.CreateUserAsync();
        var (other, _) = await factory.CreateUserAsync();
        var (admin, _) = await factory.CreateAdminAsync();
        var token = TestData.Unique();
        var minePrivate = await me.CreateExerciseAsync($"Moi privé {token}");
        var minePublic = await me.CreateExerciseAsync($"Moi public {token}", isPublic: true);
        var otherPublic = await other.CreateExerciseAsync($"Autre public {token}", isPublic: true);
        await other.CreateExerciseAsync($"Autre privé {token}");
        var global = await admin.CreateExerciseAsync($"Global {token}", isGlobal: true);

        async Task<Guid[]> Scope(string scope) =>
            [.. (await me.ListExercisesAsync($"search={token}&scope={scope}&sort=alpha")).Items.Select(item => item.Id).Order()];

        Assert.Equal(Sorted(minePrivate.Id, minePublic.Id, otherPublic.Id, global.Id), await Scope("all"));
        Assert.Equal(Sorted(minePrivate.Id, minePublic.Id), await Scope("mine"));
        Assert.Equal(Sorted(global.Id), await Scope("global"));
        Assert.Equal(Sorted(minePublic.Id, otherPublic.Id), await Scope("public"));
    }

    [Fact]
    public async Task Each_sort_orders_the_results()
    {
        var (me, _) = await factory.CreateUserAsync();
        var token = TestData.Unique();
        var banana = await me.CreateExerciseAsync($"Banane {token}", isPublic: true);
        var apple = await me.CreateExerciseAsync($"Abricot {token}", isPublic: true);
        var cherry = await me.CreateExerciseAsync($"Cerise {token}", isPublic: true);

        // Popularité : cerise 2 likes, banane 1, abricot 0.
        foreach (var liker in new[] { (await factory.CreateUserAsync()).Client, (await factory.CreateUserAsync()).Client })
        {
            await liker.PutAsync($"/exercises/{cherry.Id}/like", null);
        }

        await me.PutAsync($"/exercises/{banana.Id}/like", null);

        // Récence : dates de création forcées (l'horloge des tests est figée).
        await using (var db = factory.CreateDbContext())
        {
            foreach (var (id, days) in new[] { (apple.Id, 3), (banana.Id, 1), (cherry.Id, 2) })
            {
                var createdAt = FlowliftApiFactory.FixedNow.AddDays(-days);
                await db.Exercises.Where(e => e.Id == id).ExecuteUpdateAsync(s => s.SetProperty(e => e.CreatedAt, createdAt));
            }
        }

        async Task<Guid[]> Sort(string? sort) =>
            [.. (await me.ListExercisesAsync($"search={token}" + (sort is null ? string.Empty : $"&sort={sort}"))).Items.Select(item => item.Id)];

        Assert.Equal([cherry.Id, banana.Id, apple.Id], await Sort(null)); // popular par défaut
        Assert.Equal([cherry.Id, banana.Id, apple.Id], await Sort("popular"));
        Assert.Equal([apple.Id, banana.Id, cherry.Id], await Sort("alpha"));
        Assert.Equal([banana.Id, cherry.Id, apple.Id], await Sort("recent"));
    }

    [Fact]
    public async Task Pagination_returns_pages_and_total()
    {
        var (me, _) = await factory.CreateUserAsync();
        var token = TestData.Unique();
        for (var i = 1; i <= 5; i++)
        {
            await me.CreateExerciseAsync($"Ex {i} {token}");
        }

        var first = await me.ListExercisesAsync($"search={token}&sort=alpha&page=1&pageSize=2");
        var last = await me.ListExercisesAsync($"search={token}&sort=alpha&page=3&pageSize=2");

        Assert.Equal(5, first.TotalCount);
        Assert.Equal([$"Ex 1 {token}", $"Ex 2 {token}"], first.Items.Select(item => item.Label));
        Assert.Equal([$"Ex 5 {token}"], last.Items.Select(item => item.Label));
    }

    [Fact]
    public async Task List_item_has_the_expected_shape()
    {
        var (me, _) = await factory.CreateUserAsync();
        var token = TestData.Unique();
        var created = await me.CreateExerciseAsync($"Forme {token}", [SeedData.Tags.Chest, SeedData.Tags.Triceps], [SeedData.Metrics.Weight]);
        await me.PutAsync($"/exercises/{created.Id}/like", null);

        var item = Assert.Single((await me.ListExercisesAsync($"search={token}")).Items);

        Assert.Equal(["Pectoraux", "Triceps"], item.Tags.Select(tag => tag.Label));
        Assert.Equal("weight", Assert.Single(item.Metrics).Key);
        Assert.Equal((1, true, true, false, false), (item.LikesCount, item.LikedByMe, item.IsMine, item.IsGlobal, item.IsPublic));
        Assert.Null(item.ImageUrl);
    }

    [Theory]
    [InlineData("scope=inconnu")]
    [InlineData("sort=hasard")]
    [InlineData("pageSize=101")]
    [InlineData("page=0")]
    public async Task Invalid_query_returns_400(string queryString)
    {
        var (me, _) = await factory.CreateUserAsync();

        var response = await me.GetAsync($"/exercises?{queryString}");

        await response.AssertProblemAsync(HttpStatusCode.BadRequest);
    }

    [Fact]
    public async Task List_runs_a_constant_number_of_sql_queries()
    {
        var counter = new SqlCommandCounter();
        await using var host = factory.WithSqlCounter(counter);
        using var client = host.CreateClient();
        var auth = await client.RegisterAsync();
        client.DefaultRequestHeaders.Authorization = new System.Net.Http.Headers.AuthenticationHeaderValue("Bearer", auth.AccessToken);
        var token = TestData.Unique();
        for (var i = 0; i < 12; i++)
        {
            var created = await client.CreateExerciseAsync($"N1 {i} {token}", [SeedData.Tags.Chest, SeedData.Tags.Back], [SeedData.Metrics.Weight, SeedData.Metrics.Duration]);
            await client.PutAsync($"/exercises/{created.Id}/like", null);
        }

        counter.Reset();
        var page = await client.ListExercisesAsync($"search={token}&pageSize=50");

        Assert.Equal(12, page.Items.Count);
        Assert.All(page.Items, item => Assert.Equal(2, item.Tags.Count));
        Assert.Equal(2, counter.Count); // COUNT(*) + la page, quel que soit le nombre d'exercices
    }

    private static Guid[] Sorted(params Guid[] ids) => [.. ids.Order()];
}
