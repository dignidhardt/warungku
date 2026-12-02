<?php

namespace App\Http\Controllers\Pengguna\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\TanganiVerifikasiGoogle;
use App\Models\Pengguna;
use App\Models\Warung;
use App\Services\OtpService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;

/**
 * Alur akun pengguna platform ("orang"): masuk, daftar (OTP telepon +
 * verifikasi email Google), keluar, dan login lewat Google.
 *
 * Akun pengguna hidup di guard `pengguna`, terpisah dari guard `warung`
 * (tenant) dan `web` (staf panel). Pola & gaya sengaja disamakan dengan
 * WarungAuthController versi lama supaya perilakunya konsisten.
 *
 * Daratan pasca masuk = Home (`landing.home`), keputusan pemilik 30 Nov.
 * Pencatatan `login_logs` TIDAK dilakukan di sini — listener event `Login`
 * hanya mencatat guard warung/web; login pengguna (tanpa konteks warung)
 * sengaja diabaikan.
 */
class PenggunaAuthController extends Controller
{
    /**
     * Prefix state OAuth login pengguna. Dipakai untuk mengikat callback ke
     * browser yang membuka popup (anti-CSRF): state acak disimpan di session
     * lalu dibandingkan dengan hash_equals di callback.
     *
     * `public` karena TanganiVerifikasiGoogle memakainya untuk mengenali
     * callback bersama yang harus diserahkan ke method googleCallback.
     */
    public const GOOGLE_STATE_PREFIX = 'login-pengguna:';

    private const GOOGLE_STATE_SESSION = 'pengguna_google_login_state';

    /**
     * Prefix state OAuth untuk intent DAFTAR lewat Google (bukan login).
     * Middleware TanganiVerifikasiGoogle mengenali prefix ini dan menyerahkan
     * callback ke googleDaftarCallback.
     */
    public const GOOGLE_DAFTAR_STATE_PREFIX = 'daftar-pengguna:';

    private const GOOGLE_DAFTAR_STATE_SESSION = 'pengguna_google_daftar_state';

    // ---------- Masuk ----------

    public function showMasuk()
    {
        return view('pengguna.masuk');
    }

    /**
     * Login pengguna: satu kolom untuk TELEPON atau EMAIL + kata sandi.
     *
     * Telepon dinormalisasi E.164 lebih dulu (aturan sama dengan OtpService),
     * email dibandingkan tanpa membedakan huruf besar/kecil.
     */
    public function masuk(Request $request)
    {
        $data = $request->validate([
            'identifier' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $identifier = trim($data['identifier']);

        // Normalisasi DULU, baru bangun kunci throttle. Kunci dari identifier
        // mentah membuat `Foo@Bar.com` dan `foo@bar.com` (atau `+62 812-…`
        // dan `62812…`) dihitung sebagai akun berbeda, sehingga kuota 5/menit
        // per-akun bisa dilewati.
        if (str_contains($identifier, '@')) {
            $normal = mb_strtolower($identifier);
        } else {
            $normal = Warung::normalisasiTelepon($identifier);
        }

        // Telepon tak valid tetap menghitung satu percobaan pada kunci dari
        // identifier mentah (sudah dilower + transliterate) sebelum ditolak.
        $kunci = 'pengguna-masuk:'.Str::transliterate(($normal ?? Str::lower($identifier)).'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($kunci, 5)) {
            $detik = RateLimiter::availableIn($kunci);

            throw ValidationException::withMessages([
                'identifier' => "Terlalu banyak percobaan login. Coba lagi dalam {$detik} detik.",
            ]);
        }

        if ($normal === null) {
            RateLimiter::hit($kunci);

            throw ValidationException::withMessages([
                'identifier' => 'Nomor telepon atau email tidak valid.',
            ]);
        }

        $pengguna = str_contains($identifier, '@')
            ? Pengguna::query()->whereRaw('LOWER(email) = ?', [$normal])->first()
            : Pengguna::query()->where('telepon', $normal)->first();

        if ($pengguna === null || ! Hash::check($data['password'], $pengguna->password)) {
            RateLimiter::hit($kunci);

            throw ValidationException::withMessages([
                'identifier' => 'Nomor telepon/email atau kata sandi salah.',
            ]);
        }

        RateLimiter::clear($kunci);

        // Sesi warung yang masih nyangkut dari alur lama tidak boleh
        // menumpang: pengguna platform masuk dengan konteksnya sendiri.
        $this->keluarkanGuardWarung($request);

        Auth::guard('pengguna')->login($pengguna);
        $request->session()->regenerate();

        return redirect()->route('landing.home');
    }

    // ---------- Daftar ----------

    public function showDaftar()
    {
        // Buka /daftar = mulai BERSIH. Penanda verifikasi dari kunjungan
        // sebelumnya (telepon OTP / email Google) dibuang supaya badge
        // "terverifikasi" tidak tampil sebelum isian apa pun.
        Pengguna::buangTeleponTerverifikasi();
        Pengguna::buangEmailTerverifikasi();
        Pengguna::bersihkanDaftarGoogle();

        return view('pengguna.daftar', [
            'teleponTerverifikasi' => Pengguna::teleponTerverifikasi(),
        ]);
    }

    /**
     * Simpan akun pengguna baru. Telepon WAJIB sudah lolos OTP pada session;
     * email (opsional) adalah input biasa TANPA verifikasi Google.
     */
    public function daftar(Request $request)
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'telepon' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $nama = trim($data['nama']);

        $e164 = Warung::normalisasiTelepon($data['telepon']);

        if ($e164 === null) {
            throw ValidationException::withMessages([
                'telepon' => 'Nomor telepon tidak valid.',
            ]);
        }

        $teleponTerverifikasi = Pengguna::teleponTerverifikasi();

        if ($teleponTerverifikasi === null || $teleponTerverifikasi !== $e164) {
            throw ValidationException::withMessages([
                'telepon' => 'Nomor telepon belum diverifikasi lewat OTP.',
            ]);
        }

        if (Pengguna::query()->where('telepon', $e164)->exists()) {
            throw ValidationException::withMessages([
                'telepon' => 'Nomor telepon sudah terdaftar.',
            ]);
        }

        $email = null;

        if (isset($data['email']) && $data['email'] !== null && trim((string) $data['email']) !== '') {
            $email = mb_strtolower(trim((string) $data['email']));

            // Satu email hanya boleh dipakai satu akun (login Google mencari
            // akun lewat email). Indeks unik menutup race.
            if (Pengguna::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
                throw ValidationException::withMessages([
                    'email' => 'Email sudah dipakai akun lain.',
                ]);
            }
        }

        // Cek duplikat di atas rawan race: dua pendaftaran serentak bisa lolos
        // pengecekan lalu bertabrakan di unique index. Tangkap itu dan
        // kembalikan sebagai pesan validasi, bukan 500.
        try {
            $pengguna = Pengguna::create([
                'nama' => $nama,
                'telepon' => $e164,
                'email' => $email,
                // Email di jalur daftar TIDAK lewat Google, jadi belum
                // terverifikasi.
                'email_terverifikasi' => false,
                'password' => $data['password'],
            ]);
        } catch (QueryException) {
            if ($email !== null && Pengguna::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
                throw ValidationException::withMessages([
                    'email' => 'Email sudah dipakai akun lain.',
                ]);
            }

            throw ValidationException::withMessages([
                'telepon' => 'Nomor telepon sudah terdaftar.',
            ]);
        }

        // Penanda verifikasi sekali pakai: jangan sampai dipakai ulang untuk
        // pendaftaran berikutnya dalam sesi yang sama.
        Pengguna::bersihkanVerifikasi();

        $this->keluarkanGuardWarung($request);

        Auth::guard('pengguna')->login($pengguna);
        $request->session()->regenerate();

        return redirect()
            ->route('landing.home')
            ->with('success', 'Akun berhasil didaftarkan.');
    }

    // ---------- OTP untuk form daftar ----------

    /**
     * Periksa OTP lalu tandai nomor terverifikasi di session (5 menit).
     * Hanya nomor yang benar-benar lolos OTP yang boleh ditandai.
     *
     * Pengiriman kode memakai rute /otp/kirim yang sudah ada: OtpService
     * memaksa konteks daftar-warung di server.
     */
    public function otpPeriksa(Request $request, OtpService $otp)
    {
        $data = $request->validate([
            'telepon' => ['required', 'string', 'max:30'],
            'kode' => ['required', 'string', 'max:10'],
        ]);

        $e164 = Warung::normalisasiTelepon($data['telepon']);
        $sah = $e164 !== null && $otp->verifikasi($data['telepon'], $data['kode']);

        if ($sah) {
            Pengguna::tandaiTeleponTerverifikasi($e164);
        }

        return response()->json([
            'success' => $sah,
            'message' => $sah
                ? 'Nomor berhasil diverifikasi.'
                : 'Kode verifikasi salah atau sudah kedaluwarsa.',
        ], $sah ? 200 : 422);
    }

    // ---------- Login lewat Google ----------

    /**
     * Arahkan pengguna ke halaman persetujuan Google.
     *
     * Memakai Socialite `stateless()` dengan `state` acak berawalan
     * GOOGLE_STATE_PREFIX, pola yang sama dengan TanganiVerifikasiGoogle agar
     * callback bisa dicocokkan ke sesi browser ini.
     *
     * Redirect URI TIDAK ditimpa: Socialite memakai `services.google.redirect`
     * (default /auth/google/callback) yang sudah terdaftar di Google Console.
     * Callback bersama itu yang mengarahkan balik ke method googleCallback
     * lewat middleware TanganiVerifikasiGoogle (prefix state `login-pengguna:`).
     */
    public function googleRedirect()
    {
        if (blank(config('services.google.client_id')) || blank(config('services.google.client_secret'))) {
            return redirect()
                ->route('pengguna.masuk')
                ->with('error', 'Login dengan Google belum diaktifkan.');
        }

        $state = self::GOOGLE_STATE_PREFIX.Str::random(32);
        session([self::GOOGLE_STATE_SESSION => $state]);

        return Socialite::driver('google')
            ->stateless()
            ->with(['state' => $state])
            ->redirect();
    }

    /**
     * Kembali dari Google: cocokkan pengguna, ikat google_id, lalu masuk.
     *
     * Dipanggil dari callback bersama `/auth/google/callback` lewat
     * TanganiVerifikasiGoogle yang mengenali state berawalan `login-pengguna:`.
     * Email Google WAJIB terverifikasi. SUKSES langsung masuk dan diarahkan ke
     * Home (`landing.home`).
     */
    public function googleCallback(Request $request)
    {
        $state = (string) $request->input('state', '');
        $stateSesi = (string) session(self::GOOGLE_STATE_SESSION, '');
        session()->forget(self::GOOGLE_STATE_SESSION);

        // State stateless ini satu-satunya ikatan ke browser. Tanpa penanda
        // yang cocok, callback tidak boleh dipercaya (bisa jadi email orang
        // lain ditanamkan ke sesi korban lewat tautan callback).
        if (
            ! str_starts_with($state, self::GOOGLE_STATE_PREFIX)
            || $stateSesi === ''
            || ! hash_equals($stateSesi, $state)
        ) {
            return $this->gagalGoogle('Sesi login Google tidak valid. Coba lagi dari laman masuk.');
        }

        if ($request->filled('error')) {
            return $this->gagalGoogle('Login dengan Google dibatalkan atau gagal. Coba lagi.');
        }

        try {
            // Redirect URI memakai default `services.google.redirect`
            // (/auth/google/callback) — sama persis saat redirect dan saat
            // penukaran kode, dan sudah terdaftar di Google Console.
            $akunGoogle = Socialite::driver('google')
                ->stateless()
                ->user();
        } catch (\Throwable) {
            return $this->gagalGoogle('Gagal memverifikasi akun Google. Coba lagi.');
        }

        $dataGoogle = (array) $akunGoogle->getRaw();

        if (! TanganiVerifikasiGoogle::emailTerverifikasi($dataGoogle)) {
            return $this->gagalGoogle('Email Google belum terverifikasi. Gunakan akun Google yang sudah diverifikasi.');
        }

        $email = mb_strtolower(trim((string) $akunGoogle->getEmail()));
        $googleId = trim((string) $akunGoogle->getId());

        if ($email === '' || $googleId === '') {
            return $this->gagalGoogle('Akun Google tidak memberikan email. Coba akun lain.');
        }

        // penggunas tidak punya global scope tenant, jadi pencarian langsung
        // cukup. `google_id` unik: ini hanya melindungi dari data kembar.
        $penggunaGoogleId = Pengguna::query()->where('google_id', $googleId)->orderBy('id')->first();

        // Email pengguna bisa tersimpan dengan kapitalisasi lama, jadi cari
        // tanpa membedakan huruf besar/kecil lalu pastikan lagi dari sisi PHP.
        // orderBy('id'): pilihan deterministik bila baris kembar (legacy).
        $kandidatEmail = Pengguna::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->orderBy('id')
            ->get();

        // >1 kecocokan mustahil pasca unique index penggunas.email, tetapi
        // data lama bisa idempoten: tanpa kepastian, tolak daripada memilih.
        if ($kandidatEmail->count() > 1) {
            return $this->gagalGoogle('Data email akun ini ganda. Hubungi admin.');
        }

        $penggunaEmail = $kandidatEmail->first();

        if ($penggunaEmail !== null && mb_strtolower(trim((string) $penggunaEmail->email)) !== $email) {
            $penggunaEmail = null;
        }

        if ($penggunaGoogleId !== null) {
            // Akun Google sudah terikat ke satu akun pengguna. Kalau email
            // Google justru menunjuk akun LAIN, jangan diam-diam memilih
            // salah satu — tolak.
            if ($penggunaEmail !== null && $penggunaEmail->getKey() !== $penggunaGoogleId->getKey()) {
                return $this->gagalGoogle('Akun Google ini sudah terikat ke akun lain.');
            }

            $pengguna = $penggunaGoogleId;
        } elseif ($penggunaEmail === null) {
            $pengguna = null;
        } elseif ($penggunaEmail->google_id !== null) {
            // Email cocok, tetapi akun itu sudah terikat ke akun Google
            // LAIN: jangan timpa ikatan lama.
            $pengguna = null;
        } elseif ($penggunaEmail->email_terverifikasi !== true) {
            // Email cocok, tetapi belum dipastikan milik akun ini lewat OAuth
            // saat daftar. Mengikat google_id ke email yang belum
            // terverifikasi membuka pengambilalihan akun.
            return $this->gagalGoogle('Email akun belum terverifikasi.');
        } else {
            try {
                // Update KONDISIONAL `whereNull('google_id')`: dua login
                // bersamaan tidak boleh saling menimpa; yang kalah
                // (0 baris terubah) ditolak. `google_id` tidak fillable.
                $terikat = Pengguna::query()
                    ->whereKey($penggunaEmail->getKey())
                    ->whereNull('google_id')
                    ->update(['google_id' => $googleId]);
            } catch (QueryException) {
                return $this->gagalGoogle('Akun Google ini sudah terikat ke akun lain.');
            }

            if ($terikat < 1) {
                return $this->gagalGoogle('Akun Google ini sudah terikat ke akun lain.');
            }

            $pengguna = $penggunaEmail->refresh();
        }

        if ($pengguna === null) {
            return $this->gagalGoogle('Tidak ada akun yang cocok dengan akun Google ini.');
        }

        $this->keluarkanGuardWarung($request);

        Auth::guard('pengguna')->login($pengguna);
        $request->session()->regenerate();

        return redirect()->route('landing.home');
    }

    /**
     * Kembali ke laman masuk pengguna dengan satu pesan galat.
     */
    private function gagalGoogle(string $pesan)
    {
        return redirect()
            ->route('pengguna.masuk')
            ->with('error', $pesan);
    }

    // ---------- Daftar lewat Google ----------

    /**
     * Arahkan pengguna ke persetujuan Google untuk intent DAFTAR.
     *
     * Pola sama dengan googleRedirect (stateless + state acak di session),
     * tetapi prefix state `daftar-pengguna:` agar TanganiVerifikasiGoogle
     * menyerahkan callback ke googleDaftarCallback, bukan ke jalur login.
     * Redirect URI tetap default (/auth/google/callback) yang sudah terdaftar.
     */
    public function googleDaftarRedirect()
    {
        if (blank(config('services.google.client_id')) || blank(config('services.google.client_secret'))) {
            return redirect()
                ->route('pengguna.daftar')
                ->with('error', 'Daftar dengan Google belum diaktifkan.');
        }

        $state = self::GOOGLE_DAFTAR_STATE_PREFIX.Str::random(32);
        session([self::GOOGLE_DAFTAR_STATE_SESSION => $state]);

        return Socialite::driver('google')
            ->stateless()
            ->with(['state' => $state])
            ->redirect();
    }

    /**
     * Callback Google untuk intent daftar.
     *
     * - State wajib cocok dengan session (hash_equals, sekali pakai).
     * - Email Google WAJIB terverifikasi.
     * - Bila email/google_id sudah terikat akun → login normal ke Home.
     * - Akun baru → simpan data Google di session lalu arahkan ke laman
     *   lengkapi-data `/daftar/lengkapi`.
     */
    public function googleDaftarCallback(Request $request)
    {
        $state = (string) $request->input('state', '');
        $stateSesi = (string) session(self::GOOGLE_DAFTAR_STATE_SESSION, '');
        session()->forget(self::GOOGLE_DAFTAR_STATE_SESSION);

        if (
            ! str_starts_with($state, self::GOOGLE_DAFTAR_STATE_PREFIX)
            || $stateSesi === ''
            || ! hash_equals($stateSesi, $state)
        ) {
            return $this->gagalDaftarGoogle('Sesi daftar Google tidak valid. Coba lagi dari laman daftar.');
        }

        if ($request->filled('error')) {
            return $this->gagalDaftarGoogle('Daftar dengan Google dibatalkan atau gagal. Coba lagi.');
        }

        try {
            $akunGoogle = Socialite::driver('google')
                ->stateless()
                ->user();
        } catch (\Throwable) {
            return $this->gagalDaftarGoogle('Gagal memverifikasi akun Google. Coba lagi.');
        }

        $dataGoogle = (array) $akunGoogle->getRaw();

        if (! TanganiVerifikasiGoogle::emailTerverifikasi($dataGoogle)) {
            return $this->gagalDaftarGoogle('Email Google belum terverifikasi. Gunakan akun Google yang sudah diverifikasi.');
        }

        $email = mb_strtolower(trim((string) $akunGoogle->getEmail()));
        $googleId = trim((string) $akunGoogle->getId());

        if ($email === '' || $googleId === '') {
            return $this->gagalDaftarGoogle('Akun Google tidak memberikan email. Coba akun lain.');
        }

        $penggunaGoogleId = Pengguna::query()->where('google_id', $googleId)->orderBy('id')->first();

        $kandidatEmail = Pengguna::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->orderBy('id')
            ->get();

        if ($kandidatEmail->count() > 1) {
            return $this->gagalDaftarGoogle('Data email akun ini ganda. Hubungi admin.');
        }

        $penggunaEmail = $kandidatEmail->first();

        if ($penggunaEmail !== null && mb_strtolower(trim((string) $penggunaEmail->email)) !== $email) {
            $penggunaEmail = null;
        }

        // Email/google_id sudah terikat akun → login normal, BUKAN error.
        if ($penggunaGoogleId !== null || $penggunaEmail !== null) {
            $pengguna = $penggunaGoogleId ?? $penggunaEmail;

            // Bila keduanya menunjuk akun berbeda, jangan diam-diam memilih.
            if ($penggunaGoogleId !== null && $penggunaEmail !== null
                && $penggunaEmail->getKey() !== $penggunaGoogleId->getKey()) {
                return $this->gagalDaftarGoogle('Akun Google ini sudah terikat ke akun lain.');
            }

            if ($pengguna->google_id === null) {
                try {
                    $terikat = Pengguna::query()
                        ->whereKey($pengguna->getKey())
                        ->whereNull('google_id')
                        ->update(['google_id' => $googleId]);
                } catch (QueryException) {
                    return $this->gagalDaftarGoogle('Akun Google ini sudah terikat ke akun lain.');
                }

                if ($terikat < 1) {
                    return $this->gagalDaftarGoogle('Akun Google ini sudah terikat ke akun lain.');
                }

                $pengguna = $pengguna->refresh();
            } elseif ($pengguna->google_id !== $googleId) {
                // Email cocok, tetapi akun itu sudah terikat ke akun Google
                // LAIN: jangan login-kan pemilik Google ini diam-diam.
                return $this->gagalDaftarGoogle('Email ini sudah terikat ke akun Google lain.');
            }

            $this->keluarkanGuardWarung($request);

            Auth::guard('pengguna')->login($pengguna);
            $request->session()->regenerate();

            return redirect()->route('landing.home');
        }

        // Akun baru: simpan data Google, minta lengkapi nama/telepon/sandi.
        Pengguna::tandaiDaftarGoogle([
            'email' => $email,
            'google_id' => $googleId,
            'nama' => trim((string) ($akunGoogle->getName() ?? '')),
        ]);

        return redirect()->route('pengguna.daftar.lengkapi');
    }

    /**
     * Laman lengkapi-data daftar Google (tamu + marker sesi wajib ada).
     */
    public function showLengkapi()
    {
        $data = Pengguna::daftarGoogle();

        if ($data === null) {
            return redirect()->route('pengguna.daftar');
        }

        return view('pengguna.lengkapi', [
            'email' => $data['email'],
            'nama' => $data['nama'],
        ]);
    }

    /**
     * Simpan akun baru dari data Google yang dilengkapi (telepon TANPA OTP).
     */
    public function lengkapi(Request $request)
    {
        $data = Pengguna::daftarGoogle();

        if ($data === null) {
            return redirect()
                ->route('pengguna.daftar')
                ->with('error', 'Sesi daftar Google sudah habis. Silakan mulai lagi.');
        }

        $valid = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'telepon' => ['required', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $nama = trim($valid['nama']);

        $e164 = Warung::normalisasiTelepon($valid['telepon']);

        if ($e164 === null) {
            throw ValidationException::withMessages([
                'telepon' => 'Nomor telepon tidak valid.',
            ]);
        }

        if (Pengguna::query()->where('telepon', $e164)->exists()) {
            throw ValidationException::withMessages([
                'telepon' => 'Nomor telepon sudah terdaftar.',
            ]);
        }

        // Email Google ini bisa saja sudah dipakai akun lain sejak marker
        // dibuat (mis. didaftarkan di tab lain). Tolak dengan jelas.
        if (Pengguna::query()->whereRaw('LOWER(email) = ?', [$data['email']])->exists()) {
            return redirect()
                ->route('pengguna.daftar')
                ->with('error', 'Email Google ini sudah dipakai akun lain. Silakan masuk.');
        }

        try {
            $pengguna = Pengguna::create([
                'nama' => $nama,
                'telepon' => $e164,
                'email' => $data['email'],
                'email_terverifikasi' => true,
                'password' => $valid['password'],
            ]);

            // google_id TIDAK fillable: ikat lewat forceFill setelah verifikasi.
            $pengguna->forceFill(['google_id' => $data['google_id']])->save();
        } catch (QueryException) {
            if (Pengguna::query()->where('telepon', $e164)->exists()) {
                throw ValidationException::withMessages([
                    'telepon' => 'Nomor telepon sudah terdaftar.',
                ]);
            }

            return redirect()
                ->route('pengguna.daftar')
                ->with('error', 'Gagal menyimpan akun. Silakan coba lagi.');
        }

        Pengguna::bersihkanDaftarGoogle();

        $this->keluarkanGuardWarung($request);

        Auth::guard('pengguna')->login($pengguna);
        $request->session()->regenerate();

        return redirect()
            ->route('landing.home')
            ->with('success', 'Akun berhasil didaftarkan.');
    }

    /**
     * Kembali ke laman daftar pengguna dengan satu pesan galat.
     */
    private function gagalDaftarGoogle(string $pesan)
    {
        return redirect()
            ->route('pengguna.daftar')
            ->with('error', $pesan);
    }

    // ---------- Keluar ----------

    /**
     * Keluar total: satu tombol membersihkan seluruh sesi akun (pengguna,
     * warung, dan web) sesuai keputusan pemilik.
     */
    public function keluar(Request $request)
    {
        foreach (['pengguna', 'warung', 'web'] as $namaGuard) {
            $guard = Auth::guard($namaGuard);

            if ($guard->check()) {
                $guard->logout();
            }
        }

        Pengguna::bersihkanVerifikasi();
        $request->session()->regenerate();

        return redirect()->route('landing.home');
    }

    /**
     * Keluarkan sesi guard `warung` yang mungkin masih nyangkut, lalu buang
     * cache `currentWarung()` pada request ini. Guard lain (web) dibiarkan.
     */
    private function keluarkanGuardWarung(Request $request): void
    {
        $guard = Auth::guard('warung');

        if ($guard->check()) {
            $guard->logout();
        }

        $request->attributes->remove('__warung_aktif');
    }
}
