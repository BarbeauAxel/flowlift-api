using Flowlift.Api.Features.Users;
using Microsoft.EntityFrameworkCore;
using Microsoft.EntityFrameworkCore.Metadata.Builders;

namespace Flowlift.Api.Data.Configurations;

public sealed class MeasurementConfiguration : EntityConfiguration<Measurement>
{
    protected override void ConfigureEntity(EntityTypeBuilder<Measurement> builder)
    {
        builder.ToTable("measurements", table =>
            table.HasCheckConstraint("ck_measurements_value_positive", "value > 0"));

        builder.Property(measurement => measurement.Type).HasConversion<string>().HasMaxLength(32).IsRequired();
        builder.Property(measurement => measurement.Value).HasPrecision(6, 2);
        builder.Property(measurement => measurement.MeasuredAt).IsRequired();

        builder.HasOne(measurement => measurement.User)
            .WithMany(user => user.Measurements)
            .HasForeignKey(measurement => measurement.UserId)
            .OnDelete(DeleteBehavior.Cascade);

        builder.HasIndex(measurement => new { measurement.UserId, measurement.Type, measurement.MeasuredAt });
    }
}
