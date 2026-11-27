using Flowlift.Api.Common.Endpoints;
using Flowlift.Api.Common.Pagination;
using Flowlift.Api.Common.Storage;
using Flowlift.Api.Common.Validation;
using Microsoft.AspNetCore.Http.HttpResults;
using Microsoft.AspNetCore.Mvc;

namespace Flowlift.Api.Features.Sessions;

public sealed class SessionEndpoints : IEndpointGroup
{
    public void Map(IEndpointRouteBuilder app)
    {
        var group = app.MapGroup("/sessions")
            .WithTags("Sessions")
            .RequireAuthorization()
            .ProducesProblem(StatusCodes.Status401Unauthorized);

        group.MapGet("", async Task<Ok<PagedResponse<SessionListItem>>> ([AsParameters] SessionListQuery query, SessionService sessions, CancellationToken ct) =>
                TypedResults.Ok(await sessions.ListAsync(query, ct)))
            .WithName("ListSessions")
            .WithSummary("Mes séances (status : ended par défaut, inProgress, all), startedAt décroissant.")
            .WithValidation<SessionListQuery>();

        group.MapGet("/calendar", async Task<Ok<List<CalendarDay>>> ([AsParameters] CalendarQuery query, SessionService sessions, CancellationToken ct) =>
            {
                CalendarQueryValidator.TryParseMonth(query.Month, out var firstDay);
                return TypedResults.Ok(await sessions.GetCalendarAsync(firstDay, ct));
            })
            .WithName("GetSessionCalendar")
            .WithSummary("Jours du mois (dates locales, mon fuseau) ayant au moins une séance terminée.")
            .WithValidation<CalendarQuery>();

        group.MapGet("/week-summary", async Task<Ok<WeekSummaryResponse>> (SessionService sessions, CancellationToken ct) =>
                TypedResults.Ok(await sessions.GetWeekSummaryAsync(ct)))
            .WithName("GetWeekSummary")
            .WithSummary("Semaine en cours (lundi-dimanche, mon fuseau) et semaine précédente.");

        group.MapGet("/{id:guid}", async Task<Ok<SessionDetailResponse>> (Guid id, SessionService sessions, CancellationToken ct) =>
                TypedResults.Ok(await sessions.GetAsync(id, ct)))
            .WithName("GetSession")
            .WithSummary("Séance complète : exercices, séries, valeurs, libellés, photo, volumes.")
            .ProducesProblem(StatusCodes.Status404NotFound);

        group.MapPut("/{id:guid}", async Task<Results<Created<SessionDetailResponse>, Ok<SessionDetailResponse>>> (
                Guid id, SyncSessionRequest request, SessionSyncService sync, SessionService sessions, CancellationToken ct) =>
            {
                var created = await sync.SyncAsync(id, request, ct);
                var detail = await sessions.GetAsync(id, ct);
                return created ? TypedResults.Created($"/sessions/{id}", detail) : TypedResults.Ok(detail);
            })
            .WithName("SyncSession")
            .WithSummary("Crée (201) ou remplace entièrement (200) une séance saisie hors ligne. Idempotent.")
            .WithValidation<SyncSessionRequest>()
            .ProducesProblem(StatusCodes.Status404NotFound)
            .ProducesProblem(StatusCodes.Status409Conflict);

        group.MapDelete("/{id:guid}", async Task<NoContent> (Guid id, SessionService sessions, CancellationToken ct) =>
            {
                await sessions.DeleteAsync(id, ct);
                return TypedResults.NoContent();
            })
            .WithName("DeleteSession")
            .WithSummary("Suppression définitive de la séance et de sa photo.")
            .ProducesProblem(StatusCodes.Status404NotFound);

        // Authentification par jeton Bearer (pas de cookie) : pas de risque CSRF, l'antiforgery est inutile.
        group.MapPut("/{id:guid}/photo", async Task<Ok<SessionPhotoResponse>> (Guid id, IFormFile file, SessionService sessions, CancellationToken ct) =>
                TypedResults.Ok(await sessions.SetPhotoAsync(id, file, ct)))
            .WithName("SetSessionPhoto")
            .WithSummary("Photo de fin de séance (multipart, champ « file », 5 Mo ; WebP 1024 px sans métadonnées).")
            .DisableAntiforgery()
            .WithMetadata(new RequestSizeLimitAttribute(ImageUploads.MaxRequestBytes))
            .ProducesProblem(StatusCodes.Status400BadRequest)
            .ProducesProblem(StatusCodes.Status404NotFound)
            .ProducesProblem(StatusCodes.Status413PayloadTooLarge);

        group.MapDelete("/{id:guid}/photo", async Task<NoContent> (Guid id, SessionService sessions, CancellationToken ct) =>
            {
                await sessions.DeletePhotoAsync(id, ct);
                return TypedResults.NoContent();
            })
            .WithName("DeleteSessionPhoto")
            .WithSummary("Supprime la photo de la séance.");

        app.MapGet("/exercises/{id:guid}/last-performance", async Task<Results<Ok<LastPerformanceResponse>, NoContent>> (
                Guid id, SessionService sessions, CancellationToken ct) =>
                await sessions.GetLastPerformanceAsync(id, ct) is { } last ? TypedResults.Ok(last) : TypedResults.NoContent())
            .WithTags("Exercises")
            .RequireAuthorization()
            .WithName("GetExerciseLastPerformance")
            .WithSummary("Séries de ma dernière séance terminée avec cet exercice (pré-remplissage) ; 204 si jamais fait.");
    }
}

public static class SessionsFeatureExtensions
{
    public static IServiceCollection AddSessionsFeature(this IServiceCollection services)
    {
        services.AddScoped<SessionSyncService>();
        services.AddScoped<SessionService>();
        return services;
    }
}
