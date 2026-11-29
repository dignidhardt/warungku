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
 * "Login dengan Google" (S2) — diuji dengan Socialite di-mock.
 *
 * Yang dijaga:
 * - Binding by email: email Google cocok -> login + google_id tersimpan.
 * - Email Google yang belum terverifikasi ditolak (cegah account takeover).
 * - Email tak terdaftar ditolak dengan pesan yang bisa dibaca pengguna
 *   (bukan halaman error 500).
 * - Akun Google yang sudah terikat ke user lain tidak boleh menimpa ikatan.
 * - Google mengirim `?error=` (pengguna menutup popup) -> pesan rapi.
 */
class GoogleLoginTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Objek akun Google tiruan: hanya method yang dipakai controller.
     */
    private function akunGoogle(string $id, ?string $email, bool $terverifikasi = true): object
    {
        $akun = Mockery::mock();
        $akun->shouldReceive('getId')->andReturn($id);
        $akun->shouldReceive('getEmail')->andReturn($email);
        $akun->shouldReceive('getName')->andReturn('Nama Google');
        $akun->shouldReceive('getRaw')->andReturn(['verified_email' => $terverifikasi]);

        return $akun;
    }

    /**
     * `google_id` tidak fillable (hanya GoogleController yang boleh mengikat),
     * jadi penyiapan data uji memakai forceFill.
     */
    private function buatUser(array $atribut = [], ?string $googleId = null): User
    {
        $user = User::factory()->create($atribut);

        if ($googleId !== null) {
            $user->forceFill(['google_id' => $googleId])->save();
        }

        return $user;
    }

    /**
     * Pasang Socialite tiruan yang mengembalikan akun tertentu; `gagal`
     * membuat `user()` melempar seperti saat state OAuth tidak cocok.
     *
     * Driver ditiru sebagai kontrak `Provider` yang asli (bukan mock tanpa
     * tipe) supaya method yang dipanggil controller benar-benar ada di
     * kontrak; kalau kontraknya berubah, test ini ikut gagal.
     */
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

    public function test_halaman_login_menampilkan_tombol_dan_petunjuk_google(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Login dengan Google', false)
            ->assertSee('Login cepat pakai akun Google yang emailnya terdaftar.', false)
            ->assertSee(route('auth.google'), false);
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

    /**
     * Sesi panel warung A tidak boleh menyaring lookup user: email milik
     * warung B harus tetap ditemukan, dan panel warung A ikut dibersihkan.
     */
    public function test_login_google_user_warung_lain_sukses_saat_panel_warung_aktif(): void
    {
        $warungA = Warung::create([
            'nama' => 'Warung A',
            'telepon' => '6281111111111',
            'email' => null,
            'password' => 'rahasia123',
            'aktif' => true,
        ]);
        $warungB = Warung::create([
            'nama' => 'Warung B',
            'telepon' => '6282222222222',
            'email' => null,
            'password' => 'rahasia123',
            'aktif' => true,
        ]);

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
        // Data lama bisa tersimpan dengan kapitalisasi campur; pencocokan
        // harus tetap tidak membedakan huruf besar/kecil.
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
        // Ikatan tidak boleh dibuat dari email yang belum dipastikan milik
        // pemilik akun Google.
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

        $this->get('/login')->assertSee('Email Google ini belum terdaftar. Hubungi admin warung.', false);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_akun_google_yang_sudah_terikat_user_lain_ditolak(): void
    {
        // Akun Google 'google-555' sudah dipakai pemilik akun lain.
        $this->buatUser([
            'email' => 'lama@warung.test',
        ], 'google-555');

        // Email ini terdaftar, tetapi mengarah ke akun Google yang sama.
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
        // Ikatan lama tidak boleh tertimpa.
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
}
