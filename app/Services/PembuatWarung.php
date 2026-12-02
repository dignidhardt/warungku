<?php

namespace App\Services;

use App\Models\AnggotaWarung;
use App\Models\Pengguna;
use App\Models\User;
use App\Models\Warung;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pembuatan warung baru dari tab Warungku (akun pengguna platform).
 *
 * Warung baru tidak meminta nomor telepon: nomornya milik pengguna, bukan
 * warung. Kolom `telepon` sengaja NULL (nullable sejak migrasi M).
 *
 * Satu pembuatan warung selalu menyertakan:
 * - master data bawaan (satuan, kategori keuangan, metode bayar) lewat
 *   SeedMasterWarung, supaya form produk & pembayaran langsung berfungsi;
 * - akun admin pertama (User) dengan username slug nama warung + akhiran bila
 *   bentrok, email placeholder `@warung.local` (pola pendaftaran warung lama),
 *   dan sandi yang sama dengan sandi admin pada form;
 * - pivot `anggota_warung` peran `admin` untuk pengguna pembuatnya.
 *
 * Gagal DB (mis. nama warung bentrok di indeks UNIQUE) dibiarkan naik sebagai
 * `QueryException`; controller yang menerjemahkannya menjadi pesan validasi.
 */
class PembuatWarung
{
    public function __construct(private SeedMasterWarung $seed) {}

    public function buat(Pengguna $pemilik, string $nama, string $password): Warung
    {
        return DB::transaction(function () use ($pemilik, $nama, $password) {
            $warung = Warung::create([
                'nama' => $nama,
                'telepon' => null,
                'email' => null,
                'email_terverifikasi' => false,
                'password' => $password,
                'aktif' => true,
            ]);

            $this->seed->untuk($warung);

            $username = $this->usernameAdminPertama($nama);

            User::create([
                'name' => $nama,
                'username' => $username,
                'email' => $username.'@warung.local',
                'password' => $password,
                'role' => User::ROLE_ADMIN,
                'warung_id' => $warung->getKey(),
                // Ikat ke pengguna pembuat: saat ia memilih warung ini,
                // akun panel admin pertama dipakai ulang (bukan dibuat lagi).
                'pengguna_id' => $pemilik->getKey(),
            ]);

            $pemilik->warungs()->attach($warung->getKey(), ['peran' => AnggotaWarung::PERAN_ADMIN]);

            return $warung;
        });
    }

    /**
     * Username admin pertama: slug nama warung, diberi akhiran bila bentrok.
     *
     * Pemeriksaan unik lintas warung: `withoutGlobalScope('warung')` supaya
     * tidak tersaring warung lain yang kebetulan aktif.
     */
    private function usernameAdminPertama(string $nama): string
    {
        $dasar = Str::slug($nama, '-') ?: 'warung';
        $dasar = substr($dasar, 0, 40);
        $username = $dasar;
        $i = 2;

        while (User::withoutGlobalScope('warung')->where('username', $username)->exists()) {
            $username = $dasar.'-'.$i++;
        }

        return $username;
    }
}
