using Flowlift.Api.Features.Users;
using Microsoft.EntityFrameworkCore;
using Microsoft.EntityFrameworkCore.Metadata.Builders;

namespace Flowlift.Api.Data.Configurations;

public sealed class PermissionConfiguration : EntityConfiguration<Permission>
{
    protected override void ConfigureEntity(EntityTypeBuilder<Permission> builder)
    {
        builder.ToTable("permissions");

        builder.Property(permission => permission.Slug).HasMaxLength(Permission.SlugMaxLength).IsRequired();
        builder.HasIndex(permission => permission.Slug).IsUnique();
    }
}
