using System.Net;
using Microsoft.EntityFrameworkCore;
using SkiaSharp;

namespace Flowlift.Tests.Common;

/// <summary>Chaîne de traitement des images, vérifiée sur le fichier réellement stocké après PUT /me/avatar.</summary>
[Collection(IntegrationCollection.Name)]
public sealed class ImageProcessingTests(FlowliftApiFactory factory)
{
    [Fact]
    public async Task Gps_metadata_is_removed_orientation_applied_and_output_is_webp()
    {
        var (client, auth) = await factory.CreateUserAsync();
        // Photo 200×100 (gauche rouge, droite bleue), orientation EXIF 6 : à afficher tournée de 90° horaire.
        var input = TestImages.JpegWithExif(orientation: 6);
        Assert.True(TestImages.Contains(input, "Exif\0\0"u8));
        Assert.True(TestImages.Contains(input, TestImages.GpsSecondsRational));
        using (var source = SKCodec.Create(SKData.CreateCopy(input)))
        {
            Assert.Equal(SKEncodedOrigin.RightTop, source.EncodedOrigin); // l'EXIF est bien lisible avant
        }

        var response = await TestImages.UploadAsync(client, "/me/avatar", input, "IMG_0001.jpg", "image/jpeg");

        Assert.Equal(HttpStatusCode.OK, response.StatusCode);
        var stored = await File.ReadAllBytesAsync(factory.StoredFile(await AvatarPathAsync(auth.User.Id)));

        // WebP, sans aucun bloc de métadonnées.
        Assert.True(stored.AsSpan(0, 4).SequenceEqual("RIFF"u8) && stored.AsSpan(8, 4).SequenceEqual("WEBP"u8));
        Assert.False(TestImages.Contains(stored, "Exif"u8));
        Assert.False(TestImages.Contains(stored, "EXIF"u8));
        Assert.False(TestImages.Contains(stored, "XMP "u8));
        Assert.False(TestImages.Contains(stored, TestImages.GpsSecondsRational));

        // Orientation appliquée : 100×200, la moitié gauche (rouge) est devenue la moitié haute.
        using var bitmap = SKBitmap.Decode(stored);
        Assert.Equal((100, 200), (bitmap.Width, bitmap.Height));
        AssertMostly(bitmap.GetPixel(50, 40), red: true);
        AssertMostly(bitmap.GetPixel(50, 160), red: false);
        using var output = SKCodec.Create(SKData.CreateCopy(stored));
        Assert.Equal(SKEncodedOrigin.TopLeft, output.EncodedOrigin);
    }

    [Fact]
    public async Task Avatar_is_resized_to_512_px_on_its_longest_side()
    {
        var (client, auth) = await factory.CreateUserAsync();

        var response = await TestImages.UploadAsync(client, "/me/avatar", TestImages.Png(2000, 1000), "grand.png", "image/png");

        Assert.Equal(HttpStatusCode.OK, response.StatusCode);
        using var bitmap = SKBitmap.Decode(await File.ReadAllBytesAsync(factory.StoredFile(await AvatarPathAsync(auth.User.Id))));
        Assert.Equal((512, 256), (bitmap.Width, bitmap.Height));
    }

    [Fact]
    public async Task Small_image_is_not_enlarged()
    {
        var (client, auth) = await factory.CreateUserAsync();

        await TestImages.UploadAsync(client, "/me/avatar", TestImages.Png(120, 80), "petit.png", "image/png");

        using var bitmap = SKBitmap.Decode(await File.ReadAllBytesAsync(factory.StoredFile(await AvatarPathAsync(auth.User.Id))));
        Assert.Equal((120, 80), (bitmap.Width, bitmap.Height));
    }

    [Fact]
    public async Task Corrupted_file_with_valid_signature_returns_400()
    {
        var (client, _) = await factory.CreateUserAsync();

        var response = await TestImages.UploadAsync(client, "/me/avatar", TestImages.CorruptedPng(), "casse.png", "image/png");

        await response.AssertProblemAsync(HttpStatusCode.BadRequest, "unsupported_image_type");
    }

    [Fact]
    public async Task Truncated_image_returns_400()
    {
        var (client, _) = await factory.CreateUserAsync();
        var png = TestImages.Png(400, 400);

        var response = await TestImages.UploadAsync(client, "/me/avatar", png[..(png.Length / 2)], "coupe.png", "image/png");

        await response.AssertProblemAsync(HttpStatusCode.BadRequest, "unsupported_image_type");
    }

    [Fact]
    public async Task Gif_is_refused_even_though_it_decodes()
    {
        var (client, _) = await factory.CreateUserAsync();
        byte[] gif = [.. "GIF89a"u8, 1, 0, 1, 0, 0, 0, 0, 0x2C, 0, 0, 0, 0, 1, 0, 1, 0, 0, 2, 2, 0x44, 1, 0, 0x3B];

        var response = await TestImages.UploadAsync(client, "/me/avatar", gif, "anim.gif", "image/gif");

        await response.AssertProblemAsync(HttpStatusCode.BadRequest, "unsupported_image_type");
    }

    private async Task<string> AvatarPathAsync(Guid userId)
    {
        await using var db = factory.CreateDbContext();
        return (await db.Users.AsNoTracking().Include(u => u.AvatarPicture).SingleAsync(u => u.Id == userId)).AvatarPicture!.Path;
    }

    /// <summary>WebP avec perte : on vérifie la couleur dominante, pas la valeur exacte.</summary>
    private static void AssertMostly(SKColor color, bool red)
    {
        if (red)
        {
            Assert.True(color.Red > 200 && color.Blue < 60, $"Rouge attendu, obtenu {color}");
        }
        else
        {
            Assert.True(color.Blue > 200 && color.Red < 60, $"Bleu attendu, obtenu {color}");
        }
    }
}
