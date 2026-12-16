<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kode pemulihan per warung (fitur Backup Warungku mandiri).
 *
 * Satu warung punya satu kode aktif untuk enkripsi arsip baru. Kode lama
 * tetap disimpan (tersimpan terenkripsi APP_KEY lewat cast model) supaya
 * arsip lama tetap bisa dipulihkan. `kode_hash` = sha256(kode ternormalisasi)
 * dipakai untuk pencarian arsip lintas warung tanpa membaca kode mentah.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('backup_kodes')) {
            return;
        }

        Schema::create('backup_kodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warung_id')->constrained('warungs')->cascadeOnDelete();
            $table->text('kode');
            $table->string('kode_hash', 64)->unique();
            $table->boolean('aktif')->default(true);
            $table->timestamp('dibuat_pada');
            $table->timestamp('diganti_pada')->nullable();

            $table->index(['warung_id', 'aktif']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_kodes');
    }
};
