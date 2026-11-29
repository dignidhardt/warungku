<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel `warungs` — akun warung (tenant) untuk multi-tenant S3a.
 *
 * Identitas warung = nama unik + nomor telepon unik. Nomor telepon disimpan
 * sudah ternormalisasi ke E.164 (mis. 6281234567890) supaya perbandingan
 * unik konsisten; validasi & normalisasi dilakukan controller sebelum
 * menyimpan.
 *
 * `password` adalah kata sandi akun warung (login nama + password). Hashed
 * oleh cast pada model Warung; kolom ini tidak boleh menyimpan teks mentah.
 *
 * `email_terverifikasi` menandai email warung sudah dipastikan lewat OAuth
 * Google saat pendaftaran. `google_id` nullable-unique untuk login Google
 * warung di sesi berikutnya; ia sengaja tidak fillable dan hanya boleh
 * diisi lewat forceFill oleh controller.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('warungs')) {
            return;
        }

        Schema::create('warungs', function (Blueprint $table) {
            $table->id();
            $table->string('nama')->unique();
            $table->string('telepon', 20)->unique();
            $table->string('email')->nullable();
            $table->boolean('email_terverifikasi')->default(false);
            $table->string('google_id')->nullable()->unique();
            $table->string('password');
            $table->boolean('aktif')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warungs');
    }
};
