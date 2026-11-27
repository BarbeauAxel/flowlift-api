using System.Net;
using System.Net.Http.Json;
using Flowlift.Api.Features.Auth;
using Microsoft.EntityFrameworkCore;
using Microsoft.Extensions.Time.Testing;

namespace Flowlift.Tests.Features.Auth;

[Collection(IntegrationCollection.Name)]
public sealed class RefreshTokenTests(FlowliftApiFactory factory)
{
    [Fact]
    public async Task Refresh_rotates_the_token()
    {
        using var client = factory.CreateClient();
        var registered = await client.RegisterAsync();

        var refreshed = await (await client.PostRefreshAsync(registered.RefreshToken)).ReadAuthAsync();

        Assert.NotEqual(registered.RefreshToken, refreshed.RefreshToken);
        Assert.Equal(registered.User, refreshed.User);
        Assert.Equal(HttpStatusCode.OK, (await client.GetMeAsync(refreshed.AccessToken)).StatusCode);

        await using var db = factory.CreateDbContext();
        var old = await db.RefreshTokens.SingleAsync(t => t.TokenHash == TokenService.Hash(registered.RefreshToken));
        var replacement = await db.RefreshTokens.SingleAsync(t => t.TokenHash == TokenService.Hash(refreshed.RefreshToken));
        Assert.Equal(FlowliftApiFactory.FixedNow, old.RevokedAt);
        Assert.Equal(replacement.Id, old.ReplacedByTokenId);
        Assert.Null(replacement.RevokedAt);
    }

    [Fact]
    public async Task Token_replaced_10_seconds_ago_returns_409_refresh_in_progress_and_revokes_nothing()
    {
        var clock = new FakeTimeProvider(FlowliftApiFactory.FixedNow);
        await using var host = factory.WithClock(clock);
        using var client = host.CreateClient();
        var registered = await client.RegisterAsync();
        var rotated = await (await client.PostRefreshAsync(registered.RefreshToken)).ReadAuthAsync();

        clock.Advance(TimeSpan.FromSeconds(10));
        var concurrent = await client.PostRefreshAsync(registered.RefreshToken);

        await concurrent.AssertProblemAsync(HttpStatusCode.Conflict, AuthErrorCodes.RefreshInProgress);
        await using (var db = factory.CreateDbContext())
        {
            Assert.True(await db.RefreshTokens.AnyAsync(t => t.UserId == registered.User.Id && t.RevokedAt == null));
        }

        // L'appli réessaie avec le nouveau token : il fonctionne toujours.
        await (await client.PostRefreshAsync(rotated.RefreshToken)).ReadAuthAsync();
    }

    [Fact]
    public async Task Reusing_a_token_replaced_31_seconds_ago_revokes_every_session_of_the_user()
    {
        var clock = new FakeTimeProvider(FlowliftApiFactory.FixedNow);
        await using var host = factory.WithClock(clock);
        using var client = host.CreateClient();
        var registered = await client.RegisterAsync();
        var otherDevice = await (await client.PostLoginAsync(registered.User.Email)).ReadAuthAsync();
        var rotated = await (await client.PostRefreshAsync(registered.RefreshToken)).ReadAuthAsync();

        clock.Advance(TimeSpan.FromSeconds(31));
        var reuse = await client.PostRefreshAsync(registered.RefreshToken);

        await reuse.AssertProblemAsync(HttpStatusCode.Unauthorized, AuthErrorCodes.TokenReused);
        await (await client.PostRefreshAsync(rotated.RefreshToken)).AssertProblemAsync(HttpStatusCode.Unauthorized, AuthErrorCodes.InvalidRefreshToken);
        await (await client.PostRefreshAsync(otherDevice.RefreshToken)).AssertProblemAsync(HttpStatusCode.Unauthorized, AuthErrorCodes.InvalidRefreshToken);

        await using var db = factory.CreateDbContext();
        Assert.False(await db.RefreshTokens.AnyAsync(t => t.UserId == registered.User.Id && t.RevokedAt == null));
    }

    [Fact]
    public async Task Expired_refresh_token_returns_401()
    {
        var clock = new FakeTimeProvider(FlowliftApiFactory.FixedNow);
        await using var host = factory.WithClock(clock);
        using var client = host.CreateClient();
        var registered = await client.RegisterAsync();

        clock.Advance(TimeSpan.FromDays(30) + TimeSpan.FromSeconds(1));
        var response = await client.PostRefreshAsync(registered.RefreshToken);

        await response.AssertProblemAsync(HttpStatusCode.Unauthorized, AuthErrorCodes.InvalidRefreshToken);
    }

    [Fact]
    public async Task Unknown_refresh_token_returns_401()
    {
        using var client = factory.CreateClient();

        var response = await client.PostRefreshAsync("inconnu");

        await response.AssertProblemAsync(HttpStatusCode.Unauthorized, AuthErrorCodes.InvalidRefreshToken);
    }

    [Fact]
    public async Task Logout_then_refresh_returns_401()
    {
        using var client = factory.CreateClient();
        var registered = await client.RegisterAsync();

        var logout = await client.PostAsJsonAsync("/auth/logout", new { refreshToken = registered.RefreshToken });
        var refresh = await client.PostRefreshAsync(registered.RefreshToken);

        Assert.Equal(HttpStatusCode.NoContent, logout.StatusCode);
        await refresh.AssertProblemAsync(HttpStatusCode.Unauthorized, AuthErrorCodes.InvalidRefreshToken);
    }

    [Fact]
    public async Task Logout_with_unknown_token_is_silent()
    {
        using var client = factory.CreateClient();

        var logout = await client.PostAsJsonAsync("/auth/logout", new { refreshToken = "inconnu" });

        Assert.Equal(HttpStatusCode.NoContent, logout.StatusCode);
    }
}
