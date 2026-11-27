using System.Buffers.Binary;
using System.Net.Http.Headers;
using SkiaSharp;

namespace Flowlift.Tests;

/// <summary>Vraies images générées avec SkiaSharp, avec ou sans bloc EXIF (orientation + position GPS).</summary>
internal static class TestImages
{
    /// <summary>Latitude GPS factice (48° 51' 29,58" N) : 2958/100 secondes, cherchée octet par octet.</summary>
    public static readonly byte[] GpsSecondsRational = [0x8E, 0x0B, 0x00, 0x00, 0x64, 0x00, 0x00, 0x00];

    /// <summary>Image unie <paramref name="width"/>×<paramref name="height"/> : moitié gauche rouge, droite bleue.</summary>
    public static byte[] Encode(SKEncodedImageFormat format, int width = 200, int height = 100)
    {
        using var bitmap = new SKBitmap(width, height);
        using (var canvas = new SKCanvas(bitmap))
        {
            using var red = new SKPaint { Color = SKColors.Red };
            using var blue = new SKPaint { Color = SKColors.Blue };
            canvas.DrawRect(0, 0, width / 2f, height, red);
            canvas.DrawRect(width / 2f, 0, width / 2f, height, blue);
        }

        using var data = bitmap.Encode(format, 90);
        return data.ToArray();
    }

    public static byte[] Png(int width = 200, int height = 100) => Encode(SKEncodedImageFormat.Png, width, height);

    /// <summary>JPEG avec un segment APP1 EXIF : orientation et position GPS (comme une photo de téléphone).</summary>
    public static byte[] JpegWithExif(ushort orientation, int width = 200, int height = 100)
    {
        var jpeg = Encode(SKEncodedImageFormat.Jpeg, width, height);
        var tiff = BuildTiff(orientation);

        var app1 = new byte[4 + 6 + tiff.Length];
        app1[0] = 0xFF;
        app1[1] = 0xE1;
        BinaryPrimitives.WriteUInt16BigEndian(app1.AsSpan(2), (ushort)(2 + 6 + tiff.Length));
        "Exif\0\0"u8.CopyTo(app1.AsSpan(4));
        tiff.CopyTo(app1, 10);

        // Juste après le marqueur SOI (FF D8).
        return [.. jpeg[..2], .. app1, .. jpeg[2..]];
    }

    /// <summary>Signature PNG valide suivie d'octets sans signification : se reconnaît mais ne se décode pas.</summary>
    public static byte[] CorruptedPng() => [.. Png()[..16], .. Enumerable.Repeat((byte)0xAB, 2048)];

    public static async Task<HttpResponseMessage> UploadAsync(HttpClient client, string url, byte[] bytes, string fileName, string contentType)
    {
        var file = new ByteArrayContent(bytes);
        file.Headers.ContentType = new MediaTypeHeaderValue(contentType);
        using var form = new MultipartFormDataContent { { file, "file", fileName } };
        return await client.PutAsync(url, form);
    }

    public static bool Contains(byte[] haystack, ReadOnlySpan<byte> needle) => haystack.AsSpan().IndexOf(needle) >= 0;

    /// <summary>TIFF petit-boutiste : IFD0 (Orientation, pointeur GPS) puis IFD GPS (LatitudeRef, Latitude).</summary>
    private static byte[] BuildTiff(ushort orientation)
    {
        const int ifd0 = 8;
        const int gpsIfd = ifd0 + 2 + (2 * 12) + 4;       // 38
        const int latitudeData = gpsIfd + 2 + (2 * 12) + 4; // 68
        var tiff = new byte[latitudeData + (3 * 8)];
        var span = tiff.AsSpan();

        "II"u8.CopyTo(span);
        BinaryPrimitives.WriteUInt16LittleEndian(span[2..], 42);
        BinaryPrimitives.WriteUInt32LittleEndian(span[4..], ifd0);

        BinaryPrimitives.WriteUInt16LittleEndian(span[ifd0..], 2);
        Entry(span[(ifd0 + 2)..], tag: 0x0112, type: 3, count: 1, value: orientation);   // Orientation (SHORT)
        Entry(span[(ifd0 + 14)..], tag: 0x8825, type: 4, count: 1, value: gpsIfd);       // GPSInfo (LONG)
        BinaryPrimitives.WriteUInt32LittleEndian(span[(ifd0 + 26)..], 0);

        BinaryPrimitives.WriteUInt16LittleEndian(span[gpsIfd..], 2);
        Entry(span[(gpsIfd + 2)..], tag: 0x0001, type: 2, count: 2, value: 'N');         // GPSLatitudeRef "N\0"
        Entry(span[(gpsIfd + 14)..], tag: 0x0002, type: 5, count: 3, value: latitudeData); // GPSLatitude (3 RATIONAL)
        BinaryPrimitives.WriteUInt32LittleEndian(span[(gpsIfd + 26)..], 0);

        Rational(span[latitudeData..], 48, 1);
        Rational(span[(latitudeData + 8)..], 51, 1);
        GpsSecondsRational.CopyTo(span[(latitudeData + 16)..]);
        return tiff;
    }

    private static void Entry(Span<byte> span, ushort tag, ushort type, uint count, uint value)
    {
        BinaryPrimitives.WriteUInt16LittleEndian(span, tag);
        BinaryPrimitives.WriteUInt16LittleEndian(span[2..], type);
        BinaryPrimitives.WriteUInt32LittleEndian(span[4..], count);
        BinaryPrimitives.WriteUInt32LittleEndian(span[8..], value);
    }

    private static void Rational(Span<byte> span, uint numerator, uint denominator)
    {
        BinaryPrimitives.WriteUInt32LittleEndian(span, numerator);
        BinaryPrimitives.WriteUInt32LittleEndian(span[4..], denominator);
    }
}
