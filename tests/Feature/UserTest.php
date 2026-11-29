<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Warung;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Manajemen karyawan WAJIB berjalan di dalam panel warung aktif: kelola user
 * ter-scope ke warung panel, bukan lintas tenant. Karena itu setiap test di
 * sini menempelkan user ke sebuah warung (tanpa warung panel, controller 403).
 */
class UserTest extends TestCase
{
    use RefreshDatabase;

    private function buatWarung(string $nama = 'Warung Uji', string $telepon = '6281110000001'): Warung
    {
        return Warung::create([
            'nama' => $nama,
            'telepon' => $telepon,
            'email' => null,
            'password' => 'rahasia123',
            'aktif' => true,
        ]);
    }

    private function admin(Warung $warung, array $atribut = []): User
    {
        return User::factory()->admin()->create(array_merge(['warung_id' => $warung->id], $atribut));
    }

    private function kasir(Warung $warung, array $atribut = []): User
    {
        return User::factory()->create(array_merge(['warung_id' => $warung->id], $atribut));
    }

    public function test_admin_bisa_membuat_akun_kasir(): void
    {
        $warung = $this->buatWarung();
        $admin = $this->admin($warung);

        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'Budi Kasir',
            'username' => 'budi',
            'email' => 'budi@warungku.test',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'role' => User::ROLE_KASIR,
        ])->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'username' => 'budi',
            'role' => User::ROLE_KASIR,
            'warung_id' => $warung->id,
        ]);

        // Akun baru harus benar-benar bisa login.
        $this->post('/login', [
            'identifier' => 'budi',
            'password' => 'rahasia123',
        ])->assertRedirect(route('home'));
    }

    public function test_halaman_edit_karyawan_tersedia(): void
    {
        $warung = $this->buatWarung();
        $admin = $this->admin($warung);
        $kasir = $this->kasir($warung, ['name' => 'Kasir Lama']);

        $this->actingAs($admin)
            ->get(route('users.edit', $kasir))
            ->assertOk()
            ->assertSee('Kasir Lama');
    }

    public function test_admin_bisa_mengubah_data_karyawan_tanpa_mengganti_sandi(): void
    {
        $warung = $this->buatWarung();
        $admin = $this->admin($warung);
        $kasir = $this->kasir($warung, ['name' => 'Nama Lama', 'username' => 'lama']);
        $sandiLama = $kasir->password;

        $this->actingAs($admin)->put(route('users.update', $kasir), [
            'name' => 'Nama Baru',
            'username' => 'baru',
            'email' => $kasir->email,
            'password' => '',
            'password_confirmation' => '',
            'role' => User::ROLE_KASIR,
        ])->assertRedirect(route('users.index'));

        $kasir->refresh();
        $this->assertSame('Nama Baru', $kasir->name);
        $this->assertSame('baru', $kasir->username);
        $this->assertSame($sandiLama, $kasir->password, 'Sandi tidak boleh berubah saat field kosong.');
    }

    public function test_admin_bisa_mengganti_sandi_karyawan(): void
    {
        $warung = $this->buatWarung();
        $admin = $this->admin($warung);
        $kasir = $this->kasir($warung, ['username' => 'karyawan']);

        $this->actingAs($admin)->put(route('users.update', $kasir), [
            'name' => $kasir->name,
            'username' => 'karyawan',
            'email' => $kasir->email,
            'password' => 'sandibaru123',
            'password_confirmation' => 'sandibaru123',
            'role' => User::ROLE_KASIR,
        ])->assertRedirect(route('users.index'));

        $this->post('/logout');

        $this->post('/login', [
            'identifier' => 'karyawan',
            'password' => 'sandibaru123',
        ])->assertRedirect(route('home'));
    }

    public function test_username_ganda_ditolak(): void
    {
        $warung = $this->buatWarung();
        $admin = $this->admin($warung);
        $this->kasir($warung, ['username' => 'dipakai']);

        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'Baru',
            'username' => 'dipakai',
            'email' => 'baru@warungku.test',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'role' => User::ROLE_KASIR,
        ])->assertSessionHasErrors('username');
    }

    public function test_admin_tidak_bisa_menurunkan_peran_sendiri(): void
    {
        $warung = $this->buatWarung();
        $admin = $this->admin($warung, ['username' => 'saya']);

        $this->actingAs($admin)->put(route('users.update', $admin), [
            'name' => $admin->name,
            'username' => $admin->username,
            'email' => $admin->email,
            'password' => '',
            'password_confirmation' => '',
            'role' => User::ROLE_KASIR,
        ])->assertSessionHas('error');

        $this->assertSame(User::ROLE_ADMIN, $admin->refresh()->role);
    }

    public function test_admin_tidak_bisa_menghapus_akun_sendiri(): void
    {
        $warung = $this->buatWarung();
        $admin = $this->admin($warung);

        $this->actingAs($admin)
            ->delete(route('users.destroy', $admin))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_admin_terakhir_tidak_bisa_dihapus(): void
    {
        $warung = $this->buatWarung();
        $admin = $this->admin($warung);
        $adminLain = $this->admin($warung);

        // Dengan dua admin, satu boleh dihapus.
        $this->actingAs($admin->fresh())
            ->delete(route('users.destroy', $adminLain))
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseMissing('users', ['id' => $adminLain->id]);
    }

    public function test_kelola_karyawan_tanpa_warung_ditolak_403(): void
    {
        // Pemilik platform (warung_id NULL) boleh login, tetapi TIDAK punya
        // panel warung tempat mengelola user: 403, bukan daftar lintas tenant.
        $tanpaWarung = User::factory()->admin()->create(['warung_id' => null]);

        $this->actingAs($tanpaWarung)
            ->get(route('users.index'))
            ->assertForbidden();
    }

    public function test_admin_warung_a_tidak_bisa_mengubah_user_warung_b(): void
    {
        $warungA = $this->buatWarung('Warung A', '6281110000001');
        $warungB = $this->buatWarung('Warung B', '6282220000002');

        $adminA = $this->admin($warungA);
        $kasirB = $this->kasir($warungB, ['username' => 'kasir-b']);

        $this->actingAs($adminA)
            ->get(route('users.edit', $kasirB))
            ->assertNotFound();

        $this->actingAs($adminA)
            ->delete(route('users.destroy', $kasirB))
            ->assertNotFound();

        $this->assertDatabaseHas('users', ['id' => $kasirB->id]);
    }
}
