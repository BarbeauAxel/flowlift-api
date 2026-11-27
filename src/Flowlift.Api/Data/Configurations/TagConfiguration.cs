using Flowlift.Api.Features.Exercises;
using Flowlift.Api.Features.Users;
using Microsoft.EntityFrameworkCore;
using Microsoft.EntityFrameworkCore.Metadata.Builders;

namespace Flowlift.Api.Data.Configurations;

public sealed class TagConfiguration : EntityConfiguration<Tag>
{
    protected override void ConfigureEntity(EntityTypeBuilder<Tag> builder)
    {
        builder.ToTable("tags");

        // Unicité : index unique « ix_tags_created_by_user_id_label_lower » sur
        // (created_by_user_id, lower(label)) NULLS NOT DISTINCT, ajouté à la main dans la migration Initial.
        builder.Property(tag => tag.Label).HasMaxLength(Tag.LabelMaxLength).IsRequired();
        builder.Property(tag => tag.Type).HasConversion<string>().HasMaxLength(32).IsRequired();

        // Cascade (et non SetNull) : un libellé personnel qui deviendrait NULL deviendrait un libellé global.
        builder.HasOne<User>()
            .WithMany()
            .HasForeignKey(tag => tag.CreatedByUserId)
            .OnDelete(DeleteBehavior.Cascade);
    }
}
