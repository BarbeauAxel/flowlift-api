<?php

namespace App\Http\Requests\Workouts;

use App\Actions\Workouts\WorkoutContent;
use App\Enums\DayOfWeek;
use App\Http\Requests\ApiRequest;
use App\Models\Workout;
use App\Rules\LabelRule;
use App\Support\JsonEnum;
use App\Support\Text;
use Closure;

/**
 * POST /workouts et PUT /workouts/{id} : { name, scheduledDay?, tagIds?, isPublic, isGlobal? (création seulement),
 * exercises: [{ id? (PUT : ligne à conserver), exerciseId, targetSets?, targetReps?, restTimeSeconds? }] }.
 * - name non vide sans les blancs, 128 caractères au plus ; scheduledDay connu ou null ; tagIds 0 à 20 ;
 * - exercises : 1 à 30 lignes, une même ligne (id) au plus une fois ; par ligne, exerciseId non vide, targetSets
 *   1 à 20, targetReps 1 à 100, restTimeSeconds 0 à 900, chacun facultatif.
 *
 * @phpstan-import-type Line from WorkoutContent
 */
final class SaveWorkoutRequest extends ApiRequest
{
    private const NIL_UUID = '00000000-0000-0000-0000-000000000000';

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => [new LabelRule(Workout::NAME_MAX_LENGTH, 'Le nom du programme est obligatoire.', 'Le nom ne doit pas dépasser '.Workout::NAME_MAX_LENGTH.' caractères.')],
            'scheduledDay' => ['nullable', function (string $attribute, mixed $value, Closure $fail): void {
                if (JsonEnum::parse(DayOfWeek::class, $value) === null) {
                    $fail('Le champ :attribute doit être un jour de la semaine (Monday à Sunday).');
                }
            }],
            'tagIds' => ['nullable', 'array', 'list', 'max:'.WorkoutContent::MAX_TAGS],
            'tagIds.*' => ['required', 'uuid'],
            'isPublic' => ['sometimes', 'boolean:strict'],
            'isGlobal' => ['sometimes', 'boolean:strict'],
            'exercises' => ['required', 'array', 'list', 'between:'.WorkoutContent::MIN_EXERCISES.','.WorkoutContent::MAX_EXERCISES,
                function (string $attribute, mixed $value, Closure $fail): void {
                    $ids = is_array($value) ? array_filter(array_map(fn (mixed $line): mixed => is_array($line) && is_string($line['id'] ?? null) ? strtolower($line['id']) : null, $value)) : [];
                    if (count($ids) !== count(array_unique($ids))) {
                        $fail("Une même ligne ne peut apparaître qu'une fois.");
                    }
                }],
            'exercises.*' => ['required', 'array'],
            'exercises.*.id' => ['nullable', 'uuid'],
            'exercises.*.exerciseId' => ['required', 'uuid', 'not_in:'.self::NIL_UUID],
            'exercises.*.targetSets' => ['nullable', 'integer:strict', 'between:1,20'],
            'exercises.*.targetReps' => ['nullable', 'integer:strict', 'between:1,100'],
            'exercises.*.restTimeSeconds' => ['nullable', 'integer:strict', 'between:0,900'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $count = 'Un programme contient de '.WorkoutContent::MIN_EXERCISES.' à '.WorkoutContent::MAX_EXERCISES.' exercices.';

        return [
            'exercises.required' => $count,
            'exercises.between' => $count,
            'tagIds.max' => WorkoutContent::MAX_TAGS.' libellés au maximum.',
        ];
    }

    public function name(): string
    {
        return Text::trim($this->string('name')->toString());
    }

    public function scheduledDay(): ?DayOfWeek
    {
        return JsonEnum::parse(DayOfWeek::class, $this->input('scheduledDay'));
    }

    /** @return list<string> */
    public function tagIds(): array
    {
        /** @var list<string> */
        return $this->input('tagIds') ?? [];
    }

    public function isPublic(): bool
    {
        return $this->input('isPublic') === true;
    }

    public function isGlobal(): bool
    {
        return $this->input('isGlobal') === true;
    }

    /**
     * Lignes, dans l'ordre du tableau. $withIds : Id des lignes à conserver (PUT) ; ignorés à la création.
     *
     * @return list<Line>
     */
    public function lines(bool $withIds): array
    {
        /** @var list<array<string, mixed>> $lines */
        $lines = $this->input('exercises', []);

        return array_map(fn (array $line): array => [
            'id' => $withIds && is_string($line['id'] ?? null) ? $line['id'] : null,
            'exerciseId' => is_string($line['exerciseId'] ?? null) ? $line['exerciseId'] : '',
            'targetSets' => is_int($line['targetSets'] ?? null) ? $line['targetSets'] : null,
            'targetReps' => is_int($line['targetReps'] ?? null) ? $line['targetReps'] : null,
            'restTimeSeconds' => is_int($line['restTimeSeconds'] ?? null) ? $line['restTimeSeconds'] : null,
        ], $lines);
    }
}
