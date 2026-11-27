using System.Net;
using System.Net.Http.Json;
using System.Text.Json;
using Flowlift.Api.Data.Seed;
using Flowlift.Api.Features.Auth;
using Flowlift.Tests.Data;
using Microsoft.EntityFrameworkCore;

namespace Flowlift.Tests.Features.Auth;

[Collection(IntegrationCollection.Name)]
public sealed class RegisterTests(FlowliftApiFactory factory)
{
    [Fact]
    public async Task Register_creates_user_with_role_friend_code_and_normalized_email()
    {
        using var client = factory.CreateClient();
        var suffix = TestData.Unique();

        var response = await client.PostRegisterAsync($"  Max.{suffix}@Example.COM ", $"Max.{suffix}");

        var auth = await response.ReadAuthAsync(HttpStatusCode.Created);
        Assert.Equal("/me", response.Headers.Location?.OriginalString);
        Assert.Equal($"max.{suffix}@example.com", auth.User.Email);
        Assert.Equal($"Max.{suffix}", auth.User.Username); // casse saisie conservée
        Assert.Equal(FlowliftApiFactory.FixedNow.AddMinutes(15), auth.AccessTokenExpiresAt);
        Assert.Equal(FlowliftApiFactory.FixedNow.AddDays(30), auth.RefreshTokenExpiresAt);

        await using var db = factory.CreateDbContext();
        var user = await db.Users.Include(u => u.Roles).SingleAsync(u => u.Id == auth.User.Id);
        Assert.Equal([SeedData.Roles.User], user.Roles.Select(r => r.Id));
        Assert.Matches($"^[{FriendCode.Alphabet}]{{10}}$", user.FriendCode);
        Assert.NotEqual(AuthApi.Password, user.PasswordHash);
        Assert.Equal(TokenService.Hash(auth.RefreshToken), (await db.RefreshTokens.SingleAsync(t => t.UserId == user.Id)).TokenHash);
    }

    [Fact]
    public void Friend_code_alphabet_has_no_ambiguous_characters()
    {
        Assert.DoesNotContain(FriendCode.Alphabet, c => "0O1IL".Contains(c));
        Assert.All(Enumerable.Range(0, 200).Select(_ => FriendCode.Generate()),
            code => Assert.Matches($"^[{FriendCode.Alphabet}]{{10}}$", code));
    }

    [Fact]
    public async Task Response_body_has_the_expected_shape()
    {
        using var client = factory.CreateClient();
        var suffix = TestData.Unique();

        var response = await client.PostRegisterAsync($"{suffix}@example.com", $"user_{suffix}");

        var body = await response.Content.ReadFromJsonAsync<JsonElement>();
        Assert.Equal(
            ["accessToken", "accessTokenExpiresAt", "refreshToken", "refreshTokenExpiresAt", "user"],
            body.EnumerateObject().Select(p => p.Name));
        Assert.Equal(["id", "username", "email"], body.GetProperty("user").EnumerateObject().Select(p => p.Name));
    }

    [Fact]
    public async Task Email_already_taken_with_different_case_returns_409_email_taken()
    {
        using var client = factory.CreateClient();
        var existing = await client.RegisterAsync();

        var response = await client.PostRegisterAsync(existing.User.Email.ToUpperInvariant(), $"other_{TestData.Unique()}");

        await response.AssertProblemAsync(HttpStatusCode.Conflict, AuthErrorCodes.EmailTaken);
    }

    [Fact]
    public async Task Username_already_taken_with_different_case_returns_409_username_taken()
    {
        using var client = factory.CreateClient();
        var existing = await client.RegisterAsync();

        var response = await client.PostRegisterAsync($"{TestData.Unique()}@example.com", existing.User.Username.ToUpperInvariant());

        await response.AssertProblemAsync(HttpStatusCode.Conflict, AuthErrorCodes.UsernameTaken);
    }

    [Fact]
    public async Task Email_and_username_both_taken_returns_email_taken()
    {
        using var client = factory.CreateClient();
        var existing = await client.RegisterAsync();

        var response = await client.PostRegisterAsync(existing.User.Email, existing.User.Username);

        await response.AssertProblemAsync(HttpStatusCode.Conflict, AuthErrorCodes.EmailTaken);
    }

    [Theory]
    [InlineData("ab")]
    [InlineData("_max")]
    [InlineData("max.")]
    [InlineData("max lifter")]
    [InlineData("max-lifter")]
    [InlineData("élodie")]
    [InlineData("a23456789012345678901234567890123")] // 33 caractères
    public async Task Invalid_username_format_returns_400(string username)
    {
        using var client = factory.CreateClient();

        var response = await client.PostRegisterAsync($"{TestData.Unique()}@example.com", username);

        var problem = await response.AssertProblemAsync(HttpStatusCode.BadRequest);
        Assert.True(problem.GetProperty("errors").TryGetProperty("username", out _));
    }

    [Theory]
    [InlineData("abc")]
    [InlineData("Max.Lifter_92")]
    [InlineData("a2345678901234567890123456789012")] // 32 caractères
    public void Valid_usernames_match_the_rules(string username) =>
        Assert.Matches(AuthRules.UsernamePattern(), username);

    [Theory]
    [InlineData("court1")]       // moins de 8 caractères
    [InlineData("motdepasse")]   // pas de chiffre
    [InlineData("12345678")]     // pas de lettre
    public async Task Weak_password_returns_400(string password)
    {
        using var client = factory.CreateClient();
        var suffix = TestData.Unique();

        var response = await client.PostRegisterAsync($"{suffix}@example.com", $"user_{suffix}", password);

        var problem = await response.AssertProblemAsync(HttpStatusCode.BadRequest);
        Assert.True(problem.GetProperty("errors").TryGetProperty("password", out _));
    }

    [Fact]
    public async Task Username_availability_reports_free_taken_and_invalid()
    {
        using var client = factory.CreateClient();
        var existing = await client.RegisterAsync();

        var free = await client.GetFromJsonAsync<UsernameAvailabilityResponse>($"/auth/username-available?username=free_{TestData.Unique()}");
        var taken = await client.GetFromJsonAsync<UsernameAvailabilityResponse>($"/auth/username-available?username={existing.User.Username.ToUpperInvariant()}");
        var invalid = await client.GetAsync("/auth/username-available?username=_bad");
        var missing = await client.GetAsync("/auth/username-available");

        Assert.True(free!.Available);
        Assert.False(taken!.Available);
        await invalid.AssertProblemAsync(HttpStatusCode.BadRequest);
        await missing.AssertProblemAsync(HttpStatusCode.BadRequest);
    }
}
