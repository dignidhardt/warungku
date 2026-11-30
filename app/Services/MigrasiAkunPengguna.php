<?php

namespace App\Services;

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
 * ⚠️ PITFALL SANDI — kolom `penggunas.password` memakai cast `hashed` di
 * model. Menyalin hash bcrypt warung lewat model (`$pengguna->password = ...`
 * lalu `save()`) akan membuat cast meng-hash ULANG hash tersebut, sehingga
 * sandi lama tidak lagi cocok dan akun hasil migrasi tak bisa login. Karena
 * itu baris ditulis lewat query builder mentah: hash disalin apa adanya.
 *
 * Telepon adalah kunci karena warung lama hampir pasti punya nomor. Warung
 * tanpa telepon dilewati dengan peringatan log, bukan membuat proses gagal.
 */
class MigrasiAkunPengguna
{
    public function __construct(private UidGenerator $uidGenerator) {}

    /**
     * Jalankan backfill untuk semua warung (termasuk yang non-aktif).
     *
     * @return array{dibuat: int, dilewati: int, pivot: int, tanpa_telepon: int}
     */
    public function jalankan(): array
    {
        $ringkasan = [
            'dibuat' => 0,
            'dilewati' => 0,
            'pivot' => 0,
            'tanpa_telepon' => 0,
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
     * Hash sandi disalin APA ADANYA lewat query builder agar cast `hashed`
     * tidak menghitung ulang (lihat docblock kelas).
     *
     * @return array{0: int, 1: bool} id pengguna dan apakah baris baru dibuat
     */
    private function pastikanPengguna(object $warung): array
    {
        $ada = DB::table('penggunas')->where('telepon', $warung->telepon)->first();

        if ($ada !== null) {
            return [(int) $ada->id, false];
        }

        $sekarang = now();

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

        return [$id, true];
    }

    /**
     * Pastikan pengguna tercatat sebagai pemilik warung. Mengembalikan true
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
            'peran' => 'pemilik',
            'created_at' => $sekarang,
            'updated_at' => $sekarang,
        ]);

        return true;
    }
}
