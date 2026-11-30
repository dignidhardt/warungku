<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Backfill akun warung lama menjadi pengguna platform.
 *
 * Setiap baris `warungs` (termasuk yang non-aktif) dijadikan satu baris
 * `penggunas` dengan kunci `telepon`, lalu dihubungkan ke warungnya lewat
 * pivot `anggota_warung` dengan peran `pemilik`. Dengan begitu pemilik warung
 * lama bisa langsung masuk lewat akun pengguna memakai sandi yang sama.
 *
 * SELURUH logika salin data berada di Service (bukan di migrasi) agar bisa
 * diuji langsung tanpa menjalankan migrasi. Migrasi ini hanya memanggilnya.
 * Service bersifat idempoten: menjalankannya ulang tidak menduplikasi akun
 * maupun pivot.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('warungs') || ! Schema::hasTable('penggunas') || ! Schema::hasTable('anggota_warung')) {
            Log::warning('Migrasi akun pengguna: dilewati karena tabel warungs/penggunas/anggota_warung belum ada.');

            return;
        }

        app(\App\Services\MigrasiAkunPengguna::class)->jalankan();
    }

    public function down(): void
    {
        // No-op dengan sengaja.
        //
        // Rollback tabel baru ditangani oleh migrasi 1 (penggunas) dan 2
        // (anggota_warung) yang berjalan setelah ini. Backfill sendiri tidak
        // bisa dibalik tanpa kehilangan data: menghapus pengguna hasil migrasi
        // berarti menghapus akun yang mungkin sudah dipakai login.
    }
};
