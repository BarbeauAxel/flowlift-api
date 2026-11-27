using System.Net;
using System.Net.Http.Json;
using System.Text.Json;

namespace Flowlift.Tests.Features;

[Collection(IntegrationCollection.Name)]
public sealed class PingTests(FlowliftApiFactory factory)
{
    [Fact]
    public async Task Get_ping_returns_server_time_from_TimeProvider()
    {
        using var client = factory.CreateClient();

        var response = await client.GetAsync("/ping");

        Assert.Equal(HttpStatusCode.OK, response.StatusCode);
        var body = await response.Content.ReadFromJsonAsync<JsonElement>();
        Assert.Equal(FlowliftApiFactory.FixedNow, body.GetProperty("serverTime").GetDateTimeOffset());
    }
}
