using Microsoft.AspNetCore.Diagnostics;
using Microsoft.AspNetCore.Mvc;

namespace Flowlift.Api.Common.Errors;

/// <summary>
/// Convertit toutes les exceptions en ProblemDetails :
/// <list type="bullet">
/// <item><see cref="AppException"/> → son code HTTP (404, 409, 403…) avec le message en <c>detail</c> ;</item>
/// <item><see cref="BadHttpRequestException"/> (JSON illisible, paramètre manquant…) → son code (400) ;</item>
/// <item>tout le reste → 500, avec le détail de l'exception uniquement en développement.</item>
/// </list>
/// Depuis .NET 10, le middleware ne journalise plus une exception traitée par un IExceptionHandler :
/// la journalisation est donc faite ici.
/// </summary>
public sealed partial class AppExceptionHandler(
    IProblemDetailsService problemDetailsService,
    IHostEnvironment environment,
    ILogger<AppExceptionHandler> logger) : IExceptionHandler
{
    public async ValueTask<bool> TryHandleAsync(HttpContext httpContext, Exception exception, CancellationToken cancellationToken)
    {
        var problem = exception switch
        {
            AppException appException => FromAppException(appException),
            BadHttpRequestException badRequest => FromBadRequest(badRequest),
            _ => FromUnhandled(exception),
        };

        httpContext.Response.StatusCode = problem.Status!.Value;

        return await problemDetailsService.TryWriteAsync(new ProblemDetailsContext
        {
            HttpContext = httpContext,
            ProblemDetails = problem,
            Exception = exception,
        });
    }

    private ProblemDetails FromAppException(AppException exception)
    {
        LogAppException(exception.GetType().Name, exception.StatusCode, exception.Message);

        var problem = new ProblemDetails { Status = exception.StatusCode, Detail = exception.Message };
        if (exception.Code is not null)
        {
            problem.Extensions["code"] = exception.Code;
        }

        foreach (var (key, value) in exception.Extensions)
        {
            problem.Extensions[key] = value;
        }

        return problem;
    }

    private ProblemDetails FromBadRequest(BadHttpRequestException exception)
    {
        LogBadRequest(exception.StatusCode, exception.Message);

        return new ProblemDetails
        {
            Status = exception.StatusCode,
            Detail = environment.IsDevelopment() ? exception.Message : null,
        };
    }

    private ProblemDetails FromUnhandled(Exception exception)
    {
        LogUnhandled(exception);

        return new ProblemDetails
        {
            Status = StatusCodes.Status500InternalServerError,
            Detail = environment.IsDevelopment() ? exception.ToString() : null,
        };
    }

    [LoggerMessage(Level = LogLevel.Information, Message = "{ExceptionType} converted to HTTP {StatusCode}: {Detail}")]
    private partial void LogAppException(string exceptionType, int statusCode, string detail);

    [LoggerMessage(Level = LogLevel.Information, Message = "Bad request (HTTP {StatusCode}): {Detail}")]
    private partial void LogBadRequest(int statusCode, string detail);

    [LoggerMessage(Level = LogLevel.Error, Message = "Unhandled exception")]
    private partial void LogUnhandled(Exception exception);
}
