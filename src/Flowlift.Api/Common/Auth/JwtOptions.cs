using System.ComponentModel.DataAnnotations;
using Microsoft.Extensions.Options;
using Microsoft.IdentityModel.Tokens;

namespace Flowlift.Api.Common.Auth;

/// <summary>Section « Jwt » de la configuration. <see cref="Key"/> vient des user-secrets (jamais d'appsettings).</summary>
public sealed class JwtOptions
{
    public const string SectionName = "Jwt";

    /// <summary>Clé HS256 encodée en base64 (64 octets aléatoires recommandés, 32 minimum).</summary>
    [Required]
    public string Key { get; set; } = string.Empty;

    [Required]
    public string Issuer { get; set; } = string.Empty;

    [Required]
    public string Audience { get; set; } = string.Empty;

    [Range(1, 1440)]
    public int AccessTokenMinutes { get; set; } = 15;

    [Range(1, 365)]
    public int RefreshTokenDays { get; set; } = 30;

    /// <summary>
    /// Délai pendant lequel un refresh token qui vient d'être remplacé n'est pas considéré comme volé :
    /// deux requêtes parallèles de l'appli peuvent présenter le même token. Réponse 409 refresh_in_progress.
    /// </summary>
    [Range(0, 300)]
    public int RefreshReuseGraceSeconds { get; set; } = 30;

    public SymmetricSecurityKey GetSigningKey() => new(Convert.FromBase64String(Key));
}

/// <summary>Vérifie au démarrage que la clé est du base64 valide et assez longue pour HS256.</summary>
public sealed class JwtOptionsValidator : IValidateOptions<JwtOptions>
{
    private const int MinimumKeyBytes = 32;

    public ValidateOptionsResult Validate(string? name, JwtOptions options)
    {
        if (string.IsNullOrWhiteSpace(options.Key))
        {
            return ValidateOptionsResult.Fail("Jwt:Key est manquante (dotnet user-secrets set \"Jwt:Key\" ...).");
        }

        var buffer = new byte[options.Key.Length];
        if (!Convert.TryFromBase64String(options.Key, buffer, out var length))
        {
            return ValidateOptionsResult.Fail("Jwt:Key doit être encodée en base64.");
        }

        return length < MinimumKeyBytes
            ? ValidateOptionsResult.Fail($"Jwt:Key doit faire au moins {MinimumKeyBytes} octets (64 recommandés).")
            : ValidateOptionsResult.Success;
    }
}
