<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel pivot `anggota_warung` — akses pengguna ke warung (tenant).
 *
 * Satu baris = satu pengguna yang boleh membuka satu warung. `peran`
 * membedakan pemilik (boleh mengundang anggota lain) dari anggota biasa
 * (hanya melihat daftar). Kedua foreign key memakai cascade: menghapus
 * pengguna atau warung otomatis membersihkan baris pivotnya, sehingga tidak
 * ada akses menggantung.
 *
 * UNIQUE(pengguna_id, warung_id) mencegah satu pengguna tercatat dua kali
 * di warung yang sama (undangan berulang bersifat idempoten). Indeks
 * terpisah pada `warung_id` mempercepat daftar anggota per warung.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('anggota_warung')) {
            return;
        }

        Schema::create('anggota_warung', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengguna_id')->constrained('penggunas')->cascadeOnDelete();
            $table->foreignId('warung_id')->constrained('warungs')->cascadeOnDelete();
            $table->enum('peran', ['pemilik', 'anggota'])->default('anggota');
            $table->timestamps();

            $table->unique(['pengguna_id', 'warung_id']);
            $table->index('warung_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anggota_warung');
    }
};
