using System.Net;
using System.Net.Http.Headers;
using Flowlift.Api.Data.Seed;
using Microsoft.EntityFrameworkCore;

namespace Flowlift.Tests.Features.Auth;

[Collection(IntegrationCollection.Name)]
public sealed class AuthorizationTests(FlowliftApiFactory factory)
{
    [Fact]
    public async Task User_role_gets_403_on_permission_protected_route()
    {
        using var client = await factory.CreateAuthenticatedClientAsync();

        var response = await client.GetAsync(AuthTestEndpointsStartupFilter.ManageGlobalPath);

        await response.AssertProblemAsync(HttpStatusCode.Forbidden);
    }

    [Fact]
    public async Task Admin_role_can_access_permission_protected_route()
    {
        using var client = factory.CreateClient();
        var registered = await client.RegisterAsync();
        await using (var db = factory.CreateDbContext())
        {
            var user = await db.Users.Include(u => u.Roles).SingleAsync(u => u.Id == registered.User.Id);
            user.Roles.Add(await db.Roles.SingleAsync(r => r.Id == SeedData.Roles.Admin));
            await db.SaveChangesAsync();
        }

        // Les rôles sont dans le jeton : il faut un nouveau jeton après le changement de rôle.
        var login = await (await client.PostLoginAsync(registered.User.Email)).ReadAuthAsync();
        client.DefaultRequestHeaders.Authorization = new AuthenticationHeaderValue("Bearer", login.AccessToken);
        var response = await client.GetAsync(AuthTestEndpointsStartupFilter.ManageGlobalPath);

        Assert.Equal(HttpStatusCode.OK, response.StatusCode);
    }

    [Fact]
    public async Task Permission_protected_route_without_token_returns_401()
    {
        using var client = factory.CreateClient();

        var response = await client.GetAsync(AuthTestEndpointsStartupFilter.ManageGlobalPath);

        await response.AssertProblemAsync(HttpStatusCode.Unauthorized);
    }

    [Theory]
    [InlineData("/health")]
    [InlineData("/ping")]
    public async Task Public_routes_stay_anonymous(string path)
    {
        using var client = factory.CreateClient();

        var response = await client.GetAsync(path);

        Assert.Equal(HttpStatusCode.OK, response.StatusCode);
    }
}
