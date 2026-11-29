<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * `users.warung_id` — kaitan setiap user ke satu warung (fondasi S3a).
 *
 * Nullable + nullOnDelete supaya penghapusan warung tidak ikut menghapus
 * user; scoping query per warung baru ditegakkan di S3b.
 *
 * Backfill: semua user yang sudah ada langsung dilekatkan ke warung
 * "Warung Dev" (dibuat bila belum ada), sehingga login lama tetap jalan
 * tanpa perubahan. Warung Dev diberi kata sandi acak yang tidak pernah
 * diumumkan: ia hanya wadah data lama, bukan akun untuk login nama+password
 * (pemilik bisa mengatur ulang belakangan bila perlu).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'warung_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->foreignId('warung_id')
                    ->nullable()
                    ->after('role')
                    ->constrained('warungs')
                    ->nullOnDelete();
            });
        }

        $warungId = $this->pastikanWarungDev();

        // Hanya user yang belum punya warung: baris yang sudah dilekatkan
        // tidak boleh dipindah (mis. bila migrasi dijalankan ulang).
        DB::table('users')
            ->whereNull('warung_id')
            ->update(['warung_id' => $warungId]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'warung_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropForeign(['warung_id']);
                $table->dropColumn('warung_id');
            });
        }
    }

    /**
     * Buat (atau temukan) warung "Warung Dev" untuk menampung data lama.
     */
    private function pastikanWarungDev(): int
    {
        $ada = DB::table('warungs')->where('nama', 'Warung Dev')->first();

        if ($ada !== null) {
            return (int) $ada->id;
        }

        // Telepon placeholder yang unik dan valid E.164 (62 + 10 digit).
        // Nomor ini tidak dipakai OTP karena Warung Dev bukan akun daftar.
        $telepon = '628000000000';

        // Bila placeholder kebetulan sudah dipakai baris lain, buat varian
        // unik supaya migrasi tidak gagal karena indeks unik.
        while (DB::table('warungs')->where('telepon', $telepon)->exists()) {
            $telepon = '628'.str_pad((string) random_int(0, 9999999999), 10, '0', STR_PAD_LEFT);
        }

        return (int) DB::table('warungs')->insertGetId([
            'nama' => 'Warung Dev',
            'telepon' => $telepon,
            'email' => null,
            'email_terverifikasi' => false,
            'google_id' => null,
            // Kata sandi acak: tidak pernah diumumkan, hanya penanda baris.
            'password' => Hash::make(Str::random(40)),
            'aktif' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};
