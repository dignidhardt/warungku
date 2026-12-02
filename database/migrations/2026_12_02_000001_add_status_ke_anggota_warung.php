<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom `status` pada pivot `anggota_warung` — undangan tertunda.
 *
 * Undangan anggota kini disimpan sebagai baris pivot berstatus `PENDING`
 * sampai pengguna menjawab lewat tombol Surat: `AKTIF` bila diterima, dan
 * barisnya dihapus bila ditolak. Baris lama tidak perlu di-backfill karena
 * default `AKTIF` menutup semuanya (anggota yang sudah ada tetap aktif).
 *
 * Index gabungan (warung_id, status) mempercepat hitungan anggota aktif per
 * warung maupun daftar undangan menunggu.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('anggota_warung') || Schema::hasColumn('anggota_warung', 'status')) {
            return;
        }

        Schema::table('anggota_warung', function (Blueprint $table) {
            $table->string('status', 12)->default('AKTIF')->after('peran');

            $table->index(['warung_id', 'status']);
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('anggota_warung', 'status')) {
            return;
        }

        Schema::table('anggota_warung', function (Blueprint $table) {
            $table->dropIndex(['warung_id', 'status']);
            $table->dropColumn('status');
        });
    }
};
