using System.Text.Json.Serialization;
using Flowlift.Api.Common.Endpoints;
using Flowlift.Api.Data;
using FluentValidation;
using Microsoft.EntityFrameworkCore;
using Scalar.AspNetCore;

var builder = WebApplication.CreateBuilder(args);

var connectionString = builder.Configuration.GetConnectionString("Flowlift")
    ?? throw new InvalidOperationException("Connection string 'Flowlift' is missing (dotnet user-secrets).");

builder.Services.AddDbContext<FlowliftDbContext>(options => options
    .UseNpgsql(connectionString)
    .UseSnakeCaseNamingConvention());

// JSON : camelCase (défaut web) + enums en texte.
builder.Services.ConfigureHttpJsonOptions(options =>
    options.SerializerOptions.Converters.Add(new JsonStringEnumConverter()));

// Horloge injectable : ne jamais appeler DateTime.UtcNow dans le code métier.
builder.Services.AddSingleton(TimeProvider.System);

// Tous les validateurs FluentValidation de l'assembly (utilisés par WithValidation<T>()).
builder.Services.AddValidatorsFromAssemblyContaining<Program>();

builder.Services.AddProblemDetails();
builder.Services.AddOpenApi();
builder.Services.AddHealthChecks()
    .AddDbContextCheck<FlowliftDbContext>("database");

var app = builder.Build();

app.UseExceptionHandler();
app.UseStatusCodePages();

if (app.Environment.IsDevelopment())
{
    app.MapOpenApi();
    app.MapScalarApiReference();
}

app.MapHealthChecks("/health");
app.MapEndpointGroups();

app.Run();

public partial class Program;
