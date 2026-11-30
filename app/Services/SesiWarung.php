<?php

namespace App\Services;

use App\Models\Warung;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Pemilihan warung aktif setelah pengguna memilih dari tab Warungku.
 *
 * Sejak sesi S4, guard `warung` berarti "warung aktif yang dipilih dari tab
 * Warungku" — bukan lagi hasil login nama + sandi di laman warung lama (jalur
 * itu ditutup pada S2). Login akun tetap di guard `pengguna`.
 *
 * Komposisi:
 * 1. Evict sesi guard `web` bila user staf yang aktif terikat warung LAIN,
 *    supaya admin warung A tidak membawa sesi webnya ke panel warung B.
 * 2. Login guard `warung` dengan warung target.
 * 3. Regenerate session (cegah session fixation).
 */
class SesiWarung
{
    /**
     * Jadikan `$warung` konteks aktif di guard `warung` untuk request ini.
     */
    public function masukSesi(Request $request, Warung $warung): void
    {
        $this->keluarkanSesiWebWarungLain($request, $warung);

        Auth::guard('warung')->login($warung);
        $request->session()->regenerate();
    }

    /**
     * Keluarkan sesi guard `web` bila user yang aktif terikat ke warung LAIN.
     *
     * User platform (`warung_id` NULL) dibiarkan, dan user yang memang milik
     * warung target tetap login. Hanya guard web yang di-logout — jangan
     * `session()->invalidate()`, karena sesi itu juga memuat penanda lain yang
     * belum tentu milik user.
     */
    private function keluarkanSesiWebWarungLain(Request $request, Warung $warung): void
    {
        $guard = Auth::guard('web');

        if (! $guard->check()) {
            return;
        }

        $user = $guard->user();

        if ($user === null || $user->warung_id === null) {
            return;
        }

        if ((int) $user->warung_id === (int) $warung->getKey()) {
            return;
        }

        $guard->logout();
        $request->attributes->remove('__warung_aktif');
    }
}
