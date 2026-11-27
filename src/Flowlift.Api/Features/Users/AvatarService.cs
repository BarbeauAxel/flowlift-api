using Flowlift.Api.Common.Auth;
using Flowlift.Api.Common.Errors;
using Flowlift.Api.Common.Storage;
using Flowlift.Api.Data;
using Microsoft.EntityFrameworkCore;

namespace Flowlift.Api.Features.Users;

public sealed class AvatarService(
    FlowliftDbContext db,
    ICurrentUser currentUser,
    IFileStorage storage,
    ILogger<AvatarService> logger)
{
    public const long MaxBytes = 5 * 1024 * 1024;

    /// <summary>Limite de la requête entière (fichier + enveloppe multipart), appliquée par Kestrel.</summary>
    public const long MaxRequestBytes = MaxBytes + (64 * 1024);

    /// <summary>
    /// Enregistre le fichier, crée la Picture, la lie comme avatar et supprime l'ancien (ligne puis fichier).
    /// Le type est déterminé par la signature du fichier, jamais par son nom ni par le Content-Type annoncé.
    /// </summary>
    public async Task<AvatarResponse> SetAsync(IFormFile file, CancellationToken cancellationToken)
    {
        if (file.Length > MaxBytes)
        {
            throw new PayloadTooLargeException("L'image ne doit pas dépasser 5 Mo.", "file_too_large");
        }

        var contentType = await DetectImageTypeAsync(file, cancellationToken)
            ?? throw new BadRequestException("Format non pris en charge : JPEG, PNG ou WebP uniquement.", "unsupported_image_type");

        var user = await db.Users
            .Include(candidate => candidate.AvatarPicture)
            .SingleOrDefaultAsync(candidate => candidate.Id == currentUser.Id, cancellationToken)
            ?? throw MeService.AccountNotFound();
        var previous = user.AvatarPicture;

        string path;
        await using (var content = file.OpenReadStream())
        {
            path = await storage.SaveAsync(content, contentType, cancellationToken);
        }

        try
        {
            user.AvatarPicture = new Picture { Path = path, UploadedByUserId = user.Id };
            if (previous is not null)
            {
                db.Pictures.Remove(previous);
            }

            await db.SaveChangesAsync(cancellationToken);
        }
        catch
        {
            await MeService.DeleteFileQuietlyAsync(storage, logger, path); // pas de fichier orphelin
            throw;
        }

        if (previous is not null)
        {
            await MeService.DeleteFileQuietlyAsync(storage, logger, previous.Path);
        }

        return new AvatarResponse(storage.GetPublicUrl(path));
    }

    public async Task DeleteAsync(CancellationToken cancellationToken)
    {
        var user = await db.Users
            .Include(candidate => candidate.AvatarPicture)
            .SingleOrDefaultAsync(candidate => candidate.Id == currentUser.Id, cancellationToken)
            ?? throw MeService.AccountNotFound();
        if (user.AvatarPicture is not { } avatar)
        {
            return;
        }

        user.AvatarPicture = null;
        db.Pictures.Remove(avatar);
        await db.SaveChangesAsync(cancellationToken);
        await MeService.DeleteFileQuietlyAsync(storage, logger, avatar.Path);
    }

    private static async Task<string?> DetectImageTypeAsync(IFormFile file, CancellationToken cancellationToken)
    {
        var header = new byte[ImageSignature.HeaderLength];
        await using var content = file.OpenReadStream();
        var read = await content.ReadAtLeastAsync(header, header.Length, throwOnEndOfStream: false, cancellationToken);
        return ImageSignature.Detect(header.AsSpan(0, read));
    }
}
