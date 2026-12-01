<?php

namespace App\Models;

use App\Enums\StatusPeminjaman;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $peminjaman_id
 * @property StatusPeminjaman $status
 * @property int|null $oleh_id
 * @property string|null $catatan
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $oleh
 */
#[Fillable(['peminjaman_id', 'status', 'oleh_id', 'catatan'])]
class RiwayatStatusPeminjaman extends Model
{
    protected $table = 'riwayat_status_peminjaman';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => StatusPeminjaman::class,
        ];
    }

    /**
     * @return BelongsTo<Peminjaman, $this>
     */
    public function peminjaman(): BelongsTo
    {
        return $this->belongsTo(Peminjaman::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function oleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'oleh_id');
    }
}
