<?php

namespace App\Models;

use App\Models\Concerns\MilikWarung;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pemasukan extends Model
{
    use MilikWarung;

    protected $table = 'pemasukans';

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

    public function kategoriPemasukan(): BelongsTo
    {
        return $this->belongsTo(KategoriPemasukan::class, 'kategori_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
