using System.Net;
using Microsoft.AspNetCore.Builder;
using Microsoft.AspNetCore.Hosting;
using Microsoft.AspNetCore.Http;
using Microsoft.AspNetCore.Mvc.Testing;
using Microsoft.AspNetCore.TestHost;
using Microsoft.Extensions.DependencyInjection;

namespace Flowlift.Tests.Hosting;

/// <summary>
/// Le TestServer n'a pas d'adresse distante : <see cref="PeerAddressStartupFilter"/> simule celle du pair TCP
/// (le reverse proxy) via l'en-tête de test X-Test-Peer.
/// </summary>
[Collection(IntegrationCollection.Name)]
public sealed class ForwardedHeadersTests(FlowliftApiFactory factory)
{
    private const string TrustedProxy = "10.0.0.5";

    [Fact]
    public async Task Rate_limiting_uses_the_client_ip_forwarded_by_a_trusted_proxy()
    {
        await using var host = CreateHost();
        using var client = host.CreateClient();

        var first = await CallAsync(client, peer: TrustedProxy, forwardedFor: "203.0.113.10");
        var second = await CallAsync(client, peer: TrustedProxy, forwardedFor: "203.0.113.10");
        var third = await CallAsync(client, peer: TrustedProxy, forwardedFor: "203.0.113.10");
        var otherClient = await CallAsync(client, peer: TrustedProxy, forwardedFor: "198.51.100.7");

        Assert.Equal([HttpStatusCode.OK, HttpStatusCode.OK, HttpStatusCode.TooManyRequests, HttpStatusCode.OK], [first, second, third, otherClient]);
    }

    [Fact]
    public async Task Forwarded_for_from_an_untrusted_peer_is_ignored()
    {
        await using var host = CreateHost();
        using var client = host.CreateClient();

        // Un client qui change d'X-Forwarded-For à chaque requête ne contourne pas la limite.
        var statuses = new List<HttpStatusCode>();
        foreach (var spoofed in new[] { "203.0.113.1", "203.0.113.2", "203.0.113.3" })
        {
            statuses.Add(await CallAsync(client, peer: "192.0.2.50", forwardedFor: spoofed));
        }

        Assert.Equal([HttpStatusCode.OK, HttpStatusCode.OK, HttpStatusCode.TooManyRequests], statuses);
    }

    private WebApplicationFactory<Program> CreateHost() => factory.WithWebHostBuilder(builder =>
    {
        builder.UseSetting("ForwardedHeaders:Enabled", "true");
        builder.UseSetting("ForwardedHeaders:KnownProxies:0", TrustedProxy);
        builder.UseSetting("RateLimiting:UsernameAvailabilityPermitLimit", "2");
        builder.ConfigureTestServices(services => services.AddSingleton<IStartupFilter, PeerAddressStartupFilter>());
    });

    private static async Task<HttpStatusCode> CallAsync(HttpClient client, string peer, string forwardedFor)
    {
        using var request = new HttpRequestMessage(HttpMethod.Get, "/auth/username-available?username=libre_99");
        request.Headers.Add(PeerAddressStartupFilter.Header, peer);
        request.Headers.Add("X-Forwarded-For", forwardedFor);
        return (await client.SendAsync(request)).StatusCode;
    }

    private sealed class PeerAddressStartupFilter : IStartupFilter
    {
        public const string Header = "X-Test-Peer";

        public Action<IApplicationBuilder> Configure(Action<IApplicationBuilder> next) => app =>
        {
            app.Use((HttpContext context, RequestDelegate nextMiddleware) =>
            {
                if (context.Request.Headers.TryGetValue(Header, out var peer))
                {
                    context.Connection.RemoteIpAddress = IPAddress.Parse(peer.ToString());
                }

                return nextMiddleware(context);
            });
            next(app);
        };
    }
}
