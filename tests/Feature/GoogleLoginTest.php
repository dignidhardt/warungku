<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Warung;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * "Login dengan Google" (akun panel/staf, S2) — diuji dengan Socialite di-mock.
 *
 * Jalur login staf lama (`/login` GET+POST) sudah DITUTUP (redirect ke
 * /masuk); login panel kini lewat pilih warung. Karena itu tes di bawah
 * berfokus pada perilaku callback Google untuk akun panel yang masih hidup:
 * binding by email, penolakan email belum terverifikasi / tak terdaftar,
 * dan pesan galat yang kembali ke laman login (yang meneruskan ke /masuk).
 */
class GoogleLoginTest extends TestCase
{
    use RefreshDatabase;

    private function akunGoogle(string $id, ?string $email, bool $terverifikasi = true): object
    {
        $akun = Mockery::mock();
        $akun->shouldReceive('getId')->andReturn($id);
        $akun->shouldReceive('getEmail')->andReturn($email);
        $akun->shouldReceive('getName')->andReturn('Nama Google');
        $akun->shouldReceive('getRaw')->andReturn(['verified_email' => $terverifikasi]);

        return $akun;
    }

    private function buatUser(array $atribut = [], ?string $googleId = null): User
    {
        $user = User::factory()->create($atribut);

        if ($googleId !== null) {
            $user->forceFill(['google_id' => $googleId])->save();
        }

        return $user;
    }

    private function tiruSocialite(?object $akun, bool $gagal = false): void
    {
        $driver = Mockery::mock(Provider::class);

        if ($gagal) {
            $driver->shouldReceive('user')->andThrow(new RuntimeException('invalid state'));
        } else {
            $driver->shouldReceive('user')->andReturn($akun);
        }

        $driver->shouldReceive('redirect')
            ->andReturn(redirect('https://accounts.google.com/o/oauth2/auth'));

        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);
    }

    public function test_rute_google_mengarahkan_ke_halaman_persetujuan_google(): void
    {
        config([
            'services.google.client_id' => 'id-contoh',
            'services.google.client_secret' => 'rahasia-contoh',
        ]);

        $this->tiruSocialite(null);

        $this->get('/auth/google')->assertRedirect('https://accounts.google.com/o/oauth2/auth');
    }

    public function test_tanpa_kredensial_tombol_google_memberi_pesan_rapi(): void
    {
        config([
            'services.google.client_id' => null,
            'services.google.client_secret' => null,
        ]);

        $this->get('/auth/google')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('identifier');

        $this->assertGuest();
    }

    public function test_email_cocok_login_dan_google_id_tersimpan(): void
    {
        $user = $this->buatUser([
            'email' => 'budi@warung.test',
            'role' => User::ROLE_ADMIN,
        ]);

        // Email Google dikembalikan dengan huruf besar: pencocokan harus
        // tidak membedakan kapitalisasi.
        $this->tiruSocialite($this->akunGoogle('google-123', 'Budi@Warung.Test'));

        $this->get('/auth/google/callback')
            ->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame('google-123', $user->fresh()->google_id);
    }

    public function test_login_google_user_warung_lain_sukses_saat_panel_warung_aktif(): void
    {
        $warungA = $this->buatWarung('Warung A', '6281111111111');
        $warungB = $this->buatWarung('Warung B', '6282222222222');

        $userB = $this->buatUser([
            'email' => 'budi@warung.test',
            'role' => User::ROLE_ADMIN,
            'warung_id' => $warungB->id,
        ]);

        $this->tiruSocialite($this->akunGoogle('google-1', 'budi@warung.test'));

        $this->actingAs($warungA, 'warung');
        $this->app['auth']->shouldUse('web');
        $this->get('/auth/google/callback')
            ->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($userB, 'web');
        $this->assertGuest('warung');
    }

    public function test_email_lama_berhuruf_besar_tetap_bisa_login_google(): void
    {
        $user = $this->buatUser([
            'email' => 'Budi@Warung.Test',
        ]);

        $this->tiruSocialite($this->akunGoogle('google-321', 'budi@warung.test'));

        $this->get('/auth/google/callback')
            ->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame('google-321', $user->fresh()->google_id);
    }

    public function test_email_google_belum_terverifikasi_ditolak_dan_google_id_tidak_tersimpan(): void
    {
        $user = $this->buatUser([
            'email' => 'target@warung.test',
            'role' => User::ROLE_ADMIN,
        ]);

        $this->tiruSocialite($this->akunGoogle('google-tak-verif', 'target@warung.test', terverifikasi: false));

        $response = $this->get('/auth/google/callback');

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('identifier');
        $this->assertGuest();
        $this->assertNull($user->fresh()->google_id);
    }

    public function test_login_google_menghormati_intended_url(): void
    {
        $this->buatUser([
            'email' => 'kasir@warung.test',
            'role' => User::ROLE_KASIR,
        ]);

        $this->tiruSocialite($this->akunGoogle('google-777', 'kasir@warung.test'));

        $this->withSession(['url.intended' => '/stok'])
            ->get('/auth/google/callback')
            ->assertRedirect('/stok');

        $this->assertAuthenticated();
    }

    public function test_email_google_belum_terdaftar_ditolak_dengan_pesan_indonesia(): void
    {
        $this->tiruSocialite($this->akunGoogle('google-999', 'asing@warung.test'));

        $response = $this->get('/auth/google/callback');

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('identifier');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_akun_google_yang_sudah_terikat_user_lain_ditolak(): void
    {
        $this->buatUser([
            'email' => 'lama@warung.test',
        ], 'google-555');

        $userBaru = $this->buatUser([
            'email' => 'baru@warung.test',
        ]);

        $this->tiruSocialite($this->akunGoogle('google-555', 'baru@warung.test'));

        $response = $this->get('/auth/google/callback');

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('identifier');
        $this->assertGuest();
        $this->assertNull($userBaru->fresh()->google_id);
    }

    public function test_user_yang_sudah_terikat_ke_google_lain_tidak_bisa_ditimpa(): void
    {
        $user = $this->buatUser([
            'email' => 'tetap@warung.test',
        ], 'google-asli');

        $this->tiruSocialite($this->akunGoogle('google-palsu', 'tetap@warung.test'));

        $response = $this->get('/auth/google/callback');

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('identifier');
        $this->assertGuest();
        $this->assertSame('google-asli', $user->fresh()->google_id);
    }

    public function test_callback_dengan_parameter_error_ditolak_dengan_pesan_rapi(): void
    {
        $response = $this->get('/auth/google/callback?error=access_denied');

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('identifier');
        $this->assertGuest();
    }

    public function test_socialite_melempar_exception_tidak_menghasilkan_500(): void
    {
        $this->tiruSocialite(null, gagal: true);

        $response = $this->get('/auth/google/callback');

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('identifier');
        $this->assertGuest();
    }

    private function buatWarung(string $nama, string $telepon): Warung
    {
        return Warung::create([
            'nama' => $nama,
            'telepon' => $telepon,
            'email' => null,
            'password' => 'rahasia123',
            'aktif' => true,
        ]);
    }
}
