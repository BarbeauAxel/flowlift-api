<?php

namespace Tests\Support;

use App\Support\QueryString;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpFoundation\Response;

/**
 * Le contrat docs/openapi.json doit décrire exactement l'API réelle : chaque requête des tests qui passe par une
 * route documentée est vérifiée contre lui (TestCase::createTestResponse).
 *
 * - Réponse : statut documenté pour l'opération, type de contenu documenté, corps conforme au schéma en mode
 *   STRICT (un champ non déclaré fait échouer : additionalProperties ajouté à false sur chaque objet). Un 204 n'a
 *   pas de corps.
 * - Requête réussie (2xx) : chaque paramètre de requête est documenté sous ce nom exact, les obligatoires sont
 *   présents, les valeurs respectent leur schéma ; le corps JSON respecte le schéma du corps (sans le mode strict :
 *   un champ inconnu est ignoré par l'API).
 *
 * Désactivable pour un test qui viole volontairement le contrat : $this->withoutContractChecks().
 */
final class Contract
{
    private const STRICT = 'https://contract.flowlift.test/strict.json';

    private const LAX = 'https://contract.flowlift.test/lax.json';

    private static ?self $instance = null;

    /** @var array<string, mixed> document décodé (tableaux associatifs) */
    private array $document;

    private Validator $validator;

    private function __construct()
    {
        $json = file_get_contents(dirname(__DIR__, 2).'/docs/openapi.json');
        Assert::assertIsString($json, 'docs/openapi.json introuvable : php artisan scramble:export');

        /** @var array<string, mixed> $document */
        $document = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $this->document = $document;

        $this->validator = new Validator;
        $this->validator->setMaxErrors(5);
        $this->validator->parser()->setDefaultDraftVersion('2020-12');
        $this->validator->resolver()?->registerRaw(self::absolute(self::strict($document), self::STRICT), self::STRICT);
        $this->validator->resolver()?->registerRaw(self::absolute($document, self::LAX), self::LAX);
    }

    public static function check(Request $request, Response $response, bool $checkRequest = true): void
    {
        $route = $request->route();
        if (! $route instanceof Route) {
            return; // route inconnue (401 ou 404 génériques), hors contrat
        }

        self::$instance ??= new self;
        self::$instance->checkOperation($request, $response, '/'.ltrim($route->uri(), '/'), $checkRequest);
    }

    private function checkOperation(Request $request, Response $response, string $path, bool $checkRequest): void
    {
        $method = strtolower($request->getMethod());
        /** @var array<string, mixed>|null $operation */
        $operation = $this->document['paths'][$path][$method] ?? null;
        if ($operation === null) {
            return; // route non documentée (documentation /docs en local)
        }

        $where = strtoupper($method).' '.$path;
        $status = $response->getStatusCode();
        /** @var array<string, mixed> $responses */
        $responses = $operation['responses'];
        Assert::assertArrayHasKey((string) $status, $responses, "Contrat : {$where} répond {$status}, statut non documenté. Corps : ".self::excerpt($response));

        $this->checkResponse($where, $path, $method, $status, $responses[(string) $status], $response);

        if ($checkRequest && $status >= 200 && $status < 300) {
            $this->checkQuery($where, $path, $method, $operation, $request);
            $this->checkBody($where, $path, $method, $operation, $request);
        }
    }

    /** @param  array<string, mixed>  $documented */
    private function checkResponse(string $where, string $path, string $method, int $status, array $documented, Response $response): void
    {
        /** @var array<string, mixed> $content */
        $content = $documented['content'] ?? [];
        if ($content === []) {
            Assert::assertSame('', (string) $response->getContent(), "Contrat : {$where} {$status} ne doit pas avoir de corps.");

            return;
        }

        $type = strtolower(trim(explode(';', (string) $response->headers->get('Content-Type'))[0]));
        Assert::assertArrayHasKey($type, $content, "Contrat : {$where} {$status} en « {$type} », type non documenté (".implode(', ', array_keys($content)).').');

        if (! str_contains($type, 'json')) {
            return;
        }

        $pointer = '#/paths/'.self::escape($path).'/'.$method.'/responses/'.$status.'/content/'.self::escape($type).'/schema';
        $this->validate(self::STRICT, $pointer, json_decode((string) $response->getContent(), flags: JSON_THROW_ON_ERROR), "{$where} {$status}, réponse");
    }

    /** @param  array<string, mixed>  $operation */
    private function checkQuery(string $where, string $path, string $method, array $operation, Request $request): void
    {
        $documented = [];
        foreach ($operation['parameters'] ?? [] as $index => $parameter) {
            if (is_array($parameter) && ($parameter['in'] ?? null) === 'query') {
                $documented[$parameter['name']] = [$index, $parameter];
            }
        }

        $raw = $request->server->get('QUERY_STRING');
        $names = [];
        foreach (explode('&', is_string($raw) ? $raw : '') as $pair) {
            if ($pair !== '') {
                $names[urldecode(explode('=', $pair, 2)[0])] = true;
            }
        }

        foreach (array_keys($names) as $name) {
            Assert::assertArrayHasKey($name, $documented, "Contrat : {$where} a réussi avec le paramètre de requête « {$name} », non documenté (".implode(', ', array_keys($documented)).').');
        }

        foreach ($documented as $name => [$index, $parameter]) {
            if (! isset($names[$name])) {
                Assert::assertFalse((bool) ($parameter['required'] ?? false), "Contrat : {$where} a réussi sans « {$name} », documenté comme obligatoire.");

                continue;
            }

            $values = QueryString::values($request, $name);
            $schema = $parameter['schema'] ?? [];
            $isArray = is_array($schema) && ($schema['type'] ?? null) === 'array';
            $itemType = $isArray ? ($schema['items']['type'] ?? null) : ($schema['type'] ?? null);
            $values = array_map(fn (string $value): mixed => $itemType === 'integer' && preg_match('/^-?\d+$/', $value) === 1 ? (int) $value : $value, $values);
            $value = $isArray ? $values : end($values);
            if (! $isArray && ($values === [] || $value === '')) {
                continue; // « ?search= » : valeur vide, équivalente à une absence
            }

            $pointer = '#/paths/'.self::escape($path).'/'.$method.'/parameters/'.$index.'/schema';
            $this->validate(self::LAX, $pointer, $value, "{$where}, paramètre « {$name} »");
        }
    }

    /** @param  array<string, mixed>  $operation */
    private function checkBody(string $where, string $path, string $method, array $operation, Request $request): void
    {
        /** @var array<string, mixed>|null $body */
        $body = $operation['requestBody'] ?? null;
        $content = trim((string) $request->getContent());

        if ($body === null || ! $request->isJson()) {
            return;
        }

        if ($content === '') {
            Assert::assertFalse((bool) ($body['required'] ?? false), "Contrat : {$where} a réussi sans corps, documenté comme obligatoire.");

            return;
        }

        Assert::assertArrayHasKey('application/json', $body['content'], "Contrat : {$where} a réussi avec un corps JSON, non documenté.");
        $pointer = '#/paths/'.self::escape($path).'/'.$method.'/requestBody/content/application~1json/schema';
        $this->validate(self::LAX, $pointer, json_decode($content, flags: JSON_THROW_ON_ERROR), "{$where}, corps de la requête");
    }

    private function validate(string $document, string $pointer, mixed $data, string $what): void
    {
        $result = $this->validator->validate($data, (object) ['$ref' => $document.$pointer]);
        if ($result->isValid()) {
            return;
        }

        $errors = (new ErrorFormatter)->formatFlat($result->error() ?? throw new \LogicException);
        Assert::fail("Contrat : {$what} non conforme à docs/openapi.json.\n- ".implode("\n- ", $errors)."\nDonnées : ".json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Mode strict : tout objet qui déclare ses propriétés refuse les autres.
     *
     * @param  array<mixed>  $node
     * @return array<mixed>
     */
    private static function strict(array $node): array
    {
        if (($node['type'] ?? null) === 'object' && isset($node['properties']) && ! isset($node['additionalProperties'])) {
            $node['additionalProperties'] = false;
        }

        foreach ($node as $key => $child) {
            if (is_array($child)) {
                $node[$key] = self::strict($child);
            }
        }

        return $node;
    }

    /**
     * Références internes rendues absolues, pour valider un fragment du document.
     *
     * @param  array<mixed>  $document
     */
    private static function absolute(array $document, string $uri): object
    {
        $json = str_replace('"#/components/', '"'.$uri.'#/components/', json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

        $decoded = json_decode($json, flags: JSON_THROW_ON_ERROR);
        Assert::assertIsObject($decoded);

        return $decoded;
    }

    private static function escape(string $segment): string
    {
        return str_replace(['~', '/', '{', '}'], ['~0', '~1', '%7B', '%7D'], $segment);
    }

    private static function excerpt(Response $response): string
    {
        return mb_substr((string) $response->getContent(), 0, 500);
    }
}
