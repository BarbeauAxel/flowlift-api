<?php

namespace Database\Factories;

use App\Models\Picture;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Picture>
 */
final class PictureFactory extends Factory
{
    protected $model = Picture::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'path' => 'pictures/'.Str::uuid7().'.jpg',
        ];
    }
}
