namespace Flowlift.Api.Common.Errors;

/// <summary>
/// Erreur métier attendue, convertie en ProblemDetails par <see cref="AppExceptionHandler"/>.
/// Le message est renvoyé au client dans <c>detail</c> : il ne doit rien contenir de sensible.
/// </summary>
/// <param name="code">Code stable lisible par le front (ex. "workout_not_found"), renvoyé dans l'extension <c>code</c>.</param>
public abstract class AppException(int statusCode, string message, string? code = null) : Exception(message)
{
    public int StatusCode { get; } = statusCode;

    public string? Code { get; } = code;
}

public sealed class NotFoundException(string message, string? code = null)
    : AppException(StatusCodes.Status404NotFound, message, code);

public sealed class ConflictException(string message, string? code = null)
    : AppException(StatusCodes.Status409Conflict, message, code);

public sealed class ForbiddenException(string message, string? code = null)
    : AppException(StatusCodes.Status403Forbidden, message, code);

public sealed class BadRequestException(string message, string? code = null)
    : AppException(StatusCodes.Status400BadRequest, message, code);

public sealed class UnauthorizedException(string message, string? code = null)
    : AppException(StatusCodes.Status401Unauthorized, message, code);

public sealed class PayloadTooLargeException(string message, string? code = null)
    : AppException(StatusCodes.Status413PayloadTooLarge, message, code);
