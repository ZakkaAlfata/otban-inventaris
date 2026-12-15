<?php

use App\Enums\StatusPeminjaman;
use App\Support\DemoData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/*
 * Status & Riwayat Peminjaman — Figma MOCKUP "06_status_riwayat", SKPL Tabel 4.7.
 * Pengguna hanya melihat pengajuan miliknya sendiri.
 */
new #[Title('Status & Riwayat')] class extends Component {
    #[Url(as: 'q')]
    public string $cari = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $jenis = '';

    /** Jumlah hari ke belakang berdasarkan tanggal pengajuan; kosong = semua. */
    #[Url]
    public string $periode = '';

    #[Computed]
    public function riwayat(): Collection
    {
        return DemoData::peminjamanSaya()
            ->when($this->cari !== '', fn ($c) => $c->filter(fn ($p) => str_contains(mb_strtolower($p['inventaris'].' '.$p['nomor']), mb_strtolower($this->cari))))
            ->when($this->status !== '', fn ($c) => $c->filter(fn ($p) => $p['status']->value === $this->status))
            ->when($this->jenis !== '', fn ($c) => $c->where('jenis', $this->jenis))
            ->when($this->periode !== '', fn ($c) => $c->filter(fn ($p) => $p['diajukan']->gte(CarbonImmutable::today()->subDays((int) $this->periode))))
            ->sortByDesc('nomor')
            ->values();
    }

    public function resetFilter(): void
    {
        $this->reset('cari', 'status', 'jenis', 'periode');
    }
}; ?>

<div>
    <x-page-heading title="Status & Riwayat" breadcrumb="Status & Riwayat" />

    <form wire:submit="$refresh" class="card-otban px-[18px] pt-3.5 pb-4">
        <h2 class="mb-3 text-base font-semibold text-otban-text">Cari dan filter riwayat</h2>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-[260fr_190fr_200fr_190fr_1fr] xl:items-end">
            <div>
                <label for="cari" class="label-otban">Inventaris/Fasilitas</label>
                <input id="cari" type="search" wire:model="cari" placeholder="Masukkan Inventaris/Fasilitas" class="input-otban">
            </div>
            <div>
                <label for="status" class="label-otban">Status</label>
                <select id="status" wire:model="status" class="input-otban">
                    <option value="">Semua status</option>
                    @foreach (\App\Enums\StatusPeminjaman::cases() as $s)
                        <option value="{{ $s->value }}">{{ $s->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="jenis" class="label-otban">Jenis Inventaris</label>
                <select id="jenis" wire:model="jenis" class="input-otban">
                    <option value="">Semua jenis</option>
                    @foreach (\App\Support\DemoData::jenis() as $j)
                        <option value="{{ $j }}">{{ $j }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="periode" class="label-otban">Periode</label>
                <select id="periode" wire:model="periode" class="input-otban">
                    <option value="">Pilih periode</option>
                    <option value="7">7 hari terakhir</option>
                    <option value="30">30 hari terakhir</option>
                    <option value="90">90 hari terakhir</option>
                </select>
            </div>
            <div class="flex items-center gap-3 md:justify-end">
                @if ($cari !== '' || $status !== '' || $jenis !== '' || $periode !== '')
                    <button type="button" wire:click="resetFilter" class="text-[13px] font-semibold text-otban-muted hover:text-otban-link">Reset</button>
                @endif
                <flux:button type="submit" variant="primary" class="btn-otban h-[38px] w-full md:w-[150px]">Terapkan</flux:button>
            </div>
        </div>
    </form>

    <h2 class="section-title-otban mt-3 mb-3">Riwayat Peminjaman</h2>

    <div class="overflow-x-auto" wire:loading.class="opacity-60">
        <table class="table-otban">
            <thead>
                <tr>
                    <th>No. Pengajuan</th>
                    <th>Inventaris/Fasilitas</th>
                    <th>Tanggal Penggunaan</th>
                    <th>Tanggal Pengajuan</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($this->riwayat as $p)
                    <tr wire:key="{{ $p['nomor'] }}">
                        <td class="py-[23px]!">{{ $p['nomor'] }}</td>
                        <td>{{ $p['inventaris'] }}</td>
                        <td>{{ $p['mulai']->translatedFormat('d M Y') }}</td>
                        <td>{{ $p['diajukan']->translatedFormat('d M Y') }}</td>
                        <td><x-status-badge :status="$p['status']" /></td>
                        <td><a href="{{ route('peminjaman.show', $p['nomor']) }}" wire:navigate class="link-otban">Detail</a></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center text-otban-muted">
                            {{ $cari || $status || $jenis || $periode ? 'Tidak ada pengajuan yang sesuai filter.' : 'Belum ada riwayat peminjaman.' }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
