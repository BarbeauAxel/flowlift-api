using Flowlift.Api.Data;

namespace Flowlift.Api.Features.Users;

public sealed class User : Entity
{
    public const int UsernameMaxLength = 32;
    public const int EmailMaxLength = 256;
    public const int FriendCodeLength = 10;
    public const int DefaultWeeklyGoal = 3;
    public const int TimeZoneMaxLength = 64;
    public const string DefaultTimeZone = "Europe/Paris";

    private string _email = string.Empty;

    /// <summary>Casse conservée pour l'affichage ; unicité insensible à la casse (index sur lower(username)).</summary>
    public string Username { get; set; } = string.Empty;

    /// <summary>Normalisé en minuscules à l'affectation (et vérifié par un CHECK en base).</summary>
    public string Email
    {
        get => _email;
        set => _email = value.Trim().ToLowerInvariant();
    }

    /// <summary>Null pour un compte Google seul.</summary>
    public string? PasswordHash { get; set; }

    public string? GoogleId { get; set; }

    public string FriendCode { get; set; } = string.Empty;

    public DateOnly? BirthDate { get; set; }

    /// <summary>Nombre de séances visées par semaine (1 à 7).</summary>
    public int WeeklyGoal { get; set; } = DefaultWeeklyGoal;

    /// <summary>Identifiant IANA du fuseau (« Europe/Paris ») : définit « aujourd'hui » et les semaines de l'utilisateur.</summary>
    public string TimeZone { get; set; } = DefaultTimeZone;

    public Guid? AvatarPictureId { get; set; }

    public Picture? AvatarPicture { get; set; }

    public List<Role> Roles { get; set; } = [];

    public List<RefreshToken> RefreshTokens { get; set; } = [];

    public List<Measurement> Measurements { get; set; } = [];
}
