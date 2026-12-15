<?php

namespace App\Models;

use App\Enums\KondisiInventaris;
use App\Enums\StatusInventaris;
use Database\Factories\InventarisFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $kode
 * @property string $nama
 * @property int $jenis_inventaris_id
 * @property string $lokasi
 * @property int $jumlah_total
 * @property int $jumlah_tidak_layak
 * @property KondisiInventaris $kondisi
 * @property StatusInventaris $status
 * @property bool $aktif
 * @property bool $is_demo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read JenisInventaris $jenis
 */
#[Fillable(['kode', 'nama', 'jenis_inventaris_id', 'lokasi', 'jumlah_total', 'jumlah_tidak_layak', 'kondisi', 'status', 'aktif', 'is_demo'])]
class Inventaris extends Model
{
    /** @use HasFactory<InventarisFactory> */
    use HasFactory;

    protected $table = 'inventaris';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'jumlah_tidak_layak' => 0,
        'kondisi' => 'baik',
        'status' => 'tersedia',
        'aktif' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jumlah_total' => 'integer',
            'jumlah_tidak_layak' => 'integer',
            'kondisi' => KondisiInventaris::class,
            'status' => StatusInventaris::class,
            'aktif' => 'boolean',
            'is_demo' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<JenisInventaris, $this>
     */
    public function jenis(): BelongsTo
    {
        return $this->belongsTo(JenisInventaris::class, 'jenis_inventaris_id');
    }

    /**
     * @param  Builder<Inventaris>  $query
     */
    public function scopeAktif(Builder $query): void
    {
        $query->where('aktif', true);
    }

    /**
     * Unit yang layak dipinjam (SKPL aturan bisnis 3).
     */
    public function jumlahLayak(): int
    {
        return max(0, $this->jumlah_total - $this->jumlah_tidak_layak);
    }

    /**
     * Tidak ada satu unit pun yang layak dipinjam (seluruhnya rusak/dalam perbaikan).
     */
    public function seluruhnyaTidakLayak(): bool
    {
        return $this->jumlahLayak() === 0;
    }

    /**
     * Bentuk baris yang dipakai halaman peminjaman berbasis data contoh (sampai Tahap 3).
     *
     * @return array{id: int, kode: string, nama: string, jenis: string, lokasi: string, jumlah_total: int, jumlah_tidak_layak: int, kondisi: string, status: string, perbaikan: bool, aktif: bool}
     */
    public function keBaris(): array
    {
        return [
            'id' => $this->id,
            'kode' => $this->kode,
            'nama' => $this->nama,
            'jenis' => $this->jenis->nama,
            'lokasi' => $this->lokasi,
            'jumlah_total' => $this->jumlah_total,
            'jumlah_tidak_layak' => $this->jumlah_tidak_layak,
            'kondisi' => $this->kondisi->label(),
            'status' => $this->status->label(),
            'perbaikan' => $this->seluruhnyaTidakLayak(),
            'aktif' => $this->aktif,
        ];
    }
}
