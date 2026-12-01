<?php

namespace Database\Factories;

use App\Enums\KondisiInventaris;
use App\Enums\StatusInventaris;
use App\Models\Inventaris;
use App\Models\JenisInventaris;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Inventaris>
 */
class InventarisFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kode' => fake()->unique()->bothify('UJ-####'),
            'nama' => fake()->words(2, asText: true),
            'jenis_inventaris_id' => JenisInventaris::factory(),
            'lokasi' => 'Gudang Umum',
            'jumlah_total' => 3,
            'jumlah_tidak_layak' => 0,
            'kondisi' => KondisiInventaris::Baik,
            'status' => StatusInventaris::Tersedia,
            'aktif' => true,
        ];
    }

    public function nonaktif(): static
    {
        return $this->state(fn (array $attributes) => ['aktif' => false]);
    }
}
