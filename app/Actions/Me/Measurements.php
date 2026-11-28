<?php

namespace App\Actions\Me;

use App\Enums\MeasurementType;
use App\Exceptions\NotFoundException;
use App\Models\Measurement;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Mesures corporelles (MeasurementService en C#) : poids en kg, taille en cm.
 */
final class Measurements
{
    /** Bornes incluses et unité de chaque type. */
    public const BOUNDS = [
        'Weight' => [20, 400, 'kg'],
        'Height' => [50, 260, 'cm'],
    ];

    /** Tolérance pour l'horloge du téléphone, un peu en avance sur celle du serveur. */
    public const FUTURE_TOLERANCE_MINUTES = 5;

    /** POST /me/measurements : measuredAt vaut maintenant par défaut ; une date avec décalage est enregistrée en UTC. */
    public function create(User $user, MeasurementType $type, int|float $value, ?CarbonImmutable $measuredAt): Measurement
    {
        $measurement = new Measurement;
        $measurement->forceFill([
            'user_id' => $user->id,
            'type' => $type,
            'value' => $value,
            'measured_at' => $measuredAt ?? now(),
        ])->save();

        return $measurement->refresh();
    }

    /**
     * GET /me/measurements : mesures d'un type, bornes incluses (converties en UTC), par measuredAt croissant
     * (à égalité, par date de création), pour les courbes.
     *
     * @return Collection<int, Measurement>
     */
    public function list(User $user, MeasurementType $type, ?CarbonImmutable $from, ?CarbonImmutable $to): Collection
    {
        return Measurement::query()
            ->where('user_id', $user->id)
            ->where('type', $type)
            ->when($from, fn ($query, CarbonImmutable $from) => $query->where('measured_at', '>=', (new Measurement)->fromDateTime($from)))
            ->when($to, fn ($query, CarbonImmutable $to) => $query->where('measured_at', '<=', (new Measurement)->fromDateTime($to)))
            ->orderBy('measured_at')
            ->orderBy('created_at')
            ->get();
    }

    /** DELETE /me/measurements/{id} : la mesure d'un autre, ou inexistante → 404 measurement_not_found. */
    public function delete(User $user, string $id): void
    {
        $deleted = Measurement::query()->whereKey($id)->where('user_id', $user->id)->delete();

        if ($deleted === 0) {
            throw new NotFoundException('Mesure introuvable.', 'measurement_not_found');
        }
    }
}
