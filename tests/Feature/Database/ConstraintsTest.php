<?php

use App\Enums\TagType;
use App\Models\Exercise;
use App\Models\Measurement;
use App\Models\Metric;
use App\Models\Permission;
use App\Models\Picture;
use App\Models\RefreshToken;
use App\Models\Role;
use App\Models\SessionExercise;
use App\Models\Set;
use App\Models\Tag;
use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutExercise;
use App\Models\WorkoutSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
| Contraintes de la base : unicité, CHECK, NULLS NOT DISTINCT (ConstraintTests en C#), et parité des noms
| de contraintes et d'index avec docs/sql/schema-csharp.sql.
*/

const UNIQUE_VIOLATION = '23505';
const CHECK_VIOLATION = '23514';

// Porté : Email_is_stored_lowercase_and_unique_regardless_of_case
it('stores the email trimmed and lowercase, unique regardless of case', function () {
    $suffix = Str::lower(Str::random(10));
    $first = User::factory()->create(['email' => "  Alice.{$suffix}@Example.COM "]);
    expect($first->email)->toBe("alice.{$suffix}@example.com");

    assertViolates(fn () => User::factory()->create(['email' => "ALICE.{$suffix}@example.com"]), UNIQUE_VIOLATION, 'ix_users_email');
});

// Porté : Email_check_rejects_uppercase_written_outside_the_entity
it('rejects an uppercase email written outside the model', function () {
    $user = User::factory()->create();

    // Contournement du mutateur : le CHECK en base reste le dernier rempart.
    assertViolates(fn () => DB::update('UPDATE users SET email = upper(email) WHERE id = ?', [$user->id]), CHECK_VIOLATION, 'ck_users_email_lowercase');
});

// Porté : Username_is_unique_regardless_of_case
it('keeps usernames unique regardless of case', function () {
    $username = 'Bob_'.Str::random(10);
    User::factory()->create(['username' => $username]);

    assertViolates(fn () => User::factory()->create(['username' => Str::upper($username)]), UNIQUE_VIOLATION, 'ix_users_username_lower');
});

// Porté : Picture_cannot_belong_to_both_an_exercise_and_a_session
it('refuses a picture owned by both an exercise and a session', function () {
    $user = User::factory()->create();
    $exercise = Exercise::factory()->for($user, 'createdBy')->create();
    $session = WorkoutSession::factory()->for($user)->create();

    assertViolates(fn () => Picture::factory()->create(['exercise_id' => $exercise->id, 'workout_session_id' => $session->id]), CHECK_VIOLATION, 'ck_pictures_single_owner');
});

// Porté : Picture_may_belong_to_neither_for_an_avatar
it('accepts a picture owned by neither, for an avatar', function () {
    $picture = Picture::factory()->create(['path' => 'avatars/a.jpg']);
    $user = User::factory()->create(['avatar_picture_id' => $picture->id]);

    expect($user->fresh()?->avatar_picture_id)->toBe($picture->id)
        ->and($user->avatarPicture()->first()?->path)->toBe('avatars/a.jpg');
});

// Porté : Session_cannot_end_before_it_started
it('refuses a session that ends before it started', function () {
    assertViolates(fn () => WorkoutSession::factory()->create(['started_at' => now(), 'ended_at' => now()->subMinute()]), CHECK_VIOLATION, 'ck_workout_sessions_ended_after_started');
});

// Porté : Global_tag_labels_are_unique_regardless_of_case_including_nulls
it('keeps global tag labels unique regardless of case, NULL owner included', function () {
    // NULLS NOT DISTINCT : deux libellés globaux (created_by_user_id NULL) identiques sont refusés.
    $label = 'Global '.Str::random(10);
    Tag::factory()->create(['label' => $label, 'type' => TagType::Other]);

    assertViolates(fn () => Tag::factory()->create(['label' => Str::upper($label), 'type' => TagType::Other]), UNIQUE_VIOLATION, 'ix_tags_created_by_user_id_label_lower');
});

// Porté : Different_users_may_reuse_the_same_tag_label
it('lets different users reuse the same tag label', function () {
    $alice = User::factory()->create();
    $bob = User::factory()->create();

    Tag::factory()->create(['label' => 'Haltères', 'type' => TagType::Equipment, 'created_by_user_id' => $alice->id]);
    Tag::factory()->create(['label' => 'haltères', 'type' => TagType::Equipment, 'created_by_user_id' => $bob->id]);

    expect(Tag::query()->whereRaw('lower(label) = ?', ['haltères'])->count())->toBe(2);
});

// Ajouté : un même utilisateur ne peut pas avoir deux libellés identiques à la casse près.
it('refuses the same tag label twice for one user', function () {
    $user = User::factory()->create();
    Tag::factory()->create(['label' => 'Élastique', 'created_by_user_id' => $user->id]);

    assertViolates(fn () => Tag::factory()->create(['label' => 'élastique', 'created_by_user_id' => $user->id]), UNIQUE_VIOLATION, 'ix_tags_created_by_user_id_label_lower');
});

// Ajouté : toutes les autres contraintes d'unicité.
it('enforces unique column {1}', function (string $constraint, Closure $duplicate) {
    assertViolates($duplicate, UNIQUE_VIOLATION, $constraint);
})->with([
    'friend code' => ['ix_users_friend_code', function () {
        $user = User::factory()->create();
        User::factory()->create(['friend_code' => $user->friend_code]);
    }],
    'Google id' => ['ix_users_google_id', function () {
        $user = User::factory()->google()->create();
        User::factory()->create(['google_id' => $user->google_id]);
    }],
    'avatar picture' => ['ix_users_avatar_picture_id', function () {
        $picture = Picture::factory()->create();
        User::factory()->count(2)->create(['avatar_picture_id' => $picture->id]);
    }],
    'exercise image' => ['ix_exercises_image_picture_id', function () {
        $picture = Picture::factory()->create();
        Exercise::factory()->count(2)->create(['image_picture_id' => $picture->id]);
    }],
    'refresh token hash' => ['ix_refresh_tokens_token_hash', fn () => RefreshToken::factory()->count(2)->create(['token_hash' => 'same'])],
    'metric key' => ['ix_metrics_key', fn () => Metric::factory()->create(['key' => 'weight'])],
    'permission slug' => ['ix_permissions_slug', fn () => Permission::factory()->create(['slug' => 'exercises.manage_global'])],
    'role name' => ['ix_roles_name', fn () => Role::factory()->create(['name' => 'admin'])],
    'exercise like' => ['pk_exercise_likes', function () {
        $user = User::factory()->create();
        $exercise = Exercise::factory()->public()->create();
        DB::table('exercise_likes')->insert(array_fill(0, 2, ['user_id' => $user->id, 'exercise_id' => $exercise->id, 'liked_at' => now()]));
    }],
]);

// Ajouté : chaque contrainte CHECK du schéma C# (hors celles déjà testées ci-dessus), violée par un UPDATE SQL.
it('enforces check constraint {1}', function (string $constraint, Closure $violate) {
    assertViolates($violate, CHECK_VIOLATION, $constraint);
})->with([
    'exercise difficulty below 1' => ['ck_exercises_difficulty_range', fn () => Exercise::factory()->create(['difficulty' => 0])],
    'exercise difficulty above 5' => ['ck_exercises_difficulty_range', fn () => Exercise::factory()->create(['difficulty' => 6])],
    'global but private exercise' => ['ck_exercises_global_is_public', fn () => Exercise::factory()->create(['is_global' => true, 'is_public' => false])],
    'negative exercise likes' => ['ck_exercises_likes_count_positive', fn () => DB::table('exercises')->where('id', Exercise::factory()->create()->id)->update(['likes_count' => -1])],
    'zero measurement' => ['ck_measurements_value_positive', fn () => Measurement::factory()->create(['value' => '0'])],
    'negative session exercise order' => ['ck_session_exercises_order_positive', fn () => SessionExercise::factory()->create(['order' => -1])],
    'negative set order' => ['ck_sets_order_positive', fn () => Set::factory()->create(['order' => -1])],
    'negative reps' => ['ck_sets_reps_positive', fn () => Set::factory()->create(['reps' => -1])],
    'short friend code' => ['ck_users_friend_code_length', fn () => User::factory()->create(['friend_code' => 'ABC'])],
    'user without credential' => ['ck_users_has_credential', fn () => User::factory()->create(['password_hash' => null, 'google_id' => null])],
    'weekly goal 0' => ['ck_users_weekly_goal_range', fn () => User::factory()->create(['weekly_goal' => 0])],
    'weekly goal 8' => ['ck_users_weekly_goal_range', fn () => User::factory()->create(['weekly_goal' => 8])],
    'negative line order' => ['ck_workout_exercises_order_positive', fn () => WorkoutExercise::factory()->create(['order' => -1])],
    'negative rest time' => ['ck_workout_exercises_rest_time_positive', fn () => WorkoutExercise::factory()->create(['rest_time_seconds' => -1])],
    'zero target reps' => ['ck_workout_exercises_target_reps_positive', fn () => WorkoutExercise::factory()->create(['target_reps' => 0])],
    'zero target sets' => ['ck_workout_exercises_target_sets_positive', fn () => WorkoutExercise::factory()->create(['target_sets' => 0])],
    'global but private workout' => ['ck_workouts_global_is_public', fn () => Workout::factory()->create(['is_global' => true, 'is_public' => false])],
    'negative workout likes' => ['ck_workouts_likes_count_positive', fn () => DB::table('workouts')->where('id', Workout::factory()->create()->id)->update(['likes_count' => -1])],
    'workout forked from itself' => ['ck_workouts_not_forked_from_itself', function () {
        $workout = Workout::factory()->create();
        $workout->update(['forked_from_workout_id' => $workout->id]);
    }],
]);

// Ajouté : les bornes acceptées par les CHECK (0 répétition, repos de 0 s, difficulté 1 et 5, objectif 1 et 7).
it('accepts the boundary values of the check constraints', function () {
    Exercise::factory()->create(['difficulty' => 1]);
    Exercise::factory()->create(['difficulty' => 5]);
    User::factory()->create(['weekly_goal' => 1]);
    User::factory()->create(['weekly_goal' => 7]);
    Set::factory()->create(['order' => 0, 'reps' => 0]);
    WorkoutExercise::factory()->create(['order' => 0, 'rest_time_seconds' => 0, 'target_sets' => 1, 'target_reps' => 1]);
    WorkoutExercise::factory()->create(['target_sets' => null, 'target_reps' => null, 'rest_time_seconds' => null]);
    User::factory()->google()->create(['password_hash' => null]);
    Measurement::factory()->create(['value' => '0.01']);

    expect(true)->toBeTrue();
});

// Porté (adapté) : Model_has_no_changes_missing_from_migrations. En C#, le modèle EF ne doit rien avoir de plus
// que les migrations ; ici, aucune migration n'est en attente et chaque contrainte et index du schéma C# existe
// sous le même nom (le contrôle complet est scripts/schema-diff.sh, en CI).
it('has every constraint and index of the C# schema, with no pending migration', function () {
    $this->artisan('migrate:status', ['--pending' => true])->expectsOutputToContain('No pending migrations')->assertSuccessful();

    $schema = (string) file_get_contents(base_path('docs/sql/schema-csharp.sql'));
    preg_match_all('/ADD CONSTRAINT (\w+)|CONSTRAINT (ck_\w+) CHECK|CREATE (?:UNIQUE )?INDEX (\w+)/', $schema, $matches);
    $expected = array_values(array_filter(array_unique(array_merge($matches[1], $matches[2], $matches[3])), fn (string $name): bool => $name !== '' && $name !== 'pk___ef_migrations_history'));

    $actual = array_merge(
        DB::table('pg_constraint')->join('pg_namespace', 'pg_namespace.oid', '=', 'connamespace')->where('nspname', 'public')->pluck('conname')->all(),
        DB::table('pg_indexes')->where('schemaname', 'public')->pluck('indexname')->all(),
    );

    expect(count($expected))->toBeGreaterThan(100)
        ->and(array_values(array_diff($expected, $actual)))->toBe([]);
});
