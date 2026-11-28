<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pisahkan payload EMV dari URL gambar/halaman bayar.
     *
     * Sebelumnya hanya ada `qris_url` yang diisi URL halaman bayar, padahal
     * popup kasir butuh string QRIS (EMV, `PaymentNo`) untuk merender QR yang
     * bisa dipindai. Kolom baru ini menyimpan payload tersebut; `qris_url`
     * tetap dipakai untuk URL bila gateway menyediakannya.
     */
    public function up(): void
    {
        if (! Schema::hasTable('qris_orders') || Schema::hasColumn('qris_orders', 'qris_payload')) {
            return;
        }

        Schema::table('qris_orders', function (Blueprint $table) {
            $table->text('qris_payload')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('qris_orders') || ! Schema::hasColumn('qris_orders', 'qris_payload')) {
            return;
        }

        Schema::table('qris_orders', function (Blueprint $table) {
            $table->dropColumn('qris_payload');
        });
    }
};
