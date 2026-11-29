<?php

namespace App\Http\Middleware;

use App\Models\Warung;
use Closure;
use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Menangani callback Google untuk VERIFIKASI EMAIL saat daftar warung.
 *
 * Google Console hanya mengizinkan satu Authorized redirect URI, sehingga
 * callback verifikasi dan callback login berbagi rute
 * `/auth/google/callback`. Middleware ini berjalan SEBELUM controller login
 * dan hanya mengambil alih request yang jelas berasal dari popup verifikasi:
 * state OAuth = `verifikasi-daftar` (dikirim GoogleVerifikasiController lewat
 * `with(['state' => 'verifikasi-daftar'])`). Request lain diteruskan apa
 * adanya ke controller login.
 *
 * Jalur verifikasi: ambil email Google yang TERVERIFIKASI, simpan ke session
 * (5 menit), lalu kembalikan halaman popup yang mengirim `postMessage` ke
 * window pembuka dan menutup diri. Yang TIDAK dilakukan: login siapa pun.
 *
 * Alur verifikasi memakai Socialite `stateless()` karena `state` sengaja
 * dipakai sebagai penanda alur (bukan token anti-CSRF acak); dengan state
 * tetap, Socialite akan menolak karena nilai session `state` berbeda.
 */
class TanganiVerifikasiGoogle
{
    public function handle(Request $request, Closure $next): Response
    {
        if ((string) $request->input('state', '') !== 'verifikasi-daftar') {
            return $next($request);
        }

        if ($request->filled('error')) {
            return self::halamanPopup(null, 'Verifikasi Google dibatalkan.');
        }

        try {
            $akunGoogle = Socialite::driver('google')->stateless()->user();
        } catch (Throwable) {
            return self::halamanPopup(null, 'Gagal memverifikasi akun Google. Coba lagi.');
        }

        $dataGoogle = (array) $akunGoogle->getRaw();

        if (($dataGoogle['verified_email'] ?? false) !== true) {
            return self::halamanPopup(null, 'Email Google belum terverifikasi. Gunakan akun Google yang sudah diverifikasi.');
        }

        $email = mb_strtolower(trim((string) $akunGoogle->getEmail()));

        if ($email === '') {
            return self::halamanPopup(null, 'Akun Google tidak memberikan email. Coba akun lain.');
        }

        Warung::tandaiEmailTerverifikasi($email);

        return self::halamanPopup($email, null);
    }

    /**
     * Halaman kecil untuk popup: kirim hasil ke window pembuka lewat
     * postMessage lalu tutup popup. Tanpa gambar/CDN; teks saja.
     *
     * Bila `$email` null, yang dikirim adalah pesan galat (`$galat`).
     */
    public static function halamanPopup(?string $email, ?string $galat): Response
    {
        $payload = $email !== null
            ? ['tipe' => 'warung-email-terverifikasi', 'email' => $email]
            : ['tipe' => 'warung-email-gagal', 'pesan' => (string) $galat];

        $json = json_encode($payload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
        $pesan = e((string) ($galat ?? 'Email terverifikasi.'));
        $judul = $email !== null ? 'Email terverifikasi' : 'Verifikasi gagal';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{$judul}</title>
    <style>
        body { font-family: system-ui, sans-serif; display: flex; align-items: center; justify-content: center;
               min-height: 100vh; margin: 0; background: #F7FAF9; color: #111827; text-align: center; padding: 20px; }
        .kotak { background: #fff; border: 1px solid #E2E8F0; border-radius: 14px; padding: 28px 24px; max-width: 360px; }
        .ikon { font-size: 34px; margin-bottom: 10px; color: #0D9D8D; }
        p { font-size: 14px; color: #475569; margin: 8px 0 0; }
    </style>
</head>
<body>
    <div class="kotak">
        <div class="ikon">&#10003;</div>
        <strong>{$judul}</strong>
        <p>{$pesan}</p>
        <p>Jendela ini akan tertutup otomatis.</p>
    </div>
    <script>
        (function () {
            var data = {$json};
            try {
                if (window.opener && !window.opener.closed) {
                    window.opener.postMessage(data, window.location.origin);
                }
            } catch (e) {}
            setTimeout(function () { window.close(); }, 1200);
        })();
    </script>
</body>
</html>
HTML;

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
