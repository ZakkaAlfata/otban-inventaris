<?php

use App\Enums\Peran;
use App\Models\UnitKerja;
use App\Models\User;
use App\Support\DemoData;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
 * Kelola Data Pengguna (Pengelola) — Figma MOCKUP "17_kelola_pengguna", SKPL Tabel 4.16 & Gambar 4.18.
 */
new #[Title('Kelola Data Pengguna')] class extends Component {
    public ?int $ubahId = null;

    public string $nip = '';

    public string $nama = '';

    public string $email = '';

    public string $unit = '';

    public string $jabatan = '';

    public string $peran = '';

    public ?string $passwordSementara = null;

    public string $namaTujuan = '';

    /**
     * Dijalankan pada setiap permintaan (termasuk aksi Livewire), bukan hanya saat halaman dibuka.
     */
    public function boot(): void
    {
        Peran::wajib(Peran::Pengelola);
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function daftar(): Collection
    {
        return User::query()->with('unitKerja')->orderBy('name')->get();
    }

    /**
     * @return Collection<int, UnitKerja>
     */
    #[Computed]
    public function unitKerja(): Collection
    {
        return UnitKerja::query()->orderBy('id')->get();
    }

    public function tambah(): void
    {
        $this->reset('ubahId', 'nip', 'nama', 'email', 'unit', 'jabatan', 'peran');
        $this->resetErrorBag();
        $this->js("document.getElementById('form-pengguna').scrollIntoView({behavior: 'smooth'}); document.getElementById('nip').focus()");
    }

    public function ubah(int $id): void
    {
        $u = User::findOrFail($id);
        $this->resetErrorBag();

        $this->ubahId = $u->id;
        $this->nip = (string) $u->nip;
        $this->nama = $u->name;
        $this->email = $u->email;
        $this->unit = (string) $u->unit_kerja_id;
        $this->jabatan = (string) $u->jabatan;
        $this->peran = $u->peran->value;
        $this->js("document.getElementById('form-pengguna').scrollIntoView({behavior: 'smooth'})");
    }

    public function simpan(): void
    {
        $this->email = Str::lower(trim($this->email));
        $this->nip = trim($this->nip);

        $this->validate([
            'nip' => ['required', 'regex:/^[0-9]{9,18}$/', Rule::unique('users', 'nip')->ignore($this->ubahId)],
            'nama' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->ubahId)],
            'unit' => ['required', Rule::exists('unit_kerja', 'id')],
            'jabatan' => ['required', Rule::in(DemoData::jabatan())],
            'peran' => ['required', Rule::enum(Peran::class)],
        ], [
            'nip.regex' => 'NIP berupa 9–18 digit angka.',
            'nip.unique' => 'NIP sudah terdaftar.',
            'email.unique' => 'Email sudah terdaftar.',
        ], ['peran' => 'role', 'unit' => 'unit kerja']);

        $pengguna = $this->ubahId ? User::findOrFail($this->ubahId) : new User;
        $diriSendiri = $pengguna->is(auth()->user());

        $pengguna->fill([
            'nip' => $this->nip,
            'name' => trim($this->nama),
            'email' => $this->email,
            'unit_kerja_id' => (int) $this->unit,
            'jabatan' => $this->jabatan,
            // Role akun sendiri tidak dapat diubah agar Pengelola tidak kehilangan akses tanpa sengaja.
            'peran' => $diriSendiri ? $pengguna->peran : Peran::from($this->peran),
        ]);

        if (! $pengguna->exists) {
            $this->passwordSementara = $this->buatPasswordSementara();
            $this->namaTujuan = $pengguna->name;
            $pengguna->password = $this->passwordSementara;
            $pengguna->email_verified_at = now();
        }

        $pengguna->save();

        if ($this->ubahId) {
            Flux::toast(variant: 'success', text: 'Data pengguna diperbarui.');
        } else {
            $this->modal('password-sementara')->show();
        }

        $this->reset('ubahId', 'nip', 'nama', 'email', 'unit', 'jabatan', 'peran');
        unset($this->daftar);
    }

    public function ubahAktif(int $id): void
    {
        $u = User::findOrFail($id);

        if ($u->is(auth()->user())) {
            Flux::toast(variant: 'warning', text: 'Akun Anda sendiri tidak dapat dinonaktifkan.');

            return;
        }

        $u->aktif = ! $u->aktif;
        $u->save();

        if (! $u->aktif) {
            $this->akhiriSesi($u);
        }

        Flux::toast(variant: 'success', text: $u->aktif ? "Akun {$u->name} diaktifkan kembali." : "Akun {$u->name} dinonaktifkan dan tidak dapat login.");
        unset($this->daftar);
    }

    /**
     * Ganti password pegawai dengan password sementara untuk disampaikan langsung (SKPL Tabel 4.16).
     */
    public function resetPassword(): void
    {
        if (! $this->ubahId) {
            $this->addError('nip', 'Pilih pengguna (Edit) terlebih dahulu untuk mereset password.');

            return;
        }

        $u = User::findOrFail($this->ubahId);
        $this->passwordSementara = $this->buatPasswordSementara();
        $this->namaTujuan = $u->name;
        $u->password = $this->passwordSementara;
        $u->save();

        if (! $u->is(auth()->user())) {
            $this->akhiriSesi($u);
        }

        $this->modal('password-sementara')->show();
    }

    private function buatPasswordSementara(): string
    {
        return 'Otban-'.Str::upper(Str::random(4)).random_int(10, 99);
    }

    /**
     * Keluarkan pengguna dari semua perangkat (sesi disimpan di database).
     */
    private function akhiriSesi(User $u): void
    {
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $u->id)->delete();
        }
    }
}; ?>

<div>
    <x-page-heading title="Kelola Data Pengguna" breadcrumb="Kelola Data Pengguna" subtitle="Kelola akun, unit kerja, jabatan, dan role pegawai yang dapat mengakses sistem.">
        <flux:button wire:click="tambah" variant="primary" class="btn-otban h-[38px] w-full sm:w-[250px]">+ Tambah Pengguna</flux:button>
    </x-page-heading>

    <div class="overflow-x-auto">
        <table class="table-otban">
            <thead><tr><th>NIP</th><th>Nama Pegawai</th><th>Unit Kerja</th><th>Jabatan</th><th>Role</th><th>Email</th><th>Status Akun</th><th>Aksi</th></tr></thead>
            <tbody>
                @foreach ($this->daftar as $u)
                    <tr wire:key="u-{{ $u->id }}" @class(['[&>td]:bg-[#eef3fb]!' => $ubahId === $u->id])>
                        <td class="py-[22px]!">{{ $u->nip ?? '-' }}</td>
                        <td>{{ $u->name }} @if ($u->is(auth()->user()))<span class="text-otban-muted">(Anda)</span>@endif</td>
                        <td>{{ $u->unitKerja->nama ?? '-' }}</td>
                        <td>{{ $u->jabatan ?? '-' }}</td>
                        <td>{{ $u->peran->labelSingkat() }}</td>
                        <td>{{ $u->email }}</td>
                        <td><x-pill :warna="$u->aktif ? 'hijau' : 'merah'">{{ $u->aktif ? 'Aktif' : 'Nonaktif' }}</x-pill></td>
                        <td class="space-x-3">
                            <button type="button" wire:click="ubah({{ $u->id }})" class="link-otban">Edit</button>
                            @unless ($u->is(auth()->user()))
                                <button type="button" wire:click="ubahAktif({{ $u->id }})" @class(['font-semibold hover:underline', 'text-[#b91c1c]' => $u->aktif, 'text-[#15803d]' => ! $u->aktif])>{{ $u->aktif ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                            @endunless
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <form id="form-pengguna" wire:submit="simpan" class="card-otban mt-5 w-full max-w-[560px] scroll-mt-24 px-[18px] pt-3 pb-3" novalidate>
        <h2 class="text-base font-semibold text-otban-text">{{ $ubahId ? 'Ubah Pengguna · '.$nama : 'Tambah / Ubah Pengguna' }}</h2>

        <div class="mt-2 grid gap-x-5 gap-y-3 sm:grid-cols-2 sm:pe-[22px]">
            <div>
                <label for="nip" class="label-otban">NIP</label>
                <input id="nip" type="text" inputmode="numeric" wire:model="nip" placeholder="Masukkan NIP" @class(['input-otban', 'border-[#dc2626]!' => $errors->has('nip')])>
                @error('nip') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="nama" class="label-otban">Nama Lengkap</label>
                <input id="nama" type="text" wire:model="nama" placeholder="Masukkan nama lengkap" @class(['input-otban', 'border-[#dc2626]!' => $errors->has('nama')])>
                @error('nama') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="email" class="label-otban">Email</label>
                <input id="email" type="email" wire:model="email" placeholder="Masukkan email" @class(['input-otban', 'border-[#dc2626]!' => $errors->has('email')])>
                @error('email') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="unit" class="label-otban">Unit Kerja</label>
                <select id="unit" wire:model="unit" @class(['input-otban', 'border-[#dc2626]!' => $errors->has('unit')])>
                    <option value="">Pilih unit kerja</option>
                    @foreach ($this->unitKerja as $o)<option value="{{ $o->id }}">{{ $o->nama }}</option>@endforeach
                </select>
                @error('unit') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="jabatan" class="label-otban">Jabatan</label>
                <select id="jabatan" wire:model="jabatan" @class(['input-otban', 'border-[#dc2626]!' => $errors->has('jabatan')])>
                    <option value="">Pilih jabatan</option>
                    @foreach (\App\Support\DemoData::jabatan() as $o)<option value="{{ $o }}">{{ $o }}</option>@endforeach
                </select>
                @error('jabatan') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="peran" class="label-otban">Role</label>
                <select id="peran" wire:model="peran" @disabled($ubahId === auth()->id()) @class(['input-otban disabled:bg-otban-row', 'border-[#dc2626]!' => $errors->has('peran')])>
                    <option value="">Pegawai / Atasan/Kabag / Pengelola</option>
                    @foreach (\App\Enums\Peran::cases() as $p)<option value="{{ $p->value }}">{{ $p->labelSingkat() }}</option>@endforeach
                </select>
                @error('peran') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
            </div>
        </div>

        <p class="mt-2 text-[11px] text-otban-text">Password awal dibuat otomatis saat pengguna baru disimpan. Reset Password dipakai jika pegawai lupa password; sampaikan password sementara secara langsung.</p>

        <div class="mt-3 flex justify-end gap-3 sm:pe-[22px]">
            @if ($ubahId)
                <button type="button" wire:click="tambah" class="h-[38px] rounded-[8px] px-3 text-[13px] font-semibold text-otban-muted hover:text-otban-link">Batal</button>
            @endif
            <button type="button" wire:click="resetPassword" class="h-[38px] w-[170px] rounded-[8px] border border-otban-link bg-white text-[13px] font-semibold text-otban-link hover:bg-[#eef3fb] disabled:opacity-50" @disabled(! $ubahId)>Reset Password</button>
            <flux:button type="submit" variant="primary" class="btn-otban h-[38px] w-[170px]">Simpan</flux:button>
        </div>
    </form>

    <flux:modal name="password-sementara" class="w-full max-w-md">
        <div class="space-y-4">
            <h3 class="text-lg font-bold text-otban-ink">Password sementara untuk {{ $namaTujuan }}</h3>
            <p class="text-[13px] text-otban-text">Sampaikan password berikut kepada pegawai secara langsung. Pegawai sebaiknya segera menggantinya melalui menu Profil.</p>
            <div class="flex items-center justify-between gap-3 rounded-[10px] border border-[#cbd5e1] bg-otban-row px-4 py-3">
                <code class="text-lg font-semibold tracking-wider text-otban-ink">{{ $passwordSementara }}</code>
                <flux:button size="sm" icon="clipboard" x-on:click="navigator.clipboard.writeText('{{ $passwordSementara }}'); $el.textContent = 'Tersalin'">Salin</flux:button>
            </div>
            <div class="flex justify-end"><flux:modal.close><flux:button variant="primary" class="btn-otban">Selesai</flux:button></flux:modal.close></div>
        </div>
    </flux:modal>
</div>
