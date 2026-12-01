<?php

namespace App\Models;

use App\Enums\JenisUnit;
use Database\Factories\UnitKerjaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Unit kerja dalam struktur organisasi OTBAN III.
 *
 * @property int $id
 * @property string $nama
 * @property JenisUnit $jenis
 * @property int|null $induk_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['nama', 'jenis', 'induk_id'])]
class UnitKerja extends Model
{
    /** @use HasFactory<UnitKerjaFactory> */
    use HasFactory;

    protected $table = 'unit_kerja';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jenis' => JenisUnit::class,
        ];
    }

    /**
     * Unit yang membawahi unit ini.
     *
     * @return BelongsTo<UnitKerja, $this>
     */
    public function induk(): BelongsTo
    {
        return $this->belongsTo(self::class, 'induk_id');
    }

    /**
     * Unit yang dibawahi unit ini.
     *
     * @return HasMany<UnitKerja, $this>
     */
    public function bawahan(): HasMany
    {
        return $this->hasMany(self::class, 'induk_id');
    }

    /**
     * Pegawai yang bertugas di unit ini.
     *
     * @return HasMany<User, $this>
     */
    public function pegawai(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
