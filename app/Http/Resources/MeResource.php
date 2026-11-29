<?php

namespace App\Http\Resources;

use App\Actions\Me\Profile;
use App\Services\Storage\FileStorage;
use App\Support\Json;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Profil (MeResponse en C#), dans cet ordre (vérifié par un test) : id, username, email, birthDate, weeklyGoal,
 * timeZone, friendCode, avatarUrl, hasPassword, googleLinked, roles, createdAt, latestWeight, latestHeight.
 *
 * @property-read Profile $resource
 */
final class MeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $this->resource->user;
        $avatar = $user->avatarPicture;

        return [
            'id' => $user->id,
            'username' => $user->username,
            'email' => $user->email,
            'birthDate' => $user->birth_date?->format('Y-m-d'),
            'weeklyGoal' => $user->weekly_goal,
            'timeZone' => $user->time_zone,
            'friendCode' => $user->friend_code,
            'avatarUrl' => $avatar === null ? null : app(FileStorage::class)->publicUrl($avatar->path),
            'hasPassword' => $user->password_hash !== null,
            'googleLinked' => $user->google_id !== null,
            'roles' => $this->resource->roles,
            'createdAt' => Json::date($user->created_at),
            'latestWeight' => $this->resource->latestWeight === null ? null : MeasurementResource::shape($this->resource->latestWeight),
            'latestHeight' => $this->resource->latestHeight === null ? null : MeasurementResource::shape($this->resource->latestHeight),
        ];
    }
}
