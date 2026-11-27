using System.Net;
using System.Net.Http.Headers;
using System.Net.Http.Json;
using Flowlift.Api.Common.Pagination;
using Flowlift.Api.Data.Seed;
using Flowlift.Api.Features.Sessions;
using Microsoft.AspNetCore.Mvc.Testing;

namespace Flowlift.Tests.Features.Sessions;

/// <summary>Construction des corps de PUT /sessions/{id}, comme les enverrait l'appli (elle génère les id).</summary>
internal static class SessionApi
{
    public static object Value(Guid metricId, decimal value) => new { metricId, value };

    public static object Kg(decimal value) => Value(SeedData.Metrics.Weight, value);

    public static object Set(Guid id, int? reps, params object[] values) => Set(id, "Normal", reps, values);

    public static object Set(Guid id, string type, int? reps, params object[] values) => new { id, type, reps, values };

    public static object Line(Guid id, Guid exerciseId, params object[] sets) => Line(id, exerciseId, null, sets);

    public static object Line(Guid id, Guid exerciseId, Guid[]? tagIds, params object[] sets) =>
        new { id, exerciseId, feedback = (string?)null, tagIds, sets };

    public static object Body(
        DateTimeOffset startedAt,
        DateTimeOffset? endedAt,
        object[] exercises,
        Guid? workoutId = null,
        string? name = null,
        Guid[]? tagIds = null,
        string? feedback = null) =>
        new { workoutId, name, startedAt, endedAt, feedback, tagIds, exercises };

    /// <summary>Séance terminée d'une heure : développé couché 2 séries (10×100, 8×80) = 1640 kg.</summary>
    public static object BenchSession(DateTimeOffset startedAt, Guid? workoutId = null) =>
        Body(startedAt, startedAt.AddHours(1),
            [Line(Guid.NewGuid(), SeedData.Exercises.BenchPress, Set(Guid.NewGuid(), 10, Kg(100)), Set(Guid.NewGuid(), 8, Kg(80)))],
            workoutId);

    public static Task<HttpResponseMessage> PutSessionAsync(this HttpClient client, Guid id, object body) =>
        client.PutAsJsonAsync($"/sessions/{id}", body);

    public static async Task<SessionDetailResponse> ReadSessionAsync(this HttpResponseMessage response, HttpStatusCode expected = HttpStatusCode.OK)
    {
        Assert.Equal(expected, response.StatusCode);
        return (await response.Content.ReadFromJsonAsync<SessionDetailResponse>(TestJson.Options))!;
    }

    public static async Task<SessionDetailResponse> SyncAsync(this HttpClient client, object body, Guid? id = null)
    {
        var response = await client.PutSessionAsync(id ?? Guid.NewGuid(), body);
        Assert.True(response.IsSuccessStatusCode, await response.Content.ReadAsStringAsync());
        return (await response.Content.ReadFromJsonAsync<SessionDetailResponse>(TestJson.Options))!;
    }

    public static async Task<PagedResponse<SessionListItem>> ListSessionsAsync(this HttpClient client, string queryString)
    {
        var response = await client.GetAsync($"/sessions?{queryString}");
        Assert.Equal(HttpStatusCode.OK, response.StatusCode);
        return (await response.Content.ReadFromJsonAsync<PagedResponse<SessionListItem>>(TestJson.Options))!;
    }

    public static async Task<HttpClient> RegisteredClientAsync(this WebApplicationFactory<Program> host)
    {
        var client = host.CreateClient();
        var auth = await client.RegisterAsync();
        client.DefaultRequestHeaders.Authorization = new AuthenticationHeaderValue("Bearer", auth.AccessToken);
        return client;
    }
}
