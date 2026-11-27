using Flowlift.Api.Features.Workouts;
using Microsoft.EntityFrameworkCore;

namespace Flowlift.Api.Data.Seed;

/// <summary>
/// Seed idempotent des données de référence (<see cref="SeedData"/>) : insertion ou mise à jour par Id
/// fixe, collections N-N synchronisées. Une seconde exécution ne modifie rien (UpdatedAt inchangé).
/// Ne touche jamais à DeletedAt : un élément global supprimé logiquement par un admin le reste.
/// Le tout est enregistré en un seul SaveChanges, donc dans une seule transaction.
/// </summary>
public sealed partial class DatabaseSeeder(FlowliftDbContext db, ILogger<DatabaseSeeder> logger)
{
    /// <returns>Nombre de lignes insérées, modifiées ou supprimées (0 si la base était déjà à jour).</returns>
    public async Task<int> SeedAsync(CancellationToken cancellationToken = default)
    {
        var pending = (await db.Database.GetPendingMigrationsAsync(cancellationToken)).ToList();
        if (pending.Count > 0)
        {
            throw new InvalidOperationException(
                $"Migrations en attente ({string.Join(", ", pending)}) : lancez « dotnet ef database update » avant le seed.");
        }

        var permissions = await UpsertAsync(db.Permissions, SeedData.PermissionList, (entity, seed) =>
            entity.Slug = seed.Slug, cancellationToken);

        await UpsertAsync(db.Roles.Include(role => role.Permissions), SeedData.RoleList, (entity, seed) =>
        {
            entity.Name = seed.Name;
            SyncCollection(entity.Permissions, seed.PermissionIds.Select(id => permissions[id]));
        }, cancellationToken);

        var metrics = await UpsertAsync(db.Metrics, SeedData.MetricList, (entity, seed) =>
        {
            entity.Key = seed.Key;
            entity.Label = seed.Label;
            entity.Unit = seed.Unit;
        }, cancellationToken);

        var tags = await UpsertAsync(db.Tags, SeedData.TagList, (entity, seed) =>
        {
            entity.Label = seed.Label;
            entity.Type = seed.Type;
            entity.CreatedByUserId = null;
        }, cancellationToken);

        var exercises = db.Exercises
            .IgnoreQueryFilters([QueryFilters.SoftDelete])
            .Include(exercise => exercise.Metrics)
            .Include(exercise => exercise.Tags)
            .AsSplitQuery();
        await UpsertAsync(exercises, SeedData.ExerciseList, (entity, seed) =>
        {
            entity.Label = seed.Label;
            entity.Difficulty = seed.Difficulty;
            entity.IsPublic = true;
            entity.IsGlobal = true;
            entity.CreatedByUserId = null;
            SyncCollection(entity.Metrics, seed.MetricIds.Select(id => metrics[id]));
            SyncCollection(entity.Tags, seed.TagIds.Select(id => tags[id]));
        }, cancellationToken);

        var workouts = db.Workouts
            .IgnoreQueryFilters([QueryFilters.SoftDelete])
            .Include(workout => workout.Tags)
            .Include(workout => workout.Exercises)
            .AsSplitQuery();
        await UpsertAsync(workouts, SeedData.WorkoutList, (entity, seed) =>
        {
            entity.Name = seed.Name;
            entity.IsPublic = true;
            entity.IsGlobal = true;
            entity.CreatedByUserId = null;
            SyncCollection(entity.Tags, seed.TagIds.Select(id => tags[id]));
            SyncWorkoutExercises(entity, seed);
        }, cancellationToken);

        var changes = await db.SaveChangesAsync(cancellationToken);
        LogSeeded(changes);
        return changes;
    }

    /// <summary>Charge les entités existantes par Id, crée les manquantes, applique les valeurs du seed.</summary>
    private async Task<Dictionary<Guid, TEntity>> UpsertAsync<TEntity, TSeed>(
        IQueryable<TEntity> query,
        IReadOnlyList<TSeed> seeds,
        Action<TEntity, TSeed> apply,
        CancellationToken cancellationToken)
        where TEntity : Entity, new()
        where TSeed : ISeed
    {
        var seedIds = seeds.Select(seed => seed.Id).ToList();
        var entities = await query
            .Where(entity => seedIds.Contains(entity.Id))
            .ToDictionaryAsync(entity => entity.Id, cancellationToken);

        foreach (var seed in seeds)
        {
            var id = seed.Id;
            if (!entities.TryGetValue(id, out var entity))
            {
                entity = new TEntity { Id = id };
                db.Add(entity);
                entities[id] = entity;
            }

            apply(entity, seed);
        }

        return entities;
    }

    /// <summary>Ajoute les éléments manquants et retire les éléments en trop, sans toucher aux autres.</summary>
    private static void SyncCollection<T>(List<T> current, IEnumerable<T> desired)
        where T : Entity
    {
        var target = desired.ToList();
        current.RemoveAll(item => target.All(wanted => wanted.Id != item.Id));
        current.AddRange(target.Where(wanted => current.All(item => item.Id != wanted.Id)));
    }

    private void SyncWorkoutExercises(Workout workout, WorkoutSeed seed)
    {
        workout.Exercises.RemoveAll(line => seed.Exercises.All(wanted => wanted.Id != line.Id));

        for (var index = 0; index < seed.Exercises.Length; index++)
        {
            var wanted = seed.Exercises[index];
            var line = workout.Exercises.FirstOrDefault(existing => existing.Id == wanted.Id);
            if (line is null)
            {
                line = new WorkoutExercise { Id = wanted.Id, WorkoutId = workout.Id };
                db.Add(line);
                workout.Exercises.Add(line);
            }

            line.ExerciseId = wanted.ExerciseId;
            line.Order = index + 1;
            line.TargetSets = wanted.TargetSets;
            line.TargetReps = wanted.TargetReps;
            line.RestTimeSeconds = wanted.RestTimeSeconds;
        }
    }

    [LoggerMessage(Level = LogLevel.Information, Message = "Seed terminé : {Changes} ligne(s) écrite(s)")]
    private partial void LogSeeded(int changes);
}
