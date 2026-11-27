using Flowlift.Api.Features.Exercises;
using Flowlift.Api.Features.Sessions;
using Flowlift.Api.Features.Users;
using Microsoft.EntityFrameworkCore;
using Microsoft.EntityFrameworkCore.Metadata.Builders;

namespace Flowlift.Api.Data.Configurations;

public sealed class WorkoutSessionConfiguration : EntityConfiguration<WorkoutSession>
{
    protected override void ConfigureEntity(EntityTypeBuilder<WorkoutSession> builder)
    {
        builder.ToTable("workout_sessions", table =>
            table.HasCheckConstraint("ck_workout_sessions_ended_after_started", "ended_at IS NULL OR ended_at >= started_at"));

        builder.Property(session => session.Name).HasMaxLength(WorkoutSession.NameMaxLength).IsRequired();
        builder.Property(session => session.StartedAt).IsRequired();
        builder.Property(session => session.Feedback).HasMaxLength(WorkoutSession.FeedbackMaxLength);
        builder.Property(session => session.Score).HasColumnType("numeric");

        builder.HasOne<User>()
            .WithMany()
            .HasForeignKey(session => session.UserId)
            .OnDelete(DeleteBehavior.Cascade);

        // Restrict : un programme déjà joué ne se supprime que logiquement.
        builder.HasOne(session => session.Workout)
            .WithMany()
            .HasForeignKey(session => session.WorkoutId)
            .OnDelete(DeleteBehavior.Restrict);

        // Historique d'un utilisateur, du plus récent au plus ancien. Couvre aussi la FK user_id.
        builder.HasIndex(session => new { session.UserId, session.StartedAt })
            .IsDescending(false, true);

        builder.HasMany(session => session.Tags)
            .WithMany()
            .UsingEntity<Dictionary<string, object>>(
                "workout_session_tags",
                right => right.HasOne<Tag>().WithMany().HasForeignKey("TagId").OnDelete(DeleteBehavior.Cascade),
                left => left.HasOne<WorkoutSession>().WithMany().HasForeignKey("WorkoutSessionId").OnDelete(DeleteBehavior.Cascade),
                join =>
                {
                    join.ToTable("workout_session_tags");
                    join.HasKey("WorkoutSessionId", "TagId");
                });
    }
}
