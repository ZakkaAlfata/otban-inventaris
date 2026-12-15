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

    #[Url(as: 'dari')]
    public string $jamMulai = '';

    #[Url(as: 'sampai')]
    public string $jamSelesai = '';

    public ?int $detailId = null;

    /**
     * Rentang waktu pengecekan (SKPL kebutuhan 2: filter tanggal dan jam):
     * jam terpilih pada tanggal terpilih (hari ini bila tanggal kosong), seharian bila hanya tanggal yang diisi,
     * atau saat ini bila keduanya kosong.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    protected function rentang(): array
    {
        $hari = rescue(fn () => $this->tanggal !== '' ? CarbonImmutable::createFromFormat('Y-m-d', $this->tanggal)->startOfDay() : null, null, false);
        $jam = $this->rentangJam($hari ?? CarbonImmutable::today());

        if ($jam !== null) {
            return $jam;
        }

        if ($hari !== null) {
            return [$hari, $hari->endOfDay()];
        }

        $sekarang = CarbonImmutable::now();

        return [$sekarang, $sekarang->addMinute()];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    protected function rentangJam(CarbonImmutable $hari): ?array
    {
        if (! preg_match('/^\d{2}:\d{2}$/', $this->jamMulai) || ! preg_match('/^\d{2}:\d{2}$/', $this->jamSelesai)) {
            return null;
        }

        $mulai = $hari->setTimeFromTimeString($this->jamMulai);
        $selesai = $hari->setTimeFromTimeString($this->jamSelesai);

        return $selesai->greaterThan($mulai) ? [$mulai, $selesai] : null;
    }

    public function terapkan(): void
    {
        $this->validate([
            'tanggal' => ['nullable', 'date_format:Y-m-d'],
            'jamMulai' => ['nullable', 'required_with:jamSelesai', 'date_format:H:i'],
            'jamSelesai' => ['nullable', 'required_with:jamMulai', 'date_format:H:i', 'after:jamMulai'],
        ], [
            'jamMulai.required_with' => 'Isi jam mulai dan jam selesai sekaligus.',
            'jamSelesai.required_with' => 'Isi jam mulai dan jam selesai sekaligus.',
            'jamSelesai.after' => 'Jam selesai harus setelah jam mulai.',
        ]);

        unset($this->daftar);
    }

    /**
     * Keterangan rentang waktu yang sedang dipakai untuk menghitung ketersediaan.
     */
    public function keteranganRentang(): string
    {
        if ($this->tanggal === '' && $this->jamMulai === '') {
            return 'saat ini';
        }

        [$mulai, $selesai] = $this->rentang();

        return 'pada '.$mulai->translatedFormat('l, d F Y')
            .($this->rentangJam($mulai->startOfDay()) !== null ? ' pukul '.$mulai->format('H.i').'–'.$selesai->format('H.i') : '');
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

    /**
     * Parameter form pengajuan: inventaris terpilih, ditambah waktu bila tanggal dan jam sedang difilter.
     *
     * @return array<string, int|string>
     */
    public function parameterAjukan(int $inventarisId): array
    {
        $parameter = ['inventaris' => $inventarisId];

        if ($this->tanggal !== '' || $this->jamMulai !== '') {
            [$mulai, $selesai] = $this->rentang();

            if ($mulai->isFuture() && $this->rentangJam($mulai->startOfDay()) !== null) {
                $parameter += ['mulai' => $mulai->format('Y-m-d\TH:i'), 'selesai' => $selesai->format('Y-m-d\TH:i')];
            }
        }

        return $parameter;
    }

    public function resetFilter(): void
    {
        $this->reset('cari', 'jenis', 'tanggal', 'jamMulai', 'jamSelesai');
        $this->resetErrorBag();
    }
}; ?>

<div>
    <x-page-heading title="Daftar Inventaris" breadcrumb="Daftar Inventaris" />

    {{-- Kartu filter --}}
    <form wire:submit="terapkan" class="card-otban px-[18px] pt-3.5 pb-4" novalidate>
        <h2 class="mb-3 text-[17px] font-semibold text-otban-text">Cari dan Filter Inventaris</h2>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-[280fr_200fr_190fr_120fr_120fr_1fr] xl:items-start">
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
            <div>
                <label for="jamMulai" class="label-otban">Jam Mulai</label>
                <input id="jamMulai" type="time" wire:model="jamMulai" @class(['input-otban', 'border-[#dc2626]!' => $errors->has('jamMulai')])>
                @error('jamMulai') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="jamSelesai" class="label-otban">Jam Selesai</label>
                <input id="jamSelesai" type="time" wire:model="jamSelesai" @class(['input-otban', 'border-[#dc2626]!' => $errors->has('jamSelesai')])>
                @error('jamSelesai') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
            </div>
            <div class="flex items-center gap-3 md:justify-end xl:pt-[21px]">
                @if ($cari !== '' || $jenis !== '' || $tanggal !== '' || $jamMulai !== '' || $jamSelesai !== '')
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
                    <th class="w-[16%]">Nama Inventaris/Fasilitas</th>
                    <th class="w-[13%]">Kategori</th>
                    <th class="w-[12%]">Lokasi</th>
                    <th class="w-[13%]">Total / Dipinjam / Tersedia</th>
                    <th class="w-[10%]">Kondisi</th>
                    <th class="w-[20%]">Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($this->daftar as $i)
                    <tr wire:key="inv-{{ $i['id'] }}">
                        <td>{{ $i['nama'] }}</td>
                        <td>{{ $i['jenis'] }}</td>
                        <td>{{ $i['lokasi'] }}</td>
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
                                <span class="text-xs font-semibold text-[#dc2626]">Tidak Tersedia (Dipakai)</span>
                            @else
                                <span class="inline-flex h-[23px] items-center rounded-full bg-[#dcfce7] px-2.5 text-xs font-semibold text-[#15803d]">Tersedia</span>
                            @endif
                            @if ($i['pemakai'] !== '')
                                <p class="mt-1 text-[11px] text-otban-muted">Dipakai: {{ $i['pemakai'] }}</p>
                            @endif
                        </td>
                        <td class="space-x-3 whitespace-nowrap">
                            <button type="button" wire:click="lihat({{ $i['id'] }})" class="link-otban">Detail</button>
                            @if (! $i['perbaikan'] && $i['tersedia'] > 0)
                                <a href="{{ route('peminjaman.create', $this->parameterAjukan($i['id'])) }}" wire:navigate class="link-otban">Ajukan</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-otban-muted">Data tidak ditemukan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <p class="mt-4 text-[11px] text-otban-text">
        Jumlah = total unit / sedang dipinjam / bisa dipinjam {{ $this->keteranganRentang() }}.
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
                        <flux:button :href="route('peminjaman.create', $this->parameterAjukan($d['id']))" variant="primary" class="btn-otban" wire:navigate>Ajukan Peminjaman</flux:button>
                    @endif
                </div>
            </div>
        @endif
    </flux:modal>
</div>
