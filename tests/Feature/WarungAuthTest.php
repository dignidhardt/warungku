<?php

namespace Tests\Feature;

use App\Models\LoginLog;
use App\Models\User;
use App\Models\Warung;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use Tests\TestCase;

/**
 * S3a — fondasi multi-tenant: daftar/login warung, laman login user + panel
 * log, backfill user, dan popup verifikasi email Google.
 *
 * OTP diuji lewat jalur HTTP sungguhan dengan Http::fake (tidak ada request
 * keluar); kode OTP ditangkap dari isi pesan Fonnte seperti OtpTest.
 */
class WarungAuthTest extends TestCase
{
    use RefreshDatabase;

    private mixed $tokenAsli = null;

    protected function setUp(): void
    {
        parent::setUp();

        // Simpan token asli lalu kosongkan: mayoritas test berada di mode dev
        // tanpa jaringan. Test yang butuh menangkap OTP menyetel token sendiri.
        $this->tokenAsli = config('services.fonnte.token');
        config(['services.fonnte.token' => null]);
    }

    protected function tearDown(): void
    {
        config(['services.fonnte.token' => $this->tokenAsli]);

        parent::tearDown();
    }

    // ---------- Helpers ----------

    /**
     * Http::fake yang menangkap OTP 6 digit dari pesan Fonnte.
     */
    private function fakeFonnte(?string &$otpTertangkap = null): void
    {
        Http::fake(function ($request) use (&$otpTertangkap) {
            $data = $request->data();

            if (empty($data['target'])) {
                parse_str($request->body(), $data);
            }

            $pesan = (string) ($data['message'] ?? '');

            if (preg_match('/Kode verifikasi Warungku: (\d{6})/', $pesan, $m) === 1) {
                $otpTertangkap = $m[1];
            }

            return Http::response(['status' => true]);
        });
    }

    /**
     * Tandai session seolah nomor/email sudah terverifikasi (5 menit).
     * Kunci session sengaja literal karena konstanta di Warung bersifat
     * privat; bila nama kunci berubah, test ini ikut gagal (cek yang benar).
     */
    private function withVerifikasi(array $extra = []): static
    {
        return $this->withSession(array_merge([
            'warung.verifikasi.telepon' => '6281234567890',
            'warung.verifikasi.telepon_at' => now()->getTimestamp(),
            'warung.verifikasi.email' => 'warung@contoh.com',
            'warung.verifikasi.email_at' => now()->getTimestamp(),
        ], $extra));
    }

    private function buatWarung(array $atribut = []): Warung
    {
        return Warung::create(array_merge([
            'nama' => 'Warung Adi',
            'telepon' => '6281111111111',
            'email' => null,
            'password' => 'rahasia123',
            'aktif' => true,
        ], $atribut));
    }

    /**
     * Pasang Socialite tiruan. Driver dibuat sebagai kelas nyata yang
     * mengimplementasikan kontrak `Provider` DAN menyediakan `stateless()` /
     * `with()` — dua method itu dipakai alur verifikasi tetapi TIDAK ada di
     * kontrak, jadi tidak bisa di-mock lewat `Mockery::mock(Provider::class)`.
     */
    private function tiruSocialite(?object $akun): void
    {
        $driver = new class($akun) implements Provider
        {
            public function __construct(private ?object $akun) {}

            public function redirect()
            {
                return redirect('https://accounts.google.com/o/oauth2/auth');
            }

            public function user()
            {
                return $this->akun;
            }

            public function stateless(): static
            {
                return $this;
            }

            /** @param array<string, mixed> $parameters */
            public function with(array $parameters): static
            {
                return $this;
            }
        };

        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);
    }

    private function akunGoogle(string $email, ?string $id = 'g-1', bool $terverifikasi = true): object
    {
        $akun = Mockery::mock();
        $akun->shouldReceive('getId')->andReturn($id);
        $akun->shouldReceive('getEmail')->andReturn($email);
        $akun->shouldReceive('getRaw')->andReturn(['verified_email' => $terverifikasi]);

        return $akun;
    }

    // ---------- Daftar: alur OTP penuh ----------

    public function test_daftar_sukses_lewat_alur_otp_lalu_login_warung(): void
    {
        config(['services.fonnte.token' => 'token-uji']);
        $otp = null;
        $this->fakeFonnte($otp);

        // 1) Kirim OTP lewat rute yang ada (konteks dipaksa server).
        $this->postJson('/otp/kirim', ['telepon' => '0812 3456 7890'])
            ->assertOk()
            ->assertJson(['success' => true]);
        $this->assertNotNull($otp);

        // 2) Periksa OTP: menandai nomor terverifikasi di session. Kode
        //    dikirim di request yang SAMA dengan session yang di-assert.
        $periksa = $this->postJson('/warung/otp/periksa', [
            'telepon' => '0812 3456 7890',
            'kode' => $otp,
        ])->assertOk()->assertJson(['success' => true]);

        $periksa->assertSessionHas('warung.verifikasi.telepon', '6281234567890');

        // 3) Daftar. Penanda verifikasi ditempel eksplisit di request ini
        //    supaya test tidak bergantung pada detail persistensi session
        //    antar-request milik test client.
        $this->withSession([
            'warung.verifikasi.telepon' => '6281234567890',
            'warung.verifikasi.telepon_at' => now()->getTimestamp(),
        ])->post('/warung/daftar', [
            'nama' => 'Warung Baru',
            'telepon' => '0812 3456 7890',
            'email' => '',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertRedirect(route('warung.user.login'));

        $warung = Warung::query()->where('nama', 'Warung Baru')->first();
        $this->assertNotNull($warung);
        $this->assertSame('6281234567890', $warung->telepon, 'Telepon harus disimpan E.164.');
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('rahasia123', $warung->password));

        // Login warung otomatis + baris log role 'warung'.
        $this->assertAuthenticatedAs($warung, 'warung');
        $this->assertTrue(
            LoginLog::query()->where('warung_id', $warung->id)->where('role', 'warung')->exists()
        );
    }

    public function test_periksa_otp_salah_tidak_menandai_telepon(): void
    {
        config(['services.fonnte.token' => 'token-uji']);
        $otp = null;
        $this->fakeFonnte($otp);

        $this->postJson('/otp/kirim', ['telepon' => '081234567890'])->assertOk();
        $this->assertNotNull($otp);

        $salah = $otp === '000000' ? '111111' : '000000';

        $response = $this->postJson('/warung/otp/periksa', [
            'telepon' => '081234567890',
            'kode' => $salah,
        ])->assertStatus(422)->assertJson(['success' => false]);

        $response->assertSessionMissing('warung.verifikasi.telepon');
    }

    public function test_daftar_ditolak_bila_telepon_belum_terverifikasi(): void
    {
        $this->post('/warung/daftar', [
            'nama' => 'Warung Tanpa Verif',
            'telepon' => '081234567890',
            'email' => '',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertSessionHasErrors('telepon');

        $this->assertDatabaseMissing('warungs', ['nama' => 'Warung Tanpa Verif']);
    }

    public function test_daftar_ditolak_bila_nama_duplikat(): void
    {
        $this->buatWarung(['nama' => 'Warung Kembar']);

        $this->withVerifikasi()
            ->post('/warung/daftar', [
                'nama' => '  warung kembar  ', // beda kapitalisasi/spasi
                'telepon' => '081234567890',
                'email' => '',
                'password' => 'rahasia123',
                'password_confirmation' => 'rahasia123',
            ])->assertSessionHasErrors('nama');

        $this->assertSame(1, Warung::query()->whereRaw('LOWER(nama) = ?', ['warung kembar'])->count());
    }

    public function test_daftar_ditolak_bila_email_beda_dari_yang_terverifikasi(): void
    {
        $this->withVerifikasi(['warung.verifikasi.email' => 'benar@contoh.com'])
            ->post('/warung/daftar', [
                'nama' => 'Warung Email Beda',
                'telepon' => '081234567890',
                'email' => 'lain@contoh.com',
                'password' => 'rahasia123',
                'password_confirmation' => 'rahasia123',
            ])->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('warungs', ['nama' => 'Warung Email Beda']);
    }

    public function test_daftar_dengan_email_terverifikasi_sama_berhasil_dan_menandai_verifikasi(): void
    {
        $this->withVerifikasi(['warung.verifikasi.email' => 'warung@contoh.com'])
            ->post('/warung/daftar', [
                'nama' => 'Warung Email Sama',
                'telepon' => '081234567890',
                'email' => 'Warung@Contoh.com', // kapitalisasi diabaikan
                'password' => 'rahasia123',
                'password_confirmation' => 'rahasia123',
            ])->assertRedirect(route('warung.user.login'));

        $warung = Warung::query()->where('nama', 'Warung Email Sama')->firstOrFail();
        $this->assertSame('warung@contoh.com', $warung->email);
        $this->assertTrue($warung->email_terverifikasi);
    }

    public function test_daftar_menolak_password_kurang_dari_delapan(): void
    {
        $this->withVerifikasi()
            ->post('/warung/daftar', [
                'nama' => 'Warung Pendek',
                'telepon' => '081234567890',
                'email' => '',
                'password' => 'pendek',
                'password_confirmation' => 'pendek',
            ])->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('warungs', ['nama' => 'Warung Pendek']);
    }

    public function test_flag_verifikasi_dibersihkan_setelah_daftar_sukses(): void
    {
        // Daftar pertama sukses memakai penanda verifikasi yang ada.
        $this->withVerifikasi()
            ->post('/warung/daftar', [
                'nama' => 'Warung Pertama',
                'telepon' => '081234567890',
                'email' => '',
                'password' => 'rahasia123',
                'password_confirmation' => 'rahasia123',
            ])->assertRedirect(route('warung.user.login'))
            ->assertSessionMissing([
                'warung.verifikasi.telepon',
                'warung.verifikasi.telepon_at',
                'warung.verifikasi.email',
                'warung.verifikasi.email_at',
            ]);

        // Keluar dulu: daftar sukses tadi ikut login-kan warung, dan rute
        // daftar dijaga RedirectIfWarung. Setelah keluar, replay diuji sebagai
        // tamu — penanda verifikasi tetap sudah hilang.
        $this->post('/warung/keluar')->assertRedirect(route('warung.masuk'));

        // Replay: mendaftar lagi tanpa verifikasi baru harus DITOLAK, karena
        // penanda sekali pakai sudah dibersihkan (bukan dipakai ulang).
        $this->post('/warung/daftar', [
            'nama' => 'Warung Kedua',
            'telepon' => '081234567891',
            'email' => '',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertSessionHasErrors('telepon');

        $this->assertDatabaseMissing('warungs', ['nama' => 'Warung Kedua']);
    }

    public function test_daftar_menyemai_master_data_bawaan_untuk_warung_baru(): void
    {
        $this->withVerifikasi()
            ->post('/warung/daftar', [
                'nama' => 'Warung Bersemi',
                'telepon' => '081234567890',
                'email' => '',
                'password' => 'rahasia123',
                'password_confirmation' => 'rahasia123',
            ])->assertRedirect(route('warung.user.login'));

        $warung = Warung::query()->where('nama', 'Warung Bersemi')->firstOrFail();

        // Dropdown satuan tidak kosong.
        $this->assertTrue(
            \App\Models\Satuan::withoutGlobalScope('warung')
                ->where('warung_id', $warung->id)
                ->whereIn('nama', ['Pcs', 'Buah', 'Paket'])
                ->count() === 3,
            'Satuan dasar bawaan harus tersedia.'
        );

        $this->assertTrue(
            \App\Models\SatuanKemasan::withoutGlobalScope('warung')
                ->where('warung_id', $warung->id)
                ->whereIn('nama', ['Karton', 'Pak'])
                ->count() === 2,
            'Satuan kemasan bawaan harus tersedia.'
        );

        // Kategori keuangan: pemasukan & pengeluaran tidak kosong.
        $this->assertTrue(
            \App\Models\KategoriPemasukan::withoutGlobalScope('warung')
                ->where('warung_id', $warung->id)
                ->exists()
        );
        $this->assertTrue(
            \App\Models\KategoriPengeluaran::withoutGlobalScope('warung')
                ->where('warung_id', $warung->id)
                ->where('nama', 'Prive')
                ->where('adalah_prive', true)
                ->exists(),
            'Kategori Prive harus ditandai prive.'
        );

        // QRIS default aktif & terkunci; Tunai aktif; Transfer/Debit nonaktif.
        $qris = \App\Models\MetodeBayar::withoutGlobalScope('warung')
            ->where('warung_id', $warung->id)
            ->where('kode', 'qris')
            ->first();

        $this->assertNotNull($qris, 'Metode QRIS default wajib ada agar draft QRIS tidak 422.');
        $this->assertTrue($qris->aktif);
        $this->assertTrue($qris->is_default);

        $this->assertTrue(
            \App\Models\MetodeBayar::withoutGlobalScope('warung')
                ->where('warung_id', $warung->id)
                ->where('kode', 'tunai')
                ->where('aktif', true)
                ->exists()
        );

        foreach (['transfer', 'debit'] as $kode) {
            $this->assertFalse(
                (bool) \App\Models\MetodeBayar::withoutGlobalScope('warung')
                    ->where('warung_id', $warung->id)
                    ->where('kode', $kode)
                    ->value('aktif'),
                "Metode {$kode} harus non-aktif."
            );
        }
    }

    // ---------- Login warung ----------

    public function test_login_warung_benar_membuat_baris_log_role_warung(): void
    {
        $warung = $this->buatWarung();

        $this->post('/warung/masuk', [
            'nama' => '  warung adi ', // trim + tanpa beda kapitalisasi
            'password' => 'rahasia123',
        ])->assertRedirect(route('warung.user.login'));

        $this->assertAuthenticatedAs($warung, 'warung');

        $log = LoginLog::query()->where('warung_id', $warung->id)->first();
        $this->assertNotNull($log);
        $this->assertSame('warung', $log->role);
        $this->assertNull($log->user_id);
        $this->assertSame('127.0.0.1', $log->ip);
    }

    public function test_login_warung_salah_gagal_rapi_tanpa_login(): void
    {
        $this->buatWarung();

        $this->post('/warung/masuk', [
            'nama' => 'Warung Adi',
            'password' => 'salah-total',
        ])->assertSessionHasErrors('nama');

        $this->assertGuest('warung');
    }

    public function test_login_warung_tidak_ikut_login_guard_web(): void
    {
        $this->buatWarung();

        $this->post('/warung/masuk', [
            'nama' => 'Warung Adi',
            'password' => 'rahasia123',
        ])->assertRedirect(route('warung.user.login'));

        // Guard terpisah: sukses di `warung` tidak boleh mengisi sesi `web`.
        $this->assertAuthenticated('warung');
        $this->assertGuest('web');
    }

    public function test_login_user_biasa_tidak_ikut_login_guard_warung(): void
    {
        $warung = $this->buatWarung();
        $user = User::factory()->create(['warung_id' => $warung->id]);

        $this->post('/login', [
            'identifier' => $user->username,
            'password' => 'password',
        ])->assertRedirect(route('home'));

        // Sisi sebaliknya: login /login (guard web) tidak menyentuh `warung`.
        $this->assertAuthenticated('web');
        $this->assertGuest('warung');
        $this->assertDatabaseHas('login_logs', ['user_id' => $user->id, 'role' => $user->role]);
    }

    public function test_warung_nonaktif_tidak_bisa_login(): void
    {
        $this->buatWarung(['aktif' => false]);

        $this->post('/warung/masuk', [
            'nama' => 'Warung Adi',
            'password' => 'rahasia123',
        ])->assertSessionHasErrors('nama');

        $this->assertGuest('warung');
    }

    public function test_warung_yang_sudah_login_diarahkan_ke_laman_user(): void
    {
        $warung = $this->buatWarung();

        $this->actingAs($warung, 'warung')
            ->get('/warung/masuk')
            ->assertRedirect(route('warung.user.login'));
    }

    // ---------- Laman 2: Login User Warung + panel log ----------

    public function test_laman_user_tanpa_sesi_warung_diarahkan_ke_masuk(): void
    {
        $this->get('/warung/user/login')
            ->assertRedirect(route('warung.masuk'));
    }

    public function test_panel_log_menampilkan_sepuluh_terbaru(): void
    {
        $warung = $this->buatWarung();

        for ($i = 0; $i < 12; $i++) {
            LoginLog::create([
                'warung_id' => $warung->id,
                'user_id' => null,
                'role' => 'warung',
                'ip' => '10.0.0.'.$i,
                'user_agent' => 'uji',
                'logged_in_at' => now()->subMinutes(12 - $i),
            ]);
        }

        $response = $this->actingAs($warung, 'warung')->get('/warung/user/login');
        $response->assertOk();

        $logs = $response->viewData('logs');
        $this->assertCount(10, $logs, 'Hanya 10 log terbaru yang ditampilkan.');
        // Yang terbaru (i=11) harus paling atas.
        $this->assertSame('10.0.0.11', $logs->first()->ip);
    }

    public function test_login_user_sukses_mencatat_log_dengan_role_dan_ip(): void
    {
        $warung = $this->buatWarung();

        $user = User::factory()->create([
            'username' => 'kasir1',
            'role' => User::ROLE_KASIR,
            'warung_id' => $warung->id,
        ]);

        $this->actingAs($warung, 'warung')
            ->post('/warung/user/login', [
                'identifier' => 'kasir1',
                'password' => 'password',
            ])->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user, 'web');

        $log = LoginLog::query()
            ->where('warung_id', $warung->id)
            ->where('user_id', $user->id)
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('kasir', $log->role);
        $this->assertSame('127.0.0.1', $log->ip);
    }

    public function test_login_user_salah_gagal_rapi(): void
    {
        $warung = $this->buatWarung();

        $this->actingAs($warung, 'warung')
            ->post('/warung/user/login', [
                'identifier' => 'tidakada',
                'password' => 'salah',
            ])->assertSessionHasErrors('identifier');

        $this->assertGuest('web');
    }

    public function test_login_user_sukses_tidak_mengeluarkan_guard_warung(): void
    {
        $warung = $this->buatWarung();

        User::factory()->create([
            'username' => 'kasir-isolasi',
            'role' => User::ROLE_KASIR,
            'warung_id' => $warung->id,
        ]);

        $this->actingAs($warung, 'warung')
            ->post('/warung/user/login', [
                'identifier' => 'kasir-isolasi',
                'password' => 'password',
            ])->assertRedirect(route('home'));

        // Sesi warung tetap hidup; guard web terisi user.
        $this->assertAuthenticated('warung');
        $this->assertAuthenticated('web');
    }

    public function test_user_warung_lain_ditolak_login_dari_panel_warung_ini(): void
    {
        $warungA = $this->buatWarung(['nama' => 'Warung A', 'telepon' => '6281111111111']);
        $warungB = $this->buatWarung(['nama' => 'Warung B', 'telepon' => '6282222222222']);

        User::factory()->create([
            'username' => 'kasirB',
            'role' => User::ROLE_KASIR,
            'warung_id' => $warungB->id,
        ]);

        // User milik warung B mencoba masuk lewat panel warung A.
        $this->actingAs($warungA, 'warung')
            ->post('/warung/user/login', [
                'identifier' => 'kasirB',
                'password' => 'password',
            ])->assertSessionHasErrors('identifier');

        $this->assertGuest('web');

        // Tidak ada baris log palsu untuk tenant A maupun B.
        $this->assertSame(0, LoginLog::query()->count());
    }

    public function test_login_warung_dibatasi_throttle_per_ip(): void
    {
        // throttle:30,1 per (prefix|IP). Percobaan ke-31 dalam semenit → 429.
        // Nama warung sengaja berbeda tiap kali supaya kuota per-akun 5/menit
        // di controller tidak ikut campur; yang diuji murni throttle per-IP.
        for ($i = 0; $i < 30; $i++) {
            $this->post('/warung/masuk', [
                'nama' => 'Warung Tidak Ada '.$i,
                'password' => 'apa-saja',
            ])->assertStatus(302); // validasi lolos, login gagal wajar (redirect balik)
        }

        $this->post('/warung/masuk', [
            'nama' => 'Warung Tidak Ada 30',
            'password' => 'apa-saja',
        ])->assertStatus(429);
    }

    // ---------- Backfill ----------

    public function test_user_lama_mendapat_warung_id_melalui_backfill(): void
    {
        $warungDev = Warung::query()->where('nama', 'Warung Dev')->first();
        $this->assertNotNull($warungDev, 'Migrasi harus membuat Warung Dev.');

        // User yang dibuat SETELAH migrasi (mis. akun manual) belum tentu
        // punya warung; jalankan ulang up() untuk menguji backfill yang
        // idempoten sekaligus memastikan Warung Dev tidak terduplikasi.
        $tanpa = User::factory()->count(3)->create(['warung_id' => null]);

        $migrasi = require database_path('migrations/2026_11_29_000005_add_warung_id_to_users_table.php');
        $migrasi->up();

        foreach ($tanpa as $u) {
            $this->assertSame($warungDev->id, (int) $u->fresh()->warung_id);
        }

        $this->assertSame(1, DB::table('warungs')->where('nama', 'Warung Dev')->count());
    }

    // ---------- Popup verifikasi email Google ----------

    public function test_callback_verifikasi_menyimpan_email_dan_tidak_login(): void
    {
        $this->tiruSocialite($this->akunGoogle('verif@contoh.com'));

        // State acak disimpan di session saat popup dibuka; callback harus
        // membawa state yang sama persis (ikatan ke browser ini).
        $state = 'verifikasi-daftar:'.str_repeat('a', 32);

        $response = $this->withSession(['google_verifikasi_state' => $state])
            ->get('/auth/google/callback?state='.urlencode($state));

        $response->assertOk();
        $response->assertSessionHas('warung.verifikasi.email', 'verif@contoh.com');

        // State sekali pakai: dihapus setelah dipakai.
        $response->assertSessionMissing('google_verifikasi_state');

        // JANGAN login siapa pun: ini murni verifikasi email.
        $this->assertGuest('web');
        $this->assertGuest('warung');
    }

    public function test_callback_verifikasi_email_belum_terverifikasi_tidak_menyimpan_email(): void
    {
        $this->tiruSocialite($this->akunGoogle('noverif@contoh.com', terverifikasi: false));

        $state = 'verifikasi-daftar:'.str_repeat('b', 32);

        $this->withSession(['google_verifikasi_state' => $state])
            ->get('/auth/google/callback?state='.urlencode($state))
            ->assertOk();

        $this->assertNull(session('warung.verifikasi.email'));
        $this->assertGuest('web');
    }

    public function test_callback_verifikasi_ditolak_bila_state_tidak_cocok_session(): void
    {
        // Simulasi penanaman lintas browser: penyerang memegang state/code
        // valid miliknya, tetapi browser korban TIDAK punya state itu di
        // session-nya. Email tidak boleh masuk ke session korban.
        $this->tiruSocialite($this->akunGoogle('penyerang@contoh.com'));

        $stateSerang = 'verifikasi-daftar:'.str_repeat('c', 32);

        $this->get('/auth/google/callback?state='.urlencode($stateSerang))->assertOk();

        $this->assertNull(session('warung.verifikasi.email'));
        $this->assertGuest('web');
        $this->assertGuest('warung');
    }

    public function test_callback_login_biasa_tetap_menangani_login_tanpa_parameter_verifikasi(): void
    {
        // Tanpa state verifikasi, middleware harus meneruskan ke controller
        // login: email terdaftar + login web seperti biasa.
        $user = User::factory()->create([
            'email' => 'budi@warung.test',
            'warung_id' => null,
        ]);

        $this->tiruSocialite($this->akunGoogle('budi@warung.test', 'g-login'));

        $this->get('/auth/google/callback')->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user, 'web');
    }
}
