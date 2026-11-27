using Flowlift.Api.Common.Auth;
using Flowlift.Api.Common.Errors;
using Flowlift.Api.Data;
using Microsoft.EntityFrameworkCore;

namespace Flowlift.Api.Features.Users;

public sealed class MeasurementService(FlowliftDbContext db, ICurrentUser currentUser, TimeProvider time)
{
    public async Task<MeasurementResponse> CreateAsync(CreateMeasurementRequest request, CancellationToken cancellationToken)
    {
        var measurement = new Measurement
        {
            UserId = currentUser.Id,
            Type = request.Type!.Value,
            Value = request.Value!.Value,
            MeasuredAt = request.MeasuredAt ?? time.GetUtcNow(), // ramenée en UTC à l'enregistrement
        };
        db.Measurements.Add(measurement);
        await db.SaveChangesAsync(cancellationToken);
        return ToResponse(measurement);
    }

    /// <summary>Mesures d'un type, par date croissante (courbes du profil). Bornes incluses.</summary>
    public async Task<List<MeasurementResponse>> ListAsync(MeasurementQuery query, CancellationToken cancellationToken)
    {
        var userId = currentUser.Id;
        var type = query.Type!.Value;
        var measurements = db.Measurements
            .AsNoTracking()
            .Where(measurement => measurement.UserId == userId && measurement.Type == type);

        // Paramètres de requête : Npgsql refuse un décalage non nul, l'interceptor ne s'applique pas ici.
        if (query.From is { } from)
        {
            var fromUtc = from.ToUniversalTime();
            measurements = measurements.Where(measurement => measurement.MeasuredAt >= fromUtc);
        }

        if (query.To is { } to)
        {
            var toUtc = to.ToUniversalTime();
            measurements = measurements.Where(measurement => measurement.MeasuredAt <= toUtc);
        }

        return await measurements
            .OrderBy(measurement => measurement.MeasuredAt)
            .ThenBy(measurement => measurement.CreatedAt)
            .Select(measurement => new MeasurementResponse(measurement.Id, measurement.Type, measurement.Value, measurement.MeasuredAt))
            .ToListAsync(cancellationToken);
    }

    public async Task DeleteAsync(Guid id, CancellationToken cancellationToken)
    {
        var userId = currentUser.Id;
        var deleted = await db.Measurements
            .Where(measurement => measurement.Id == id && measurement.UserId == userId)
            .ExecuteDeleteAsync(cancellationToken);
        if (deleted == 0)
        {
            throw new NotFoundException("Mesure introuvable.", "measurement_not_found");
        }
    }

    private static MeasurementResponse ToResponse(Measurement measurement) =>
        new(measurement.Id, measurement.Type, measurement.Value, measurement.MeasuredAt);
}
