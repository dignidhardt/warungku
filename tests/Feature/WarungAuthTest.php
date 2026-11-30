<?php

namespace Tests\Feature;

use App\Models\LoginLog;
use App\Models\User;
use App\Models\Warung;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use Tests\TestCase;

/**
 * Fondasi multi-tenant S3a yang masih hidup pasca S2: laman login user +
 * panel log, login user guard web, isolasi tenant, backfill warung_id, dan
 * popup verifikasi email daftar (kini menandai `Pengguna`, bukan warung).
 *
 * Alur daftar/login warung (OTP, duplikat nama/email, seed master data,
 * throttle warung-masuk) DIHAPUS sejak S2: jalur itu pindah ke akun
 * pengguna dan ter-cover PenggunaAuthTest. Rute lamanya kini hanya
 * redirect 302 ke laman pengguna.
 */
class WarungAuthTest extends TestCase
{
    use RefreshDatabase;

    // ---------- Helpers ----------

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

    // ---------- Rute warung lama dialihkan (S2) ----------

    public function test_rute_warung_masuk_dialihkan_ke_laman_pengguna(): void
    {
        $this->buatWarung();

        $this->get('/warung/masuk')->assertRedirect(route('pengguna.masuk'));

        // POST pun hanya meneruskan redirect: kredensial warung yang SAH
        // sekaligus tidak mengisi guard `warung` lewat jalur yang ditutup.
        $this->post('/warung/masuk', [
            'nama' => 'Warung Adi',
            'password' => 'rahasia123',
        ])->assertRedirect(route('pengguna.masuk'));

        $this->assertGuest('warung');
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

    // ---------- Login user via /login (guard web) ----------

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

        // Sejak S2 penandanya milik akun pengguna platform, bukan warung.
        $response->assertSessionHas('pengguna.verifikasi.email', 'verif@contoh.com');
        $response->assertSessionHas('pengguna.verifikasi.email_at');

        // State sekali pakai: dihapus setelah dipakai.
        $response->assertSessionMissing('google_verifikasi_state');

        // JANGAN login siapa pun: ini murni verifikasi email.
        $this->assertGuest('web');
        $this->assertGuest('warung');
        $this->assertGuest('pengguna');
    }

    public function test_callback_verifikasi_email_belum_terverifikasi_tidak_menyimpan_email(): void
    {
        $this->tiruSocialite($this->akunGoogle('noverif@contoh.com', terverifikasi: false));

        $state = 'verifikasi-daftar:'.str_repeat('b', 32);

        $this->withSession(['google_verifikasi_state' => $state])
            ->get('/auth/google/callback?state='.urlencode($state))
            ->assertOk();

        $this->assertNull(session('pengguna.verifikasi.email'));
        $this->assertGuest('web');
        $this->assertGuest('pengguna');
    }

    public function test_callback_verifikasi_ditolak_bila_state_tidak_cocok_session(): void
    {
        // Simulasi penanaman lintas browser: penyerang memegang state/code
        // valid miliknya, tetapi browser korban TIDAK punya state itu di
        // session-nya. Email tidak boleh masuk ke session korban.
        $this->tiruSocialite($this->akunGoogle('penyerang@contoh.com'));

        $stateSerang = 'verifikasi-daftar:'.str_repeat('c', 32);

        $this->get('/auth/google/callback?state='.urlencode($stateSerang))->assertOk();

        $this->assertNull(session('pengguna.verifikasi.email'));
        $this->assertGuest('web');
        $this->assertGuest('warung');
        $this->assertGuest('pengguna');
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
