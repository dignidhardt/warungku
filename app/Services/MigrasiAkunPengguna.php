<?php

namespace App\Services;

use App\Models\AnggotaWarung;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Backfill akun warung lama menjadi baris `penggunas` + pivot `anggota_warung`.
 *
 * Dipanggil oleh migrasi backfill, tetapi logikanya sengaja hidup di service
 * agar bisa diuji langsung (dan dipanggil ulang kapan pun) tanpa menjalankan
 * migrasi. Prosesnya idempoten: kunci pengenalan adalah `telepon`, dan pivot
 * dijaga pasangan (pengguna_id, warung_id).
 *
 * ⚠️ CATATAN SANDI — kolom `penggunas.password` memakai cast `hashed` di
 * model. Cast vendor (`castAttributeAsHashedString`) TIDAK menghitung ulang
 * nilai yang sudah lolos `Hash::isHashed`; ia hanya memvalidasi algoritma dan
 * opsinya lewat `verifyConfiguration()`, dan melempar `RuntimeException` bila
 * hash warung dibuat dengan konfigurasi berbeda. Karena itu baris ditulis
 * lewat query builder mentah dengan hash disalin apa adanya: menjaga
 * konsistensi data sekaligus menghindari `RuntimeException` tersebut.
 *
 * Telepon adalah kunci karena warung lama hampir pasti punya nomor. Warung
 * tanpa telepon dilewati dengan peringatan log, bukan membuat proses gagal.
 * Warung yang email/google_id-nya bentrok dengan akun pengguna lain juga
 * dilewati dengan peringatan log, supaya satu bentrok tidak membatalkan
 * seluruh backfill (janji idempoten tetap dijaga).
 */
class MigrasiAkunPengguna
{
    public function __construct(private UidGenerator $uidGenerator) {}

    /**
     * Jalankan backfill untuk semua warung (termasuk yang non-aktif).
     *
     * @return array{dibuat: int, dilewati: int, pivot: int, tanpa_telepon: int, bentrok: int}
     */
    public function jalankan(): array
    {
        $ringkasan = [
            'dibuat' => 0,
            'dilewati' => 0,
            'pivot' => 0,
            'tanpa_telepon' => 0,
            'bentrok' => 0,
        ];

        $warungs = DB::table('warungs')->orderBy('id')->get();

        foreach ($warungs as $warung) {
            if ($warung->telepon === null || $warung->telepon === '') {
                Log::warning('Migrasi akun pengguna: warung tanpa telepon dilewati.', [
                    'warung_id' => $warung->id,
                    'nama' => $warung->nama,
                ]);

                $ringkasan['tanpa_telepon']++;

                continue;
            }

            [$penggunaId, $baru] = $this->pastikanPengguna($warung);

            if ($penggunaId === null) {
                // Bentrok email/google_id sudah dilaporkan pastikanPengguna;
                // lanjut ke warung berikutnya alih-alih membatalkan run.
                $ringkasan['bentrok']++;

                continue;
            }

            $ringkasan[$baru ? 'dibuat' : 'dilewati']++;

            if ($this->pastikanPivot($penggunaId, (int) $warung->id)) {
                $ringkasan['pivot']++;
            }
        }

        return $ringkasan;
    }

    /**
     * Temukan pengguna dengan `telepon` yang sama, atau buat baru.
     *
     * Hash sandi disalin APA ADANYA lewat query builder (lihat docblock kelas).
     *
     * Bila insert gagal karena bentrok UNIQUE:
     * - `telepon` sudah dipakai (balapan) → pakai baris yang ada;
     * - `email`/`google_id` dipakai akun lain → lewati warung ini dengan
     *   peringatan log dan kembalikan id `null`, supaya satu bentrok tidak
     *   membatalkan seluruh backfill.
     *
     * @return array{0: int|null, 1: bool} id pengguna (null bila dilewati karena bentrok) dan apakah baris baru dibuat
     */
    private function pastikanPengguna(object $warung): array
    {
        $ada = DB::table('penggunas')->where('telepon', $warung->telepon)->first();

        if ($ada !== null) {
            return [(int) $ada->id, false];
        }

        $sekarang = now();

        try {
            $id = (int) DB::table('penggunas')->insertGetId([
                'uid' => $this->uidGenerator->buat(),
                'nama' => $warung->nama,
                'telepon' => $warung->telepon,
                'email' => $warung->email,
                'email_terverifikasi' => (bool) $warung->email_terverifikasi,
                'google_id' => $warung->google_id,
                // Hash warung disalin mentah: TIDAK lewat model/cast hashed.
                'password' => $warung->password,
                'remember_token' => null,
                'created_at' => $sekarang,
                'updated_at' => $sekarang,
            ]);
        } catch (QueryException $e) {
            if (! $this->adalahBentrokUnik($e)) {
                throw $e;
            }

            $ada = DB::table('penggunas')->where('telepon', $warung->telepon)->first();

            if ($ada !== null) {
                return [(int) $ada->id, false];
            }

            Log::warning('Migrasi akun pengguna: warung dilewati karena email/google_id sudah dipakai akun lain.', [
                'warung_id' => $warung->id,
                'nama' => $warung->nama,
            ]);

            return [null, false];
        }

        return [$id, true];
    }

    /**
     * Apakah QueryException berasal dari pelanggaran indeks UNIQUE?
     */
    private function adalahBentrokUnik(QueryException $e): bool
    {
        $info = is_array($e->errorInfo) ? $e->errorInfo : [];
        $pesan = $e->getMessage();

        return ($info[1] ?? null) === 1062                     // MySQL: duplicate entry
            || ($info[0] ?? null) === '23505'                  // PostgreSQL: unique violation
            || str_contains($pesan, 'Duplicate entry')
            || str_contains($pesan, 'UNIQUE constraint failed');
    }

    /**
     * Pastikan pengguna tercatat sebagai admin warung. Mengembalikan true
     * bila pivot baru dibuat.
     */
    private function pastikanPivot(int $penggunaId, int $warungId): bool
    {
        $ada = DB::table('anggota_warung')
            ->where('pengguna_id', $penggunaId)
            ->where('warung_id', $warungId)
            ->exists();

        if ($ada) {
            return false;
        }

        $sekarang = now();

        DB::table('anggota_warung')->insert([
            'pengguna_id' => $penggunaId,
            'warung_id' => $warungId,
            'peran' => AnggotaWarung::PERAN_ADMIN,
            'created_at' => $sekarang,
            'updated_at' => $sekarang,
        ]);

        return true;
    }
}
