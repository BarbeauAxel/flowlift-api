using Flowlift.Api.Features.Exercises;
using Flowlift.Api.Features.Users;
using Microsoft.EntityFrameworkCore;
using Microsoft.EntityFrameworkCore.Metadata.Builders;

namespace Flowlift.Api.Data.Configurations;

public sealed class ExerciseLikeConfiguration : IEntityTypeConfiguration<ExerciseLike>
{
    public void Configure(EntityTypeBuilder<ExerciseLike> builder)
    {
        builder.ToTable("exercise_likes");

        builder.HasKey(like => new { like.UserId, like.ExerciseId });
        builder.Property(like => like.LikedAt).IsRequired();

        builder.HasOne<User>()
            .WithMany()
            .HasForeignKey(like => like.UserId)
            .OnDelete(DeleteBehavior.Cascade);

        builder.HasOne(like => like.Exercise)
            .WithMany()
            .HasForeignKey(like => like.ExerciseId)
            .OnDelete(DeleteBehavior.Cascade);
    }
}
