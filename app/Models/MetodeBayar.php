<?php

namespace App\Models;

use App\Models\Concerns\MilikWarung;
use Illuminate\Database\Eloquent\Model;

class MetodeBayar extends Model
{
    use MilikWarung;

    public const TIPE_TUNAI = 'tunai';

    public const TIPE_QRIS = 'qris';

    protected $table = 'metode_bayars';

    protected $fillable = [
        'warung_id',
        'nama',
        'kode',
        'tipe',
        'gambar',
        'deskripsi',
        'aktif',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'aktif' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    /**
     * Merupakan metode tunai? Uang diterima & kembalian hanya untuk tunai.
     */
    public function getTunaiAttribute(): bool
    {
        return $this->tipe === self::TIPE_TUNAI;
    }

    /**
     * Merupakan metode QRIS?
     */
    public function getQrisAttribute(): bool
    {
        return $this->tipe === self::TIPE_QRIS;
    }

    /**
     * Metode default terkunci penuh (QRIS Default): tidak boleh diedit,
     * di-toggle, atau dihapus lewat UI.
     */
    public function getTerkunciAttribute(): bool
    {
        return (bool) $this->is_default;
    }
}
