<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Izinkan akses untuk admin dan kasir.
 *
 * Dipakai untuk pekerjaan kasir: halaman Kasir (transaksi), QRIS, dan
 * Tutup Buku. Gudang TIDAK boleh membukanya walau ia boleh mengelola
 * Inventaris: menjual dan menghitung kas akhir shift adalah tugas kasir,
 * bukan tugas gudang.
 *
 * Penolakan mengikuti dua jalur:
 * - Permintaan AJAX/JSON (Kasir memakai fetch): balas 403 JSON, sama
 *   seperti guard di QrisController supaya JavaScript bisa menampilkan
 *   pesan alih-alih mengikuti redirect diam-diam.
 * - Permintaan halaman biasa: kembali ke beranda dengan pesan galat,
 *   sama seperti `IsAdmin` / `IsAdminOrGudang`.
 */
class EnsureUserIsAdminOrKasir
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if ($user && ($user->isAdmin() || $user->role === User::ROLE_KASIR)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => false, 'message' => 'Tidak berhak.'], 403);
        }

        return redirect()
            ->route('home')
            ->with('error', 'Anda tidak memiliki akses ke halaman tersebut.');
    }
}
