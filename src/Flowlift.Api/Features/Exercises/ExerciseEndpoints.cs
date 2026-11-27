using Flowlift.Api.Common.Endpoints;
using Flowlift.Api.Common.Pagination;
using Flowlift.Api.Common.Storage;
using Flowlift.Api.Common.Validation;
using Microsoft.AspNetCore.Http.HttpResults;
using Microsoft.AspNetCore.Mvc;

namespace Flowlift.Api.Features.Exercises;

public sealed class ExerciseEndpoints : IEndpointGroup
{
    public void Map(IEndpointRouteBuilder app)
    {
        var group = app.MapGroup("/exercises")
            .WithTags("Exercises")
            .RequireAuthorization()
            .ProducesProblem(StatusCodes.Status401Unauthorized);

        group.MapGet("", async Task<Ok<PagedResponse<ExerciseResponse>>> ([AsParameters] ExerciseListQuery query, ExerciseService exercises, CancellationToken ct) =>
                TypedResults.Ok(await exercises.ListAsync(query, ct)))
            .WithName("ListExercises")
            .WithSummary("Exercices visibles : recherche sans accents, filtre par libellés (tous), scope, tri, pagination.")
            .WithValidation<ExerciseListQuery>();

        group.MapGet("/{id:guid}", async Task<Ok<ExerciseDetailResponse>> (Guid id, ExerciseService exercises, CancellationToken ct) =>
                TypedResults.Ok(await exercises.GetAsync(id, ct)))
            .WithName("GetExercise")
            .WithSummary("Détail d'un exercice visible (404 sinon).")
            .ProducesProblem(StatusCodes.Status404NotFound);

        group.MapPost("", async Task<Created<ExerciseDetailResponse>> (CreateExerciseRequest request, ExerciseService exercises, CancellationToken ct) =>
            {
                var created = await exercises.CreateAsync(request, ct);
                return TypedResults.Created($"/exercises/{created.Id}", created);
            })
            .WithName("CreateExercise")
            .WithSummary("Crée un exercice (isGlobal : permission exercises.manage_global).")
            .WithValidation<CreateExerciseRequest>()
            .ProducesProblem(StatusCodes.Status403Forbidden);

        group.MapPatch("/{id:guid}", async Task<Ok<ExerciseDetailResponse>> (Guid id, UpdateExerciseRequest request, ExerciseService exercises, CancellationToken ct) =>
                TypedResults.Ok(await exercises.UpdateAsync(id, request, ct)))
            .WithName("UpdateExercise")
            .WithSummary("Modifie un exercice (le mien, ou global avec la permission).")
            .WithValidation<UpdateExerciseRequest>()
            .ProducesProblem(StatusCodes.Status403Forbidden)
            .ProducesProblem(StatusCodes.Status404NotFound)
            .ProducesProblem(StatusCodes.Status409Conflict);

        group.MapDelete("/{id:guid}", async Task<NoContent> (Guid id, ExerciseService exercises, CancellationToken ct) =>
            {
                await exercises.DeleteAsync(id, ct);
                return TypedResults.NoContent();
            })
            .WithName("DeleteExercise")
            .WithSummary("Suppression logique : l'historique le charge toujours, il ne s'ajoute plus à un programme.")
            .ProducesProblem(StatusCodes.Status403Forbidden)
            .ProducesProblem(StatusCodes.Status404NotFound);

        group.MapPut("/{id:guid}/like", async Task<NoContent> (Guid id, ExerciseService exercises, CancellationToken ct) =>
            {
                await exercises.LikeAsync(id, ct);
                return TypedResults.NoContent();
            })
            .WithName("LikeExercise")
            .WithSummary("Like (idempotent).")
            .ProducesProblem(StatusCodes.Status404NotFound);

        group.MapDelete("/{id:guid}/like", async Task<NoContent> (Guid id, ExerciseService exercises, CancellationToken ct) =>
            {
                await exercises.UnlikeAsync(id, ct);
                return TypedResults.NoContent();
            })
            .WithName("UnlikeExercise")
            .WithSummary("Retire le like (idempotent).")
            .ProducesProblem(StatusCodes.Status404NotFound);

        // Authentification par jeton Bearer (pas de cookie) : pas de risque CSRF, l'antiforgery est inutile.
        group.MapPut("/{id:guid}/image", async Task<Ok<ExerciseImageResponse>> (Guid id, IFormFile file, ExerciseService exercises, CancellationToken ct) =>
                TypedResults.Ok(await exercises.SetImageAsync(id, file, ct)))
            .WithName("SetExerciseImage")
            .WithSummary("Remplace l'image principale (multipart, champ « file », JPEG/PNG/WebP, 5 Mo ; stockée en WebP 1024 px sans métadonnées).")
            .DisableAntiforgery()
            .WithMetadata(new RequestSizeLimitAttribute(ImageUploads.MaxRequestBytes))
            .ProducesProblem(StatusCodes.Status400BadRequest)
            .ProducesProblem(StatusCodes.Status413PayloadTooLarge);

        group.MapDelete("/{id:guid}/image", async Task<NoContent> (Guid id, ExerciseService exercises, CancellationToken ct) =>
            {
                await exercises.DeleteImageAsync(id, ct);
                return TypedResults.NoContent();
            })
            .WithName("DeleteExerciseImage")
            .WithSummary("Supprime l'image principale.");
    }
}

public static class ExercisesFeatureExtensions
{
    public static IServiceCollection AddExercisesFeature(this IServiceCollection services)
    {
        services.AddScoped<ExerciseService>();
        services.AddScoped<Tags.TagService>();
        return services;
    }
}
