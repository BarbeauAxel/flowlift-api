<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Paramètres répétés de la query string (« ?tagIds=a&tagIds=b »), comme le binding d'un tableau en C#. PHP ne
 * garde que la dernière valeur d'une clé répétée sans « [] » : la query string brute est donc relue ici.
 */
final class QueryString
{
    /** @return list<string> toutes les valeurs de $key, dans l'ordre */
    public static function values(Request $request, string $key): array
    {
        $values = [];
        $queryString = $request->server->get('QUERY_STRING');
        foreach (explode('&', is_string($queryString) ? $queryString : '') as $pair) {
            if ($pair === '') {
                continue;
            }

            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
            if (urldecode($name) === $key) {
                $values[] = urldecode($value);
            }
        }

        return $values;
    }
}
