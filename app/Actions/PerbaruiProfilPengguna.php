<?php

namespace App\Actions;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Rules\Unique;

/**
 * Pembaruan akun oleh pengguna sendiri di halaman Profil (Figma 16, SKPL wireframe 5.2.17).
 */
class PerbaruiProfilPengguna
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Aturan validasi. Password saat ini diwajibkan bila email atau password diganti.
     *
     * @return array<string, array<int, Password|Unique|ValidationRule|array<mixed>|string>>
     */
    public function aturan(User $user, bool $gantiPassword, bool $perluKonfirmasi): array
    {
        $aturan = $this->profileRules($user->id);

        if ($gantiPassword) {
            $aturan['password'] = $this->passwordRules();
        }

        if ($perluKonfirmasi) {
            $aturan['current_password'] = $this->currentPasswordRules();
        }

        return $aturan;
    }

    /**
     * Simpan data yang sudah divalidasi.
     *
     * @param  array{name: string, email: string, password?: string}  $data
     */
    public function simpan(User $user, array $data): void
    {
        $user->fill(['name' => $data['name'], 'email' => $data['email']]);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        if (isset($data['password']) && $data['password'] !== '') {
            $user->password = $data['password'];
        }

        $user->save();
    }
}
