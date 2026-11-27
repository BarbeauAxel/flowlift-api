using System.Text.RegularExpressions;
using Flowlift.Api.Features.Users;
using FluentValidation;

namespace Flowlift.Api.Features.Auth;

public sealed record RegisterRequest(string Email, string Username, string Password);

public sealed record LoginRequest(string Email, string Password);

public sealed record RefreshRequest(string RefreshToken);

public sealed record GoogleLoginRequest(string IdToken, string? Username);

public sealed record UsernameAvailabilityRequest(string? Username);

public sealed record UsernameAvailabilityResponse(bool Available);

public sealed record AuthUserResponse(Guid Id, string Username, string Email);

public sealed record AuthResponse(
    string AccessToken,
    DateTimeOffset AccessTokenExpiresAt,
    string RefreshToken,
    DateTimeOffset RefreshTokenExpiresAt,
    AuthUserResponse User);

/// <summary>Codes d'erreur stables renvoyés dans l'extension « code » des ProblemDetails.</summary>
public static class AuthErrorCodes
{
    public const string EmailTaken = "email_taken";
    public const string UsernameTaken = "username_taken";
    public const string UsernameRequired = "username_required";
    public const string InvalidCredentials = "invalid_credentials";
    public const string InvalidRefreshToken = "invalid_refresh_token";
    public const string TokenReused = "token_reused";
    public const string RefreshInProgress = "refresh_in_progress";
    public const string InvalidGoogleToken = "invalid_google_token";
}

public static partial class AuthRules
{
    public const int UsernameMinLength = 3;
    public const int PasswordMinLength = 8;

    /// <summary>Borne haute : évite de hacher des mots de passe de plusieurs Mo.</summary>
    public const int PasswordMaxLength = 128;

    /// <summary>E-mail normalisé : trim + minuscules (comme <see cref="User.Email"/>).</summary>
    public static string NormalizeEmail(string email) => email.Trim().ToLowerInvariant();

    /// <summary>
    /// 3 à 32 caractères ASCII : lettres, chiffres, « . » et « _ », sans « . » ni « _ » au début ou à la fin.
    /// </summary>
    [GeneratedRegex(@"^(?=.{3,32}$)[A-Za-z0-9](?:[A-Za-z0-9._]*[A-Za-z0-9])?$", RegexOptions.CultureInvariant)]
    public static partial Regex UsernamePattern();

    public static IRuleBuilderOptions<T, string?> ValidUsername<T>(this IRuleBuilder<T, string?> rule) =>
        rule
            .NotEmpty()
            .Length(UsernameMinLength, User.UsernameMaxLength)
            .Matches(UsernamePattern())
            .WithMessage("Le pseudo ne peut contenir que des lettres, des chiffres, « . » et « _ », sans « . » ni « _ » au début ou à la fin.");

    /// <summary>8 à 128 caractères, au moins une lettre et un chiffre.</summary>
    public static IRuleBuilderOptions<T, string> ValidPassword<T>(this IRuleBuilderInitial<T, string> rule) =>
        rule
            .Cascade(CascadeMode.Stop) // pas de Must() sur un mot de passe absent (null)
            .NotEmpty()
            .Length(PasswordMinLength, PasswordMaxLength)
            .Must(password => password.Any(char.IsLetter) && password.Any(char.IsDigit))
            .WithMessage("Le mot de passe doit contenir au moins une lettre et un chiffre.");

    public static IRuleBuilderOptions<T, string> ValidEmail<T>(this IRuleBuilder<T, string> rule) =>
        rule.NotEmpty().MaximumLength(User.EmailMaxLength).EmailAddress();
}

public sealed class RegisterRequestValidator : AbstractValidator<RegisterRequest>
{
    public RegisterRequestValidator()
    {
        RuleFor(request => request.Email).ValidEmail();
        RuleFor(request => request.Username).ValidUsername();
        RuleFor(request => request.Password).ValidPassword();
    }
}

public sealed class LoginRequestValidator : AbstractValidator<LoginRequest>
{
    public LoginRequestValidator()
    {
        RuleFor(request => request.Email).NotEmpty().MaximumLength(User.EmailMaxLength);
        RuleFor(request => request.Password).NotEmpty().MaximumLength(AuthRules.PasswordMaxLength);
    }
}

public sealed class RefreshRequestValidator : AbstractValidator<RefreshRequest>
{
    public RefreshRequestValidator() => RuleFor(request => request.RefreshToken).NotEmpty().MaximumLength(256);
}

public sealed class GoogleLoginRequestValidator : AbstractValidator<GoogleLoginRequest>
{
    public GoogleLoginRequestValidator()
    {
        RuleFor(request => request.IdToken).NotEmpty().MaximumLength(4096);
        RuleFor(request => request.Username).ValidUsername().When(request => request.Username is not null);
    }
}

public sealed class UsernameAvailabilityRequestValidator : AbstractValidator<UsernameAvailabilityRequest>
{
    public UsernameAvailabilityRequestValidator() => RuleFor(request => request.Username).ValidUsername();
}
