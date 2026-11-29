<?php

namespace App\Models;

use App\Models\Concerns\MilikWarung;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Draft pembayaran QRIS sebelum menjadi transaksi sungguhan.
 *
 * Baris ini dibuat saat kasir menekan Simpan dengan metode QRIS Default.
 * Transaksi baru dibuat ketika iPaymu menyatakan lunas (lihat QrisController).
 *
 * Bentuk `keranjang`:
 *   ['items' => [...], 'transaksi' => ['id','nomor','struk_url'],
 *    'alasan_gagal' => string]
 * `alasan_gagal` ikut disimpan supaya polling ulang tetap menjelaskan
 * kenapa nota tidak dibuat (mis. stok kurang / harga berubah).
 */
class QrisOrder extends Model
{
    use MilikWarung;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_GAGAL = 'gagal';

    public const STATUS_EXPIRED = 'expired';

    protected $table = 'qris_orders';

    protected $fillable = [
        'warung_id',
        'nomor_draft',
        'metode_kode',
        'jumlah',
        'keranjang',
        'ipaymu_ref',
        'qris_payload',
        'qris_url',
        'status',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'keranjang' => 'array',
            'jumlah' => 'integer',
        ];
    }

    public function kasir(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
