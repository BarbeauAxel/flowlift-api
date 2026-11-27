using System.Net;
using Microsoft.AspNetCore.Hosting;

namespace Flowlift.Tests.Features.Auth;

/// <summary>Hôte dédié avec les limites de production (relevées dans les autres tests).</summary>
[Collection(IntegrationCollection.Name)]
public sealed class RateLimitingTests(FlowliftApiFactory factory)
{
    [Fact]
    public async Task Eleventh_login_request_in_a_minute_returns_429_problem_details()
    {
        await using var host = factory.WithWebHostBuilder(builder => builder.UseSetting("RateLimiting:AuthPermitLimit", "10"));
        using var client = host.CreateClient();

        for (var i = 0; i < 10; i++)
        {
            var allowed = await client.PostLoginAsync("inconnu@example.com", "Mauvais1234");
            Assert.Equal(HttpStatusCode.Unauthorized, allowed.StatusCode);
        }

        var rejected = await client.PostLoginAsync("inconnu@example.com", "Mauvais1234");

        await rejected.AssertProblemAsync(HttpStatusCode.TooManyRequests, "rate_limited");
        Assert.True(rejected.Headers.Contains("Retry-After"));
    }

    [Fact]
    public async Task Username_availability_has_its_own_wider_limit()
    {
        await using var host = factory.WithWebHostBuilder(builder => builder
            .UseSetting("RateLimiting:AuthPermitLimit", "10")
            .UseSetting("RateLimiting:UsernameAvailabilityPermitLimit", "60"));
        using var client = host.CreateClient();

        var statuses = new List<HttpStatusCode>();
        for (var i = 0; i < 61; i++)
        {
            statuses.Add((await client.GetAsync("/auth/username-available?username=libre_42")).StatusCode);
        }

        Assert.All(statuses.Take(60), status => Assert.Equal(HttpStatusCode.OK, status));
        Assert.Equal(HttpStatusCode.TooManyRequests, statuses[60]);
    }
}
