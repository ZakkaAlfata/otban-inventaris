<?php

use App\Enums\Peran;
use App\Enums\StatusPeminjaman;
use App\Support\DemoData;
use App\Support\Laporan;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/*
 * Pengembalian Inventaris (Pengelola) — Figma MOCKUP "14_Pengembalian", SKPL Tabel 4.13 & aturan bisnis 8.
 */
new #[Title('Pengembalian Inventaris')] class extends Component {
    #[Url]
    public ?string $pilih = null;

    public string $cari = '';

    public string $tanggal = '';

    public string $waktu = '';

    public int|string $jumlah = '';

    public string $kondisi = '';

    public string $kelengkapan = '';

    public string $catatan = '';

    public string $alasanBackdate = '';

    /**
     * Dijalankan pada setiap permintaan (termasuk aksi Livewire), bukan hanya saat halaman dibuka.
     */
    public function boot(): void
    {
        Peran::wajib(Peran::Pengelola);
    }

    public function mount(): void
    {
        $this->isiOtomatis();
    }

    /**
     * Peminjaman yang sedang berlangsung (label Terlambat ditentukan otomatis dari tanggal).
     */
    #[Computed]
    public function aktif(): Collection
    {
        return DemoData::peminjaman()
            ->whereIn('status', [StatusPeminjaman::SedangDipinjam, StatusPeminjaman::Terlambat])
            ->sortBy('selesai')
            ->values();
    }

    #[Computed]
    public function hasilCari(): Collection
    {
        $q = mb_strtolower(trim($this->cari));

        return $q === '' ? collect() : $this->aktif->filter(fn ($p) => str_contains(mb_strtolower($p['nomor'].' '.$p['pemohon']), $q))->values();
    }

    #[Computed]
    public function terpilih(): ?array
    {
        return $this->pilih ? $this->aktif->firstWhere('nomor', $this->pilih) : null;
    }

    #[Computed]
    public function waktuKembali(): ?CarbonImmutable
    {
        try {
            return CarbonImmutable::createFromFormat('Y-m-d H:i', $this->tanggal.' '.$this->waktu) ?: null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Pencatatan mundur: waktu kembali lebih dari 10 menit sebelum saat pencatatan. */
    #[Computed]
    public function backdate(): bool
    {
        return $this->waktuKembali !== null && $this->waktuKembali->lt(CarbonImmutable::now()->subMinutes(10));
    }

    #[Computed]
    public function terlambatMenit(): int
    {
        $p = $this->terpilih;

        return ($p && $this->waktuKembali && $this->waktuKembali->gt($p['selesai'])) ? (int) $p['selesai']->diffInMinutes($this->waktuKembali) : 0;
    }

    public function pilihPeminjaman(string $nomor): void
    {
        $this->pilih = $nomor;
        $this->reset('cari', 'kondisi', 'kelengkapan', 'catatan', 'alasanBackdate');
        $this->resetErrorBag();
        unset($this->terpilih);
        $this->isiOtomatis();
    }

    private function isiOtomatis(): void
    {
        $this->tanggal = now()->format('Y-m-d');
        $this->waktu = now()->format('H:i');
        $this->jumlah = $this->terpilih ? ($this->terpilih['jumlah_diserahkan'] ?? $this->terpilih['jumlah']) : '';
    }

    public function simpan(): void
    {
        $p = $this->terpilih;

        if (! $p) {
            $this->addError('pilih', 'Pilih peminjaman yang sedang dipinjam terlebih dahulu.');

            return;
        }

        $diserahkan = $p['jumlah_diserahkan'] ?? $p['jumlah'];

        $this->validate([
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'waktu' => ['required', 'date_format:H:i'],
            'jumlah' => ['required', 'integer', 'min:0', 'max:'.$diserahkan],
            'kondisi' => ['required', Rule::in(DemoData::kondisi())],
            'kelengkapan' => ['required', Rule::in(['Lengkap', 'Tidak lengkap'])],
            'catatan' => [Rule::requiredIf($this->kondisi !== 'Baik' || (int) $this->jumlah < $diserahkan || $this->kelengkapan === 'Tidak lengkap'), 'nullable', 'string', 'max:500'],
            'alasanBackdate' => [Rule::requiredIf($this->backdate), 'nullable', 'string', 'max:300'],
        ], [
            'jumlah.max' => "Jumlah dikembalikan tidak boleh melebihi jumlah diserahkan ({$diserahkan}).",
            'catatan.required' => 'Jelaskan kerusakan, kehilangan, atau kekurangan unit.',
            'alasanBackdate.required' => 'Alasan wajib diisi untuk pencatatan mundur (backdate).',
        ], ['kondisi' => 'kondisi inventaris']);

        $kembali = $this->waktuKembali;

        if ($kembali->gt(CarbonImmutable::now()->addMinutes(5))) {
            $this->addError('tanggal', 'Waktu pengembalian tidak boleh di masa depan.');

            return;
        }

        if ($p['diserahkan'] && $kembali->lt($p['diserahkan'])) {
            $this->addError('tanggal', 'Waktu pengembalian tidak boleh sebelum waktu penyerahan ('.$p['diserahkan']->translatedFormat('d M Y, H.i').').');

            return;
        }

        DemoData::ubahPeminjaman($p['nomor'], [
            'status' => StatusPeminjaman::Selesai,
            'dikembalikan' => $kembali,
            'waktu_dicatat' => CarbonImmutable::now(),
            'alasan_backdate' => $this->backdate ? trim($this->alasanBackdate) : null,
            'jumlah_kembali' => (int) $this->jumlah,
            'kondisi_kembali' => $this->kondisi,
            'kelengkapan_kembali' => $this->kelengkapan,
            'catatan_kembali' => trim($this->catatan) ?: null,
            'petugas_kembali' => auth()->user()->name,
            'terlambat_menit' => $this->terlambatMenit ?: null,
        ]);

        // Perbarui kondisi & jumlah inventaris (barang rusak tidak dihitung tersedia; yang hilang mengurangi total).
        $inv = DemoData::inventarisById($p['inventaris_id']);
        $hilang = $this->kondisi === 'Hilang' ? $diserahkan : $diserahkan - (int) $this->jumlah;
        $rusak = in_array($this->kondisi, ['Rusak Ringan', 'Rusak Berat'], true) ? (int) $this->jumlah : 0;

        if ($hilang > 0 || $rusak > 0) {
            $total = max(0, $inv['jumlah_total'] - $hilang);
            $tidakLayak = min($total, $inv['jumlah_tidak_layak'] + $rusak);
            DemoData::perbaruiInventaris($p['inventaris_id'], [
                'jumlah_total' => $total,
                'jumlah_tidak_layak' => $tidakLayak,
                'kondisi' => $rusak > 0 ? $this->kondisi : $inv['kondisi'],
                'status' => $rusak > 0 ? 'Perbaikan' : $inv['status'],
            ]);
        }

        if ($p['saya']) {
            DemoData::tambahNotifikasi('Pengembalian tercatat', "Pengembalian {$p['inventaris']} untuk {$p['nomor']} telah dicatat. Terima kasih.", $p['nomor']);
        }

        Flux::toast(variant: 'success', heading: 'Pengembalian tersimpan', text: "{$p['nomor']} berstatus Selesai".($this->terlambatMenit ? ' (terlambat '.Laporan::lama($this->terlambatMenit).').' : '.'));

        $this->reset('pilih', 'cari', 'kondisi', 'kelengkapan', 'catatan', 'alasanBackdate');
        unset($this->aktif, $this->terpilih);
        $this->isiOtomatis();
    }
}; ?>

<div>
    <x-page-heading title="Pengembalian Inventaris" breadcrumb="Pengembalian" />

    <form wire:submit="simpan" class="space-y-5" novalidate>
        {{-- Cari --}}
        <section class="card-otban px-5 pt-3 pb-5">
            <h2 class="text-sm font-semibold text-otban-text">Cari Peminjaman yang Sedang Dipinjam</h2>
            <div class="mt-3 grid gap-5 lg:grid-cols-[425px_1fr]">
                <div class="relative">
                    <label for="cari" class="label-otban text-xs!">Nomor Pengajuan / Pemohon</label>
                    <input id="cari" type="search" wire:model.live.debounce.300ms="cari" placeholder="Cari data peminjaman" class="input-otban h-[44px]!" autocomplete="off">
                    @if ($this->hasilCari->isNotEmpty())
                        <div class="absolute z-10 mt-1 w-full overflow-hidden rounded-[8px] border border-[#cbd5e1] bg-white shadow-lg">
                            @foreach ($this->hasilCari as $h)
                                <button type="button" wire:click="pilihPeminjaman('{{ $h['nomor'] }}')" class="block w-full px-3 py-2 text-start text-xs hover:bg-otban-row">
                                    {{ $h['nomor'] }} · {{ $h['pemohon'] }} · {{ $h['inventaris'] }}
                                </button>
                            @endforeach
                        </div>
                    @elseif (trim($cari) !== '')
                        <p class="mt-1 text-[11px] text-otban-muted">Tidak ada peminjaman aktif yang cocok.</p>
                    @endif
                </div>
                <div class="min-w-0">
                    <p class="mb-1.5 text-[11px] font-semibold text-otban-text">Atau pilih dari yang sedang dipinjam</p>
                    <div class="flex flex-wrap gap-2.5">
                        @forelse ($this->aktif as $a)
                            <button type="button" wire:click="pilihPeminjaman('{{ $a['nomor'] }}')" wire:key="chip-{{ $a['nomor'] }}"
                                    @class(['rounded-[8px] border bg-white p-3.5 text-xs text-otban-text hover:border-otban-link', 'border-otban-link ring-2 ring-otban-link/20' => $pilih === $a['nomor'], 'border-[#cbd5e1]' => $pilih !== $a['nomor']])>
                                {{ $a['nomor'] }} · {{ $a['pemohon'] }}@if ($a['status'] === \App\Enums\StatusPeminjaman::Terlambat) · <span class="font-semibold text-[#b91c1c]">Terlambat</span>@endif
                            </button>
                        @empty
                            <p class="text-xs text-otban-muted">Tidak ada peminjaman yang sedang berlangsung.</p>
                        @endforelse
                    </div>
                </div>
            </div>
            @error('pilih') <p class="mt-2 text-[12px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
        </section>

        @php($p = $this->terpilih)

        {{-- Data pengembalian --}}
        <section class="card-otban px-5 pt-3 pb-6">
            <h2 class="text-sm font-semibold text-otban-text">Data Pengembalian</h2>
            <div class="mt-3 grid gap-x-6 gap-y-4 md:grid-cols-3">
                <div>
                    <label for="tanggal" class="label-otban text-xs!">Tanggal Pengembalian</label>
                    <input id="tanggal" type="date" wire:model.live="tanggal" max="{{ now()->format('Y-m-d') }}" @class(['input-otban h-[44px]!', 'border-[#dc2626]!' => $errors->has('tanggal')])>
                </div>
                <div>
                    <label for="waktu" class="label-otban text-xs!">Waktu Pengembalian</label>
                    <input id="waktu" type="time" wire:model.live="waktu" class="input-otban h-[44px]!">
                </div>
                <div>
                    <p class="label-otban">Status Peminjaman</p>
                    @if (! $p)
                        <div class="flex h-[44px] items-center rounded-[10px] border border-[#e2e8f0] bg-otban-row px-3.5 text-[13px] text-otban-muted">Pilih peminjaman</div>
                    @elseif ($this->terlambatMenit > 0)
                        <div class="flex h-[44px] items-center rounded-[10px] border border-[#fecaca] bg-[#fef2f2] px-3.5 text-[13px] font-semibold text-[#b91c1c]">Terlambat · {{ \App\Support\Laporan::lama($this->terlambatMenit) }}</div>
                    @else
                        <div class="flex h-[44px] items-center rounded-[10px] border border-[#bbf7d0] bg-[#f0fdf4] px-3.5 text-[13px] font-semibold text-[#15803d]">Tepat waktu</div>
                    @endif
                    <p class="mt-1 text-[11px] text-otban-text">Otomatis dari tanggal jatuh tempo</p>
                </div>
            </div>
            <p class="mt-1 text-[11px] text-otban-text">Terisi otomatis saat disimpan; ubah hanya untuk pencatatan mundur (backdate).</p>
            @error('tanggal') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror

            @if ($this->backdate)
                <div class="mt-3 max-w-[757px]">
                    <label for="alasanBackdate" class="label-otban text-xs!">Alasan pencatatan mundur *</label>
                    <input id="alasanBackdate" type="text" wire:model="alasanBackdate" placeholder="Mis. barang dikembalikan kemarin sore, baru dicatat hari ini" @class(['input-otban h-[44px]!', 'border-[#dc2626]!' => $errors->has('alasanBackdate')])>
                    @error('alasanBackdate') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
                </div>
            @endif

            <div class="mt-4 grid gap-x-6 gap-y-4 md:grid-cols-[1fr_2fr]">
                <div>
                    <label for="jumlah" class="label-otban text-xs!">Jumlah Dikembalikan</label>
                    <div class="relative">
                        <input id="jumlah" type="number" min="0" wire:model="jumlah" @class(['input-otban h-[44px]! pe-24', 'border-[#dc2626]!' => $errors->has('jumlah')])>
                        @if ($p)<span class="pointer-events-none absolute inset-y-0 end-3 flex items-center text-xs text-otban-muted">dari {{ $p['jumlah_diserahkan'] ?? $p['jumlah'] }} unit</span>@endif
                    </div>
                    @error('jumlah') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
                </div>
                <div>
                    <p class="label-otban text-xs!">Data Peminjaman Terpilih</p>
                    @if ($p)
                        <p class="text-xs leading-[18px] text-otban-text">
                            {{ $p['nomor'] }} · {{ $p['inventaris'] }} · {{ $p['pemohon'] }}<br>
                            Jadwal kembali: {{ $p['selesai']->translatedFormat('d M Y, H.i') }}
                            @if ($p['diserahkan']) · Diserahkan: {{ $p['diserahkan']->translatedFormat('d M Y, H.i') }} @endif
                        </p>
                    @else
                        <p class="text-xs text-otban-muted">Belum ada peminjaman yang dipilih.</p>
                    @endif
                </div>
            </div>
        </section>

        {{-- Pemeriksaan kondisi --}}
        <section class="card-otban px-5 pt-3 pb-8">
            <h2 class="text-sm font-semibold text-otban-text">Pemeriksaan Kondisi Setelah Dikembalikan</h2>
            <div class="mt-3 grid gap-x-6 gap-y-4 md:grid-cols-[351fr_351fr_415fr]">
                <div>
                    <label for="kondisi" class="label-otban text-xs!">Kondisi Inventaris</label>
                    <select id="kondisi" wire:model.live="kondisi" @class(['input-otban h-[44px]!', 'border-[#dc2626]!' => $errors->has('kondisi')])>
                        <option value="">Baik / Rusak ringan / Rusak berat / Hilang</option>
                        @foreach (\App\Support\DemoData::kondisi() as $k)<option value="{{ $k }}">{{ $k }}</option>@endforeach
                    </select>
                    @error('kondisi') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="kelengkapan" class="label-otban text-xs!">Kelengkapan</label>
                    <select id="kelengkapan" wire:model.live="kelengkapan" @class(['input-otban h-[44px]!', 'border-[#dc2626]!' => $errors->has('kelengkapan')])>
                        <option value="">Lengkap / Tidak lengkap</option>
                        <option>Lengkap</option><option>Tidak lengkap</option>
                    </select>
                    @error('kelengkapan') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="catatan" class="label-otban text-xs!">Catatan Kerusakan/Kehilangan</label>
                    <input id="catatan" type="text" wire:model="catatan" placeholder="Jelaskan jika ada" @class(['input-otban h-[44px]!', 'border-[#dc2626]!' => $errors->has('catatan')])>
                    @error('catatan') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        <div class="flex flex-wrap items-center justify-between gap-4 px-5 pt-3">
            <p class="text-[11px] text-otban-text">Petugas penerima tercatat otomatis dari akun yang login ({{ auth()->user()->name }}).</p>
            <flux:button type="submit" variant="primary" class="btn-otban h-[40px] w-[191px]">Simpan Pengembalian</flux:button>
        </div>
    </form>
</div>
