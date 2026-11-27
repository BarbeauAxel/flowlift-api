using Flowlift.Api.Features.Users;
using Microsoft.EntityFrameworkCore;
using Microsoft.EntityFrameworkCore.Metadata.Builders;

namespace Flowlift.Api.Data.Configurations;

public sealed class PictureConfiguration : EntityConfiguration<Picture>
{
    protected override void ConfigureEntity(EntityTypeBuilder<Picture> builder)
    {
        builder.ToTable("pictures", table =>
            table.HasCheckConstraint("ck_pictures_single_owner", "num_nonnulls(exercise_id, workout_session_id) <= 1"));

        builder.Property(picture => picture.Path).HasMaxLength(Picture.PathMaxLength).IsRequired();

        // L'auteur peut supprimer son compte : la photo d'un exercice public qu'il a illustré reste.
        builder.HasOne<User>()
            .WithMany()
            .HasForeignKey(picture => picture.UploadedByUserId)
            .OnDelete(DeleteBehavior.SetNull);

        builder.HasOne(picture => picture.Exercise)
            .WithMany()
            .HasForeignKey(picture => picture.ExerciseId)
            .OnDelete(DeleteBehavior.Cascade);

        builder.HasOne(picture => picture.WorkoutSession)
            .WithMany()
            .HasForeignKey(picture => picture.WorkoutSessionId)
            .OnDelete(DeleteBehavior.Cascade);
    }
}
