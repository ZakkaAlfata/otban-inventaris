<?php

use App\Support\DemoData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/*
 * Jadwal Peminjaman Mingguan — Figma MOCKUP "04_jadwal_peminjaman", SKPL storyboard 5.4.
 */
new #[Title('Jadwal Peminjaman')] class extends Component {
    /** Selisih minggu dari minggu ini (0 = minggu ini). */
    #[Url(as: 'minggu')]
    public int $offset = 0;

    #[Url]
    public string $jenis = '';

    #[Url(as: 'q')]
    public string $cari = '';

    public bool $tampilkanPeminjam = false;

    /** Jam mulai setiap baris slot. */
    public const JAM = [7, 8, 9, 10, 11, 12, 13, 14, 15, 16];

    #[Computed]
    public function awalMinggu(): CarbonImmutable
    {
        return CarbonImmutable::today()->startOfWeek()->addWeeks($this->offset);
    }

    /**
     * @return list<CarbonImmutable>
     */
    #[Computed]
    public function hari(): array
    {
        return collect(range(0, 6))->map(fn (int $i) => $this->awalMinggu->addDays($i))->all();
    }

    /**
     * Peminjaman pengunci jadwal pada minggu ini, sesuai filter.
     */
    #[Computed]
    public function peminjaman(): Collection
    {
        $awal = $this->awalMinggu;
        $akhir = $awal->addWeek();

        return DemoData::peminjaman()
            ->filter(fn (array $p) => $p['status']->menguncJadwal())
            ->filter(fn (array $p) => $p['mulai']->lt($akhir) && $p['selesai']->gt($awal))
            ->when($this->jenis !== '', fn ($c) => $c->where('jenis', $this->jenis))
            ->when($this->cari !== '', fn ($c) => $c->filter(fn ($p) => str_contains(mb_strtolower($p['inventaris']), mb_strtolower($this->cari))))
            ->values();
    }

    /**
     * Peminjaman yang memakai slot satu jam pada hari tertentu.
     */
    public function isiSlot(CarbonImmutable $hari, int $jam): Collection
    {
        $mulai = $hari->setTime($jam, 0);
        $selesai = $mulai->addHour();

        return $this->peminjaman->filter(fn (array $p) => $p['mulai']->lt($selesai) && $p['selesai']->gt($mulai));
    }
}; ?>

<div>
    <x-page-heading title="Jadwal Peminjaman" breadcrumb="Jadwal Peminjaman" />

    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-[21px] font-semibold tracking-[-0.005em] text-[#111c3d]">
            Jadwal Peminjaman Mingguan
            <span class="ms-2 text-[13px] font-normal text-otban-muted">
                {{ $this->awalMinggu->translatedFormat('d M') }} – {{ $this->awalMinggu->addDays(6)->translatedFormat('d M Y') }}
            </span>
        </h2>
        <div class="flex items-center gap-10 text-[13px] text-otban-text">
            <button type="button" wire:click="$set('offset', {{ $offset - 1 }})" class="hover:text-otban-link">&lt; Minggu Sebelumnya</button>
            @if ($offset !== 0)
                <button type="button" wire:click="$set('offset', 0)" class="font-semibold text-otban-link hover:underline">Minggu ini</button>
            @endif
            <button type="button" wire:click="$set('offset', {{ $offset + 1 }})" class="hover:text-otban-link">Minggu Berikutnya &gt;</button>
        </div>
    </div>

    {{-- Filter --}}
    <div class="mt-3 flex flex-wrap items-end gap-5">
        <div class="w-full sm:w-[260px]">
            <label for="jenis" class="label-otban">Jenis Barang</label>
            <select id="jenis" wire:model.live="jenis" class="input-otban">
                <option value="">Semua jenis</option>
                @foreach (\App\Support\DemoData::jenis() as $j)
                    <option value="{{ $j }}">{{ $j }}</option>
                @endforeach
            </select>
        </div>
        <div class="w-full sm:w-[300px]">
            <label for="cari" class="label-otban">Cari barang</label>
            <input id="cari" type="search" wire:model.live.debounce.400ms="cari" placeholder="Nama barang (mis. Laptop 14 inci)" class="input-otban">
        </div>
        <label class="flex h-[42px] cursor-pointer items-center gap-2.5 text-xs text-otban-text">
            <input type="checkbox" wire:model.live="tampilkanPeminjam" class="size-[18px] cursor-pointer appearance-none rounded-full border border-otban-link bg-white checked:border-[5px] checked:border-otban-link">
            Tampilkan nama peminjam (opsional)
        </label>
    </div>

    {{-- Grid jadwal --}}
    <div class="mt-[18px] overflow-x-auto rounded-[2px] border border-[#e2e8f0] bg-white" wire:loading.class="opacity-60">
        <table class="w-full min-w-[900px] table-fixed border-collapse text-xs">
            <thead>
                <tr class="bg-[#eef2f9]">
                    <th class="w-[110px] border border-[#e2e8f0] px-2 py-3 text-start font-semibold text-otban-text">Waktu</th>
                    @foreach ($this->hari as $h)
                        <th @class(['border border-[#e2e8f0] px-2 py-3 text-start font-semibold text-otban-text', 'bg-[#dbe6fb]' => $h->isToday()])>
                            {{ $h->translatedFormat('l') }}
                            <span class="ms-1 font-normal text-otban-muted">{{ $h->format('d/m') }}</span>
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach (self::JAM as $jam)
                    <tr wire:key="jam-{{ $jam }}">
                        <td class="border border-[#e2e8f0] px-2 align-middle text-[11px] text-otban-text">
                            {{ sprintf('%02d.00–%02d.00', $jam, $jam + 1) }}
                        </td>
                        @foreach ($this->hari as $h)
                            @php
                                $isi = $this->isiSlot($h, $jam);
                            @endphp
                            <td class="group h-[58px] border border-[#e2e8f0] p-1 align-top">
                                @forelse ($isi as $p)
                                    @php
                                        // Blok lengkap hanya di slot pertama peminjaman pada hari itu; slot berikutnya cukup garis lanjutan.
                                        $awalHari = $p['mulai']->max($h->startOfDay());
                                        $slotPertama = max(self::JAM[0], $awalHari->hour);
                                        $label = $p['inventaris'].' · '.$p['mulai']->translatedFormat('d M H.i').'–'.$p['selesai']->translatedFormat('d M H.i').' · '.$p['unit'];
                                    @endphp
                                    @if ($jam === $slotPertama)
                                        <a href="{{ $p['saya'] ? route('peminjaman.show', $p['nomor']) : '#' }}"
                                           @if ($p['saya']) wire:navigate @else onclick="return false" @endif
                                           title="{{ $label }}"
                                           class="mb-1 block rounded-[8px] border border-[#93c5fd] bg-[#dbeafe] px-1.5 py-1 last:mb-0">
                                            <span class="block truncate text-[11px] font-semibold text-otban-navy">{{ $p['inventaris'] }}</span>
                                            <span class="block truncate text-[10px] font-medium text-otban-navy">
                                                {{ $tampilkanPeminjam ? $p['pemohon'].' · '.$p['unit'] : 'Dipinjam' }}
                                                <span class="opacity-70">s.d. {{ $p['selesai']->isSameDay($h) ? $p['selesai']->format('H.i') : $p['selesai']->translatedFormat('d M') }}</span>
                                            </span>
                                        </a>
                                    @else
                                        <span title="{{ $label }}" class="mb-1 block h-2 rounded-full border border-[#93c5fd] bg-[#dbeafe] last:mb-0" aria-label="Lanjutan {{ $label }}"></span>
                                    @endif
                                @empty
                                    @unless ($h->setTime($jam, 0)->isPast())
                                        <a href="{{ route('peminjaman.create', ['mulai' => $h->setTime($jam, 0)->format('Y-m-d\TH:i'), 'selesai' => $h->setTime($jam + 1, 0)->format('Y-m-d\TH:i')]) }}"
                                           wire:navigate
                                           class="flex h-full min-h-12 items-center justify-center rounded-[8px] text-[11px] font-semibold text-otban-link opacity-0 transition group-hover:bg-otban-row group-hover:opacity-100"
                                           aria-label="Ajukan peminjaman {{ $h->translatedFormat('l d M') }} pukul {{ sprintf('%02d.00', $jam) }}">
                                            + Ajukan
                                        </a>
                                    @endunless
                                @endforelse
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <p class="mt-3 text-xs text-otban-text">
        Filter per jenis barang mengurangi campuran jadwal. Nama peminjam hanya tampil bila opsi dicentang, untuk koordinasi.
        Klik slot kosong untuk langsung membuka form pengajuan dengan tanggal dan jam terisi.
    </p>
</div>
