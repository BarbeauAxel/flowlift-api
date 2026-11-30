<?php

use App\Enums\TagType;
use App\Models\Exercise;
use App\Models\SessionExercise;
use App\Models\Tag;
use App\Models\Workout;
use App\Models\WorkoutSession;
use Database\Seeders\ReferenceData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
| Libellés et métriques (TagTests en C#).
*/

/** @return list<array{id: string, label: string, type: string, isGlobal: bool}> */
function listTags(string $token, string $queryString = ''): array
{
    /** @var list<array{id: string, label: string, type: string, isGlobal: bool}> */
    return api('GET', '/tags'.($queryString === '' ? '' : "?{$queryString}"), accessToken: $token)->assertOk()->json();
}

// Porté : List_contains_global_and_my_tags_sorted_by_type_then_label
it('lists the global tags and mine, sorted by type then label', function () {
    $me = newUser();
    $other = newUser();
    $token = uniqueSuffix();
    createTag($me['token'], "Zèbre {$token}", 'Equipment');
    createTag($me['token'], "Barre {$token}", 'Equipment');
    createTag($me['token'], "Autre {$token}", 'Other');
    createTag($other['token'], "Secret {$token}", 'Other');

    $tags = listTags($me['token']);

    expect(collect($tags)->firstWhere('id', ReferenceData::TAG_CHEST))->toBe(['id' => ReferenceData::TAG_CHEST, 'label' => 'Pectoraux', 'type' => 'Muscle', 'isGlobal' => true])
        ->and(array_filter($tags, fn (array $tag): bool => str_starts_with($tag['label'], 'Secret')))->toBe([]);
    $order = ['Muscle' => 0, 'Equipment' => 1, 'Other' => 2];
    $ranks = array_map(fn (array $tag): int => $order[$tag['type']], $tags);
    $sorted = $ranks;
    sort($sorted);
    expect($ranks)->toBe($sorted) // Muscle, Equipment, Other (ordre de l'énumération, pas alphabétique)
        ->and(array_values(array_column(array_filter($tags, fn (array $tag): bool => str_ends_with($tag['label'], $token)), 'label')))
        ->toBe(["Barre {$token}", "Zèbre {$token}", "Autre {$token}"]);

    $filtered = listTags($me['token'], 'type=Equipment');
    expect(array_unique(array_column($filtered, 'type')))->toBe(['Equipment'])
        ->and(array_column($filtered, 'label'))->toBe(["Barre {$token}", "Zèbre {$token}"]);
});

// Ajouté (règle sans test) : filtre type donné en entier ; valeur inconnue → 400.
it('filters by a type given as an integer and refuses an unknown type', function () {
    $this->withoutContractRequestChecks(); // tolérance testée, hors contrat : type en entier
    $me = newUser();
    createTag($me['token'], 'Haltère '.uniqueSuffix(), 'Equipment');

    expect(array_unique(array_column(listTags($me['token'], 'type=1'), 'type')))->toBe(['Equipment'])
        ->and(array_unique(array_column(listTags($me['token'], 'type=0'), 'type')))->toBe(['Muscle']);
    assertProblem(api('GET', '/tags?type=Poids', accessToken: $me['token']), 400);
    assertProblem(api('GET', '/tags?type=3', accessToken: $me['token']), 400);
});

// Porté : Duplicate_of_a_global_tag_ignoring_case_returns_409 (2 cas)
it('returns 409 for a duplicate of a global tag ignoring case ({0})', function (string $label) {
    $me = newUser();

    $problem = assertProblem(api('POST', '/tags', ['label' => $label, 'type' => 'Muscle'], $me['token']), 409, 'tag_exists');

    expect($problem['detail'])->toBe('Ce libellé existe déjà.');
})->with(['PECTORAUX', 'pectoraux ']);

// Porté : Duplicate_of_my_own_tag_returns_409_but_another_user_may_use_the_label
it('refuses a duplicate of my own tag but lets another user use the label', function () {
    $me = newUser();
    $other = newUser();
    $label = 'Kettlebell '.uniqueSuffix();
    createTag($me['token'], $label, 'Equipment');

    assertProblem(api('POST', '/tags', ['label' => mb_strtoupper($label), 'type' => 'Equipment'], $me['token']), 409, 'tag_exists');
    api('POST', '/tags', ['label' => $label, 'type' => 'Equipment'], $other['token'])->assertCreated();
});

// Porté : Global_tag_requires_the_permission
it('requires the permission for a global tag', function () {
    $user = newUser();
    $admin = newUser(admin: true);
    $label = 'Officiel '.uniqueSuffix();

    $denied = assertProblem(api('POST', '/tags', ['label' => $label, 'type' => 'Other', 'isGlobal' => true], $user['token']), 403, 'global_forbidden');
    $created = api('POST', '/tags', ['label' => $label, 'type' => 'Other', 'isGlobal' => true], $admin['token'])->assertCreated();
    $patch = assertProblem(api('PATCH', '/tags/'.ReferenceData::TAG_CHEST, ['label' => 'Torse'], $user['token']), 403, 'global_forbidden');
    assertProblem(api('DELETE', '/tags/'.ReferenceData::TAG_CHEST, accessToken: $user['token']), 403, 'global_forbidden');

    expect($denied['detail'])->toBe('Seul un administrateur peut créer un libellé global.')
        ->and($patch['detail'])->toBe('Seul un administrateur peut modifier un libellé global.')
        ->and($created->json('isGlobal'))->toBeTrue()
        ->and(Tag::query()->findOrFail($created->json('id'))->created_by_user_id)->toBeNull();
});

// Ajouté : création 201, Location, libellé enregistré sans les blancs, type lu sans tenir compte de la casse.
it('creates a tag with its location, trimmed, with a case-insensitive or integer type', function () {
    $this->withoutContractRequestChecks(); // tolérance testée, hors contrat : type sans tenir compte de la casse
    $me = newUser();

    $response = api('POST', '/tags', ['label' => "  Sangle {$me['id']}  ", 'type' => 'equipment'], $me['token'])->assertCreated();
    $byNumber = createTag($me['token'], 'Élastique '.uniqueSuffix(), 'Other');

    expect($response->json())->toBe(['id' => $response->json('id'), 'label' => "Sangle {$me['id']}", 'type' => 'Equipment', 'isGlobal' => false])
        ->and($response->headers->get('Location'))->toBe('/tags/'.$response->json('id'))
        ->and(Str::isUuid($response->json('id'), 7))->toBeTrue()
        ->and(api('POST', '/tags', ['label' => 'Rang '.uniqueSuffix(), 'type' => 2], $me['token'])->assertCreated()->json('type'))->toBe('Other')
        ->and($byNumber['type'])->toBe('Other');
});

// Ajouté : validation de la création et de la modification (vide, 64 caractères, type inconnu).
it('validates the label and the type', function () {
    $me = newUser();
    $tag = createTag($me['token'], 'Valide '.uniqueSuffix());

    $create = assertProblem(api('POST', '/tags', ['label' => '  ', 'type' => 'Poids'], $me['token']), 400);
    $missing = assertProblem(api('POST', '/tags', ['label' => str_repeat('a', 65)], $me['token']), 400);
    $patch = assertProblem(api('PATCH', "/tags/{$tag['id']}", ['label' => '', 'type' => 'Inconnu'], $me['token']), 400);

    expect($create['errors']['label'])->toBe(['Le libellé est obligatoire.'])
        ->and(array_keys($create['errors']))->toBe(['label', 'type'])
        ->and($missing['errors']['label'])->toBe(['Le libellé ne doit pas dépasser 64 caractères.'])
        ->and(array_keys($missing['errors']))->toBe(['label', 'type'])
        ->and($patch['errors']['label'])->toBe(['Le libellé ne peut pas être vide.'])
        ->and(array_keys($patch['errors']))->toBe(['label', 'type'])
        ->and(createTag($me['token'], '  '.str_repeat('c', 64).' ')['label'])->toBe(str_repeat('c', 64));
});

// Porté : Rename_and_retype_my_tag_but_not_someone_elses
it('renames and retypes my tag but not the tag of someone else', function () {
    $me = newUser();
    $other = newUser();
    $tag = createTag($me['token'], 'Avant '.uniqueSuffix(), 'Other');
    $newLabel = 'Après '.uniqueSuffix();

    $response = api('PATCH', "/tags/{$tag['id']}", ['label' => $newLabel, 'type' => 'Equipment'], $me['token'])->assertOk();
    $stranger = assertProblem(api('PATCH', "/tags/{$tag['id']}", ['label' => 'Volé'], $other['token']), 404, 'tag_not_found');
    assertProblem(api('DELETE', "/tags/{$tag['id']}", accessToken: $other['token']), 404, 'tag_not_found');

    expect($response->json())->toBe(['id' => $tag['id'], 'label' => $newLabel, 'type' => 'Equipment', 'isGlobal' => false])
        ->and($stranger['detail'])->toBe('Libellé introuvable.')
        ->and(api('PATCH', "/tags/{$tag['id']}", ['type' => null], $me['token'])->assertOk()->json('type'))->toBe('Equipment');
});

// Ajouté (règle sans test) : code tag_not_found d'un libellé inconnu.
it('answers tag_not_found for an unknown tag', function () {
    $me = newUser();

    assertProblem(api('PATCH', '/tags/'.Str::uuid7(), ['label' => 'X'], $me['token']), 404, 'tag_not_found');
    assertProblem(api('DELETE', '/tags/'.Str::uuid7(), accessToken: $me['token']), 404, 'tag_not_found');
});

// Ajouté (règle sans test) : renommage en doublon → tag_exists ; changer la casse de son propre libellé est permis.
it('refuses a rename into a duplicate', function () {
    $me = newUser();
    $first = createTag($me['token'], 'Premier '.uniqueSuffix());
    $second = createTag($me['token'], 'Second '.uniqueSuffix());

    assertProblem(api('PATCH', "/tags/{$second['id']}", ['label' => mb_strtoupper($first['label'])], $me['token']), 409, 'tag_exists');
    assertProblem(api('PATCH', "/tags/{$second['id']}", ['label' => 'dos'], $me['token']), 409, 'tag_exists'); // global « Dos »

    expect(api('PATCH', "/tags/{$second['id']}", ['label' => mb_strtoupper($second['label'])], $me['token'])->assertOk()->json('label'))
        ->toBe(mb_strtoupper($second['label']));
});

// Ajouté (règle sans test) : libellé global en doublon d'un autre global ; un global peut porter le nom d'un
// libellé personnel.
it('compares a global tag only with the other global tags', function () {
    $admin = newUser(admin: true);
    $user = newUser();
    $personal = createTag($user['token'], 'Perso '.uniqueSuffix());

    assertProblem(api('POST', '/tags', ['label' => 'triceps', 'type' => 'Muscle', 'isGlobal' => true], $admin['token']), 409, 'tag_exists');
    $global = createTag($admin['token'], $personal['label'], isGlobal: true);
    $rename = assertProblem(api('PATCH', "/tags/{$global['id']}", ['label' => 'Biceps'], $admin['token']), 409, 'tag_exists');

    expect($global['isGlobal'])->toBeTrue()
        ->and($rename['code'])->toBe('tag_exists');
});

// Ajouté (règle sans test) : une course sur l'index unique est traduite en tag_exists.
it('turns a race on the unique index into tag_exists', function () {
    $me = newUser();
    $label = 'Course '.uniqueSuffix();
    Tag::creating(function (Tag $tag) use ($me, $label): void {
        // Un autre enregistrement passe entre la vérification et l'insertion.
        DB::table('tags')->insert([
            'id' => (string) Str::uuid7(), 'label' => mb_strtoupper($label), 'type' => 'Other',
            'created_by_user_id' => $me['id'], 'created_at' => now(), 'updated_at' => now(),
        ]);
    });

    assertProblem(api('POST', '/tags', ['label' => $label, 'type' => 'Other'], $me['token']), 409, 'tag_exists');
});

// Porté : Deleting_the_only_tag_of_an_exercise_returns_409_with_the_exercises
it('returns 409 with the exercises when deleting the only tag of an exercise', function () {
    $me = newUser();
    $tag = createTag($me['token'], 'Unique '.uniqueSuffix());
    $exercise = createExercise($me['token'], 'Seul libellé '.uniqueSuffix(), [$tag['id']]);

    $problem = assertProblem(api('DELETE', "/tags/{$tag['id']}", accessToken: $me['token']), 409, 'tag_required_by_exercise');

    expect($problem['detail'])->toBe('Ce libellé est le seul de certains exercices : ajoutez-leur un autre libellé avant de le supprimer.')
        ->and($problem['exercises'])->toBe([['id' => $exercise['id'], 'label' => $exercise['label']]])
        ->and($problem['otherPrivateCount'])->toBe(0)
        ->and(Tag::query()->whereKey($tag['id'])->exists())->toBeTrue();
});

// Ajouté (règle sans test) : un libellé qui n'est le dernier que d'exercices supprimés ne bloque pas.
it('does not block on exercises that are soft deleted', function () {
    $me = newUser();
    $tag = createTag($me['token'], 'Dernier '.uniqueSuffix());
    $exercise = createExercise($me['token'], 'Bientôt supprimé '.uniqueSuffix(), [$tag['id']]);
    api('DELETE', "/exercises/{$exercise['id']}", accessToken: $me['token'])->assertNoContent();

    api('DELETE', "/tags/{$tag['id']}", accessToken: $me['token'])->assertNoContent();

    expect(Tag::query()->whereKey($tag['id'])->exists())->toBeFalse()
        ->and(Exercise::withTrashed()->findOrFail($exercise['id'])->tags()->count())->toBe(0);
});

// Porté : Deleting_a_tag_removes_it_from_exercises_and_sessions, et (règle sans test) des programmes et des
// exercices de séance.
it('removes a deleted tag from exercises, sessions, workouts and session exercises', function () {
    $me = newUser();
    $tag = createTag($me['token'], 'Retiré '.uniqueSuffix());
    $exercise = createExercise($me['token'], 'Deux libellés '.uniqueSuffix(), [$tag['id'], ReferenceData::TAG_CHEST]);
    $session = WorkoutSession::factory()->create(['user_id' => $me['id'], 'started_at' => now()->subHour()]);
    $session->tags()->attach($tag['id']);
    $line = SessionExercise::factory()->create(['workout_session_id' => $session->id, 'exercise_id' => $exercise['id']]);
    $line->tags()->attach($tag['id']);
    $workout = Workout::factory()->create(['created_by_user_id' => $me['id']]);
    $workout->tags()->attach($tag['id']);

    api('DELETE', "/tags/{$tag['id']}", accessToken: $me['token'])->assertNoContent();

    expect(array_column(getExercise($me['token'], $exercise['id'])['tags'], 'id'))->toBe([ReferenceData::TAG_CHEST])
        ->and(Tag::query()->whereKey($tag['id'])->exists())->toBeFalse()
        ->and($session->tags()->count())->toBe(0)
        ->and($line->tags()->count())->toBe(0)
        ->and($workout->tags()->count())->toBe(0);
});

// Ajouté (règle sans test) : libellé global supprimé par l'admin quand aucun exercice n'est bloqué.
it('lets an admin delete a global tag that blocks nothing', function () {
    $admin = newUser(admin: true);
    $global = createTag($admin['token'], 'Global '.uniqueSuffix(), isGlobal: true);
    $exercise = createExercise($admin['token'], 'Avec deux '.uniqueSuffix(), [$global['id'], ReferenceData::TAG_BACK]);

    api('DELETE', "/tags/{$global['id']}", accessToken: $admin['token'])->assertNoContent();

    expect(array_column(getExercise($admin['token'], $exercise['id'])['tags'], 'id'))->toBe([ReferenceData::TAG_BACK]);
});

// Porté : Metrics_are_listed
it('lists the metrics', function () {
    $me = newUser();

    $metrics = api('GET', '/metrics', accessToken: $me['token'])->assertOk()->json();

    expect(array_column($metrics, 'key'))->toBe(['distance', 'duration', 'weight']) // triées par clé
        ->and(collect($metrics)->firstWhere('key', 'weight'))->toBe(['id' => ReferenceData::METRIC_WEIGHT, 'key' => 'weight', 'label' => 'Poids', 'unit' => 'kg']);
});

// L'énumération des types garde l'ordre de la version C# (utilisé par le tri et la lecture d'un entier).
it('keeps the order of the tag types', function () {
    expect(array_map(fn (TagType $type): string => $type->name, TagType::cases()))->toBe(['Muscle', 'Equipment', 'Other']);
});
