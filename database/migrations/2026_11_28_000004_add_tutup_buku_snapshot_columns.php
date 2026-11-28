<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Simpan jejak tutup buku: alasan selisih dipisah dari catatan, plus
     * snapshot rincian kas dan daftar nota hari itu.
     *
     * Snapshot penting karena rincian kas dihitung ulang dari transaksi yang
     * masih bisa berubah (retur setelah tutup buku). Tanpa snapshot, angka
     * yang dulu disetujui pemilik ikut berubah dan selisih yang tersimpan
     * jadi tidak bisa dipertanggungjawabkan.
     */
    public function up(): void
    {
        Schema::table('tutup_bukus', function (Blueprint $table) {
            if (! Schema::hasColumn('tutup_bukus', 'alasan_selisih')) {
                $table->string('alasan_selisih')->nullable()->after('selisih');
            }

            if (! Schema::hasColumn('tutup_bukus', 'rincian')) {
                $table->json('rincian')->nullable()->after('alasan_selisih');
            }

            if (! Schema::hasColumn('tutup_bukus', 'daftar_kode_transaksi')) {
                $table->json('daftar_kode_transaksi')->nullable()->after('rincian');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tutup_bukus', function (Blueprint $table) {
            foreach (['daftar_kode_transaksi', 'rincian', 'alasan_selisih'] as $kolom) {
                if (Schema::hasColumn('tutup_bukus', $kolom)) {
                    $table->dropColumn($kolom);
                }
            }
        });
    }
};
