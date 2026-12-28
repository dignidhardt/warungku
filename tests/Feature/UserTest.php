<?php

namespace Tests\Feature;

use App\Models\AnggotaWarung;
use App\Models\Pengguna;
use App\Models\User;
use App\Models\Warung;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Kelola anggota & peran warung.
 *
 * Sejak UI lanjutan: /users dan /users/{keanggotaan}/peran dihapus (404).
 * Semua kemampuan kelola anggota (termasuk admin/kasir/gudang, penjagaan
 * minimal satu admin, dan sinkronisasi users.role) pindah ke Konfigurasi
 * Warung (landing) dan hanya bisa dibuka admin warung itu lewat guard
 * `pengguna`.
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

    private function buatPengguna(array $atribut = []): Pengguna
    {
        do {
            $telepon = '62'.str_pad((string) random_int(0, 9999999999), 10, '0', STR_PAD_LEFT);
        } while (Pengguna::query()->where('telepon', $telepon)->exists());

        return Pengguna::create(array_merge([
            'nama' => 'Pengguna Uji',
            'telepon' => $telepon,
            'email' => null,
            'password' => 'rahasia123',
        ], $atribut));
    }

    private function admin(Warung $warung): Pengguna
    {
        $admin = $this->buatPengguna(['nama' => 'Admin Uji']);
        $this->lekatkan($admin, $warung, AnggotaWarung::PERAN_ADMIN);

        return $admin;
    }

    private function lekatkan(Pengguna $pengguna, Warung $warung, string $peran): int
    {
        return (int) DB::table('anggota_warung')->insertGetId([
            'pengguna_id' => $pengguna->getKey(),
            'warung_id' => $warung->getKey(),
            'peran' => $peran,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_halaman_anggota_menampilkan_keanggotaan_warung(): void
    {
        $warung = $this->buatWarung();
        $admin = $this->admin($warung);

        $adminPengguna = $this->buatPengguna(['nama' => 'Bu Siti']);
        $kasirPengguna = $this->buatPengguna(['nama' => 'Pak Budi']);

        $this->lekatkan($adminPengguna, $warung, AnggotaWarung::PERAN_ADMIN);
        $this->lekatkan($kasirPengguna, $warung, AnggotaWarung::PERAN_KASIR);

        $this->actingAs($admin, 'pengguna')
            ->get(route('warungku.konfigurasi', $warung))
            ->assertOk()
            ->assertSee('Bu Siti')
            ->assertSee('Pak Budi')
            ->assertSee('Kasir')
            ->assertSee($kasirPengguna->uid);
    }

    public function test_admin_bisa_mengubah_peran_anggota(): void
    {
        $warung = $this->buatWarung();
        $admin = $this->admin($warung);

        $anggota = $this->buatPengguna(['nama' => 'Pak Budi']);
        $keanggotaan = $this->lekatkan($anggota, $warung, AnggotaWarung::PERAN_KASIR);

        $this->actingAs($admin, 'pengguna')
            ->post(route('warungku.konfigurasi.peran', $warung), [
                'keanggotaan' => $keanggotaan,
                'peran' => AnggotaWarung::PERAN_GUDANG,
            ])
            ->assertRedirect(route('warungku.konfigurasi', $warung));

        $this->assertSame(
            AnggotaWarung::PERAN_GUDANG,
            DB::table('anggota_warung')->where('id', $keanggotaan)->value('peran')
        );
    }

    public function test_ubah_peran_menyinkronkan_shell_akun_panel(): void
    {
        $warung = $this->buatWarung();
        $admin = $this->admin($warung);

        $anggota = $this->buatPengguna(['nama' => 'Pak Budi']);
        $keanggotaan = $this->lekatkan($anggota, $warung, AnggotaWarung::PERAN_KASIR);

        // Akun panel sudah ada (mis. pernah memilih warung).
        $panel = User::withoutGlobalScope('warung')->create([
            'name' => 'Pak Budi',
            'username' => 'budi-'.bin2hex(random_bytes(3)),
            'email' => 'budi-'.bin2hex(random_bytes(3)).'@warung.local',
            'password' => 'rahasia123',
            'role' => User::ROLE_KASIR,
            'warung_id' => $warung->id,
            'pengguna_id' => $anggota->getKey(),
        ]);

        $this->actingAs($admin, 'pengguna')
            ->post(route('warungku.konfigurasi.peran', $warung), [
                'keanggotaan' => $keanggotaan,
                'peran' => AnggotaWarung::PERAN_GUDANG,
            ])
            ->assertRedirect(route('warungku.konfigurasi', $warung));

        $this->assertSame(User::ROLE_GUDANG, $panel->refresh()->role);
    }

    public function test_peran_tidak_valid_ditolak(): void
    {
        $warung = $this->buatWarung();
        $admin = $this->admin($warung);

        $anggota = $this->buatPengguna();
        $keanggotaan = $this->lekatkan($anggota, $warung, AnggotaWarung::PERAN_KASIR);

        $this->actingAs($admin, 'pengguna')
            ->post(route('warungku.konfigurasi.peran', $warung), [
                'keanggotaan' => $keanggotaan,
                'peran' => 'pemilik',
            ])
            ->assertSessionHasErrors('peran');

        $this->assertSame(
            AnggotaWarung::PERAN_KASIR,
            DB::table('anggota_warung')->where('id', $keanggotaan)->value('peran')
        );
    }

    public function test_admin_terakhir_tidak_bisa_diturunkan(): void
    {
        $warung = $this->buatWarung();
        $admin = $this->admin($warung);

        $keanggotaan = (int) DB::table('anggota_warung')
            ->where('pengguna_id', $admin->getKey())
            ->where('warung_id', $warung->getKey())
            ->value('id');

        $this->actingAs($admin, 'pengguna')
            ->post(route('warungku.konfigurasi.peran', $warung), [
                'keanggotaan' => $keanggotaan,
                'peran' => AnggotaWarung::PERAN_KASIR,
            ])
            ->assertSessionHas('error');

        $this->assertSame(
            AnggotaWarung::PERAN_ADMIN,
            DB::table('anggota_warung')->where('id', $keanggotaan)->value('peran')
        );
    }

    public function test_admin_tidak_bisa_diturunkan(): void
    {
        $warung = $this->buatWarung();
        $admin = $this->admin($warung);

        $adminDua = $this->buatPengguna();
        $keanggotaanDua = $this->lekatkan($adminDua, $warung, AnggotaWarung::PERAN_ADMIN);

        // Peran admin kini tetap: POST penurunan ditolak.
        $this->actingAs($admin, 'pengguna')
            ->from(route('warungku.konfigurasi', $warung))
            ->post(route('warungku.konfigurasi.peran', $warung), [
                'keanggotaan' => $keanggotaanDua,
                'peran' => AnggotaWarung::PERAN_KASIR,
            ])
            ->assertRedirect(route('warungku.konfigurasi', $warung))
            ->assertSessionHas('error', 'Peran admin tetap.');

        $this->assertSame(
            AnggotaWarung::PERAN_ADMIN,
            DB::table('anggota_warung')->where('id', $keanggotaanDua)->value('peran')
        );
    }

    public function test_kelola_anggota_tanpa_warung_ditolak_403(): void
    {
        $warung = $this->buatWarung();
        $tanpaKeanggotaan = $this->buatPengguna();

        $this->actingAs($tanpaKeanggotaan, 'pengguna')
            ->get(route('warungku.konfigurasi', $warung))
            ->assertForbidden();

        $this->actingAs($tanpaKeanggotaan)
            ->get('/users')
            ->assertNotFound();
    }

    public function test_admin_warung_a_tidak_bisa_mengubah_keanggotaan_warung_b(): void
    {
        $warungA = $this->buatWarung('Warung A', '6281110000001');
        $warungB = $this->buatWarung('Warung B', '6282220000002');

        $adminA = $this->admin($warungA);
        $penggunaB = $this->buatPengguna();
        $keanggotaanB = $this->lekatkan($penggunaB, $warungB, AnggotaWarung::PERAN_KASIR);

        // Menembak endpoint warung B dengan identitas admin A ditolak 403.
        $this->actingAs($adminA, 'pengguna')
            ->post(route('warungku.konfigurasi.peran', $warungB), [
                'keanggotaan' => $keanggotaanB,
                'peran' => AnggotaWarung::PERAN_ADMIN,
            ])
            ->assertForbidden();

        // Menembak endpoint warung A dengan id keanggotaan warung B ditolak.
        $this->actingAs($adminA, 'pengguna')
            ->post(route('warungku.konfigurasi.peran', $warungA), [
                'keanggotaan' => $keanggotaanB,
                'peran' => AnggotaWarung::PERAN_ADMIN,
            ])
            ->assertSessionHas('error');

        $this->assertSame(
            AnggotaWarung::PERAN_KASIR,
            DB::table('anggota_warung')->where('id', $keanggotaanB)->value('peran')
        );
    }

    public function test_kasir_tidak_bisa_membuka_kelola_anggota(): void
    {
        $warung = $this->buatWarung();
        $this->admin($warung);
        $kasir = $this->buatPengguna(['nama' => 'Kasir Uji']);
        $this->lekatkan($kasir, $warung, AnggotaWarung::PERAN_KASIR);

        $this->actingAs($kasir, 'pengguna')
            ->get(route('warungku.konfigurasi', $warung))
            ->assertForbidden();

        $this->actingAs($kasir)
            ->get('/users')
            ->assertNotFound();
    }
}
