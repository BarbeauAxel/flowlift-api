using Flowlift.Api.Features.Exercises;
using Flowlift.Api.Features.Users;
using Flowlift.Api.Features.Workouts;
using Microsoft.EntityFrameworkCore;
using Microsoft.EntityFrameworkCore.Metadata.Builders;

namespace Flowlift.Api.Data.Configurations;

public sealed class WorkoutConfiguration : EntityConfiguration<Workout>
{
    protected override void ConfigureEntity(EntityTypeBuilder<Workout> builder)
    {
        builder.ToTable("workouts", table =>
        {
            table.HasCheckConstraint("ck_workouts_likes_count_positive", "likes_count >= 0");
            table.HasCheckConstraint("ck_workouts_global_is_public", "NOT is_global OR is_public");
            table.HasCheckConstraint("ck_workouts_not_forked_from_itself", "forked_from_workout_id <> id");
        });

        builder.Property(workout => workout.Name).HasMaxLength(Workout.NameMaxLength).IsRequired();
        builder.Property(workout => workout.ScheduledDay).HasConversion<string>().HasMaxLength(32);
        builder.Property(workout => workout.LikesCount).HasDefaultValue(0);

        // Les programmes publics survivent à la suppression du compte de leur créateur.
        builder.HasOne<User>()
            .WithMany()
            .HasForeignKey(workout => workout.CreatedByUserId)
            .OnDelete(DeleteBehavior.SetNull);

        builder.HasOne<Workout>()
            .WithMany()
            .HasForeignKey(workout => workout.ForkedFromWorkoutId)
            .OnDelete(DeleteBehavior.SetNull);

        builder.HasQueryFilter(QueryFilters.SoftDelete, workout => workout.DeletedAt == null);

        builder.HasMany(workout => workout.Tags)
            .WithMany()
            .UsingEntity<Dictionary<string, object>>(
                "workout_tags",
                right => right.HasOne<Tag>().WithMany().HasForeignKey("TagId").OnDelete(DeleteBehavior.Cascade),
                left => left.HasOne<Workout>().WithMany().HasForeignKey("WorkoutId").OnDelete(DeleteBehavior.Cascade),
                join =>
                {
                    join.ToTable("workout_tags");
                    join.HasKey("WorkoutId", "TagId");
                });
    }
}
