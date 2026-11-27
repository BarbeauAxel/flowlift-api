using Flowlift.Api.Common.Errors;

namespace Flowlift.Api.Common.Storage;

/// <summary>Chaîne commune à toutes les images envoyées : taille, traitement (<see cref="IImageProcessor"/>), stockage.</summary>
public sealed class ImageUploads(IImageProcessor processor, IFileStorage storage)
{
    /// <summary>Limite de la requête entière (fichier + enveloppe multipart), appliquée par Kestrel.</summary>
    public const long MaxRequestBytes = ImageSizes.MaxUploadBytes + (64 * 1024);

    /// <returns>Chemin du fichier WebP stocké.</returns>
    /// <exception cref="PayloadTooLargeException">Fichier de plus de 5 Mo (file_too_large).</exception>
    /// <exception cref="BadRequestException">Image illisible ou format refusé (unsupported_image_type).</exception>
    public async Task<string> SaveAsync(IFormFile file, int maxDimension, CancellationToken cancellationToken)
    {
        if (file.Length > ImageSizes.MaxUploadBytes)
        {
            throw new PayloadTooLargeException("L'image ne doit pas dépasser 5 Mo.", "file_too_large");
        }

        var bytes = new byte[file.Length];
        await using (var content = file.OpenReadStream())
        {
            await content.ReadExactlyAsync(bytes, cancellationToken);
        }

        var image = processor.Process(bytes, maxDimension);
        using var output = new MemoryStream(image.Content, writable: false);
        return await storage.SaveAsync(output, image.ContentType, cancellationToken);
    }
}
