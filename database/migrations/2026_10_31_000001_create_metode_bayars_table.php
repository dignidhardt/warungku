<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('metode_bayars')) {
            Schema::create('metode_bayars', function (Blueprint $table) {
                $table->id();
                $table->string('nama', 50)->unique();
                // Kode lama (tunai/qris/transfer/debit) dipertahankan supaya
                // transaksi yang sudah tercatat tetap terbaca.
                $table->string('kode', 20)->unique();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('metode_bayars');
    }
};
