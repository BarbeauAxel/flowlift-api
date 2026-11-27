using Flowlift.Api.Common.Endpoints;
using Flowlift.Api.Common.Storage;
using Flowlift.Api.Common.Validation;
using Flowlift.Api.Features.Auth;
using Microsoft.AspNetCore.Http.HttpResults;
using Microsoft.AspNetCore.Mvc;

namespace Flowlift.Api.Features.Users;

public sealed class MeEndpoints : IEndpointGroup
{
    public void Map(IEndpointRouteBuilder app)
    {
        var group = app.MapGroup("/me")
            .WithTags("Me")
            .RequireAuthorization()
            .ProducesProblem(StatusCodes.Status401Unauthorized);

        group.MapGet("", (MeService me, CancellationToken ct) => GetAsync(me, ct))
            .WithName("GetMe")
            .WithSummary("Profil de l'utilisateur connecté.");

        group.MapPatch("", async Task<Ok<MeResponse>> (UpdateMeRequest request, MeService me, CancellationToken ct) =>
                TypedResults.Ok(await me.UpdateAsync(request, ct)))
            .WithName("UpdateMe")
            .WithSummary("Modifie le pseudo, la date de naissance ou l'objectif hebdomadaire (champs fournis uniquement).")
            .WithValidation<UpdateMeRequest>()
            .ProducesProblem(StatusCodes.Status409Conflict);

        group.MapDelete("", async Task<NoContent> ([FromBody] DeleteAccountRequest? request, MeService me, CancellationToken ct) =>
            {
                await me.DeleteAccountAsync(request, ct);
                return TypedResults.NoContent();
            })
            .WithName("DeleteMe")
            .WithSummary("Supprime définitivement le compte. Mot de passe exigé s'il existe ; "
                + "compte Google seul : l'appli redemande une connexion Google juste avant.");

        group.MapPut("/password", async Task<Ok<AuthResponse>> (ChangePasswordRequest request, MeService me, CancellationToken ct) =>
                TypedResults.Ok(await me.ChangePasswordAsync(request, ct)))
            .WithName("ChangePassword")
            .WithSummary("Change ou définit le mot de passe, révoque toutes les sessions et renvoie de nouveaux jetons.")
            .WithValidation<ChangePasswordRequest>();

        group.MapGet("/stats", async Task<Ok<MeStatsResponse>> (MeService me, CancellationToken ct) =>
                TypedResults.Ok(await me.GetStatsAsync(ct)))
            .WithName("GetMyStats")
            .WithSummary("Totaux sur les séances terminées (nombre, durée, volume en kg hors échauffement).");

        // Authentification par jeton Bearer (pas de cookie) : pas de risque CSRF, l'antiforgery est inutile.
        group.MapPut("/avatar", async Task<Ok<AvatarResponse>> (IFormFile file, AvatarService avatars, CancellationToken ct) =>
                TypedResults.Ok(await avatars.SetAsync(file, ct)))
            .WithName("SetAvatar")
            .WithSummary("Remplace l'avatar (multipart, champ « file », JPEG/PNG/WebP, 5 Mo maximum ; stocké en WebP 512 px sans métadonnées).")
            .DisableAntiforgery()
            .WithMetadata(new RequestSizeLimitAttribute(ImageUploads.MaxRequestBytes))
            .ProducesProblem(StatusCodes.Status400BadRequest)
            .ProducesProblem(StatusCodes.Status413PayloadTooLarge);

        group.MapDelete("/avatar", async Task<NoContent> (AvatarService avatars, CancellationToken ct) =>
            {
                await avatars.DeleteAsync(ct);
                return TypedResults.NoContent();
            })
            .WithName("DeleteAvatar")
            .WithSummary("Supprime l'avatar.");

        group.MapPost("/measurements", async Task<Created<MeasurementResponse>> (CreateMeasurementRequest request, MeasurementService measurements, CancellationToken ct) =>
            {
                var created = await measurements.CreateAsync(request, ct);
                return TypedResults.Created($"/me/measurements?type={created.Type}", created);
            })
            .WithName("CreateMeasurement")
            .WithSummary("Ajoute une mesure (poids 20–400 kg, taille 50–260 cm).")
            .WithValidation<CreateMeasurementRequest>();

        group.MapGet("/measurements", async Task<Ok<List<MeasurementResponse>>> ([AsParameters] MeasurementQuery query, MeasurementService measurements, CancellationToken ct) =>
                TypedResults.Ok(await measurements.ListAsync(query, ct)))
            .WithName("ListMeasurements")
            .WithSummary("Mesures d'un type, par date croissante. Encoder « + » en %2B dans from/to.")
            .WithValidation<MeasurementQuery>();

        group.MapDelete("/measurements/{id:guid}", async Task<NoContent> (Guid id, MeasurementService measurements, CancellationToken ct) =>
            {
                await measurements.DeleteAsync(id, ct);
                return TypedResults.NoContent();
            })
            .WithName("DeleteMeasurement")
            .WithSummary("Supprime une de mes mesures (404 si elle n'existe pas ou appartient à quelqu'un d'autre).")
            .ProducesProblem(StatusCodes.Status404NotFound);
    }

    private static async Task<Ok<MeResponse>> GetAsync(MeService me, CancellationToken ct) =>
        TypedResults.Ok(await me.GetAsync(ct));
}

public static class UsersFeatureExtensions
{
    public static IServiceCollection AddUsersFeature(this IServiceCollection services)
    {
        services.AddScoped<MeService>();
        services.AddScoped<AvatarService>();
        services.AddScoped<MeasurementService>();
        return services;
    }
}
