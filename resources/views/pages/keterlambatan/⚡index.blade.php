<?php

use App\Enums\Peran;
use App\Enums\StatusPeminjaman;
use App\Support\DemoData;
use App\Support\Laporan;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
 * Pemantauan Keterlambatan (Pengelola) — SKPL Tabel 4.14, Gambar 4.13 & 4.29, Storyboard 5.12.
 * Status Terlambat ditetapkan otomatis oleh sistem; di sini Pengelola memantau, mengirim pengingat, dan mencetak laporan.
 */
new #[Title('Pemantauan Keterlambatan')] class extends Component {
    /**
     * Dijalankan pada setiap permintaan (termasuk aksi Livewire), bukan hanya saat halaman dibuka.
     */
    public function boot(): void
    {
        Peran::wajib(Peran::Pengelola);
    }

    /**
     * Peminjaman yang masih di tangan peminjam (Sedang Dipinjam atau Terlambat).
     */
    #[Computed]
    public function aktif(): Collection
    {
        return DemoData::peminjaman()
            ->whereIn('status', [StatusPeminjaman::SedangDipinjam, StatusPeminjaman::Terlambat])
            ->sortBy('selesai')
            ->values();
    }

    /**
     * Terlambat, termasuk yang sudah lewat jadwal tetapi belum sempat ditandai oleh pemantauan otomatis.
     */
    #[Computed]
    public function terlambat(): Collection
    {
        return $this->aktif->filter(fn (array $p): bool => $p['status'] === StatusPeminjaman::Terlambat || $p['selesai']->isPast())->values();
    }

    #[Computed]
    public function jatuhTempoHariIni(): Collection
    {
        return $this->aktif
            ->filter(fn (array $p): bool => $p['status'] === StatusPeminjaman::SedangDipinjam && $p['selesai']->isToday() && $p['selesai']->isFuture())
            ->values();
    }

    public function kirimPengingat(string $nomor): void
    {
        $p = $this->aktif->firstWhere('nomor', $nomor);

        if ($p === null) {
            Flux::toast(variant: 'danger', text: "{$nomor} sudah tidak dalam peminjaman.");

            return;
        }

        $terdampak = DemoData::kirimPengingatManual($nomor);

        Flux::toast(
            variant: 'success',
            heading: 'Pengingat terkirim',
            text: "Notifikasi dikirim kepada {$p['pemohon']}".($terdampak > 0 ? " dan {$terdampak} pemohon berikutnya yang jadwalnya terdampak." : '.'),
        );
    }

    public function lamaTerlambat(array $p): string
    {
        return Laporan::lama((int) $p['selesai']->diffInMinutes(CarbonImmutable::now()));
    }
}; ?>

<div>
    <x-page-heading title="Pemantauan Keterlambatan" breadcrumb="Pemantauan Keterlambatan" subtitle="Status Terlambat ditandai otomatis oleh sistem saat peminjaman melewati jadwal kembali.">
        <flux:button :href="route('laporan.unduh', ['format' => 'pdf', 'jenis' => 'terlambat', 'mulai' => now()->subDays(30)->format('Y-m-d'), 'selesai' => now()->format('Y-m-d')])"
                     variant="primary" class="btn-otban h-[38px] w-full sm:w-[260px]" icon="document-arrow-down">Cetak Laporan Keterlambatan</flux:button>
    </x-page-heading>

    <div class="grid grid-cols-1 gap-5 sm:grid-cols-3">
        <x-stat-card ringkas :value="$this->terlambat->count()" label="Terlambat" color="#9d174d" />
        <x-stat-card ringkas :value="$this->jatuhTempoHariIni->count()" label="Jatuh Tempo Hari Ini" color="#a16207" />
        <x-stat-card ringkas :value="$this->aktif->count()" label="Sedang Dipinjam" color="#1e3a8a" />
    </div>

    <h2 class="section-title-otban mt-7 mb-3">Peminjaman Terlambat</h2>
    <div class="overflow-x-auto">
        <table class="table-otban">
            <thead><tr><th>No. Pengajuan</th><th>Peminjam</th><th>Inventaris</th><th>Jadwal Kembali</th><th>Lama Terlambat</th><th>Aksi</th></tr></thead>
            <tbody>
                @forelse ($this->terlambat as $p)
                    <tr wire:key="terlambat-{{ $p['nomor'] }}">
                        <td class="py-[12px]!">{{ $p['nomor'] }}</td>
                        <td>{{ $p['pemohon'] }}<span class="block text-[11px] text-otban-muted">{{ $p['unit'] }}</span></td>
                        <td>{{ $p['inventaris'] }} @if ($p['jumlah'] > 1)<span class="text-otban-muted">({{ $p['jumlah_diserahkan'] ?? $p['jumlah'] }} unit)</span>@endif</td>
                        <td>{{ $p['selesai']->translatedFormat('d M Y, H.i') }}</td>
                        <td class="font-semibold text-[#b91c1c]">{{ $this->lamaTerlambat($p) }}</td>
                        <td class="space-x-3 whitespace-nowrap">
                            <button type="button" wire:click="kirimPengingat('{{ $p['nomor'] }}')" class="link-otban">Kirim Pengingat</button>
                            <a href="{{ route('pengembalian.index', ['pilih' => $p['nomor']]) }}" wire:navigate class="link-otban">Catat Pengembalian</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-8! text-center text-otban-muted">Tidak ada keterlambatan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <h2 class="section-title-otban mt-7 mb-3">Jatuh Tempo Hari Ini</h2>
    <div class="overflow-x-auto">
        <table class="table-otban">
            <thead><tr><th>No. Pengajuan</th><th>Peminjam</th><th>Inventaris</th><th>Jadwal Kembali</th><th>Aksi</th></tr></thead>
            <tbody>
                @forelse ($this->jatuhTempoHariIni as $p)
                    <tr wire:key="tempo-{{ $p['nomor'] }}">
                        <td class="py-[12px]!">{{ $p['nomor'] }}</td>
                        <td>{{ $p['pemohon'] }}<span class="block text-[11px] text-otban-muted">{{ $p['unit'] }}</span></td>
                        <td>{{ $p['inventaris'] }}</td>
                        <td>{{ $p['selesai']->translatedFormat('H.i') }}</td>
                        <td><button type="button" wire:click="kirimPengingat('{{ $p['nomor'] }}')" class="link-otban">Kirim Pengingat</button></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-8! text-center text-otban-muted">Tidak ada peminjaman yang jatuh tempo hari ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <p class="mt-4 text-[11px] text-otban-text">
        Peminjam diingatkan otomatis {{ \App\Support\DemoData::MENIT_PENGINGAT }} menit sebelum jadwal kembali dan diperingatkan saat terlambat.
        "Kirim Pengingat" mengirim notifikasi tambahan; untuk peminjaman terlambat, pemohon berikutnya yang jadwalnya terdampak juga diberi tahu.
    </p>
</div>
