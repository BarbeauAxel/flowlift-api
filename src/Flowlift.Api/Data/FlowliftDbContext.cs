using Flowlift.Api.Features.Exercises;
using Flowlift.Api.Features.Sessions;
using Flowlift.Api.Features.Users;
using Flowlift.Api.Features.Workouts;
using Microsoft.EntityFrameworkCore;

namespace Flowlift.Api.Data;

public sealed class FlowliftDbContext(DbContextOptions<FlowliftDbContext> options) : DbContext(options)
{
    // Users
    public DbSet<User> Users => Set<User>();
    public DbSet<Role> Roles => Set<Role>();
    public DbSet<Permission> Permissions => Set<Permission>();
    public DbSet<RefreshToken> RefreshTokens => Set<RefreshToken>();
    public DbSet<Measurement> Measurements => Set<Measurement>();
    public DbSet<Picture> Pictures => Set<Picture>();

    // Exercises
    public DbSet<Metric> Metrics => Set<Metric>();
    public DbSet<Tag> Tags => Set<Tag>();
    public DbSet<Exercise> Exercises => Set<Exercise>();
    public DbSet<ExerciseLike> ExerciseLikes => Set<ExerciseLike>();

    // Workouts
    public DbSet<Workout> Workouts => Set<Workout>();
    public DbSet<WorkoutExercise> WorkoutExercises => Set<WorkoutExercise>();
    public DbSet<WorkoutLike> WorkoutLikes => Set<WorkoutLike>();

    // Sessions
    public DbSet<WorkoutSession> WorkoutSessions => Set<WorkoutSession>();
    public DbSet<SessionExercise> SessionExercises => Set<SessionExercise>();
    public DbSet<Set> Sets => Set<Set>();
    public DbSet<SetValue> SetValues => Set<SetValue>();

    /// <summary>
    /// Texte sans accents (« Développé » → « Developpe ») : fonction SQL <c>f_unaccent</c>, enveloppe IMMUTABLE
    /// de l'extension unaccent créée par la migration ExerciseSearchAndImage (indexable). Requêtes LINQ uniquement.
    /// </summary>
    public static string Unaccent(string text) =>
        throw new InvalidOperationException("FlowliftDbContext.Unaccent n'est utilisable que dans une requête LINQ.");

    protected override void OnModelCreating(ModelBuilder modelBuilder)
    {
        modelBuilder.HasPostgresExtension("unaccent");
        modelBuilder.HasDbFunction(typeof(FlowliftDbContext).GetMethod(nameof(Unaccent))!)
            .HasName(UnaccentFunctionName)
            .IsBuiltIn(false);

        modelBuilder.ApplyConfigurationsFromAssembly(typeof(FlowliftDbContext).Assembly);
    }

    public const string UnaccentFunctionName = "f_unaccent";
}
