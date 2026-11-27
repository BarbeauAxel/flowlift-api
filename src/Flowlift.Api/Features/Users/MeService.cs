using Flowlift.Api.Common.Auth;
using Flowlift.Api.Common.Errors;
using Flowlift.Api.Common.Storage;
using Flowlift.Api.Common.Time;
using Flowlift.Api.Data;
using Flowlift.Api.Features.Auth;
using Flowlift.Api.Features.Sessions;
using Microsoft.AspNetCore.Identity;
using Microsoft.EntityFrameworkCore;

namespace Flowlift.Api.Features.Users;

public sealed partial class MeService(
    FlowliftDbContext db,
    ICurrentUser currentUser,
    AuthService auth,
    IPasswordHasher<User> passwordHasher,
    IFileStorage storage,
    TimeProvider time,
    ILogger<MeService> logger)
{
    public async Task<MeResponse> GetAsync(CancellationToken cancellationToken)
    {
        var userId = currentUser.Id;
        var me = await db.Users
            .AsNoTracking()
            .Where(user => user.Id == userId)
            .Select(user => new
            {
                user.Id,
                user.Username,
                user.Email,
                user.BirthDate,
                user.WeeklyGoal,
                user.TimeZone,
                user.FriendCode,
                AvatarPath = user.AvatarPicture != null ? user.AvatarPicture.Path : null,
                HasPassword = user.PasswordHash != null,
                GoogleLinked = user.GoogleId != null,
                Roles = user.Roles.OrderBy(role => role.Name).Select(role => role.Name).ToList(),
                user.CreatedAt,
                LatestWeight = user.Measurements
                    .Where(measurement => measurement.Type == MeasurementType.Weight)
                    .OrderByDescending(measurement => measurement.MeasuredAt)
                    .ThenByDescending(measurement => measurement.CreatedAt)
                    .Select(measurement => new MeasurementResponse(measurement.Id, measurement.Type, measurement.Value, measurement.MeasuredAt))
                    .FirstOrDefault(),
                LatestHeight = user.Measurements
                    .Where(measurement => measurement.Type == MeasurementType.Height)
                    .OrderByDescending(measurement => measurement.MeasuredAt)
                    .ThenByDescending(measurement => measurement.CreatedAt)
                    .Select(measurement => new MeasurementResponse(measurement.Id, measurement.Type, measurement.Value, measurement.MeasuredAt))
                    .FirstOrDefault(),
            })
            .SingleOrDefaultAsync(cancellationToken)
            ?? throw AccountNotFound();

        return new MeResponse(
            me.Id,
            me.Username,
            me.Email,
            me.BirthDate,
            me.WeeklyGoal,
            me.TimeZone,
            me.FriendCode,
            me.AvatarPath is null ? null : storage.GetPublicUrl(me.AvatarPath),
            me.HasPassword,
            me.GoogleLinked,
            me.Roles,
            me.CreatedAt,
            me.LatestWeight,
            me.LatestHeight);
    }

    public async Task<MeResponse> UpdateAsync(UpdateMeRequest request, CancellationToken cancellationToken)
    {
        var user = await FindCurrentUserAsync(includeRoles: false, cancellationToken);

        if (request.HasUsername && request.Username != user.Username)
        {
            var username = request.Username!;
            var taken = await db.Users.AnyAsync(
                other => other.Id != user.Id && other.Username.ToLower() == username.ToLower(), cancellationToken);
            if (taken)
            {
                throw AuthService.UsernameTaken();
            }

            user.Username = username; // un simple changement de casse de son propre pseudo est permis
        }

        if (request.HasBirthDate)
        {
            user.BirthDate = request.BirthDate;
        }

        if (request.HasWeeklyGoal)
        {
            user.WeeklyGoal = request.WeeklyGoal!.Value;
        }

        if (request.HasTimeZone)
        {
            if (!TimeZones.IsValidIanaId(request.TimeZone))
            {
                throw new BadRequestException("Fuseau horaire inconnu : utilisez un identifiant IANA comme « Europe/Paris ».", "invalid_time_zone");
            }

            user.TimeZone = request.TimeZone!;
        }

        try
        {
            await db.SaveChangesAsync(cancellationToken);
        }
        catch (DbUpdateException exception) when (exception.UniqueViolationConstraint() == AuthService.UsernameIndex)
        {
            throw AuthService.UsernameTaken(); // pris entre la vérification et l'enregistrement
        }

        return await GetAsync(cancellationToken);
    }

    /// <summary>
    /// Change (ou définit, pour un compte Google seul) le mot de passe, révoque toutes les sessions et renvoie
    /// une nouvelle paire de jetons. Les jetons d'accès déjà émis restent valides jusqu'à leur expiration (15 min).
    /// </summary>
    public async Task<AuthResponse> ChangePasswordAsync(ChangePasswordRequest request, CancellationToken cancellationToken)
    {
        var user = await FindCurrentUserAsync(includeRoles: true, cancellationToken);
        if (user.PasswordHash is not null && !auth.VerifyPassword(user, request.CurrentPassword))
        {
            throw AuthService.InvalidCredentials();
        }

        await using var transaction = await db.Database.BeginTransactionAsync(cancellationToken);
        await auth.RevokeAllAsync(user.Id, cancellationToken);
        user.PasswordHash = passwordHasher.HashPassword(user, request.NewPassword);
        var tokens = await auth.IssueTokensAsync(user, cancellationToken);
        await transaction.CommitAsync(cancellationToken);
        return tokens;
    }

    /// <summary>
    /// Séances terminées uniquement. Volume : voir <see cref="TrainingVolume"/>.
    /// Une seule requête SQL (sous-requêtes agrégées), rien n'est chargé en mémoire.
    /// </summary>
    public async Task<MeStatsResponse> GetStatsAsync(CancellationToken cancellationToken)
    {
        var userId = currentUser.Id;
        var stats = await db.Users
            .Where(user => user.Id == userId)
            .Select(_ => new
            {
                SessionsCount = db.WorkoutSessions.Count(session => session.UserId == userId && session.EndedAt != null),
                TotalDurationSeconds = db.WorkoutSessions
                    .Where(session => session.UserId == userId && session.EndedAt != null)
                    .Sum(session => (double?)(session.EndedAt!.Value - session.StartedAt).TotalSeconds),
                TotalVolumeKg = db.SetValues
                    .Where(TrainingVolume.Counted)
                    .Where(value => value.Set.SessionExercise.WorkoutSession.UserId == userId
                        && value.Set.SessionExercise.WorkoutSession.EndedAt != null)
                    .Sum(TrainingVolume.Kilograms),
            })
            .SingleOrDefaultAsync(cancellationToken)
            ?? throw AccountNotFound();

        return new MeStatsResponse(
            stats.SessionsCount,
            (long)Math.Round(stats.TotalDurationSeconds ?? 0),
            stats.TotalVolumeKg ?? 0m);
    }

    /// <summary>
    /// Suppression du compte (exigée par les stores). En une transaction : suppression logique de mes exercices
    /// et programmes privés, puis de l'utilisateur ; la base fait le reste (cascade sur mes données personnelles,
    /// SetNull sur le contenu public). Les photos de mes exercices privés (supprimés ou non) partent aussi : ces
    /// exercices ne sont supprimés que logiquement, leurs photos ne suivraient pas la cascade.
    /// Les fichiers (avatar, photos de séance et d'exercices privés) sont supprimés après le commit.
    /// Compte Google seul : pas de mot de passe, l'appli redemande une connexion Google avant d'appeler la route.
    /// </summary>
    public async Task DeleteAccountAsync(DeleteAccountRequest? request, CancellationToken cancellationToken)
    {
        var user = await FindCurrentUserAsync(includeRoles: false, cancellationToken);
        if (user.PasswordHash is not null && !auth.VerifyPassword(user, request?.Password))
        {
            throw AuthService.InvalidCredentials();
        }

        var avatarId = user.AvatarPictureId;
        var privateExercisePictures = db.Pictures
            .IgnoreQueryFilters([QueryFilters.SoftDelete])
            .Where(picture => picture.Exercise != null
                && picture.Exercise.CreatedByUserId == user.Id
                && !picture.Exercise.IsPublic);
        var filePaths = await db.Pictures
            .IgnoreQueryFilters([QueryFilters.SoftDelete])
            .Where(picture => picture.Id == avatarId
                || (picture.WorkoutSession != null && picture.WorkoutSession.UserId == user.Id)
                || (picture.Exercise != null && picture.Exercise.CreatedByUserId == user.Id && !picture.Exercise.IsPublic))
            .Select(picture => picture.Path)
            .ToListAsync(cancellationToken);

        var now = time.GetUtcNow();
        await using (var transaction = await db.Database.BeginTransactionAsync(cancellationToken))
        {
            await db.Exercises
                .Where(exercise => exercise.CreatedByUserId == user.Id && !exercise.IsPublic)
                .ExecuteUpdateAsync(setters => setters
                    .SetProperty(exercise => exercise.DeletedAt, now)
                    .SetProperty(exercise => exercise.UpdatedAt, now), cancellationToken);

            await db.Workouts
                .Where(workout => workout.CreatedByUserId == user.Id && !workout.IsPublic)
                .ExecuteUpdateAsync(setters => setters
                    .SetProperty(workout => workout.DeletedAt, now)
                    .SetProperty(workout => workout.UpdatedAt, now), cancellationToken);

            // Avant la suppression de l'utilisateur : ensuite, ces exercices n'ont plus de créateur.
            await privateExercisePictures.ExecuteDeleteAsync(cancellationToken);

            await db.Users.Where(candidate => candidate.Id == user.Id).ExecuteDeleteAsync(cancellationToken);

            // L'avatar n'est rattaché à rien d'autre : il ne part pas en cascade avec l'utilisateur.
            if (avatarId is not null)
            {
                await db.Pictures.Where(picture => picture.Id == avatarId).ExecuteDeleteAsync(cancellationToken);
            }

            await transaction.CommitAsync(cancellationToken);
        }

        LogAccountDeleted(user.Id, filePaths.Count);
        foreach (var path in filePaths)
        {
            await DeleteFileQuietlyAsync(storage, logger, path);
        }
    }

    /// <summary>Supprime un fichier après un commit : un échec est journalisé, jamais remonté au client.</summary>
    internal static async Task DeleteFileQuietlyAsync(IFileStorage storage, ILogger logger, string path)
    {
        try
        {
            await storage.DeleteAsync(path);
        }
        catch (Exception exception) when (exception is IOException or UnauthorizedAccessException or InvalidOperationException)
        {
            LogFileDeletionFailed(logger, path, exception);
        }
    }

    private async Task<User> FindCurrentUserAsync(bool includeRoles, CancellationToken cancellationToken)
    {
        var userId = currentUser.Id;
        var query = includeRoles ? db.Users.Include(user => user.Roles) : db.Users.AsQueryable();
        return await query.SingleOrDefaultAsync(user => user.Id == userId, cancellationToken) ?? throw AccountNotFound();
    }

    /// <summary>Jeton d'accès encore valide d'un compte supprimé : 401 pour que l'appli déconnecte.</summary>
    internal static UnauthorizedException AccountNotFound() =>
        new("Ce compte n'existe plus.", "account_not_found");

    [LoggerMessage(Level = LogLevel.Information, Message = "Compte {UserId} supprimé ({FileCount} fichier(s) à supprimer)")]
    private partial void LogAccountDeleted(Guid userId, int fileCount);

    [LoggerMessage(Level = LogLevel.Warning, Message = "Impossible de supprimer le fichier {Path}")]
    private static partial void LogFileDeletionFailed(ILogger logger, string path, Exception exception);
}
