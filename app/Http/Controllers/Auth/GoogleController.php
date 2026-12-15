<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\BackupController;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

/**
 * "Login dengan Google" untuk user warung (admin/kasir/gudang).
 *
 * Yang TIDAK dilakukan di sini:
 * - Tidak membuat akun baru. Pendaftaran tetap lewat jalur warung, jadi
 *   email Google yang belum terdaftar ditolak dengan pesan yang jelas.
 * - Tidak mencatat `login_logs` — tabel itu belum ada (dibuat sesi S3a).
 *
 * Pengikatan akun memakai EMAIL sebagai kunci, bukan nama: satu-satunya
 * data dari Google yang stabil dan sudah dipakai sebagai identitas login
 * (LoginController menerima email). `google_id` disimpan sekali saat login
 * Google pertama supaya pemilik akun bisa mengganti email Google di
 * kemudian hari tanpa kehilangan keterkaitan.
 *
 * Nama method sengaja bukan `redirect()`: di dalam controller, helper global
 * `redirect()` dipakai untuk membangun respons, dan dua hal bernama sama
 * membuat pembaca mudah salah sangka.
 */
class GoogleController extends Controller
{
    /**
     * Arahkan pengguna ke halaman persetujuan Google.
     */
    public function redirectToGoogle()
    {
        // Tanpa kredensial, Socialite melempar exception yang berakhir di
        // halaman error. Lebih ramah: beri tahu pemilik lewat pesan login.
        if (blank(config('services.google.client_id')) || blank(config('services.google.client_secret'))) {
            return $this->gagal('Login dengan Google belum diaktifkan. Hubungi admin warung.');
        }

        return Socialite::driver('google')->redirect();
    }

    /**
     * Kembali dari Google: cocokkan email, ikat google_id, lalu login.
     */
    public function handleCallback(Request $request)
    {
        // Intent menghubungkan Google Drive (fitur Backup Warungku): state
        // berawalan `backup-drive:` diserahkan ke BackupController yang
        // memvalidasi state-nya sendiri (hash_equals + prefix) sebelum
        // menukar code. Deteksi ini HARUS sebelum cek `error` di bawah dan
        // TIDAK mengubah alur login/daftar/verifikasi yang sudah ada.
        if (str_starts_with((string) $request->input('state'), BackupController::DRIVE_STATE_PREFIX)) {
            return app(BackupController::class)->callbackDrive($request);
        }

        // Google mengirim `?error=access_denied` bila pengguna menutup
        // popup persetujuan, dan `?error=...` lain bila konfigurasi salah.
        if ($request->filled('error')) {
            return $this->gagal('Login dengan Google dibatalkan atau gagal. Coba lagi.');
        }

        try {
            $akunGoogle = Socialite::driver('google')->user();
        } catch (Throwable) {
            // State tidak cocok, kode kedaluwarsa, jaringan putus, dsb.
            return $this->gagal('Gagal memverifikasi akun Google. Coba lagi.');
        }

        // Binding by email hanya aman bila email benar-benar milik pemilik
        // akun Google tersebut. Tanpa cek ini, siapa pun bisa membuat akun
        // Google dengan email orang lain dan mengambil alih akun warung.
        $dataGoogle = (array) $akunGoogle->getRaw();

        if (! $this->emailTerverifikasi($dataGoogle)) {
            return $this->gagal('Email Google belum terverifikasi. Gunakan akun Google yang sudah diverifikasi.');
        }

        $email = mb_strtolower(trim((string) $akunGoogle->getEmail()));
        $googleId = trim((string) $akunGoogle->getId());

        if ($email === '' || $googleId === '') {
            return $this->gagal('Email Google ini belum terdaftar. Hubungi admin warung.');
        }

        // Sesi panel warung A menyaring query user (global scope `MilikWarung`
        // ke warung A), sehingga user warung lain/tanpa warung tampak "belum
        // terdaftar". Lepaskan dulu sesi panel; login Google tidak membutuhkan
        // konteks warung.
        $this->lepaskanSesiWarung($request);

        // Email warung bisa tersimpan dengan kapitalisasi lama, jadi cari
        // tanpa membedakan huruf besar/kecil lalu pastikan lagi dari kedua
        // sisi sebelum mengikat akun.
        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first();

        if ($user === null || mb_strtolower(trim((string) $user->email)) !== $email) {
            return $this->gagal('Email Google ini belum terdaftar. Hubungi admin warung.');
        }

        // Akun sudah terikat ke akun Google LAIN: jangan diam-diam
        // menimpanya. Bisa jadi email warung dipakai bersama, atau pemilik
        // akun perlu menghubungi admin untuk melepas ikatan lama.
        if ($user->google_id !== null && $user->google_id !== $googleId) {
            return $this->gagal('Akun ini sudah terikat ke akun Google lain. Hubungi admin warung.');
        }

        // Satu akun Google hanya boleh terikat ke satu user, walaupun
        // emailnya kebetulan berbeda (mis. email warung diganti).
        $sudahTerikat = User::query()->where('google_id', $googleId)->first();

        if ($sudahTerikat !== null && $sudahTerikat->id !== $user->id) {
            return $this->gagal('Akun Google ini sudah dipakai akun pengguna lain. Hubungi admin warung.');
        }

        if ($user->google_id === null) {
            try {
                // Update KONDISIONAL `whereNull('google_id')`: dua login
                // bersamaan yang sama-sama melihat ikatan kosong tidak boleh
                // saling menimpa — yang kalah (0 baris terubah) ditolak.
                // `google_id` sengaja tidak fillable, jadi pakai query builder.
                $terikat = User::withoutGlobalScope('warung')
                    ->whereKey($user->getKey())
                    ->whereNull('google_id')
                    ->update(['google_id' => $googleId]);
            } catch (QueryException) {
                // Unique index yang menangkap sisa race.
                return $this->gagal('Akun Google ini sudah terikat ke pengguna lain.');
            }

            if ($terikat < 1) {
                return $this->gagal('Akun Google ini sudah terikat ke pengguna lain.');
            }

            $user->refresh();
        }

        Auth::login($user);
        $request->session()->regenerate();

        // Tujuan yang sama seperti login biasa: URL yang tadi dicegat
        // middleware auth, atau /home bila tidak ada.
        return redirect()->intended(route('home'));
    }

    /**
     * Cek penanda email terverifikasi dari payload mentah Google.
     *
     * Payload bisa memakai `verified_email` atau `email_verified`, dan
     * nilainya bisa boolean maupun string "true"/"1" tergantung endpoint
     * Google. Semua varian itu diterima; selain itu dianggap TIDAK
     * terverifikasi (gagal aman).
     *
     * @param  array<string, mixed>  $data
     */
    private function emailTerverifikasi(array $data): bool
    {
        foreach (['verified_email', 'email_verified'] as $kunci) {
            if (filter_var($data[$kunci] ?? false, FILTER_VALIDATE_BOOL)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Keluarkan sesi panel warung yang mungkin aktif, lalu buang cache
     * `currentWarung()` pada request ini.
     */
    private function lepaskanSesiWarung(Request $request): void
    {
        $guard = Auth::guard('warung');

        if ($guard->check()) {
            $guard->logout();
        }

        $request->attributes->remove('__warung_aktif');
    }

    /**
     * Kembali ke laman login dengan satu pesan yang tampil di kotak galat.
     *
     * Key `identifier` dipakai karena laman login sudah membacanya; key lain
     * akan tersimpan di session tapi tidak pernah dirender.
     */
    private function gagal(string $pesan)
    {
        return redirect()
            ->route('login')
            ->withErrors(['identifier' => $pesan]);
    }
}
