using Flowlift.Api.Common.Endpoints;
using Flowlift.Api.Data;
using Microsoft.AspNetCore.Http.HttpResults;
using Microsoft.EntityFrameworkCore;

namespace Flowlift.Api.Features.Metrics;

public sealed record MetricResponse(Guid Id, string Key, string Label, string Unit);

public sealed class MetricEndpoints : IEndpointGroup
{
    public void Map(IEndpointRouteBuilder app)
    {
        var group = app.MapGroup("/metrics").WithTags("Metrics").RequireAuthorization();

        group.MapGet("", async Task<Ok<List<MetricResponse>>> (FlowliftDbContext db, CancellationToken ct) =>
                TypedResults.Ok(await db.Metrics
                    .AsNoTracking()
                    .OrderBy(metric => metric.Key)
                    .Select(metric => new MetricResponse(metric.Id, metric.Key, metric.Label, metric.Unit))
                    .ToListAsync(ct)))
            .WithName("ListMetrics")
            .WithSummary("Métriques mesurables sur une série (poids, durée, distance).");
    }
}
