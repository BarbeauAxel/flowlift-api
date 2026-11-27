using System.Net;
using System.Net.Http.Json;
using System.Text.Json;

namespace Flowlift.Tests;

[Collection(IntegrationCollection.Name)]
public sealed class ProblemDetailsTests(FlowliftApiFactory factory)
{
    [Fact]
    public async Task Unknown_route_returns_404_problem_details()
    {
        using var client = await factory.CreateAuthenticatedClientAsync();

        var response = await client.GetAsync("/does-not-exist");

        var problem = await AssertProblemAsync(response, HttpStatusCode.NotFound);
        Assert.Equal("GET /does-not-exist", problem.GetProperty("instance").GetString());
    }

    [Theory]
    [InlineData("not-found", HttpStatusCode.NotFound, "Séance introuvable.")]
    [InlineData("conflict", HttpStatusCode.Conflict, "Ce pseudo est déjà pris.")]
    [InlineData("forbidden", HttpStatusCode.Forbidden, "Accès refusé à cette séance.")]
    public async Task Business_exception_is_converted_to_problem_details(string kind, HttpStatusCode expected, string detail)
    {
        using var client = await factory.CreateAuthenticatedClientAsync();

        var response = await client.GetAsync(ThrowingEndpointsStartupFilter.Prefix + kind);

        var problem = await AssertProblemAsync(response, expected);
        Assert.Equal(detail, problem.GetProperty("detail").GetString());
    }

    [Fact]
    public async Task Business_exception_code_is_exposed_as_extension()
    {
        using var client = await factory.CreateAuthenticatedClientAsync();

        var response = await client.GetAsync(ThrowingEndpointsStartupFilter.Prefix + "not-found");

        var problem = await AssertProblemAsync(response, HttpStatusCode.NotFound);
        Assert.Equal("workout_not_found", problem.GetProperty("code").GetString());
    }

    [Fact]
    public async Task Unhandled_exception_returns_500_without_internal_details_outside_development()
    {
        using var client = await factory.CreateAuthenticatedClientAsync();

        var response = await client.GetAsync(ThrowingEndpointsStartupFilter.Prefix + "boom");

        var problem = await AssertProblemAsync(response, HttpStatusCode.InternalServerError);
        Assert.False(problem.TryGetProperty("detail", out _));
        Assert.DoesNotContain("secret interne", problem.GetRawText());
    }

    [Fact]
    public async Task Malformed_json_returns_400_problem_details()
    {
        using var client = await factory.CreateAuthenticatedClientAsync();
        using var content = new StringContent("{ not json", System.Text.Encoding.UTF8, "application/json");

        var response = await client.PostAsync("/ping/echo", content);

        await AssertProblemAsync(response, HttpStatusCode.BadRequest);
    }

    private static async Task<JsonElement> AssertProblemAsync(HttpResponseMessage response, HttpStatusCode expected)
    {
        Assert.Equal(expected, response.StatusCode);
        Assert.Equal("application/problem+json", response.Content.Headers.ContentType?.MediaType);

        var problem = await response.Content.ReadFromJsonAsync<JsonElement>();
        Assert.Equal((int)expected, problem.GetProperty("status").GetInt32());
        Assert.False(string.IsNullOrEmpty(problem.GetProperty("title").GetString()));
        Assert.False(string.IsNullOrEmpty(problem.GetProperty("type").GetString()));
        Assert.False(string.IsNullOrEmpty(problem.GetProperty("traceId").GetString()));
        return problem;
    }
}
