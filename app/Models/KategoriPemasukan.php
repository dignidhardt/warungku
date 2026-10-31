<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kategori pemasukan. Strukturnya sama dengan kategori pengeluaran, tanpa
 * flag prive karena pemasukan tidak memengaruhi laba.
 */
class KategoriPemasukan extends Model
{
    protected $table = 'kategori_pemasukans';

    protected $fillable = [
        'nama',
    ];

    public function pemasukan(): HasMany
    {
        return $this->hasMany(Pemasukan::class, 'kategori_id');
    }
}
