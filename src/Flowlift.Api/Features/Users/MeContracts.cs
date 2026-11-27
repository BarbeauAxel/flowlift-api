using System.Text.Json.Serialization;
using Flowlift.Api.Features.Auth;
using FluentValidation;

namespace Flowlift.Api.Features.Users;

public sealed record MeResponse(
    Guid Id,
    string Username,
    string Email,
    DateOnly? BirthDate,
    int WeeklyGoal,
    string TimeZone,
    string FriendCode,
    string? AvatarUrl,
    bool HasPassword,
    bool GoogleLinked,
    IReadOnlyList<string> Roles,
    DateTimeOffset CreatedAt,
    MeasurementResponse? LatestWeight,
    MeasurementResponse? LatestHeight);

public sealed record MeasurementResponse(Guid Id, MeasurementType Type, decimal Value, DateTimeOffset MeasuredAt);

public sealed record MeStatsResponse(int SessionsCount, long TotalDurationSeconds, decimal TotalVolumeKg);

public sealed record AvatarResponse(string AvatarUrl);

/// <summary>
/// PATCH /me : seuls les champs présents dans le JSON sont modifiés. System.Text.Json n'appelle le setter que
/// pour les propriétés présentes, ce qui distingue « absent » de « null » (birthDate: null efface la date).
/// </summary>
public sealed class UpdateMeRequest
{
    private string? _username;
    private DateOnly? _birthDate;
    private int? _weeklyGoal;
    private string? _timeZone;

    public string? Username
    {
        get => _username;
        set => (_username, HasUsername) = (value, true);
    }

    public DateOnly? BirthDate
    {
        get => _birthDate;
        set => (_birthDate, HasBirthDate) = (value, true);
    }

    public int? WeeklyGoal
    {
        get => _weeklyGoal;
        set => (_weeklyGoal, HasWeeklyGoal) = (value, true);
    }

    /// <summary>Identifiant IANA (« Europe/Paris ») ; 400 invalid_time_zone s'il est inconnu.</summary>
    public string? TimeZone
    {
        get => _timeZone;
        set => (_timeZone, HasTimeZone) = (value, true);
    }

    [JsonIgnore]
    public bool HasUsername { get; private set; }

    [JsonIgnore]
    public bool HasTimeZone { get; private set; }

    [JsonIgnore]
    public bool HasBirthDate { get; private set; }

    [JsonIgnore]
    public bool HasWeeklyGoal { get; private set; }
}

public sealed record ChangePasswordRequest(string? CurrentPassword, string NewPassword);

public sealed record DeleteAccountRequest(string? Password);

public sealed record CreateMeasurementRequest(MeasurementType? Type, decimal? Value, DateTimeOffset? MeasuredAt);

public sealed record MeasurementQuery(MeasurementType? Type, DateTimeOffset? From, DateTimeOffset? To);

public static class MeRules
{
    public static readonly DateOnly MinBirthDate = new(1900, 1, 1);

    /// <summary>Tolérance pour l'horloge du téléphone, un peu en avance sur celle du serveur.</summary>
    public static readonly TimeSpan FutureTolerance = TimeSpan.FromMinutes(5);

    public static (decimal Min, decimal Max, string Unit) Bounds(MeasurementType type) => type switch
    {
        MeasurementType.Weight => (20m, 400m, "kg"),
        MeasurementType.Height => (50m, 260m, "cm"),
        _ => throw new ArgumentOutOfRangeException(nameof(type), type, null),
    };
}

public sealed class UpdateMeRequestValidator : AbstractValidator<UpdateMeRequest>
{
    public UpdateMeRequestValidator(TimeProvider time)
    {
        RuleFor(request => request.Username).ValidUsername().When(request => request.HasUsername);

        RuleFor(request => request.WeeklyGoal)
            .NotNull()
            .InclusiveBetween(1, 7)
            .When(request => request.HasWeeklyGoal);

        RuleFor(request => request.BirthDate)
            .GreaterThanOrEqualTo(MeRules.MinBirthDate)
            .WithMessage("La date de naissance doit être postérieure au 1er janvier 1900.")
            .Must(date => date <= DateOnly.FromDateTime(time.GetUtcNow().UtcDateTime))
            .WithMessage("La date de naissance ne peut pas être dans le futur.")
            .When(request => request.HasBirthDate && request.BirthDate is not null);
    }
}

public sealed class ChangePasswordRequestValidator : AbstractValidator<ChangePasswordRequest>
{
    public ChangePasswordRequestValidator()
    {
        RuleFor(request => request.CurrentPassword).MaximumLength(AuthRules.PasswordMaxLength);
        RuleFor(request => request.NewPassword).ValidPassword();
    }
}

public sealed class CreateMeasurementRequestValidator : AbstractValidator<CreateMeasurementRequest>
{
    public CreateMeasurementRequestValidator(TimeProvider time)
    {
        RuleFor(request => request.Type).NotNull().IsInEnum();
        RuleFor(request => request.Value).NotNull().PrecisionScale(6, 2, ignoreTrailingZeros: true);

        RuleFor(request => request.Value)
            .Must((request, value) => IsWithinBounds(request.Type!.Value, value!.Value))
            .WithMessage(request =>
            {
                var (min, max, unit) = MeRules.Bounds(request.Type!.Value);
                return $"La valeur doit être comprise entre {min} et {max} {unit}.";
            })
            .When(request => request.Type is { } type && Enum.IsDefined(type) && request.Value is not null);

        RuleFor(request => request.MeasuredAt)
            .Must(measuredAt => measuredAt <= time.GetUtcNow() + MeRules.FutureTolerance)
            .WithMessage("La date de mesure ne peut pas être dans le futur.")
            .When(request => request.MeasuredAt is not null);
    }

    private static bool IsWithinBounds(MeasurementType type, decimal value)
    {
        var (min, max, _) = MeRules.Bounds(type);
        return value >= min && value <= max;
    }
}

public sealed class MeasurementQueryValidator : AbstractValidator<MeasurementQuery>
{
    public MeasurementQueryValidator()
    {
        RuleFor(query => query.Type).NotNull().IsInEnum();
        RuleFor(query => query.To)
            .GreaterThanOrEqualTo(query => query.From)
            .When(query => query.From is not null && query.To is not null);
    }
}
