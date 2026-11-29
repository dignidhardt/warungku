<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tamu warung saja: pengguna yang sudah login ke guard `warung` tidak perlu
 * melihat laman Masuk/Daftar lagi, jadi diarahkan ke laman Login User Warung.
 *
 * "redirect home" pada spesifikasi S3a diwujudkan sebagai laman Login User
 * Warung: itulah langkah berikutnya setelah warung masuk, sedangkan /home
 * masih butuh login user (guard web).
 */
class RedirectIfWarung
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guard('warung')->check()) {
            return redirect()->route('warung.user.login');
        }

        return $next($request);
    }
}
