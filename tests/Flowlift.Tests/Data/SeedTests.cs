using Flowlift.Api.Data;
using Flowlift.Api.Data.Seed;
using Microsoft.EntityFrameworkCore;
using Microsoft.Extensions.DependencyInjection;
using Microsoft.Extensions.Logging.Abstractions;
using Microsoft.Extensions.Time.Testing;

namespace Flowlift.Tests.Data;

[Collection(IntegrationCollection.Name)]
public sealed class SeedTests(FlowliftApiFactory factory)
{
    [Fact]
    public async Task Seed_runs_at_startup_in_Testing_environment()
    {
        // Accéder aux services démarre l'hôte, donc le seed de démarrage.
        _ = factory.Services.GetRequiredService<FlowliftDbContext>();

        await using var db = factory.CreateDbContext();
        Assert.Equal(SeedData.ExerciseList.Count, await db.Exercises.CountAsync(e => e.IsGlobal));
        Assert.Equal(SeedData.WorkoutList.Count, await db.Workouts.CountAsync(w => w.IsGlobal));
        Assert.Equal(["admin", "user"], await db.Roles.OrderBy(r => r.Name).Select(r => r.Name).ToListAsync());
        Assert.Equal(3, await db.Metrics.CountAsync(m => m.Key == "weight" || m.Key == "duration" || m.Key == "distance"));
    }

    [Fact]
    public async Task Seed_is_idempotent_second_run_changes_nothing()
    {
        await RunSeedAsync(new FakeTimeProvider(FlowliftApiFactory.FixedNow.AddDays(1)));
        var before = await SnapshotAsync();

        // Seconde exécution avec une horloge plus tardive : la moindre réécriture changerait updated_at.
        var changes = await RunSeedAsync(new FakeTimeProvider(FlowliftApiFactory.FixedNow.AddDays(2)));
        var after = await SnapshotAsync();

        Assert.Equal(0, changes);
        Assert.Equal(before, after);
    }

    [Fact]
    public async Task Seeded_exercises_have_expected_metrics()
    {
        await RunSeedAsync(factory.Time);

        await using var db = factory.CreateDbContext();
        var metricsByExercise = await db.Exercises
            .Where(e => e.IsGlobal)
            .Select(e => new { e.Id, Keys = e.Metrics.Select(m => m.Key).OrderBy(k => k).ToList() })
            .ToDictionaryAsync(e => e.Id, e => e.Keys);

        Assert.Equal(["weight"], metricsByExercise[SeedData.Exercises.BenchPress]);
        Assert.Equal(["duration"], metricsByExercise[SeedData.Exercises.Plank]);
        Assert.Empty(metricsByExercise[SeedData.Exercises.PullUp]);
    }

    private async Task<int> RunSeedAsync(TimeProvider time)
    {
        await using var db = factory.CreateDbContext(time);
        return await new DatabaseSeeder(db, NullLogger<DatabaseSeeder>.Instance).SeedAsync();
    }

    /// <summary>Photographie textuelle de toutes les données du seed (valeurs, liens N-N, horodatages).</summary>
    private async Task<List<string>> SnapshotAsync()
    {
        await using var db = factory.CreateDbContext();
        var rows = new List<string>();

        rows.AddRange(await db.Permissions.Select(p => $"permission|{p.Id}|{p.Slug}|{p.CreatedAt:O}|{p.UpdatedAt:O}").ToListAsync());
        rows.AddRange(await db.Roles.Select(r => $"role|{r.Id}|{r.Name}|{r.UpdatedAt:O}|{string.Join(",", r.Permissions.OrderBy(p => p.Id).Select(p => p.Id))}").ToListAsync());
        rows.AddRange(await db.Metrics.Select(m => $"metric|{m.Id}|{m.Key}|{m.Label}|{m.Unit}|{m.UpdatedAt:O}").ToListAsync());
        rows.AddRange(await db.Tags.Where(t => t.CreatedByUserId == null).Select(t => $"tag|{t.Id}|{t.Label}|{t.Type}|{t.UpdatedAt:O}").ToListAsync());
        rows.AddRange(await db.Exercises.IgnoreQueryFilters([QueryFilters.SoftDelete]).Where(e => e.IsGlobal)
            .Select(e => $"exercise|{e.Id}|{e.Label}|{e.Difficulty}|{e.UpdatedAt:O}|{string.Join(",", e.Tags.OrderBy(t => t.Id).Select(t => t.Id))}|{string.Join(",", e.Metrics.OrderBy(m => m.Id).Select(m => m.Id))}")
            .ToListAsync());
        rows.AddRange(await db.Workouts.IgnoreQueryFilters([QueryFilters.SoftDelete]).Where(w => w.IsGlobal)
            .Select(w => $"workout|{w.Id}|{w.Name}|{w.UpdatedAt:O}|{string.Join(",", w.Tags.OrderBy(t => t.Id).Select(t => t.Id))}")
            .ToListAsync());
        rows.AddRange(await db.WorkoutExercises.Where(l => SeedData.WorkoutList.Select(w => w.Id).Contains(l.WorkoutId))
            .Select(l => $"line|{l.Id}|{l.WorkoutId}|{l.ExerciseId}|{l.Order}|{l.TargetSets}|{l.TargetReps}|{l.RestTimeSeconds}|{l.UpdatedAt:O}")
            .ToListAsync());

        rows.Sort(StringComparer.Ordinal);
        return rows;
    }
}
