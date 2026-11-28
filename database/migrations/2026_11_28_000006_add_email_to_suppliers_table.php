<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Email pemasok.
 *
 * Disimpan nullable supaya pemasok lama tetap valid. Bila diisi, validasi
 * aplikasi mewajibkan format email dengan domain gmail.com (keputusan
 * pengguna: satu kanal komunikasi, Gmail).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('suppliers', 'email')) {
            Schema::table('suppliers', function (Blueprint $table) {
                // Ditampilkan di antara Nama dan Telepon.
                $table->string('email', 120)->nullable()->after('nama');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('suppliers', 'email')) {
            Schema::table('suppliers', function (Blueprint $table) {
                $table->dropColumn('email');
            });
        }
    }
};
