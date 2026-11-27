using System.Net;
using System.Net.Http.Json;
using Amazon.S3;
using Flowlift.Api.Common.Storage;
using Flowlift.Api.Features.Users;
using Microsoft.AspNetCore.Hosting;
using Microsoft.EntityFrameworkCore;
using Microsoft.Extensions.Options;

namespace Flowlift.Tests.Hosting;

[Collection(IntegrationCollection.Name)]
public sealed class R2FileStorageTests(FlowliftApiFactory factory, S3StorageFixture s3)
{
    [Fact]
    public async Task Save_stores_the_object_with_its_type_and_cache_headers_then_delete_removes_it()
    {
        using var storage = CreateStorage();
        using var client = s3.CreateClient();
        var bytes = TestImages.Png(16, 16);

        var key = await storage.SaveAsync(new MemoryStream(bytes), "image/png");

        Assert.Matches(@"^2026/01/[0-9a-f]{32}\.png$", key); // aaaa/mm de l'horloge des tests
        Assert.Equal($"{S3StorageFixture.PublicBaseUrl}/{key}", storage.GetPublicUrl(key));
        using (var stored = await client.GetObjectAsync(S3StorageFixture.Bucket, key))
        {
            using var content = new MemoryStream();
            await stored.ResponseStream.CopyToAsync(content);
            Assert.Equal(bytes, content.ToArray());
            Assert.Equal("image/png", stored.Headers.ContentType);
            Assert.Equal("public, max-age=31536000, immutable", stored.Headers.CacheControl);
        }

        await storage.DeleteAsync(key);

        var missing = await Assert.ThrowsAnyAsync<AmazonS3Exception>(() => client.GetObjectAsync(S3StorageFixture.Bucket, key));
        Assert.Equal(HttpStatusCode.NotFound, missing.StatusCode);
    }

    [Fact]
    public async Task Deleting_a_missing_object_is_silent()
    {
        using var storage = CreateStorage();

        await storage.DeleteAsync("2026/01/inexistant.webp");
    }

    [Fact]
    public async Task Api_with_provider_r2_stores_avatars_in_the_bucket_without_changing_business_code()
    {
        await using var host = factory.WithWebHostBuilder(builder =>
        {
            builder.UseSetting("Storage:Provider", "R2");
            builder.UseSetting("Storage:R2:ServiceUrl", s3.ServiceUrl);
            builder.UseSetting("Storage:R2:BucketName", S3StorageFixture.Bucket);
            builder.UseSetting("Storage:R2:AccessKeyId", S3StorageFixture.AccessKey);
            builder.UseSetting("Storage:R2:SecretAccessKey", S3StorageFixture.SecretKey);
            builder.UseSetting("Storage:R2:PublicBaseUrl", S3StorageFixture.PublicBaseUrl);
        });
        using var me = await Features.Sessions.SessionApi.RegisteredClientAsync(host);
        using var client = s3.CreateClient();

        var upload = await TestImages.UploadAsync(me, "/me/avatar", TestImages.JpegWithExif(6), "a.jpg", "image/jpeg");

        Assert.Equal(HttpStatusCode.OK, upload.StatusCode);
        var avatarUrl = (await upload.Content.ReadFromJsonAsync<AvatarResponse>())!.AvatarUrl;
        Assert.StartsWith(S3StorageFixture.PublicBaseUrl + "/", avatarUrl);
        var key = avatarUrl[(S3StorageFixture.PublicBaseUrl.Length + 1)..];
        using (var stored = await client.GetObjectAsync(S3StorageFixture.Bucket, key))
        {
            Assert.Equal("image/webp", stored.Headers.ContentType);
        }

        Assert.Equal(HttpStatusCode.NoContent, (await me.DeleteAsync("/me/avatar")).StatusCode);
        var gone = await Assert.ThrowsAnyAsync<AmazonS3Exception>(() => client.GetObjectAsync(S3StorageFixture.Bucket, key));
        Assert.Equal(HttpStatusCode.NotFound, gone.StatusCode);
        await using var db = factory.CreateDbContext();
        Assert.False(await db.Pictures.AnyAsync(picture => picture.Path == key));
    }

    private R2FileStorage CreateStorage() =>
        new(Options.Create(new FileStorageOptions { Provider = StorageProvider.R2, R2 = s3.Options }), factory.Time);
}
