<?php

use App\Models\Satuan;
use App\Models\SatuanKemasan;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Referensi satuan produk beralih dari teks ke ID.
 *
 * `stok.satuan` dan `stok.satuan_kemasan` adalah kolom teks lama. Sumber
 * kebenaran sekarang `satuan_id` dan `satuan_kemisan_id` (pola yang sama
 * dengan `kategori` / `kategori_id`): kolom teks DIPERTAHANKAN sebagai
 * salinan tampilan dan tetap diperbarui saat produk disimpan, sehingga
 * laporan, struk lama, dan pembaca yang belum sempat dimigrasi tetap
 * terbaca.
 *
 * KONSEKUENSI HAPUS: foreign key memakai nullOnDelete. Saat sebuah satuan
 * dihapus dari master data, produk yang memakainya kehilangan relasi
 * (kolom ID menjadi NULL) tetapi namanya tetap terbaca dari salinan teks
 * lama. Jadi riwayat produk tidak berubah dan tidak ada produk yang ikut
 * terhapus.
 *
 * Backfill: setiap nama satuan/kemasan yang sudah dipakai produk dicocokkan
 * ke baris master data berdasarkan nama. Nama yang belum punya baris master
 * dibuatkan (idempoten, tidak menduplikat) supaya relasi langsung terisi.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('stok', 'satuan_id')) {
            Schema::table('stok', function (Blueprint $table) {
                $table->foreignId('satuan_id')
                    ->nullable()
                    ->after('satuan')
                    ->constrained('satuans')
                    ->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('stok', 'satuan_kemisan_id')) {
            Schema::table('stok', function (Blueprint $table) {
                $table->foreignId('satuan_kemisan_id')
                    ->nullable()
                    ->after('satuan_kemasan')
                    ->constrained('satuan_kemisans')
                    ->nullOnDelete();
            });
        }

        $this->backfill('satuan', 'satuan_id', Satuan::class);
        $this->backfill('satuan_kemasan', 'satuan_kemisan_id', SatuanKemasan::class);
    }

    public function down(): void
    {
        Schema::table('stok', function (Blueprint $table) {
            $table->dropForeign(['satuan_id']);
            $table->dropForeign(['satuan_kemisan_id']);
            $table->dropColumn(['satuan_id', 'satuan_kemisan_id']);
        });
    }

    /**
     * Cocokkan kolom teks lama ke tabel master, lalu tulis ID-nya.
     *
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $model
     */
    private function backfill(string $kolomTeks, string $kolomId, string $model): void
    {
        $namaDipakai = DB::table('stok')
            ->whereNotNull($kolomTeks)
            ->where($kolomTeks, '!=', '')
            ->distinct()
            ->pluck($kolomTeks);

        foreach ($namaDipakai as $nama) {
            $nama = trim((string) $nama);

            if ($nama === '') {
                continue;
            }

            $id = $model::firstOrCreate(['nama' => $nama])->id;

            DB::table('stok')
                ->where($kolomTeks, $nama)
                ->update([$kolomId => $id]);
        }
    }
};
