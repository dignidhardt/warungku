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
 * Fondasi multi-tenant S3a pasca login terpadu.
 *
 * Jalur login staff lama (`/login` GET+POST dan `/warung/user/login` GET+POST)
 * DITUTUP: keduanya kini hanya redirect ke laman masuk pengguna. Pilih warung
 * dari tab Warungku langsung masuk panel (diuji di WarungkuTest). Yang masih
 * hidup di sini: popup verifikasi email Google (menandai `Pengguna`) dan
 * backfill warung_id.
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

    // ---------- Rute login lama dialihkan (login terpadu) ----------

    public function test_rute_warung_masuk_dialihkan_ke_laman_pengguna(): void
    {
        $this->buatWarung();

        $this->get('/warung/masuk')->assertRedirect(route('pengguna.masuk'));

        $this->post('/warung/masuk', [
            'nama' => 'Warung Adi',
            'password' => 'rahasia123',
        ])->assertRedirect(route('pengguna.masuk'));

        $this->assertGuest('warung');
    }

    public function test_laman_login_staff_lama_dialihkan_ke_masuk(): void
    {
        // /login (GET+POST) kini redirect ke laman masuk pengguna.
        $this->get('/login')->assertRedirect(route('pengguna.masuk'));
        $this->post('/login', [
            'identifier' => 'apa-saja',
            'password' => 'apa-saja',
        ])->assertRedirect(route('pengguna.masuk'));

        $this->assertGuest('web');
    }

    public function test_laman_login_user_warung_dialihkan_ke_masuk(): void
    {
        $warung = $this->buatWarung();

        $this->actingAs($warung, 'warung')
            ->get('/warung/user/login')
            ->assertRedirect(route('pengguna.masuk'));

        $this->actingAs($warung, 'warung')
            ->post('/warung/user/login', [
                'identifier' => 'kasir1',
                'password' => 'password',
            ])->assertRedirect(route('pengguna.masuk'));

        // Jalur lama tidak mengisi guard web.
        $this->assertGuest('web');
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

        $state = 'verifikasi-daftar:'.str_repeat('a', 32);

        $response = $this->withSession(['google_verifikasi_state' => $state])
            ->get('/auth/google/callback?state='.urlencode($state));

        $response->assertOk();

        $response->assertSessionHas('pengguna.verifikasi.email', 'verif@contoh.com');
        $response->assertSessionHas('pengguna.verifikasi.email_at');

        $response->assertSessionMissing('google_verifikasi_state');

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
        $this->tiruSocialite($this->akunGoogle('penyerang@contoh.com'));

        $stateSerang = 'verifikasi-daftar:'.str_repeat('c', 32);

        $this->get('/auth/google/callback?state='.urlencode($stateSerang))->assertOk();

        $this->assertNull(session('pengguna.verifikasi.email'));
        $this->assertGuest('web');
        $this->assertGuest('warung');
        $this->assertGuest('pengguna');
    }

    public function test_login_log_tetap_terisi_dari_login_web(): void
    {
        // login_logs kini terisi dari login guard `web` (akun panel) saat pilih
        // warung. Diuji langsung lewat event Login agar tidak bergantung pada
        // laman login lama yang sudah dialihkan.
        $warung = $this->buatWarung(['nama' => 'Warung Log', 'telepon' => '6283333333333']);

        $user = User::factory()->create([
            'role' => User::ROLE_KASIR,
            'warung_id' => $warung->id,
        ]);

        LoginLog::query()->delete();

        \Illuminate\Support\Facades\Auth::guard('web')->login($user);

        $log = LoginLog::query()
            ->where('warung_id', $warung->id)
            ->where('user_id', $user->id)
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('kasir', $log->role);
    }
}
