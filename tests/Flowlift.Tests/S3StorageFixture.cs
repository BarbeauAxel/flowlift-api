using Amazon.Runtime;
using Amazon.S3;
using DotNet.Testcontainers.Builders;
using DotNet.Testcontainers.Containers;
using Flowlift.Api.Common.Storage;

namespace Flowlift.Tests;

/// <summary>
/// Stockage compatible S3 jetable pour tester R2FileStorage. RustFS (Apache-2.0) remplace MinIO, dont les images
/// Docker ne sont plus distribuées : même API S3, signatures SigV4 vérifiées.
/// </summary>
public sealed class S3StorageFixture : IAsyncLifetime
{
    public const string AccessKey = "flowlift-test";
    public const string SecretKey = "flowlift-test-secret";
    public const string Bucket = "flowlift-test";
    public const string PublicBaseUrl = "https://cdn.flowlift.test/media";

    private const int S3Port = 9000;

    private readonly IContainer _container = new ContainerBuilder("rustfs/rustfs:1.0.7")
        .WithEnvironment("RUSTFS_ACCESS_KEY", AccessKey)
        .WithEnvironment("RUSTFS_SECRET_KEY", SecretKey)
        .WithPortBinding(S3Port, assignRandomHostPort: true)
        .WithWaitStrategy(Wait.ForUnixContainer().UntilHttpRequestIsSucceeded(request => request.ForPort(S3Port).ForPath("/health")))
        .Build();

    public string ServiceUrl => $"http://{_container.Hostname}:{_container.GetMappedPublicPort(S3Port)}";

    public R2StorageOptions Options => new()
    {
        ServiceUrl = ServiceUrl,
        BucketName = Bucket,
        AccessKeyId = AccessKey,
        SecretAccessKey = SecretKey,
        PublicBaseUrl = PublicBaseUrl,
    };

    /// <summary>Client S3 indépendant de l'API, pour vérifier ce qui est réellement stocké.</summary>
    public AmazonS3Client CreateClient() => new(
        new BasicAWSCredentials(AccessKey, SecretKey),
        new AmazonS3Config { ServiceURL = ServiceUrl, ForcePathStyle = true, AuthenticationRegion = "auto" });

    public async Task InitializeAsync()
    {
        await _container.StartAsync();
        using var client = CreateClient();
        await client.PutBucketAsync(Bucket);
    }

    public async Task DisposeAsync() => await _container.DisposeAsync();
}
