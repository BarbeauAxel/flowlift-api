<?php

use App\Enums\DayOfWeek;
use App\Enums\MeasurementType;
use App\Enums\SetType;
use App\Enums\TagType;
use App\Models\Exercise;
use App\Models\ExerciseLike;
use App\Models\Measurement;
use App\Models\Metric;
use App\Models\Role;
use App\Models\SessionExercise;
use App\Models\Set;
use App\Models\SetValue;
use App\Models\Tag;
use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutExercise;
use App\Models\WorkoutSession;
use Database\Seeders\ReferenceData;
use Illuminate\Support\Facades\DB;

/*
| Modèles : valeurs stockées des enums, décimaux, valeurs par défaut, clés composées, relations.
*/

// Ajouté : les enums sont stockés en texte avec les noms exacts des enums C#.
it('stores enums as the exact C# names', function () {
    expect(array_column(MeasurementType::cases(), 'value'))->toBe(['Weight', 'Height'])
        ->and(array_column(TagType::cases(), 'value'))->toBe(['Muscle', 'Equipment', 'Other'])
        ->and(array_column(SetType::cases(), 'value'))->toBe(['Normal', 'Warmup', 'Drop', 'Failure'])
        ->and(array_column(DayOfWeek::cases(), 'value'))->toBe(['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']);

    $workout = Workout::factory()->create(['scheduled_day' => DayOfWeek::Monday]);
    $set = Set::factory()->create(['type' => SetType::Drop]);
    $measurement = Measurement::factory()->create(['type' => MeasurementType::Height]);

    expect(DB::table('workouts')->where('id', $workout->id)->value('scheduled_day'))->toBe('Monday')
        ->and(DB::table('sets')->where('id', $set->id)->value('type'))->toBe('Drop')
        ->and(DB::table('measurements')->where('id', $measurement->id)->value('type'))->toBe('Height')
        ->and($workout->fresh()?->scheduled_day)->toBe(DayOfWeek::Monday);
});

// Ajouté : valeurs par défaut de l'entité C# (aussi défauts SQL pour weekly_goal, time_zone, likes_count, type).
it('applies the C# entity defaults', function () {
    $user = new User;
    $exercise = new Exercise;
    $workout = new Workout;
    $set = new Set;

    expect($user->weekly_goal)->toBe(3)
        ->and($user->time_zone)->toBe('Europe/Paris')
        ->and($exercise->difficulty)->toBe(1)
        ->and($exercise->is_public)->toBeFalse()
        ->and($exercise->is_global)->toBeFalse()
        ->and($exercise->likes_count)->toBe(0)
        ->and($workout->likes_count)->toBe(0)
        ->and($set->type)->toBe(SetType::Normal);

    $id = Set::factory()->create()->id;
    DB::table('sets')->where('id', $id)->delete();
    DB::table('sets')->insert(['id' => $id, 'session_exercise_id' => SessionExercise::factory()->create()->id, 'order' => 0, 'created_at' => now(), 'updated_at' => now()]);
    expect(DB::table('sets')->where('id', $id)->value('type'))->toBe('Normal');
});

// Ajouté : décimaux exacts (numeric(6,2) et numeric(10,3)), jamais de flottant.
it('keeps decimal values exact with the column precision', function () {
    $measurement = Measurement::factory()->create(['value' => 80.5]);
    $value = SetValue::factory()->create(['value' => '102.25']);

    expect($measurement->fresh()?->value)->toBe('80.50')
        ->and(SetValue::query()->where(['set_id' => $value->set_id, 'metric_id' => $value->metric_id])->firstOrFail()->value)->toBe('102.250');
});

// Ajouté : les modèles à clé composée ciblent la bonne ligne (et non toutes celles de la première colonne).
it('updates and deletes composite-key rows one at a time', function () {
    $user = User::factory()->create();
    [$first, $second] = Exercise::factory()->public()->count(2)->create()->all();
    $like = ExerciseLike::factory()->create(['user_id' => $user->id, 'exercise_id' => $first->id]);
    ExerciseLike::factory()->create(['user_id' => $user->id, 'exercise_id' => $second->id, 'liked_at' => now()->subDay()]);

    $like->liked_at = now()->addHour();
    $like->save();
    $like->refresh();
    $like->delete();

    expect(ExerciseLike::query()->where('user_id', $user->id)->pluck('exercise_id')->all())->toBe([$second->id])
        ->and(ExerciseLike::query()->where('user_id', $user->id)->firstOrFail()->liked_at->toIso8601String())->toBe('2026-01-14T10:30:00+00:00');

    $set = Set::factory()->create();
    $weight = SetValue::factory()->create(['set_id' => $set->id, 'metric_id' => ReferenceData::METRIC_WEIGHT, 'value' => '50']);
    SetValue::factory()->create(['set_id' => $set->id, 'metric_id' => ReferenceData::METRIC_DURATION, 'value' => '30']);
    $weight->update(['value' => '55']);

    expect($set->values()->orderBy('metric_id')->pluck('value')->all())->toBe(['55.000', '30.000']);
});

// Ajouté : relations (N-N sur les tables de jointure, lignes ordonnées, rôles et permissions).
it('exposes the relations of the C# model', function () {
    $user = User::factory()->create();
    $user->roles()->attach(ReferenceData::ROLE_ADMIN);
    $workout = Workout::query()->with(['exercises.exercise', 'tags'])->findOrFail(ReferenceData::WORKOUT_CHEST_TRICEPS);
    $session = WorkoutSession::factory()->create(['user_id' => $user->id]);
    $second = SessionExercise::factory()->create(['workout_session_id' => $session->id, 'order' => 2]);
    $first = SessionExercise::factory()->create(['workout_session_id' => $session->id, 'order' => 1]);

    expect($user->roles()->firstOrFail()->permissions()->pluck('slug')->sort()->values()->all())
        ->toBe(['exercises.manage_global', 'tags.manage_global', 'workouts.manage_global'])
        ->and($workout->exercises->pluck('order')->all())->toBe([1, 2, 3, 4, 5, 6])
        ->and($workout->exercises->first()?->exercise->label)->toBe('Développé couché')
        ->and($workout->tags->pluck('label')->sort()->values()->all())->toBe(['Pectoraux', 'Triceps'])
        ->and($session->exercises()->pluck('id')->all())->toBe([$first->id, $second->id])
        ->and(Metric::query()->findOrFail(ReferenceData::METRIC_WEIGHT)->exercises()->count())->toBe(24)
        ->and(Tag::query()->findOrFail(ReferenceData::TAG_CARDIO)->exercises()->count())->toBe(2)
        ->and(Role::query()->findOrFail(ReferenceData::ROLE_ADMIN)->users()->pluck('users.id')->all())->toBe([$user->id])
        ->and(WorkoutExercise::query()->findOrFail(ReferenceData::line(1, 1))->workout()->firstOrFail()->id)->toBe(ReferenceData::WORKOUT_CHEST_TRICEPS);
});

// Ajouté : sérialisation JSON des dates comme la version C# (UTC, « +00:00 »), mot de passe jamais exposé.
it('serializes models with C# dates and without the password hash', function () {
    $user = User::factory()->create();

    expect($user->toArray())->not->toHaveKey('password_hash')
        ->and($user->toArray()['created_at'])->toBe('2026-01-15T10:30:00+00:00');
});
