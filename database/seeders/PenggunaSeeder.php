<?php

namespace Database\Seeders;

use App\Enums\Peran;
use App\Models\UnitKerja;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Akun contoh untuk ketiga peran. Semua password: "password".
 */
class PenggunaSeeder extends Seeder
{
    /**
     * @var list<array{nip: string, name: string, email: string, peran: Peran, jabatan: string, unit: string, aktif: bool}>
     */
    public const AKUN = [
        ['nip' => '198707122010121001', 'name' => 'Test User', 'email' => 'test@example.com', 'peran' => Peran::Pegawai, 'jabatan' => 'Staf Pelaksana', 'unit' => 'Bagian Tata Usaha', 'aktif' => true],
        ['nip' => '198102032005012002', 'name' => 'Siti Rahayu', 'email' => 'siti@otban3.go.id', 'peran' => Peran::Atasan, 'jabatan' => 'Kepala Bagian', 'unit' => 'Bagian Tata Usaha', 'aktif' => true],
        ['nip' => '198903042012121003', 'name' => 'Rudi Hartono', 'email' => 'rudi@otban3.go.id', 'peran' => Peran::Pengelola, 'jabatan' => 'Pengelola Inventaris', 'unit' => 'Subbagian Umum dan Kepegawaian', 'aktif' => true],
        ['nip' => '198701012009121004', 'name' => 'Andi Pratama', 'email' => 'andi@otban3.go.id', 'peran' => Peran::Pegawai, 'jabatan' => 'Staf Pelaksana', 'unit' => 'Bidang Pelayanan dan Pengoperasian Bandar Udara', 'aktif' => true],
        ['nip' => '199004052015031005', 'name' => 'Budi Santoso', 'email' => 'budi@otban3.go.id', 'peran' => Peran::Pegawai, 'jabatan' => 'Staf Pelaksana', 'unit' => 'Bidang Keamanan, Angkutan Udara dan Kelaikudaraan', 'aktif' => false],
    ];

    public function run(): void
    {
        $unit = UnitKerja::query()->pluck('id', 'nama');
        $password = Hash::make('password');

        foreach (self::AKUN as $akun) {
            User::updateOrCreate(['email' => $akun['email']], [
                'nip' => $akun['nip'],
                'name' => $akun['name'],
                'password' => $password,
                'email_verified_at' => now(),
                'peran' => $akun['peran'],
                'jabatan' => $akun['jabatan'],
                'unit_kerja_id' => $unit[$akun['unit']] ?? null,
                'aktif' => $akun['aktif'],
            ]);
        }
    }
}
