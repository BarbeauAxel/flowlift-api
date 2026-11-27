using Flowlift.Api.Features.Users;
using Microsoft.EntityFrameworkCore;
using Microsoft.EntityFrameworkCore.Metadata.Builders;

namespace Flowlift.Api.Data.Configurations;

public sealed class UserConfiguration : EntityConfiguration<User>
{
    protected override void ConfigureEntity(EntityTypeBuilder<User> builder)
    {
        builder.ToTable("users", table =>
        {
            table.HasCheckConstraint("ck_users_weekly_goal_range", "weekly_goal BETWEEN 1 AND 7");
            table.HasCheckConstraint("ck_users_email_lowercase", "email = lower(email)");
            table.HasCheckConstraint("ck_users_friend_code_length", $"char_length(friend_code) = {User.FriendCodeLength}");
            // Un compte doit pouvoir se connecter : mot de passe, Google, ou les deux.
            table.HasCheckConstraint("ck_users_has_credential", "password_hash IS NOT NULL OR google_id IS NOT NULL");
        });

        // Unicité insensible à la casse : index unique « ix_users_username_lower » sur lower(username),
        // ajouté à la main dans la migration Initial (EF ne sait pas exprimer un index sur expression).
        // Pour une recherche qui l'utilise : Where(u => u.Username.ToLower() == username.ToLower()).
        builder.Property(user => user.Username).HasMaxLength(User.UsernameMaxLength).IsRequired();

        builder.Property(user => user.Email).HasMaxLength(User.EmailMaxLength).IsRequired();
        builder.HasIndex(user => user.Email).IsUnique();

        builder.Property(user => user.PasswordHash).HasMaxLength(256);

        builder.Property(user => user.GoogleId).HasMaxLength(255);
        builder.HasIndex(user => user.GoogleId).IsUnique();

        builder.Property(user => user.FriendCode).HasMaxLength(User.FriendCodeLength).IsRequired();
        builder.HasIndex(user => user.FriendCode).IsUnique();

        builder.Property(user => user.BirthDate).HasColumnType("date");

        builder.Property(user => user.WeeklyGoal).HasDefaultValue(User.DefaultWeeklyGoal);

        builder.Property(user => user.TimeZone)
            .HasMaxLength(User.TimeZoneMaxLength)
            .HasDefaultValue(User.DefaultTimeZone)
            .IsRequired();

        builder.HasOne(user => user.AvatarPicture)
            .WithOne()
            .HasForeignKey<User>(user => user.AvatarPictureId)
            .OnDelete(DeleteBehavior.SetNull);
        builder.HasIndex(user => user.AvatarPictureId).IsUnique();

        builder.HasMany(user => user.Roles)
            .WithMany()
            .UsingEntity<Dictionary<string, object>>(
                "user_roles",
                right => right.HasOne<Role>().WithMany().HasForeignKey("RoleId").OnDelete(DeleteBehavior.Cascade),
                left => left.HasOne<User>().WithMany().HasForeignKey("UserId").OnDelete(DeleteBehavior.Cascade),
                join =>
                {
                    join.ToTable("user_roles");
                    join.HasKey("UserId", "RoleId");
                });
    }
}
