using System.Net;
using System.Net.Http.Json;
using Flowlift.Api.Common.Pagination;
using Flowlift.Api.Data.Seed;
using Flowlift.Api.Features.Exercises;

namespace Flowlift.Tests.Features.Exercises;

internal static class ExerciseApi
{
    public static Task<HttpResponseMessage> PostExerciseAsync(
        this HttpClient client,
        string label,
        Guid[]? tagIds = null,
        Guid[]? metricIds = null,
        bool isPublic = false,
        bool isGlobal = false,
        short difficulty = 2) =>
        client.PostAsJsonAsync("/exercises", new
        {
            label,
            difficulty,
            tagIds = tagIds ?? [SeedData.Tags.Chest],
            metricIds = metricIds ?? [SeedData.Metrics.Weight],
            isPublic,
            isGlobal,
        });

    public static async Task<ExerciseDetailResponse> CreateExerciseAsync(
        this HttpClient client,
        string label,
        Guid[]? tagIds = null,
        Guid[]? metricIds = null,
        bool isPublic = false,
        bool isGlobal = false)
    {
        var response = await client.PostExerciseAsync(label, tagIds, metricIds, isPublic, isGlobal);
        Assert.Equal(HttpStatusCode.Created, response.StatusCode);
        return (await response.Content.ReadFromJsonAsync<ExerciseDetailResponse>(TestJson.Options))!;
    }

    public static async Task<ExerciseDetailResponse> GetExerciseAsync(this HttpClient client, Guid id)
    {
        var response = await client.GetAsync($"/exercises/{id}");
        Assert.Equal(HttpStatusCode.OK, response.StatusCode);
        return (await response.Content.ReadFromJsonAsync<ExerciseDetailResponse>(TestJson.Options))!;
    }

    public static async Task<PagedResponse<ExerciseResponse>> ListExercisesAsync(this HttpClient client, string queryString)
    {
        var response = await client.GetAsync($"/exercises?{queryString}");
        Assert.Equal(HttpStatusCode.OK, response.StatusCode);
        return (await response.Content.ReadFromJsonAsync<PagedResponse<ExerciseResponse>>(TestJson.Options))!;
    }
}
