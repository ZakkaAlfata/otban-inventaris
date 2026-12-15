<?php

namespace App\Models;

use App\Enums\KondisiInventaris;
use App\Enums\StatusPeminjaman;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\PeminjamanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Pengajuan peminjaman inventaris (SKPL Bab 4).
 *
 * @property int $id
 * @property string $nomor
 * @property int $pemohon_id
 * @property int|null $unit_kerja_id
 * @property int $inventaris_id
 * @property int $jumlah
 * @property CarbonImmutable $mulai
 * @property CarbonImmutable $selesai
 * @property string $kegiatan
 * @property string $keperluan
 * @property StatusPeminjaman $status
 * @property CarbonImmutable $diajukan_pada
 * @property string|null $alasan
 * @property int|null $diputus_oleh_id
 * @property CarbonImmutable|null $keputusan_pada
 * @property string|null $catatan_keputusan
 * @property CarbonImmutable|null $diserahkan_pada
 * @property int|null $jumlah_diserahkan
 * @property KondisiInventaris|null $kondisi_serah
 * @property string|null $kelengkapan_serah
 * @property string|null $catatan_serah
 * @property int|null $petugas_serah_id
 * @property CarbonImmutable|null $dikembalikan_pada
 * @property int|null $jumlah_kembali
 * @property KondisiInventaris|null $kondisi_kembali
 * @property string|null $kelengkapan_kembali
 * @property string|null $catatan_kembali
 * @property int|null $petugas_kembali_id
 * @property CarbonImmutable|null $waktu_dicatat
 * @property string|null $alasan_backdate
 * @property int|null $terlambat_menit
 * @property CarbonImmutable|null $pengingat_dikirim_pada
 * @property string|null $dibatalkan_oleh
 * @property CarbonImmutable|null $dibatalkan_pada
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property bool $is_demo
 * @property-read User $pemohon
 * @property-read UnitKerja|null $unitKerja
 * @property-read Inventaris $inventaris
 * @property-read User|null $pemutus
 * @property-read User|null $petugasSerah
 * @property-read User|null $petugasKembali
 */
#[Fillable([
    'nomor', 'pemohon_id', 'unit_kerja_id', 'inventaris_id', 'jumlah', 'mulai', 'selesai', 'kegiatan', 'keperluan',
    'status', 'diajukan_pada', 'alasan', 'diputus_oleh_id', 'keputusan_pada', 'catatan_keputusan',
    'diserahkan_pada', 'jumlah_diserahkan', 'kondisi_serah', 'kelengkapan_serah', 'catatan_serah', 'petugas_serah_id',
    'dikembalikan_pada', 'jumlah_kembali', 'kondisi_kembali', 'kelengkapan_kembali', 'catatan_kembali', 'petugas_kembali_id',
    'waktu_dicatat', 'alasan_backdate', 'terlambat_menit', 'pengingat_dikirim_pada', 'dibatalkan_oleh', 'dibatalkan_pada',
])]
class Peminjaman extends Model
{
    /** @use HasFactory<PeminjamanFactory> */
    use HasFactory;

    protected $table = 'peminjaman';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jumlah' => 'integer',
            'mulai' => 'immutable_datetime',
            'selesai' => 'immutable_datetime',
            'status' => StatusPeminjaman::class,
            'diajukan_pada' => 'immutable_datetime',
            'keputusan_pada' => 'immutable_datetime',
            'diserahkan_pada' => 'immutable_datetime',
            'jumlah_diserahkan' => 'integer',
            'kondisi_serah' => KondisiInventaris::class,
            'dikembalikan_pada' => 'immutable_datetime',
            'jumlah_kembali' => 'integer',
            'kondisi_kembali' => KondisiInventaris::class,
            'waktu_dicatat' => 'immutable_datetime',
            'terlambat_menit' => 'integer',
            'pengingat_dikirim_pada' => 'immutable_datetime',
            'dibatalkan_pada' => 'immutable_datetime',
            'is_demo' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function pemohon(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pemohon_id');
    }

    /**
     * Unit kerja pemohon saat mengajukan.
     *
     * @return BelongsTo<UnitKerja, $this>
     */
    public function unitKerja(): BelongsTo
    {
        return $this->belongsTo(UnitKerja::class);
    }

    /**
     * @return BelongsTo<Inventaris, $this>
     */
    public function inventaris(): BelongsTo
    {
        return $this->belongsTo(Inventaris::class);
    }

    /**
     * Atasan yang menyetujui/menolak.
     *
     * @return BelongsTo<User, $this>
     */
    public function pemutus(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diputus_oleh_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function petugasSerah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'petugas_serah_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function petugasKembali(): BelongsTo
    {
        return $this->belongsTo(User::class, 'petugas_kembali_id');
    }

    /**
     * @return HasMany<RiwayatStatusPeminjaman, $this>
     */
    public function riwayatStatus(): HasMany
    {
        return $this->hasMany(RiwayatStatusPeminjaman::class)->orderBy('created_at')->orderBy('id');
    }

    /**
     * Peminjaman berstatus pengunci jadwal yang beririsan dengan rentang waktu (SKPL aturan bisnis 4).
     *
     * Peminjaman Terlambat dianggap masih memakai inventaris sampai benar-benar dikembalikan,
     * sehingga tetap dihitung untuk periode mana pun setelah waktu mulainya. Hal yang sama berlaku
     * untuk peminjaman Sedang Dipinjam yang sudah lewat jadwal tetapi belum sempat ditandai Terlambat.
     *
     * @param  Builder<Peminjaman>  $query
     */
    public function scopeBeririsan(Builder $query, int $inventarisId, CarbonInterface $mulai, CarbonInterface $selesai, ?string $kecualiNomor = null): void
    {
        $query->where('inventaris_id', $inventarisId)
            ->whereIn('status', array_map(fn (StatusPeminjaman $s): string => $s->value, StatusPeminjaman::pengunciJadwal()))
            ->where('mulai', '<', $selesai)
            ->where(fn (Builder $q) => $q->where('status', StatusPeminjaman::Terlambat->value)
                ->orWhere(fn (Builder $lewat) => $lewat->where('status', StatusPeminjaman::SedangDipinjam->value)->where('selesai', '<=', now()))
                ->orWhere('selesai', '>', $mulai))
            ->when($kecualiNomor !== null, fn (Builder $q) => $q->where('nomor', '!=', $kecualiNomor));
    }

    /**
     * Nomor pengajuan berikutnya untuk tahun berjalan, mis. PGJ-2026-0024.
     * Panggil di dalam transaksi agar baris yang dibaca terkunci sampai pengajuan baru tersimpan.
     */
    public static function nomorBerikutnya(?CarbonInterface $pada = null): string
    {
        $tahun = ($pada ?? now())->format('Y');
        $terakhir = static::query()->where('nomor', 'like', "PGJ-{$tahun}-%")->lockForUpdate()->max('nomor');

        return sprintf('PGJ-%s-%04d', $tahun, $terakhir ? (int) substr((string) $terakhir, -4) + 1 : 1);
    }

    /**
     * Catat perubahan status ke riwayat.
     */
    public function catatRiwayat(?int $olehId = null, ?string $catatan = null): void
    {
        $this->riwayatStatus()->create(['status' => $this->status, 'oleh_id' => $olehId, 'catatan' => $catatan]);
    }

    /**
     * Bentuk baris yang dipakai halaman (sama dengan data contoh sebelumnya).
     *
     * @return array<string, mixed>
     */
    public function keBaris(?int $penggunaId = null): array
    {
        return [
            'id' => $this->id,
            'nomor' => $this->nomor,
            'saya' => $penggunaId !== null && $this->pemohon_id === $penggunaId,
            'pemohon_id' => $this->pemohon_id,
            'pemohon' => $this->pemohon->name,
            'unit' => $this->unitKerja->nama ?? '-',
            'inventaris_id' => $this->inventaris_id,
            'inventaris' => $this->inventaris->nama,
            'jenis' => $this->inventaris->jenis->nama,
            'jumlah' => $this->jumlah,
            'mulai' => $this->mulai,
            'selesai' => $this->selesai,
            'kegiatan' => $this->kegiatan,
            'keperluan' => $this->keperluan,
            'status' => $this->status,
            'diajukan' => $this->diajukan_pada,
            'alasan' => $this->alasan,
            'pemutus' => $this->pemutus?->name,
            'keputusan' => $this->keputusan_pada,
            'catatan_keputusan' => $this->catatan_keputusan,
            'diserahkan' => $this->diserahkan_pada,
            'jumlah_diserahkan' => $this->jumlah_diserahkan,
            'kondisi_serah' => $this->kondisi_serah?->label(),
            'kelengkapan_serah' => $this->kelengkapan_serah,
            'catatan_serah' => $this->catatan_serah,
            'petugas_serah' => $this->petugasSerah?->name,
            'dikembalikan' => $this->dikembalikan_pada,
            'jumlah_kembali' => $this->jumlah_kembali,
            'kondisi_kembali' => $this->kondisi_kembali?->label(),
            'kelengkapan_kembali' => $this->kelengkapan_kembali,
            'catatan_kembali' => $this->catatan_kembali,
            'petugas_kembali' => $this->petugasKembali?->name,
            'waktu_dicatat' => $this->waktu_dicatat,
            'alasan_backdate' => $this->alasan_backdate,
            'terlambat_menit' => $this->terlambat_menit,
            'dibatalkan_oleh' => $this->dibatalkan_oleh,
            'dibatalkan_pada' => $this->dibatalkan_pada,
        ];
    }
}
