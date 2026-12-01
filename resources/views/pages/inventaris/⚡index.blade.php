<?php

use App\Support\DemoData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/*
 * Daftar & Ketersediaan Inventaris — Figma MOCKUP "03_daftar_inventaris", SKPL Tabel 4.4.
 */
new #[Title('Daftar Inventaris')] class extends Component {
    #[Url(as: 'q')]
    public string $cari = '';

    #[Url]
    public string $jenis = '';

    #[Url]
    public string $tanggal = '';

    public ?int $detailId = null;

    /**
     * Rentang waktu pengecekan: seharian pada tanggal terpilih, atau saat ini bila tanggal kosong.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    protected function rentang(): array
    {
        if ($this->tanggal !== '' && ($hari = CarbonImmutable::createFromFormat('Y-m-d', $this->tanggal))) {
            return [$hari->startOfDay(), $hari->endOfDay()];
        }

        $sekarang = CarbonImmutable::now();

        return [$sekarang, $sekarang->addMinute()];
    }

    #[Computed]
    public function daftar(): Collection
    {
        [$mulai, $selesai] = $this->rentang();

        return DemoData::inventaris()
            ->when($this->cari !== '', fn ($c) => $c->filter(fn ($i) => str_contains(mb_strtolower($i['nama']), mb_strtolower($this->cari))))
            ->when($this->jenis !== '', fn ($c) => $c->where('jenis', $this->jenis))
            ->map(function (array $i) use ($mulai, $selesai) {
                $tersedia = DemoData::tersedia($i['id'], $mulai, $selesai);

                return $i + [
                    'tersedia' => $tersedia,
                    'dipinjam' => DemoData::beririsan($i['id'], $mulai, $selesai)->sum('jumlah'),
                    'pemakai' => DemoData::beririsan($i['id'], $mulai, $selesai)->pluck('unit')->unique()->implode(', '),
                ];
            })
            ->values();
    }

    #[Computed]
    public function detail(): ?array
    {
        return $this->daftar->firstWhere('id', $this->detailId);
    }

    public function lihat(int $id): void
    {
        $this->detailId = $id;
        $this->modal('detail-inventaris')->show();
    }

    public function resetFilter(): void
    {
        $this->reset('cari', 'jenis', 'tanggal');
    }
}; ?>

<div>
    <x-page-heading title="Daftar Inventaris" breadcrumb="Daftar Inventaris" />

    {{-- Kartu filter --}}
    <form wire:submit="$refresh" class="card-otban px-[18px] pt-3.5 pb-4">
        <h2 class="mb-3 text-[17px] font-semibold text-otban-text">Cari dan Filter Inventaris</h2>

        <div class="grid gap-4 md:grid-cols-[330fr_230fr_230fr_1fr] md:items-end">
            <div>
                <label for="cari" class="label-otban">Cari Inventaris</label>
                <input id="cari" type="search" wire:model="cari" placeholder="Nama inventaris" class="input-otban">
            </div>
            <div>
                <label for="jenis" class="label-otban">Jenis/Kategori</label>
                <select id="jenis" wire:model="jenis" class="input-otban">
                    <option value="">Semua kategori</option>
                    @foreach (\App\Support\DemoData::jenis() as $j)
                        <option value="{{ $j }}">{{ $j }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="tanggal" class="label-otban">Tanggal Penggunaan</label>
                <input id="tanggal" type="date" wire:model="tanggal" class="input-otban">
            </div>
            <div class="flex items-center gap-3 md:justify-end">
                @if ($cari !== '' || $jenis !== '' || $tanggal !== '')
                    <button type="button" wire:click="resetFilter" class="text-[13px] font-semibold text-otban-muted hover:text-otban-link">Reset</button>
                @endif
                <flux:button type="submit" variant="primary" class="btn-otban h-[38px] w-full md:w-[150px]">Cari</flux:button>
            </div>
        </div>
    </form>

    <h2 class="section-title-otban mt-[25px] mb-3">Daftar Inventaris</h2>

    <div class="overflow-x-auto" wire:loading.class="opacity-60">
        <table class="table-otban">
            <thead>
                <tr>
                    <th class="w-[14%]">Nama Inventaris/Fasilitas</th>
                    <th class="w-[14%]">Kategori</th>
                    <th class="w-[14%]">Total / Dipinjam / Tersedia</th>
                    <th class="w-[14%]">Kondisi</th>
                    <th class="w-[14%]">Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($this->daftar as $i)
                    <tr wire:key="inv-{{ $i['id'] }}">
                        <td>{{ $i['nama'] }}</td>
                        <td>{{ $i['jenis'] }}</td>
                        <td>{{ $i['jumlah_total'] }} / {{ $i['dipinjam'] }} / {{ $i['tersedia'] }}</td>
                        <td>
                            <span @class([
                                'inline-flex h-[23px] items-center rounded-full px-2.5 text-xs font-semibold',
                                'bg-[#dcfce7] text-[#15803d]' => $i['kondisi'] === 'Baik',
                                'bg-[#fee2e2] text-[#b91c1c]' => $i['kondisi'] !== 'Baik',
                            ])>{{ $i['kondisi'] }}</span>
                        </td>
                        <td>
                            @if ($i['perbaikan'])
                                <span class="text-xs font-semibold text-[#dc2626]">Tidak Tersedia (Perbaikan)</span>
                            @elseif ($i['tersedia'] === 0)
                                <span class="text-xs font-semibold text-[#dc2626]" title="Dipakai: {{ $i['pemakai'] }}">Tidak Tersedia (Dipakai)</span>
                            @else
                                <span class="inline-flex h-[23px] items-center rounded-full bg-[#dcfce7] px-2.5 text-xs font-semibold text-[#15803d]">Tersedia</span>
                            @endif
                        </td>
                        <td>
                            <button type="button" wire:click="lihat({{ $i['id'] }})" class="link-otban">Detail</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-otban-muted">Data tidak ditemukan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <p class="mt-4 text-[11px] text-otban-text">
        Jumlah = total unit / sedang dipinjam / bisa dipinjam {{ $tanggal !== '' ? 'pada '.\Carbon\CarbonImmutable::parse($tanggal)->translatedFormat('l, d F Y') : 'saat ini' }}.
        Barang yang rusak atau sedang perbaikan otomatis berstatus Tidak Tersedia dan tidak bisa diajukan.
    </p>

    {{-- Detail inventaris --}}
    <flux:modal name="detail-inventaris" class="w-full max-w-md">
        @if ($this->detail)
            @php($d = $this->detail)
            <div class="space-y-5">
                <div>
                    <p class="text-xs text-otban-muted">{{ $d['kode'] }}</p>
                    <h3 class="text-xl font-bold text-otban-ink">{{ $d['nama'] }}</h3>
                </div>

                <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-[13px]">
                    <dt class="text-otban-muted">Kategori</dt><dd>{{ $d['jenis'] }}</dd>
                    <dt class="text-otban-muted">Lokasi</dt><dd>{{ $d['lokasi'] }}</dd>
                    <dt class="text-otban-muted">Kondisi</dt><dd>{{ $d['kondisi'] }}</dd>
                    <dt class="text-otban-muted">Jumlah</dt><dd>{{ $d['jumlah_total'] }} unit ({{ $d['tersedia'] }} bisa dipinjam)</dd>
                    @if ($d['pemakai'])
                        <dt class="text-otban-muted">Dipakai oleh</dt><dd>{{ $d['pemakai'] }}</dd>
                    @endif
                </dl>

                <div class="flex flex-wrap justify-end gap-2">
                    <flux:button :href="route('jadwal.index', ['jenis' => $d['jenis']])" wire:navigate>Lihat Jadwal</flux:button>
                    @if (! $d['perbaikan'])
                        <flux:button :href="route('peminjaman.create', ['inventaris' => $d['id']])" variant="primary" class="btn-otban" wire:navigate>Ajukan Peminjaman</flux:button>
                    @endif
                </div>
            </div>
        @endif
    </flux:modal>
</div>
