<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel `penggunas` — akun "orang" di tingkat platform.
 *
 * Entitas ini TERPISAH dari `warungs` (tenant) dan `users` (staf panel di
 * dalam warung):
 * - `penggunas` = akun pribadi yang dipakai untuk masuk ke platform
 *   (daftar dengan telepon + sandi, atau Google). Satu pengguna bisa punya
 *   akses ke beberapa warung lewat pivot `anggota_warung`.
 * - `warungs` = tenant usaha; login warung lama (nama + sandi) tetap hidup
 *   untuk alur panel.
 * - `users` = akun staf (admin/kasir/gudang) di dalam satu warung.
 *
 * `uid` adalah identitas publik 8 karakter (alfabet tanpa 0/O/1/I/L) yang
 * dipakai pemilik warung untuk mengundang pengguna lain. `telepon` disimpan
 * sudah ternormalisasi ke E.164 dan WAJIB serta unik: ia adalah kunci utama
 * pengenalan akun saat migrasi dari warung lama dan saat login.
 *
 * `email` opsional (akun bisa dibuat hanya dengan telepon); bila ada, unik
 * supaya satu email tidak terikat ke dua akun. `google_id` nullable-unique
 * untuk login Google dan sengaja tidak fillable di model (hanya diikat
 * lewat controller). `email_terverifikasi` menandai email sudah dipastikan
 * lewat OAuth Google.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('penggunas')) {
            return;
        }

        Schema::create('penggunas', function (Blueprint $table) {
            $table->id();
            $table->char('uid', 8)->unique();
            $table->string('nama', 100);
            $table->string('telepon', 20)->unique();
            $table->string('email')->nullable()->unique();
            $table->boolean('email_terverifikasi')->default(false);
            $table->string('google_id')->nullable()->unique();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penggunas');
    }
};
