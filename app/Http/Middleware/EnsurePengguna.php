<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Penjaga halaman khusus akun pengguna platform.
 *
 * Tamu diarahkan ke laman Masuk pengguna (`/masuk`), BUKAN lewat middleware
 * `auth` bawaan Laravel yang melempar ke `/login` (jalur lama staf panel).
 *
 * Rute `/pengaturan` (sesi S3) memakai middleware ini; rute `/warungku`
 * (sesi S4) memakai middleware yang sama.
 */
class EnsurePengguna
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::guard('pengguna')->check()) {
            return redirect()->to(url('/masuk'));
        }

        return $next($request);
    }
}
