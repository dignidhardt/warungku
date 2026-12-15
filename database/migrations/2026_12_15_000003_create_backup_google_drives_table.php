<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Koneksi Google Drive per warung (fitur Backup Warungku).
 *
 * Satu koneksi per warung (`unique warung_id`): admin warung menghubungkan
 * akun Google miliknya lewat OAuth; token akses/refresh disimpan
 * terenkripsi oleh cast model `encrypted`. Disconnect bersifat soft —
 * `putus_pada` diisi dan token dikosongkan, baris tetap ada supaya riwayat
 * arsip Drive tidak hilang. Re-connect menimpa baris yang sama (upsert).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('backup_google_drives')) {
            return;
        }

        Schema::create('backup_google_drives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warung_id')->constrained('warungs')->cascadeOnDelete();
            $table->string('email_drive');
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('token_berlaku_sampai')->nullable();
            $table->string('folder_id', 128)->nullable();
            $table->timestamp('terhubung_pada');
            $table->timestamp('putus_pada')->nullable();

            $table->unique('warung_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_google_drives');
    }
};
