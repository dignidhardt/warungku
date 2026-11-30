<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Models\User;
use App\Models\Warung;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Sesi S3 — laman Pengaturan + tema gelap.
 *
 * Fixture memakai nomor unik yang dihitung saat test berjalan karena database
 * test bersifat persisten antar-run; jumlah absolut tidak pernah di-assert,
 * hanya struktur halaman dan baris milik test ini.
 */
class PengaturanTemaTest extends TestCase
{
    use RefreshDatabase;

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

    private function buatPengguna(array $atribut = []): Pengguna
    {
        return Pengguna::create(array_merge([
            'nama' => 'Pengguna Uji',
            'telepon' => $this->teleponUnik(),
            'email' => null,
            'password' => 'rahasia123',
        ], $atribut));
    }

    // ---------- 1. Guest ditolak ----------

    public function test_guest_pengaturan_dialihkan_ke_masuk(): void
    {
        $this->get('/pengaturan')->assertRedirect(url('/masuk'));
    }

    // ---------- 2. Halaman Pengaturan berisi tema & info akun ----------

    public function test_pengaturan_tampil_tema_dan_info_akun(): void
    {
        $pengguna = $this->buatPengguna([
            'nama' => 'Siti Rahma',
            'email' => 'siti-'.bin2hex(random_bytes(4)).'@contoh.com',
        ]);

        $respons = $this->actingAs($pengguna, 'pengguna')->get('/pengaturan');

        $respons->assertOk();

        // Toggle segmen Gelap/Terang + tombol Salin.
        $respons->assertSee('Gelap', false);
        $respons->assertSee('Terang', false);
        $respons->assertSee('Salin', false);

        // Info akun: nama, UID, class container patokan.
        $respons->assertSee($pengguna->nama, false);
        $respons->assertSee((string) $pengguna->uid, false);
        $respons->assertSee('kontainer-patokan', false);
    }

    // ---------- 3. Landing: Akun saat login, Masuk saat guest ----------

    public function test_landing_saat_login_menampilkan_dropdown_akun(): void
    {
        $pengguna = $this->buatPengguna();

        $respons = $this->actingAs($pengguna, 'pengguna')->get('/');

        $respons->assertOk();
        $respons->assertSee('Akun', false);
        $respons->assertSee('Pengaturan', false);
        $respons->assertSee('Keluar', false);
        $respons->assertSee('UID:', false);
        $respons->assertSee((string) $pengguna->uid, false);
    }

    public function test_landing_saat_guest_tetap_masuk_tanpa_dropdown_akun(): void
    {
        $respons = $this->get('/');

        $respons->assertOk();
        $respons->assertSee('Masuk', false);
        $respons->assertDontSee('akun-menu', false);
    }

    // ---------- 4. Skrip tema dimuat di halaman publik ----------

    public function test_skrip_tema_ada_di_root_dan_masuk(): void
    {
        $this->get('/')->assertOk()->assertSee('warungku-tema', false);
        $this->get('/masuk')->assertOk()->assertSee('warungku-tema', false);
    }

    public function test_skrip_tema_ada_di_semua_laman_theme_lain(): void
    {
        // Tamu: laman daftar pengguna + login lama.
        $this->get('/daftar')->assertOk()->assertSee('warungku-tema', false);
        $this->get('/login')->assertOk()->assertSee('warungku-tema', false);

        // Pengguna login: laman Pengaturan.
        $pengguna = $this->buatPengguna();
        $this->actingAs($pengguna, 'pengguna')
            ->get('/pengaturan')
            ->assertOk()
            ->assertSee('warungku-tema', false);

        // Login user warung butuh sesi warung (pola sama WarungAuthTest).
        $warung = Warung::create([
            'nama' => 'Warung Tema',
            'telepon' => $this->teleponUnik(),
            'email' => null,
            'password' => 'rahasia123',
            'aktif' => true,
        ]);

        $this->actingAs($warung, 'warung')
            ->get('/warung/user/login')
            ->assertOk()
            ->assertSee('warungku-tema', false);
    }

    // ---------- 5. Sapaan di Home saat login ----------

    public function test_home_menyapa_pengguna_saat_login(): void
    {
        $pengguna = $this->buatPengguna(['nama' => 'Budi Santoso']);

        $this->actingAs($pengguna, 'pengguna')
            ->get('/')
            ->assertOk()
            ->assertSee('Halo,', false);
    }

    // ---------- 6. Panel tetap sehat (regresi tema tidak mematikan panel) ----------

    public function test_panel_home_tetap_berjalan_setelah_tema_dipasang(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user, 'web')->get('/home')->assertOk();
    }
}
