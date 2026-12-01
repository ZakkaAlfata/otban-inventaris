<?php

namespace App\Models;

use Database\Factories\JenisInventarisFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $nama
 * @property string $prefiks_kode
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['nama', 'prefiks_kode'])]
class JenisInventaris extends Model
{
    /** @use HasFactory<JenisInventarisFactory> */
    use HasFactory;

    protected $table = 'jenis_inventaris';

    /**
     * @return HasMany<Inventaris, $this>
     */
    public function inventaris(): HasMany
    {
        return $this->hasMany(Inventaris::class);
    }

    /**
     * Kode berikutnya untuk barang baru jenis ini, mis. "EL-04".
     */
    public function kodeBerikutnya(): string
    {
        $terakhir = $this->inventaris()
            ->pluck('kode')
            ->map(fn (string $kode): int => (int) substr($kode, strlen($this->prefiks_kode) + 1))
            ->max();

        return sprintf('%s-%02d', $this->prefiks_kode, (int) $terakhir + 1);
    }
}
