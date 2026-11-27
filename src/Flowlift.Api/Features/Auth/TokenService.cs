using System.Buffers.Text;
using System.Security.Claims;
using System.Security.Cryptography;
using System.Text;
using Flowlift.Api.Common.Auth;
using Flowlift.Api.Features.Users;
using Microsoft.Extensions.Options;
using Microsoft.IdentityModel.JsonWebTokens;
using Microsoft.IdentityModel.Tokens;

namespace Flowlift.Api.Features.Auth;

/// <summary>Émet les jetons d'accès (JWT HS256) et les refresh tokens (aléatoires, stockés hachés).</summary>
public sealed class TokenService(IOptions<JwtOptions> options, TimeProvider time)
{
    private const int RefreshTokenBytes = 64;

    private static readonly JsonWebTokenHandler Handler = new() { SetDefaultTimesOnTokenCreation = false };

    /// <summary>
    /// Claims : sub (Id utilisateur) et role (un par rôle). Ni e-mail ni permissions :
    /// <paramref name="user"/> doit avoir ses rôles chargés.
    /// </summary>
    public (string Token, DateTimeOffset ExpiresAt) CreateAccessToken(User user)
    {
        var jwt = options.Value;
        var now = time.GetUtcNow();
        var expiresAt = now.AddMinutes(jwt.AccessTokenMinutes);

        var claims = new List<Claim> { new(AuthClaims.Subject, user.Id.ToString()) };
        claims.AddRange(user.Roles.Select(role => new Claim(AuthClaims.Role, role.Name)));

        var token = Handler.CreateToken(new SecurityTokenDescriptor
        {
            Subject = new ClaimsIdentity(claims),
            Issuer = jwt.Issuer,
            Audience = jwt.Audience,
            IssuedAt = now.UtcDateTime,
            NotBefore = now.UtcDateTime,
            Expires = expiresAt.UtcDateTime,
            SigningCredentials = new SigningCredentials(jwt.GetSigningKey(), SecurityAlgorithms.HmacSha256),
        });

        return (token, expiresAt);
    }

    /// <summary>Nouveau refresh token : l'entité (à enregistrer) ne contient que le hash, la valeur va au client.</summary>
    public (RefreshToken Entity, string Value) CreateRefreshToken(Guid userId)
    {
        var value = Base64Url.EncodeToString(RandomNumberGenerator.GetBytes(RefreshTokenBytes));
        var entity = new RefreshToken
        {
            UserId = userId,
            TokenHash = Hash(value),
            ExpiresAt = time.GetUtcNow().AddDays(options.Value.RefreshTokenDays),
        };
        return (entity, value);
    }

    /// <summary>SHA-256 en hexadécimal : suffisant pour un secret aléatoire de 512 bits (pas besoin de sel).</summary>
    public static string Hash(string refreshToken) =>
        Convert.ToHexStringLower(SHA256.HashData(Encoding.UTF8.GetBytes(refreshToken)));
}

/// <summary>Code ami : 10 caractères tirés d'un alphabet sans caractères ambigus (ni 0/O, ni 1/I/L).</summary>
public static class FriendCode
{
    public const string Alphabet = "23456789ABCDEFGHJKMNPQRSTUVWXYZ";

    public static string Generate() => RandomNumberGenerator.GetString(Alphabet, User.FriendCodeLength);
}
