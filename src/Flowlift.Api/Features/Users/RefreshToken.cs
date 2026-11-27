using Flowlift.Api.Data;

namespace Flowlift.Api.Features.Users;

public sealed class RefreshToken : Entity
{
    public const int TokenHashMaxLength = 128;

    public Guid UserId { get; set; }

    public User User { get; set; } = null!;

    /// <summary>Empreinte du jeton : le jeton en clair n'est jamais stocké.</summary>
    public string TokenHash { get; set; } = string.Empty;

    public DateTimeOffset ExpiresAt { get; set; }

    public DateTimeOffset? RevokedAt { get; set; }

    /// <summary>Jeton émis lors de la rotation de celui-ci (détection de réutilisation).</summary>
    public Guid? ReplacedByTokenId { get; set; }
}
