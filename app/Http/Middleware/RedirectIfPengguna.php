<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tamu pengguna saja: pengguna yang sudah login ke guard `pengguna` tidak
 * perlu melihat laman Masuk/Daftar lagi — laman itu tak relevan bagi yang
 * sudah masuk, jadi diarahkan ke Home.
 */
class RedirectIfPengguna
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guard('pengguna')->check()) {
            return redirect()->route('landing.home');
        }

        return $next($request);
    }
}
