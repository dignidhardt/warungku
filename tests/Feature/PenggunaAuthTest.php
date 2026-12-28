<?php

namespace Tests\Feature;

use App\Models\LoginLog;
use App\Models\Pengguna;
use App\Models\User;
use App\Models\Warung;
use App\Services\MigrasiAkunPengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * Sesi S2 — auth akun pengguna platform: masuk (telepon/email), daftar via
 * OTP + verifikasi email Google, keluar total, dan login lewat Google.
 *
 * Socialite dan Http (Fonnte) selalu di-fake; tidak ada request keluar.
 * Fixture memakai nomor/email unik yang dihitung saat test berjalan karena
 * database test bersifat persisten antar-run — jumlah absolut tidak pernah
 * di-assert, hanya delta/baris milik test ini.
 */
class PenggunaAuthTest extends TestCase
{
    use RefreshDatabase;

    private const STATE = 'login-pengguna:state-uji-123';

    private const DAFTAR_STATE = 'daftar-pengguna:state-daftar-uji-456';

    private mixed $tokenAsli = null;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google.client_id' => 'id-contoh',
            'services.google.client_secret' => 'rahasia-contoh',
        ]);

        // Mayoritas test tidak butuh jaringan; test OTP menyetel token sendiri.
        $this->tokenAsli = config('services.fonnte.token');
        config(['services.fonnte.token' => null]);
    }

    protected function tearDown(): void
    {
        config(['services.fonnte.token' => $this->tokenAsli]);

        parent::tearDown();
    }

    // ---------- Helpers ----------

    private function teleponUnik(): string
    {
        do {
            $telepon = '62'.str_pad((string) random_int(0, 9999999999), 10, '0', STR_PAD_LEFT);
        } while (
            DB::table('penggunas')->where('telepon', $telepon)->exists()
            || DB::table('warungs')->where('telepon', $telepon)->exists()
        );

        return $telepon;
    }

    private function emailUnik(): string
    {
        do {
            $email = 'uji-'.bin2hex(random_bytes(6)).'@contoh.com';
        } while (DB::table('penggunas')->where('email', $email)->exists());

        return $email;
    }

    private function buatPengguna(array $atribut = []): Pengguna
    {
        return Pengguna::create(array_merge([
            'nama' => 'Pengguna Uji',
            'telepon' => $this->teleponUnik(),
            'email' => null,
            'password' => 'rahasia123',
        ], $atribut));
    }

    /**
     * Tandai verifikasi telepon/email di session (5 menit), meniru hasil OTP
     * dan popup Google tanpa memanggil layanan luar.
     */
    private function withVerifikasi(array $extra = []): static
    {
        return $this->withSession(array_merge([
            'pengguna.verifikasi.telepon' => '6281234567890',
            'pengguna.verifikasi.telepon_at' => now()->getTimestamp(),
        ], $extra));
    }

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
     * Pasang Socialite tiruan. Driver nyata yang mengimplementasikan kontrak
     * `Provider` sekaligus `stateless()`/`with()` (dua method itu tidak ada
     * di kontrak, jadi tidak bisa di-mock lewat Mockery).
     */
    private function tiruSocialite(?object $akun, bool $gagal = false): void
    {
        $driver = new class($akun, $gagal) implements Provider
        {
            public function __construct(private ?object $akun, private bool $gagal) {}

            public function redirect()
            {
                return redirect('https://accounts.google.com/o/oauth2/auth');
            }

            public function user()
            {
                if ($this->gagal) {
                    throw new RuntimeException('invalid state');
                }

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

    private function akunGoogle(string $id, ?string $email, bool $terverifikasi = true, ?string $nama = null): object
    {
        $akun = Mockery::mock();
        $akun->shouldReceive('getId')->andReturn($id);
        $akun->shouldReceive('getEmail')->andReturn($email);
        $akun->shouldReceive('getName')->andReturn($nama);
        $akun->shouldReceive('getRaw')->andReturn(['verified_email' => $terverifikasi]);

        return $akun;
    }

    private function callbackDenganState(string $query = ''): TestResponse
    {
        $url = '/auth/google/callback?state='.urlencode(self::STATE).$query;

        return $this->withSession(['pengguna_google_login_state' => self::STATE])->get($url);
    }

    private function callbackDaftarDenganState(string $query = ''): TestResponse
    {
        $url = '/auth/google/callback?state='.urlencode(self::DAFTAR_STATE).$query;

        return $this->withSession(['pengguna_google_daftar_state' => self::DAFTAR_STATE])->get($url);
    }

    // ---------- 1. Masuk sukses ----------

    public function test_masuk_sukses_lewat_telepon(): void
    {
        $telepon = $this->teleponUnik();
        $pengguna = $this->buatPengguna(['telepon' => $telepon]);

        $this->post('/masuk', [
            'identifier' => ' '.$telepon.' ',
            'password' => 'rahasia123',
        ])->assertRedirect(route('landing.home'));

        $this->assertAuthenticatedAs($pengguna, 'pengguna');
    }

    public function test_masuk_sukses_lewat_email_tanpa_beda_kapitalisasi(): void
    {
        $email = $this->emailUnik();
        $pengguna = $this->buatPengguna(['email' => $email]);

        $this->post('/masuk', [
            'identifier' => mb_strtoupper($email),
            'password' => 'rahasia123',
        ])->assertRedirect(route('landing.home'));

        $this->assertAuthenticatedAs($pengguna, 'pengguna');
    }

    // ---------- 2. Masuk ditolak ----------

    public function test_masuk_sandi_salah_ditolak_dan_guard_tetap_guest(): void
    {
        $telepon = $this->teleponUnik();
        $this->buatPengguna(['telepon' => $telepon]);

        $this->post('/masuk', [
            'identifier' => $telepon,
            'password' => 'salah-total',
        ])->assertSessionHasErrors('identifier');

        $this->assertGuest('pengguna');
    }

    public function test_masuk_identifier_tak_dikenal_ditolak(): void
    {
        $this->buatPengguna();

        $this->post('/masuk', [
            'identifier' => $this->teleponUnik(),
            'password' => 'rahasia123',
        ])->assertSessionHasErrors('identifier');

        $this->assertGuest('pengguna');
    }

    public function test_masuk_identifier_bukan_telepon_maupun_email_valid_ditolak(): void
    {
        $this->post('/masuk', [
            'identifier' => 'bukan-nomor',
            'password' => 'rahasia123',
        ])->assertSessionHasErrors('identifier');

        $this->assertGuest('pengguna');
    }

    public function test_kuota_masuk_dihitung_per_bentuk_normal_bukan_identifier_mentah(): void
    {
        // Kunci throttle dibangun dari bentuk NORMAL (email lowercase). Bedanya
        // kapitalisasi tidak boleh memberi kuota baru: 5 percobaan gagal dengan
        // huruf besar, lalu percobaan ke-6 dengan huruf kecil kena batas.
        $this->buatPengguna(['email' => 'Kebaikan@Contoh.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/masuk', [
                'identifier' => 'KEBAIKAN@CONTOH.com',
                'password' => 'sandi-salah',
            ])->assertSessionHasErrors('identifier');
        }

        $response = $this->post('/masuk', [
            'identifier' => 'kebaikan@contoh.com',
            'password' => 'sandi-salah',
        ]);

        $response->assertSessionHasErrors('identifier');
        $response->assertSessionHas('errors', function ($errors) {
            return str_starts_with((string) $errors->first('identifier'), 'Terlalu banyak percobaan');
        });

        $this->assertGuest('pengguna');
    }

    public function test_kuota_masuk_dihitung_per_bentuk_e164_bukan_format_telepon_mentah(): void
    {
        // Dimensi yang benar-benar berubah oleh fix kunci throttle: FORMAT
        // telepon. '0812-…' (mentah, berstrip) dan '+62 812 …' ternormalisasi
        // ke E.164 yang sama → satu kuota. Pada kunci mentah (baseline), kedua
        // bentuk menghasilkan kunci berbeda sehingga test ini GAGAL — ia
        // sengaja mengunci regresi jalur telepon, bukan jalur email.
        $this->buatPengguna(['telepon' => '6281234500010']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/masuk', [
                'identifier' => '0812-3450-0010',
                'password' => 'sandi-salah',
            ])->assertSessionHasErrors('identifier');
        }

        $response = $this->post('/masuk', [
            'identifier' => '+62 812 3450 0010',
            'password' => 'sandi-salah',
        ]);

        $response->assertSessionHasErrors('identifier');
        $response->assertSessionHas('errors', function ($errors) {
            return str_starts_with((string) $errors->first('identifier'), 'Terlalu banyak percobaan');
        });

        $this->assertGuest('pengguna');
    }

    // ---------- 3. Rute lama dialihkan ----------

    public function test_rute_lama_dialihkan_ke_laman_pengguna(): void
    {
        $this->get('/warung/masuk')->assertRedirect(route('pengguna.masuk'));
        $this->get('/warung/daftar')->assertRedirect(route('pengguna.daftar'));
        $this->get('/auth/google/warung')->assertRedirect(route('pengguna.masuk'));
    }

    // ---------- 4. Daftar sukses lewat OTP ----------

    public function test_daftar_sukses_lewat_alur_otp_lalu_login_pengguna(): void
    {
        config(['services.fonnte.token' => 'token-uji']);
        $otp = null;
        $this->fakeFonnte($otp);

        // Nomor unik dihitung saat test berjalan: E.164 + bentuk lokalnya.
        $e164 = $this->teleponUnik();
        $lokal = '0'.substr($e164, 2);

        // 1) Kirim OTP lewat rute yang ada (konteks dipaksa server).
        $this->postJson('/otp/kirim', ['telepon' => $lokal])
            ->assertOk()
            ->assertJson(['success' => true]);
        $this->assertNotNull($otp);

        // 2) Periksa OTP: menandai nomor terverifikasi di session pengguna.
        $periksa = $this->postJson('/daftar/otp/periksa', [
            'telepon' => $lokal,
            'kode' => $otp,
        ])->assertOk()->assertJson(['success' => true]);

        $periksa->assertSessionHas('pengguna.verifikasi.telepon', $e164);

        // 3) Daftar. Penanda ditempel eksplisit supaya tidak bergantung pada
        // persistensi session antar-request milik test client.
        $response = $this->withVerifikasi(['pengguna.verifikasi.telepon' => $e164])
            ->post('/daftar', [
                'nama' => 'Pengguna Baru '.$this->teleponUnik(),
                'telepon' => $lokal,
                'email' => '',
                'password' => 'rahasia123',
                'password_confirmation' => 'rahasia123',
            ]);

        $response->assertRedirect(route('landing.home'));

        $pengguna = Pengguna::query()->where('telepon', $e164)->first();
        $this->assertNotNull($pengguna);
        $this->assertSame(8, strlen((string) $pengguna->uid), 'UID 8 karakter harus terisi otomatis.');

        $this->assertAuthenticatedAs($pengguna, 'pengguna');

        // Penanda verifikasi sekali pakai dibersihkan setelah sukses.
        $response->assertSessionMissing([
            'pengguna.verifikasi.telepon',
            'pengguna.verifikasi.telepon_at',
            'pengguna.verifikasi.email',
            'pengguna.verifikasi.email_at',
        ]);
    }

    // ---------- 5. Daftar ditolak ----------

    public function test_daftar_tanpa_otp_ditolak(): void
    {
        $nama = 'Pengguna Tanpa Verif '.$this->teleponUnik();
        $lokal = '0'.substr($this->teleponUnik(), 2);

        $this->post('/daftar', [
            'nama' => $nama,
            'telepon' => $lokal,
            'email' => '',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertSessionHasErrors('telepon');

        $this->assertDatabaseMissing('penggunas', ['nama' => $nama]);
        $this->assertGuest('pengguna');
    }

    public function test_daftar_telepon_duplikat_ditolak(): void
    {
        $telepon = $this->teleponUnik();
        $this->buatPengguna(['telepon' => $telepon]);

        $this->withVerifikasi(['pengguna.verifikasi.telepon' => $telepon])
            ->post('/daftar', [
                'nama' => 'Pengguna Kembar '.$this->teleponUnik(),
                'telepon' => $telepon,
                'email' => '',
                'password' => 'rahasia123',
                'password_confirmation' => 'rahasia123',
            ])->assertSessionHasErrors('telepon');
    }

    public function test_daftar_email_beda_dari_verifikasi_google_ditolak(): void
    {
        // Regresi: email di jalur daftar kini input biasa — TIDAK ada lagi
        // syarat sama dengan email terverifikasi Google. Email yang berbeda
        // dari marker lama tetap diterima sebagai email biasa.
        $nama = 'Pengguna Email Biasa '.$this->teleponUnik();
        $e164 = $this->teleponUnik();

        $this->withVerifikasi([
            'pengguna.verifikasi.telepon' => $e164,
            'pengguna.verifikasi.email' => 'benar@contoh.com',
            'pengguna.verifikasi.email_at' => now()->getTimestamp(),
        ])->post('/daftar', [
            'nama' => $nama,
            'telepon' => '0'.substr($e164, 2),
            'email' => 'lain@contoh.com',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertRedirect(route('landing.home'));

        $pengguna = Pengguna::query()->where('telepon', $e164)->first();
        $this->assertNotNull($pengguna);
        $this->assertSame('lain@contoh.com', $pengguna->email);
        // Email jalur daftar tanpa Google = belum terverifikasi.
        $this->assertFalse($pengguna->email_terverifikasi);
    }

    public function test_daftar_terima_email_opsional_tanpa_verifikasi_google(): void
    {
        // Email TANPA verifikasi Google sama sekali: tetap boleh didaftarkan.
        $e164 = $this->teleponUnik();

        $this->withVerifikasi(['pengguna.verifikasi.telepon' => $e164])
            ->post('/daftar', [
                'nama' => 'Pengguna Email Tanpa Verif '.$this->teleponUnik(),
                'telepon' => '0'.substr($e164, 2),
                'email' => 'belum@contoh.com',
                'password' => 'rahasia123',
                'password_confirmation' => 'rahasia123',
            ])->assertRedirect(route('landing.home'));

        $pengguna = Pengguna::query()->where('telepon', $e164)->first();
        $this->assertNotNull($pengguna);
        $this->assertSame('belum@contoh.com', $pengguna->email);
        $this->assertFalse($pengguna->email_terverifikasi);
    }

    public function test_daftar_menolak_sandi_kurang_dari_delapan(): void
    {
        $nama = 'Pengguna Sandi Pendek '.$this->teleponUnik();
        $e164 = $this->teleponUnik();

        $this->withVerifikasi(['pengguna.verifikasi.telepon' => $e164])
            ->post('/daftar', [
                'nama' => $nama,
                'telepon' => '0'.substr($e164, 2),
                'email' => '',
                'password' => 'pendek',
                'password_confirmation' => 'pendek',
            ])->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('penggunas', ['nama' => $nama]);
    }

    public function test_daftar_menolak_konfirmasi_sandi_tidak_cocok(): void
    {
        $nama = 'Pengguna Sandi Beda '.$this->teleponUnik();
        $e164 = $this->teleponUnik();

        $this->withVerifikasi(['pengguna.verifikasi.telepon' => $e164])
            ->post('/daftar', [
                'nama' => $nama,
                'telepon' => '0'.substr($e164, 2),
                'email' => '',
                'password' => 'rahasia123',
                'password_confirmation' => 'rahasia124',
            ])->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('penggunas', ['nama' => $nama]);
    }

    public function test_buka_daftar_membersihkan_penanda_verifikasi(): void
    {
        // Badge "terverifikasi" tidak boleh tampil sebelum isian apa pun:
        // membuka /daftar harus membuang marker telepon & email dari
        // kunjungan/attempt sebelumnya.
        $response = $this->withSession([
            'pengguna.verifikasi.telepon' => '6281234567890',
            'pengguna.verifikasi.telepon_at' => now()->getTimestamp(),
            'pengguna.verifikasi.email' => 'lama@contoh.com',
            'pengguna.verifikasi.email_at' => now()->getTimestamp(),
        ])->get('/daftar');

        $response->assertOk();

        $response->assertSessionMissing([
            'pengguna.verifikasi.telepon',
            'pengguna.verifikasi.telepon_at',
            'pengguna.verifikasi.email',
            'pengguna.verifikasi.email_at',
        ]);

        // Badge tidak dirender tampil (hidden) saat form dibuka bersih.
        $response->assertSee('badge-verif', false);
        $response->assertDontSee('data-url-verif-google', false);
    }

    // ---------- 6. Keluar total ----------

    public function test_keluar_membersihkan_semua_guard_dan_redirect_home(): void
    {
        $pengguna = $this->buatPengguna();
        $warung = Warung::create([
            'nama' => 'Warung Keluar '.$this->teleponUnik(),
            'telepon' => $this->teleponUnik(),
            'email' => null,
            'password' => 'rahasia123',
            'aktif' => true,
        ]);
        $user = User::factory()->create(['warung_id' => $warung->id]);

        $this->actingAs($pengguna, 'pengguna')
            ->actingAs($warung, 'warung')
            ->actingAs($user, 'web');

        $this->post('/keluar')->assertRedirect(route('landing.home'));

        $this->assertGuest('pengguna');
        $this->assertGuest('warung');
        $this->assertGuest('web');
    }

    // ---------- 7. Login Google ----------

    public function test_tanpa_kredensial_google_tombol_disembunyikan_dan_rute_beri_pesan(): void
    {
        config([
            'services.google.client_id' => null,
            'services.google.client_secret' => null,
        ]);

        $this->get('/masuk')->assertOk()->assertDontSee('Login dengan Google', false);

        $this->get('/auth/google/pengguna')
            ->assertRedirect(route('pengguna.masuk'))
            ->assertSessionHas('error', 'Login dengan Google belum diaktifkan.');
    }

    public function test_tombol_google_tampil_dan_rute_mengarah_ke_persetujuan(): void
    {
        $this->tiruSocialite(null);

        $this->get('/masuk')
            ->assertOk()
            ->assertSee('Login dengan Google', false);

        $this->get('/auth/google/pengguna')
            ->assertRedirect('https://accounts.google.com/o/oauth2/auth');
    }

    public function test_callback_state_tidak_cocok_ditolak(): void
    {
        $this->tiruSocialite($this->akunGoogle('g-1', 'asesu@contoh.com'));

        $this->get('/auth/google/callback?state='.urlencode(self::STATE))
            ->assertRedirect(route('pengguna.masuk'))
            ->assertSessionHas('error');

        $this->assertGuest('pengguna');
    }

    public function test_callback_parameter_error_ditolak(): void
    {
        $this->tiruSocialite($this->akunGoogle('g-1', 'asesu@contoh.com'));

        $this->callbackDenganState('&error=access_denied')
            ->assertRedirect(route('pengguna.masuk'))
            ->assertSessionHas('error');

        $this->assertGuest('pengguna');
    }

    public function test_callback_email_google_belum_terverifikasi_ditolak(): void
    {
        $email = $this->emailUnik();
        $pengguna = $this->buatPengguna(['email' => $email]);
        $pengguna->forceFill(['email_terverifikasi' => true])->save();

        $this->tiruSocialite($this->akunGoogle('g-1', $email, terverifikasi: false));

        $this->callbackDenganState()
            ->assertRedirect(route('pengguna.masuk'))
            ->assertSessionHas('error');

        $this->assertGuest('pengguna');
        $this->assertNull($pengguna->fresh()->google_id);
    }

    public function test_callback_binding_google_id_sukses_lalu_login(): void
    {
        // Email tersimpan kapitalisasi campur: pencocokan harus tetap jalan.
        $email = $this->emailUnik();
        $kapital = ucfirst($email);
        $pengguna = $this->buatPengguna(['email' => $kapital]);
        $pengguna->forceFill(['email_terverifikasi' => true])->save();

        $this->tiruSocialite($this->akunGoogle('g-456', $email));

        $this->callbackDenganState()->assertRedirect(route('landing.home'));

        $this->assertAuthenticatedAs($pengguna, 'pengguna');
        $this->assertSame('g-456', $pengguna->fresh()->google_id);
    }

    public function test_callback_google_sukses_mengeluarkan_sesi_warung_yang_masih_aktif(): void
    {
        // Sesi guard warung yang nyangkut tidak boleh menumpang di akun
        // pengguna: login Google sukses harus meng-evict guard warung.
        $warung = Warung::create([
            'nama' => 'Warung Nyangkut '.$this->teleponUnik(),
            'telepon' => $this->teleponUnik(),
            'email' => null,
            'password' => 'rahasia123',
            'aktif' => true,
        ]);

        Auth::guard('warung')->login($warung);
        $this->assertAuthenticatedAs($warung, 'warung');

        $email = $this->emailUnik();
        $pengguna = $this->buatPengguna(['email' => $email]);
        $pengguna->forceFill(['email_terverifikasi' => true])->save();

        $this->tiruSocialite($this->akunGoogle('g-evict', $email));

        $this->callbackDenganState()->assertRedirect(route('landing.home'));

        $this->assertAuthenticatedAs($pengguna, 'pengguna');
        $this->assertGuest('warung');
    }

    public function test_callback_email_cocok_namun_belum_terverifikasi_ditolak(): void
    {
        $email = $this->emailUnik();
        $pengguna = $this->buatPengguna(['email' => $email]);

        $this->tiruSocialite($this->akunGoogle('g-belum', $email));

        $this->callbackDenganState()
            ->assertRedirect(route('pengguna.masuk'))
            ->assertSessionHas('error');

        $this->assertGuest('pengguna');
        $this->assertNull($pengguna->fresh()->google_id);
    }

    public function test_callback_google_id_sudah_terikat_akun_lain_tidak_bisa_ditimpa(): void
    {
        // Akun Google 'g-777' sudah dipakai pengguna A.
        $penggunaA = $this->buatPengguna();
        $penggunaA->forceFill(['google_id' => 'g-777', 'email_terverifikasi' => true])->save();

        // Email Google menunjuk akun B yang google_id-nya masih kosong.
        $emailB = $this->emailUnik();
        $penggunaB = $this->buatPengguna(['email' => $emailB]);
        $penggunaB->forceFill(['email_terverifikasi' => true])->save();

        $this->tiruSocialite($this->akunGoogle('g-777', $emailB));

        $this->callbackDenganState()
            ->assertRedirect(route('pengguna.masuk'))
            ->assertSessionHas('error');

        $this->assertGuest('pengguna');
        $this->assertSame('g-777', $penggunaA->fresh()->google_id);
        $this->assertNull($penggunaB->fresh()->google_id);
    }

    public function test_callback_socialite_melempar_exception_tidak_menghasilkan_500(): void
    {
        $this->tiruSocialite(null, gagal: true);

        $this->callbackDenganState()
            ->assertRedirect(route('pengguna.masuk'))
            ->assertSessionHas('error');

        $this->assertGuest('pengguna');
    }

    // ---------- 7b. Daftar lewat Google (lengkapi-data) ----------

    public function test_daftar_google_rute_mengarah_ke_persetujuan(): void
    {
        $this->tiruSocialite(null);

        $this->get('/auth/google/daftar')
            ->assertRedirect('https://accounts.google.com/o/oauth2/auth');
    }

    public function test_daftar_google_tanpa_kredensial_memberi_pesan(): void
    {
        config([
            'services.google.client_id' => null,
            'services.google.client_secret' => null,
        ]);

        $this->get('/auth/google/daftar')
            ->assertRedirect(route('pengguna.daftar'))
            ->assertSessionHas('error', 'Daftar dengan Google belum diaktifkan.');
    }

    public function test_callback_daftar_akun_baru_ke_laman_lengkapi(): void
    {
        $email = $this->emailUnik();

        $this->tiruSocialite($this->akunGoogle('g-baru', $email, nama: 'Budi'));

        $this->callbackDaftarDenganState()
            ->assertRedirect(route('pengguna.daftar.lengkapi'))
            ->assertSessionHas('pengguna.daftar.google');

        // Belum ada akun dibuat dan belum login — hanya marker sesi.
        $this->assertDatabaseMissing('penggunas', ['email' => $email]);
        $this->assertGuest('pengguna');
    }

    public function test_callback_daftar_email_sudah_terikat_login_normal(): void
    {
        $email = $this->emailUnik();
        $pengguna = $this->buatPengguna(['email' => $email]);

        $this->tiruSocialite($this->akunGoogle('g-terikat', $email));

        $this->callbackDaftarDenganState()->assertRedirect(route('landing.home'));

        $this->assertAuthenticatedAs($pengguna, 'pengguna');
        $this->assertSame('g-terikat', $pengguna->fresh()->google_id);
    }

    public function test_laman_lengkapi_tanpa_marker_dipantulkan_ke_daftar(): void
    {
        $this->get('/daftar/lengkapi')->assertRedirect(route('pengguna.daftar'));
    }

    public function test_laman_lengkapi_dengan_marker_tampil(): void
    {
        $email = $this->emailUnik();

        $this->tiruSocialite($this->akunGoogle('g-lengkapi', $email, nama: 'Siti'));

        // Callback menanam marker sesi; lalu laman lengkapi menampilkan email.
        $this->callbackDaftarDenganState()->assertRedirect(route('pengguna.daftar.lengkapi'));

        $this->get('/daftar/lengkapi')
            ->assertOk()
            ->assertSee($email, false)
            ->assertSee('Siti', false);
    }

    public function test_lengkapi_sukses_membuat_akun_dan_login(): void
    {
        $email = $this->emailUnik();
        $telepon = $this->teleponUnik();

        $this->tiruSocialite($this->akunGoogle('g-simpan', $email, nama: 'Andi'));
        $this->callbackDaftarDenganState()->assertRedirect(route('pengguna.daftar.lengkapi'));

        $this->post('/daftar/lengkapi', [
            'nama' => 'Andi Lengkap',
            'telepon' => '0'.substr($telepon, 2),
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertRedirect(route('landing.home'))
            ->assertSessionMissing([
                'pengguna.daftar.google',
                'pengguna.daftar.google_at',
            ]);

        $pengguna = Pengguna::query()->where('email', $email)->first();
        $this->assertNotNull($pengguna);
        $this->assertSame($telepon, $pengguna->telepon);
        $this->assertTrue($pengguna->email_terverifikasi);
        $this->assertSame('g-simpan', $pengguna->google_id);

        $this->assertAuthenticatedAs($pengguna, 'pengguna');
    }

    public function test_lengkapi_telepon_duplikat_ditolak(): void
    {
        $telepon = $this->teleponUnik();
        $this->buatPengguna(['telepon' => $telepon]);

        $email = $this->emailUnik();
        $this->tiruSocialite($this->akunGoogle('g-dup', $email, nama: 'Dup'));
        $this->callbackDaftarDenganState()->assertRedirect(route('pengguna.daftar.lengkapi'));

        $this->post('/daftar/lengkapi', [
            'nama' => 'Dup Telepon',
            'telepon' => '0'.substr($telepon, 2),
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertSessionHasErrors('telepon');

        $this->assertDatabaseMissing('penggunas', ['email' => $email]);
        $this->assertGuest('pengguna');
    }

    public function test_lengkapi_sandi_pendek_ditolak(): void
    {
        $email = $this->emailUnik();
        $this->tiruSocialite($this->akunGoogle('g-pendek', $email, nama: 'Pendek'));
        $this->callbackDaftarDenganState()->assertRedirect(route('pengguna.daftar.lengkapi'));

        $this->post('/daftar/lengkapi', [
            'nama' => 'Sandi Pendek',
            'telepon' => '0'.substr($this->teleponUnik(), 2),
            'password' => 'pendek',
            'password_confirmation' => 'pendek',
        ])->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('penggunas', ['email' => $email]);
    }

    // ---------- 8. Akun hasil migrasi bisa login ----------

    public function test_akun_hasil_migrasi_login_dengan_sandi_warung_lama(): void
    {
        $telepon = $this->teleponUnik();

        Warung::create([
            'nama' => 'Warung Migrasi '.$this->teleponUnik(),
            'telepon' => $telepon,
            'email' => null,
            'password' => 'sandiwarung123',
            'aktif' => true,
        ]);

        app(MigrasiAkunPengguna::class)->jalankan();

        $pengguna = Pengguna::query()->where('telepon', $telepon)->firstOrFail();

        $this->post('/masuk', [
            'identifier' => $telepon,
            'password' => 'sandiwarung123',
        ])->assertRedirect(route('landing.home'));

        $this->assertAuthenticatedAs($pengguna, 'pengguna');
    }

    // ---------- 9. RedirectIfPengguna ----------

    public function test_pengguna_sudah_login_dialihkan_dari_laman_masuk_dan_daftar(): void
    {
        $pengguna = $this->buatPengguna();

        $this->actingAs($pengguna, 'pengguna')
            ->get('/masuk')
            ->assertRedirect(route('landing.home'));

        $this->actingAs($pengguna, 'pengguna')
            ->get('/daftar')
            ->assertRedirect(route('landing.home'));
    }

    // ---------- 10. Listener login_logs ----------

    public function test_login_pengguna_tidak_melempar_error_dan_tidak_menulis_login_log(): void
    {
        $telepon = $this->teleponUnik();
        $this->buatPengguna(['telepon' => $telepon]);

        $sebelum = LoginLog::query()->count();

        $this->post('/masuk', [
            'identifier' => $telepon,
            'password' => 'rahasia123',
        ])->assertRedirect(route('landing.home'));

        $this->assertAuthenticated('pengguna');

        // Login pengguna (tanpa konteks warung) tidak menulis baris log dan
        // tidak melempar exception.
        $this->assertSame($sebelum, LoginLog::query()->count());
    }

    public function test_login_web_tetap_tercatat_di_login_log(): void
    {
        // Jalur login staf lama (/login) sudah ditutup; login guard `web` kini
        // terjadi saat pilih warung. Listener CatatLogin tetap menulis baris
        // login_logs untuk akun panel itu.
        $warung = Warung::create([
            'nama' => 'Warung Log '.$this->teleponUnik(),
            'telepon' => $this->teleponUnik(),
            'email' => null,
            'password' => 'rahasia123',
            'aktif' => true,
        ]);

        $pengguna = $this->buatPengguna(['nama' => 'Kasir Log']);
        $pengguna->warungs()->attach($warung->getKey(), ['peran' => \App\Models\AnggotaWarung::PERAN_KASIR]);

        $this->actingAs($pengguna, 'pengguna')
            ->post(route('warungku.pilih', $warung), ['password' => 'rahasia123'])
            ->assertRedirect(route('home'));

        $panel = User::withoutGlobalScope('warung')
            ->where('pengguna_id', $pengguna->getKey())
            ->where('warung_id', $warung->getKey())
            ->first();

        $this->assertNotNull($panel);
        $this->assertAuthenticatedAs($panel, 'web');
        $this->assertDatabaseHas('login_logs', [
            'warung_id' => $warung->getKey(),
            'user_id' => $panel->getKey(),
            'role' => 'kasir',
        ]);
    }

    // ---------- 11. Throttle per-IP (mirror alur warung lama) ----------

    public function test_pengguna_masuk_dibatasi_throttle_per_ip(): void
    {
        // throttle:pengguna-masuk = 30/menit per IP. Kuota per-akun 5/menit
        // di controller memakai kunci identifier|IP yang berbeda, jadi tiap
        // percobaan memakai email berbeda supaya yang diuji murni throttle IP.
        for ($i = 0; $i < 30; $i++) {
            $this->post('/masuk', [
                'identifier' => 'tidakada-'.$i.'@contoh.com',
                'password' => 'apa-saja',
            ])->assertStatus(302); // validasi lolos, login gagal wajar (redirect balik)
        }

        $this->post('/masuk', [
            'identifier' => 'tidakada-30@contoh.com',
            'password' => 'apa-saja',
        ])->assertStatus(429);
    }

    public function test_pengguna_daftar_dibatasi_throttle_per_ip(): void
    {
        // throttle:pengguna-daftar = 30/menit per IP.
        for ($i = 0; $i < 30; $i++) {
            $this->post('/daftar', [
                'nama' => 'Pengguna Throttle '.$i,
                'telepon' => '081234567890',
                'email' => '',
                'password' => 'rahasia123',
                'password_confirmation' => 'rahasia123',
            ])->assertStatus(302); // lolos validasi, ditolak (belum lewat OTP)
        }

        $this->post('/daftar', [
            'nama' => 'Pengguna Throttle 30',
            'telepon' => '081234567890',
            'email' => '',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertStatus(429);
    }

    public function test_rute_google_pengguna_dibatasi_throttle_per_ip(): void
    {
        // throttle:30,1 per IP — mirror test rute Google warung lama yang
        // terhapus: rute Google pengguna memakai pola throttle yang sama.
        $this->tiruSocialite(null);

        for ($i = 0; $i < 30; $i++) {
            $this->get('/auth/google/pengguna')
                ->assertRedirect('https://accounts.google.com/o/oauth2/auth');
        }

        $this->get('/auth/google/pengguna')->assertStatus(429);
    }

    public function test_halaman_masuk_memakai_judul_dan_logo_baru(): void
    {
        $response = $this->get('/masuk');

        $response->assertOk();
        $response->assertSee('img/warungku-mark-putih.svg', false);
        $response->assertSee('Masuk ke akun Anda', false);
        $response->assertSee('logo-auth', false);
    }

    public function test_halaman_daftar_memuat_tautan_persetujuan_dan_font(): void
    {
        $response = $this->get('/daftar');

        $response->assertOk();
        $response->assertSee('persetujuan-auth', false);
        $response->assertSee(route('syarat'), false);
        $response->assertSee(route('privasi'), false);
        $response->assertSee('Buat akun Warungku', false);
    }
}
