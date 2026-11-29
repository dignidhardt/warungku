<?php

namespace App\Models;

use App\Models\Concerns\MilikWarung;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satuan kemasan (karung, dus, renceng, ...).
 *
 * Berbeda dari `Satuan`, satuan kemasan BUKAN satuan dasar: satu kemasan
 * berisi sejumlah satuan dasar (lihat `Stok::isi_kemasan`). Produk kini
 * menautkannya lewat `stok.satuan_kemisan_id`; kolom teks lama tetap
 * disimpan sebagai salinan tampilan.
 *
 * Di UI laman master data, tabel ini tampil di laman **Satuan Jual**
 * (keputusan pengguna: kemasan = satuan penjualan).
 */
class SatuanKemasan extends Model
{
    use MilikWarung;

    protected $table = 'satuan_kemisans';

    protected $fillable = [
        'warung_id',
        'nama',
    ];

    public function produk(): HasMany
    {
        return $this->hasMany(Stok::class, 'satuan_kemisan_id');
    }
}
