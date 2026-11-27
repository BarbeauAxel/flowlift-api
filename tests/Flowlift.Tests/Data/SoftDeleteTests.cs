using Flowlift.Api.Data;
using Flowlift.Api.Features.Sessions;
using Flowlift.Api.Features.Workouts;
using Microsoft.EntityFrameworkCore;

namespace Flowlift.Tests.Data;

[Collection(IntegrationCollection.Name)]
public sealed class SoftDeleteTests(FlowliftApiFactory factory)
{
    [Fact]
    public async Task Soft_deleted_exercise_and_workout_are_hidden_by_default_but_reachable_when_filter_is_ignored()
    {
        var (exerciseId, workoutId, _) = await CreateHistoryWithDeletedExerciseAndWorkoutAsync();

        await using var db = factory.CreateDbContext();

        Assert.False(await db.Exercises.AnyAsync(e => e.Id == exerciseId));
        Assert.False(await db.Workouts.AnyAsync(w => w.Id == workoutId));
        Assert.True(await db.Exercises.IgnoreQueryFilters([QueryFilters.SoftDelete]).AnyAsync(e => e.Id == exerciseId));
        Assert.True(await db.Workouts.IgnoreQueryFilters([QueryFilters.SoftDelete]).AnyAsync(w => w.Id == workoutId));
    }

    [Fact]
    public async Task Past_session_loads_its_deleted_exercise_and_workout_when_filter_is_ignored()
    {
        var (exerciseId, workoutId, sessionId) = await CreateHistoryWithDeletedExerciseAndWorkoutAsync();

        await using var db = factory.CreateDbContext();
        var session = await db.WorkoutSessions
            .IgnoreQueryFilters([QueryFilters.SoftDelete])
            .Include(s => s.Workout)
            .Include(s => s.Exercises).ThenInclude(line => line.Exercise)
            .SingleAsync(s => s.Id == sessionId);

        Assert.Equal(workoutId, session.Workout?.Id);
        var line = Assert.Single(session.Exercises);
        Assert.Equal(exerciseId, line.Exercise.Id);
        Assert.NotNull(line.Exercise.DeletedAt);
    }

    /// <summary>
    /// Documente le piège : SANS IgnoreQueryFilters, la séance perd silencieusement son exercice supprimé
    /// (INNER JOIN filtré) et son programme (null). Si ce test casse, EF a changé de comportement.
    /// </summary>
    [Fact]
    public async Task Past_session_silently_loses_deleted_exercise_and_workout_without_ignoring_filter()
    {
        var (_, _, sessionId) = await CreateHistoryWithDeletedExerciseAndWorkoutAsync();

        await using var db = factory.CreateDbContext();
        var session = await db.WorkoutSessions
            .Include(s => s.Workout)
            .Include(s => s.Exercises).ThenInclude(line => line.Exercise)
            .SingleAsync(s => s.Id == sessionId);

        Assert.NotNull(session.WorkoutId);
        Assert.Null(session.Workout);
        Assert.Empty(session.Exercises);
    }

    [Fact]
    public async Task Used_exercise_cannot_be_physically_deleted()
    {
        var (exerciseId, _, _) = await CreateHistoryWithDeletedExerciseAndWorkoutAsync();

        await using var db = factory.CreateDbContext();
        var exception = await Assert.ThrowsAsync<Npgsql.PostgresException>(() => db.Exercises
            .IgnoreQueryFilters([QueryFilters.SoftDelete])
            .Where(e => e.Id == exerciseId)
            .ExecuteDeleteAsync());

        Assert.Equal(Npgsql.PostgresErrorCodes.ForeignKeyViolation, exception.SqlState);
    }

    private async Task<(Guid ExerciseId, Guid WorkoutId, Guid SessionId)> CreateHistoryWithDeletedExerciseAndWorkoutAsync()
    {
        await using var db = factory.CreateDbContext();
        var now = factory.Time.GetUtcNow();
        var user = TestData.User();
        var exercise = TestData.Exercise(user.Id);
        var workout = new Workout
        {
            Name = "Programme supprimé",
            CreatedByUserId = user.Id,
            Exercises = [new WorkoutExercise { Exercise = exercise, Order = 1 }],
        };
        var session = TestData.Session(user.Id, now.AddDays(-7));
        session.Workout = workout;
        session.Name = workout.Name;
        session.Exercises = [new SessionExercise { Exercise = exercise, Order = 1 }];
        db.AddRange(user, exercise, workout, session);
        await db.SaveChangesAsync();

        exercise.DeletedAt = now;
        workout.DeletedAt = now;
        await db.SaveChangesAsync();

        return (exercise.Id, workout.Id, session.Id);
    }
}
