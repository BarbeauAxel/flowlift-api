using System.Globalization;
using System.Reflection;
using System.Text.Json.Serialization;
using Flowlift.Api.Common.Auth;
using Flowlift.Api.Common.Endpoints;
using Flowlift.Api.Common.Errors;
using Flowlift.Api.Common.Hosting;
using Flowlift.Api.Common.Logging;
using Flowlift.Api.Common.Storage;
using Flowlift.Api.Common.Time;
using Flowlift.Api.Data;
using Flowlift.Api.Data.Seed;
using Flowlift.Api.Features.Auth;
using Flowlift.Api.Features.Exercises;
using Flowlift.Api.Features.Sessions;
using Flowlift.Api.Features.Users;
using Flowlift.Api.Features.Workouts;
using FluentValidation;
using Microsoft.EntityFrameworkCore.Diagnostics;
using Scalar.AspNetCore;

// « dotnet Flowlift.Api.dll healthcheck » : sonde du HEALTHCHECK Docker (pas de curl dans l'image chiseled).
if (args is ["healthcheck", ..])
{
    return await HealthProbe.RunAsync();
}

// Génération de docs/openapi.json au build : l'outil démarre l'application sans base ni secrets, dans un
// environnement dédié (ni seed, ni contrôle de production). La clé fictive n'est jamais utilisée.
var generatingOpenApi = Assembly.GetEntryAssembly()?.GetName().Name == "GetDocument.Insider";
var builder = WebApplication.CreateBuilder(new WebApplicationOptions
{
    Args = args,
    EnvironmentName = generatingOpenApi ? "OpenApiGeneration" : null,
});
if (generatingOpenApi)
{
    builder.Configuration["Jwt:Key"] = Convert.ToBase64String(new byte[64]);
}

// Chaîne de connexion facultative à la construction : les outils (migration bundle avec --connection,
// génération d'OpenAPI au build) construisent l'application sans elle. En Production, voir ProductionConfiguration.
var connectionString = builder.Configuration.GetConnectionString("Flowlift");

builder.Services.AddSingleton<AuditInterceptor>();
// Tous les intercepteurs EF enregistrés (les tests y ajoutent un compteur de requêtes SQL).
builder.Services.AddSingleton<IInterceptor>(services => services.GetRequiredService<AuditInterceptor>());
builder.Services.AddDbContext<FlowliftDbContext>((services, options) => options
    .UseFlowliftPostgres(connectionString)
    .AddInterceptors(services.GetServices<IInterceptor>()));
builder.Services.AddScoped<DatabaseSeeder>();

// JSON : camelCase (défaut web) + enums en texte.
builder.Services.ConfigureHttpJsonOptions(options =>
    options.SerializerOptions.Converters.Add(new JsonStringEnumConverter()));

// Horloge injectable : ne jamais appeler DateTime.UtcNow dans le code métier.
builder.Services.AddSingleton(TimeProvider.System);

// Tous les validateurs FluentValidation de l'assembly (utilisés par WithValidation<T>()).
// Messages en français quelle que soit la culture du serveur (sinon : français en local, anglais en CI/prod).
builder.Services.AddValidatorsFromAssemblyContaining<Program>();
ValidatorOptions.Global.LanguageManager.Culture = CultureInfo.GetCultureInfo("fr");

// Toutes les erreurs sortent en ProblemDetails (RFC 9457) : exceptions, 404 de routes, validation.
builder.Services.AddProblemDetails(options => options.CustomizeProblemDetails = context =>
{
    var http = context.HttpContext;
    context.ProblemDetails.Instance ??= $"{http.Request.Method} {http.Request.Path}";
    context.ProblemDetails.Extensions["requestId"] = http.TraceIdentifier;
});
builder.Services.AddExceptionHandler<AppExceptionHandler>();

// Reverse proxy (proxys de confiance), taille des requêtes, HSTS.
builder.AddHttpHardening();

// Production : refus de démarrer si un secret obligatoire manque (message listant les variables).
builder.Services.AddProductionConfigurationCheck();

// Authentification JWT, autorisation (connexion exigée par défaut), rate limiting de /auth.
builder.Services.AddFlowliftAuth();
builder.Services.AddAuthFeature();
builder.Services.AddScoped<IUserClock, UserClock>();
builder.Services.AddUsersFeature();
builder.Services.AddExercisesFeature();
builder.Services.AddWorkoutsFeature();
builder.Services.AddSessionsFeature();

// Fichiers envoyés (avatars, photos) : disque local ou Cloudflare R2 (Storage:Provider).
builder.Services.AddFileStorage();

// Le document est toujours généré (au build : docs/openapi.json) ; il n'est servi qu'en Development.
builder.Services.AddOpenApi(options =>
{
    options.AddDocumentTransformer<BearerSecurityTransformer>();
    options.AddOperationTransformer<BearerSecurityTransformer>();
});
builder.Services.AddHealthChecks()
    .AddDbContextCheck<FlowliftDbContext>("database");

var app = builder.Build();

// « dotnet run -- seed » : seed seul, puis arrêt (pour les environnements hors Development/Testing).
if (args is ["seed", ..])
{
    await app.Services.SeedDatabaseAsync();
    return 0;
}

// Seed automatique au démarrage en Development et Testing (les migrations doivent être appliquées).
if (app.Environment.IsDevelopment() || app.Environment.IsEnvironment("Testing"))
{
    await app.Services.SeedDatabaseAsync();
}

app.UseTrustedForwardedHeaders(); // en premier : vraie IP et vrai schéma pour tout le reste
app.UseSecurityHeaders();
if (app.Environment.IsProduction())
{
    app.UseHsts();
}

app.UseMiddleware<RequestIdMiddleware>();
app.UseExceptionHandler();
app.UseStatusCodePages(); // 401, 403, 404, 405, 413… sans corps → ProblemDetails
// Lu dans la configuration et non via IOptions : la validation (R2 incomplet) doit rester groupée au démarrage.
if (app.Configuration.GetValue("Storage:Provider", StorageProvider.Local) == StorageProvider.Local)
{
    app.UseLocalFileStorage(); // /files/... en statique, avant l'autorisation (URL publiques)
}

app.UseRateLimiter();
app.UseAuthentication();
app.UseAuthorization();

if (app.Environment.IsDevelopment())
{
    app.MapOpenApi().AllowAnonymous();
    app.MapScalarApiReference().AllowAnonymous();
}

app.MapHealthChecks("/health").AllowAnonymous();
app.MapEndpointGroups();

await app.RunAsync();
return 0;

public partial class Program;
