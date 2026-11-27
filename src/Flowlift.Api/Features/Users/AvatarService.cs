using Flowlift.Api.Common.Auth;
using Flowlift.Api.Common.Storage;
using Flowlift.Api.Data;
using Microsoft.EntityFrameworkCore;

namespace Flowlift.Api.Features.Users;

public sealed class AvatarService(
    FlowliftDbContext db,
    ICurrentUser currentUser,
    ImageUploads uploads,
    IFileStorage storage,
    ILogger<AvatarService> logger)
{
    /// <summary>
    /// Traite l'image (WebP 512 px max, sans métadonnées), crée la Picture, la lie comme avatar et supprime
    /// l'ancien (ligne puis fichier).
    /// </summary>
    public async Task<AvatarResponse> SetAsync(IFormFile file, CancellationToken cancellationToken)
    {
        var user = await db.Users
            .Include(candidate => candidate.AvatarPicture)
            .SingleOrDefaultAsync(candidate => candidate.Id == currentUser.Id, cancellationToken)
            ?? throw MeService.AccountNotFound();
        var previous = user.AvatarPicture;

        var path = await uploads.SaveAsync(file, ImageSizes.Avatar, cancellationToken);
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
}
