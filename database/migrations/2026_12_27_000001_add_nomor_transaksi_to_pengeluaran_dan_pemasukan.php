<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['pengeluarans', 'pemasukans'] as $tabel) {
            if (Schema::hasColumn($tabel, 'nomor_transaksi')) {
                continue;
            }

            Schema::table($tabel, function (Blueprint $table) {
                $table->string('nomor_transaksi', 40)->nullable()->after('tanggal');
                $table->unique(['warung_id', 'nomor_transaksi']);
            });
        }
    }

    public function down(): void
    {
        foreach (['pengeluarans', 'pemasukans'] as $tabel) {
            if (! Schema::hasColumn($tabel, 'nomor_transaksi')) {
                continue;
            }

            Schema::table($tabel, function (Blueprint $table) {
                $table->dropUnique(['warung_id', 'nomor_transaksi']);
                $table->dropColumn('nomor_transaksi');
            });
        }
    }
};
