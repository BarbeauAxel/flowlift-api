using System.Net;
using System.Net.Http.Json;
using Flowlift.Api.Common.Pagination;
using Flowlift.Api.Data.Seed;
using Flowlift.Api.Features.Sessions;
using Flowlift.Api.Features.Workouts;
using Flowlift.Tests.Data;

namespace Flowlift.Tests.Features.Workouts;

internal static class WorkoutApi
{
    public static object Line(Guid exerciseId, int? sets = null, int? reps = null, int? rest = null, Guid? id = null) =>
        new { id, exerciseId, targetSets = sets, targetReps = reps, restTimeSeconds = rest };

    public static object[] DefaultLines => [Line(SeedData.Exercises.BenchPress, 4, 8, 120), Line(SeedData.Exercises.Squat)];

    public static Task<HttpResponseMessage> PostWorkoutAsync(
        this HttpClient client,
        string name,
        object[]? lines = null,
        bool isPublic = false,
        Guid[]? tagIds = null,
        string? scheduledDay = null,
        bool isGlobal = false) =>
        client.PostAsJsonAsync("/workouts", new { name, scheduledDay, tagIds, isPublic, isGlobal, exercises = lines ?? DefaultLines });

    public static async Task<WorkoutDetailResponse> CreateWorkoutAsync(
        this HttpClient client,
        string name,
        object[]? lines = null,
        bool isPublic = false,
        Guid[]? tagIds = null,
        string? scheduledDay = null,
        bool isGlobal = false)
    {
        var response = await client.PostWorkoutAsync(name, lines, isPublic, tagIds, scheduledDay, isGlobal);
        Assert.Equal(HttpStatusCode.Created, response.StatusCode);
        return (await response.Content.ReadFromJsonAsync<WorkoutDetailResponse>(TestJson.Options))!;
    }

    public static Task<HttpResponseMessage> PutWorkoutAsync(
        this HttpClient client,
        Guid id,
        string name,
        object[] lines,
        bool isPublic = false,
        Guid[]? tagIds = null,
        string? scheduledDay = null) =>
        client.PutAsJsonAsync($"/workouts/{id}", new { name, scheduledDay, tagIds, isPublic, exercises = lines });

    public static async Task<WorkoutDetailResponse> GetWorkoutAsync(this HttpClient client, Guid id)
    {
        var response = await client.GetAsync($"/workouts/{id}");
        Assert.Equal(HttpStatusCode.OK, response.StatusCode);
        return (await response.Content.ReadFromJsonAsync<WorkoutDetailResponse>(TestJson.Options))!;
    }

    public static async Task<PagedResponse<WorkoutResponse>> ListWorkoutsAsync(this HttpClient client, string queryString)
    {
        var response = await client.GetAsync($"/workouts?{queryString}");
        Assert.Equal(HttpStatusCode.OK, response.StatusCode);
        return (await response.Content.ReadFromJsonAsync<PagedResponse<WorkoutResponse>>(TestJson.Options))!;
    }

    public static async Task<WorkoutDetailResponse> ReadWorkoutAsync(this HttpResponseMessage response, HttpStatusCode expected = HttpStatusCode.OK)
    {
        Assert.Equal(expected, response.StatusCode);
        return (await response.Content.ReadFromJsonAsync<WorkoutDetailResponse>(TestJson.Options))!;
    }

    /// <summary>Séance (terminée si <paramref name="duration"/> est fourni) d'un programme, avec des séries pesées.</summary>
    public static WorkoutSession Session(
        Guid userId,
        Guid workoutId,
        DateTimeOffset startedAt,
        TimeSpan? duration,
        params (SetType Type, int Reps, decimal Kg)[] sets)
    {
        var session = TestData.Session(userId, startedAt);
        session.WorkoutId = workoutId;
        session.EndedAt = startedAt + duration;
        if (sets.Length > 0)
        {
            session.Exercises =
            [
                new SessionExercise
                {
                    ExerciseId = SeedData.Exercises.BenchPress,
                    Order = 1,
                    Sets = [.. sets.Select((set, index) => new Set
                    {
                        Order = index + 1,
                        Type = set.Type,
                        Reps = set.Reps,
                        Values = [new SetValue { MetricId = SeedData.Metrics.Weight, Value = set.Kg }],
                    })],
                },
            ];
        }

        return session;
    }
}
