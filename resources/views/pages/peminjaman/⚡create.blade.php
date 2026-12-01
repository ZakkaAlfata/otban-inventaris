<?php

use App\Enums\StatusPeminjaman;
use App\Support\DemoData;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/*
 * Form Pengajuan Peminjaman — Figma MOCKUP "05_pengajuan_peminjaman", SKPL Tabel 4.5 & 4.8 (ajukan ulang).
 * Pengajuan disimpan ke tabel peminjaman; stok & irisan jadwal dicek dari database.
 */
new #[Title('Pengajuan Peminjaman')] class extends Component {
    /** Nomor pengajuan yang diajukan ulang (mode Ajukan Ulang). */
    #[Url]
    public ?string $ulang = null;

    public string $jenis = '';

    public ?int $inventarisId = null;

    public string $mulai = '';

    public string $selesai = '';

    public int|string $jumlah = 1;

    public string $kegiatan = '';

    public string $keperluan = '';

    public ?string $terkirim = null;

    public function mount(): void
    {
        if ($this->ulang) {
            $p = DemoData::peminjamanByNomor($this->ulang);
            abort_unless($p && $p['saya'] && $p['status'] === StatusPeminjaman::Ditolak, 404);

            $this->jenis = $p['jenis'];
            $this->inventarisId = $p['inventaris_id'];
            $this->jumlah = $p['jumlah'];
            $this->kegiatan = $p['kegiatan'];
            $this->keperluan = $p['keperluan'];

            return;
        }

        if ($inv = DemoData::inventarisById((int) request()->query('inventaris'))) {
            $this->jenis = $inv['jenis'];
            $this->inventarisId = $inv['id'];
        }

        $this->mulai = (string) request()->query('mulai', '');
        $this->selesai = (string) request()->query('selesai', '');
    }

    public function updatedJenis(): void
    {
        if (! $this->opsiInventaris->contains('id', $this->inventarisId)) {
            $this->inventarisId = null;
        }
    }

    #[Computed]
    public function pengajuanUlang(): ?array
    {
        return $this->ulang ? DemoData::peminjamanByNomor($this->ulang) : null;
    }

    /**
     * Inventaris yang dapat diajukan (yang sedang perbaikan tidak ditampilkan).
     */
    #[Computed]
    public function opsiInventaris(): Collection
    {
        return DemoData::inventaris()
            ->reject(fn (array $i) => $i['perbaikan'])
            ->when($this->jenis !== '', fn ($c) => $c->where('jenis', $this->jenis))
            ->values();
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    #[Computed]
    public function periode(): ?array
    {
        try {
            $mulai = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $this->mulai);
            $selesai = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $this->selesai);
        } catch (\Throwable) {
            return null;
        }

        return $mulai && $selesai && $selesai->gt($mulai) ? [$mulai, $selesai] : null;
    }

    #[Computed]
    public function durasi(): string
    {
        if (! $this->periode) {
            return '';
        }

        [$mulai, $selesai] = $this->periode;
        $menit = (int) $mulai->diffInMinutes($selesai);
        $hari = intdiv($menit, 1440);
        $jam = intdiv($menit % 1440, 60);
        $sisa = $menit % 60;

        return collect([$hari ? "{$hari} hari" : null, $jam ? "{$jam} jam" : null, $sisa ? "{$sisa} menit" : null])->filter()->implode(' ');
    }

    /** Stok yang masih dapat dipinjam pada periode terpilih (SKPL aturan bisnis 3 & 4). */
    #[Computed]
    public function stok(): ?int
    {
        if (! $this->inventarisId || ! $this->periode) {
            return null;
        }

        [$mulai, $selesai] = $this->periode;

        // Pada ajukan ulang, pengajuan itu sendiri tidak dihitung sebagai pemakai jadwal.
        return DemoData::tersedia($this->inventarisId, $mulai, $selesai, $this->ulang);
    }

    /**
     * @return array{ok: bool, pesan: string}|null
     */
    #[Computed]
    public function hasil(): ?array
    {
        if ($this->stok === null) {
            return null;
        }

        $jumlah = (int) $this->jumlah;

        if ($this->stok === 0) {
            return ['ok' => false, 'pesan' => 'Jadwal beririsan: inventaris sudah terpakai seluruhnya pada periode ini. Pilih waktu lain atau lihat Jadwal Peminjaman.'];
        }

        if ($jumlah > $this->stok) {
            return ['ok' => false, 'pesan' => "Jumlah yang diajukan ({$jumlah}) melebihi stok tersedia. Maksimal yang dapat dipinjam pada periode ini: {$this->stok} unit."];
        }

        return ['ok' => true, 'pesan' => "Inventaris tersedia pada tanggal dan jam yang dipilih (sisa {$this->stok} unit)."];
    }

    public function kirim(): void
    {
        $this->validate([
            'jenis' => ['required', Rule::in(DemoData::jenis())],
            'inventarisId' => ['required', Rule::in($this->opsiInventaris->pluck('id')->all())],
            'mulai' => ['required', 'date_format:Y-m-d\TH:i', 'after:now'],
            'selesai' => ['required', 'date_format:Y-m-d\TH:i', 'after:mulai'],
            'jumlah' => ['required', 'integer', 'min:1'],
            'kegiatan' => ['required', 'string', 'max:150'],
            'keperluan' => ['required', 'string', 'max:500'],
        ], attributes: [
            'jenis' => 'jenis inventaris',
            'inventarisId' => 'inventaris',
            'mulai' => 'waktu mulai',
            'selesai' => 'waktu selesai',
            'kegiatan' => 'nama kegiatan',
        ], messages: [
            'mulai.after' => 'Waktu mulai harus setelah saat ini.',
            'selesai.after' => 'Waktu selesai harus setelah waktu mulai.',
        ]);

        if ((int) $this->jumlah > (int) $this->stok) {
            $this->addError('jumlah', "Jumlah melebihi stok tersedia (tersedia: {$this->stok})");

            return;
        }

        [$mulai, $selesai] = $this->periode;
        $data = [
            'inventaris_id' => (int) $this->inventarisId,
            'jumlah' => (int) $this->jumlah,
            'mulai' => $mulai,
            'selesai' => $selesai,
            'kegiatan' => trim($this->kegiatan),
            'keperluan' => trim($this->keperluan),
        ];

        if ($this->ulang) {
            // Ajukan ulang memakai nomor yang sama (SKPL aturan bisnis 10).
            DemoData::ubahPeminjaman($this->ulang, $data + [
                'status' => StatusPeminjaman::Menunggu,
                'diajukan' => CarbonImmutable::now(),
                'alasan' => null,
                'keputusan' => null,
            ]);
            $this->terkirim = $this->ulang;
        } else {
            $this->terkirim = DemoData::tambahPengajuan($data);
        }

        $inventaris = DemoData::inventarisById((int) $this->inventarisId)['nama'];
        DemoData::tambahNotifikasi(
            $this->ulang ? 'Pengajuan ulang terkirim' : 'Pengajuan terkirim',
            "Pengajuan {$this->terkirim} ({$inventaris}) terkirim dan menunggu persetujuan Atasan/Kabag.",
            $this->terkirim,
        );

        Flux::toast(
            heading: $this->ulang ? 'Pengajuan Ulang Berhasil' : 'Pengajuan Berhasil',
            text: "{$this->terkirim} berstatus Menunggu Persetujuan.",
            variant: 'success',
        );
    }

    public function pinjamLagi(): void
    {
        $this->reset('ulang', 'jenis', 'inventarisId', 'mulai', 'selesai', 'jumlah', 'kegiatan', 'keperluan', 'terkirim');
    }
}; ?>

<div>
    <x-page-heading :title="$ulang ? 'Ajukan Ulang Pengajuan' : 'Pengajuan Peminjaman'" :breadcrumb="$ulang ? 'Ajukan Ulang' : 'Pengajuan Peminjaman'" />

    @if ($terkirim)
        {{-- Setelah kirim (SKPL Gambar 4.5: tampil "Pengajuan Berhasil" lalu pilihan pinjam lagi) --}}
        <div class="card-otban rounded-[20px] px-6 py-10 text-center">
            <div class="mx-auto flex size-14 items-center justify-center rounded-full bg-[#dcfce7] text-[#15803d]">
                <flux:icon.check class="size-7" />
            </div>
            <h2 class="mt-4 text-xl font-bold text-otban-ink">{{ $ulang ? 'Pengajuan Ulang Berhasil' : 'Pengajuan Berhasil' }}</h2>
            <p class="mt-2 text-[13px] text-otban-text">
                Pengajuan <span class="font-semibold">{{ $terkirim }}</span> berstatus <span class="font-semibold">Menunggu Persetujuan</span>
                dan notifikasi dikirim kepada Atasan/Kabag.
            </p>
            <div class="mt-6 flex flex-wrap justify-center gap-3">
                <button type="button" wire:click="pinjamLagi" class="h-[38px] rounded-[8px] border border-[#cbd5e1] bg-[#f1f5f9] px-5 text-[13px] font-semibold text-[#334155] hover:bg-[#e8edf4]">Pinjam Lagi</button>
                <flux:button :href="route('peminjaman.index')" variant="primary" class="btn-otban h-[38px]" wire:navigate>Lihat Status &amp; Riwayat</flux:button>
            </div>
        </div>
    @else
        <form wire:submit="kirim" class="card-otban rounded-[20px] px-5 pt-3.5 pb-8" novalidate>
            <h2 class="text-base font-semibold text-otban-text">Data Pengajuan</h2>

            @if ($this->pengajuanUlang)
                <div class="mt-3 rounded-[10px] border border-[#fecaca] bg-[#fef2f2] px-4 py-3 text-[13px]">
                    <span class="font-semibold text-[#b91c1c]">Nomor pengajuan tetap {{ $ulang }}.</span>
                    <span class="text-otban-text">Alasan penolakan: {{ $this->pengajuanUlang['alasan'] }}</span>
                </div>
            @endif

            {{-- Data Pemohon --}}
            <h3 class="mt-2 text-lg font-semibold tracking-[-0.005em] text-[#111c3d]">Data Pemohon</h3>
            <div class="mt-2 grid gap-5 md:grid-cols-[500px_500px]">
                <div>
                    <label class="label-otban" for="pemohon">Nama Pemohon</label>
                    <input id="pemohon" type="text" class="input-otban bg-[#f8fafc]" value="{{ auth()->user()->name }}" readonly>
                </div>
                <div>
                    <label class="label-otban" for="unit">Unit Kerja</label>
                    <input id="unit" type="text" class="input-otban bg-[#f8fafc]" value="{{ \App\Support\DemoData::unitSaya() }}" readonly>
                </div>
            </div>

            {{-- Detail Peminjaman --}}
            <h3 class="mt-6 text-lg font-semibold tracking-[-0.005em] text-[#111c3d]">Detail Peminjaman</h3>
            <div class="mt-2 grid gap-5 md:grid-cols-[340fr_480fr_240fr]">
                <div>
                    <label class="label-otban" for="jenis">Jenis Inventaris</label>
                    <select id="jenis" wire:model.live="jenis" @class(['input-otban', 'border-[#dc2626]!' => $errors->has('jenis')])>
                        <option value="">Pilih jenis</option>
                        @foreach (\App\Support\DemoData::jenis() as $j)
                            <option value="{{ $j }}">{{ $j }}</option>
                        @endforeach
                    </select>
                    @error('jenis') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label-otban" for="inventaris">Nama Inventaris/Fasilitas</label>
                    <select id="inventaris" wire:model.live="inventarisId" @disabled($ulang) @class(['input-otban', 'border-[#dc2626]!' => $errors->has('inventarisId')])>
                        <option value="">Pilih inventaris</option>
                        @foreach ($this->opsiInventaris as $i)
                            <option value="{{ $i['id'] }}">{{ $i['nama'] }}</option>
                        @endforeach
                    </select>
                    @error('inventarisId') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label-otban" for="jumlah">
                        Jumlah
                        @if ($this->stok !== null)
                            <span class="ms-1.5 text-[11px] font-normal">(stok tersedia: {{ $this->stok }})</span>
                        @endif
                    </label>
                    @php($jumlahSalah = $errors->has('jumlah') || ($this->hasil && ! $this->hasil['ok'] && (int) $jumlah > (int) $this->stok))
                    <input id="jumlah" type="number" min="1" wire:model.live.debounce.300ms="jumlah"
                           @class(['input-otban', 'border-[1.5px]! border-[#dc2626]!' => $jumlahSalah])>
                    @error('jumlah')
                        <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p>
                    @else
                        @if ($jumlahSalah)
                            <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">Jumlah melebihi stok tersedia (tersedia: {{ $this->stok }})</p>
                        @endif
                    @enderror
                </div>
            </div>

            <div class="mt-4 grid gap-5 md:grid-cols-[340fr_340fr_380fr]">
                <div>
                    <label class="label-otban" for="mulai">Tanggal &amp; Waktu Mulai</label>
                    <input id="mulai" type="datetime-local" wire:model.live="mulai" @class(['input-otban', 'border-[#dc2626]!' => $errors->has('mulai')])>
                    @error('mulai') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label-otban" for="selesai">Tanggal &amp; Waktu Selesai</label>
                    <input id="selesai" type="datetime-local" wire:model.live="selesai" @class(['input-otban', 'border-[#dc2626]!' => $errors->has('selesai')])>
                    @error('selesai') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label-otban" for="durasi">Durasi</label>
                    <input id="durasi" type="text" readonly value="{{ $this->durasi }}" placeholder="Dihitung otomatis" class="input-otban bg-[#f8fafc]">
                </div>
            </div>
            <p class="mt-1 text-[11px] text-otban-text">
                Peminjaman boleh lebih dari satu hari (mis. kendaraan dinas Selasa 08.00 – Kamis 16.00). Sistem memeriksa stok pada seluruh rentang waktu tersebut.
            </p>

            <div class="mt-4 grid gap-5 md:grid-cols-[500fr_580fr]">
                <div>
                    <label class="label-otban" for="kegiatan">Nama Kegiatan</label>
                    <input id="kegiatan" type="text" wire:model="kegiatan" placeholder="Masukkan nama kegiatan" @class(['input-otban', 'border-[#dc2626]!' => $errors->has('kegiatan')])>
                    @error('kegiatan') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label-otban" for="keperluan">Keperluan</label>
                    <input id="keperluan" type="text" wire:model="keperluan" placeholder="Jelaskan keperluan" @class(['input-otban', 'border-[#dc2626]!' => $errors->has('keperluan')])>
                    @error('keperluan') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
                </div>
            </div>

            {{-- Hasil ketersediaan --}}
            <h3 class="mt-8 text-[15px] font-semibold text-otban-text">Hasil Ketersediaan</h3>
            <div class="mt-3 flex min-h-[55px] items-center rounded-[10px] border border-[#f0f2f7] bg-[#fbfcfe] px-4 py-3 text-[13px]" wire:loading.class="opacity-60">
                @if ($this->hasil)
                    <span @class(['font-semibold text-[#15803d]' => $this->hasil['ok'], 'text-[#dc2626]' => ! $this->hasil['ok']])>
                        {{ $this->hasil['ok'] ? '✓' : '✕' }} {{ $this->hasil['pesan'] }}
                    </span>
                @else
                    <span class="text-otban-muted">Pilih inventaris serta tanggal &amp; waktu untuk memeriksa ketersediaan secara otomatis.</span>
                @endif
            </div>

            <div class="mt-9 flex flex-wrap justify-end gap-5 md:pe-[30px]">
                <a href="{{ $ulang ? route('peminjaman.show', $ulang) : route('dashboard') }}" wire:navigate
                   class="flex h-[38px] w-[130px] items-center justify-center rounded-[8px] border border-[#cbd5e1] bg-[#f1f5f9] text-[13px] font-semibold text-[#334155] hover:bg-[#e8edf4]">Batal</a>
                <flux:button type="submit" variant="primary" class="btn-otban h-[38px] w-[160px]" :disabled="$this->hasil && ! $this->hasil['ok']">
                    {{ $ulang ? 'Kirim Ulang' : 'Kirim Pengajuan' }}
                </flux:button>
            </div>
        </form>
    @endif
</div>
