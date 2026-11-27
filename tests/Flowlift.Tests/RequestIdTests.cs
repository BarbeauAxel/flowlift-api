using System.Net.Http.Json;
using System.Text.Json;

namespace Flowlift.Tests;

[Collection(IntegrationCollection.Name)]
public sealed class RequestIdTests(FlowliftApiFactory factory)
{
    private const string Header = "X-Request-Id";

    [Fact]
    public async Task Successful_response_carries_request_id_header()
    {
        using var client = factory.CreateClient();

        var response = await client.GetAsync("/ping");

        Assert.True(response.Headers.TryGetValues(Header, out var values));
        Assert.False(string.IsNullOrWhiteSpace(Assert.Single(values)));
    }

    [Theory]
    [InlineData("/does-not-exist")]
    [InlineData(ThrowingEndpointsStartupFilter.Prefix + "boom")]
    public async Task Error_response_carries_same_request_id_in_header_and_problem(string path)
    {
        using var client = await factory.CreateAuthenticatedClientAsync();

        var response = await client.GetAsync(path);

        Assert.True(response.Headers.TryGetValues(Header, out var values));
        var problem = await response.Content.ReadFromJsonAsync<JsonElement>();
        Assert.Equal(Assert.Single(values), problem.GetProperty("requestId").GetString());
    }
}
