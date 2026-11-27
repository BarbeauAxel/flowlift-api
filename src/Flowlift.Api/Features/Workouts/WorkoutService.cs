using System.Linq.Expressions;
using Flowlift.Api.Common.Auth;
using Flowlift.Api.Common.Errors;
using Flowlift.Api.Common.Pagination;
using Flowlift.Api.Common.Storage;
using Flowlift.Api.Common.Time;
using Flowlift.Api.Data;
using Flowlift.Api.Features.Exercises;
using Flowlift.Api.Features.Metrics;
using Flowlift.Api.Features.Sessions;
using Flowlift.Api.Features.Tags;
using Microsoft.EntityFrameworkCore;

namespace Flowlift.Api.Features.Workouts;

/// <summary>
/// Programmes. Toutes les lectures partent de <see cref="Visible"/> : le filtre de suppression logique est
/// remplacé par <see cref="WorkoutVisibility"/> (qui teste DeletedAt), pour que les lignes dont l'exercice a été
/// supprimé restent comptées et chargées (voir QueryFilters.SoftDelete).
/// </summary>
public sealed class WorkoutService(
    FlowliftDbContext db,
    ICurrentUser currentUser,
    IFileStorage storage,
    IUserClock userClock,
    TimeProvider time)
{
    /// <summary>Liste paginée en deux requêtes SQL (total + page) : libellés, durée estimée, créateur, origine projetés.</summary>
    public async Task<PagedResponse<WorkoutResponse>> ListAsync(WorkoutListQuery query, CancellationToken cancellationToken)
    {
        var me = currentUser.Id;
        var workouts = Visible(me).AsNoTracking();

        workouts = query.ParsedScope switch
        {
            WorkoutScope.Global => workouts.Where(workout => workout.IsGlobal),
            WorkoutScope.Public => workouts.Where(workout => workout.IsPublic && !workout.IsGlobal),
            _ => workouts.Where(workout => workout.CreatedByUserId == me),
        };

        if (!string.IsNullOrWhiteSpace(query.Search))
        {
            var search = query.Search.Trim();
            workouts = workouts.Where(workout =>
                FlowliftDbContext.Unaccent(workout.Name.ToLower()).Contains(FlowliftDbContext.Unaccent(search.ToLower())));
        }

        if (query.TagIds is { Length: > 0 })
        {
            // TOUS ces libellés, parmi ceux que je peux voir.
            var tagIds = query.TagIds.Distinct().ToList();
            var tagCount = tagIds.Count;
            var visibleTag = TagVisibility.IsVisibleTo(me);
            workouts = workouts.Where(workout =>
                workout.Tags.AsQueryable().Where(visibleTag).Count(tag => tagIds.Contains(tag.Id)) == tagCount);
        }

        workouts = query.ParsedSort switch
        {
            WorkoutSort.Popular => workouts.OrderByDescending(workout => workout.LikesCount).ThenBy(workout => workout.Name).ThenBy(workout => workout.Id),
            WorkoutSort.Alpha => workouts.OrderBy(workout => workout.Name).ThenBy(workout => workout.Id),
            _ => workouts.OrderByDescending(workout => workout.CreatedAt).ThenByDescending(workout => workout.Id),
        };

        var page = await workouts.Select(ToRow(me)).ToPagedResponseAsync(query.Paging, cancellationToken);
        return new PagedResponse<WorkoutResponse>(page.Items.Select(ToResponse).ToList(), page.Page, page.PageSize, page.TotalCount);
    }

    /// <summary>Trois requêtes SQL quel que soit le nombre d'exercices : programme, lignes, dernière séance.</summary>
    public async Task<WorkoutDetailResponse> GetAsync(Guid id, CancellationToken cancellationToken)
    {
        var me = currentUser.Id;
        var row = await Visible(me).AsNoTracking()
            .Where(workout => workout.Id == id)
            .Select(ToRow(me))
            .SingleOrDefaultAsync(cancellationToken)
            ?? throw NotFound();

        // Lignes : exercices supprimés compris (isDeleted), et exercices devenus privés depuis.
        var visibleTag = TagVisibility.IsVisibleTo(me);
        var lines = await db.WorkoutExercises
            .IgnoreQueryFilters([QueryFilters.SoftDelete])
            .AsNoTracking()
            .Where(line => line.WorkoutId == id)
            .OrderBy(line => line.Order)
            .ThenBy(line => line.Id)
            .Select(line => new
            {
                line.Id,
                line.Order,
                line.ExerciseId,
                line.Exercise.Label,
                ImagePath = line.Exercise.ImagePicture != null ? line.Exercise.ImagePicture.Path : null,
                Tags = line.Exercise.Tags.AsQueryable().Where(visibleTag).OrderBy(tag => tag.Label)
                    .Select(tag => new TagSummary(tag.Id, tag.Label, tag.Type)).ToList(),
                Metrics = line.Exercise.Metrics.OrderBy(metric => metric.Key)
                    .Select(metric => new MetricResponse(metric.Id, metric.Key, metric.Label, metric.Unit)).ToList(),
                IsDeleted = line.Exercise.DeletedAt != null,
                line.TargetSets,
                line.TargetReps,
                line.RestTimeSeconds,
            })
            .ToListAsync(cancellationToken);

        var last = await db.WorkoutSessions
            .AsNoTracking()
            .Where(session => session.WorkoutId == id && session.UserId == me && session.EndedAt != null)
            .OrderByDescending(session => session.StartedAt)
            .Select(session => new
            {
                session.Id,
                session.StartedAt,
                EndedAt = session.EndedAt!.Value,
                VolumeKg = db.SetValues
                    .Where(TrainingVolume.Counted)
                    .Where(value => value.Set.SessionExercise.WorkoutSessionId == session.Id)
                    .Sum(TrainingVolume.Kilograms),
            })
            .FirstOrDefaultAsync(cancellationToken);

        var item = ToResponse(row);
        return new WorkoutDetailResponse(
            item.Id, item.Name, item.ScheduledDay, item.Tags, item.ExercisesCount, item.EstimatedDurationSeconds,
            item.EstimationSource, item.LikesCount, item.LikedByMe, item.IsGlobal, item.IsPublic, item.IsMine,
            item.CreatedBy, item.ForkedFrom,
            lines.Select(line => new WorkoutLineResponse(
                line.Id,
                line.Order,
                new WorkoutExerciseSummary(
                    line.ExerciseId,
                    line.Label,
                    line.ImagePath is null ? null : storage.GetPublicUrl(line.ImagePath),
                    line.Tags,
                    line.Metrics,
                    line.IsDeleted),
                line.TargetSets,
                line.TargetReps,
                line.RestTimeSeconds)).ToList(),
            last is null
                ? null
                : new LastSessionResponse(last.Id, last.StartedAt, (long)Math.Round((last.EndedAt - last.StartedAt).TotalSeconds), last.VolumeKg ?? 0m));
    }

    public async Task<WorkoutDetailResponse> CreateAsync(SaveWorkoutRequest request, CancellationToken cancellationToken)
    {
        var me = currentUser.Id;
        if (request.IsGlobal && !await CanManageGlobalAsync(cancellationToken))
        {
            throw new ForbiddenException("Seul un administrateur peut ajouter un programme au catalogue officiel.", "global_forbidden");
        }

        var isPublic = request.IsPublic || request.IsGlobal; // global ⇒ public (CHECK en base)
        var added = await ResolveAddableExercisesAsync(request.Exercises.Select(line => line.ExerciseId), cancellationToken);
        EnsureShareable(added, isPublic, request.IsGlobal);

        var workout = new Workout
        {
            Name = request.Name.Trim(),
            ScheduledDay = request.ScheduledDay,
            IsPublic = isPublic,
            IsGlobal = request.IsGlobal,
            CreatedByUserId = request.IsGlobal ? null : me,
            Tags = await TagVisibility.ResolveAsync(db, me, request.TagIds ?? [], globalOnly: request.IsGlobal, cancellationToken),
            Exercises = request.Exercises.Select((line, index) => NewLine(line, index)).ToList(),
        };
        db.Workouts.Add(workout);
        await db.SaveChangesAsync(cancellationToken);
        return await GetAsync(workout.Id, cancellationToken);
    }

    /// <summary>
    /// Remplacement complet. Une ligne qui porte son Id est conservée (et peut garder un exercice supprimé
    /// depuis) ; les lignes absentes sont supprimées ; les nouvelles sont créées (exercice visible et non supprimé).
    /// </summary>
    public async Task<WorkoutDetailResponse> ReplaceAsync(Guid id, SaveWorkoutRequest request, CancellationToken cancellationToken)
    {
        var me = currentUser.Id;
        var workout = await FindEditableAsync(id, query => query.Include(w => w.Tags).Include(w => w.Exercises), cancellationToken);

        if (workout.IsGlobal && !request.IsPublic)
        {
            throw new BadRequestException("Un programme du catalogue officiel reste public.", "global_must_be_public");
        }

        var existing = workout.Exercises.ToDictionary(line => line.Id);
        var unknownLine = request.Exercises.FirstOrDefault(line => line.Id is { } lineId && !existing.ContainsKey(lineId));
        if (unknownLine is not null)
        {
            throw new BadRequestException($"La ligne {unknownLine.Id} n'appartient pas à ce programme.", "invalid_workout_line");
        }

        // Exercices ajoutés : nouvelles lignes, ou ligne conservée dont l'exercice change.
        var addedIds = request.Exercises
            .Where(line => line.Id is not { } lineId || existing[lineId].ExerciseId != line.ExerciseId)
            .Select(line => line.ExerciseId);
        var added = await ResolveAddableExercisesAsync(addedIds, cancellationToken);

        var isPublic = request.IsPublic || workout.IsGlobal;
        var publishing = isPublic && !workout.IsPublic;
        if (publishing)
        {
            // Publication : tous les exercices du programme, y compris ceux déjà présents.
            var allIds = request.Exercises.Select(line => line.ExerciseId).Distinct().ToList();
            var all = await db.Exercises
                .IgnoreQueryFilters([QueryFilters.SoftDelete])
                .Where(exercise => allIds.Contains(exercise.Id))
                .ToListAsync(cancellationToken);
            EnsureShareable(all, isPublic, workout.IsGlobal);
        }
        else
        {
            EnsureShareable(added, isPublic, workout.IsGlobal);
        }

        workout.Name = request.Name.Trim();
        workout.ScheduledDay = request.ScheduledDay;
        workout.IsPublic = isPublic;
        Sync(workout.Tags, await TagVisibility.ResolveAsync(db, me, request.TagIds ?? [], globalOnly: workout.IsGlobal, cancellationToken));

        var keptIds = request.Exercises.Where(line => line.Id is not null).Select(line => line.Id!.Value).ToHashSet();
        foreach (var removed in workout.Exercises.Where(line => !keptIds.Contains(line.Id)).ToList())
        {
            workout.Exercises.Remove(removed);
            db.WorkoutExercises.Remove(removed);
        }

        for (var index = 0; index < request.Exercises.Length; index++)
        {
            var wanted = request.Exercises[index];
            if (wanted.Id is { } lineId)
            {
                var line = existing[lineId];
                line.ExerciseId = wanted.ExerciseId;
                line.Order = index + 1;
                line.TargetSets = wanted.TargetSets;
                line.TargetReps = wanted.TargetReps;
                line.RestTimeSeconds = wanted.RestTimeSeconds;
            }
            else
            {
                workout.Exercises.Add(NewLine(wanted, index));
            }
        }

        workout.UpdatedAt = time.GetUtcNow(); // les seules collections ne le changeraient pas
        await db.SaveChangesAsync(cancellationToken);
        return await GetAsync(workout.Id, cancellationToken);
    }

    /// <summary>Suppression logique : les séances passées le chargent toujours.</summary>
    public async Task DeleteAsync(Guid id, CancellationToken cancellationToken)
    {
        var workout = await FindEditableAsync(id, query => query, cancellationToken);
        workout.DeletedAt = time.GetUtcNow();
        await db.SaveChangesAsync(cancellationToken);
    }

    /// <summary>
    /// Copie privée à moi d'un programme visible : mêmes nom, exercices et objectifs, sans les exercices supprimés,
    /// et seulement les libellés que je peux voir. Le jour prévu n'est pas copié.
    /// </summary>
    public async Task<WorkoutDetailResponse> ForkAsync(Guid id, CancellationToken cancellationToken)
    {
        var me = currentUser.Id;
        var source = await Visible(me)
            .Include(workout => workout.Tags)
            .Include(workout => workout.Exercises).ThenInclude(line => line.Exercise)
            .AsSplitQuery()
            .SingleOrDefaultAsync(workout => workout.Id == id, cancellationToken)
            ?? throw NotFound();

        var lines = source.Exercises.Where(line => line.Exercise.DeletedAt == null).OrderBy(line => line.Order).ToList();
        if (lines.Count == 0)
        {
            throw new ConflictException("Tous les exercices de ce programme ont été supprimés : rien à copier.", "workout_without_exercises");
        }

        var isVisibleTag = TagVisibility.IsVisibleTo(me).Compile();
        var copy = new Workout
        {
            Name = source.Name,
            IsPublic = false,
            IsGlobal = false,
            CreatedByUserId = me,
            ForkedFromWorkoutId = source.Id,
            Tags = source.Tags.Where(isVisibleTag).ToList(),
            Exercises = lines.Select((line, index) => new WorkoutExercise
            {
                ExerciseId = line.ExerciseId,
                Order = index + 1,
                TargetSets = line.TargetSets,
                TargetReps = line.TargetReps,
                RestTimeSeconds = line.RestTimeSeconds,
            }).ToList(),
        };
        db.Workouts.Add(copy);
        await db.SaveChangesAsync(cancellationToken);
        return await GetAsync(copy.Id, cancellationToken);
    }

    /// <summary>Idempotent ; compteur mis à jour atomiquement dans la même transaction (comme les exercices).</summary>
    public async Task LikeAsync(Guid id, CancellationToken cancellationToken)
    {
        var me = currentUser.Id;
        if (!await Visible(me).AnyAsync(workout => workout.Id == id, cancellationToken))
        {
            throw NotFound();
        }

        var now = time.GetUtcNow();
        await using var transaction = await db.Database.BeginTransactionAsync(cancellationToken);
        var inserted = await db.Database.ExecuteSqlAsync(
            $"INSERT INTO workout_likes (user_id, workout_id, liked_at) VALUES ({me}, {id}, {now}) ON CONFLICT DO NOTHING",
            cancellationToken);
        if (inserted == 1)
        {
            await db.Workouts
                .IgnoreQueryFilters([QueryFilters.SoftDelete])
                .Where(workout => workout.Id == id)
                .ExecuteUpdateAsync(setters => setters.SetProperty(workout => workout.LikesCount, workout => workout.LikesCount + 1), cancellationToken);
        }

        await transaction.CommitAsync(cancellationToken);
    }

    /// <summary>Idempotent ; possible sur un programme devenu invisible si je l'avais liké.</summary>
    public async Task UnlikeAsync(Guid id, CancellationToken cancellationToken)
    {
        var me = currentUser.Id;
        await using var transaction = await db.Database.BeginTransactionAsync(cancellationToken);
        var deleted = await db.WorkoutLikes
            .Where(like => like.UserId == me && like.WorkoutId == id)
            .ExecuteDeleteAsync(cancellationToken);
        if (deleted == 1)
        {
            await db.Workouts
                .IgnoreQueryFilters([QueryFilters.SoftDelete])
                .Where(workout => workout.Id == id && workout.LikesCount > 0) // jamais sous 0
                .ExecuteUpdateAsync(setters => setters.SetProperty(workout => workout.LikesCount, workout => workout.LikesCount - 1), cancellationToken);
        }

        await transaction.CommitAsync(cancellationToken);

        if (deleted == 0 && !await Visible(me).AnyAsync(workout => workout.Id == id, cancellationToken))
        {
            throw NotFound();
        }
    }

    /// <summary>
    /// Mon prochain programme prévu à partir d'aujourd'hui (dans MON fuseau) : ce jour-là, sinon le plus proche
    /// dans les 7 jours suivants. Un programme déjà fait aujourd'hui (séance terminée aujourd'hui, heure locale)
    /// est ignoré pour ce jour. À jour égal, le plus ancien programme. Null s'il n'y en a aucun.
    /// </summary>
    public async Task<WorkoutResponse?> NextAsync(CancellationToken cancellationToken)
    {
        var me = currentUser.Id;
        var calendar = await userClock.GetCalendarAsync(cancellationToken);
        var date = calendar.Today;
        var scheduled = await Visible(me)
            .Where(workout => workout.CreatedByUserId == me && workout.ScheduledDay != null)
            .OrderBy(workout => workout.CreatedAt)
            .ThenBy(workout => workout.Id)
            .Select(workout => new { workout.Id, Day = workout.ScheduledDay!.Value })
            .ToListAsync(cancellationToken);
        if (scheduled.Count == 0)
        {
            return null;
        }

        // Journée locale de l'utilisateur, exprimée en UTC.
        var (dayStart, dayEnd) = calendar.Range(date, date);
        var doneToday = await db.WorkoutSessions
            .Where(session => session.UserId == me && session.WorkoutId != null
                && session.EndedAt >= dayStart && session.EndedAt < dayEnd)
            .Select(session => session.WorkoutId!.Value)
            .Distinct()
            .ToListAsync(cancellationToken);

        for (var offset = 0; offset <= 7; offset++)
        {
            var day = date.AddDays(offset).DayOfWeek;
            var next = scheduled.FirstOrDefault(workout => workout.Day == day && !(offset == 0 && doneToday.Contains(workout.Id)));
            if (next is not null)
            {
                var row = await Visible(me).AsNoTracking().Where(workout => workout.Id == next.Id).Select(ToRow(me)).SingleAsync(cancellationToken);
                return ToResponse(row);
            }
        }

        return null;
    }

    private IQueryable<Workout> Visible(Guid me) =>
        db.Workouts.IgnoreQueryFilters([QueryFilters.SoftDelete]).VisibleTo(me);

    /// <summary>404 si invisible, 403 si visible mais pas modifiable par moi.</summary>
    private async Task<Workout> FindEditableAsync(
        Guid id,
        Func<IQueryable<Workout>, IQueryable<Workout>> include,
        CancellationToken cancellationToken)
    {
        var me = currentUser.Id;
        var workout = await include(Visible(me)).SingleOrDefaultAsync(w => w.Id == id, cancellationToken) ?? throw NotFound();
        var canManageGlobal = workout.IsGlobal && await CanManageGlobalAsync(cancellationToken);
        if (!WorkoutVisibility.CanEdit(workout, me, canManageGlobal))
        {
            throw new ForbiddenException("Vous ne pouvez pas modifier ce programme.", "workout_forbidden");
        }

        return workout;
    }

    /// <summary>Exercices que l'on peut ajouter : visibles et non supprimés. Sinon 400 invalid_exercises.</summary>
    private async Task<List<Exercise>> ResolveAddableExercisesAsync(IEnumerable<Guid> ids, CancellationToken cancellationToken)
    {
        var distinct = ids.Distinct().ToList();
        if (distinct.Count == 0)
        {
            return [];
        }

        var exercises = await db.Exercises
            .VisibleTo(currentUser.Id)
            .Where(exercise => distinct.Contains(exercise.Id))
            .ToListAsync(cancellationToken);
        if (exercises.Count != distinct.Count)
        {
            var missing = distinct.Except(exercises.Select(exercise => exercise.Id)).ToList();
            throw new BadRequestException("Exercice introuvable, supprimé ou inaccessible.", "invalid_exercises")
            {
                Extensions = { ["exerciseIds"] = missing },
            };
        }

        return exercises;
    }

    /// <summary>
    /// Programme public : exercices globaux ou publics uniquement (409 workout_has_private_exercises).
    /// Programme global : exercices globaux uniquement (409 workout_has_non_global_exercises).
    /// </summary>
    private static void EnsureShareable(IEnumerable<Exercise> exercises, bool isPublic, bool isGlobal)
    {
        if (!isPublic)
        {
            return;
        }

        var list = exercises.ToList();
        var (offending, code, message) = isGlobal
            ? (list.Where(exercise => !exercise.IsGlobal).ToList(), "workout_has_non_global_exercises",
                "Un programme officiel ne contient que des exercices du catalogue officiel.")
            : (list.Where(exercise => !exercise.IsPublic).ToList(), "workout_has_private_exercises",
                "Un programme public ne peut contenir que des exercices publics ou officiels.");

        if (offending.Count > 0)
        {
            throw new ConflictException(message, code)
            {
                Extensions =
                {
                    ["exercises"] = offending
                        .OrderBy(exercise => exercise.Label)
                        .Select(exercise => new BlockingWorkoutExercise(exercise.Id, exercise.Label))
                        .ToList(),
                },
            };
        }
    }

    private static WorkoutExercise NewLine(WorkoutLineRequest line, int index) => new()
    {
        ExerciseId = line.ExerciseId,
        Order = index + 1,
        TargetSets = line.TargetSets,
        TargetReps = line.TargetReps,
        RestTimeSeconds = line.RestTimeSeconds,
    };

    private Task<bool> CanManageGlobalAsync(CancellationToken cancellationToken) =>
        currentUser.HasPermissionAsync(PermissionSlugs.ManageGlobalWorkouts, cancellationToken);

    private static void Sync<T>(List<T> current, List<T> target)
        where T : Entity
    {
        current.RemoveAll(item => target.All(wanted => wanted.Id != item.Id));
        current.AddRange(target.Where(wanted => current.All(item => item.Id != wanted.Id)));
    }

    /// <summary>Projection d'un programme pour <paramref name="me"/>, entièrement traduite en SQL.</summary>
    private Expression<Func<Workout, WorkoutRow>> ToRow(Guid me)
    {
        var visibleTag = TagVisibility.IsVisibleTo(me);
        var visibleWorkout = WorkoutVisibility.IsVisibleTo(me);
        return workout => new WorkoutRow(
            workout.Id,
            workout.Name,
            workout.ScheduledDay,
            workout.Tags.AsQueryable().Where(visibleTag).OrderBy(tag => tag.Label).Select(tag => new TagSummary(tag.Id, tag.Label, tag.Type)).ToList(),
            workout.Exercises.Count,
            db.WorkoutSessions
                .Where(session => session.WorkoutId == workout.Id && session.UserId == me && session.EndedAt != null)
                .OrderByDescending(session => session.StartedAt)
                .Take(WorkoutRules.HistorySessions)
                .Average(session => (double?)(session.EndedAt!.Value - session.StartedAt).TotalSeconds),
            workout.Exercises.Sum(line =>
                (line.TargetSets ?? WorkoutRules.DefaultTargetSets)
                * (((line.TargetReps ?? WorkoutRules.DefaultTargetReps) * WorkoutRules.SecondsPerRep)
                    + (line.RestTimeSeconds ?? WorkoutRules.DefaultRestSeconds))),
            workout.LikesCount,
            db.WorkoutLikes.Any(like => like.WorkoutId == workout.Id && like.UserId == me),
            workout.IsGlobal,
            workout.IsPublic,
            workout.CreatedByUserId == me,
            db.Users
                .Where(user => user.Id == workout.CreatedByUserId)
                .Select(user => new WorkoutCreator(user.Id, user.Username))
                .FirstOrDefault(),
            db.Workouts
                .Where(visibleWorkout)
                .Where(origin => origin.Id == workout.ForkedFromWorkoutId)
                .Select(origin => new WorkoutOrigin(origin.Id, origin.Name))
                .FirstOrDefault());
    }

    private static WorkoutResponse ToResponse(WorkoutRow row)
    {
        var (seconds, source) = row.HistoryAverageSeconds is { } history
            ? (history, EstimationSources.History)
            : (row.TargetsSeconds, EstimationSources.Targets);

        return new WorkoutResponse(
            row.Id,
            row.Name,
            row.ScheduledDay,
            row.Tags,
            row.ExercisesCount,
            RoundToMinute(seconds),
            source,
            row.LikesCount,
            row.LikedByMe,
            row.IsGlobal,
            row.IsPublic,
            row.IsMine,
            row.CreatedBy,
            row.ForkedFrom);
    }

    private static int RoundToMinute(double seconds) => (int)Math.Round(seconds / 60, MidpointRounding.AwayFromZero) * 60;

    private static NotFoundException NotFound() => new("Programme introuvable.", "workout_not_found");

    private sealed record WorkoutRow(
        Guid Id,
        string Name,
        DayOfWeek? ScheduledDay,
        List<TagSummary> Tags,
        int ExercisesCount,
        double? HistoryAverageSeconds,
        int TargetsSeconds,
        int LikesCount,
        bool LikedByMe,
        bool IsGlobal,
        bool IsPublic,
        bool IsMine,
        WorkoutCreator? CreatedBy,
        WorkoutOrigin? ForkedFrom);
}
