using System.Globalization;
using System.Text.Json.Serialization;
using Flowlift.Api.Common.Endpoints;
using Flowlift.Api.Common.Errors;
using Flowlift.Api.Common.Logging;
using Flowlift.Api.Data;
using Flowlift.Api.Data.Seed;
using FluentValidation;
using Scalar.AspNetCore;

var builder = WebApplication.CreateBuilder(args);

var connectionString = builder.Configuration.GetConnectionString("Flowlift")
    ?? throw new InvalidOperationException("Connection string 'Flowlift' is missing (dotnet user-secrets).");

builder.Services.AddSingleton<AuditInterceptor>();
builder.Services.AddDbContext<FlowliftDbContext>((services, options) => options
    .UseFlowliftPostgres(connectionString)
    .AddInterceptors(services.GetRequiredService<AuditInterceptor>()));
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
builder.Services.AddOpenApi();
builder.Services.AddHealthChecks()
    .AddDbContextCheck<FlowliftDbContext>("database");

var app = builder.Build();

// « dotnet run -- seed » : seed seul, puis arrêt (pour les environnements hors Development/Testing).
if (args is ["seed", ..])
{
    await app.Services.SeedDatabaseAsync();
    return;
}

// Seed automatique au démarrage en Development et Testing (les migrations doivent être appliquées).
if (app.Environment.IsDevelopment() || app.Environment.IsEnvironment("Testing"))
{
    await app.Services.SeedDatabaseAsync();
}

app.UseMiddleware<RequestIdMiddleware>();
app.UseExceptionHandler();
app.UseStatusCodePages(); // 404, 405… sans corps → ProblemDetails

if (app.Environment.IsDevelopment())
{
    app.MapOpenApi();
    app.MapScalarApiReference();
}

app.MapHealthChecks("/health");
app.MapEndpointGroups();

app.Run();

public partial class Program;
