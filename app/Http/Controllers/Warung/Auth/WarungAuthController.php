<?php

namespace App\Http\Controllers\Warung\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginLog;
use App\Models\Warung;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Laman Login User Warung + panel log, serta keluar warung.
 *
 * Dipisah dari guard `web` (user admin/kasir/gudang): sesi warung hidup di
 * guard `warung`, jadi user tetap bisa memilih login setelah warungnya jelas.
 *
 * Alur pendaftaran/login warung (nama + sandi, OTP telepon, login Google)
 * TIDAK lagi hidup di sini: sejak sesi S2 jalur itu ditutup dan dialihkan ke
 * akun pengguna platform (`PenggunaAuthController`). Yang tersisa hanyalah
 * laman login user di dalam warung yang sudah dipilih.
 *
 * Pencatatan `login_logs` TIDAK dilakukan di sini — ada listener event
 * `Login` yang berlaku untuk semua jalur login sukses guard warung/web.
 */
class WarungAuthController extends Controller
{
    // ---------- Laman 2: Login User Warung + panel log ----------

    public function showUserLogin()
    {
        $warung = Auth::guard('warung')->user();

        // Laman ini butuh warung sudah dipilih. Tanpa sesi warung, user tidak
        // punya konteks tenant untuk log dan panel kanan.
        if ($warung === null) {
            return redirect()
                ->route('warung.masuk')
                ->with('error', 'Pilih/masuk warung dulu sebelum login user.');
        }

        $logs = LoginLog::query()
            ->where('warung_id', $warung->id)
            ->orderByDesc('logged_in_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        return view('warung.user-login', [
            'warung' => $warung,
            'logs' => $logs,
        ]);
    }

    /**
     * Login user (admin/kasir/gudang) memakai guard `web`, sama seperti
     * /login: satu kolom untuk username ATAU email.
     */
    public function userLogin(Request $request)
    {
        // POST juga butuh sesi warung: tanpa itu baris log tidak punya tenant.
        if (Auth::guard('warung')->user() === null) {
            return redirect()
                ->route('warung.masuk')
                ->with('error', 'Pilih/masuk warung dulu sebelum login user.');
        }

        $data = $request->validate([
            'identifier' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $kunci = 'warung-user-login:'.Str::transliterate(Str::lower($data['identifier']).'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($kunci, 5)) {
            $detik = RateLimiter::availableIn($kunci);

            throw ValidationException::withMessages([
                'identifier' => "Terlalu banyak percobaan login. Coba lagi dalam {$detik} detik.",
            ]);
        }

        $identifier = trim($data['identifier']);
        $field = filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        // Guard `web` disebut eksplisit: default guard bisa saja bukan `web`
        // (mis. saat guard warung dipakai actingAs di test), dan login user
        // harus selalu memeriksa tabel users.
        //
        // Kredensial divalidasi dulu lewat validate() — bukan attempt() —
        // supaya penolakan lintas-tenant di bawah tidak sempat memicu event
        // Login dan menulis baris login_logs palsu untuk tenant yang salah.
        $guard = Auth::guard('web');
        $kredensial = [$field => $identifier, 'password' => $data['password']];

        if (! $guard->validate($kredensial)) {
            RateLimiter::hit($kunci);

            throw ValidationException::withMessages([
                'identifier' => 'Username/email atau kata sandi salah.',
            ]);
        }

        $user = $guard->getLastAttempted();

        // Isolasi tenant: user yang terikat ke warung LAIN tidak boleh masuk
        // lewat panel warung ini. Tanpa cek ini, user warung B bisa login dari
        // panel A dan baris log-nya jatuh ke warung B (panel A tidak melihatnya).
        $warungSesi = Auth::guard('warung')->id();

        if ($user !== null && $user->warung_id !== null && (int) $user->warung_id !== (int) $warungSesi) {
            // Pastikan tidak ada sesi web yang tertinggal dari percobaan lain.
            if ($guard->check()) {
                $guard->logout();
            }

            throw ValidationException::withMessages([
                'identifier' => 'Akun ini terikat warung lain. Masuk dari panel warung yang benar.',
            ]);
        }

        RateLimiter::clear($kunci);
        $guard->login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('home'));
    }

    /**
     * Logout warung. Hanya guard `warung` yang dikeluarkan; sesi user (guard
     * web) dibiarkan supaya admin yang sedang bekerja tidak ikut terlempar.
     *
     * `Warung::bersihkanVerifikasi()` DIPERTAHANKAN sebagai pembersih penanda
     * verifikasi session warung lama yang mungkin masih tersisa. Sejak jalur
     * daftar warung ditutup, penanda itu tak pernah di-set lagi — panggilan
     * ini hanya menyapu sisa sesi, bukan bagian alur daftar baru.
     */
    public function keluar(Request $request)
    {
        Auth::guard('warung')->logout();
        Warung::bersihkanVerifikasi();
        $request->session()->regenerate();

        return redirect()->route('warung.masuk');
    }

    /**
     * Keluarkan sesi guard `web` bila user yang aktif terikat ke warung LAIN.
     *
     * Tujuan: admin warung A yang masih login di /login tidak membawa sesi
     * webnya ke panel warung B. User platform (`warung_id` NULL) dibiarkan,
     * dan user yang memang milik warung target tetap login.
     *
     * Hanya guard web yang di-logout — jangan `session()->invalidate()`,
     * karena sesi itu juga memuat penanda lain yang belum tentu milik user.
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
