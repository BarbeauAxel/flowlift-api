using Flowlift.Api.Common.Auth;
using Flowlift.Api.Data;
using Flowlift.Api.Features.Users;
using Microsoft.EntityFrameworkCore;

namespace Flowlift.Api.Common.Time;

/// <summary>
/// Calendrier de l'utilisateur connecté : « aujourd'hui », semaine lundi-dimanche, conversion d'un instant UTC
/// en date locale, selon SON fuseau (users.time_zone) et le <see cref="TimeProvider"/>. Le serveur reste en UTC :
/// toute notion de jour passe par ici.
/// </summary>
public interface IUserClock
{
    /// <summary>Charge (une fois par requête) le fuseau de l'utilisateur connecté.</summary>
    Task<UserCalendar> GetCalendarAsync(CancellationToken cancellationToken = default);
}

public sealed class UserClock(FlowliftDbContext db, ICurrentUser currentUser, TimeProvider time) : IUserClock
{
    private UserCalendar? _calendar;

    public async Task<UserCalendar> GetCalendarAsync(CancellationToken cancellationToken = default)
    {
        if (_calendar is not null)
        {
            return _calendar;
        }

        var userId = currentUser.Id;
        var timeZoneId = await db.Users
            .Where(user => user.Id == userId)
            .Select(user => user.TimeZone)
            .SingleOrDefaultAsync(cancellationToken);
        return _calendar = new UserCalendar(TimeZones.FindOrDefault(timeZoneId), time.GetUtcNow());
    }
}

/// <summary>Calculs de dates dans un fuseau donné, à un instant donné (« maintenant »).</summary>
public sealed class UserCalendar(TimeZoneInfo timeZone, DateTimeOffset now)
{
    public TimeZoneInfo TimeZone { get; } = timeZone;

    public DateOnly Today => ToLocalDate(now);

    public DateOnly ToLocalDate(DateTimeOffset instant) =>
        DateOnly.FromDateTime(TimeZoneInfo.ConvertTime(instant, TimeZone).DateTime);

    /// <summary>Instant UTC du début (minuit local) de <paramref name="date"/>, changements d'heure compris.</summary>
    public DateTimeOffset StartOf(DateOnly date)
    {
        var local = date.ToDateTime(TimeOnly.MinValue);
        while (TimeZone.IsInvalidTime(local))
        {
            local = local.AddMinutes(30); // fuseaux où minuit n'existe pas le jour du passage à l'heure d'été
        }

        return new DateTimeOffset(local, TimeZone.GetUtcOffset(local)).ToUniversalTime();
    }

    /// <summary>[début, fin[ en UTC des jours locaux <paramref name="first"/> à <paramref name="last"/> inclus.</summary>
    public (DateTimeOffset Start, DateTimeOffset End) Range(DateOnly first, DateOnly last) =>
        (StartOf(first), StartOf(last.AddDays(1)));

    /// <summary>Lundi de la semaine qui contient <paramref name="date"/>.</summary>
    public static DateOnly WeekStart(DateOnly date) =>
        date.AddDays(-(((int)date.DayOfWeek + 6) % 7));

    /// <summary>Semaine lundi-dimanche qui contient <paramref name="date"/>, en UTC.</summary>
    public (DateTimeOffset Start, DateTimeOffset End) WeekRange(DateOnly date)
    {
        var monday = WeekStart(date);
        return Range(monday, monday.AddDays(6));
    }
}

public static class TimeZones
{
    /// <summary>
    /// Identifiant IANA reconnu (« Europe/Paris ») : les identifiants Windows (« Romance Standard Time ») sont
    /// refusés, même là où .NET sait les convertir.
    /// </summary>
    public static bool IsValidIanaId(string? id) =>
        !string.IsNullOrWhiteSpace(id)
        && id.Length <= User.TimeZoneMaxLength
        && (TimeZoneInfo.TryConvertIanaIdToWindowsId(id, out _) || id is "UTC" or "Etc/UTC")
        && TimeZoneInfo.TryFindSystemTimeZoneById(id, out _);

    public static TimeZoneInfo FindOrDefault(string? id) =>
        id is not null && TimeZoneInfo.TryFindSystemTimeZoneById(id, out var zone)
            ? zone
            : TimeZoneInfo.FindSystemTimeZoneById(User.DefaultTimeZone);
}
