<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Notifikasi lonceng untuk satu akun pengguna platform.
 *
 * Tiap baris milik satu `pengguna` (pengguna_id nullable bila akunnya
 * dihapus). `tipe` menandai jenis peristiwa (UNDANGAN, UNDANGAN_DITERIMA,
 * UNDANGAN_DITOLAK, ...), `dibaca_at` NULL berarti belum dibaca. Pembuatan
 * baris cukup lewat helper `kirim()` agar tipe/judul/isi konsisten.
 */
class Notifikasi extends Model
{
    protected $table = 'notifikasis';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'pengguna_id',
        'tipe',
        'judul',
        'isi',
        'dibaca_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dibaca_at' => 'datetime',
        ];
    }

    /**
     * Hanya notifikasi yang belum ditandai dibaca.
     */
    public function scopeBelumDibaca(Builder $query): Builder
    {
        return $query->whereNull('dibaca_at');
    }

    /**
     * Buat satu baris notifikasi untuk pengguna tertentu.
     */
    public static function kirim(int $penggunaId, string $tipe, string $judul, ?string $isi = null): self
    {
        return self::create([
            'pengguna_id' => $penggunaId,
            'tipe' => $tipe,
            'judul' => $judul,
            'isi' => $isi,
        ]);
    }
}
