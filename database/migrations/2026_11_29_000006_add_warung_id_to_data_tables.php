<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * `warung_id` di SEMUA tabel data inti (multi-tenant S3b).
 *
 * Setiap baris diberi pemilik warung supaya global scope `MilikWarung`
 * dapat memisahkan data antar warung. Kolom nullable + nullOnDelete: bila
 * sebuah warung dihapus, datanya tidak ikut terhapus (hanya jadi tanpa
 * warung), konsisten dengan `users.warung_id` di S3a.
 *
 * Backfill: seluruh baris lama dilekatkan ke warung "Warung Dev" (dibuat di
 * migrasi S3a). Dengan begitu data dev yang sudah ada tetap utuh dan bisa
 * dibaca walau sesi warung belum ada. Baris baru setelah ini otomatis
 * mendapat `warung_id` warung aktif lewat hook `MilikWarung`.
 *
 * Unik index master data (mis. nama kategori) sengaja TIDAK diubah di sini:
 * skema unik tetap global agar migrasi ini murni aditif dan tidak berisiko
 * gagal saat dijalankan orchestrator. Pemisahan query antar warung ditangani
 * global scope, bukan index.
 */
return new class extends Migration
{
    /**
     * Tabel data inti yang harus ter-scope per warung.
     *
     * Tidak termasuk: `warungs` (induk tenant), `login_logs` (per warung
     * sudah ditangani S3a dan memang dicatat lintas guard), `users` (sudah
     * punya warung_id di 000005), `otp_verifikasis` (global), serta tabel
     * cache/jobs bawaan framework.
     *
     * @var list<string>
     */
    private const TABEL = [
        'kategoris',
        'kategori_pemasukans',
        'kategori_pengeluarans',
        'satuans',
        'satuan_kemisans',
        'suppliers',
        'metode_bayars',
        'stok',
        'stok_mutasis',
        'transaksis',
        'qris_orders',
        'pemasukans',
        'pengeluarans',
        'pembelians',
        'pembelian_items',
        'returs',
        'retur_items',
        'tutup_bukus',
    ];

    public function up(): void
    {
        $warungId = $this->pastikanWarungDev();

        foreach (self::TABEL as $tabel) {
            if (! Schema::hasTable($tabel)) {
                continue;
            }

            if (! Schema::hasColumn($tabel, 'warung_id')) {
                Schema::table($tabel, function (Blueprint $table) {
                    $table->unsignedBigInteger('warung_id')->nullable()->after('id');
                });
            }

            $this->tambahIndex($tabel, 'warung_id');
            $this->tambahForeign($tabel, 'warung_id');

            // Hanya baris yang belum punya warung: migrasi idempoten bila
            // dijalankan ulang dan tidak memindahkan data antar warung.
            DB::table($tabel)
                ->whereNull('warung_id')
                ->update(['warung_id' => $warungId]);
        }
    }

    public function down(): void
    {
        foreach (self::TABEL as $tabel) {
            if (! Schema::hasTable($tabel) || ! Schema::hasColumn($tabel, 'warung_id')) {
                continue;
            }

            try {
                Schema::table($tabel, function (Blueprint $table) {
                    $table->dropForeign(['warung_id']);
                });
            } catch (Throwable) {
                // SQLite/varian lama bisa tidak punya FK eksplisit.
            }

            try {
                Schema::table($tabel, function (Blueprint $table) {
                    $table->dropIndex(['warung_id']);
                });
            } catch (Throwable) {
                // Index mungkin sudah tidak ada.
            }

            Schema::table($tabel, function (Blueprint $table) {
                $table->dropColumn('warung_id');
            });
        }
    }

    /**
     * Buat (atau temukan) warung "Warung Dev" sebagai wadah data lama.
     */
    private function pastikanWarungDev(): int
    {
        $ada = DB::table('warungs')->where('nama', 'Warung Dev')->first();

        if ($ada !== null) {
            return (int) $ada->id;
        }

        $telepon = '628000000000';

        while (DB::table('warungs')->where('telepon', $telepon)->exists()) {
            $telepon = '628'.str_pad((string) random_int(0, 9999999999), 10, '0', STR_PAD_LEFT);
        }

        return (int) DB::table('warungs')->insertGetId([
            'nama' => 'Warung Dev',
            'telepon' => $telepon,
            'email' => null,
            'email_terverifikasi' => false,
            'google_id' => null,
            'password' => Hash::make(Str::random(40)),
            'aktif' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Index `warung_id` agar filter per tenant tetap cepat.
     */
    private function tambahIndex(string $tabel, string $kolom): void
    {
        try {
            Schema::table($tabel, function (Blueprint $table) use ($kolom) {
                $table->index($kolom);
            });
        } catch (Throwable) {
            // Index sudah ada (mis. migrasi dijalankan ulang) — abaikan.
        }
    }

    /**
     * Foreign key `warung_id -> warungs.id` dengan nullOnDelete.
     *
     * Dibungkus try: SQLite lama menolak ALTER FK pada tabel yang sudah
     * berisi data, dan kolom/index tetap berguna tanpanya.
     */
    private function tambahForeign(string $tabel, string $kolom): void
    {
        try {
            Schema::table($tabel, function (Blueprint $table) use ($kolom) {
                $table->foreign($kolom)->references('id')->on('warungs')->nullOnDelete();
            });
        } catch (Throwable) {
            // FK tidak bisa ditambahkan (mis. driver/database lama).
        }
    }
};
