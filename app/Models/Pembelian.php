<?php

namespace App\Models;

use App\Models\Concerns\MilikWarung;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pembelian extends Model
{
    use MilikWarung;

    public const SUMBER_MANUAL = 'manual';
    public const SUMBER_RESTOK = 'restok';
    public const SUMBER_STOK_AWAL = 'stok_awal';

    protected $table = 'pembelians';

    protected $fillable = [
        'warung_id',
        'nomor_pembelian',
        'supplier',
        'sumber',
        'tanggal',
        'total',
        'keterangan',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'total' => 'integer',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PembelianItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function labelSumber(): string
    {
        return match ($this->sumber) {
            self::SUMBER_RESTOK => 'Tambah stok (Inventaris)',
            self::SUMBER_STOK_AWAL => 'Stok awal produk',
            default => 'Form pembelian',
        };
    }
}
