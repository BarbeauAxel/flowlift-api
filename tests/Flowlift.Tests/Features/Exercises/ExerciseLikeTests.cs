using System.Net;
using Flowlift.Tests.Data;
using Microsoft.EntityFrameworkCore;

namespace Flowlift.Tests.Features.Exercises;

[Collection(IntegrationCollection.Name)]
public sealed class ExerciseLikeTests(FlowliftApiFactory factory)
{
    [Fact]
    public async Task Liking_twice_counts_once_and_unliking_without_like_is_silent()
    {
        var (me, _) = await factory.CreateUserAsync();
        var exercise = await me.CreateExerciseAsync($"Like {TestData.Unique()}", isPublic: true);
        var url = $"/exercises/{exercise.Id}/like";

        Assert.Equal(HttpStatusCode.NoContent, (await me.PutAsync(url, null)).StatusCode);
        Assert.Equal(HttpStatusCode.NoContent, (await me.PutAsync(url, null)).StatusCode);
        var liked = await me.GetExerciseAsync(exercise.Id);

        Assert.Equal(HttpStatusCode.NoContent, (await me.DeleteAsync(url)).StatusCode);
        Assert.Equal(HttpStatusCode.NoContent, (await me.DeleteAsync(url)).StatusCode);
        var unliked = await me.GetExerciseAsync(exercise.Id);

        Assert.Equal((1, true), (liked.LikesCount, liked.LikedByMe));
        Assert.Equal((0, false), (unliked.LikesCount, unliked.LikedByMe));
    }

    [Fact]
    public async Task Twenty_parallel_likes_from_twenty_users_count_exactly_twenty()
    {
        var (owner, _) = await factory.CreateUserAsync();
        var exercise = await owner.CreateExerciseAsync($"Populaire {TestData.Unique()}", isPublic: true);
        var likers = new List<HttpClient>();
        for (var i = 0; i < 20; i++)
        {
            likers.Add(await factory.CreateAuthenticatedClientAsync());
        }

        // Chaque utilisateur like deux fois, le tout en parallèle.
        var responses = await Task.WhenAll(likers.Concat(likers).Select(client => client.PutAsync($"/exercises/{exercise.Id}/like", null)));

        Assert.All(responses, response => Assert.Equal(HttpStatusCode.NoContent, response.StatusCode));
        await using var db = factory.CreateDbContext();
        Assert.Equal(20, (await db.Exercises.SingleAsync(e => e.Id == exercise.Id)).LikesCount);
        Assert.Equal(20, await db.ExerciseLikes.CountAsync(l => l.ExerciseId == exercise.Id));

        await Task.WhenAll(likers.Select(client => client.DeleteAsync($"/exercises/{exercise.Id}/like")));
        Assert.Equal(0, (await db.Exercises.AsNoTracking().SingleAsync(e => e.Id == exercise.Id)).LikesCount);
    }

    [Fact]
    public async Task Like_can_be_removed_after_the_exercise_became_private()
    {
        var (owner, _) = await factory.CreateUserAsync();
        var (fan, _) = await factory.CreateUserAsync();
        var exercise = await owner.CreateExerciseAsync($"Bientôt privé {TestData.Unique()}", isPublic: true);
        await fan.PutAsync($"/exercises/{exercise.Id}/like", null);
        await owner.PatchAsync($"/exercises/{exercise.Id}", System.Net.Http.Json.JsonContent.Create(new { isPublic = false }));

        var response = await fan.DeleteAsync($"/exercises/{exercise.Id}/like");

        Assert.Equal(HttpStatusCode.NoContent, response.StatusCode);
        Assert.Equal(0, (await owner.GetExerciseAsync(exercise.Id)).LikesCount);
    }
}
