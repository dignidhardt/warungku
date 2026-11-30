<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Pembuat UID publik 8 karakter untuk akun pengguna.
 *
 * Alfabet sengaja membuang huruf/angka yang mudah tertukar saat dibaca atau
 * diketik ulang: `0`, `O`, `1`, `I`, `L`. Dengan begitu UID yang dibagikan
 * pemilik warung untuk mengundang anggota tidak salah ketik.
 *
 * Keunikan dijaga dua lapis: pembuatan mengulang sampai tidak bentrok dengan
 * baris di tabel `penggunas`, dan indeks UNIQUE di database menjadi penjaga
 * terakhir bila ada balapan. `formatValid()` dipakai untuk memvalidasi input
 * UID mentah (mis. form undang) tanpa menyentuh database.
 *
 * Balapan adalah by design dan tidak ditangani di sini: dua request serentak
 * bisa sama-sama lolos `sudahDipakai()` lalu bentrok di indeks UNIQUE
 * (probabilitas ~0 pada ruang 31^8). Hook `creating` model `Pengguna` juga
 * tidak mencoba ulang; `QueryException` unique dilempar ke caller untuk
 * ditangani di sana.
 */
class UidGenerator
{
    public const PANJANG = 8;

    /**
     * Alfabet UID: huruf besar tanpa I/O/L, angka tanpa 0/1.
     */
    public const ALFABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /**
     * Coba beberapa kali sebelum menyerah; bentrok 8 karakter dari 31 huruf
     * praktis tidak mungkin berulang berkali-kali.
     */
    private const MAKS_PERCOBAAN = 20;

    /**
     * Hasilkan UID unik yang belum dipakai baris `penggunas` mana pun.
     */
    public function buat(): string
    {
        for ($percobaan = 0; $percobaan < self::MAKS_PERCOBAAN; $percobaan++) {
            $uid = $this->acak();

            if (! $this->sudahDipakai($uid)) {
                return $uid;
            }
        }

        throw new \RuntimeException('Gagal membuat UID unik setelah '.self::MAKS_PERCOBAAN.' percobaan.');
    }

    /**
     * UID berformat benar: tepat 8 karakter, semuanya dari ALFABET.
     */
    public function formatValid(string $uid): bool
    {
        if (strlen($uid) !== self::PANJANG) {
            return false;
        }

        return preg_match('/^['.preg_quote(self::ALFABET, '/').']{'.self::PANJANG.'}$/', $uid) === 1;
    }

    /**
     * Kurangi peluang bertabrakan dengan menanyakan database lebih dulu.
     */
    private function sudahDipakai(string $uid): bool
    {
        return DB::table('penggunas')->where('uid', $uid)->exists();
    }

    private function acak(): string
    {
        $alfabet = self::ALFABET;
        $maks = strlen($alfabet) - 1;
        $uid = '';

        for ($i = 0; $i < self::PANJANG; $i++) {
            $uid .= $alfabet[random_int(0, $maks)];
        }

        return $uid;
    }
}
