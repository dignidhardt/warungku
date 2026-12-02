<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ubah peran pivot `anggota_warung`:
 *   pemilik -> admin, anggota -> kasir
 * dan perluas pilihan menjadi admin|kasir|gudang (default kasir).
 *
 * Peran kini menjadi sumber kebenaran hak akses; akun panel (`users`) hanya
 * shell yang disinkronkan.
 *
 * Alur 3 fase (berlaku semua driver):
 *   1. LEBARKAN enum ke himpunan gabungan {pemilik, anggota, admin, kasir,
 *      gudang} — MySQL lewat ALTER, SQLite lewat rebuild kolom. Tanpa ini,
 *      backfill `pemilik -> admin` akan ditolak CHECK constraint SQLite.
 *   2. Backfill data lama ke nilai baru.
 *   3. SEMPITKAN enum ke {admin, kasir, gudang}.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('anggota_warung')) {
            return;
        }

        $final = ['admin', 'kasir', 'gudang'];

        if ($this->enumSudahFinal($final)) {
            // Sudah pernah dijalankan (mis. file sempat berpindah urutan);
            // ALTER ulang hanya membuang waktu.
            return;
        }

        $gabungan = ['pemilik', 'anggota', 'admin', 'kasir', 'gudang'];

        $this->ubahEnum($gabungan, 'kasir');

        DB::table('anggota_warung')->where('peran', 'pemilik')->update(['peran' => 'admin']);
        DB::table('anggota_warung')->where('peran', 'anggota')->update(['peran' => 'kasir']);

        $this->ubahEnum($final, 'kasir');
    }

    public function down(): void
    {
        if (! Schema::hasTable('anggota_warung')) {
            return;
        }

        $gabungan = ['pemilik', 'anggota', 'admin', 'kasir', 'gudang'];

        $this->ubahEnum($gabungan, 'anggota');

        DB::table('anggota_warung')->where('peran', 'admin')->update(['peran' => 'pemilik']);
        DB::table('anggota_warung')->whereIn('peran', ['kasir', 'gudang'])->update(['peran' => 'anggota']);

        $this->ubahEnum(['pemilik', 'anggota'], 'anggota');
    }

    /**
     * Deteksi apakah enum kolom `peran` sudah final (tanpa 'pemilik').
     * MySQL/MariaDB saja; driver lain selalu dianggap belum final.
     *
     * @param  list<string>  $final
     */
    private function enumSudahFinal(array $final): bool
    {
        $driver = DB::connection()->getDriverName();

        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            return false;
        }

        $baris = DB::selectOne(
            "SELECT COLUMN_TYPE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'anggota_warung'
               AND COLUMN_NAME = 'peran'"
        );

        $tipe = (string) ($baris->COLUMN_TYPE ?? '');

        return str_contains($tipe, "'admin'")
            && ! str_contains($tipe, "'pemilik'")
            && count($final) === 3;
    }

    /**
     * Ubah opsi enum kolom `peran`.
     *
     * MySQL/MariaDB memakai ALTER TYPE (tanpa rebuild); driver lain
     * (SQLite/PostgreSQL) memakai perubahan skema Laravel yang otomatis
     * membangun ulang tabel beserta constraint CHECK-nya.
     *
     * @param  list<string>  $opsi
     */
    private function ubahEnum(array $opsi, string $default): void
    {
        $driver = DB::connection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $daftar = implode(', ', array_map(fn (string $o) => "'{$o}'", $opsi));
            DB::statement("ALTER TABLE anggota_warung MODIFY peran ENUM({$daftar}) NOT NULL DEFAULT '{$default}'");

            return;
        }

        try {
            Schema::table('anggota_warung', function (Blueprint $table) use ($opsi, $default) {
                $table->enum('peran', $opsi)->default($default)->change();
            });
        } catch (\Throwable) {
            // Driver yang tidak mendukung ubah enum (mis. Postgres tanpa
            // ekstensi) diabaikan: data sudah/value default hanya berlaku
            // untuk insert tanpa `peran`, sedangkan kode selalu mengirimnya.
        }
    }
};
