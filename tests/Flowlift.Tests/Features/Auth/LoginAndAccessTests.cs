using System.Net;
using System.Net.Http.Json;
using System.Text.Json;
using Flowlift.Api.Features.Auth;
using Flowlift.Api.Features.Auth.Google;
using Flowlift.Api.Features.Users;
using Flowlift.Tests.Data;
using Microsoft.AspNetCore.Identity;
using Microsoft.EntityFrameworkCore;
using Microsoft.Extensions.Time.Testing;

namespace Flowlift.Tests.Features.Auth;

[Collection(IntegrationCollection.Name)]
public sealed class LoginAndAccessTests(FlowliftApiFactory factory)
{
    [Fact]
    public async Task Register_then_login_then_call_protected_route()
    {
        using var client = factory.CreateClient();
        var registered = await client.RegisterAsync();

        var login = await (await client.PostLoginAsync(registered.User.Email.ToUpperInvariant())).ReadAuthAsync();
        var me = await client.GetMeAsync(login.AccessToken);

        Assert.Equal(registered.User.Id, login.User.Id);
        Assert.Equal(HttpStatusCode.OK, me.StatusCode);
        var body = await me.Content.ReadFromJsonAsync<JsonElement>();
        Assert.Equal(registered.User.Id, body.GetProperty("id").GetGuid());
    }

    [Fact]
    public async Task Protected_route_without_token_returns_401_problem_details()
    {
        using var client = factory.CreateClient();

        var response = await client.GetMeAsync(accessToken: null);

        await response.AssertProblemAsync(HttpStatusCode.Unauthorized);
        Assert.Contains("Bearer", response.Headers.WwwAuthenticate.ToString());
    }

    [Fact]
    public async Task Protected_route_with_garbage_token_returns_401()
    {
        using var client = factory.CreateClient();

        var response = await client.GetMeAsync("pas.un.jwt");

        await response.AssertProblemAsync(HttpStatusCode.Unauthorized);
    }

    [Fact]
    public async Task Access_token_expires_after_15_minutes()
    {
        var clock = new FakeTimeProvider(FlowliftApiFactory.FixedNow);
        await using var host = factory.WithClock(clock);
        using var client = host.CreateClient();
        var auth = await client.RegisterAsync();

        clock.Advance(TimeSpan.FromMinutes(14));
        Assert.Equal(HttpStatusCode.OK, (await client.GetMeAsync(auth.AccessToken)).StatusCode);

        clock.Advance(TimeSpan.FromMinutes(2)); // 16 min : au-delà de l'expiration + 30 s de tolérance
        var expired = await client.GetMeAsync(auth.AccessToken);
        await expired.AssertProblemAsync(HttpStatusCode.Unauthorized);
    }

    [Fact]
    public async Task Unknown_email_and_wrong_password_return_the_same_401()
    {
        using var client = factory.CreateClient();
        var registered = await client.RegisterAsync();

        var unknownEmail = await client.PostLoginAsync($"{TestData.Unique()}@example.com");
        var wrongPassword = await client.PostLoginAsync(registered.User.Email, "Mauvais1234");

        var first = await unknownEmail.AssertProblemAsync(HttpStatusCode.Unauthorized, AuthErrorCodes.InvalidCredentials);
        var second = await wrongPassword.AssertProblemAsync(HttpStatusCode.Unauthorized, AuthErrorCodes.InvalidCredentials);
        Assert.Equal(WithoutRequestIds(first), WithoutRequestIds(second));
    }

    [Fact]
    public async Task Google_only_account_cannot_login_with_password()
    {
        using var client = factory.CreateClient();
        var identity = new GoogleIdentity($"g-{TestData.Unique()}", $"{TestData.Unique()}@gmail.com", true);
        var idToken = factory.Google.Issue(identity);
        await (await client.PostAsJsonAsync("/auth/google", new { idToken, username = $"g_{TestData.Unique()}" })).ReadAuthAsync();

        var response = await client.PostLoginAsync(identity.Email, AuthApi.Password);

        await response.AssertProblemAsync(HttpStatusCode.Unauthorized, AuthErrorCodes.InvalidCredentials);
    }

    [Fact]
    public async Task Login_rehashes_password_when_algorithm_is_outdated()
    {
        using var client = factory.CreateClient();
        var registered = await client.RegisterAsync();
        var v2Hasher = new PasswordHasher<User>(Microsoft.Extensions.Options.Options.Create(
            new PasswordHasherOptions { CompatibilityMode = PasswordHasherCompatibilityMode.IdentityV2 }));
        await using (var db = factory.CreateDbContext())
        {
            var user = await db.Users.SingleAsync(u => u.Id == registered.User.Id);
            user.PasswordHash = v2Hasher.HashPassword(user, AuthApi.Password);
            await db.SaveChangesAsync();
        }

        await (await client.PostLoginAsync(registered.User.Email)).ReadAuthAsync();

        await using (var db = factory.CreateDbContext())
        {
            var hash = Convert.FromBase64String((await db.Users.SingleAsync(u => u.Id == registered.User.Id)).PasswordHash!);
            Assert.Equal(0x01, hash[0]); // format Identity V3
        }
    }

    [Fact]
    public async Task Unknown_route_without_token_returns_401()
    {
        using var client = factory.CreateClient();

        var response = await client.GetAsync("/does-not-exist");

        await response.AssertProblemAsync(HttpStatusCode.Unauthorized);
    }

    /// <summary>Corps de la réponse sans requestId/traceId (propres à chaque requête).</summary>
    private static string WithoutRequestIds(JsonElement problem) =>
        string.Join("|", problem.EnumerateObject()
            .Where(property => property.Name is not ("requestId" or "traceId"))
            .Select(property => $"{property.Name}={property.Value}"));
}
