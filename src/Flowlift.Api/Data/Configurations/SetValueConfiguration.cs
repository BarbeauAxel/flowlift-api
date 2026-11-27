using Flowlift.Api.Features.Sessions;
using Microsoft.EntityFrameworkCore;
using Microsoft.EntityFrameworkCore.Metadata.Builders;

namespace Flowlift.Api.Data.Configurations;

public sealed class SetValueConfiguration : IEntityTypeConfiguration<SetValue>
{
    public void Configure(EntityTypeBuilder<SetValue> builder)
    {
        builder.ToTable("set_values");

        builder.HasKey(value => new { value.SetId, value.MetricId });
        builder.Property(value => value.Value).HasPrecision(10, 3);

        builder.HasOne(value => value.Set)
            .WithMany(set => set.Values)
            .HasForeignKey(value => value.SetId)
            .OnDelete(DeleteBehavior.Cascade);

        builder.HasOne(value => value.Metric)
            .WithMany()
            .HasForeignKey(value => value.MetricId)
            .OnDelete(DeleteBehavior.Restrict);
    }
}
