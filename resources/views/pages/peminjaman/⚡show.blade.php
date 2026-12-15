<?php

use App\Enums\StatusPeminjaman;
use App\Support\DemoData;
use App\Support\Laporan;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
 * Detail Pengajuan — Figma MOCKUP "07_detail_pengajuan", SKPL Tabel 4.6 (batalkan) & 5.7.
 */
new #[Title('Detail Pengajuan')] class extends Component {
    public string $nomor;

    public function mount(string $nomor): void
    {
        $p = DemoData::peminjamanByNomor($nomor);

        // Pengguna hanya boleh membuka pengajuan miliknya sendiri (SKPL Tabel 4.7).
        abort_unless($p && $p['saya'], 404);

        $this->nomor = $nomor;
    }

    #[Computed]
    public function p(): array
    {
        return DemoData::peminjamanByNomor($this->nomor);
    }

    /**
     * @return list<array{label: string, waktu: ?string, keterangan: string}>
     */
    #[Computed]
    public function riwayat(): array
    {
        $p = $this->p;
        $f = fn ($t) => $t?->translatedFormat('d M Y').' • '.$t?->format('H.i');

        $keputusan = match ($p['status']) {
            StatusPeminjaman::Menunggu => 'Menunggu persetujuan',
            StatusPeminjaman::Ditolak => 'Ditolak',
            default => $p['keputusan'] ? 'Disetujui' : '–',
        };

        $baris = [
            ['label' => 'Pengajuan dibuat', 'waktu' => $f($p['diajukan']), 'keterangan' => ''],
            ['label' => 'Keputusan Atasan/Kabag', 'waktu' => $p['keputusan'] ? $f($p['keputusan']) : null, 'keterangan' => $keputusan],
        ];

        if ($p['pemutus'] && $p['keputusan']) {
            $baris[1]['keterangan'] .= ' oleh '.$p['pemutus'];
        }
        if ($p['catatan_keputusan']) {
            $baris[1]['keterangan'] .= ' · Catatan: '.$p['catatan_keputusan'];
        }
        if ($p['diserahkan']) {
            $baris[] = ['label' => 'Diserahkan Pengelola', 'waktu' => $f($p['diserahkan']), 'keterangan' => collect([
                $p['jumlah_diserahkan'] ? $p['jumlah_diserahkan'].' unit' : null,
                $p['petugas_serah'] ? 'petugas '.$p['petugas_serah'] : null,
                $p['catatan_serah'],
            ])->filter()->implode(' · ')];
        }
        if ($p['status'] === StatusPeminjaman::Terlambat) {
            $baris[] = ['label' => 'Terlambat', 'waktu' => null, 'keterangan' => 'Belum dikembalikan; jadwal kembali '.$p['selesai']->translatedFormat('d M Y, H.i').' ('.Laporan::lama((int) $p['selesai']->diffInMinutes(CarbonImmutable::now())).')'];
        }
        if ($p['dikembalikan']) {
            $baris[] = ['label' => 'Dikembalikan', 'waktu' => $f($p['dikembalikan']), 'keterangan' => collect([
                $p['jumlah_kembali'] !== null ? $p['jumlah_kembali'].' unit' : null,
                $p['kondisi_kembali'] ? 'kondisi '.$p['kondisi_kembali'] : null,
                $p['terlambat_menit'] ? 'terlambat '.Laporan::lama($p['terlambat_menit']) : null,
                $p['alasan_backdate'] ? 'dicatat mundur: '.$p['alasan_backdate'] : null,
            ])->filter()->implode(' · ')];
        }
        if ($p['status'] === StatusPeminjaman::Dibatalkan) {
            $baris[] = ['label' => 'Dibatalkan', 'waktu' => $p['dibatalkan_pada'] ? $f($p['dibatalkan_pada']) : null, 'keterangan' => $p['alasan'] ?? ''];
        }

        return $baris;
    }

    public function batalkan(): void
    {
        if (! $this->p['status']->dapatDibatalkan()) {
            Flux::toast(variant: 'danger', text: 'Pengajuan hanya dapat dibatalkan selama masih Menunggu Persetujuan. Hubungi Pengelola Inventaris bila jadwal perlu diubah.');

            return;
        }

        // Status Dibatalkan tidak lagi mengunci jadwal inventaris.
        DemoData::ubahPeminjaman($this->nomor, [
            'status' => StatusPeminjaman::Dibatalkan,
            'alasan' => 'Dibatalkan oleh pemohon.',
            'dibatalkan_oleh' => 'Pemohon',
            'dibatalkan_pada' => CarbonImmutable::now(),
        ]);
        unset($this->p, $this->riwayat);

        $this->modal('konfirmasi-batal')->close();
        Flux::toast(variant: 'success', heading: 'Pengajuan dibatalkan', text: "{$this->nomor} berstatus Dibatalkan dan jadwal dibebaskan.");
    }
}; ?>

<div>
    <x-page-heading title="Detail Pengajuan" breadcrumb="Detail Pengajuan" />

    @php($p = $this->p)

    <section class="card-otban px-[18px] pt-3.5 pb-10">
        <h2 class="mb-2 text-base font-semibold text-otban-text">Detail Pengajuan</h2>

        <dl class="text-[13px] text-otban-text">
            @foreach ([
                'Nomor Pengajuan' => $p['nomor'],
                'Nama Pemohon' => $p['pemohon'],
                'Unit Kerja' => $p['unit'],
                'Inventaris/Fasilitas' => $p['inventaris'],
                'Jumlah' => $p['jumlah'].' unit',
                'Periode Penggunaan' => $p['mulai']->translatedFormat('d M Y, H.i').' s.d. '.$p['selesai']->translatedFormat('d M Y, H.i'),
                'Nama Kegiatan' => $p['kegiatan'],
                'Keperluan' => $p['keperluan'],
            ] as $label => $nilai)
                <div class="grid grid-cols-[minmax(140px,285px)_1fr] gap-4 border-b border-[#e2e8f0] px-[3px] py-[7px]">
                    <dt class="font-semibold">{{ $label }}</dt>
                    <dd>{{ $nilai }}</dd>
                </div>
            @endforeach

            <div class="grid grid-cols-[minmax(140px,285px)_1fr] items-center gap-4 border-b border-[#e2e8f0] px-[3px] py-[7px]">
                <dt class="font-semibold">Status</dt>
                <dd><x-status-badge :status="$p['status']" /></dd>
            </div>
            <div class="grid grid-cols-[minmax(140px,285px)_1fr] gap-4 border-b border-[#e2e8f0] px-[3px] py-[7px]">
                <dt class="font-semibold">Alasan Penolakan/Pembatalan</dt>
                <dd @class(['font-semibold text-[#b91c1c]' => $p['alasan']])>
                    {{ $p['alasan'] ?? '– (terisi bila pengajuan ditolak Atasan/Kabag atau dibatalkan Pengelola)' }}
                </dd>
            </div>
        </dl>
    </section>

    <section class="card-otban mt-5 min-h-[170px] px-[23px] pt-3.5 pb-6">
        <h2 class="mb-1 text-base font-semibold text-otban-text">Riwayat Status</h2>
        <ol class="space-y-5">
            @foreach ($this->riwayat as $r)
                <li class="grid grid-cols-[minmax(160px,430px)_1fr] gap-4 text-[13px] text-otban-text">
                    <span class="text-sm font-semibold">{{ $r['label'] }}</span>
                    <span>
                        {{ $r['waktu'] }}
                        @if ($r['keterangan'])
                            <span @class(['ms-1' => $r['waktu'], 'text-otban-muted' => $r['waktu']])>{{ $r['waktu'] ? '— ' : '' }}{{ $r['keterangan'] }}</span>
                        @endif
                    </span>
                </li>
            @endforeach
        </ol>
    </section>

    <div class="mt-[30px] flex flex-wrap items-center justify-between gap-4">
        <p class="max-w-4xl text-xs text-otban-text">
            Catatan: tombol Batalkan hanya tampil saat status Menunggu Persetujuan; tombol Ajukan Ulang hanya tampil saat status Ditolak. Bila pengajuan yang sudah disetujui perlu diubah, hubungi Pengelola Inventaris.
        </p>

        <div class="flex gap-3">
            <flux:button :href="route('peminjaman.index')" class="h-[38px]" wire:navigate>Kembali</flux:button>

            @if ($p['status']->dapatDibatalkan())
                <flux:modal.trigger name="konfirmasi-batal">
                    <flux:button variant="primary" class="btn-otban h-[38px] w-[140px]">Batalkan</flux:button>
                </flux:modal.trigger>
            @elseif ($p['status'] === \App\Enums\StatusPeminjaman::Ditolak)
                <flux:button :href="route('peminjaman.create', ['ulang' => $p['nomor']])" variant="primary" class="btn-otban h-[38px] w-[140px]" wire:navigate>Ajukan Ulang</flux:button>
            @endif
        </div>
    </div>

    @if ($p['status']->dapatDibatalkan())
    <flux:modal name="konfirmasi-batal" class="w-full max-w-md">
        <div class="space-y-4">
            <h3 class="text-lg font-bold text-otban-ink">Batalkan pengajuan {{ $p['nomor'] }}?</h3>
            <p class="text-[13px] text-otban-text">
                Status akan berubah menjadi <span class="font-semibold">Dibatalkan</span>, jadwal {{ $p['inventaris'] }} dibebaskan kembali, dan pihak terkait menerima notifikasi.
            </p>
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button>Tidak</flux:button>
                </flux:modal.close>
                <flux:button wire:click="batalkan" variant="danger">Ya, Batalkan</flux:button>
            </div>
        </div>
    </flux:modal>
    @endif
</div>
