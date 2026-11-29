<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel `login_logs` — riwayat login untuk panel log di laman Login User
 * Warung (S3a).
 *
 * Satu baris = satu login sukses, baik login warung (role 'warung',
 * user_id null) maupun login user (admin/kasir/gudang). `warung_id` menjadi
 * kunci pemisahan tenant; `user_id` nullOnDelete supaya log tetap terbaca
 * setelah karyawan dihapus.
 *
 * `logged_in_at` dipisah dari timestamps karena panel log menampilkannya
 * sebagai waktu kejadian, dan bisa saja diisi ulang/diimpor.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('login_logs')) {
            return;
        }

        Schema::create('login_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warung_id')
                ->constrained('warungs')
                ->cascadeOnDelete();
            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('role', 20);
            $table->string('ip', 45);
            $table->string('user_agent')->nullable();
            $table->timestamp('logged_in_at');
            $table->timestamps();

            $table->index(['warung_id', 'logged_in_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_logs');
    }
};
