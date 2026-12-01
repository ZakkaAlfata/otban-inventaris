<?php

namespace Database\Factories;

use App\Enums\JenisUnit;
use App\Models\UnitKerja;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UnitKerja>
 */
class UnitKerjaFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nama' => fake()->unique()->numerify('Seksi Uji ####'),
            'jenis' => JenisUnit::Seksi,
            'induk_id' => null,
        ];
    }
}
