using Flowlift.Api.Common.Auth;
using Flowlift.Api.Common.Pagination;
using Flowlift.Api.Common.Storage;
using Flowlift.Api.Common.Time;
using Flowlift.Api.Data;
using Flowlift.Api.Features.Exercises;
using Flowlift.Api.Features.Metrics;
using Flowlift.Api.Features.Tags;
using Flowlift.Api.Features.Users;
using Microsoft.EntityFrameworkCore;

namespace Flowlift.Api.Features.Sessions;

/// <summary>
/// Lecture et suppression de MES séances. Toutes les requêtes ignorent le filtre de suppression logique :
/// une séance passée charge toujours ses exercices (et son programme) supprimés depuis.
/// </summary>
public sealed class SessionService(
    FlowliftDbContext db,
    ICurrentUser currentUser,
    IUserClock userClock,
    ImageUploads uploads,
    IFileStorage storage,
    ILogger<SessionService> logger)
{
    /// <summary>Liste paginée, startedAt décroissant, en deux requêtes SQL (total + page).</summary>
    public async Task<PagedResponse<SessionListItem>> ListAsync(SessionListQuery query, CancellationToken cancellationToken)
    {
        var me = currentUser.Id;
        var sessions = MySessions(me).AsNoTracking();
        sessions = query.ParsedStatus switch
        {
            SessionStatus.InProgress => sessions.Where(session => session.EndedAt == null),
            SessionStatus.All => sessions,
            _ => sessions.Where(session => session.EndedAt != null),
        };

        if (query.From is { } from)
        {
            var fromUtc = from.ToUniversalTime(); // paramètre de requête : pas d'interceptor ici
            sessions = sessions.Where(session => session.StartedAt >= fromUtc);
        }

        if (query.To is { } to)
        {
            var toUtc = to.ToUniversalTime();
            sessions = sessions.Where(session => session.StartedAt <= toUtc);
        }

        if (query.WorkoutId is { } workoutId)
        {
            sessions = sessions.Where(session => session.WorkoutId == workoutId);
        }

        var visibleTag = TagVisibility.IsVisibleTo(me);
        var page = await sessions
            .OrderByDescending(session => session.StartedAt)
            .ThenByDescending(session => session.Id)
            .Select(session => new
            {
                session.Id,
                session.Name,
                session.WorkoutId,
                session.StartedAt,
                session.EndedAt,
                ExercisesCount = session.Exercises.Count,
                SetsCount = session.Exercises.Sum(line => line.Sets.Count),
                VolumeKg = db.SetValues
                    .Where(TrainingVolume.Counted)
                    .Where(value => value.Set.SessionExercise.WorkoutSessionId == session.Id)
                    .Sum(TrainingVolume.Kilograms),
                Tags = session.Tags.AsQueryable().Where(visibleTag).OrderBy(tag => tag.Label)
                    .Select(tag => new TagSummary(tag.Id, tag.Label, tag.Type)).ToList(),
                PhotoPath = db.Pictures
                    .Where(picture => picture.WorkoutSessionId == session.Id)
                    .OrderByDescending(picture => picture.CreatedAt)
                    .Select(picture => picture.Path)
                    .FirstOrDefault(),
            })
            .ToPagedResponseAsync(query.Paging, cancellationToken);

        return new PagedResponse<SessionListItem>(
            page.Items.Select(item => new SessionListItem(
                item.Id,
                item.Name,
                item.WorkoutId,
                item.StartedAt,
                item.EndedAt,
                Duration(item.StartedAt, item.EndedAt),
                item.ExercisesCount,
                item.SetsCount,
                item.VolumeKg ?? 0m,
                item.Tags,
                Url(item.PhotoPath))).ToList(),
            page.Page,
            page.PageSize,
            page.TotalCount);
    }

    /// <summary>Séance complète en deux requêtes SQL (séance, puis exercices avec séries et valeurs).</summary>
    public async Task<SessionDetailResponse> GetAsync(Guid id, CancellationToken cancellationToken)
    {
        var me = currentUser.Id;
        var visibleTag = TagVisibility.IsVisibleTo(me);
        var session = await MySessions(me)
            .AsNoTracking()
            .Where(candidate => candidate.Id == id)
            .Select(candidate => new
            {
                candidate.Id,
                candidate.Name,
                candidate.WorkoutId,
                candidate.StartedAt,
                candidate.EndedAt,
                candidate.Feedback,
                candidate.Score,
                Tags = candidate.Tags.AsQueryable().Where(visibleTag).OrderBy(tag => tag.Label)
                    .Select(tag => new TagSummary(tag.Id, tag.Label, tag.Type)).ToList(),
                PhotoPath = db.Pictures
                    .Where(picture => picture.WorkoutSessionId == candidate.Id)
                    .OrderByDescending(picture => picture.CreatedAt)
                    .Select(picture => picture.Path)
                    .FirstOrDefault(),
            })
            .SingleOrDefaultAsync(cancellationToken)
            ?? throw SessionSyncService.NotFound();

        var lines = await db.SessionExercises
            .IgnoreQueryFilters([QueryFilters.SoftDelete])
            .AsNoTracking()
            .Where(line => line.WorkoutSessionId == id)
            .OrderBy(line => line.Order)
            .ThenBy(line => line.Id)
            .Select(line => new
            {
                line.Id,
                line.Order,
                Exercise = new
                {
                    line.Exercise.Id,
                    line.Exercise.Label,
                    ImagePath = line.Exercise.ImagePicture != null ? line.Exercise.ImagePicture.Path : null,
                    Metrics = line.Exercise.Metrics.OrderBy(metric => metric.Key)
                        .Select(metric => new MetricResponse(metric.Id, metric.Key, metric.Label, metric.Unit)).ToList(),
                    IsDeleted = line.Exercise.DeletedAt != null,
                },
                line.Feedback,
                Tags = line.Tags.AsQueryable().Where(visibleTag).OrderBy(tag => tag.Label)
                    .Select(tag => new TagSummary(tag.Id, tag.Label, tag.Type)).ToList(),
                VolumeKg = db.SetValues
                    .Where(TrainingVolume.Counted)
                    .Where(value => value.Set.SessionExerciseId == line.Id)
                    .Sum(TrainingVolume.Kilograms),
                Sets = line.Sets.OrderBy(set => set.Order).ThenBy(set => set.Id)
                    .Select(set => new
                    {
                        set.Id,
                        set.Order,
                        set.Type,
                        set.Reps,
                        Values = set.Values.OrderBy(value => value.MetricId)
                            .Select(value => new SetValueResponse(value.MetricId, value.Value)).ToList(),
                    })
                    .ToList(),
            })
            .ToListAsync(cancellationToken);

        var exercises = lines.Select(line => new SessionExerciseResponse(
            line.Id,
            line.Order,
            new SessionExerciseInfo(line.Exercise.Id, line.Exercise.Label, Url(line.Exercise.ImagePath), line.Exercise.Metrics, line.Exercise.IsDeleted),
            line.Feedback,
            line.Tags,
            line.VolumeKg ?? 0m,
            line.Sets.Select(set => new SetResponse(set.Id, set.Order, set.Type, set.Reps, set.Values)).ToList())).ToList();

        return new SessionDetailResponse(
            session.Id,
            session.Name,
            session.WorkoutId,
            session.StartedAt,
            session.EndedAt,
            Duration(session.StartedAt, session.EndedAt),
            session.Feedback,
            session.Score,
            session.Tags,
            Url(session.PhotoPath),
            exercises.Sum(line => line.VolumeKg), // même règle que chaque exercice (TrainingVolume)
            exercises);
    }

    /// <summary>Suppression définitive : la base supprime en cascade lignes, séries, valeurs, libellés et photos.</summary>
    public async Task DeleteAsync(Guid id, CancellationToken cancellationToken)
    {
        var me = currentUser.Id;
        var paths = await db.Pictures
            .Where(picture => picture.WorkoutSessionId == id && picture.WorkoutSession!.UserId == me)
            .Select(picture => picture.Path)
            .ToListAsync(cancellationToken);

        var deleted = await MySessions(me).Where(session => session.Id == id).ExecuteDeleteAsync(cancellationToken);
        if (deleted == 0)
        {
            throw SessionSyncService.NotFound();
        }

        foreach (var path in paths)
        {
            await MeService.DeleteFileQuietlyAsync(storage, logger, path);
        }
    }

    /// <summary>Photo de fin de séance (WebP 1024 px, sans métadonnées) : remplace la précédente.</summary>
    public async Task<SessionPhotoResponse> SetPhotoAsync(Guid id, IFormFile file, CancellationToken cancellationToken)
    {
        var me = currentUser.Id;
        await EnsureMineAsync(id, cancellationToken);
        var previous = await db.Pictures.Where(picture => picture.WorkoutSessionId == id).ToListAsync(cancellationToken);

        var path = await uploads.SaveAsync(file, ImageSizes.Default, cancellationToken);
        try
        {
            db.Pictures.RemoveRange(previous);
            db.Pictures.Add(new Picture { Path = path, WorkoutSessionId = id, UploadedByUserId = me });
            await db.SaveChangesAsync(cancellationToken);
        }
        catch
        {
            await MeService.DeleteFileQuietlyAsync(storage, logger, path);
            throw;
        }

        foreach (var picture in previous)
        {
            await MeService.DeleteFileQuietlyAsync(storage, logger, picture.Path);
        }

        return new SessionPhotoResponse(storage.GetPublicUrl(path));
    }

    public async Task DeletePhotoAsync(Guid id, CancellationToken cancellationToken)
    {
        await EnsureMineAsync(id, cancellationToken);
        var pictures = await db.Pictures.Where(picture => picture.WorkoutSessionId == id).ToListAsync(cancellationToken);
        if (pictures.Count == 0)
        {
            return;
        }

        db.Pictures.RemoveRange(pictures);
        await db.SaveChangesAsync(cancellationToken);
        foreach (var picture in pictures)
        {
            await MeService.DeleteFileQuietlyAsync(storage, logger, picture.Path);
        }
    }

    /// <summary>Jours du mois (dates locales de l'utilisateur) ayant au moins une séance terminée.</summary>
    public async Task<List<CalendarDay>> GetCalendarAsync(DateOnly firstDay, CancellationToken cancellationToken)
    {
        var me = currentUser.Id;
        var calendar = await userClock.GetCalendarAsync(cancellationToken);
        var (start, end) = calendar.Range(firstDay, firstDay.AddMonths(1).AddDays(-1));

        var sessions = await MySessions(me)
            .AsNoTracking()
            .Where(session => session.EndedAt != null && session.StartedAt >= start && session.StartedAt < end)
            .OrderBy(session => session.StartedAt)
            .Select(session => new { session.Id, session.Name, session.StartedAt })
            .ToListAsync(cancellationToken);

        return sessions
            .GroupBy(session => calendar.ToLocalDate(session.StartedAt))
            .Select(day => new CalendarDay(day.Key, day.Select(session => new CalendarSession(session.Id, session.Name)).ToList()))
            .ToList();
    }

    /// <summary>Semaine en cours (lundi-dimanche, fuseau de l'utilisateur) et semaine précédente, séances terminées.</summary>
    public async Task<WeekSummaryResponse> GetWeekSummaryAsync(CancellationToken cancellationToken)
    {
        var me = currentUser.Id;
        var calendar = await userClock.GetCalendarAsync(cancellationToken);
        var weekStart = UserCalendar.WeekStart(calendar.Today);
        var current = await WeekTotalsAsync(me, calendar.WeekRange(weekStart), cancellationToken);
        var previous = await WeekTotalsAsync(me, calendar.WeekRange(weekStart.AddDays(-7)), cancellationToken);
        var weeklyGoal = await db.Users.Where(user => user.Id == me).Select(user => user.WeeklyGoal).SingleAsync(cancellationToken);

        return new WeekSummaryResponse(weekStart, current.SessionsCount, weeklyGoal, current.VolumeKg, current.DurationSeconds, previous);
    }

    /// <summary>
    /// Séries de ma dernière séance TERMINÉE contenant l'exercice (toutes ses occurrences, dans l'ordre), ou null.
    /// </summary>
    public async Task<LastPerformanceResponse?> GetLastPerformanceAsync(Guid exerciseId, CancellationToken cancellationToken)
    {
        var me = currentUser.Id;
        var last = await MySessions(me)
            .AsNoTracking()
            .Where(session => session.EndedAt != null && session.Exercises.Any(line => line.ExerciseId == exerciseId))
            .OrderByDescending(session => session.StartedAt)
            .ThenByDescending(session => session.Id)
            .Select(session => new
            {
                session.Id,
                session.StartedAt,
                Sets = session.Exercises
                    .Where(line => line.ExerciseId == exerciseId)
                    .OrderBy(line => line.Order)
                    .SelectMany(line => line.Sets.OrderBy(set => set.Order).Select(set => new
                    {
                        LineOrder = line.Order,
                        set.Order,
                        set.Type,
                        set.Reps,
                        Values = set.Values.OrderBy(value => value.MetricId)
                            .Select(value => new SetValueResponse(value.MetricId, value.Value)).ToList(),
                    }))
                    .ToList(),
            })
            .FirstOrDefaultAsync(cancellationToken);
        if (last is null)
        {
            return null;
        }

        var sets = last.Sets
            .OrderBy(set => set.LineOrder)
            .ThenBy(set => set.Order)
            .Select((set, index) => new LastPerformanceSet(index + 1, set.Type, set.Reps, set.Values))
            .ToList();
        return new LastPerformanceResponse(last.Id, last.StartedAt, sets);
    }

    private async Task<WeekTotals> WeekTotalsAsync(Guid me, (DateTimeOffset Start, DateTimeOffset End) range, CancellationToken cancellationToken)
    {
        var (start, end) = range;
        var totals = await db.Users
            .Where(user => user.Id == me)
            .Select(_ => new
            {
                Count = db.WorkoutSessions.Count(session => session.UserId == me && session.EndedAt != null
                    && session.StartedAt >= start && session.StartedAt < end),
                Duration = db.WorkoutSessions
                    .Where(session => session.UserId == me && session.EndedAt != null && session.StartedAt >= start && session.StartedAt < end)
                    .Sum(session => (double?)(session.EndedAt!.Value - session.StartedAt).TotalSeconds),
                Volume = db.SetValues
                    .Where(TrainingVolume.Counted)
                    .Where(value => value.Set.SessionExercise.WorkoutSession.UserId == me
                        && value.Set.SessionExercise.WorkoutSession.EndedAt != null
                        && value.Set.SessionExercise.WorkoutSession.StartedAt >= start
                        && value.Set.SessionExercise.WorkoutSession.StartedAt < end)
                    .Sum(TrainingVolume.Kilograms),
            })
            .SingleAsync(cancellationToken);

        return new WeekTotals(totals.Count, totals.Volume ?? 0m, (long)Math.Round(totals.Duration ?? 0));
    }

    private async Task EnsureMineAsync(Guid id, CancellationToken cancellationToken)
    {
        if (!await MySessions(currentUser.Id).AnyAsync(session => session.Id == id, cancellationToken))
        {
            throw SessionSyncService.NotFound();
        }
    }

    private IQueryable<WorkoutSession> MySessions(Guid me) =>
        db.WorkoutSessions.IgnoreQueryFilters([QueryFilters.SoftDelete]).Where(session => session.UserId == me);

    private string? Url(string? path) => path is null ? null : storage.GetPublicUrl(path);

    private static long? Duration(DateTimeOffset startedAt, DateTimeOffset? endedAt) =>
        endedAt is { } end ? (long)Math.Round((end - startedAt).TotalSeconds) : null;
}
