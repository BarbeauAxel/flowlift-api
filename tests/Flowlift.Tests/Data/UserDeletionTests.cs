using Flowlift.Api.Data;
using Flowlift.Api.Features.Exercises;
using Flowlift.Api.Features.Sessions;
using Flowlift.Api.Features.Users;
using Flowlift.Api.Features.Workouts;
using Microsoft.EntityFrameworkCore;

namespace Flowlift.Tests.Data;

[Collection(IntegrationCollection.Name)]
public sealed class UserDeletionTests(FlowliftApiFactory factory)
{
    [Fact]
    public async Task Deleting_a_user_cascades_to_personal_data_and_keeps_public_content()
    {
        var now = factory.Time.GetUtcNow();
        var user = TestData.User();
        var otherUser = TestData.User();
        var metric = new Metric { Key = $"m_{TestData.Unique()}", Label = "Poids", Unit = "kg" };
        var publicExercise = TestData.Exercise(user.Id, isPublic: true);
        var publicWorkout = new Workout { Name = "Programme public", IsPublic = true, CreatedByUserId = user.Id };
        var personalTag = new Tag { Label = "Perso", Type = TagType.Other, CreatedByUserId = user.Id };
        var session = TestData.Session(user.Id, now.AddHours(-1));
        session.Workout = publicWorkout;
        session.Exercises =
        [
            new SessionExercise
            {
                Exercise = publicExercise,
                Order = 1,
                Sets = [new Set { Order = 1, Reps = 8, Values = [new SetValue { Metric = metric, Value = 80m }] }],
            },
        ];
        var picture = new Picture { Path = "sessions/1.jpg", UploadedByUserId = user.Id, WorkoutSession = session };

        await using (var db = factory.CreateDbContext())
        {
            db.AddRange(user, otherUser, metric, publicExercise, publicWorkout, personalTag, session, picture);
            db.RefreshTokens.Add(new RefreshToken { UserId = user.Id, TokenHash = TestData.Unique(), ExpiresAt = now.AddDays(30) });
            db.Measurements.Add(new Measurement { UserId = user.Id, Type = MeasurementType.Weight, Value = 80.5m, MeasuredAt = now });
            db.ExerciseLikes.Add(new ExerciseLike { UserId = user.Id, ExerciseId = publicExercise.Id, LikedAt = now });
            db.WorkoutLikes.Add(new WorkoutLike { UserId = user.Id, WorkoutId = publicWorkout.Id, LikedAt = now });
            // Like d'un autre utilisateur sur le contenu public : doit survivre.
            db.ExerciseLikes.Add(new ExerciseLike { UserId = otherUser.Id, ExerciseId = publicExercise.Id, LikedAt = now });
            await db.SaveChangesAsync();
        }

        // Suppression côté SQL (ExecuteDelete) : on teste les ON DELETE de la base, pas la cascade d'EF.
        await using (var db = factory.CreateDbContext())
        {
            Assert.Equal(1, await db.Users.Where(u => u.Id == user.Id).ExecuteDeleteAsync());
        }

        await using (var db = factory.CreateDbContext())
        {
            Assert.False(await db.RefreshTokens.AnyAsync(t => t.UserId == user.Id));
            Assert.False(await db.Measurements.AnyAsync(m => m.UserId == user.Id));
            Assert.False(await db.ExerciseLikes.AnyAsync(l => l.UserId == user.Id));
            Assert.False(await db.WorkoutLikes.AnyAsync(l => l.UserId == user.Id));
            Assert.False(await db.WorkoutSessions.AnyAsync(s => s.UserId == user.Id));
            Assert.False(await db.SessionExercises.AnyAsync(l => l.WorkoutSessionId == session.Id));
            Assert.False(await db.Sets.AnyAsync(s => s.SessionExercise.WorkoutSessionId == session.Id));
            Assert.False(await db.Pictures.AnyAsync(p => p.Id == picture.Id));
            Assert.False(await db.Tags.AnyAsync(t => t.Id == personalTag.Id));

            var exercise = await db.Exercises.IgnoreQueryFilters([QueryFilters.SoftDelete]).SingleAsync(e => e.Id == publicExercise.Id);
            Assert.Null(exercise.CreatedByUserId);
            var workout = await db.Workouts.IgnoreQueryFilters([QueryFilters.SoftDelete]).SingleAsync(w => w.Id == publicWorkout.Id);
            Assert.Null(workout.CreatedByUserId);
            Assert.True(await db.ExerciseLikes.AnyAsync(l => l.UserId == otherUser.Id && l.ExerciseId == publicExercise.Id));
        }
    }
}
