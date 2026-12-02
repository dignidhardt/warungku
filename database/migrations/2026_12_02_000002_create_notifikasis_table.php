<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel `notifikasis` — kotak masuk lonceng per akun pengguna platform.
 *
 * Satu baris = satu notifikasi untuk satu `pengguna`. `pengguna_id` memakai
 * nullOnDelete: notifikasi lama dibiarkan ada (tercatat) ketika akunnya
 * dihapus, tanpa menggantung akses. `dibaca_at` NULL berarti belum dibaca;
 * index (pengguna_id, dibaca_at) mempercepat hitungan badge belum dibaca
 * sekaligus daftar notifikasi terbaru.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('notifikasis')) {
            return;
        }

        Schema::create('notifikasis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengguna_id')
                ->nullable()
                ->constrained('penggunas')
                ->nullOnDelete();
            $table->string('tipe', 24);
            $table->string('judul', 100);
            $table->string('isi', 255)->nullable();
            $table->timestamp('dibaca_at')->nullable();
            $table->timestamps();

            $table->index(['pengguna_id', 'dibaca_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifikasis');
    }
};
