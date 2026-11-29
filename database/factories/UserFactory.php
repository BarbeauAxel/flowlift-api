<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
final class UserFactory extends Factory
{
    protected $model = User::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'username' => 'user_'.Str::lower(Str::random(10)),
            'email' => Str::lower(Str::random(10)).'@example.com',
            'password_hash' => 'hash',
            'google_id' => null,
            'friend_code' => self::friendCode(),
        ];
    }

    /** Code ami de 10 caractères, alphabet sans caractères ambigus (FriendCode.Alphabet en C#). */
    public static function friendCode(): string
    {
        $alphabet = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
        $code = '';
        for ($i = 0; $i < 10; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $code;
    }

    /** Compte Google sans mot de passe. */
    public function google(): static
    {
        return $this->state(fn (): array => ['password_hash' => null, 'google_id' => (string) random_int(10 ** 15, 10 ** 16)]);
    }
}
