using System.Net;
using System.Net.Http.Json;
using Flowlift.Api.Data;
using Flowlift.Api.Data.Seed;
using Flowlift.Api.Features.Exercises;
using Flowlift.Api.Features.Sessions;
using Flowlift.Api.Features.Tags;
using Flowlift.Tests.Data;
using Microsoft.EntityFrameworkCore;
using SkiaSharp;

namespace Flowlift.Tests.Features.Exercises;

[Collection(IntegrationCollection.Name)]
public sealed class ExerciseWriteTests(FlowliftApiFactory factory)
{
    [Fact]
    public async Task Create_returns_201_with_location_and_details()
    {
        var (me, auth) = await factory.CreateUserAsync();

        var response = await me.PostExerciseAsync("  Pompes lestées  ", [SeedData.Tags.Chest], [SeedData.Metrics.Weight], isPublic: true);

        Assert.Equal(HttpStatusCode.Created, response.StatusCode);
        var created = (await response.Content.ReadFromJsonAsync<ExerciseDetailResponse>(TestJson.Options))!;
        Assert.Equal($"/exercises/{created.Id}", response.Headers.Location?.OriginalString);
        Assert.Equal("Pompes lestées", created.Label);
        Assert.Equal((true, true, false), (created.IsMine, created.IsPublic, created.IsGlobal));
        Assert.Equal(auth.User.Id, created.CreatedBy!.Id);
        Assert.Empty(created.Pictures);
    }

    [Fact]
    public async Task Bodyweight_exercise_can_have_no_metric()
    {
        var (me, _) = await factory.CreateUserAsync();

        var created = await me.CreateExerciseAsync($"Tractions {TestData.Unique()}", metricIds: []);

        Assert.Empty(created.Metrics);
    }

    [Theory]
    [InlineData("""{"label":"X","difficulty":2,"tagIds":[],"isPublic":false}""", "tagIds")]
    [InlineData("""{"label":"","difficulty":2,"tagIds":["00000000-0000-7000-8000-000400000001"],"isPublic":false}""", "label")]
    [InlineData("""{"label":"X","difficulty":6,"tagIds":["00000000-0000-7000-8000-000400000001"],"isPublic":false}""", "difficulty")]
    public async Task Invalid_body_returns_400(string json, string field)
    {
        var (me, _) = await factory.CreateUserAsync();
        using var content = new StringContent(json, System.Text.Encoding.UTF8, "application/json");

        var response = await me.PostAsync("/exercises", content);

        var problem = await response.AssertProblemAsync(HttpStatusCode.BadRequest);
        Assert.True(problem.GetProperty("errors").TryGetProperty(field, out _));
    }

    [Fact]
    public async Task Someone_elses_private_tag_returns_400()
    {
        var (me, _) = await factory.CreateUserAsync();
        var (other, _) = await factory.CreateUserAsync();
        var otherTag = await CreateTagAsync(other, $"Perso {TestData.Unique()}");

        var response = await me.PostExerciseAsync("Exercice", [otherTag.Id]);

        await response.AssertProblemAsync(HttpStatusCode.BadRequest, "invalid_tags");
    }

    [Fact]
    public async Task Own_private_tag_is_accepted()
    {
        var (me, _) = await factory.CreateUserAsync();
        var tag = await CreateTagAsync(me, $"Perso {TestData.Unique()}");

        var created = await me.CreateExerciseAsync($"Avec perso {TestData.Unique()}", [tag.Id]);

        Assert.Equal(tag.Id, Assert.Single(created.Tags).Id);
    }

    [Fact]
    public async Task Unknown_metric_returns_400()
    {
        var (me, _) = await factory.CreateUserAsync();

        var response = await me.PostExerciseAsync("Exercice", metricIds: [Guid.NewGuid()]);

        await response.AssertProblemAsync(HttpStatusCode.BadRequest, "invalid_metrics");
    }

    [Fact]
    public async Task Global_exercise_requires_the_permission()
    {
        var (user, _) = await factory.CreateUserAsync();
        var (admin, _) = await factory.CreateAdminAsync();

        var denied = await user.PostExerciseAsync($"Global {TestData.Unique()}", isGlobal: true);
        var created = await admin.CreateExerciseAsync($"Global {TestData.Unique()}", isGlobal: true);

        await denied.AssertProblemAsync(HttpStatusCode.Forbidden, "global_forbidden");
        Assert.True(created.IsGlobal);
        Assert.True(created.IsPublic); // global ⇒ public
        Assert.Null(created.CreatedBy);
        Assert.False(created.IsMine);
    }

    [Fact]
    public async Task Patch_changes_only_provided_fields()
    {
        var (me, _) = await factory.CreateUserAsync();
        var created = await me.CreateExerciseAsync($"Avant {TestData.Unique()}", [SeedData.Tags.Chest]);

        var response = await me.PatchAsJsonAsync($"/exercises/{created.Id}", new { difficulty = 5, tagIds = new[] { SeedData.Tags.Back, SeedData.Tags.Biceps } });

        var updated = (await response.Content.ReadFromJsonAsync<ExerciseDetailResponse>(TestJson.Options))!;
        Assert.Equal(created.Label, updated.Label);
        Assert.Equal(5, updated.Difficulty);
        Assert.Equal([SeedData.Tags.Back, SeedData.Tags.Biceps], updated.Tags.Select(tag => tag.Id).Order());
        Assert.Equal(created.Metrics, updated.Metrics);
    }

    [Fact]
    public async Task Removing_a_metric_already_used_in_sets_returns_409()
    {
        var (me, auth) = await factory.CreateUserAsync();
        var exercise = await me.CreateExerciseAsync($"Utilisé {TestData.Unique()}", metricIds: [SeedData.Metrics.Weight]);
        await using (var db = factory.CreateDbContext())
        {
            var session = TestData.Session(auth.User.Id, FlowliftApiFactory.FixedNow.AddHours(-1));
            session.Exercises =
            [
                new SessionExercise
                {
                    ExerciseId = exercise.Id,
                    Order = 1,
                    Sets = [new Set { Order = 1, Reps = 8, Values = [new SetValue { MetricId = SeedData.Metrics.Weight, Value = 60m }] }],
                },
            ];
            db.WorkoutSessions.Add(session);
            await db.SaveChangesAsync();
        }

        var removal = await me.PatchAsJsonAsync($"/exercises/{exercise.Id}", new { metricIds = Array.Empty<Guid>() });
        var addition = await me.PatchAsJsonAsync($"/exercises/{exercise.Id}", new { metricIds = new[] { SeedData.Metrics.Weight, SeedData.Metrics.Duration } });

        await removal.AssertProblemAsync(HttpStatusCode.Conflict, "metric_in_use");
        Assert.Equal(HttpStatusCode.OK, addition.StatusCode);
    }

    [Fact]
    public async Task Deleted_exercise_is_still_loaded_by_sessions_that_use_it()
    {
        var (me, auth) = await factory.CreateUserAsync();
        var exercise = await me.CreateExerciseAsync($"Historique {TestData.Unique()}");
        var session = TestData.Session(auth.User.Id, FlowliftApiFactory.FixedNow.AddHours(-1));
        session.Exercises = [new SessionExercise { ExerciseId = exercise.Id, Order = 1 }];
        await using (var db = factory.CreateDbContext())
        {
            db.WorkoutSessions.Add(session);
            await db.SaveChangesAsync();
        }

        await me.DeleteAsync($"/exercises/{exercise.Id}");

        await using (var db = factory.CreateDbContext())
        {
            var line = await db.SessionExercises
                .IgnoreQueryFilters([QueryFilters.SoftDelete])
                .Include(l => l.Exercise)
                .SingleAsync(l => l.WorkoutSessionId == session.Id);
            Assert.NotNull(line.Exercise.DeletedAt);
        }
    }

    [Fact]
    public async Task Exercise_image_is_processed_replaced_and_deleted()
    {
        var (me, _) = await factory.CreateUserAsync();
        var exercise = await me.CreateExerciseAsync($"Image {TestData.Unique()}");
        var url = $"/exercises/{exercise.Id}/image";

        var first = await TestImages.UploadAsync(me, url, TestImages.Png(3000, 1500), "grand.png", "image/png");
        Assert.Equal(HttpStatusCode.OK, first.StatusCode);
        var firstPath = await ImagePathAsync(exercise.Id);
        using (var bitmap = SKBitmap.Decode(await File.ReadAllBytesAsync(factory.StoredFile(firstPath))))
        {
            Assert.Equal((1024, 512), (bitmap.Width, bitmap.Height));
        }

        var detail = await me.GetExerciseAsync(exercise.Id);
        Assert.EndsWith(firstPath, detail.ImageUrl);
        Assert.Single(detail.Pictures);

        await TestImages.UploadAsync(me, url, TestImages.JpegWithExif(orientation: 1), "photo.jpg", "image/jpeg");
        var secondPath = await ImagePathAsync(exercise.Id);
        Assert.NotEqual(firstPath, secondPath);
        Assert.False(File.Exists(factory.StoredFile(firstPath)));
        Assert.Single((await me.GetExerciseAsync(exercise.Id)).Pictures);

        Assert.Equal(HttpStatusCode.NoContent, (await me.DeleteAsync(url)).StatusCode);
        Assert.False(File.Exists(factory.StoredFile(secondPath)));
        var after = await me.GetExerciseAsync(exercise.Id);
        Assert.Null(after.ImageUrl);
        Assert.Empty(after.Pictures);
    }

    [Fact]
    public async Task Image_of_a_public_exercise_of_someone_else_is_forbidden()
    {
        var (owner, _) = await factory.CreateUserAsync();
        var (other, _) = await factory.CreateUserAsync();
        var exercise = await owner.CreateExerciseAsync($"Public {TestData.Unique()}", isPublic: true);

        var response = await TestImages.UploadAsync(other, $"/exercises/{exercise.Id}/image", TestImages.Png(), "a.png", "image/png");

        await response.AssertProblemAsync(HttpStatusCode.Forbidden);
    }

    private async Task<string> ImagePathAsync(Guid exerciseId)
    {
        await using var db = factory.CreateDbContext();
        var exercise = await db.Exercises.AsNoTracking().Include(e => e.ImagePicture).SingleAsync(e => e.Id == exerciseId);
        return exercise.ImagePicture!.Path;
    }

    internal static async Task<TagResponse> CreateTagAsync(HttpClient client, string label)
    {
        var response = await client.PostAsJsonAsync("/tags", new { label, type = "Other" });
        Assert.Equal(HttpStatusCode.Created, response.StatusCode);
        return (await response.Content.ReadFromJsonAsync<TagResponse>(TestJson.Options))!;
    }
}
