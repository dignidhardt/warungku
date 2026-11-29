<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Keunikan data bisnis PER WARUNG, bukan global (multi-tenant S3b).
 *
 * Sebelum ini kolom bisnis (nama kategori, kode metode bayar, barcode nota,
 * dst.) berindeks UNIQUE GLOBAL. Dua akibatnya:
 * 1. Dua warung tidak boleh punya baris dengan nama/kode yang sama, padahal
 *    itu wajar (warung A dan B sama-sama punya metode "Tunai").
 * 2. Query baru yang berjalan tanpa warung aktif (warung_id NULL, mis. fixture
 *    test) tidak menemukan baris legacy yang sudah di-backfill ke "Warung Dev",
 *    lalu INSERT baris kembar yang menabrak indeks unik global.
 *
 * Indeks unik kini komposit (`warung_id` + kolom bisnis):
 * - Baris ber-warung unik di dalam warungnya sendiri.
 * - Baris legacy `warung_id` NULL tidak saling bentrok: MySQL dan SQLite
 *   menganggap NULL berbeda satu sama lain pada indeks unik.
 *
 * Identitas GLOBAL sengaja tetap unik global: `users.email`/`username` dan
 * `warungs.nama`/`telepon`/`google_id` (login harus menemukan akun lintas
 * warung, dan warung adalah induk tenant). `jobs.uuid` juga bukan data bisnis.
 */
return new class extends Migration
{
    /**
     * Tabel data per warung => kolom bisnis yang sebelumnya UNIQUE global.
     *
     * @var array<string, list<string>>
     */
    private const UNIK = [
        'kategoris' => ['nama', 'kode_barang'],
        'kategori_pemasukans' => ['nama'],
        'kategori_pengeluarans' => ['nama'],
        'satuans' => ['nama'],
        'satuan_kemisans' => ['nama'],
        'suppliers' => ['nama', 'kode'],
        'metode_bayars' => ['nama', 'kode'],
        'stok' => ['barcode'],
        'transaksis' => ['nomor_transaksi'],
        'pembelians' => ['nomor_pembelian'],
        'returs' => ['nomor_retur'],
        'tutup_bukus' => ['tanggal'],
        'qris_orders' => ['nomor_draft'],
    ];

    public function up(): void
    {
        foreach (self::UNIK as $tabel => $kolom) {
            if (! Schema::hasTable($tabel) || ! Schema::hasColumn($tabel, 'warung_id')) {
                continue;
            }

            foreach ($kolom as $namaKolom) {
                $this->hapusUnikGlobal($tabel, $namaKolom);
                $this->tambahUnikPerWarung($tabel, $namaKolom);
            }
        }
    }

    public function down(): void
    {
        foreach (self::UNIK as $tabel => $kolom) {
            if (! Schema::hasTable($tabel) || ! Schema::hasColumn($tabel, 'warung_id')) {
                continue;
            }

            foreach ($kolom as $namaKolom) {
                $this->hapusUnikPerWarung($tabel, $namaKolom);
                $this->tambahUnikGlobal($tabel, $namaKolom);
            }
        }
    }

    private function namaUnikGlobal(string $tabel, string $kolom): string
    {
        return $tabel.'_'.$kolom.'_unique';
    }

    private function namaUnikPerWarung(string $tabel, string $kolom): string
    {
        return $tabel.'_warung_id_'.$kolom.'_unique';
    }

    private function hapusUnikGlobal(string $tabel, string $kolom): void
    {
        $nama = $this->namaUnikGlobal($tabel, $kolom);

        if (! $this->punyaIndex($tabel, $nama)) {
            return;
        }

        try {
            Schema::table($tabel, function (Blueprint $table) use ($nama) {
                $table->dropUnique($nama);
            });
        } catch (Throwable) {
            // Driver lama bisa menolak DROP INDEX yang sudah tidak dipakai;
            // indeks komposit tetap dibuat di langkah berikutnya.
        }
    }

    private function tambahUnikPerWarung(string $tabel, string $kolom): void
    {
        $nama = $this->namaUnikPerWarung($tabel, $kolom);

        if ($this->punyaIndex($tabel, $nama)) {
            return;
        }

        Schema::table($tabel, function (Blueprint $table) use ($nama, $kolom) {
            $table->unique(['warung_id', $kolom], $nama);
        });
    }

    private function hapusUnikPerWarung(string $tabel, string $kolom): void
    {
        $nama = $this->namaUnikPerWarung($tabel, $kolom);

        if (! $this->punyaIndex($tabel, $nama)) {
            return;
        }

        try {
            Schema::table($tabel, function (Blueprint $table) use ($nama) {
                $table->dropUnique($nama);
            });
        } catch (Throwable) {
            // Abaikan bila driver tidak mengizinkan.
        }
    }

    /**
     * Kembalikan keunikan global saat rollback. Best-effort: baris kembar
     * hasil era per-warung membuat indeks global bisa gagal dibuat.
     */
    private function tambahUnikGlobal(string $tabel, string $kolom): void
    {
        $nama = $this->namaUnikGlobal($tabel, $kolom);

        if ($this->punyaIndex($tabel, $nama)) {
            return;
        }

        try {
            Schema::table($tabel, function (Blueprint $table) use ($nama, $kolom) {
                $table->unique($kolom, $nama);
            });
        } catch (Throwable) {
            // Baris kembar antar warung (wajar di skema baru).
        }
    }

    private function punyaIndex(string $tabel, string $nama): bool
    {
        return collect(Schema::getIndexes($tabel))
            ->contains(fn (array $index) => ($index['name'] ?? null) === $nama);
    }
};
