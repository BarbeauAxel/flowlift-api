using System.Net;
using System.Net.Http.Json;
using Flowlift.Api.Features.Users;
using Microsoft.EntityFrameworkCore;
using SkiaSharp;

namespace Flowlift.Tests.Features.Users;

[Collection(IntegrationCollection.Name)]
public sealed class AvatarTests(FlowliftApiFactory factory)
{
    private static readonly byte[] PngHeader = [0x89, 0x50, 0x4E, 0x47, 0x0D, 0x0A, 0x1A, 0x0A];

    [Theory]
    [InlineData("image/png")]
    [InlineData("image/jpeg")]
    [InlineData("image/webp")]
    public async Task Valid_image_becomes_the_avatar(string type)
    {
        var (client, auth) = await factory.CreateUserAsync();

        var response = await UploadAsync(client, Image(type), "photo.bin", "application/octet-stream");

        Assert.Equal(HttpStatusCode.OK, response.StatusCode);
        var avatarUrl = (await response.Content.ReadFromJsonAsync<AvatarResponse>())!.AvatarUrl;
        Assert.StartsWith("/files/", avatarUrl);
        Assert.EndsWith(".webp", avatarUrl); // toujours réencodée en WebP
        Assert.Equal(avatarUrl, (await client.GetFromJsonAsync<MeResponse>("/me", TestJson.Options))!.AvatarUrl);

        await using var db = factory.CreateDbContext();
        var user = await db.Users.Include(u => u.AvatarPicture).SingleAsync(u => u.Id == auth.User.Id);
        Assert.Equal(auth.User.Id, user.AvatarPicture!.UploadedByUserId);
        Assert.True(File.Exists(factory.StoredFile(user.AvatarPicture.Path)));
    }

    [Fact]
    public async Task Text_file_renamed_as_png_is_rejected()
    {
        var (client, _) = await factory.CreateUserAsync();

        var response = await UploadAsync(client, "pas une image, juste du texte"u8.ToArray(), "avatar.png", "image/png");

        await response.AssertProblemAsync(HttpStatusCode.BadRequest, "unsupported_image_type");
    }

    [Fact]
    public async Task Image_over_5_MB_is_rejected()
    {
        var (client, _) = await factory.CreateUserAsync();
        var tooLarge = new byte[Flowlift.Api.Common.Storage.ImageSizes.MaxUploadBytes + 1];
        PngHeader.CopyTo(tooLarge, 0);

        var response = await UploadAsync(client, tooLarge, "avatar.png", "image/png");

        await response.AssertProblemAsync(HttpStatusCode.RequestEntityTooLarge, "file_too_large");
    }

    [Fact]
    public async Task Replacing_the_avatar_deletes_the_previous_file_and_row()
    {
        var (client, auth) = await factory.CreateUserAsync();
        await UploadAsync(client, Image("image/png"), "a.png", "image/png");
        var first = await CurrentAvatarAsync(auth.User.Id);

        await UploadAsync(client, Image("image/jpeg"), "b.jpg", "image/jpeg");
        var second = await CurrentAvatarAsync(auth.User.Id);

        Assert.NotEqual(first.Id, second.Id);
        Assert.False(File.Exists(factory.StoredFile(first.Path)));
        Assert.True(File.Exists(factory.StoredFile(second.Path)));
        await using var db = factory.CreateDbContext();
        Assert.False(await db.Pictures.AnyAsync(p => p.Id == first.Id));
    }

    [Fact]
    public async Task Deleting_the_avatar_removes_file_and_row()
    {
        var (client, auth) = await factory.CreateUserAsync();
        await UploadAsync(client, Image("image/webp"), "a.webp", "image/webp");
        var avatar = await CurrentAvatarAsync(auth.User.Id);

        var response = await client.DeleteAsync("/me/avatar");

        Assert.Equal(HttpStatusCode.NoContent, response.StatusCode);
        Assert.False(File.Exists(factory.StoredFile(avatar.Path)));
        Assert.Null((await client.GetFromJsonAsync<MeResponse>("/me", TestJson.Options))!.AvatarUrl);
        await using var db = factory.CreateDbContext();
        Assert.False(await db.Pictures.AnyAsync(p => p.Id == avatar.Id));
    }

    [Fact]
    public async Task Missing_file_returns_400()
    {
        var (client, _) = await factory.CreateUserAsync();
        using var form = new MultipartFormDataContent { { new StringContent("x"), "autre" } };

        var response = await client.PutAsync("/me/avatar", form);

        await response.AssertProblemAsync(HttpStatusCode.BadRequest);
    }

    /// <summary>Vraie image du format demandé (200×100).</summary>
    internal static byte[] Image(string type) => TestImages.Encode(type switch
    {
        "image/png" => SKEncodedImageFormat.Png,
        "image/jpeg" => SKEncodedImageFormat.Jpeg,
        "image/webp" => SKEncodedImageFormat.Webp,
        _ => throw new ArgumentOutOfRangeException(nameof(type)),
    });

    internal static Task<HttpResponseMessage> UploadAsync(HttpClient client, byte[] bytes, string fileName, string contentType) =>
        TestImages.UploadAsync(client, "/me/avatar", bytes, fileName, contentType);

    private async Task<Flowlift.Api.Features.Users.Picture> CurrentAvatarAsync(Guid userId)
    {
        await using var db = factory.CreateDbContext();
        var user = await db.Users.AsNoTracking().Include(u => u.AvatarPicture).SingleAsync(u => u.Id == userId);
        return user.AvatarPicture!;
    }
}
