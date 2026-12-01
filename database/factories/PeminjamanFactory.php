<?php

namespace Database\Factories;

use App\Enums\StatusPeminjaman;
use App\Models\Inventaris;
use App\Models\Peminjaman;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Peminjaman>
 */
class PeminjamanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $mulai = now()->addDay()->setTime(9, 0);

        return [
            'nomor' => fake()->unique()->numerify('PGJ-2099-####'),
            'pemohon_id' => User::factory(),
            'inventaris_id' => Inventaris::factory(),
            'jumlah' => 1,
            'mulai' => $mulai,
            'selesai' => $mulai->copy()->addHours(2),
            'kegiatan' => 'Rapat koordinasi',
            'keperluan' => 'Kebutuhan rapat',
            'status' => StatusPeminjaman::Menunggu,
            'diajukan_pada' => now(),
        ];
    }

    public function status(StatusPeminjaman $status): static
    {
        return $this->state(fn (array $attributes) => ['status' => $status]);
    }
}
