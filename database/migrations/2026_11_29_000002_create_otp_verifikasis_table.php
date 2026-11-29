<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel OTP WhatsApp (Fonnte) untuk verifikasi nomor telepon.
 *
 * Satu baris = satu kode yang pernah dikirim. Riwayat sengaja TIDAK dihapus
 * saat kode baru dibuat, karena kuota "maks 3 kirim/jam" dan cooldown 60
 * detik dihitung dari baris-baris ini. Kode lama otomatis tidak berlaku
 * lagi karena OtpService::verifikasi() hanya membaca baris TERBARU untuk
 * nomor+konteks yang sama.
 *
 * `tujuan` disimpan sudah ternormalisasi ke E.164 (mis. 6281234567890)
 * supaya pencarian dan pembatasan per nomor konsisten.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('otp_verifikasis')) {
            return;
        }

        Schema::create('otp_verifikasis', function (Blueprint $table) {
            $table->id();
            $table->string('tujuan', 20);
            $table->string('kode_hash');
            $table->string('konteks', 50)->default('daftar-warung');
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('expires_at');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamps();

            $table->index(['tujuan', 'konteks']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('otp_verifikasis');
    }
};
