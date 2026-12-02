<?php

namespace App\Services;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Layanan OTP WhatsApp lewat Fonnte (fondasi verifikasi nomor telepon
 * untuk form daftar warung di S3a).
 *
 * Prinsip:
 * - Kode TIDAK pernah disimpan mentah; yang disimpan hanya hash SHA-256.
 * - Nomor selalu dinormalisasi ke E.164 (mis. 6281234567890) sebelum
 *   disimpan/dicari, supaya pembatasan per nomor konsisten.
 * - Konteks OTP DIPAKSA konstanta server (KONTEKS_DAFTAR_WARUNG). Klien
 *   tidak boleh memilih konteks: kalau boleh, penyerang bisa memakai konteks
 *   acak untuk melewati cooldown/batas dan menjadikannya alat spam.
 * - Pengiriman dibatasi: cooldown 60 detik dan maksimal 3 kali per jam per
 *   nomor+konteks. Riwayat baris sengaja dipertahankan karena dipakai untuk
 *   menghitung batas tersebut; kode lama "digantikan" dengan cara
 *   mengekspirasi baris lama yang belum terverifikasi saat kode baru dibuat,
 *   dan verifikasi selalu membaca baris TERBARU.
 * - Alur cek-batas + simpan dibungkus Cache::lock per nomor agar dua request
 *   bersamaan tidak sama-sama lolos cek (anti-TOCTOU) lalu kirim ganda.
 * - Kode bersifat sekali pakai: baris yang sudah punya verified_at tidak
 *   bisa diverifikasi ulang.
 * - Token Fonnte dibaca lewat config('services.fonnte.token') (bukan env()
 *   runtime) supaya tetap benar saat `config:cache` di produksi.
 * - Mode DEV (tanpa token, kode ditulis ke log) HANYA boleh di environment
 *   local/testing. Di produksi tanpa token, layanan gagal-fast dengan
 *   RuntimeException — tidak pernah jatuh ke mode dev dan tidak pernah
 *   menulis OTP ke log.
 */
class OtpService
{
    /** Konteks tetap untuk form daftar warung (tidak bisa diubah klien). */
    public const KONTEKS_DAFTAR_WARUNG = 'daftar-warung';

    /**
     * Konteks tetap untuk alur UBAH TELEPON di laman Pengaturan. Sengaja
     * dipisah dari daftar-warung supaya cooldown/batas kirim tidak saling
     * memblokir dan marker verifikasi tidak tercampur antar alur.
     */
    public const KONTEKS_UBAH_TELEPON = 'ubah-telepon';

    /** Masa berlaku kode (menit). */
    public const BERLAKU_MENIT = 5;

    /** Jeda minimal antar pengiriman ke nomor+konteks yang sama (detik). */
    public const COOLDOWN_DETIK = 60;

    /** Batas pengiriman per jam per nomor+konteks. */
    public const MAKS_PER_JAM = 3;

    /** Batas percobaan verifikasi sebelum kode dianggap hangus. */
    public const MAKS_PERCOBAAN = 5;

    private const ENDPOINT = 'https://api.fonnte.com/send';

    /**
     * Kirim OTP ke nomor tujuan.
     *
     * Konteks TIDAK boleh berasal dari input klien. Pemanggil hanya boleh
     * meneruskan salah satu konstanta server (KONTEKS_DAFTAR_WARUNG atau
     * KONTEKS_UBAH_TELEPON); nilai default menjaga pemanggil lama tetap
     * berperilaku sama.
     *
     * @return array{success: bool, message: string}
     *
     * @throws RuntimeException bila di luar local/testing dan token kosong.
     */
    public function kirim(string $tujuan, string $konteks = self::KONTEKS_DAFTAR_WARUNG): array
    {
        $token = trim((string) config('services.fonnte.token', ''));
        $dev = $token === '';

        // Fail-fast: produksi tanpa token TIDAK boleh fallback ke mode dev.
        // Tanpa guard ini, `config:cache` yang mengosongkan env akan diam-diam
        // mengaktifkan mode dev di produksi dan menulis OTP ke log.
        if ($dev && ! app()->environment('local', 'testing')) {
            throw new RuntimeException(
                'FONNTE_TOKEN belum diset. Layanan OTP tidak dapat mengirim kode di environment ini.'
            );
        }

        $e164 = $this->normalisasi($tujuan);

        if ($e164 === null) {
            return ['success' => false, 'message' => 'Nomor tidak valid.'];
        }

        try {
            $hasil = Cache::lock("otp:kirim:{$konteks}:{$e164}", 5)->block(
                5,
                fn (): array => $this->prosesKirim($e164, $konteks)
            );
        } catch (LockTimeoutException) {
            return ['success' => false, 'message' => 'Permintaan sedang diproses. Coba lagi.'];
        }

        if (! $hasil['berhasil']) {
            return ['success' => false, 'message' => $hasil['pesan']];
        }

        $otp = $hasil['otp'];

        if ($dev) {
            // Log::info OTP plaintext HANYA di mode dev; guard di atas membuat
            // jalur ini mustahil tercapai di produksi.
            Log::info('OTP (mode dev) untuk '.$e164.': '.$otp);

            return ['success' => true, 'message' => '(mode dev) kode dikirim ke log'];
        }

        $respons = $this->kirimKeFonnte($token, $e164, $otp);

        // Baris OTP sudah tersimpan sebelum pengiriman, jadi meski Fonnte
        // gagal pengguna tetap terkena cooldown. Sampaikan sisanya secara
        // eksplisit supaya tidak mengira bisa langsung coba lagi.
        if (! $respons['success']) {
            $respons['message'] .= ' Coba lagi dalam '.$this->sisaCooldown($e164, $konteks).' detik.';
        }

        return $respons;
    }

    /**
     * Verifikasi kode OTP untuk nomor.
     *
     * Mengembalikan true hanya bila kode cocok, belum kedaluwarsa, belum
     * pernah terpakai (single-use), dan sisa percobaan masih ada. Setiap kode
     * yang salah menambah hitungan percobaan; setelah MAKS_PERCOBAAN, kode
     * dianggap hangus.
     *
     * Penandaan `verified_at` bersifat ATOMIK: UPDATE hanya berhasil bila
     * baris masih `verified_at IS NULL`. Dua request bersamaan dengan kode
     * yang sama tidak bisa sama-sama lolos (yang kalah mendapat 0 baris
     * terubah dan dianggap gagal) — bukan pola check-then-update.
     */
    public function verifikasi(string $tujuan, string $kode, string $konteks = self::KONTEKS_DAFTAR_WARUNG): bool
    {
        $e164 = $this->normalisasi($tujuan);

        if ($e164 === null) {
            return false;
        }

        $baris = DB::table('otp_verifikasis')
            ->where('tujuan', $e164)
            ->where('konteks', $konteks)
            ->orderByDesc('id')
            ->first();

        if ($baris === null) {
            return false;
        }

        // Single-use: baris yang sudah terverifikasi tidak boleh dipakai lagi.
        if ($baris->verified_at !== null) {
            return false;
        }

        if ($baris->expires_at === null || now()->greaterThan($baris->expires_at)) {
            return false;
        }

        if ((int) $baris->attempts >= self::MAKS_PERCOBAAN) {
            return false;
        }

        if (! hash_equals((string) $baris->kode_hash, $this->hashKode($kode))) {
            DB::table('otp_verifikasis')
                ->where('id', $baris->id)
                ->increment('attempts');

            return false;
        }

        $terubah = DB::table('otp_verifikasis')
            ->where('id', $baris->id)
            ->whereNull('verified_at')
            ->update(['verified_at' => now(), 'updated_at' => now()]);

        // 0 baris berarti request lain sudah memverifikasi kode ini lebih dulu.
        return $terubah > 0;
    }

    /**
     * Cek batas + simpan baris OTP baru. Dijalankan di dalam Cache::lock per
     * nomor supaya cek cooldown/batas dan insert tidak berlomba (TOCTOU).
     *
     * @return array{berhasil: bool, pesan?: string, otp?: string}
     */
    private function prosesKirim(string $e164, string $konteks): array
    {
        // Cooldown: kirim terakhir < 60 detik lalu ditolak.
        $terakhir = DB::table('otp_verifikasis')
            ->where('tujuan', $e164)
            ->where('konteks', $konteks)
            ->orderByDesc('id')
            ->first();

        if ($terakhir !== null) {
            // Selisih = sekarang - waktu kirim (positif bila sudah lewat).
            $dibuat = Carbon::parse($terakhir->created_at);
            $selisih = (int) $dibuat->diffInSeconds(now(), false);

            if ($selisih < self::COOLDOWN_DETIK) {
                $sisa = self::COOLDOWN_DETIK - $selisih;

                return ['berhasil' => false, 'pesan' => "Coba lagi dalam {$sisa} detik."];
            }
        }

        // Batas maksimal 3 kirim per jam untuk nomor+konteks yang sama.
        $jumlahJamIni = DB::table('otp_verifikasis')
            ->where('tujuan', $e164)
            ->where('konteks', $konteks)
            ->where('created_at', '>=', now()->subHour())
            ->count();

        if ($jumlahJamIni >= self::MAKS_PER_JAM) {
            return [
                'berhasil' => false,
                'pesan' => 'Batas '.self::MAKS_PER_JAM.' kali per jam tercapai. Coba lagi nanti.',
            ];
        }

        $otp = $this->kodeBaru();

        // Kode lama untuk nomor+konteks ini sudah tidak berlaku: ekspirasi
        // baris yang belum terverifikasi (riwayat tetap disimpan untuk
        // penghitungan batas kirim).
        DB::table('otp_verifikasis')
            ->where('tujuan', $e164)
            ->where('konteks', $konteks)
            ->whereNull('verified_at')
            ->update(['expires_at' => now()]);

        DB::table('otp_verifikasis')->insert([
            'tujuan' => $e164,
            'kode_hash' => $this->hashKode($otp),
            'konteks' => $konteks,
            'verified_at' => null,
            'expires_at' => now()->addMinutes(self::BERLAKU_MENIT),
            'attempts' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ['berhasil' => true, 'otp' => $otp];
    }

    /**
     * Sisa cooldown (detik) berdasarkan baris OTP terakhir untuk nomor.
     * Dipakai hanya untuk pesan setelah kegagalan kirim.
     */
    private function sisaCooldown(string $e164, string $konteks = self::KONTEKS_DAFTAR_WARUNG): int
    {
        $terakhir = DB::table('otp_verifikasis')
            ->where('tujuan', $e164)
            ->where('konteks', $konteks)
            ->orderByDesc('id')
            ->first();

        if ($terakhir === null) {
            return self::COOLDOWN_DETIK;
        }

        $selisih = (int) Carbon::parse($terakhir->created_at)->diffInSeconds(now(), false);

        return max(0, self::COOLDOWN_DETIK - $selisih);
    }

    /**
     * Normalisasi nomor ke E.164 Indonesia (hanya digit, diawali "62").
     *
     * Aturan: `0` di depan -> `62`; `+62`/`62` -> tetap `62`. Awalan `00`
     * (format internasional) ditolak karena tidak didukung. Hasil wajib cocok
     * pola 62 diikuti 8–11 digit (total 10–13 digit). Selain itu dianggap
     * tidak valid.
     */
    private function normalisasi(string $tujuan): ?string
    {
        $digit = preg_replace('/\D+/', '', formatTelepon($tujuan));

        if ($digit === '') {
            return null;
        }

        // `00…` adalah awalan nomor internasional (bukan lokal): tolak sebelum
        // dikonversi, supaya tidak salah dibaca sebagai `0` lokal.
        if (str_starts_with($digit, '00')) {
            return null;
        }

        if (str_starts_with($digit, '0')) {
            $digit = '62'.substr($digit, 1);
        }

        if (preg_match('/^62\d{8,11}$/', $digit) !== 1) {
            return null;
        }

        return $digit;
    }

    /**
     * Kode 6 digit acak.
     */
    private function kodeBaru(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Hash kode OTP dengan HMAC-SHA256 yang diikat ke `app.key`.
     *
     * HMAC (bukan hash polos) membuat hash tidak bisa dicocokkan lintas
     * aplikasi: penyerang yang memperoleh dump tabel tanpa kunci aplikasi
     * tidak bisa memverifikasi tebakan kode secara offline.
     */
    private function hashKode(string $kode): string
    {
        return hash_hmac('sha256', $kode, (string) config('app.key'));
    }

    /**
     * Panggil API Fonnte. Kegagalan apa pun (HTTP, exception, status false)
     * dikembalikan sebagai pesan generik; detailnya hanya masuk log agar
     * tidak bocor ke pemanggil.
     *
     * @return array{success: bool, message: string}
     */
    private function kirimKeFonnte(string $token, string $e164, string $otp): array
    {
        try {
            $respon = Http::withHeaders(['Authorization' => $token])
                ->asForm()
                ->post(self::ENDPOINT, [
                    'target' => $e164,
                    'message' => "Kode verifikasi Warungku: {$otp}. Berlaku ".self::BERLAKU_MENIT.' menit. Jangan bagikan.',
                ]);
        } catch (\Throwable $e) {
            Log::warning('OTP: pengiriman Fonnte gagal (exception): '.$e->getMessage());

            return ['success' => false, 'message' => 'Gagal mengirim kode verifikasi.'];
        }

        if (! $respon->successful() || $respon->json('status') !== true) {
            Log::warning('OTP: Fonnte menolak pengiriman (HTTP '.$respon->status().').');

            return ['success' => false, 'message' => 'Gagal mengirim kode verifikasi.'];
        }

        return ['success' => true, 'message' => 'Kode verifikasi telah dikirim ke WhatsApp.'];
    }
}
