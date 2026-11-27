using System.Collections.Concurrent;
using System.Net;
using System.Net.Http.Headers;
using System.Net.Http.Json;
using System.Text.Json;
using Flowlift.Api.Common.Auth;
using Flowlift.Api.Features.Auth;
using Flowlift.Api.Features.Auth.Google;
using Flowlift.Tests.Data;
using Microsoft.AspNetCore.Builder;
using Microsoft.AspNetCore.Hosting;
using Microsoft.AspNetCore.Http;

namespace Flowlift.Tests;

/// <summary>Validateur Google simulé : seuls les idTokens émis par <see cref="Issue"/> sont acceptés.</summary>
public sealed class FakeGoogleTokenValidator : IGoogleTokenValidator
{
    private readonly ConcurrentDictionary<string, GoogleIdentity> _tokens = new();

    public string Issue(GoogleIdentity identity)
    {
        var idToken = $"google-id-token-{Guid.NewGuid():N}";
        _tokens[idToken] = identity;
        return idToken;
    }

    public Task<GoogleIdentity?> ValidateAsync(string idToken, CancellationToken cancellationToken) =>
        Task.FromResult(_tokens.GetValueOrDefault(idToken));
}

/// <summary>
/// Routes protégées ajoutées uniquement dans les tests : la FallbackPolicy (connexion exigée) et
/// RequirePermission s'y appliquent comme sur une route de l'API.
/// </summary>
internal sealed class AuthTestEndpointsStartupFilter : IStartupFilter
{
    public const string MePath = "/_test/auth/me";
    public const string ManageGlobalPath = "/_test/auth/manage-global";

    public Action<IApplicationBuilder> Configure(Action<IApplicationBuilder> next) => app =>
    {
        next(app);
        app.UseRouting();
        app.UseAuthorization();
        app.UseEndpoints(endpoints =>
        {
            endpoints.MapGet(MePath, (ICurrentUser user) => new { id = user.Id });
            endpoints.MapGet(ManageGlobalPath, () => "ok").RequirePermission("exercises.manage_global");
        });
    };
}

internal static class AuthApi
{
    public const string Password = "Motdepasse1";

    public static async Task<HttpResponseMessage> PostRegisterAsync(this HttpClient client, string email, string username, string password = Password) =>
        await client.PostAsJsonAsync("/auth/register", new { email, username, password });

    /// <summary>Inscrit un utilisateur unique et renvoie ses jetons.</summary>
    public static async Task<AuthResponse> RegisterAsync(this HttpClient client, string? email = null, string? username = null)
    {
        var suffix = TestData.Unique();
        var response = await client.PostRegisterAsync(email ?? $"{suffix}@example.com", username ?? $"user_{suffix}");
        Assert.Equal(HttpStatusCode.Created, response.StatusCode);
        return (await response.Content.ReadFromJsonAsync<AuthResponse>())!;
    }

    public static async Task<HttpResponseMessage> PostLoginAsync(this HttpClient client, string email, string password = Password) =>
        await client.PostAsJsonAsync("/auth/login", new { email, password });

    public static async Task<HttpResponseMessage> PostRefreshAsync(this HttpClient client, string refreshToken) =>
        await client.PostAsJsonAsync("/auth/refresh", new { refreshToken });

    public static async Task<HttpResponseMessage> GetMeAsync(this HttpClient client, string? accessToken)
    {
        using var request = new HttpRequestMessage(HttpMethod.Get, AuthTestEndpointsStartupFilter.MePath);
        if (accessToken is not null)
        {
            request.Headers.Authorization = new AuthenticationHeaderValue("Bearer", accessToken);
        }

        return await client.SendAsync(request);
    }

    public static async Task<AuthResponse> ReadAuthAsync(this HttpResponseMessage response, HttpStatusCode expected = HttpStatusCode.OK)
    {
        Assert.Equal(expected, response.StatusCode);
        return (await response.Content.ReadFromJsonAsync<AuthResponse>())!;
    }

    /// <summary>Vérifie un ProblemDetails avec le statut et le code d'erreur attendus.</summary>
    public static async Task<JsonElement> AssertProblemAsync(this HttpResponseMessage response, HttpStatusCode status, string? code = null)
    {
        Assert.Equal(status, response.StatusCode);
        Assert.Equal("application/problem+json", response.Content.Headers.ContentType?.MediaType);
        var problem = await response.Content.ReadFromJsonAsync<JsonElement>();
        Assert.Equal((int)status, problem.GetProperty("status").GetInt32());
        if (code is not null)
        {
            Assert.Equal(code, problem.GetProperty("code").GetString());
        }

        return problem;
    }
}
