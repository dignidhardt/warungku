<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabel staging pesanan QRIS: keranjang disimpan lebih dulu sebagai
     * draft, baru menjadi transaksi sungguhan setelah gateway menyatakan
     * pembayaran lunas (dipantau lewat polling status).
     *
     * Dipisah dari `transaksis` karena antara "kasir menekan Simpan" dan
     * "pembeli benar-benar membayar" bisa ada jeda; kalau langsung dicatat
     * sebagai penjualan, stok berkurang untuk transaksi yang mungkin gagal.
     */
    public function up(): void
    {
        if (Schema::hasTable('qris_orders')) {
            return;
        }

        Schema::create('qris_orders', function (Blueprint $table) {
            $table->id();
            $table->string('nomor_draft')->unique();
            $table->string('metode_kode', 20);
            // Jumlah dihitung server-side; yang disimpan adalah grand total
            // final (subtotal - diskon).
            $table->bigInteger('jumlah')->default(0);
            // Snapshot keranjang: items + diskon per item, sama bentuknya
            // dengan detail transaksi.
            $table->json('keranjang');
            // Referensi transaksi di iPaymu (untuk polling status).
            $table->string('ipaymu_ref')->nullable();
            // Payload/URL QRIS yang dikembalikan gateway.
            $table->string('qris_url', 1024)->nullable();
            $table->string('status', 20)->default('pending');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index('status');
            $table->index('ipaymu_ref');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qris_orders');
    }
};
