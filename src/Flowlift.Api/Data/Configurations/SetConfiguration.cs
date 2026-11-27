using Flowlift.Api.Features.Sessions;
using Microsoft.EntityFrameworkCore;
using Microsoft.EntityFrameworkCore.Metadata.Builders;

namespace Flowlift.Api.Data.Configurations;

public sealed class SetConfiguration : EntityConfiguration<Set>
{
    protected override void ConfigureEntity(EntityTypeBuilder<Set> builder)
    {
        builder.ToTable("sets", table =>
        {
            table.HasCheckConstraint("ck_sets_order_positive", "\"order\" >= 0");
            table.HasCheckConstraint("ck_sets_reps_positive", "reps >= 0");
        });

        // Voir SetType : Normal vaut 0, la valeur CLR par défaut et le DEFAULT SQL coïncident.
        builder.Property(set => set.Type)
            .HasConversion<string>()
            .HasMaxLength(32)
            .HasDefaultValue(SetType.Normal)
            .IsRequired();

        builder.HasOne(set => set.SessionExercise)
            .WithMany(line => line.Sets)
            .HasForeignKey(set => set.SessionExerciseId)
            .OnDelete(DeleteBehavior.Cascade);

        builder.HasIndex(set => new { set.SessionExerciseId, set.Order });
    }
}
