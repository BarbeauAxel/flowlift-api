using Flowlift.Api.Common.Auth;
using Flowlift.Api.Common.Errors;
using Flowlift.Api.Data;
using Flowlift.Api.Features.Exercises;
using Flowlift.Api.Features.Tags;
using Flowlift.Api.Features.Workouts;
using Microsoft.EntityFrameworkCore;

namespace Flowlift.Api.Features.Sessions;

/// <summary>
/// PUT /sessions/{id} : crée ou remplace entièrement une séance saisie hors ligne, en une transaction.
/// <para>
/// Idempotent : l'état demandé est comparé à l'état enregistré et seules les différences sont appliquées ;
/// renvoyer le même corps n'écrit rien (UpdatedAt inchangé). Les lignes (exercices de séance, séries) gardent
/// leur id ; les absentes sont supprimées, les nouvelles créées.
/// </para>
/// </summary>
public sealed class SessionSyncService(FlowliftDbContext db, ICurrentUser currentUser, TimeProvider time)
{
    /// <returns>Vrai si la séance a été créée (201), faux si elle a été remplacée (200).</returns>
    public async Task<bool> SyncAsync(Guid id, SyncSessionRequest request, CancellationToken cancellationToken)
    {
        var me = currentUser.Id;
        var lines = request.Exercises ?? [];

        await using var transaction = await db.Database.BeginTransactionAsync(cancellationToken);

        // Filtre de suppression logique ignoré : une ancienne séance garde ses exercices supprimés depuis.
        var session = await db.WorkoutSessions
            .IgnoreQueryFilters([QueryFilters.SoftDelete])
            .Include(candidate => candidate.Tags)
            .Include(candidate => candidate.Exercises).ThenInclude(line => line.Tags)
            .Include(candidate => candidate.Exercises).ThenInclude(line => line.Sets).ThenInclude(set => set.Values)
            .AsSplitQuery()
            .SingleOrDefaultAsync(candidate => candidate.Id == id, cancellationToken);

        if (session is not null && session.UserId != me)
        {
            throw NotFound(); // la séance d'un autre n'existe pas pour moi
        }

        await EnsureLineIdsAreFreeAsync(id, lines, cancellationToken);

        var workoutName = await ResolveWorkoutAsync(session, request.WorkoutId, cancellationToken);
        var metricsByExercise = await ResolveExercisesAsync(session, lines, cancellationToken);
        ValidateValues(lines, metricsByExercise);
        var tags = (await TagVisibility.ResolveAsync(
                db, me, (request.TagIds ?? []).Concat(lines.SelectMany(line => line.TagIds ?? [])), globalOnly: false, cancellationToken))
            .ToDictionary(tag => tag.Id);

        var created = session is null;
        if (session is null)
        {
            session = new WorkoutSession { Id = id, UserId = me };
            db.WorkoutSessions.Add(session);
        }

        session.WorkoutId = request.WorkoutId;
        session.Name = string.IsNullOrWhiteSpace(request.Name) ? workoutName ?? SessionRules.FreeSessionName : request.Name.Trim();
        session.StartedAt = request.StartedAt!.Value.ToUniversalTime();
        session.EndedAt = request.EndedAt?.ToUniversalTime();
        session.Feedback = Normalize(request.Feedback);
        session.Score = null; // formule à venir : jamais fournie par l'appli
        Sync(session.Tags, (request.TagIds ?? []).Distinct().Select(tagId => tags[tagId]));
        ApplyLines(session, lines, tags);

        if (!created && db.ChangeTracker.HasChanges())
        {
            // Les seules lignes enfants ne le changeraient pas : la séance est bien modifiée.
            session.UpdatedAt = time.GetUtcNow();
        }

        try
        {
            await db.SaveChangesAsync(cancellationToken);
        }
        catch (DbUpdateException exception) when (exception.UniqueViolationConstraint() is not null)
        {
            throw IdConflict(); // création simultanée avec les mêmes id
        }

        await transaction.CommitAsync(cancellationToken);
        return created;
    }

    /// <summary>Exercices et séries : mise à jour en place, ajout, suppression, déplacement d'une série.</summary>
    private void ApplyLines(WorkoutSession session, SyncSessionExercise[] lines, Dictionary<Guid, Tag> tags)
    {
        var existingLines = session.Exercises.ToDictionary(line => line.Id);
        var existingSets = session.Exercises.SelectMany(line => line.Sets).ToDictionary(set => set.Id);
        var keptLineIds = lines.Select(line => line.Id).ToHashSet();
        var keptSetIds = lines.SelectMany(line => line.Sets ?? []).Select(set => set.Id).ToHashSet();

        for (var index = 0; index < lines.Length; index++)
        {
            var wanted = lines[index];
            if (!existingLines.TryGetValue(wanted.Id, out var line))
            {
                line = new SessionExercise { Id = wanted.Id, WorkoutSessionId = session.Id };
                session.Exercises.Add(line);
                db.SessionExercises.Add(line); // suivie tout de suite : une série peut y être déplacée
            }

            line.ExerciseId = wanted.ExerciseId;
            line.Order = index + 1;
            line.Feedback = Normalize(wanted.Feedback);
            line.Score = null;
            Sync(line.Tags, (wanted.TagIds ?? []).Distinct().Select(tagId => tags[tagId]));

            var sets = wanted.Sets ?? [];
            for (var setIndex = 0; setIndex < sets.Length; setIndex++)
            {
                var wantedSet = sets[setIndex];
                if (existingSets.TryGetValue(wantedSet.Id, out var set))
                {
                    if (set.SessionExerciseId != line.Id)
                    {
                        // Série déplacée vers un autre exercice de la séance. Par la clé étrangère (et non par les
                        // listes) : EF met à jour les deux collections immédiatement. Avec des listes modifiées, le
                        // résultat dépendrait de l'ordre de DetectChanges, et la série pourrait être supprimée en
                        // cascade avec son ancien exercice.
                        db.Entry(set).Property(candidate => candidate.SessionExerciseId).CurrentValue = line.Id;
                    }
                }
                else
                {
                    set = new Set { Id = wantedSet.Id, SessionExerciseId = line.Id };
                    line.Sets.Add(set);
                    db.Sets.Add(set);
                }

                set.Order = setIndex + 1;
                set.Type = wantedSet.Type ?? SetType.Normal;
                set.Reps = wantedSet.Reps;
                SyncValues(set, wantedSet.Values ?? []);
            }
        }

        // Suppressions explicites, une fois tous les déplacements faits.
        foreach (var line in session.Exercises.ToList())
        {
            foreach (var set in line.Sets.Where(set => !keptSetIds.Contains(set.Id)).ToList())
            {
                db.Sets.Remove(set);
            }

            if (!keptLineIds.Contains(line.Id))
            {
                db.SessionExercises.Remove(line); // ses séries restantes ont été supprimées ci-dessus
            }
        }
    }

    private static void SyncValues(Set set, SyncSetValue[] wanted)
    {
        var byMetric = wanted.ToDictionary(value => value.MetricId, value => value.Value);
        set.Values.RemoveAll(value => !byMetric.ContainsKey(value.MetricId));
        foreach (var (metricId, amount) in byMetric)
        {
            var value = set.Values.FirstOrDefault(candidate => candidate.MetricId == metricId);
            if (value is null)
            {
                set.Values.Add(new SetValue { MetricId = metricId, Value = amount });
            }
            else if (value.Value != amount)
            {
                value.Value = amount; // 80.000 == 80 : pas de réécriture inutile
            }
        }
    }

    /// <summary>Un id d'exercice de séance ou de série déjà utilisé par une AUTRE séance → 409 id_conflict.</summary>
    private async Task EnsureLineIdsAreFreeAsync(Guid sessionId, SyncSessionExercise[] lines, CancellationToken cancellationToken)
    {
        var lineIds = lines.Select(line => line.Id).ToList();
        var setIds = lines.SelectMany(line => line.Sets ?? []).Select(set => set.Id).ToList();
        if (lineIds.Count == 0)
        {
            return;
        }

        var taken = await db.SessionExercises
                .IgnoreQueryFilters([QueryFilters.SoftDelete])
                .AnyAsync(line => lineIds.Contains(line.Id) && line.WorkoutSessionId != sessionId, cancellationToken)
            || await db.Sets
                .IgnoreQueryFilters([QueryFilters.SoftDelete])
                .AnyAsync(set => setIds.Contains(set.Id) && set.SessionExercise.WorkoutSessionId != sessionId, cancellationToken);
        if (taken)
        {
            throw IdConflict();
        }
    }

    /// <summary>Programme visible par moi ; un programme supprimé n'est accepté que s'il était déjà celui de la séance.</summary>
    private async Task<string?> ResolveWorkoutAsync(WorkoutSession? session, Guid? workoutId, CancellationToken cancellationToken)
    {
        if (workoutId is null)
        {
            return null;
        }

        var workouts = db.Workouts.IgnoreQueryFilters([QueryFilters.SoftDelete]);
        var name = session?.WorkoutId == workoutId
            ? await workouts.Where(workout => workout.Id == workoutId).Select(workout => workout.Name).SingleOrDefaultAsync(cancellationToken)
            : await workouts.VisibleTo(currentUser.Id).Where(workout => workout.Id == workoutId).Select(workout => workout.Name).SingleOrDefaultAsync(cancellationToken);
        return name ?? throw new BadRequestException("Programme introuvable ou inaccessible.", "invalid_workout");
    }

    /// <summary>
    /// Exercices nouveaux dans la séance : visibles et non supprimés. Ceux qui y étaient déjà restent acceptés
    /// (corriger une vieille séance). Renvoie les métriques (id → clé) de chaque exercice.
    /// </summary>
    private async Task<Dictionary<Guid, Dictionary<Guid, string>>> ResolveExercisesAsync(
        WorkoutSession? session, SyncSessionExercise[] lines, CancellationToken cancellationToken)
    {
        var all = lines.Select(line => line.ExerciseId).Distinct().ToList();
        if (all.Count == 0)
        {
            return [];
        }

        var already = session?.Exercises.Select(line => line.ExerciseId).ToHashSet() ?? [];
        var added = all.Where(exerciseId => !already.Contains(exerciseId)).ToList();
        if (added.Count > 0)
        {
            var addable = await db.Exercises
                .VisibleTo(currentUser.Id)
                .Where(exercise => added.Contains(exercise.Id))
                .Select(exercise => exercise.Id)
                .ToListAsync(cancellationToken);
            var missing = added.Except(addable).ToList();
            if (missing.Count > 0)
            {
                throw new BadRequestException("Exercice introuvable, supprimé ou inaccessible.", "invalid_exercises")
                {
                    Extensions = { ["exerciseIds"] = missing },
                };
            }
        }

        var metrics = await db.Exercises
            .IgnoreQueryFilters([QueryFilters.SoftDelete])
            .Where(exercise => all.Contains(exercise.Id))
            .Select(exercise => new { exercise.Id, Metrics = exercise.Metrics.Select(metric => new { metric.Id, metric.Key }).ToList() })
            .ToListAsync(cancellationToken);
        return metrics.ToDictionary(exercise => exercise.Id, exercise => exercise.Metrics.ToDictionary(metric => metric.Id, metric => metric.Key));
    }

    /// <summary>Chaque valeur porte une métrique de l'exercice, dans ses bornes → 400 sinon.</summary>
    private static void ValidateValues(SyncSessionExercise[] lines, Dictionary<Guid, Dictionary<Guid, string>> metricsByExercise)
    {
        foreach (var line in lines)
        {
            var metrics = metricsByExercise[line.ExerciseId];
            foreach (var value in (line.Sets ?? []).SelectMany(set => set.Values ?? []))
            {
                if (!metrics.TryGetValue(value.MetricId, out var key))
                {
                    throw new BadRequestException("Cette métrique n'est pas mesurée par cet exercice.", "invalid_metric")
                    {
                        Extensions = { ["sessionExerciseId"] = line.Id, ["metricId"] = value.MetricId },
                    };
                }

                var (min, max) = SessionRules.Bounds(key);
                if (value.Value < min || value.Value > max)
                {
                    throw new BadRequestException($"Valeur hors bornes pour « {key} » : de {min} à {max}.", "value_out_of_range")
                    {
                        Extensions = { ["sessionExerciseId"] = line.Id, ["metricId"] = value.MetricId },
                    };
                }
            }
        }
    }

    private static void Sync(List<Tag> current, IEnumerable<Tag> wanted)
    {
        var target = wanted.ToList();
        current.RemoveAll(tag => target.All(item => item.Id != tag.Id));
        current.AddRange(target.Where(item => current.All(tag => tag.Id != item.Id)));
    }

    private static string? Normalize(string? text) => string.IsNullOrWhiteSpace(text) ? null : text.Trim();

    internal static NotFoundException NotFound() => new("Séance introuvable.", "session_not_found");

    private static ConflictException IdConflict() =>
        new("Un identifiant d'exercice de séance ou de série est déjà utilisé ailleurs.", "id_conflict");
}
