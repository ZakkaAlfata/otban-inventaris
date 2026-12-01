<?php

namespace Database\Factories;

use App\Models\JenisInventaris;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JenisInventaris>
 */
class JenisInventarisFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nama' => fake()->unique()->numerify('Jenis Uji ###'),
            'prefiks_kode' => fake()->unique()->lexify('???'),
        ];
    }
}
