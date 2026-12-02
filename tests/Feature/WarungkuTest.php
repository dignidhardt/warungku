<?php

namespace Tests\Feature;

use App\Models\AnggotaWarung;
use App\Models\Pengguna;
use App\Models\User;
use App\Models\Warung;
use App\Services\PembuatWarung;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Tab Warungku (S4 + patch login terpadu): daftar warung milik akun pengguna,
 * buat warung baru, dan pilih warung yang kini LANGSUNG masuk panel.
 *
 * Pilih warung memprovision akun panel (`users`) per pasangan
 * (pengguna, warung), menyinkronkan `role` dari pivot `anggota_warung`
 * (admin/kasir/gudang), lalu login guard `web` + sesi warung menuju Beranda.
 * Laman login staff lama (`/warung/user/login`) sudah ditutup.
 *
 * Database test bersifat persisten antar-run: fixture memakai nomor/nama unik
 * yang dihitung saat test berjalan, dan jumlah absolut tidak pernah di-assert.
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

    private function lekatkan(Pengguna $pengguna, Warung $warung, string $peran = AnggotaWarung::PERAN_ADMIN): void
    {
        $pengguna->warungs()->attach($warung->getKey(), ['peran' => $peran]);
    }

    private function panel(Pengguna $pengguna, Warung $warung): ?User
    {
        return User::withoutGlobalScope('warung')
            ->where('pengguna_id', $pengguna->getKey())
            ->where('warung_id', $warung->getKey())
            ->first();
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

        // Pivot admin.
        $pivot = DB::table('anggota_warung')
            ->where('pengguna_id', $pengguna->getKey())
            ->where('warung_id', $warung->getKey())
            ->first();

        $this->assertNotNull($pivot, 'Pivot admin harus dibuat.');
        $this->assertSame(AnggotaWarung::PERAN_ADMIN, $pivot->peran);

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

    // ---------- 5. Badge peran sendiri tampil di kartu ----------

    public function test_anggota_kasir_melihat_badge_kasir_dan_kartu_tanpa_buka_panel(): void
    {
        $admin = $this->buatPengguna();
        $anggota = $this->buatPengguna();
        $warung = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Anggota')]);

        $this->lekatkan($admin, $warung, AnggotaWarung::PERAN_ADMIN);
        $this->lekatkan($anggota, $warung, AnggotaWarung::PERAN_KASIR);

        $respons = $this->actingAs($anggota, 'pengguna')->get('/warungku');

        $respons->assertOk();
        $respons->assertSee($warung->nama, false);
        $respons->assertSee('Kasir', false);
        // Tombol lama "Buka Panel" sudah dihapus; kartu = tombol pilih.
        $respons->assertDontSee('Buka Panel', false);
        // Kartu diklik = form POST warungku.pilih.
        $respons->assertSee(route('warungku.pilih', $warung), false);
    }

    public function test_admin_melihat_badge_admin_dan_jumlah_anggota(): void
    {
        $admin = $this->buatPengguna();
        $anggota = $this->buatPengguna();
        $warung = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Admin')]);

        $this->lekatkan($admin, $warung, AnggotaWarung::PERAN_ADMIN);
        $this->lekatkan($anggota, $warung, AnggotaWarung::PERAN_KASIR);

        $respons = $this->actingAs($admin, 'pengguna')->get('/warungku');

        $respons->assertOk();
        $respons->assertSee('Admin', false);
        $respons->assertSee('2 anggota', false);
    }

    // ---------- 6. Pilih warung = langsung masuk panel ----------

    public function test_pilih_warung_admin_langsung_masuk_panel_dan_akun_terprovision(): void
    {
        $pengguna = $this->buatPengguna(['nama' => 'Bu Siti']);
        $warung = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Dipilih')]);
        $this->lekatkan($pengguna, $warung, AnggotaWarung::PERAN_ADMIN);

        $respons = $this->actingAs($pengguna, 'pengguna')
            ->post(route('warungku.pilih', $warung));

        // Redirect ke Beranda panel, bukan laman login staff.
        $respons->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($warung, 'warung');

        $panel = $this->panel($pengguna, $warung);
        $this->assertNotNull($panel, 'Akun panel harus diprovision saat pilih warung.');
        $this->assertSame('Bu Siti', $panel->name);
        $this->assertSame(User::ROLE_ADMIN, $panel->role);
        $this->assertSame((int) $warung->getKey(), (int) $panel->warung_id);
        $this->assertStringEndsWith('@warung.local', (string) $panel->email);

        // Guard web terisi akun panel itu.
        $this->assertAuthenticatedAs($panel, 'web');

        // Login sukses tercatat di login_logs lewat listener CatatLogin.
        $this->assertDatabaseHas('login_logs', [
            'warung_id' => $warung->getKey(),
            'user_id' => $panel->getKey(),
            'role' => User::ROLE_ADMIN,
        ]);
    }

    public function test_pilih_warung_anggota_kasir_langsung_masuk_panel(): void
    {
        $admin = $this->buatPengguna();
        $anggota = $this->buatPengguna(['nama' => 'Pak Budi']);
        $warung = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Anggota Dipilih')]);

        $this->lekatkan($admin, $warung, AnggotaWarung::PERAN_ADMIN);
        $this->lekatkan($anggota, $warung, AnggotaWarung::PERAN_KASIR);

        $respons = $this->actingAs($anggota, 'pengguna')
            ->post(route('warungku.pilih', $warung));

        $respons->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($warung, 'warung');

        $panel = $this->panel($anggota, $warung);
        $this->assertNotNull($panel);
        $this->assertSame(User::ROLE_KASIR, $panel->role);
        $this->assertAuthenticatedAs($panel, 'web');
    }

    public function test_pilih_warung_dua_kali_idempoten_dan_sinkron_peran(): void
    {
        $pengguna = $this->buatPengguna();
        $warung = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Sinkron')]);
        $this->lekatkan($pengguna, $warung, AnggotaWarung::PERAN_ADMIN);

        $this->actingAs($pengguna, 'pengguna')->post(route('warungku.pilih', $warung));
        $panel = $this->panel($pengguna, $warung);

        // Peran pivot diubah jadi gudang, pilih lagi → role panel ikut sinkron,
        // tanpa membuat akun panel kedua.
        DB::table('anggota_warung')
            ->where('pengguna_id', $pengguna->getKey())
            ->where('warung_id', $warung->getKey())
            ->update(['peran' => AnggotaWarung::PERAN_GUDANG]);

        $this->actingAs($pengguna, 'pengguna')->post(route('warungku.pilih', $warung));

        $panelBaru = $this->panel($pengguna, $warung);
        $this->assertSame($panel->getKey(), $panelBaru->getKey(), 'Tidak boleh membuat akun panel kedua.');
        $this->assertSame(User::ROLE_GUDANG, $panelBaru->role);

        $this->assertSame(1, User::withoutGlobalScope('warung')
            ->where('pengguna_id', $pengguna->getKey())
            ->where('warung_id', $warung->getKey())
            ->count());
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
        $this->assertNull($this->panel($pengguna, $warung), 'Tidak boleh ada akun panel tanpa akses.');
    }

    // ---------- 8. Evict sesi web warung lain lalu login akun panel ----------

    public function test_pilih_warung_b_mengevict_sesi_web_warung_a(): void
    {
        $pengguna = $this->buatPengguna();

        $warungA = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung A')]);
        $warungB = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung B')]);

        $this->lekatkan($pengguna, $warungA, AnggotaWarung::PERAN_ADMIN);
        $this->lekatkan($pengguna, $warungB, AnggotaWarung::PERAN_ADMIN);

        // Staf guard web milik warung A sedang login.
        $staff = User::factory()->create(['warung_id' => $warungA->getKey()]);
        $this->actingAs($staff, 'web');
        $this->assertAuthenticatedAs($staff, 'web');

        // Pilih warung B: sesi web warung A ter-evict, guard warung = B, dan
        // guard web kini akun panel pengguna untuk B (bukan staf lama A).
        $respons = $this->actingAs($pengguna, 'pengguna')
            ->post(route('warungku.pilih', $warungB));

        $respons->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($warungB, 'warung');

        $panelB = $this->panel($pengguna, $warungB);
        $this->assertNotNull($panelB);
        $this->assertAuthenticatedAs($panelB, 'web');
        $this->assertNotSame($staff->getKey(), $panelB->getKey());
    }

    // ---------- 9. Warung non-aktif ditolak ----------

    public function test_pilih_warung_nonaktif_ditolak(): void
    {
        $pengguna = $this->buatPengguna();
        $warung = $this->buatWarung([
            'nama' => $this->namaWarungUnik('Warung Tutup'),
            'aktif' => false,
        ]);
        $this->lekatkan($pengguna, $warung, AnggotaWarung::PERAN_ADMIN);

        $respons = $this->actingAs($pengguna, 'pengguna')
            ->from(route('warungku.index'))
            ->post(route('warungku.pilih', $warung));

        $respons->assertRedirect(route('warungku.index'));
        $respons->assertSessionHas('error', 'Warung ini tidak aktif.');
        $this->assertFalse(Auth::guard('warung')->check());
        $this->assertNull($this->panel($pengguna, $warung));
    }

    // ---------- 10. Suffix username admin saat slug bentrok ----------

    public function test_pembuat_warung_memberi_username_akhiran_bila_slug_bentrok(): void
    {
        $pengguna = $this->buatPengguna();
        $dasar = 'slug'.bin2hex(random_bytes(4));

        $warungSatu = app(PembuatWarung::class)->buat($pengguna, $dasar.' A', 'sandiadmin123');
        $warungDua = app(PembuatWarung::class)->buat($pengguna, $dasar.'-A', 'sandiadmin123');

        $usernames = User::withoutGlobalScope('warung')
            ->whereIn('warung_id', [$warungSatu->getKey(), $warungDua->getKey()])
            ->pluck('username')
            ->all();

        sort($usernames);

        $this->assertSame([$dasar.'-a', $dasar.'-a-2'], $usernames);
    }

    // ---------- 11. Nama sendiri tidak didaftar di daftar anggota ----------

    public function test_daftar_anggota_tidak_memuat_nama_sendiri(): void
    {
        $admin = $this->buatPengguna(['nama' => 'Admin Sendiri']);
        $lain = $this->buatPengguna(['nama' => 'Anggota Lain']);
        $warung = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Privasi')]);

        $this->lekatkan($admin, $warung, AnggotaWarung::PERAN_ADMIN);
        $this->lekatkan($lain, $warung, AnggotaWarung::PERAN_KASIR);

        $html = $this->actingAs($admin, 'pengguna')->get('/warungku')->assertOk()->getContent();

        // Ambil isi .daftar-anggota saja.
        preg_match('/<div class="daftar-anggota">(.*?)<\/div>/s', $html, $m);
        $this->assertNotEmpty($m, 'Blok daftar-anggota harus ada untuk admin.');
        $daftar = $m[1];

        $this->assertStringNotContainsString('Admin Sendiri', $daftar, 'Nama sendiri tidak boleh didaftar.');
        $this->assertStringContainsString('Anggota Lain', $daftar, 'Anggota lain tetap terdaftar.');
    }
}
