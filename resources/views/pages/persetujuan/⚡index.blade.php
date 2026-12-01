<?php

use App\Enums\Peran;
use App\Enums\StatusPeminjaman;
use App\Support\DemoData;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/*
 * Persetujuan Pengajuan (Atasan/Kabag) — Figma MOCKUP "10_persetujuan_pengajuan", SKPL Tabel 4.10 & aturan bisnis 5.
 */
new #[Title('Persetujuan Pengajuan')] class extends Component {
    #[Url]
    public ?string $pilih = null;

    public string $catatan = '';

    /**
     * Dijalankan pada setiap permintaan (termasuk aksi Livewire), bukan hanya saat halaman dibuka.
     */
    public function boot(): void
    {
        Peran::wajib(Peran::Atasan);
    }

    /**
     * Seluruh pengajuan yang menunggu keputusan, termasuk pengajuan milik Atasan sendiri
     * (keputusan tim: Atasan memutus semua pengajuan).
     */
    #[Computed]
    public function daftar(): Collection
    {
        return DemoData::peminjaman()
            ->where('status', StatusPeminjaman::Menunggu)
            ->sortBy('mulai')
            ->values();
    }

    #[Computed]
    public function terpilih(): ?array
    {
        $p = $this->pilih ? DemoData::peminjamanByNomor($this->pilih) : null;

        return $p ?? $this->daftar->first();
    }

    /** Sisa stok pada periode pengajuan terpilih (pengecekan ulang saat keputusan, SKPL aturan bisnis 5). */
    #[Computed]
    public function sisa(): ?int
    {
        $p = $this->terpilih;

        return $p ? DemoData::tersedia($p['inventaris_id'], $p['mulai'], $p['selesai'], $p['nomor']) : null;
    }

    public function pilihPengajuan(string $nomor): void
    {
        $this->pilih = $nomor;
        $this->reset('catatan');
        $this->resetErrorBag();
    }

    public function setujui(): void
    {
        $p = $this->terpilih;

        if (! $p || $p['status'] !== StatusPeminjaman::Menunggu) {
            return;
        }

        $sisa = DemoData::setujuiPengajuan($p['nomor'], trim($this->catatan) ?: null);

        if ($sisa !== null) {
            unset($this->sisa);
            $this->addError('catatan', "Stok tidak mencukupi: tersisa {$sisa} unit pada periode ini. Tolak pengajuan dengan alasan agar pemohon dapat mengajukan ulang.");

            return;
        }

        Flux::toast(variant: 'success', heading: 'Pengajuan disetujui', text: "{$p['nomor']} disetujui. Pemohon dan Pengelola Inventaris menerima notifikasi.");
        $this->selesai();
    }

    public function tolak(): void
    {
        $p = $this->terpilih;

        if (! $p || $p['status'] !== StatusPeminjaman::Menunggu) {
            return;
        }

        $this->validate(['catatan' => ['required', 'string', 'min:5', 'max:500']], [
            'catatan.required' => 'Alasan penolakan wajib diisi.',
            'catatan.min' => 'Alasan penolakan minimal 5 karakter.',
        ]);

        DemoData::ubahPeminjaman($p['nomor'], [
            'status' => StatusPeminjaman::Ditolak,
            'keputusan' => CarbonImmutable::now(),
            'alasan' => trim($this->catatan),
        ]);

        Flux::toast(variant: 'success', heading: 'Pengajuan ditolak', text: "{$p['nomor']} ditolak. Alasan dikirim kepada pemohon.");
        $this->selesai();
    }

    private function selesai(): void
    {
        $this->reset('catatan', 'pilih');
        unset($this->daftar, $this->terpilih, $this->sisa);
    }
}; ?>

<div>
    <x-page-heading title="Persetujuan Pengajuan" breadcrumb="Persetujuan Pengajuan" subtitle="Daftar pengajuan yang memerlukan keputusan Atasan/Kepala Bagian." />

    <div class="overflow-x-auto">
        <table class="table-otban">
            <thead>
                <tr><th>No. Pengajuan</th><th>Nama Pemohon</th><th>Unit Kerja</th><th>Inventaris</th><th>Tanggal</th><th>Status</th><th>Aksi</th></tr>
            </thead>
            <tbody>
                @forelse ($this->daftar as $p)
                    <tr wire:key="{{ $p['nomor'] }}" @class(['[&>td]:bg-[#eef3fb]!' => $this->terpilih && $this->terpilih['nomor'] === $p['nomor']])>
                        <td class="py-[22px]!">{{ $p['nomor'] }}</td>
                        <td>{{ $p['pemohon'] }}</td>
                        <td>{{ $p['unit'] }}</td>
                        <td>{{ $p['inventaris'] }}</td>
                        <td>{{ $p['mulai']->translatedFormat('d M Y') }}</td>
                        <td><x-status-badge :status="$p['status']" singkat /></td>
                        <td><button type="button" wire:click="pilihPengajuan('{{ $p['nomor'] }}')" class="link-otban">Detail</button></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8! text-center text-otban-muted">Tidak ada pengajuan yang menunggu keputusan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($p = $this->terpilih)
        <section class="card-otban mt-8 px-[18px] pt-3.5 pb-6" wire:key="detail-{{ $p['nomor'] }}">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-base font-semibold text-otban-text">Detail Pengajuan Terpilih · {{ $p['nomor'] }}</h2>
                <x-status-badge :status="$p['status']" />
            </div>

            <p class="mt-2 text-sm text-otban-text">
                Pemohon: {{ $p['pemohon'] }} ({{ $p['unit'] }}) &bull; Inventaris: {{ $p['inventaris'] }} ({{ $p['jumlah'] }} unit) &bull;
                Tanggal: {{ $p['mulai']->translatedFormat('d M Y, H.i') }} s.d. {{ $p['selesai']->isSameDay($p['mulai']) ? $p['selesai']->format('H.i') : $p['selesai']->translatedFormat('d M Y, H.i') }}
            </p>
            <p class="mt-1 text-[13px] text-otban-muted">Kegiatan: {{ $p['kegiatan'] }} &bull; Keperluan: {{ $p['keperluan'] }}</p>

            <p @class(['mt-4 text-sm', 'text-[#15803d]' => $this->sisa >= $p['jumlah'], 'font-semibold text-[#b91c1c]' => $this->sisa < $p['jumlah']])>
                Ketersediaan inventaris:
                @if ($this->sisa >= $p['jumlah'])
                    tersedia pada rentang waktu yang diminta (sisa {{ $this->sisa }} unit).
                @else
                    tidak mencukupi — tersisa {{ $this->sisa }} dari {{ $p['jumlah'] }} unit yang diminta (jadwal beririsan).
                @endif
            </p>

            @if ($p['status'] === \App\Enums\StatusPeminjaman::Menunggu)
                <label for="catatan" class="label-otban mt-5">Catatan keputusan / alasan penolakan</label>
                <div class="flex flex-wrap items-end gap-4">
                    <div class="min-w-0 flex-1 basis-[500px]">
                        <textarea id="catatan" wire:model="catatan" rows="2" placeholder="Masukkan catatan, terutama jika pengajuan ditolak"
                                  @class(['w-full rounded-[8px] border bg-white px-3 py-2.5 text-[13px] text-otban-text placeholder:text-[#94a3b8] focus:border-otban-link focus:outline-2 focus:outline-otban-link/30', 'border-[#f0f2f7]' => ! $errors->has('catatan'), 'border-[#dc2626]' => $errors->has('catatan')])></textarea>
                        @error('catatan') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex gap-4">
                        <button type="button" wire:click="tolak" class="h-[38px] w-[150px] rounded-[8px] border border-[#cbd5e1] bg-[#f1f5f9] text-[13px] font-semibold text-[#334155] hover:bg-[#e8edf4]">Tolak</button>
                        <flux:button wire:click="setujui" variant="primary" class="btn-otban h-[38px] w-[170px]">Setujui</flux:button>
                    </div>
                </div>
                <p class="mt-3 text-[11px] text-otban-muted">Keputusan bersifat final: pengajuan yang disetujui langsung diteruskan kepada Pengelola Inventaris tanpa persetujuan ulang.</p>
            @else
                <p class="mt-4 text-[13px] text-otban-text">
                    Keputusan sudah diberikan{{ $p['keputusan'] ? ' pada '.$p['keputusan']->translatedFormat('d M Y, H.i') : '' }}.
                    @if ($p['alasan']) Alasan: {{ $p['alasan'] }} @endif
                </p>
            @endif
        </section>
    @endif
</div>
