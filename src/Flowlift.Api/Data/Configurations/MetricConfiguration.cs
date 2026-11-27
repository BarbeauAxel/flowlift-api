using Flowlift.Api.Features.Exercises;
using Microsoft.EntityFrameworkCore;
using Microsoft.EntityFrameworkCore.Metadata.Builders;

namespace Flowlift.Api.Data.Configurations;

public sealed class MetricConfiguration : EntityConfiguration<Metric>
{
    protected override void ConfigureEntity(EntityTypeBuilder<Metric> builder)
    {
        builder.ToTable("metrics");

        builder.Property(metric => metric.Key).HasMaxLength(Metric.KeyMaxLength).IsRequired();
        builder.HasIndex(metric => metric.Key).IsUnique();

        builder.Property(metric => metric.Label).HasMaxLength(Metric.LabelMaxLength).IsRequired();
        builder.Property(metric => metric.Unit).HasMaxLength(Metric.UnitMaxLength).IsRequired();
    }
}
