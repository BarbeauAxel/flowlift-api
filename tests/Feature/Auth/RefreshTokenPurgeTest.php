<?php

use App\Actions\Auth\PurgeRefreshTokens;
use App\Models\RefreshToken;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;

/*
| Purge nocturne des refresh tokens (RefreshTokenPurgeTests en C#).
*/

function purgeToken(User $user, string $expiresAt, ?string $revokedAt = null): RefreshToken
{
    return RefreshToken::factory()->create([
        'user_id' => $user->id,
        'expires_at' => CarbonImmutable::parse($expiresAt),
        'revoked_at' => $revokedAt === null ? null : CarbonImmutable::parse($revokedAt),
    ]);
}

function purgeEvent(): Event
{
    Artisan::call('schedule:list'); // les tâches de withSchedule sont déclarées au démarrage d'Artisan
    $event = collect(app(Schedule::class)->events())->first(fn (Event $event): bool => $event->description === PurgeRefreshTokens::class);
    expect($event)->not->toBeNull();

    /** @var Event $event */
    return $event;
}

// Porté : Purge_deletes_tokens_expired_or_revoked_more_than_7_days_ago
it('deletes tokens expired or revoked more than 7 days ago', function () {
    $user = User::factory()->create();
    $now = now();
    $expiredLongAgo = purgeToken($user, $now->subDays(8));
    $expiredRecently = purgeToken($user, $now->subDays(2));
    $revokedLongAgo = purgeToken($user, $now->addDays(20), $now->subDays(8));
    $revokedRecently = purgeToken($user, $now->addDays(20), $now->subDays(2));
    $active = purgeToken($user, $now->addDays(10));

    expect(app(PurgeRefreshTokens::class)->handle())->toBe(2);

    expect(RefreshToken::query()->where('user_id', $user->id)->orderBy('id')->pluck('id')->all())
        ->toBe(collect([$expiredRecently->id, $revokedRecently->id, $active->id])->sort()->values()->all())
        ->and(RefreshToken::query()->whereKey([$expiredLongAgo->id, $revokedLongAgo->id])->exists())->toBeFalse();
});

// Porté : Next_run_is_at_3_am_utc (3 cas)
it('runs next at 3 am UTC from {0}', function (string $now, int $expectedSeconds) {
    $from = CarbonImmutable::parse($now);

    $next = CarbonImmutable::instance(purgeEvent()->nextRunDate($from));

    expect((int) $from->diffInSeconds($next))->toBe($expectedSeconds)
        ->and($next->utc()->format('H:i'))->toBe('03:00');
})->with([
    'une minute avant 3 h UTC' => ['2026-01-16T02:59:00Z', 60],
    'pile 3 h : la nuit suivante' => ['2026-01-16T03:00:00Z', 86_400],
    '9 h UTC : 18 h plus tard' => ['2026-01-16T10:00:00+01:00', 64_800],
]);

// Porté : Background_service_purges_at_3_am_using_the_time_provider (ici : le planificateur, horloge de l'application)
it('purges at 3 am through the scheduler, with the application clock', function () {
    $user = User::factory()->create();
    $stale = purgeToken($user, now()->addDays(20), '2026-01-01T00:00:00Z');

    $this->travelTo(CarbonImmutable::parse('2026-01-16T02:59:00Z'));
    $this->artisan('schedule:run')->assertSuccessful();
    expect(RefreshToken::query()->whereKey($stale->id)->exists())->toBeTrue(); // 2 h 59 : rien

    $this->travelTo(CarbonImmutable::parse('2026-01-16T03:00:00Z'));
    $this->artisan('schedule:run')->assertSuccessful();
    expect(RefreshToken::query()->whereKey($stale->id)->exists())->toBeFalse();
});

// Ajouté (règle sans test) : drapeau flowlift.refresh_token_purge.enabled (RefreshTokenPurge:Enabled).
it('does not purge when the purge is disabled', function () {
    config(['flowlift.refresh_token_purge.enabled' => false]);
    $stale = purgeToken(User::factory()->create(), now()->addDays(20), '2026-01-01T00:00:00Z');

    $this->travelTo(CarbonImmutable::parse('2026-01-16T03:00:00Z'));
    $this->artisan('schedule:run')->assertSuccessful();

    expect(RefreshToken::query()->whereKey($stale->id)->exists())->toBeTrue();
});

// Ajouté : purge manuelle (php artisan auth:purge-refresh-tokens).
it('can be run manually', function () {
    purgeToken(User::factory()->create(), now()->subDays(8));

    $this->artisan('auth:purge-refresh-tokens')->expectsOutput('1 refresh token(s) supprimé(s).')->assertSuccessful();
});
