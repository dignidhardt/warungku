<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom `google_id` untuk "Login dengan Google" (Socialite).
 *
 * Nullable karena mayoritas user login dengan username/email + kata sandi;
 * hanya user yang pernah login lewat Google yang punya nilai. Unique supaya
 * satu akun Google tidak bisa terikat ke dua user berbeda — penjagaan
 * terakhir kalau ada balapan dua login bersamaan.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'google_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('google_id')->nullable()->unique()->after('email');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'google_id')) {
            Schema::table('users', function (Blueprint $table) {
                // Nama indeks unik harus disebut eksplisit: `dropColumn`
                // sendirian meninggalkan indeks yatim di sebagian driver.
                $table->dropUnique(['google_id']);
                $table->dropColumn('google_id');
            });
        }
    }
};
