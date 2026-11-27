using System.Net.Http.Json;
using Flowlift.Api.Data.Seed;
using Flowlift.Api.Features.Sessions;
using Flowlift.Api.Features.Users;
using Flowlift.Tests.Data;

namespace Flowlift.Tests.Features.Users;

[Collection(IntegrationCollection.Name)]
public sealed class StatsTests(FlowliftApiFactory factory)
{
    [Fact]
    public async Task Stats_count_finished_sessions_only_and_exclude_warmups_from_volume()
    {
        var (client, auth) = await factory.CreateUserAsync();
        var (_, other) = await factory.CreateUserAsync();
        var start = FlowliftApiFactory.FixedNow.AddDays(-3);

        await using (var db = factory.CreateDbContext())
        {
            db.WorkoutSessions.AddRange(
                // Terminée, 1 h : 10×100 + 8×80 (dégressive) = 1640 kg ; échauffement, série sans reps et gainage exclus.
                Session(auth.User.Id, start, TimeSpan.FromHours(1),
                    Line(SeedData.Exercises.BenchPress,
                        Weighted(SetType.Warmup, 10, 40m),
                        Weighted(SetType.Normal, 10, 100m),
                        Weighted(SetType.Drop, 8, 80m),
                        Weighted(SetType.Normal, reps: null, 100m)),
                    Line(SeedData.Exercises.Plank,
                        new Set { Order = 1, Values = [new SetValue { MetricId = SeedData.Metrics.Duration, Value = 60m }] })),
                // Terminée, 30 min : 5×100 = 500 kg (série à l'échec comptée).
                Session(auth.User.Id, start.AddDays(1), TimeSpan.FromMinutes(30),
                    Line(SeedData.Exercises.Squat, Weighted(SetType.Failure, 5, 100m))),
                // En cours : exclue.
                Session(auth.User.Id, start.AddDays(2), duration: null,
                    Line(SeedData.Exercises.Squat, Weighted(SetType.Normal, 10, 100m))),
                // Séance d'un autre utilisateur : exclue.
                Session(other.User.Id, start, TimeSpan.FromHours(2),
                    Line(SeedData.Exercises.Squat, Weighted(SetType.Normal, 10, 200m))));
            await db.SaveChangesAsync();
        }

        var stats = await client.GetFromJsonAsync<MeStatsResponse>("/me/stats");

        Assert.Equal(new MeStatsResponse(2, 5400, 2140m), stats);
    }

    [Fact]
    public async Task Stats_are_zero_without_sessions()
    {
        var (client, _) = await factory.CreateUserAsync();

        var stats = await client.GetFromJsonAsync<MeStatsResponse>("/me/stats");

        Assert.Equal(new MeStatsResponse(0, 0, 0m), stats);
    }

    private static WorkoutSession Session(Guid userId, DateTimeOffset startedAt, TimeSpan? duration, params SessionExercise[] lines)
    {
        var session = TestData.Session(userId, startedAt);
        session.EndedAt = startedAt + duration;
        session.Exercises = [.. lines];
        return session;
    }

    private static SessionExercise Line(Guid exerciseId, params Set[] sets)
    {
        for (var i = 0; i < sets.Length; i++)
        {
            sets[i].Order = i + 1;
        }

        return new SessionExercise { ExerciseId = exerciseId, Order = 1, Sets = [.. sets] };
    }

    private static Set Weighted(SetType type, int? reps, decimal kg) => new()
    {
        Type = type,
        Reps = reps,
        Values = [new SetValue { MetricId = SeedData.Metrics.Weight, Value = kg }],
    };
}
