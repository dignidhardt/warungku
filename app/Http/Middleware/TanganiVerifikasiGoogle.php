<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Pengguna\Auth\PenggunaAuthController;
use App\Models\Pengguna;
use Closure;
use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Menangani callback Google untuk VERIFIKASI EMAIL saat daftar pengguna.
 *
 * Google Console hanya mengizinkan satu Authorized redirect URI, sehingga
 * callback verifikasi dan callback login berbagi rute
 * `/auth/google/callback`. Middleware ini berjalan SEBELUM controller login
 * dan hanya mengambil alih request yang jelas berasal dari popup verifikasi:
 * state OAuth berawalan `verifikasi-daftar:` (dikirim GoogleVerifikasiController
 * lewat `with(['state' => ...])`). Request lain diteruskan apa adanya ke
 * controller login.
 *
 * Jalur verifikasi: ambil email Google yang TERVERIFIKASI, simpan ke session
 * (5 menit), lalu kembalikan halaman popup yang mengirim `postMessage` ke
 * window pembuka dan menutup diri. Yang TIDAK dilakukan: login siapa pun.
 *
 * Alur verifikasi memakai Socialite `stateless()` karena `state` dipakai
 * sebagai penanda alur SEKALIGUS token anti-CSRF yang diikat ke session:
 * GoogleVerifikasiController menaruh state acak (prefix STATE_PREFIX +
 * Str::random(32)) di session saat membuka popup, lalu middleware di sini
 * mencocokkannya dengan hash_equals. State yang tidak cocok ditolak dan
 * dihapus, sehingga callback tidak bisa dipakai menanam email lintas browser.
 *
 * Login pengguna juga menumpang rute callback yang sama (`login-pengguna:`).
 * Begitu state-nya jelas milik alur login pengguna, middleware menyerahkan
 * request ke PenggunaAuthController::googleCallback yang mencocokkan marker
 * acak di session sebelum login. Satu URI terdaftar di Google Console,
 * tiga alur: verifikasi email, login user, login pengguna.
 */
class TanganiVerifikasiGoogle
{
    /** Prefix state OAuth untuk membedakan callback verifikasi dari login biasa. */
    public const STATE_PREFIX = 'verifikasi-daftar:';

    /** Kunci session penyimpan state acak popup verifikasi. */
    public const SESSION_STATE = 'google_verifikasi_state';

    public function handle(Request $request, Closure $next): Response
    {
        $state = (string) $request->input('state', '');

        if (str_starts_with($state, PenggunaAuthController::GOOGLE_DAFTAR_STATE_PREFIX)) {
            // Intent DAFTAR lewat Google: controller pengguna yang mencocokkan
            // marker sesi lalu mengarahkan ke laman lengkapi-data atau login.
            return app(PenggunaAuthController::class)->googleDaftarCallback($request);
        }

        if (str_starts_with($state, PenggunaAuthController::GOOGLE_STATE_PREFIX)) {
            // Intent login pengguna: controller pengguna yang mencocokkan
            // marker sesi (hash_equals) lalu menghapusnya. Middleware tidak
            // menghapus marker di sini supaya pemeriksaan tetap di controller.
            return app(PenggunaAuthController::class)->googleCallback($request);
        }

        if (! str_starts_with($state, self::STATE_PREFIX)) {
            return $next($request);
        }

        $stateSesi = (string) session(self::SESSION_STATE, '');
        session()->forget(self::SESSION_STATE);

        // State stateless ini satu-satunya ikatan ke browser yang membuka
        // popup. Bila tidak ada di session atau tidak sama persis, tolak:
        // jangan pernah mempercayai email dari callback tanpa ikatan itu.
        if ($stateSesi === '' || ! hash_equals($stateSesi, $state)) {
            return self::halamanPopup(null, 'Sesi verifikasi tidak valid. Buka ulang popup verifikasi.');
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

        if (! self::emailTerverifikasi($dataGoogle)) {
            return self::halamanPopup(null, 'Email Google belum terverifikasi. Gunakan akun Google yang sudah diverifikasi.');
        }

        $email = mb_strtolower(trim((string) $akunGoogle->getEmail()));

        if ($email === '') {
            return self::halamanPopup(null, 'Akun Google tidak memberikan email. Coba akun lain.');
        }

        Pengguna::tandaiEmailTerverifikasi($email);

        return self::halamanPopup($email, null);
    }

    /**
     * Cek penanda email terverifikasi dari payload mentah Google.
     *
     * Terima `verified_email` ATAU `email_verified`, boolean maupun string
     * ("true"/"1"). Selain itu dianggap belum terverifikasi.
     *
     * @param  array<string, mixed>  $data
     */
    public static function emailTerverifikasi(array $data): bool
    {
        foreach (['verified_email', 'email_verified'] as $kunci) {
            if (filter_var($data[$kunci] ?? false, FILTER_VALIDATE_BOOL)) {
                return true;
            }
        }

        return false;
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
