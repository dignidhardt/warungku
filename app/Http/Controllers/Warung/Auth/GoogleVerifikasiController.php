<?php

namespace App\Http\Controllers\Warung\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\TanganiVerifikasiGoogle;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

/**
 * Popup verifikasi email saat daftar warung (S3a).
 *
 * Membuka OAuth Google dengan state acak berawalan `verifikasi-daftar:` dalam
 * mode stateless, lalu menyimpan state itu di session agar callback bisa
 * dicocokkan ke browser ini (anti-CSRF). Callback-nya
 * memakai rute yang SAMA dengan login Google (/auth/google/callback), tetapi
 * jalur verifikasi ditangani lebih dulu oleh middleware
 * TanganiVerifikasiGoogle: middleware itu membaca email Google terverifikasi,
 * menyimpannya ke session, lalu menutup popup — TIDAK login-kan siapa pun.
 *
 * Google Console hanya mengizinkan satu redirect URI, jadi berbagi callback
 * adalah syarat, bukan pilihan.
 */
class GoogleVerifikasiController extends Controller
{
    public function redirect()
    {
        if (blank(config('services.google.client_id')) || blank(config('services.google.client_secret'))) {
            return TanganiVerifikasiGoogle::halamanPopup(
                null,
                'Verifikasi Google belum diaktifkan. Hubungi admin warung.'
            );
        }

        // State acak per popup, disimpan di session lalu dibandingkan di
        // callback (hash_equals). Ini mengikat callback ke browser yang
        // membuka popup, sehingga pihak lain tidak bisa menanamkan email
        // terverifikasi miliknya ke sesi korban lewat tautan callback.
        $state = TanganiVerifikasiGoogle::STATE_PREFIX.Str::random(32);
        session([TanganiVerifikasiGoogle::SESSION_STATE => $state]);

        return Socialite::driver('google')
            ->stateless()
            ->with(['state' => $state])
            ->redirect();
    }
}
