<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Layanan OTP WhatsApp lewat Fonnte (fondasi verifikasi nomor telepon
 * untuk form daftar warung di S3a).
 *
 * Prinsip:
 * - Kode TIDAK pernah disimpan mentah; yang disimpan hanya hash SHA-256.
 * - Nomor selalu dinormalisasi ke E.164 (mis. 6281234567890) sebelum
 *   disimpan/dicari, supaya pembatasan per nomor konsisten.
 * - Pengiriman dibatasi: cooldown 60 detik dan maksimal 3 kali per jam per
 *   nomor+konteks. Riwayat baris sengaja dipertahankan karena dipakai untuk
 *   menghitung batas tersebut; kode lama "digantikan" dengan cara
 *   mengekspirasi baris lama yang belum terverifikasi saat kode baru dibuat,
 *   dan verifikasi selalu membaca baris TERBARU.
 * - Bila FONNTE_TOKEN kosong, layanan masuk mode DEV: tidak memanggil
 *   Fonnte, kode ditulis ke log, dan pemanggil tetap menerima sukses supaya
 *   form bisa dites tanpa kredensial.
 */
class OtpService
{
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
     * @return array{success: bool, message: string}
     */
    public function kirim(string $tujuan, string $konteks = 'daftar-warung'): array
    {
        $e164 = $this->normalisasi($tujuan);

        if ($e164 === null) {
            return ['success' => false, 'message' => 'Nomor tidak valid.'];
        }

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
                return [
                    'success' => false,
                    'message' => 'Tunggu '.(self::COOLDOWN_DETIK - $selisih).' detik sebelum mengirim ulang.',
                ];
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
                'success' => false,
                'message' => 'Batas '.self::MAKS_PER_JAM.' kali per jam tercapai. Coba lagi nanti.',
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
            'kode_hash' => hash('sha256', $otp),
            'konteks' => $konteks,
            'verified_at' => null,
            'expires_at' => now()->addMinutes(self::BERLAKU_MENIT),
            'attempts' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $token = (string) env('FONNTE_TOKEN', '');

        if (trim($token) === '') {
            Log::info('OTP (mode dev) untuk '.$e164.': '.$otp);

            return ['success' => true, 'message' => '(mode dev) kode dikirim ke log'];
        }

        return $this->kirimKeFonnte($token, $e164, $otp);
    }

    /**
     * Verifikasi kode OTP untuk nomor+konteks.
     *
     * Mengembalikan true hanya bila kode cocok, belum kedaluwarsa, dan sisa
     * percobaan masih ada. Setiap kode yang salah menambah hitungan
     * percobaan; setelah MAKS_PERCOBAAN, kode dianggap hangus.
     */
    public function verifikasi(string $tujuan, string $kode, string $konteks = 'daftar-warung'): bool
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

        if ($baris->expires_at === null || now()->greaterThan($baris->expires_at)) {
            return false;
        }

        if ((int) $baris->attempts >= self::MAKS_PERCOBAAN) {
            return false;
        }

        if (! hash_equals((string) $baris->kode_hash, hash('sha256', $kode))) {
            DB::table('otp_verifikasis')
                ->where('id', $baris->id)
                ->increment('attempts');

            return false;
        }

        DB::table('otp_verifikasis')
            ->where('id', $baris->id)
            ->update(['verified_at' => now(), 'updated_at' => now()]);

        return true;
    }

    /**
     * Normalisasi nomor ke E.164 Indonesia (hanya digit, diawali "62").
     *
     * Aturan: `0` di depan -> `62`; `+62`/`62` -> tetap `62`. Hasil wajib
     * cocok pola 62 diikuti 8–11 digit (total 10–13 digit). Selain itu
     * dianggap tidak valid.
     */
    private function normalisasi(string $tujuan): ?string
    {
        $digit = preg_replace('/\D+/', '', formatTelepon($tujuan));

        if ($digit === '') {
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

            return ['success' => false, 'message' => 'Gagal mengirim kode verifikasi. Coba lagi nanti.'];
        }

        if (! $respon->successful() || $respon->json('status') !== true) {
            Log::warning('OTP: Fonnte menolak pengiriman (HTTP '.$respon->status().').');

            return ['success' => false, 'message' => 'Gagal mengirim kode verifikasi. Coba lagi nanti.'];
        }

        return ['success' => true, 'message' => 'Kode verifikasi telah dikirim ke WhatsApp.'];
    }
}
