<?php

use App\Auth\PermissionResolver;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ReferenceData;

/*
| Permissions des rôles et routes anonymes (AuthorizationTests en C#).
*/

beforeEach(fn () => registerAuthTestRoutes());

// Porté : User_role_gets_403_on_permission_protected_route
it('gives 403 to the user role on a permission-protected route', function () {
    $auth = registerUser();

    $problem = assertProblem(api('GET', TEST_MANAGE_GLOBAL_PATH, accessToken: $auth['accessToken']), 403);
    expect($problem)->not->toHaveKey('code');
});

// Porté : Admin_role_can_access_permission_protected_route
it('lets the admin role access a permission-protected route', function () {
    $registered = registerUser();
    User::query()->findOrFail($registered['user']['id'])->roles()->attach(ReferenceData::ROLE_ADMIN);

    // Les rôles sont dans le jeton : il faut un nouveau jeton après le changement de rôle.
    assertProblem(api('GET', TEST_MANAGE_GLOBAL_PATH, accessToken: $registered['accessToken']), 403);
    $login = postLogin($registered['user']['email'])->assertOk()->json();

    expect(api('GET', TEST_MANAGE_GLOBAL_PATH, accessToken: $login['accessToken'])->assertOk()->getContent())->toBe('ok');
});

// Porté : Permission_protected_route_without_token_returns_401
it('returns 401 on a permission-protected route without a token', function () {
    assertProblem(api('GET', TEST_MANAGE_GLOBAL_PATH), 401);
});

// Porté : Public_routes_stay_anonymous (2 cas)
it('keeps {0} anonymous', function (string $path) {
    api('GET', $path)->assertOk();
})->with(['/health', '/ping']);

// Ajouté (règle sans test) : la table rôle → permissions est gardée en cache 5 minutes (horloge de l'application).
it('caches the role permissions for 5 minutes', function () {
    $registered = registerUser();
    $user = Role::query()->findOrFail(ReferenceData::ROLE_USER);

    assertProblem(api('GET', TEST_MANAGE_GLOBAL_PATH, accessToken: $registered['accessToken']), 403); // met en cache
    $user->permissions()->attach(ReferenceData::PERMISSION_MANAGE_GLOBAL_EXERCISES);

    $this->travel(4)->minutes();
    $this->travel(59)->seconds();
    $login = postLogin($registered['user']['email'])->assertOk()->json(); // jeton valide 15 min
    assertProblem(api('GET', TEST_MANAGE_GLOBAL_PATH, accessToken: $login['accessToken']), 403); // encore en cache

    $this->travel(2)->seconds(); // 5 min 01 s
    api('GET', TEST_MANAGE_GLOBAL_PATH, accessToken: $login['accessToken'])->assertOk();
    expect(app(PermissionResolver::class)->permissionsByRole()['user'])->toBe(['exercises.manage_global']);
});

// Ajouté : le helper de test actingAsUser() porte les rôles de l'utilisateur, jamais « * ».
it('gives actingAsUser the roles of the user only', function () {
    actingAsUser()->getJson(TEST_MANAGE_GLOBAL_PATH)->assertForbidden();

    $admin = User::factory()->create();
    $admin->roles()->attach(ReferenceData::ROLE_ADMIN);
    app('auth')->forgetGuards();
    actingAsUser($admin)->getJson(TEST_MANAGE_GLOBAL_PATH)->assertOk();
});
