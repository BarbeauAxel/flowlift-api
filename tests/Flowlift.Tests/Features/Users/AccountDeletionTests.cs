using System.Net;
using System.Net.Http.Headers;
using System.Net.Http.Json;
using Flowlift.Api.Data;
using Flowlift.Api.Data.Seed;
using Flowlift.Api.Features.Auth;
using Flowlift.Api.Features.Auth.Google;
using Flowlift.Api.Features.Sessions;
using Flowlift.Api.Features.Users;
using Flowlift.Api.Features.Workouts;
using Flowlift.Tests.Data;
using Flowlift.Tests.Features.Exercises;
using Microsoft.EntityFrameworkCore;

namespace Flowlift.Tests.Features.Users;

[Collection(IntegrationCollection.Name)]
public sealed class AccountDeletionTests(FlowliftApiFactory factory)
{
    [Theory]
    [InlineData("Mauvais1234")]
    [InlineData(null)]
    public async Task Wrong_or_missing_password_returns_401_and_deletes_nothing(string? password)
    {
        var (client, auth) = await factory.CreateUserAsync();

        var response = await DeleteMeAsync(client, password);

        await response.AssertProblemAsync(HttpStatusCode.Unauthorized, AuthErrorCodes.InvalidCredentials);
        await using var db = factory.CreateDbContext();
        Assert.True(await db.Users.AnyAsync(u => u.Id == auth.User.Id));
    }

    [Fact]
    public async Task Deleting_the_account_removes_private_data_keeps_public_content_and_files()
    {
        var (client, auth) = await factory.CreateUserAsync();
        var userId = auth.User.Id;
        await AvatarTests.UploadAsync(client, AvatarTests.Image("image/png"), "a.png", "image/png");
        await client.PostAsJsonAsync("/me/measurements", new { type = "Weight", value = 80m });

        var privateExercise = TestData.Exercise(userId, isPublic: false);
        var publicExercise = TestData.Exercise(userId, isPublic: true);
        var privateWorkout = new Workout { Name = "Privé", IsPublic = false, CreatedByUserId = userId };
        var publicWorkout = new Workout { Name = "Public", IsPublic = true, CreatedByUserId = userId };
        var session = TestData.Session(userId, FlowliftApiFactory.FixedNow.AddHours(-2));
        session.EndedAt = FlowliftApiFactory.FixedNow.AddHours(-1);
        session.Exercises = [new SessionExercise { ExerciseId = SeedData.Exercises.Squat, Order = 1, Sets = [new Set { Order = 1, Reps = 5 }] }];
        var sessionPhoto = new Picture { Path = $"sessions/{Guid.NewGuid():N}.jpg", UploadedByUserId = userId, WorkoutSession = session };
        Directory.CreateDirectory(Path.GetDirectoryName(factory.StoredFile(sessionPhoto.Path))!);
        await File.WriteAllBytesAsync(factory.StoredFile(sessionPhoto.Path), AvatarTests.Image("image/jpeg"));

        string avatarPath;
        await using (var db = factory.CreateDbContext())
        {
            db.AddRange(privateExercise, publicExercise, privateWorkout, publicWorkout, session, sessionPhoto);
            await db.SaveChangesAsync();
            avatarPath = (await db.Users.Include(u => u.AvatarPicture).SingleAsync(u => u.Id == userId)).AvatarPicture!.Path;
        }

        var response = await DeleteMeAsync(client, AuthApi.Password);

        Assert.Equal(HttpStatusCode.NoContent, response.StatusCode);
        await using (var db = factory.CreateDbContext())
        {
            Assert.False(await db.Users.AnyAsync(u => u.Id == userId));
            Assert.False(await db.Measurements.AnyAsync(m => m.UserId == userId));
            Assert.False(await db.WorkoutSessions.AnyAsync(s => s.Id == session.Id));
            Assert.False(await db.RefreshTokens.AnyAsync(t => t.UserId == userId));
            Assert.False(await db.Pictures.AnyAsync(p => p.UploadedByUserId == userId || p.Id == sessionPhoto.Id || p.Path == avatarPath));

            // Contenu privé : supprimé logiquement (invisible), contenu public : conservé sans créateur.
            Assert.False(await db.Exercises.AnyAsync(e => e.Id == privateExercise.Id));
            Assert.False(await db.Workouts.AnyAsync(w => w.Id == privateWorkout.Id));
            var deletedExercise = await db.Exercises.IgnoreQueryFilters([QueryFilters.SoftDelete]).SingleAsync(e => e.Id == privateExercise.Id);
            Assert.Equal(FlowliftApiFactory.FixedNow, deletedExercise.DeletedAt);
            var keptWorkout = await db.Workouts.SingleAsync(w => w.Id == publicWorkout.Id);
            Assert.Null(keptWorkout.CreatedByUserId);
            Assert.Null((await db.Exercises.SingleAsync(e => e.Id == publicExercise.Id)).CreatedByUserId);
        }

        Assert.False(File.Exists(factory.StoredFile(avatarPath)));
        Assert.False(File.Exists(factory.StoredFile(sessionPhoto.Path)));

        // Les jetons ne fonctionnent plus : refresh supprimé en cascade, access token d'un compte disparu.
        await (await client.PostRefreshAsync(auth.RefreshToken)).AssertProblemAsync(HttpStatusCode.Unauthorized, AuthErrorCodes.InvalidRefreshToken);
        await (await client.GetAsync("/me")).AssertProblemAsync(HttpStatusCode.Unauthorized, "account_not_found");
    }

    [Fact]
    public async Task Pictures_of_private_exercises_are_deleted_but_public_ones_are_kept()
    {
        var (client, auth) = await factory.CreateUserAsync();
        var privateExercise = await client.CreateExerciseAsync($"Privé {TestData.Unique()}");
        var publicExercise = await client.CreateExerciseAsync($"Public {TestData.Unique()}", isPublic: true);
        foreach (var exercise in new[] { privateExercise, publicExercise })
        {
            var upload = await TestImages.UploadAsync(client, $"/exercises/{exercise.Id}/image", TestImages.Png(), "a.png", "image/png");
            Assert.Equal(HttpStatusCode.OK, upload.StatusCode);
        }

        Dictionary<Guid, Picture> pictures;
        await using (var db = factory.CreateDbContext())
        {
            pictures = await db.Pictures.AsNoTracking()
                .Where(p => p.ExerciseId == privateExercise.Id || p.ExerciseId == publicExercise.Id)
                .ToDictionaryAsync(p => p.ExerciseId!.Value);
        }

        var response = await DeleteMeAsync(client, AuthApi.Password);

        Assert.Equal(HttpStatusCode.NoContent, response.StatusCode);
        Assert.False(File.Exists(factory.StoredFile(pictures[privateExercise.Id].Path)));
        Assert.True(File.Exists(factory.StoredFile(pictures[publicExercise.Id].Path)));
        await using (var db = factory.CreateDbContext())
        {
            Assert.False(await db.Pictures.AnyAsync(p => p.Id == pictures[privateExercise.Id].Id));
            var kept = await db.Pictures.SingleAsync(p => p.Id == pictures[publicExercise.Id].Id);
            Assert.Null(kept.UploadedByUserId); // l'auteur a supprimé son compte
            Assert.Equal(kept.Id, (await db.Exercises.SingleAsync(e => e.Id == publicExercise.Id)).ImagePictureId);
            Assert.False(await db.Users.AnyAsync(u => u.Id == auth.User.Id));
        }
    }

    [Fact]
    public async Task Google_only_account_is_deleted_without_password()
    {
        using var client = factory.CreateClient();
        var identity = new GoogleIdentity($"g-{TestData.Unique()}", $"{TestData.Unique()}@gmail.com", true);
        var google = await (await client.PostAsJsonAsync("/auth/google", new { idToken = factory.Google.Issue(identity), username = $"g_{TestData.Unique()}" })).ReadAuthAsync();
        client.DefaultRequestHeaders.Authorization = new AuthenticationHeaderValue("Bearer", google.AccessToken);

        var response = await client.DeleteAsync("/me"); // sans corps

        Assert.Equal(HttpStatusCode.NoContent, response.StatusCode);
        await using var db = factory.CreateDbContext();
        Assert.False(await db.Users.AnyAsync(u => u.Id == google.User.Id));
    }

    private static Task<HttpResponseMessage> DeleteMeAsync(HttpClient client, string? password) =>
        client.SendAsync(new HttpRequestMessage(HttpMethod.Delete, "/me") { Content = JsonContent.Create(new { password }) });
}
