<?php

namespace App\Models;

use App\Models\Concerns\MilikWarung;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kategori pemasukan. Strukturnya sama dengan kategori pengeluaran, tanpa
 * flag prive karena pemasukan tidak memengaruhi laba.
 */
class KategoriPemasukan extends Model
{
    use MilikWarung;

    protected $table = 'kategori_pemasukans';

    protected $fillable = [
        'warung_id',
        'nama',
    ];

    public function pemasukan(): HasMany
    {
        return $this->hasMany(Pemasukan::class, 'kategori_id');
    }
}
