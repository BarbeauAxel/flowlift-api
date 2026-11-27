using Microsoft.Extensions.FileProviders;
using Microsoft.Extensions.Options;

namespace Flowlift.Api.Common.Storage;

/// <summary>
/// Stockage des fichiers envoyés (photos). Le code métier ne connaît que le chemin renvoyé par
/// <see cref="SaveAsync"/>, enregistré en base (Picture.Path) : changer d'implémentation (Cloudflare R2)
/// ne change ni le métier ni les données.
/// </summary>
public interface IFileStorage
{
    /// <returns>Chemin relatif du fichier (ex. « 2026/11/0193….webp »), à enregistrer en base.</returns>
    Task<string> SaveAsync(Stream content, string contentType, CancellationToken cancellationToken = default);

    /// <summary>Supprime le fichier ; sans effet s'il n'existe pas.</summary>
    Task DeleteAsync(string path, CancellationToken cancellationToken = default);

    /// <summary>URL publique du fichier (relative en local, absolue avec un CDN).</summary>
    string GetPublicUrl(string path);
}

public enum StorageProvider
{
    /// <summary>Disque local (développement, tests, docker compose).</summary>
    Local,

    /// <summary>Cloudflare R2 (production).</summary>
    R2,
}

/// <summary>Section « Storage ».</summary>
public sealed class FileStorageOptions
{
    public const string SectionName = "Storage";

    public StorageProvider Provider { get; set; } = StorageProvider.Local;

    public R2StorageOptions R2 { get; set; } = new();

    /// <summary>Dossier des fichiers, relatif à la racine du contenu s'il n'est pas absolu.</summary>
    public string LocalPath { get; set; } = "storage";

    /// <summary>Préfixe des URL publiques (servi en statique en Development).</summary>
    public string PublicBaseUrl { get; set; } = "/files";
}

/// <summary>Clés des fichiers : « aaaa/mm/&lt;guid v7&gt;.ext », communes à tous les stockages.</summary>
public static class FileKeys
{
    private static readonly Dictionary<string, string> Extensions = new(StringComparer.OrdinalIgnoreCase)
    {
        ["image/jpeg"] = ".jpg",
        ["image/png"] = ".png",
        ["image/webp"] = ".webp",
    };

    public static string Create(string contentType, TimeProvider time) =>
        $"{time.GetUtcNow():yyyy/MM}/{Guid.CreateVersion7():N}{Extensions.GetValueOrDefault(contentType, ".bin")}";
}

/// <summary>Stockage sur disque, pour le développement et les tests.</summary>
public sealed class LocalFileStorage(IOptions<FileStorageOptions> options, IHostEnvironment environment, TimeProvider time) : IFileStorage
{
    public string RootPath { get; } = Path.GetFullPath(Path.Combine(environment.ContentRootPath, options.Value.LocalPath));

    public async Task<string> SaveAsync(Stream content, string contentType, CancellationToken cancellationToken = default)
    {
        var relativePath = FileKeys.Create(contentType, time);
        var fullPath = Resolve(relativePath);
        Directory.CreateDirectory(Path.GetDirectoryName(fullPath)!);

        await using var file = new FileStream(fullPath, FileMode.CreateNew, FileAccess.Write, FileShare.None, 81920, useAsync: true);
        await content.CopyToAsync(file, cancellationToken);
        return relativePath;
    }

    public Task DeleteAsync(string path, CancellationToken cancellationToken = default)
    {
        File.Delete(Resolve(path)); // sans erreur si le fichier n'existe pas
        return Task.CompletedTask;
    }

    public string GetPublicUrl(string path) => $"{options.Value.PublicBaseUrl.TrimEnd('/')}/{path}";

    /// <summary>Chemin absolu, en refusant tout chemin qui sortirait du dossier de stockage (« ../ »).</summary>
    private string Resolve(string relativePath)
    {
        var fullPath = Path.GetFullPath(Path.Combine(RootPath, relativePath));
        if (!fullPath.StartsWith(RootPath + Path.DirectorySeparatorChar, StringComparison.Ordinal))
        {
            throw new InvalidOperationException($"Chemin de fichier hors du stockage : {relativePath}");
        }

        return fullPath;
    }
}

public static class FileStorageExtensions
{
    public static IServiceCollection AddFileStorage(this IServiceCollection services)
    {
        services.AddOptions<FileStorageOptions>()
            .BindConfiguration(FileStorageOptions.SectionName)
            .Validate(
                options => options.Provider != StorageProvider.R2 || options.R2.MissingSettings().Count == 0,
                "Storage:Provider vaut R2 mais la configuration Storage:R2 est incomplète.")
            .ValidateOnStart();
        services.AddSingleton<LocalFileStorage>();
        services.AddSingleton<R2FileStorage>();

        // Choix par configuration (Storage:Provider) : le code métier ne dépend que de IFileStorage.
        services.AddSingleton<IFileStorage>(provider =>
            provider.GetRequiredService<IOptions<FileStorageOptions>>().Value.Provider == StorageProvider.R2
                ? provider.GetRequiredService<R2FileStorage>()
                : provider.GetRequiredService<LocalFileStorage>());
        services.AddSingleton<IImageProcessor, SkiaImageProcessor>();
        services.AddScoped<ImageUploads>();
        return services;
    }

    /// <summary>Sert les fichiers locaux sous <see cref="FileStorageOptions.PublicBaseUrl"/> (stockage Local uniquement).</summary>
    public static IApplicationBuilder UseLocalFileStorage(this IApplicationBuilder app)
    {
        var storage = app.ApplicationServices.GetRequiredService<LocalFileStorage>();
        var options = app.ApplicationServices.GetRequiredService<IOptions<FileStorageOptions>>().Value;
        Directory.CreateDirectory(storage.RootPath);

        return app.UseStaticFiles(new StaticFileOptions
        {
            FileProvider = new PhysicalFileProvider(storage.RootPath),
            // PublicBaseUrl peut être absolue (« http://localhost:8080/files ») : seul son chemin sert de route.
            RequestPath = (Uri.TryCreate(options.PublicBaseUrl, UriKind.Absolute, out var absolute)
                ? absolute.AbsolutePath
                : options.PublicBaseUrl).TrimEnd('/'),
        });
    }
}

/// <summary>Reconnaît JPEG, PNG et WebP à leurs premiers octets (signature), indépendamment du nom ou du Content-Type.</summary>
public static class ImageSignature
{
    public const int HeaderLength = 12;

    /// <returns>Le type MIME réel, ou null si ce n'est pas une image acceptée.</returns>
    public static string? Detect(ReadOnlySpan<byte> header)
    {
        if (header.StartsWith((ReadOnlySpan<byte>)[0xFF, 0xD8, 0xFF]))
        {
            return "image/jpeg";
        }

        if (header.StartsWith((ReadOnlySpan<byte>)[0x89, 0x50, 0x4E, 0x47, 0x0D, 0x0A, 0x1A, 0x0A]))
        {
            return "image/png";
        }

        // RIFF <taille sur 4 octets> WEBP
        if (header.Length >= HeaderLength && header[..4].SequenceEqual("RIFF"u8) && header[8..12].SequenceEqual("WEBP"u8))
        {
            return "image/webp";
        }

        return null;
    }
}
