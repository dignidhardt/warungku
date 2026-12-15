<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Daftar arsip backup per warung (fitur Backup Warungku).
 *
 * Satu baris = satu hasil backup untuk satu tujuan (`lokal` atau
 * `google_drive`). Bila satu pembuatan arsip menulis ke dua tujuan,
 * tercatat dua baris. `drive_file_id` menyimpan id file Drive untuk
 * retensi (`files.delete`); checksum `.zip` luar disimpan di `sha256`
 * untuk verifikasi integritas berkas fisik.
 *
 * Waktu hanya memakai `dibuat_pada` (tanpa timestamps pasangan) karena
 * seluruh kriteria retensi diurutkan dari kolom ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('backup_arsips')) {
            return;
        }

        Schema::create('backup_arsips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warung_id')->constrained('warungs')->cascadeOnDelete();
            $table->string('nama_berkas');
            $table->string('tujuan', 20);
            $table->unsignedBigInteger('ukuran_byte')->default(0);
            $table->string('sha256', 64);
            $table->string('drive_file_id', 128)->nullable();
            $table->unsignedBigInteger('manifest_version')->default(1);
            $table->string('pemicu', 20);
            $table->string('status', 20);
            $table->text('pesan_gagal')->nullable();
            $table->timestamp('dibuat_pada');

            $table->index(['warung_id', 'tujuan', 'status', 'dibuat_pada']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_arsips');
    }
};
