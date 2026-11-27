using Flowlift.Api.Features.Exercises;
using Flowlift.Api.Features.Sessions;
using Microsoft.EntityFrameworkCore;
using Microsoft.EntityFrameworkCore.Metadata.Builders;

namespace Flowlift.Api.Data.Configurations;

public sealed class SessionExerciseConfiguration : EntityConfiguration<SessionExercise>
{
    protected override void ConfigureEntity(EntityTypeBuilder<SessionExercise> builder)
    {
        builder.ToTable("session_exercises", table =>
            table.HasCheckConstraint("ck_session_exercises_order_positive", "\"order\" >= 0"));

        builder.Property(line => line.Score).HasColumnType("numeric");
        builder.Property(line => line.Feedback).HasMaxLength(SessionExercise.FeedbackMaxLength);

        builder.HasOne(line => line.WorkoutSession)
            .WithMany(session => session.Exercises)
            .HasForeignKey(line => line.WorkoutSessionId)
            .OnDelete(DeleteBehavior.Cascade);

        // Restrict : un exercice déjà réalisé ne se supprime que logiquement.
        builder.HasOne(line => line.Exercise)
            .WithMany()
            .HasForeignKey(line => line.ExerciseId)
            .OnDelete(DeleteBehavior.Restrict);

        builder.HasIndex(line => new { line.WorkoutSessionId, line.Order });

        builder.HasMany(line => line.Tags)
            .WithMany()
            .UsingEntity<Dictionary<string, object>>(
                "session_exercise_tags",
                right => right.HasOne<Tag>().WithMany().HasForeignKey("TagId").OnDelete(DeleteBehavior.Cascade),
                left => left.HasOne<SessionExercise>().WithMany().HasForeignKey("SessionExerciseId").OnDelete(DeleteBehavior.Cascade),
                join =>
                {
                    join.ToTable("session_exercise_tags");
                    join.HasKey("SessionExerciseId", "TagId");
                });
    }
}
