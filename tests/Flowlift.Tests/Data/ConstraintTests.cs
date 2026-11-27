using Flowlift.Api.Features.Exercises;
using Flowlift.Api.Features.Users;
using Microsoft.EntityFrameworkCore;
using Npgsql;

namespace Flowlift.Tests.Data;

[Collection(IntegrationCollection.Name)]
public sealed class ConstraintTests(FlowliftApiFactory factory)
{
    [Fact]
    public async Task Email_is_stored_lowercase_and_unique_regardless_of_case()
    {
        var suffix = TestData.Unique();
        await using (var db = factory.CreateDbContext())
        {
            var first = TestData.User(email: $"  Alice.{suffix}@Example.COM ");
            db.Users.Add(first);
            await db.SaveChangesAsync();
            Assert.Equal($"alice.{suffix}@example.com", first.Email);
        }

        await using (var db = factory.CreateDbContext())
        {
            db.Users.Add(TestData.User(email: $"ALICE.{suffix}@example.com"));
            await TestData.AssertViolatesAsync(db, PostgresErrorCodes.UniqueViolation, "ix_users_email");
        }
    }

    [Fact]
    public async Task Email_check_rejects_uppercase_written_outside_the_entity()
    {
        await using var db = factory.CreateDbContext();
        var user = TestData.User();
        db.Users.Add(user);
        await db.SaveChangesAsync();

        // Contournement de la normalisation C# : le CHECK en base reste le dernier rempart.
        var exception = await Assert.ThrowsAsync<PostgresException>(() =>
            db.Database.ExecuteSqlAsync($"UPDATE users SET email = upper(email) WHERE id = {user.Id}"));
        Assert.Equal(PostgresErrorCodes.CheckViolation, exception.SqlState);
        Assert.Equal("ck_users_email_lowercase", exception.ConstraintName);
    }

    [Fact]
    public async Task Username_is_unique_regardless_of_case()
    {
        var username = $"Bob_{TestData.Unique()}";
        await using (var db = factory.CreateDbContext())
        {
            db.Users.Add(TestData.User(username: username));
            await db.SaveChangesAsync();
        }

        await using (var db = factory.CreateDbContext())
        {
            db.Users.Add(TestData.User(username: username.ToUpperInvariant()));
            await TestData.AssertViolatesAsync(db, PostgresErrorCodes.UniqueViolation, "ix_users_username_lower");
        }
    }

    [Fact]
    public async Task Picture_cannot_belong_to_both_an_exercise_and_a_session()
    {
        await using var db = factory.CreateDbContext();
        var user = TestData.User();
        var exercise = TestData.Exercise(user.Id);
        var session = TestData.Session(user.Id, factory.Time.GetUtcNow());
        db.AddRange(user, exercise, session);
        await db.SaveChangesAsync();

        db.Pictures.Add(new Picture { Path = "pictures/both.jpg", ExerciseId = exercise.Id, WorkoutSessionId = session.Id });

        await TestData.AssertViolatesAsync(db, PostgresErrorCodes.CheckViolation, "ck_pictures_single_owner");
    }

    [Fact]
    public async Task Picture_may_belong_to_neither_for_an_avatar()
    {
        await using var db = factory.CreateDbContext();
        var picture = new Picture { Path = "avatars/a.jpg" };
        var user = TestData.User();
        user.AvatarPicture = picture;
        db.Users.Add(user);

        await db.SaveChangesAsync();

        Assert.Equal(picture.Id, user.AvatarPictureId);
    }

    [Fact]
    public async Task Session_cannot_end_before_it_started()
    {
        await using var db = factory.CreateDbContext();
        var user = TestData.User();
        var startedAt = factory.Time.GetUtcNow();
        var session = TestData.Session(user.Id, startedAt);
        session.EndedAt = startedAt.AddMinutes(-1);
        db.AddRange(user, session);

        await TestData.AssertViolatesAsync(db, PostgresErrorCodes.CheckViolation, "ck_workout_sessions_ended_after_started");
    }

    [Fact]
    public async Task Global_tag_labels_are_unique_regardless_of_case_including_nulls()
    {
        // NULLS NOT DISTINCT : deux libellés globaux (created_by_user_id NULL) identiques sont refusés.
        var label = $"Global {TestData.Unique()}";
        await using (var db = factory.CreateDbContext())
        {
            db.Tags.Add(new Tag { Label = label, Type = TagType.Other });
            await db.SaveChangesAsync();
        }

        await using (var db = factory.CreateDbContext())
        {
            db.Tags.Add(new Tag { Label = label.ToUpperInvariant(), Type = TagType.Other });
            await TestData.AssertViolatesAsync(db, PostgresErrorCodes.UniqueViolation, "ix_tags_created_by_user_id_label_lower");
        }
    }

    [Fact]
    public async Task Different_users_may_reuse_the_same_tag_label()
    {
        await using var db = factory.CreateDbContext();
        var alice = TestData.User();
        var bob = TestData.User();
        db.AddRange(alice, bob,
            new Tag { Label = "Haltères", Type = TagType.Equipment, CreatedByUserId = alice.Id },
            new Tag { Label = "haltères", Type = TagType.Equipment, CreatedByUserId = bob.Id });

        await db.SaveChangesAsync();
    }

    [Fact]
    public async Task Model_has_no_changes_missing_from_migrations()
    {
        await using var db = factory.CreateDbContext();

        Assert.False(db.Database.HasPendingModelChanges(), "Le modèle a changé : ajoutez une migration.");
    }
}
