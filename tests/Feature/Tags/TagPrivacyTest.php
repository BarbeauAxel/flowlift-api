<?php

use Database\Seeders\ReferenceData;

/*
| Confidentialité des libellés (TagPrivacyTests en C#).
*/

// Porté : My_private_tag_on_my_public_exercise_is_invisible_to_others
it('hides my private tag on my public exercise from the others', function () {
    $me = newUser();
    $other = newUser();
    $privateTag = createTag($me['token'], 'Mon secret '.uniqueSuffix());
    $exercise = createExercise($me['token'], 'Public '.uniqueSuffix(), [ReferenceData::TAG_CHEST, $privateTag['id']], isPublic: true);
    $search = 'search='.rawurlencode($exercise['label']).'&scope=public';

    $mine = getExercise($me['token'], $exercise['id']);
    $theirs = getExercise($other['token'], $exercise['id']);
    $theirList = listExercises($other['token'], $search)['items'];
    $filteredByHiddenTag = listExercises($other['token'], "{$search}&tagIds={$privateTag['id']}");

    expect($mine['tags'])->toHaveCount(2)
        ->and(listExercises($me['token'], "{$search}&tagIds={$privateTag['id']}")['totalCount'])->toBe(1)
        ->and(array_column($theirs['tags'], 'id'))->toBe([ReferenceData::TAG_CHEST])
        ->and($theirList)->toHaveCount(1)
        ->and(array_column($theirList[0]['tags'], 'id'))->toBe([ReferenceData::TAG_CHEST])
        ->and($filteredByHiddenTag['items'])->toBe([]); // le filtre ne voit pas non plus le libellé caché
});

// Porté : Blocked_global_tag_deletion_never_names_other_users_private_exercises
it('never names the private exercises of other users when a global tag deletion is blocked', function () {
    $admin = newUser(admin: true);
    $alice = newUser();
    $bob = newUser();
    $tag = createTag($admin['token'], 'Global '.uniqueSuffix(), isGlobal: true);
    $secret = 'Secret Alice '.uniqueSuffix();
    createExercise($alice['token'], $secret, [$tag['id']]);
    $bobsPublic = createExercise($bob['token'], 'Public de Bob '.uniqueSuffix(), [$tag['id']], isPublic: true);
    $adminsOwn = createExercise($admin['token'], 'Privé admin '.uniqueSuffix(), [$tag['id']]);
    createExercise($bob['token'], 'Bob avec deux '.uniqueSuffix(), [$tag['id'], ReferenceData::TAG_ABS]); // ne bloque pas

    $response = api('DELETE', "/tags/{$tag['id']}", accessToken: $admin['token']);

    $problem = assertProblem($response, 409, 'tag_required_by_exercise');
    $ids = array_column($problem['exercises'], 'id');
    sort($ids);
    $expected = [$bobsPublic['id'], $adminsOwn['id']];
    sort($expected);
    expect($ids)->toBe($expected)
        ->and(array_column($problem['exercises'], 'label'))->toBe([$adminsOwn['label'], $bobsPublic['label']]) // triés par libellé : « Privé… » avant « Public… »
        ->and($problem['otherPrivateCount'])->toBe(1)
        ->and($response->getContent())->not->toContain($secret);
});
