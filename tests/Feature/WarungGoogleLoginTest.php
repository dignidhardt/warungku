<?php

namespace Tests\Feature;

use App\Models\Warung;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * "Login dengan Google" untuk akun WARUNG (S3a) — Socialite di-mock.
 *
 * Yang dijaga:
 * - State acak ber-prefix `login-warung:` di session diikat ke callback
 *   (hash_equals); callback tanpa state yang cocok ditolak.
 * - google_id yang sudah terikat -> login guard warung + redirect laman
 *   login user (TIDAK langsung masuk aplikasi).
 * - Email warung cocok namun google_id kosong -> google_id diikat + login.
 * - Email Google belum terverifikasi -> ditolak.
 * - Tidak ada warung cocok -> pesan di laman masuk.
 * - google_id sudah terikat warung LAIN sementara email menunjuk warung
 *   lain -> ditolak, ikatan lama tidak tertimpa.
 * - Tombol "Login dengan Google" hanya tampil bila kredensial terisi.
 */
class WarungGoogleLoginTest extends TestCase
{
    use RefreshDatabase;

    private const STATE = 'login-warung:state-uji-123';

    // ---------- Helpers ----------

    /**
     * Pasang Socialite tiruan. Driver dibuat sebagai kelas nyata yang
     * mengimplementasikan kontrak `Provider` DAN menyediakan `stateless()` /
     * `with()` — dua method yang dipakai alur login Google tetapi TIDAK ada
     * di kontrak, jadi tidak bisa di-mock lewat `Mockery::mock(Provider::class)`.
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

    /**
     * Objek akun Google tiruan: hanya method yang dipakai controller.
     */
    private function akunGoogle(string $id, ?string $email, bool $terverifikasi = true): object
    {
        $akun = Mockery::mock();
        $akun->shouldReceive('getId')->andReturn($id);
        $akun->shouldReceive('getEmail')->andReturn($email);
        $akun->shouldReceive('getRaw')->andReturn(['verified_email' => $terverifikasi]);

        return $akun;
    }

    private function buatWarung(array $atribut = [], ?string $googleId = null): Warung
    {
        $warung = Warung::create(array_merge([
            'nama' => 'Warung Adi',
            'telepon' => '6281111111111',
            'email' => null,
            'password' => 'rahasia123',
            'aktif' => true,
        ], $atribut));

        if ($googleId !== null) {
            // `google_id` tidak fillable: hanya controller yang boleh mengikat.
            $warung->forceFill(['google_id' => $googleId])->save();
        }

        return $warung;
    }

    /**
     * Callback dengan state yang cocok ke sesi penanda.
     */
    private function callbackDenganState(string $query = ''): \Illuminate\Testing\TestResponse
    {
        $url = '/auth/google/warung/callback?state='.urlencode(self::STATE).$query;

        return $this->withSession(['warung_google_login_state' => self::STATE])->get($url);
    }

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google.client_id' => 'id-contoh',
            'services.google.client_secret' => 'rahasia-contoh',
        ]);
    }

    // ---------- Rute redirect ----------

    public function test_rute_google_warung_mengarahkan_ke_halaman_persetujuan(): void
    {
        $this->tiruSocialite(null);

        $this->get('/auth/google/warung')
            ->assertRedirect('https://accounts.google.com/o/oauth2/auth');
    }

    public function test_tanpa_kredensial_tombol_google_disembunyikan_dan_rute_beri_pesan(): void
    {
        config([
            'services.google.client_id' => null,
            'services.google.client_secret' => null,
        ]);

        $this->get('/warung/masuk')->assertOk()->assertDontSee('Login dengan Google', false);

        $this->get('/auth/google/warung')
            ->assertRedirect(route('warung.masuk'))
            ->assertSessionHas('error', 'Login dengan Google belum diaktifkan. Hubungi admin warung.');
    }

    public function test_tombol_google_tampil_bila_kredensial_terisi(): void
    {
        $this->get('/warung/masuk')
            ->assertOk()
            ->assertSee('Login dengan Google', false)
            ->assertSee(route('warung.google'), false);
    }

    // ---------- Callback: state ----------

    public function test_callback_tanpa_state_cocok_ditolak(): void
    {
        $this->tiruSocialite($this->akunGoogle('google-1', 'warung@contoh.com'));

        $this->get('/auth/google/warung/callback?state=login-warung:palsu')
            ->assertRedirect(route('warung.masuk'))
            ->assertSessionHas('error');

        $this->assertGuest('warung');
    }

    // ---------- Callback: pencocokan warung ----------

    public function test_warung_google_id_cocok_login_dan_redirect_ke_login_user(): void
    {
        $warung = $this->buatWarung(['email' => 'warung@contoh.com'], 'google-123');

        $this->tiruSocialite($this->akunGoogle('google-123', 'warung@contoh.com'));

        $this->callbackDenganState()->assertRedirect(route('warung.user.login'));

        $this->assertAuthenticatedAs($warung, 'warung');
        $this->assertSame('google-123', $warung->fresh()->google_id);
    }

    public function test_email_warung_cocok_mengikat_google_id_lalu_login(): void
    {
        // Email tersimpan kapitalisasi campur: pencocokan harus tetap jalan.
        $warung = $this->buatWarung(['email' => 'Warung@Contoh.com']);

        $this->tiruSocialite($this->akunGoogle('google-456', 'warung@contoh.com'));

        $this->callbackDenganState()->assertRedirect(route('warung.user.login'));

        $this->assertAuthenticatedAs($warung, 'warung');
        $this->assertSame('google-456', $warung->fresh()->google_id);
    }

    public function test_email_google_belum_terverifikasi_ditolak_dan_google_id_tidak_tersimpan(): void
    {
        $warung = $this->buatWarung(['email' => 'warung@contoh.com']);

        $this->tiruSocialite($this->akunGoogle('google-tak-verif', 'warung@contoh.com', terverifikasi: false));

        $this->callbackDenganState()
            ->assertRedirect(route('warung.masuk'))
            ->assertSessionHas('error');

        $this->assertGuest('warung');
        $this->assertNull($warung->fresh()->google_id);
    }

    public function test_tidak_ada_warung_cocok_menampilkan_pesan_di_laman_masuk(): void
    {
        $this->tiruSocialite($this->akunGoogle('google-999', 'asing@contoh.com'));

        $this->callbackDenganState()
            ->assertRedirect(route('warung.masuk'))
            ->assertSessionHas('error', 'Tidak ada warung yang cocok dengan akun Google ini.');

        $this->assertGuest('warung');

        $this->get('/warung/masuk')
            ->assertSee('Tidak ada warung yang cocok dengan akun Google ini.', false);
    }

    public function test_google_id_sudah_terikat_warung_lain_tidak_bisa_ditimpa(): void
    {
        // Akun Google 'google-777' sudah dipakai warung A.
        $warungA = $this->buatWarung([
            'nama' => 'Warung A',
            'telepon' => '6281111111111',
        ], 'google-777');

        // Email Google cocok ke warung B yang google_id-nya masih kosong.
        $warungB = $this->buatWarung([
            'nama' => 'Warung B',
            'telepon' => '6282222222222',
            'email' => 'b@contoh.com',
        ]);

        $this->tiruSocialite($this->akunGoogle('google-777', 'b@contoh.com'));

        $this->callbackDenganState()
            ->assertRedirect(route('warung.masuk'))
            ->assertSessionHas('error');

        $this->assertGuest('warung');
        // Ikatan lama tidak tertimpa, warung B tidak ikut terikat.
        $this->assertSame('google-777', $warungA->fresh()->google_id);
        $this->assertNull($warungB->fresh()->google_id);
    }

    public function test_socialite_melempar_exception_tidak_menghasilkan_500(): void
    {
        $this->tiruSocialite(null, gagal: true);

        $this->callbackDenganState()
            ->assertRedirect(route('warung.masuk'))
            ->assertSessionHas('error');

        $this->assertGuest('warung');
    }

    public function test_callback_dengan_parameter_error_ditolak_dengan_pesan_rapi(): void
    {
        $this->callbackDenganState('&error=access_denied')
            ->assertRedirect(route('warung.masuk'))
            ->assertSessionHas('error');

        $this->assertGuest('warung');
    }
}
