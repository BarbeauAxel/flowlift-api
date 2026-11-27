using Amazon.Runtime;
using Amazon.S3;
using Amazon.S3.Model;
using Microsoft.Extensions.Options;

namespace Flowlift.Api.Common.Storage;

/// <summary>Section « Storage:R2 ». Les clés d'accès sont des secrets : variables d'environnement uniquement.</summary>
public sealed class R2StorageOptions
{
    /// <summary>Identifiant du compte Cloudflare : l'API S3 est https://&lt;AccountId&gt;.r2.cloudflarestorage.com.</summary>
    public string? AccountId { get; set; }

    public string? BucketName { get; set; }

    public string? AccessKeyId { get; set; }

    public string? SecretAccessKey { get; set; }

    /// <summary>URL publique du bucket (domaine personnalisé ou r2.dev), préfixe des URL renvoyées à l'appli.</summary>
    public string? PublicBaseUrl { get; set; }

    /// <summary>Point d'accès S3 explicite, à la place de celui déduit d'AccountId (tests avec MinIO).</summary>
    public string? ServiceUrl { get; set; }

    public Uri Endpoint => new(string.IsNullOrWhiteSpace(ServiceUrl) ? $"https://{AccountId}.r2.cloudflarestorage.com" : ServiceUrl);

    /// <summary>Paramètres manquants, au format des variables d'environnement.</summary>
    public IReadOnlyList<string> MissingSettings()
    {
        var missing = new List<string>();
        if (string.IsNullOrWhiteSpace(AccountId) && string.IsNullOrWhiteSpace(ServiceUrl))
        {
            missing.Add("Storage__R2__AccountId");
        }

        Add(BucketName, "Storage__R2__BucketName");
        Add(AccessKeyId, "Storage__R2__AccessKeyId");
        Add(SecretAccessKey, "Storage__R2__SecretAccessKey");
        Add(PublicBaseUrl, "Storage__R2__PublicBaseUrl");
        return missing;

        void Add(string? value, string name)
        {
            if (string.IsNullOrWhiteSpace(value))
            {
                missing.Add(name);
            }
        }
    }
}

/// <summary>
/// Stockage Cloudflare R2 via l'API compatible S3 (SDK AWS). Les fichiers sont immuables (clé unique) :
/// ils sont servis avec un cache long par le domaine public du bucket.
/// </summary>
public sealed class R2FileStorage : IFileStorage, IDisposable
{
    private readonly R2StorageOptions _options;
    private readonly TimeProvider _time;
    private readonly Lazy<AmazonS3Client> _client;

    public R2FileStorage(IOptions<FileStorageOptions> options, TimeProvider time)
    {
        _options = options.Value.R2;
        _time = time;
        _client = new Lazy<AmazonS3Client>(CreateClient); // créé au premier usage : inutile en stockage Local
    }

    public async Task<string> SaveAsync(Stream content, string contentType, CancellationToken cancellationToken = default)
    {
        var key = FileKeys.Create(contentType, _time);
        await _client.Value.PutObjectAsync(new PutObjectRequest
        {
            BucketName = _options.BucketName,
            Key = key,
            InputStream = content,
            AutoCloseStream = false,
            ContentType = contentType,
            Headers = { CacheControl = "public, max-age=31536000, immutable" },
            // R2 ne gère pas l'envoi « chunked » signé ; ne pas signer la charge utile n'est permis qu'en HTTPS.
            UseChunkEncoding = false,
            DisablePayloadSigning = _options.Endpoint.Scheme == Uri.UriSchemeHttps,
        }, cancellationToken);
        return key;
    }

    /// <summary>Sans effet si l'objet n'existe pas (comportement S3).</summary>
    public async Task DeleteAsync(string path, CancellationToken cancellationToken = default) =>
        await _client.Value.DeleteObjectAsync(_options.BucketName, path, cancellationToken);

    public string GetPublicUrl(string path) => $"{_options.PublicBaseUrl!.TrimEnd('/')}/{path}";

    public void Dispose()
    {
        if (_client.IsValueCreated)
        {
            _client.Value.Dispose();
        }
    }

    private AmazonS3Client CreateClient() => new(
        new BasicAWSCredentials(_options.AccessKeyId, _options.SecretAccessKey),
        new AmazonS3Config
        {
            ServiceURL = _options.Endpoint.ToString(),
            ForcePathStyle = true,
            AuthenticationRegion = "auto",
            // Sommes de contrôle ajoutées par défaut depuis le SDK v4 : pas toutes reconnues par R2.
            RequestChecksumCalculation = RequestChecksumCalculation.WHEN_REQUIRED,
            ResponseChecksumValidation = ResponseChecksumValidation.WHEN_REQUIRED,
        });
}
