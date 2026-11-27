using System.Net;

namespace Flowlift.Tests;

[Collection(IntegrationCollection.Name)]
public sealed class HealthCheckTests(FlowliftApiFactory factory)
{
    [Fact]
    public async Task Health_returns_healthy_when_database_is_reachable()
    {
        using var client = factory.CreateClient();

        var response = await client.GetAsync("/health");

        Assert.Equal(HttpStatusCode.OK, response.StatusCode);
        Assert.Equal("Healthy", await response.Content.ReadAsStringAsync());
    }
}
