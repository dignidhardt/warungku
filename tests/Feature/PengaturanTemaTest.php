<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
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

    /** Nomor yang OTP-nya sedang ditangkap dari log. */
    private ?string $otpTertangkap = null;

    /**
     * Pasang penangkap OTP mode dev SEBELUM request pengiriman dijalankan.
     * OtpService menulis "OTP (mode dev) untuk <e164>: <kode>" ke log; listener
     * membaca event MessageLogged agar tidak bergantung pada handler Monolog.
     */
    private function pasangPenangkapOtp(string $e164): void
    {
        $this->otpTertangkap = null;

        Event::listen(MessageLogged::class, function (MessageLogged $event) use ($e164) {
            if (preg_match('/mode dev.*untuk '.preg_quote($e164, '/').': (\d{6})/', (string) $event->message, $m) === 1) {
                $this->otpTertangkap = $m[1];
            }
        });
    }

    // ---------- 1. Guest ditolak ----------

    public function test_guest_pengaturan_dialihkan_ke_masuk(): void
    {
        $this->get('/pengaturan')->assertRedirect(url('/masuk'));
    }

    // ---------- 2. Halaman Pengaturan berisi info akun + aksi edit ----------

    public function test_pengaturan_tampil_info_akun_dan_aksi_edit(): void
    {
        $pengguna = $this->buatPengguna([
            'nama' => 'Siti Rahma',
            'email' => 'siti-'.bin2hex(random_bytes(4)).'@contoh.com',
        ]);

        $respons = $this->actingAs($pengguna, 'pengguna')->get('/pengaturan');

        $respons->assertOk();

        // Info akun: nama, UID, class container patokan.
        $respons->assertSee($pengguna->nama, false);
        $respons->assertSee((string) $pengguna->uid, false);
        $respons->assertSee('kontainer-patokan', false);

        // Ikon Salin (clipboard) tetap ada walau label teks "Salin" diganti
        // ikon; tombol pena untuk nama/telepon/email dirender.
        $respons->assertSee('tombol-salin', false);
        $respons->assertSee('aria-label="Salin UID"', false);
        $respons->assertSee('data-edit-toggle="nama"', false);
        $respons->assertSee('data-edit-toggle="telepon"', false);
        $respons->assertSee('data-edit-toggle="email"', false);

        // Segmented control Gelap/Terang DIHAPUS dari konten (pindah ke top-bar).
        $respons->assertDontSee('segmen-tema', false);
        $respons->assertDontSee('Gelap', false);
        $respons->assertDontSee('Terang', false);
    }

    // ---------- 2b. Indikator verifikasi ----------

    public function test_telepon_terisi_dianggap_terverifikasi(): void
    {
        // Akun dibuat lewat OTP: telepon terisi = terverifikasi (badge muncul,
        // tanpa tombol Verifikasi telepon).
        $pengguna = $this->buatPengguna();

        $respons = $this->actingAs($pengguna, 'pengguna')->get('/pengaturan');

        $respons->assertOk();
        $respons->assertSee($pengguna->telepon, false);
        // Badge verifikasi dirender (dipakai telepon yang sudah terisi).
        $respons->assertSee('badge-verif', false);
    }

    public function test_email_belum_terverifikasi_menampilkan_tombol_verifikasi(): void
    {
        $pengguna = $this->buatPengguna([
            'email' => 'belum-'.bin2hex(random_bytes(4)).'@contoh.com',
        ]);

        $respons = $this->actingAs($pengguna, 'pengguna')->get('/pengaturan');

        $respons->assertOk();
        $respons->assertSee('aksi-verif-email', false);
        // Tombol Verifikasi (kelas yang sama untuk telepon & email).
        $respons->assertSee('Verifikasi', false);
    }

    public function test_email_terverifikasi_menampilkan_centang_bukan_tombol(): void
    {
        $pengguna = $this->buatPengguna([
            'email' => 'sudah-'.bin2hex(random_bytes(4)).'@contoh.com',
        ]);
        $pengguna->forceFill(['email_terverifikasi' => true])->save();

        $respons = $this->actingAs($pengguna, 'pengguna')->get('/pengaturan');

        $respons->assertOk();
        $respons->assertSee('badge-verif', false);
        // Tombol Verifikasi email TIDAK dirender bila sudah terverifikasi.
        // Asersi menargetkan TAG tombolnya, bukan substring kelas generik —
        // inline JS laman tetap memuat '.aksi-verif-email' (selector popup)
        // sehingga asersi substring mentah akan salah menyala.
        $respons->assertDontSee('class="tombol kecil abu aksi-verif-email"', false);
    }

    // ---------- 2c. Edit nama ----------

    public function test_ubah_nama_tersimpan_langsung(): void
    {
        $pengguna = $this->buatPengguna(['nama' => 'Nama Lama']);

        $this->actingAs($pengguna, 'pengguna')
            ->post('/pengaturan/nama', ['nama' => 'Nama Baru'])
            ->assertRedirect(route('pengaturan.show'))
            ->assertSessionHas('success');

        $this->assertSame('Nama Baru', $pengguna->fresh()->nama);
    }

    public function test_ubah_nama_kosong_ditolak(): void
    {
        $pengguna = $this->buatPengguna(['nama' => 'Tetap']);

        $this->actingAs($pengguna, 'pengguna')
            ->post('/pengaturan/nama', ['nama' => ''])
            ->assertSessionHasErrors('nama');

        $this->assertSame('Tetap', $pengguna->fresh()->nama);
    }

    // ---------- 2d. Ubah telepon via OTP ----------

    public function test_ubah_telepon_lewat_alur_otp(): void
    {
        // Mode dev: token kosong -> OTP ditulis ke log, tidak ada HTTP keluar.
        config(['services.fonnte.token' => null]);

        $pengguna = $this->buatPengguna();
        $teleponLama = $pengguna->telepon;

        // Nomor baru yang belum dipakai akun lain.
        do {
            $baru = $this->teleponUnik();
        } while ($baru === $teleponLama);

        $lokalBaru = '0'.substr($baru, 2);

        // 2) Pasang penangkap sebelum mengirim, lalu kirim OTP ke nomor baru
        //    (konteks server `ubah-telepon`).
        $this->pasangPenangkapOtp($baru);

        $this->actingAs($pengguna, 'pengguna')
            ->postJson('/pengaturan/telepon/kirim', ['telepon' => $lokalBaru])
            ->assertOk()
            ->assertJson(['success' => true]);

        $otp = $this->otpTertangkap;
        $this->assertNotNull($otp, 'OTP mode dev harus tertulis di log.');

        // Nomor LAMA masih utuh sebelum verifikasi.
        $this->assertSame($teleponLama, $pengguna->fresh()->telepon);

        // 3) Periksa OTP -> nomor baru tersimpan.
        $this->actingAs($pengguna, 'pengguna')
            ->postJson('/pengaturan/telepon/periksa', ['telepon' => $lokalBaru, 'kode' => $otp])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertSame($baru, $pengguna->fresh()->telepon);
    }

    public function test_ubah_telepon_tanpa_otp_tidak_menyimpan(): void
    {
        $pengguna = $this->buatPengguna();
        $teleponLama = $pengguna->telepon;

        $this->actingAs($pengguna, 'pengguna')
            ->postJson('/pengaturan/telepon/periksa', [
                'telepon' => '0'.substr($this->teleponUnik(), 2),
                'kode' => '000000',
            ])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->assertSame($teleponLama, $pengguna->fresh()->telepon);
    }

    public function test_telepon_baru_duplikat_ditolak_di_kirim(): void
    {
        $pemakai = $this->buatPengguna();
        $pengguna = $this->buatPengguna();

        $this->actingAs($pengguna, 'pengguna')
            ->postJson('/pengaturan/telepon/kirim', ['telepon' => $pemakai->telepon])
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function test_ubah_telepon_kirim_memakai_konteks_ubah_telepon(): void
    {
        // Konteks server baru: baris OTP tersimpan dengan konteks `ubah-telepon`,
        // BUKAN `daftar-warung`.
        config(['services.fonnte.token' => null]);

        $pengguna = $this->buatPengguna();
        $baru = $this->teleponUnik();

        $this->actingAs($pengguna, 'pengguna')
            ->postJson('/pengaturan/telepon/kirim', ['telepon' => '0'.substr($baru, 2)])
            ->assertOk();

        $this->assertDatabaseHas('otp_verifikasis', [
            'tujuan' => $baru,
            'konteks' => OtpService::KONTEKS_UBAH_TELEPON,
        ]);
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
        $respons->assertSee($pengguna->nama, false);

        // S5: tombol Akun polos (tanpa nama singkat) dan tanpa baris UID di
        // kepala dropdown — UID tetap tampil di laman Pengaturan.
        $respons->assertDontSee('akun-nama', false);
        $respons->assertDontSee('akun-uid', false);
        $respons->assertDontSee('UID:', false);
    }

    public function test_topbar_menyisipkan_tautan_download_placeholder(): void
    {
        $respons = $this->get('/');

        $respons->assertOk();
        $respons->assertSee('tautan-download', false);
        $respons->assertSee('>Download<', false);
        $respons->assertSee('href="'.url('/download').'"', false);
    }

    public function test_landing_saat_guest_tetap_masuk_tanpa_dropdown_akun(): void
    {
        $respons = $this->get('/');

        $respons->assertOk();
        $respons->assertSee('Masuk', false);
        $respons->assertDontSee('akun-menu', false);
    }

    // ---------- 4. Fitur tema dihapus: tidak ada skrip tema di halaman publik ----------

    public function test_skrip_tema_ada_di_root_dan_masuk(): void
    {
        $this->get('/')->assertOk()->assertDontSee('warungku-tema', false);
        $this->get('/masuk')->assertOk()->assertDontSee('warungku-tema', false);
    }

    public function test_skrip_tema_ada_di_semua_laman_theme_lain(): void
    {
        // Tamu: laman daftar pengguna + laman masuk pengguna (pengganti /login).
        $this->get('/daftar')->assertOk()->assertDontSee('warungku-tema', false);
        $this->get('/masuk')->assertOk()->assertDontSee('warungku-tema', false);

        // Pengguna login: laman Pengaturan.
        $pengguna = $this->buatPengguna();
        $this->actingAs($pengguna, 'pengguna')
            ->get('/pengaturan')
            ->assertOk()
            ->assertDontSee('warungku-tema', false);
    }

    // ---------- 4b. Toggle tema dihapus dari top-bar landing ----------

    public function test_toggle_tema_ada_di_topbar_landing_samping_lonceng(): void
    {
        // Fitur tema sudah dihapus: grup kanan tetap ada bersama lonceng,
        // tetapi tidak ada tombol tema / ikon bulan-matahari / skrip tema.
        $respons = $this->get('/');

        $respons->assertOk();
        $respons->assertSee('kanan-landing', false);
        $respons->assertSee('lonceng-btn', false);
        $respons->assertDontSee('tema-toggle-landing', false);
        $respons->assertDontSee('ikon-matahari', false);
        $respons->assertDontSee('ikon-bulan', false);
        $respons->assertDontSee('warungku-tema', false);
    }

    public function test_toggle_tema_tampil_juga_saat_pengguna_login(): void
    {
        $pengguna = $this->buatPengguna();

        $this->actingAs($pengguna, 'pengguna')
            ->get('/')
            ->assertOk()
            ->assertSee('kanan-landing')
            ->assertDontSee('tema-toggle-landing', false);
    }

    // ---------- 5. Hero Home sejak a0c2402 — sapaan + CTA untuk pengguna login ----------

    // Sejak a0c2402 Home kembali berisi hero (section.hero-landing). Untuk
    // pengguna yang login, hero menampilkan sapaan "Halo, {nama}" dan CTA
    // "Buka Warungku" ke route('warungku.index'). Untuk tamu, hero menampilkan
    // CTA Daftar/Masuk — perilaku itu dikunci di LandingTest. Top-bar landing
    // tetap dirender dalam kedua kasus.

    public function test_home_saat_login_menampilkan_sapaan_dan_cta_buka_warungku(): void
    {
        // Sejak a0c2402 hero Home menampilkan sapaan dan CTA "Buka Warungku"
        // untuk pengguna yang login. Top-bar landing tetap dirender.
        $pengguna = $this->buatPengguna(['nama' => 'Budi Santoso']);

        $this->actingAs($pengguna, 'pengguna')
            ->get('/')
            ->assertOk()
            ->assertSee('topbar-landing', false)
            ->assertSee('hero-landing', false)
            ->assertSee('Halo,', false)
            ->assertSee('Budi Santoso', false)
            ->assertSee('Buka Warungku', false)
            ->assertSee('href="'.route('warungku.index').'"', false);
    }

    // ---------- 6. Panel tetap sehat (regresi tema tidak mematikan panel) ----------

    public function test_panel_home_tetap_berjalan_setelah_tema_dipasang(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user, 'web')->get('/home')->assertOk();
    }
}
