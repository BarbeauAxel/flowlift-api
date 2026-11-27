using Flowlift.Api.Common.Storage;
using Microsoft.Extensions.Options;

namespace Flowlift.Api.Common.Hosting;

/// <summary>
/// En Production, l'API refuse de démarrer si un secret obligatoire manque (aucun secret n'est dans les fichiers
/// appsettings : tout vient des variables d'environnement). Liste complète dans le README.
/// <para>
/// Vérifié au DÉMARRAGE de l'hôte (ValidateOnStart), pas à sa construction : les outils qui construisent
/// l'application sans la démarrer (migration bundle, génération d'OpenAPI au build) n'en ont pas besoin.
/// </para>
/// </summary>
public static class ProductionConfiguration
{
    /// <summary>Variables d'environnement obligatoires manquantes (ou incohérentes) pour cette configuration.</summary>
    public static IReadOnlyList<string> Missing(IConfiguration configuration)
    {
        var missing = new List<string>();
        Require(configuration.GetConnectionString("Flowlift"), "ConnectionStrings__Flowlift");
        Require(configuration["Jwt:Key"], "Jwt__Key");

        var storage = configuration.GetSection(FileStorageOptions.SectionName).Get<FileStorageOptions>() ?? new FileStorageOptions();
        if (storage.Provider == StorageProvider.R2)
        {
            missing.AddRange(storage.R2.MissingSettings());
        }

        var proxies = configuration.GetSection(ProxyOptions.SectionName).Get<ProxyOptions>() ?? new ProxyOptions();
        if (proxies.Enabled && proxies.KnownProxies.Count == 0 && proxies.KnownNetworks.Count == 0)
        {
            missing.Add("ForwardedHeaders__KnownProxies__0 ou ForwardedHeaders__KnownNetworks__0 (ForwardedHeaders__Enabled vaut true)");
        }

        return missing;

        void Require(string? value, string name)
        {
            if (string.IsNullOrWhiteSpace(value))
            {
                missing.Add(name);
            }
        }
    }

    public static IServiceCollection AddProductionConfigurationCheck(this IServiceCollection services)
    {
        services.AddSingleton<IValidateOptions<ProductionReadiness>, ProductionReadinessValidator>();
        services.AddOptions<ProductionReadiness>().ValidateOnStart();
        return services;
    }

    /// <summary>Marqueur : seule sa validation compte.</summary>
    public sealed class ProductionReadiness;

    private sealed class ProductionReadinessValidator(IConfiguration configuration, IHostEnvironment environment)
        : IValidateOptions<ProductionReadiness>
    {
        public ValidateOptionsResult Validate(string? name, ProductionReadiness options)
        {
            if (!environment.IsProduction())
            {
                return ValidateOptionsResult.Success;
            }

            var missing = Missing(configuration);
            return missing.Count == 0
                ? ValidateOptionsResult.Success
                : ValidateOptionsResult.Fail(
                    "Configuration de production incomplète : l'API ne démarre pas. Variables d'environnement manquantes : "
                    + string.Join(", ", missing) + ". Voir la section « Production » du README.");
        }
    }
}
