<?php

use App\Enums\Peran;
use App\Support\DemoData;
use App\Support\Laporan;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/*
 * Laporan (Pengelola) — Figma MOCKUP "15_laporan", SKPL Tabel 4.17 & aturan bisnis 11 (default 30 hari terakhir).
 */
new #[Title('Laporan')] class extends Component {
    #[Url]
    public string $mulai = '';

    #[Url]
    public string $selesai = '';

    #[Url]
    public string $jenis = 'daftar';

    #[Url]
    public string $unit = '';

    #[Url]
    public string $kategori = '';

    /**
     * Dijalankan pada setiap permintaan (termasuk aksi Livewire), bukan hanya saat halaman dibuka.
     */
    public function boot(): void
    {
        Peran::wajib(Peran::Pengelola);
    }

    public function mount(): void
    {
        $this->mulai = $this->mulai ?: CarbonImmutable::today()->subDays(30)->format('Y-m-d');
        $this->selesai = $this->selesai ?: CarbonImmutable::today()->format('Y-m-d');
    }

    public function rentang(int $hari): void
    {
        $this->mulai = CarbonImmutable::today()->subDays($hari)->format('Y-m-d');
        $this->selesai = CarbonImmutable::today()->format('Y-m-d');
    }

    public function tampilkan(): void
    {
        $this->validate([
            'mulai' => ['required', 'date_format:Y-m-d'],
            'selesai' => ['required', 'date_format:Y-m-d', 'after_or_equal:mulai'],
        ], ['selesai.after_or_equal' => 'Tanggal selesai harus sama atau setelah tanggal mulai.']);

        unset($this->laporan);
    }

    #[Computed]
    public function laporan(): array
    {
        try {
            $mulai = CarbonImmutable::createFromFormat('Y-m-d', $this->mulai)->startOfDay();
            $selesai = CarbonImmutable::createFromFormat('Y-m-d', $this->selesai)->startOfDay();
        } catch (\Throwable) {
            [$mulai, $selesai] = [CarbonImmutable::today()->subDays(30), CarbonImmutable::today()];
        }

        return Laporan::buat($this->jenis, $mulai, $selesai, $this->unit, $this->kategori);
    }

    public function hariAktif(): ?int
    {
        if ($this->selesai !== CarbonImmutable::today()->format('Y-m-d')) {
            return null;
        }

        return match ($this->mulai) {
            CarbonImmutable::today()->subDays(7)->format('Y-m-d') => 7,
            CarbonImmutable::today()->subDays(30)->format('Y-m-d') => 30,
            default => null,
        };
    }
}; ?>

<div>
    <x-page-heading title="Laporan" breadcrumb="Laporan" subtitle="Pilih periode dan jenis laporan, kemudian tampilkan atau unduh hasilnya." />

    <form wire:submit="tampilkan" class="card-otban px-[18px] pt-2 pb-3" novalidate>
        <h2 class="text-base font-semibold text-otban-text">Filter Laporan</h2>
        <div class="mt-2 grid gap-x-5 gap-y-3 md:grid-cols-2 xl:grid-cols-[200fr_200fr_220fr_200fr_200fr_1fr] xl:items-start">
            <div>
                <label for="mulai" class="label-otban">Tanggal Mulai</label>
                <input id="mulai" type="date" wire:model="mulai" @class(['input-otban', 'border-[#dc2626]!' => $errors->has('mulai')])>
                <p class="mt-1.5 text-[11px] text-otban-text">Default: 30 hari terakhir, dapat diubah.</p>
            </div>
            <div>
                <label for="selesai" class="label-otban">Tanggal Selesai</label>
                <input id="selesai" type="date" wire:model="selesai" @class(['input-otban', 'border-[#dc2626]!' => $errors->has('selesai')])>
                <div class="mt-1.5 flex items-center gap-2 text-[11px] text-otban-text">
                    Rentang cepat:
                    @foreach ([7, 30] as $h)
                        <button type="button" wire:click="rentang({{ $h }})"
                                @class(['h-[22px] rounded-[8px] px-3 font-semibold', 'btn-otban text-white' => $this->hariAktif() === $h, 'border border-otban-link bg-white text-otban-link' => $this->hariAktif() !== $h])>{{ $h }} hari</button>
                    @endforeach
                </div>
                @error('selesai') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="jenis" class="label-otban">Jenis Laporan</label>
                <select id="jenis" wire:model="jenis" class="input-otban">
                    @foreach (\App\Support\Laporan::jenis() as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="unit" class="label-otban">Unit Kerja</label>
                <select id="unit" wire:model="unit" class="input-otban">
                    <option value="">Semua</option>
                    @foreach (\App\Support\DemoData::unitKerja() as $u)<option value="{{ $u }}">{{ $u }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="kategori" class="label-otban">Jenis Inventaris</label>
                <select id="kategori" wire:model="kategori" class="input-otban">
                    <option value="">Semua</option>
                    @foreach (\App\Support\DemoData::jenis() as $j)<option value="{{ $j }}">{{ $j }}</option>@endforeach
                </select>
            </div>
            <div class="xl:pt-[21px]">
                <flux:button type="submit" variant="primary" class="btn-otban h-[38px] w-full">Tampilkan</flux:button>
            </div>
        </div>
    </form>

    @php($l = $this->laporan)

    <h2 class="section-title-otban mt-6 mb-3">Ringkasan Peminjaman</h2>
    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-4">
        @foreach (array_values($l['ringkasan']) as $i => $nilai)
            <x-stat-card ringkas :value="$nilai" :label="array_keys($l['ringkasan'])[$i]" :color="['#1e3a8a', '#0f766e', '#a16207', '#9d174d'][$i]" />
        @endforeach
    </div>

    {{-- Grafik batang horizontal satu seri: nilai ditulis di ujung batang, detail di tabel rekap. --}}
    @php($puncak = max(1, ...array_column($l['grafik'], 'nilai')))
    <h2 class="section-title-otban mt-7 mb-3">Grafik Jumlah Peminjaman per Jenis Inventaris</h2>
    <figure class="card-otban px-[18px] py-4" role="img"
            aria-label="Jumlah peminjaman per jenis inventaris, {{ $l['periode'] }}: {{ collect($l['grafik'])->map(fn ($g) => $g['label'].' '.$g['nilai'])->implode(', ') }}">
        <div class="space-y-3" wire:loading.class="opacity-60">
            @foreach ($l['grafik'] as $g)
                <div class="group grid grid-cols-[minmax(120px,190px)_1fr] items-center gap-3" title="{{ $g['label'] }}: {{ $g['nilai'] }} peminjaman">
                    <span class="truncate text-[13px] text-otban-text">{{ $g['label'] }}</span>
                    <div class="flex items-center gap-2">
                        @if ($g['nilai'] > 0)
                            <div class="h-[18px] rounded-e-[4px] bg-[#102a83] transition-opacity group-hover:opacity-80" style="width: {{ round($g['nilai'] / $puncak * 100, 2) }}%"></div>
                        @endif
                        <span class="text-[12px] font-semibold text-otban-ink">{{ $g['nilai'] }}</span>
                    </div>
                </div>
            @endforeach
        </div>
        <figcaption class="mt-3 text-[11px] text-otban-muted">Berdasarkan tanggal mulai peminjaman pada periode {{ $l['periode'] }}. Rincian angka tersedia pada laporan "Rekap per Jenis Inventaris".</figcaption>
    </figure>

    <div class="mt-7 mb-3 flex flex-wrap items-end justify-between gap-2">
        <h2 class="section-title-otban">Hasil Laporan</h2>
        <p class="text-xs text-otban-muted">{{ $l['judul'] }} · {{ $l['periode'] }}</p>
    </div>

    <div class="overflow-x-auto" wire:loading.class="opacity-60">
        <table class="table-otban">
            <thead><tr>@foreach ($l['kolom'] as $k)<th>{{ $k }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse ($l['baris'] as $baris)
                    <tr>
                        @foreach ($baris as $sel)
                            <td>
                                @if ($sel instanceof \App\Enums\StatusPeminjaman)
                                    <x-status-badge :status="$sel" singkat />
                                @else
                                    {{ $sel }}
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ count($l['kolom']) }}" class="py-8! text-center text-otban-muted">Tidak ada data pada periode ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @php($q = ['jenis' => $jenis, 'mulai' => $mulai, 'selesai' => $selesai, 'unit' => $unit, 'kategori' => $kategori])
    <div class="mt-6 flex flex-wrap justify-end gap-5">
        <flux:button :href="route('laporan.unduh', ['format' => 'pdf'] + $q)" variant="primary" class="btn-otban h-[38px] w-[130px]" icon="document-arrow-down">Unduh PDF</flux:button>
        <flux:button :href="route('laporan.unduh', ['format' => 'excel'] + $q)" variant="primary" class="btn-otban h-[38px] w-[150px]" icon="table-cells">Unduh Excel</flux:button>
    </div>
    <p class="mt-2 text-end text-[11px] text-otban-muted">Berkas berformat .pdf dan .xlsx mengikuti filter yang sedang ditampilkan.</p>
</div>
