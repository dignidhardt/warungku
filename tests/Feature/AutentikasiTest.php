<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Gerbang masuk aplikasi pasca login terpadu.
 *
 * Jalur login staf lama (`/login` GET+POST) DITUTUP: keduanya redirect ke
 * laman masuk pengguna (`/masuk`). Login panel kini lewat pilih warung dari
 * tab Warungku (lihat WarungkuTest). Middleware `auth` bawaan tetap
 * mengarahkan tamu ke rute `login` (URL /login), yang lalu meneruskan ke
 * /masuk.
 */
class AutentikasiTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_login_lama_dialihkan_ke_masuk(): void
    {
        $this->get('/login')->assertRedirect(route('pengguna.masuk'));
    }

    public function test_root_menampilkan_landing_bukan_redirect_warung(): void
    {
        $respons = $this->get('/');
        $respons->assertOk();
        $respons->assertSee('Warungku', false);
    }

    public function test_halaman_terproteksi_menolak_tamu(): void
    {
        // Middleware `auth` mengarahkan ke rute `login` (URL /login); halaman
        // itu sendiri lalu meneruskan ke /masuk.
        $this->get('/home')->assertRedirect('/login');
        $this->get('/transaksi')->assertRedirect('/login');
        $this->get('/stok')->assertRedirect('/login');
    }

    public function test_login_lama_tidak_lagi_mengautentikasi(): void
    {
        User::factory()->create([
            'username' => 'budi',
            'password' => 'rahasia123',
        ]);

        $this->post('/login', [
            'identifier' => 'budi',
            'password' => 'rahasia123',
        ])->assertRedirect(route('pengguna.masuk'));

        $this->assertGuest('web');
    }

    public function test_kasir_tidak_bisa_membuka_kelola_anggota(): void
    {
        $kasir = User::factory()->create(['role' => User::ROLE_KASIR]);

        $this->actingAs($kasir)
            ->get('/users')
            ->assertRedirect(route('home'))
            ->assertSessionHas('error');
    }

    public function test_logout_mengakhiri_sesi(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_seeder_membuat_akun_admin_dan_kasir(): void
    {
        $this->seed();

        $this->assertDatabaseHas('users', [
            'username' => 'admin',
            'role' => User::ROLE_ADMIN,
        ]);

        $this->assertDatabaseHas('users', [
            'username' => 'kasir',
            'role' => User::ROLE_KASIR,
        ]);
    }
}
