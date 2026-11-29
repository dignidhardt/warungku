<?php

namespace App\Http\Controllers\Warung\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\TanganiVerifikasiGoogle;
use Laravel\Socialite\Facades\Socialite;

/**
 * Popup verifikasi email saat daftar warung (S3a).
 *
 * Membuka OAuth Google dengan `state=verifikasi-daftar` dalam mode stateless
 * (Socialite tidak menyimpan state acak yang akan bentrok). Callback-nya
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

        return Socialite::driver('google')
            ->stateless()
            ->with(['state' => 'verifikasi-daftar'])
            ->redirect();
    }
}
