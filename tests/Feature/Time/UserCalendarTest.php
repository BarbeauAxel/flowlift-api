<?php

use App\Models\User;
use App\Services\Time\UserCalendar;
use App\Services\Time\UserClock;
use Carbon\CarbonImmutable;

/*
| Calendrier de l'utilisateur (UserClock / UserCalendar, IUserClock en C#) : aujourd'hui, semaine lundi-dimanche,
| date locale d'un instant, selon users.time_zone et l'horloge figée. Pas de test dans la version C# : il servait
| à /workouts/next et aux séances.
*/

function calendarIn(string $timeZone, string $now): UserCalendar
{
    return new UserCalendar(new DateTimeZone($timeZone), CarbonImmutable::parse($now));
}

it('gives today in the time zone of the user', function () {
    $lateThursday = '2026-01-15T23:30:00Z'; // vendredi 0 h 30 à Paris, jeudi 18 h 30 à New York

    expect(calendarIn('Europe/Paris', $lateThursday)->today()->format('Y-m-d l'))->toBe('2026-01-16 Friday')
        ->and(calendarIn('America/New_York', $lateThursday)->today()->format('Y-m-d l'))->toBe('2026-01-15 Thursday')
        ->and(calendarIn('UTC', $lateThursday)->today()->format('Y-m-d'))->toBe('2026-01-15');
});

it('converts an instant into a local date', function () {
    $calendar = calendarIn('Europe/Paris', '2026-01-15T10:30:00Z');

    expect($calendar->toLocalDate(CarbonImmutable::parse('2026-01-14T23:15:00Z'))->format('Y-m-d'))->toBe('2026-01-15')
        ->and($calendar->toLocalDate(CarbonImmutable::parse('2026-01-14T22:59:59Z'))->format('Y-m-d'))->toBe('2026-01-14');
});

it('gives the UTC bounds of local days, daylight saving changes included', function () {
    $paris = calendarIn('Europe/Paris', '2026-03-29T12:00:00Z');
    [$start, $end] = $paris->range($paris->today(), $paris->today()); // jour du passage à l'heure d'été : 23 h

    $santiago = calendarIn('America/Santiago', '2026-09-06T12:00:00Z'); // minuit n'existe pas ce jour-là

    expect($start->toIso8601String())->toBe('2026-03-28T23:00:00+00:00')
        ->and($end->toIso8601String())->toBe('2026-03-29T22:00:00+00:00')
        ->and($santiago->startOf($santiago->today())->toIso8601String())->toBe('2026-09-06T04:00:00+00:00'); // 1 h, heure d'été
});

it('gives the monday-to-sunday week', function () {
    $calendar = calendarIn('Europe/Paris', '2026-01-15T10:30:00Z'); // jeudi
    [$start, $end] = $calendar->weekRange($calendar->today());

    expect($calendar->weekStart($calendar->today())->format('Y-m-d l'))->toBe('2026-01-12 Monday')
        ->and($calendar->weekStart(CarbonImmutable::parse('2026-01-18', 'Europe/Paris'))->format('Y-m-d'))->toBe('2026-01-12') // dimanche
        ->and($calendar->weekStart(CarbonImmutable::parse('2026-01-12', 'Europe/Paris'))->format('Y-m-d'))->toBe('2026-01-12') // lundi
        ->and($start->toIso8601String())->toBe('2026-01-11T23:00:00+00:00')
        ->and($end->toIso8601String())->toBe('2026-01-18T23:00:00+00:00');
});

it('reads the time zone once per request, from the account already loaded, and follows the frozen clock', function () {
    $user = User::factory()->create(['time_zone' => 'Asia/Tokyo']);
    $clock = app(UserClock::class);

    $queries = countQueries(fn () => $clock->calendar($user));
    $user->time_zone = 'America/New_York'; // changement pendant la requête : sans effet

    expect($queries)->toBe(0)
        ->and($clock->calendar($user))->toBe($clock->calendar($user))
        ->and($clock->calendar($user)->timeZone->getName())->toBe('Asia/Tokyo')
        ->and($clock->calendar($user)->today()->format('Y-m-d'))->toBe('2026-01-15') // 19 h 30 à Tokyo
        ->and(app(UserClock::class)->calendar($user))->toBe($clock->calendar($user)); // une fois par requête, même via une autre instance
});

it('builds a new calendar for each request and each user', function () {
    $paris = newUser();
    $tokyo = newUser();
    User::query()->whereKey($tokyo['id'])->update(['time_zone' => 'Asia/Tokyo']);
    $this->travelTo(CarbonImmutable::parse('2026-01-15T22:30:00Z')); // jeudi 23 h 30 à Paris, vendredi 7 h 30 à Tokyo
    $parisToken = accessTokenFor(User::query()->findOrFail($paris['id']));
    $tokyoToken = accessTokenFor(User::query()->findOrFail($tokyo['id']));

    $weekStart = fn (string $token): string => api('GET', '/sessions/week-summary', accessToken: $token)->assertOk()->json('weekStart');
    $first = $weekStart($parisToken);
    $this->travelTo(CarbonImmutable::parse('2026-01-18T23:30:00Z')); // lundi 0 h 30 à Paris : semaine suivante
    $parisToken = accessTokenFor(User::query()->findOrFail($paris['id']));
    $tokyoToken = accessTokenFor(User::query()->findOrFail($tokyo['id']));

    expect($first)->toBe('2026-01-12')
        ->and($weekStart($parisToken))->toBe('2026-01-19')
        ->and($weekStart($tokyoToken))->toBe('2026-01-19');
});

it('falls back to Europe/Paris for an unknown time zone', function () {
    expect(UserClock::timeZone('Romance Standard Time')->getName())->toBe('Europe/Paris')
        ->and(UserClock::timeZone(null)->getName())->toBe('Europe/Paris')
        ->and(UserClock::timeZone('America/New_York')->getName())->toBe('America/New_York');
});
