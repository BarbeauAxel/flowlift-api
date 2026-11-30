<?php

use App\Auth\AccountCreator;
use App\Auth\AuthRules;
use App\Auth\AuthTokens;
use App\Auth\FriendCodeGenerator;
use App\Models\RefreshToken;
use App\Models\User;
use Database\Seeders\ReferenceData;
use Illuminate\Support\Facades\DB;

/*
| POST /auth/register et GET /auth/username-available (RegisterTests en C#).
*/

// Porté : Register_creates_user_with_role_friend_code_and_normalized_email
it('creates the user with the user role, a friend code and the normalized email', function () {
    $suffix = uniqueSuffix();
    $response = postRegister("  Max.{$suffix}@Example.COM ", "Max.{$suffix}")->assertCreated();

    expect($response->headers->get('Location'))->toBe('/me')
        ->and($response->json('user.email'))->toBe("max.{$suffix}@example.com")
        ->and($response->json('user.username'))->toBe("Max.{$suffix}") // casse saisie conservée
        ->and($response->json('accessTokenExpiresAt'))->toBe('2026-01-15T10:45:00+00:00')
        ->and($response->json('refreshTokenExpiresAt'))->toBe('2026-02-14T10:30:00+00:00');

    $user = User::query()->findOrFail($response->json('user.id'));
    expect($user->roles()->pluck('roles.id')->all())->toBe([ReferenceData::ROLE_USER])
        ->and($user->friend_code)->toMatch('/^['.FriendCodeGenerator::ALPHABET.']{10}$/')
        ->and($user->password_hash)->not->toBe(TEST_PASSWORD)->not->toBeNull()
        ->and(RefreshToken::query()->where('user_id', $user->id)->sole()->token_hash)->toBe(AuthTokens::hash($response->json('refreshToken')))
        ->and(strlen($response->json('refreshToken')))->toBe(86);
});

// Porté : Friend_code_alphabet_has_no_ambiguous_characters
it('draws friend codes from an alphabet without ambiguous characters', function () {
    foreach (str_split('0O1IL') as $ambiguous) {
        expect(FriendCodeGenerator::ALPHABET)->not->toContain($ambiguous);
    }

    $generator = new FriendCodeGenerator;
    for ($i = 0; $i < 200; $i++) {
        expect($generator->generate())->toMatch('/^['.FriendCodeGenerator::ALPHABET.']{10}$/');
    }
});

// Porté : Response_body_has_the_expected_shape
it('returns the token response with the expected shape and order', function () {
    $suffix = uniqueSuffix();
    $body = postRegister("{$suffix}@example.com", "user_{$suffix}")->assertCreated()->json();

    expect(array_keys($body))->toBe(['accessToken', 'accessTokenExpiresAt', 'refreshToken', 'refreshTokenExpiresAt', 'user'])
        ->and(array_keys($body['user']))->toBe(['id', 'username', 'email']);
});

// Porté : Email_already_taken_with_different_case_returns_409_email_taken
it('returns 409 email_taken for an email taken with a different case', function () {
    $existing = registerUser();

    assertProblem(postRegister(strtoupper($existing['user']['email']), 'other_'.uniqueSuffix()), 409, 'email_taken');
});

// Porté : Username_already_taken_with_different_case_returns_409_username_taken
it('returns 409 username_taken for a username taken with a different case', function () {
    $existing = registerUser();

    assertProblem(postRegister(uniqueSuffix().'@example.com', strtoupper($existing['user']['username'])), 409, 'username_taken');
});

// Porté : Email_and_username_both_taken_returns_email_taken
it('returns email_taken when both the email and the username are taken', function () {
    $existing = registerUser();

    assertProblem(postRegister($existing['user']['email'], $existing['user']['username']), 409, 'email_taken');
});

// Porté : Invalid_username_format_returns_400 (7 cas)
it('rejects the invalid username {0}', function (string $username) {
    $problem = assertProblem(postRegister(uniqueSuffix().'@example.com', $username), 400);

    expect($problem['errors'])->toHaveKey('username');
})->with([
    'ab',
    '_max',
    'max.',
    'max lifter',
    'max-lifter',
    'élodie',
    '33 caractères' => 'a23456789012345678901234567890123',
]);

// Porté : Valid_usernames_match_the_rules (3 cas)
it('accepts the valid username {0}', function (string $username) {
    expect(preg_match(AuthRules::USERNAME_PATTERN, $username))->toBe(1);
})->with(['abc', 'Max.Lifter_92', '32 caractères' => 'a2345678901234567890123456789012']);

// Porté : Weak_password_returns_400 (3 cas)
it('rejects the weak password {0}', function (string $password) {
    $suffix = uniqueSuffix();
    $problem = assertProblem(postRegister("{$suffix}@example.com", "user_{$suffix}", $password), 400);

    expect($problem['errors'])->toHaveKey('password');
})->with([
    'moins de 8 caractères' => 'court1',
    'pas de chiffre' => 'motdepasse',
    'pas de lettre' => '12345678',
]);

// Porté : Username_availability_reports_free_taken_and_invalid
it('reports a username as free, taken or invalid', function () {
    $existing = registerUser();

    expect(api('GET', '/auth/username-available?username=free_'.uniqueSuffix())->assertOk()->json())->toBe(['available' => true])
        ->and(api('GET', '/auth/username-available?username='.strtoupper($existing['user']['username']))->assertOk()->json())->toBe(['available' => false]);

    assertProblem(api('GET', '/auth/username-available?username=_bad'), 400);
    expect(assertProblem(api('GET', '/auth/username-available'), 400)['errors'])->toHaveKey('username');
});

// Ajouté (règle sans test) : borne haute du mot de passe, 128 caractères.
it('accepts a 128-character password and rejects 129', function () {
    $password = str_repeat('a', 127).'1';
    $suffix = uniqueSuffix();
    postRegister("{$suffix}@example.com", "user_{$suffix}", $password)->assertCreated();
    postLogin("{$suffix}@example.com", $password)->assertOk();

    $other = uniqueSuffix();
    expect(assertProblem(postRegister("{$other}@example.com", "user_{$other}", 'a'.$password), 400)['errors'])->toHaveKey('password');
});

// Ajouté : le mot de passe n'est jamais modifié (pas de TrimStrings), les lettres non ASCII comptent.
it('never trims the password and counts Unicode letters', function () {
    $suffix = uniqueSuffix();
    postRegister("{$suffix}@example.com", "user_{$suffix}", ' éèàçù1 ')->assertCreated();

    postLogin("{$suffix}@example.com", ' éèàçù1 ')->assertOk();
    assertProblem(postLogin("{$suffix}@example.com", 'éèàçù1'), 401, 'invalid_credentials');
});

// Ajouté : validation de l'e-mail (un seul « @ », ni au début ni à la fin ; 256 caractères au plus).
it('rejects the invalid email {0}', function (string $email) {
    expect(assertProblem(postRegister($email, 'user_'.uniqueSuffix()), 400)['errors'])->toHaveKey('email');
})->with(['', 'sans-arobase', '@example.com', 'max@', 'a@b@c', '257 caractères' => str_repeat('a', 245).'@example.com']);

// Ajouté (règle sans test) : nouveau tirage du code ami en cas de collision, jusqu'à 5 essais.
it('draws a new friend code after a collision, up to 5 attempts', function () {
    $this->withoutContractChecks(); // panne simulée : 500, hors contrat
    $taken = User::factory()->create(['friend_code' => 'AAAAAAAAAA']);
    $codes = ['AAAAAAAAAA', 'AAAAAAAAAA', 'BBBBBBBBBB'];
    app()->instance(FriendCodeGenerator::class, new class($codes) extends FriendCodeGenerator
    {
        /** @param list<string> $codes */
        public function __construct(public array $codes) {}

        public function generate(): string
        {
            return array_shift($this->codes) ?? 'CCCCCCCCCC';
        }
    });

    $response = registerUser();
    expect(User::query()->findOrFail($response['user']['id'])->friend_code)->toBe('BBBBBBBBBB');

    // 5 collisions de suite : l'erreur n'est plus masquée.
    app()->instance(FriendCodeGenerator::class, new class($taken->friend_code) extends FriendCodeGenerator
    {
        public function __construct(private readonly string $code) {}

        public function generate(): string
        {
            return $this->code;
        }
    });
    $suffix = uniqueSuffix();
    assertProblem(postRegister("{$suffix}@example.com", "user_{$suffix}"), 500);
    expect(AccountCreator::FRIEND_CODE_ATTEMPTS)->toBe(5)
        ->and(User::query()->where('email', "{$suffix}@example.com")->exists())->toBeFalse();
});

// Ajouté (règle sans test) : inscriptions simultanées. L'e-mail ou le pseudo est pris entre la vérification et
// l'insertion : la violation de l'index unique donne le même 409, jamais un 500.
it('turns a unique violation during a concurrent registration into {1}', function (string $field, string $code) {
    $suffix = uniqueSuffix();
    $email = "race.{$suffix}@example.com";
    $username = "race_{$suffix}";

    // La requête « concurrente » s'insère juste avant l'enregistrement, après les vérifications.
    User::creating(function (User $user) use ($field, $email, $username): void {
        if ($user->username === $username && ! User::query()->where('email', $email)->orWhere('username', 'Race_Other')->exists()) {
            DB::table('users')->insert([
                'id' => (string) str()->uuid7(),
                'username' => $field === 'username' ? strtoupper($username) : 'Race_Other',
                'email' => $field === 'email' ? $email : 'other.'.uniqueSuffix().'@example.com',
                'password_hash' => 'hash',
                'friend_code' => 'ZZZZZZZZZZ',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    });

    assertProblem(postRegister($email, $username), 409, $code);
    expect(User::query()->where('username', $username)->exists())->toBeFalse();
})->with([
    'email' => ['email', 'email_taken'],
    'pseudo' => ['username', 'username_taken'],
]);
