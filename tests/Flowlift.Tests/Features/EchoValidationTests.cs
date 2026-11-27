using System.Net;
using System.Net.Http.Json;
using System.Text.Json;

namespace Flowlift.Tests.Features;

[Collection(IntegrationCollection.Name)]
public sealed class EchoValidationTests(FlowliftApiFactory factory)
{
    [Fact]
    public async Task Valid_request_is_echoed()
    {
        using var client = factory.CreateClient();

        var response = await client.PostAsJsonAsync("/ping/echo", new { message = "salut", repeat = 2 });

        Assert.Equal(HttpStatusCode.OK, response.StatusCode);
        var body = await response.Content.ReadFromJsonAsync<JsonElement>();
        Assert.Equal("salut", body.GetProperty("message").GetString());
        Assert.Equal(2, body.GetProperty("repeat").GetInt32());
    }

    [Fact]
    public async Task Invalid_request_returns_validation_problem_with_camel_case_fields()
    {
        using var client = factory.CreateClient();

        var response = await client.PostAsJsonAsync("/ping/echo", new { message = "", repeat = 0 });

        Assert.Equal(HttpStatusCode.BadRequest, response.StatusCode);
        Assert.Equal("application/problem+json", response.Content.Headers.ContentType?.MediaType);

        var problem = await response.Content.ReadFromJsonAsync<JsonElement>();
        Assert.Equal(400, problem.GetProperty("status").GetInt32());
        Assert.False(string.IsNullOrEmpty(problem.GetProperty("title").GetString()));

        var errors = problem.GetProperty("errors");
        Assert.Equal(2, errors.EnumerateObject().Count());
        Assert.Contains("ne doit pas être vide", errors.GetProperty("message")[0].GetString());
        Assert.NotEmpty(errors.GetProperty("repeat").EnumerateArray());
    }
}
