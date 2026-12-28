<?php

namespace App\Models;

use App\Models\Concerns\MilikWarung;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pengeluaran extends Model
{
    use MilikWarung;

    protected $table = 'pengeluarans';

    /** nomor_transaksi hanya diisi sistem (forceFill), tidak pernah dari form manual. */
    protected $fillable = [
        'warung_id',
        'kategori_id',
        'kategori',
        'tanggal',
        'jumlah',
        'keterangan',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'jumlah' => 'integer',
        ];
    }

    public function kategoriPengeluaran(): BelongsTo
    {
        return $this->belongsTo(KategoriPengeluaran::class, 'kategori_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Prive adalah pengambilan uang pribadi pemilik. Uangnya keluar dari kas,
     * tapi BUKAN biaya usaha, jadi tidak boleh mengurangi laba.
     */
    public function getAdalahPriveAttribute(): bool
    {
        return (bool) $this->kategoriPengeluaran?->adalah_prive;
    }
}
