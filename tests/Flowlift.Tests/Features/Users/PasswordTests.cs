using System.Net;
using System.Net.Http.Headers;
using System.Net.Http.Json;
using Flowlift.Api.Features.Auth;
using Flowlift.Api.Features.Auth.Google;
using Flowlift.Api.Features.Users;
using Flowlift.Tests.Data;

namespace Flowlift.Tests.Features.Users;

[Collection(IntegrationCollection.Name)]
public sealed class PasswordTests(FlowliftApiFactory factory)
{
    private const string NewPassword = "Nouveau2026";

    [Fact]
    public async Task Change_with_correct_current_password_revokes_old_sessions_and_returns_new_tokens()
    {
        var (client, auth) = await factory.CreateUserAsync();
        var otherDevice = await (await client.PostLoginAsync(auth.User.Email)).ReadAuthAsync();

        var response = await client.PutAsJsonAsync("/me/password", new { currentPassword = AuthApi.Password, newPassword = NewPassword });

        var tokens = await response.ReadAuthAsync();
        Assert.Equal(auth.User.Id, tokens.User.Id);
        await (await client.PostRefreshAsync(auth.RefreshToken)).AssertProblemAsync(HttpStatusCode.Unauthorized);
        await (await client.PostRefreshAsync(otherDevice.RefreshToken)).AssertProblemAsync(HttpStatusCode.Unauthorized);
        await (await client.PostRefreshAsync(tokens.RefreshToken)).ReadAuthAsync();

        await (await client.PostLoginAsync(auth.User.Email, AuthApi.Password)).AssertProblemAsync(HttpStatusCode.Unauthorized);
        await (await client.PostLoginAsync(auth.User.Email, NewPassword)).ReadAuthAsync();
    }

    [Theory]
    [InlineData("Mauvais1234")]
    [InlineData(null)]
    public async Task Change_with_wrong_or_missing_current_password_returns_401(string? currentPassword)
    {
        var (client, auth) = await factory.CreateUserAsync();

        var response = await client.PutAsJsonAsync("/me/password", new { currentPassword, newPassword = NewPassword });

        await response.AssertProblemAsync(HttpStatusCode.Unauthorized, AuthErrorCodes.InvalidCredentials);
        await (await client.PostRefreshAsync(auth.RefreshToken)).ReadAuthAsync(); // rien n'a été révoqué
    }

    [Fact]
    public async Task Weak_new_password_returns_400()
    {
        var (client, _) = await factory.CreateUserAsync();

        var response = await client.PutAsJsonAsync("/me/password", new { currentPassword = AuthApi.Password, newPassword = "faible" });

        var problem = await response.AssertProblemAsync(HttpStatusCode.BadRequest);
        Assert.True(problem.GetProperty("errors").TryGetProperty("newPassword", out _));
    }

    [Fact]
    public async Task Google_only_account_can_set_a_password_without_current_password()
    {
        using var client = factory.CreateClient();
        var identity = new GoogleIdentity($"g-{TestData.Unique()}", $"{TestData.Unique()}@gmail.com", true);
        var google = await (await client.PostAsJsonAsync("/auth/google", new { idToken = factory.Google.Issue(identity), username = $"g_{TestData.Unique()}" })).ReadAuthAsync();
        client.DefaultRequestHeaders.Authorization = new AuthenticationHeaderValue("Bearer", google.AccessToken);

        var response = await client.PutAsJsonAsync("/me/password", new { newPassword = NewPassword });

        await response.ReadAuthAsync();
        await (await client.PostRefreshAsync(google.RefreshToken)).AssertProblemAsync(HttpStatusCode.Unauthorized);
        await (await client.PostLoginAsync(identity.Email, NewPassword)).ReadAuthAsync();
        var me = await client.GetFromJsonAsync<MeResponse>("/me", TestJson.Options);
        Assert.True(me!.HasPassword);
        Assert.True(me.GoogleLinked);
    }
}
