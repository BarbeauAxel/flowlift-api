<?php

use App\Models\Measurement;
use Illuminate\Testing\TestResponse;

/*
| Mesures corporelles /me/measurements (MeasurementTests en C#).
*/

/**
 * @param  array<string, mixed>  $body
 */
function postMeasurement(array $body, string $accessToken): TestResponse
{
    return api('POST', '/me/measurements', $body, $accessToken);
}

// Porté : Create_defaults_measured_at_to_now
it('defaults measuredAt to now', function () {
    $auth = registerUser();

    $response = postMeasurement(['type' => 'Height', 'value' => 181.5], $auth['accessToken'])->assertCreated();

    expect($response->headers->get('Location'))->toBe('/me/measurements?type=Height')
        ->and($response->json('type'))->toBe('Height')
        ->and($response->json('value'))->toBe(181.5)
        ->and($response->json('measuredAt'))->toBe('2026-01-15T10:30:00+00:00')
        ->and(array_keys($response->json()))->toBe(['id', 'type', 'value', 'measuredAt']);
});

// Porté : Date_with_offset_is_stored_in_utc
it('stores a date with an offset in UTC', function () {
    $auth = registerUser();

    $created = postMeasurement(['type' => 'Weight', 'value' => 80, 'measuredAt' => '2026-01-10T18:00:00+01:00'], $auth['accessToken'])->assertCreated()->json();

    expect($created['measuredAt'])->toBe('2026-01-10T17:00:00+00:00')
        ->and(Measurement::query()->findOrFail($created['id'])->measured_at->toIso8601String())->toBe('2026-01-10T17:00:00+00:00');
});

// Porté : Out_of_bounds_value_returns_400 (5 cas)
it('rejects the out-of-bounds {0} value {1}', function (string $type, float|int $value) {
    $auth = registerUser();

    expect(assertProblem(postMeasurement(['type' => $type, 'value' => $value], $auth['accessToken']), 400)['errors'])->toHaveKey('value');
})->with([
    ['Weight', 19.99],
    ['Weight', 400.01],
    ['Height', 49],
    ['Height', 261],
    '2 décimales maximum (numeric(6,2))' => ['Weight', 80.123],
]);

// Ajouté : message des bornes, comme en C#.
it('explains the bounds with their unit', function () {
    $auth = registerUser();

    expect(assertProblem(postMeasurement(['type' => 'Height', 'value' => 261], $auth['accessToken']), 400)['errors']['value'])
        ->toBe(['La valeur doit être comprise entre 50 et 260 cm.']);
});

// Porté : Bound_values_are_accepted (4 cas)
it('accepts the bound {0} value {1}', function (string $type, int $value) {
    $auth = registerUser();

    expect(postMeasurement(['type' => $type, 'value' => $value], $auth['accessToken'])->assertCreated()->json('value'))->toBe($value);
})->with([['Weight', 20], ['Weight', 400], ['Height', 50], ['Height', 260]]);

// Porté : Future_date_is_refused
it('refuses a future date', function () {
    $auth = registerUser();

    expect(assertProblem(postMeasurement(['type' => 'Weight', 'value' => 80, 'measuredAt' => now()->addDay()->toIso8601String()], $auth['accessToken']), 400)['errors'])
        ->toHaveKey('measuredAt');
});

// Ajouté (règle sans test) : tolérance de 5 minutes sur une date future (horloge du téléphone en avance).
it('tolerates a date up to 5 minutes in the future', function () {
    $auth = registerUser();

    postMeasurement(['type' => 'Weight', 'value' => 80, 'measuredAt' => now()->addMinutes(5)->toIso8601String()], $auth['accessToken'])->assertCreated();
    expect(assertProblem(postMeasurement(['type' => 'Weight', 'value' => 80, 'measuredAt' => now()->addMinutes(5)->addSecond()->toIso8601String()], $auth['accessToken']), 400)['errors'])
        ->toHaveKey('measuredAt');
});

// Ajouté : validation du corps (type inconnu, valeur en texte, date illisible).
it('validates the type, the value and the date', function () {
    $this->withoutContractRequestChecks(); // tolérance testée, hors contrat : type en entier
    $auth = registerUser();

    expect(assertProblem(postMeasurement(['type' => 'Poids', 'value' => 80], $auth['accessToken']), 400)['errors'])->toHaveKey('type')
        ->and(assertProblem(postMeasurement(['value' => 80], $auth['accessToken']), 400)['errors'])->toHaveKey('type')
        ->and(assertProblem(postMeasurement(['type' => 'Weight', 'value' => '80'], $auth['accessToken']), 400)['errors'])->toHaveKey('value')
        ->and(assertProblem(postMeasurement(['type' => 'Weight'], $auth['accessToken']), 400)['errors'])->toHaveKey('value')
        ->and(assertProblem(postMeasurement(['type' => 'Weight', 'value' => 80, 'measuredAt' => 'tomorrow'], $auth['accessToken']), 400)['errors'])->toHaveKey('measuredAt');
    expect(postMeasurement(['type' => 1, 'value' => 180], $auth['accessToken'])->assertCreated()->json('type'))->toBe('Height');
});

// Porté : List_is_filtered_by_type_and_dates_and_sorted_ascending
it('lists by type and dates, sorted ascending', function () {
    $auth = registerUser();
    $day = now()->subDays(10);
    foreach ([[5, 78], [1, 80], [8, 77], [3, 79]] as [$offset, $value]) {
        postMeasurement(['type' => 'Weight', 'value' => $value, 'measuredAt' => $day->addDays($offset)->toIso8601String()], $auth['accessToken'])->assertCreated();
    }
    postMeasurement(['type' => 'Height', 'value' => 180, 'measuredAt' => $day->addDays(4)->toIso8601String()], $auth['accessToken'])->assertCreated();

    $all = api('GET', '/me/measurements?type=Weight', accessToken: $auth['accessToken'])->assertOk()->json();
    $from = rawurlencode($day->addDays(2)->setTimezone('+01:00')->format('Y-m-d\TH:i:sP'));
    $to = rawurlencode($day->addDays(5)->toIso8601String());
    $window = api('GET', "/me/measurements?type=Weight&from={$from}&to={$to}", accessToken: $auth['accessToken'])->assertOk()->json();

    expect(array_column($all, 'value'))->toBe([80, 79, 78, 77])
        ->and(array_unique(array_column($all, 'type')))->toBe(['Weight'])
        ->and(array_column($window, 'value'))->toBe([79, 78]);
});

// Ajouté : to antérieur à from → 400 ; type entier accepté.
it('rejects a to before from and accepts an integer type', function () {
    $this->withoutContractRequestChecks(); // tolérance testée, hors contrat : type en entier
    $auth = registerUser();
    postMeasurement(['type' => 'Height', 'value' => 180], $auth['accessToken'])->assertCreated();

    expect(assertProblem(api('GET', '/me/measurements?type=Weight&from=2026-01-10T00:00:00Z&to=2026-01-09T00:00:00Z', accessToken: $auth['accessToken']), 400)['errors'])->toHaveKey('to')
        ->and(api('GET', '/me/measurements?type=1', accessToken: $auth['accessToken'])->assertOk()->json('0.value'))->toBe(180);
});

// Porté : List_without_valid_type_returns_400 (2 cas)
it('returns 400 for {0} without a valid type', function (string $url) {
    $auth = registerUser();

    assertProblem(api('GET', $url, accessToken: $auth['accessToken']), 400);
})->with(['/me/measurements', '/me/measurements?type=Poids']);

// Porté : Deleting_own_measurement_returns_204_and_someone_elses_returns_404
it('deletes its own measurement and returns 404 for someone else\'s', function () {
    $auth = registerUser();
    $other = registerUser();
    $mine = postMeasurement(['type' => 'Weight', 'value' => 80], $auth['accessToken'])->json();
    $theirs = postMeasurement(['type' => 'Weight', 'value' => 70], $other['accessToken'])->json();

    $problem = assertProblem(api('DELETE', "/me/measurements/{$theirs['id']}", accessToken: $auth['accessToken']), 404, 'measurement_not_found');
    api('DELETE', "/me/measurements/{$mine['id']}", accessToken: $auth['accessToken'])->assertNoContent();

    expect($problem['detail'])->toBe('Mesure introuvable.')
        ->and(Measurement::query()->whereKey($theirs['id'])->exists())->toBeTrue()
        ->and(Measurement::query()->whereKey($mine['id'])->exists())->toBeFalse();
    assertProblem(api('DELETE', '/me/measurements/'.str()->uuid7(), accessToken: $auth['accessToken']), 404, 'measurement_not_found');
});
