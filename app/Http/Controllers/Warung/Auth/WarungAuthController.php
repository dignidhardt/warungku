<?php

namespace App\Http\Controllers\Warung\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\TanganiVerifikasiGoogle;
use App\Models\LoginLog;
use App\Models\Warung;
use App\Models\User;
use App\Services\OtpService;
use App\Services\SeedMasterWarung;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;

/**
 * Alur akun warung (S3a): masuk, daftar (OTP telepon + verifikasi email
 * Google), keluar, dan laman Login User Warung beserta panel log.
 *
 * Dipisah dari guard `web` (user admin/kasir/gudang): sesi warung hidup di
 * guard `warung`, jadi user tetap bisa memilih login setelah warungnya jelas.
 * Pencatatan `login_logs` TIDAK dilakukan di sini — ada listener event
 * `Login` yang berlaku untuk semua jalur login sukses.
 */
class WarungAuthController extends Controller
{
    // ---------- Laman 1: Masuk / Daftar Warung ----------

    public function showMasuk()
    {
        return view('warung.masuk');
    }

    /**
     * Login warung: NAMA + kata sandi. Nama tidak membedakan huruf
     * besar/kecil dan di-trim.
     */
    public function masuk(Request $request)
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string'],
        ]);

        $nama = trim($data['nama']);
        $kunci = 'warung-masuk:'.Str::lower($nama).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($kunci, 5)) {
            $detik = RateLimiter::availableIn($kunci);

            throw ValidationException::withMessages([
                'nama' => "Terlalu banyak percobaan. Coba lagi dalam {$detik} detik.",
            ]);
        }

        // Bandingkan tanpa membedakan kapitalisasi kolom, supaya "warung adi"
        // dan "Warung Adi" menemukan baris yang sama.
        $warung = Warung::query()
            ->whereRaw('LOWER(nama) = ?', [mb_strtolower($nama)])
            ->first();

        if ($warung === null || ! $warung->aktif || ! Hash::check($data['password'], $warung->password)) {
            RateLimiter::hit($kunci);

            throw ValidationException::withMessages([
                'nama' => 'Nama warung atau kata sandi salah.',
            ]);
        }

        RateLimiter::clear($kunci);

        // Admin/pegawai warung LAIN yang kebetulan masih login di guard `web`
        // tidak boleh ikut masuk ke panel warung ini. Keluarkan sesi web itu
        // (hanya guard web, bukan invalidate seluruh sesi) supaya izin panel
        // tidak tercampur. User platform (warung_id NULL) dibiarkan.
        $this->keluarkanSesiWebWarungLain($request, $warung);

        // Tanpa "remember": tabel warungs sengaja tidak punya kolom
        // remember_token (identitas tenant, bukan akun perangkat). Sesi
        // warung hidup selama sesi peramban berlangsung.
        Auth::guard('warung')->login($warung);
        $request->session()->regenerate();

        return redirect()->route('warung.user.login');
    }

    // ---------- Login warung lewat Google ----------

    /**
     * Prefix state OAuth login warung. Dipakai untuk mengikat callback ke
     * browser yang membuka popup (anti-CSRF): state acak disimpan di session
     * lalu dibandingkan dengan hash_equals di callback.
     *
     * `public` karena TanganiVerifikasiGoogle memakainya untuk mengenali
     * callback bersama yang harus diserahkan ke method ini.
     */
    public const GOOGLE_STATE_PREFIX = 'login-warung:';

    private const GOOGLE_STATE_SESSION = 'warung_google_login_state';

    /**
     * Arahkan pengguna ke halaman persetujuan Google.
     *
     * Memakai Socialite `stateless()` dengan `state` acak berawalan
     * GOOGLE_STATE_PREFIX, pola yang sama dengan TanganiVerifikasiGoogle agar
     * callback bisa dicocokkan ke sesi browser ini.
     *
     * Redirect URI TIDAK ditimpa: Socialite memakai `services.google.redirect`
     * (default /auth/google/callback) yang sudah terdaftar di Google Console.
     * Rute callback bersama itu yang mengarahkan balik ke method ini lewat
     * middleware TanganiVerifikasiGoogle (prefix state `login-warung:`).
     */
    public function googleRedirect()
    {
        if (blank(config('services.google.client_id')) || blank(config('services.google.client_secret'))) {
            return redirect()
                ->route('warung.masuk')
                ->with('error', 'Login dengan Google belum diaktifkan. Hubungi admin warung.');
        }

        $state = self::GOOGLE_STATE_PREFIX.Str::random(32);
        session([self::GOOGLE_STATE_SESSION => $state]);

        return Socialite::driver('google')
            ->stateless()
            ->with(['state' => $state])
            ->redirect();
    }

    /**
     * Kembali dari Google: cocokkan warung, ikat google_id, lalu masuk.
     *
     * Dipanggil dari callback bersama `/auth/google/callback` lewat
     * TanganiVerifikasiGoogle yang mengenali state berawalan `login-warung:`.
     * Email Google WAJIB terverifikasi. SUKSES redirect ke laman Login User
     * Warung (sesuai permintaan pemilik), TIDAK langsung masuk aplikasi.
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
            return $this->gagalGoogle('Sesi login Google tidak valid. Coba lagi dari laman masuk warung.');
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

        // warungs tidak punya global scope tenant (itu tabel tenant itu
        // sendiri), jadi pencarian langsung cukup. `google_id` unik: ini
        // hanya melindungi dari data yang sudah terlanjur kembar.
        $warungGoogleId = Warung::query()->where('google_id', $googleId)->orderBy('id')->first();

        // Email warung bisa tersimpan dengan kapitalisasi lama, jadi cari
        // tanpa membedakan huruf besar/kecil lalu pastikan lagi dari sisi PHP.
        // orderBy('id'): pilihan deterministik bila baris kembar (legacy).
        $kandidatEmail = Warung::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->orderBy('id')
            ->get();

        // >1 kecocokan mustahil pasca unique index warungs.email, tetapi data
        // lama bisa idempoten: tanpa kepastian, tolak daripada memilih acak.
        if ($kandidatEmail->count() > 1) {
            return $this->gagalGoogle('Data email warung ini ganda. Hubungi admin warung.');
        }

        $warungEmail = $kandidatEmail->first();

        if ($warungEmail !== null && mb_strtolower(trim((string) $warungEmail->email)) !== $email) {
            $warungEmail = null;
        }

        if ($warungGoogleId !== null) {
            // Akun Google sudah terikat ke satu warung. Kalau email Google
            // justru menunjuk warung LAIN, jangan diam-diam memilih salah
            // satu — pemilik perlu menghubungi admin.
            if ($warungEmail !== null && $warungEmail->getKey() !== $warungGoogleId->getKey()) {
                return $this->gagalGoogle('Akun Google ini sudah terikat ke warung lain.');
            }

            $warung = $warungGoogleId;
        } elseif ($warungEmail === null || ! $warungEmail->aktif) {
            $warung = null;
        } elseif ($warungEmail->google_id !== null) {
            // Email cocok, tetapi warung itu sudah terikat ke akun Google
            // LAIN: jangan timpa ikatan lama.
            $warung = null;
        } elseif ($warungEmail->email_terverifikasi !== true) {
            // Email cocok, tetapi belum dipastikan milik warung ini lewat
            // OAuth saat daftar. Mengikat google_id ke email yang belum
            // terverifikasi membuka pengambilalihan akun warung.
            return $this->gagalGoogle('Email warung belum terverifikasi.');
        } else {
            try {
                // Update KONDISIONAL `whereNull('google_id')`: dua login
                // bersamaan tidak boleh saling menimpa; yang kalah
                // (0 baris terubah) ditolak. `google_id` tidak fillable.
                $terikat = Warung::query()
                    ->whereKey($warungEmail->getKey())
                    ->whereNull('google_id')
                    ->update(['google_id' => $googleId]);
            } catch (QueryException) {
                return $this->gagalGoogle('Akun Google ini sudah terikat ke warung lain.');
            }

            if ($terikat < 1) {
                return $this->gagalGoogle('Akun Google ini sudah terikat ke warung lain.');
            }

            $warung = $warungEmail->refresh();
        }

        if ($warung === null || ! $warung->aktif) {
            return $this->gagalGoogle('Tidak ada warung yang cocok dengan akun Google ini.');
        }

        // Samakan dengan masuk(): sesi web warung LAIN dibersihkan supaya izin
        // panel tidak tercampur. User platform (warung_id NULL) dibiarkan.
        $this->keluarkanSesiWebWarungLain($request, $warung);

        Auth::guard('warung')->login($warung);
        $request->session()->regenerate();

        return redirect()->route('warung.user.login');
    }

    /**
     * Kembali ke laman masuk warung dengan satu pesan galat.
     */
    private function gagalGoogle(string $pesan)
    {
        return redirect()
            ->route('warung.masuk')
            ->with('error', $pesan);
    }

    public function showDaftar()
    {
        return view('warung.daftar', [
            'teleponTerverifikasi' => Warung::teleponTerverifikasi(),
            'emailTerverifikasi' => Warung::emailTerverifikasi(),
        ]);
    }

    /**
     * Simpan warung baru. Telepon WAJIB sudah lolos OTP pada session; email
     * (opsional) WAJIB sama dengan yang diverifikasi lewat popup Google.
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

        // Unik tanpa membedakan kapitalisasi: "Warung Adi" = "warung adi".
        $namaDipakai = Warung::query()
            ->whereRaw('LOWER(nama) = ?', [mb_strtolower($nama)])
            ->exists();

        if ($namaDipakai) {
            throw ValidationException::withMessages([
                'nama' => 'Nama warung sudah dipakai.',
            ]);
        }

        $e164 = Warung::normalisasiTelepon($data['telepon']);

        if ($e164 === null) {
            throw ValidationException::withMessages([
                'telepon' => 'Nomor telepon tidak valid.',
            ]);
        }

        $teleponTerverifikasi = Warung::teleponTerverifikasi();

        if ($teleponTerverifikasi === null || $teleponTerverifikasi !== $e164) {
            throw ValidationException::withMessages([
                'telepon' => 'Nomor telepon belum diverifikasi lewat OTP.',
            ]);
        }

        if (Warung::query()->where('telepon', $e164)->exists()) {
            throw ValidationException::withMessages([
                'telepon' => 'Nomor telepon sudah terdaftar.',
            ]);
        }

        $email = null;

        if (isset($data['email']) && $data['email'] !== null && trim((string) $data['email']) !== '') {
            $email = mb_strtolower(trim((string) $data['email']));
            $emailTerverifikasi = Warung::emailTerverifikasi();

            if ($emailTerverifikasi === null) {
                throw ValidationException::withMessages([
                    'email' => 'Email belum diverifikasi lewat Google.',
                ]);
            }

            if ($emailTerverifikasi !== $email) {
                throw ValidationException::withMessages([
                    'email' => 'Email tidak sama dengan yang diverifikasi lewat Google.',
                ]);
            }

            // Satu email hanya boleh dipakai satu warung (login Google
            // mencari warung lewat email). Dicek SETELAH verifikasi Google:
            // penyerang tanpa OTP tidak bisa memakainya sebagai oracle
            // keberadaan email. Indeks unik `warungs.email` menutup race.
            if (Warung::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
                throw ValidationException::withMessages([
                    'email' => 'Email sudah dipakai warung lain.',
                ]);
            }
        }

        // Cek duplikat di atas rawan race: dua pendaftaran serentak bisa lolos
        // pengecekan lalu bertabrakan di unique index. Tangkap itu dan
        // kembalikan sebagai pesan validasi, bukan 500.
        try {
            $warung = Warung::create([
                'nama' => $nama,
                'telepon' => $e164,
                'email' => $email,
                'email_terverifikasi' => $email !== null,
                'password' => $data['password'],
                'aktif' => true,
            ]);
        } catch (QueryException) {
            // Indeks unik mana yang menangkap: email bisa kalah balapan
            // walau sudah dicek di atas, jadi pesannya dibedakan supaya
            // pengguna tahu kolom mana yang perlu diubah.
            if ($email !== null && Warung::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
                throw ValidationException::withMessages([
                    'email' => 'Email sudah dipakai warung lain.',
                ]);
            }

            throw ValidationException::withMessages([
                'nama' => 'Nama/telepon sudah dipakai.',
            ]);
        }

        // Warung baru belum punya master data (satuan, kategori keuangan,
        // metode bayar). Seed bawaan supaya form produk & QRIS langsung bisa
        // dipakai — dilakukan sebelum login agar `warung_id` eksplisit.
        app(SeedMasterWarung::class)->untuk($warung);

        // Akun admin pertama warung: username dari nama warung (slug, dijamin
        // unik), email warung bila ada, password sama dengan akun warung.
        // Tanpa ini, warung baru tidak punya satu pun user — laman login user
        // bengong (ditemukan E2E 29 Nov).
        $username = $this->usernameAdminPertama($nama);

        try {
            User::create([
                'name' => $nama,
                'username' => $username,
                // kolom email NOT NULL + unique: warung tanpa email dapat
                // placeholder internal yang pasti unik (username-nya unik).
                'email' => $email ?? $username.'@warung.local',
                'password' => $data['password'],
                'role' => 'admin',
                'warung_id' => $warung->id,
            ]);
        } catch (QueryException $e) {
            // Warung sudah dibuat — jangan gagalkan pendaftaran karena nama
            // user bentrok; admin bisa dibuat manual dari panel karyawan.
            Log::warning('Buat admin pertama gagal: '.$e->getMessage());
        }

        // Penanda verifikasi sekali pakai: jangan sampai dipakai ulang untuk
        // pendaftaran berikutnya dalam sesi yang sama.
        Warung::bersihkanVerifikasi();

        // Sesi web warung LAIN tidak boleh menumpang ke panel warung baru.
        $this->keluarkanSesiWebWarungLain($request, $warung);

        Auth::guard('warung')->login($warung);
        $request->session()->regenerate();

        return redirect()
            ->route('warung.user.login')
            ->with('success', 'Warung berhasil didaftarkan.')
            ->with('username_admin_pertama', $username);
    }

    /**
     * Username admin pertama: slug nama warung, diberi akhiran bila bentrok.
     */
    private function usernameAdminPertama(string $nama): string
    {
        $dasar = Str::slug($nama, '-') ?: 'warung';
        $dasar = substr($dasar, 0, 40);
        $username = $dasar;
        $i = 2;

        while (User::withoutGlobalScope('warung')->where('username', $username)->exists()) {
            $username = $dasar.'-'.$i++;
        }

        return $username;
    }

    /**
     * Logout warung. Hanya guard `warung` yang dikeluarkan; sesi user (guard
     * web) dibiarkan supaya admin yang sedang bekerja tidak ikut terlempar.
     *
     * Penanda verifikasi daftar ikut dibersihkan agar tidak "mengendap" di
     * session setelah keluar.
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
            Warung::tandaiTeleponTerverifikasi($e164);
        }

        return response()->json([
            'success' => $sah,
            'message' => $sah
                ? 'Nomor berhasil diverifikasi.'
                : 'Kode verifikasi salah atau sudah kedaluwarsa.',
        ], $sah ? 200 : 422);
    }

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
}
