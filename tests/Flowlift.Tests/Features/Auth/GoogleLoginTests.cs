using System.Net;
using System.Net.Http.Json;
using Flowlift.Api.Data.Seed;
using Flowlift.Api.Features.Auth;
using Flowlift.Api.Features.Auth.Google;
using Flowlift.Tests.Data;
using Microsoft.EntityFrameworkCore;

namespace Flowlift.Tests.Features.Auth;

[Collection(IntegrationCollection.Name)]
public sealed class GoogleLoginTests(FlowliftApiFactory factory)
{
    [Fact]
    public async Task New_google_user_without_username_gets_400_then_same_token_with_username_creates_account()
    {
        using var client = factory.CreateClient();
        var identity = NewIdentity(emailVerified: true);
        var idToken = factory.Google.Issue(identity);
        var username = $"G.{TestData.Unique()}";

        var first = await PostGoogleAsync(client, idToken, username: null);
        await first.AssertProblemAsync(HttpStatusCode.BadRequest, AuthErrorCodes.UsernameRequired);

        var created = await (await PostGoogleAsync(client, idToken, username)).ReadAuthAsync();

        Assert.Equal(username, created.User.Username);
        Assert.Equal(identity.Email.ToLowerInvariant(), created.User.Email);
        await using var db = factory.CreateDbContext();
        var user = await db.Users.Include(u => u.Roles).SingleAsync(u => u.Id == created.User.Id);
        Assert.Equal(identity.Subject, user.GoogleId);
        Assert.Null(user.PasswordHash);
        Assert.Equal([SeedData.Roles.User], user.Roles.Select(r => r.Id));
        Assert.Matches($"^[{FriendCode.Alphabet}]{{10}}$", user.FriendCode);
    }

    [Fact]
    public async Task Known_google_id_logs_in_and_ignores_username()
    {
        using var client = factory.CreateClient();
        var identity = NewIdentity(emailVerified: true);
        var created = await (await PostGoogleAsync(client, factory.Google.Issue(identity), $"g_{TestData.Unique()}")).ReadAuthAsync();

        var again = await (await PostGoogleAsync(client, factory.Google.Issue(identity), "autre_pseudo")).ReadAuthAsync();

        Assert.Equal(created.User, again.User);
    }

    [Fact]
    public async Task Verified_google_email_is_linked_to_existing_account()
    {
        using var client = factory.CreateClient();
        var registered = await client.RegisterAsync();
        var identity = new GoogleIdentity($"g-{TestData.Unique()}", registered.User.Email.ToUpperInvariant(), EmailVerified: true);

        var linked = await (await PostGoogleAsync(client, factory.Google.Issue(identity), username: null)).ReadAuthAsync();

        Assert.Equal(registered.User.Id, linked.User.Id);
        await using var db = factory.CreateDbContext();
        var user = await db.Users.SingleAsync(u => u.Id == registered.User.Id);
        Assert.Equal(identity.Subject, user.GoogleId);
        Assert.NotNull(user.PasswordHash); // la connexion par mot de passe reste possible
    }

    [Fact]
    public async Task Unverified_google_email_matching_an_account_is_refused_and_not_linked()
    {
        using var client = factory.CreateClient();
        var registered = await client.RegisterAsync();
        var identity = new GoogleIdentity($"g-{TestData.Unique()}", registered.User.Email, EmailVerified: false);

        var response = await PostGoogleAsync(client, factory.Google.Issue(identity), $"g_{TestData.Unique()}");

        await response.AssertProblemAsync(HttpStatusCode.Conflict, AuthErrorCodes.EmailTaken);
        await using var db = factory.CreateDbContext();
        Assert.Null((await db.Users.SingleAsync(u => u.Id == registered.User.Id)).GoogleId);
    }

    [Fact]
    public async Task New_google_user_with_taken_username_returns_409()
    {
        using var client = factory.CreateClient();
        var registered = await client.RegisterAsync();

        var response = await PostGoogleAsync(client, factory.Google.Issue(NewIdentity(emailVerified: true)), registered.User.Username.ToUpperInvariant());

        await response.AssertProblemAsync(HttpStatusCode.Conflict, AuthErrorCodes.UsernameTaken);
    }

    [Fact]
    public async Task Invalid_id_token_returns_401()
    {
        using var client = factory.CreateClient();

        var response = await PostGoogleAsync(client, "faux-jeton", $"g_{TestData.Unique()}");

        await response.AssertProblemAsync(HttpStatusCode.Unauthorized, AuthErrorCodes.InvalidGoogleToken);
    }

    [Fact]
    public async Task Real_validator_rejects_everything_while_no_client_id_is_configured()
    {
        var validator = new GoogleTokenValidator(
            new StaticOptionsMonitor<GoogleOptions>(new GoogleOptions()),
            TimeProvider.System,
            Microsoft.Extensions.Logging.Abstractions.NullLogger<GoogleTokenValidator>.Instance);

        Assert.Null(await validator.ValidateAsync("eyJhbGciOiJSUzI1NiJ9.e30.c2ln", CancellationToken.None));
    }

    private static GoogleIdentity NewIdentity(bool emailVerified) =>
        new($"g-{TestData.Unique()}", $"Google.{TestData.Unique()}@gmail.com", emailVerified);

    private static Task<HttpResponseMessage> PostGoogleAsync(HttpClient client, string idToken, string? username) =>
        client.PostAsJsonAsync("/auth/google", new { idToken, username });

    private sealed class StaticOptionsMonitor<T>(T value) : Microsoft.Extensions.Options.IOptionsMonitor<T>
    {
        public T CurrentValue => value;

        public T Get(string? name) => value;

        public IDisposable? OnChange(Action<T, string?> listener) => null;
    }
}
