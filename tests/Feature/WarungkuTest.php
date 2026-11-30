<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Pengguna;
use App\Models\Warung;
use App\Services\PembuatWarung;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Sesi S4 — tab Warungku: daftar warung milik akun pengguna, buat warung
 * baru (warung + master data + admin pertama + pivot pemilik), dan pilih
 * warung (gerbang ke alur login lama /warung/user/login).
 *
 * Database test bersifat persisten antar-run: fixture memakai nomor/nama unik
 * yang dihitung saat test berjalan, dan jumlah absolut tidak pernah di-assert
 * — hanya struktur halaman dan baris milik test ini.
 */
class WarungkuTest extends TestCase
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

    private function namaWarungUnik(string $awalan = 'Warung Uji'): string
    {
        return $awalan.' '.bin2hex(random_bytes(4));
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

    private function buatWarung(array $atribut = []): Warung
    {
        return Warung::create(array_merge([
            'nama' => $this->namaWarungUnik(),
            'telepon' => $this->teleponUnik(),
            'email' => null,
            'email_terverifikasi' => false,
            'password' => 'rahasia123',
            'aktif' => true,
        ], $atribut));
    }

    private function lekatkan(Pengguna $pengguna, Warung $warung, string $peran = 'pemilik'): void
    {
        $pengguna->warungs()->attach($warung->getKey(), ['peran' => $peran]);
    }

    // ---------- 1. Guest ditolak ----------

    public function test_guest_warungku_dialihkan_ke_masuk(): void
    {
        $this->get('/warungku')->assertRedirect(url('/masuk'));
    }

    // ---------- 2. Pengguna tanpa warung melihat empty state ----------

    public function test_pengguna_tanpa_warung_melihat_empty_state(): void
    {
        $pengguna = $this->buatPengguna();

        $respons = $this->actingAs($pengguna, 'pengguna')->get('/warungku');

        $respons->assertOk();
        $respons->assertSee('Kamu belum tergabung di warung mana pun.', false);
        $respons->assertSee('Buat warung pertamamu.', false);
        $respons->assertDontSee('Buka Panel', false);
    }

    // ---------- 3. Buat warung sukses ----------

    public function test_buat_warung_sukses_menyertakan_admin_dan_master(): void
    {
        $pengguna = $this->buatPengguna();
        $nama = $this->namaWarungUnik('Warung Baru');

        $respons = $this->actingAs($pengguna, 'pengguna')->post('/warungku/buat', [
            'nama' => $nama,
            'password' => 'sandiadmin123',
            'password_confirmation' => 'sandiadmin123',
        ]);

        $respons->assertRedirect(route('warungku.index'));

        $warung = Warung::query()->where('nama', $nama)->first();
        $this->assertNotNull($warung, 'Warung baru harus tersimpan.');
        $this->assertNull($warung->telepon, 'Warung baru tidak meminta telepon.');
        $this->assertTrue($warung->aktif);

        // Admin pertama.
        $admin = User::withoutGlobalScope('warung')
            ->where('warung_id', $warung->getKey())
            ->where('role', User::ROLE_ADMIN)
            ->first();

        $this->assertNotNull($admin, 'Admin pertama harus dibuat.');
        $this->assertSame($nama, $admin->name);
        $this->assertStringEndsWith('@warung.local', (string) $admin->email);
        $this->assertTrue(Hash::check('sandiadmin123', $admin->password), 'Sandi admin = sandi form.');

        // Pesan sukses menyebut username admin pertama (slug nama warung).
        $respons->assertSessionHas('success', function (string $pesan) use ($admin): bool {
            return str_contains($pesan, (string) $admin->username);
        });

        // Pivot pemilik.
        $pivot = DB::table('anggota_warung')
            ->where('pengguna_id', $pengguna->getKey())
            ->where('warung_id', $warung->getKey())
            ->first();

        $this->assertNotNull($pivot, 'Pivot pemilik harus dibuat.');
        $this->assertSame('pemilik', $pivot->peran);

        // Master data ter-seed untuk warung ini.
        $this->assertGreaterThanOrEqual(1, DB::table('kategori_pemasukans')
            ->where('warung_id', $warung->getKey())->count());
        $this->assertGreaterThanOrEqual(1, DB::table('metode_bayars')
            ->where('warung_id', $warung->getKey())->count());
    }

    // ---------- 4. Duplikat (beda kapitalisasi) & sandi lemah ditolak ----------

    public function test_buat_warung_nama_duplikat_beda_kapitalisasi_ditolak(): void
    {
        $pengguna = $this->buatPengguna();
        $nama = $this->namaWarungUnik('Warung Kembar');

        $this->actingAs($pengguna, 'pengguna')->post('/warungku/buat', [
            'nama' => $nama,
            'password' => 'sandiadmin123',
            'password_confirmation' => 'sandiadmin123',
        ])->assertSessionHasNoErrors();

        $respons = $this->actingAs($pengguna, 'pengguna')->post('/warungku/buat', [
            'nama' => mb_strtoupper($nama),
            'password' => 'sandiadmin123',
            'password_confirmation' => 'sandiadmin123',
        ]);

        $respons->assertSessionHasErrors('nama');

        // Jumlah warung bernama (ci) itu tetap satu.
        $this->assertSame(1, Warung::query()
            ->whereRaw('LOWER(nama) = ?', [mb_strtolower($nama)])->count());
    }

    public function test_buat_warung_sandi_lemah_dan_tidak_cocok_ditolak(): void
    {
        $pengguna = $this->buatPengguna();

        $this->actingAs($pengguna, 'pengguna')->post('/warungku/buat', [
            'nama' => $this->namaWarungUnik(),
            'password' => 'pendek',
            'password_confirmation' => 'pendek',
        ])->assertSessionHasErrors('password');

        $this->actingAs($pengguna, 'pengguna')->post('/warungku/buat', [
            'nama' => $this->namaWarungUnik(),
            'password' => 'sandiadmin123',
            'password_confirmation' => 'lainlagi1234',
        ])->assertSessionHasErrors('password');
    }

    // ---------- 5. Anggota (pivot) melihat lencana Anggota ----------

    public function test_anggota_melihat_warung_di_list_dengan_lencana_anggota(): void
    {
        $pemilik = $this->buatPengguna();
        $anggota = $this->buatPengguna();
        $warung = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Anggota')]);

        $this->lekatkan($pemilik, $warung, 'pemilik');
        $this->lekatkan($anggota, $warung, 'anggota');

        $respons = $this->actingAs($anggota, 'pengguna')->get('/warungku');

        $respons->assertOk();
        $respons->assertSee($warung->nama, false);
        $respons->assertSee('Anggota', false);
        $respons->assertSee('Buka Panel', false);
    }

    public function test_pemilik_melihat_lencana_pemilik_dan_jumlah_anggota(): void
    {
        $pemilik = $this->buatPengguna();
        $anggota = $this->buatPengguna();
        $warung = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Pemilik')]);

        $this->lekatkan($pemilik, $warung, 'pemilik');
        $this->lekatkan($anggota, $warung, 'anggota');

        $respons = $this->actingAs($pemilik, 'pengguna')->get('/warungku');

        $respons->assertOk();
        $respons->assertSee('Pemilik', false);
        $respons->assertSee('2 anggota', false);
    }

    // ---------- 6. Pilih warung oleh pemilik ----------

    public function test_pilih_warung_sukses_masuk_guard_dan_ke_user_login(): void
    {
        $pengguna = $this->buatPengguna();
        $warung = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Dipilih')]);
        $this->lekatkan($pengguna, $warung, 'pemilik');

        $respons = $this->actingAs($pengguna, 'pengguna')
            ->post(route('warungku.pilih', $warung));

        $respons->assertRedirect(route('warung.user.login'));
        $this->assertAuthenticatedAs($warung, 'warung');

        // Halaman login user terbuka dengan konteks warung itu. Guard warung
        // dipasang eksplisit karena cookie session tidak diteruskan antar
        // request test (pola sama test laman login user warung).
        $this->actingAs($warung, 'warung')
            ->get(route('warung.user.login'))
            ->assertOk()
            ->assertSee($warung->nama, false);
    }

    public function test_anggota_pilih_warung_sukses_masuk_guard_dan_ke_user_login(): void
    {
        $pemilik = $this->buatPengguna();
        $anggota = $this->buatPengguna();
        $warung = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Anggota Dipilih')]);

        $this->lekatkan($pemilik, $warung, 'pemilik');
        $this->lekatkan($anggota, $warung, 'anggota');

        $respons = $this->actingAs($anggota, 'pengguna')
            ->post(route('warungku.pilih', $warung));

        $respons->assertRedirect(route('warung.user.login'));
        $this->assertAuthenticatedAs($warung, 'warung');
    }

    // ---------- 7. Pilih warung TANPA pivot ditolak, guard tidak diset ----------

    public function test_pilih_warung_tanpa_akses_ditolak_dan_guard_tidak_diset(): void
    {
        $pengguna = $this->buatPengguna();
        $warung = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Tertutup')]);

        $respons = $this->actingAs($pengguna, 'pengguna')
            ->from(route('warungku.index'))
            ->post(route('warungku.pilih', $warung));

        $respons->assertRedirect(route('warungku.index'));
        $respons->assertSessionHas('error', 'Kamu tidak punya akses ke warung ini.');

        $this->assertFalse(Auth::guard('warung')->check());
    }

    // ---------- 8. Evict sesi web warung lain ----------

    public function test_pilih_warung_b_mengevict_sesi_web_warung_a(): void
    {
        $pengguna = $this->buatPengguna();

        $warungA = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung A')]);
        $warungB = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung B')]);

        $this->lekatkan($pengguna, $warungA, 'pemilik');
        $this->lekatkan($pengguna, $warungB, 'pemilik');

        // Staf guard web milik warung A sedang login.
        $staff = User::factory()->create(['warung_id' => $warungA->getKey()]);
        $this->actingAs($staff, 'web');
        $this->assertAuthenticatedAs($staff, 'web');

        // Pilih warung B: sesi web warung A harus ter-evict, guard warung = B.
        $respons = $this->actingAs($pengguna, 'pengguna')
            ->post(route('warungku.pilih', $warungB));

        $respons->assertRedirect(route('warung.user.login'));
        $this->assertGuest('web');
        $this->assertAuthenticatedAs($warungB, 'warung');
    }

    // ---------- 9. Warung non-aktif ditolak ----------

    public function test_pilih_warung_nonaktif_ditolak(): void
    {
        $pengguna = $this->buatPengguna();
        $warung = $this->buatWarung([
            'nama' => $this->namaWarungUnik('Warung Tutup'),
            'aktif' => false,
        ]);
        $this->lekatkan($pengguna, $warung, 'pemilik');

        $respons = $this->actingAs($pengguna, 'pengguna')
            ->from(route('warungku.index'))
            ->post(route('warungku.pilih', $warung));

        $respons->assertRedirect(route('warungku.index'));
        $respons->assertSessionHas('error', 'Kamu tidak punya akses ke warung ini.');
        $this->assertFalse(Auth::guard('warung')->check());
    }

    // ---------- 10. Suffix username admin saat slug bentrok ----------

    public function test_pembuat_warung_memberi_username_akhiran_bila_slug_bentrok(): void
    {
        $pengguna = $this->buatPengguna();
        $dasar = 'slug'.bin2hex(random_bytes(4));

        // Dua nama berbeda (lolos unik) tetapi menghasilkan slug yang sama:
        // "X A" dan "X-A" sama-sama menjadi "x-a".
        $warungSatu = app(PembuatWarung::class)->buat($pengguna, $dasar.' A', 'sandiadmin123');
        $warungDua = app(PembuatWarung::class)->buat($pengguna, $dasar.'-A', 'sandiadmin123');

        $usernames = User::withoutGlobalScope('warung')
            ->whereIn('warung_id', [$warungSatu->getKey(), $warungDua->getKey()])
            ->pluck('username')
            ->all();

        sort($usernames);

        $this->assertSame([$dasar.'-a', $dasar.'-a-2'], $usernames);
    }
}
