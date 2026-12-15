<?php

use App\Enums\Peran;
use App\Enums\StatusPeminjaman;
use App\Support\DemoData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
 * Dashboard sesuai peran — Figma MOCKUP "02_dashboard_pegawai", "09_dashboard_atasan", "11_dashboard_pengelola".
 */
new #[Title('Dashboard')] class extends Component {
    #[Computed]
    public function peran(): Peran
    {
        return Peran::aktif();
    }

    public function judul(): string
    {
        return match ($this->peran) {
            Peran::Pegawai => 'Dashboard Pegawai',
            Peran::Atasan => 'Dashboard Atasan/Kepala Bagian',
            Peran::Pengelola => 'Dashboard Pengelola Inventaris',
        };
    }

    /**
     * @return list<array{label: string, jumlah: int, warna: string}>
     */
    #[Computed]
    public function ringkasan(): array
    {
        $warna = ['#1e3a8a', '#0f766e', '#a16207', '#9d174d'];

        $data = match ($this->peran) {
            Peran::Pegawai => (function () {
                $saya = DemoData::peminjamanSaya();

                return [
                    'Menunggu Persetujuan' => $saya->where('status', StatusPeminjaman::Menunggu)->count(),
                    'Disetujui' => $saya->where('status', StatusPeminjaman::Disetujui)->count(),
                    'Sedang Dipinjam' => $saya->whereIn('status', [StatusPeminjaman::SedangDipinjam, StatusPeminjaman::Terlambat])->count(),
                    'Riwayat' => $saya->count(),
                ];
            })(),
            Peran::Atasan => (function () {
                $semua = DemoData::peminjaman();

                return [
                    'Menunggu Persetujuan' => $semua->where('status', StatusPeminjaman::Menunggu)->count(),
                    'Disetujui' => $semua->where('status', StatusPeminjaman::Disetujui)->count(),
                    'Ditolak' => $semua->where('status', StatusPeminjaman::Ditolak)->count(),
                    'Total Pengajuan' => $semua->count(),
                ];
            })(),
            Peran::Pengelola => (function () {
                $inventaris = DemoData::inventaris();
                $total = $inventaris->sum('jumlah_total');
                $dipinjam = DemoData::peminjaman()->whereIn('status', [StatusPeminjaman::SedangDipinjam, StatusPeminjaman::Terlambat])->sum(fn ($p) => $p['jumlah_diserahkan'] ?? $p['jumlah']);

                return [
                    'Total Inventaris' => $total,
                    'Dipinjam' => $dipinjam,
                    'Tersedia' => max(0, $total - $dipinjam - $inventaris->sum('jumlah_tidak_layak')),
                    'Terlambat' => DemoData::peminjaman()->where('status', StatusPeminjaman::Terlambat)->count(),
                ];
            })(),
        };

        return collect($data)->values()->map(fn ($jumlah, $i) => [
            'label' => array_keys($data)[$i],
            'jumlah' => $jumlah,
            'warna' => $warna[$i],
        ])->all();
    }

    /**
     * Baris tabel utama sesuai peran.
     */
    #[Computed]
    public function terbaru(): Collection
    {
        return match ($this->peran) {
            Peran::Pegawai => DemoData::peminjamanSaya()->sortByDesc('diajukan')->take(3)->values(),
            Peran::Atasan => DemoData::peminjaman()->sortByDesc('diajukan')->take(3)->values(),
            Peran::Pengelola => DemoData::peminjaman()
                ->reject(fn ($p) => in_array($p['status'], [StatusPeminjaman::Ditolak, StatusPeminjaman::Dibatalkan], true))
                ->map(fn ($p) => $p + ['waktu_aktivitas' => $p['dikembalikan'] ?? $p['diserahkan'] ?? $p['keputusan'] ?? $p['diajukan']])
                ->sortByDesc('waktu_aktivitas')
                ->take(3)
                ->values(),
        };
    }

    /**
     * Pemakaian inventaris hari ini yang dapat dipantau seluruh pegawai (SKPL kebutuhan 11, Storyboard 5.2):
     * peminjaman yang mengunci jadwal dan beririsan dengan hari ini, termasuk yang masih terlambat.
     */
    #[Computed]
    public function pemakaianHariIni(): Collection
    {
        $awal = CarbonImmutable::today();
        $akhir = $awal->endOfDay();

        return DemoData::peminjaman()
            ->filter(fn (array $p): bool => in_array($p['status'], StatusPeminjaman::pengunciJadwal(), true)
                && $p['mulai']->lte($akhir)
                && ($p['status'] === StatusPeminjaman::Terlambat || $p['selesai']->gt($awal)))
            ->sortBy('mulai')
            ->values();
    }

    #[Computed]
    public function notifikasiTerbaru(): Collection
    {
        return DemoData::notifikasi()->take(2)->values();
    }
}; ?>

<div>
    <x-page-heading :title="$this->judul()" :breadcrumb="$this->judul()" :subtitle="'Selamat datang, '.auth()->user()->name" />

    <div class="grid grid-cols-1 gap-[15px] sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($this->ringkasan as $item)
            <x-stat-card :value="$item['jumlah']" :label="$item['label']" :color="$item['warna']" />
        @endforeach
    </div>

    <h2 class="section-title-otban mt-[30px] mb-3">{{ $this->peran === \App\Enums\Peran::Pengelola ? 'Aktivitas Terbaru' : 'Pengajuan Terbaru' }}</h2>
    <div class="overflow-x-auto">
        <table class="table-otban">
            @switch($this->peran)
                @case(\App\Enums\Peran::Pegawai)
                    <thead><tr><th class="w-[30%]">Nama Inventaris/Fasilitas</th><th class="w-[30%]">Tanggal Pengajuan</th><th class="w-[30%]">Status</th><th>Aksi</th></tr></thead>
                    <tbody>
                        @forelse ($this->terbaru as $p)
                            <tr wire:key="{{ $p['nomor'] }}">
                                <td>{{ $p['inventaris'] }}</td>
                                <td>{{ $p['diajukan']->translatedFormat('d M Y') }}</td>
                                <td><x-status-badge :status="$p['status']" /></td>
                                <td><a href="{{ route('peminjaman.show', $p['nomor']) }}" wire:navigate class="link-otban">Detail</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-otban-muted">Belum ada pengajuan.</td></tr>
                        @endforelse
                    </tbody>
                    @break

                @case(\App\Enums\Peran::Atasan)
                    <thead><tr><th class="w-[20%]">Nama Pemohon</th><th class="w-[20%]">Inventaris/Fasilitas</th><th class="w-[20%]">Tanggal</th><th class="w-[20%]">Status</th><th>Aksi</th></tr></thead>
                    <tbody>
                        @forelse ($this->terbaru as $p)
                            <tr wire:key="{{ $p['nomor'] }}">
                                <td>{{ $p['pemohon'] }}</td>
                                <td>{{ $p['inventaris'] }}</td>
                                <td>{{ $p['mulai']->translatedFormat('d M Y') }}</td>
                                <td><x-status-badge :status="$p['status']" singkat /></td>
                                <td><a href="{{ route('persetujuan.index', ['pilih' => $p['nomor']]) }}" wire:navigate class="link-otban">Lihat</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-otban-muted">Belum ada pengajuan.</td></tr>
                        @endforelse
                    </tbody>
                    @break

                @case(\App\Enums\Peran::Pengelola)
                    <thead><tr><th class="w-[30%]">Aktivitas</th><th class="w-[30%]">Tanggal</th><th class="w-[30%]">Status</th><th>Pengguna</th></tr></thead>
                    <tbody>
                        @forelse ($this->terbaru as $p)
                            <tr wire:key="{{ $p['nomor'] }}">
                                <td>{{ $p['status'] === \App\Enums\StatusPeminjaman::Selesai ? 'Pengembalian '.$p['inventaris'] : $p['inventaris'] }}</td>
                                <td>{{ $p['waktu_aktivitas']->translatedFormat('d M Y') }}</td>
                                <td><x-status-badge :status="$p['status']" singkat /></td>
                                <td>{{ $p['pemohon'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-otban-muted">Belum ada aktivitas.</td></tr>
                        @endforelse
                    </tbody>
                    @break
            @endswitch
        </table>
    </div>

    <h2 class="section-title-otban mt-[30px] mb-3">Pemakaian Inventaris Hari Ini</h2>
    <div class="overflow-x-auto">
        <table class="table-otban">
            <thead><tr><th class="w-[24%]">Inventaris/Fasilitas</th><th class="w-[22%]">Waktu</th><th class="w-[22%]">Kegiatan</th><th class="w-[20%]">Pemakai</th><th>Status</th></tr></thead>
            <tbody>
                @forelse ($this->pemakaianHariIni as $p)
                    @php($beda = ! $p['mulai']->isSameDay($p['selesai']))
                    <tr wire:key="hari-ini-{{ $p['nomor'] }}">
                        <td>{{ $p['inventaris'] }} @if ($p['jumlah'] > 1)<span class="text-otban-muted">({{ $p['jumlah'] }} unit)</span>@endif</td>
                        <td>{{ $p['mulai']->translatedFormat($beda ? 'd M, H.i' : 'H.i') }} – {{ $p['selesai']->translatedFormat($beda ? 'd M, H.i' : 'H.i') }}</td>
                        <td>{{ $p['kegiatan'] }}</td>
                        <td>{{ $p['pemohon'] }}<span class="block text-[11px] text-otban-muted">{{ $p['unit'] }}</span></td>
                        <td><x-status-badge :status="$p['status']" singkat /></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-otban-muted">Tidak ada inventaris yang dipakai hari ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-5 grid gap-[30px] lg:grid-cols-[minmax(0,570fr)_minmax(0,590fr)]">
        <section class="min-w-0">
            <h2 class="section-title-otban mb-2">Notifikasi Terbaru</h2>
            <div class="card-otban min-h-[165px] px-[18px] pt-4 pb-5">
                @forelse ($this->notifikasiTerbaru as $n)
                    <a href="{{ route('notifikasi.index') }}" wire:navigate title="{{ $n['pesan'] }}"
                       @class(['block truncate py-2.5 text-sm text-otban-text hover:text-otban-link', 'border-b border-[#e2e8f0]' => ! $loop->last, 'font-semibold' => ! $n['dibaca']])>
                        {{ $n['pesan'] }}
                    </a>
                @empty
                    <p class="py-2.5 text-sm text-otban-muted">Tidak ada notifikasi.</p>
                @endforelse
                <a href="{{ route('notifikasi.index') }}" wire:navigate class="link-otban mt-3 inline-block text-[13px]">Lihat semua notifikasi →</a>
            </div>
        </section>

        <section>
            <h2 class="section-title-otban mb-2">Akses Cepat</h2>
            <div class="card-otban min-h-[165px] px-[25px] pt-[34px] pb-6">
                <div class="flex flex-wrap gap-5">
                    <flux:button :href="route('peminjaman.create')" variant="primary" class="btn-otban h-[38px] w-full sm:w-[230px]" wire:navigate>+ Ajukan Peminjaman</flux:button>
                    <flux:button :href="route('jadwal.index')" variant="primary" class="btn-otban h-[38px] w-full sm:w-[270px]" wire:navigate>Lihat Jadwal</flux:button>
                </div>
                <p class="mt-6 text-[13px] text-otban-text">Periksa ketersediaan sebelum mengirim pengajuan.</p>
            </div>
        </section>
    </div>
</div>
