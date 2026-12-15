<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Landing shell publik. Root `/` merender halaman landing (bukan lagi
 * redirect ke laman Warung). Sejak S3 isi Home dikosongkan total: yang
 * tersisa hanya top-bar dari layout (brand, menu, lonceng) — tanpa hero.
 * Tanpa RefreshDatabase: landing tidak menyentuh DB sama sekali.
 */
class LandingTest extends TestCase
{
    public function test_landing_tampil_dengan_brand_menu_dan_lonceng(): void
    {
        $respons = $this->get('/');

        $respons->assertOk();

        // Brand + menu tengah (tamu: Home + Warungku + Download; Dokumentasi
        // hanya ada di footer, tidak di top bar).
        $respons->assertSee('Warungku', false);
        $respons->assertSee('Home', false);
        $respons->assertSee('Masuk', false);
        $respons->assertSee('Dokumentasi', false);

        $html = $respons->getContent();
        foreach (['menu-tengah', 'menu-landing-nav'] as $kelas) {
            $pola = '/<nav class="'.preg_quote($kelas, '/').'"[^>]*>(.*?)<\/nav>/s';
            $this->assertSame(1, preg_match($pola, $html, $cocok), "nav $kelas tidak ditemukan");
            $this->assertStringNotContainsString('Dokumentasi', $cocok[1]);
            $this->assertStringNotContainsString('/dokumentasi', $cocok[1]);
        }

        // Lonceng placeholder (aria-label) beserta teks kosongnya.
        $respons->assertSee('Notifikasi', false);
        $respons->assertSee('Belum ada notifikasi', false);

        // Markup href eksplisit (bukan substring longgar) supaya hilangnya
        // link menu tengah tidak lolos dari asersi. Warungku memakai route()
        // agar satu sumber kebenaran dengan rutenya.
        $respons->assertSee('href="'.url('/masuk').'"', false);
        $respons->assertSee('href="'.route('warungku.index').'"', false);
        $respons->assertSee('href="'.url('/dokumentasi').'"', false);
    }

    public function test_home_tamu_menampilkan_lima_layar(): void
    {
        $respons = $this->get('/');

        $respons->assertStatus(200);
        $respons->assertSee('Satu akun untuk semua Warungku', false);
        $respons->assertSee('id="layar-1"', false);
        $respons->assertSee('id="layar-2"', false);
        $respons->assertSee('id="layar-3"', false);
        $respons->assertSee('id="layar-4"', false);
        $respons->assertSee('id="layar-5"', false);
        $respons->assertSee('indikator-layar', false);
        $respons->assertSee('beranda-layar-bungkus', false);
        $respons->assertSee('topbar-landing', false);
        $respons->assertDontSee('Gratis selama uji coba', false);
        $respons->assertDontSee('masih dalam pengembangan', false);
    }

    public function test_indikator_layar_punya_lima_tautan(): void
    {
        $respons = $this->get('/');

        $this->assertSame(5, substr_count($respons->getContent(), 'href="#layar-'));
    }

    public function test_topbar_memakai_class_menu_tengah(): void
    {
        // Center-aligned dicek lewat CSS; di sisi HTML cukup pastikan class
        // menu-tengah ada sehingga aturan CSS itu menempel.
        $this->get('/')->assertOk()->assertSee('menu-tengah', false);
    }

    public function test_toggle_tema_ada_di_topbar_di_samping_lonceng(): void
    {
        // Fitur tema sudah dihapus: grup kanan + lonceng + tombol menu mobile
        // tetap ada, tetapi tidak ada tombol tema / ikon bulan-matahari.
        $respons = $this->get('/');

        $respons->assertOk();
        $respons->assertSee('kanan-landing', false);
        $respons->assertSee('lonceng-btn', false);
        $respons->assertSee('menu-landing-toggle', false);
        $respons->assertDontSee('tema-toggle-landing', false);
        $respons->assertDontSee('ikon-matahari', false);
        $respons->assertDontSee('ikon-bulan', false);
    }

    public function test_laman_dokumentasi_tampil_untuk_tamu(): void
    {
        // Rute publik tanpa auth: tamu bisa membuka placeholder /dokumentasi.
        $respons = $this->get('/dokumentasi');

        $respons->assertOk();
        $respons->assertSee('Dokumentasi', false);
        $respons->assertSee('kontainer-patokan', false);
    }

    public function test_laman_download_tampil_untuk_tamu(): void
    {
        $respons = $this->get('/download');

        $respons->assertOk();
        $respons->assertSee('Download', false);
        $respons->assertSee('kontainer-patokan', false);
    }

    public function test_rute_warung_masuk_lama_dialihkan_ke_masuk(): void
    {
        // Rute dialihkan ke laman masuk pengguna sejak sesi S2.
        $this->get('/warung/masuk')->assertRedirect(route('pengguna.masuk'));
    }

    public function test_home_menampilkan_logo_putih_di_layar_satu_dan_lima(): void
    {
        $respons = $this->get('/');
        $respons->assertStatus(200);
        $content = $respons->getContent();
        $this->assertSame(2, substr_count($content, 'img/warungku-mark-putih.svg'));
        $this->assertSame(1, substr_count($content, 'class="logo-hero"'));
        $this->assertSame(1, substr_count($content, 'class="logo-penutup"'));
    }

    public function test_home_layar_dua_memakai_daftar_kutipan_tanpa_kotak(): void
    {
        $respons = $this->get('/');
        $respons->assertStatus(200);
        $content = $respons->getContent();
        $this->assertStringContainsString('daftar-kutipan', $content);
        $this->assertStringNotContainsString('kotak-kutipan', $content);
        $start = mb_strpos($content, '<ul class="daftar-kutipan">');
        $end = mb_strpos($content, '</ul>', (int) $start);
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);
        $this->assertSame(3, substr_count(mb_substr($content, $start, $end - $start), '<li>'));
    }

    public function test_footer_tampil_di_beranda_dengan_kolom_dan_tautan(): void
    {
        $respons = $this->get('/');

        $respons->assertOk();
        $respons->assertSee('footer-landing', false);
        $respons->assertSee('Jelajahi', false);
        $respons->assertSee('Akun', false);
        $respons->assertSee('Kontak', false);
        $respons->assertSee('mailto:kelompok2-rpl-sium26@example.com', false);
        $respons->assertSee('tel:+62-811-2345-6789', false);
        $respons->assertSee('href="'.url('/privasi').'"', false);
        $respons->assertSee('href="'.url('/syarat').'"', false);
        $respons->assertSee('href="'.url('/daftar').'"', false);
        $respons->assertSee('href="'.url('/download').'"', false);
        $respons->assertSee('href="'.route('warungku.index').'"', false);
    }

    public function test_footer_tampil_di_dokumentasi_dan_download(): void
    {
        $dokumentasi = $this->get('/dokumentasi');
        $dokumentasi->assertOk();
        $dokumentasi->assertSee('footer-landing', false);

        $download = $this->get('/download');
        $download->assertOk();
        $download->assertSee('footer-landing', false);
    }

    public function test_privasi_dan_syarat_tampil_untuk_tamu(): void
    {
        $privasi = $this->get('/privasi');
        $privasi->assertOk();
        $privasi->assertSee('Privasi', false);
        $privasi->assertSee('kontainer-patokan', false);

        $syarat = $this->get('/syarat');
        $syarat->assertOk();
        $syarat->assertSee('Syarat', false);
        $syarat->assertSee('kontainer-patokan', false);
    }

    public function test_widget_umpan_balik_tampil_di_beranda(): void
    {
        $respons = $this->get('/');

        $respons->assertOk();
        $respons->assertSee('umpan-balik-halaman', false);
        $respons->assertSee('Bagaimana pengalamanmu dengan halaman ini?', false);
        $respons->assertSee('name="suara"', false);
        $respons->assertSee('value="suka"', false);
        $respons->assertSee('value="tidak_suka"', false);
    }
}
