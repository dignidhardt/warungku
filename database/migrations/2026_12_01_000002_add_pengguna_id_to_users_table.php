<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tautan `users.pengguna_id` — akun panel adalah "shell" per keanggotaan.
 *
 * Satu pasangan (pengguna, warung) memetakan ke satu baris `users` yang
 * dibuat otomatis saat pengguna memilih warung. Index gabungan
 * (pengguna_id, warung_id) dipakai lookup pasangan itu. Nullable karena
 * akun staf lama tidak terikat ke pengguna platform (dinonaktifkan).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'pengguna_id')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('pengguna_id')
                ->nullable()
                ->after('warung_id')
                ->constrained('penggunas')
                ->nullOnDelete();

            $table->index(['pengguna_id', 'warung_id']);
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('users', 'pengguna_id')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['pengguna_id']);
            $table->dropIndex(['pengguna_id', 'warung_id']);
            $table->dropColumn('pengguna_id');
        });
    }
};
