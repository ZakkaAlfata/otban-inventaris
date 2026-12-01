<?php

use App\Enums\KondisiInventaris;
use App\Enums\Peran;
use App\Enums\StatusInventaris;
use App\Models\Inventaris;
use App\Models\JenisInventaris;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
 * Kelola Inventaris (Pengelola) — Figma MOCKUP "12_kelola_inventaris", SKPL Tabel 4.15 & Gambar 4.14.
 */
new #[Title('Kelola Inventaris')] class extends Component {
    public ?int $ubahId = null;

    public string $nama = '';

    public string $jenis = '';

    public int|string $jumlah = '';

    public string $lokasi = '';

    public string $kondisi = 'baik';

    public string $status = 'tersedia';

    public ?int $nonaktifId = null;

    /**
     * Dijalankan pada setiap permintaan (termasuk aksi Livewire), bukan hanya saat halaman dibuka.
     */
    public function boot(): void
    {
        Peran::wajib(Peran::Pengelola);
    }

    /**
     * @return Collection<int, Inventaris>
     */
    #[Computed]
    public function daftar(): Collection
    {
        return Inventaris::query()->with('jenis')->orderBy('kode')->get();
    }

    /**
     * @return Collection<int, JenisInventaris>
     */
    #[Computed]
    public function jenisInventaris(): Collection
    {
        return JenisInventaris::query()->orderBy('id')->get();
    }

    public function tambah(): void
    {
        $this->reset('ubahId', 'nama', 'jenis', 'jumlah', 'lokasi', 'kondisi', 'status');
        $this->resetErrorBag();
        $this->js("document.getElementById('form-inventaris').scrollIntoView({behavior: 'smooth'}); document.getElementById('nama').focus()");
    }

    public function ubah(int $id): void
    {
        $i = Inventaris::findOrFail($id);
        $this->resetErrorBag();

        $this->ubahId = $i->id;
        $this->nama = $i->nama;
        $this->jenis = (string) $i->jenis_inventaris_id;
        $this->jumlah = $i->jumlah_total;
        $this->lokasi = $i->lokasi;
        $this->kondisi = $i->kondisi->value;
        $this->status = $i->status->value;
        $this->js("document.getElementById('form-inventaris').scrollIntoView({behavior: 'smooth'})");
    }

    public function simpan(): void
    {
        $this->validate([
            'nama' => ['required', 'string', 'max:120'],
            'jenis' => ['required', Rule::exists('jenis_inventaris', 'id')],
            'jumlah' => ['required', 'integer', 'min:1', 'max:9999'],
            'lokasi' => ['required', 'string', 'max:120'],
            'kondisi' => ['required', Rule::enum(KondisiInventaris::class)],
            'status' => ['required', Rule::enum(StatusInventaris::class)],
        ], attributes: ['jenis' => 'kategori']);

        // Kondisi rusak/hilang atau status selain Tersedia otomatis membuat barang Tidak Tersedia (catatan Figma).
        $kondisi = KondisiInventaris::from($this->kondisi);
        $status = StatusInventaris::from($this->status);
        $tidakLayak = $kondisi !== KondisiInventaris::Baik || $status !== StatusInventaris::Tersedia;

        if ($tidakLayak && $status === StatusInventaris::Tersedia) {
            $status = StatusInventaris::TidakTersedia;
        }

        $inventaris = $this->ubahId ? Inventaris::findOrFail($this->ubahId) : new Inventaris;
        $jenis = JenisInventaris::findOrFail((int) $this->jenis);

        // Kode mengikuti jenis: dibuat saat barang baru atau saat jenisnya diganti.
        if (! $inventaris->exists || $inventaris->jenis_inventaris_id !== $jenis->id) {
            $inventaris->kode = $jenis->kodeBerikutnya();
        }

        $inventaris->fill([
            'nama' => trim($this->nama),
            'jenis_inventaris_id' => $jenis->id,
            'jumlah_total' => (int) $this->jumlah,
            'jumlah_tidak_layak' => $tidakLayak ? (int) $this->jumlah : 0,
            'lokasi' => trim($this->lokasi),
            'kondisi' => $kondisi,
            'status' => $status,
        ])->save();

        Flux::toast(variant: 'success', text: $this->ubahId ? 'Data inventaris diperbarui.' : "Inventaris baru ditambahkan dengan kode {$inventaris->kode}.");

        $this->reset('ubahId', 'nama', 'jenis', 'jumlah', 'lokasi', 'kondisi', 'status');
        unset($this->daftar);
    }

    public function konfirmasiNonaktif(int $id): void
    {
        $this->nonaktifId = $id;
        $this->modal('nonaktifkan')->show();
    }

    public function ubahAktif(int $id, bool $aktif): void
    {
        Inventaris::findOrFail($id)->update(['aktif' => $aktif]);
        $this->modal('nonaktifkan')->close();
        Flux::toast(variant: 'success', text: $aktif ? 'Inventaris diaktifkan kembali.' : 'Inventaris dinonaktifkan dan tidak tampil pada pengajuan baru.');
        unset($this->daftar);
    }
}; ?>

<div>
    <x-page-heading title="Kelola Inventaris" breadcrumb="Kelola Inventaris" subtitle="Kelola data barang dan fasilitas yang dapat dipinjam.">
        <flux:button wire:click="tambah" variant="primary" class="btn-otban h-[38px] w-full sm:w-[250px]">+ Tambah Inventaris</flux:button>
    </x-page-heading>

    <div class="overflow-x-auto">
        <table class="table-otban">
            <thead><tr><th>Kode</th><th>Nama Inventaris</th><th>Kategori</th><th>Lokasi</th><th>Jumlah</th><th>Kondisi</th><th>Status</th><th>Aksi</th></tr></thead>
            <tbody>
                @foreach ($this->daftar as $i)
                    <tr wire:key="inv-{{ $i->id }}" @class(['opacity-60' => ! $i->aktif, '[&>td]:bg-[#eef3fb]!' => $ubahId === $i->id])>
                        <td class="py-[22px]!">{{ $i->kode }}</td>
                        <td>{{ $i->nama }}</td>
                        <td>{{ $i->jenis->nama }}</td>
                        <td>{{ $i->lokasi }}</td>
                        <td>{{ $i->jumlah_total }}@if ($i->jumlah_tidak_layak > 0 && $i->jumlah_tidak_layak < $i->jumlah_total) <span class="text-[11px] text-otban-muted">({{ $i->jumlah_tidak_layak }} tidak layak)</span>@endif</td>
                        <td><x-pill :warna="$i->kondisi === \App\Enums\KondisiInventaris::Baik ? 'hijau' : 'merah'">{{ $i->kondisi->label() }}</x-pill></td>
                        <td>
                            @if (! $i->aktif)
                                <x-pill warna="abu">Nonaktif</x-pill>
                            @else
                                <x-pill :warna="match ($i->status) { \App\Enums\StatusInventaris::Tersedia => 'hijau', \App\Enums\StatusInventaris::Perbaikan => 'kuning', default => 'merah' }">{{ $i->status->label() }}</x-pill>
                            @endif
                        </td>
                        <td class="space-x-3">
                            <button type="button" wire:click="ubah({{ $i->id }})" class="link-otban">Edit</button>
                            @if ($i->aktif)
                                <button type="button" wire:click="konfirmasiNonaktif({{ $i->id }})" class="font-semibold text-[#b91c1c] hover:underline">Nonaktifkan</button>
                            @else
                                <button type="button" wire:click="ubahAktif({{ $i->id }}, true)" class="font-semibold text-[#15803d] hover:underline">Aktifkan</button>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- Form tambah / ubah --}}
    <form id="form-inventaris" wire:submit="simpan" class="card-otban mt-5 w-full max-w-[672px] scroll-mt-24 px-[18px] pt-3 pb-3" novalidate>
        <h2 class="text-base font-semibold text-otban-text">
            {{ $ubahId ? 'Ubah Inventaris · '.$this->daftar->firstWhere('id', $ubahId)?->kode : 'Tambah / Ubah Inventaris' }}
        </h2>

        <div class="mt-2 grid gap-x-11 gap-y-3 sm:grid-cols-2">
            @foreach ([
                ['nama', 'Nama Inventaris', 'text', 'Masukkan nama'],
                ['jenis', 'Kategori', 'select', 'Pilih kategori'],
                ['jumlah', 'Jumlah', 'number', 'Masukkan jumlah'],
                ['lokasi', 'Lokasi', 'text', 'Masukkan lokasi'],
            ] as [$field, $label, $tipe, $ph])
                <div>
                    <label for="{{ $field }}" class="label-otban">{{ $label }}</label>
                    @if ($tipe === 'select')
                        <select id="{{ $field }}" wire:model="{{ $field }}" @class(['input-otban', 'border-[#dc2626]!' => $errors->has($field)])>
                            <option value="">{{ $ph }}</option>
                            @foreach ($this->jenisInventaris as $j)<option value="{{ $j->id }}">{{ $j->nama }}</option>@endforeach
                        </select>
                    @else
                        <input id="{{ $field }}" type="{{ $tipe }}" wire:model="{{ $field }}" placeholder="{{ $ph }}" @if ($tipe === 'number') min="1" @endif @class(['input-otban', 'border-[#dc2626]!' => $errors->has($field)])>
                    @endif
                    @error($field) <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
                </div>
            @endforeach

            <div>
                <label for="kondisi" class="label-otban">Kondisi</label>
                <select id="kondisi" wire:model="kondisi" class="input-otban">
                    @foreach (\App\Enums\KondisiInventaris::cases() as $k)<option value="{{ $k->value }}">{{ $k->label() }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="status" class="label-otban">Status</label>
                <select id="status" wire:model="status" class="input-otban">
                    @foreach (\App\Enums\StatusInventaris::cases() as $s)<option value="{{ $s->value }}">{{ $s->label() }}</option>@endforeach
                </select>
            </div>
        </div>

        <p class="mt-2 text-[11px] text-otban-text">Kondisi rusak atau status perbaikan otomatis membuat barang Tidak Tersedia.</p>

        <div class="mt-3 flex justify-end gap-3 sm:pe-[130px]">
            @if ($ubahId)
                <button type="button" wire:click="tambah" class="h-[38px] rounded-[8px] border border-[#cbd5e1] bg-[#f1f5f9] px-5 text-[13px] font-semibold text-[#334155] hover:bg-[#e8edf4]">Batal</button>
            @endif
            <flux:button type="submit" variant="primary" class="btn-otban h-[38px] w-[170px]">Simpan</flux:button>
        </div>
    </form>

    <flux:modal name="nonaktifkan" class="w-full max-w-md">
        @if ($nonaktifId && ($i = $this->daftar->firstWhere('id', $nonaktifId)))
            <div class="space-y-4">
                <h3 class="text-lg font-bold text-otban-ink">Nonaktifkan {{ $i->nama }}?</h3>
                <p class="text-[13px] text-otban-text">Inventaris tidak akan tampil pada daftar dan pengajuan baru. Riwayat peminjaman yang sudah ada tetap tersimpan.</p>
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button>Batal</flux:button></flux:modal.close>
                    <flux:button wire:click="ubahAktif({{ $i->id }}, false)" variant="danger">Ya, Nonaktifkan</flux:button>
                </div>
            </div>
        @endif
    </flux:modal>
</div>
