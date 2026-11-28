<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lengkapi tabel metode_bayars untuk laman Metode Bayar baru:
     * tipe (tunai|qris), gambar, deskripsi, aktif, dan is_default.
     *
     * Baris "Tunai" dan "QRIS (Default)" dipastikan ada di sini supaya
     * instalasi lama langsung punya dua metode dasar tanpa perlu seeder.
     * Semua langkah idempoten: aman dijalankan berulang, tidak pernah
     * menduplikasi baris.
     */
    public function up(): void
    {
        if (! Schema::hasTable('metode_bayars')) {
            return;
        }

        if (! Schema::hasColumn('metode_bayars', 'tipe')) {
            Schema::table('metode_bayars', function (Blueprint $table) {
                $table->string('tipe', 10)->default('tunai')->after('kode');
            });
        }

        if (! Schema::hasColumn('metode_bayars', 'gambar')) {
            Schema::table('metode_bayars', function (Blueprint $table) {
                // Path relatif di disk `public` (storage/app/public), mis.
                // "metode-bayar/qris-warung.png".
                $table->string('gambar')->nullable()->after('tipe');
            });
        }

        if (! Schema::hasColumn('metode_bayars', 'deskripsi')) {
            Schema::table('metode_bayars', function (Blueprint $table) {
                $table->string('deskripsi')->nullable()->after('gambar');
            });
        }

        if (! Schema::hasColumn('metode_bayars', 'aktif')) {
            Schema::table('metode_bayars', function (Blueprint $table) {
                // Hanya metode aktif yang tampil di Kasir.
                $table->boolean('aktif')->default(true)->after('deskripsi');
            });
        }

        if (! Schema::hasColumn('metode_bayars', 'is_default')) {
            Schema::table('metode_bayars', function (Blueprint $table) {
                // QRIS (Default) memakai gateway iPaymu dan terkunci penuh.
                $table->boolean('is_default')->default(false)->after('aktif');
            });
        }

        $this->pastikanTunai();
        $this->pastikanQrisDefault();
    }

    public function down(): void
    {
        if (! Schema::hasTable('metode_bayars')) {
            return;
        }

        foreach (['is_default', 'aktif', 'deskripsi', 'gambar', 'tipe'] as $kolom) {
            if (Schema::hasColumn('metode_bayars', $kolom)) {
                Schema::table('metode_bayars', function (Blueprint $table) use ($kolom) {
                    $table->dropColumn($kolom);
                });
            }
        }
    }

    private function pastikanTunai(): void
    {
        // Cari baris Tunai yang sudah ada. Jangan menebak dari kolom tipe
        // (baru diisi default 'tunai' untuk semua baris lama): itu bisa
        // mengubah "Transfer" jadi Tunai. Cocokkan dari kode atau nama.
        $tunai = DB::table('metode_bayars')->where('kode', 'tunai')->first()
            ?? DB::table('metode_bayars')->where('nama', 'Tunai')->first();

        if ($tunai) {
            DB::table('metode_bayars')->where('id', $tunai->id)->update([
                'tipe' => 'tunai',
                'aktif' => true,
                'updated_at' => now(),
            ]);

            return;
        }

        DB::table('metode_bayars')->insert([
            'nama' => 'Tunai',
            'kode' => 'tunai',
            'tipe' => 'tunai',
            'gambar' => null,
            'deskripsi' => null,
            'aktif' => true,
            'is_default' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function pastikanQrisDefault(): void
    {
        $qris = DB::table('metode_bayars')->where('kode', 'qris')->first()
            ?? DB::table('metode_bayars')->where('is_default', true)->first()
            ?? DB::table('metode_bayars')->where('nama', 'QRIS (Default)')->first();

        if ($qris) {
            DB::table('metode_bayars')->where('id', $qris->id)->update([
                'nama' => 'QRIS (Default)',
                'tipe' => 'qris',
                'aktif' => true,
                'is_default' => true,
                'updated_at' => now(),
            ]);

            // Hanya satu baris yang boleh menjadi default.
            DB::table('metode_bayars')
                ->where('id', '<>', $qris->id)
                ->where('is_default', true)
                ->update(['is_default' => false, 'updated_at' => now()]);

            return;
        }

        DB::table('metode_bayars')->insert([
            'nama' => 'QRIS (Default)',
            'kode' => 'qris',
            'tipe' => 'qris',
            'gambar' => null,
            'deskripsi' => null,
            'aktif' => true,
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};
