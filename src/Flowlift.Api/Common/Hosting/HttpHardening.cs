using System.Net;
using Microsoft.AspNetCore.HttpOverrides;
using Microsoft.AspNetCore.Http.Features;
using Microsoft.Extensions.Options;
using Flowlift.Api.Common.Storage;

namespace Flowlift.Api.Common.Hosting;

/// <summary>
/// Section « ForwardedHeaders » : derrière un reverse proxy, X-Forwarded-For et X-Forwarded-Proto ne sont crus
/// que s'ils viennent d'un proxy de confiance listé ici (sinon n'importe quel client choisirait son IP et
/// contournerait le rate limiting).
/// </summary>
public sealed class ProxyOptions
{
    public const string SectionName = "ForwardedHeaders";

    public bool Enabled { get; set; }

    /// <summary>Adresses IP exactes des proxys (ex. « 10.0.0.5 »).</summary>
    public List<string> KnownProxies { get; set; } = [];

    /// <summary>Réseaux des proxys en notation CIDR (ex. « 10.0.0.0/8 »).</summary>
    public List<string> KnownNetworks { get; set; } = [];

    /// <summary>Nombre de proxys traversés à prendre en compte.</summary>
    public int ForwardLimit { get; set; } = 1;
}

/// <summary>Section « Limits ».</summary>
public sealed class RequestLimitsOptions
{
    public const string SectionName = "Limits";

    /// <summary>Taille maximale d'un corps de requête (1 Mo) ; les envois d'images ont leur propre limite.</summary>
    public long MaxRequestBodyBytes { get; set; } = 1024 * 1024;
}

public static class HttpHardening
{
    public static WebApplicationBuilder AddHttpHardening(this WebApplicationBuilder builder)
    {
        var services = builder.Services;
        services.AddOptions<ProxyOptions>().BindConfiguration(ProxyOptions.SectionName);
        services.AddOptions<ForwardedHeadersOptions>().Configure<IOptions<ProxyOptions>>((options, proxies) =>
        {
            options.ForwardedHeaders = ForwardedHeaders.XForwardedFor | ForwardedHeaders.XForwardedProto;
            options.ForwardLimit = proxies.Value.ForwardLimit;
            // Pas de proxy implicite (par défaut : loopback) : seuls ceux de la configuration sont crus.
            options.KnownProxies.Clear();
            options.KnownIPNetworks.Clear();
            foreach (var proxy in proxies.Value.KnownProxies)
            {
                options.KnownProxies.Add(IPAddress.Parse(proxy));
            }

            foreach (var network in proxies.Value.KnownNetworks)
            {
                options.KnownIPNetworks.Add(System.Net.IPNetwork.Parse(network));
            }
        });

        // Taille maximale explicite des corps de requête (Kestrel) et des formulaires multipart.
        var limits = builder.Configuration.GetSection(RequestLimitsOptions.SectionName).Get<RequestLimitsOptions>() ?? new RequestLimitsOptions();
        builder.WebHost.ConfigureKestrel(kestrel =>
        {
            kestrel.AddServerHeader = false;
            kestrel.Limits.MaxRequestBodySize = limits.MaxRequestBodyBytes;
        });
        services.Configure<FormOptions>(form => form.MultipartBodyLengthLimit = ImageUploads.MaxRequestBytes);

        services.AddHsts(hsts =>
        {
            hsts.MaxAge = TimeSpan.FromDays(180);
            hsts.IncludeSubDomains = true;
        });
        return builder;
    }

    /// <summary>En tête de pipeline : la vraie IP du client (rate limiting, logs) et le vrai schéma (HSTS).</summary>
    public static IApplicationBuilder UseTrustedForwardedHeaders(this IApplicationBuilder app)
    {
        var proxies = app.ApplicationServices.GetRequiredService<IOptions<ProxyOptions>>().Value;
        return proxies.Enabled ? app.UseForwardedHeaders() : app;
    }

    /// <summary>En-têtes de sécurité de base, sur toutes les réponses (y compris les erreurs).</summary>
    public static IApplicationBuilder UseSecurityHeaders(this IApplicationBuilder app) =>
        app.Use((context, next) =>
        {
            context.Response.OnStarting(() =>
            {
                var headers = context.Response.Headers;
                headers.XContentTypeOptions = "nosniff";
                headers.XFrameOptions = "DENY";
                headers["Referrer-Policy"] = "no-referrer";
                headers["Permissions-Policy"] = "camera=(), microphone=(), geolocation=()";
                headers["Cross-Origin-Opener-Policy"] = "same-origin";
                // API JSON : aucune ressource à charger. Scalar (Development) a besoin de ses scripts.
                if (!context.Request.Path.StartsWithSegments("/scalar"))
                {
                    headers.ContentSecurityPolicy = "default-src 'none'; frame-ancestors 'none'";
                }

                return Task.CompletedTask;
            });
            return next(context);
        });
}

/// <summary>
/// « dotnet Flowlift.Api.dll healthcheck » : interroge /health de l'instance locale (HEALTHCHECK Docker, l'image
/// chiseled n'a ni shell ni curl). Code de sortie 0 si l'API répond 200.
/// </summary>
public static class HealthProbe
{
    public static async Task<int> RunAsync()
    {
        var port = (Environment.GetEnvironmentVariable("ASPNETCORE_HTTP_PORTS") ?? "8080").Split(';', ',')[0];
        using var client = new HttpClient { Timeout = TimeSpan.FromSeconds(5) };
        try
        {
            using var response = await client.GetAsync(new Uri($"http://127.0.0.1:{port}/health"));
            return response.IsSuccessStatusCode ? 0 : 1;
        }
        catch (Exception exception) when (exception is HttpRequestException or TaskCanceledException)
        {
            return 1;
        }
    }
}
