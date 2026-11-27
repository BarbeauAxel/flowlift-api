using System.Linq.Expressions;
using Flowlift.Api.Common.Auth;
using Flowlift.Api.Common.Errors;
using Flowlift.Api.Common.Pagination;
using Flowlift.Api.Common.Storage;
using Flowlift.Api.Data;
using Flowlift.Api.Features.Metrics;
using Flowlift.Api.Features.Tags;
using Flowlift.Api.Features.Users;
using Microsoft.EntityFrameworkCore;

namespace Flowlift.Api.Features.Exercises;

public sealed class ExerciseService(
    FlowliftDbContext db,
    ICurrentUser currentUser,
    ImageUploads uploads,
    IFileStorage storage,
    TimeProvider time,
    ILogger<ExerciseService> logger)
{
    /// <summary>
    /// Liste paginée en deux requêtes SQL (total + page), quelle que soit la taille de la page : libellés,
    /// métriques, image et « liké par moi » sont projetés dans la même requête (pas de N+1).
    /// </summary>
    public async Task<PagedResponse<ExerciseResponse>> ListAsync(ExerciseListQuery query, CancellationToken cancellationToken)
    {
        var me = currentUser.Id;
        var exercises = db.Exercises.AsNoTracking().VisibleTo(me);

        exercises = query.ParsedScope switch
        {
            ExerciseScope.Mine => exercises.Where(exercise => exercise.CreatedByUserId == me),
            ExerciseScope.Global => exercises.Where(exercise => exercise.IsGlobal),
            ExerciseScope.Public => exercises.Where(exercise => exercise.IsPublic && !exercise.IsGlobal),
            _ => exercises,
        };

        if (!string.IsNullOrWhiteSpace(query.Search))
        {
            // Insensible à la casse et aux accents : f_unaccent(lower(label)) contient f_unaccent(lower(search)).
            var search = query.Search.Trim();
            exercises = exercises.Where(exercise =>
                FlowliftDbContext.Unaccent(exercise.Label.ToLower()).Contains(FlowliftDbContext.Unaccent(search.ToLower())));
        }

        if (query.TagIds is { Length: > 0 })
        {
            // TOUS les libellés demandés, parmi ceux que je peux voir : autant de correspondances que de libellés.
            var tagIds = query.TagIds.Distinct().ToList();
            var tagCount = tagIds.Count;
            var visibleTag = TagVisibility.IsVisibleTo(me);
            exercises = exercises.Where(exercise =>
                exercise.Tags.AsQueryable().Where(visibleTag).Count(tag => tagIds.Contains(tag.Id)) == tagCount);
        }

        exercises = query.ParsedSort switch
        {
            ExerciseSort.Alpha => exercises.OrderBy(exercise => exercise.Label).ThenBy(exercise => exercise.Id),
            ExerciseSort.Recent => exercises.OrderByDescending(exercise => exercise.CreatedAt).ThenByDescending(exercise => exercise.Id),
            _ => exercises.OrderByDescending(exercise => exercise.LikesCount).ThenBy(exercise => exercise.Label).ThenBy(exercise => exercise.Id),
        };

        var page = await exercises.Select(ToRow(me)).ToPagedResponseAsync(query.Paging, cancellationToken);
        return new PagedResponse<ExerciseResponse>(
            page.Items.Select(ToResponse).ToList(), page.Page, page.PageSize, page.TotalCount);
    }

    /// <summary>Même forme que la liste, plus les photos et le créateur (trois requêtes SQL).</summary>
    public async Task<ExerciseDetailResponse> GetAsync(Guid id, CancellationToken cancellationToken)
    {
        var me = currentUser.Id;
        var row = await db.Exercises
            .AsNoTracking()
            .VisibleTo(me)
            .Where(exercise => exercise.Id == id)
            .Select(ToRow(me))
            .SingleOrDefaultAsync(cancellationToken)
            ?? throw NotFound();

        var pictures = await db.Pictures
            .Where(picture => picture.ExerciseId == id)
            .OrderBy(picture => picture.CreatedAt)
            .Select(picture => new { picture.Id, picture.Path })
            .ToListAsync(cancellationToken);

        var createdBy = row.IsGlobal || row.CreatedByUserId is null
            ? null
            : await db.Users
                .Where(user => user.Id == row.CreatedByUserId)
                .Select(user => new ExerciseCreator(user.Id, user.Username))
                .SingleOrDefaultAsync(cancellationToken);

        var item = ToResponse(row);
        return new ExerciseDetailResponse(
            item.Id, item.Label, item.Difficulty, item.Tags, item.Metrics, item.ImageUrl, item.LikesCount, item.LikedByMe,
            item.IsGlobal, item.IsPublic, item.IsMine,
            pictures.Select(picture => new PictureResponse(picture.Id, storage.GetPublicUrl(picture.Path))).ToList(),
            createdBy);
    }

    public async Task<ExerciseDetailResponse> CreateAsync(CreateExerciseRequest request, CancellationToken cancellationToken)
    {
        if (request.IsGlobal && !await CanManageGlobalAsync(cancellationToken))
        {
            throw new ForbiddenException("Seul un administrateur peut ajouter un exercice au catalogue officiel.", "global_forbidden");
        }

        var exercise = new Exercise
        {
            Label = request.Label.Trim(),
            Difficulty = request.Difficulty,
            IsGlobal = request.IsGlobal,
            IsPublic = request.IsPublic || request.IsGlobal, // global ⇒ public (CHECK en base)
            CreatedByUserId = request.IsGlobal ? null : currentUser.Id,
            Tags = await TagVisibility.ResolveAsync(db, currentUser.Id, request.TagIds, globalOnly: request.IsGlobal, cancellationToken),
            Metrics = await ResolveMetricsAsync(request.MetricIds ?? [], cancellationToken),
        };
        db.Exercises.Add(exercise);
        await db.SaveChangesAsync(cancellationToken);
        return await GetAsync(exercise.Id, cancellationToken);
    }

    public async Task<ExerciseDetailResponse> UpdateAsync(Guid id, UpdateExerciseRequest request, CancellationToken cancellationToken)
    {
        var exercise = await FindEditableAsync(id, query => query.Include(e => e.Tags).Include(e => e.Metrics), cancellationToken);

        if (request.Label is not null)
        {
            exercise.Label = request.Label.Trim();
        }

        if (request.Difficulty is { } difficulty)
        {
            exercise.Difficulty = difficulty;
        }

        if (request.IsPublic is { } isPublic)
        {
            if (exercise.IsGlobal && !isPublic)
            {
                throw new BadRequestException("Un exercice du catalogue officiel reste public.", "global_must_be_public");
            }

            if (exercise.IsPublic && !isPublic && await IsUsedByOthersAsync(exercise.Id, cancellationToken))
            {
                throw new ConflictException(
                    "Cet exercice est utilisé dans les programmes ou les séances d'autres utilisateurs : il ne peut plus redevenir privé (sa suppression reste possible).",
                    "exercise_used_by_others");
            }

            exercise.IsPublic = isPublic;
        }

        if (request.TagIds is not null)
        {
            Sync(exercise.Tags, await TagVisibility.ResolveAsync(db, currentUser.Id, request.TagIds, globalOnly: exercise.IsGlobal, cancellationToken));
        }

        if (request.MetricIds is not null)
        {
            var metrics = await ResolveMetricsAsync(request.MetricIds, cancellationToken);
            var removed = exercise.Metrics.Where(current => metrics.All(kept => kept.Id != current.Id)).Select(metric => metric.Id).ToList();
            var inUse = removed.Count > 0 && await db.SetValues.AnyAsync(
                value => removed.Contains(value.MetricId) && value.Set.SessionExercise.ExerciseId == exercise.Id, cancellationToken);
            if (inUse)
            {
                throw new ConflictException("Cette métrique est déjà renseignée dans des séries : elle ne peut pas être retirée.", "metric_in_use");
            }

            Sync(exercise.Metrics, metrics);
        }

        exercise.UpdatedAt = time.GetUtcNow(); // une modification des seules collections N-N ne le ferait pas
        await db.SaveChangesAsync(cancellationToken);
        return await GetAsync(exercise.Id, cancellationToken);
    }

    /// <summary>
    /// Suppression logique : les programmes et séances qui l'utilisent le chargent toujours (IgnoreQueryFilters),
    /// mais il n'apparaît plus nulle part ailleurs et ne peut plus être ajouté à un programme.
    /// </summary>
    public async Task DeleteAsync(Guid id, CancellationToken cancellationToken)
    {
        var exercise = await FindEditableAsync(id, query => query, cancellationToken);
        exercise.DeletedAt = time.GetUtcNow();
        await db.SaveChangesAsync(cancellationToken);
    }

    /// <summary>
    /// Idempotent. INSERT … ON CONFLICT DO NOTHING puis likes_count + 1 seulement si une ligne a été insérée,
    /// le tout dans une transaction : le compteur reste exact sous forte concurrence.
    /// </summary>
    public async Task LikeAsync(Guid id, CancellationToken cancellationToken)
    {
        var me = currentUser.Id;
        if (!await db.Exercises.VisibleTo(me).AnyAsync(exercise => exercise.Id == id, cancellationToken))
        {
            throw NotFound();
        }

        var now = time.GetUtcNow();
        await using var transaction = await db.Database.BeginTransactionAsync(cancellationToken);
        var inserted = await db.Database.ExecuteSqlAsync(
            $"INSERT INTO exercise_likes (user_id, exercise_id, liked_at) VALUES ({me}, {id}, {now}) ON CONFLICT DO NOTHING",
            cancellationToken);
        if (inserted == 1)
        {
            await db.Exercises
                .Where(exercise => exercise.Id == id)
                .ExecuteUpdateAsync(setters => setters.SetProperty(exercise => exercise.LikesCount, exercise => exercise.LikesCount + 1), cancellationToken);
        }

        await transaction.CommitAsync(cancellationToken);
    }

    /// <summary>
    /// Idempotent. Retirer son like reste possible sur un exercice devenu invisible (repassé en privé) ;
    /// sans like, un exercice invisible répond 404.
    /// </summary>
    public async Task UnlikeAsync(Guid id, CancellationToken cancellationToken)
    {
        var me = currentUser.Id;
        await using var transaction = await db.Database.BeginTransactionAsync(cancellationToken);
        var deleted = await db.ExerciseLikes
            .Where(like => like.UserId == me && like.ExerciseId == id)
            .ExecuteDeleteAsync(cancellationToken);
        if (deleted == 1)
        {
            await db.Exercises
                .IgnoreQueryFilters([QueryFilters.SoftDelete])
                .Where(exercise => exercise.Id == id && exercise.LikesCount > 0) // jamais sous 0
                .ExecuteUpdateAsync(setters => setters.SetProperty(exercise => exercise.LikesCount, exercise => exercise.LikesCount - 1), cancellationToken);
        }

        await transaction.CommitAsync(cancellationToken);

        if (deleted == 0 && !await db.Exercises.VisibleTo(me).AnyAsync(exercise => exercise.Id == id, cancellationToken))
        {
            throw NotFound();
        }
    }

    /// <summary>Remplace l'image principale (WebP 1024 px max, sans métadonnées). Droits : ceux de la modification.</summary>
    public async Task<ExerciseImageResponse> SetImageAsync(Guid id, IFormFile file, CancellationToken cancellationToken)
    {
        var exercise = await FindEditableAsync(id, query => query.Include(e => e.ImagePicture), cancellationToken);
        var previous = exercise.ImagePicture;

        var path = await uploads.SaveAsync(file, ImageSizes.Default, cancellationToken);
        try
        {
            exercise.ImagePicture = new Picture { Path = path, ExerciseId = exercise.Id, UploadedByUserId = currentUser.Id };
            if (previous is not null)
            {
                db.Pictures.Remove(previous);
            }

            await db.SaveChangesAsync(cancellationToken);
        }
        catch
        {
            await MeService.DeleteFileQuietlyAsync(storage, logger, path);
            throw;
        }

        if (previous is not null)
        {
            await MeService.DeleteFileQuietlyAsync(storage, logger, previous.Path);
        }

        return new ExerciseImageResponse(storage.GetPublicUrl(path));
    }

    public async Task DeleteImageAsync(Guid id, CancellationToken cancellationToken)
    {
        var exercise = await FindEditableAsync(id, query => query.Include(e => e.ImagePicture), cancellationToken);
        if (exercise.ImagePicture is not { } image)
        {
            return;
        }

        exercise.ImagePicture = null;
        db.Pictures.Remove(image);
        await db.SaveChangesAsync(cancellationToken);
        await MeService.DeleteFileQuietlyAsync(storage, logger, image.Path);
    }

    /// <summary>Présent dans un programme non supprimé ou dans une séance d'un autre utilisateur (programmes globaux compris).</summary>
    private async Task<bool> IsUsedByOthersAsync(Guid exerciseId, CancellationToken cancellationToken)
    {
        var me = currentUser.Id;
        return await db.WorkoutExercises
                .IgnoreQueryFilters([QueryFilters.SoftDelete])
                .AnyAsync(line => line.ExerciseId == exerciseId
                    && line.Workout.DeletedAt == null
                    && line.Workout.CreatedByUserId != me, cancellationToken)
            || await db.SessionExercises
                .IgnoreQueryFilters([QueryFilters.SoftDelete])
                .AnyAsync(line => line.ExerciseId == exerciseId && line.WorkoutSession.UserId != me, cancellationToken);
    }

    /// <summary>404 si invisible, 403 si visible mais pas modifiable par moi.</summary>
    private async Task<Exercise> FindEditableAsync(
        Guid id,
        Func<IQueryable<Exercise>, IQueryable<Exercise>> include,
        CancellationToken cancellationToken)
    {
        var me = currentUser.Id;
        var exercise = await include(db.Exercises.VisibleTo(me)).SingleOrDefaultAsync(e => e.Id == id, cancellationToken)
            ?? throw NotFound();

        var canManageGlobal = exercise.IsGlobal && await CanManageGlobalAsync(cancellationToken);
        if (!ExerciseVisibility.CanEdit(exercise, me, canManageGlobal))
        {
            throw new ForbiddenException("Vous ne pouvez pas modifier cet exercice.", "exercise_forbidden");
        }

        return exercise;
    }

    private async Task<List<Metric>> ResolveMetricsAsync(Guid[] ids, CancellationToken cancellationToken)
    {
        var distinct = ids.Distinct().ToList();
        var metrics = await db.Metrics.Where(metric => distinct.Contains(metric.Id)).ToListAsync(cancellationToken);
        if (metrics.Count != distinct.Count)
        {
            throw new BadRequestException("Métrique inconnue.", "invalid_metrics");
        }

        return metrics;
    }

    private Task<bool> CanManageGlobalAsync(CancellationToken cancellationToken) =>
        currentUser.HasPermissionAsync(PermissionSlugs.ManageGlobalExercises, cancellationToken);

    private static void Sync<T>(List<T> current, List<T> target)
        where T : Entity
    {
        current.RemoveAll(item => target.All(wanted => wanted.Id != item.Id));
        current.AddRange(target.Where(wanted => current.All(item => item.Id != wanted.Id)));
    }

    /// <summary>Projection d'un exercice pour <paramref name="me"/> : seuls les libellés visibles par moi.</summary>
    private Expression<Func<Exercise, ExerciseRow>> ToRow(Guid me)
    {
        var visibleTag = TagVisibility.IsVisibleTo(me);
        return exercise => new ExerciseRow(
        exercise.Id,
        exercise.Label,
        exercise.Difficulty,
        exercise.Tags.AsQueryable().Where(visibleTag).OrderBy(tag => tag.Label).Select(tag => new TagSummary(tag.Id, tag.Label, tag.Type)).ToList(),
        exercise.Metrics.OrderBy(metric => metric.Key).Select(metric => new MetricResponse(metric.Id, metric.Key, metric.Label, metric.Unit)).ToList(),
        exercise.ImagePicture != null ? exercise.ImagePicture.Path : null,
        exercise.LikesCount,
        db.ExerciseLikes.Any(like => like.ExerciseId == exercise.Id && like.UserId == me),
        exercise.IsGlobal,
        exercise.IsPublic,
        exercise.CreatedByUserId == me,
        exercise.CreatedByUserId);
    }

    private ExerciseResponse ToResponse(ExerciseRow row) => new(
        row.Id, row.Label, row.Difficulty, row.Tags, row.Metrics,
        row.ImagePath is null ? null : storage.GetPublicUrl(row.ImagePath),
        row.LikesCount, row.LikedByMe, row.IsGlobal, row.IsPublic, row.IsMine);

    private static NotFoundException NotFound() => new("Exercice introuvable.", "exercise_not_found");

    /// <summary>Projection SQL (chemin de l'image et non son URL, calculée ensuite par IFileStorage).</summary>
    private sealed record ExerciseRow(
        Guid Id,
        string Label,
        short Difficulty,
        List<TagSummary> Tags,
        List<MetricResponse> Metrics,
        string? ImagePath,
        int LikesCount,
        bool LikedByMe,
        bool IsGlobal,
        bool IsPublic,
        bool IsMine,
        Guid? CreatedByUserId);
}
