<?php

namespace App\Models;

use App\Models\Concerns\MilikWarung;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kategori produk.
 *
 * Dipakai sebagai isi dropdown "Kategori" di form produk, supaya tidak
 * ada lagi input teks bebas yang bisa salah eja (mis. "makanan" vs
 * "Makanan") dan memecah laporan per-kategori.
 */
class Kategori extends Model
{
    use MilikWarung;

    protected $table = 'kategoris';

    protected $fillable = [
        'warung_id',
        'nama',
        'kode_barang',
    ];

    public function produk(): HasMany
    {
        return $this->hasMany(Stok::class, 'kategori_id');
    }

    /**
     * Prefiks Kode Barang produk belongingkat ini, mis. "AAA-001".
     */
    public function awalanKodeBarang(): string
    {
        return strtoupper((string) $this->kode_barang);
    }
}
