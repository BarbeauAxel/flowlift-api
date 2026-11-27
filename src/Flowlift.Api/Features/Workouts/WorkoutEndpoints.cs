using Flowlift.Api.Common.Endpoints;
using Flowlift.Api.Common.Pagination;
using Flowlift.Api.Common.Validation;
using Microsoft.AspNetCore.Http.HttpResults;

namespace Flowlift.Api.Features.Workouts;

public sealed class WorkoutEndpoints : IEndpointGroup
{
    public void Map(IEndpointRouteBuilder app)
    {
        var group = app.MapGroup("/workouts")
            .WithTags("Workouts")
            .RequireAuthorization()
            .ProducesProblem(StatusCodes.Status401Unauthorized);

        group.MapGet("", async Task<Ok<PagedResponse<WorkoutResponse>>> ([AsParameters] WorkoutListQuery query, WorkoutService workouts, CancellationToken ct) =>
                TypedResults.Ok(await workouts.ListAsync(query, ct)))
            .WithName("ListWorkouts")
            .WithSummary("Programmes : scope (mine par défaut, global, public), recherche sans accents, libellés, tri, pagination.")
            .WithValidation<WorkoutListQuery>();

        group.MapGet("/next", async Task<Results<Ok<WorkoutResponse>, NoContent>> ([AsParameters] NextWorkoutQuery query, WorkoutService workouts, CancellationToken ct) =>
                await workouts.NextAsync(query.Date!.Value, query.UtcOffsetMinutes ?? 0, ct) is { } next
                    ? TypedResults.Ok(next)
                    : TypedResults.NoContent())
            .WithName("GetNextWorkout")
            .WithSummary("Mon prochain programme prévu à partir de la date locale du téléphone (7 jours suivants), 204 si aucun.")
            .WithValidation<NextWorkoutQuery>();

        group.MapGet("/{id:guid}", async Task<Ok<WorkoutDetailResponse>> (Guid id, WorkoutService workouts, CancellationToken ct) =>
                TypedResults.Ok(await workouts.GetAsync(id, ct)))
            .WithName("GetWorkout")
            .WithSummary("Détail : exercices (y compris supprimés, isDeleted) et ma dernière séance terminée.")
            .ProducesProblem(StatusCodes.Status404NotFound);

        group.MapPost("", async Task<Created<WorkoutDetailResponse>> (SaveWorkoutRequest request, WorkoutService workouts, CancellationToken ct) =>
            {
                var created = await workouts.CreateAsync(request, ct);
                return TypedResults.Created($"/workouts/{created.Id}", created);
            })
            .WithName("CreateWorkout")
            .WithSummary("Crée un programme (1 à 30 exercices ; isGlobal : permission workouts.manage_global).")
            .WithValidation<SaveWorkoutRequest>()
            .ProducesProblem(StatusCodes.Status403Forbidden)
            .ProducesProblem(StatusCodes.Status409Conflict);

        group.MapPut("/{id:guid}", async Task<Ok<WorkoutDetailResponse>> (Guid id, SaveWorkoutRequest request, WorkoutService workouts, CancellationToken ct) =>
                TypedResults.Ok(await workouts.ReplaceAsync(id, request, ct)))
            .WithName("ReplaceWorkout")
            .WithSummary("Remplacement complet. Une ligne qui porte son id est conservée ; les absentes sont supprimées.")
            .WithValidation<SaveWorkoutRequest>()
            .ProducesProblem(StatusCodes.Status403Forbidden)
            .ProducesProblem(StatusCodes.Status404NotFound)
            .ProducesProblem(StatusCodes.Status409Conflict);

        group.MapDelete("/{id:guid}", async Task<NoContent> (Guid id, WorkoutService workouts, CancellationToken ct) =>
            {
                await workouts.DeleteAsync(id, ct);
                return TypedResults.NoContent();
            })
            .WithName("DeleteWorkout")
            .WithSummary("Suppression logique.")
            .ProducesProblem(StatusCodes.Status403Forbidden)
            .ProducesProblem(StatusCodes.Status404NotFound);

        group.MapPost("/{id:guid}/fork", async Task<Created<WorkoutDetailResponse>> (Guid id, WorkoutService workouts, CancellationToken ct) =>
            {
                var copy = await workouts.ForkAsync(id, ct);
                return TypedResults.Created($"/workouts/{copy.Id}", copy);
            })
            .WithName("ForkWorkout")
            .WithSummary("Copie privée d'un programme visible (sans les exercices supprimés ni les libellés que je ne vois pas).")
            .ProducesProblem(StatusCodes.Status404NotFound);

        group.MapPut("/{id:guid}/like", async Task<NoContent> (Guid id, WorkoutService workouts, CancellationToken ct) =>
            {
                await workouts.LikeAsync(id, ct);
                return TypedResults.NoContent();
            })
            .WithName("LikeWorkout")
            .WithSummary("Like (idempotent).")
            .ProducesProblem(StatusCodes.Status404NotFound);

        group.MapDelete("/{id:guid}/like", async Task<NoContent> (Guid id, WorkoutService workouts, CancellationToken ct) =>
            {
                await workouts.UnlikeAsync(id, ct);
                return TypedResults.NoContent();
            })
            .WithName("UnlikeWorkout")
            .WithSummary("Retire le like (idempotent).")
            .ProducesProblem(StatusCodes.Status404NotFound);
    }
}

public static class WorkoutsFeatureExtensions
{
    public static IServiceCollection AddWorkoutsFeature(this IServiceCollection services) =>
        services.AddScoped<WorkoutService>();
}
