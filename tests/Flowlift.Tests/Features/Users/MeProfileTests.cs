using System.Net;
using System.Net.Http.Json;
using System.Text.Json;
using Flowlift.Api.Features.Auth;
using Flowlift.Api.Features.Users;

namespace Flowlift.Tests.Features.Users;

[Collection(IntegrationCollection.Name)]
public sealed class MeProfileTests(FlowliftApiFactory factory)
{
    [Fact]
    public async Task Get_me_returns_the_full_profile()
    {
        var (client, auth) = await factory.CreateUserAsync();
        await client.PostAsJsonAsync("/me/measurements", new { type = "Weight", value = 80.5m, measuredAt = FlowliftApiFactory.FixedNow.AddDays(-2) });
        await client.PostAsJsonAsync("/me/measurements", new { type = "Weight", value = 79.9m, measuredAt = FlowliftApiFactory.FixedNow.AddDays(-1) });

        var response = await client.GetAsync("/me");

        Assert.Equal(HttpStatusCode.OK, response.StatusCode);
        var body = await response.Content.ReadFromJsonAsync<JsonElement>();
        Assert.Equal(
            ["id", "username", "email", "birthDate", "weeklyGoal", "timeZone", "friendCode", "avatarUrl", "hasPassword",
             "googleLinked", "roles", "createdAt", "latestWeight", "latestHeight"],
            body.EnumerateObject().Select(p => p.Name));

        var me = body.Deserialize<MeResponse>(TestJson.Options)!;
        Assert.Equal(auth.User.Id, me.Id);
        Assert.Equal(auth.User.Username, me.Username);
        Assert.Equal(auth.User.Email, me.Email);
        Assert.Null(me.BirthDate);
        Assert.Equal(3, me.WeeklyGoal);
        Assert.Matches($"^[{FriendCode.Alphabet}]{{10}}$", me.FriendCode);
        Assert.Null(me.AvatarUrl);
        Assert.True(me.HasPassword);
        Assert.False(me.GoogleLinked);
        Assert.Equal(["user"], me.Roles);
        Assert.Equal(FlowliftApiFactory.FixedNow, me.CreatedAt);
        Assert.Equal(79.9m, me.LatestWeight!.Value);
        Assert.Null(me.LatestHeight);
    }

    [Fact]
    public async Task Patch_changes_only_the_fields_provided()
    {
        var (client, auth) = await factory.CreateUserAsync();
        await client.PatchAsJsonAsync("/me", new { birthDate = "1992-04-03", weeklyGoal = 4 });

        var response = await client.PatchAsJsonAsync("/me", new { weeklyGoal = 5 });

        Assert.Equal(HttpStatusCode.OK, response.StatusCode);
        var me = (await response.Content.ReadFromJsonAsync<MeResponse>(TestJson.Options))!;
        Assert.Equal(5, me.WeeklyGoal);
        Assert.Equal(new DateOnly(1992, 4, 3), me.BirthDate);
        Assert.Equal(auth.User.Username, me.Username);
    }

    [Fact]
    public async Task Patch_with_explicit_null_birth_date_clears_it()
    {
        var (client, _) = await factory.CreateUserAsync();
        await client.PatchAsJsonAsync("/me", new { birthDate = "1992-04-03" });

        var response = await client.PatchAsJsonAsync("/me", new { birthDate = (string?)null });

        Assert.Null((await response.Content.ReadFromJsonAsync<MeResponse>(TestJson.Options))!.BirthDate);
    }

    [Fact]
    public async Task Patch_username_keeps_case_and_allows_changing_the_case_of_its_own()
    {
        var (client, auth) = await factory.CreateUserAsync();

        var response = await client.PatchAsJsonAsync("/me", new { username = auth.User.Username.ToUpperInvariant() });

        Assert.Equal(HttpStatusCode.OK, response.StatusCode);
        Assert.Equal(auth.User.Username.ToUpperInvariant(), (await response.Content.ReadFromJsonAsync<MeResponse>(TestJson.Options))!.Username);
    }

    [Fact]
    public async Task Patch_username_taken_by_someone_else_with_different_case_returns_409()
    {
        var (client, _) = await factory.CreateUserAsync();
        var (_, other) = await factory.CreateUserAsync();

        var response = await client.PatchAsJsonAsync("/me", new { username = other.User.Username.ToUpperInvariant() });

        await response.AssertProblemAsync(HttpStatusCode.Conflict, AuthErrorCodes.UsernameTaken);
    }

    [Theory]
    [InlineData("{\"weeklyGoal\":0}", "weeklyGoal")]
    [InlineData("{\"weeklyGoal\":8}", "weeklyGoal")]
    [InlineData("{\"weeklyGoal\":null}", "weeklyGoal")]
    [InlineData("{\"username\":\"_bad\"}", "username")]
    [InlineData("{\"username\":null}", "username")]
    [InlineData("{\"birthDate\":\"1899-12-31\"}", "birthDate")]
    [InlineData("{\"birthDate\":\"2026-01-16\"}", "birthDate")] // lendemain de FixedNow
    public async Task Patch_with_invalid_values_returns_400(string json, string field)
    {
        var (client, _) = await factory.CreateUserAsync();
        using var content = new StringContent(json, System.Text.Encoding.UTF8, "application/json");

        var response = await client.PatchAsync("/me", content);

        var problem = await response.AssertProblemAsync(HttpStatusCode.BadRequest);
        Assert.True(problem.GetProperty("errors").TryGetProperty(field, out _));
    }

    [Fact]
    public async Task Me_routes_require_authentication()
    {
        using var client = factory.CreateClient();

        var response = await client.GetAsync("/me");

        await response.AssertProblemAsync(HttpStatusCode.Unauthorized);
    }

    [Fact]
    public async Task Patch_with_own_unchanged_username_succeeds()
    {
        var (client, auth) = await factory.CreateUserAsync();

        var response = await client.PatchAsJsonAsync("/me", new { username = auth.User.Username });

        Assert.Equal(HttpStatusCode.OK, response.StatusCode);
    }
}
