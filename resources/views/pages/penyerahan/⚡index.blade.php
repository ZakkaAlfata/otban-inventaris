<?php

use App\Enums\Peran;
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
 * Penyerahan Inventaris (Pengelola) — Figma MOCKUP "13_serah_terima_pengembalian",
 * SKPL Tabel 4.11 & 4.12, aturan bisnis 6 & 7.
 */
new #[Title('Penyerahan Inventaris')] class extends Component {
    #[Url]
    public ?string $pilih = null;

    public int|string $jumlah = '';

    public string $kondisi = '';

    public string $kelengkapan = '';

    public string $catatan = '';

    public string $alasanBatal = '';

    public int|string $inventarisBaru = '';

    public string $mulaiBaru = '';

    public string $selesaiBaru = '';

    public string $alasanUbah = '';

    /**
     * Dijalankan pada setiap permintaan (termasuk aksi Livewire), bukan hanya saat halaman dibuka.
     */
    public function boot(): void
    {
        Peran::wajib(Peran::Pengelola);
    }

    public function mount(): void
    {
        if ($this->terpilih) {
            $this->jumlah = $this->terpilih['jumlah'];
        }
    }

    #[Computed]
    public function daftar(): Collection
    {
        return DemoData::peminjaman()->where('status', StatusPeminjaman::Disetujui)->sortBy('mulai')->values();
    }

    #[Computed]
    public function terpilih(): ?array
    {
        $p = $this->pilih ? DemoData::peminjamanByNomor($this->pilih) : null;

        return $p && $p['status'] === StatusPeminjaman::Disetujui ? $p : null;
    }

    public function pilihPengajuan(string $nomor): void
    {
        $this->pilih = $nomor;
        $this->reset('kondisi', 'kelengkapan', 'catatan', 'alasanBatal');
        $this->resetErrorBag();
        unset($this->terpilih);
        $this->jumlah = $this->terpilih['jumlah'] ?? '';
    }

    public function simpan(): void
    {
        $p = $this->terpilih;

        if (! $p) {
            $this->addError('pilih', 'Pilih pengajuan berstatus Disetujui terlebih dahulu.');

            return;
        }

        $this->validate([
            'jumlah' => ['required', 'integer', 'min:1', 'max:'.$p['jumlah']],
            'kondisi' => ['required', Rule::in(['Baik'])],
            'kelengkapan' => ['required', Rule::in(['Lengkap', 'Tidak lengkap'])],
            'catatan' => [Rule::requiredIf((int) $this->jumlah < $p['jumlah'] || $this->kelengkapan === 'Tidak lengkap'), 'nullable', 'string', 'max:500'],
        ], [
            'jumlah.max' => 'Jumlah diserahkan tidak boleh melebihi jumlah diajukan ('.$p['jumlah'].').',
            'kondisi.in' => 'Barang yang rusak tidak dapat diserahkan. Gunakan "Laporkan Barang Rusak".',
            'catatan.required' => 'Catatan wajib diisi bila jumlah dikurangi atau kelengkapan tidak lengkap.',
        ], [
            'kondisi' => 'kondisi inventaris',
        ]);

        DemoData::ubahPeminjaman($p['nomor'], [
            'status' => StatusPeminjaman::SedangDipinjam,
            'diserahkan' => CarbonImmutable::now(),
            'jumlah_diserahkan' => (int) $this->jumlah,
            'kondisi_serah' => $this->kondisi,
            'kelengkapan_serah' => $this->kelengkapan,
            'catatan_serah' => trim($this->catatan) ?: null,
            'petugas_serah' => auth()->user()->name,
        ]);

        Flux::toast(variant: 'success', heading: 'Penyerahan tersimpan', text: "{$p['nomor']} berstatus Sedang Dipinjam. Silakan serahkan inventaris kepada pemohon.");
        $this->selesai();
    }

    public function laporkanRusak(): void
    {
        $p = $this->terpilih;

        if (! $p) {
            $this->addError('pilih', 'Pilih pengajuan berstatus Disetujui terlebih dahulu.');

            return;
        }

        $this->validate([
            'kondisi' => ['required', Rule::in(['Rusak Ringan', 'Rusak Berat'])],
            'alasanBatal' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'kondisi.required' => 'Pilih kondisi "Rusak Ringan" atau "Rusak Berat".',
            'kondisi.in' => 'Pilih kondisi "Rusak Ringan" atau "Rusak Berat".',
            'alasanBatal.required' => 'Alasan pembatalan wajib diisi.',
            'alasanBatal.min' => 'Alasan pembatalan minimal 5 karakter.',
        ]);

        DemoData::ubahPeminjaman($p['nomor'], [
            'status' => StatusPeminjaman::Dibatalkan,
            'alasan' => 'Dibatalkan Pengelola Inventaris: '.trim($this->alasanBatal),
            'dibatalkan_oleh' => 'Pengelola Inventaris',
            'dibatalkan_pada' => CarbonImmutable::now(),
        ]);

        // Perbarui kondisi & status inventaris sesuai hasil pemeriksaan (SKPL aturan bisnis 7).
        $inv = DemoData::inventarisById($p['inventaris_id']);
        $tidakLayak = min($inv['jumlah_total'], $inv['jumlah_tidak_layak'] + $p['jumlah']);
        DemoData::perbaruiInventaris($p['inventaris_id'], [
            'kondisi' => $this->kondisi,
            'jumlah_tidak_layak' => $tidakLayak,
            'status' => 'Perbaikan',
        ]);

        Flux::toast(variant: 'warning', heading: 'Pengajuan dibatalkan', text: "{$p['nomor']} dibatalkan; pemohon menerima notifikasi beserta alasannya.");
        $this->selesai();
    }

    /**
     * Inventaris aktif yang dapat dipilih sebagai unit pengganti.
     */
    #[Computed]
    public function pilihanInventaris(): Collection
    {
        return DemoData::inventaris()->reject(fn (array $i): bool => $i['perbaikan'])->sortBy(['jenis', 'nama'])->values();
    }

    public function bukaUbahJadwal(): void
    {
        $p = $this->terpilih;

        if (! $p) {
            $this->addError('pilih', 'Pilih pengajuan berstatus Disetujui terlebih dahulu.');

            return;
        }

        $this->resetErrorBag();
        $this->inventarisBaru = $p['inventaris_id'];
        $this->mulaiBaru = $p['mulai']->format('Y-m-d\TH:i');
        $this->selesaiBaru = $p['selesai']->format('Y-m-d\TH:i');
        $this->alasanUbah = '';
        $this->modal('ubah-jadwal')->show();
    }

    /**
     * Geser jadwal atau ganti unit sesuai kesepakatan dengan pemohon (SKPL aturan bisnis 9).
     */
    public function simpanUbahJadwal(): void
    {
        $p = $this->terpilih;

        if (! $p) {
            $this->modal('ubah-jadwal')->close();
            $this->addError('pilih', 'Pilih pengajuan berstatus Disetujui terlebih dahulu.');

            return;
        }

        $this->validate([
            'inventarisBaru' => ['required', 'integer', Rule::in($this->pilihanInventaris->pluck('id')->all())],
            'mulaiBaru' => ['required', 'date_format:Y-m-d\TH:i'],
            'selesaiBaru' => ['required', 'date_format:Y-m-d\TH:i', 'after:mulaiBaru'],
            'alasanUbah' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'inventarisBaru.in' => 'Pilih inventaris aktif yang tidak sedang perbaikan.',
            'selesaiBaru.after' => 'Waktu selesai harus setelah waktu mulai.',
            'alasanUbah.required' => 'Alasan perubahan wajib diisi.',
            'alasanUbah.min' => 'Alasan perubahan minimal 5 karakter.',
        ], [
            'inventarisBaru' => 'inventaris',
            'mulaiBaru' => 'waktu mulai',
            'selesaiBaru' => 'waktu selesai',
        ]);

        $sisa = DemoData::ubahJadwalAtauUnit(
            $p['nomor'],
            (int) $this->inventarisBaru,
            CarbonImmutable::createFromFormat('Y-m-d\TH:i', $this->mulaiBaru),
            CarbonImmutable::createFromFormat('Y-m-d\TH:i', $this->selesaiBaru),
            trim($this->alasanUbah),
        );

        if ($sisa !== null) {
            $this->addError('inventarisBaru', "Stok pada jadwal/unit ini tidak mencukupi: tersedia {$sisa} dari {$p['jumlah']} unit yang dibutuhkan.");

            return;
        }

        $this->modal('ubah-jadwal')->close();
        Flux::toast(variant: 'success', heading: 'Jadwal/unit diperbarui', text: "{$p['nomor']} diperbarui; pemohon menerima notifikasi beserta alasannya.");
        $this->reset('inventarisBaru', 'mulaiBaru', 'selesaiBaru', 'alasanUbah');
        unset($this->daftar, $this->terpilih);
    }

    private function selesai(): void
    {
        $this->reset('pilih', 'jumlah', 'kondisi', 'kelengkapan', 'catatan', 'alasanBatal');
        unset($this->daftar, $this->terpilih);
    }
}; ?>

<div>
    <x-page-heading title="Penyerahan Inventaris" breadcrumb="Penyerahan" subtitle="Catat penyerahan inventaris setelah pengajuan disetujui." />

    <h2 class="-mt-2 mb-3 text-xl font-semibold tracking-[-0.005em] text-[#111c3d]">Daftar Peminjaman Disetujui</h2>
    <div class="overflow-x-auto">
        <table class="table-otban">
            <thead><tr><th>No. Pengajuan</th><th>Pemohon</th><th>Inventaris</th><th>Jadwal</th><th>Status</th><th>Aksi</th></tr></thead>
            <tbody>
                @forelse ($this->daftar as $p)
                    <tr wire:key="{{ $p['nomor'] }}" @class(['[&>td]:bg-[#eef3fb]!' => $pilih === $p['nomor']])>
                        <td class="py-[12px]!">{{ $p['nomor'] }}</td>
                        <td>{{ $p['pemohon'] }}</td>
                        <td>{{ $p['inventaris'] }} @if ($p['jumlah'] > 1)<span class="text-otban-muted">({{ $p['jumlah'] }} unit)</span>@endif</td>
                        <td>{{ $p['mulai']->translatedFormat('d M Y, H.i') }}</td>
                        <td><x-status-badge :status="$p['status']" /></td>
                        <td><button type="button" wire:click="pilihPengajuan('{{ $p['nomor'] }}')" class="link-otban">Pilih</button></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-8! text-center text-otban-muted">Tidak ada pengajuan berstatus Disetujui.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <form wire:submit="simpan" class="card-otban mt-6 px-5 pt-3.5 pb-5" novalidate>
        <h2 class="text-base font-semibold text-otban-text">Form Penyerahan</h2>
        @error('pilih') <p class="mt-2 text-[12px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror

        @php($p = $this->terpilih)
        <div class="mt-2 grid gap-x-5 gap-y-4 md:grid-cols-[340fr_340fr_380fr]">
            <div>
                <label class="label-otban" for="nomor">Nomor Pengajuan</label>
                <select id="nomor" wire:change="pilihPengajuan($event.target.value)" class="input-otban">
                    <option value="">Pilih pengajuan</option>
                    @foreach ($this->daftar as $d)<option value="{{ $d['nomor'] }}" @selected($pilih === $d['nomor'])>{{ $d['nomor'] }} · {{ $d['pemohon'] }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="label-otban" for="waktu">Tanggal dan Waktu</label>
                <input id="waktu" type="text" readonly class="input-otban bg-[#f8fafc]" value="{{ now()->translatedFormat('d M Y, H.i') }}">
                <p class="mt-1 text-[11px] text-otban-text">Terisi otomatis saat disimpan</p>
            </div>
            <div>
                <label class="label-otban" for="petugas">Petugas</label>
                <input id="petugas" type="text" readonly class="input-otban bg-[#f8fafc]" value="{{ auth()->user()->name }}">
                <p class="mt-1 text-[11px] text-otban-text">Tidak perlu diisi manual</p>
            </div>

            <div>
                <label class="label-otban" for="kondisi">Kondisi Inventaris</label>
                <select id="kondisi" wire:model.live="kondisi" @class(['input-otban', 'border-[#dc2626]!' => $errors->has('kondisi')])>
                    <option value="">Baik / Rusak ringan / Rusak berat</option>
                    @foreach (['Baik', 'Rusak Ringan', 'Rusak Berat'] as $k)<option value="{{ $k }}">{{ $k }}</option>@endforeach
                </select>
                @error('kondisi') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label-otban" for="jumlah">Jumlah Diserahkan</label>
                <input id="jumlah" type="number" min="1" @if ($p) max="{{ $p['jumlah'] }}" @endif wire:model.live="jumlah" @class(['input-otban', 'border-[#dc2626]!' => $errors->has('jumlah')])>
                <p class="mt-1 text-[11px] text-otban-text">Target (jumlah diajukan): {{ $p['jumlah'] ?? '–' }} unit</p>
                @error('jumlah') <p class="text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label-otban" for="kelengkapan">Kelengkapan</label>
                <select id="kelengkapan" wire:model.live="kelengkapan" @class(['input-otban', 'border-[#dc2626]!' => $errors->has('kelengkapan')])>
                    <option value="">Lengkap / tidak lengkap</option>
                    <option>Lengkap</option><option>Tidak lengkap</option>
                </select>
                @error('kelengkapan') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="label-otban" for="catatan">Catatan Kerusakan</label>
                <input id="catatan" type="text" wire:model="catatan" placeholder="Tuliskan catatan bila ada (opsional)" @class(['input-otban', 'border-[#dc2626]!' => $errors->has('catatan')])>
                @error('catatan') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label-otban" for="alasanBatal">Alasan Pembatalan *</label>
                <input id="alasanBatal" type="text" wire:model="alasanBatal" placeholder="Wajib diisi bila menekan Laporkan Barang Rusak" @class(['input-otban', 'border-[#dc2626]!' => $errors->has('alasanBatal')])>
                @error('alasanBatal') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="mt-4 flex flex-wrap items-start gap-4">
            <p class="min-w-0 flex-1 basis-[480px] rounded-[10px] border border-[#fecaca] bg-[#fef2f2] px-3 py-2 text-xs text-[#b91c1c]">
                Jika barang ternyata rusak setelah pengajuan disetujui: pilih Kondisi "Rusak", isi Alasan Pembatalan (wajib), lalu tekan Laporkan Barang Rusak → status pengajuan menjadi Dibatalkan,
                barang berstatus Tidak Tersedia, pemohon dan atasan mendapat notifikasi, dan pengelola dapat menawarkan barang pengganti.
            </p>
            <div class="flex flex-wrap gap-4 md:pe-[20px]">
                <button type="button" wire:click="bukaUbahJadwal" class="h-[38px] w-[190px] rounded-[8px] border border-otban-link bg-white text-[13px] font-semibold text-otban-link hover:bg-[#eef3fb]">Ubah Jadwal/Unit</button>
                <button type="button" wire:click="laporkanRusak" class="h-[38px] w-[190px] rounded-[8px] border border-otban-link bg-white text-[13px] font-semibold text-otban-link hover:bg-[#eef3fb]">Laporkan Barang Rusak</button>
                <flux:button type="submit" variant="primary" class="btn-otban h-[38px] w-[190px]">Simpan</flux:button>
            </div>
        </div>
    </form>

    {{-- Geser jadwal / ganti unit (SKPL aturan bisnis 9) --}}
    <flux:modal name="ubah-jadwal" class="w-full max-w-lg">
        @if ($p = $this->terpilih)
            <form wire:submit="simpanUbahJadwal" class="space-y-4" novalidate>
                <div>
                    <h3 class="text-lg font-bold text-otban-ink">Ubah Jadwal atau Unit · {{ $p['nomor'] }}</h3>
                    <p class="mt-1 text-[12px] text-otban-text">Gunakan bila jadwal perlu digeser atau unit perlu diganti sesuai kesepakatan dengan pemohon, misalnya karena peminjam sebelumnya terlambat. Stok diperiksa ulang dan pemohon menerima notifikasi.</p>
                </div>

                <div>
                    <label class="label-otban" for="inventarisBaru">Inventaris ({{ $p['jumlah'] }} unit)</label>
                    <select id="inventarisBaru" wire:model="inventarisBaru" @class(['input-otban', 'border-[#dc2626]!' => $errors->has('inventarisBaru')])>
                        @foreach ($this->pilihanInventaris as $i)<option value="{{ $i['id'] }}">{{ $i['nama'] }} · {{ $i['jenis'] }}</option>@endforeach
                    </select>
                    @error('inventarisBaru') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label-otban" for="mulaiBaru">Waktu Mulai</label>
                        <input id="mulaiBaru" type="datetime-local" wire:model="mulaiBaru" @class(['input-otban', 'border-[#dc2626]!' => $errors->has('mulaiBaru')])>
                        @error('mulaiBaru') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="label-otban" for="selesaiBaru">Waktu Selesai</label>
                        <input id="selesaiBaru" type="datetime-local" wire:model="selesaiBaru" @class(['input-otban', 'border-[#dc2626]!' => $errors->has('selesaiBaru')])>
                        @error('selesaiBaru') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div>
                    <label class="label-otban" for="alasanUbah">Alasan Perubahan *</label>
                    <input id="alasanUbah" type="text" wire:model="alasanUbah" placeholder="Mis. disepakati dengan pemohon karena unit sebelumnya terlambat dikembalikan" @class(['input-otban', 'border-[#dc2626]!' => $errors->has('alasanUbah')])>
                    @error('alasanUbah') <p class="mt-1 text-[11px] font-semibold text-[#dc2626]">{{ $message }}</p> @enderror
                </div>

                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button>Batal</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary" class="btn-otban">Simpan Perubahan</flux:button>
                </div>
            </form>
        @endif
    </flux:modal>
</div>
