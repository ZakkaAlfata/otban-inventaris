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
use Livewire\Attributes\Url;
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

    public int|string $tidakLayak = 0;

    public ?int $nonaktifId = null;

    #[Url(as: 'q')]
    public string $cari = '';

    #[Url(as: 'jenis')]
    public string $filterJenis = '';

    #[Url(as: 'kondisi')]
    public string $filterKondisi = '';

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
     * Daftar yang ditampilkan di tabel setelah pencarian dan filter jenis/kondisi (Storyboard 5.13).
     *
     * @return Collection<int, Inventaris>
     */
    #[Computed]
    public function tampil(): Collection
    {
        $cari = mb_strtolower(trim($this->cari));

        return $this->daftar
            ->when($cari !== '', fn (Collection $c) => $c->filter(fn (Inventaris $i): bool => str_contains(mb_strtolower($i->nama.' '.$i->kode.' '.$i->lokasi), $cari)))
            ->when($this->filterJenis !== '', fn (Collection $c) => $c->where('jenis_inventaris_id', (int) $this->filterJenis))
            ->when($this->filterKondisi !== '', fn (Collection $c) => $c->filter(fn (Inventaris $i): bool => $i->kondisi->value === $this->filterKondisi))
            ->values();
    }

    public function resetFilter(): void
    {
        $this->reset('cari', 'filterJenis', 'filterKondisi');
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
        $this->reset('ubahId', 'nama', 'jenis', 'jumlah', 'lokasi', 'kondisi', 'status', 'tidakLayak');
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
        $this->tidakLayak = $i->jumlah_tidak_layak;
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
            'tidakLayak' => ['nullable', 'integer', 'min:0', 'lte:jumlah'],
        ], [
            'tidakLayak.lte' => 'Unit tidak layak tidak boleh melebihi jumlah.',
        ], ['jenis' => 'kategori', 'tidakLayak' => 'unit tidak layak']);

        $kondisi = KondisiInventaris::from($this->kondisi);
        $status = StatusInventaris::from($this->status);
        $jumlah = (int) $this->jumlah;

        // Unit yang tidak dapat dipinjam (SKPL aturan bisnis 3): semua unit bila barang ditarik (Tidak Tersedia),
        // nol bila semuanya baik, selain itu sesuai isian; isian 0 pada barang rusak/perbaikan berarti semua unit.
        $tidakLayak = match (true) {
            $status === StatusInventaris::TidakTersedia => $jumlah,
            $kondisi === KondisiInventaris::Baik && $status === StatusInventaris::Tersedia => 0,
            default => (int) $this->tidakLayak ?: $jumlah,
        };

        // Barang yang seluruh unitnya tidak layak otomatis Tidak Tersedia; bila hanya sebagian, berstatus Perbaikan.
        if ($status === StatusInventaris::Tersedia && $tidakLayak > 0) {
            $status = $tidakLayak >= $jumlah ? StatusInventaris::TidakTersedia : StatusInventaris::Perbaikan;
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
            'jumlah_total' => $jumlah,
            'jumlah_tidak_layak' => $tidakLayak,
            'lokasi' => trim($this->lokasi),
            'kondisi' => $kondisi,
            'status' => $status,
        ])->save();

        Flux::toast(variant: 'success', text: $this->ubahId ? 'Data inventaris diperbarui.' : "Inventaris baru ditambahkan dengan kode {$inventaris->kode}.");

        $this->reset('ubahId', 'nama', 'jenis', 'jumlah', 'lokasi', 'kondisi', 'status', 'tidakLayak');
        unset($this->daftar, $this->tampil);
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
        unset($this->daftar, $this->tampil);
    }
}; ?>

<div>
    <x-page-heading title="Kelola Inventaris" breadcrumb="Kelola Inventaris" subtitle="Kelola data barang dan fasilitas yang dapat dipinjam.">
        <flux:button wire:click="tambah" variant="primary" class="btn-otban h-[38px] w-full sm:w-[250px]">+ Tambah Inventaris</flux:button>
    </x-page-heading>

    <div class="card-otban mb-4 grid gap-4 px-[18px] pt-3 pb-4 md:grid-cols-[1fr_220px_200px_auto] md:items-end">
        <div>
            <label for="cari" class="label-otban">Cari Inventaris</label>
            <input id="cari" type="search" wire:model.live.debounce.300ms="cari" placeholder="Nama, kode, atau lokasi" class="input-otban">
        </div>
        <div>
            <label for="filterJenis" class="label-otban">Kategori</label>
            <select id="filterJenis" wire:model.live="filterJenis" class="input-otban">
                <option value="">Semua kategori</option>
                @foreach ($this->jenisInventaris as $j)<option value="{{ $j->id }}">{{ $j->nama }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="filterKondisi" class="label-otban">Kondisi</label>
            <select id="filterKondisi" wire:model.live="filterKondisi" class="input-otban">
                <option value="">Semua kondisi</option>
                @foreach (\App\Enums\KondisiInventaris::cases() as $k)<option value="{{ $k->value }}">{{ $k->label() }}</option>@endforeach
            </select>
        </div>
        <div class="h-[38px] content-center">
            @if ($cari !== '' || $filterJenis !== '' || $filterKondisi !== '')
                <button type="button" wire:click="resetFilter" class="text-[13px] font-semibold text-otban-muted hover:text-otban-link">Reset</button>
            @endif
        </div>
    </div>

    <div class="overflow-x-auto" wire:loading.class="opacity-60">
        <table class="table-otban">
            <thead><tr><th>Kode</th><th>Nama Inventaris</th><th>Kategori</th><th>Lokasi</th><th>Jumlah</th><th>Kondisi</th><th>Status</th><th>Aksi</th></tr></thead>
            <tbody>
                @forelse ($this->tampil as $i)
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
                @empty
                    <tr><td colspan="8" class="py-8! text-center text-otban-muted">Data tidak ditemukan.</td></tr>
                @endforelse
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
            <div>
                <label for="tidakLayak" class="label-otban">Unit Tidak Layak</label>
                <input id="tidakLayak" type="number" min="0" wire:model="tidakLayak" @class(['input-otban', 'border-[#dc2626]!' => $errors->has('tidakLayak')])>
                @error('tidakLayak') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
            </div>
        </div>

        <p class="mt-2 text-[11px] text-otban-text">
            Bila hanya sebagian unit rusak atau diperbaiki, isi jumlahnya di Unit Tidak Layak; sisanya tetap bisa dipinjam.
            Isian 0 pada barang rusak/perbaikan berarti semua unit. Kondisi Baik + status Tersedia berarti semua unit layak.
        </p>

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
