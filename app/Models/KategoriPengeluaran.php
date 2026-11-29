<?php

namespace App\Models;

use App\Models\Concerns\MilikWarung;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kategori pengeluaran, sekaligus penanda prive.
 *
 * Prive (uang pribadi pemilik) bukan biaya usaha, jadi tidak boleh
 * mengurangi laba. Flag ini yang membedakannya, bukan kolom jenis yang
 * harus dipilih ulang setiap mencatat pengeluaran.
 */
class KategoriPengeluaran extends Model
{
    use MilikWarung;

    protected $table = 'kategori_pengeluarans';

    protected $fillable = [
        'warung_id',
        'nama',
        'adalah_prive',
    ];

    protected function casts(): array
    {
        return [
            'adalah_prive' => 'boolean',
        ];
    }

    public function pengeluaran(): HasMany
    {
        return $this->hasMany(Pengeluaran::class, 'kategori_id');
    }
}
