using Flowlift.Api.Common.Errors;
using SkiaSharp;

namespace Flowlift.Api.Common.Storage;

/// <summary>Image prête à stocker : réencodée, sans aucune métadonnée.</summary>
public sealed record ProcessedImage(byte[] Content, string ContentType, int Width, int Height);

/// <summary>
/// Normalise toute image reçue avant stockage : décodage complet, rotation selon l'orientation EXIF,
/// redimensionnement, réencodage en WebP. Le réencodage repart des pixels : aucune métadonnée (EXIF, GPS,
/// XMP, profil…) du fichier d'origine n'est conservée.
/// </summary>
public interface IImageProcessor
{
    /// <exception cref="BadRequestException">Format non accepté ou fichier qui ne se décode pas (unsupported_image_type).</exception>
    ProcessedImage Process(ReadOnlySpan<byte> input, int maxDimension);
}

public static class ImageSizes
{
    public const int Avatar = 512;
    public const int Default = 1024;

    /// <summary>Taille maximale d'un fichier envoyé.</summary>
    public const long MaxUploadBytes = 5 * 1024 * 1024;

    /// <summary>Au-delà, refus avant décodage (une petite image compressée peut cacher des milliards de pixels).</summary>
    public const long MaxPixels = 40_000_000;
}

public sealed class SkiaImageProcessor : IImageProcessor
{
    public const string OutputContentType = "image/webp";
    private const int WebpQuality = 80;

    public ProcessedImage Process(ReadOnlySpan<byte> input, int maxDimension)
    {
        // Liste blanche par signature : Skia décode aussi GIF, BMP, ICO… que l'on ne veut pas accepter.
        if (ImageSignature.Detect(input) is null)
        {
            throw Unsupported();
        }

        using var data = SKData.CreateCopy(input);
        using var codec = SKCodec.Create(data) ?? throw Unsupported();
        var info = codec.Info;
        if (info.Width <= 0 || info.Height <= 0 || (long)info.Width * info.Height > ImageSizes.MaxPixels)
        {
            throw Unsupported();
        }

        using var decoded = new SKBitmap(new SKImageInfo(info.Width, info.Height, SKColorType.Rgba8888, SKAlphaType.Premul));
        if (codec.GetPixels(decoded.Info, decoded.GetPixels()) != SKCodecResult.Success)
        {
            throw Unsupported(); // fichier tronqué ou corrompu
        }

        using var oriented = ApplyOrientation(decoded, codec.EncodedOrigin);
        using var resized = Resize(oriented, maxDimension);
        var target = resized ?? oriented;

        using var encoded = target.Encode(SKEncodedImageFormat.Webp, WebpQuality) ?? throw Unsupported();
        return new ProcessedImage(encoded.ToArray(), OutputContentType, target.Width, target.Height);
    }

    /// <returns>Une nouvelle image si un redimensionnement est nécessaire, sinon null.</returns>
    private static SKBitmap? Resize(SKBitmap source, int maxDimension)
    {
        var longest = Math.Max(source.Width, source.Height);
        if (longest <= maxDimension)
        {
            return null;
        }

        var scale = (double)maxDimension / longest;
        var width = Math.Max(1, (int)Math.Round(source.Width * scale));
        var height = Math.Max(1, (int)Math.Round(source.Height * scale));
        return source.Resize(new SKImageInfo(width, height, source.ColorType, source.AlphaType), new SKSamplingOptions(SKCubicResampler.Mitchell))
            ?? throw Unsupported();
    }

    /// <summary>
    /// Redresse l'image selon l'orientation EXIF (les 8 cas). Renvoie une copie, à libérer par l'appelant,
    /// y compris quand aucune rotation n'est nécessaire.
    /// </summary>
    private static SKBitmap ApplyOrientation(SKBitmap source, SKEncodedOrigin origin)
    {
        var swapsAxes = origin is SKEncodedOrigin.LeftTop or SKEncodedOrigin.RightTop
            or SKEncodedOrigin.RightBottom or SKEncodedOrigin.LeftBottom;
        var (width, height) = swapsAxes ? (source.Height, source.Width) : (source.Width, source.Height);

        var result = new SKBitmap(new SKImageInfo(width, height, source.ColorType, source.AlphaType));
        using var canvas = new SKCanvas(result);
        switch (origin)
        {
            case SKEncodedOrigin.TopRight: // miroir horizontal
                canvas.Translate(width, 0);
                canvas.Scale(-1, 1);
                break;
            case SKEncodedOrigin.BottomRight: // 180°
                canvas.Translate(width, height);
                canvas.RotateDegrees(180);
                break;
            case SKEncodedOrigin.BottomLeft: // miroir vertical
                canvas.Translate(0, height);
                canvas.Scale(1, -1);
                break;
            case SKEncodedOrigin.LeftTop: // transposition
                canvas.RotateDegrees(90);
                canvas.Scale(1, -1);
                break;
            case SKEncodedOrigin.RightTop: // 90° horaire (photo de téléphone tenu droit)
                canvas.Translate(width, 0);
                canvas.RotateDegrees(90);
                break;
            case SKEncodedOrigin.RightBottom: // transposition inverse
                canvas.Translate(width, height);
                canvas.RotateDegrees(90);
                canvas.Scale(-1, 1);
                break;
            case SKEncodedOrigin.LeftBottom: // 90° anti-horaire
                canvas.Translate(0, height);
                canvas.RotateDegrees(270);
                break;
        }

        canvas.DrawBitmap(source, 0, 0, new SKSamplingOptions(SKFilterMode.Nearest), paint: null); // 1 pixel → 1 pixel
        canvas.Flush();
        return result;
    }

    private static BadRequestException Unsupported() =>
        new("Image illisible ou format non pris en charge : JPEG, PNG ou WebP uniquement.", "unsupported_image_type");
}
