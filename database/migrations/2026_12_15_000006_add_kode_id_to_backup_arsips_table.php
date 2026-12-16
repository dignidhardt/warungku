<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hubungkan tiap arsip ke kode pemulihan yang dipakai untuk enkripsinya.
 *
 * `nullOnDelete` dipilih supaya menghapus baris kode (mis. cascade saat
 * warung dihapus) tidak menggagalkan penghapusan arsip; arsip lama tanpa
 * kode induk tetap valid secara historis.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('backup_arsips') || Schema::hasColumn('backup_arsips', 'kode_id')) {
            return;
        }

        Schema::table('backup_arsips', function (Blueprint $table) {
            $table->foreignId('kode_id')->nullable()->after('warung_id')->constrained('backup_kodes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('backup_arsips') || ! Schema::hasColumn('backup_arsips', 'kode_id')) {
            return;
        }

        Schema::table('backup_arsips', function (Blueprint $table) {
            $table->dropConstrainedForeignId('kode_id');
        });
    }
};
