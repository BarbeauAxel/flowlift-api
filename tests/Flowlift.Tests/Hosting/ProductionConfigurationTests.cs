using Flowlift.Api.Common.Hosting;
using Microsoft.AspNetCore.Hosting;
using Microsoft.AspNetCore.Mvc.Testing;
using Microsoft.Extensions.Configuration;

namespace Flowlift.Tests.Hosting;

/// <summary>Sans base de données : le démarrage échoue avant tout accès.</summary>
public sealed class ProductionConfigurationTests
{
    [Fact]
    public void Production_startup_is_refused_with_a_clear_message_when_secrets_are_missing()
    {
        // appsettings.Production.json choisit R2 : ses paramètres sont exigés eux aussi.
        using var app = new WebApplicationFactory<Program>().WithWebHostBuilder(builder =>
        {
            builder.UseEnvironment("Production");
            builder.UseSetting("ConnectionStrings:Flowlift", "Host=db;Database=flowlift");
        });

        var exception = Assert.ThrowsAny<Exception>(() => app.CreateClient());

        var message = Flatten(exception);
        Assert.Contains("Configuration de production incomplète", message);
        Assert.Contains("Jwt__Key", message);
        Assert.Contains("Storage__R2__BucketName", message);
        Assert.Contains("Storage__R2__SecretAccessKey", message);
        Assert.DoesNotContain("ConnectionStrings__Flowlift", message);
    }

    [Fact]
    public void Complete_configuration_has_nothing_missing()
    {
        var configuration = Build(new()
        {
            ["ConnectionStrings:Flowlift"] = "Host=db",
            ["Jwt:Key"] = FlowliftApiFactory.JwtKey,
            ["Storage:Provider"] = "R2",
            ["Storage:R2:AccountId"] = "account",
            ["Storage:R2:BucketName"] = "flowlift",
            ["Storage:R2:AccessKeyId"] = "key",
            ["Storage:R2:SecretAccessKey"] = "secret",
            ["Storage:R2:PublicBaseUrl"] = "https://media.flowlift.app",
            ["ForwardedHeaders:Enabled"] = "true",
            ["ForwardedHeaders:KnownNetworks:0"] = "10.0.0.0/8",
        });

        Assert.Empty(ProductionConfiguration.Missing(configuration));
    }

    [Fact]
    public void Enabling_forwarded_headers_without_trusted_proxies_is_reported()
    {
        var configuration = Build(new()
        {
            ["ConnectionStrings:Flowlift"] = "Host=db",
            ["Jwt:Key"] = FlowliftApiFactory.JwtKey,
            ["ForwardedHeaders:Enabled"] = "true",
        });

        Assert.Contains(ProductionConfiguration.Missing(configuration), item => item.StartsWith("ForwardedHeaders__KnownProxies__0", StringComparison.Ordinal));
    }

    private static IConfiguration Build(Dictionary<string, string?> values) =>
        new ConfigurationBuilder().AddInMemoryCollection(values).Build();

    private static string Flatten(Exception exception) =>
        exception is AggregateException aggregate
            ? string.Join(" | ", aggregate.Flatten().InnerExceptions.Select(Flatten))
            : exception.Message + (exception.InnerException is { } inner ? " | " + Flatten(inner) : string.Empty);
}
