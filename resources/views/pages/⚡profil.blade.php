<?php

use App\Actions\PerbaruiProfilPengguna;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
 * Profil Pengguna — Figma MOCKUP "16_profil_pengguna", SKPL storyboard 5.15 & wireframe 5.2.17.
 * Nama, email, dan password disimpan langsung ke tabel users.
 */
new #[Title('Profil Pengguna')] class extends Component {
    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public string $current_password = '';

    public function mount(): void
    {
        $this->name = Auth::user()->name;
        $this->email = Auth::user()->email;
    }

    /** Password saat ini diminta bila password atau email diubah. */
    public function perluKonfirmasi(): bool
    {
        return $this->password !== '' || Str::lower(trim($this->email)) !== Auth::user()->email;
    }

    public function simpan(PerbaruiProfilPengguna $aksi): void
    {
        $user = Auth::user();
        $this->email = Str::lower(trim($this->email));

        $data = $this->validate($aksi->aturan($user, $this->password !== '', $this->perluKonfirmasi()), attributes: [
            'name' => 'nama lengkap',
            'password' => 'password baru',
            'current_password' => 'password saat ini',
        ]);

        $aksi->simpan($user, $data);

        $this->reset('password', 'password_confirmation', 'current_password');
        Flux::toast(variant: 'success', text: 'Perubahan akun berhasil disimpan.');
    }
}; ?>

<div>
    <x-page-heading title="Profil Pengguna" breadcrumb="Profil Pengguna" />

    @php($i = auth()->user())
    <section class="card-otban px-[18px] pt-3 pb-5">
        <h2 class="text-base font-semibold text-otban-text">Informasi Pengguna</h2>
        <div class="mt-4 flex flex-wrap items-start gap-6 ps-2">
            <div class="flex size-[105px] shrink-0 items-center justify-center rounded-full border-2 border-[#c7d2fe] bg-[#e8edfb] text-3xl font-semibold text-otban-navy" aria-hidden="true">
                {{ auth()->user()->initials() }}
            </div>
            <dl class="grid gap-x-16 gap-y-3 sm:grid-cols-2">
                <div><dt class="text-[13px] font-semibold text-otban-text">Nama Lengkap</dt><dd class="mt-1 text-base text-otban-text">{{ auth()->user()->name }}</dd></div>
                <div><dt class="text-[13px] font-semibold text-otban-text">Role</dt><dd class="mt-1 text-[15px] text-otban-text">{{ $i->peran->label() }}</dd></div>
                <div><dt class="text-[13px] font-semibold text-otban-text">NIP / Username</dt><dd class="mt-1 text-[15px] text-otban-text">{{ $i->nip ?? '-' }}</dd></div>
                <div><dt class="text-[13px] font-semibold text-otban-text">Jabatan</dt><dd class="mt-1 text-[15px] text-otban-text">{{ $i->jabatan ?? '-' }}</dd></div>
                <div><dt class="text-[13px] font-semibold text-otban-text">Unit Kerja</dt><dd class="mt-1 text-[15px] text-otban-text">{{ $i->unitKerja->nama ?? '-' }}</dd></div>
                <div><dt class="text-[13px] font-semibold text-otban-text">Email</dt><dd class="mt-1 text-[15px] text-otban-text">{{ auth()->user()->email }}</dd></div>
            </dl>
        </div>
        <p class="mt-4 text-[11px] text-otban-muted">NIP, unit kerja, jabatan, dan role dikelola oleh Pengelola Inventaris melalui menu Kelola Pengguna.</p>
    </section>

    <form wire:submit="simpan" class="card-otban mt-6 w-full max-w-[800px] px-5 pt-3 pb-5" novalidate>
        <h2 class="text-base font-semibold text-otban-text">Pengaturan Akun</h2>
        <div class="mt-3 grid gap-x-5 gap-y-4 sm:grid-cols-2 sm:pe-[60px]">
            @foreach ([['name', 'Nama Lengkap', 'text', 'Masukkan nama', 'name'], ['email', 'Email', 'email', 'Masukkan email', 'email'], ['password', 'Password Baru', 'password', 'Masukkan password baru', 'new-password'], ['password_confirmation', 'Konfirmasi Password', 'password', 'Ulangi password', 'new-password']] as [$f, $label, $tipe, $ph, $ac])
                <div>
                    <label for="{{ $f }}" class="label-otban">{{ $label }}</label>
                    <input id="{{ $f }}" type="{{ $tipe }}" wire:model.live.blur="{{ $f }}" placeholder="{{ $ph }}" autocomplete="{{ $ac }}" @class(['input-otban', 'border-[#dc2626]!' => $errors->has($f)])>
                    @error($f) <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
                </div>
            @endforeach

            @if ($this->perluKonfirmasi())
                <div class="sm:col-span-2 sm:max-w-[calc(50%-10px)]">
                    <label for="current_password" class="label-otban">Password Saat Ini</label>
                    <input id="current_password" type="password" wire:model="current_password" placeholder="Wajib untuk mengganti email/password" autocomplete="current-password" @class(['input-otban', 'border-[#dc2626]!' => $errors->has('current_password')])>
                    @error('current_password') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
                </div>
            @endif
        </div>
        <p class="mt-2 text-[11px] text-otban-muted">Kosongkan password bila tidak ingin mengubahnya.</p>
        <div class="mt-2 flex justify-end sm:pe-[60px]">
            <flux:button type="submit" variant="primary" class="btn-otban h-[38px] w-[150px]">Simpan Perubahan</flux:button>
        </div>
    </form>
</div>
