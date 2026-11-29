<?php

namespace App\Auth;

/**
 * Vérification des hashes de mot de passe ASP.NET Identity de la version C# (docs/spec/01-auth.md, « Migration
 * des hashes »), pour migrer les comptes existants : ils sont recalculés avec Hash de Laravel à la première
 * connexion réussie.
 * - v2 : base64( 0x00 | sel 16 o | PBKDF2-HMAC-SHA1, 1000 itérations, 32 o ) ;
 * - v3 : base64( 0x01 | PRF (uint32 BE : 0 SHA-1, 1 SHA-256, 2 SHA-512) | itérations (uint32 BE)
 *        | taille du sel (uint32 BE) | sel | sous-clé ).
 */
final class IdentityPasswordHash
{
    private const PRF = [0 => 'sha1', 1 => 'sha256', 2 => 'sha512'];

    /** Vrai pour un hash au format Identity (les hashes de Laravel commencent par « $ »). */
    public static function matchesFormat(string $hash): bool
    {
        if ($hash === '' || str_starts_with($hash, '$')) {
            return false;
        }

        $bytes = base64_decode($hash, true);

        return $bytes !== false && $bytes !== '' && ($bytes[0] === "\x00" || $bytes[0] === "\x01");
    }

    public static function verify(string $hash, string $password): bool
    {
        $bytes = base64_decode($hash, true);
        if ($bytes === false || $bytes === '') {
            return false;
        }

        if ($bytes[0] === "\x00") {
            return strlen($bytes) === 49
                && hash_equals(substr($bytes, 17, 32), hash_pbkdf2('sha1', $password, substr($bytes, 1, 16), 1000, 32, true));
        }

        if ($bytes[0] !== "\x01" || strlen($bytes) < 13) {
            return false;
        }

        /** @var array{1: int} $prf */
        $prf = unpack('N', substr($bytes, 1, 4));
        /** @var array{1: int} $iterations */
        $iterations = unpack('N', substr($bytes, 5, 4));
        /** @var array{1: int} $saltLength */
        $saltLength = unpack('N', substr($bytes, 9, 4));
        $algorithm = self::PRF[$prf[1]] ?? null;
        $subkey = substr($bytes, 13 + $saltLength[1]);

        if ($algorithm === null || $iterations[1] < 1 || $saltLength[1] < 16 || strlen($subkey) < 16) {
            return false;
        }

        $salt = substr($bytes, 13, $saltLength[1]);

        return hash_equals($subkey, hash_pbkdf2($algorithm, $password, $salt, $iterations[1], strlen($subkey), true));
    }
}
