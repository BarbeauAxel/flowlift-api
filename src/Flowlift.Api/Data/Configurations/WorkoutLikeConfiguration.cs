using Flowlift.Api.Features.Users;
using Flowlift.Api.Features.Workouts;
using Microsoft.EntityFrameworkCore;
using Microsoft.EntityFrameworkCore.Metadata.Builders;

namespace Flowlift.Api.Data.Configurations;

public sealed class WorkoutLikeConfiguration : IEntityTypeConfiguration<WorkoutLike>
{
    public void Configure(EntityTypeBuilder<WorkoutLike> builder)
    {
        builder.ToTable("workout_likes");

        builder.HasKey(like => new { like.UserId, like.WorkoutId });
        builder.Property(like => like.LikedAt).IsRequired();

        builder.HasOne<User>()
            .WithMany()
            .HasForeignKey(like => like.UserId)
            .OnDelete(DeleteBehavior.Cascade);

        builder.HasOne(like => like.Workout)
            .WithMany()
            .HasForeignKey(like => like.WorkoutId)
            .OnDelete(DeleteBehavior.Cascade);
    }
}
