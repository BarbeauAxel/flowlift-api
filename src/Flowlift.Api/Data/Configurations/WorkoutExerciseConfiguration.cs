using Flowlift.Api.Features.Workouts;
using Microsoft.EntityFrameworkCore;
using Microsoft.EntityFrameworkCore.Metadata.Builders;

namespace Flowlift.Api.Data.Configurations;

public sealed class WorkoutExerciseConfiguration : EntityConfiguration<WorkoutExercise>
{
    protected override void ConfigureEntity(EntityTypeBuilder<WorkoutExercise> builder)
    {
        builder.ToTable("workout_exercises", table =>
        {
            table.HasCheckConstraint("ck_workout_exercises_order_positive", "\"order\" >= 0");
            table.HasCheckConstraint("ck_workout_exercises_target_sets_positive", "target_sets > 0");
            table.HasCheckConstraint("ck_workout_exercises_target_reps_positive", "target_reps > 0");
            table.HasCheckConstraint("ck_workout_exercises_rest_time_positive", "rest_time_seconds >= 0");
        });

        builder.HasOne(line => line.Workout)
            .WithMany(workout => workout.Exercises)
            .HasForeignKey(line => line.WorkoutId)
            .OnDelete(DeleteBehavior.Cascade);

        builder.HasOne(line => line.Exercise)
            .WithMany()
            .HasForeignKey(line => line.ExerciseId)
            .OnDelete(DeleteBehavior.Restrict);

        // Non unique : un réordonnancement passe par des états intermédiaires en doublon.
        builder.HasIndex(line => new { line.WorkoutId, line.Order });
    }
}
