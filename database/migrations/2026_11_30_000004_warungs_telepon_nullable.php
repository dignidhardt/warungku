<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `warungs.telepon` menjadi nullable.
 *
 * Warung baru yang dibuat dari akun pengguna (form "Buat Warung") tidak
 * meminta nomor telepon: nomor milik pengguna, bukan warung. Kolomnya tetap
 * dipertahankan (dan tetap unik) untuk warung lama hasil migrasi, tetapi
 * boleh kosong untuk warung baru.
 *
 * MySQL/SQLite menganggap NULL berbeda satu sama lain pada indeks unik, jadi
 * banyak warung tanpa telepon tetap aman terhadap indeks `unique`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('warungs', 'telepon')) {
            return;
        }

        Schema::table('warungs', function (Blueprint $table) {
            $table->string('telepon', 20)->nullable()->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('warungs', 'telepon')) {
            return;
        }

        // Kembali ke NOT NULL HANYA bila tidak ada baris tanpa telepon.
        // Bila sudah ada warung baru tanpa nomor, memaksa NOT NULL akan
        // menggagalkan rollback dan (lebih buruk) merusak data; dalam hal
        // ini kolom dibiarkan nullable.
        if (DB::table('warungs')->whereNull('telepon')->exists()) {
            return;
        }

        Schema::table('warungs', function (Blueprint $table) {
            $table->string('telepon', 20)->nullable(false)->change();
        });
    }
};
