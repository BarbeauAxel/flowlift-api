using Flowlift.Api.Features.Exercises;
using Flowlift.Api.Features.Users;
using Microsoft.EntityFrameworkCore;
using Microsoft.EntityFrameworkCore.Metadata.Builders;

namespace Flowlift.Api.Data.Configurations;

public sealed class ExerciseConfiguration : EntityConfiguration<Exercise>
{
    protected override void ConfigureEntity(EntityTypeBuilder<Exercise> builder)
    {
        builder.ToTable("exercises", table =>
        {
            table.HasCheckConstraint("ck_exercises_difficulty_range", "difficulty BETWEEN 1 AND 5");
            table.HasCheckConstraint("ck_exercises_likes_count_positive", "likes_count >= 0");
            table.HasCheckConstraint("ck_exercises_global_is_public", "NOT is_global OR is_public");
        });

        builder.Property(exercise => exercise.Label).HasMaxLength(Exercise.LabelMaxLength).IsRequired();
        builder.Property(exercise => exercise.Difficulty).HasColumnType("smallint");
        builder.Property(exercise => exercise.LikesCount).HasDefaultValue(0);

        // Les exercices publics survivent à la suppression du compte de leur créateur.
        builder.HasOne<User>()
            .WithMany()
            .HasForeignKey(exercise => exercise.CreatedByUserId)
            .OnDelete(DeleteBehavior.SetNull);

        builder.HasQueryFilter(QueryFilters.SoftDelete, exercise => exercise.DeletedAt == null);

        // Image principale : une des photos de l'exercice. Supprimer la photo vide le lien.
        builder.HasOne(exercise => exercise.ImagePicture)
            .WithOne()
            .HasForeignKey<Exercise>(exercise => exercise.ImagePictureId)
            .OnDelete(DeleteBehavior.SetNull);
        builder.HasIndex(exercise => exercise.ImagePictureId).IsUnique();

        // Métriques = données de référence : on ne supprime pas une métrique encore utilisée.
        builder.HasMany(exercise => exercise.Metrics)
            .WithMany()
            .UsingEntity<Dictionary<string, object>>(
                "exercise_metrics",
                right => right.HasOne<Metric>().WithMany().HasForeignKey("MetricId").OnDelete(DeleteBehavior.Restrict),
                left => left.HasOne<Exercise>().WithMany().HasForeignKey("ExerciseId").OnDelete(DeleteBehavior.Cascade),
                join =>
                {
                    join.ToTable("exercise_metrics");
                    join.HasKey("ExerciseId", "MetricId");
                });

        builder.HasMany(exercise => exercise.Tags)
            .WithMany()
            .UsingEntity<Dictionary<string, object>>(
                "exercise_tags",
                right => right.HasOne<Tag>().WithMany().HasForeignKey("TagId").OnDelete(DeleteBehavior.Cascade),
                left => left.HasOne<Exercise>().WithMany().HasForeignKey("ExerciseId").OnDelete(DeleteBehavior.Cascade),
                join =>
                {
                    join.ToTable("exercise_tags");
                    join.HasKey("ExerciseId", "TagId");
                });
    }
}
