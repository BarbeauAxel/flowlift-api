<?php

namespace App\Http\Requests\Sessions;

use App\Enums\SessionStatus;
use App\Http\Requests\ApiRequest;
use App\Rules\IsoDateTimeRule;
use App\Rules\QueryEnumRule;
use App\Support\IsoDateTime;
use App\Support\Pagination\PageRequest;
use Carbon\CarbonImmutable;
use Closure;

/**
 * GET /sessions?status=&from=&to=&workoutId=&page=&pageSize= : status (ended par défaut, inProgress, all) sans
 * tenir compte de la casse ; from et to inclus sur startedAt, de n'importe quel décalage (encoder « + » en %2B),
 * to ≥ from ; workoutId.
 */
final class ListSessionsRequest extends ApiRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['nullable', new QueryEnumRule(SessionStatus::class)],
            'from' => ['nullable', new IsoDateTimeRule],
            'to' => ['nullable', new IsoDateTimeRule, function (string $attribute, mixed $value, Closure $fail): void {
                $from = $this->from();
                $to = IsoDateTime::parse($value);
                if ($from !== null && $to !== null && $to->lt($from)) {
                    $fail('La date de fin doit être postérieure ou égale à la date de début.');
                }
            }],
            'workoutId' => ['nullable', 'uuid'],
            ...PageRequest::rules(),
        ];
    }

    public function status(): SessionStatus
    {
        return QueryEnumRule::parse(SessionStatus::class, $this->query('status')) ?? SessionStatus::Ended;
    }

    public function from(): ?CarbonImmutable
    {
        return IsoDateTime::parse($this->query('from'));
    }

    public function to(): ?CarbonImmutable
    {
        return IsoDateTime::parse($this->query('to'));
    }

    public function workoutId(): ?string
    {
        $id = $this->query('workoutId');

        return is_string($id) && $id !== '' ? strtolower($id) : null;
    }

    public function page(): PageRequest
    {
        return PageRequest::fromValidated($this->query());
    }
}
