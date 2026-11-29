<?php

/**
 * Normalise une sortie de « pg_dump --schema-only » pour comparer deux schémas (scripts/schema-diff.sh) :
 * - retire commentaires, lignes vides, SET, set_config, \restrict / \unrestrict (jeton aléatoire) ;
 * - découpe en instructions, compacte les espaces, trie les instructions (l'ordre de pg_dump dépend des OID) ;
 * - écarte les tables autorisées en plus (et leurs séquences, index, contraintes).
 * L'intérieur d'un CREATE TABLE (ordre des colonnes) est conservé tel quel : il fait partie de la parité.
 *
 * Usage : php scripts/normalize-schema.php dump.sql [table_ignorée ...]
 */
if ($argc < 2) {
    fwrite(STDERR, "Usage : php normalize-schema.php dump.sql [table_ignorée ...]\n");
    exit(2);
}

$content = file_get_contents($argv[1]);
if ($content === false) {
    fwrite(STDERR, "Lecture impossible : {$argv[1]}\n");
    exit(2);
}

$ignored = array_slice($argv, 2);

$lines = array_filter(
    preg_split('/\R/', $content) ?: [],
    fn (string $line): bool => trim($line) !== ''
        && ! str_starts_with($line, '--')
        && ! str_starts_with($line, 'SET ')
        && ! str_starts_with($line, '\\restrict')
        && ! str_starts_with($line, '\\unrestrict')
        && ! str_starts_with($line, 'SELECT pg_catalog.set_config'),
);

// Une instruction se termine par « ; » en fin de ligne (les corps de fonction tiennent sur une ligne).
$statements = [];
$current = '';
foreach ($lines as $line) {
    $current .= ($current === '' ? '' : "\n").rtrim($line);
    if (str_ends_with(rtrim($line), ';')) {
        $statements[] = $current;
        $current = '';
    }
}
if (trim($current) !== '') {
    $statements[] = $current;
}

/** Table (ou séquence) visée par l'instruction, sans le schéma ni les guillemets. */
$target = function (string $statement): ?string {
    $patterns = [
        '/^CREATE TABLE public\.("?[\w]+"?)/',
        '/^ALTER TABLE ONLY public\.("?[\w]+"?)/',
        '/^ALTER TABLE public\.("?[\w]+"?)/',
        '/^CREATE (?:UNIQUE )?INDEX \w+ ON public\.("?[\w]+"?)/',
        '/^CREATE SEQUENCE public\.("?[\w]+"?)/',
        '/^ALTER SEQUENCE public\.("?[\w]+"?)/',
    ];
    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $statement, $match) === 1) {
            return trim($match[1], '"');
        }
    }

    return null;
};

$kept = [];
foreach ($statements as $statement) {
    $name = $target($statement);
    if ($name !== null) {
        foreach ($ignored as $table) {
            // Une table ignorée, ou sa séquence (« migrations_id_seq »).
            if ($name === $table || $name === $table.'_id_seq') {
                continue 2;
            }
        }
    }

    // Commentaire de l'extension : dépend de la version de unaccent, pas du schéma.
    if (str_starts_with($statement, 'COMMENT ON EXTENSION')) {
        continue;
    }

    $kept[] = preg_replace('/[ \t]+/', ' ', $statement);
}

sort($kept, SORT_STRING);
echo implode("\n\n", $kept), "\n";
